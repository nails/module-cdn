<?php

namespace Tests\Cdn\Helper;

use Nails\Cdn\Exception\CdnException;
use Nails\Cdn\Helper\Svg;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Nails\Cdn\Helper\Svg
 */
class SvgTest extends TestCase
{
    public function testDimensionsFromViewBox(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 100"><rect width="200" height="100"/></svg>';

        self::assertSame(['width' => 200, 'height' => 100], Svg::dimensions($svg));
    }

    public function testDimensionsFromViewBoxWithCommas(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0,0,50,25"></svg>';

        self::assertSame(['width' => 50, 'height' => 25], Svg::dimensions($svg));
    }

    public function testDimensionsFromWidthHeightAttributes(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="80" height="40"></svg>';

        self::assertSame(['width' => 80, 'height' => 40], Svg::dimensions($svg));
    }

    public function testDimensionsFromPixelUnits(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="80px" height="40px"></svg>';

        self::assertSame(['width' => 80, 'height' => 40], Svg::dimensions($svg));
    }

    public function testDimensionsFromPhysicalUnits(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="1in" height="2.54cm"></svg>';

        self::assertSame(['width' => 96, 'height' => 96], Svg::dimensions($svg));
    }

    public function testPercentagesAreIgnored(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="100%" height="50%"></svg>';

        self::assertNull(Svg::dimensions($svg));
    }

    public function testMissingDimensionsReturnNull(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><circle r="5"/></svg>';

        self::assertNull(Svg::dimensions($svg));
    }

    public function testMalformedMarkupReturnsNull(): void
    {
        self::assertNull(Svg::dimensions('<svg><'));
        self::assertNull(Svg::dimensions(''));
        self::assertNull(Svg::dimensions('<html></html>'));
    }

    public function testEntityBombIsRejected(): void
    {
        $svg = <<<XML
<?xml version="1.0"?>
<!DOCTYPE svg [
  <!ENTITY lol "lol">
  <!ENTITY lol2 "&lol;&lol;&lol;&lol;">
]>
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10">&lol2;</svg>
XML;

        self::assertNull(Svg::dimensions($svg));
        $this->expectException(CdnException::class);
        Svg::transform($svg, 10, 10, Svg::METHOD_SCALE);
    }

    public function testStandardSvgDoctypeIsAllowed(): void
    {
        $svg = <<<XML
<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd">
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 100"></svg>
XML;

        self::assertSame(['width' => 200, 'height' => 100], Svg::dimensions($svg));
        $out = Svg::transform($svg, 120, 80, Svg::METHOD_CROP, 'C');
        $this->assertTransformed($out, 120, 80, 'xMidYMid slice', '0 0 200 100');
    }

    public function testDoctypeInternalSubsetIsRejected(): void
    {
        $svg = <<<XML
<?xml version="1.0"?>
<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd" [
]>
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"></svg>
XML;

        self::assertNull(Svg::dimensions($svg));
        $this->expectException(CdnException::class);
        Svg::transform($svg, 10, 10, Svg::METHOD_SCALE);
    }

    public function testTransformCropSetsSliceAndRequestedSize(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 100"></svg>';
        $out = Svg::transform($svg, 120, 80, Svg::METHOD_CROP, 'C');

        $this->assertTransformed($out, 120, 80, 'xMidYMid slice', '0 0 200 100');
    }

    public function testTransformScaleSetsMeet(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="10 10 50 50"></svg>';
        $out = Svg::transform($svg, 64, 64, Svg::METHOD_SCALE);

        $this->assertTransformed($out, 64, 64, 'xMidYMid meet', '10 10 50 50');
    }

    public function testTransformHonoursCropQuadrant(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"></svg>';
        $out = Svg::transform($svg, 20, 20, Svg::METHOD_CROP, 'T');

        $this->assertTransformed($out, 20, 20, 'xMidYMin slice', '0 0 10 10');
    }

    public function testTransformSynthesisesViewBoxFromWidthHeight(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="40" height="20"></svg>';
        $out = Svg::transform($svg, 80, 40, Svg::METHOD_SCALE);

        $this->assertTransformed($out, 80, 40, 'xMidYMid meet', '0 0 40 20');
    }

    public function testTransformRetinaSizeIsPassedThrough(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"></svg>';
        $out = Svg::transform($svg, 200, 200, Svg::METHOD_CROP);

        $this->assertTransformed($out, 200, 200, 'xMidYMid slice', '0 0 10 10');
    }

    public function testTransformWithoutViewBoxOrSizeFails(): void
    {
        $this->expectException(CdnException::class);
        Svg::transform('<svg xmlns="http://www.w3.org/2000/svg"></svg>', 10, 10, Svg::METHOD_CROP);
    }

    public function testTransformMalformedFails(): void
    {
        $this->expectException(CdnException::class);
        Svg::transform('<svg><', 10, 10, Svg::METHOD_CROP);
    }

    public function testDimensionsFromFile(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'svg');
        file_put_contents($path, '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 12 8"></svg>');

        try {
            self::assertSame(['width' => 12, 'height' => 8], Svg::dimensionsFromFile($path));
        } finally {
            unlink($path);
        }
    }

    private function assertTransformed(
        string $xml,
        int $width,
        int $height,
        string $preserveAspectRatio,
        string $viewBox
    ): void {
        $dom = new \DOMDocument();
        self::assertTrue($dom->loadXML($xml));
        $root = $dom->documentElement;
        self::assertSame('svg', $root->localName);
        self::assertSame((string) $width, $root->getAttribute('width'));
        self::assertSame((string) $height, $root->getAttribute('height'));
        self::assertSame($preserveAspectRatio, $root->getAttribute('preserveAspectRatio'));
        self::assertSame($viewBox, $root->getAttribute('viewBox'));
    }
}
