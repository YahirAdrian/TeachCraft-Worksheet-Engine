<?php

declare(strict_types=1);

namespace TemplateEngine;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Binds JSON content to the shapes of one slide.
 *
 * The processor never writes to stdout. Non-fatal problems are collected in
 * getWarnings() (prefixed with the slide number) and sent to the PSR-3 logger.
 */
class TemplateProcessor
{
    private array $repeatPositions = [];
    private array $rbindPositions = [];
    private array $assetRegistry = [];
    private array $mediaByValue = [];
    private ?MediaManager $mediaManager;
    private array $warnings = [];
    private LoggerInterface $logger;

    public function __construct(
        private Slide $slide,
        private ?OpenXMLPackage $package = null,
        private ?AssetResolverInterface $resolver = null,
        private int $slideNumber = 1,
        ?MediaManager $mediaManager = null,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();

        if ($mediaManager !== null) {
            $this->mediaManager = $mediaManager;

            return;
        }

        $this->mediaManager = $package === null ? null : new MediaManager($package);
    }

    /**
     * @return string[] Non-fatal problems found while binding this slide.
     */
    public function getWarnings(): array
    {
        return $this->warnings;
    }

    public function process(JSONContext $context): void
    {
        $shapes = $this->slide->getShapes();

        foreach ($shapes as $shape) {
            $this->processShape($shape, $context);
        }
    }

    private function processShape(Shape $shape, JSONContext $context, ?array $repeatState = null): void
    {
        $name = trim($shape->getName());

        if ($name === 'ignore') {
            return;
        }

        if (str_starts_with($name, 'repeat:')) {
            $this->processRepeat($shape, $context, $repeatState);

            return;
        }

        if (str_starts_with($name, 'bind:')) {
            $this->processBind($shape, $context);

            return;
        }

        if (str_starts_with($name, 'rbind:')) {
            $this->processRBind($shape, $context, $repeatState);

            return;
        }

        if (str_starts_with($name, 'lookup:')) {
            $this->processLookup($shape, $context);

            return;
        }

        if (str_starts_with($name, 'image:')) {
            $this->warn("'{$name}' is not supported yet; the placeholder was left unchanged.");

            return;
        }

        if ($shape->isGroup()) {
            foreach ($shape->getChildren() as $child) {
                $this->processShape($child, $context, $repeatState);
            }
        }
    }

    private function processRepeat(Shape $shape, JSONContext $parentContext, ?array $repeatState = null): void
    {
        $this->debug("Processing {$shape->getName()}");

        $this->rbindPositions = [];

        if (!$shape->isGroup()) {
            throw new RuntimeException(
                "The directive '{$shape->getName()}' "
                . 'must belong to a group.'
            );
        }

        $directive = trim($shape->getName());

        $path = trim(
            substr($directive, strlen('repeat:'))
        );

        if ($path === '') {
            throw new RuntimeException(
                'Repeat path cannot be empty.'
            );
        }

        $items = $parentContext->getArray($path);

        $index = $this->repeatPositions[$path] ?? 0;

        /*
         * Advance before processing so every template occurrence
         * has a unique array position.
         */
        $this->repeatPositions[$path] = $index + 1;

        if (!array_key_exists($index, $items)) {
            $this->warn("No item {$index} for {$directive}.");

            return;
        }

        $item = $items[$index];

        if (!is_array($item)) {
            throw new RuntimeException(
                "{$directive}[{$index}] must be an object."
            );
        }

        $itemContext = new JSONContext($item);
        $repeatState = [
            'path' => $path,
            'index' => $index,
        ];

        foreach ($shape->getChildren() as $child) {
            $this->processShape($child, $itemContext, $repeatState);
        }

        $this->debug("Filled {$directive}[{$index}]");
    }

    private function processRBind(Shape $shape, JSONContext $context, ?array $repeatState = null): void
    {
        $directive = trim($shape->getName());

        $path = trim(
            substr($directive, strlen('rbind:'))
        );

        if ($path === '') {
            $this->warn('Empty repeated binding path.');

            return;
        }

        if ($repeatState === null || !isset($repeatState['path'], $repeatState['index'])) {
            $this->warn("{$directive} is not inside a repeat block.");

            return;
        }

        $item = $context->getData();

        if (!is_array($item)) {
            $this->warn("{$directive} is not bound to an object.");

            return;
        }

        $values = $item[$path] ?? null;

        if (!is_array($values)) {
            $this->warn("No array value for {$directive}.");

            return;
        }

        $position = $this->rbindPositions[$directive] ?? 0;
        $this->rbindPositions[$directive] = $position + 1;

        if (!array_key_exists($position, $values)) {
            $this->warn("No item {$position} for {$directive}.");

            return;
        }

        $value = $values[$position];

        if ($value === null) {
            $this->warn("No value for {$directive}.");

            return;
        }

        if (!is_scalar($value)) {
            $this->warn("{$directive} is not scalar.");

            return;
        }

        $shape->setText((string) $value);

        $this->debug("Bound {$directive} => {$value}");
    }

    private function processBind(Shape $shape, JSONContext $context): void
    {
        $directive = trim($shape->getName());

        $path = trim(
            substr($directive, strlen('bind:'))
        );

        if ($path === '') {
            $this->warn('Empty binding path.');

            return;
        }

        $value = $context->get($path);

        if ($value === null) {
            $this->warn("No value for {$directive}.");

            return;
        }

        if (!is_scalar($value)) {
            $this->warn("{$directive} is not scalar.");

            return;
        }

        $shape->setText((string) $value);

        $this->debug("Bound {$directive} => {$value}");
    }

    private function processLookup(Shape $shape, JSONContext $context): void
    {
        $directive = trim($shape->getName());

        $field = trim(
            substr($directive, strlen('lookup:'))
        );

        if ($field === '') {
            $this->warn('Empty lookup field.');

            return;
        }

        if (str_ends_with($field, '*')) {
            $field = substr($field, 0, -1);
        }

        if ($this->mediaManager === null || $this->resolver === null) {
            $this->warn("{$directive} requires a package, resolver, and slide number.");

            return;
        }

        if (!$shape->isPicture()) {
            $this->warn("{$directive} must belong to a picture shape.");

            return;
        }

        if (isset($this->assetRegistry[$field])) {
            $entry = $this->assetRegistry[$field];

            $shape->setImageReference($entry['rid']);

            $this->debug("Reused {$directive} => {$entry['value']}");

            return;
        }

        $value = $context->get($field);

        if ($value === null || !is_string($value) || $value === '') {
            $this->warn("No value for {$directive}.");

            return;
        }

        $assetPath = $this->resolver->resolve($value);

        if ($assetPath === null) {
            $this->warn("No asset for '{$value}' ({$directive}).");

            return;
        }

        $mediaFile = 'lookup_' . basename($assetPath);

        if (!isset($this->mediaByValue[$value])) {
            $contents = file_get_contents($assetPath);

            if ($contents === false) {
                $this->warn("Unable to read asset '{$assetPath}'.");

                return;
            }

            $this->mediaManager->ensureSvgContentType();
            $this->mediaManager->addMedia($mediaFile, $contents);
            $this->mediaByValue[$value] = $mediaFile;
        }

        $relationshipId = $this->mediaManager->ensureRelationship(
            $this->slideNumber,
            $this->mediaByValue[$value]
        );

        $this->assetRegistry[$field] = [
            'value' => $value,
            'rid' => $relationshipId,
        ];

        $shape->setImageReference($relationshipId);

        $this->debug("Bound {$directive} => {$value}");
    }

    private function warn(string $message): void
    {
        $full = "Slide {$this->slideNumber}: {$message}";

        $this->warnings[] = $full;
        $this->logger->warning($full);
    }

    private function debug(string $message): void
    {
        $this->logger->debug("Slide {$this->slideNumber}: {$message}");
    }
}
