<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the drawing guide an agent reads before it draws a canvas:
 * board sizes, grid, type scale, spacing, a dark and a light board palette
 * with a chart series, and the rules of each chart kind. One set of values
 * (ws_canvas_guide_values()) is the source of the text an agent reads (the
 * route GET /workspace/canvas/guide, its MCP resource and prompt), the short
 * form in the canvas tools' descriptions and, later, the server's own chart
 * drawing, so the three never disagree.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The looks' fields and ranges (canvas_look_fields.php).
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_look_fields.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_text_weights.php');

/**
 * The guide's values. Pixel values are for the Card board (1200 x 675);
 * another board multiplies them by its scale (shorter side / 675), the
 * figure tile and the sparkline strip use them as they are. Series colours
 * are the panel's tones in a fixed order; the dark set is the same hues at
 * an even lightness that reads as a mark on a dark board. Weights are the
 * ones the image editor keeps (pg_image_text_weights()). Pure.
 *
 * @return array
 */
function ws_canvas_guide_values()
{
    return array(
        'boards'  => array(
            array('name' => 'card', 'width' => 1200, 'height' => 675, 'use' => 'a chart or report card in a channel (the default)'),
            array('name' => 'slide', 'width' => 1920, 'height' => 1080, 'use' => 'a slide or a wide report'),
            array('name' => 'square', 'width' => 1080, 'height' => 1080, 'use' => 'a social post'),
            array('name' => 'portrait', 'width' => 1080, 'height' => 1350, 'use' => 'a 4:5 post'),
            array('name' => 'story', 'width' => 1080, 'height' => 1920, 'use' => 'a 9:16 story'),
            array('name' => 'figure_tile', 'width' => 600, 'height' => 360, 'use' => 'one figure with its trend'),
            array('name' => 'sparkline_strip', 'width' => 600, 'height' => 120, 'use' => 'a name, a figure and a sparkline in one row'),
        ),
        'scale_base' => 675,
        'grid'    => array('columns' => 12, 'margin' => 48, 'gutter' => 24, 'unit' => 8, 'axis_gutter' => 64),
        'font'    => array('font' => 'g:Inter', 'fallback' => 'sans'),
        'type'    => array(
            'title'    => array('size' => 44, 'weight' => 700, 'ink' => 'ink'),
            'figure'   => array('size' => 72, 'weight' => 700, 'ink' => 'ink'),
            'subtitle' => array('size' => 24, 'weight' => 400, 'ink' => 'ink2'),
            'label'    => array('size' => 20, 'weight' => 600, 'ink' => 'ink2'),
            'axis'     => array('size' => 18, 'weight' => 400, 'ink' => 'ink3'),
            'note'     => array('size' => 16, 'weight' => 400, 'ink' => 'ink3'),
        ),
        'spacing' => array(
            'steps'           => array(8, 16, 24, 32, 40, 48, 64),
            'title_subtitle'  => 8,
            'subtitle_legend' => 24,
            'legend_plot'     => 40,
            'plot_note'       => 24,
        ),
        'palettes' => array(
            'dark'  => array(
                'background' => '#14161c', 'ink' => '#eef0f3', 'ink2' => '#a4a9b1', 'ink3' => '#6d737c', 'grid' => '#262930', 'baseline' => '#3a3e47',
                'series' => array('#5892ea', '#00ac86', '#9580e0', '#be8700', '#d46d83'), 'other' => '#5d636c', 'up' => '#3fd0a8', 'down' => '#f58aa0',
            ),
            'light' => array(
                'background' => '#ffffff', 'ink' => '#12151a', 'ink2' => '#58606a', 'ink3' => '#8a919b', 'grid' => '#eceef1', 'baseline' => '#c9cdd3',
                'series' => array('#2f6fed', '#0e9a74', '#7150e6', '#b7791f', '#d43d6b'), 'other' => '#a3a9b1', 'up' => '#0e9a74', 'down' => '#d43d6b',
            ),
        ),
        'marks'   => array(
            'bar_max'       => 40,
            'bar_band'      => 56,
            'bar_radius'    => 6,
            'group_gap'     => 4,
            'stack_gap'     => 2,
            'line'          => 6,
            'trend_line'    => 3,
            'dot'           => 6,
            'ring'          => 3,
            'area_mix'      => 14,
            'grid'          => 1,
            'baseline'      => 2,
            'ticks_min'     => 4,
            'ticks_max'     => 5,
            'series_max'    => 5,
            'donut_outer'   => 190,
            'donut_inner'   => 128,
        ),
        'kinds'   => array('bar', 'stacked_bar', 'line', 'area', 'donut', 'sparkline', 'figure_tile'),
    );
}

/**
 * A palette as one line: each role and its colour. Pure.
 *
 * @param array $p A palette of ws_canvas_guide_values()
 * @return string
 */
function ws_canvas_guide_palette_line($p)
{
    return 'background ' . $p['background'] . ', ink ' . $p['ink'] . ' / ' . $p['ink2'] . ' / ' . $p['ink3']
        . ', grid ' . $p['grid'] . ', baseline ' . $p['baseline']
        . ', series in this order ' . implode(', ', $p['series'])
        . ', other ' . $p['other'] . ', up ' . $p['up'] . ', down ' . $p['down'];
}

/**
 * The guide an agent reads, in English, written from the values. Pure.
 *
 * @return string
 */
function ws_canvas_guide_text()
{
    $v = ws_canvas_guide_values();
    $g = $v['grid'];
    $s = $v['spacing'];
    $m = $v['marks'];
    $t = $v['type'];

    $boards = array();

    foreach ($v['boards'] as $board) {
        $boards[] = '- ' . $board['name'] . ' ' . $board['width'] . ' x ' . $board['height'] . ': ' . $board['use'] . '.';
    }

    $type = array();

    foreach ($t as $role => $row) {
        $type[] = '- ' . $role . ': size ' . $row['size'] . ', weight ' . $row['weight'] . ', colour ' . $row['ink'] . '.';
    }

    return 'Drawing guide for canvases' . "\n\n"
        . 'Follow it for every chart, report card, slide, post or illustration you draw, so your drawings look like the rest of the panel. Pixel values are for the card board; on another board multiply them by its scale, its shorter side / ' . $v['scale_base'] . ' (the figure tile and the sparkline strip use them as they are).' . "\n\n"
        . 'Boards (width x height):' . "\n" . implode("\n", $boards) . "\n\n"
        . 'Grid: ' . $g['columns'] . ' columns, margin ' . $g['margin'] . ', gutter ' . $g['gutter'] . ', base unit ' . $g['unit'] . '; a value axis takes ' . $g['axis_gutter'] . ' at the left of the plot. Everything is left aligned, never a centred title: the title at the top left, the subtitle under it, the legend under that, the plot in the space left, a source note at the bottom.' . "\n\n"
        . 'Type: one family, font ' . $v['font']['font'] . ' (' . $v['font']['fallback'] . ' when it is not offered). Weights ' . implode(', ', pg_image_text_weights()) . ' only.' . "\n" . implode("\n", $type) . "\n"
        . 'Nothing smaller than ' . $t['note']['size'] . ' on a card board: a channel shows it at half size.' . "\n\n"
        . 'Spacing: multiples of ' . $g['unit'] . ' only (' . implode(', ', $s['steps']) . '). Title to subtitle ' . $s['title_subtitle'] . ', subtitle to legend ' . $s['subtitle_legend'] . ', legend to plot ' . $s['legend_plot'] . ', plot to note ' . $s['plot_note'] . '.' . "\n\n"
        . 'Colours: choose a dark or a light board and keep to its set; give the board its background colour.' . "\n"
        . '- dark: ' . ws_canvas_guide_palette_line($v['palettes']['dark']) . '.' . "\n"
        . '- light: ' . ws_canvas_guide_palette_line($v['palettes']['light']) . '.' . "\n"
        . 'Series take their colours in the order given and keep them when a series is filtered out; at most ' . $m['series_max'] . ' series, the rest folds into other. Text never wears a series colour: titles, labels, values and legends use ink, ink2 and ink3. Up and down colour only a change figure, always with an arrow. A chart of one series takes the colour of the channel it is drawn in, at a tone that reads on its board (the first series colour when the channel has none); a chart of several series keeps the series colours. A chart uses solid colours, no transparency, so every part stays a layer people can edit.' . "\n\n"
        . 'Marks:' . "\n"
        . '- Bar: at most ' . $m['bar_max'] . ' thick and ' . $m['bar_band'] . '% of its band; the data end rounded ' . $m['bar_radius'] . ', square at the baseline; all bars grow from one baseline. ' . $m['group_gap'] . ' between bars of a group; a gap of ' . $m['stack_gap'] . ' in the background colour between the parts of a stack; no outlines.' . "\n"
        . '- Line: ' . $m['line'] . ' thick (a sparkline\'s or a figure tile\'s trend ' . $m['trend_line'] . ', on its own board), round joins and caps; a dot of radius ' . $m['dot'] . ' at its end with a ring of ' . $m['ring'] . ' in the background colour, and the last value beside it.' . "\n"
        . '- Area: the line over a fill of its series colour mixed ' . $m['area_mix'] . '% into the background, as one solid colour.' . "\n"
        . '- Donut: outer radius ' . $m['donut_outer'] . ', inner ' . $m['donut_inner'] . ', a thin gap between slices, the total in the middle, the legend at the right with each name, count and share.' . "\n"
        . '- Grid and axes: horizontal gridlines only, ' . $m['grid'] . ' thick and solid (never dashed), in grid; the baseline ' . $m['baseline'] . ' thick in baseline; ' . $m['ticks_min'] . ' to ' . $m['ticks_max'] . ' round steps (0, 10K, 20K).' . "\n"
        . '- Values: label only what the story is about (the highlighted bar, the end of a line), never a number on every point. A legend from two series up; one series needs none, the title says what it is.' . "\n"
        . '- Numbers as the channel\'s language writes them, with the unit in the subtitle.' . "\n\n"
        . 'Chart kinds: ' . implode(', ', $v['kinds']) . '. A bar chart compares amounts, a stacked bar the parts of each amount, a line or an area a change over time, a donut the parts of one whole, a figure tile one number with its change and a sparkline of its trend, a sparkline strip a trend in one row. Two measures of a different scale are two charts, never a second axis. When the numbers live in a Workspace table, add a data layer to the canvas (add with type data) instead of drawing them: it follows the table\'s rows.' . "\n\n"
        . ws_canvas_guide_looks_text() . "\n\n"
        . ws_canvas_guide_illustration_text();
}

/**
 * The guide's part on modern looks for posts, covers and stories: the
 * fields and ranges, when each serves, and what a canvas the server must
 * draw keeps away from. Pure but for reading the layouts' file.
 *
 * @return string
 */
function ws_canvas_guide_looks_text()
{
    return 'Looks, for a post, cover, story or slide (not a chart: a chart keeps the solid colours above).' . "\n"
        . '- ' . ws_canvas_look_text() . "\n"
        . '- An edit\'s add takes them, and the other fields of style, for a single layer; with layers split or words it takes a box alone. A field it does not know is refused by its name. A shape\'s outline has its color, black when left out; stroke 0 takes it away.' . "\n"
        . '- The ground of a blank canvas: background with gradient (linear, radial, or {kind blobs, colors 3-5, seed 1+, soft 0-100}) and texture, as in a style.' . "\n"
        . '- When each serves: one grainy gradient or blob ground (a gradient with texture grain, amount 20-40), one accent colour, big type (a headline a sixth to a quarter of the board\'s shorter side, weight 700 or 900). '
        . 'Glass only over a busy ground (a photo, blobs, shapes): over a flat colour it shows nothing. A blend mode lays a shape or picture into the ground (multiply darkens, screen lightens, overlay and soft-light keep contrast). '
        . 'A soft shadow lifts one card or picture, never every layer. In a drawing, inner makes flat shapes read as round (one angle for the whole drawing) and soft draws the shadow on the ground, a glow or what is far away. Duotone ties a photo to the palette: its dark and light from the board\'s colours. Curved text for a badge or a stamp; hollow, echo or splice for one display word; marks to highlight a word or two of a headline. '
        . 'A bento or collage layout groups pictures in frames; a device frame shows a screenshot in a phone, tablet, laptop, desktop screen or browser window.' . "\n"
        . '- A canvas the server must draw (an agent\'s canvas nobody opens, a translated picture) keeps away from all of these: the server draws flat fills, plain text and pictures, and leaves any canvas with a gradient, glass, blend, texture, shadow, soft edge, inner light, duotone, curve, text effect, mark, frame or device to a member\'s browser, so its picture waits until someone opens it.';
}

/**
 * The guide's part on illustrations: a scene of soft, round shapes in plain
 * SVG, in numbers. It stands on its own, since the Studio Assistant's
 * draw_illustration gives it without the rest of the guide. Pure.
 *
 * @return string at most 2,500 characters
 */
function ws_canvas_guide_illustration_text()
{
    return 'Illustration: a scene, cover or banner with figures or objects (not a chart). Numbers are for a board of 1200 x 675; on another multiply them by its shorter side / ' . ws_canvas_guide_values()['scale_base'] . '.' . "\n"
        . '- Ground: a slanted gradient of three light tones; two or three circles of radius 280-360 in the corners, each a radial gradient of one colour fading to nothing; from 70% of the height down a lighter band as the floor. Never white or one flat colour.' . "\n"
        . '- Light: from the top left, on every object.' . "\n"
        . '- Volume: a fill runs across: shade at the left edge, lightest at 22%, base at 62%, darkest at the right edge. A ball: a radial gradient centred at 35%, 30%. An edge: the same shape 6 lower, darker. A limb: a round-ended stroke 34 wide in the shade, one 20 wide in the light on it, 4 up and left. No outlines.' . "\n"
        . '- Shadows: under what stands a wide ellipse and a small one where it touches, each a radial gradient of 62, 34, 10, 0% opacity. What floats casts its shape 6-26 lower at 28-42%. A dark tone of the palette, never black.' . "\n"
        . '- Depth: a ball or two far behind, fading at the rim; the subject; something small in front at the edge. Things overlap; a card is turned 3-6 degrees.' . "\n"
        . '- Colours: one main colour in four tones, a warm one for what the drawing is about, a signal colour in small parts.' . "\n"
        . '- A figure: one simple body; in its upper half dark eyes far apart with two white points each, small cheeks, an open smile; two arms, one doing what the drawing tells.' . "\n"
        . '- Size: 60 to 120 elements, about 15 KB, never over 60.' . "\n"
        . '- The server alone draws shapes, gradients and clip paths. With a filter, mask or blend mode the picture waits for an open panel page; only then blur shadows by 13 (2.6 at the touch) and far shapes by 6, and lay a feTurbulence grain at 10% over all.' . "\n"
        . '- Words, only where they are asked for: few, none under 17, dark on light, with room for a third more letters. Each a text of its own at the top level of the SVG, turned with rotate at most, in one colour or gradient, weight ' . implode(', ', pg_image_text_weights()) . '. Send the SVG with layers words: they become text layers, which people edit and a translation reaches; texts_left names those that did not.' . "\n"
        . '- If you can see pictures, look at the drawn one once before you hand it over: a cut part, words that run out or are covered, a thing without its shadow. Correct it first.';
}

/**
 * The guide in a few lines, for the canvas tools' descriptions. Pure.
 *
 * @return string
 */
function ws_canvas_guide_short()
{
    $v = ws_canvas_guide_values();
    $t = $v['type'];

    return 'Draw by the drawing guide (GET /workspace/canvas/guide has it whole): card board ' . $v['boards'][0]['width'] . ' x ' . $v['boards'][0]['height']
        . ', margin ' . $v['grid']['margin'] . ', left aligned; font ' . $v['font']['font'] . '; title ' . $t['title']['size'] . '/' . $t['title']['weight']
        . ', subtitle ' . $t['subtitle']['size'] . ', labels ' . $t['label']['size'] . '/' . $t['label']['weight'] . ', axis ' . $t['axis']['size'] . ', nothing under ' . $t['note']['size']
        . '; dark board ' . $v['palettes']['dark']['background'] . ' with series ' . implode(' ', $v['palettes']['dark']['series'])
        . ', light board ' . $v['palettes']['light']['background'] . ' with series ' . implode(' ', $v['palettes']['light']['series'])
        . '; text in ink, never in a series colour; a chart in solid colours, with thin horizontal gridlines and values only where they matter.';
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
 * The text an agent reads about data layers in a canvas edit's
 * description.
 *
 * @return string
 */
function ws_canvas_data_op_text()
{
    return 'add with type data (data: table, the id of a Workspace table you may read; show chart or table; kind bar, stacked_bar, line, area or donut; label, the column id of the labels; values, up to five column ids of numbers, a donut one; group none, sum, count or average; sort none, label or value with dir asc or desc; limit 0 to 50; title; format en or tr; colours, up to five #rrggbb; theme light or dark; legend true or false, legendAt top or bottom; size s, m or l; x, y, w, h, rot optional, 60 % of the board wide at 16:9 in the middle when left out) and data (layer, data: the fields of a data layer\'s description to change): a table shown as a chart or a plain table that follows its rows, drawn from the rows of whoever opens the canvas, never kept in it. When the numbers live in a Workspace table, add a data layer instead of drawing a chart: the canvas then follows the table.';
}
