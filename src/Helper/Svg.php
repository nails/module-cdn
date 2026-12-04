<?php

/**
 * SVG helper
 *
 * @package     Nails
 * @subpackage  nails/module-cdn
 * @category    Helper
 * @author      Nails Dev Team
 */

namespace Nails\Cdn\Helper;

use Nails\Cdn\Exception\CdnException;
use DOMDocument;

/**
 * Parse and transform SVG markup for CDN image handling.
 *
 * Parsing never expands entities or fetches network resources.
 */
class Svg
{
    public const METHOD_CROP  = 'CROP';
    public const METHOD_SCALE = 'SCALE';

    /**
     * @return array{width: int, height: int}|null
     */
    public static function dimensionsFromFile(string $path): ?array
    {
        $markup = @file_get_contents($path);
        if ($markup === false) {
            return null;
        }

        return static::dimensions($markup);
    }

    /**
     * @return array{width: int, height: int}|null
     */
    public static function dimensions(string $markup): ?array
    {
        try {
            $root    = static::rootElement($markup);
            $viewBox = static::viewBoxFromRoot($root);
            if ($viewBox !== null) {
                return [
                    'width'  => (int) round($viewBox['width']),
                    'height' => (int) round($viewBox['height']),
                ];
            }

            $width  = static::parseLength($root->getAttribute('width'));
            $height = static::parseLength($root->getAttribute('height'));
            if ($width === null || $height === null || $width <= 0 || $height <= 0) {
                return null;
            }

            return [
                'width'  => (int) round($width),
                'height' => (int) round($height),
            ];
        } catch (CdnException) {
            return null;
        }
    }

    /**
     * Rewrite the root SVG so it fills or fits the requested box.
     *
     * @throws CdnException
     */
    public static function transform(
        string $markup,
        int $width,
        int $height,
        string $method,
        string $quadrant = 'C'
    ): string {
        $dom  = static::document($markup);
        $root = $dom->documentElement;
        if ($root === null || strtolower($root->localName) !== 'svg') {
            throw new CdnException('Root element is not svg');
        }

        $viewBox = static::viewBoxFromRoot($root);
        if ($viewBox === null) {
            $attrWidth  = static::parseLength($root->getAttribute('width'));
            $attrHeight = static::parseLength($root->getAttribute('height'));
            if ($attrWidth === null || $attrHeight === null || $attrWidth <= 0 || $attrHeight <= 0) {
                throw new CdnException('SVG has no viewBox or intrinsic size');
            }
            $root->setAttribute('viewBox', '0 0 ' . $attrWidth . ' ' . $attrHeight);
        }

        $root->setAttribute('width', (string) $width);
        $root->setAttribute('height', (string) $height);
        $root->setAttribute('preserveAspectRatio', static::preserveAspectRatio($method, $quadrant));

        $xml = $dom->saveXML();
        if ($xml === false) {
            throw new CdnException('Failed to serialise SVG');
        }

        return $xml;
    }

    /**
     * @throws CdnException
     */
    public static function transformFile(
        string $path,
        int $width,
        int $height,
        string $method,
        string $quadrant = 'C'
    ): string {
        $markup = @file_get_contents($path);
        if ($markup === false) {
            throw new CdnException('Unable to read SVG');
        }

        return static::transform($markup, $width, $height, $method, $quadrant);
    }

    /**
     * @throws CdnException
     */
    protected static function rootElement(string $markup): \DOMElement
    {
        $dom  = static::document($markup);
        $root = $dom->documentElement;
        if ($root === null || strtolower($root->localName) !== 'svg') {
            throw new CdnException('Root element is not svg');
        }

        return $root;
    }

    /**
     * @throws CdnException
     */
    protected static function document(string $markup): DOMDocument
    {
        if ($markup === '') {
            throw new CdnException('Malformed SVG');
        }

        // Billion-laughs / XXE live in ENTITY declarations. A public SVG 1.0/1.1
        // DOCTYPE with no internal subset is what Illustrator, Inkscape, and
        // Openclipart emit; LIBXML_NONET already prevents fetching that DTD.
        if (preg_match('/<!ENTITY\b/i', $markup)) {
            throw new CdnException('SVG contains an entity declaration');
        }

        if (preg_match('/<!DOCTYPE\b[^>]*\[/is', $markup)) {
            throw new CdnException('SVG contains a DTD internal subset');
        }

        $previous = libxml_use_internal_errors(true);
        try {
            $dom    = new DOMDocument();
            $loaded = $dom->loadXML($markup, LIBXML_NONET);
            if ($loaded === false || $dom->documentElement === null) {
                throw new CdnException('Malformed SVG');
            }

            return $dom;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * @return array{minX: float, minY: float, width: float, height: float}|null
     */
    protected static function viewBoxFromRoot(\DOMElement $root): ?array
    {
        $viewBox = trim($root->getAttribute('viewBox'));
        if ($viewBox === '') {
            return null;
        }

        $parts = preg_split('/[\s,]+/', $viewBox) ?: [];
        if (count($parts) !== 4) {
            return null;
        }

        $width  = (float) $parts[2];
        $height = (float) $parts[3];
        if ($width <= 0 || $height <= 0) {
            return null;
        }

        return [
            'minX'   => (float) $parts[0],
            'minY'   => (float) $parts[1],
            'width'  => $width,
            'height' => $height,
        ];
    }

    protected static function parseLength(string $value): ?float
    {
        $value = trim($value);
        if ($value === '' || str_ends_with($value, '%')) {
            return null;
        }

        if (!preg_match('/^([+-]?(?:\d+\.?\d*|\.\d+))(px|pt|pc|in|cm|mm)?$/i', $value, $matches)) {
            return null;
        }

        $number = (float) $matches[1];
        $unit   = strtolower($matches[2] ?? '');

        return match ($unit) {
            '', 'px' => $number,
            'pt'     => $number * (96 / 72),
            'pc'     => $number * 16,
            'in'     => $number * 96,
            'cm'     => $number * (96 / 2.54),
            'mm'     => $number * (96 / 25.4),
            default  => null,
        };
    }

    protected static function preserveAspectRatio(string $method, string $quadrant): string
    {
        $align = match (strtoupper($quadrant)) {
            'T'  => 'xMidYMin',
            'B'  => 'xMidYMax',
            'L'  => 'xMinYMid',
            'R'  => 'xMaxYMid',
            'TL' => 'xMinYMin',
            'TR' => 'xMaxYMin',
            'BL' => 'xMinYMax',
            'BR' => 'xMaxYMax',
            default => 'xMidYMid',
        };

        $meetOrSlice = strtoupper($method) === static::METHOD_CROP ? 'slice' : 'meet';

        return $align . ' ' . $meetOrSlice;
    }
}
