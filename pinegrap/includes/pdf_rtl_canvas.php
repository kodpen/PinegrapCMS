<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The sheet a paper read from right to left is drawn on: dompdf lays the page
 * out from left to right, and everything it draws lands at the same distance
 * from the other edge. Places are turned round, not what stands there: a text
 * and a picture are drawn as they are. Taken by pg_pdf_rtl_prepare()
 * (includes/fn/pdf_rtl.php) once dompdf is loaded.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

class pg_pdf_rtl_canvas extends \Dompdf\Adapter\CPDF
{
    /** @var bool whether what is drawn now is a list item's sign */
    public $pg_list_number = false;

    /** @var bool a picture dompdf draws in place of another is placed already */
    private $placed = false;

    /**
     * Points as dompdf lists them, x and y in turn.
     *
     * @param float[] $points
     * @return float[]
     */
    private function pg_points(array $points)
    {
        for ($i = 0; $i < count($points); $i += 2) {
            $points[$i] = $this->_width - $points[$i];
        }

        return $points;
    }

    public function line($x1, $y1, $x2, $y2, $color, $width, $style = [], $cap = "butt")
    {
        parent::line($this->_width - $x1, $y1, $this->_width - $x2, $y2, $color, $width, $style, $cap);
    }

    public function arc($x, $y, $r1, $r2, $astart, $aend, $color, $width, $style = [], $cap = "butt")
    {
        parent::arc($this->_width - $x, $y, $r1, $r2, 180 - $aend, 180 - $astart, $color, $width, $style, $cap);
    }

    public function rectangle($x1, $y1, $w, $h, $color, $width, $style = [], $cap = "butt")
    {
        parent::rectangle($this->_width - $x1 - $w, $y1, $w, $h, $color, $width, $style, $cap);
    }

    public function filled_rectangle($x1, $y1, $w, $h, $color)
    {
        parent::filled_rectangle($this->_width - $x1 - $w, $y1, $w, $h, $color);
    }

    public function clipping_rectangle($x1, $y1, $w, $h)
    {
        parent::clipping_rectangle($this->_width - $x1 - $w, $y1, $w, $h);
    }

    public function clipping_roundrectangle($x1, $y1, $w, $h, $rTL, $rTR, $rBR, $rBL)
    {
        parent::clipping_roundrectangle($this->_width - $x1 - $w, $y1, $w, $h, $rTR, $rTL, $rBL, $rBR);
    }

    public function clipping_polygon(array $points): void
    {
        parent::clipping_polygon($this->pg_points($points));
    }

    public function polygon($points, $color, $width = null, $style = [], $fill = false)
    {
        parent::polygon($this->pg_points($points), $color, $width, $style, $fill);
    }

    public function circle($x, $y, $r, $color, $width = null, $style = [], $fill = false)
    {
        parent::circle($this->_width - $x, $y, $r, $color, $width, $style, $fill);
    }

    public function rotate($angle, $x, $y)
    {
        parent::rotate(-$angle, $this->_width - $x, $y);
    }

    public function skew($angle_x, $angle_y, $x, $y)
    {
        parent::skew(-$angle_x, -$angle_y, $this->_width - $x, $y);
    }

    public function scale($s_x, $s_y, $x, $y)
    {
        parent::scale($s_x, $s_y, $this->_width - $x, $y);
    }

    public function translate($t_x, $t_y)
    {
        parent::translate(-$t_x, $t_y);
    }

    public function transform($a, $b, $c, $d, $e, $f)
    {
        parent::transform($a, -$b, -$c, $d, $this->_width * (1 - $a) - $e, $f + $b * $this->_width);
    }

    public function image($img, $x, $y, $w, $h, $resolution = "normal")
    {
        $placed = $this->placed;
        $this->placed = true;
        parent::image($img, $placed ? $x : ($this->_width - $x - $w), $y, $w, $h, $resolution);
        $this->placed = $placed;
    }

    public function text($x, $y, $text, $font, $size, $color = [0, 0, 0], $word_space = 0.0, $char_space = 0.0, $angle = 0.0)
    {
        $x = $this->_width - $x - $this->get_text_width($text, $font, $size, $word_space, $char_space);

        // "1." of a list is read from the right as well: its point stands left.
        if ($this->pg_list_number && (substr($text, -1) === '.')) {
            $text = '.' . substr($text, 0, -1);
        }

        parent::text($x, $y, $text, $font, $size, $color, $word_space, $char_space, $angle);
    }

    public function add_link($url, $x, $y, $width, $height)
    {
        parent::add_link($url, $this->_width - $x - $width, $y, $width, $height);
    }
}
