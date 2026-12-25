<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * dompdf's font metrics for a document with right-to-left letters: a text is
 * as wide as its joined letters are, so dompdf breaks a line where it has to.
 * Loaded by pg_pdf_rtl_prepare() (includes/fn/pdf_rtl.php) once dompdf is.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

class pg_pdf_rtl_metrics extends \Dompdf\FontMetrics
{
    /** @var array font => code => bool */
    private $supported = array();

    /**
     * Whether a font draws a character, as pg_pdf_rtl_join() asks for it.
     *
     * @param string $font
     * @return callable
     */
    public function pg_supports($font)
    {
        return function ($code) use ($font) {
            if (!isset($this->supported[$font][$code])) {
                $this->supported[$font][$code] = $this->getCanvas()->font_supports_char((string) $font, pg_pdf_rtl_text(array($code)));
            }

            return $this->supported[$font][$code];
        };
    }

    public function getTextWidth(string $text, $font, float $size, float $wordSpacing = 0.0, float $charSpacing = 0.0): float
    {
        if (pg_pdf_rtl_has($text)) {
            $text = pg_pdf_rtl_text(pg_pdf_rtl_join(pg_pdf_rtl_codes($text), $this->pg_supports($font)));

            if (preg_match('/[\x{620}-\x{6FF}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFC}]/u', $text)) {
                $charSpacing = 0.0;
            }
        }

        return parent::getTextWidth($text, $font, $size, $wordSpacing, $charSpacing);
    }

    /**
     * The font a text's right-to-left letters are drawn in: the first of the
     * families that holds them, upright where the slanted face has none, and
     * DejaVu Sans when no family does.
     *
     * @param array  $families
     * @param string $subtype
     * @param string $letter   one of the letters asked for
     * @return string|null
     */
    public function pg_font(array $families, $subtype, $letter)
    {
        $upright = (strpos($subtype, 'bold') !== false) ? 'bold' : 'normal';

        foreach (array_merge($families, array('DejaVu Sans')) as $family) {
            foreach (array($subtype, $upright) as $face) {
                $font = $this->getFont($family, $face);

                if (($font !== null) && $this->getCanvas()->font_supports_char($font, $letter)) {
                    return $font;
                }
            }
        }

        return null;
    }

    /**
     * The run a text begins with is drawn whole in the font of its
     * right-to-left letters. A character that font lacks counts by the one
     * drawn in its place, or dompdf would cut the word there and draw a box.
     */
    public function mapTextToFonts(string $text, array $fontFamilies, string $subtype = 'normal', int $count = -1, bool $returnSubstring = false): array
    {
        if ($returnSubstring || !preg_match('/[\x{5D0}-\x{5EA}\x{620}-\x{8FF}\x{FB1D}-\x{FDFF}\x{FE70}-\x{FEFC}]/u', $text, $letter, PREG_OFFSET_CAPTURE)) {
            return parent::mapTextToFonts($text, $fontFamilies, $subtype, $count, $returnSubstring);
        }

        $font = $this->pg_font($fontFamilies, $subtype, preg_match('/[\x{620}-\x{8FF}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFC}]/u', $text) ? "\u{0628}" : "\u{05D0}");

        if ($font === null) {
            return parent::mapTextToFonts($text, $fontFamilies, $subtype, $count, $returnSubstring);
        }

        $supports = $this->pg_supports($font);
        $codes = pg_pdf_rtl_codes($text);
        $length = 0;

        foreach ($codes as $code) {
            if (!$supports($code)) {
                $class = pg_pdf_rtl_class($code);
                $near = pg_pdf_rtl_nearest($code);

                // Signs that are not drawn need no glyph.
                if (($code >= 0x20) && ($near !== 0) && ($class !== 'BN') && (substr($class, -1) !== 'I') && ($code !== 0x61C) && (($near === $code) || !$supports($near))) {
                    break;
                }
            }

            $length++;
        }

        // What stands before a character no part of this font has.
        if ($length > 0) {
            return array(array('font' => $font, 'length' => ($length < count($codes)) ? $length : 0, 'text' => null));
        }

        return parent::mapTextToFonts($text, $fontFamilies, $subtype, $count, $returnSubstring);
    }
}
