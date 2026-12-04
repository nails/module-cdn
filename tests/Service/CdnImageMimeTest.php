<?php

namespace Tests\Cdn\Service;

use Nails\Cdn\Service\Cdn;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Nails\Cdn\Service\Cdn::isImageMime
 * @covers \Nails\Cdn\Service\Cdn::isSvgMime
 * @covers \Nails\Cdn\Service\Cdn::isRasterImageMime
 */
class CdnImageMimeTest extends TestCase
{
    public function testSvgIsAnImage(): void
    {
        self::assertTrue(Cdn::isImageMime('image/svg+xml'));
        self::assertTrue(Cdn::isImageMime('image/svg'));
        self::assertTrue(Cdn::isImageMime('IMAGE/SVG+XML'));
        self::assertTrue(Cdn::isSvgMime('image/svg+xml'));
        self::assertFalse(Cdn::isRasterImageMime('image/svg+xml'));
    }

    public function testRasterTypesAreImages(): void
    {
        foreach (['image/jpeg', 'image/jpg', 'image/png', 'image/gif'] as $sMime) {
            self::assertTrue(Cdn::isImageMime($sMime), $sMime);
            self::assertTrue(Cdn::isRasterImageMime($sMime), $sMime);
            self::assertFalse(Cdn::isSvgMime($sMime), $sMime);
        }
    }

    public function testNonImagesAreExcluded(): void
    {
        foreach (['application/pdf', 'text/plain', 'image/webp', 'image/tiff', ''] as $sMime) {
            self::assertFalse(Cdn::isImageMime($sMime), $sMime);
            self::assertFalse(Cdn::isSvgMime($sMime), $sMime);
        }
    }
}
