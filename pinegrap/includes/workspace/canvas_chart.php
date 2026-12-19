<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a chart drawn by the server as a canvas operation (chart):
 * the agent gives the kind, the data and the words, and the drawing guide
 * (canvas_guide.php) decides the board, grid, type, colours and marks. The
 * chart is written as SVG and laid in as the svg operation does with layers
 * split, so every text is a text layer and every mark a layer a person moves
 * or recolours in the Design Canvas. A chart of one series takes the colour
 * of the channel it is drawn in, at a tone that reads on its board.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_guide.php');

/**
 * The limits of a chart's data. Pure.
 *
 * @return array
 */
function ws_canvas_chart_limits()
{
    return array('labels' => 60, 'label' => 40, 'title' => 120, 'line' => 160, 'value' => 1e15, 'slices' => 6);
}

/**
 * A #rrggbb colour in OKLab (L, a, b). Pure.
 *
 * @param string $hex
 * @return float[]
 */
function ws_canvas_chart_oklab($hex)
{
    $c = array();

    foreach (array(1, 3, 5) as $i) {
        $v = hexdec(substr($hex, $i, 2)) / 255;
        $c[] = ($v <= 0.04045) ? $v / 12.92 : pow(($v + 0.055) / 1.055, 2.4);
    }

    $l = pow(0.4122214708 * $c[0] + 0.5363325363 * $c[1] + 0.0514459929 * $c[2], 1 / 3);
    $m = pow(0.2119034982 * $c[0] + 0.6806995451 * $c[1] + 0.1073969566 * $c[2], 1 / 3);
    $s = pow(0.0883024619 * $c[0] + 0.2817188376 * $c[1] + 0.6299787005 * $c[2], 1 / 3);

    return array(
        0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s,
        1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s,
        0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s,
    );
}

/**
 * An OKLab colour as #rrggbb, clipped into sRGB. Pure.
 *
 * @param float[] $lab
 * @return string
 */
function ws_canvas_chart_hex($lab)
{
    $l = pow($lab[0] + 0.3963377774 * $lab[1] + 0.2158037573 * $lab[2], 3);
    $m = pow($lab[0] - 0.1055613458 * $lab[1] - 0.0638541728 * $lab[2], 3);
    $s = pow($lab[0] - 0.0894841775 * $lab[1] - 1.2914855480 * $lab[2], 3);
    $out = '#';

    foreach (array(
        4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
        -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
        -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
    ) as $v) {
        $v = max(0.0, min(1.0, $v));
        $v = ($v <= 0.0031308) ? 12.92 * $v : 1.055 * pow($v, 1 / 2.4) - 0.055;
        $out .= sprintf('%02x', (int) round($v * 255));
    }

    return $out;
}

/**
 * The WCAG contrast ratio of two #rrggbb colours. Pure.
 *
 * @param string $a
 * @param string $b
 * @return float
 */
function ws_canvas_chart_contrast($a, $b)
{
    $lum = function ($hex) {
        $c = array();

        foreach (array(1, 3, 5) as $i) {
            $v = hexdec(substr($hex, $i, 2)) / 255;
            $c[] = ($v <= 0.04045) ? $v / 12.92 : pow(($v + 0.055) / 1.055, 2.4);
        }

        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    };

    $x = $lum($a);
    $y = $lum($b);

    return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
}

/**
 * The colour of a one-series chart: the channel's colour where it reads as a
 * mark on the board (3:1), else its own hue lightened on a dark board or
 * darkened on a light one until it does, else the guide's first colour; the
 * guide's first colour too for no channel colour. Pure.
 *
 * @param string $channel #rrggbb, or '' for none
 * @param array  $palette a palette of ws_canvas_guide_values()
 * @return string
 */
function ws_canvas_chart_tone($channel, $palette)
{
    $board = $palette['background'];

    if (!is_string($channel) || !preg_match('/^#[0-9a-f]{6}$/', strtolower($channel))) {
        return $palette['series'][0];
    }

    $channel = strtolower($channel);

    if (ws_canvas_chart_contrast($channel, $board) >= 3) {
        return $channel;
    }

    $lab = ws_canvas_chart_oklab($channel);
    $step = (ws_canvas_chart_oklab($board)[0] < 0.5) ? 0.02 : -0.02;

    for ($i = 0; $i < 40; $i++) {
        $lab[0] += $step;

        if (($lab[0] <= 0) || ($lab[0] >= 1)) {
            break;
        }

        $hex = ws_canvas_chart_hex($lab);

        if (ws_canvas_chart_contrast($hex, $board) >= 3) {
            return $hex;
        }
    }

    return $palette['series'][0];
}

/**
 * The chart operation as the edit route and edit_canvas describe it. Pure.
 *
 * @return string
 */
function ws_canvas_chart_op_text()
{
    return 'chart (kind bar, stacked_bar, line, area, donut, sparkline or figure_tile; theme dark or light, light when left out; board card (the default), slide, square, portrait or story; title, subtitle and note; labels and values for one series, or series of up to five {name, values}, a value of 0 or more per label; highlight, the label (its text, or its place from 0) whose value is written, on a line or area beside or above its dot, the highest bar or the end of a line or area when left out; format en or tr for the numbers; a sparkline or a figure tile takes label, value and values, a tile also delta such as +12% and vs): the whole canvas drawn anew by the drawing guide (on a canvas of two scenes or more the open scene alone, fitted to the board it keeps and centred), every text a text layer and every mark its own layer. A chart of one series takes the channel\'s colour at a tone that reads on its board; send it again with changed data to redraw it.';
}

/**
 * The colour of a channel row for a one-series chart: its palette colour
 * (stored as its place, or given as #rrggbb), or '' when it has none.
 *
 * @param array $channel
 * @return string
 */
function ws_canvas_chart_channel_tone($channel)
{
    $color = $channel['color'] ?? 0;

    if (is_string($color) && preg_match('/^#[0-9a-f]{6}$/i', $color)) {
        return strtolower($color);
    }

    return (((int) $color > 0) && function_exists('ws_palette_hex')) ? ws_palette_hex((int) $color) : '';
}

/**
 * Checks a chart operation and fills in its defaults: the refusal code, or
 * the chart (kind, theme, board, words, labels, series, highlight). Pure.
 *
 * @param array $op
 * @return array error ('' or a code of ws_canvas_edit_error_text()), chart
 */
function ws_canvas_chart_check($op)
{
    $v = ws_canvas_guide_values();
    $max = ws_canvas_chart_limits();
    $fail = function ($error) {
        return array('error' => $error, 'chart' => null);
    };
    $text = function ($value, $limit) {
        // Control characters become a space; U+FFFE and U+FFFF, which XML does not allow, are left out so the drawing parses.
        return (is_string($value) && (mb_strlen(trim($value)) <= $limit)) ? trim(preg_replace(array('/[\x00-\x1f]+/u', '/[\x{fffe}\x{ffff}]+/u'), array(' ', ''), $value)) : null;
    };
    $numbers = function ($list) use ($max) {
        if (!is_array($list) || ($list === array()) || (array_values($list) !== $list)) {
            return null;
        }

        foreach ($list as $n) {
            if (!(is_int($n) || is_float($n)) || ($n < 0) || ($n > $max['value']) || is_nan((float) $n)) {
                return null;
            }
        }

        // Adding 0.0 turns -0 into 0, which PHP 7's number_format() would write as -0.
        return array_map(function ($n) {
            return (float) $n + 0.0;
        }, $list);
    };

    $kind = (string) ($op['kind'] ?? '');

    if (!in_array($kind, $v['kinds'], true)) {
        return $fail('chart_kind');
    }

    $chart = array('kind' => $kind, 'theme' => (string) ($op['theme'] ?? 'light'), 'format' => (string) ($op['format'] ?? 'en'));

    if (!in_array($chart['theme'], array('dark', 'light'), true) || !in_array($chart['format'], array('en', 'tr'), true)) {
        return $fail('chart_theme');
    }

    $boards = array_column($v['boards'], null, 'name');
    $own = array('figure_tile' => 'figure_tile', 'sparkline' => 'sparkline_strip');
    $board = isset($own[$kind]) ? $own[$kind] : (string) ($op['board'] ?? 'card');

    if (!isset($boards[$board]) || (isset($own[$kind]) && isset($op['board']) && ($op['board'] !== $own[$kind])) || (!isset($own[$kind]) && in_array($board, $own, true))) {
        return $fail('chart_board');
    }

    $chart['board'] = $boards[$board];

    foreach (array('title' => $max['title'], 'subtitle' => $max['line'], 'note' => $max['line'], 'label' => $max['line'], 'value' => $max['label'], 'delta' => $max['label'], 'vs' => $max['line']) as $key => $limit) {
        $chart[$key] = array_key_exists($key, $op) ? $text($op[$key], $limit) : '';

        if ($chart[$key] === null) {
            return $fail('chart_words');
        }
    }

    if (isset($own[$kind]) && (($chart['label'] === '') || ($chart['value'] === ''))) {
        return $fail('chart_words');
    }

    if (isset($own[$kind])) {
        $chart['values'] = array_key_exists('values', $op) ? $numbers($op['values']) : array();

        if (($chart['values'] === null) || (count($chart['values']) > $max['labels']) || (($kind === 'sparkline') && (count($chart['values']) < 2))) {
            return $fail('chart_data');
        }

        return array('error' => '', 'chart' => $chart);
    }

    if ($chart['title'] === '') {
        return $fail('chart_words');
    }

    $labels = $op['labels'] ?? null;

    if (!is_array($labels) || ($labels === array()) || (array_values($labels) !== $labels) || (count($labels) > $max['labels'])) {
        return $fail('chart_data');
    }

    foreach ($labels as $i => $label) {
        $labels[$i] = (is_string($label) || is_int($label)) ? $text((string) $label, $max['label']) : null;

        if ($labels[$i] === null) {
            return $fail('chart_data');
        }
    }

    $series = $op['series'] ?? (array_key_exists('values', $op) ? array(array('name' => '', 'values' => $op['values'])) : null);

    if (!is_array($series) || ($series === array()) || (array_values($series) !== $series) || (count($series) > $v['marks']['series_max'])) {
        return $fail('chart_data');
    }

    foreach ($series as $j => $one) {
        $values = is_array($one) ? $numbers($one['values'] ?? null) : null;
        $name = is_array($one) ? $text((string) ($one['name'] ?? ''), $max['label']) : null;

        if (($values === null) || ($name === null) || (count($values) !== count($labels))) {
            return $fail('chart_data');
        }

        $series[$j] = array('name' => $name, 'values' => $values);
    }

    if ((($kind === 'donut') || ($kind === 'area')) && (count($series) !== 1)) {
        return $fail('chart_data');
    }

    if (($kind === 'donut') && ((count($labels) > $max['slices']) || (array_sum($series[0]['values']) <= 0))) {
        return $fail('chart_data');
    }

    if (in_array($kind, array('line', 'area'), true) && (count($labels) < 2)) {
        return $fail('chart_data');
    }

    $highlight = $op['highlight'] ?? null;

    // A highlight is the label's place, or the label itself as the operation describes it.
    if (is_string($highlight)) {
        $found = array_search(trim($highlight), $labels, true);
        $highlight = ($found === false) ? -1 : $found;
    }

    if (($highlight !== null) && (!is_int($highlight) || ($highlight < 0) || ($highlight >= count($labels)))) {
        return $fail('chart_data');
    }

    $chart['labels'] = $labels;
    $chart['series'] = $series;
    $chart['highlight'] = $highlight;

    return array('error' => '', 'chart' => $chart);
}

/**
 * A number as the chart writes it: whole below 10,000, else with one
 * suffix per step of a thousand (en K, M, B, T; tr B, Mn, Mr, Tn) and one
 * decimal; below one with two significant figures. An axis gives the
 * decimals of its step, so every label below 10,000 is written exactly;
 * above it an axis label keeps up to two decimals, so it stays on its
 * gridline. Pure.
 *
 * @param float    $n
 * @param string   $format   en or tr
 * @param int|null $decimals the axis step's decimals, null for a value
 * @return string
 */
function ws_canvas_chart_number($n, $format, $decimals = null)
{
    $tr = ($format === 'tr');

    if (($decimals !== null) && ($n < 10000)) {
        return ($n == 0) ? '0' : number_format($n, $decimals, $tr ? ',' : '.', $tr ? '.' : ',');
    }

    // Below one, two significant figures, so a rate such as 0.012 is not written 0.0.
    if (($n > 0) && ($n < 1) && (round($n, 1 - (int) floor(log10($n))) < 1)) {
        $n = round($n, 1 - (int) floor(log10($n)));
        $decimals = 1;

        while (($decimals < 15) && (abs(round($n, $decimals) - $n) > 1e-12)) {
            $decimals++;
        }

        return number_format($n, $decimals, $tr ? ',' : '.', $tr ? '.' : ',');
    }

    if (round($n, 1) >= 10000) {
        // One suffix per step of a thousand; a value that rounds to 1,000 of a step is written in the next.
        $suffixes = $tr ? array(' B', ' Mn', ' Mr', ' Tn') : array('K', 'M', 'B', 'T');
        $most = ($decimals === null) ? 1 : 2;
        $step = 0;
        $v = round($n / 1000, $most);

        while (($v >= 1000) && ($step < 3)) {
            $step++;
            $v = round($n / pow(1000, $step + 1), $most);
        }

        $places = 0;

        while (($places < $most) && (abs(round($v, $places) - $v) > 1e-9)) {
            $places++;
        }

        return number_format($v, $places, $tr ? ',' : '.', $tr ? '.' : ',') . $suffixes[$step];
    }

    $decimals = (floor(round($n, 1)) == round($n, 1)) ? 0 : 1;

    return number_format($n, $decimals, $tr ? ',' : '.', $tr ? '.' : ',');
}

/**
 * The step of a value axis for a top value: 1, 2, 2.5 or 5 times a power of
 * ten, so the axis has at most the guide's most steps. Pure.
 *
 * @param float $max
 * @param int   $steps
 * @return float
 */
function ws_canvas_chart_step($max, $steps)
{
    if ($max <= 0) {
        return 1.0;
    }

    $unit = pow(10, floor(log10($max / $steps)));

    foreach (array(1, 2, 2.5, 5, 10) as $m) {
        if ($max / ($unit * $m) <= $steps) {
            return $unit * $m;
        }
    }

    return $unit * 10;
}

/**
 * The chart's drawing as SVG and the board's colour, by the guide. Pure.
 *
 * @param array  $chart   ws_canvas_chart_check()'s chart
 * @param string $channel the channel's colour, '' for none
 * @return array svg, background
 */
function ws_canvas_chart_svg($chart, $channel = '')
{
    $v = ws_canvas_guide_values();
    $p = $v['palettes'][$chart['theme']];
    $kind = $chart['kind'];
    $w = $chart['board']['width'];
    $h = $chart['board']['height'];
    $own = in_array($kind, array('figure_tile', 'sparkline'), true);
    $scale = $own ? 1 : min($w, $h) / $v['scale_base'];
    $bw = round($w / $scale, 2);
    $bh = round($h / $scale, 2);
    $one = $own || ($kind === 'area') || ((count($chart['series'] ?? array()) === 1) && ($kind !== 'donut'));
    $colours = $one ? array(ws_canvas_chart_tone($channel, $p)) : $p['series'];
    $d = new WsCanvasChartDraw($v, $p, $chart['format']);

    if ($own) {
        $d->{$kind === 'figure_tile' ? 'tile' : 'sparkline'}($chart, $bw, $bh, $colours[0]);
    } elseif ($kind === 'donut') {
        $d->donut($chart, $bw, $bh);
    } elseif (($kind === 'line') || ($kind === 'area')) {
        $d->line($chart, $bw, $bh, $colours, $kind === 'area');
    } else {
        $d->bars($chart, $bw, $bh, $colours, $kind === 'stacked_bar');
    }

    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $w . '" height="' . $h . '" viewBox="0 0 ' . $bw . ' ' . $bh . '">' . implode('', $d->parts) . '</svg>';

    return array('svg' => $svg, 'background' => $p['background']);
}

/**
 * The marks of a chart, each a top-level element with an id so the split
 * names its layer. Pure.
 */
class WsCanvasChartDraw
{
    public $parts = array();
    private $v;
    private $p;
    private $format;
    private $ids = array();
    private $note = array();

    public function __construct($v, $p, $format)
    {
        $this->v = $v;
        $this->p = $p;
        $this->format = $format;
    }

    private function id($name)
    {
        $this->ids[$name] = ($this->ids[$name] ?? 0) + 1;

        return ($this->ids[$name] > 1) ? $name . '-' . $this->ids[$name] : $name;
    }

    private function n($x)
    {
        return (string) round($x, 2);
    }

    // A text; words given as lines are written one tspan a line, which the split keeps as one text layer.
    public function text($name, $x, $y, $words, $role, $colour = null, $anchor = '', $size = null)
    {
        $t = $this->v['type'][$role];
        $esc = function ($words) {
            return htmlspecialchars($words, ENT_QUOTES | ENT_XML1, 'UTF-8');
        };
        $body = $esc(is_array($words) ? $words[0] : $words);

        if (is_array($words) && (count($words) > 1)) {
            $body = '';

            foreach ($words as $i => $line) {
                $body .= '<tspan x="' . $this->n($x) . '"' . ($i ? ' dy="' . $this->step($size ?: $t['size']) . '"' : '') . '>' . $esc($line) . '</tspan>';
            }
        }

        $this->parts[] = '<text id="' . $this->id($name) . '" x="' . $this->n($x) . '" y="' . $this->n($y) . '" font-family="Inter" font-size="' . ($size ?: $t['size']) . '" font-weight="' . $t['weight'] . '" fill="' . ($colour ?: $this->p[$t['ink']]) . '"'
            . (($anchor !== '') ? ' text-anchor="' . $anchor . '"' : '') . '>' . $body . '</text>';
    }

    // The distance between two lines of a text of this size.
    private function step($size)
    {
        return (int) round($size * 1.25);
    }

    // The length of words in narrow characters of the guide's rough width (0.56 em): a wide character (East Asian
    // Wide or Fullwidth: CJK, kana, hangul, fullwidth forms, most emoji) is about 1 em and counts as two.
    private function units($words)
    {
        return mb_strlen($words) + (int) preg_match_all('/[\x{1100}-\x{115F}\x{231A}\x{231B}\x{2E80}-\x{303E}\x{3041}-\x{33FF}\x{3400}-\x{4DBF}\x{4E00}-\x{9FFF}\x{A000}-\x{A4CF}\x{A960}-\x{A97F}\x{AC00}-\x{D7A3}\x{F900}-\x{FAFF}\x{FE10}-\x{FE19}\x{FE30}-\x{FE6F}\x{FF00}-\x{FF60}\x{FFE0}-\x{FFE6}\x{1F300}-\x{1F64F}\x{1F900}-\x{1F9FF}\x{20000}-\x{3FFFD}]/u', $words);
    }

    // The width of words by the guide's rough width of a character.
    private function wide($words, $size)
    {
        return $this->units($words) * $size * 0.56;
    }

    // The longest start of the words no longer than so many narrow characters.
    private function take($words, $most)
    {
        $n = min(mb_strlen($words), max(0, $most));

        while (($n > 0) && ($this->units(mb_substr($words, 0, $n)) > $most)) {
            $n--;
        }

        return mb_substr($words, 0, $n);
    }

    // Words cut into lines no wider than the room: at spaces, and a word wider than a line at a letter.
    private function wrap($words, $size, $room)
    {
        $most = max(1, (int) floor($room / ($size * 0.56)));
        $lines = array();
        $line = '';

        foreach (preg_split('/ +/u', $words) as $word) {
            while ($this->units($word) > $most) {
                if ($line !== '') {
                    $lines[] = $line;
                    $line = '';
                }

                // A line of one narrow character's room still takes one wide character, so the cut always moves on.
                $piece = $this->take($word, $most);
                $piece = ($piece === '') ? mb_substr($word, 0, 1) : $piece;
                $lines[] = $piece;
                $word = mb_substr($word, mb_strlen($piece));
            }

            $joined = ($line === '') ? $word : $line . ' ' . $word;

            if (($line !== '') && ($this->units($joined) > $most)) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $joined;
            }
        }

        if (($line !== '') || !$lines) {
            $lines[] = $line;
        }

        return $lines;
    }

    // Words and the size to write them in so they fit the room: smaller down to the least size, then cut with an ellipsis.
    private function fit($words, $role, $room, $least)
    {
        $size = $this->v['type'][$role]['size'];

        if ($this->wide($words, $size) > $room + 0.01) {
            $size = max($least, min($size, (int) floor($room / ($this->units($words) * 0.56))));
        }

        if ($this->wide($words, $size) > $room + 0.01) {
            $words = rtrim($this->take($words, (int) floor($room / ($size * 0.56)) - 1)) . "\u{2026}";
        }

        return array($words, $size);
    }

    private function rect($name, $x, $y, $w, $h, $fill)
    {
        $this->parts[] = '<rect id="' . $this->id($name) . '" x="' . $this->n($x) . '" y="' . $this->n($y) . '" width="' . $this->n($w) . '" height="' . $this->n(max(0, $h)) . '" fill="' . $fill . '"/>';
    }

    private function path($name, $d, $fill, $stroke = '', $width = 0)
    {
        $this->parts[] = '<path id="' . $this->id($name) . '" d="' . $d . '" fill="' . $fill . '"'
            . (($stroke !== '') ? ' stroke="' . $stroke . '" stroke-width="' . ($width ?: $this->v['marks']['line']) . '" stroke-linejoin="round" stroke-linecap="round"' : '') . '/>';
    }

    // The place of the label whose value a bar, line or area chart writes: the highlight, or the kind's own default
    // (the highest bar, the end of a line) when the chart has none.
    private function marked($chart, $fallback)
    {
        return ($chart['highlight'] !== null) ? $chart['highlight'] : $fallback;
    }

    private function dot($name, $x, $y, $colour)
    {
        $m = $this->v['marks'];
        $this->parts[] = '<circle id="' . $this->id($name . '-ring') . '" cx="' . $this->n($x) . '" cy="' . $this->n($y) . '" r="' . ($m['dot'] + $m['ring']) . '" fill="' . $this->p['background'] . '"/>';
        $this->parts[] = '<circle id="' . $this->id($name) . '" cx="' . $this->n($x) . '" cy="' . $this->n($y) . '" r="' . $m['dot'] . '" fill="' . $colour . '"/>';
    }

    // The background mixed with a colour by the guide's area share, as one solid colour.
    private function wash($colour)
    {
        $t = $this->v['marks']['area_mix'] / 100;
        $out = '#';

        for ($i = 1; $i < 7; $i += 2) {
            $out .= sprintf('%02x', (int) round(hexdec(substr($colour, $i, 2)) * $t + hexdec(substr($this->p['background'], $i, 2)) * (1 - $t)));
        }

        return $out;
    }

    // Title, subtitle, legend and note; the top of the plot. When the wrapped words would leave the plot less than
    // $least between its top and bottom (by default 30% of the board, at least 200), the longest of the note,
    // subtitle and title loses its last line, the one kept ending with an ellipsis, until the plot has its room.
    private function head($chart, $w, $h, $legend, $least = null)
    {
        $g = $this->v['grid'];
        $s = $this->v['spacing'];
        $t = $this->v['type'];
        $m = $g['margin'];
        $least = ($least === null) ? max(200, $h * 0.3) : $least;
        $room = $w - 2 * $m;
        $parts = array(
            'title'    => $this->wrap($chart['title'], $t['title']['size'], $room),
            'subtitle' => ($chart['subtitle'] !== '') ? $this->wrap($chart['subtitle'], $t['subtitle']['size'], $room) : array(),
            'note'     => ($chart['note'] !== '') ? $this->wrap($chart['note'], $t['note']['size'], $room) : array(),
        );
        $full = $parts;

        // The legend's entries by row: an entry that would reach past the board starts the next row.
        $at = array();
        $x = $m;
        $row = 0;

        foreach ($legend as $i => $entry) {
            $width = 24 + $this->wide($entry[0], $t['label']['size']);

            if (($x > $m) && ($x + $width > $w - $m)) {
                $x = $m;
                $row++;
            }

            $at[$i] = array($x, $row);
            $x += $width + $g['gutter'];
        }

        $rise = $t['label']['size'] + $s['steps'][1];
        $top = function ($parts) use ($m, $s, $t, $legend, $row, $rise) {
            $y = $m + $t['title']['size'] * 0.8 + (count($parts['title']) - 1) * $this->step($t['title']['size']);

            if ($parts['subtitle']) {
                $y += $s['title_subtitle'] + round($t['subtitle']['size'] * 1.3) + (count($parts['subtitle']) - 1) * $this->step($t['subtitle']['size']);
            }

            return $y + ($legend ? $s['subtitle_legend'] + $t['label']['size'] + $row * $rise : 0) + $s['legend_plot'];
        };

        while (true) {
            $this->note = $parts['note'];

            if ($this->bottom($chart, $h) - $top($parts) >= $least) {
                break;
            }

            $cut = null;

            foreach (array('note', 'subtitle', 'title') as $name) {
                if ((count($parts[$name]) > 1) && (($cut === null) || (count($parts[$name]) > count($parts[$cut])))) {
                    $cut = $name;
                }
            }

            if ($cut === null) {
                break;
            }

            array_pop($parts[$cut]);
        }

        foreach ($parts as $name => $lines) {
            if (count($lines) < count($full[$name])) {
                $most = max(1, (int) floor($room / ($t[$name]['size'] * 0.56)));
                $last = count($lines) - 1;
                $parts[$name][$last] = rtrim($this->take($lines[$last], $most - 1)) . "\u{2026}";
            }
        }

        $this->note = $parts['note'];
        $y = $m + $t['title']['size'] * 0.8;
        $this->text('title', $m, $y, $parts['title'], 'title');
        $y += (count($parts['title']) - 1) * $this->step($t['title']['size']);

        if ($parts['subtitle']) {
            $y += $s['title_subtitle'] + round($t['subtitle']['size'] * 1.3);
            $this->text('subtitle', $m, $y, $parts['subtitle'], 'subtitle');
        }

        if ($legend) {
            $y = $top($parts) - $s['legend_plot'] - $row * $rise;

            foreach ($legend as $i => $entry) {
                $ly = $y + $at[$i][1] * $rise;
                $this->rect('legend-key', $at[$i][0], $ly - 15, 16, 16, $entry[1]);
                $this->text('legend', $at[$i][0] + 24, $ly, $entry[0], 'label');
            }
        }

        if ($this->note) {
            $this->text('note', $m, $h - $m - (count($this->note) - 1) * $this->step($t['note']['size']), $this->note, 'note');
        }

        return $top($parts);
    }

    // The bottom of the plot: above the axis labels and the note.
    private function bottom($chart, $h)
    {
        $m = $this->v['grid']['margin'];

        $size = $this->v['type']['note']['size'];

        return $h - $m - $this->v['type']['axis']['size'] - 14 - ($this->note ? $size + $this->v['spacing']['plot_note'] + (count($this->note) - 1) * $this->step($size) : 0);
    }

    // Where each label under the plot is written, null for one left out: every so many by the widest label and the
    // room between two, always the last; a label that would reach past the board is moved in, and the labels
    // next to it are thinned by that much more so none overlap.
    private function under($labels, $xs, $w, $least = 1)
    {
        $n = count($labels);
        $m = $this->v['grid']['margin'];
        $size = $this->v['type']['axis']['size'];
        $at = array();

        foreach ($labels as $i => $label) {
            $half = $this->wide($label, $size) / 2;
            $at[$i] = min(max($xs[$i], $m + $half), $w - $m - $half);
        }

        $widest = max(array_map(function ($label) {
            return $this->units($label);
        }, $labels)) * $size * 0.56;
        $shift = max(abs($at[0] - $xs[0]), abs($at[$n - 1] - $xs[$n - 1]));
        $room = ($n > 1) ? $xs[1] - $xs[0] : 1e9;
        $every = max($least, (int) ceil(($widest + 12 + $shift) / max($room, 1e-9)));

        foreach ($at as $i => $x) {
            if (($i !== $n - 1) && (($i % $every !== 0) || ($n - 1 - $i < $every))) {
                $at[$i] = null;
            }
        }

        return $at;
    }

    // Gridlines and value labels; returns the top value of the axis.
    private function axis($x0, $x1, $top, $bot, $max)
    {
        $m = $this->v['marks'];
        // A chart of zeros counts up to one, so its gridlines do not all read 0.
        $zeros = ($max <= 0);
        $max = $zeros ? 1.0 : $max;
        $step = ws_canvas_chart_step($max, $m['ticks_max']);
        $n = max(1, (int) ceil($max / $step - 1e-9));
        $decimals = 0;

        while (($decimals < 6) && (abs($step * pow(10, $decimals) - round($step * pow(10, $decimals))) > 1e-6)) {
            $decimals++;
        }

        // The largest value carries its label above it: leave a step free when it would end near the top gridline.
        if (!$zeros && ($max > $step * ($n - 0.25))) {
            $n++;
        }

        for ($i = 0; $i <= $n; $i++) {
            $y = $bot - ($bot - $top) * $i / $n;
            $this->rect($i ? 'grid' : 'baseline', $x0, $i ? $y : $y - $m['baseline'] / 2, $x1 - $x0, $i ? $m['grid'] : $m['baseline'], $i ? $this->p['grid'] : $this->p['baseline']);
            $this->text('axis', $x0 - 14, $y + 6, ws_canvas_chart_number($step * $i, $this->format, $decimals), 'axis', null, 'end');
        }

        return $step * $n;
    }

    public function bars($chart, $w, $h, $colours, $stacked)
    {
        $g = $this->v['grid'];
        $mk = $this->v['marks'];
        $legend = array();

        foreach ($chart['series'] as $j => $one) {
            if (count($chart['series']) > 1) {
                $legend[] = array($one['name'], $colours[$j]);
            }
        }

        $top = $this->head($chart, $w, $h, $legend);
        $bot = $this->bottom($chart, $h);
        $x0 = $g['margin'] + $g['axis_gutter'];
        $x1 = $w - $g['margin'];
        $count = count($chart['labels']);
        $totals = array();

        for ($i = 0; $i < $count; $i++) {
            $totals[$i] = 0;

            foreach ($chart['series'] as $one) {
                $totals[$i] = $stacked ? $totals[$i] + $one['values'][$i] : max($totals[$i], $one['values'][$i]);
            }
        }

        $peak = $this->axis($x0, $x1, $top, $bot, max($totals));
        $y = function ($value) use ($top, $bot, $peak) {
            return $bot - ($bot - $top) * $value / $peak;
        };
        $band = ($x1 - $x0) / $count;
        $k = $stacked ? 1 : count($chart['series']);
        $bw = min($mk['bar_max'], $band * $mk['bar_band'] / 100 / $k);
        $r = min($mk['bar_radius'], $bw / 2);
        $mark = $this->marked($chart, array_search(max($totals), $totals));
        $xs = array();

        for ($i = 0; $i < $count; $i++) {
            $xs[] = $x0 + $band * ($i + 0.5);
        }

        $under = $this->under($chart['labels'], $xs, $w);

        for ($i = 0; $i < $count; $i++) {
            $cx = $x0 + $band * ($i + 0.5);
            $acc = 0;
            $last = count($chart['series']) - 1;

            foreach ($chart['series'] as $j => $one) {
                $x = $stacked ? $cx - $bw / 2 : $cx - ($k * $bw + ($k - 1) * $mk['group_gap']) / 2 + $j * ($bw + $mk['group_gap']);
                $gap = ($stacked && $j) ? $mk['stack_gap'] : 0;
                $y0 = $y($acc) - $gap;
                $y1 = $y($acc + $one['values'][$i]);

                if ($y0 - $y1 > 0.5) {
                    if (!$stacked || ($j === $last)) {
                        $rr = min($r, ($y0 - $y1) / 2);
                        $this->path('bar', 'M' . $this->n($x) . ' ' . $this->n($y0) . 'V' . $this->n($y1 + $rr) . 'Q' . $this->n($x) . ' ' . $this->n($y1) . ' ' . $this->n($x + $rr) . ' ' . $this->n($y1)
                            . 'H' . $this->n($x + $bw - $rr) . 'Q' . $this->n($x + $bw) . ' ' . $this->n($y1) . ' ' . $this->n($x + $bw) . ' ' . $this->n($y1 + $rr) . 'V' . $this->n($y0) . 'Z', $colours[$j]);
                    } else {
                        $this->rect('bar', $x, $y1, $bw, $y0 - $y1, $colours[$j]);
                    }
                }

                if ($stacked) {
                    $acc += $one['values'][$i];
                }
            }

            if ($under[$i] !== null) {
                $this->text('label', $under[$i], $bot + 32, $chart['labels'][$i], 'axis', null, 'middle');
            }

            if ($i === $mark) {
                $this->text('value', $cx, $y($totals[$i]) - 14, ws_canvas_chart_number($totals[$i], $this->format), 'label', $this->p['ink'], 'middle');
            }
        }
    }

    public function line($chart, $w, $h, $colours, $area)
    {
        $g = $this->v['grid'];
        $legend = array();

        foreach ($chart['series'] as $j => $one) {
            if (count($chart['series']) > 1) {
                $legend[] = array($one['name'], $colours[$j]);
            }
        }

        $top = $this->head($chart, $w, $h, $legend);
        $bot = $this->bottom($chart, $h);
        $x0 = $g['margin'] + $g['axis_gutter'];
        $x1 = $w - $g['margin'] - 90;
        $max = 0;

        foreach ($chart['series'] as $one) {
            $max = max($max, max($one['values']));
        }

        $peak = $this->axis($x0, $x1, $top, $bot, $max);
        $n = count($chart['labels']);
        $X = function ($i) use ($x0, $x1, $n) {
            return $x0 + 12 + ($x1 - $x0 - 24) * $i / ($n - 1);
        };
        $Y = function ($value) use ($top, $bot, $peak) {
            return $bot - ($bot - $top) * $value / $peak;
        };
        $under = $this->under($chart['labels'], array_map($X, range(0, $n - 1)), $w, max(1, (int) ceil($n / 12)));
        $mark = $this->marked($chart, $n - 1);

        foreach ($under as $i => $x) {
            if ($x !== null) {
                $this->text('label', $x, $bot + 32, $chart['labels'][$i], 'axis', null, 'middle');
            }
        }

        foreach ($chart['series'] as $j => $one) {
            $d = '';

            foreach ($one['values'] as $i => $value) {
                $d .= ($i ? 'L' : 'M') . $this->n($X($i)) . ' ' . $this->n($Y($value));
            }

            if ($area) {
                $this->path('area', $d . 'L' . $this->n($X($n - 1)) . ' ' . $this->n($bot) . 'L' . $this->n($X(0)) . ' ' . $this->n($bot) . 'Z', $this->wash($colours[$j]));
            }

            $this->path('line', $d, 'none', $colours[$j]);
            $value = $one['values'][$mark];
            $words = ws_canvas_chart_number($value, $this->format);

            // The end's value sits beside its dot in the room kept right of the plot; any other point's sits above
            // its dot, as a bar's value sits above its bar.
            if ($mark === $n - 1) {
                $this->dot('end', $X($mark), $Y($value), $colours[$j]);
                $this->text('value', $X($mark) + 18, $Y($value) + 7, $words, 'label', $this->p['ink']);
            } else {
                $this->dot('mark', $X($mark), $Y($value), $colours[$j]);
                $this->text('value', $X($mark), $Y($value) - $this->v['marks']['dot'] - $this->v['marks']['ring'] - 10, $words, 'label', $this->p['ink'], 'middle');
            }
        }
    }

    public function donut($chart, $w, $h)
    {
        $mk = $this->v['marks'];
        $g = $this->v['grid'];
        $values = $chart['series'][0]['values'];
        $total = array_sum($values);
        $wide = ($w >= 1000);
        $R = $mk['donut_outer'];
        $r = $mk['donut_inner'];
        $figure = null;
        $columns = 1;
        $pitch = 64;
        $rows = count($values);
        $under = $this->v['type']['axis']['size'] + 14;
        // The head leaves room for half the donut's radius at least: beside a wide board's legend, which needs its
        // own height, or under a narrow board's legend once that takes two columns.
        $least = $wide ? 2 * max($R / 2, ($rows - 1) * 32 + 16) - $under : 64 + ((int) ceil($rows / (($rows > 3) ? 2 : 1)) - 1) * (($rows > 3) ? 56 : 64) + $R - $under;
        $top = $this->head($chart, $w, $h, array(), $least);
        $room = $this->bottom($chart, $h) + $under - $top;

        // Under the donut on a narrow board: two legend columns, then a smaller donut, when one column runs past the plot.
        if (!$wide) {
            if (2 * $R + 64 + ($rows - 1) * $pitch > $room) {
                $columns = 2;
                $pitch = 56;
                $rows = (int) ceil($rows / 2);
            }

        }

        // A smaller donut when the room left under the head is short of it; never below a quarter of its size, so a
        // radius or the total's size is never 0 or negative.
        $fit = max($R / 4, $wide ? $room / 2 : ($room - 64 - ($rows - 1) * $pitch) / 2);

        if ($fit < $R) {
            $r = round($r * $fit / $R, 2);
            $figure = (int) round($this->v['type']['figure']['size'] * $fit / $R);
            $R = round($fit, 2);
        }

        $cx = $wide ? $g['margin'] + $R + 90 : $w / 2;
        $cy = $wide ? max($top + $R, min(($top + $h) / 2, $top + $room - $R)) : $top + $R;
        $a = -M_PI / 2;
        $colour = function ($i) {
            return ($i < count($this->p['series'])) ? $this->p['series'][$i] : $this->p['other'];
        };
        $point = function ($rad, $ang) use ($cx, $cy) {
            return $this->n($cx + $rad * cos($ang)) . ' ' . $this->n($cy + $rad * sin($ang));
        };

        foreach ($values as $i => $value) {
            if ($value <= 0) {
                continue;
            }

            $b = $a + 2 * M_PI * $value / $total;

            if ($b - $a >= 2 * M_PI - 1e-6) {
                $b = $a + 2 * M_PI - 0.0001;
            }

            // The gap between slices, never more than a quarter of a thin slice's inner arc so its arcs keep running forward.
            $gap = (count(array_filter($values)) > 1) ? min(0.012, ($b - $a) * $r / $R / 4) : 0;
            $inner = $gap * $R / $r;

            // Each arc's large flag by the turn it draws once the gap is taken off.
            $this->path('slice', 'M' . $point($R, $a + $gap) . 'A' . $R . ' ' . $R . ' 0 ' . ((($b - $a - 2 * $gap) > M_PI) ? 1 : 0) . ' 1 ' . $point($R, $b - $gap)
                . 'L' . $point($r, $b - $inner) . 'A' . $r . ' ' . $r . ' 0 ' . ((($b - $a - 2 * $inner) > M_PI) ? 1 : 0) . ' 0 ' . $point($r, $a + $inner) . 'Z', $colour($i));
            $a = $b;
        }

        $this->text('total', $cx, $cy + 20 * (($figure ?: $this->v['type']['figure']['size']) / $this->v['type']['figure']['size']), ws_canvas_chart_number($total, $this->format), 'figure', null, 'middle', $figure);

        $span = ($w - 2 * $g['margin'] - ($columns - 1) * $g['gutter']) / $columns;
        $ly = $wide ? $cy - (count($values) - 1) * 32 : $cy + $R + 64;

        $at = array();
        $cuts = array();

        foreach ($values as $i => $value) {
            $column = (int) floor($i / $rows);
            $lx = $wide ? $cx + $R + 110 : $g['margin'] + $column * ($span + $g['gutter']);
            $rx = $wide ? $w - $g['margin'] : $lx + $span;
            $count = ws_canvas_chart_number($value, $this->format);
            $cx2 = $rx - (($columns > 1) ? 80 : 100);
            // The label is cut with an ellipsis where it would run into its count.
            $room = $cx2 - $this->wide($count, $this->v['type']['axis']['size']) - 12 - ($lx + 32);
            $at[$i] = array($lx, $rx, $ly + ($i % $rows) * $pitch, $count, $cx2, $room);
            $cuts[$i] = $this->fit($chart['labels'][$i], 'label', $room, $this->v['type']['label']['size'])[0];
        }

        $cuts = $this->apart($chart['labels'], $cuts, $at);

        foreach ($values as $i => $value) {
            list($lx, $rx, $y, $count, $cx2) = $at[$i];
            $this->rect('legend-key', $lx, $y - 16, 18, 18, $colour($i));
            $this->text('legend', $lx + 32, $y, $cuts[$i], 'label', $this->p['ink']);
            $this->text('legend-share', $rx, $y, round($value / $total * 100) . ' %', 'label', $this->p['ink'], 'end');
            $this->text('legend-count', $cx2, $y, $count, 'axis', null, 'end');
        }
    }

    // Cut legend labels that would read the same though their words differ keep the part that tells them apart:
    // the start they share is shortened, an ellipsis stands for the rest of it, and the words from where they
    // first differ follow, cut again with an ellipsis when they do not fit.
    private function apart($labels, $cuts, $at)
    {
        $size = $this->v['type']['label']['size'];
        $groups = array();

        foreach ($cuts as $i => $cut) {
            $groups[$cut][] = $i;
        }

        foreach ($groups as $same) {
            $words = array_values(array_unique(array_map(function ($i) use ($labels) {
                return $labels[$i];
            }, $same)));

            if (count($words) < 2) {
                continue;
            }

            // The characters every label of the group starts with.
            $shared = mb_strlen($words[0]);

            foreach ($words as $one) {
                $n = 0;

                while (($n < $shared) && ($n < mb_strlen($one)) && (mb_substr($one, $n, 1) === mb_substr($words[0], $n, 1))) {
                    $n++;
                }

                $shared = $n;
            }

            foreach ($same as $i) {
                $most = (int) floor($at[$i][5] / ($size * 0.56)) - 1;
                $head = rtrim($this->take($labels[$i], min($shared, (int) floor($most / 3))));
                $rest = ltrim(mb_substr($labels[$i], $shared));
                $left = $most - $this->units($head);
                $tail = ($this->units($rest) <= $left) ? $rest : rtrim($this->take($rest, $left - 1)) . "\u{2026}";
                $cuts[$i] = $head . "\u{2026}" . $tail;
            }
        }

        return $cuts;
    }

    private function trend($values, $x, $y, $w, $h, $colour)
    {
        $n = count($values);

        if ($n < 2) {
            return;
        }

        $hi = max($values);
        $lo = min($values);
        $d = '';

        foreach ($values as $i => $value) {
            $d .= ($i ? 'L' : 'M') . $this->n($x + $w * $i / ($n - 1)) . ' ' . $this->n($y + $h - $h * ($value - $lo) / (($hi - $lo) ?: 1));
        }

        $this->path('trend-area', $d . 'L' . $this->n($x + $w) . ' ' . $this->n($y + $h) . 'L' . $this->n($x) . ' ' . $this->n($y + $h) . 'Z', $this->wash($colour));
        $this->path('trend', $d, 'none', $colour, $this->v['marks']['trend_line']);
        $last = $values[$n - 1];
        $this->dot('trend-end', $x + $w, $y + $h - $h * ($last - $lo) / (($hi - $lo) ?: 1), $colour);
    }

    public function tile($chart, $w, $h, $colour)
    {
        $label = $this->fit($chart['label'], 'label', $w - 80, 14);
        $figure = $this->fit($chart['value'], 'figure', $w - 80, 32);
        $this->text('label', 40, 72, $label[0], 'label', null, '', $label[1]);
        $this->text('figure', 40, 158, $figure[0], 'figure', null, '', $figure[1]);

        if ($chart['delta'] !== '') {
            // A hyphen, the minus sign or an en dash marks a fall.
            $up = !preg_match('/^[-\x{2212}\x{2013}]/u', $chart['delta']);
            $c = $up ? $this->p['up'] : $this->p['down'];
            $this->path('delta-arrow', $up ? 'M40 206L49 194L58 206Z' : 'M40 194L49 206L58 194Z', $c);
            $this->text('delta', 66, 207, $chart['delta'], 'label', $c);

            $x = 82 + $this->units($chart['delta']) * 12;

            if (($chart['vs'] !== '') && ($w - 40 - $x >= 40)) {
                $vs = $this->fit($chart['vs'], 'label', $w - 40 - $x, 14);
                $this->text('vs', $x, 207, $vs[0], 'label', $this->p['ink3'], '', $vs[1]);
            }
        }

        $this->trend($chart['values'], 40, 246, $w - 80, $h - 286, $colour);
    }

    public function sparkline($chart, $w, $h, $colour)
    {
        // The trend starts after the longer of the label and the figure, keeping at least 240 of the strip.
        $size = $this->v['type']['label']['size'];
        $start = min($w - 264, max(240, 48 + max($this->wide($chart['label'], $size), $this->wide($chart['value'], $size))));
        $label = $this->fit($chart['label'], 'label', $start - 48, 14);
        $figure = $this->fit($chart['value'], 'label', $start - 48, 14);
        $this->text('label', 24, 50, $label[0], 'label', null, '', $label[1]);
        $this->text('figure', 24, 92, $figure[0], 'label', $this->p['ink'], '', $figure[1]);
        $this->trend($chart['values'], $start, 26, $w - 24 - $start, $h - 52, $colour);
    }
}
