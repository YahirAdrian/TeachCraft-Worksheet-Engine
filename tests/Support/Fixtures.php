<?php

namespace TeachCraft\Engine\Tests\Support;

use ZipArchive;

/**
 * Builds small .pptx templates and icon folders for tests, inside a temp directory.
 */
final class Fixtures
{
    private const NAMESPACES = 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" '
        . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" '
        . 'xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"';

    public static function tempDir(): string
    {
        $dir = sys_get_temp_dir() . '/teachcraft_test_' . bin2hex(random_bytes(6));
        mkdir($dir, 0777, true);

        return $dir;
    }

    public static function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        ) as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($dir);
    }

    /**
     * Create an icons folder containing an empty SVG for each code point.
     *
     * @param string[] $codes e.g. ['2615', '1F68C']
     */
    public static function icons(string $dir, array $codes): string
    {
        $icons = $dir . '/icons';
        mkdir($icons, 0777, true);

        foreach ($codes as $code) {
            file_put_contents($icons . "/{$code}.svg", '<svg xmlns="http://www.w3.org/2000/svg"/>');
        }

        return $icons;
    }

    public static function slideXml(string $shapes): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<p:sld ' . self::NAMESPACES . '><p:cSld><p:spTree>' . $shapes . '</p:spTree></p:cSld></p:sld>';
    }

    public static function textShape(int $id, string $name, string $text = 'placeholder'): string
    {
        return '<p:sp><p:nvSpPr><p:cNvPr id="' . $id . '" name="' . $name . '"/></p:nvSpPr>'
            . '<p:txBody><a:p><a:r><a:t>' . $text . '</a:t></a:r></a:p></p:txBody></p:sp>';
    }

    public static function pictureShape(int $id, string $name, string $rid = 'rId1'): string
    {
        return '<p:pic><p:nvPicPr><p:cNvPr id="' . $id . '" name="' . $name . '"/></p:nvPicPr>'
            . '<p:blipFill><a:blip r:embed="' . $rid . '"/><a:stretch><a:fillRect/></a:stretch></p:blipFill>'
            . '<p:spPr><a:xfrm><a:off x="100" y="200"/><a:ext cx="300" cy="400"/></a:xfrm></p:spPr></p:pic>';
    }

    public static function group(int $id, string $name, string $children): string
    {
        return '<p:grpSp><p:nvGrpSpPr><p:cNvPr id="' . $id . '" name="' . $name . '"/></p:nvGrpSpPr>'
            . '<p:grpSpPr/>' . $children . '</p:grpSp>';
    }

    /**
     * Write a minimal .pptx whose slides are the given shape trees, one entry per slide.
     *
     * @param string[] $slideShapes Shape XML for each slide, in order
     */
    public static function pptx(string $dir, array $slideShapes, string $name = 'template.pptx'): string
    {
        $path = $dir . '/' . $name;

        $overrides = '';
        foreach (array_keys($slideShapes) as $index) {
            $number = $index + 1;
            $overrides .= '<Override PartName="/ppt/slides/slide' . $number . '.xml" '
                . 'ContentType="application/vnd.openxmlformats-officedocument.presentationml.slide+xml"/>';
        }

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . $overrides . '</Types>';

        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" '
            . 'Target="../media/placeholder.png"/></Relationships>';

        $zip = new ZipArchive();

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException("Unable to create test pptx: {$path}");
        }

        $zip->addFromString('[Content_Types].xml', $contentTypes);

        foreach ($slideShapes as $index => $shapes) {
            $number = $index + 1;
            $zip->addFromString("ppt/slides/slide{$number}.xml", self::slideXml($shapes));
            $zip->addFromString("ppt/slides/_rels/slide{$number}.xml.rels", $rels);
        }

        $zip->close();

        return $path;
    }

    /**
     * Read one slide part back out of a .pptx.
     */
    public static function readPart(string $pptxPath, string $part): ?string
    {
        $zip = new ZipArchive();
        $zip->open($pptxPath);
        $contents = $zip->getFromName($part);
        $zip->close();

        return $contents === false ? null : $contents;
    }
}
