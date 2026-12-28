<?php

namespace TemplateEngine;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Renders a content payload into a copy of a .pptx template.
 *
 * The input template is never modified. If rendering fails, the partially
 * written output file is removed.
 */
final class Renderer
{
    private LoggerInterface $logger;

    public function __construct(
        private AssetResolverInterface $resolver,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * @param string $templatePath Path to the input .pptx template
     * @param array $content Decoded content with a top-level `slides` array
     * @param string $outputPath Destination .pptx path (parent directories are created)
     */
    public function render(string $templatePath, array $content, string $outputPath): RenderReport
    {
        if (!is_file($templatePath)) {
            throw new RuntimeException("Template not found: {$templatePath}");
        }

        $slideContents = $content['slides'] ?? [];

        if (!is_array($slideContents)) {
            throw new RuntimeException('The content must expose a top-level "slides" array.');
        }

        $outputDir = dirname($outputPath);

        if (!is_dir($outputDir) && !mkdir($outputDir, 0775, true) && !is_dir($outputDir)) {
            throw new RuntimeException("Unable to create the output directory: {$outputDir}");
        }

        if (!copy($templatePath, $outputPath)) {
            throw new RuntimeException("Unable to copy the template to: {$outputPath}");
        }

        $package = null;

        try {
            $package = new OpenXMLPackage($outputPath);
            $mediaManager = new MediaManager($package);

            $slideCount = $package->getSlideCount();

            if ($slideCount === 0) {
                throw new RuntimeException('The template contains no slides.');
            }

            $warnings = [];

            for ($slideNumber = 1; $slideNumber <= $slideCount; $slideNumber++) {
                $slideContent = $slideContents[$slideNumber - 1] ?? [];

                if (!is_array($slideContent)) {
                    $slideContent = [];
                }

                $slide = new Slide($package->getSlideXML($slideNumber));
                $processor = new TemplateProcessor(
                    $slide,
                    $package,
                    $this->resolver,
                    $slideNumber,
                    $mediaManager,
                    $this->logger,
                );

                $processor->process(new JSONContext($slideContent));
                $package->replaceSlide($slideNumber, $slide->getXml());

                array_push($warnings, ...$processor->getWarnings());
            }

            $package->close();
            $package = null;
        } catch (\Throwable $e) {
            if ($package !== null) {
                try {
                    $package->close();
                } catch (\Throwable) {
                    // The original failure is more useful than a close error.
                }
            }

            @unlink($outputPath);

            throw $e;
        }

        return new RenderReport($outputPath, $slideCount, $warnings);
    }
}
