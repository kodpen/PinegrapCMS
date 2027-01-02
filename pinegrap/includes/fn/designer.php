<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

// A module of functions.php: The visual designer: system styles, tree validation and expansion, node and component rendering, page/style saving, CSS output.
//
// Loaded by functions.php through require_once, never on its own. The
// functions were moved here from functions.php as they were; PG_FUNCTIONS_DIR
// is the software directory (what dirname(__FILE__) was in functions.php),
// see the note at the top of functions.php.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_home.php');
// initialize function that can generate HTML for a system style based on the layout and cells that were submitted which are in the areas array
function get_system_style_code($layout, $areas, $style_name, $empty_cell_width_percentage, $additional_body_classes)
{
    $output_viewport_meta_tag = '';
    // if the layout is one column mobile, then add viewport meta tag,
    // so that mobile devices will know that a page has been optimized for mobile
    if ($layout == 'one_column_mobile') {
        $output_viewport_meta_tag = '<meta name="viewport" content="width=device-width,minimum-scale=1">';
    }
    // prepare HTML header
    $code = '<!DOCTYPE html>

        <html lang="en">

            <head>

                <meta charset="utf-8">

                <title></title>

                ' . $output_viewport_meta_tag . '

                <meta_tags></meta_tags>

            </head>' . "\n";
    $output_additional_body_classes = '';
    // If there is an additional body class, then prepare value with space before it so it can be outputted.
    if ($additional_body_classes != '') {
        $output_additional_body_classes = ' ' . h($additional_body_classes);
    }
    // prepare body differently based on the layout
    switch ($layout) {
        case 'one_column':
            $code .= '            <body class="one_column ' . $output_additional_body_classes . '">
                    <div id="site_border">
                        <div id="site_top">' . get_system_style_area_code($areas['site_top']['rows'], $empty_cell_width_percentage) . '</div>
                        <div id="site_header">' . get_system_style_area_code($areas['site_header']['rows'], $empty_cell_width_percentage) . '</div>
                        <div id="area_border">
                            <div id="area_header">' . get_system_style_area_code($areas['area_header']['rows'], $empty_cell_width_percentage) . '</div>
                            <div id="page_wrapper">
                                <div id="page_border">
                                    <div id="page_header">' . get_system_style_area_code($areas['page_header']['rows'], $empty_cell_width_percentage) . '</div>
                                    <div id="page_content">' . get_system_style_area_code($areas['page_content']['rows'], $empty_cell_width_percentage) . '</div>
                                    <div id="page_footer">' . get_system_style_area_code($areas['page_footer']['rows'], $empty_cell_width_percentage) . '</div>
                                </div>
                                <div id="area_footer">' . get_system_style_area_code($areas['area_footer']['rows'], $empty_cell_width_percentage) . '</div>
                            </div>
                        </div>
                        <div id="site_footer_border">
                            <div id="site_footer">' . get_system_style_area_code($areas['site_footer']['rows'], $empty_cell_width_percentage) . '</div>
                        </div>
                    </div>
                </body>' . "\n";
            break;
        case 'one_column_email':
            $code .= '            <body class="one_column_email ' . $output_additional_body_classes . '">
                    <div id="email_border">
                        <div id="site_top">' . get_system_style_area_code($areas['site_top']['rows'], $empty_cell_width_percentage) . '</div>
                        <div id="site_header">' . get_system_style_area_code($areas['site_header']['rows'], $empty_cell_width_percentage) . '</div>
                        <div id="area_border">
                            <div id="area_header">' . get_system_style_area_code($areas['area_header']['rows'], $empty_cell_width_percentage) . '</div>
                            <div id="page_wrapper">
                                <div id="page_border">
                                    <div id="page_header">' . get_system_style_area_code($areas['page_header']['rows'], $empty_cell_width_percentage) . '</div>
                                    <div id="page_content">' . get_system_style_area_code($areas['page_content']['rows'], $empty_cell_width_percentage) . '</div>
                                    <div id="page_footer">' . get_system_style_area_code($areas['page_footer']['rows'], $empty_cell_width_percentage) . '</div>
                                </div>
                                <div id="area_footer">' . get_system_style_area_code($areas['area_footer']['rows'], $empty_cell_width_percentage) . '</div>
                            </div>
                        </div>
                        <div id="site_footer_border">
                            <div id="site_footer">' . get_system_style_area_code($areas['site_footer']['rows'], $empty_cell_width_percentage) . '</div>
                        </div>
                    </div>
                </body>' . "\n";
            break;
        case 'one_column_mobile':
            $code .= '            <body class="one_column_mobile ' . $output_additional_body_classes . '">
                    <div id="mobile_border">
                        <div id="site_top">' . get_system_style_area_code($areas['site_top']['rows'], $empty_cell_width_percentage) . '</div>
                        <div id="site_header">' . get_system_style_area_code($areas['site_header']['rows'], $empty_cell_width_percentage) . '</div>
                        <div id="area_border">
                            <div id="area_header">' . get_system_style_area_code($areas['area_header']['rows'], $empty_cell_width_percentage) . '</div>
                            <div id="page_wrapper">
                                <div id="page_border">
                                    <div id="page_header">' . get_system_style_area_code($areas['page_header']['rows'], $empty_cell_width_percentage) . '</div>
                                    <div id="page_content">' . get_system_style_area_code($areas['page_content']['rows'], $empty_cell_width_percentage) . '</div>
                                    <div id="page_footer">' . get_system_style_area_code($areas['page_footer']['rows'], $empty_cell_width_percentage) . '</div>
                                </div>
                                <div id="area_footer">' . get_system_style_area_code($areas['area_footer']['rows'], $empty_cell_width_percentage) . '</div>
                            </div>
                        </div>
                        <div id="site_footer_border">
                            <div id="site_footer">' . get_system_style_area_code($areas['site_footer']['rows'], $empty_cell_width_percentage) . '</div>
                        </div>
                    </div>
                </body>' . "\n";
            break;
        case 'two_column_sidebar_left':
            $code .= '            <body class="two_column_sidebar_left ' . $output_additional_body_classes . '">
                    <div id="site_border">
                        <div id="site_top">' . get_system_style_area_code($areas['site_top']['rows'], $empty_cell_width_percentage) . '</div>
                        <div id="site_header">' . get_system_style_area_code($areas['site_header']['rows'], $empty_cell_width_percentage) . '</div>
                        <div id="area_border">
                            <div id="area_header">' . get_system_style_area_code($areas['area_header']['rows'], $empty_cell_width_percentage) . '</div>
                            <div id="page_wrapper">
                                <div id="page_border">
                                    <div id="page_header">' . get_system_style_area_code($areas['page_header']['rows'], $empty_cell_width_percentage) . '</div>
                                    <div id="page_content" style="float: right; width: 69%">' . get_system_style_area_code($areas['page_content']['rows'], $empty_cell_width_percentage) . '</div>
                                    <div id="sidebar" style="float: left; width: 30%">' . get_system_style_area_code($areas['sidebar']['rows'], $empty_cell_width_percentage) . '</div>
                                    <div style="clear: both"></div>
                                    <div id="page_footer">' . get_system_style_area_code($areas['page_footer']['rows'], $empty_cell_width_percentage) . '</div>
                                </div>
                                <div id="area_footer">' . get_system_style_area_code($areas['area_footer']['rows'], $empty_cell_width_percentage) . '</div>
                            </div>
                        </div>
                        <div id="site_footer_border">
                            <div id="site_footer">' . get_system_style_area_code($areas['site_footer']['rows'], $empty_cell_width_percentage) . '</div>
                        </div>
                    </div>
                </body>' . "\n";
            break;
        case 'two_column_sidebar_right':
            $code .= '            <body class="two_column_sidebar_right ' . $output_additional_body_classes . '">
                    <div id="site_border">
                        <div id="site_top">' . get_system_style_area_code($areas['site_top']['rows'], $empty_cell_width_percentage) . '</div>
                        <div id="site_header">' . get_system_style_area_code($areas['site_header']['rows'], $empty_cell_width_percentage) . '</div>
                        <div id="area_border">
                            <div id="area_header">' . get_system_style_area_code($areas['area_header']['rows'], $empty_cell_width_percentage) . '</div>
                            <div id="page_wrapper">
                                <div id="page_border">
                                    <div id="page_header">' . get_system_style_area_code($areas['page_header']['rows'], $empty_cell_width_percentage) . '</div>
                                    <div id="page_content" style="float: left; width: 69%">' . get_system_style_area_code($areas['page_content']['rows'], $empty_cell_width_percentage) . '</div>
                                    <div id="sidebar" style="float: right; width: 30%">' . get_system_style_area_code($areas['sidebar']['rows'], $empty_cell_width_percentage) . '</div>
                                    <div style="clear: both"></div>
                                    <div id="page_footer">' . get_system_style_area_code($areas['page_footer']['rows'], $empty_cell_width_percentage) . '</div>
                                </div>
                                <div id="area_footer">' . get_system_style_area_code($areas['area_footer']['rows'], $empty_cell_width_percentage) . '</div>
                            </div>
                        </div>
                        <div id="site_footer_border">
                            <div id="site_footer">' . get_system_style_area_code($areas['site_footer']['rows'], $empty_cell_width_percentage) . '</div>
                        </div>
                    </div>
                </body>' . "\n";
            break;
        case 'three_column_sidebar_left':
            $code .= '            <body class="three_column_sidebar_left ' . $output_additional_body_classes . '">
                    <div id="site_border">
                        <div id="site_top">' . get_system_style_area_code($areas['site_top']['rows'], $empty_cell_width_percentage) . '</div>
                        <div id="site_header">' . get_system_style_area_code($areas['site_header']['rows'], $empty_cell_width_percentage) . '</div>
                        <div id="area_border">
                            <div id="area_header">' . get_system_style_area_code($areas['area_header']['rows'], $empty_cell_width_percentage) . '</div>
                            <div id="page_wrapper">
                                <div id="page_border">
                                    <div id="page_header">' . get_system_style_area_code($areas['page_header']['rows'], $empty_cell_width_percentage) . '</div>
                                    <div id="sidebar" style="float: left; width: 22%">' . get_system_style_area_code($areas['sidebar']['rows'], $empty_cell_width_percentage) . '</div>
                                    <div id="page_content" style="float: right; width: 70%">
                                        <div id="page_content_left" style="float: left; width: 74%">' . get_system_style_area_code($areas['page_content_left']['rows'], $empty_cell_width_percentage) . '</div>
                                        <div id="page_content_right" style="float: right; width: 23%">' . get_system_style_area_code($areas['page_content_right']['rows'], $empty_cell_width_percentage) . '</div>
                                        <div style="clear: both"></div>
                                    </div>
                                    <div style="clear: both"></div>
                                    <div id="page_footer">' . get_system_style_area_code($areas['page_footer']['rows'], $empty_cell_width_percentage) . '</div>
                                </div>
                                <div id="area_footer">' . get_system_style_area_code($areas['area_footer']['rows'], $empty_cell_width_percentage) . '</div>
                            </div>
                        </div>
                        <div id="site_footer_border">
                            <div id="site_footer">' . get_system_style_area_code($areas['site_footer']['rows'], $empty_cell_width_percentage) . '</div>
                        </div>
                    </div>
                </body>' . "\n";
            break;
    }
    // prepare HTML footer
    $code .= '        </html>';
    return $code;
}
function get_system_style_area_code($rows, $empty_cell_width_percentage)
{
    $code = '';
    // if the empty cell width percentage is blank, then set it to 0
    if ($empty_cell_width_percentage == '') {
        $empty_cell_width_percentage = 0;
    }
    // loop through the rows in order to prepare code for each row
    foreach ($rows as $row_key => $row) {
        // Add wrapper divs so banded designs with Advanced Styling is possible within the Theme Designer
        $rk = $row_key + 1;
        $code .= '<div class="rband r' . $rk . ' clr"><div class="rwrap r' . $rk . '">';
        // loop through the cells in this row in order to prepare code for each one
        foreach ($row['cells'] as $cell_key => $cell) {
            $output_row_number = $row_key + 1;
            $output_column_number = $cell_key + 1;
            $output_style = '';
            // if there is more than 1 cell in this row, ONLY then prepare styling for this row
            if (count($row['cells']) > 1) {
                // if this is not the second cell or there is more than 2 cells in this row, then the float is left
                if (($cell_key != 1) || (count($row['cells']) > 2)) {
                    $output_style = ' style="float: left;';
                    // else this is the second cell and there is not more than 2 cells in this row
                } else {
                    $output_style = ' style="float: right;';
                }
                // determine width and complete $output_style
                if ($empty_cell_width_percentage != 0) { // page style contains default empty cell width
                    $empty_cell_counter = 0;
                    // go through all cells in the current row to get the total number of empty cells
                    foreach ($row['cells'] as $cell2_key => $cell2) {
                        if ($cell2['region_type'] == '') {
                            $empty_cell_counter++;
                        }
                    }
                    // determine cell width based on whether it is empty
                    if ($cell['region_type'] != '') {
                        $output_width = ((100 - ($empty_cell_counter * $empty_cell_width_percentage)) / (count($row['cells']) - $empty_cell_counter)) - .6;
                    } else { // empty so fix the width
                        $output_width = $empty_cell_width_percentage - .7; // round down for v9 responsive cells
                    }
                } else {
                    // no default empty cell width was found in page style so set all cells to the same size
                    $output_width = (100 / count($row['cells'])) - .6;
                }
                // round down the final cell width so the cell doesn't wrap unintentionally within narrow areas
                $output_style .= ' width: ' . round($output_width, 2) . '%; padding: .1em;"';
            }
            $region_class = '';
            // prepare the region tag differently based on the region type
            switch ($cell['region_type']) {
                case 'ad':
                    $output_region = '<ad>' . $cell['region_name'] . '</ad>';
                    $region_class = ' ad_' . str_replace(' ', '_', $cell['region_name']);
                    break;
                case 'cart':
                    $output_region = '<cart></cart>';
                    $region_class = ' cart';
                    break;
                case 'common':
                    $output_region = '<cregion>' . $cell['region_name'] . '</cregion>';
                    $region_class = ' cregion_' . str_replace(' ', '_', $cell['region_name']);
                    break;
                case 'designer':
                    $output_region = '<cregion>' . $cell['region_name'] . '</cregion>';
                    $region_class = ' cregion_' . str_replace(' ', '_', $cell['region_name']);
                    break;
                case 'dynamic':
                    $output_region = '<dregion>' . $cell['region_name'] . '</dregion>';
                    $region_class = ' dregion_' . str_replace(' ', '_', $cell['region_name']);
                    break;
                case 'login':
                    $output_region = '<login>' . $cell['region_name'] . '</login>';
                    $region_class = ' login_' . str_replace(' ', '_', $cell['region_name']);
                    break;
                case 'menu':
                    $output_region = '<menu>' . $cell['region_name'] . '</menu><div style="clear: both"></div>';
                    $region_class = ' menu_' . str_replace(' ', '_', $cell['region_name']);
                    break;
                case 'menu_sequence':
                    $output_region = '<menu_sequence>' . $cell['region_name'] . '</menu_sequence>';
                    $region_class = ' menu_sequence_' . str_replace(' ', '_', $cell['region_name']);
                    break;
                case 'mobile_switch':
                    $output_region = '<mobile_switch></mobile_switch>';
                    $region_class = ' mobile_switch';
                    break;
                case 'page':
                    $output_region = '<pregion></pregion>';
                    $region_class = ' pregion';
                    break;
                case 'pdf':
                    $output_region = '<pdf></pdf>';
                    $region_class = ' pdf';
                    break;
                case 'system':
                    // if there is a region name, then output it in the system tag
                    if ($cell['region_name'] != '') {
                        $output_region = '<system>' . $cell['region_name'] . '</system>';
                        $region_class = ' system_' . str_replace(' ', '_', $cell['region_name']);
                        // else output the tag by itself
                    } else {
                        $output_region = '<system></system>';
                        $region_class = ' system';
                    }
                    break;
                case 'tag_cloud':
                    $output_region = '<tcloud>' . $cell['region_name'] . '</tcloud>';
                    $region_class = ' tcloud_' . str_replace(' ', '_', $cell['region_name']);
                    break;
                default:
                    $output_region = '';
                    break;
            }
            $code .= '<div class="r' . $output_row_number . 'c' . $output_column_number . h($region_class) . ' c' . $output_column_number . '"' . $output_style . '>' . $output_region . '</div>';
        }
        // closed additional wrapper divs
        $code .= '</div></div>';
    }
    // If there are any content areas found, wrap them all in a div so Advanced Styling is possible within the Theme Designer
    if ($code != '') {
        return '<div class="wrap">' . $code . '</div>';
    } else {
        return $code;
    }
}
// Generate style_code HTML from the new Visual Pinegrap Editor tree JSON structure
function generate_style_code_from_tree($tree, $style_name, $additional_body_classes = '')
{
    if (!$tree || !is_array($tree)) return '';

    // The <body> tag, assembled from every place the designer lets somebody
    // describe it. `class`, `style` and `id` each have TWO sources — a
    // dedicated control (Body Options) and the Attributes panel at the bottom
    // — and the rule for all three is MERGE, never drop.
    //
    // They used to be dropped: an attribute named class/style/id typed into
    // the Attributes panel was skipped here as a "duplicate" of the dedicated
    // emitter. The operator typed it, the panel kept it, the canvas showed
    // it, and the published page silently did not have it. An input that
    // stores what you type and then throws it away is worse than one that
    // refuses it.
    $_root_props = isset($tree['props']) && is_array($tree['props']) ? $tree['props'] : array();

    $_attr_class = array();
    $_attr_style = array();
    $_attr_id    = '';
    $_body_extra_attrs = '';
    if (isset($_root_props['_attrs']) && is_array($_root_props['_attrs'])) {
        foreach ($_root_props['_attrs'] as $_a) {
            if (!is_array($_a) || empty($_a['name'])) continue;
            $_an = mb_strtolower(trim((string)$_a['name']));
            $_av = isset($_a['value']) ? trim((string)$_a['value']) : '';
            if ($_an === 'class') { if ($_av !== '') $_attr_class[] = $_av; continue; }
            if ($_an === 'style') { if ($_av !== '') $_attr_style[] = rtrim($_av, '; '); continue; }
            if ($_an === 'id')    { if ($_av !== '' && $_attr_id === '') $_attr_id = $_av; continue; }
            $_body_extra_attrs .= ' ' . h($_an) . '="' . h($_av) . '"';
        }
    }

    // Class: the style-level "Additional Body Classes", the root node's own
    // cssClass, then anything typed as a class attribute.
    $_root_cls   = isset($_root_props['cssClass']) ? trim($_root_props['cssClass']) : '';
    $_body_class_parts = array();
    if ($additional_body_classes != '') $_body_class_parts[] = $additional_body_classes;
    if ($_root_cls !== '')              $_body_class_parts[] = $_root_cls;
    foreach ($_attr_class as $_c)       $_body_class_parts[] = $_c;
    $body_class = $_body_class_parts ? h(implode(' ', $_body_class_parts)) : '';

    // Style: the body font picker, then any inline style, then anything
    // typed as a style attribute. The font is written with entity-escaped
    // quotes because the whole declaration goes into a double-quoted
    // attribute; a multi-word family without them tokenises as keywords.
    $_root_font   = isset($_root_props['fontFamily'])  ? trim($_root_props['fontFamily'])  : '';
    $_root_inline = isset($_root_props['inlineStyle']) ? trim($_root_props['inlineStyle']) : '';
    $_style_parts = array();
    if ($_root_font !== '')   $_style_parts[] = 'font-family:&#039;' . h($_root_font) . '&#039;,sans-serif';
    if ($_root_inline !== '') $_style_parts[] = h(rtrim($_root_inline, '; '));
    foreach ($_attr_style as $_st) $_style_parts[] = h($_st);
    $body_style = $_style_parts ? ' style="' . implode(';', $_style_parts) . '"' : '';

    // Id: the dedicated field wins, the attribute is the fallback. Two ids
    // on one tag is not a merge, so one of them has to be authoritative.
    $_root_id = isset($_root_props['id']) ? trim($_root_props['id']) : '';
    if ($_root_id === '') $_root_id = $_attr_id;
    if ($_root_id !== '') {
        $_body_extra_attrs = ' id="' . h($_root_id) . '"' . $_body_extra_attrs;
    }

    // A classic style's title, kept on the root when it was converted: the
    // title a page without one of its own shows (get_page_content.php).
    $_root_title = isset($_root_props['title']) && is_string($_root_props['title']) ? h(trim($_root_props['title'])) : '';

    $code = '<!DOCTYPE html>

        <html lang="en">

            <head>

                <meta charset="utf-8">

                <title>' . $_root_title . '</title>

                <meta name="viewport" content="width=device-width, initial-scale=1">

                <meta_tags></meta_tags>

            </head>

            <body' . ($body_class ? ' class="' . $body_class . '"' : '') . $body_style . $_body_extra_attrs . '>' . "\n";

    // While the body is written, its first image is fetched first and the
    // rest lazily (pg_img_loading_attrs()). A shared component or a widget
    // drawn on its own at request time is not a page, and has no "first".
    $_img_state = &pg_img_page_state();
    $_img_saved = $_img_state;
    $_img_state = array('active' => true, 'first_seen' => false);

    // Each body writes its own once-per-page assets (_pg_once_state()). What
    // it wrote still counts as written for the rest of the request, as before.
    $_once_state = &_pg_once_state();
    $_once_saved = $_once_state;
    $_once_state = array();

    // Process children of the root container node
    $_body = '';
    if (isset($tree['children']) && is_array($tree['children'])) {
        foreach ($tree['children'] as $child) {
            $_body .= _render_tree_node($child, 2);
        }
    }

    // The images no node writes one by one (a carousel's slides, an image
    // in a text or a custom HTML block) get their srcset here.
    $code .= pg_img_responsive_html($_body);

    $_img_state = $_img_saved;
    $_once_state = $_once_state + $_once_saved;

    $code .= '    </body>

        </html>';

    return $code;
}

// Save a Visual Pinegrap Editor system style (INSERT or UPDATE).
// Returns the style_id. Pass $data['style_id'] for UPDATE, omit for INSERT.
// ========================= TREE JSON VALIDATION (D5) =========================
//
// Validates a style tree_json string before it is saved to the DB.
// Returns array:
//   'ok'           bool    — false = hard error, do not save
//   'error'        string  — human-readable message (when !ok)
//   'warnings'     array   — non-blocking notices (e.g. orphan cleanup)
//   'cleaned_json' string  — re-encoded JSON with orphans removed (use in place of original)
// $widget_layout: the tree is a system widget's own layout, not a page. Its
// record lists stand inside the widget; every other rule is a page's.
//
function _validate_and_clean_tree_json($json, $widget_layout = false)
{
    $valid_types    = array('root','container','area','row','col','component','content','region','semantic','shared_ref');
    $required_props = array(
        'area'       => array('areaId'),
        'component'  => array('componentType'),
        // `regionName` is no longer unconditionally required — singleton
        // region types (page, cart, mobile_switch, pdf, comments_block,
        // system) emit a name-less marker and a blank name is correct.
        // _vt_walk applies the conditional check based on regionType.
        'region'     => array('regionType'),
        'shared_ref' => array('sharedId'),
        'semantic'   => array('tag'),
    );

    // Empty tree — REJECT. A blank style_tree_json reaching this validator
    // means the designer JS never populated the hidden field (e.g. accidental
    // native form submit via Enter on a property input). Saving the empty
    // string would overwrite the stored design with nothing — a destructive
    // no-op masquerading as a successful save. Force the caller to surface a
    // hard error instead so the user knows the save did not go through.
    if ($json === '' || $json === null) {
        return array(
            'ok'           => false,
            'error'        => lang('An empty design cannot be saved. Refresh the page and try again.'),
            'warnings'     => array(),
            'cleaned_json' => '',
        );
    }

    // JSON parse check
    $tree = json_decode($json, true);
    if ($tree === null) {
        return array('ok' => false, 'error' => lang('Tree JSON is invalid (parse error).'), 'warnings' => array(), 'cleaned_json' => '');
    }

    // Root node check
    if (!isset($tree['type']) || $tree['type'] !== 'root') {
        return array('ok' => false, 'error' => lang('Tree root node is missing or invalid.'), 'warnings' => array(), 'cleaned_json' => '');
    }

    $errors   = array();
    $warnings = array();

    // Recursive schema walk
    _vt_walk($tree, 0, $valid_types, $required_props, $errors, false, $widget_layout);
    if (!empty($errors)) {
        return array('ok' => false, 'error' => implode('; ', array_slice($errors, 0, 5)), 'warnings' => array(), 'cleaned_json' => '');
    }

    // Collect all sharedIds referenced in the tree
    $used_ids = array();
    _vt_collect_shared_ids($tree, $used_ids);

    // Orphan + cycle check (batch SELECT)
    $orphan_ids = array();
    if (!empty($used_ids)) {
        $ids_str  = implode(',', array_map('intval', array_keys($used_ids)));
        $found    = array();
        $rows     = db_items("SELECT id FROM shared_components WHERE id IN ($ids_str)");
        if ($rows) {
            foreach ($rows as $r) $found[(int)$r['id']] = true;
        }
        // A shared component may place other shared components (a widget in a
        // header, a block in a footer). Only a loop — A placing B while B,
        // directly or further down, places A — is refused: it cannot be drawn.
        $loop = pg_shared_component_cycle(array_keys($found));
        if (!empty($loop)) {
            return array('ok' => false, 'error' => pg_shared_component_loop_message($loop), 'warnings' => array(), 'cleaned_json' => '');
        }
        // Mark orphans (referenced but not found in DB)
        foreach ($used_ids as $sid => $_) {
            if (!isset($found[(int)$sid])) {
                $orphan_ids[] = (int)$sid;
                $warnings[]   = lang(array('string' => 'Orphan shared component id={var:1} was removed from the tree.', 'vars' => $sid));
            }
        }
    }

    // Remove orphans and re-encode
    if (!empty($orphan_ids)) {
        _vt_remove_orphans($tree, $orphan_ids);
    }
    $cleaned = pg_designer_tree_encode($tree);

    return array('ok' => true, 'error' => '', 'warnings' => $warnings, 'cleaned_json' => ($cleaned !== '' ? $cleaned : $json));
}

// Walk tree array and accumulate schema errors, each a translated sentence
// the save shows the operator. A list (a sourced loop_area) is valid only
// inside a part of a detail widget (props.partOf): its widget draws it
// (widgets_parts_anywhere.php), and whether it draws the part at all stays
// pg_sw_away_read_only()'s decision. In a widget's own layout
// ($widget_layout) a list outside such a part is the widget's.
function _vt_walk(&$node, $depth, $valid_types, $required_props, &$errors, $in_part = false, $widget_layout = false)
{
    if (!is_array($node)) return;
    $type = isset($node['type']) ? $node['type'] : '';
    if (!$in_part && pg_sw_away_of($node) > 0) $in_part = true;
    if ($type === 'loop_area' && $in_part) {
        if (!pg_sw_list_is_sourced($node)) {
            $errors[] = lang('A part placed outside its widget can only hold one of the widget\'s lists, not the widget\'s own record loop. Remove that element, then save again.');
            return;
        }
    } elseif ($type === 'loop_area') {
        if (!$widget_layout) {
            $errors[] = lang('A list of a widget\'s values stands outside its widget. Move it back into the widget or remove it, then save again.');
            return;
        }
    } elseif (!is_string($type) || $type === '' || !in_array($type, $valid_types, true)) {
        $errors[] = lang(array('string' => 'The page holds an element the editor does not know ({var:1}). Remove it, then save again.', 'vars' => is_scalar($type) ? (string)$type : ''));
        return;
    }
    if (isset($required_props[$type])) {
        foreach ($required_props[$type] as $prop) {
            $val = isset($node['props'][$prop]) ? $node['props'][$prop] : null;
            if ($val === null || $val === '') {
                $errors[] = lang(array('string' => 'An element of the page lacks a setting it needs ({var:1}). Remove it, then save again.', 'vars' => $type . ' / ' . $prop));
            }
        }
    }
    // Region: regionName only required for the types that resolve by name
    // (cregion / dregion / menu / ad / tag_cloud). Singletons exempt.
    if ($type === 'region') {
        $rt = isset($node['props']['regionType']) ? $node['props']['regionType'] : '';
        $name_required = array('ad'=>1,'common'=>1,'designer'=>1,'dynamic'=>1,'menu'=>1,'menu_sequence'=>1,'tag_cloud'=>1);
        if (isset($name_required[$rt])) {
            $rn = isset($node['props']['regionName']) ? $node['props']['regionName'] : '';
            if ($rn === null || $rn === '') {
                $errors[] = lang('A region element of the page has no region chosen. Choose one or remove the element, then save again.');
            }
        }
    }
    if ($depth > 60) { $errors[] = lang('The page is nested too deeply to be saved.'); return; }
    if (isset($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$child) {
            _vt_walk($child, $depth + 1, $valid_types, $required_props, $errors, $in_part, $widget_layout);
        }
        unset($child);
    }
}

/**
 * The first loop among nested shared components that can be reached from
 * $start_ids, as the ids along it (A, B, A), or an empty array.
 *
 * A shared component places others through the shared_ref nodes of its
 * tree_json; the rows are read breadth first in batches, a missing row being
 * a leaf. $override (id => decoded tree) stands for rows whose new tree is
 * not stored yet, so a save can be checked before it is written. The walk
 * stops after a few hundred rows; deeper graphs are not checked further.
 */
function pg_shared_component_cycle($start_ids, $override = array())
{
    $children = array();
    foreach ((array)$override as $oid => $otree) {
        $acc = array();
        if (is_array($otree)) _vt_collect_shared_ids($otree, $acc);
        $children[(int)$oid] = array_map('intval', array_keys($acc));
    }

    $starts = array();
    foreach ((array)$start_ids as $sid) {
        $sid = (int)$sid;
        if ($sid > 0) $starts[$sid] = $sid;
    }
    $frontier = $starts;
    foreach ($children as $oid => $kids) {
        foreach ($kids as $kid) $frontier[$kid] = $kid;
    }
    for ($round = 0; $round < 20 && !empty($frontier) && count($children) < 500; $round++) {
        $need = array();
        foreach ($frontier as $sid) {
            if ($sid > 0 && !isset($children[$sid])) $need[$sid] = $sid;
        }
        $frontier = array();
        if (empty($need)) break;
        $rows = db_items("SELECT id, tree_json FROM shared_components WHERE id IN (" . implode(',', $need) . ")");
        foreach ((is_array($rows) ? $rows : array()) as $r) {
            $rid  = (int)$r['id'];
            $acc  = array();
            $tree = ((string)$r['tree_json'] !== '') ? json_decode((string)$r['tree_json'], true) : null;
            if (is_array($tree)) _vt_collect_shared_ids($tree, $acc);
            $children[$rid] = array_map('intval', array_keys($acc));
            foreach ($children[$rid] as $kid) {
                if (!isset($children[$kid])) $frontier[$kid] = $kid;
            }
        }
        foreach ($need as $sid) {
            if (!isset($children[$sid])) $children[$sid] = array();
        }
    }

    // Depth first over what was read; 1 = on the current path, 2 = done.
    $state = array();
    $path  = array();
    $visit = function ($sid) use (&$visit, &$state, &$path, $children) {
        if (isset($state[$sid])) {
            if ($state[$sid] !== 1) return array();
            $at = array_search($sid, $path, true);
            return array_merge(array_slice($path, (int)$at), array($sid));
        }
        $state[$sid] = 1;
        $path[] = $sid;
        foreach ((isset($children[$sid]) ? $children[$sid] : array()) as $kid) {
            $hit = $visit($kid);
            if (!empty($hit)) return $hit;
        }
        array_pop($path);
        $state[$sid] = 2;
        return array();
    };
    foreach (array_merge(array_keys((array)$override), $starts) as $sid) {
        $hit = $visit((int)$sid);
        if (!empty($hit)) return $hit;
    }
    return array();
}

/**
 * The shared components $ids reach: the ids themselves and every one placed
 * inside them, through any number of levels, each once in the order met.
 * One query a level, at most eight levels (the depth the page draws,
 * _expand_shared_refs()); a missing row is a leaf, a loop ends.
 *
 * @param int[]    $ids    the components a tree places
 * @param callable $fetch  runs a SELECT and returns its rows (db_items())
 * @return int[]
 */
function pg_shared_component_reach_read(array $ids, $fetch)
{
    $seen = array();
    $level = array();
    foreach ($ids as $id) {
        $id = (int)$id;
        if ($id > 0 && !isset($seen[$id])) {
            $seen[$id] = $id;
            $level[$id] = $id;
        }
    }
    for ($depth = 0; $depth < 8 && $level; $depth++) {
        $rows = call_user_func($fetch, "SELECT id, tree_json, system_region_config FROM shared_components WHERE id IN (" . implode(',', $level) . ")");
        $level = array();
        foreach ((is_array($rows) ? $rows : array()) as $row) {
            $tree = json_decode((string)$row['tree_json'], true);
            if (!is_array($tree)) continue;
            $acc = array();
            _vt_collect_shared_ids($tree, $acc);
            foreach (array_keys($acc) as $kid) {
                $kid = (int)$kid;
                if ($kid > 0 && !isset($seen[$kid])) {
                    $seen[$kid] = $kid;
                    $level[$kid] = $kid;
                }
            }
        }
    }
    return array_values($seen);
}

/**
 * The way back of pg_shared_component_reach_read(): the ids themselves and
 * every component placing one of them, through as many levels as a page
 * draws, each once. One query a level.
 *
 * @param int[] $ids
 * @return int[]
 */
function pg_shared_component_holders(array $ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/tree_search.php');
    $held = $level = array_values(array_unique(array_filter(array_map('intval', $ids), function ($id) { return $id > 0; })));
    // The page places the outermost one, so seven levels hold the eighth.
    for ($depth = 0; $depth < 7 && $level; $depth++) {
        $found = array_map('intval', (array)db_values("SELECT id FROM shared_components WHERE " . pg_tree_search_shared_ref_sql('tree_json', $level)));
        $level = array_values(array_diff($found, $held));
        $held  = array_merge($held, $level);
    }
    return $held;
}

// Whether the shared component row is still there.
function pg_shared_component_exists($sid)
{
    $sid = (int)$sid;
    return ($sid > 0) && (db_value("SELECT id FROM shared_components WHERE id = '$sid' LIMIT 1") !== null);
}

// A write to a shared component deleted meanwhile, refused.
function pg_shared_component_gone_message()
{
    return lang('This shared component was deleted meanwhile, so the change to it was not saved.');
}

// The loop refusal, naming the components along it ("Header → Cart → Header").
function pg_shared_component_loop_message($loop)
{
    $ids   = array_values(array_unique(array_map('intval', (array)$loop)));
    $names = array();
    $rows  = $ids ? db_items("SELECT id, name FROM shared_components WHERE id IN (" . implode(',', $ids) . ")") : array();
    foreach ((is_array($rows) ? $rows : array()) as $r) $names[(int)$r['id']] = (string)$r['name'];
    $parts = array();
    foreach ((array)$loop as $sid) {
        $sid = (int)$sid;
        $parts[] = isset($names[$sid]) ? $names[$sid] : ('#' . $sid);
    }
    return lang(array('string' => 'These shared components place each other in a loop: {var:1}', 'vars' => array(implode(' → ', $parts))));
}

// Collect all sharedId values from shared_ref nodes into $acc array (keyed by id).
function _vt_collect_shared_ids($node, &$acc)
{
    if (!is_array($node)) return;
    if (isset($node['type']) && $node['type'] === 'shared_ref') {
        $sid = isset($node['props']['sharedId']) ? (int)$node['props']['sharedId'] : 0;
        if ($sid > 0) $acc[$sid] = true;
        return; // black box
    }
    if (isset($node['children'])) {
        foreach ($node['children'] as $child) _vt_collect_shared_ids($child, $acc);
    }
}

// Remove shared_ref nodes whose sharedId is in $orphan_ids from the tree (recursive).
function _vt_remove_orphans(&$node, $orphan_ids)
{
    if (!is_array($node) || !isset($node['children'])) return;
    $orphan_set = array_flip($orphan_ids); // id → true for O(1) lookup
    $node['children'] = array_values(array_filter($node['children'], function ($child) use ($orphan_set) {
        if (!is_array($child)) return true;
        if (isset($child['type']) && $child['type'] === 'shared_ref') {
            $sid = isset($child['props']['sharedId']) ? (int)$child['props']['sharedId'] : 0;
            return !isset($orphan_set[$sid]);
        }
        return true;
    }));
    foreach ($node['children'] as &$child) {
        _vt_remove_orphans($child, $orphan_ids);
    }
    unset($child);
}

// ========================= SHARED COMPONENT PLACEHOLDER EXPANDER (F9) =========================
//
// Expand `<!--pg-shared-ref:ID-->` markers in an HTML string into fresh renders of
// `shared_components.tree_json`. Called from page-render paths (get_page_content.php, email,
// preview, etc.) after style_code is loaded from the DB.
//
// Guarantees / invariants:
//   * Single pass over the string — O(n) regex, batch SELECT for all ids referenced.
//   * Nested components: a shared component may place others. Their markers in its
//     rendered HTML are expanded recursively; $ancestors carries the ids being expanded
//     above, so a loop that reached the database ends in an inert comment instead of
//     repeating (saving refuses loops — pg_shared_component_cycle()). A depth cap is
//     kept as a further safety net.
//   * Missing / deleted shared components → marker is replaced with an empty string (layout
//     is preserved).
//   * System widgets are left as `<!--pg-system-widget:ID-->` for _expand_system_widgets().
//
function _expand_shared_refs($html, $depth = 0, $ancestors = array())
{
    if ($depth >= 8) return $html; // safety net — nesting this deep is not expanded
    if (strpos($html, '<!--pg-shared-ref:') === false) return $html;

    // Collect every referenced id in one pass
    if (!preg_match_all('/<!--pg-shared-ref:(\d+)-->/', $html, $matches)) return $html;
    $ids = array_unique(array_map('intval', $matches[1]));
    $ids = array_values(array_filter($ids, function ($i) { return $i > 0; }));
    if (empty($ids)) return $html;

    // Batch fetch — one query for every distinct shared id on the page
    // Also fetch system_region_config to detect system widgets.
    $ids_str = implode(',', $ids);
    $rows    = db_page_items("SELECT id, tree_json, system_region_config FROM shared_components WHERE id IN ($ids_str)");
    $by_id   = array();
    if ($rows) {
        foreach ($rows as $r) {
            $by_id[(int)$r['id']] = array(
                'tree_json'            => $r['tree_json'],
                'system_region_config' => $r['system_region_config'],
            );
        }
    }

    // Render each id's tree_json once, then do a single str_replace per marker.
    // System widgets (those with system_region_config) emit a dedicated marker instead
    // of being rendered as static HTML — get_page_content.php processes them later
    // via _expand_system_widgets(), which wires them into the dynamic render pipeline.
    $replacements = array();
    $trees        = array();
    foreach ($ids as $sid) {
        // Placed inside itself, directly or through others: not drawn again.
        if (isset($ancestors[$sid])) {
            $replacements[$sid] = '<!-- pg-shared-ref:' . $sid . ' places itself (loop), not expanded -->';
            continue;
        }
        // Diagnostic comments are admin-visible only (view-source). They appear when:
        //   - shared_components row missing (deleted but still referenced)
        //   - tree_json column NULL/empty (widget never persisted its tree)
        //   - tree_json invalid JSON (corruption)
        //   - tree renders to empty (root.children=[] — empty widget body)
        // Comments are HTML — invisible in browsers, regex-matchable for support.
        if (!isset($by_id[$sid])) {
            $replacements[$sid] = '<!-- pg-shared-ref:' . $sid . ' missing in shared_components -->';
            continue;
        }

        // System widget: defer to dynamic renderer
        if (!empty($by_id[$sid]['system_region_config'])) {
            $replacements[$sid] = '<!--pg-system-widget:' . $sid . '-->';
            continue;
        }

        $tree_json_raw = isset($by_id[$sid]['tree_json']) ? $by_id[$sid]['tree_json'] : '';
        if ($tree_json_raw === '' || $tree_json_raw === null) {
            $replacements[$sid] = '<!-- pg-shared-ref:' . $sid . ' tree_json empty in DB (designer never saved or _flushDirtyShared did not fire) -->';
            continue;
        }

        $sc_tree = json_decode($tree_json_raw, true);
        if (!is_array($sc_tree)) {
            $replacements[$sid] = '<!-- pg-shared-ref:' . $sid . ' tree_json not valid JSON -->';
            continue;
        }
        $trees[$sid]        = $sc_tree;
        // The component's own drawing has each of its options at its first
        // value, as a place with no choice draws it.
        $replacements[$sid] = _pg_shared_tree_html($sid, pg_co_apply_options($sc_tree, array()), $depth, $ancestors);
    }

    return _pg_shared_refs_replace($html, $replacements, $trees, function ($sid, $tree) use ($depth, $ancestors) {
        return _pg_shared_tree_html($sid, $tree, $depth, $ancestors);
    });
}

// One shared component's tree drawn for _expand_shared_refs(): the
// components nested in it expanded with it counted as their ancestor, and
// a hint comment when it draws nothing.
function _pg_shared_tree_html($sid, $sc_tree, $depth = 0, $ancestors = array())
{
    // _render_tree_node emits a marker for every shared_ref it meets: the components
    // nested in this one, expanded here with this one counted as their ancestor.
    $rendered = pg_img_responsive_html(_render_tree_node($sc_tree, 0));
    // Drawn inside a page pass (a component a widget places, a converted
    // common region, a pop-up): its record placeholders are the design's.
    if (pg_page_record_pass_open()) {
        $rendered = pg_page_record_mark($rendered);
    }
    if (strpos($rendered, '<!--pg-shared-ref:') !== false) {
        $rendered = _expand_shared_refs($rendered, $depth + 1, $ancestors + array($sid => true));
    }
    if (trim($rendered) === '') {
        // Tree parsed fine but produced no visible output — most common cause:
        // root.children=[] (widget body is empty). Emit a hint so admin sees it.
        $rendered = '<!-- pg-shared-ref:' . $sid . ' rendered empty (tree has no children) -->';
    }
    return $rendered;
}

// The replace of _expand_shared_refs(), one pass over $html (no re-scan of
// replacement text). $own holds each id's drawing as the component has it;
// $trees the trees of the ones drawn from a tree, for a place with values
// of its own (`<!--pg-place:…-->` before the marker), which $render draws
// once per id and values within this call and never keeps beyond it: the
// page's cached copy is the only one that holds them. A placement marker
// stays before a system widget's marker, which reads it; before anything
// else it is dropped, and a widget's place marker too.
function _pg_shared_refs_replace($html, $own, $trees, $render)
{
    $placed = array();
    // The ids on the page so far: its own, then each drawn component's.
    $taken = pg_html_ids($html);
    $draw  = function ($part) use (&$taken) {
        $part   = pg_shared_fresh_ids($part, $taken);
        $taken += pg_html_ids($part);
        return $part;
    };
    return preg_replace_callback(
        '/(<!--pg-placement:[A-Za-z0-9_-]*-->)?(?:<!--pg-place:([A-Za-z0-9_-]*)-->)?<!--pg-shared-ref:(\d+)-->/',
        function ($m) use ($own, $trees, $render, $draw, &$placed) {
            $sid = (int)$m[3];
            if (!isset($own[$sid])) return '';
            if ($own[$sid] === '<!--pg-system-widget:' . $sid . '-->') return $m[1] . $own[$sid];
            if ($m[2] === '' || !isset($trees[$sid])) return $draw($own[$sid]);
            $key = $sid . ':' . $m[2];
            if (!isset($placed[$key])) {
                $tree    = $trees[$sid];
                $applied = pg_co_place_tree($tree, pg_co_place_decode($m[2]));
                $placed[$key] = ($applied === pg_co_apply_options($tree, array())) ? $own[$sid] : call_user_func($render, $sid, $applied);
            }
            return $draw($placed[$key]);
        },
        $html
    );
}

// The element ids in $html: { id => true }.
function pg_html_ids($html)
{
    if (!preg_match_all('/<[a-z][^<>]*?\sid="([^"]+)"/i', (string)$html, $m)) return array();
    return array_fill_keys($m[1], true);
}

// A drawn component whose ids the page already holds ($taken), as a slider
// or a tab list placed twice: its buttons name their target by id, and an id
// found twice opens the first one; the label of a form's second copy would
// choose in the first. An id the component's own markup names (a "#id" value,
// for, list, aria-controls, aria-labelledby, aria-describedby) takes a
// free one and every such name follows; any other id (a section's anchor)
// stays, and so does one the component's own style or script names. The
// editor's twin for a copied element is _sdCopyFreshIds().
function pg_shared_fresh_ids($html, $taken)
{
    $ids = array_intersect_key(pg_html_ids($html), $taken);
    if (empty($ids)) return $html;

    $own_code = preg_match_all('/<(script|style)\b.*?<\/\1\s*>/is', $html, $m) ? implode("\n", $m[0]) : '';
    $refs = '/(\s(?:(?:aria-(?:controls|labelledby|describedby)|for|list)="|(?:href|data-[a-z-]+)="#))([^"]+)"/i';
    $named = array();
    if (preg_match_all($refs, $html, $m)) {
        $named = array_fill_keys(preg_split('/\s+/', implode(' ', $m[2])), true);
    }

    $map  = array();
    $held = $taken + pg_html_ids($html);
    foreach (array_keys($ids) as $id) {
        $id = (string)$id;
        if (!isset($named[$id])) continue;
        if ($own_code !== '' && preg_match('/(?<![\w-])' . preg_quote($id, '/') . '(?![\w-])/', $own_code)) continue;
        $base = preg_replace('/_\d+$/', '', $id);
        $k = 2;
        while (isset($held[$base . '_' . $k])) $k++;
        $map[$id] = $base . '_' . $k;
        $held[$map[$id]] = true;
    }
    if (empty($map)) return $html;

    // Tags only: a script's and a style's text stay as they are.
    return preg_replace_callback('/<(script|style)\b.*?<\/\1\s*>|<[a-z][^<>]*>/is', function ($tag) use ($map, $refs) {
        if (!empty($tag[1])) return $tag[0];
        $out = preg_replace_callback('/(\sid=")([^"]+)"/i', function ($a) use ($map) {
            return $a[1] . (isset($map[$a[2]]) ? $map[$a[2]] : $a[2]) . '"';
        }, $tag[0]);
        return preg_replace_callback($refs, function ($a) use ($map) {
            return $a[1] . implode('', array_map(function ($t) use ($map) {
                return isset($map[$t]) ? $map[$t] : $t;
            }, preg_split('/(\s+)/', $a[2], -1, PREG_SPLIT_DELIM_CAPTURE))) . '"';
        }, $out);
    }, $html);
}

// ========================= SYSTEM WIDGET MARKER EXPANSION =======================================
//
// `_expand_shared_refs()` emits `<!--pg-system-widget:ID-->` for every shared component that
// carries a `system_region_config` JSON. This function resolves those markers by calling the
// appropriate dynamic renderer (get_form_list_view.php, catalog renderer, etc.) using the
// compiled templates stored in system_region_config.
//
// URL param namespace: `page_number` / `query` GET strings are shared across the page —
// multiple system widgets on the same page therefore share pagination/search state.
// (We don't use bare `page` because Pinegrap's router reserves it for the URL slug.)
//
// Called from get_page_content.php immediately after _expand_system_widgets() in the pipeline.
function _expand_system_widgets($html, $mode = 'preview', $email = false)
{
    if (strpos($html, '<!--pg-system-widget:') === false) return $html;

    if (!preg_match_all('/<!--pg-system-widget:(\d+)-->/', $html, $matches)) return $html;
    $ids     = array_unique(array_map('intval', $matches[1]));
    $ids     = array_values(array_filter($ids, function ($i) { return $i > 0; }));
    if (empty($ids)) return $html;

    // Batch fetch configs + tree_json
    $ids_str = implode(',', $ids);
    $rows    = db_items(
        "SELECT id, name, tree_json, system_region_config
         FROM shared_components
         WHERE id IN ($ids_str) AND system_region_config IS NOT NULL"
    );
    $configs = array();
    if ($rows) {
        foreach ($rows as $r) {
            $cfg = json_decode($r['system_region_config'], true);
            if (!is_array($cfg)) continue;
            $cfg['_name']      = $r['name'];
            $cfg['_tree_json'] = $r['tree_json'];  // stored for template compilation
            $configs[(int)$r['id']] = $cfg;
        }
    }
    // The editor's Preview renders the trees and settings it holds now,
    // saved or not (pg_designer_preview_widgets()).
    foreach (pg_sw_preview_overrides() as $ov_sid => $ov) {
        if (!in_array((int)$ov_sid, $ids, true)) continue;
        $ov_cfg = is_array($ov['cfg']) ? $ov['cfg'] : (isset($configs[$ov_sid]) ? $configs[$ov_sid] : null);
        if (!is_array($ov_cfg)) continue;
        $ov_cfg['_name']      = isset($configs[$ov_sid]['_name']) ? $configs[$ov_sid]['_name'] : '';
        $ov_cfg['_tree_json'] = ($ov['tree_json'] !== '') ? $ov['tree_json']
                              : (isset($configs[$ov_sid]['_tree_json']) ? $configs[$ov_sid]['_tree_json'] : '');
        $configs[(int)$ov_sid] = $ov_cfg;
    }
    // The parts of a detail widget placed elsewhere on the page go to the
    // end of its main loop, so its renderer draws them from its record; each
    // is cut out of the widget's output and put where its marker stands
    // (widgets_parts_anywhere.php). Before the default parts below: a block
    // moved out as a part is placed, so its default is not added again.
    // Keys are unique to this pass: a nested pass has its own.
    static $away_pass = 0;
    $away_prefix = 'p' . (++$away_pass) . '.';
    $away = pg_sw_away_hand($html, $configs, $away_prefix);
    $away_spans = array();

    // A saved tree still binding a token a default part now draws gets the
    // part here, the one door every render passes (widgets_parts.php). The
    // label of a catalog path is then said in the page's language.
    foreach ($configs as $c_sid => $c_cfg) {
        $configs[$c_sid]['_tree_json'] = pg_sw_say_labels(pg_sw_default_parts_apply(
            $c_cfg['_tree_json'], isset($c_cfg['regionType']) ? (string)$c_cfg['regionType'] : '', $c_cfg, $email
        ));
    }

    // A widget's records show their pictures through bound ^^tokens^^, so
    // their srcset is written on each widget's finished output
    // (pg_img_responsive_html()). Not in an e-mail, which takes none. Rich
    // text written for the classic theme keeps its pictures in their column
    // on a Bootstrap 5 page through the same pass (pg_img_fluid_alias()).
    $render = function ($m, $placement = array()) use ($configs, $mode, $email) {
            $sid = (int)$m[1];
            if (!isset($configs[$sid])) return '';

            $cfg         = $configs[$sid];
            $region_type = isset($cfg['regionType']) ? $cfg['regionType'] : '';
            // This placement may narrow what the widget shows (widgets_placement.php).
            if ($placement) {
                $cfg = pg_sw_placement_narrow(is_string($region_type) ? $region_type : '', $cfg, $placement, 'pg_sw_placement_group_within');
            }
            $tree_json   = isset($cfg['_tree_json']) ? $cfg['_tree_json'] : '';

            // A widget whose site feature is switched off (Calendars, the
            // shop) draws nothing (pg_sw_feature_off()).
            if (pg_sw_feature_off($region_type) !== '') return '';
            // A product group or calendar list a carried design left not set
            // would read as "every one": nothing until it is chosen again.
            if (pg_sw_not_set_holds($cfg) || pg_sw_not_set_holds($placement)) return '';

            // The widget points at a custom form via page.page_id. Field name evolved:
            //   custom_form_page_id  ← current (matches Pinegrap's existing convention)
            //   form_page_id         ← prior iteration
            //   source_page          ← original (page name string)
            // All three resolve to the same thing — page.page_id of the custom form.
            $form_pid = 0;
            if (isset($cfg['custom_form_page_id']) && (int)$cfg['custom_form_page_id'] > 0) {
                $form_pid = (int)$cfg['custom_form_page_id'];
            } elseif (isset($cfg['form_page_id']) && (int)$cfg['form_page_id'] > 0) {
                $form_pid = (int)$cfg['form_page_id'];
            } elseif (!empty($cfg['source_page'])) {
                $form_pid = (int)db_value(
                    "SELECT page_id FROM page WHERE page_name = '" . e($cfg['source_page']) . "' LIMIT 1"
                );
            }

            // 'form_list_view' (current scope) — list submissions of the chosen custom form.
            // Legacy regionType values are accepted so older widgets keep rendering
            // without requiring users to re-save them.
            $is_form_list_view = (
                $region_type === 'form_list_view' ||
                $region_type === 'submitted_forms_list' ||
                $region_type === 'form_list' ||
                $region_type === 'blog_list'
            );
            if ($is_form_list_view && $form_pid > 0) {
                // Pass the raw tree_json to _render_system_widget_form_list — it splits
                // the tree itself (loop_area extraction) and decides what to render
                // statically vs per-record. _apply_bindings() inside _render_*_html turns
                // any node.props._bindings entries into ^^fieldName^^ tokens that get
                // replaced per-record by the renderer.
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                return _render_system_widget_form_list($form_pid, $tree_json, $sid, $cfg);
            }

            // 'catalog_listing' — list products from a chosen product_group (or all
            // groups when product_group_id = 0). Loop_area/static split is handled
            // inside the renderer, mirroring the form_list_view pattern.
            if ($region_type === 'catalog_listing') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                $product_group_id = isset($cfg['product_group_id']) ? (int)$cfg['product_group_id'] : 0;
                pg_widget_load('catalog');
                return _render_system_widget_catalog_listing($product_group_id, $tree_json, $sid, $cfg);
            }

            // 'catalog_item_view' — single product detail. Resolves the product from
            // the URL path segment (/page_name/product_address_name) or ?pid=N fallback.
            // Renders the loop_area template ONCE. Companion to catalog_listing: list rows
            // link here via ^^__detail_url^^. Optional product_group_id acts as a
            // security filter (restricts rendering to products in that group).
            if ($region_type === 'catalog_item_view') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                $product_group_id = isset($cfg['product_group_id']) ? (int)$cfg['product_group_id'] : 0;
                pg_widget_load('catalog');
                return pg_sw_name_quantity_boxes(pg_sw_quantity_boxes_as_text(
                    _render_system_widget_catalog_item_view($product_group_id, $tree_json, $sid, $cfg), '/^quantity$/'
                ), '/^quantity$/');
            }

            // 'form_item_view' — single submitted-form detail. Reads ?r= from URL,
            // resolves to one row of `forms` joined to `form_data`, replaces tokens
            // in the loop_area template ONCE (no per-record iteration). Companion
            // to form_list_view: list rows link here via ^^__detail_url^^.
            if ($region_type === 'form_item_view' && $form_pid > 0) {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                return _render_system_widget_form_item_view($form_pid, $tree_json, $sid, $cfg);
            }

            // 'my_account' — logged-in user's account info and optionally their form
            // submissions. No required source param (reads USER_ID from session).
            if ($region_type === 'my_account') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                return _render_system_widget_my_account($tree_json, $sid, $cfg);
            }

            // 'login_form' — the sign-in form, posting to index.php. $mode: an
            // editor sees the form even while signed in.
            if ($region_type === 'login_form') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                return _render_system_widget_login_form($tree_json, $sid, $cfg, $mode);
            }

            // 'forgot_password' — the reset-request form, posting to
            // forgot_password.php.
            if ($region_type === 'forgot_password') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                return _render_system_widget_forgot_password($tree_json, $sid, $cfg, $mode);
            }

            // 'search_results' — the site search for ?query=, loop_area per result;
            // tokens listed at the renderer.
            if ($region_type === 'search_results') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                return _render_system_widget_search_results($tree_json, $sid, $cfg);
            }

            // 'registration' — the sign-up form, posting to
            // registration_entrance.php. $mode: an editor sees the form even
            // while signed in.
            if ($region_type === 'registration') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                // The store's KVKK lines go in front of the sign-up button.
                $kvkk_values = pg_legal_documents_form_values('register');
                return pg_legal_kvkk_signup_inject(_render_system_widget_registration($tree_json, $sid, $cfg, $mode), $kvkk_values);
            }

            // An account's cart the browser names is drawn without anything
            // of a person until that account signs in (cart_held.php).
            if (($held_cart = pg_cart_held_page($region_type)) !== '') {
                return $held_cart;
            }

            // 'shopping_cart' — renders the active session cart with loop_area per item.
            // Static tokens: ^^__cart_total^^, ^^__cart_count^^, ^^__checkout_url^^.
            // Loop tokens: ^^__item_name^^, ^^__item_qty^^, ^^__item_price^^,
            //              ^^__item_total^^, ^^__item_image^^, ^^__item_url^^,
            //              ^^__item_remove_url^^.
            if ($region_type === 'shopping_cart') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                pg_widget_load('cart');
                // A cart in a market prints as it is, in its currency.
                return pg_sw_name_quantity_boxes(pg_market_cart_drawn(function () use ($tree_json, $sid, $cfg) {
                    return _render_system_widget_shopping_cart($tree_json, $sid, $cfg);
                }), '/^quantities\[(\d+)\]$/', 'pg_sw_order_line_names');
            }

            // 'express_order' — single-page checkout: cart + billing + shipping (when needed)
            //   + payment methods. Submits to legacy `express_order.php` action handler so
            //   all order/payment plumbing (including Iyzipay 3DS, PayPal Express, etc.)
            //   is reused unchanged. Designer uses bindable sections for layout control.
            //
            //   Bindable sections (designer-placed via _bindings.section='X'):
            //     cart_summary, special_offer, gift_card_code,
            //     shipping_address, billing_address, custom_billing,
            //     payment_methods, order_totals, terms_checkbox
            //
            //   Bindable actions (designer-placed via _bindings.action='X'):
            //     submit_purchase  → name=submit_purchase_now (final order submit)
            //     submit_update    → name=submit_update (recalc cart, formnovalidate)
            //
            //   The renderer also handles 3DSecure callbacks (`?mode=...`) by forwarding
            //   the request to express_order.php verbatim — so paid-by-3DS flows that
            //   land back on the page complete cleanly without re-rendering the form.
            if ($region_type === 'express_order') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                // The visitor's last submit is read before rendering: the
                // widget drops the form from the session as it draws.
                $legal_values = pg_legal_documents_form_values('express_order');
                pg_widget_load('cart');
                return pg_legal_documents_inject(pg_sw_quantity_boxes_as_text(pg_market_cart_drawn(function () use ($tree_json, $sid, $cfg) {
                    return _render_system_widget_express_order($tree_json, $sid, $cfg);
                }), '/^quantity\[\d+\]$/'), $legal_values);
            }

            // 'order_view' — renders a single completed order (id from $_GET['order_id']).
            // Static tokens: ^^__order_no^^, ^^__order_date^^, ^^__order_status^^,
            //                ^^__order_total^^, ^^__shipping_address^^.
            // Loop tokens: ^^__item_name^^, ^^__item_qty^^, ^^__item_price^^,
            //              ^^__item_total^^, ^^__item_image^^.
            if ($region_type === 'order_view') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                return _render_system_widget_order_view($tree_json, $sid, $cfg);
            }

            // 'membership' — the membership activation form, posting to
            // membership_entrance.php. $mode: an editor sees the form even
            // while signed in.
            if ($region_type === 'membership') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                $kvkk_values = pg_legal_documents_form_values('membership_entrance');
                return pg_legal_kvkk_signup_inject(_render_system_widget_membership($tree_json, $sid, $cfg, $mode), $kvkk_values);
            }

            // 'custom_form' — a form drawn in the editor; its controls are its
            // fields. No loop_area iteration.
            // Tokens: ^^__form_title^^, ^^__error_message^^, ^^__success_message^^
            // $mode decides whether office-use-only controls are shown.
            if ($region_type === 'custom_form') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                return _render_system_widget_custom_form($tree_json, $sid, $cfg, $mode);
            }

            // 'calendar_view' — the events of the widget's calendars (monthly, weekly
            // or upcoming), loop_area per occurrence; tokens listed at the renderer.
            if ($region_type === 'calendar_view') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                return _render_system_widget_calendar_view($tree_json, $sid, $cfg);
            }

            // 'calendar_event_view' — one event occurrence (?id=, ?recurrence_number=),
            // the page a calendar_view widget's events link to.
            if ($region_type === 'calendar_event_view') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                return _render_system_widget_calendar_event_view($tree_json, $sid, $cfg);
            }

            // The account widgets (widgets_account.php): each posts to the
            // processor of the legacy page type it stands in for. The login
            // region is the header's view of the session. Each is drawn by
            // _render_system_widget_<kind>() of that file.
            if (in_array($region_type, array('login_region', 'logout', 'change_password', 'set_password', 'account_profile',
                'email_preferences', 'address_book', 'account_security', 'account_invoices', 'account_email'), true)) {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                pg_widget_load('account');
                return call_user_func('_render_system_widget_' . $region_type, $tree_json, $sid, $cfg, $mode);
            }

            // 'wishlist' — Favourites, the visitor's saved products
            // (widgets_wishlist.php).
            if ($region_type === 'wishlist') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                pg_widget_load('wishlist');
                return _render_system_widget_wishlist($tree_json, $sid, $cfg, $mode);
            }

            // 'cart_link' — the header's cart (widgets_cart_link.php).
            if ($region_type === 'cart_link') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                pg_widget_load('cart_link');
                return _render_system_widget_cart_link($tree_json, $sid, $cfg, $mode);
            }

            // 'error_page' — the site's error screen (widgets_error.php):
            // get_error_screen() renders the page that carries it.
            if ($region_type === 'error_page') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                pg_widget_load('error');
                return _render_system_widget_error_page($tree_json, $sid, $cfg, $mode);
            }

            // 'language_switcher' — the site's languages, each linking to this
            // page in that language (widgets_language.php).
            if ($region_type === 'language_switcher') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                pg_widget_load('language');
                return _render_system_widget_language_switcher($tree_json, $sid, $cfg, $mode);
            }

            // 'comments' — the drawn page's comment thread and the form that
            // adds a comment to it (widgets_comments.php). The layout is the
            // widget's; the comments and their settings are the page's.
            if ($region_type === 'comments') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                pg_widget_load('comments');
                return _render_system_widget_comments($tree_json, $sid, $cfg, $mode);
            }

            // 'shipping_address_and_arrival' — the first step of the classic
            // checkout, posting to shipping_address_and_arrival.php
            // (widgets_shipping_address.php).
            if ($region_type === 'shipping_address_and_arrival') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                pg_widget_load('shipping_address');
                return _render_system_widget_shipping_address_and_arrival($tree_json, $sid, $cfg, $mode);
            }

            // 'shipping_method' — the second step of the classic checkout,
            // posting to shipping_method.php (widgets_shipping_method.php).
            if ($region_type === 'shipping_method') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                pg_widget_load('shipping_method');
                // A cart in a market prints as it is, in its currency.
                return pg_market_cart_drawn(function () use ($tree_json, $sid, $cfg, $mode) {
                    return _render_system_widget_shipping_method($tree_json, $sid, $cfg, $mode);
                });
            }

            // 'order_form' — the classic order form: a product group's
            // products put into the cart at once, posting to order_form.php
            // (widgets_order_form.php).
            if ($region_type === 'order_form') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                pg_widget_load('order_form');
                return _render_system_widget_order_form($tree_json, $sid, $cfg, $mode);
            }

            // 'folder_view' — the classic folder view: the pages and files
            // of the page's folder and the folders below it
            // (widgets_folder_view.php).
            if ($region_type === 'folder_view') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                pg_widget_load('folder_view');
                return _render_system_widget_folder_view($tree_json, $sid, $cfg, $mode);
            }

            // 'photo_gallery' — the classic photo gallery: the albums and
            // photos of the page's folder (widgets_photo_gallery.php).
            if ($region_type === 'photo_gallery') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                pg_widget_load('photo_gallery');
                return _render_system_widget_photo_gallery($tree_json, $sid, $cfg, $mode);
            }

            // 'affiliate_sign_up_form' — the classic affiliate sign up form,
            // posting to affiliate_sign_up_form.php (widgets_affiliate_sign_up.php).
            if ($region_type === 'affiliate_sign_up_form') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                pg_widget_load('affiliate_sign_up');
                return _render_system_widget_affiliate_sign_up_form($tree_json, $sid, $cfg, $mode);
            }

            // 'menu_region' — one of the site's menus, its items kept in
            // the menu screen (widgets_menu.php).
            if ($region_type === 'menu_region') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                pg_widget_load('menu');
                return _render_system_widget_menu_region($tree_json, $sid, $cfg, $mode);
            }

            // 'menu_sequence_region' — the pages before and after this one
            // in a menu (widgets_menu.php).
            if ($region_type === 'menu_sequence_region') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                pg_widget_load('menu');
                return _render_system_widget_menu_sequence_region($tree_json, $sid, $cfg, $mode);
            }

            // 'ad_region' — the ads of an ad region (widgets_ad_region.php).
            if ($region_type === 'ad_region') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                pg_widget_load('ad_region');
                return _render_system_widget_ad_region($tree_json, $sid, $cfg, $mode);
            }

            // 'tag_cloud_region' — the keywords of a search results page (widgets_tag_cloud.php).
            if ($region_type === 'tag_cloud_region') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                pg_widget_load('tag_cloud');
                return _render_system_widget_tag_cloud_region($tree_json, $sid, $cfg, $mode);
            }

            // 'google_reviews' — the business's Google rating and reviews (widgets_google_reviews.php).
            if ($region_type === 'google_reviews') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                pg_widget_load('google_reviews');
                return _render_system_widget_google_reviews($tree_json, $sid, $cfg, $mode);
            }

            // 'booking' — appointments: service, staff, day, time and the
            // hold (widgets_booking.php).
            if ($region_type === 'booking') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                pg_widget_load('booking');
                return _render_system_widget_booking($tree_json, $sid, $cfg, $mode);
            }

            // 'accessibility_statement' — the statement from Site Settings and
            // the nightly accessibility report (widgets_accessibility.php).
            if ($region_type === 'accessibility_statement') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                pg_widget_load('accessibility');
                return _render_system_widget_accessibility_statement($tree_json, $sid, $cfg, $mode);
            }

            // 'data_view' — a Data table as a chart or a table, read under its
            // site access (widgets_data_view.php). No layout is needed: the
            // view follows it when no part is bound.
            if ($region_type === 'data_view') {
                pg_widget_load('data_view');
                return _render_system_widget_data_view($tree_json, $sid, $cfg, $mode);
            }

            // 'billing_information' — the third step of the classic checkout,
            // posting to billing_information.php (widgets_billing_information.php).
            if ($region_type === 'billing_information') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                pg_widget_load('billing_information');
                return _render_system_widget_billing_information($tree_json, $sid, $cfg, $mode);
            }

            // 'order_preview' — the last step of the classic checkout,
            // posting to order_preview.php (widgets_order_preview.php). The
            // visitor's last submit is read before rendering, as for the
            // express order: the widget drops the form from the session.
            if ($region_type === 'order_preview') {
                if (!$tree_json) return '<!-- pg-system-widget:' . $sid . ' has no tree_json (designer never saved) -->';
                $legal_values = pg_legal_documents_form_values('order_preview');
                pg_widget_load('order_preview');
                return pg_legal_documents_inject(_render_system_widget_order_preview($tree_json, $sid, $cfg, $mode), $legal_values);
            }

            // Future region types handled here.
            // For now return empty — renders nothing rather than a broken page.
            return '';
        };

    // Each render runs inside its widget's scope, in which a node with a
    // value condition is drawn between markers; the finish pass resolves
    // them on the widget's own output (widgets_finish.php).
    // $form_ids: the element ids of the forms drawn so far. A form widget
    // placed twice, or a copy of it, gets ids of its own in the later place.
    $form_ids = array();
    $html = preg_replace_callback(
        '/(?:<!--pg-placement:([A-Za-z0-9_-]*)-->)?<!--pg-system-widget:(\d+)-->/',
        function ($m) use ($render, $email, $configs, $away, &$away_spans, &$form_ids) {
            $sid       = (int)$m[2];
            $placement = ($m[1] !== '') ? pg_sw_placement_decode($m[1]) : array();
            $m         = array($m[0], $sid);
            $kind  = (isset($configs[$sid]['regionType']) && is_string($configs[$sid]['regionType'])) ? $configs[$sid]['regionType'] : '';
            $scope = pg_sw_finish_open(array('sid' => $sid, 'kind' => $kind, 'email' => $email));
            try {
                $out = $render($m, $placement);
            } finally {
                pg_sw_finish_close();
            }
            $out = pg_shop_html_with_texts(pg_sw_finish_widget_html($out, $scope));
            if (!$email) $out = pg_img_responsive_html(pg_img_empty_src_fallback(pg_img_fluid_alias($out)));
            if ($kind === 'custom_form') {
                $out = pg_shared_fresh_ids($out, $form_ids);
                $form_ids += pg_html_ids($out);
            }
            if (isset($away[$sid])) $away_spans += pg_sw_away_take($out, array_keys($away[$sid]));
            return pg_sw_drawn_mark($out, pg_sw_drawn_name(isset($configs[$sid]['_name']) ? $configs[$sid]['_name'] : '', $kind));
        },
        $html
    );
    if (!$away) return $html;
    return pg_sw_away_place($html, $away_spans, $away_prefix, array_keys($away));
}

/**
 * The markers a system widget's render leaves behind. A widget's layout may
 * place shared components and other widgets; their markers only appear in the
 * widget's output, after the page's own pass of _expand_shared_refs() and
 * _expand_system_widgets(). Resolved here, at most four levels deep.
 */
function pg_expand_nested_components($html, $mode = 'preview', $email = false)
{
    for ($level = 0; $level < 4; $level++) {
        $has_refs    = strpos($html, '<!--pg-shared-ref:') !== false;
        $has_widgets = strpos($html, '<!--pg-system-widget:') !== false;
        if (!$has_refs && !$has_widgets) break;
        if ($has_refs) $html = _expand_shared_refs($html);
        if (strpos($html, '<!--pg-system-widget:') !== false) {
            $html = _expand_system_widgets($html, $mode, $email);
        }
    }
    return $html;
}

// Returns a name that does not yet exist in shared_components (the panel's
// create and rename, the region conversions).
// If $desired is already taken, appends " [1]", " [2]", ... until a free slot is found.
function _sc_unique_name($desired)
{
    $base = $desired;
    $name = $base;
    $i    = 1;
    while (db_value("SELECT COUNT(*) FROM shared_components WHERE name = '" . e($name) . "'") > 0) {
        $name = $base . ' [' . $i . ']';
        $i++;
    }
    return $name;
}

/**
 * Inserts a shared component row, its name made free first
 * (_sc_unique_name()): the panel's create, which the Page Design Studio's
 * new widgets and component copies post to, and the component copy a
 * duplicated converted common region gets
 * (pg_common_region_duplicate_component()).
 *
 * @param array $row      name, tree_json; optional description,
 *                        system_region_config (null for none), category,
 *                        content_editable (written only when given: the
 *                        column needs pg_shared_component_content_ready())
 * @param int   $user_id  created_by
 * @return array|null  array('id' => int, 'name' => string), null when the insert failed
 */
function pg_shared_component_insert(array $row, $user_id)
{
    $name = _sc_unique_name((string) $row['name']);
    $now = time();
    $cols = array(
        'name' => $name,
        'description' => isset($row['description']) ? (string) $row['description'] : '',
        'tree_json' => (string) $row['tree_json'],
        'system_region_config' => isset($row['system_region_config']) ? (string) $row['system_region_config'] : null,
        'category' => isset($row['category']) ? (string) $row['category'] : '',
        'created_by' => (int) $user_id,
        'created_at' => $now,
        'updated_at' => $now,
    );
    if (array_key_exists('content_editable', $row)) {
        $cols['content_editable'] = $row['content_editable'] ? 1 : 0;
    }
    // db_q(): a failed insert answers false instead of ending the request,
    // so a caller can undo what it wrote before.
    if (!db_q("INSERT INTO shared_components (" . implode(', ', array_keys($cols)) . ")
            VALUES (" . implode(', ', array_fill(0, count($cols), '?')) . ")", array_values($cols))) {
        return null;
    }
    $sid = (int) mysqli_insert_id(db::$con);
    return ($sid > 0) ? array('id' => $sid, 'name' => $name) : null;
}

/**
 * The HTML of a shared component drawn where a classic <cregion> tag of a
 * converted common region stands. The page's own passes for components,
 * widgets and custom PHP have run by the time the common regions are
 * replaced, so the component goes through them here.
 *
 * @param int    $sid    shared component id
 * @param string $mode   page render mode
 * @param bool   $email  drawn for an e-mail
 * @return string
 */
function pg_common_region_component_html($sid, $mode = 'preview', $email = false)
{
    return pg_common_region_component_finish(
        pg_expand_nested_components('<!--pg-shared-ref:' . (int)$sid . '-->', $mode, $email), $email);
}

/**
 * The page passes a component drawn after them still needs, in the page's
 * order: links kept by page id pointed at the page's current address, page
 * conditions (signed in, cart, audience) decided and the record's values
 * filled in, then custom PHP. Without them a converted common region or a
 * designed pop-up showed every conditional element to every visitor.
 *
 * @param string $html  the component drawn, nested components expanded
 * @param bool   $email drawn for an e-mail
 * @return string
 */
function pg_common_region_component_finish($html, $email = false)
{
    if (stripos($html, 'data-pg-page-link=') !== false && function_exists('pg_page_link_expand')) {
        $html = pg_page_link_expand($html);
    }
    if ((strpos($html, '<!--pg-pf:') !== false || strpos($html, '{pg-r') !== false || strpos($html, 'data-pg-year') !== false) && function_exists('pg_page_facts_apply')) {
        $html = pg_page_facts_apply($html, $email);
    }
    if (strpos($html, '<!--pg-custom-php:') !== false) {
        $html = _expand_custom_php($html);
    }
    return $html;
}

// Walk a widget tree (deep clone) and locate the FIRST loop_area node without
// props.source, the main loop. A loop_area with props.source is a list inside
// a record (widgets_lists.php): it is skipped with everything in it, so a
// tree whose only loop_area is a list splits as one without a loop. Replaces
// the main loop in-place with a custom_html marker (`<!--pg-loop-slot-->`) so
// the static portion of the widget renders normally with a placeholder where
// the loop output will land.
// Returns: array(
//   'static_tree'    => deep-cloned tree with loop_area replaced by marker (or original
//                       tree if no loop_area was found),
//   'loop_children'  => the loop_area's children array (per-record template), or null
//                       if no loop_area exists; inside a widget render, between two
//                       row marks when the template uses a row position token,
//   'loop_parent'    => the element the records print into: its tag in lower
//                       case ('ul', 'tbody', 'div'), 'row' for a grid row,
//                       '' when the loop_area sits at the top of the widget.
// )
// With $outside_markers, an element that may not hold anything but its rows
// (a list, a table, a definition list) also gets `<!--pg-loop-before-->` and
// `<!--pg-loop-after-->` beside it, where a search box or a pagination can
// go without breaking the markup.
function _split_widget_tree($tree, $outside_markers = false)
{
    if (!is_array($tree)) return array('static_tree' => $tree, 'loop_children' => null, 'loop_parent' => '');
    // Deep-clone via JSON round-trip — the tree is small (a single widget), so this is fine.
    $clone = json_decode(json_encode($tree), true);

    // The path of child indexes from the root to the first loop_area that is
    // not a list; a list holds no main loop.
    $find = function ($node, $path) use (&$find) {
        if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) return null;
        foreach ($node['children'] as $i => $child) {
            if (pg_sw_list_is_sourced($child)) continue;
            if (isset($child['type']) && $child['type'] === 'loop_area') return array_merge($path, array($i));
            $found = $find($child, array_merge($path, array($i)));
            if ($found !== null) return $found;
        }
        return null;
    };
    $path = $find($clone, array());
    if ($path === null) return array('static_tree' => $clone, 'loop_children' => null, 'loop_parent' => '');

    $marker = function ($html) {
        return array('type' => 'content', 'props' => array('contentType' => 'custom_html', 'html' => $html), 'children' => array());
    };

    // The loop_area's parent, and the parent's parent.
    $parent = &$clone;
    $grand  = null;
    foreach (array_slice($path, 0, -1) as $i) {
        $grand  = &$parent;
        $parent = &$parent['children'][$i];
    }
    $index = end($path);
    $loop  = $parent['children'][$index];
    $parent['children'][$index] = $marker('<!--pg-loop-slot-->');

    $type = isset($parent['type']) ? $parent['type'] : '';
    if ($type === 'root' || $type === 'loop_area') {
        $tag = '';
    } elseif ($type === 'row') {
        $tag = 'row';
    } elseif ($type === 'semantic') {
        $tag = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', isset($parent['props']['tag']) ? (string)$parent['props']['tag'] : '')) ?: 'div';
    } else {
        $tag = 'div';
    }

    if ($outside_markers && $grand !== null && pg_sw_loop_parent_is_closed($tag)) {
        $at = $path[count($path) - 2];
        array_splice($grand['children'], $at, 1, array($marker('<!--pg-loop-before-->'), $grand['children'][$at], $marker('<!--pg-loop-after-->')));
    }
    unset($parent, $grand);

    // A row template that uses a row position token (__loop_index and the
    // rest) is drawn between two row marks while a widget renders, so the
    // finish pass can number every copy the renderer prints
    // (widgets_finish.php). An empty loop gets none.
    $loop_children = isset($loop['children']) && is_array($loop['children']) ? $loop['children'] : array();
    if (pg_sw_finish_uses_positions($loop_children)) {
        list($row_open, $row_close) = pg_sw_finish_row_marks(pg_sw_marker_nonce());
        $loop_children = array_merge(array($marker($row_open)), $loop_children, array($marker($row_close)));
    }

    return array(
        'static_tree'   => $clone,
        'loop_children' => $loop_children,
        'loop_parent'   => $tag,
    );
}

// The visitor's query parameters a widget's own links start from: those of
// _pg_sw_query_params() (widgets.php), which drops the router's page name on
// a pretty address, so a page link reads /blog?page_number=2 and not
// /blog?page=blog&page_number=2.
function _pg_sw_link_params()
{
    if (function_exists('_pg_sw_query_params')) return _pg_sw_query_params();
    return is_array($_GET) ? $_GET : array();
}

// Helper: build a URL query string with one or more keys removed.
// Avoids chained `_pg_sw_build_query` calls when clearing multiple filters
// at once (active filter chips' clear-all link, price chip's bilateral
// pmin+pmax clear).
function _build_clear_filters_query($keys_to_clear)
{
    $params = _pg_sw_link_params();
    foreach ($keys_to_clear as $k) {
        if (isset($params[$k])) unset($params[$k]);
    }
    return http_build_query($params);
}

// Build a URL query string with ONE parameter changed (or removed if value is '').
// Optionally clears a SECOND parameter at the same time — used by the search box
// "clear" button which resets both the query and the page index in one step.
// Preserves all OTHER current $_GET params verbatim, except the router's
// page name on a pretty address (_pg_sw_link_params()).
function _pg_sw_build_query($key, $value, $reset_key = null, $reset_value = null)
{
    $params = _pg_sw_link_params();
    if ($value === '' || $value === null) {
        unset($params[$key]);
    } else {
        $params[$key] = (string)$value;
    }
    if ($reset_key !== null) {
        if ($reset_value === '' || $reset_value === null) {
            unset($params[$reset_key]);
        } else {
            $params[$reset_key] = (string)$reset_value;
        }
    }
    return http_build_query($params);
}

/**
 * Append/replace a single query-string parameter on a URL while keeping
 * everything else (path, fragment, other query keys) intact.
 *
 * Used by catalog_listing's "Add to cart (stay on page)" mode to produce
 * URLs like "/urunler?cart_added=42" so the post-add redirect lands on the
 * exact same listing page (with the toast trigger appended) instead of
 * losing pagination/filter state through a full page swap.
 *
 * Strips the existing key first so repeat clicks don't accumulate
 * duplicate `cart_added=` entries on the URL.
 */
function _pg_sw_append_query($url, $key, $value)
{
    if ($url === '') return '?' . urlencode($key) . '=' . urlencode($value);
    $hash_pos = strpos($url, '#');
    $hash = '';
    if ($hash_pos !== false) {
        $hash = substr($url, $hash_pos);
        $url  = substr($url, 0, $hash_pos);
    }
    $q_pos = strpos($url, '?');
    $base  = $q_pos === false ? $url : substr($url, 0, $q_pos);
    $query = $q_pos === false ? ''  : substr($url, $q_pos + 1);
    if ($query !== '') {
        $pairs = explode('&', $query);
        $kept  = array();
        foreach ($pairs as $pair) {
            $eq = strpos($pair, '=');
            $pname = $eq === false ? $pair : substr($pair, 0, $eq);
            if (urldecode($pname) === $key) continue;
            $kept[] = $pair;
        }
        $kept[] = urlencode($key) . '=' . urlencode($value);
        return $base . '?' . implode('&', $kept) . $hash;
    }
    return $base . '?' . urlencode($key) . '=' . urlencode($value) . $hash;
}

// ========================= CUSTOM PHP MARKER EXPANSION ==========================================
//
// `_render_tree_node` emits `<!--pg-custom-php:BASE64-->` for every `custom_php` content node.
// This function decodes and evals the PHP at page-render time so the output reflects live state
// (date(), DB queries, session, request params — anything PHP can see at render).
//
// Security model: a custom_php node can only be written by a designer/admin. A manager or
// user save goes through pg_designer_merge_restricted_tree(), which restores every
// custom_php node from the stored tree and drops any the submission added (see
// _pg_dm_locked_kind in includes/designer_access.php), so only trusted authors can plant
// these markers. The source never lives in style_code as executable text — it sits inside
// an HTML comment until this expansion runs. Output is captured via ob_start/ob_get_clean so
// echo'd HTML lands where the marker was.
//
// Errors are caught and rendered as an inline HTML comment (admin-visible in view-source) so a
// broken snippet never takes down the page.
function _expand_custom_php($html)
{
    if (strpos($html, '<!--pg-custom-php:') === false) return $html;

    // A hosted site runs no PHP written in the designer: the markers leave
    // the output without being executed.
    if (pg_hosted()) {
        return preg_replace('/<!--pg-custom-php:[A-Za-z0-9+\/=]*-->/', '', $html);
    }

    return preg_replace_callback(
        '/<!--pg-custom-php:([A-Za-z0-9+\/=]*)-->/',
        function ($m) {
            $src = base64_decode($m[1], true);
            if ($src === false) return '<!-- pg-custom-php: invalid base64 -->';
            // What the code prints may depend on the visitor: never shared.
            if (function_exists('pg_page_cache_personal')) {
                pg_page_cache_personal('php_region');
            }
            ob_start();
            try {
                // @ intentionally omitted — PHP warnings/notices surface in error logs while
                // still allowing the catch below to handle fatal-like exceptions.
                eval($src);
                $out = ob_get_clean();
            } catch (\Throwable $e) {
                ob_end_clean();
                $out = '<!-- pg-custom-php error: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . ' -->';
            }
            return $out;
        },
        $html
    );
}

// ========================= TREE JSON SANITIZATION (F1/F7 — server-side defense in depth) =====
//
// Walk a decoded tree and force every `shared_ref` node's children to `[]`. Invoked at save
// time so even a malformed client that tries to ship inline-expanded shared content cannot
// pollute `style_tree_json`. This is the server-side twin of `_sanitizeDynamicPlaceholders`
// in style_designer.js — either one is sufficient, both together make the invariant bulletproof.
function _sanitize_dynamic_placeholders(&$node)
{
    if (!is_array($node)) return;
    if (isset($node['type']) && $node['type'] === 'shared_ref') {
        $node['children'] = array();
        return; // black box — no deeper walk needed
    }
    if (isset($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$child) _sanitize_dynamic_placeholders($child);
        unset($child);
    }
}

/**
 * Re-type the object-valued keys of a decoded tree so json_encode() writes
 * them as `{}`.
 *
 * json_decode($json, true) turns an empty JSON object into an empty PHP
 * array, and json_encode() writes an empty PHP array as `[]`. A node saved
 * with `"props": {}` therefore comes back to the editor as `"props": []` —
 * a JavaScript ARRAY. A property set on it (`props.cssClass = '...'`) is
 * accepted and then dropped by JSON.stringify, so the change lives until
 * the next save and no further. The <body> node of every new page is the
 * usual victim: its props start empty.
 *
 * The keys that hold objects are known, so the empty ones are re-typed
 * before encoding: `props`, `props._bindings`, `props._bindParams` (a
 * link's page and values), `props._cf`, `props._cf.ids`, `props.placement`. Real lists
 * (`children`, `_attrs`, `_styles`) are left as they are. Walks shared_ref
 * children too — a widget tree passes through here as well.
 */
function pg_designer_tree_objects(&$node)
{
    if (!is_array($node)) return;
    if (array_key_exists('props', $node)) {
        if (is_array($node['props'])) {
            if (empty($node['props'])) {
                $node['props'] = new stdClass();
            } else {
                foreach (array('_bindings', '_bindParams', '_cf', 'placement') as $k) {
                    if (isset($node['props'][$k]) && is_array($node['props'][$k]) && empty($node['props'][$k])) {
                        $node['props'][$k] = new stdClass();
                    }
                }
                if (isset($node['props']['_cf']) && is_array($node['props']['_cf'])
                    && isset($node['props']['_cf']['ids']) && is_array($node['props']['_cf']['ids'])
                    && empty($node['props']['_cf']['ids'])) {
                    $node['props']['_cf']['ids'] = new stdClass();
                }
            }
        }
    }
    if (isset($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$child) pg_designer_tree_objects($child);
        unset($child);
    }
}

/**
 * The one way a tree array becomes stored JSON: object keys re-typed
 * (pg_designer_tree_objects), then encoded with the flags every tree
 * writer uses. Returns '' when encoding fails.
 */
function pg_designer_tree_encode($tree)
{
    if (!is_array($tree)) return '';
    pg_designer_tree_objects($tree);
    $json = json_encode($tree, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return ($json === false) ? '' : $json;
}

/**
 * Decode stored tree JSON for the editor payload: associative arrays with
 * the object keys re-typed, so a tree stored with `[]` in an object slot
 * (written before pg_designer_tree_encode existed) still reaches the
 * browser as `{}`. Returns null for empty or invalid JSON.
 */
function pg_designer_tree_decode($json)
{
    $json = (string)$json;
    if ($json === '') return null;
    $tree = json_decode($json, true);
    if (!is_array($tree)) return null;
    pg_designer_tree_objects($tree);
    return $tree;
}

// Drop entries from a designer assets JSON (page_custom_css / page_custom_js)
// whose backing file is no longer in the `files` table. Out-of-band deletes
// (e.g. a "Delete (permanent)" via API followed by a page reload before the user
// hit Save) can leave the page row referencing a phantom file: the JSON
// keeps the entry, the on-disk file is gone, and the asset re-appears in
// the editor with a broken URL. Filtering on load drops the ghost so the
// next Save persists a clean JSON. Returns the (possibly cleaned) JSON
// string. Non-JSON input passes through unchanged for legacy plain text.
function _filter_orphan_designer_files($json_str)
{
    if (!is_string($json_str) || $json_str === '') return $json_str;
    $arr = json_decode($json_str, true);
    if (!is_array($arr)) return $json_str;
    $clean = array();
    $changed = false;
    foreach ($arr as $entry) {
        if (!is_array($entry)) { $clean[] = $entry; continue; }
        // Only managed entries (created via designer_file/create) are
        // grounded in a `files` row. CDN externals, locked Bootstrap
        // sentinels and legacy inline rows pass through untouched.
        if (!empty($entry['_file']) && !empty($entry['name'])) {
            $exists = db_value("SELECT id FROM files WHERE name = '" . escape($entry['name']) . "' LIMIT 1");
            if (!$exists) { $changed = true; continue; }
        }
        $clean[] = $entry;
    }
    if (!$changed) return $json_str;
    return json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * Stamp who wrote each note, and when.
 *
 * Called by every path that writes a page tree, because a note is a message
 * to the next person and a message whose sender the browser supplies is one
 * anybody can sign with anybody's name.
 *
 * The rule is narrow on purpose: a note whose TEXT is unchanged keeps the
 * author it already had, so saving a page does not re-attribute every note on
 * it to whoever happened to press Save.
 */
function pg_stamp_note_authors(&$tree, $page_id, $user)
{
    if (!is_array($tree) || (int)$page_id <= 0) return;

    $stored_notes = array();
    $prev_json = pg_page_tree_json((int)$page_id);
    if ($prev_json !== '') {
        $prev = json_decode($prev_json, true);
        if (is_array($prev)) {
            $collect = function ($n) use (&$collect, &$stored_notes) {
                if (!is_array($n)) return;
                if (isset($n['_id']) && isset($n['props']['_notes'])) {
                    $stored_notes[(string)$n['_id']] = array(
                        'text' => (string)$n['props']['_notes'],
                        'by'   => isset($n['props']['_notes_by']) ? (string)$n['props']['_notes_by'] : '',
                        'at'   => isset($n['props']['_notes_at']) ? (int)$n['props']['_notes_at'] : 0,
                    );
                }
                if (!empty($n['children']) && is_array($n['children'])) foreach ($n['children'] as $c) $collect($c);
            };
            $collect($prev);
        }
    }

    $author = '';
    $uid = is_array($user) ? (int)(isset($user['id']) ? $user['id'] : 0) : (int)$user;
    if (function_exists('pg_collab_user_brief')) {
        $brief = pg_collab_user_brief($uid);
        if (is_array($brief) && !empty($brief['name'])) $author = (string)$brief['name'];
    }
    if ($author === '' && isset($_SESSION['sessionusername'])) $author = (string)$_SESSION['sessionusername'];

    $stamp = function (&$n) use (&$stamp, $stored_notes, $author) {
        if (!is_array($n)) return;
        if (!empty($n['props']['_notes'])) {
            $id   = isset($n['_id']) ? (string)$n['_id'] : '';
            $prev = ($id !== '' && isset($stored_notes[$id])) ? $stored_notes[$id] : null;
            if ($prev && $prev['text'] === (string)$n['props']['_notes'] && $prev['by'] !== '') {
                $n['props']['_notes_by'] = $prev['by'];
                $n['props']['_notes_at'] = $prev['at'];
            } else {
                $n['props']['_notes_by'] = $author;
                $n['props']['_notes_at'] = time();
            }
        } else if (isset($n['props']) && is_array($n['props'])) {
            unset($n['props']['_notes_by'], $n['props']['_notes_at']);
        }
        if (!empty($n['children']) && is_array($n['children'])) {
            foreach ($n['children'] as &$c) $stamp($c);
            unset($c);
        }
    };
    $stamp($tree);
}


function save_system_style($data)
{
    $style_id        = !empty($data['style_id'])   ? (int)$data['style_id']   : 0;
    $user_id         = isset($data['user_id'])      ? (int)$data['user_id']    : 0;
    $name            = isset($data['name'])         ? $data['name']            : '';
    $tree_json       = isset($data['style_tree_json']) ? $data['style_tree_json'] : '';
    // get_theme_options() offers "no theme" as ''; the column is an integer.
    $theme_id        = isset($data['theme_id'])     ? (int)$data['theme_id']   : 0;
    $abc             = isset($data['additional_body_classes']) ? $data['additional_body_classes'] : '';
    $collection      = isset($data['collection'])   ? $data['collection']      : 'a';
    $style_head      = isset($data['style_head'])   ? $data['style_head']      : '';
    $empty_cell_pct  = isset($data['style_empty_cell_width_percentage']) ? $data['style_empty_cell_width_percentage'] : '';

    $tree = json_decode($tree_json, true);

    // INVARIANT: `shared_ref` nodes must never carry inline-expanded children into the DB.
    // Sanitize defensively even if the client already did — belt + suspenders — and re-encode
    // so `style_tree_json` is the post-sanitize canonical form.
    //
    // Note authors are NOT stamped here: this function has no page, and on
    // every migrated install it receives no tree at all — the tree belongs to
    // the page and is written by pg_designer_save_page(), which is where the
    // stamping lives. A call here read $page_id and $user, neither of which
    // exists in this scope, so it silently did nothing.
    if (is_array($tree)) {
        _sanitize_dynamic_placeholders($tree);
        $tree_json = pg_designer_tree_encode($tree);
    }

    $style_code = ($tree && is_array($tree)) ? generate_style_code_from_tree($tree, $name, $abc) : '';

    // Shared design assets (multi-page designer). Written only when the
    // columns exist AND the caller supplied them; an older caller that
    // passes no assets leaves the stored values alone.
    $sql_assets_set   = '';
    $sql_assets_field = '';
    $sql_assets_value = '';
    if (pg_multi_page_design_ready() && array_key_exists('style_custom_css', $data)) {
        $_css   = escape((string)(isset($data['style_custom_css'])   ? $data['style_custom_css']   : ''));
        $_js    = escape((string)(isset($data['style_custom_js'])    ? $data['style_custom_js']    : ''));
        $_fonts = escape((string)(isset($data['style_custom_fonts']) ? $data['style_custom_fonts'] : ''));
        $sql_assets_set   = "style_custom_css = '$_css', style_custom_js = '$_js', style_custom_fonts = '$_fonts',";
        $sql_assets_field = 'style_custom_css, style_custom_js, style_custom_fonts,';
        $sql_assets_value = "'$_css', '$_js', '$_fonts',";
    }

    // The style's own tree/code are a FALLBACK now — every page carries its
    // own since the multi-page designer. Callers that no longer have a tree
    // for the style (they save pages separately) pass none, and we must not
    // wipe the stored fallback with an empty string.
    $sql_tree_set = '';
    if ($tree_json !== '') {
        $sql_tree_set = "style_code = '" . escape($style_code) . "', style_tree_json = '" . escape($tree_json) . "',";
    }

    // The framework and the template a design starts from are fixed when the
    // row is created (pg_design_frameworks()): the pages are written against
    // that framework, so an update never changes it.
    $sql_fw_field = '';
    $sql_fw_value = '';
    if ($style_id <= 0 && pg_style_framework_ready()) {
        $fw_key  = pg_design_framework_key(isset($data['framework']) ? $data['framework'] : '');
        $tpl_id  = (isset($data['template']) && preg_match('/^[a-z0-9-]{1,64}$/', (string)$data['template'])) ? (string)$data['template'] : '';
        $tpl_ver = ($tpl_id !== '' && isset($data['template_version']) && preg_match('/^\d+\.\d+\.\d+$/', (string)$data['template_version'])) ? (string)$data['template_version'] : '';
        $sql_fw_field = 'style_framework, style_template, style_template_version,';
        $sql_fw_value = "'" . escape($fw_key) . "', '" . escape($tpl_id) . "', '" . escape($tpl_ver) . "',";
    }

    // The look and the colour palette (includes/fn/design_themes.php):
    // written when the columns exist and the caller supplied them, so an
    // older caller leaves the stored choice alone.
    $sql_theme_set   = '';
    $sql_theme_field = '';
    $sql_theme_value = '';
    if (function_exists('pg_design_look_ready') && pg_design_look_ready()
        && (array_key_exists('look', $data) || array_key_exists('palette', $data))) {
        $_look    = e(pg_design_look_key(isset($data['look']) ? $data['look'] : ''));
        $_palette = e(pg_design_palette_key(isset($data['palette']) ? $data['palette'] : ''));
        $sql_theme_set   = "style_look = '$_look', style_palette = '$_palette',";
        $sql_theme_field = 'style_look, style_palette,';
        $sql_theme_value = "'$_look', '$_palette',";
    }
    // The colour mode (2026.11.0, 11.0.186), on the same terms.
    if (function_exists('pg_design_color_mode_ready') && pg_design_color_mode_ready()
        && array_key_exists('color_mode', $data)) {
        $_mode = e(pg_design_color_mode_key($data['color_mode']));
        $sql_theme_set   .= " style_color_mode = '$_mode',";
        $sql_theme_field .= ' style_color_mode,';
        $sql_theme_value .= " '$_mode',";
    }

    // The design's meta tags (includes/fn/meta_tags.php): written when the
    // column exists and the caller supplied them, so a caller that knows
    // nothing of them leaves the stored list alone.
    $sql_meta_set   = '';
    $sql_meta_field = '';
    $sql_meta_value = '';
    if (array_key_exists('style_meta_tags', $data) && pg_meta_tags_ready()) {
        $_meta = e(pg_meta_tags_encode(pg_meta_tags_normalize($data['style_meta_tags'])));
        $sql_meta_set   = "style_meta_tags = '$_meta',";
        $sql_meta_field = 'style_meta_tags,';
        $sql_meta_value = "'$_meta',";
    }

    $sql_social_set   = '';
    $sql_social_field = '';
    $sql_social_value = '';
    if (SOCIAL_NETWORKING == TRUE && isset($data['social_networking_position'])) {
        $snp              = escape($data['social_networking_position']);
        $sql_social_set   = "social_networking_position = '$snp',";
        $sql_social_field = 'social_networking_position,';
        $sql_social_value = "'$snp',";
    }

    if ($style_id > 0) {
        db("UPDATE style SET
                style_name                       = '" . escape($name) . "',
                style_type                       = 'system',
                style_layout                     = 'visual_designer',
                $sql_tree_set
                style_head                       = '" . escape($style_head) . "',
                style_empty_cell_width_percentage= '" . escape($empty_cell_pct) . "',
                $sql_social_set
                $sql_assets_set
                $sql_theme_set
                $sql_meta_set
                theme_id                         = '" . escape($theme_id) . "',
                additional_body_classes          = '" . escape($abc) . "',
                collection                       = '" . escape($collection) . "',
                style_user                       = '$user_id',
                style_timestamp                  = UNIX_TIMESTAMP()
            WHERE style_id = '$style_id'");
        return $style_id;
    } else {
        db("INSERT INTO style (
                style_name,
                style_type,
                style_layout,
                style_empty_cell_width_percentage,
                style_head,
                style_code,
                style_tree_json,
                $sql_social_field
                $sql_assets_field
                $sql_fw_field
                $sql_theme_field
                $sql_meta_field
                theme_id,
                additional_body_classes,
                collection,
                style_user,
                style_timestamp)
            VALUES (
                '" . escape($name) . "',
                'system',
                'visual_designer',
                '" . escape($empty_cell_pct) . "',
                '" . escape($style_head) . "',
                '" . escape($style_code) . "',
                '" . escape($tree_json) . "',
                $sql_social_value
                $sql_assets_value
                $sql_fw_value
                $sql_theme_value
                $sql_meta_value
                '" . escape($theme_id) . "',
                '" . escape($abc) . "',
                '" . escape($collection) . "',
                '$user_id',
                UNIX_TIMESTAMP())");
        return mysqli_insert_id(db::$con);
    }
}

/**
 * Every page that belongs to a visual design, shaped for the editor's tab bar.
 *
 * A design (one `style` row, style_layout = 'visual_designer') owns any number
 * of pages through the `page_style` foreign key. Each page carries its own
 * layout tree; the design carries the shared assets. This returns the pages
 * in creation order with everything the editor needs to open a tab without a
 * second round-trip: identity, the per-page settings the "Bu sayfa" settings
 * tab edits, and the tree JSON.
 *
 * Legacy bridge: a design saved by the single-page editor has ONE page whose
 * name equals the style name, and — before the 2026.4.4 migration ran — that
 * page may still carry an empty page_tree_json while the tree sits on the
 * style. pg_page_tree_sql_expr() resolves the fallback. A page that matches
 * by name but was never linked (page_style = 0, pre-2026.1 data) is linked
 * on the way through, exactly as the old editor did.
 *
 * @param int    $style_id
 * @param string $style_name  Used only for the legacy name-match fallback
 * @return array              List of page descriptors (possibly empty)
 */
/**
 * Folder ids inside the recycle bin — the bin folder itself and every
 * descendant. A page sent to the bin keeps its page_style link (that is what
 * brings it back onto its design when restored), so anything listing a
 * design's pages has to exclude these folders explicitly.
 */
function pg_recycle_bin_folder_ids()
{
    static $ids = null;
    if ($ids !== null) return $ids;

    $ids = array();
    $bin = (int)pg_recycle_bin_folder_id();
    if ($bin <= 0) return $ids;

    $children = array();
    $rows = db_items("SELECT folder_id, folder_parent FROM folder");
    foreach ((is_array($rows) ? $rows : array()) as $r) {
        $children[(int)$r['folder_parent']][] = (int)$r['folder_id'];
    }
    $ids   = array($bin);
    $stack = array($bin);
    while (count($stack) > 0) {
        $f = array_pop($stack);
        if (empty($children[$f])) continue;
        foreach ($children[$f] as $c) {
            $ids[]   = $c;
            $stack[] = $c;
        }
    }
    return $ids;
}

/**
 * Whether a page is in the Recycle Bin: sent there itself, or carried in with
 * a folder that was.
 */
function pg_recycle_page_binned($page_id)
{
    $folder = db_value("SELECT page_folder FROM page WHERE page_id = '" . (int)$page_id . "'");
    return ($folder !== null) && in_array((int)$folder, pg_recycle_bin_folder_ids(), true);
}

/** Whether a file is in the Recycle Bin, the same way. */
function pg_recycle_file_binned($file_id)
{
    $folder = db_value("SELECT folder FROM files WHERE id = '" . (int)$file_id . "'");
    return ($folder !== null) && in_array((int)$folder, pg_recycle_bin_folder_ids(), true);
}

/* ---------------------------------------------------------------------------
   Drafts: a visual page taken off the site
   ---------------------------------------------------------------------------
   A draft is a page moved into one private folder. Everything that already
   respects folder access - the router, the site map, the site search -
   keeps visitors out of it, while an administrator, a designer or a manager
   can still open it (check_view_access()). page_drafts remembers the folder
   the page is published to again; the editor shows that folder as the
   page's folder throughout, so the state and the place stay two settings. */

/**
 * Whether the drafts schema (2026.4.7) is in place: the config column and
 * the page_drafts table arrive in one step. Probed with raw queries, so a
 * site that has not run the upgrade reads "no" instead of failing.
 */
function pg_page_draft_ready($recheck = false)
{
    static $cached = null;

    if (($cached !== null) && !$recheck) return $cached;

    $cached = false;

    if (!isset(db::$con) || !db::$con) return false;

    $column = @mysqli_query(db::$con, "SHOW COLUMNS FROM config WHERE Field = 'draft_folder_id'");
    $table  = @mysqli_query(db::$con, "SHOW COLUMNS FROM page_drafts WHERE Field = 'folder_id'");

    $cached = ($column && (@mysqli_num_rows($column) == 1) && $table && (@mysqli_num_rows($table) == 1));

    return $cached;
}

/**
 * The private folder drafts are kept in, created on first use when $create
 * is set. 0 before the upgrade, or while there is none; that answer is kept
 * for the request too, as a list asks about every page, until a call that
 * creates the folder.
 */
function pg_page_draft_folder_id($create = false)
{
    static $cached = 0;
    static $none = false;

    if (!pg_page_draft_ready()) return 0;
    if ($cached > 0) return $cached;
    if ($none && !$create) return 0;

    $id = (int)db_value("SELECT draft_folder_id FROM config");

    // A folder deleted by hand, or sent to the recycle bin, is no drafts
    // folder: a stale id would make an unrelated folder that later gets the
    // id hide its pages, and a binned one would hide the drafts with it.
    if ($id > 0 && (!db_value("SELECT COUNT(*) FROM folder WHERE folder_id = '$id'") || in_array($id, pg_recycle_bin_folder_ids(), true))) {
        $id = 0;
    }

    if ($id > 0) {
        $cached = $id;
        return $id;
    }

    if (!$create) {
        $none = true;
        return 0;
    }

    $root_id    = (int)db_value("SELECT folder_id FROM folder WHERE folder_parent = '0' ORDER BY folder_id LIMIT 1");
    $root_level = (int)db_value("SELECT folder_level FROM folder WHERE folder_id = '$root_id'");

    db("INSERT INTO folder (
            folder_name,
            folder_parent,
            folder_level,
            folder_order,
            folder_access_control_type,
            folder_archived,
            folder_style,
            mobile_style_id,
            folder_timestamp,
            folder_user)
        VALUES (
            '" . e(lang('Drafts')) . "',
            '$root_id',
            '" . ($root_level + 1) . "',
            '9998',
            'private',
            '0',
            '0',
            '0',
            UNIX_TIMESTAMP(),
            '" . (defined('USER_ID') ? (int)USER_ID : 0) . "')");

    $id = (int)mysqli_insert_id(db::$con);

    if ($id <= 0) return 0;

    db("UPDATE config SET draft_folder_id = '$id'");
    $cached = $id;

    log_activity(lang(array('string' => 'folder ({var:1}) was created', 'vars' => array(lang('Drafts')))), isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : '');

    return $id;
}

/**
 * Whether a page in this folder is a draft.
 */
function pg_page_is_draft($folder_id)
{
    $draft_folder = pg_page_draft_folder_id(false);

    return ($draft_folder > 0) && ((int)$folder_id === $draft_folder);
}

/**
 * The folders whose pages are not on the site: the Drafts folder and the
 * recycle bin with every folder under it. A move into either changes only
 * page_folder, so what points at a page by id (a menu item, its keyword
 * rows) still finds it there.
 *
 * @return array folder ids
 */
function pg_page_off_site_folder_ids()
{
    $ids   = pg_recycle_bin_folder_ids();
    $draft = pg_page_draft_folder_id(false);
    if ($draft > 0) $ids[] = $draft;
    return $ids;
}

/**
 * The folder a draft goes to when it is published: the one it was taken
 * from; the top folder for a draft that never had one, and for one whose
 * folder is in the Recycle Bin and was open to everybody; 0 when its folder
 * is gone and was not, or nothing is known of it any more. Then a person
 * chooses the folder first: a page is never published where more people can
 * open it than in the folder it came from, unless a person chose that folder.
 *
 * @param int $page_id
 * @return int folder id, 0 while a person has to choose one
 */
function pg_page_draft_publish_folder($page_id)
{
    return pg_page_draft_publish_place($page_id)['folder'];
}

/**
 * pg_page_publish_place() of the folder a draft was taken from.
 *
 * @param int $page_id
 * @return array folder, stored, gone
 */
function pg_page_draft_publish_place($page_id)
{
    $page_id = (int)$page_id;

    return pg_page_publish_place(pg_page_draft_ready() ? (int)db_value("SELECT folder_id FROM page_drafts WHERE page_id = '$page_id' LIMIT 1") : 0);
}

/**
 * Where a page meant for a folder is published.
 *
 * @param int $stored the folder; 0 or the Drafts folder: none was ever named
 * @return array folder: where it goes, 0 when a person has to choose;
 *               stored: the folder named, 0 for none; gone: that folder is
 *               deleted or in the Recycle Bin
 */
function pg_page_publish_place($stored)
{
    $stored = (int)$stored;
    if ($stored <= 0 || $stored === pg_page_draft_folder_id(false)) {
        return array('folder' => pg_page_top_folder_id(), 'stored' => 0, 'gone' => false);
    }

    $exists = (bool)db_value("SELECT COUNT(*) FROM folder WHERE folder_id = '$stored'");
    if ($exists && !in_array($stored, pg_recycle_bin_folder_ids(), true)) {
        return array('folder' => $stored, 'stored' => $stored, 'gone' => false);
    }

    return array('folder' => ($exists && pg_binned_folder_was_public($stored)) ? pg_page_top_folder_id() : 0, 'stored' => $stored, 'gone' => true);
}

/**
 * The site's top folder.
 *
 * @return int
 */
function pg_page_top_folder_id()
{
    return (int)db_value("SELECT folder_id FROM folder WHERE folder_parent = '0' ORDER BY folder_id LIMIT 1");
}

/**
 * Whether everybody could open the pages of a folder that is in the Recycle
 * Bin now: get_access_control_type() calls every binned folder private.
 *
 * @param int $folder_id
 * @return bool
 */
function pg_binned_folder_was_public($folder_id)
{
    $rows = array();
    foreach ((array)db_items("SELECT folder_id, folder_parent, folder_access_control_type FROM folder") as $row) {
        $rows[(int)$row['folder_id']] = $row;
    }
    $came_from = array();
    foreach ((array)db_items("SELECT item_id, original_parent_id FROM recycle_bin WHERE item_type = 'folder' ORDER BY id") as $row) {
        $came_from[(int)$row['item_id']] = (int)$row['original_parent_id'];
    }

    return pg_binned_folder_type($rows, $came_from, $folder_id, pg_recycle_bin_folder_id()) === 'public';
}

/**
 * The access type a binned folder had in its place: its own, else that of
 * the nearest folder above it, where a folder sent to the bin itself stands
 * under the one it was taken from. Pure.
 *
 * @param array $rows      folder id => folder_parent, folder_access_control_type
 * @param array $came_from folder sent to the bin => the folder it stood in
 * @param int   $folder_id
 * @param int   $bin_id
 * @return string '' when the way up is not known any more
 */
function pg_binned_folder_type($rows, $came_from, $folder_id, $bin_id)
{
    $current = (int)$folder_id;
    $seen    = array();

    while ($current > 0 && $current !== (int)$bin_id && isset($rows[$current]) && !isset($seen[$current])) {
        $seen[$current] = true;
        $type = (string)($rows[$current]['folder_access_control_type'] ?? '');
        if ($type !== '') return $type;

        $parent = (int)$rows[$current]['folder_parent'];
        if ($parent === 0) return 'public';
        $current = ($parent === (int)$bin_id) ? (int)($came_from[$current] ?? 0) : $parent;
    }

    return '';
}

/**
 * What a publish says of a draft whose folder is gone: why the draft is not
 * published, or that it goes to the top folder instead.
 *
 * @param array  $place pg_page_publish_place()
 * @param string $name  the page's name
 * @return array refusal, note: a sentence or ''
 */
function pg_page_publish_place_said($place, $name)
{
    $out = array('refusal' => '', 'note' => '');
    if (empty($place['gone'])) return $out;

    $gone = pg_page_gone_folder_name($place['stored']);
    if ((int)$place['folder'] > 0) {
        $top = pg_folder_shown_name($place['folder']);
        $out['note'] = ($gone !== '')
            ? lang(array('string' => 'The folder "{var:1}" is in the Recycle Bin, so the page "{var:2}" goes to the folder "{var:3}".', 'vars' => array($gone, $name, $top)))
            : lang(array('string' => 'The folder of the page "{var:1}" is in the Recycle Bin, so the page goes to the folder "{var:2}".', 'vars' => array($name, $top)));
    } else {
        $out['refusal'] = ($gone !== '')
            ? lang(array('string' => 'The draft "{var:1}" is not published: its folder "{var:2}" is in the Recycle Bin. Choose a folder for the page first.', 'vars' => array($name, $gone)))
            : lang(array('string' => 'The draft "{var:1}" is not published: its folder is gone. Choose a folder for the page first.', 'vars' => array($name)));
    }

    return $out;
}

/**
 * pg_page_publish_place_said() of a stored draft.
 *
 * @param int    $page_id
 * @param string $name
 * @return array refusal, note
 */
function pg_page_draft_folder_said($page_id, $name)
{
    if (!pg_page_draft_ready()) return array('refusal' => '', 'note' => '');

    return pg_page_publish_place_said(pg_page_draft_publish_place($page_id), $name);
}

/**
 * The own name of a folder in the Recycle Bin, '' for one deleted for good
 * and for one the File Manager keeps from this person.
 *
 * @param int $folder_id
 * @return string
 */
function pg_page_gone_folder_name($folder_id)
{
    $name = pg_folder_shown_name($folder_id);

    return (($name === '') || ($name === '#' . (int)$folder_id)) ? '' : pg_row_own_name($name, (int)$folder_id);
}

/**
 * The hint under a Folder field that stands empty, for a draft whose folder
 * is gone; '' for every other page.
 *
 * @param int $page_id
 * @return string
 */
function pg_page_draft_folder_hint($page_id)
{
    $place = pg_page_draft_publish_place($page_id);
    if ($place['folder'] > 0) return '';
    $gone = pg_page_gone_folder_name($place['stored']);

    return ($gone !== '')
        ? lang(array('string' => 'The folder "{var:1}" of this draft is in the Recycle Bin. Choose the folder the page is published to.', 'vars' => array($gone)))
        : lang('The folder of this draft is gone. Choose the folder the page is published to.');
}

/**
 * The drafts a person has to choose a folder for
 * (pg_page_draft_publish_folder() answers 0), in two reads whatever the
 * number of drafts, and one more a folder in the Recycle Bin.
 *
 * @return array page id => true
 */
function pg_page_drafts_unplaced()
{
    $draft = pg_page_draft_folder_id(false);
    if ($draft <= 0) return array();

    $out  = array();
    $open = array();
    foreach ((array)db_items(
        "SELECT page.page_id, page_drafts.folder_id
         FROM page
         INNER JOIN page_drafts ON page_drafts.page_id = page.page_id
         LEFT JOIN folder ON folder.folder_id = page_drafts.folder_id
         WHERE page.page_folder = '$draft' AND page_drafts.folder_id > 0
           AND (folder.folder_id IS NULL OR folder.folder_id IN (" . implode(', ', array_merge(array(0), array_map('intval', pg_recycle_bin_folder_ids()))) . "))") as $row) {
        $folder = (int)$row['folder_id'];
        if (!isset($open[$folder])) $open[$folder] = pg_page_publish_place($folder)['folder'] > 0;
        if (!$open[$folder]) $out[(int)$row['page_id']] = true;
    }

    return $out;
}

/**
 * The folder whose rights decide about a page: the one a draft is published
 * to (the top folder while a person has to choose one), and for every other
 * page the one it sits in. Every screen, list and
 * picker asks this (or pg_page_judged_folder_sql(), pg_page_draft_judged_folders()),
 * so they agree on who may work on a draft.
 *
 * @param int $page_id
 * @param int $page_folder the folder the page sits in
 * @return int
 */
function pg_page_judged_folder($page_id, $page_folder)
{
    return (((int)$page_id > 0) && pg_page_is_draft($page_folder))
        ? (pg_page_draft_publish_folder($page_id) ?: pg_page_top_folder_id())
        : (int)$page_folder;
}

/**
 * Whether the signed-in user may edit a page: check_edit_access() of the
 * folder that decides about it.
 *
 * @param int $page_id
 * @param int $page_folder the folder the page sits in
 * @return bool
 */
function pg_page_edit_access($page_id, $page_folder)
{
    // A manager and above edits every folder: which one it is changes nothing.
    if (defined('USER_ROLE') && (USER_ROLE < 3)) return check_edit_access($page_folder);

    return check_edit_access(pg_page_judged_folder($page_id, $page_folder));
}

/**
 * Whether a page type's region is drawn with its edit button. The button
 * opens a screen that asks the right to edit the region's own page, which
 * may be another page than the one being edited; a form list or form item
 * view's screen asks the right to edit its custom form's page too.
 *
 * @param string $mode        get_page_content()'s mode
 * @param bool   $edit_access pg_page_edit_access() of the region's page
 * @param string $page_type   the region's page type
 * @param int    $page_id     the region's page
 * @return bool
 */
function pg_region_editable($mode, $edit_access, $page_type = '', $page_id = 0)
{
    if (($mode != 'edit') || !$edit_access) return false;

    $views = array('form list view' => 'form_list_view_pages', 'form item view' => 'form_item_view_pages');

    if (!isset($views[$page_type])) return true;

    $form = db_item(
        "SELECT view.custom_form_page_id AS id, page.page_folder AS folder_id
         FROM " . $views[$page_type] . " AS view
         LEFT JOIN page ON page.page_id = view.custom_form_page_id
         WHERE (view.page_id = '" . (int) $page_id . "') AND (view.collection = 'a')");

    // A view saved before its first edit has no row yet.
    return pg_page_edit_access($form['id'] ?? '', $form['folder_id'] ?? '') == true;
}

/**
 * pg_page_edit_access() asked of a named person, not of whoever is signed in.
 *
 * @param int $page_id
 * @param int $page_folder the folder the page sits in
 * @param int $user_id
 * @param int $role
 * @return bool
 */
function pg_page_person_edit_access($page_id, $page_folder, $user_id, $role)
{
    return ((int)$role < 3) || (bool)pg_folder_edit_access(pg_page_judged_folder($page_id, $page_folder), (int)$user_id, (int)$role);
}

/**
 * Whether this visitor may view a page. A page that is not a draft follows
 * its folder (check_view_access()); a draft, pg_page_draft_view_access().
 *
 * @param int  $page_id
 * @param int  $page_folder  the folder the page sits in
 * @param bool $always_grant check_view_access()'s second argument
 * @return bool
 */
function pg_page_view_access($page_id, $page_folder, $always_grant = false)
{
    if (!pg_page_is_draft($page_folder)) return (bool)check_view_access($page_folder, $always_grant);

    return pg_page_draft_view_access($page_id, $page_folder, pg_session_view_person());
}

/**
 * pg_page_view_access() for a list that goes through its rows: each folder is
 * asked once, and what the drafts are judged by is read once, at the first
 * draft.
 *
 * @param bool $always_grant check_view_access()'s second argument
 * @return callable function ($page_id, $page_folder): bool
 */
function pg_page_view_checker($always_grant = false)
{
    $folders  = array();
    $judged   = null;
    $unplaced = null;

    return function ($page_id, $page_folder) use ($always_grant, &$folders, &$judged, &$unplaced) {
        $page_folder = (int)$page_folder;

        if (pg_page_is_draft($page_folder)) {
            $person = pg_session_view_person();
            if (($judged === null) && !empty($person['signed_in']) && ($person['role'] >= 3)) {
                $judged   = pg_page_draft_judged_folders();
                $unplaced = pg_page_drafts_unplaced();
            }

            return pg_page_draft_view_access($page_id, $page_folder, $person, $judged, $unplaced);
        }

        if (!isset($folders[$page_folder])) $folders[$page_folder] = (bool)check_view_access($page_folder, $always_grant);

        return $folders[$page_folder];
    };
}

/**
 * pg_page_view_access() asked of a named person, not of whoever is signed in.
 *
 * @param int   $page_id
 * @param int   $page_folder the folder the page sits in
 * @param array $person      as pg_folder_view_access() takes it
 * @return bool
 */
function pg_page_person_view_access($page_id, $page_folder, $person)
{
    return pg_page_is_draft($page_folder)
        ? pg_page_draft_view_access($page_id, $page_folder, $person)
        : (bool)pg_folder_view_access($page_folder, $person);
}

/**
 * Who views a draft: a manager and above, whoever may edit the folder it is
 * published to, and whoever may view both that folder and the Drafts folder.
 * Never a visitor who is not signed in, however open the two folders are.
 * While a person has to choose the folder there is none to view: then only
 * the first, and whoever may edit the top folder.
 *
 * @param int        $page_id
 * @param int        $page_folder the Drafts folder
 * @param array      $person      as pg_folder_view_access() takes it
 * @param array|null $judged      pg_page_draft_judged_folders()
 * @param array|null $unplaced    pg_page_drafts_unplaced()
 * @return bool
 */
function pg_page_draft_view_access($page_id, $page_folder, $person, $judged = null, $unplaced = null)
{
    if (empty($person['signed_in'])) return false;

    $id   = (int)($person['id'] ?? 0);
    $role = (int)($person['role'] ?? 3);
    if ($role < 3) return true;

    $folder = (int)($judged[(int)$page_id] ?? pg_page_judged_folder($page_id, $page_folder));

    // The folder a page is published to is never a Workspace one, so the rank
    // and the rights alone answer, on every page drawn.
    return pg_folder_edit_right($folder, $id, $role)
        || (pg_folder_view_access($page_folder, $person) && pg_folder_view_access($folder, $person)
            && (($unplaced === null) ? (pg_page_draft_publish_folder($page_id) > 0) : !isset($unplaced[(int)$page_id])));
}

/**
 * The folders a draft can be published to (every one but the Drafts folder
 * and the recycle bin with the folders under it), and the top folder, whose
 * rights decide about a draft when its own is none of them.
 *
 * @return array 'offered' => folder ids, 'top' => folder id
 */
function pg_page_draft_targets()
{
    $off  = array_flip(pg_page_off_site_folder_ids());
    $out  = array('offered' => array(), 'top' => 0);
    $rows = db_items("SELECT folder_id, folder_parent FROM folder ORDER BY folder_id");

    foreach ((is_array($rows) ? $rows : array()) as $row) {
        $id = (int)$row['folder_id'];
        if (((int)$row['folder_parent'] === 0) && ($out['top'] === 0)) $out['top'] = $id;
        if (!isset($off[$id])) $out['offered'][] = $id;
    }

    return $out;
}

/**
 * pg_page_judged_folder() of every draft in one read, for a list that goes
 * through its rows: `$judged[$page_id] ?? $page_folder`.
 *
 * @return array page id => folder id
 */
function pg_page_draft_judged_folders()
{
    $draft = pg_page_draft_folder_id(false);
    if ($draft <= 0) return array();

    $rows = db_items(
        "SELECT page.page_id, page_drafts.folder_id
         FROM page
         LEFT JOIN page_drafts ON page_drafts.page_id = page.page_id
         WHERE page.page_folder = '$draft'");
    if (!is_array($rows) || !$rows) return array();

    $targets = pg_page_draft_targets();
    $offered = array_flip($targets['offered']);
    $out     = array();
    foreach ($rows as $row) {
        $out[(int)$row['page_id']] = isset($offered[(int)$row['folder_id']]) ? (int)$row['folder_id'] : $targets['top'];
    }

    return $out;
}

/**
 * The condition that keeps the pages whose deciding folder
 * (pg_page_judged_folder()) is one of these. It names only the table `page`,
 * and MySQL finds the drafts itself: no read a page.
 *
 * @param array $folder_ids
 * @return string
 */
function pg_page_judged_folder_sql($folder_ids)
{
    $draft   = pg_page_draft_folder_id(false);
    $targets = (($draft > 0) && $folder_ids) ? pg_page_draft_targets() : array('offered' => array(), 'top' => 0);

    return pg_page_judged_folder_condition($folder_ids, $draft, $targets['offered'], $targets['top']);
}

/**
 * The condition of pg_page_judged_folder_sql(). Pure.
 *
 * @param array $folder_ids the folders whose pages are kept
 * @param int   $draft      the Drafts folder, 0 when there is none
 * @param array $offered    the folders a draft can be published to
 * @param int   $top        the top folder
 * @return string
 */
function pg_page_judged_folder_condition($folder_ids, $draft, $offered, $top)
{
    $folder_ids = array_values(array_unique(array_map('intval', $folder_ids)));
    if (!$folder_ids) return '(1 = 0)';

    $draft = (int)$draft;
    if ($draft <= 0) return '(page.page_folder IN (' . implode(', ', $folder_ids) . '))';

    $offered = array_map('intval', $offered);
    $own     = array_values(array_diff($folder_ids, array($draft)));

    // A draft without a folder to go to (no row, a folder that is gone or
    // binned) is judged by the top folder, so with the top folder kept only
    // the drafts of the other folders are left out.
    if (in_array((int)$top, $folder_ids, true)) {
        $others = array_values(array_diff($offered, $folder_ids));
        $drafts = $others
            ? ' AND page.page_id NOT IN (SELECT page_drafts.page_id FROM page_drafts WHERE page_drafts.folder_id IN (' . implode(', ', $others) . '))'
            : '';
    } else {
        $kept = array_values(array_intersect($offered, $folder_ids));
        $drafts = $kept
            ? ' AND page.page_id IN (SELECT page_drafts.page_id FROM page_drafts WHERE page_drafts.folder_id IN (' . implode(', ', $kept) . '))'
            : null;
    }

    $parts = array();
    if ($own) $parts[] = 'page.page_folder IN (' . implode(', ', $own) . ')';
    if ($drafts !== null) $parts[] = '(page.page_folder = ' . $draft . $drafts . ')';

    return $parts ? '(' . implode(' OR ', $parts) . ')' : '(1 = 0)';
}

/**
 * One page taken off the site into the drafts folder, or put back on it:
 * the move the designs list makes for every page of a design
 * (pg_designer_design_set_draft()) and the general job makes for a page whose
 * scheduled time has come (pg_page_schedule_run()). page_drafts keeps the
 * folder the page returns to. The move also clears the scheduled move it
 * makes unnecessary: put on the site, its publish time; taken off, its time
 * to come off. Nothing is logged; the caller says why the page moved.
 *
 * @param int      $page_id
 * @param bool     $on      true: off the site; false: on it
 * @param int      $folder  the page's folder now, the one it returns to when taken off
 * @param int|null $user_id written as the page's author and the draft's; null keeps the author
 * @return bool whether the page moved
 */
function pg_page_draft_move($page_id, $on, $folder, $user_id = null)
{
    $page_id = (int)$page_id;
    if ($page_id <= 0 || !pg_page_draft_ready()) return false;

    $author = ($user_id === null) ? '' : ", page_user = '" . (int)$user_id . "'";
    $sched  = function_exists('pg_page_schedule_ready') && pg_page_schedule_ready();

    if ($on) {
        $draft_folder = pg_page_draft_folder_id(true);
        if ($draft_folder <= 0) return false;
        db("UPDATE page SET page_folder = '$draft_folder', page_timestamp = UNIX_TIMESTAMP()$author" . ($sched ? ", unpublish_at = 0" : '') . "
            WHERE page_id = '$page_id'");
        db("INSERT INTO page_drafts (page_id, folder_id, drafted_at, drafted_by)
            VALUES ('$page_id', '" . (int)$folder . "', UNIX_TIMESTAMP(), '" . (int)$user_id . "')
            ON DUPLICATE KEY UPDATE folder_id = VALUES(folder_id), drafted_at = VALUES(drafted_at), drafted_by = VALUES(drafted_by)");
    } else {
        // A draft a prototype link holds until it is approved stays off the
        // site (pg_proto_approval_hold()); the caller reports it.
        if (function_exists('pg_proto_approval_hold') && pg_proto_approval_hold($page_id)) return false;
        // One whose folder a person has to choose stays a draft too
        // (pg_page_draft_folder_said()).
        $to = pg_page_draft_publish_folder($page_id);
        if ($to <= 0) return false;
        db("UPDATE page SET page_folder = '$to', page_timestamp = UNIX_TIMESTAMP()$author" . ($sched ? ", publish_at = 0" : '') . "
            WHERE page_id = '$page_id'");
        db("DELETE FROM page_drafts WHERE page_id = '$page_id'");
    }

    return true;
}

/**
 * The reason a page with a blocking Publish check finding is published
 * anyway (the save's publish_check_reason): plain text on one line, at most
 * 500 characters; '' when none was given.
 *
 * @param array $page the page as the save receives it
 * @return string
 */
function pg_designer_publish_check_reason($page)
{
    $reason = (is_array($page) && isset($page['publish_check_reason']) && is_string($page['publish_check_reason']))
        ? $page['publish_check_reason'] : '';
    $reason = html_entity_decode(strip_tags($reason), ENT_QUOTES, 'UTF-8');
    $reason = trim((string) preg_replace('/\s+/u', ' ', $reason));

    return mb_substr($reason, 0, 500, 'UTF-8');
}

/**
 * Where a save puts a draft or a new page (pg_page_publish_place()): in the
 * folder it names. A draft saved with the folder it was shown with, with none
 * or with the Drafts folder (the stored folder a content-level save restores)
 * keeps the one stored with it.
 *
 * @param int   $page_id    0 for a new page
 * @param mixed $sent       the folder the save names
 * @param array $draft_plan pg_designer_page_draft_plan()
 * @return array|null folder, stored, gone; null for a page on the site
 */
function pg_designer_save_place($page_id, $sent, $draft_plan)
{
    if (empty($draft_plan['ready']) || (((int)$page_id > 0) && empty($draft_plan['was']))) return null;

    $sent = is_scalar($sent) ? (int)$sent : 0;
    if ((int)$page_id <= 0) return pg_page_publish_place($sent);

    $place = pg_page_draft_publish_place($page_id);

    return ($sent <= 0 || $sent === $place['folder'] || $sent === $place['stored'] || pg_page_is_draft($sent))
        ? $place : pg_page_publish_place($sent);
}

/**
 * What a save does with a page's draft state (pg_designer_save_page()):
 * whether the page ends up a draft, and the warning when a draft is refused.
 * The editor sends the state as page_draft; a save without it - and every
 * save of a content-level operator, who does not decide where a page lives -
 * keeps the stored state. Decided before the dry run returns, so the check
 * of every page reports it before anything is written.
 *
 * @return array ready, was, want, home (the page is the home page after this save), warnings
 */
function pg_designer_page_draft_plan($page_id, $page, $user, $restricted)
{
    $plan = array('ready' => pg_page_draft_ready(), 'was' => false, 'want' => false, 'home' => false, 'warnings' => array());

    if (!$plan['ready']) return $plan;

    $page_id = (int)$page_id;
    $stored  = ($page_id > 0) ? db_item("SELECT page_folder, page_home FROM page WHERE page_id = '$page_id' LIMIT 1") : null;
    $on      = function ($v) { return ($v === 1 || $v === '1' || $v === true); };

    $plan['was']  = is_array($stored) && pg_page_is_draft($stored['page_folder']);
    $sent         = !$restricted && array_key_exists('page_draft', $page);
    $plan['want'] = $sent ? $on($page['page_draft']) : $plan['was'];

    // The home page is the site's front door: as a draft it would send every
    // visitor to the sign-in page. Staff decide the home flag in this same
    // save; anybody else keeps the stored one.
    $home = ((int)$user['role'] < 3)
        ? $on(isset($page['page_home']) ? $page['page_home'] : 0)
        : (is_array($stored) && (string)$stored['page_home'] === 'yes');

    $plan['home'] = (bool)$home;

    if ($plan['want'] && $home) {
        $plan['want'] = false;
        $plan['warnings'][] = lang(array('string' => 'The page "{var:1}" is the home page, so it stays on the site.',
                                         'vars'   => trim((string)(isset($page['page_name']) ? $page['page_name'] : ''))));
    }

    return $plan;
}

/**
 * Which draft status line a page save writes to the site log: 'off' for a
 * page on the site saved as a draft, 'on' for a draft put back on the site,
 * '' when neither changed. A page created by this save was never on the
 * site, so it gets no status line beside its "was created" line.
 *
 * @param bool $was     the stored page was a draft
 * @param bool $draft   the saved page is a draft
 * @param bool $created the save created the page
 * @return string 'off', 'on' or ''
 */
function pg_designer_page_draft_log($was, $draft, $created)
{
    if ($created || (bool)$was === (bool)$draft) return '';

    return $draft ? 'off' : 'on';
}

/**
 * How many of each design's pages there are, how many are drafts and how
 * many carry the home flag (the designs list, view_system_styles.php). The
 * pages are the ones the editor opens: the design's own, outside the bin.
 *
 * @param array $style_ids
 * @return array style_id => array(pages, drafts, home)
 */
function pg_designer_design_draft_counts($style_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)$style_ids))));
    $out = array();
    foreach ($ids as $id) $out[$id] = array('pages' => 0, 'drafts' => 0, 'home' => 0);
    if (!$ids) return $out;

    $draft_folder = pg_page_draft_ready() ? pg_page_draft_folder_id(false) : 0;
    $rows = db_items("SELECT page_style, COUNT(*) AS pages,
                             " . ($draft_folder > 0 ? "SUM(page_folder = '$draft_folder')" : "0") . " AS drafts,
                             SUM(page_home = 'yes') AS home
                      FROM page
                      WHERE page_style IN (" . implode(',', $ids) . ") AND " . pg_page_visual_design_sql() . pg_designer_not_binned_sql() . "
                      GROUP BY page_style");
    foreach ((array)$rows as $r) {
        $out[(int)$r['page_style']] = array('pages' => (int)$r['pages'], 'drafts' => (int)$r['drafts'], 'home' => (int)$r['home']);
    }
    return $out;
}

/**
 * A design's place on the site from its counts: 'empty' (no pages), 'live'
 * (no drafts), 'draft' (every page that can be a draft is one - the home
 * page stays on the site) or 'mixed'; with the number of pages on the site
 * that could be taken off it.
 *
 * @param array $c pg_designer_design_draft_counts() row
 * @return array state, offable
 */
function pg_designer_design_state($c)
{
    $pages   = (int)$c['pages'];
    $drafts  = (int)$c['drafts'];
    $offable = max(0, $pages - $drafts - (int)$c['home']);

    if ($pages <= 0)   return array('state' => 'empty', 'offable' => 0);
    if ($drafts <= 0)  return array('state' => 'live', 'offable' => $offable);
    return array('state' => ($offable > 0) ? 'mixed' : 'draft', 'offable' => $offable);
}

/**
 * The sentence after "Take off the site" on a design holding the home page:
 * the page that stays, by name, so the operator knows the site root still
 * opens it. Pure apart from lang().
 *
 * @param string[] $names
 * @return string
 */
function pg_designer_home_stays_note($names)
{
    $names = array_values(array_filter(array_map('strval', (array)$names), 'strlen'));
    if (!$names) return lang('The home page stays on the site.');
    return lang(array('string' => 'The home page {var:1} stays on the site and the site root still opens it.', 'vars' => array(implode(', ', $names))));
}

/**
 * What the notice of "Put on the site" says about the drafts that stayed
 * drafts: the reasons of the first two, then how many more there are. Pure
 * but for lang().
 *
 * @param int   $held    how many stayed drafts
 * @param array $reasons a sentence for each (pg_designer_design_set_draft())
 * @return string '' when none did
 */
function pg_designer_held_note($held, $reasons)
{
    $parts = array_slice(array_values(array_filter(array_map('strval', (array)$reasons), 'strlen')), 0, 2);
    $more  = (int)$held - count($parts);

    if ($more === 1) {
        $parts[] = lang('One more draft stays off the site.');
    } elseif ($more > 1) {
        $parts[] = str_replace('{var}', (string)$more, lang('{var} more drafts stay off the site.'));
    }

    return implode(' ', $parts);
}

/**
 * Every page of a design taken off the site, or every draft of it put back
 * on (the designs list): the move the editor's save makes for one page
 * (pg_designer_save_page()) - into the private drafts folder with the folder
 * it returns to kept in page_drafts, and back. The home page stays on the
 * site. Refused while somebody has the design open in the editor: the
 * editor saves every tab at once, so their next save would put the state
 * their tabs hold back over this one.
 *
 * @param int   $style_id
 * @param bool  $on   true: off the site; false: on it
 * @param array $user
 * @return array ok, error, changed, home (pages kept on the site as the home page),
 *               home_names (their names), held (drafts that stayed drafts because
 *               an experiment, a release bundle or a prototype link holds them,
 *               or because a person has to choose their folder),
 *               reasons (why, one sentence for each of them), notes (a sentence
 *               for each page that went to the top folder, its own being gone)
 */
function pg_designer_design_set_draft($style_id, $on, $user)
{
    $style_id = (int)$style_id;
    $out = array('ok' => false, 'error' => '', 'changed' => 0, 'home' => 0, 'home_names' => array(), 'held' => 0, 'reasons' => array(), 'notes' => array());

    if (!pg_page_draft_ready()) {
        $out['error'] = lang('Drafts are not available on this site yet.');
        return $out;
    }
    if ($style_id <= 0 || !db_value("SELECT COUNT(*) FROM style WHERE style_id = '$style_id'")) {
        $out['error'] = lang('The style could not be found.');
        return $out;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/designer_collab.php');
    $peers = pg_collab_peers('', $style_id);
    if ($peers) {
        $names = array();
        foreach ($peers as $peer) $names[$peer['name']] = true;
        $out['error'] = lang(array('string' => 'The design is open in the Page Design Studio ({var:1}). Change its pages there, or try again once it is closed.',
                                   'vars'   => implode(', ', array_keys($names))));
        return $out;
    }

    $draft_folder = pg_page_draft_folder_id((bool)$on);
    if ($on && $draft_folder <= 0) {
        $out['error'] = lang('Drafts are not available on this site yet.');
        return $out;
    }

    $uid  = (int)$user['id'];
    $who  = isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : '';
    $rows = db_items("SELECT page_id, page_name, page_folder, page_home FROM page
                      WHERE page_style = '$style_id' AND " . pg_page_visual_design_sql() . pg_designer_not_binned_sql() . "
                      ORDER BY page_id");
    foreach ((array)$rows as $r) {
        $pid   = (int)$r['page_id'];
        $draft = pg_page_is_draft($r['page_folder']);

        if ($on) {
            if ($draft) continue;
            if ((string)$r['page_home'] === 'yes') { $out['home']++; $out['home_names'][] = (string)$r['page_name']; continue; }
            $audit_before = pg_audit_fetch('page', $pid);
            if (!pg_page_draft_move($pid, true, (int)$r['page_folder'], $uid)) continue;
            pg_audit_record('update', 'page', $pid, $audit_before);
            log_activity(lang(array('string' => 'page ({var:1}) was taken off the site as a draft', 'vars' => array($r['page_name']))), $who);
        } else {
            if (!$draft) continue;
            // A draft an open experiment or release bundle holds stays a
            // draft, as a save that would publish it is refused.
            $hold = function_exists('pg_experiment_variant_hold_message')
                ? pg_experiment_variant_hold_message($pid, (string)$r['page_name']) : '';
            if ($hold !== '') { $out['held']++; $out['reasons'][] = $hold; continue; }
            $audit_before = pg_audit_fetch('page', $pid);
            $said = pg_page_draft_folder_said($pid, (string)$r['page_name']);
            // So does one waiting for a prototype link's approval, and one
            // whose folder a person has to choose.
            if (!pg_page_draft_move($pid, false, (int)$r['page_folder'], $uid)) {
                $out['held']++;
                $hold = function_exists('pg_proto_approval_hold_message')
                    ? pg_proto_approval_hold_message($pid, (string)$r['page_name']) : '';
                $out['reasons'][] = ($hold !== '') ? $hold : $said['refusal'];
                continue;
            }
            if ($said['note'] !== '') $out['notes'][] = $said['note'];
            pg_audit_record('update', 'page', $pid, $audit_before);
            log_activity(lang(array('string' => 'page ({var:1}) was published', 'vars' => array($r['page_name']))), $who);
        }
        $out['changed']++;
    }

    $out['ok'] = true;
    return $out;
}

/**
 * The editor's UI text keys: every _sdT('…') key in the designer's sources
 * (pg_designer_js_all_sources(): assets/js/style_designer.src.js, its block
 * family files and its parts), the sources the served .min.js is built from (the literals
 * there are not guaranteed to keep their quotes). The keys are English source
 * text, so the JS files themselves are the single list — there is no second
 * copy to keep in step. Scanning 4.7 MB on every editor load would be
 * wasteful; the result is cached in data/temp next to every file's name,
 * mtime and size, and rebuilt when any of them changes.
 *
 * @return array  Keys, unescaped (\' → ', \\ → \), unique, in file order
 */
function pg_designer_i18n_keys()
{
    static $keys = null;
    if ($keys !== null) return $keys;
    $keys = array();

    $files = array();
    foreach (pg_designer_js_all_sources() as $relative) {
        $path = PG_FUNCTIONS_DIR . '/' . $relative;
        if (is_file($path)) $files[$relative] = $path;
    }
    if (!isset($files['assets/js/style_designer.src.js'])) return $keys;
    $stamp = array();
    foreach ($files as $relative => $path) {
        $stamp[] = basename($relative) . ':' . @filemtime($path) . ':' . @filesize($path);
    }
    $stamp = implode('|', $stamp);

    $cache = PG_FUNCTIONS_DIR . '/data/temp/designer_i18n_keys.json';
    if (is_file($cache)) {
        $cached = json_decode((string)@file_get_contents($cache), true);
        if (is_array($cached) && isset($cached['stamp'], $cached['keys']) && $cached['stamp'] === $stamp && is_array($cached['keys'])) {
            $keys = $cached['keys'];
            return $keys;
        }
    }

    $seen = array();
    foreach ($files as $path) {
        $source = (string)@file_get_contents($path);
        if ($source === '' || !preg_match_all("/_sdT\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", $source, $m)) continue;
        foreach ($m[1] as $raw) {
            $key = str_replace(array("\\'", '\\\\'), array("'", '\\'), $raw);
            if ($key === '' || isset($seen[$key])) continue;
            $seen[$key] = true;
            $keys[] = $key;
        }
    }
    @file_put_contents($cache, json_encode(array('stamp' => $stamp, 'keys' => $keys), JSON_UNESCAPED_UNICODE), LOCK_EX);
    return $keys;
}

/**
 * The ready-made blocks' stylesheet as the designer's sources define it
 * (pg_designer_js_sources(): assets/js/style_designer.src.js, then its block
 * family files): the marker comment (_SD_BLOCK_CSS_MARK, from the core), rule
 * name → CSS text (_SD_BLOCK_CSS) and block type → the rule names it needs
 * (_SD_BLOCK_CSS_NEEDS). A family file declares both objects the same way,
 * indented four spaces inside its registration factory; a name the core or
 * an earlier file already defines keeps that entry, as the editor merges
 * them. The JS files are the only copy of the rules, so a design template
 * that ships them writes the same text a palette drop writes. Read once per
 * request.
 *
 * @return array  array('mark' => string, 'rules' => array, 'needs' => array)
 */
function _pg_designer_block_css_source()
{
    static $source = null;
    if ($source !== null) return $source;
    $source = array('mark' => '/* Pinegrap block styles */', 'rules' => array(), 'needs' => array());

    foreach (pg_designer_js_sources() as $i => $relative) {
        $js = (string)@file_get_contents(PG_FUNCTIONS_DIR . '/' . $relative);
        if ($js === '') {
            if ($i === 0) return $source;
            continue;
        }
        $part = _pg_designer_block_css_parse($js);
        if ($i === 0 && $part['mark'] !== null) $source['mark'] = $part['mark'];
        $source['rules'] += $part['rules'];
        $source['needs'] += $part['needs'];
    }
    return $source;
}

/**
 * The block stylesheet one designer source declares: its marker comment (or
 * null), its _SD_BLOCK_CSS rules and its _SD_BLOCK_CSS_NEEDS rows.
 *
 * @param string $js  the source text
 * @return array  array('mark' => string|null, 'rules' => array, 'needs' => array)
 */
function _pg_designer_block_css_parse($js)
{
    $out = array('mark' => null, 'rules' => array(), 'needs' => array());

    // The body of each object literal: from its opening line to the first
    // line that closes it at the declaration's indentation.
    $bodies = array();
    foreach (array('rules' => 'var _SD_BLOCK_CSS = {', 'needs' => 'var _SD_BLOCK_CSS_NEEDS = {') as $part => $opening) {
        $start = strpos($js, $opening);
        $end = ($start === false) ? false : strpos($js, "\n    };", $start);
        $bodies[$part] = ($start === false || $end === false) ? '' : substr($js, $start, $end - $start);
    }
    // A single-quoted JS string literal's escapes.
    $escapes = array('\\n' => "\n", "\\'" => "'", '\\\\' => '\\');

    if (preg_match("/var _SD_BLOCK_CSS_MARK = '((?:[^'\\\\]|\\\\.)*)';/", $js, $m)) {
        $out['mark'] = strtr($m[1], $escapes);
    }

    // Each entry is its key followed by string literals joined with +;
    // the // comment lines between entries are dropped first, so an
    // apostrophe in a comment is not read as a quote.
    $body = $bodies['rules'];
    preg_match_all("/^\\s*'(pg-[a-z0-9-]+)'\\s*:/m", $body, $keys, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
    foreach ($keys as $i => $key) {
        $from = $key[0][1] + strlen($key[0][0]);
        $to = isset($keys[$i + 1]) ? $keys[$i + 1][0][1] : strlen($body);
        $segment = preg_replace('~^\s*//.*$~m', '', substr($body, $from, $to - $from));
        preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", (string)$segment, $parts);
        $out['rules'][$key[1][0]] = strtr(implode('', $parts[1]), $escapes);
    }

    preg_match_all("/^\\s*'([a-z0-9-]+)'\\s*:\\s*\\[([^\\]]*)\\]/m", $bodies['needs'], $rows, PREG_SET_ORDER);
    foreach ($rows as $row) {
        preg_match_all("/'([a-z0-9-]+)'/", $row[2], $names);
        $out['needs'][$row[1]] = $names[1];
    }
    return $out;
}

/**
 * The text a palette drop appends to a design's User Styles for $names,
 * byte for byte as _sdEnsureBlockStyles() in style_designer.js builds it:
 * the marker comment when $existing lacks it, then each missing rule
 * followed by a newline. A later drop of the same block finds every rule by
 * its class and adds nothing.
 *
 * $names: rule names ('pg-marquee') and block types ('news-lead-grid', which
 * stand for the rules _SD_BLOCK_CSS_NEEDS lists for them), in order; unknown
 * names are skipped. $existing: the User Styles text the rules go into; a
 * rule whose class it already names is left out, the way the editor leaves
 * an operator-edited rule alone.
 *
 * @return string  '' when nothing is missing
 */
function pg_designer_block_css($names, $existing = '')
{
    $source = _pg_designer_block_css_source();
    $existing = (string)$existing;
    $add = '';
    foreach ((array)$names as $name) {
        $name = is_scalar($name) ? (string)$name : '';
        $wanted = isset($source['rules'][$name]) ? array($name)
            : (isset($source['needs'][$name]) ? $source['needs'][$name] : array());
        foreach ($wanted as $rule) {
            if (!isset($source['rules'][$rule])) continue;
            // `.pg-logo-4` is not `.pg-logo-48`.
            $class = '/\.' . preg_quote($rule, '/') . '(?![\w-])/';
            if (preg_match($class, $existing) || preg_match($class, $add)) continue;
            $add .= $source['rules'][$rule] . "\n";
        }
    }
    if ($add === '') return '';
    if (strpos($existing, $source['mark']) === false) $add = $source['mark'] . "\n" . $add;
    return $add;
}

/**
 * A design template's `assets` 'css' value: one User Styles entry (the
 * Styles panel's own, meta 'user-styles') holding the block rules $names
 * asks for, as pg_designer_block_css() writes them, followed by the
 * template's own rules. Shipped in that one entry, the rules are the ones a
 * later palette drop checks for, so a drop adds only what is missing; and
 * the entry has no file name, so no file is written to the file manager.
 *
 * $extra_css must not name a block rule's class: the drop would then take
 * the rule as present (pg_designer_block_css()).
 *
 * @return string  JSON list, the shape the editor stores in style_custom_css
 */
function pg_design_template_user_styles($names, $extra_css = '')
{
    $content = pg_designer_block_css($names);
    $extra_css = trim((string)$extra_css);
    if ($extra_css !== '') $content .= $extra_css . "\n";
    $content .= pg_design_template_large_text_css() . "\n";
    return json_encode(array(array(
        'id'      => 'tpl-user-styles',
        'name'    => lang('User Styles'),
        'type'    => 'css',
        'content' => $content,
        'enabled' => true,
        'locked'  => false,
        'meta'    => 'user-styles',
    )), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * The rule that lets a template header's menu wrap when the visitor's text
 * is larger than the usual 16 px. The menu opens in one row from a px
 * breakpoint (navbar-expand-lg, -xl) while its links and gaps are in rem, so
 * at a large text size the row runs off the window.
 *
 * A rem in a media query is the browser's own text size: each band ends just
 * under the rem width its px start has at 16 px, so none of them holds at
 * the usual size, whatever the window. For a menu whose links break onto a
 * second line inside the row there; one whose links always fit takes
 * Bootstrap's flex-lg-wrap / flex-xl-wrap class instead.
 *
 * @param string $expand  'lg' or 'xl', the navbar-expand-* of the header
 * @return string  CSS for the template's own rules
 */
function pg_design_template_large_text_nav_css($expand)
{
    $bands = array();
    foreach (array(992, 1200, 1400, 1600, 1920) as $px) {
        if ($expand === 'xl' && $px < 1200) continue;
        $bands[] = '(min-width:' . $px . 'px) and (max-width:' . number_format($px / 16 - 0.01, 2, '.', '') . 'rem)';
    }
    return '@media ' . implode(',', $bands) . '{.navbar-expand-' . $expand . ' .navbar-nav{flex-wrap:wrap}}';
}

/**
 * The rules every design template carries for a visitor whose text is larger
 * than the usual 16 px: the columns open at px breakpoints while gutters,
 * pictures and words grow in rem, so a row could run off the window. None of
 * them changes anything at 16 px.
 *
 * - From 992 to 1199 px the container leaves 34 px beside a row at 24 px
 *   text and half a 3rem gutter is 36 px: the gutter stops at 48 px.
 * - In the bands below (each ends just under the rem width its px start has
 *   at 16 px, as in pg_design_template_large_text_nav_css(); close enough
 *   together to cover every window from 18 px text on): a word longer than
 *   its column breaks, also in a line that is a flex paragraph (an icon and
 *   its text); a badge and .text-nowrap may take a second line, but not a
 *   menu's links, whose row wraps. !important only over Bootstrap's own.
 * - Two classes for a template's own rows, without effect at 16 px:
 *   .tpl-large-wrap, a flex row whose items may go under each other, and
 *   .tpl-large-fit, an item of such a row that may get narrower than its
 *   content (a picture, a word that may break).
 *
 * @return string  CSS, appended by pg_design_template_user_styles()
 */
function pg_design_template_large_text_css()
{
    $bands = array();
    foreach (array(320, 360, 400, 450, 500, 560, 630, 700, 768, 860, 960, 1080, 1200, 1350, 1500, 1680, 1880, 2100, 2350) as $px) {
        $bands[] = '(min-width:' . $px . 'px) and (max-width:' . number_format($px / 16 - 0.01, 2, '.', '') . 'rem)';
    }
    return '@media (min-width:992px) and (max-width:1199.98px){.g-lg-5,.gx-lg-5{--bs-gutter-x:min(3rem,48px)}}' . "\n"
        . '@media ' . implode(',', $bands) . '{'
        . 'body{overflow-wrap:break-word}'
        . '.badge{white-space:normal}'
        . '.text-nowrap:not(.nav-link){white-space:normal!important}'
        . 'p.d-flex span,p.d-flex a{min-width:0}'
        . '.tpl-large-wrap{flex-wrap:wrap}'
        . '.tpl-large-fit{min-width:0;flex-shrink:1!important}'
        . '}';
}

/**
 * A template's `assets` 'css' list given the framework rows the editor adds
 * on load (_ensureBootstrapSentinels() in style_designer.js): the
 * 'bootstrap-css' row first and the 'bootstrap-icons' row right after it.
 * get_page_content.php prints the framework, look and palette sheets at the
 * 'bootstrap-css' row; without one it adds them before </head> after the
 * User Styles block, so a template's own rules would lose to Bootstrap and
 * the look at equal specificity. A design installed straight from a template
 * is never opened in the editor first, so its list gets the rows here.
 *
 * A list that already has a 'bootstrap-css' row (a template made from a
 * design), an empty or unreadable value, and a framework without a
 * stylesheet (nothing is added before </head> then) come back unchanged.
 *
 * @return string  JSON list
 */
function pg_design_template_asset_sentinels($css_json, $framework)
{
    $css_json = (string)$css_json;
    $list = ($css_json !== '') ? json_decode($css_json, true) : null;
    if (!is_array($list) || !$list || array_keys($list) !== range(0, count($list) - 1)) return $css_json;
    $fw = pg_design_framework($framework);
    if ($fw['css'] === '') return $css_json;
    $has_icons = false;
    foreach ($list as $entry) {
        $meta = (is_array($entry) && isset($entry['meta'])) ? $entry['meta'] : '';
        if ($meta === 'bootstrap-css') return $css_json;
        if ($meta === 'bootstrap-icons') $has_icons = true;
    }
    $head = array(array(
        'id'      => 'tpl-bootstrap-css',
        'name'    => 'bootstrap.min.css',
        'type'    => 'external-css',
        'content' => $fw['css'],
        'enabled' => true,
        'locked'  => true,
        'meta'    => 'bootstrap-css',
    ));
    if (!$has_icons) {
        $head[] = array(
            'id'      => 'tpl-bootstrap-icons',
            'name'    => 'bootstrap-icons.min.css',
            'type'    => 'external-css',
            'content' => pg_design_icons_url(),
            'enabled' => true,
            'locked'  => true,
            'meta'    => 'bootstrap-icons',
        );
    }
    return json_encode(array_merge($head, $list), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * key → lang(key) for the editor (sdDesign.i18n). Empty when the site's
 * language is English: the keys are the English text and the client falls
 * back to the key, so there is nothing to send.
 */
function pg_designer_i18n_map()
{
    if (lang(array('info' => '')) === 'en') return array();
    $map = array();
    foreach (pg_designer_i18n_keys() as $key) {
        $value = lang($key);
        if ($value !== $key) $map[$key] = $value;
    }
    return $map;
}

/** SQL fragment (" AND col NOT IN (...)") that drops binned pages; '' without a bin. */
function pg_designer_not_binned_sql($column = 'page.page_folder')
{
    return pg_designer_not_binned_sql_for(pg_recycle_bin_folder_ids(), $column);
}

/** pg_designer_not_binned_sql() from the bin folder ids. Pure. */
function pg_designer_not_binned_sql_for($ids, $column)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)$ids))));
    if (count($ids) === 0) return '';
    return " AND $column NOT IN (" . implode(',', $ids) . ")";
}

/**
 * WHERE condition on `style` for the styles listed as designs (the Page
 * Design Studio home and the design chooser): every style the editor made,
 * plus a classic style while one of its pages that carries its own tree is
 * outside the recycle bin. A classic style whose tree pages are all binned
 * would show as an empty design that design_delete refuses (it deletes
 * visual designs only).
 */
function pg_designer_listed_style_sql()
{
    $ready = pg_multi_page_design_ready();
    return pg_designer_listed_style_sql_for($ready, $ready ? pg_recycle_bin_folder_ids() : array());
}

/** pg_designer_listed_style_sql() from the tree column probe and the bin folder ids. Pure. */
function pg_designer_listed_style_sql_for($tree_ready, $bin_ids)
{
    if (!$tree_ready) return "(style.style_layout = 'visual_designer')";
    return "(style.style_layout = 'visual_designer' OR EXISTS (SELECT 1 FROM page p2"
        . " WHERE p2.page_style = style.style_id AND p2.page_tree_json IS NOT NULL AND p2.page_tree_json <> ''"
        . pg_designer_not_binned_sql_for($bin_ids, 'p2.page_folder') . "))";
}

/**
 * Ids of the styles the visual editor made (style_layout = 'visual_designer'),
 * once per request. Empty array when there are none.
 */
function pg_visual_design_style_ids()
{
    static $ids = null;
    if ($ids === null) {
        $ids = array();
        $rows = db_items("SELECT style_id FROM style WHERE style_layout = 'visual_designer'");
        foreach ((is_array($rows) ? $rows : array()) as $r) $ids[(int)$r['style_id']] = true;
    }
    return $ids;
}

/**
 * Is this a visual-editor page? Yes when the page's OWN style is a visual
 * design, or when the page carries its own layout tree. A page that uses a
 * custom style, or inherits its style from the folder, is not — whatever
 * its layout_type says: that column reads 'system' for every standard page,
 * the add-page screen never even shows it.
 *
 * $page needs page_style; has_tree is optional (1/0).
 */
function pg_page_is_visual_design($page)
{
    $style_id = isset($page['page_style']) ? (int)$page['page_style'] : 0;
    if ($style_id > 0) {
        $ids = pg_visual_design_style_ids();
        if (isset($ids[$style_id])) return true;
    }
    return !empty($page['has_tree']);
}

/**
 * SQL twin of pg_page_is_visual_design(): a condition true for the pages of
 * a design, whatever their layout_type. A converted classic page keeps
 * layout_type 'custom' and its layout file, and is still one of the
 * design's pages.
 *
 * @param string $column_prefix table name or alias with its dot ('page.', 'p2.') or ''
 */
function pg_page_visual_design_sql($column_prefix = 'page.')
{
    return pg_page_visual_design_sql_for(array_keys(pg_visual_design_style_ids()), pg_multi_page_design_ready(), $column_prefix);
}

/**
 * pg_page_visual_design_sql() from its inputs: the visual design style ids
 * and whether page.page_tree_json exists yet. '0' when nothing can match.
 */
function pg_page_visual_design_sql_for($style_ids, $tree_ready, $column_prefix = 'page.')
{
    $prefix = preg_replace('/[^A-Za-z0-9_.]/', '', (string)$column_prefix);
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)$style_ids))));
    $parts = array();
    if ($ids) $parts[] = $prefix . 'page_style IN (' . implode(',', $ids) . ')';
    if ($tree_ready) $parts[] = '(' . $prefix . "page_tree_json IS NOT NULL AND " . $prefix . "page_tree_json <> '')";
    return $parts ? '(' . implode(' OR ', $parts) . ')' : '0';
}

/**
 * Where a page is edited: the visual editor for its own pages
 * (edit_system_style.php?id=<design>&page=<page>), edit_page.php for the
 * rest. Relative to the software directory.
 */
function pg_page_edit_url($page)
{
    if (pg_page_is_visual_design($page) && (int)$page['page_style'] > 0) {
        return 'edit_system_style.php?id=' . (int)$page['page_style'] . '&page=' . (int)$page['page_id'];
    }
    return 'edit_page.php?id=' . (int)$page['page_id'];
}

/**
 * What pg_page_is_visual_design() and pg_page_edit_url() need, by page id.
 *
 * For callers holding nothing but an id. page_tree_json only exists once
 * 4.22 has run, so it is asked for only where pg_multi_page_design_ready()
 * says it is there - selecting it unconditionally would make the query fail
 * on a site running this code before its upgrade.
 *
 * Memoized: the toolbar heading and the page panel both ask, and they ask
 * the same question about the same page within one request.
 *
 * Returns false when there is no such page.
 */
function pg_page_edit_row($page_id)
{
    static $cache = array();

    $page_id = (int)$page_id;

    if (!isset($cache[$page_id])) {
        $tree = pg_multi_page_design_ready() ? "(page_tree_json <> '') AS has_tree" : "0 AS has_tree";
        $cache[$page_id] = db_item("SELECT page_id, page_style, " . $tree . " FROM page WHERE page_id = '" . $page_id . "' LIMIT 1");
    }

    return $cache[$page_id];
}

/**
 * pg_page_edit_url() for a page id. '' when there is no such page.
 */
function pg_page_edit_url_by_id($page_id)
{
    $page = pg_page_edit_row($page_id);

    return is_array($page) ? pg_page_edit_url($page) : '';
}

/**
 * Delete a design: the one path behind the editor's toolbar and the design
 * list (api.php design_delete).
 *
 * The design's live pages go to the recycle bin; pages already there stay
 * there. Pages that only use it as their mobile style and folders that use
 * it as their default (desktop or mobile) are cleared to 0 rather than
 * blocking the delete: get_style() then looks in the parent folder (the root
 * folder is left with none).
 *
 * The design itself goes to the bin with its pages once the bin can hold
 * styles (pg_recycle_style()); restoring it there brings its pages and those
 * settings back with it. Before that upgrade it is deleted outright, and a
 * restored page joins another design through "Select Page".
 *
 * $collab_key is the caller's own editor tab (the toolbar posts it), so the
 * tab that asks is not counted as somebody else having the design open. Any
 * other open tab refuses the delete: its next save would write pages of a
 * design that no longer exists.
 *
 * A design made from a template also takes the template's components and
 * system widgets and its folders the delete leaves empty
 * (includes/fn/design_leftovers.php); a part something else uses stays.
 *
 * @return array ok, error, binned (pages sent to the bin), home (how many of
 *               them were the home page), folders (folders cleared), name,
 *               recycled (the design itself is in the bin), components and
 *               tpl_folders (the template's parts that went with it)
 */
function pg_designer_delete_design($style_id, $user, $collab_key = '')
{
    $style_id = (int)$style_id;
    $out = array('ok' => false, 'error' => '', 'binned' => 0, 'home' => 0, 'folders' => 0, 'name' => '', 'recycled' => false,
                 'components' => 0, 'tpl_folders' => 0);

    $style = $style_id > 0 ? db_item("SELECT style_id, style_name, style_layout FROM style WHERE style_id = '$style_id' LIMIT 1") : null;
    if (!$style) {
        $out['error'] = lang('The style could not be found.');
        return $out;
    }
    $out['name'] = (string)$style['style_name'];
    // A classic style is not a design: every page naming it would go to the
    // bin with it. The editor shows its Delete on a classic style opened to
    // be moved (?classic=1), and its POST names any id.
    if ((string)$style['style_layout'] !== 'visual_designer') {
        $out['error'] = lang('Only designs made in the Page Design Studio can be deleted here.');
        return $out;
    }

    // The design is the designer's: a content-level operator never sees the
    // button, and this is what refuses the POST that does not need it.
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');
    if (!pg_designer_is_full($user)) {
        $out['error'] = lang('You do not have access to delete this design.');
        return $out;
    }
    if (((int)$user['role'] == 3) && !$user['delete_pages']) {
        $out['error'] = lang('You do not have access to delete pages.');
        return $out;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/designer_collab.php');
    $peers = pg_collab_peers($collab_key, $style_id);
    if ($peers) {
        $names = array();
        foreach ($peers as $peer) $names[$peer['name']] = true;
        $out['error'] = lang(array('string' => 'The design is open in the Page Design Studio ({var:1}). Change its pages there, or try again once it is closed.',
                                   'vars'   => implode(', ', array_keys($names))));
        return $out;
    }

    // Everything that can refuse is checked before anything is written.
    require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
    $bin_ready = pg_recycle_ready();
    if (!$bin_ready) {
        if ((int)db_value("SELECT COUNT(page_id) FROM page WHERE page_style = '$style_id'") > 0) {
            $out['error'] = lang('The Recycle Bin is not available. Delete the page from the pages list instead.');
            return $out;
        }
    } else {
        $uid    = (int)$user['id'];
        $bin_id = (int)pg_recycle_folder_id(true);
        $live   = db_items("SELECT page_id, page_folder, page_home FROM page WHERE page_style = '$style_id'" . pg_designer_not_binned_sql('page_folder'));
        $live   = is_array($live) ? $live : array();

        // The design goes to the bin with its pages (pg_recycle_style()), so
        // it can come back with them. Its record is written first, naming the
        // pages about to follow it: if it cannot be written, nothing has moved.
        // A design made from a template takes the template's components and
        // the folders it leaves empty too (pg_design_leftovers_plan()), read
        // before anything moves.
        $parts = array('components' => array(), 'folders' => array());
        if (pg_recycle_style_ready()) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_leftovers.php');
            $plan = pg_design_leftovers_plan(array($style_id));
            $parts = $plan[$style_id];
            $live_ids = array();
            foreach ($live as $lp) $live_ids[] = (int)$lp['page_id'];
            $audit_before = pg_audit_fetch('style', $style_id);
            $rs = pg_recycle_style($style_id, $user, $live_ids, $parts);
            if ($rs['status'] !== 'binned') {
                $out['error'] = $rs['message'];
                return $out;
            }
            pg_audit_record('recycle', 'style', $style_id, $audit_before);
            $out['recycled']   = true;
            $out['folders']    = (int)$rs['folders'];
            $out['components'] = (int)$rs['components'];
        }

        foreach ($live as $lp) {
            $pid = (int)$lp['page_id'];
            db("UPDATE page SET page_folder = '$bin_id', page_timestamp = UNIX_TIMESTAMP(), page_user = '$uid' WHERE page_id = '$pid'");
            pg_recycle_park_name('page', $pid, $user);
            db("DELETE FROM recycle_bin WHERE item_type = 'page' AND item_id = '$pid'");
            db("INSERT INTO recycle_bin (item_type, item_id, original_parent_id, deleted_at, deleted_by)
                VALUES ('page', '$pid', '" . (int)$lp['page_folder'] . "', UNIX_TIMESTAMP(), '$uid')");
            // The restore offers the home page back (pg_recycle_home_marks()).
            pg_recycle_keep_home_mark('page', $pid);
            $out['binned']++;
            if ((string)$lp['page_home'] === 'yes') $out['home']++;
        }

        // The template's folders, once the pages have left them.
        if ($out['recycled'] && $parts['folders']) {
            $tops = pg_design_leftovers_bin_folders($parts['folders'], $user);
            $out['tpl_folders'] = (count($tops) === count($parts['folders'])) ? (int)$parts['folder_count'] : count($tops);
        }
    }

    // In the bin already, with what pointed at it written down and cleared.
    if ($out['recycled']) {
        $out['ok'] = true;
        return $out;
    }

    db("UPDATE page SET mobile_style_id = 0 WHERE mobile_style_id = '$style_id'");

    // One statement so a folder that had it as both styles counts once.
    db("UPDATE folder
        SET folder_style    = IF(folder_style = '$style_id', 0, folder_style),
            mobile_style_id = IF(mobile_style_id = '$style_id', 0, mobile_style_id)
        WHERE folder_style = '$style_id' OR mobile_style_id = '$style_id'");
    $out['folders'] = max(0, (int)mysqli_affected_rows(db::$con));

    $audit_before = pg_audit_fetch('style', $style_id);
    db("DELETE FROM style WHERE style_id = '$style_id'");
    pg_audit_record('delete', 'style', $style_id, $audit_before);
    db("DELETE FROM system_style_cells WHERE style_id = '$style_id'");
    db("DELETE FROM preview_styles WHERE style_id = '$style_id'");
    // Its prototype share links end with it: a later design may get its id.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype_links.php');
    pg_proto_links_revoke_design($style_id, (int)$user['id']);
    pg_proto_comments_delete_design($style_id);
    log_activity(lang(array('string' => 'style ({var:1}) was deleted', 'vars' => array($out['name']))), isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : '');

    $out['ok'] = true;
    return $out;
}

/**
 * What the operator is told after pg_designer_delete_design(): the toolbar
 * and the design list say the same thing.
 */
function pg_designer_delete_design_message($dd)
{
    if (!empty($dd['recycled'])) {
        $message = $dd['binned'] > 0
            ? lang(array('string' => 'The design and its {var:1} page(s) were moved to the Recycle Bin.', 'vars' => $dd['binned']))
            : lang('The design was moved to the Recycle Bin.');
    } else {
        $message = $dd['binned'] > 0
            ? lang(array('string' => 'The design was deleted; {var:1} page(s) were moved to the Recycle Bin.', 'vars' => $dd['binned']))
            : lang('The style has been deleted.');
    }
    if (!empty($dd['tpl_folders'])) {
        $message .= ' ' . lang(array('string' => 'The {var:1} component(s) and {var:2} folder(s) its template made went with it.',
                                     'vars'   => array((int)$dd['components'], (int)$dd['tpl_folders'])));
    } elseif (!empty($dd['components'])) {
        $message .= ' ' . lang(array('string' => 'The {var:1} component(s) its template made went with it.', 'vars' => (int)$dd['components']));
    }
    if ($dd['home'] > 0) {
        $message .= ' ' . lang('The home page was among them: the site has no home page until another page is marked as home.');
    }
    if ($dd['folders'] > 0) {
        $message .= ' ' . (!empty($dd['recycled'])
            ? lang(array('string' => '{var:1} folder(s) used it as their default design; that setting was cleared, and restoring the design puts it back.', 'vars' => $dd['folders']))
            : lang(array('string' => '{var:1} folder(s) used it as their default design; that setting was cleared.', 'vars' => $dd['folders'])));
    }
    return $message;
}

/**
 * A design name as it is stored: one line, single spaces, at most the 100
 * characters style.style_name holds. '' for anything that is not text.
 *
 * @param mixed $name
 * @return string
 */
function pg_designer_design_name_clean($name)
{
    if (!is_scalar($name)) return '';
    $name = preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', (string)$name);
    if (!is_string($name)) return '';   // not UTF-8
    $name = trim($name);
    if (mb_strlen($name, 'UTF-8') > 100) $name = rtrim(mb_substr($name, 0, 100, 'UTF-8'));
    return $name;
}

/**
 * The name a design is saved under: the cleaned name ($n below 2), or the
 * name with " [n]" when it is taken. style.style_name holds 100 characters
 * and the database cuts a longer value without an error, so the end of the
 * name gives way to the number: cut afterwards, "Name [2]" and "Name [3]"
 * would both be stored as the same name. Pure.
 *
 * @param mixed $name
 * @param int   $n
 * @return string
 */
function pg_design_name_variant($name, $n)
{
    $name   = pg_designer_design_name_clean($name);
    $suffix = ((int)$n >= 2) ? ' [' . (int)$n . ']' : '';
    $room   = 100 - mb_strlen($suffix, 'UTF-8');
    if (mb_strlen($name, 'UTF-8') > $room) {
        $name = rtrim(mb_substr($name, 0, $room, 'UTF-8'));
    }
    return $name . $suffix;
}

/**
 * Rename a design from the designs list (api.php designer/design_rename).
 *
 * The name is the label the lists and the editor show; nothing on the site
 * is drawn from it. A name another style already has is refused, as the
 * editor refuses a typed one. So is a design open in the editor: its next
 * save writes the name its settings still hold.
 *
 * @return array ok, error, name (as stored), old
 */
function pg_designer_rename_design($style_id, $name, $user)
{
    $style_id = (int)$style_id;
    $out = array('ok' => false, 'error' => '', 'name' => '', 'old' => '');

    require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');
    if (!pg_designer_is_full($user)) {
        $out['error'] = lang('Permission denied.');
        return $out;
    }

    $style = ($style_id > 0) ? db_item("SELECT style_id, style_name, style_layout FROM style WHERE style_id = '$style_id' LIMIT 1") : null;
    if (!$style) {
        $out['error'] = lang('The style could not be found.');
        return $out;
    }
    if ((string)$style['style_layout'] !== 'visual_designer') {
        $out['error'] = lang('Only designs made in the Page Design Studio can be renamed here.');
        return $out;
    }
    $out['old'] = (string)$style['style_name'];

    $name = pg_designer_design_name_clean($name);
    if ($name === '') {
        $out['error'] = lang('Name is required.');
        return $out;
    }
    if ($name === $out['old']) {
        $out['ok']   = true;
        $out['name'] = $name;
        return $out;
    }
    if ((int)db_value("SELECT style_id FROM style WHERE style_name = '" . e($name) . "' AND style_id <> '$style_id' LIMIT 1") > 0) {
        $out['error'] = lang('The name that you entered is already in use, so please enter a different name.');
        return $out;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/designer_collab.php');
    $peers = pg_collab_peers('', $style_id);
    if ($peers) {
        $names = array();
        foreach ($peers as $peer) $names[$peer['name']] = true;
        $out['error'] = lang(array('string' => 'The design is open in the Page Design Studio ({var:1}). Change its pages there, or try again once it is closed.',
                                   'vars'   => implode(', ', array_keys($names))));
        return $out;
    }

    $audit_before = pg_audit_fetch('style', $style_id);
    db("UPDATE style SET style_name = '" . e($name) . "', style_user = '" . (int)$user['id'] . "', style_timestamp = UNIX_TIMESTAMP() WHERE style_id = '$style_id'");
    pg_audit_record('update', 'style', $style_id, $audit_before);
    log_activity(lang(array('string' => '{var:1} was renamed to {var:2}', 'vars' => array($out['old'], $name))), isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : '');

    $out['ok']   = true;
    $out['name'] = $name;
    return $out;
}

/**
 * $classic: the pages of a classic style about to be opened in the visual
 * designer (pg_classic_style_design_open()), which are not design pages yet:
 * every page naming the style, without the legacy same-name link.
 */
function pg_designer_load_pages($style_id, $style_name = '', $classic = false)
{
    $style_id = (int)$style_id;
    if ($style_id <= 0) return array();

    $noindex_ready = pg_page_noindex_ready();
    $multi_ready   = pg_multi_page_design_ready();
    $meta_ready    = pg_meta_tags_ready();
    $jsonld_ready  = pg_page_custom_jsonld_ready();
    $extras_ready  = pg_page_seo_extras_ready();
    $sched_ready   = function_exists('pg_page_schedule_ready') && pg_page_schedule_ready();
    $ai_ready      = pg_ai_fields_ready('page');

    $cols = "page.page_id, page.page_name, page.page_type, page.page_folder, page.page_title,
             page.page_meta_description, page.page_search, page.page_search_keywords,
             page.sitemap, page.page_home,
             " . ($noindex_ready ? "page.noindex, page.nofollow," : "'0' AS noindex, '0' AS nofollow,") . "
             page.comments, page.comments_label, page.comments_allow_new_comments, page.comments_rating,
             page.comments_automatic_publish, page.comments_show_submitted_date_and_time,
             page.comments_require_login_to_comment,
             page.comments_message, page.comments_disallow_new_comment_message,
             page.comments_allow_file_attachments, page.comments_allow_user_to_select_name,
             page.comments_watchers_managed_by_submitter,
             page.comments_watcher_email_page_id, page.comments_watcher_email_subject,
             page.comments_administrator_email_to_email_address,
             page.page_timestamp,
             " . ($meta_ready ? "page.page_meta_tags," : "'' AS page_meta_tags,") . "
             " . ($jsonld_ready ? "page.custom_jsonld," : "'' AS custom_jsonld,") . "
             " . ($extras_ready ? "page.canonical_url, page.noarchive, page.max_snippet," : "'' AS canonical_url, 0 AS noarchive, NULL AS max_snippet,") . "
             " . ($sched_ready ? "page.publish_at, page.unpublish_at," : "0 AS publish_at, 0 AS unpublish_at,") . "
             " . ($ai_ready ? "page.ai_fields," : "NULL AS ai_fields,") . "
             " . pg_page_tree_sql_expr() . " AS tree_json";

    $rows = db_items(
        "SELECT $cols
         FROM page
         INNER JOIN style ON page.page_style = style.style_id
         WHERE page.page_style = '$style_id'
           AND " . ($classic ? '1' : pg_page_visual_design_sql()) . pg_designer_not_binned_sql() . "
         ORDER BY page.page_id ASC");
    if (!is_array($rows)) $rows = array();

    // Legacy bridge: nothing linked, but a same-named system page exists.
    if (empty($rows) && $style_name !== '' && !$classic) {
        $orphan_id = (int)db_value(
            "SELECT page_id FROM page
             WHERE page_name = '" . e($style_name) . "'
               AND layout_type = 'system'
               AND (page_style = 0 OR page_style IS NULL)
             LIMIT 1");
        if ($orphan_id > 0) {
            db("UPDATE page SET page_style = '$style_id' WHERE page_id = '$orphan_id'");
            $rows = db_items(
                "SELECT $cols
                 FROM page
                 INNER JOIN style ON page.page_style = style.style_id
                 WHERE page.page_id = '$orphan_id'");
            if (!is_array($rows)) $rows = array();
        }
    }

    $out = array();
    foreach ($rows as $r) {
        // A draft is shown in the folder it is published to; its place in
        // the drafts folder is the state, not a folder the operator chose.
        $draft = pg_page_is_draft($r['page_folder']);
        $place = $draft ? pg_page_draft_publish_place($r['page_id']) : null;
        $out[] = array(
            'page_id'               => (int)$r['page_id'],
            'page_name'             => (string)$r['page_name'],
            'page_type'             => (string)$r['page_type'],
            // A folder that is gone is sent as it is stored, with the hint of
            // its empty field, while a person has to choose another: a copy
            // of the page then asks for one too.
            'page_folder'           => $draft ? ($place['folder'] ?: $place['stored']) : (int)$r['page_folder'],
            'page_folder_gone'      => ($draft && $place['folder'] <= 0) ? $place['stored'] : 0,
            'page_folder_hint'      => $draft ? pg_page_draft_folder_hint($r['page_id']) : '',
            'page_draft'            => $draft ? 1 : 0,
            'page_title'            => (string)$r['page_title'],
            'page_meta_description' => (string)$r['page_meta_description'],
            // The columns whose text is still the AI draft used on it.
            'ai_fields'             => pg_ai_fields_marked('page', $r['ai_fields'], pg_ai_fields_values('page', $r)),
            'page_search'           => !empty($r['page_search']) ? 1 : 0,
            'page_search_keywords'  => (string)$r['page_search_keywords'],
            'page_sitemap'          => !empty($r['sitemap']) ? 1 : 0,
            'page_home'             => ((string)$r['page_home'] === 'yes') ? 1 : 0,
            'page_noindex'          => !empty($r['noindex']) ? 1 : 0,
            'page_nofollow'         => !empty($r['nofollow']) ? 1 : 0,
            'pg_comments'           => !empty($r['comments']) ? 1 : 0,
            'pg_comments_label'     => (string)$r['comments_label'],
            'pg_comments_allow_new' => !empty($r['comments_allow_new_comments']) ? 1 : 0,
            'pg_comments_rating'    => !empty($r['comments_rating']) ? 1 : 0,
            'pg_comments_auto_publish' => !empty($r['comments_automatic_publish']) ? 1 : 0,
            'pg_comments_show_date'    => !empty($r['comments_show_submitted_date_and_time']) ? 1 : 0,
            'pg_comments_login'        => !empty($r['comments_require_login_to_comment']) ? 1 : 0,
            // The comment e-mails: one page (sent to the record's sender and
            // to the watchers), its subject, the staff address notified.
            'pg_comments_email_page'    => (int)$r['comments_watcher_email_page_id'],
            'pg_comments_email_subject' => (string)$r['comments_watcher_email_subject'],
            'pg_comments_notify_email'  => (string)$r['comments_administrator_email_to_email_address'],
            // Attachments, the member's choice of name, the message above the
            // form, the one shown while new comments are off, and whether the
            // record's sender manages who is told of new comments.
            'pg_comments_attachments'      => !empty($r['comments_allow_file_attachments']) ? 1 : 0,
            'pg_comments_select_name'      => !empty($r['comments_allow_user_to_select_name']) ? 1 : 0,
            'pg_comments_message'          => (string)$r['comments_message'],
            'pg_comments_closed_message'   => (string)$r['comments_disallow_new_comment_message'],
            'pg_comments_watchers_managed' => !empty($r['comments_watchers_managed_by_submitter']) ? 1 : 0,
            'page_timestamp'        => (int)$r['page_timestamp'],
            // The page's own meta tags, as the column stores them ('' for
            // none): the editor posts the string back unchanged when they
            // were not edited.
            'page_meta_tags'        => pg_meta_tags_encode(pg_meta_tags_normalize((string)$r['page_meta_tags'])),
            // The page's own JSON-LD (page.custom_jsonld), as written.
            'page_custom_jsonld'    => (string)$r['custom_jsonld'],
            // The page's own canonical address and robots directives
            // (includes/fn/seo.php): the snippet length as the number box
            // shows it, '' when the page sets none.
            'page_canonical_url'    => (string)$r['canonical_url'],
            'page_noarchive'        => !empty($r['noarchive']) ? 1 : 0,
            'page_max_snippet'      => ($r['max_snippet'] === null) ? '' : (string)(int)$r['max_snippet'],
            // When the page goes on the site and comes off it, as a
            // datetime-local box shows them in the site's time zone ('' for
            // none; includes/fn/page_schedule.php).
            'page_publish_at'       => $sched_ready ? pg_page_schedule_format($r['publish_at']) : '',
            'page_unpublish_at'     => $sched_ready ? pg_page_schedule_format($r['unpublish_at']) : '',
            'tree_json'             => (string)$r['tree_json'],
        );
    }
    return $out;
}

/**
 * Pages that could be attached to a design from the "Sayfa Seç" picker.
 *
 * Only pages of a design (pg_page_visual_design_sql()), excluding the
 * ones already on this design. Each row says which design it currently
 * belongs to so the picker can warn before moving it: attaching a page to
 * this design swaps its shared assets for this design's.
 */
function pg_designer_selectable_pages($style_id)
{
    $style_id = (int)$style_id;
    // Not layout_type: the legacy system layouts (interior, emailer-inline,
    // …) carry 'system' too, and a converted page keeps 'custom'.
    $rows = db_items(
        "SELECT page.page_id, page.page_name, page.page_title,
                page.page_style, style.style_name AS current_style_name
         FROM page
         LEFT JOIN style ON page.page_style = style.style_id
         WHERE page.page_style <> '$style_id'
           AND " . pg_page_visual_design_sql() . pg_designer_not_binned_sql() . "
         ORDER BY page.page_name ASC");
    if (!is_array($rows)) return array();
    $out = array();
    foreach ($rows as $r) {
        $out[] = array(
            'page_id'            => (int)$r['page_id'],
            'page_name'          => (string)$r['page_name'],
            'page_title'         => (string)$r['page_title'],
            'current_style_id'   => (int)$r['page_style'],
            'current_style_name' => (string)$r['current_style_name'],
        );
    }
    return $out;
}

/**
 * The designs a page can be added to, moved to or copied to - the design
 * chooser of pg_designer_target_modal(). Every visual design, the one changed
 * last first, with its pages outside the recycle bin, and the one to offer:
 * the design the folder uses (get_style(), inherited from the parents) when
 * it is a visual design, else the design most of the folder's pages are on,
 * else the design changed last.
 *
 * @param int $folder_id        the folder the page is meant for; 0 = none
 * @param int $exclude_style_id a design to leave out (the page's own)
 * @return array designs => list of {style_id, name, pages},
 *               default => style_id to offer (0 = none),
 *               folder  => style_id the folder uses (0 = none)
 */
function pg_designer_design_targets($folder_id = 0, $exclude_style_id = 0)
{
    $folder_id        = (int)$folder_id;
    $exclude_style_id = (int)$exclude_style_id;

    $rows = db_items(
        "SELECT style.style_id, style.style_name,
                (SELECT COUNT(*) FROM page WHERE page.page_style = style.style_id AND " . pg_page_visual_design_sql() . pg_designer_not_binned_sql() . ") AS pages
         FROM style
         WHERE " . pg_designer_listed_style_sql() . ($exclude_style_id > 0 ? " AND style.style_id <> '$exclude_style_id'" : '') . "
         ORDER BY style.style_timestamp DESC, style.style_name ASC");

    $designs = array();
    $ids = array();
    foreach ((is_array($rows) ? $rows : array()) as $r) {
        $designs[] = array('style_id' => (int)$r['style_id'], 'name' => (string)$r['style_name'], 'pages' => (int)$r['pages']);
        $ids[(int)$r['style_id']] = true;
    }

    $folder_style = 0;
    if ($folder_id > 0 && (int)db_value("SELECT COUNT(*) FROM folder WHERE folder_id = '$folder_id'") > 0) {
        $folder_style = (int)get_style($folder_id);
        if (!isset($ids[$folder_style])) $folder_style = 0;
        // A folder no design is assigned to - a template's folders, for one -
        // belongs to the design most of its pages are on.
        if ($folder_style === 0) {
            foreach ((array)db_items("SELECT page_style, COUNT(*) AS n FROM page
                                      WHERE page_folder = '$folder_id' AND " . pg_page_visual_design_sql() . "
                                      GROUP BY page_style ORDER BY n DESC") as $fs) {
                if (isset($ids[(int)$fs['page_style']])) { $folder_style = (int)$fs['page_style']; break; }
            }
        }
    }

    return array(
        'designs' => $designs,
        'default' => $folder_style > 0 ? $folder_style : ($designs ? $designs[0]['style_id'] : 0),
        'folder'  => $folder_style,
    );
}

/**
 * The design chooser: a modal and window.pgDesignTarget.open(opts), for the
 * screens that add a visual page (the pages list, the file manager) and for
 * the editor's "Move to another design" / "Copy to another design".
 *
 * opts: mode    'add' | 'move' | 'copy'
 *       folder  the folder the new page goes to (add)
 *       exclude the design to leave out (move, copy: the page's own)
 *       page    the page to move or copy
 *       from    'pages' to come back to the pages list
 *       place   'form': the new page starts with a Custom Form block (add)
 *       go      function (url): how to leave (the editor passes its own,
 *               which asks about unsaved changes); default: location.href
 *
 * The choice opens the editor: add - edit_system_style.php?new_page=1 with
 * the design's pages and a new tab, or add_system_style.php for a new design;
 * move - ?pick_page=, the page as a tab that moves on publish; copy -
 * ?copy_page=, a copy of it as a new draft tab. The editor reads the
 * parameters (pg_designer_start_action()). Under the chosen design a new page
 * is asked for with the design's own header and footer or blank (&frame=1,
 * pg_design_frame()).
 *
 * Printed once per screen; a second call returns ''.
 */
function pg_designer_target_modal()
{
    static $done = false;
    if ($done) return '';
    $done = true;

    $text = array(
        'add_title'  => lang('Add Page'),
        'add_intro'  => lang('Choose the design the new page joins. The design opens with its pages, and the new page is ready to edit.'),
        'form_title' => lang('New form'),
        'form_intro' => lang('Choose the design the form\'s page joins. The design opens with a new page that holds a Custom Form block.'),
        'move_title' => lang('Move to another design'),
        'move_intro' => lang('The design opens with this page as a tab. The page moves there when you publish, and from then on uses that design\'s stylesheets, scripts and fonts.'),
        'copy_title' => lang('Copy to another design'),
        'copy_intro' => lang('The design opens with a copy of this page as a new draft tab. The page itself stays where it is.'),
        'new_design' => lang('New design'),
        'new_text'   => lang('Start an empty design with this page.'),
        'folder'     => lang('Used by this folder'),
        'pages'      => lang('Pages'),
        'frame_ask'  => lang('What the new page starts with'),
        'frame'      => lang('With this design\'s header and footer'),
        'blank'      => lang('Blank page'),
        'empty'      => lang('There is no design yet.'),
        'loading'    => lang('Loading...'),
        'failed'     => lang('The list could not be fetched.'),
    );

    return '
    <dialog class="dialog pg-dialog-centered" id="pgDesignTargetModal" aria-labelledby="pgDesignTargetTitle">
        <div class="dialog-header">
            <h2 class="dialog-title fs-lg" id="pgDesignTargetTitle"></h2>
            <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . lang('Close') . '"></button>
        </div>
        <div class="dialog-body">
            <p class="small fg-secondary" id="pgDesignTargetIntro"></p>
            <div class="list-group" id="pgDesignTargetList" role="radiogroup" aria-labelledby="pgDesignTargetTitle"></div>
        </div>
        <div class="dialog-footer">
            <button type="button" class="btn btn-sm btn-solid theme-secondary" data-bs-dismiss="dialog">' . lang('Cancel') . '</button>
            <button type="button" class="btn btn-sm btn-solid theme-primary" id="pgDesignTargetGo" disabled>' . lang('Continue') . '</button>
        </div>
    </dialog>
    <script>
        (function () {
            var T = ' . encode_json($text) . ';
            var modal = document.getElementById("pgDesignTargetModal");
            var list = document.getElementById("pgDesignTargetList");
            var go = document.getElementById("pgDesignTargetGo");
            var opts = {};
            var esc = function (v) { var d = document.createElement("div"); d.textContent = String(v == null ? "" : v); return d.innerHTML; };
            // The shared components a new page of a design starts with, by
            // design id: asked for once, when the design is chosen.
            var frames = {};
            var row = function (value, title, sub, checked, badge, name) {
                return "<label class=\"list-group-item list-group-item-action d-flex gap-3 align-items-center\">" +
                    "<input class=\"radio flex-shrink-0 m-0\" type=\"radio\" name=\"" + (name || "pg_design_target") + "\" value=\"" + esc(value) + "\"" + (checked ? " checked" : "") + ">" +
                    "<span class=\"flex-grow-1 " + (name ? "min-w-0 text-break" : "text-truncate") + "\"><span class=\"fw-semibold\">" + esc(title) + "</span>" +
                    (badge ? " <span class=\"badge theme-primary fw-normal ms-1\">" + esc(badge) + "</span>" : "") +
                    (sub ? "<span class=\"d-block small fg-secondary\">" + esc(sub) + "</span>" : "") + "</span></label>";
            };
            // Under the chosen design: with its header and footer, or blank.
            // A design whose pages share none shows no choice.
            var choice = function () {
                var old = document.getElementById("pgDesignTargetFrame");
                var c = list.querySelector("input[name=pg_design_target]:checked");
                var id = (c && c.value !== "new" && opts.mode !== "move" && opts.mode !== "copy") ? c.value : "";
                if (old && old.getAttribute("data-design") === id) return;
                if (old) old.remove();
                if (!id) return;
                if (!frames[id]) {
                    frames[id] = window.pgTokenFetch({ action: "designer", sub_action: "design_targets", frame_style_id: id })
                    .then(function (res) { return (res && res.status === "success" && res.parts) || []; })
                    .catch(function () { delete frames[id]; return []; });
                }
                frames[id].then(function (parts) {
                    var now = list.querySelector("input[name=pg_design_target]:checked");
                    if (!parts.length || now !== c || document.getElementById("pgDesignTargetFrame")) return;
                    var box = document.createElement("div");
                    box.id = "pgDesignTargetFrame";
                    box.className = "list-group-item ps-5";
                    box.setAttribute("data-design", id);
                    box.setAttribute("role", "radiogroup");
                    box.setAttribute("aria-label", T.frame_ask);
                    box.innerHTML = "<div class=\"list-group\">" + row("1", T.frame, parts.join(", "), true, "", "pg_design_frame") +
                        row("", T.blank, "", false, "", "pg_design_frame") + "</div>";
                    c.closest("label").insertAdjacentElement("afterend", box);
                });
            };
            var target = function () {
                var c = list.querySelector("input[name=pg_design_target]:checked");
                if (!c) return "";
                var from = opts.from === "pages" ? "&from=pages" : "";
                // A new page that starts with a block placed (the Forms
                // screen, "New form"); only with mode add.
                var place = (opts.mode !== "move" && opts.mode !== "copy" && opts.place === "form") ? "&place=form" : "";
                if (c.value === "new") {
                    var q = [];
                    if (opts.folder) q.push("folder=" + encodeURIComponent(opts.folder));
                    if (opts.from === "pages") q.push("from=pages");
                    if (place) q.push(place.slice(1));
                    return "add_system_style.php" + (q.length ? "?" + q.join("&") : "");
                }
                var url = "edit_system_style.php?id=" + encodeURIComponent(c.value);
                if (opts.mode === "move") return url + "&pick_page=" + encodeURIComponent(opts.page) + from;
                if (opts.mode === "copy") return url + "&copy_page=" + encodeURIComponent(opts.page) + from;
                // The editor starts blank by itself when the design has none.
                var f = list.querySelector("input[name=pg_design_frame]:checked");
                return url + "&new_page=1" + (opts.folder ? "&folder=" + encodeURIComponent(opts.folder) : "") + from + place + (f && !f.value ? "" : "&frame=1");
            };
            list.addEventListener("change", function () { go.disabled = !target(); choice(); });
            list.addEventListener("dblclick", function (e) { if (e.target.closest("label") && target()) go.click(); });
            go.addEventListener("click", function () {
                var url = target();
                if (!url) return;
                pgUI.dialog.hide(modal);
                if (typeof opts.go === "function") opts.go(url); else window.location.href = url;
            });
            window.pgDesignTarget = {
                open: function (o) {
                    opts = o || {};
                    var mode = (opts.mode === "move" || opts.mode === "copy") ? opts.mode : "add";
                    var texts = (mode === "add" && opts.place === "form") ? "form" : mode;
                    document.getElementById("pgDesignTargetTitle").textContent = T[texts + "_title"];
                    document.getElementById("pgDesignTargetIntro").textContent = T[texts + "_intro"];
                    list.innerHTML = "<div class=\"list-group-item small fg-secondary\">" + esc(T.loading) + "</div>";
                    go.disabled = true;
                    pgUI.dialog.show(modal);
                    window.pgTokenFetch({ action: "designer", sub_action: "design_targets", folder_id: opts.folder || 0,
                                          exclude_style_id: opts.exclude || 0 })
                    .then(function (res) {
                        if (!res || res.status !== "success") throw new Error("failed");
                        var html = (res.designs || []).map(function (d) {
                            return row(d.style_id, d.name, T.pages + ": " + d.pages, d.style_id === res["default"], d.style_id === res.folder ? T.folder : "");
                        }).join("");
                        if (mode === "add") html += row("new", T.new_design, T.new_text, !(res.designs || []).length, "");
                        list.innerHTML = html || "<div class=\"list-group-item small fg-secondary\">" + esc(T.empty) + "</div>";
                        go.disabled = !target();
                        choice();
                        var c = list.querySelector("input:checked");
                        if (c) c.focus();
                    })
                    .catch(function () {
                        list.innerHTML = "<div class=\"list-group-item small fg-danger\">" + esc(T.failed) + "</div>";
                    });
                }
            };
            document.addEventListener("click", function (e) {
                var b = e.target.closest ? e.target.closest("[data-pg-design-target]") : null;
                if (!b) return;
                e.preventDefault();
                window.pgDesignTarget.open({ mode: b.getAttribute("data-pg-design-target"), folder: parseInt(b.getAttribute("data-folder"), 10) || 0,
                                             from: b.getAttribute("data-from") || "", place: b.getAttribute("data-place") || "" });
            });
        })();
    </script>';
}

/**
 * Why a visual-editor page may not take a name, '' when it may: the name is
 * the page's address. Longer than the page_name column (100 characters) is
 * refused, as the classic page screens do: the session is not strict, so
 * the column would cut it, the page would answer only at the cut name and
 * could end up with another page's name. A "?" (sent as %3F, IIS decodes it
 * before PHP reads the path and the router takes it for the query string),
 * a "+" or a "%" (IIS request filtering answers either with its own 404.11)
 * and control characters are refused only in a name given now ($renamed):
 * a page saved earlier with one keeps saving until it is renamed.
 *
 * Pure.
 *
 * @param string $name    the trimmed page name, not empty
 * @param bool   $renamed true for a new page or a rename
 * @return string
 */
function pg_designer_page_name_error($name, $renamed)
{
    $name = (string)$name;
    if (mb_strlen($name, 'UTF-8') > 100) {
        return $name . ': ' . lang(array('string' => 'The page name can be at most {var:1} characters long.', 'vars' => array(100)));
    }
    if ($renamed && preg_match('/[?%+\x00-\x1f\x7f]/', $name)) {
        return $name . ': ' . lang('A page name cannot contain ?, % or +: the page would not open at its address.');
    }
    return '';
}

/**
 * Is a page name taken by something other than a page: a file, a short
 * link, a file or folder in the site root, or an address router.php answers
 * itself before the page lookup (pg_page_name_router_reserved(): sitemap.xml,
 * robots.txt, mcp.php, pages/..., .well-known/...)? Each of them is served at
 * that address in place of the page.
 *
 * check_name_availability() asks the same for the classic screens, but it
 * reads the site root as '../' from the working directory, which is the
 * software directory only there; a designer page is also saved through the
 * API and the MCP server. The root is taken from the software directory's
 * location instead.
 *
 * A short link that redirects to the page being renamed ($page_id) stood for
 * one of its old addresses and does not count; the save deletes it once the
 * page has the name (pg_short_link_page_renamed()).
 *
 * @param string $name    page name
 * @param int    $page_id the page being renamed, 0 for none
 * @return bool
 */
function pg_designer_page_name_taken_elsewhere($name, $page_id = 0)
{
    $name  = trim((string)$name);
    $lower = mb_strtolower($name, 'UTF-8');
    if ($lower === '') {
        return false;
    }
    if (pg_page_name_router_reserved($lower)) {
        return true;
    }
    if ((int)db_value("SELECT COUNT(*) FROM files WHERE name = '" . e($name) . "'") > 0) {
        return true;
    }
    if ((int)db_value("SELECT COUNT(*) FROM short_links WHERE name = '" . e($name) . "'" . pg_short_link_not_redirect_to_page_sql($page_id)) > 0) {
        return true;
    }
    // Compared without case: Windows serves a folder whatever the case of
    // the address, and a page should not depend on the host's file system.
    $entries = @scandir(dirname(PG_FUNCTIONS_DIR));
    foreach (is_array($entries) ? $entries : array() as $entry) {
        if ($entry !== '.' && $entry !== '..' && mb_strtolower($entry, 'UTF-8') === $lower) {
            return true;
        }
    }
    return false;
}

/**
 * What the "Page details" window of a sketch page in the Prototype view
 * (assets/js/style_designer_sketchdetails.js) asks of the server. Without
 * an address: the site's menus with their top items, for "In the menu".
 * With one: who has it already, the page whose name it is ('used'), or a
 * file, short link or address the site answers itself ('taken',
 * pg_designer_page_name_taken_elsewhere()), and why it cannot be a page's
 * name ('error', pg_designer_page_name_error()). Nothing is written. A failed
 * query answers status error with a message, never an empty list or a free
 * address.
 *
 * @param array $request the API request
 * @return array the answer
 */
function pg_designer_sketch_details($request)
{
    $address = isset($request['address']) ? trim((string) $request['address']) : '';

    // db_q(): a failed query answers false, so a database fault is reported
    // as one instead of reading as no menus or a free address.
    if ($address === '') {
        $menus = pg_designer_sketch_rows(db_q("SELECT id, name FROM menus ORDER BY name, id"));
        $items = ($menus === false) ? false : pg_designer_sketch_rows(db_q("SELECT id, menu_id, name FROM menu_items WHERE parent_id = '0' ORDER BY sort_order, id LIMIT 2000"));

        if (($menus === false) || ($items === false)) {
            return pg_designer_sketch_details_answer('', false, false);
        }

        return array('status' => 'success', 'menus' => pg_designer_sketch_menus($menus, $items));
    }

    $error = pg_designer_page_name_error($address, true);
    $used = '';

    if ($error === '') {
        $rows = pg_designer_sketch_rows(db_q("SELECT page_name FROM page WHERE page_name = ? LIMIT 1", array($address)));
        $used = ($rows === false) ? false : (isset($rows[0]['page_name']) ? (string) $rows[0]['page_name'] : '');
    }

    $taken = ($error === '') && ($used === '') && pg_designer_page_name_taken_elsewhere($address);

    return pg_designer_sketch_details_answer($error, $used, $taken);
}

/**
 * The rows of a db_q() result, or false when the query failed.
 *
 * @param mysqli_result|bool $result what db_q() answered
 * @return array|false rows as associative arrays
 */
function pg_designer_sketch_rows($result)
{
    if ($result === false) {
        return false;
    }

    $rows = array();

    if (is_object($result)) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }
    }

    return $rows;
}

/**
 * The sketch_details answer for an address: its error, the page having it
 * and whether something else answers it; $used false is a failed query,
 * answered as an error the window shows, never as a free address. Pure.
 *
 * @param string $error why the address cannot be a page's name, or ''
 * @param string|false $used the page having it, '' for none, false on a failed query
 * @param bool $taken a file, short link or address the site answers itself
 * @return array the answer
 */
function pg_designer_sketch_details_answer($error, $used, $taken)
{
    if ($used === false) {
        return array('status' => 'error', 'message' => lang('The address could not be checked. Try again.'));
    }

    return array(
        'status' => 'success',
        'error'  => (string) $error,
        'used'   => (string) $used,
        'taken'  => (bool) $taken,
    );
}

/**
 * The menus as the "Page details" window lists them: each with its top
 * items in printing order, an item whose menu is not listed left out.
 * Pure.
 *
 * @param array $menus rows id, name
 * @param array $items rows id, menu_id, name, in printing order
 * @return array [['id' => int, 'name' => string, 'items' => [['id', 'name']]]]
 */
function pg_designer_sketch_menus($menus, $items)
{
    $out = array();
    $at = array();

    foreach (is_array($menus) ? $menus : array() as $row) {
        $at[(int) $row['id']] = count($out);
        $out[] = array('id' => (int) $row['id'], 'name' => (string) $row['name'], 'items' => array());
    }

    foreach (is_array($items) ? $items : array() as $row) {
        $menu = (int) $row['menu_id'];

        if (isset($at[$menu])) {
            $out[$at[$menu]]['items'][] = array('id' => (int) $row['id'], 'name' => (string) $row['name']);
        }
    }

    return $out;
}

/**
 * The columns, as SQL values, a new page's INSERT names because the page
 * table gives them no default, unless the save writes them itself ($c_extra,
 * column => value): the message shown while new comments are off is a text
 * column, and a column named twice makes MySQL refuse the INSERT. Pure.
 *
 * @param array $c_extra the columns the save writes
 * @return array column => SQL value
 */
function pg_designer_page_insert_defaults($c_extra)
{
    $out = array();
    if (!is_array($c_extra) || !array_key_exists('comments_disallow_new_comment_message', $c_extra)) {
        $out['comments_disallow_new_comment_message'] = "''";
    }
    return $out;
}

/**
 * Validate and persist ONE page of a visual design.
 *
 * Everything that used to be inline in edit_system_style.php's POST branch —
 * the page-name uniqueness check, tree validation and cleaning, the
 * noindex/sitemap coupling, the role gate on "set as home", the comments
 * flags — now lives here so the editor can save several pages in one request
 * and add_system_style.php / the API can share the exact same rules.
 *
 * $page keys (all optional except page_name for a new page):
 *   page_id (0 = create), page_name, tree_json, page_folder, page_title,
 *   page_meta_description, page_search, page_search_keywords, page_sitemap,
 *   page_home, page_noindex, page_nofollow, pg_comments, pg_comments_label,
 *   pg_comments_allow_new, pg_comments_rating, the comment settings the
 *   panel added later (pg_comments_auto_publish, pg_comments_show_date,
 *   pg_comments_login, pg_comments_email_page, pg_comments_email_subject,
 *   pg_comments_notify_email, pg_comments_attachments,
 *   pg_comments_select_name, pg_comments_message, pg_comments_closed_message,
 *   pg_comments_watchers_managed: written when sent), page_draft (1 = keep the page
 *   off the site in the drafts folder; page_folder is then the folder it is
 *   published to), page_publish_at and page_unpublish_at (when the page goes
 *   on the site and comes off it, pg_page_schedule_parse(); '' for none),
 *   page_name_redirect (1 = a renamed page's old name sends visitors to it,
 *   pg_short_link_page_renamed()), copied_from (a new page's: the page it is
 *   a copy of, for its audit trail)
 *
 * Returns array('ok' => bool, 'page_id' => int, 'errors' => [...], 'warnings' => [...],
 * 'draft' => bool), with 'revision_no' (the revision written, 0 for none)
 * when the save wrote, 'page_name', 'created' and 'changed' (for the caller's
 * page.created or page.updated: a bulk door announces none), 'publish_at' / 'unpublish_at' (datetime-local
 * text) when the save decided the page's times, and 'renamed' (what
 * pg_short_link_page_renamed() did) when the save gave the page a new name.
 * On error nothing is written for this page.
 *
 * $dry_run = true runs the validation and returns without touching the
 * database. The multi-page save calls it that way for every page first, so
 * a refused page never leaves its siblings half-written (MyISAM — no
 * transactions to fall back on).
 */
/**
 * What a content-level save (manager, user) keeps of a page as stored: its
 * name (its address), its folder (its permission), its home flag (the
 * site's front door) and its design (how it looks, which only a designer
 * moves). The save writes page_style from the design it is called with, so
 * a page sent with another design's id would otherwise move there.
 *
 * Pure: no query.
 *
 * @param array      $page     the page as sent
 * @param int        $style_id the design the save was called with
 * @param array|null $stored   the stored row (page_name, page_folder, page_home, page_style)
 * @return array page, style_id
 */
function pg_designer_restricted_identity($page, $style_id, $stored)
{
    $style_id = (int)$style_id;
    if (!is_array($stored)) return array('page' => $page, 'style_id' => $style_id);

    $page['page_name']   = (string)$stored['page_name'];
    $page['page_folder'] = (int)$stored['page_folder'];
    $page['page_home']   = ((string)$stored['page_home'] === 'yes') ? 1 : 0;
    $stored_style = isset($stored['page_style']) ? (int)$stored['page_style'] : 0;
    if ($stored_style > 0) $style_id = $stored_style;

    return array('page' => $page, 'style_id' => $style_id);
}

function pg_designer_save_page($style_id, $page, $user, $dry_run = false)
{
    $style_id = (int)$style_id;
    $page_id  = isset($page['page_id']) ? (int)$page['page_id'] : 0;
    $errors   = array();
    $warnings = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');

    // A content-level operator edits what the page SAYS, not where it lives.
    // Its name is its address, its folder is its permission and its home flag
    // is the site's front door; all three are restored from the stored row
    // before anything else reads them — including the duplicate-name check,
    // which would otherwise refuse the save over a name the operator never
    // chose. Title, description and keywords are content and stay editable.
    // The Site keeper's one new page is saved as it was let through.
    $restricted = !pg_designer_is_full($user) && !pg_designer_lets_new_page($style_id, $page, $user);
    if ($restricted && $page_id > 0) {
        $stored_row = db_item("SELECT page_name, page_folder, page_home, page_style FROM page WHERE page_id = '$page_id' LIMIT 1");
        $kept = pg_designer_restricted_identity($page, $style_id, $stored_row);
        $page     = $kept['page'];
        $style_id = $kept['style_id'];
    }

    $name = trim((string)(isset($page['page_name']) ? $page['page_name'] : ''));
    if ($name === '') {
        $errors[] = lang('Page name is required.');
    } else {
        $dup = (int)db_value(
            "SELECT page_id FROM page
             WHERE page_name = '" . e($name) . "'"
             . ($page_id > 0 ? " AND page_id <> '$page_id'" : '') . "
             LIMIT 1");
        // A file, short link or root folder of that name only matters for
        // a name being given now: a page that already has it keeps saving.
        $renamed = ($page_id <= 0)
            || ((string)db_value("SELECT page_name FROM page WHERE page_id = '$page_id' LIMIT 1") !== $name);
        if ($dup > 0 || ($renamed && pg_designer_page_name_taken_elsewhere($name, $page_id))) {
            $errors[] = lang(array('string' => 'The page name "{var:1}" is already in use.', 'vars' => $name));
        }
        // Too long for the column, or a character the address cannot carry.
        $name_error = pg_designer_page_name_error($name, $renamed);
        if ($name_error !== '') {
            $errors[] = $name_error;
        }
        // A language directory (/en/...) would shadow a page of the same name.
        if (pg_tr_is_reserved_name($name)) {
            $errors[] = lang(array('string' => 'The page name "{var:1}" is reserved for a site language.', 'vars' => $name));
        }
    }

    // Tree — a brand-new tab that was never touched arrives with no tree.
    // Give it the smallest valid one rather than refusing; the page exists
    // the moment the operator names it, empty canvas and all.
    $tree_raw = isset($page['tree_json']) ? (string)$page['tree_json'] : '';
    if ($tree_raw === '' && $page_id === 0) {
        $tree_raw = '{"type":"root","props":{},"children":[]}';
    }
    $vt = _validate_and_clean_tree_json($tree_raw);
    if (!$vt['ok']) {
        $errors[] = ($name !== '' ? $name . ': ' : '') . $vt['error'];
    }
    foreach ((array)$vt['warnings'] as $w) $warnings[] = $w;
    // Comments the page will not draw as the operator may expect: a comments
    // widget beside the fixed block, two of them, one whose record widget
    // sits in another component, one on a page with comments off (the
    // switch read as the save writes it). A page that is another page's
    // comment e-mail page gets only the two-widgets warning; the saved
    // page's id lets the warnings ask that once a widget is found, and a
    // page saved with the pages that name it is marked
    // (pg_designer_mark_comment_email_pages()).
    if ($vt['ok']) {
        pg_widget_load('comments');
        $cw_tree = json_decode(!empty($vt['cleaned_json']) ? $vt['cleaned_json'] : $tree_raw, true);
        $cw_on   = array_key_exists('pg_comments', $page) && in_array($page['pg_comments'], array(1, '1', true), true);
        foreach (pg_comments_save_warnings($cw_tree, $cw_on, $name, $page_id, !empty($page['comments_email_page'])) as $w) $warnings[] = $w;
    }

    // The page's own JSON-LD has to be something a search engine can read.
    // Checked here, so the dry run that checks every page refuses the save
    // before anything is written. Content like the title: every level that
    // edits the page writes it, and the output re-encodes it.
    $jsonld = null;
    if (array_key_exists('page_custom_jsonld', $page) && pg_page_custom_jsonld_ready()) {
        $jsonld = pg_page_custom_jsonld_check($page['page_custom_jsonld']);
        if (!$jsonld['ok']) {
            $errors[] = pg_page_custom_jsonld_message($jsonld['error'], $name);
        }
    }

    // The page's own canonical address and snippet length, checked the same
    // way and written the same way: when the editor sends them.
    $canonical = null;
    $max_snippet = null;
    if (pg_page_seo_extras_ready()) {
        if (array_key_exists('page_canonical_url', $page)) {
            $canonical = pg_page_canonical_url_check(is_string($page['page_canonical_url']) ? $page['page_canonical_url'] : '');
            if (!$canonical['ok']) {
                $errors[] = pg_page_canonical_url_message($canonical['error'], $name);
            }
        }
        if (array_key_exists('page_max_snippet', $page)) {
            $max_snippet = pg_page_max_snippet_check($page['page_max_snippet']);
            if (!$max_snippet['ok']) {
                $errors[] = pg_page_max_snippet_message($name);
            }
        }
    }

    if (!empty($errors)) {
        return array('ok' => false, 'page_id' => $page_id, 'errors' => $errors, 'warnings' => $warnings);
    }

    // Draft or on the site (2026.4.7): decided here, so the dry run that
    // checks every page reports a refused draft before anything is written.
    $draft_plan = pg_designer_page_draft_plan($page_id, $page, $user, $restricted);
    $page_created = false;
    foreach ($draft_plan['warnings'] as $w) $warnings[] = $w;

    // The time to go on the site and the time to come off it (2026.11.0,
    // includes/fn/page_schedule.php): a publish time still ahead keeps the
    // page a draft, a time that has come is carried out by this save. Decided
    // with the draft state, so the dry run refuses a bad time too.
    $schedule = function_exists('pg_page_schedule_save_plan')
        ? pg_page_schedule_save_plan($page_id, $page, $restricted, $draft_plan, $name)
        : array('apply' => false, 'errors' => array(), 'warnings' => array());
    if ($schedule['errors']) {
        return array('ok' => false, 'page_id' => $page_id, 'errors' => $schedule['errors'], 'warnings' => $warnings);
    }
    foreach ($schedule['warnings'] as $w) $warnings[] = $w;
    if ($schedule['apply']) $draft_plan['want'] = $schedule['draft'];

    // A draft that is an open experiment's variant stays a draft until the
    // experiment ends: published, its own address would answer for visitors
    // beside the live page it is compared with.
    if ($draft_plan['was'] && !$draft_plan['want'] && function_exists('pg_experiment_variant_hold_message')) {
        $held = pg_experiment_variant_hold_message($page_id, $name);
        if ($held !== '') {
            return array('ok' => false, 'page_id' => $page_id, 'errors' => array($held), 'warnings' => $warnings);
        }
    }

    // A draft a prototype link asks approval of before it goes live
    // ("Publish only after approval") stays a draft until the link's
    // approver approves it as it is now. A writer that copies a draft into a
    // live page (a release bundle, an experiment's winner) names the draft
    // as publish_from_draft. An administrator may publish it anyway with a
    // reason, which goes to the Site Log.
    // Both are read: a named draft never stands in for the saved page's own.
    $approval_hold = null;
    if (function_exists('pg_proto_approval_hold_ids')) {
        foreach (pg_proto_approval_hold_ids($page_id, $draft_plan['was'] && !$draft_plan['want'],
            isset($page['publish_from_draft']) ? $page['publish_from_draft'] : 0) as $approval_from) {
            $approval_hold = pg_proto_approval_hold($approval_from);
            if ($approval_hold) break;
        }
    }
    $approval_reason = '';
    if ($approval_hold) {
        $approval_reason = pg_proto_approval_override_reason($page, $user);
        if ($approval_reason === '') {
            return array('ok' => false, 'page_id' => $page_id, 'warnings' => $warnings,
                'errors' => array(pg_proto_approval_hold_text($approval_hold['page_name'], $approval_hold)));
        }
    }

    // The folder of a draft, or of a new page, may be gone. Published, the
    // page then goes to the top folder only from a folder everybody could
    // open; else a person chooses the folder first.
    $place = pg_designer_save_place($page_id, isset($page['page_folder']) ? $page['page_folder'] : 0, $draft_plan);
    if ($place && !$draft_plan['want']) {
        $said = pg_page_publish_place_said($place, $name);
        if ($said['refusal'] !== '') {
            return array('ok' => false, 'page_id' => $page_id, 'errors' => array($said['refusal']), 'warnings' => $warnings);
        }
        if ($said['note'] !== '') $warnings[] = $said['note'];
    }

    $tree_json = !empty($vt['cleaned_json']) ? $vt['cleaned_json'] : $tree_raw;
    $tree = json_decode($tree_json, true);

    // ── The permission gate ────────────────────────────────────────────
    //
    // A content-level operator's tree is NOT written. The stored tree is
    // walked and only the changes their level allows are taken from the
    // submission (text anywhere, whole subtrees inside a marked editable
    // area). Everything else is discarded.
    //
    // This is the gate, not the greyed-out nodes in the editor: a POST does
    // not have to come from that screen, and refusing individual edits after
    // the fact would mean enumerating every way a tree can differ. Copying
    // only what is allowed needs no such list — a change that is not copied
    // has not happened. A dynamic region added, moved or changed refuses the
    // page (pg_designer_merge_restricted_tree()); asked before the dry run
    // answers, so no page of the save is written then.
    if (is_array($tree) && $restricted) {
        $gate = pg_designer_gate_tree($tree, $page_id, $user);
        if (!$gate['ok']) {
            return array('ok' => false, 'page_id' => max(0, $page_id),
                'errors' => array($name . ': ' . $gate['error']), 'warnings' => $warnings);
        }
        $tree = $gate['tree'];
    }

    if ($dry_run) {
        return array('ok' => true, 'page_id' => $page_id, 'errors' => array(), 'warnings' => $warnings, 'draft' => $draft_plan['want']);
    }

    if (is_array($tree) && $restricted) {
        // Content changes that wait for approval (includes/fn/content_proposals.php):
        // with the switch on, the Studio's save of a live page writes no page;
        // what the gate took is kept as the editor's waiting change. With the
        // switch off nothing but the setting is read.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/content_proposals.php');
        if (pg_content_proposals_on() && pg_content_proposals_editor_save() && $page_id > 0) {
            $held_stored = pg_page_tree_json($page_id);
            $held_ctx = array(
                'on'          => true,
                'editor_save' => true,
                'restricted'  => true,
                'page_id'     => $page_id,
                'visual'      => pg_page_is_visual_design(array('page_style' => $style_id, 'has_tree' => ($held_stored !== '') ? 1 : 0)),
                'has_tree'    => is_array(json_decode($held_stored, true)),
                'draft_was'   => !empty($draft_plan['was']),
                'draft_want'  => !empty($draft_plan['want']),
            );
            if (pg_content_proposals_applies($held_ctx)) {
                $held = pg_content_proposals_hold($user, $page_id, $style_id, $tree, $page);
                // Nothing kept and nothing written: a failure, never "waits".
                if (!$held['ok']) {
                    return array('ok' => false, 'page_id' => $page_id, 'errors' => array($held['error']), 'warnings' => $warnings);
                }
                return array('ok' => true, 'page_id' => $page_id, 'errors' => array(), 'warnings' => $warnings,
                    'draft' => false, 'held' => $held['action'], 'held_message' => $held['message'],
                    'proposal_id' => (int)$held['id']);
            }
        }
    }

    // After the merge, so a content-level operator's note is stamped too, and
    // before the encode. The multi-page editor writes here, not through
    // save_system_style(), so a note flushed with an ordinary page save had
    // no author on it at all until this call existed.
    pg_stamp_note_authors($tree, $page_id, $user);

    if (is_array($tree)) {
        _sanitize_dynamic_placeholders($tree);
        $tree_json = pg_designer_tree_encode($tree);
    }

    // Body classes come from the design, not the page.
    $abc = (string)db_value("SELECT additional_body_classes FROM style WHERE style_id = '$style_id' LIMIT 1");
    $tree_code = is_array($tree) ? generate_style_code_from_tree($tree, $name, $abc) : '';

    $flag = function ($k, $default = 0) use ($page) {
        if (!array_key_exists($k, $page)) return $default;
        $v = $page[$k];
        return ($v === 1 || $v === '1' || $v === true) ? 1 : 0;
    };

    $search   = $flag('page_search', 1);
    $sitemap  = $flag('page_sitemap', 1);
    $noindex  = 0;
    $nofollow = 0;
    if (pg_page_noindex_ready() && $flag('page_noindex')) {
        $noindex  = 1;
        $nofollow = $flag('page_nofollow');
        // A page closed to search engines has no business in the site map.
        // The switch is disabled on screen while noindex is on, but a POST
        // does not have to come from that screen.
        $sitemap = 0;
    }
    // Only staff may promote a page to home; other roles keep the stored
    // flag (UPDATE) or get 'no' (INSERT). page_home is ENUM('no','yes').
    $can_set_home = ((int)$user['role'] < 3);
    $home_str     = pg_page_home_value(($can_set_home && $flag('page_home')) ? 'yes' : 'no');


    $folder      = (int)(isset($page['page_folder']) ? $page['page_folder'] : 0);
    // Folder 0 is no folder: the page would be invisible to the file
    // manager and could never be sent to (or restored from) the recycle bin.
    // A page on the site whose sent folder is no more stays where it is.
    if ($place) {
        $folder = $place['folder'];
    } elseif ($folder <= 0 || !db_value("SELECT COUNT(*) FROM folder WHERE folder_id = '$folder'")) {
        $folder = ($page_id > 0) ? (int)db_value("SELECT page.page_folder FROM page INNER JOIN folder ON folder.folder_id = page.page_folder WHERE page.page_id = '$page_id'") : 0;
        if ($folder <= 0) $folder = pg_page_top_folder_id();
    }
    // The folder the editor sends is the one the page is published to. A
    // draft whose folder is gone keeps the gone one in page_drafts, so its
    // publish still asks for another.
    $draft_return = 0;
    if ($draft_plan['ready']) {
        if (!$place && pg_page_is_draft($folder)) $folder = pg_page_top_folder_id();
        $draft_folder = $draft_plan['want'] ? pg_page_draft_folder_id(true) : 0;
        if ($draft_folder > 0) {
            $draft_return = ($place && $place['stored'] > 0) ? $place['stored'] : $folder;
            $folder       = $draft_folder;
        }
    }
    $title       = (string)(isset($page['page_title']) ? $page['page_title'] : '');
    $meta_desc   = (string)(isset($page['page_meta_description']) ? $page['page_meta_description'] : '');
    $keywords    = $search ? (string)(isset($page['page_search_keywords']) ? $page['page_search_keywords'] : '') : '';
    $c_on        = $flag('pg_comments');
    $c_allow     = $flag('pg_comments_allow_new', 1);
    $c_rating    = $flag('pg_comments_rating');
    $c_label     = trim((string)(isset($page['pg_comments_label']) ? $page['pg_comments_label'] : ''));
    // The comment settings the page settings panel added later: written when
    // the editor sends them, left as stored when it does not.
    $c_extra = array();
    foreach (array('pg_comments_auto_publish' => 'comments_automatic_publish',
                   'pg_comments_show_date'    => 'comments_show_submitted_date_and_time',
                   'pg_comments_login'        => 'comments_require_login_to_comment') as $c_key => $c_col) {
        if (array_key_exists($c_key, $page)) $c_extra[$c_col] = $flag($c_key);
    }
    // The comment e-mails. One page serves both e-mails the legacy screen
    // sets apart (to the record's sender, to the watchers), and so does the
    // subject. A page picked from a tab saved in this same save arrives as
    // `tab:<key>` and is written once the ids are known
    // (pg_designer_resolve_page_tab_refs()); until then it counts as none.
    if (array_key_exists('pg_comments_email_page', $page)) {
        $c_mail_raw  = $page['pg_comments_email_page'];
        $c_mail_page = (is_string($c_mail_raw) && strncmp($c_mail_raw, 'tab:', 4) === 0) ? 0 : (int)$c_mail_raw;
        if ($c_mail_page > 0 && (int)db_value("SELECT COUNT(*) FROM page WHERE page_id = '$c_mail_page'") === 0) $c_mail_page = 0;
        $c_extra['comments_submitter_email_page_id'] = $c_mail_page;
        $c_extra['comments_watcher_email_page_id']   = $c_mail_page;
    }
    if (array_key_exists('pg_comments_email_subject', $page)) {
        $c_mail_subject = e(mb_substr(trim((string)$page['pg_comments_email_subject']), 0, 255));
        $c_extra['comments_submitter_email_subject'] = $c_mail_subject;
        $c_extra['comments_watcher_email_subject']   = $c_mail_subject;
    }
    if (array_key_exists('pg_comments_notify_email', $page)) {
        $c_extra['comments_administrator_email_to_email_address'] = e(mb_substr(trim((string)$page['pg_comments_notify_email']), 0, 100));
    }
    // Attachments, the member's choice of name, the message above the form,
    // the one shown while new comments are off, and the record's sender
    // managing who is told of new comments (pg_comment_editor_keys()).
    $c_more = array_intersect_key($page, array_flip(array('pg_comments_attachments', 'pg_comments_select_name',
        'pg_comments_message', 'pg_comments_closed_message', 'pg_comments_watchers_managed')));
    foreach (pg_comment_editor_columns($c_more) as $c_col => $c_val) {
        $c_extra[$c_col] = is_int($c_val) ? $c_val : e($c_val);
    }
    // The page's own meta tags (includes/fn/meta_tags.php) go the same way:
    // written when the editor sends them, left as stored when it does not.
    // They are content like the title, so a content-level operator writes
    // them too; every value is escaped when the page is drawn.
    if (array_key_exists('page_meta_tags', $page) && pg_meta_tags_ready()) {
        $c_extra['page_meta_tags'] = e(pg_meta_tags_encode(pg_meta_tags_normalize($page['page_meta_tags'])));
    }
    // The page's own JSON-LD, checked above: written when the editor sends
    // it, left as stored when it does not.
    if ($jsonld !== null && $jsonld['ok']) {
        $c_extra['custom_jsonld'] = e($jsonld['value']);
    }
    // The canonical address and the robots directives, checked above. A
    // snippet length left empty is stored as NULL (no directive).
    if ($canonical !== null && $canonical['ok']) {
        $c_extra['canonical_url'] = e($canonical['value']);
    }
    if (array_key_exists('page_noarchive', $page) && pg_page_seo_extras_ready()) {
        $c_extra['noarchive'] = $flag('page_noarchive');
    }
    if ($max_snippet !== null && $max_snippet['ok']) {
        $c_extra['max_snippet'] = ($max_snippet['value'] === null) ? null : (string)$max_snippet['value'];
    }
    $sql_c_extra_set  = '';
    $sql_c_extra_cols = '';
    $sql_c_extra_vals = '';
    foreach ($c_extra as $c_col => $c_val) {
        $c_sql = ($c_val === null) ? 'NULL' : "'$c_val'";
        $sql_c_extra_set  .= "$c_col = $c_sql,\n";
        $sql_c_extra_cols .= "$c_col, ";
        $sql_c_extra_vals .= "$c_sql, ";
    }
    // A new page's columns that have no default and that this save did not
    // write: named once, or MySQL refuses the INSERT.
    foreach (pg_designer_page_insert_defaults($c_extra) as $c_col => $c_sql) {
        $sql_c_extra_cols .= "$c_col, ";
        $sql_c_extra_vals .= "$c_sql, ";
    }

    $multi_ready = pg_multi_page_design_ready();
    $sql_tree_set = $multi_ready
        ? "page_tree_json = '" . e($tree_json) . "', page_tree_code = '" . e($tree_code) . "',"
        : '';
    $sql_noindex_set = pg_page_noindex_ready()
        ? "noindex = '$noindex', nofollow = '$nofollow',"
        : '';
    $sql_schedule_set = $schedule['apply']
        ? "publish_at = '" . (int)$schedule['publish_at'] . "', unpublish_at = '" . (int)$schedule['unpublish_at'] . "',"
        : '';

    // Whether this save changed the page: a new page did, an existing one
    // unless its row comes back as stored (decided below).
    $changed = true;
    // What a new name did to the page's short links (pg_short_link_page_renamed()).
    $renamed_links = null;

    if ($page_id > 0) {
        // The page's own columns, as this save writes them.
        $own = array(
            'page_name'                   => $name,
            'page_style'                  => $style_id,
            'page_folder'                 => $folder,
            'page_title'                  => $title,
            'page_meta_description'       => $meta_desc,
            'page_search'                 => $search,
            'page_search_keywords'        => $keywords,
            'sitemap'                     => $sitemap,
            'comments'                    => $c_on,
            'comments_label'              => $c_label,
            'comments_allow_new_comments' => $c_allow,
            'comments_rating'             => $c_rating,
        );
        if ($multi_ready) $own['page_tree_json'] = $tree_json;
        if (pg_page_noindex_ready()) {
            $own['noindex']  = $noindex;
            $own['nofollow'] = $nofollow;
        }
        if ($can_set_home) $own['page_home'] = $home_str;
        if ($schedule['apply']) {
            $own['publish_at']   = (int)$schedule['publish_at'];
            $own['unpublish_at'] = (int)$schedule['unpublish_at'];
        }
        $prev = db_item("SELECT " . implode(', ', array_merge(array_keys($own), array_keys($c_extra))) . " FROM page WHERE page_id = '$page_id' LIMIT 1");
        $home_set = $can_set_home ? "page_home = '" . e($home_str) . "'," : '';
        // A page the editor sends only because a shared component it shows
        // changed (a header edit reaches every page that has the header) was
        // not edited itself: its tree and settings come back as stored. It
        // keeps its modified time and author, and no "page modified" line is
        // logged for it, so the site map's lastmod and the activity feed name
        // the pages somebody actually changed. Decided from the stored row,
        // not from anything the request says. The $c_extra values are
        // already escaped for SQL, so the stored value is escaped to match.
        $carried = is_array($prev);
        foreach ($own as $col => $val) {
            if (!$carried) break;
            if (!array_key_exists($col, $prev) || (string)$prev[$col] !== (string)$val) $carried = false;
        }
        foreach ($c_extra as $col => $val) {
            if (!$carried) break;
            if (!array_key_exists($col, $prev) || e((string)$prev[$col]) !== (string)$val) $carried = false;
        }
        $changed = !$carried;
        // A page with no revision yet (published before the table arrived,
        // or copied row by row by duplicate_page_f.php / duplicate_style.php)
        // is recorded as stored before this save writes over it, so the
        // publish below becomes revision 2 and History can bring back the
        // state before it (includes/fn/page_revisions.php).
        if ($changed && $multi_ready && function_exists('pg_page_revision_seed')) {
            pg_page_revision_seed($page_id);
        }
        $touch_set = $carried ? '' : "page_timestamp = UNIX_TIMESTAMP(), page_user = '" . (int)$user['id'] . "',";
        db("UPDATE page SET
                $touch_set
                page_name                   = '" . e($name) . "',
                page_style                  = '$style_id',
                page_folder                 = '$folder',
                page_title                  = '" . e($title) . "',
                page_meta_description       = '" . e($meta_desc) . "',
                page_search                 = '$search',
                page_search_keywords        = '" . e($keywords) . "',
                sitemap                     = '$sitemap',
                $sql_noindex_set
                $sql_schedule_set
                $home_set
                $sql_tree_set
                $sql_c_extra_set
                comments                    = '$c_on',
                comments_label              = '" . e($c_label) . "',
                comments_allow_new_comments = '$c_allow',
                comments_rating             = '$c_rating'
            WHERE page_id = '$page_id'");
        update_tag_cloud_keywords_for_page(
            $page_id, $search, $keywords,
            is_array($prev) ? $prev['page_search'] : 0,
            is_array($prev) ? $prev['page_search_keywords'] : '');
        // A new name is a new address: a redirect of the page's own that
        // held the name goes, and the old name sends visitors here when the
        // editor asks for it (page_name_redirect, offered under the name).
        if (is_array($prev) && (string)$prev['page_name'] !== $name) {
            $renamed_links = pg_short_link_page_renamed($page_id, (string)$prev['page_name'], $name,
                $flag('page_name_redirect') === 1, (int)$user['id'], (int)$prev['page_folder']);
        }
        if (!$carried) {
            log_activity(lang(array('string' => 'page ({var:1}) was modified', 'vars' => array($name))), $_SESSION['sessionusername'] ?? '');
        }
    } else {
        $sql_noindex_cols = pg_page_noindex_ready() ? 'noindex, nofollow,' : '';
        $sql_noindex_vals = pg_page_noindex_ready() ? "'$noindex', '$nofollow'," : '';
        $sql_tree_cols    = $multi_ready ? 'page_tree_json, page_tree_code,' : '';
        $sql_tree_vals    = $multi_ready ? "'" . e($tree_json) . "', '" . e($tree_code) . "'," : '';
        $sql_schedule_cols = $schedule['apply'] ? 'publish_at, unpublish_at,' : '';
        $sql_schedule_vals = $schedule['apply'] ? "'" . (int)$schedule['publish_at'] . "', '" . (int)$schedule['unpublish_at'] . "'," : '';
        db("INSERT INTO page (
                page_name, page_folder, page_type, layout_type, page_home, page_search,
                page_search_keywords, page_timestamp, page_user, page_style, page_title,
                page_meta_description, sitemap,
                $sql_noindex_cols
                $sql_schedule_cols
                $sql_tree_cols
                $sql_c_extra_cols
                comments, comments_label, comments_allow_new_comments, comments_rating)
            VALUES (
                '" . e($name) . "', '$folder', 'standard', 'system', '" . e($home_str) . "', '$search',
                '" . e($keywords) . "', UNIX_TIMESTAMP(), '" . (int)$user['id'] . "', '$style_id', '" . e($title) . "',
                '" . e($meta_desc) . "', '$sitemap',
                $sql_noindex_vals
                $sql_schedule_vals
                $sql_tree_vals
                $sql_c_extra_vals
                '$c_on', '" . e($c_label) . "', '$c_allow', '$c_rating')");
        $page_id = (int)mysqli_insert_id(db::$con);
        // A reused id (MySQL 5.7) starts with no revisions of the page deleted under it.
        pg_page_revisions_forget($page_id);
        $page_created = true;
        // The page a new tab was copied from: its words are that page's.
        pg_audit_copied('page', $page_id, (int)($page['copied_from'] ?? 0), true);
        update_tag_cloud_keywords_for_page($page_id, $search, $keywords, 0, '');
        log_activity(lang(array('string' => 'page ({var:1}) was created', 'vars' => array($name))), $_SESSION['sessionusername']);
    }

    // The site has one home page: a page saved as the home page takes the
    // flag from every other page (includes/fn/page_home.php).
    if ($page_id > 0 && $home_str === 'yes') {
        pg_page_home_claim($page_id);
    }

    // The texts written with AI (page.ai_fields): the columns the editor
    // lists are marked on the text written now, and without a list the
    // stored marks stay only on a text left as it was.
    if ($page_id > 0 && pg_ai_fields_ready('page')) {
        $ai_fields = pg_ai_fields_page_save($page,
            db_value("SELECT ai_fields FROM page WHERE page_id = '$page_id' LIMIT 1"),
            array('page_title' => $title, 'page_meta_description' => $meta_desc));
        db("UPDATE page SET ai_fields = " . (($ai_fields === null) ? 'NULL' : "'" . e($ai_fields) . "'") . " WHERE page_id = '$page_id'");
    }

    // Every save that changed the page is kept as a revision
    // (includes/fn/page_revisions.php); one carried unchanged records nothing.
    // The caller may name where the tree came from (the importer, the AI
    // editor, a restore); a save from the editor or the API is a publish.
    $revision_no = 0;
    if ($changed && $multi_ready && $page_id > 0 && function_exists('pg_page_revision_record')) {
        $revision_no = pg_page_revision_record($page_id, $style_id, $tree_json, $tree_code, (int)($user['id'] ?? 0),
            isset($page['revision_source']) ? (string)$page['revision_source'] : 'publish');
    }

    // The folder a draft returns to, kept while it is a draft. The time and
    // the person are those of taking it off the site, not of the last save.
    if ($draft_plan['ready'] && $page_id > 0) {
        if ($draft_return > 0) {
            db("INSERT INTO page_drafts (page_id, folder_id, drafted_at, drafted_by)
                VALUES ('$page_id', '$draft_return', UNIX_TIMESTAMP(), '" . (int)$user['id'] . "')
                ON DUPLICATE KEY UPDATE folder_id = VALUES(folder_id)");
        } else {
            db("DELETE FROM page_drafts WHERE page_id = '$page_id'");
        }
        $draft_change = pg_designer_page_draft_log($draft_plan['was'], $draft_return > 0, $page_created);
        if ($draft_change !== '') {
            $draft_log = ($draft_change === 'off')
                ? lang(array('string' => 'page ({var:1}) was taken off the site as a draft', 'vars' => array($name)))
                : lang(array('string' => 'page ({var:1}) was published', 'vars' => array($name)));
            log_activity($draft_log, isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : '');
        }
    }

    // A held draft an administrator published anyway, with the reason.
    if ($approval_hold && $approval_reason !== '' && $page_id > 0) {
        pg_proto_approval_override_log($approval_hold['page_name'], $approval_hold, $approval_reason);
    }

    // A page that goes on the site with a blocking Publish check finding,
    // with the reason the Publish sheet asked for.
    $check_reason = pg_designer_publish_check_reason($page);
    if ($check_reason !== '' && $page_id > 0 && !$draft_plan['want']) {
        log_activity(lang(array('string' => 'page ({var:1}) was published with a blocking Publish check finding: {var:2}',
            'vars' => array($name, $check_reason))), isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : '');
    } elseif ($check_reason !== '' && $page_id > 0 && function_exists('pg_experiment_variant_hold')) {
        // A running experiment's variant stays a draft, but its visitors
        // see the save: the reason is asked for it too.
        $check_variant = pg_experiment_variant_hold($page_id);
        if ($check_variant && $check_variant['status'] === 'running') {
            log_activity(lang(array('string' => 'variant page ({var:1}) was saved with a blocking Publish check finding: {var:2}',
                'vars' => array($name, $check_reason))), isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : '');
        }
    }

    // Un-migrated database: the only place the tree can live is the style.
    // Keep the old single-page behaviour so nothing is lost.
    if (!$multi_ready) {
        db("UPDATE style SET style_tree_json = '" . e($tree_json) . "', style_code = '" . e($tree_code) . "'
            WHERE style_id = '$style_id'");
    }

    // What the page answered the search engines in the other languages
    // may no longer hold once its texts changed (includes/translate/).
    if (function_exists('pg_tr_owner_saved') && $page_id > 0) {
        pg_tr_owner_saved('page', $page_id);
    }

    // The languages set to translate on save get the page's new and changed
    // texts as a job for their engine (includes/translate/).
    if (function_exists('pg_tr_auto_update_page') && $multi_ready) {
        pg_tr_auto_update_page($page_id, (int)($user['id'] ?? 0));
    }

    // The Design Canvas pictures the page's own code shows wait to be drawn
    // in the other languages, and their texts go to the same engines
    // (includes/fn/picture_translation.php).
    if ($multi_ready && $page_id > 0 && $tree_code !== '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');
        pg_picture_tr_page_saved(pg_designer_resolve_output_placeholders($tree_code, (string)PATH), (int)($user['id'] ?? 0));
    }

    // Contrast and target size measured on the editor's canvas (only a
    // browser resolves the colours and sizes) are kept with the accessibility
    // report and replaced on each save; a save that changed the page without
    // measuring it (another tab, the API) clears them.
    if ($page_id > 0 && ($changed || isset($page['a11y_measured']))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/a11y.php');
        pg_a11y_store_measured($page_id, isset($page['a11y_measured']) ? $page['a11y_measured'] : null);
    }

    // Any stored page may show this one (the page itself, a menu, a list of
    // pages). A save from a signed-in panel request is caught by the request
    // rule (pg_page_cache_request_dirties()); a release bundle the general
    // job publishes and a proposal applied from a Workspace answer through
    // api.php are not, so the save marks the page cache itself.
    if (function_exists('pg_page_cache_mark_dirty')) {
        pg_page_cache_mark_dirty();
    }

    // The revision this save wrote (0 for none), as pg_page_revision_record()
    // read it back by the row's own id: a MAX() taken here could already be
    // another save's number.
    $result = array('ok' => true, 'page_id' => $page_id, 'errors' => array(), 'warnings' => $warnings, 'draft' => ($draft_return > 0),
                    'revision_no' => (int)$revision_no,
                    // For the event of the door the save came through:
                    // page.created, page.updated, or none for a page that
                    // was stored as sent.
                    'page_name' => $name, 'created' => $page_created, 'changed' => $changed);
    // The short link a rename added or removed, for the editor to say.
    if ($renamed_links !== null) {
        $result['renamed'] = $renamed_links;
    }
    // The times as this save left them, for the editor's tab: a time that
    // had come was carried out and cleared.
    if ($schedule['apply']) {
        $result['publish_at']   = pg_page_schedule_format($schedule['publish_at']);
        $result['unpublish_at'] = pg_page_schedule_format($schedule['unpublish_at']);
    }
    return $result;
}

/**
 * Draw one page's HTML again from its stored tree and write it when it comes
 * out different. The tree, the modified time and the author stay.
 *
 * @param array $row          page_id, page_name, page_style, page_tree_json, page_tree_code
 * @param array $body_classes the designs' body classes read so far, by style id
 * @return bool whether the page was written
 */
function pg_designer_redraw_page($row, &$body_classes)
{
    $page_id  = (int)$row['page_id'];
    $style_id = (int)$row['page_style'];
    $tree     = json_decode((string)$row['page_tree_json'], true);

    if (!is_array($tree)) return false;

    // Body classes come from the design, as in pg_designer_save_page().
    if (!array_key_exists($style_id, $body_classes)) {
        $body_classes[$style_id] = (string)db_value("SELECT additional_body_classes FROM style WHERE style_id = '$style_id' LIMIT 1");
    }

    // The renderer's messages node shows the session's pending form messages
    // and uses them up. They belong to the screen this request answers, not
    // to the page drawn here, so they are set aside meanwhile.
    $has_liveforms = isset($_SESSION['software']['liveforms']);
    $liveforms     = $has_liveforms ? $_SESSION['software']['liveforms'] : null;
    unset($_SESSION['software']['liveforms']);

    try {
        $code = generate_style_code_from_tree($tree, (string)$row['page_name'], $body_classes[$style_id]);
    } finally {
        if ($has_liveforms) {
            $_SESSION['software']['liveforms'] = $liveforms;
        }
    }

    if (($code === '') || ($code === (string)$row['page_tree_code'])) return false;

    db("UPDATE page SET page_tree_code = '" . e($code) . "' WHERE page_id = '$page_id'");

    return true;
}

/**
 * Draw the HTML of every visual-designer page again from its stored tree.
 *
 * A page's body is drawn when it is saved (pg_designer_save_page()) and kept
 * in page.page_tree_code, so a change to how the renderer draws (responsive
 * images, the image formats offered) reaches a page only when it is saved
 * again. This draws every page from the tree it already has, as a save with
 * no changes would: the tree, the modified time and the author stay as they
 * are, and a body that comes out the same is not written. A translated body
 * follows on its next request (its fingerprint is the source body's).
 *
 * Pages go in id order until the deadline; a large site takes several calls,
 * each starting after the last page the one before looked at.
 *
 * @param int $after_id the last page id an earlier call looked at; 0 to start
 * @param int $seconds  how long this call may take
 * @return array done (bool), after (last page id looked at), checked,
 *               changed, left (pages after it still to do)
 */
function pg_designer_rebuild_page_code($after_id = 0, $seconds = 15)
{
    $result = array('done' => true, 'after' => max(0, (int)$after_id), 'checked' => 0, 'changed' => 0, 'left' => 0);

    if (!pg_multi_page_design_ready()) return $result;

    $deadline     = microtime(true) + max(1, (int)$seconds);
    $body_classes = array();
    $designer_sql = "page_tree_json IS NOT NULL AND page_tree_json <> ''";

    while ($result['done']) {

        $rows = db_items("SELECT page_id, page_name, page_style, page_tree_json, page_tree_code
                          FROM page
                          WHERE page_id > '" . (int)$result['after'] . "' AND $designer_sql
                          ORDER BY page_id
                          LIMIT 10");

        if (!$rows) break;

        foreach ($rows as $row) {

            if (microtime(true) > $deadline) {
                $result['done'] = false;
                break;
            }

            $result['after'] = (int)$row['page_id'];
            $result['checked']++;

            if (pg_designer_redraw_page($row, $body_classes)) {
                $result['changed']++;
            }
        }
    }

    if (!$result['done']) {
        $result['left'] = (int)db_value("SELECT COUNT(*) FROM page WHERE page_id > '" . (int)$result['after'] . "' AND $designer_sql");
    }

    return $result;
}

/**
 * Write the inline CSS / JS / JSON assets of a design to disk and keep the
 * `files` table in step. Extracted from edit_system_style.php so the
 * multi-page save can call it once per design instead of once per page.
 *
 * Errors are deliberately swallowed (db_q() returns false, not db()): this runs
 * inside an AJAX save whose JSON reply must not be polluted by an HTML error
 * page from output_error().
 */
function pg_designer_sync_asset_files($custom_css_json, $custom_js_json, $user_id)
{
    if (!defined('FILE_DIRECTORY_PATH') || !db::$con) return;
    foreach (array($custom_css_json, $custom_js_json) as $json_field) {
        $assets = @json_decode((string)$json_field, true);
        if (!is_array($assets)) continue;
        foreach ($assets as $asset) {
            if (empty($asset['type']) || empty($asset['name']) || !isset($asset['content'])) continue;
            if (!in_array($asset['type'], array('css', 'js', 'json'))) continue;
            // A plain file name only: one with a folder in it would be
            // written outside the files directory.
            if (!pg_migration_design_file_name_valid($asset['name'])) continue;
            $ext = strtolower(pathinfo($asset['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, array('css', 'js', 'json'))) continue;
            // Written as a whole: a failed write keeps the asset file that
            // pages already load, and records nothing for a missing one.
            if (!pg_file_write_whole(FILE_DIRECTORY_PATH . '/' . $asset['name'], (string) $asset['content'])) continue;
            $size = (int)strlen($asset['content']);
            $nm   = (string) $asset['name'];
            $uid  = (int)$user_id;
            $chk  = db_q("SELECT name FROM files WHERE name = ? LIMIT 1", array($nm));
            if ($chk && mysqli_num_rows($chk) === 0) {
                // A managed JSON file is a design file the Code panel lists
                // and the file manager shows: a new row goes into the top
                // folder as one (a row outside any folder is hidden there).
                // An inline asset keeps its plain row.
                $managed = pg_designer_asset_is_managed_json($asset);
                $folder = $managed ? (string) pg_migration_design_files_folder() : '0';
                db_q(
                    "INSERT INTO files (name, folder, description, type, size, design, user, timestamp)
                     VALUES (?, ?, '', ?, ?, ?, ?, UNIX_TIMESTAMP())", array($nm, $folder, (string) $ext, (string) $size, $managed ? '1' : '0', (string) $uid));
            } else {
                db_q(
                    "UPDATE files SET size = ?, timestamp = UNIX_TIMESTAMP() WHERE name = ?", array((string) $size, $nm));
            }
        }
    }
}

/**
 * A CSS or JS asset list with each inline file asset (type css, js or json,
 * a plain file name, content) under a name this site does not use yet.
 * pg_designer_sync_asset_files() writes every such asset into the files
 * directory under its name, which would overwrite a file of this site with
 * the same name. A taken name becomes "<base>-<n>" with its extension; the
 * page prints an inline asset from the list, so the name is only the
 * file's. Two assets of the list never share a name either (case is
 * ignored). A managed JSON file (`_file`, type json) keeps its content in
 * the list and is written the same way, so it is renamed too; other
 * managed file entries (`_file`) name this site's own files or an address
 * and are left alone. $is_taken(name) says whether this site uses a name.
 * The list is returned as it came when no name changes.
 *
 * @param mixed    $json
 * @param callable $is_taken
 * @return mixed
 */
function pg_designer_asset_free_names($json, $is_taken)
{
    if (!is_string($json) || $json === '') return $json;
    $list = json_decode($json, true);
    if (!is_array($list)) return $json;
    $used = array();
    $changed = false;
    foreach ($list as $i => $asset) {
        if (!is_array($asset) || !isset($asset['type'], $asset['name'], $asset['content'])
            || !in_array($asset['type'], array('css', 'js', 'json'), true)
            || (!empty($asset['_file']) && !pg_designer_asset_is_managed_json($asset))
            || !pg_migration_design_file_name_valid($asset['name'])) {
            continue;
        }
        $name = (string)$asset['name'];
        $dot = strrpos($name, '.');
        $base = substr($name, 0, $dot);
        $ext = substr($name, $dot);
        $candidate = $name;
        for ($n = 2; isset($used[strtolower($candidate)]) || call_user_func($is_taken, $candidate); $n++) {
            $candidate = $base . '-' . $n . $ext;
            if ($n > 999) {
                $candidate = $base . '-' . substr(md5(uniqid('', true)), 0, 8) . $ext;
                break;
            }
        }
        $used[strtolower($candidate)] = true;
        if ($candidate !== $name) {
            $list[$i]['name'] = $candidate;
            $changed = true;
        }
    }
    return $changed ? json_encode($list, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $json;
}

/**
 * Whether an asset list entry is a managed JSON file (`_file`, type json):
 * made in the Code panel, it keeps its content in the list and is written
 * into the files directory from it like an inline asset, unlike a managed
 * CSS or JS entry, which names a file or an address.
 *
 * @param mixed $asset
 * @return bool
 */
function pg_designer_asset_is_managed_json($asset)
{
    return is_array($asset) && !empty($asset['_file']) && isset($asset['type']) && $asset['type'] === 'json';
}

/**
 * Whether this site already uses a name an inline asset would be written
 * under: a file, page or folder of the same name (get_unique_name()), or a
 * file in the files directory the `files` table does not list.
 *
 * @param string $name
 * @return bool
 */
function pg_designer_asset_name_taken($name)
{
    if (get_unique_name(array('name' => $name, 'type' => 'file')) !== $name) return true;
    return defined('FILE_DIRECTORY_PATH') && file_exists(FILE_DIRECTORY_PATH . '/' . $name);
}

// Recursive function to render a single tree node and its children as HTML.
// $depth tracks shared_ref nesting to prevent infinite recursion (legacy — now unused since
// shared_ref emits a marker instead of recursing; kept for backward-compat signature).
//
// ARCHITECTURE (placeholder-only):
// shared_ref nodes are NOT inline-expanded here. Instead, we emit a lightweight HTML comment
// marker (`<!--pg-shared-ref:ID-->`) which `get_page_content.php` replaces with a fresh render
// of `shared_components.tree_json` at page-render time. This means style_code in the DB never
// contains a baked-in copy of shared content, so editing a shared component instantly reflects
// on every page that references it (no style_code rebuild required).
/**
 * A length typed into the designer's Sizing panel (width, height, their
 * minimum and maximum, the position offsets) as CSS. The panel takes CSS
 * values ('50%', '12rem', '200px', 'auto', 'calc(…)'); a number without a
 * unit ('48', '-8', '1.5') is taken as pixels, the unit the panel's examples
 * and the image's width / height attributes use: a browser drops a
 * declaration whose length has no unit. The editor writes the same
 * (_sdCssLen() in style_designer.js).
 *
 * @param string $value the prop as stored
 * @return string the CSS value, '' when the prop is empty
 */
function pg_designer_css_length($value)
{
    $value = trim((string) $value);

    if (preg_match('/^[-+]?(?:[0-9]+\.?[0-9]*|\.[0-9]+)(?:[eE][-+]?[0-9]+)?$/', $value)) {
        return $value . 'px';
    }

    return $value;
}

/**
 * The Aspect Ratio prop as CSS aspect-ratio, as the editor writes it
 * (_sdRatioCss()): '16:9', '16x9' and '16/9' give '16 / 9', one number and
 * auto stay; anything else (a zero side, a unit, a second value) is ''.
 */
function pg_designer_css_ratio($value)
{
    $value = trim((string) $value);
    if ($value === '' || $value === 'auto') {
        return $value;
    }

    $num = '([0-9]+(?:\.[0-9]+)?|\.[0-9]+)';
    if (!preg_match('~^' . $num . '(?:\s*[:x/]\s*' . $num . ')?$~i', $value, $m)) {
        return '';
    }
    if (!((float) $m[1] > 0) || (isset($m[2]) && !((float) $m[2] > 0))) {
        return '';
    }

    return isset($m[2]) ? $m[1] . ' / ' . $m[2] : $m[1];
}

/**
 * A designer prop as the editor reads it, trimmed: '' for what JavaScript
 * takes as false (no value, false, the number 0, '') and for a list. The
 * string '0' is a value, as in the editor's `if (p.width)`, so the page and
 * the editor write a prop in the same cases (_sdImgDim(), getNodeExtraStyle()
 * in style_designer.js). empty() is not that test: it drops the string '0'.
 *
 * @param mixed $value the prop as stored
 * @return string
 */
function pg_designer_prop_text($value)
{
    if ($value === null || $value === false || $value === 0 || $value === 0.0 || is_array($value) || is_object($value)) {
        return '';
    }

    return trim((string) $value);
}

// The Sizing panel's declarations of a node ('width:48px', …), not escaped,
// in the editor's order (getNodeExtraStyle()), so the page and the editor
// write the same style. $size replaces the node's own width / height (an
// image works them out itself, pg_img_dimension()). A prop is written when
// the editor's test of it is true: the string '0' counts, the number 0 not.
function _pg_node_sizing_decls($props, $size = null)
{
    $out = array();
    if (!is_array($props)) return $out;

    $val = function ($key) use ($props) {
        return isset($props[$key]) ? pg_designer_prop_text($props[$key]) : '';
    };
    $len = function ($key, $css) use (&$out, $val, $size) {
        $v = ($size !== null && ($key === 'width' || $key === 'height'))
            ? (isset($size[$key]) ? (string)$size[$key] : '')
            : pg_designer_css_length($val($key));
        if ($v !== '') $out[] = $css . ':' . $v;
    };
    $raw = function ($key, $css) use (&$out, $val) {
        if ($val($key) !== '') $out[] = $css . ':' . $val($key);
    };

    // z-index is a unitless integer: digits or 'auto' only.
    $zi = $val('zIndex');
    if ($zi !== '' && ($zi === 'auto' || preg_match('/^-?\d+$/', $zi))) $out[] = 'z-index:' . $zi;
    $len('width', 'width');
    $len('minWidth', 'min-width');
    $len('maxWidth', 'max-width');
    $len('height', 'height');
    $len('minHeight', 'min-height');
    $len('maxHeight', 'max-height');
    $raw('overflow', 'overflow');
    $raw('overflowX', 'overflow-x');
    $raw('overflowY', 'overflow-y');
    $len('top', 'top');
    $len('right', 'right');
    $len('bottom', 'bottom');
    $len('left', 'left');
    // Aspect ratio custom value (CSS variable used by Bootstrap .ratio rule)
    if (!empty($props['aspectRatioEnabled']) && $val('aspectRatio') === 'custom' && $val('aspectRatioCustom') !== '') {
        $out[] = '--bs-aspect-ratio:' . $val('aspectRatioCustom');
    }
    $ratio = pg_designer_css_ratio($val('aspect'));
    if ($ratio !== '') $out[] = 'aspect-ratio:' . $ratio;

    return $out;
}

// Build inline style + class strings from sizing/positioning/aspect-ratio props on a node.
// Mirrors getNodeExtraStyle + getNodeExtraClasses on the JS side so the canvas preview and
// the saved frontend HTML stay visually identical.
//
// Returns array('style' => 'width:100px;...', 'class' => 'ratio ratio-16x9 ...').
// Both can be empty strings; caller appends them to its own style/class concatenations.
// The style is not escaped here: every caller escapes the style attribute it
// builds from it, as the editor's emitter does.
function _build_node_sizing_attrs($props)
{
    $cls_parts   = array();
    if (!is_array($props)) return array('style' => '', 'class' => '');

    // The Sizing panel's declarations (_pg_node_sizing_decls()), not
    // escaped: the caller escapes the attribute it builds.
    $style_parts = _pg_node_sizing_decls($props);
    $ar = isset($props['aspectRatio']) ? pg_designer_prop_text($props['aspectRatio']) : '';

    // Class-based utilities + Bootstrap .ratio. A ratio switched on with no
    // preset picked is 16:9, the preset the options show for it; a bare
    // .ratio has no --bs-aspect-ratio and collapses to no height.
    if (!empty($props['aspectRatioEnabled'])) {
        $cls_parts[] = 'ratio';
        if ($ar === '') $ar = '16x9';
        if ($ar !== 'custom' && preg_match('/^\d+x\d+$/', $ar)) {
            $cls_parts[] = 'ratio-' . $ar;
        }
    }
    if (!empty($props['srOnly']))           $cls_parts[] = 'visually-hidden';
    if (!empty($props['focusRing']))        $cls_parts[] = 'focus-ring';
    if (!empty($props['placeholderMode'])) {
        $cls_parts[] = 'placeholder';
        $anim = isset($props['placeholderAnim']) ? $props['placeholderAnim'] : '';
        if     ($anim === 'glow') $cls_parts[] = 'placeholder-glow';
        elseif ($anim === 'wave') $cls_parts[] = 'placeholder-wave';
    }

    return array(
        'style' => implode(';', $style_parts),
        'class' => implode(' ', $cls_parts),
    );
}

// Bootstrap's `.stretched-link` covers its nearest *positioned* ancestor;
// with none it covers the whole page. The renderer lends `position-relative`
// to one element when nothing around the link is positioned, and never when
// something already is: a .card, a list-group-item, an element marked
// position-relative. Lending it to the link's own parent whatever stood
// around it made the heading the link sits in the clickable box, not the
// card the design positions for it.
//
// The element that takes it is the nearest box the link can reach through
// text (a heading, a paragraph, inline formatting) and bare wrappers (a
// <div> with no class): the card body, the column, the list row - not the
// <h2> around the link, and not a classless <div> inside a box the design's
// own stylesheet positions. Only with no such box (the link's heading is
// the widget's first element) does the text element take it.
// position-static on an element is an explicit "not this one".

// Is $node an anchor marked to stretch?
function _pg_is_stretched_link($node)
{
    if (!is_array($node) || empty($node['type'])) return false;
    $cls = isset($node['props']['cssClass']) ? (string)$node['props']['cssClass'] : '';
    if ($cls === '' || !in_array('stretched-link', preg_split('/\s+/', $cls), true)) return false;
    return ($node['type'] === 'content' && isset($node['props']['contentType']) && $node['props']['contentType'] === 'link')
        || ($node['type'] === 'semantic' && isset($node['props']['tag']) && strtolower((string)$node['props']['tag']) === 'a');
}

// A heading, a paragraph or inline formatting: a line of text, never the box
// a stretched link is meant to cover.
function _pg_stretch_is_text($node)
{
    static $text_tags = array('h1' => 1, 'h2' => 1, 'h3' => 1, 'h4' => 1, 'h5' => 1, 'h6' => 1, 'p' => 1,
        'span' => 1, 'strong' => 1, 'em' => 1, 'b' => 1, 'i' => 1, 'small' => 1, 'label' => 1, 'mark' => 1,
        'u' => 1, 's' => 1, 'q' => 1, 'cite' => 1, 'abbr' => 1, 'time' => 1, 'code' => 1, 'sub' => 1, 'sup' => 1);
    return is_array($node) && isset($node['type']) && $node['type'] === 'semantic'
        && isset($text_tags[strtolower(isset($node['props']['tag']) ? (string)$node['props']['tag'] : '')]);
}

// A wrapper that styles nothing: a semantic element with no class and no id.
function _pg_stretch_is_bare($node)
{
    if (!is_array($node) || !isset($node['type']) || $node['type'] !== 'semantic') return false;
    $props = isset($node['props']) && is_array($node['props']) ? $node['props'] : array();
    return trim(isset($props['cssClass']) ? (string)$props['cssClass'] : '') === '' && empty($props['id']);
}

// Does a stretched link in $children reach the box of their parent: as a
// child, or inside text elements and bare wrappers?
function _pg_stretched_link_within($children)
{
    if (!is_array($children)) return false;
    foreach ($children as $c) {
        if (_pg_is_stretched_link($c)) return true;
        if ((_pg_stretch_is_text($c) || _pg_stretch_is_bare($c))
            && !_props_has_position_class(isset($c['props']) ? $c['props'] : array())
            && _pg_stretched_link_within(isset($c['children']) ? $c['children'] : array())) {
            return true;
        }
    }
    return false;
}

// Does this element position its own box: a position utility, a Bootstrap
// component its stylesheet positions, or a position written in its style?
function _pg_node_is_positioned($type, $props)
{
    static $positioned = array('card' => 1, 'list-group-item' => 1, 'btn-group' => 1, 'btn-group-vertical' => 1,
        'input-group' => 1, 'form-floating' => 1, 'dropdown' => 1, 'dropup' => 1, 'dropend' => 1, 'dropstart' => 1,
        'dropdown-center' => 1, 'dropup-center' => 1, 'carousel' => 1, 'carousel-inner' => 1, 'carousel-item' => 1,
        'modal-content' => 1, 'toast-container' => 1, 'offcanvas' => 1, 'navbar' => 1, 'accordion-button' => 1,
        'ratio' => 1, 'page-link' => 1, 'sticky-top' => 1, 'sticky-bottom' => 1, 'fixed-top' => 1, 'fixed-bottom' => 1);
    if (!is_array($props) || in_array($type, array('root', 'loop_area', 'recipient_loop_area', 'shared_ref', 'region'), true)) return false;
    foreach (preg_split('/\s+/', trim(isset($props['cssClass']) ? (string)$props['cssClass'] : '')) as $word) {
        if (isset($positioned[$word])) return true;
        if (preg_match('/^position-(?:(?:sm|md|lg|xl|xxl)-)?(?:relative|absolute|fixed|sticky)$/', $word)) return true;
    }
    $style = (isset($props['inlineStyle']) ? (string)$props['inlineStyle'] : '') . ';' . _user_attr_value($props, 'style');
    return (bool)preg_match('/(?:^|;)\s*position\s*:\s*(?:relative|absolute|fixed|sticky)\b/i', $style);
}

// Should this element take position-relative for a stretched link? Asked
// only while nothing above it is positioned (see _render_tree_node).
function _pg_stretch_claims($node)
{
    if (!is_array($node) || empty($node['type'])) return false;
    if (in_array($node['type'], array('root', 'loop_area', 'recipient_loop_area', 'shared_ref', 'region'), true)) return false;
    if (_props_has_position_class(isset($node['props']) ? $node['props'] : array())) return false;
    return _pg_stretched_link_within(isset($node['children']) ? $node['children'] : array());
}

// One entry per element being drawn: whether it, or anything above it, is
// positioned. Read and written by _render_tree_node().
function &_pg_stretch_stack()
{
    static $stack = array();
    return $stack;
}

// Returns true when the node's cssClass already includes any Bootstrap
// position utility (`position-static|relative|absolute|fixed|sticky`). When
// true we skip the auto-add so an explicit user choice is never overwritten.
function _props_has_position_class($props)
{
    if (!is_array($props) || empty($props['cssClass'])) return false;
    $words = preg_split('/\s+/', (string)$props['cssClass']);
    static $position_classes = array(
        'position-static', 'position-relative', 'position-absolute',
        'position-fixed',  'position-sticky'
    );
    foreach ($position_classes as $pc) {
        if (in_array($pc, $words, true)) return true;
    }
    return false;
}

/**
 * The assets written once per page so far: name => true.
 *
 * One request can write several page bodies: a designer save that carries
 * every page showing a changed shared component, and the Rebuild Page HTML
 * action. With one flag for the whole request, every body after the first
 * would be stored without the carousel's Fancybox script and styles, so
 * generate_style_code_from_tree() gives each body a fresh state.
 *
 * @return array
 */
function &_pg_once_state()
{
    static $state = array();
    return $state;
}

/**
 * Emit the pg_lightbox CSS+JS asset tags once per page (_pg_once_state()).
 * Later calls return ''. Called from the carousel render so the assets
 * are only loaded on pages that actually have a lightbox-enabled carousel.
 *
 * The version query string busts the browser cache on every script update —
 * since the assets live in the software dir (a tracked path in pinegrap/),
 * a file-mtime based suffix would require an extra disk stat per request, so
 * we use a stable string and bump it by hand when the lightbox JS changes.
 */
function _pg_lightbox_assets_once()
{
    $once = &_pg_once_state();
    if (!empty($once['lightbox'])) return '';
    $once['lightbox'] = true;
    // Toolbar labels for pg_lightbox.js, which falls back to the English key.
    $labels = array(
        'Zoom out'                       => lang('Zoom out'),
        'Zoom in'                        => lang('Zoom in'),
        'Reset'                          => lang('Reset'),
        'Full screen'                    => lang('Full screen'),
        'Close'                          => lang('Close'),
        'Previous'                       => lang('Previous'),
        'Next'                           => lang('Next'),
        'The image could not be loaded.' => lang('The image could not be loaded.'),
        'Image viewer'                   => lang('Image viewer'),
        'Image {n} of {total}'           => lang(array('string' => 'Image {var:1} of {var:2}', 'vars' => array('{n}', '{total}'))),
    );
    return '<link rel="stylesheet" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/css/pg_lightbox.css?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/css/pg_lightbox.css') . '">
    <script>window.pgLightboxLabels = ' . encode_json($labels) . ';</script>
    <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_lightbox.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_lightbox.js') . '" defer></script>';
}

/**
 * The theme switchers' engine, for a page whose HTML holds one.
 *
 * The switchers the visual editor places (Theme: Dropdown, Toggle, Switch)
 * carry only a data-pg-theme-switcher marker, no script. The page is asked
 * once every shared component and system widget has been drawn in
 * (get_page_content.php), so it makes no difference where a switcher was
 * placed: on the page itself, in a shared component of the page's design or
 * in one that also serves other designs. The file follows the switcher and
 * goes with it, with nothing to keep in step on the design.
 *
 * The visitor's stored choice is applied by a few inline lines in <head>, so
 * the first paint already wears it; assets/js/pg_theme_switcher.js binds the
 * switchers at the end of <body>.
 *
 * @param string $content page HTML
 * @return string
 */
function pg_theme_switcher_inject($content)
{
    if (strpos($content, 'data-pg-theme-switcher') === false) return $content;
    if (strpos($content, '/assets/js/pg_theme_switcher.js') !== false) return $content;

    // The resolution pg_theme_switcher.js makes, inline: the visitor's
    // stored choice; with nothing stored, the design's colour mode
    // (data-pg-color-mode, pg_design_color_mode_apply()) or, without one,
    // the system; "auto" follows the system. Reading localStorage throws where
    // the browser refuses storage: the visitor then has no stored choice.
    $early = '<script>(function(){var t=null;try{t=localStorage.getItem("pg-theme");}catch(e){}'
           . 'if(!t){t=document.documentElement.getAttribute("data-pg-color-mode");}'
           . 'if(!t||t==="auto"){t=(window.matchMedia&&window.matchMedia("(prefers-color-scheme: dark)").matches)?"dark":"light";}'
           . 'document.documentElement.setAttribute("data-bs-theme",t);})();</script>' . "\n";
    $file  = '<script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_theme_switcher.js?v='
           . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_theme_switcher.js') . '" defer></script>' . "\n";

    $head = stripos($content, '</head>');
    $content = ($head !== false) ? substr_replace($content, $early, $head, 0) : $early . $content;

    // The last </body>: an earlier one can belong to markup the page shows
    // as text or carries in an attribute.
    $body = strripos($content, '</body>');
    $content = ($body !== false) ? substr_replace($content, $file, $body, 0) : $content . $file;

    return $content;
}

/**
 * The marker of a Bootstrap tooltip or popover: data-bs-toggle="tooltip"
 * (the Tooltip option of the editor's panel, _pg_node_title_attrs()) or
 * data-bs-toggle="popover" (Components > Popover), in any quoting; and of
 * tabs (data-bs-toggle="tab", "pill" or "list"), whose pane holding the
 * address's anchor the same script shows. The
 * editor's Preview tests the markup with the same expression
 * (_SD_PAGE_SCRIPTS in assets/js/style_designer.js).
 *
 * @return string PCRE pattern
 */
function pg_bs_tips_pattern()
{
    return '/data-bs-toggle\s*=\s*["\']?(?:tooltip|popover|tab|pill|list)\b/i';
}

/**
 * The script that starts Bootstrap tooltips and popovers and shows the tab
 * holding the address's anchor, for a visual editor page whose HTML holds
 * one of them (pg_bs_tips_pattern()).
 *
 * Bootstrap creates neither by itself, so without this a popover never opens
 * on the published page and a tooltip shows only the browser's own title.
 * Asked once every shared component and system widget is drawn in
 * (get_page_content.php), like pg_theme_switcher_inject(), so the file
 * follows the element wherever it was placed. assets/js/pg_bs_tips.js is
 * deferred: it runs after the Bootstrap bundle whichever way the design
 * loads it, and does nothing when the design has no Bootstrap.
 *
 * @param string      $content page HTML
 * @param string|null $src     the script's address; null builds it from the
 *                             software directory and the file's time
 * @return string
 */
function pg_bs_tips_inject($content, $src = null)
{
    if (!preg_match(pg_bs_tips_pattern(), $content)) return $content;
    if (strpos($content, '/assets/js/pg_bs_tips.js') !== false) return $content;

    if ($src === null) {
        $src = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_bs_tips.js?v='
             . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_bs_tips.js');
    }
    $file = '<script src="' . h($src) . '" defer></script>' . "\n";

    // The last </body>: an earlier one can belong to markup the page shows
    // as text or carries in an attribute.
    $body = strripos($content, '</body>');
    return ($body !== false) ? substr_replace($content, $file, $body, 0) : $content . $file;
}

/**
 * The marker of a sideways row with previous / next buttons: the
 * data-pg-scroller attribute itself, not a longer name that starts with it.
 * The editor's Preview tests the markup with the same expression
 * (_SD_PAGE_SCRIPTS in assets/js/style_designer.js).
 *
 * @return string PCRE pattern
 */
function pg_scroller_pattern()
{
    return '/\sdata-pg-scroller(?=[\s=>\/])/i';
}

/**
 * True when $content holds a row marked data-pg-scroller.
 *
 * @param string $content page HTML
 * @return bool
 */
function pg_scroller_on_page($content)
{
    return stripos($content, 'data-pg-scroller') !== false
        && (bool) preg_match(pg_scroller_pattern(), $content);
}

/**
 * The script behind the previous / next buttons of a sideways row, for a
 * page whose HTML holds one (pg_scroller_on_page()).
 *
 * The visual editor's Scroller block writes its buttons
 * (data-pg-scroll="prev" / "next") and the row's data-pg-scroller marker,
 * no script. Asked once every shared component and system widget is drawn
 * in (get_page_content.php), like pg_theme_switcher_inject(), so the file
 * follows the row wherever it was placed. assets/js/pg_scroller.js is
 * deferred and needs no framework.
 *
 * @param string      $content page HTML
 * @param string|null $src     the script's address; null builds it from the
 *                             software directory and the file's time
 * @return string
 */
function pg_scroller_inject($content, $src = null)
{
    if (!pg_scroller_on_page($content)) return $content;
    if (strpos($content, '/assets/js/pg_scroller.js') !== false) return $content;

    if ($src === null) {
        $src = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_scroller.js?v='
             . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_scroller.js');
    }
    $file = '<script src="' . h($src) . '" defer></script>' . "\n";

    // The last </body>: an earlier one can belong to markup the page shows
    // as text or carries in an attribute.
    $body = strripos($content, '</body>');
    return ($body !== false) ? substr_replace($content, $file, $body, 0) : $content . $file;
}

/**
 * The markers of the visual editor's "Back to top" button (data-pg-to-top),
 * "Scroll progress" bar (data-pg-scroll-progress) and a menu's "After
 * scrolling" (data-pg-scrolled) and "Mark the section in view"
 * (data-pg-spy) rows: the attributes
 * themselves, not longer names that start with them. The editor's Preview
 * tests the markup with the same expression (_SD_PAGE_SCRIPTS in
 * assets/js/style_designer.js).
 *
 * @return string PCRE pattern
 */
function pg_page_scroll_pattern()
{
    return '/\sdata-pg-(?:to-top|scroll-progress|scrolled|spy)(?=[\s=>\/])/i';
}

/**
 * The script behind "Back to top", "Scroll progress" and a menu's scroll
 * rows, for a page whose HTML holds one of their markers (pg_page_scroll_pattern()); a page without one
 * gets nothing. Asked once every shared component and system widget is
 * drawn in (get_page_content.php), so the file follows the element wherever
 * it was placed. assets/js/pg_page_scroll.js is deferred and needs no
 * framework.
 *
 * @param string      $content page HTML
 * @param string|null $src     the script's address; null builds it from the
 *                             software directory and the file's time
 * @return string
 */
function pg_page_scroll_inject($content, $src = null)
{
    if (stripos($content, 'data-pg-') === false || !preg_match(pg_page_scroll_pattern(), $content)) return $content;
    if (strpos($content, '/assets/js/pg_page_scroll.js') !== false) return $content;

    if ($src === null) {
        $src = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_page_scroll.js?v='
             . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_page_scroll.js');
    }
    $file = '<script src="' . h($src) . '" defer></script>' . "\n";

    // The last </body>: an earlier one can belong to markup the page shows
    // as text or carries in an attribute.
    $body = strripos($content, '</body>');
    return ($body !== false) ? substr_replace($content, $file, $body, 0) : $content . $file;
}

/**
 * Emit Fancybox v6 (Fancyapps) assets exactly once per request.
 *
 * Fancybox v6 replaces the legacy pg_lightbox custom build for the new
 * carousel content type. Provides:
 *   • Click-to-fullscreen lightbox with keyboard nav, swipe, slideshow
 *   • Built-in panzoom plugin for zoom-on-hover (when enabled)
 *   • Toolbar with download / fullscreen / slideshow buttons
 *
 * Files are bundled LOCALLY under assets/lib/fancybox/ rather than
 * pulled from a CDN — keeps everything self-hosted (no third-party
 * latency, works offline / on intranets, no privacy concerns about
 * leaking visitor IPs to jsDelivr).
 *
 * Plus a small layout stylesheet (pg_carousel_layout.css) for the new
 * thumbs-position layouts (left/right vertical strip with proper flex).
 */
/**
 * Emit the system-widget layout CSS once per request.
 *
 * pg_carousel_layout.css carries:
 *   • Carousel layout primitives (used by content/carousel)
 *   • Unified price block (.pg-price-block strike-through styling)
 *   • Empty-element hiding rules (auto-hide discount tokens when blank)
 *   • Variant chooser visual states
 *   • The order view's timeline (.pg-ov-timeline)
 *   • A comment's stars side by side (.pg-comment-stars), the starter's
 *     pressed Like (.pg-comment-like.pg-comment-liked)
 *
 * Called from EVERY system widget render (catalog_listing, catalog_item_view,
 * shopping_cart, …) — not just carousel. The price block + discount
 * auto-hide rules need to be available wherever a product price renders,
 * so loading this CSS on the carousel only would skip catalog cards on
 * pages without a carousel.
 */
function _pg_widget_layout_css_once()
{
    $once = &_pg_once_state();
    if (!empty($once['widget_layout'])) return '';
    $once['widget_layout'] = true;
    $base = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/')
          . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : 'software')
          . '/assets/css/';
    $v = '10';  // bump on layout css changes
    return '<link rel="stylesheet" href="' . h($base) . 'pg_carousel_layout.css?v=' . $v . '">';
}

function _pg_fancybox_assets_once()
{
    // Loads Fancyapps Fancybox v6 (lightbox + zoom + slideshow + keyboard
    // nav + swipe). Files live under assets/lib/fancybox/ — bundled
    // locally so the page works without network access AND privacy/perf
    // is better than CDN hot-linking. Init code is embedded as a single
    // global handler so any element with `data-fancybox` becomes a
    // lightbox trigger automatically; the carousel render below stamps
    // those attributes onto every slide image.
    $once = &_pg_once_state();
    if (!empty($once['fancybox'])) return '';
    $once['fancybox'] = true;
    $base = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/')
          . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : 'software')
          . '/assets/';
    $fb_v = '6';   // bump on Fancybox update
    return _pg_widget_layout_css_once()
         . '<link rel="stylesheet" href="' . h($base) . 'lib/fancybox/fancybox.css?v=' . $fb_v . '">'
         . '<script src="' . h($base) . 'lib/fancybox/fancybox.umd.js?v=' . $fb_v . '" defer></script>'
         // One global init — calls Fancybox.bind() after the script
         // finishes loading. Idempotent (Fancybox.bind tracks selectors
         // and won't double-register). Catches any [data-fancybox] in
         // the document, so per-widget renders only need to stamp the
         // attribute. Re-bind hook for AJAX-injected content (variant
         // chooser swap) is exposed as window.pgFancyboxRebind().
         // The viewer names a picture after data-alt, else "Image #0": the
         // link's own name or its picture's alt is given first.
         . '<script>(function(){'
         . 'var opts={' . pg_fancybox_rtl_option(pg_tr_mail_language()) . 'Hash:false,l10n:' . json_encode(pg_fancybox_words(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . '};'
         . 'function names(){'
         .   'document.querySelectorAll("[data-fancybox]:not([data-alt])").forEach(function(a){'
         .     'var i=a.querySelector("img"),n=a.getAttribute("aria-label")||(i&&i.getAttribute("alt"))||a.getAttribute("title");'
         .     'if(n){a.setAttribute("data-alt",n);a.setAttribute("data-thumb-alt",n);}'
         .   '});'
         . '}'
         . 'function pgInit(){'
         .   'if(!window.Fancybox){setTimeout(pgInit,80);return;}'
         .   'try{names();window.Fancybox.bind("[data-fancybox]",opts);}catch(_){}'
         . '}'
         . 'window.pgFancyboxRebind=function(){'
         .   'try{if(window.Fancybox){window.Fancybox.unbind("[data-fancybox]");names();window.Fancybox.bind("[data-fancybox]",opts);}}catch(_){}'
         . '};'
         . 'if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",pgInit);}else{pgInit();}'
         . '})();</script>';
}

/**
 * The option by which the picture viewer goes from right to left on a page in
 * such a language: next stands on the left, and the arrow keys and the swipe
 * follow. '' for any other language.
 *
 * @param string $language the language the page is drawn in
 * @return string
 */
function pg_fancybox_rtl_option($language)
{
    return pg_tr_language_rtl($language) ? 'Carousel:{rtl:true},' : '';
}

/**
 * The words of the full screen picture viewer (Fancybox), whose own are
 * English: its buttons' tips, its dialog's name and its error line, by
 * Fancybox's keys.
 *
 * @return array
 */
function pg_fancybox_words()
{
    return array(
        'CLOSE'             => lang('Close'),
        'NEXT'              => lang('Next'),
        'PREV'              => lang('Previous'),
        'MODAL'             => lang('Image viewer'),
        'IMAGE_ERROR'       => lang('The image could not be loaded.'),
        'TOGGLE_FULL'       => lang('Change the zoom'),
        'ITERATE_ZOOM'      => lang('Change the zoom'),
        'TOGGLE_AUTOPLAY'   => lang('Slideshow on or off'),
        'TOGGLE_FULLSCREEN' => lang('Full screen on or off'),
        'TOGGLE_THUMBS'     => lang('Small pictures on or off'),
    );
}

/**
 * The name of one image of an image carousel, for its slide link, its
 * thumbnail link and its indicator: the links wrap pictures with an empty
 * alt, so without it a screen reader reads out the file's address. Without
 * the full screen viewer there is no link, and it is the picture's alt. The
 * variant chooser (pg_civ_variants.js) rebuilds the same links with the same
 * words.
 *
 * @param int $number 1-based
 * @param int $total
 * @return string plain text
 */
function pg_carousel_image_label($number, $total)
{
    return lang(array('string' => 'Image {var:1} of {var:2}', 'vars' => array((int)$number, (int)$total)));
}

/**
 * Render the thumbnail strip for a carousel.
 *
 * Fancybox v6 lightbox triggers require the image inside an <a data-fancybox>
 * wrapper. We use the anchor for click-to-fullscreen AND keep the
 * data-bs-slide-to attribute on the SAME element for active-thumbnail sync
 * (so clicking a thumb both opens the lightbox AND advances the carousel).
 *
 * @param array  $slides       List of image URLs (in render order).
 * @param string $crl_id       Carousel root element id (for Bootstrap target).
 * @param int    $thumb_size   Square thumbnail size in pixels.
 * @param bool   $lightbox     When true, thumbs are Fancybox lightbox triggers.
 * @param string $fb_gallery   Fancybox gallery name (must match main carousel).
 * @param string $pos          'top' | 'bottom' | 'left' | 'right' | 'none'
 * @return string              HTML for the thumbnail strip.
 */
function _pg_render_carousel_thumbs($slides, $crl_id, $thumb_size, $lightbox, $fb_gallery, $pos)
{
    if (!is_array($slides) || count($slides) <= 1 || $pos === 'none') return '';
    // Vertical orientation when thumbs are on the side; otherwise horizontal.
    // Width/height of the strip itself is shaped by pg_carousel_layout.css
    // based on the .pg-carousel-thumbs-{pos} parent class.
    $is_vertical = ($pos === 'left' || $pos === 'right');
    $align_cls   = $is_vertical ? 'flex-column' : 'flex-row flex-wrap';
    $out = '<div class="pg-carousel-thumbs d-flex gap-2 ' . $align_cls . '"'
         . ' data-pg-carousel-target="' . h($crl_id) . '">';
    foreach ($slides as $_si => $_slide) {
        $_thumb_style = 'width:' . $thumb_size . 'px;height:' . $thumb_size . 'px;object-fit:cover;cursor:pointer';
        $_active_cls  = ($_si === 0 ? ' active' : '');
        if ($lightbox) {
            // Thumbs use `data-fancybox-trigger` (NOT `data-fancybox`).
            // That way they open the EXISTING gallery (defined by the
            // main slide anchors) rather than registering as additional
            // gallery items. Without this distinction Fancybox would see
            // 10 anchors for a 5-slide gallery and show "1 / 10" with
            // duplicate entries. `data-fancybox-index="N"` tells
            // Fancybox which slide to open. `data-bs-slide-to` ALSO
            // lives on the anchor so the click syncs the inline
            // Bootstrap carousel position before the lightbox opens.
            $out .= '<a href="' . h($_slide) . '"'
                  . ' data-fancybox-trigger="' . h($fb_gallery) . '"'
                  . ' data-fancybox-index="' . (int)$_si . '"'
                  . ' data-bs-target="#' . h($crl_id) . '" data-bs-slide-to="' . (int)$_si . '"'
                  . ' class="pg-carousel-thumb-link"'
                  . ' aria-label="' . h(pg_carousel_image_label($_si + 1, count($slides))) . '">'
                  . '<img src="' . h($_slide) . '"'
                  . ' class="pg-carousel-thumb' . $_active_cls . '"'
                  . ' style="' . $_thumb_style . '"'
                  . ' alt="" loading="lazy">'
                  . '</a>';
        } else {
            // No lightbox: a button that shows the slide, for the keyboard
            // too, named by its picture.
            $out .= '<button type="button"'
                  . ' data-bs-target="#' . h($crl_id) . '" data-bs-slide-to="' . (int)$_si . '"'
                  . ' class="d-flex p-0 border-0 bg-transparent">'
                  . '<img src="' . h($_slide) . '"'
                  . ' class="pg-carousel-thumb' . $_active_cls . '"'
                  . ' style="' . $_thumb_style . '"'
                  . ' alt="' . h(pg_carousel_image_label($_si + 1, count($slides))) . '" loading="lazy">'
                  . '</button>';
        }
    }
    $out .= '</div>';
    return $out;
}

/**
 * Per-carousel-instance init script — wires:
 *   • Active thumbnail border sync on Bootstrap carousel slide events
 *   • Optional zoom-on-hover via background-image positioning (lightweight,
 *     no Fancybox panzoom needed for the basic effect)
 *
 * The script is emitted INLINE at the end of the carousel HTML so it
 * lives WITH the carousel (DOM lifecycle). When the designer removes the
 * carousel from the tree, this init code goes with it — no orphaned event
 * listeners, no leaked window references.
 */
function _pg_render_carousel_init_script($crl_id, $hover_zoom)
{
    $cid_js = json_encode($crl_id);
    $hz_js  = $hover_zoom ? 'true' : 'false';
    return '<script>(function(){'
        . 'var cid=' . $cid_js . ';'
        . 'var hz=' . $hz_js . ';'
        . 'function init(){'
        .   'var car=document.getElementById(cid);if(!car)return;'
        .   'var thumbs=document.querySelectorAll(\'[data-pg-carousel-target="\'+cid+\'"] .pg-carousel-thumb\');'
        // Active thumb sync — listen to Bootstrap's slide event.
        .   'car.addEventListener("slid.bs.carousel",function(ev){'
        .     'var idx=ev.to;'
        .     'thumbs.forEach(function(t,i){t.classList.toggle("active",i===idx);});'
        .   '});'
        // Manual thumb click → also sync (Bootstrap data-bs-slide-to fires
        // the slide event, so this is redundant — but keep for safety).
        .   'thumbs.forEach(function(t,i){'
        .     't.addEventListener("click",function(){'
        .       'thumbs.forEach(function(o){o.classList.remove("active");});'
        .       't.classList.add("active");'
        .     '});'
        .   '});'
        // Zoom-on-hover effect — uses background-image + background-position
        // tracking. Cheaper than Fancybox panzoom for the basic magnifier.
        .   'if(hz){'
        .     'var imgs=car.querySelectorAll(".pg-zoom-on-hover");'
        .     'imgs.forEach(function(el){'
        .       'var src=el.getAttribute("data-pg-zoom-src");if(!src)return;'
        // The actual zoom layer is an absolute-positioned div appended to the
        // carousel-item — keeps the original <img> intact for layout/SEO.
        .       'var item=el.closest(".carousel-item");if(!item)return;'
        .       'item.style.position=item.style.position||"relative";'
        .       'item.style.overflow="hidden";'
        .       'el.addEventListener("mousemove",function(e){'
        .         'var r=el.getBoundingClientRect();'
        .         'var x=((e.clientX-r.left)/r.width)*100;'
        .         'var y=((e.clientY-r.top)/r.height)*100;'
        .         'var z=item.querySelector(".pg-zoom-layer");'
        .         'if(!z){z=document.createElement("div");z.className="pg-zoom-layer";'
        .         'z.style.cssText="position:absolute;inset:0;background-repeat:no-repeat;background-size:200%;pointer-events:none;opacity:0;transition:opacity .2s";'
        .         'z.style.backgroundImage=\'url("\'+src+\'")\';item.appendChild(z);}'
        .         'z.style.backgroundPosition=x+"% "+y+"%";'
        .         'z.style.opacity="1";'
        .       '});'
        .       'el.addEventListener("mouseleave",function(){'
        .         'var z=item.querySelector(".pg-zoom-layer");if(z)z.style.opacity="0";'
        .       '});'
        .     '});'
        .   '}'
        . '}'
        . 'if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",init);}else{init();}'
        . '})();</script>';
}

/**
 * The layout of a sentence with values (a semantic element whose
 * props._sentence is on): its words, and where each value stands. {var:N}
 * marks the N-th child, the placeholder lang() strings and the translation
 * check (pg_tr_tokens_of()) already know, so a translator moves it where
 * the language needs it and a translation that drops it is refused. A child
 * is drawn once, at its first placeholder; a placeholder without a child
 * draws nothing; a child no placeholder names follows the words after a
 * space, so nothing the design holds is lost. The editor's twin is
 * _sdSentenceLayout().
 *
 * @param string $text  the sentence
 * @param int    $count how many children the element has
 * @return array of string (words) or int (the child's place, from 1)
 */
function pg_sentence_layout($text, $count)
{
    $parts = preg_split('/\{var:([1-9][0-9]?)\}/', (string)$text, -1, PREG_SPLIT_DELIM_CAPTURE);
    $out = array();
    $drawn = array();
    foreach ($parts as $i => $part) {
        if (!($i % 2)) {
            if ($part !== '') $out[] = $part;
            continue;
        }
        $n = (int)$part;
        if ($n <= $count && !isset($drawn[$n])) {
            $drawn[$n] = true;
            $out[] = $n;
        }
    }
    for ($n = 1; $n <= $count; $n++) {
        if (isset($drawn[$n])) continue;
        if ($out) $out[] = ' ';
        $out[] = $n;
    }
    return $out;
}

/**
 * The inside of a sentence with values, on one line: the words escaped,
 * each child drawn where pg_sentence_layout() places it.
 *
 * @param string $text     the sentence, in the page's language
 * @param array  $children the element's child nodes
 * @param int    $depth
 * @return string
 */
function pg_sentence_html($text, $children, $depth = 0)
{
    $children = array_values((array)$children);
    $out = '';
    foreach (pg_sentence_layout($text, count($children)) as $piece) {
        $out .= is_int($piece) ? rtrim(_render_tree_node($children[$piece - 1], 0, $depth), "\n") : h($piece);
    }
    return $out;
}

function _render_tree_node($node, $indent = 0, $depth = 0)
{
    if (!$node || !isset($node['type'])) return '';

    // Smart active state: fence the element so the page render can mark the
    // link to the current page inside it (pg_apply_smart_active). The markers
    // are resolved on every request, so page code saved once stays correct
    // on every page that shows this element.
    if (!empty($node['props']['smartActive'])) {
        $node['props']['smartActive'] = false;
        return '<!--pg-active:begin-->' . _render_tree_node($node, $indent, $depth) . '<!--pg-active:end-->';
    }

    // A widget flag naming a value of the list row it is drawn in is a
    // value condition on that value (pg_sw_list_flag_alias()).
    $flag_alias = pg_sw_finish_active() ? pg_sw_list_flag_alias(isset($node['props']) ? $node['props'] : null) : null;
    if ($flag_alias !== null && !in_array($node['type'], array('root', 'loop_area', 'recipient_loop_area'), true)) {
        unset($node['props']['_bindings']['eo_visible_if']);
        return pg_sw_finish_wrap(_render_tree_node($node, $indent, $depth), $flag_alias);
    }

    // Outside a widget, a part of the page's detail widget (props.partOf)
    // stands as a marker its widget draws on every request, from its record
    // (widgets_parts_anywhere.php). Its conditions go with it and the widget
    // decides them, unless every one reads a fact of the page: then the
    // marker stands between the page condition's markers below.
    if (!pg_sw_finish_active() && pg_sw_away_of($node) > 0
        && !pg_page_fact_spec(pg_sw_cond_present($node['props']) ? pg_sw_cond_specs($node['props']) : null)) {
        $marker = pg_sw_away_marker($node);
        return ($marker === '') ? '' : str_repeat('    ', $indent) . $marker . "\n";
    }

    // Value conditions (_bindings.show_if and show_if_2, show_if_3, with
    // their _bindParams) are wiring, never props. Inside a widget render the
    // node is drawn between the markers the finish pass keeps or cuts
    // (widgets_finish.php); one that cannot be evaluated draws nothing.
    // Outside a widget the node draws as it is, unless every condition reads
    // a fact of the visit (page_facts.php): then it stands between the page
    // markers the stored body keeps and every request decides. The compared texts are read in the page's language, as
    // the values they are compared with are; a node that holds a required
    // form control is always drawn.
    if (pg_sw_cond_present(isset($node['props']) ? $node['props'] : null)) {
        if (defined('FRONTEND_LANGUAGE')) {
            $node['props'] = pg_tr_condition_props($node['props'], $node['type']);
        }
        $cond = pg_sw_cond_specs($node['props']);
        if ($cond !== null && pg_sw_cond_holds_required($node)) $cond = null;
        // Outside a widget, rows on the visit's facts that cannot be
        // evaluated (a compared text left empty) cut the node, as inside one.
        $cut = ($cond === false) && !pg_sw_finish_active() && pg_page_fact_unreadable($node['props']);
        foreach (pg_sw_cond_names() as $cond_name) {
            unset($node['props']['_bindings'][$cond_name]);
            if (isset($node['props']['_bindParams']) && is_array($node['props']['_bindParams'])) {
                unset($node['props']['_bindParams'][$cond_name]);
            }
        }
        if ($cond !== null && pg_sw_finish_active()
            && !in_array($node['type'], array('root', 'loop_area', 'recipient_loop_area'), true)) {
            if ($cond === false) return '';
            return pg_sw_finish_wrap(_render_tree_node($node, $indent, $depth), $cond);
        }
        if ($cut && !in_array($node['type'], array('root', 'loop_area', 'recipient_loop_area'), true)) {
            return '';
        }
        if (!pg_sw_finish_active() && pg_page_fact_spec($cond)
            && !in_array($node['type'], array('root', 'loop_area', 'recipient_loop_area'), true)) {
            return pg_page_fact_wrap(_render_tree_node($node, $indent, $depth), $cond);
        }
    }

    $pad = str_repeat('    ', $indent);
    $html = '';
    $type = $node['type'];
    $props = isset($node['props']) ? $node['props'] : array();
    $children = isset($node['children']) ? $node['children'] : array();

    // A page drawn in another language reads its texts here, before the data
    // bindings below replace a bound prop with its token. Every tree - the page
    // body, a shared component, a system widget - passes through this one
    // door, so one hook covers them all (includes/fn/translate.php).
    if (defined('FRONTEND_LANGUAGE')) {
        $props = pg_tr_lang_attr_props(pg_tr_props($props, $type));
    }

    // A copyright line's year: the year of this drawing (page_facts.php).
    if ($type === 'content' && isset($props['text']) && is_string($props['text']) && strpos($props['text'], 'data-pg-year') !== false) {
        $props['text'] = pg_year_live($props['text']);
    }

    // Outside a widget, a binding to a value of the page's record prints
    // that value, filled in on every request (page_facts.php).
    if (!pg_sw_finish_active() && !empty($props['_bindings'])) {
        $props = pg_page_record_bind_props($props, $type === 'content'
            && in_array(isset($props['contentType']) ? $props['contentType'] : '', array('heading', 'link', 'paragraph', 'span', 'text'), true));
    }

    // The editor's audit render marks every element with the node it was
    // drawn from, so a finding on the rendered page badges that node on the
    // canvas (pg_designer_audit_render()). Never on a stored or served page.
    if (pg_designer_audit_render() && !empty($node['_id']) && $type !== 'root') {
        if (!isset($props['_attrs']) || !is_array($props['_attrs'])) $props['_attrs'] = array();
        $props['_attrs'][] = array('name' => 'data-pg-node', 'value' => (string)$node['_id']);
    }

    // Content of a classic page printed without the element that holds it in
    // the tree: a text run as its words, a content block as what is in it.
    if (_pg_node_is_bare($type, $props)) {
        return $type === 'content'
            ? $pad . (isset($props['text']) ? $props['text'] : '') . "\n"
            : _pg_render_children_runs($children, $indent, $depth);
    }

    // A stretched link covers the nearest positioned element around it; when
    // nothing above is positioned, the box the link reaches takes
    // position-relative (see _pg_stretch_claims()).
    $_stretch = &_pg_stretch_stack();
    $_positioned = ($_stretch && end($_stretch)) || _pg_node_is_positioned($type, $props);
    if (!$_positioned && _pg_stretch_claims(array('type' => $type, 'props' => $props, 'children' => $children))) {
        $props['cssClass'] = trim((isset($props['cssClass']) ? (string)$props['cssClass'] : '') . ' position-relative');
        $_positioned = true;
    }
    $_stretch[] = $_positioned;

    $_parents = &_pg_parent_stack();
    $_parents[] = array('type' => $type, 'class' => isset($props['cssClass']) ? (string)$props['cssClass'] : '');

    $_sz = _build_node_sizing_attrs($props);  // {style, class} — applied per-case below
    // The carriers of the values in this element's attributes are written
    // after it (widgets_attrs.php).
    $_attr_mark = pg_sw_attr_mark();

    switch ($type) {
        case 'root':
            // Tree-root sentinel — renders ONLY its children (no wrapper element).
            // shared_components.tree_json is wrapped in a root node by the JS designer
            // (createNode('root', {}, [...])) — without this case, calling
            // _render_tree_node($shared_tree) on a fresh shared component returned ''
            // and the frontend showed an empty div. Same applies to system widgets.
            foreach ($children as $child) { $html .= _render_tree_node($child, $indent, $depth); }
            break;

        case 'loop_area':
            // A list inside a record (props.source): its row template is kept
            // aside and a span stands here, which the widget's finish pass
            // draws from the rows its renderer published (widgets_lists.php).
            if (pg_sw_list_is_sourced($node)) {
                $html .= pg_sw_list_span($node, $indent, $depth);
                break;
            }
            // Inside a static (non-loop) render path, loop_area is invisible — it
            // simply lets its children flow through as if the loop_area didn't exist.
            // The actual loop semantics (per-row repetition + token replacement) live
            // in _render_system_widget_form_list which scans the tree for a loop_area
            // and treats it specially. This case is a fallback for any other code path
            // that walks the tree (e.g. preview, debug).
            foreach ($children as $child) { $html .= _render_tree_node($child, $indent, $depth); }
            break;

        case 'recipient_loop_area':
            // Express-order multi-recipient template wrapper. Transparent passthrough
            // when walked outside the EO bindings path; the EO renderer extracts the
            // children via _eo_split_recipient_loop_area() before getting here so this
            // case is mainly a safety fallback.
            foreach ($children as $child) { $html .= _render_tree_node($child, $indent, $depth); }
            break;

        case 'container':
            $class = (!empty($props['fluid'])) ? 'container-fluid' : 'container';
            if (!empty($props['cssClass'])) $class .= ' ' . $props['cssClass'];
            $html .= $pad . _pg_grid_open_tag($class, $props, $_sz) . "\n";
            $html .= _pg_render_children_runs($children, $indent + 1, $depth);
            $html .= $pad . '</div>' . "\n";
            break;

        case 'area':
            $area_id = !empty($props['areaName']) ? $props['areaName'] : 'section';
            $area_cls_combined = !empty($props['cssClass']) ? $props['cssClass'] : '';
            if ($_sz['class'] !== '') $area_cls_combined = trim($area_cls_combined . ' ' . $_sz['class']);
            $area_class = $area_cls_combined !== '' ? ' class="' . h($area_cls_combined) . '"' : '';
            $_styleParts = array();
            if ($_sz['style'] !== '') $_styleParts[] = $_sz['style'];
            $_us = _user_attr_value($props, 'style');
            if ($_us !== '') $_styleParts[] = $_us;
            $_szAttr = $_styleParts ? ' style="' . h(implode(';', $_styleParts)) . '"' : '';
            // Skip id — built-in already from areaName.
            $extra_attrs = _render_extra_attrs($props, array('id'));
            $html .= $pad . '<div id="' . h($area_id) . '"' . $area_class . $_szAttr . $extra_attrs . '>' . "\n";
            foreach ($children as $child) { $html .= _render_tree_node($child, $indent + 1, $depth); }
            $html .= $pad . '</div>' . "\n";
            break;

        case 'row':
            $rc = 'row';
            // Gutter 0 is a value (g-0), as in the editor.
            $_g = _pg_grid_class_value($props, 'gutter');
            $_j = _pg_grid_class_value($props, 'justify');
            $_a = _pg_grid_class_value($props, 'align');
            if ($_g !== '') $rc .= ' g-' . $_g;
            if ($_j !== '') $rc .= ' justify-content-' . $_j;
            if ($_a !== '') $rc .= ' align-items-' . $_a;
            if (!empty($props['cssClass'])) $rc .= ' ' . $props['cssClass'];
            $html .= $pad . _pg_grid_open_tag($rc, $props, $_sz) . "\n";
            $html .= _pg_render_children_runs($children, $indent + 1, $depth);
            $html .= $pad . '</div>' . "\n";
            break;

        case 'col':
            // _build_col_classes() already ends with props.cssClass.
            $html .= $pad . _pg_grid_open_tag(_build_col_classes($props), $props, $_sz) . "\n";
            $html .= _pg_render_children_runs($children, $indent + 1, $depth);
            $html .= $pad . '</div>' . "\n";
            break;

        case 'semantic':
            // Apply data bindings — semantic <a>/<img>/<button> inside a system widget can
            // have text, href, src bound to feed fields (^^baslik^^, ^^href^^, ^^gorsel^^).
            $props = _apply_bindings($props);
            // A mail block's look, written inline in front of its own style
            // (pg_mail_block_inline(); the canvas twin is _sdMailInline()).
            if (!empty($props['_mail'])) $props['inlineStyle'] = pg_mail_block_inline($props);
            $tag = !empty($props['tag']) ? $props['tag'] : 'div';
            if (!preg_match('/^[a-zA-Z][a-zA-Z0-9]*$/', $tag)) $tag = 'div';
            $tag_lc = strtolower($tag);
            $attrs = '';
            if (!empty($props['id'])) $attrs .= ' id="' . h($props['id']) . '"';
            // A search section (pg_search_sections()): see _render_extra_attrs().
            if (!empty($props['id']) && !empty($props['searchSection'])) $attrs .= ' data-pg-search-section';
            // cssClass and the sizing classes in one class attribute, each
            // once: the Display & Sizing panel writes its classes into
            // cssClass as well.
            $sem_cls_combined = _pg_unique_classes((isset($props['cssClass']) ? (string)$props['cssClass'] : '') . ' ' . $_sz['class']);
            if ($sem_cls_combined !== '')   $attrs .= ' class="' . h($sem_cls_combined) . '"';
            // Tag-specific attributes — emitted directly so bindings on href/src work.
            // Track which builtin attrs we emit so the _attrs loop below can skip
            // duplicates. Otherwise an _attrs entry named 'href' would render a
            // SECOND href="..." next to the bound one, and a stale literal value
            // (e.g. a paginated URL accidentally pasted into the Attrs panel)
            // could shadow ^^__detail_url^^ in browsers that take the first
            // attribute. We always force the binding/builtin to win.
            $builtin_attrs_emitted = array();
            if ($tag_lc === 'a') {
                if (!empty($props['href']))   { $attrs .= ' href="' . h($props['href']) . '"';   $builtin_attrs_emitted['href']   = true; }
                if (!empty($props['target'])) { $attrs .= ' target="' . h($props['target']) . '"'; $builtin_attrs_emitted['target'] = true; }
                if (!empty($props['rel']))    { $attrs .= ' rel="' . h($props['rel']) . '"';    $builtin_attrs_emitted['rel']    = true; }
            } elseif ($tag_lc === 'img') {
                if (!empty($props['src'])) { $attrs .= ' src="' . h($props['src']) . '"'; $builtin_attrs_emitted['src'] = true; }
                if (!empty($props['alt'])) { $attrs .= ' alt="' . h($props['alt']) . '"'; $builtin_attrs_emitted['alt'] = true; }
                // A picture bound to a record's field (a cart line's image)
                // gets the no-image fallback pair of the designer image: an
                // address filled in empty is answered with the placeholder
                // in the widget's output (pg_img_empty_src_fallback()), one
                // that fails to load by the handler. Its srcset comes after
                // the token is filled in, so the handler drops it first. An
                // onerror written in the Attributes panel stays the author's.
                if (!empty($props['src']) && strpos((string)$props['src'], '^^') !== false
                    && !in_array('onerror', _pg_attr_names($props), true)) {
                    $attrs .= ' data-pg-fallback="' . h(pg_img_no_image_url()) . '" onerror="' . h(pg_img_fallback_handler(true)) . '"';
                    $builtin_attrs_emitted['data-pg-fallback'] = true;
                    $builtin_attrs_emitted['onerror'] = true;
                }
            } else {
                // A player's address (a video's poster too) bound to a record
                // field. Only a binding prints it: an unbound player keeps its
                // Attributes panel src as before.
                foreach (pg_media_bound_attrs($tag_lc, $props) as $_m_name => $_m_value) {
                    $attrs .= ' ' . $_m_name . '="' . h($_m_value) . '"';
                    $builtin_attrs_emitted[$_m_name] = true;
                }
            }
            // The title and tooltip, then the Attributes panel's entries: not
            // the id (props.id is written above), the class, the style
            // (merged below) or one a bound or built-in value covers.
            $attrs .= _render_extra_attrs($props, array_merge(array('id'), array_keys($builtin_attrs_emitted)), true);
            // The style as on any other node: font, inline style, sizing,
            // then the Attributes panel's style, which wins on a repeat.
            $attrs .= _compose_inline_style($props, '', $_sz['style']);
            // A bare <img> (imported or written markup) keeps its markup: it
            // gets the srcset of its file's widths in the file's own format,
            // never a <picture> around it, whose CSS may not expect one. How
            // it loads: pg_img_loading_attrs().
            if ($tag_lc === 'img') {
                $_written = _pg_attr_names($props);
                $_img_src = !empty($props['src']) ? (string)$props['src'] : _user_attr_value($props, 'src');
                $_loading = pg_img_loading_attrs(isset($props['loading']) ? $props['loading'] : '', $_written);
                $attrs   .= pg_img_attr_string($_loading);
                $_sets    = ($_img_src !== '' && !in_array('srcset', $_written, true)) ? pg_img_responsive($_img_src) : null;
                if ($_sets && $_sets['srcset'] !== '') {
                    $_lazy  = (isset($_loading['loading']) ? $_loading['loading'] : strtolower(_user_attr_value($props, 'loading'))) === 'lazy';
                    $attrs .= ' srcset="' . h($_sets['srcset']) . '"';
                    if (!in_array('sizes', $_written, true)) $attrs .= ' sizes="' . h(pg_img_sizes(_user_attr_value($props, 'width'), $_sets['width'], $_lazy && pg_img_fills_width(isset($props['cssClass']) ? $props['cssClass'] : '') && pg_img_height_given('<img' . $attrs . '>'), pg_img_shrinks(pg_img_tag_attr('<img' . $attrs . '>', 'class')))) . '"';
                }
            }
            $void_tags = array('area','base','br','col','embed','hr','img','input','link','meta','param','source','track','wbr');
            // Whitespace is content in these: the pretty-printer's newline and
            // indent would become spaces in a textarea's value (an "empty"
            // required field that passes, a pre-filled one with a tail) and
            // indentation in a code sample. Written on one line, unpadded -
            // the editor's exporter does the same.
            $ws_tags = array('pre', 'textarea', 'code');
            if (in_array($tag_lc, $void_tags)) {
                $html .= $pad . '<' . $tag . $attrs . '>' . "\n";
            } elseif (in_array($tag_lc, $ws_tags)) {
                $ws_inner = '';
                foreach ($children as $child) { $ws_inner .= rtrim(_render_tree_node($child, 0, $depth), "\n"); }
                if (isset($props['text']) && $props['text'] !== '') $ws_inner .= h($props['text']);
                $html .= $pad . '<' . $tag . $attrs . '>' . $ws_inner . '</' . $tag . '>' . "\n";
            } elseif (_pg_node_is_tight($props, $children)) {
                $inner = '';
                foreach ($children as $child) { $inner .= _pg_cut_line_end(trim(_render_tree_node($child, 0, $depth), "\n")); }
                $line = '<' . $tag . $attrs . '>' . $inner . '</' . $tag . '>';
                $html .= ($props['_tight'] === 'all') ? $line : $pad . $line . "\n";
            } elseif (!empty($props['_sentence'])) {
                // A sentence with values: one translatable text whose
                // {var:N} places the N-th child inline, on one line.
                $html .= $pad . '<' . $tag . $attrs . '>' . pg_sentence_html(isset($props['text']) ? $props['text'] : '', $children, $depth) . '</' . $tag . '>' . "\n";
            } else {
                $inner_text = isset($props['text']) && $props['text'] !== '' ? h($props['text']) : '';
                $label_last = $inner_text !== '' && ($tag_lc === 'a' || $tag_lc === 'button')
                    && (!isset($props['textPosition']) || $props['textPosition'] !== 'start');
                if ($children && _pg_tree_node_is_phrasing($node)) {
                    // An inline element (<em><b>Sale</b>: with</em>, a link
                    // around an icon and its label): on one line, its
                    // children joined as _pg_render_children_runs() joins
                    // them; whitespace at its edges would be a space inside it.
                    $runs = _pg_render_children_runs($children, $indent + 1, $depth, true);
                    $inner = $runs;
                    if ($inner_text !== '' && $runs !== '') {
                        $sep = "\n" . $pad . '    ';
                        $inner = $label_last
                            ? $runs . (_pg_inline_joins($runs, $inner_text) ? '' : $sep) . $inner_text
                            : $inner_text . (_pg_inline_joins($inner_text, $runs) ? '' : $sep) . $runs;
                    } elseif ($inner_text !== '') {
                        $inner = $inner_text;
                    }
                    $html .= $pad . '<' . $tag . $attrs . '>' . $inner . '</' . $tag . '>' . "\n";
                } elseif (!$children) {
                    // Closed on the same line: an element whose bound value
                    // came out empty is then truly empty, and :empty matches it.
                    $html .= $pad . '<' . $tag . $attrs . '>' . $inner_text . '</' . $tag . '>' . "\n";
                } elseif ($label_last) {
                    // A link or button places its label beside what was
                    // dropped into it (an icon, a span): after the children
                    // by default ('end'), before them with textPosition
                    // 'start'. The canvas and the editor's exporter do the
                    // same; written first here, a span put in front of the
                    // label on the canvas came out behind it on the page.
                    $html .= $pad . '<' . $tag . $attrs . '>' . "\n";
                    $html .= _pg_render_children_runs($children, $indent + 1, $depth);
                    $html .= $pad . '    ' . $inner_text . "\n";
                    $html .= $pad . '</' . $tag . '>' . "\n";
                } else {
                    $html .= $pad . '<' . $tag . $attrs . '>' . $inner_text . (_pg_child_is_bare_text(reset($children)) ? '' : "\n");
                    $html .= _pg_render_children_runs($children, $indent + 1, $depth);
                    $html .= (_pg_child_is_bare_text(end($children)) ? '' : $pad) . '</' . $tag . '>' . "\n";
                }
            }
            break;

        case 'region':
            $html .= $pad . _render_region_tag($props) . "\n";
            break;

        case 'component':
        case 'content':
            // A link, button or badge can hold child nodes (an image or an
            // icon inside the label) — the editor allows it and its exporter
            // writes them out. Rendered here too, or a shared component or
            // a widget drops them on the live page while the canvas and the
            // preview show them.
            $kids = '';
            foreach ($children as $child) { $kids .= _render_tree_node($child, $indent + 1, $depth); }
            $html .= $type === 'component'
                ? _render_component_html($props, $pad, $kids)
                : _render_content_html($props, $pad, $kids);
            break;

        case 'shared_ref':
            // INVARIANT: never inline-expand shared content here. Emit a marker that
            // `get_page_content.php` (or any page-render pipeline) replaces with a fresh
            // render of `shared_components.tree_json` at request time. This is what guarantees
            // that a shared component edit propagates to every referencing style without
            // rebuilding their style_code caches.
            //
            // Marker format: `<!--pg-shared-ref:ID-->` (HTML comment — invisible in browsers,
            // regex-matchable on the server). See `_expand_shared_refs()` for the expander.
            // A widget placement's own content values (widgets_placement.php)
            // ride in a marker just before it; none without values.
            // A place's own values of the component's open fields, its
            // variant and its option choices (component_overrides.php) ride
            // in the next one; none without.
            $sc_id = isset($props['sharedId']) ? (int)$props['sharedId'] : 0;
            if ($sc_id > 0) {
                $placement = pg_sw_placement_marker(isset($props['placement']) ? $props['placement'] : null);
                $place     = pg_co_place_marker(
                    isset($props['_place']) ? $props['_place'] : null,
                    isset($props['_variant']) ? $props['_variant'] : '',
                    isset($props['_choices']) ? $props['_choices'] : null
                );
                $html .= $pad . $placement . $place . '<!--pg-shared-ref:' . $sc_id . '-->' . "\n";
            }
            break;
    }

    array_pop($_stretch);
    array_pop($_parents);
    return $html . pg_sw_attr_take($_attr_mark);
}

// One entry per element being drawn, outermost first: its node type and
// class. Read and written by _render_tree_node().
function &_pg_parent_stack()
{
    static $stack = array();
    return $stack;
}

// Whether an Image element stands in a <picture> with its modern formats: not
// an image of a classic page (_bare, set by the importer), whose theme may
// read or style the direct child <img>, nor one whose parent styles its
// direct children, unless it has a ratio box of its own.
function _pg_img_takes_picture($props, $in_ratio)
{
    return empty($props['_bare']) && ($in_ratio || !_pg_parent_styles_children());
}

// Whether the element being drawn is the direct child of one whose CSS styles
// its direct children: Bootstrap's .ratio (.ratio > *) and .row (.row > *).
// An image there cannot be wrapped in a <picture>, which would take that
// styling instead of the image.
function _pg_parent_styles_children()
{
    $stack = &_pg_parent_stack();
    $count = count($stack);
    if ($count < 2) return false;
    $parent = $stack[$count - 2];
    if ($parent['type'] === 'row') return true;
    return (bool)preg_match('/(?:^|\s)(?:ratio|row)(?:\s|$)/', $parent['class']);
}

// The lower-case names of the attributes a node's Attributes panel carries.
function _pg_attr_names($props)
{
    $names = array();
    if (empty($props['_attrs']) || !is_array($props['_attrs'])) return $names;
    foreach ($props['_attrs'] as $a) {
        if (is_array($a) && !empty($a['name'])) $names[] = strtolower((string)$a['name']);
    }
    return $names;
}

// A class attribute's value with each class once, in the order first
// written. A grid node's classes come from its props, its cssClass and its
// sizing toggles, and the Display & Sizing panel also writes the toggles'
// classes into cssClass (_syncSizingClassesToCssClass() in the editor).
function _pg_unique_classes($classes)
{
    $out = array();
    foreach (preg_split('/\s+/', trim((string)$classes)) as $c) {
        if ($c !== '' && !in_array($c, $out, true)) $out[] = $c;
    }
    return implode(' ', $out);
}

// The Display & Sizing props of a content node, as _build_node_sizing_attrs()
// gives them and the editor's _sdContentSizingNode() reads them. A spacer's
// height is the element's own prop, not sizing. The image case writes its
// style itself (_pg_node_sizing_decls() with its own width and height, on
// the <img> or on its ratio box) and takes only the classes from here.
function _pg_content_sizing($props, $ct)
{
    if ($ct === 'spacer') {
        unset($props['height']);
    }
    return _build_node_sizing_attrs($props);
}

// The opening tag of a grid node (container, row, col), as the editor's
// _sdGridOpenTag() writes it: the classes once each and escaped once, the
// style as on any other node (_compose_inline_style(), the sizing props in
// it), then the id, the title or tooltip and the panel's other attributes.
// Inline elements: their text runs on into the text beside them, so a
// newline and indentation written between two of them is a space the
// visitor sees. Twin of the editor's _sdPhrasingTags.
function _pg_phrasing_tags()
{
    static $t = array('a' => 1, 'abbr' => 1, 'b' => 1, 'bdi' => 1, 'bdo' => 1, 'cite' => 1, 'code' => 1,
                      'data' => 1, 'del' => 1, 'dfn' => 1, 'em' => 1, 'i' => 1, 'ins' => 1, 'kbd' => 1,
                      'mark' => 1, 'q' => 1, 's' => 1, 'samp' => 1, 'small' => 1, 'span' => 1,
                      'strong' => 1, 'sub' => 1, 'sup' => 1, 'time' => 1, 'u' => 1, 'var' => 1);
    return $t;
}

// True for a node written as inline text: an inline element (semantic, of
// a tag above) holding nothing but such nodes, or a span, text, icon or
// childless link content element. A link wrapping a card's blocks is not
// one, so its blocks keep their own lines. Twin of _sdIsPhrasing().
function _pg_tree_node_is_phrasing($node)
{
    if (!is_array($node) || !isset($node['type'])) return false;
    $props = isset($node['props']) && is_array($node['props']) ? $node['props'] : array();
    $kids = isset($node['children']) && is_array($node['children']) ? $node['children'] : array();
    if ($node['type'] === 'content') {
        $ct = isset($props['contentType']) ? (string)$props['contentType'] : '';
        if ($ct === 'link') return !$kids;
        return in_array($ct, array('span', 'text', 'icon'), true);
    }
    if ($node['type'] !== 'semantic') return false;
    $tags = _pg_phrasing_tags();
    if (!isset($tags[strtolower(isset($props['tag']) ? (string)$props['tag'] : '')])) return false;
    foreach ($kids as $kid) {
        if (!_pg_tree_node_is_phrasing($kid)) return false;
    }
    return true;
}

// Whether two inline neighbours, as written, go on one line with nothing
// between them: when the visible text of the second starts with a space or
// closing punctuation, or that of the first ends with a space or an opening
// bracket or quote ("(", "[", "{", “ ‘ « „). An import
// keeps the source's spaces in its text runs, so its
// "<strong>Order</strong>: Order Number" reads as written;
// elsewhere the line break stays, as the space a built tree draws between
// two spans ("Express" and "(60,00)") is that line break. Twin of
// _sdInlineJoins().
function _pg_inline_joins($left, $right)
{
    $l = preg_replace('/<[^>]*>/', '', rtrim((string)$left, "\n"));
    $r = preg_replace('/<[^>]*>/', '', (string)$right);
    return (bool)preg_match('/[\s(\[{\x{201c}\x{2018}\x{00ab}\x{201e}]$/u', $l) || (bool)preg_match('/^[\s.,:;!?)\]}%\x{2026}\x{00bb}\x{201d}\x{2019}]/u', $r);
}

/**
 * Whether the page prints a node without its element (_bare, set when a
 * classic page's content becomes nodes): a text run without a <span>, the
 * block holding a region's content without a <div>. The classic page has
 * neither, and a theme may style every <span>, or the last paragraph of a box.
 * Only while the element says nothing of its own: a class, an attribute, a
 * binding or any other setting given in the editor draws it again. The editor
 * keeps drawing the element, as that is what is selected and edited there.
 *
 * @param string $type
 * @param array  $props
 * @return bool
 */
function _pg_node_is_bare($type, $props)
{
    if (!is_array($props) || empty($props['_bare'])) return false;
    $text = $type === 'content' && isset($props['contentType']) && $props['contentType'] === 'span';
    if (!$text && !($type === 'semantic' && isset($props['tag']) && $props['tag'] === 'div')) return false;
    static $silent = array('_bare' => 1, '_editable' => 1, '_locked' => 1, '_notes' => 1, '_notes_by' => 1, '_notes_at' => 1, 'customName' => 1);
    foreach ($props as $name => $value) {
        if (isset($silent[$name]) || $name === ($text ? 'contentType' : 'tag') || ($text && $name === 'text')) continue;
        if ($value !== '' && $value !== null && $value !== false && $value !== array()) return false;
    }
    return true;
}

/**
 * Whether an element of a classic page is printed without line breaks between
 * its parts, as the classic page has none there (_tight): 'all' for the lists
 * and items of a classic menu, which write none around themselves either,
 * else the number of children it was read with. With another number of them
 * the element was changed in the editor and is written as any other.
 *
 * @param array $props
 * @param array $children
 * @return bool
 */
function _pg_node_is_tight($props, $children)
{
    if (empty($props['_tight']) || !$children || (isset($props['text']) && $props['text'] !== '')) return false;
    return $props['_tight'] === 'all' || (int)$props['_tight'] === count($children);
}

// Whether a node is a text run printed without an element: it carries the
// spaces the classic page has beside it, so nothing is written next to it.
// A value condition decides whether the run is drawn, not how: it is no
// setting of an element here, as _render_tree_node() takes it off first.
function _pg_child_is_bare_text($node)
{
    if (!is_array($node) || !isset($node['type'], $node['props']) || $node['type'] !== 'content' || empty($node['props']['_bare'])) return false;
    $props = $node['props'];
    foreach (pg_sw_cond_names() as $name) {
        foreach (array('_bindings', '_bindParams') as $key) {
            if (isset($props[$key]) && is_array($props[$key])) unset($props[$key][$name]);
        }
    }
    return _pg_node_is_bare('content', $props);
}

// $html without the newline its last node ends with. The markers of that
// node's condition, the carriers of its values and the end of a smart active
// fence stand after the newline and stay.
function _pg_cut_line_end($html)
{
    $at = strrpos($html, "\n");
    if ($at === false) return $html;
    $tail = substr($html, $at + 1);
    if ($tail !== '' && !preg_match('~^(?:<!--pg-cv:([^>]*)-->(?:pgan:)?\^\^[^<>]*\^\^<!--/pg-cv:\1-->|<!--/pg-(?:if|pf):[^>]*-->|<!--pg-active:end-->)+$~D', $tail)) return $html;
    return substr($html, 0, $at) . $tail;
}

// The children of an element, each on its own line, except that inline
// neighbours are written one after the other where _pg_inline_joins() says
// so, and that nothing is written beside a bare text run. $tight (the inside of an inline element): no indentation before the
// first child and no newline after the last. Twin of _sdEmitKidsRuns().
function _pg_render_children_runs($children, $indent, $depth, $tight = false)
{
    $pad = str_repeat('    ', $indent);
    $out = '';
    $prev = null;
    $flush = false;     // the child before is a bare text run
    foreach ((array)$children as $child) {
        $bare = _pg_child_is_bare_text($child);
        if (!_pg_tree_node_is_phrasing($child)) {
            $prev = null;
            $part = _render_tree_node($child, $flush ? 0 : $indent, $depth);
            if ($part === '') continue;
            $out .= $part;
            $flush = false;
            continue;
        }
        $part = _render_tree_node($child, 0, $depth);
        if ($part === '') continue;
        // Every child's markup ends with its newline: a join takes it back,
        // anything else indents the next line.
        if ($bare) {
            $part = _pg_cut_line_end($part);
            $out = _pg_cut_line_end($out);
        } elseif ($prev !== null && substr($out, -1) === "\n" && _pg_inline_joins($prev, $part)) {
            $out = substr($out, 0, -1);
        } elseif (!$flush && !($tight && $out === '')) {
            $out .= $pad;
        }
        $out .= $part;
        $prev = $part;
        $flush = $bare;
    }
    return $tight ? rtrim($out, "\n") : $out;
}

// The search section mark after the id is the page's alone.
function _pg_grid_open_tag($classes, $props, $sz)
{
    return '<div class="' . h(_pg_unique_classes($classes . ' ' . $sz['class'])) . '"'
        . _compose_inline_style($props, '', $sz['style'])
        . _render_extra_attrs($props, array(), true) . '>';
}

// A row or column option as a class suffix, '' when it is not set. The
// options are strings and '0' is one of them (Gutter 0, Offset 0, order 0),
// so it is tested as the editor's buildColClasses() and _sdEmitNode() test
// it: a non-empty string or a non-zero number is set, anything else is not.
function _pg_grid_class_value($props, $key)
{
    if (!is_array($props) || !isset($props[$key])) return '';
    $v = $props[$key];
    if (is_string($v)) return $v;
    if ((is_int($v) || is_float($v)) && $v != 0) return (string)$v;
    return '';
}

// Build Bootstrap column classes from column props. Twin of the editor's
// buildColClasses().
function _build_col_classes($props)
{
    $classes = array();
    $xs  = _pg_grid_class_value($props, 'xs');
    $sm  = _pg_grid_class_value($props, 'sm');
    $md  = _pg_grid_class_value($props, 'md');
    $lg  = _pg_grid_class_value($props, 'lg');
    $xl  = _pg_grid_class_value($props, 'xl');
    $xxl = _pg_grid_class_value($props, 'xxl');

    if ($xs !== '' && $xs !== 'none') {
        // 'col'  → equal-width sentinel (Bootstrap class is bare `col`)
        // 'auto' → content-fit width (`col-auto`)
        // anything else → numeric span (`col-N`)
        // Without the explicit 'col' branch, the else fell into
        // `col-` . $xs and produced the malformed class `col-col` on the
        // frontend (iframe was unaffected because buildColClasses in JS
        // handles 'col' correctly — keep PHP and JS in sync).
        if ($xs === 'auto')     $classes[] = 'col-auto';
        else if ($xs === 'col') $classes[] = 'col';
        else                    $classes[] = 'col-' . $xs;
    } else if ($sm === '' && $md === '' && $lg === '' && $xl === '' && $xxl === '') {
        $classes[] = 'col-12';
    }
    // 'col' (Equal) at a breakpoint is Bootstrap's bare `col-<bp>`; there
    // is no `col-md-col`.
    $bps = array('sm' => $sm, 'md' => $md, 'lg' => $lg, 'xl' => $xl, 'xxl' => $xxl);
    foreach ($bps as $bp => $val) {
        if ($val !== '' && $val !== 'none') {
            if ($val === 'auto')    $classes[] = 'col-' . $bp . '-auto';
            else if ($val === 'col') $classes[] = 'col-' . $bp;
            else                    $classes[] = 'col-' . $bp . '-' . $val;
        }
    }
    // Offset 0 and order 0 are values: offset-md-0 resets an offset set
    // for smaller screens.
    $off_xs = _pg_grid_class_value($props, 'offsetXs');
    $off_md = _pg_grid_class_value($props, 'offsetMd');
    $order  = _pg_grid_class_value($props, 'order');
    if ($off_xs !== '' && $off_xs !== 'none')  $classes[] = 'offset-' . $off_xs;
    if ($off_md !== '' && $off_md !== 'none')  $classes[] = 'offset-md-' . $off_md;
    if ($order !== '' && $order !== 'default') $classes[] = 'order-' . $order;
    if (!empty($props['cssClass'])) $classes[] = $props['cssClass'];
    return implode(' ', $classes);
}

// The attribute a dynamic region node hands to its code: get_page_content.php
// reads `<dregion "x">name</dregion>` up to the next double quote and the tag
// up to the first `>`, and the page is run as PHP before the tag is expanded,
// so quotes, angle brackets and line breaks are dropped; the rest stays as
// typed, as it would in a style's own tag. Twin: _sdDregionAttr() in
// style_designer.js.
function pg_dregion_attribute_clean($value)
{
    if (!is_string($value)) return '';
    $value = trim(preg_replace('/["<>\x00-\x1f\x7f]/', '', $value));
    return (mb_strlen($value, 'UTF-8') > 255) ? mb_substr($value, 0, 255, 'UTF-8') : $value;
}

// Render a region node as its custom tag (pregion, cregion, system, etc.)
function _render_region_tag($props)
{
    $type = isset($props['regionType']) ? $props['regionType'] : '';
    $name = isset($props['regionName']) ? h($props['regionName']) : '';

    switch ($type) {
        case 'page': return '<pregion></pregion>';
        case 'system': return $name ? '<system>' . $name . '</system>' : '<system></system>';
        case 'common': case 'designer': return '<cregion>' . $name . '</cregion>';
        case 'dynamic':
            $attr = pg_dregion_attribute_clean(isset($props['regionAttr']) ? $props['regionAttr'] : '');
            return '<dregion' . ($attr !== '' ? ' "' . $attr . '"' : '') . '>' . $name . '</dregion>';
        case 'menu': return '<menu>' . $name . '</menu><div style="clear: both"></div>';
        case 'menu_sequence': return '<menu_sequence>' . $name . '</menu_sequence>';
        case 'login': return '<login>' . $name . '</login>';
        case 'ad': return '<ad>' . $name . '</ad>';
        case 'cart': return '<cart></cart>';
        case 'tag_cloud': return '<tcloud>' . $name . '</tcloud>';
        case 'mobile_switch': return '<mobile_switch></mobile_switch>';
        case 'pdf': return '<pdf></pdf>';
        case 'comments_block': return '<!--pg-comments-block-->';
        default: return '';
    }
}

// Render a Bootstrap component node as HTML
// ── Extra-attribute helpers used by every content / component renderer ──
//
// Emit `id` + any user-defined extras stored on `props._attrs[]` as a
// ready-to-splice attribute string (with leading space, no trailing
// space). Designers add data-bs-*, aria-*, role, onclick, custom data-*
// and other one-off attributes via the bottom Attributes panel; without
// this helper those entries lived only in the iframe preview and never
// reached the rendered page (popover `data-bs-toggle` was the trigger).
//
// $skip_names: lowercase names already emitted as built-in attrs by the
//   caller (e.g. 'href' on a link, 'src'/'alt' on an image). Skipped to
//   avoid duplicate attribute emissions which the HTML5 parser collapses
//   to the FIRST occurrence — a stale `_attrs` entry could otherwise
//   shadow a fresher built-in/binding value.
//
// 'class' and 'style' are NEVER emitted here — they need to merge with
// case-specific class/style and so are handled in the caller via
// _user_attr_value(). 'id' is sourced from props.id and rendered only
// when the caller didn't already include it in $skip_names.
//
// $title: also write the node's title and tooltip (_pg_node_title_attrs())
//   and its interaction (pg_fx_attrs()) after the id. Content, semantic and grid nodes pass true; a component's
//   props.title is its heading text, not an attribute.
// $fx: write the interaction without the title (a component's element);
//   null follows $title.
function _render_extra_attrs($props, $skip_names = array(), $title = false, $fx = null)
{
    $skip_map = array();
    foreach ($skip_names as $n) $skip_map[strtolower((string)$n)] = true;
    $out = '';
    if (empty($skip_map['id']) && !empty($props['id'])) {
        $out .= ' id="' . h($props['id']) . '"';
        // A search section (pg_search_sections()) is marked, so the page
        // render knows to describe its parts in the structured data.
        if (!empty($props['searchSection'])) $out .= ' data-pg-search-section';
    }
    // Content, semantic and grid nodes also carry their interaction
    // (pg_fx_attrs()); its own names typed into the panel are left out.
    $fx = (($fx === null) ? $title : $fx) ? pg_fx_attrs($props) : '';
    if ($title) $out .= _pg_node_title_attrs($props);
    $out .= $fx;
    if (!empty($props['_attrs']) && is_array($props['_attrs'])) {
        foreach ($props['_attrs'] as $a) {
            if (!is_array($a) || empty($a['name'])) continue;
            $name  = (string)$a['name'];
            $lname = strtolower($name);
            if ($lname === 'class' || $lname === 'style' || $lname === 'id') continue;
            if (isset($skip_map[$lname])) continue;
            if ($fx !== '' && pg_fx_attr_name($lname)) continue;
            // The search section mark is the Search section switch's,
            // written once after the id (here or by the semantic case).
            if ($lname === 'data-pg-search-section' && !empty($props['id']) && !empty($props['searchSection'])) continue;
            $val = isset($a['value']) ? (string)$a['value'] : '';
            // A {{token}} in it is a value of the widget's record.
            $out .= ' ' . h($name) . '="' . pg_sw_attr_value_html($lname, $val) . '"';
        }
    }
    return $out;
}

// Look up a user-defined attribute value by name from props._attrs[].
// Used by callers that already emit their own `style="..."` or `class="..."`
// to merge the user-supplied value into the existing one. Returns the
// string value, or '' when the name is not present.
function _user_attr_value($props, $name)
{
    if (empty($props['_attrs']) || !is_array($props['_attrs'])) return '';
    $needle = strtolower((string)$name);
    foreach ($props['_attrs'] as $a) {
        if (!is_array($a) || empty($a['name'])) continue;
        if (strtolower((string)$a['name']) === $needle) {
            return isset($a['value']) ? (string)$a['value'] : '';
        }
    }
    return '';
}

// The title and the tooltip of a content, semantic or grid node, as the
// editor's _sdNodeTitleAttrs() writes them: title is the tooltip's text
// while the tooltip is on, the plain title prop otherwise, then the
// tooltip's data-bs-toggle and data-bs-placement. An element that is
// another toggle's (a data-bs-toggle in the Attributes panel: a modal, a
// popover, a collapse) gets no tooltip, whose toggle and title would take
// its place; title and placement yield to a panel entry of the same name,
// so no attribute is written twice.
function _pg_node_title_attrs($props)
{
    $written = _pg_attr_names($props);
    $tip = !empty($props['tooltipEnabled']) && isset($props['tooltipTitle'])
        && is_scalar($props['tooltipTitle']) && (string)$props['tooltipTitle'] !== ''
        && !in_array('data-bs-toggle', $written, true);
    $title = $tip ? (string)$props['tooltipTitle']
        : ((isset($props['title']) && is_scalar($props['title'])) ? (string)$props['title'] : '');
    $out = '';
    if ($title !== '' && !in_array('title', $written, true)) $out .= ' title="' . pg_sw_attr_value_html('title', $title) . '"';
    if ($tip) {
        $out .= ' data-bs-toggle="tooltip"';
        if (!in_array('data-bs-placement', $written, true)) {
            $out .= ' data-bs-placement="' . h(!empty($props['tooltipPlacement']) ? (string)$props['tooltipPlacement'] : 'top') . '"';
        }
    }
    return $out;
}

// Compose the full inline `style="..."` value for any leaf renderer.
// Combines (in this order, last wins on duplicate keys):
//   • props.fontFamily       — Font picker (Body / heading / etc.).
//   • props.inlineStyle      — Legacy direct-input field.
//   • $extra (caller-built)  — node-specific built-in styles (e.g. icon's
//                              font-size, image's object-position, hero's
//                              background, spacer's height).
//   • $sizing                — the Display & Sizing props
//                              (_build_node_sizing_attrs()'s style).
//   • _attrs.style           — user-typed style="..." in the Attrs panel.
// _compose_inline_css() returns the bare value; _compose_inline_style()
// ' style="..."' (leading space, ready to splice) or '' when nothing.
// The parts are not escaped by the caller: the attribute is escaped here,
// once. The editor's HTML writes the same through _sdNodeStyle() in
// assets/js/style_designer.js; the canvas applies the parts in this order.
function _compose_inline_style($props, $extra = '', $sizing = '')
{
    $css = _compose_inline_css($props, $extra, $sizing);
    return ($css === '') ? '' : ' style="' . h($css) . '"';
}

function _compose_inline_css($props, $extra = '', $sizing = '')
{
    $parts = array();
    if (!empty($props['fontFamily'])) {
        // Quote family names that contain spaces; the picker stores the bare
        // family ('IBM Plex Mono'), CSS needs it quoted plus a generic fallback.
        $fam = (string)$props['fontFamily'];
        $needs_quote = (strpos($fam, ' ') !== false) || preg_match('/^[0-9]/', $fam);
        $parts[] = "font-family:" . ($needs_quote ? "'" . str_replace("'", '', $fam) . "'" : $fam) . ",sans-serif";
    }
    if (!empty($props['inlineStyle'])) {
        $parts[] = rtrim((string)$props['inlineStyle'], '; ');
    }
    if ($extra !== '' && $extra !== null) {
        $parts[] = trim($extra, '; ');
    }
    if ($sizing !== '' && $sizing !== null) {
        $parts[] = trim($sizing, '; ');
    }
    $u = _user_attr_value($props, 'style');
    if ($u !== '') $parts[] = trim($u, '; ');
    return implode(';', $parts);
}

function _render_component_html($props, $pad, $kids = '')
{
    // Apply data bindings — components inside a system widget can have text/href bound
    $props = _apply_bindings($props);
    // The element that takes the component's id and attributes also takes
    // its interaction (pg_fx_attrs()); the language switcher is a
    // placeholder drawn later and has none.
    $ct = isset($props['componentType']) ? $props['componentType'] : '';
    $html = '';

    switch ($ct) {
        case 'navbar':
            $brand = h(isset($props['brand']) ? $props['brand'] : 'Brand');
            $theme = isset($props['theme']) ? $props['theme'] : 'dark';
            $bg = isset($props['bg']) ? $props['bg'] : 'dark';
            $expand = isset($props['expand']) ? $props['expand'] : 'lg';
            $fixed = !empty($props['fixed']) ? ' ' . h($props['fixed']) : '';
            $nav_uid = 'navbarNav' . substr(md5(uniqid()), 0, 5);
            $u_style = _user_attr_value($props, 'style');
            $extra_attrs = _render_extra_attrs($props, array(), false, true);
            $html .= $pad . '<nav class="navbar navbar-expand-' . h($expand) . ' navbar-' . h($theme) . ' bg-' . h($bg) . $fixed . '"'
                . ($u_style !== '' ? ' style="' . h($u_style) . '"' : '')
                . $extra_attrs . '>' . "\n";
            $html .= $pad . '    <div class="container-fluid">' . "\n";
            $html .= $pad . '        <a class="navbar-brand" href="#">' . $brand . '</a>' . "\n";
            $html .= $pad . '        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#' . $nav_uid . '" aria-controls="' . $nav_uid . '" aria-expanded="false"><span class="navbar-toggler-icon"></span></button>' . "\n";
            $html .= $pad . '        <div class="collapse navbar-collapse" id="' . $nav_uid . '"><ul class="navbar-nav ms-auto"><li class="nav-item"><a class="nav-link" href="#">Home</a></li><li class="nav-item"><a class="nav-link" href="#">About</a></li><li class="nav-item"><a class="nav-link" href="#">Contact</a></li></ul></div>' . "\n";
            $html .= $pad . '    </div>' . "\n";
            $html .= $pad . '</nav>' . "\n";
            break;

        case 'hero':
            $title = h(isset($props['title']) ? $props['title'] : 'Welcome');
            $subtitle = h(isset($props['subtitle']) ? $props['subtitle'] : '');
            $btnText = h(isset($props['btnText']) ? $props['btnText'] : '');
            $bgColor = h(isset($props['bgColor']) ? $props['bgColor'] : '#6366f1');
            $textColor = isset($props['textColor']) ? $props['textColor'] : 'white';
            $padding = isset($props['padding']) ? $props['padding'] : '5';
            // Built-in background style + any user-supplied style merge.
            $hero_style_parts = array('background:' . $bgColor);
            $u_style = _user_attr_value($props, 'style');
            if ($u_style !== '') $hero_style_parts[] = h($u_style);
            $extra_attrs = _render_extra_attrs($props, array(), false, true);
            $html .= $pad . '<div class="py-' . h($padding) . ' text-center text-' . h($textColor) . '" style="' . implode(';', $hero_style_parts) . '"' . $extra_attrs . '>' . "\n";
            $html .= $pad . '    <div class="container">' . "\n";
            $html .= $pad . '        <h1 class="display-4 fw-bold">' . $title . '</h1>' . "\n";
            if ($subtitle) $html .= $pad . '        <p class="lead mb-4">' . $subtitle . '</p>' . "\n";
            if ($btnText) $html .= $pad . '        <a href="#" class="btn btn-light btn-lg">' . $btnText . '</a>' . "\n";
            $html .= $pad . '    </div>' . "\n";
            $html .= $pad . '</div>' . "\n";
            break;

        case 'card':
            $u_style = _user_attr_value($props, 'style');
            $extra_attrs = _render_extra_attrs($props, array(), false, true);
            $html .= $pad . '<div class="card"'
                . ($u_style !== '' ? ' style="' . h($u_style) . '"' : '')
                . $extra_attrs . '>' . "\n";
            if (!empty($props['showHeader'])) $html .= $pad . '    <div class="card-header">' . h(isset($props['headerText']) ? $props['headerText'] : '') . '</div>' . "\n";
            if (!empty($props['showImage'])) $html .= $pad . '    <img src="" class="card-img-top" alt="">' . "\n";
            $html .= $pad . '    <div class="card-body">' . "\n";
            $html .= $pad . '        <h5 class="card-title">' . h(isset($props['title']) ? $props['title'] : '') . '</h5>' . "\n";
            $html .= $pad . '        <p class="card-text">' . h(isset($props['text']) ? $props['text'] : '') . '</p>' . "\n";
            $html .= $pad . '    </div>' . "\n";
            if (!empty($props['showFooter'])) $html .= $pad . '    <div class="card-footer text-muted">' . h(isset($props['footerText']) ? $props['footerText'] : '') . '</div>' . "\n";
            $html .= $pad . '</div>' . "\n";
            break;

        case 'carousel':
            $slides = isset($props['slides']) ? intval($props['slides']) : 3;
            $fade = !empty($props['fade']) ? ' carousel-fade' : '';
            $u_style = _user_attr_value($props, 'style');
            // Skip 'id' / 'data-bs-ride' so user attrs don't duplicate the
            // built-ins emitted just below.
            $extra_attrs = _render_extra_attrs($props, array('id', 'data-bs-ride'), false, true);
            $html .= $pad . '<div id="mainCarousel" class="carousel slide' . $fade . '" data-bs-ride="carousel"'
                . ($u_style !== '' ? ' style="' . h($u_style) . '"' : '')
                . $extra_attrs . '>' . "\n";
            if (!empty($props['indicators'])) {
                $html .= $pad . '    <div class="carousel-indicators">' . "\n";
                for ($i = 0; $i < $slides; $i++) $html .= $pad . '        <button type="button" data-bs-target="#mainCarousel" data-bs-slide-to="' . $i . '"' . ($i === 0 ? ' class="active"' : '') . '></button>' . "\n";
                $html .= $pad . '    </div>' . "\n";
            }
            $html .= $pad . '    <div class="carousel-inner">' . "\n";
            for ($i = 0; $i < $slides; $i++) $html .= $pad . '        <div class="carousel-item' . ($i === 0 ? ' active' : '') . '"><img src="" class="d-block w-100" alt="Slide ' . ($i+1) . '"></div>' . "\n";
            $html .= $pad . '    </div>' . "\n";
            if (!empty($props['controls'])) {
                $html .= $pad . '    <button class="carousel-control-prev" type="button" data-bs-target="#mainCarousel" data-bs-slide="prev"><span class="carousel-control-prev-icon"></span></button>' . "\n";
                $html .= $pad . '    <button class="carousel-control-next" type="button" data-bs-target="#mainCarousel" data-bs-slide="next"><span class="carousel-control-next-icon"></span></button>' . "\n";
            }
            $html .= $pad . '</div>' . "\n";
            break;

        case 'alert_box':
            $alertType = isset($props['type']) ? $props['type'] : 'info';
            $text = h(isset($props['text']) ? $props['text'] : '');
            $dismissible = !empty($props['dismissible']) ? ' alert-dismissible fade show' : '';
            $u_style = _user_attr_value($props, 'style');
            // Skip 'role' from user attrs so the built-in role="alert" wins.
            $extra_attrs = _render_extra_attrs($props, array('role'), false, true);
            $html .= $pad . '<div class="alert alert-' . h($alertType) . $dismissible . '" role="alert"'
                . ($u_style !== '' ? ' style="' . h($u_style) . '"' : '')
                . $extra_attrs . '>' . $text;
            if (!empty($props['dismissible'])) $html .= '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="' . h(lang('Close')) . '"></button>';
            $html .= '</div>' . "\n";
            break;

        case 'accordion':
            $items = isset($props['items']) ? intval($props['items']) : 3;
            $flush = !empty($props['flush']) ? ' accordion-flush' : '';
            $u_style = _user_attr_value($props, 'style');
            $extra_attrs = _render_extra_attrs($props, array('id'), false, true);
            $html .= $pad . '<div class="accordion' . $flush . '" id="accordionMain"'
                . ($u_style !== '' ? ' style="' . h($u_style) . '"' : '')
                . $extra_attrs . '>' . "\n";
            for ($i = 0; $i < $items; $i++) {
                $html .= $pad . '    <div class="accordion-item">' . "\n";
                $html .= $pad . '        <h2 class="accordion-header"><button class="accordion-button' . ($i > 0 ? ' collapsed' : '') . '" type="button" data-bs-toggle="collapse" data-bs-target="#collapse' . $i . '">' . h(lang(array('string' => 'Accordion Item #{var:1}', 'vars' => array($i+1)))) . '</button></h2>' . "\n";
                $html .= $pad . '        <div id="collapse' . $i . '" class="accordion-collapse collapse' . ($i === 0 ? ' show' : '') . '" data-bs-parent="#accordionMain"><div class="accordion-body">' . h(lang(array('string' => 'Content for item {var:1}.', 'vars' => array($i+1)))) . '</div></div>' . "\n";
                $html .= $pad . '    </div>' . "\n";
            }
            $html .= $pad . '</div>' . "\n";
            break;

        case 'tabs':
            $tabCount = isset($props['tabCount']) ? intval($props['tabCount']) : 3;
            $pill = !empty($props['pill']);
            $u_style = _user_attr_value($props, 'style');
            // Skip 'role' (built-in) — id flows through; user can override.
            $extra_attrs = _render_extra_attrs($props, array('role'), false, true);
            $html .= $pad . '<ul class="nav nav-' . ($pill ? 'pills' : 'tabs') . '" role="tablist"'
                . ($u_style !== '' ? ' style="' . h($u_style) . '"' : '')
                . $extra_attrs . '>' . "\n";
            for ($i = 0; $i < $tabCount; $i++) $html .= $pad . '    <li class="nav-item"><button class="nav-link' . ($i === 0 ? ' active' : '') . '" data-bs-toggle="tab" data-bs-target="#tab' . $i . '">' . h(lang(array('string' => 'Tab {var:1}', 'vars' => array($i+1)))) . '</button></li>' . "\n";
            $html .= $pad . '</ul>' . "\n";
            $html .= $pad . '<div class="tab-content p-3">' . "\n";
            for ($i = 0; $i < $tabCount; $i++) $html .= $pad . '    <div class="tab-pane fade' . ($i === 0 ? ' show active' : '') . '" id="tab' . $i . '">' . h(lang(array('string' => 'Content for Tab {var:1}', 'vars' => array($i+1)))) . '</div>' . "\n";
            $html .= $pad . '</div>' . "\n";
            break;

        case 'btn':
            $text      = h(isset($props['text'])    ? $props['text']    : 'Button');
            $href      = h(isset($props['href'])     ? $props['href']    : '#');
            $variant   = isset($props['variant'])    ? $props['variant'] : 'primary';
            $outline   = !empty($props['outline'])   ? 'outline-'       : '';
            $size      = !empty($props['size'])      ? ' btn-' . h($props['size']) : '';
            $block     = !empty($props['block'])     ? ' d-block w-100' : '';
            $active    = !empty($props['active'])    ? ' active'        : '';
            $disabled  = !empty($props['disabled'])  ? ' disabled'      : '';
            $target    = !empty($props['target'])    ? ' target="' . h($props['target']) . '"' : '';
            $rel       = !empty($props['rel'])       ? ' rel="'    . h($props['rel'])    . '"' : '';
            $btn_element = isset($props['btnElement']) ? $props['btnElement'] : 'a';
            $tag = ($btn_element === 'button' || $btn_element === 'input') ? $btn_element : 'a';

            // Class composition with deduplication.
            // The btn component has historically emitted `btn btn-{variant}`
            // unconditionally + appended `cssClass`. When the saved tree has
            // a designer-set `cssClass: 'btn btn-outline-secondary'`, the
            // result was `btn btn-primary btn btn-outline-secondary` — both
            // colour classes apply, producing the wrong visual (CSS source
            // order picks one, leaving the other's properties as fallback,
            // breaking the white-on-white text fail seen with merged classes).
            //
            // Fix: when cssClass contains any explicit btn-{variant} or
            // btn-outline-X class, the designer-supplied class wins — we
            // emit JUST `btn` from the auto-class side and let cssClass
            // provide the variant. Otherwise the legacy auto path runs.
            $cls_extra_str = !empty($props['cssClass']) ? trim((string)$props['cssClass']) : '';
            $cls_extra_arr = $cls_extra_str !== '' ? preg_split('/\s+/', $cls_extra_str) : array();
            $designer_has_btn_variant = false;
            foreach ($cls_extra_arr as $_c) {
                if (preg_match('/^btn-(?:primary|secondary|success|danger|warning|info|light|dark|link|outline-(?:primary|secondary|success|danger|warning|info|light|dark))$/', $_c)) {
                    $designer_has_btn_variant = true;
                    break;
                }
            }
            if ($designer_has_btn_variant) {
                // Dedupe leading 'btn' so we don't emit `class="btn btn btn-primary"`.
                $cls_extra_arr = array_values(array_filter($cls_extra_arr, function ($c) { return $c !== 'btn'; }));
                $cls = 'btn ' . h(implode(' ', $cls_extra_arr)) . $size . $block . $active . $disabled;
            } else {
                $cls_extra = $cls_extra_str !== '' ? ' ' . h($cls_extra_str) : '';
                $cls = 'btn btn-' . $outline . h($variant) . $size . $block . $active . $disabled . $cls_extra;
            }
            $style_attr = _compose_inline_style($props);
            // Skip-list per output element type. CRITICAL: only the <input>
            // variant uses the `value` prop as its own value attr — for
            // <button> elements `value` is part of the form payload (e.g.
            // name=submit_update_cart value=1) and MUST NOT be skipped.
            // Previously `value` was unconditionally in the skip list,
            // which silently stripped form-submit values from bindable cart
            // / coupon / cart_update buttons → POSTs arrived with empty
            // submit_update_cart= and the cart action handler's
            // !empty($_POST['submit_update_cart']) check failed.
            // Child icons sit before the label by default ('end'), after it
            // with textPosition 'start' — the editor's exporter does the same.
            $btn_inner = $text;
            if ($kids !== '') {
                $btn_inner = (isset($props['textPosition']) && $props['textPosition'] === 'start')
                    ? $text . "\n" . $kids . $pad
                    : "\n" . $kids . $pad . $text;
            }
            if ($tag === 'a') {
                // The window and the relationship are the Target and
                // Relationship options' props. When a prop is empty, an
                // _attrs entry of the same name (typed in the Attrs panel)
                // prints, as it does on the canvas; a prop that is set wins
                // and its _attrs entry is skipped, so each prints once.
                $btn_skip = array('type', 'href');
                if ($target !== '') $btn_skip[] = 'target';
                if ($rel !== '')    $btn_skip[] = 'rel';
                $btn_extra = _render_extra_attrs($props, $btn_skip, false, true);
                $html .= $pad . '<a href="' . $href . '"' . $target . $rel . ' class="' . $cls . '"' . $style_attr . $btn_extra . '>' . $btn_inner . '</a>' . "\n";
            } elseif ($tag === 'input') {
                // <input> uses the button label as its `value` attr — skip
                // any user-supplied 'value' in _attrs so the explicit one wins.
                $btn_extra = _render_extra_attrs($props, array('type', 'value', 'href', 'target', 'rel'), false, true);
                $btn_type  = isset($props['btnType']) ? h($props['btnType']) : 'button';
                $html .= $pad . '<input type="' . $btn_type . '" value="' . $text . '" class="' . $cls . '"' . $style_attr . $btn_extra . '>' . "\n";
            } else {
                // <button> — keep `value` in _attrs (required for form submit).
                $btn_extra = _render_extra_attrs($props, array('type', 'href', 'target', 'rel'), false, true);
                $btn_type  = isset($props['btnType']) ? h($props['btnType']) : 'button';
                $html .= $pad . '<button type="' . $btn_type . '" class="' . $cls . '"' . $style_attr . $btn_extra . '>' . $btn_inner . '</button>' . "\n";
            }
            break;

        case 'language_switcher':
            // The languages and the addresses are the request's, not the
            // saved page's: a placeholder the page's last pass draws the
            // switcher into (pg_language_switcher_expand()).
            pg_widget_load('language');
            $html .= $pad . pg_language_switcher_placeholder($props) . "\n";
            break;

        case 'markdown':
            // The text drawn by the Markdown reader (includes/fn/markdown.php):
            // no HTML the author wrote passes. One string after the indent, so
            // a code block keeps its lines.
            $html .= pg_markdown_component_html($props, $pad) . "\n";
            break;

        case 'badge':
            $badge_cls = 'badge bg-' . h(isset($props['bg']) && $props['bg'] !== '' ? $props['bg'] : 'primary')
                . (!empty($props['rounded']) ? ' rounded-pill' : '')
                . (!empty($props['cssClass']) ? ' ' . h($props['cssClass']) : '');
            $html .= $pad . '<span class="' . $badge_cls . '"' . _compose_inline_style($props) . _render_extra_attrs($props, array(), false, true) . '>'
                . h(isset($props['text']) ? $props['text'] : '')
                . ($kids !== '' ? "\n" . $kids . $pad : '') . '</span>' . "\n";
            break;
    }

    return $html;
}

// Apply data bindings to a props array. If $props['_bindings'] = ['text' => 'baslik', ...]
// is set, returns a copy of $props with bound props overridden by ^^fieldName^^ tokens.
// Used by _render_content_html / _render_component_html / _render_tree_node so nodes
// inside a system widget render with feed placeholders instead of literal sample text.
//
// Side-effect: stamps `data-pg-bind="<prop>:<field>;…"` onto the rendered
// element (via _attrs). The catalog_item_view variant chooser JS reads this
// attribute when the visitor picks a different variant from a select-type
// group, finds every bound element, and live-updates the bound prop with
// the new product's value (no full page reload). Rendering still substitutes
// the ^^token^^ on the SSR pass so the page works without JS.
//
// An href bound to '__page_link' (a link to another page with a record's
// values) is a sentinel the form list and form detail renderers expand per
// link before drawing (pg_sw_page_link_bindings()). One still standing here
// inside a widget was drawn by a path that does not expand it (another widget
// kind), so it prints '#' like the canvas and is no token: an unanswered
// token would be swept to href="", which opens the current address. An href
// bound to '__ref' (a field of a record the record points at,
// pg_coll_ref_bindings()) is the same kind of sentinel. Outside a widget (a
// page tree, a shared component, one placed in a widget's layout) a
// '__page_link' keeps the typed href as its fallback and names its page in
// data-pg-page-link, which the drawn page swaps for the page's current
// address (pg_page_link_expand()): the saved body outlives a rename.
function _apply_bindings($props, $rich_text = false)
{
    if (empty($props['_bindings']) || !is_array($props['_bindings'])) return $props;
    // Only these binding props produce render output that the variant
    // chooser JS can swap. Everything else (action, section) is a
    // backend WIRING marker — it doesn't put a value into the DOM, so
    // including it in data-pg-bind would just confuse the JS updater.
    static $renderable_props = array('text' => 1, 'html' => 1, 'src' => 1, 'alt' => 1, 'href' => 1, 'value' => 1, 'poster' => 1);
    $formats = (isset($props['_bindFormats']) && is_array($props['_bindFormats'])) ? $props['_bindFormats'] : array();
    $bind_pairs = array();
    $page_link  = null;
    foreach ($props['_bindings'] as $prop_name => $field_name) {
        if (!$field_name) continue;
        // Sanitize: field tokens are [a-z0-9_-]. The hyphen is kept: a form
        // field may be named "publish-date", and without it the token named
        // no field and printed nothing.
        $safe = preg_replace('/[^a-z0-9_\-]/i', '', (string)$field_name);
        if ($safe === '') continue;
        if ($prop_name === 'href' && $safe === '__page_link' && !_pg_page_link_in_widget()) {
            $page_link = pg_page_link_bound_id($props);
            continue;
        }
        if ($prop_name === 'href' && ($safe === '__page_link' || $safe === '__ref')) {
            $props['href'] = '#';
            continue;
        }

        // A date field may carry the format the classic screens read:
        // ^^submitted_date_and_time^^%%d.m.Y%%. Only the characters date()
        // understands survive, so the suffix cannot break out of the token.
        // A link's address takes no format: a format on an href binding is
        // ignored, so the address is printed as the field holds it.
        $suffix = '';
        if ($prop_name !== 'href' && isset($formats[$prop_name]) && $formats[$prop_name] !== '') {
            $format = preg_replace('/[^A-Za-z0-9 \/.:,\\-]/', '', (string)$formats[$prop_name]);
            // Only a text is written with the marks of a language: an
            // attribute keeps the number a script can read.
            if ($prop_name !== 'text') {
                $format = implode(' ', array_diff(explode(' ', $format), array('figure')));
            }
            if ($format !== '') $suffix = '%%' . $format . '%%';
        }

        $token = '^^' . $safe . '^^' . $suffix;
        // Rich text (a heading, a paragraph, a link label) may wrap its words
        // in markup - a link, a <strong>. The value takes the place of the
        // words, not of the markup around them.
        $props[$prop_name] = ($rich_text && $prop_name === 'text' && isset($props['text']))
            ? pg_binding_text_slot($props['text'], $token)
            : $token;
        // Skip non-renderable bindings (action, section) — these are wiring
        // markers handled by per-widget binding pre-processes, not values
        // the variant chooser JS should swap into the DOM.
        if (!isset($renderable_props[$prop_name])) continue;
        // Strip leading underscores from the field name for the JS hook
        // (the API response uses bare keys like 'name', 'price_formatted',
        // 'image_url' — not '__name', '__price_formatted', '__image_url').
        $field_clean = preg_replace('/^__+/', '', $safe);
        $bind_pairs[] = $prop_name . ':' . $field_clean;
    }
    if (!empty($bind_pairs)) {
        if (!isset($props['_attrs']) || !is_array($props['_attrs'])) $props['_attrs'] = array();
        // Drop any previous data-pg-bind so re-renders don't accumulate.
        $props['_attrs'] = array_values(array_filter($props['_attrs'], function ($a) {
            return !(is_array($a) && isset($a['name']) && $a['name'] === 'data-pg-bind');
        }));
        $props['_attrs'][] = array('name' => 'data-pg-bind', 'value' => implode(';', $bind_pairs));
    }
    if ($page_link !== null) {
        $attrs = (isset($props['_attrs']) && is_array($props['_attrs'])) ? $props['_attrs'] : array();
        $attrs = array_values(array_filter($attrs, function ($a) {
            return !(is_array($a) && isset($a['name']) && $a['name'] === 'data-pg-page-link');
        }));
        if ($page_link > 0) $attrs[] = array('name' => 'data-pg-page-link', 'value' => (string)$page_link);
        $props['_attrs'] = $attrs;
    }
    return $props;
}

// The address attributes a media element takes from its bindings, after
// _apply_bindings() turned them into tokens: src on audio, video and source,
// poster on video, each only when bound. A literal src stays an Attributes
// panel entry, so trees without the binding render as before.
function pg_media_bound_attrs($tag, $props)
{
    static $by_tag = array('audio' => array('src'), 'video' => array('src', 'poster'), 'source' => array('src'));
    $tag = strtolower((string)$tag);
    if (!isset($by_tag[$tag]) || empty($props['_bindings']) || !is_array($props['_bindings'])) return array();
    $out = array();
    foreach ($by_tag[$tag] as $name) {
        if (empty($props['_bindings'][$name]) || !isset($props[$name]) || (string)$props[$name] === '') continue;
        $out[$name] = (string)$props[$name];
    }
    return $out;
}

// Whether a system widget is being drawn: a '__page_link' still standing
// inside one prints '#' (its renderer did not expand it).
function _pg_page_link_in_widget()
{
    return function_exists('pg_sw_finish_active') && pg_sw_finish_active();
}

// The page a link outside a widget is kept by (_bindParams.href.page_id), 0
// when it names none or a tab not yet saved. The typed href stays the
// link's fallback.
function pg_page_link_bound_id($props)
{
    $spec = (isset($props['_bindParams']['href']) && is_array($props['_bindParams']['href'])) ? $props['_bindParams']['href'] : array();
    $page_id = isset($spec['page_id']) ? $spec['page_id'] : 0;
    if (is_int($page_id)) return max(0, $page_id);
    return (is_string($page_id) && ctype_digit($page_id)) ? (int)$page_id : 0;
}

// The pages the links of drawn HTML are kept by (data-pg-page-link on an
// <a> tag), each once, in the order met.
function pg_page_link_ids($html)
{
    $html = (string)$html;
    if (stripos($html, 'data-pg-page-link=') === false) return array();
    if (!preg_match_all('/<a\b[^>]*\sdata-pg-page-link="(\d+)"/i', $html, $m)) return array();
    $ids = array();
    foreach ($m[1] as $id) {
        $id = (int)$id;
        if ($id > 0 && !in_array($id, $ids, true)) $ids[] = $id;
    }
    return $ids;
}

// Drawn HTML with each link kept by page id pointing at the page's current
// address ($bases: page id => address, '' for a page missing or in the
// bin), so a rename reaches the link without the saved body or tree being
// written again. A page with no address keeps the typed href. The marker
// attribute goes either way; it is dropped from any other tag too. Attribute
// values in the body are escaped, so a tag ends at the first '>'.
function pg_page_link_expand_html($html, $bases)
{
    $html = (string)$html;
    if (stripos($html, 'data-pg-page-link=') === false) return $html;
    $bases = is_array($bases) ? $bases : array();
    return preg_replace_callback('/<([a-z][a-z0-9-]*)\b[^>]*\sdata-pg-page-link="(\d+)"[^>]*>/i', function ($m) use ($bases) {
        $tag = preg_replace('/\sdata-pg-page-link="\d+"/i', '', $m[0]);
        $id  = (int)$m[2];
        if (strtolower($m[1]) !== 'a' || !isset($bases[$id]) || (string)$bases[$id] === '') return $tag;
        $href = h((string)$bases[$id]);
        $done = 0;
        $tag  = preg_replace_callback('/(\shref=)"[^"]*"/i', function ($h) use ($href) {
            return $h[1] . '"' . $href . '"';
        }, $tag, 1, $done);
        if (!$done) $tag = substr($tag, 0, 2) . ' href="' . $href . '"' . substr($tag, 2);
        return $tag;
    }, $html);
}

// The page's links kept by page id pointed at the pages' current addresses
// (pg_page_link_expand_html()), the pages read in one query
// (pg_sw_page_link_resolve()).
function pg_page_link_expand($html)
{
    $ids = pg_page_link_ids($html);
    if (!$ids) return pg_page_link_expand_html($html, array());
    $links = array();
    foreach ($ids as $id) $links[$id] = array('page_id' => $id, 'params' => array(), 'base' => '');
    $bases = array();
    if (function_exists('pg_sw_page_link_resolve')) {
        pg_sw_page_link_resolve($links);
        foreach ($links as $id => $link) $bases[$id] = $link['base'];
    }
    return pg_page_link_expand_html($html, $bases);
}

/**
 * The text a bound rich-text element prints: $token in place of the one run
 * of words its markup wraps, so <a href="/post">Title</a> bound to a field
 * prints <a href="/post">^^field^^</a> and keeps its link. Text without
 * markup, markup around no words, and markup around several runs (which of
 * them is the value?) give the token alone - the whole text, as before. The
 * run keeps the spaces around it. The editor's canvas mirrors this in
 * _sdBindTextSlot().
 */
function pg_binding_text_slot($text, $token)
{
    $text = (string)$text;
    if (!preg_match('/<[a-z\/!]/i', $text)) return $token;

    // Even indexes hold text, odd ones the tags between them.
    $parts = preg_split('/(<[^>]*>)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
    $slot  = -1;
    foreach ($parts as $i => $part) {
        if ($i % 2 === 1 || $part === '') continue;
        // A run of spaces or &nbsp; is layout, not a value.
        $words = str_replace("\xC2\xA0", ' ', html_entity_decode($part, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if (trim($words) === '') continue;
        if ($slot !== -1) return $token;
        $slot = $i;
    }
    if ($slot === -1) return $token;

    preg_match('/^(\s*).*?(\s*)$/s', $parts[$slot], $m);
    $parts[$slot] = $m[1] . $token . $m[2];
    return implode('', $parts);
}

/**
 * The markup of an inline SVG drawing, safe to put in a page: the first
 * <svg> element of $raw (to its last closing tag), without <script>,
 * <foreignObject>, frames, event handler attributes and script URLs; a data:
 * URL is kept only for an image. The editor's twin is _sdSvgElement() in
 * style_designer.js. '' when $raw holds no <svg>.
 *
 * The node is not locked for content-level operators, so the tags are read
 * the way a browser reads them (_pg_svg_clean_tags()), not with a pattern:
 * a handler after a slash (<svg/onload=…>) or straight after a quoted value
 * is an attribute to the browser too.
 */
function pg_designer_svg_markup($raw)
{
    $raw = str_replace("\0", '', (string)$raw);
    $start = stripos($raw, '<svg');
    $end   = strripos($raw, '</svg');
    if ($start === false || $end === false || $end < $start) return '';
    $close = strpos($raw, '>', $end);
    if ($close === false) return '';
    return _pg_svg_clean_tags(substr($raw, $start, $close - $start + 1));
}

/**
 * Rewrites every tag of a drawing from its attributes as an HTML tokenizer
 * reads them: each value decoded, checked, and written again double-quoted
 * and escaped, so no value can hold markup. Script-like elements go with
 * their content; comments and processing instructions go; a CDATA section
 * becomes escaped text (inside <title> or <desc> the browser parses HTML,
 * where CDATA is no section). A tag never closed is dropped with the rest.
 * Anything the browser might read as a tag is read as one here, so dropping
 * is the only way the two can differ.
 *
 * <base>, <meta> and <link> go wherever they stand: inside <title>/<desc>
 * they are HTML, and a <base href> moves every relative script address of
 * the page to another host. Outside <title>/<desc> an HTML start tag that
 * leaves foreign content (<p>, <div>, <font color>, </p>…) ends the drawing
 * in the browser, so it ends here too, each open <svg> closed.
 */
function _pg_svg_clean_tags($svg)
{
    $drop = array('script' => 1, 'foreignobject' => 1, 'iframe' => 1, 'object' => 1, 'embed' => 1);
    $void = array('base' => 1, 'meta' => 1, 'link' => 1);
    $breaks = array_flip(array('b', 'big', 'blockquote', 'body', 'br', 'center', 'code', 'dd', 'div', 'dl', 'dt', 'em',
        'embed', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'head', 'hr', 'i', 'img', 'li', 'listing', 'menu', 'meta', 'nobr',
        'ol', 'p', 'pre', 'ruby', 's', 'small', 'span', 'strong', 'strike', 'sub', 'sup', 'table', 'tt', 'u', 'ul', 'var'));
    $len  = strlen($svg);
    $out  = '';
    $skip = '';     // the dropped element whose content is being skipped
    $depth = 0;
    $open = 0;      // <svg> elements open in the output
    $html = 0;      // <title>/<desc> open: HTML is parsed inside them
    $i = 0;
    while ($i < $len) {
        $lt = strpos($svg, '<', $i);
        if ($lt === false) {
            if ($skip === '') $out .= substr($svg, $i);
            break;
        }
        if ($skip === '') $out .= substr($svg, $i, $lt - $i);
        $i = $lt;

        if (substr($svg, $i, 4) === '<!--') {
            // Closed by -->, --!>, or at once by <!--> and <!--->.
            if (substr($svg, $i + 4, 1) === '>') { $i += 5; continue; }
            if (substr($svg, $i + 4, 2) === '->') { $i += 6; continue; }
            $a = strpos($svg, '-->', $i + 4);
            $b = strpos($svg, '--!>', $i + 4);
            if ($a === false && $b === false) break;
            $i = ($b === false || ($a !== false && $a < $b)) ? $a + 3 : $b + 4;
            continue;
        }
        if (substr($svg, $i, 9) === '<![CDATA[') {
            $c = strpos($svg, ']]>', $i + 9);
            $text = ($c === false) ? substr($svg, $i + 9) : substr($svg, $i + 9, $c - $i - 9);
            if ($skip === '') $out .= htmlspecialchars($text, ENT_NOQUOTES, 'UTF-8');
            if ($c === false) break;
            $i = $c + 3;
            continue;
        }
        $next = substr($svg, $i + 1, 1);
        if ($next === '!' || $next === '?' || ($next === '/' && !ctype_alpha(substr($svg, $i + 2, 1)))) {
            // A bogus comment, to the first '>'.
            $gt = strpos($svg, '>', $i + 1);
            if ($gt === false) break;
            $i = $gt + 1;
            continue;
        }
        $closing = ($next === '/');
        $p = $i + ($closing ? 2 : 1);
        if (!ctype_alpha(substr($svg, $p, 1))) {
            if ($skip === '') $out .= '&lt;';
            $i++;
            continue;
        }

        $tag = _pg_svg_read_tag($svg, $p);
        if ($tag === null) break;   // never closed: the browser drops it
        $i = $tag['end'];
        $lname = strtolower($tag['name']);

        if (($skip === '') && ($html === 0) && ($closing ? ($lname === 'p' || $lname === 'br') : _pg_svg_breaks_out($tag, $lname, $breaks))) {
            return $out . str_repeat('</svg>', $open);
        }

        if ($skip !== '') {
            if ($lname === $skip) {
                if ($closing) {
                    if (--$depth === 0) $skip = '';
                } elseif (!$tag['self']) {
                    $depth++;
                }
            }
            continue;
        }
        if (isset($drop[$lname])) {
            if (!$closing && !$tag['self']) {
                $skip  = $lname;
                $depth = 1;
            }
            continue;
        }
        if (isset($void[$lname]) || !preg_match('/^[a-z][a-z0-9:_.-]*$/i', $tag['name'])) continue;
        if ($lname === 'svg' && !$tag['self']) {
            $open += $closing ? ($open > 0 ? -1 : 0) : 1;
        } elseif (($lname === 'title' || $lname === 'desc') && !$tag['self']) {
            $html += $closing ? ($html > 0 ? -1 : 0) : 1;
        }
        if ($closing) {
            $out .= '</' . $tag['name'] . '>';
            continue;
        }

        $attrs = '';
        foreach ($tag['attrs'] as $a) {
            $name = $a[0];
            if (!preg_match('/^[a-z_:][a-z0-9_:.-]*$/i', $name)) continue;
            $lattr = strtolower($name);
            if (strncmp($lattr, 'on', 2) === 0) continue;
            if ($a[1] === null) {
                $attrs .= ' ' . $name;
                continue;
            }
            $value = html_entity_decode($a[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $check = strtolower(preg_replace('~[\s\x00-\x1f]+~', '', $value));
            if (strpos($check, 'javascript:') !== false || strpos($check, 'vbscript:') !== false) continue;
            if (($lattr === 'href' || $lattr === 'xlink:href') && strpos($check, 'data:') === 0 && strpos($check, 'data:image/') !== 0) continue;
            $attrs .= ' ' . $name . '="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '"';
        }
        $out .= '<' . $tag['name'] . $attrs . ($tag['self'] ? '/>' : '>');
    }
    return $out;
}

/**
 * Whether a start tag of _pg_svg_clean_tags() takes the browser out of
 * foreign content: one of the HTML names in $breaks, or a <font> with a
 * color, face or size attribute.
 */
function _pg_svg_breaks_out($tag, $lname, $breaks)
{
    if (isset($breaks[$lname])) return true;
    if ($lname !== 'font') return false;
    foreach ($tag['attrs'] as $a) {
        if (in_array(strtolower($a[0]), array('color', 'face', 'size'), true)) return true;
    }
    return false;
}

/**
 * One tag of _pg_svg_clean_tags(), from its name at $p, read as the HTML
 * tokenizer does: attributes split at blanks and slashes, a value quoted or
 * running to a blank or '>'. Returns name, attrs (list of array(name,
 * raw value or null)), self (ends with '/>') and end (offset after '>'), or
 * null when the tag never closes.
 */
function _pg_svg_read_tag($s, $p)
{
    $len = strlen($s);
    $blank = " \t\n\r\f";
    $n = strcspn($s, $blank . '/>', $p);
    $tag = array('name' => substr($s, $p, $n), 'attrs' => array(), 'self' => false, 'end' => 0);
    $p += $n;
    while (true) {
        $p += strspn($s, $blank . '/', $p);
        if ($p >= $len) return null;
        if ($s[$p] === '>') {
            $tag['self'] = ($s[$p - 1] === '/');
            $tag['end'] = $p + 1;
            return $tag;
        }
        // A name runs to a blank, '/', '>' or '='; a leading '=' is part of it.
        $n = 1 + strcspn($s, $blank . '/>=', $p + 1);
        $name = substr($s, $p, $n);
        $p += $n;
        $p += strspn($s, $blank, $p);
        if ($p >= $len) return null;
        if ($s[$p] !== '=') {
            $tag['attrs'][] = array($name, null);
            continue;
        }
        $p++;
        $p += strspn($s, $blank, $p);
        if ($p >= $len) return null;
        $q = $s[$p];
        if ($q === '"' || $q === "'") {
            $e = strpos($s, $q, $p + 1);
            if ($e === false) return null;
            $tag['attrs'][] = array($name, substr($s, $p + 1, $e - $p - 1));
            $p = $e + 1;
        } elseif ($q === '>') {
            $tag['attrs'][] = array($name, '');
        } else {
            $n = strcspn($s, $blank . '>', $p);
            $tag['attrs'][] = array($name, substr($s, $p, $n));
            $p += $n;
        }
    }
}

// The marker of a Variant Attribute element: its settings, which the product
// page widget turns into one control for each attribute of the product group
// (_civ_expand_variant_attr_markers()). An empty class field takes its
// default. The node's own look goes along: its Display & Sizing classes after
// its class, and `style` when it has one. Twin of _sdVariantAttrOwnCfg() and
// CONTENT.variant_attr.toHTML() in the designer, byte for byte.
function _pg_variant_attr_marker($props, $sizing = array('class' => '', 'style' => ''))
{
    $cfg = array(
        'renderStyle'  => 'select',
        'labelClass'   => 'form-label fw-semibold',
        'controlClass' => '',
        'itemClass'    => '',
        'cssClass'     => 'mb-3',
    );
    foreach ($cfg as $name => $default) {
        if (isset($props[$name]) && is_scalar($props[$name]) && (string)$props[$name] !== '') {
            $cfg[$name] = (string)$props[$name];
        }
    }
    if ($sizing['class'] !== '') {
        $cfg['cssClass'] = _pg_unique_classes($cfg['cssClass'] . ' ' . $sizing['class']);
    }
    $style = _compose_inline_css($props, '', $sizing['style']);
    if ($style !== '') {
        $cfg['style'] = $style;
    }
    return '<!--pg-variant-attr:'
        . base64_encode(json_encode($cfg, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS))
        . '-->';
}

// Render a content node as HTML
function _render_content_html($props, $pad, $kids = '')
{
    // Apply data bindings first — system widget feed tokens override literal values.
    // These five print their text as written, markup included.
    $ct = isset($props['contentType']) ? $props['contentType'] : '';
    $props = _apply_bindings($props, in_array($ct, array('heading', 'link', 'paragraph', 'span', 'text'), true));
    $html = '';
    $own_class = isset($props['cssClass']) ? $props['cssClass'] : '';
    // The Display & Sizing props (_pg_content_sizing()): the classes join
    // cssClass once, the style is the third part of the style attribute.
    $sz = _pg_content_sizing($props, $ct);
    if ($sz['class'] !== '') {
        $props['cssClass'] = _pg_unique_classes((isset($props['cssClass']) ? (string)$props['cssClass'] : '') . ' ' . $sz['class']);
    }
    $sz_style = $sz['style'];

    switch ($ct) {
        case 'heading':
            $tag = isset($props['tag']) ? $props['tag'] : 'h2';
            if (!preg_match('/^[a-zA-Z][a-zA-Z0-9]*$/', $tag)) $tag = 'h2';
            $text = isset($props['text']) ? $props['text'] : '';
            $cls = '';
            if (!empty($props['align'])) $cls .= 'text-' . h($props['align']);
            if (!empty($props['cssClass'])) $cls .= ($cls ? ' ' : '') . h($props['cssClass']);
            $style_attr  = _compose_inline_style($props, '', $sz_style);
            $extra_attrs = _render_extra_attrs($props, array(), true);
            $html .= $pad . '<' . $tag
                . ($cls ? ' class="' . $cls . '"' : '')
                . $style_attr . $extra_attrs . '>' . $text . '</' . $tag . '>' . "\n";
            break;

        case 'link':
            $text   = isset($props['text']) ? $props['text'] : '';
            $href   = h(isset($props['href'])     ? $props['href']     : '#');
            $cls    = !empty($props['cssClass'])  ? ' class="' . h($props['cssClass']) . '"' : '';
            $target = !empty($props['target'])    ? ' target="' . h($props['target']) . '"' : '';
            $rel    = !empty($props['rel'])       ? ' rel="'    . h($props['rel'])    . '"' : '';
            $style_attr  = _compose_inline_style($props, '', $sz_style);
            // The window and the relationship are the Link Options' props.
            // When a prop is empty, an _attrs entry of the same name (typed
            // in the Attrs panel, or kept there by an older layout) prints,
            // as it does on the canvas; a prop that is set wins and its
            // _attrs entry is skipped, so each prints once. A link without
            // the props draws as before (its _attrs rel keeps its place).
            $link_skip = array('href');
            if ($target !== '') $link_skip[] = 'target';
            if ($rel !== '')    $link_skip[] = 'rel';
            $extra_attrs = _render_extra_attrs($props, $link_skip, true);
            $html  .= $pad . '<a href="' . $href . '"' . $cls . $target . $rel
                . $style_attr . $extra_attrs . '>' . $text
                . ($kids !== '' ? "\n" . $kids . $pad : '') . '</a>' . "\n";
            break;

        case 'icon':
            $icon = h(isset($props['iconName']) ? $props['iconName']  : 'bi-star');
            $cls  = 'bi ' . $icon;
            if (!empty($props['cssClass'])) $cls .= ' ' . h($props['cssClass']);
            // Pass icon's font-size as the case-specific extra; _compose_inline_style
            // handles fontFamily + inlineStyle + user style merge.
            $extra_style = !empty($props['fontSize']) ? 'font-size:' . $props['fontSize'] . 'px' : '';
            $style_attr  = _compose_inline_style($props, $extra_style, $sz_style);
            $extra_attrs = _render_extra_attrs($props, array(), true);
            $html .= $pad . '<i class="' . $cls . '"' . $style_attr . $extra_attrs . '></i>' . "\n";
            break;

        case 'paragraph':
            $text = isset($props['text']) ? $props['text'] : '';
            $cls = '';
            if (!empty($props['lead'])) $cls .= 'lead';
            if (!empty($props['align'])) $cls .= ($cls ? ' ' : '') . 'text-' . h($props['align']);
            if (!empty($props['cssClass'])) $cls .= ($cls ? ' ' : '') . h($props['cssClass']);
            $style_attr  = _compose_inline_style($props, '', $sz_style);
            $extra_attrs = _render_extra_attrs($props, array(), true);
            $html .= $pad . '<p'
                . ($cls ? ' class="' . $cls . '"' : '')
                . $style_attr . $extra_attrs . '>' . $text . '</p>' . "\n";
            break;

        case 'span':
            // Inline text — companion to heading/paragraph for the cases
            // where you need bound text (price, badge, label) inline next
            // to other content. Designer can stack a strike-through
            // <span> with the original price beside the discounted price
            // <span>, drop a small "New!" badge after a heading, etc.
            $text = isset($props['text']) ? $props['text'] : '';
            $cls = !empty($props['cssClass']) ? h($props['cssClass']) : '';
            $style_attr  = _compose_inline_style($props, '', $sz_style);
            $extra_attrs = _render_extra_attrs($props, array(), true);
            $html .= $pad . '<span'
                . ($cls ? ' class="' . $cls . '"' : '')
                . $style_attr . $extra_attrs . '>' . $text . '</span>' . "\n";
            break;

        case 'image':
            // Placeholder URL for the no-image fallback. Used both for empty
            // src AND as the onerror swap-target so visitors never see the
            // browser's broken-image glyph + alt text combo (which made
            // catalog cards with missing photos look unprofessional).
            $_pg_no_img = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/')
                        . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : 'software')
                        . '/assets/images/no-image.svg';
            $raw_src = isset($props['src']) ? (string)$props['src'] : '';
            // Empty src or src that's just `#` → render the placeholder
            // directly. Bound product-image tokens that resolve to '' (no
            // image_name on the product row) flow through this branch.
            if ($raw_src === '' || $raw_src === '#') {
                $src = h($_pg_no_img);
            } else {
                $src = h($raw_src);
            }
            $alt = h(isset($props['alt']) ? $props['alt'] : '');
            $cls = '';
            if (!empty($props['fluid'])) $cls .= 'img-fluid';
            if (!empty($props['rounded'])) $cls .= ($cls ? ' ' : '') . 'rounded';
            if (!empty($props['cssClass'])) $cls .= ($cls ? ' ' : '') . h($props['cssClass']);
            // The editor's test of a prop (pg_designer_prop_text()): the
            // string '0' is a size, the number 0 none, on both sides.
            $img_w_raw = isset($props['width'])  ? pg_designer_prop_text($props['width'])  : '';
            $img_h_raw = isset($props['height']) ? pg_designer_prop_text($props['height']) : '';
            $_ar       = isset($props['aspectRatio']) ? (string)$props['aspectRatio'] : '';
            // The image stands in its own .ratio box for a preset ratio
            // ('16x9'), or for the Sizing panel's custom ratio when it is
            // switched on with a value (its --bs-aspect-ratio comes with the
            // sizing style, on the box). The editor and the canvas use the
            // same test (_sdImgInRatio()).
            $_ar_preset = (bool)preg_match('/^[0-9]+x[0-9]+$/', $_ar);
            $_in_ratio  = $_ar_preset || ($_ar === 'custom' && !empty($props['aspectRatioEnabled']) && isset($props['aspectRatioCustom']) && pg_designer_prop_text($props['aspectRatioCustom']) !== '');
            // A whole number is the width / height attribute, a value with a
            // unit is CSS (pg_img_dimension()). In a ratio box the box takes
            // the size, a whole number in pixels, and the image fills it.
            $_dim_w  = pg_img_dimension($img_w_raw);
            $_dim_h  = pg_img_dimension($img_h_raw);
            $w_attr  = $_dim_w['attr'] !== '' ? ' width="'  . h($_dim_w['attr']) . '"' : '';
            $h_attr  = $_dim_h['attr'] !== '' ? ' height="' . h($_dim_h['attr']) . '"' : '';
            $_size   = $_in_ratio
                ? array('width'  => $_dim_w['attr'] !== '' ? $_dim_w['attr'] . 'px' : $_dim_w['css'],
                        'height' => $_dim_h['attr'] !== '' ? $_dim_h['attr'] . 'px' : $_dim_h['css'])
                : array('width' => $_dim_w['css'], 'height' => $_dim_h['css']);
            // The Sizing panel's style (lengths, z-index, overflow, offsets),
            // as the editor's getNodeExtraStyle(): on the <img>, or in a
            // ratio box on the box, the element that takes the layout.
            $_sizing = _pg_node_sizing_decls($props, $_size);
            // The <img> - the element the operator selected - keeps its own
            // attributes and style in a ratio box too: object-position, the
            // font, the inline style, the Attributes panel's entries, and
            // the Sizing panel's classes (in cssClass, _pg_content_sizing()).
            // The composing and the escaping are the helpers'.
            // The focus point (pg_focus_image_style()): one value is the
            // object-position as typed; a value per screen size adds the
            // custom properties and the pg-focus class.
            $_focus_props = $props;
            if (isset($_focus_props['objectPosition'])) $_focus_props['objectPosition'] = pg_designer_prop_text($_focus_props['objectPosition']);
            $extra_style = pg_focus_image_style($_focus_props);
            $_focus_cls  = pg_focus_image_class($_focus_props);
            if ($_focus_cls !== '') $cls .= ($cls ? ' ' : '') . $_focus_cls;
            $obj_pos     = _compose_inline_style($props, $extra_style, $_in_ratio ? '' : implode(';', $_sizing));
            $img_extra   = _render_extra_attrs($props, array('src', 'alt', 'width', 'height', 'onerror'), true);

            // A file of this site gets its derivatives (pg_img_responsive()):
            // a srcset in its own format on the <img>, and AVIF / WebP
            // <source>s in a <picture>, unless the element around it styles
            // its direct children (.row, .ratio). A srcset written in the
            // Attributes panel (imported markup) is the author's and stays
            // alone. An image of a classic page (_pg_img_takes_picture())
            // gets the srcset only. How it loads: pg_img_loading_attrs().
            $_written  = _pg_attr_names($props);
            $_sets     = ($raw_src !== '' && $raw_src !== '#' && !in_array('srcset', $_written, true)) ? pg_img_responsive($raw_src) : null;
            $_loading  = pg_img_loading_attrs(isset($props['loading']) ? $props['loading'] : '', $_written);
            $_resp     = '';
            $_sizes    = '';
            $_sources  = array();
            if ($_sets) {
                $_lazy  = (isset($_loading['loading']) ? $_loading['loading'] : strtolower(_user_attr_value($props, 'loading'))) === 'lazy';
                $_fills = pg_img_fills_width($cls) || ($_in_ratio && $_sets['sources']);
                // sizes=auto drops the file's ratio (pg_img_height_given()):
                // only with a height from the markup or from its own ratio
                // box, whose height the image takes.
                $_auto  = $_lazy && $_fills && ($_in_ratio || pg_img_height_given('<img' . $h_attr . ($cls ? ' class="' . $cls . '"' : '') . $obj_pos . $img_extra . '>'));
                $_sizes = in_array('sizes', $_written, true) ? _user_attr_value($props, 'sizes') : pg_img_sizes($img_w_raw, $_sets['width'], $_auto, !$_in_ratio && pg_img_shrinks($cls), !empty($props['_bare']) ? 30 : 0);
                if ($_sets['srcset'] !== '') {
                    $_resp .= ' srcset="' . h($_sets['srcset']) . '"';
                    if (!in_array('sizes', $_written, true)) $_resp .= ' sizes="' . h($_sizes) . '"';
                }
                if (_pg_img_takes_picture($props, $_in_ratio)) $_sources = $_sets['sources'];
                // In its own .ratio box the <picture> is the box's child and
                // the image fills it, as it did as the child itself.
                if ($_sources && $_in_ratio) $cls .= ($cls ? ' ' : '') . 'w-100 h-100';
            }

            // onerror handler: when the bound src 404s, swap to the
            // placeholder. The address stays out of the handler code, in
            // data-pg-fallback: crawlers read a path inside an inline
            // handler as a link and request the handler code as a URL, and
            // "onerror=" in that URL is an XSS signature for the firewall.
            // For the same reason the handler never assigns this.onerror;
            // it removes the attribute it reads instead, so a placeholder
            // that fails too is not retried. A srcset or a <source>
            // outranks src, so they go first. A bound image gets its srcset
            // after the token is filled in (pg_img_responsive_html() on the
            // widget's output), so it is given the same handler.
            $onerror_attr = ' data-pg-fallback="' . h($_pg_no_img) . '" onerror="' . h(pg_img_fallback_handler($_sets || strpos($raw_src, '^^') !== false)) . '"';
            $img_tag = '<img src="' . $src . '"' . $_resp . ' alt="' . $alt . '"' . pg_img_attr_string($_loading) . $w_attr . $h_attr
                . ($cls ? ' class="' . $cls . '"' : '') . $obj_pos . $img_extra . $onerror_attr . '>';

            // Aspect Ratio wrapper: Bootstrap's .ratio class only works on a parent div.
            // The wrapper is the box .ratio sizes, so it takes the Sizing
            // panel's style ($_sizing): the image's width / height (a fixed
            // size instead of the default 100% width), their minimum and
            // maximum, the offsets, z-index, and the overflow - clipping
            // (object-fit:cover edges, scale-up, etc.) only works when the
            // wrapper has overflow:hidden.
            if ($_in_ratio) {
                $ar = $_ar;
                // border-radius classes on the IMG would round just the img,
                // but with overflow:hidden on the wrapper the rounded corners
                // need to be on the wrapper too. Mirror the image's rounded
                // utility classes to the wrapper so the clip respects them.
                $wrapper_class = $_ar_preset ? 'ratio ratio-' . h($ar) : 'ratio';
                $img_cls_arr = preg_split('/\s+/', $cls);
                foreach ($img_cls_arr as $_ic) {
                    if ($_ic !== '' && (strpos($_ic, 'rounded') === 0)) {
                        $wrapper_class .= ' ' . $_ic;
                    }
                }
                $wrapper_style_attr = $_sizing ? ' style="' . h(implode(';', $_sizing)) . '"' : '';
                $html .= $pad . '<div class="' . $wrapper_class . '"' . $wrapper_style_attr . '>' . "\n"
                      . $pad . '    ' . ($_sources ? pg_img_picture($img_tag, $_sources, $_sizes, $pad . '    ', true) : $img_tag) . "\n"
                      . $pad . '</div>' . "\n";
            } else {
                $html .= $pad . ($_sources ? pg_img_picture($img_tag, $_sources, $_sizes, $pad) : $img_tag) . "\n";
            }
            break;

        case 'divider':
            // The margin class first, then cssClass, each class once: a
            // cssClass that repeats the margin class is not written twice.
            $margin = isset($props['margin']) ? $props['margin'] : '4';
            $cls = h(_pg_unique_classes('my-' . $margin . ' ' . (isset($props['cssClass']) ? (string)$props['cssClass'] : '')));
            $style_attr  = _compose_inline_style($props, '', $sz_style);
            $extra_attrs = _render_extra_attrs($props, array(), true);
            $html .= $pad . '<hr class="' . $cls . '"' . $style_attr . $extra_attrs . '>' . "\n";
            break;

        case 'spacer':
            $height = isset($props['height']) ? $props['height'] : '40';
            $cls = !empty($props['cssClass']) ? ' class="' . h($props['cssClass']) . '"' : '';
            $style_attr  = _compose_inline_style($props, 'height:' . $height . 'px', $sz_style);
            $extra_attrs = _render_extra_attrs($props, array(), true);
            $html .= $pad . '<div' . $style_attr . $cls . $extra_attrs . '></div>' . "\n";
            break;

        case 'custom_html':
            $rawHtml = isset($props['html']) ? $props['html'] : '';
            $html .= $pad . $rawHtml . "\n";
            break;

        case 'svg':
            // The drawing's own <svg>, cleaned; the node's classes join the
            // drawing's, its style and attributes go on the <svg> tag.
            $svg = pg_designer_svg_markup(isset($props['html']) ? $props['html'] : '');
            if ($svg === '') break;
            if (preg_match('~^<svg\b([^>]*?)(/?)>~is', $svg, $open)) {
                $attrs = $open[1];
                $own_class = '';
                if (preg_match('~\sclass\s*=\s*("([^"]*)"|\'([^\']*)\')~i', $attrs, $cm)) {
                    $own_class = isset($cm[3]) && $cm[3] !== '' ? $cm[3] : $cm[2];
                    $attrs = str_replace($cm[0], '', $attrs);
                }
                $own_style = '';
                if (preg_match('~\sstyle\s*=\s*("([^"]*)"|\'([^\']*)\')~i', $attrs, $sm)) {
                    $own_style = isset($sm[3]) && $sm[3] !== '' ? $sm[3] : $sm[2];
                    $attrs = str_replace($sm[0], '', $attrs);
                }
                $cls = trim(html_entity_decode($own_class, ENT_QUOTES, 'UTF-8') . ' ' . (isset($props['cssClass']) ? (string)$props['cssClass'] : ''));
                $style_attr = _compose_inline_style($props, html_entity_decode($own_style, ENT_QUOTES, 'UTF-8'), $sz_style);
                $extra_attrs = _render_extra_attrs($props, array(), true);
                $svg = '<svg' . ($cls !== '' ? ' class="' . h($cls) . '"' : '') . $style_attr . $attrs . $extra_attrs . $open[2] . '>'
                     . substr($svg, strlen($open[0]));
            }
            $html .= $pad . $svg . "\n";
            break;

        case 'custom_php':
            // Dynamic PHP block. Emit a base64 marker containing the source; the frontend
            // pipeline (`_expand_custom_php` in get_page_content.php) decodes and evals it
            // at page-render time so every request gets fresh output (date(), DB queries, etc.).
            // Raw PHP never lands in style_code as executable text — only inside a comment,
            // neutralized for passive readers. Only a designer/admin can write this node:
            // a manager or user save is merged by pg_designer_merge_restricted_tree(), which
            // keeps the stored custom_php nodes and drops any the submission added.
            $phpSrc = isset($props['php']) ? $props['php'] : '';
            $b64    = base64_encode($phpSrc);
            $html .= $pad . '<!--pg-custom-php:' . $b64 . '-->' . "\n";
            break;

        case 'applied_offers':
            // Marker for the cart widget render to substitute with the
            // live "Applied Offers" alert HTML at request time.
            // Substitution happens in the static_values pass via the
            // `__applied_offers` token. Outside the cart widget the
            // marker simply disappears (token never gets replaced).
            $html .= $pad . '<!--pg-applied-offers-placeholder-->' . "\n";
            break;

        case 'breadcrumb':
            // Inside a catalog widget the node is given the breadcrumb
            // part before the render (pg_sw_default_parts_apply()), so
            // only a node outside one reaches here: the marker prints
            // nothing.
            $html .= $pad . '<!--pg-breadcrumb-placeholder-->' . "\n";
            break;

        case 'variant_attr':
            // The product page widget puts the attributes' controls in the
            // marker's place; anywhere else it prints nothing.
            $props['cssClass'] = $own_class;
            $html .= $pad . _pg_variant_attr_marker($props, $sz) . "\n";
            break;

        case 'messages':
            // A page's own body is stored and served to everybody: it keeps
            // a placeholder, which get_page_content.php fills with the
            // visitor's messages. Drawn here, the messages pending in the
            // session of whoever saves the design would be stored instead.
            $page_body = &pg_img_page_state();
            if (!empty($page_body['active'])) {
                $body_set = pg_messages_settings($props);
                $body_set['style'] = _compose_inline_css($props, '', $sz_style);
                $html .= $pad . pg_messages_marker($body_set, isset($props['cssClass']) ? (string)$props['cssClass'] : '') . "\n";
                break;
            }

            // PHP session messages (errors + warnings + notices) from the liveform system.
            // formName filters to a specific liveform; widgets auto-fill this in their
            // pre-process pass so each widget instance only shows its own form's alerts
            // (e.g. catalog_item_view's messages node gets formName='catalog_detail').
            // When formName is empty, every pending message on the page is collected.
            //
            // CONSUME pattern — after rendering, the liveform's session entry is wiped
            // (mirrors `$liveform->remove_form()` in legacy custom-style pages). Without
            // this, the alert would replay on every subsequent page load. The visitor
            // still sees each alert at LEAST ONCE because we render BEFORE clearing.
            //
            // Storage layout (matches liveform.class.php):
            //   - errors: $_SESSION[…][lf_name][lf_idx][field_name]['error']=TRUE +
            //             [field_name]['error_message']='…'  (field-by-field)
            //   - notices / warnings: plain string arrays at the index root
            //
            // Markup mirrors liveform::output_errors() so theme CSS (software_error /
            // software_notice / software_warning + alert + alert-dismissible) applies.
            // An e-mail page and a background render (the editor's Preview,
            // the SEO pass) never show or use up the session's pending
            // messages: they belong to the page the visitor sees next.
            if (function_exists('pg_sw_messages_held_back') ? pg_sw_messages_held_back()
                : (function_exists('pg_seo_rendering') && pg_seo_rendering())) break;
            $msg_form  = !empty($props['formName']) ? $props['formName'] : '';
            $msg_cls   = !empty($props['cssClass']) ? (string)$props['cssClass'] : '';
            // Alert look and dismiss button (pg_messages_settings()).
            $msg_set   = pg_messages_settings($props);
            $msg_set['style'] = _compose_inline_css($props, '', $sz_style);
            $msg_parts = array();
            $msg_consume_targets = array();  // [[lf_name, lf_idx], …]

            if (!empty($_SESSION['software']['liveforms']) && is_array($_SESSION['software']['liveforms'])) {
                foreach ($_SESSION['software']['liveforms'] as $lf_name => $lf_indexes) {
                    // Both sides cast: a liveform keyed by a page id is stored
                    // under a NUMERIC array key (PHP converts '1131' to 1131),
                    // while formName arrives as the string it was written as.
                    // Strict comparison made every numerically-named form's
                    // messages invisible — which is every custom form, since
                    // custom_form.php keys its liveform by page_id.
                    if ($msg_form !== '' && (string)$lf_name !== (string)$msg_form) continue;
                    if (!is_array($lf_indexes)) continue;
                    foreach ($lf_indexes as $lf_idx => $lf_data) {
                        if (!is_array($lf_data)) continue;
                        $lf_boxes = pg_messages_form_alerts($lf_data, $msg_set, $msg_cls);
                        foreach ($lf_boxes as $lf_box) {
                            $msg_parts[] = $lf_box;
                        }
                        $rendered_anything = !empty($lf_boxes);
                        if ($rendered_anything) {
                            $msg_consume_targets[] = array($lf_name, $lf_idx);
                        }
                    }
                }
            }

            if ($msg_parts) {
                $html .= $pad . implode("\n" . $pad, $msg_parts) . "\n";
            }

            // Consume — clear session entries for every liveform we just rendered.
            // Done AFTER markup is built so the alert lands on this page; next
            // page load won't replay because the entries are gone.
            foreach ($msg_consume_targets as $_t) {
                unset($_SESSION['software']['liveforms'][$_t[0]][$_t[1]]);
                if (empty($_SESSION['software']['liveforms'][$_t[0]])) {
                    unset($_SESSION['software']['liveforms'][$_t[0]]);
                }
            }
            break;

        case 'text':
            // Legacy contentType from older add-row/add-col code paths.
            // Render as a plain <span> so existing tables aren't silently empty.
            $text = isset($props['text']) ? $props['text'] : '';
            $cls  = !empty($props['cssClass']) ? ' class="' . h($props['cssClass']) . '"' : '';
            $style_attr  = _compose_inline_style($props, '', $sz_style);
            $extra_attrs = _render_extra_attrs($props, array(), true);
            $html .= $pad . '<span' . $cls . $style_attr . $extra_attrs . '>' . $text . '</span>' . "\n";
            break;

        case 'carousel':
            // Bootstrap 5 image carousel. Slides come from props.slides which
            // catalog_item_view's pre-process populates from the current
            // product (products.image_name + products_images_xref) — for
            // select-type product groups, from product_groups.image_name +
            // product_groups_images_xref. Designer just drops the carousel
            // somewhere in the tree; bindings happen at render time.
            //
            // Settings (designer-tunable via props):
            //   thumbsPosition (bottom|top|left|right|none) — thumbnail strip
            //   thumbSize (px), autoplay (bool), interval (ms),
            //   showControls (bool — prev/next arrows, default ON),
            //   showIndicators (bool — dot indicators, default OFF),
            //   lightbox (bool — Fancybox v6 click-to-fullscreen, default ON),
            //   hoverZoom (bool — Fancybox panzoom magnifier, default OFF),
            //   activeBorder (color — active thumbnail border colour)
            $crl_slides = (isset($props['slides']) && is_array($props['slides']))
                              ? $props['slides'] : array();
            $crl_cls    = !empty($props['cssClass']) ? ' ' . h($props['cssClass']) : '';
            $crl_pos    = isset($props['thumbsPosition']) ? $props['thumbsPosition'] : 'bottom';
            if (!in_array($crl_pos, array('bottom','top','left','right','none'), true)) $crl_pos = 'bottom';
            $crl_thumb_size = max(20, min(200, isset($props['thumbSize']) ? (int)$props['thumbSize'] : 60));
            $crl_autoplay   = !empty($props['autoplay']);
            $crl_interval   = max(1000, min(60000, isset($props['interval']) ? (int)$props['interval'] : 5000));
            $crl_controls   = !isset($props['showControls'])   || $props['showControls'];
            // Indicators DEFAULT OFF — most product galleries don't use them
            // (thumbnails fill the same role). Designer can opt in via the
            // Carousel options panel.
            $crl_indicators = !empty($props['showIndicators']);
            $crl_lightbox   = !isset($props['lightbox'])       || $props['lightbox'];
            $crl_hover_zoom = !empty($props['hoverZoom']);
            $crl_active_border = isset($props['activeBorder']) ? (string)$props['activeBorder'] : '#0d6efd';
            // Sanitize: must be #rgb or #rrggbb hex.
            if (!preg_match('/^#[0-9a-fA-F]{3,8}$/', $crl_active_border)) $crl_active_border = '#0d6efd';

            if (empty($crl_slides)) {
                // Fallback when no images bound — render the same no-image
                // placeholder as the image content type, instead of a text
                // alert. Keeps the visual rhythm of the page consistent
                // (catalog cards, cart thumbs, product detail carousel all
                // show the same neutral picture frame).
                $_pg_no_img = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/')
                            . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : 'software')
                            . '/assets/images/no-image.svg';
                $html .= $pad . '<div class="pg-carousel-empty">'
                       . '<img src="' . h($_pg_no_img) . '" alt="" class="img-fluid d-block mx-auto"'
                       . ' style="max-height:480px;object-fit:contain"'
                       . ' onerror="this.onerror=null;this.style.display=\'none\'">'
                       . '</div>' . "\n";
                break;
            }

            $crl_id = 'pgC' . mt_rand(100000, 999999);
            // Layout class — pg_lightbox.css defines:
            //   .pg-carousel-thumbs-left  → flex-direction: row, thumbs first
            //   .pg-carousel-thumbs-right → flex-direction: row-reverse
            //   .pg-carousel-thumbs-top   → flex-direction: column-reverse
            //   .pg-carousel-thumbs-bottom→ flex-direction: column (default)
            //   .pg-carousel-thumbs-none  → no thumb strip rendered
            $crl_layout_cls = 'pg-carousel pg-carousel-thumbs-' . $crl_pos;
            // Fancybox gallery ID — stable per carousel instance. Every
            // slide AND thumbnail in this carousel shares the same value
            // so Fancybox groups them as ONE slideshow with prev/next.
            $crl_fb_gallery = $crl_id . '_fb';

            // Load Fancyapps Fancybox v6 (CSS+JS) once per page. The
            // helper also emits a global init that calls Fancybox.bind()
            // for every [data-fancybox] in the document — no per-carousel
            // init needed for the lightbox itself.
            $out = _pg_fancybox_assets_once();

            // Wrapper for layout (thumbs left/right need flex container).
            $crl_wrapper_cls = 'pg-carousel-wrapper';
            if ($crl_pos === 'left' || $crl_pos === 'right') {
                $crl_wrapper_cls .= ' pg-carousel-wrapper-horizontal';
            } elseif ($crl_pos === 'top' || $crl_pos === 'bottom') {
                $crl_wrapper_cls .= ' pg-carousel-wrapper-vertical';
            }
            $out .= '<div class="' . $crl_wrapper_cls . '"'
                  . ' style="--pg-carousel-active-border:' . h($crl_active_border) . '">';

            // For top position: thumbs go FIRST (CSS handles ordering, but
            // semantic ordering improves screen-reader experience too).
            if ($crl_pos === 'top' && count($crl_slides) > 1) {
                $out .= _pg_render_carousel_thumbs($crl_slides, $crl_id, $crl_thumb_size, $crl_lightbox, $crl_fb_gallery, $crl_pos);
            }
            if ($crl_pos === 'left' && count($crl_slides) > 1) {
                $out .= _pg_render_carousel_thumbs($crl_slides, $crl_id, $crl_thumb_size, $crl_lightbox, $crl_fb_gallery, $crl_pos);
            }

            // Main carousel
            $out .= '<div id="' . $crl_id . '" class="carousel slide ' . $crl_layout_cls . $crl_cls . '"';
            if ($crl_autoplay) {
                $out .= ' data-bs-ride="carousel" data-bs-interval="' . $crl_interval . '"';
            }
            $out .= '>';

            // Indicators (dots)
            if ($crl_indicators && count($crl_slides) > 1) {
                $out .= '<div class="carousel-indicators">';
                foreach ($crl_slides as $_si => $_slide) {
                    $out .= '<button type="button" data-bs-target="#' . $crl_id . '" data-bs-slide-to="' . (int)$_si . '"'
                          . ($_si === 0 ? ' class="active" aria-current="true"' : '')
                          . ' aria-label="' . h(pg_carousel_image_label($_si + 1, count($crl_slides))) . '"></button>';
                }
                $out .= '</div>';
            }

            // Slide images — when lightbox is on, the <img> is wrapped
            // in <a data-fancybox="<gallery>" href="<full-url>"> so
            // Fancybox v6 picks it up via the global Fancybox.bind()
            // call emitted by _pg_fancybox_assets_once(). Without this
            // anchor wrap (just data-* on the <img>), Fancybox doesn't
            // know what URL to open at full size.
            //
            // Hover zoom is applied via .pg-zoom-on-hover class +
            // data-pg-zoom-src — handled by the per-instance init
            // script at the END of the carousel markup.
            $out .= '<div class="carousel-inner">';
            foreach ($crl_slides as $_si => $_slide) {
                $_active = ($_si === 0) ? ' active' : '';
                $_zoom_cls = $crl_hover_zoom ? ' pg-zoom-on-hover' : '';
                $_zoom_src = $crl_hover_zoom ? ' data-pg-zoom-src="' . h($_slide) . '"' : '';
                if ($crl_lightbox) {
                    $out .= '<div class="carousel-item' . $_active . '">'
                          . '<a href="' . h($_slide) . '"'
                          . ' data-fancybox="' . h($crl_fb_gallery) . '"'
                          . ' class="pg-carousel-slide-link d-block w-100' . $_zoom_cls . '"'
                          . ' aria-label="' . h(pg_carousel_image_label($_si + 1, count($crl_slides))) . '"'
                          . $_zoom_src . '>'
                          . '<img src="' . h($_slide) . '" class="d-block w-100" alt="" loading="lazy">'
                          . '</a>'
                          . '</div>';
                } else {
                    $out .= '<div class="carousel-item' . $_active . '">'
                          . '<img src="' . h($_slide) . '" class="d-block w-100' . $_zoom_cls . '"'
                          . ' alt="' . h(pg_carousel_image_label($_si + 1, count($crl_slides))) . '" loading="lazy"' . $_zoom_src . '>'
                          . '</div>';
                }
            }
            $out .= '</div>';

            // Prev/next controls
            if ($crl_controls && count($crl_slides) > 1) {
                $out .= '<button class="carousel-control-prev" type="button" data-bs-target="#' . $crl_id . '" data-bs-slide="prev">'
                      . '<span class="carousel-control-prev-icon" aria-hidden="true"></span>'
                      . '<span class="visually-hidden">' . lang('Previous') . '</span></button>';
                $out .= '<button class="carousel-control-next" type="button" data-bs-target="#' . $crl_id . '" data-bs-slide="next">'
                      . '<span class="carousel-control-next-icon" aria-hidden="true"></span>'
                      . '<span class="visually-hidden">' . lang('Next') . '</span></button>';
            }

            $out .= '</div>';  // /carousel

            // For bottom/right: thumbs go AFTER the carousel.
            if (($crl_pos === 'bottom' || $crl_pos === 'right') && count($crl_slides) > 1) {
                $out .= _pg_render_carousel_thumbs($crl_slides, $crl_id, $crl_thumb_size, $crl_lightbox, $crl_fb_gallery, $crl_pos);
            }

            $out .= '</div>';  // /pg-carousel-wrapper

            // Per-instance init script — wires:
            //   • Active thumbnail sync on Bootstrap carousel slide events
            //   • Optional zoom-on-hover effect (pure CSS+JS, no Fancybox needed)
            // Lives at the end of the carousel HTML so removing the carousel
            // also removes this init code (no orphaned event listeners).
            $out .= _pg_render_carousel_init_script($crl_id, $crl_hover_zoom);

            $html .= $pad . $out . "\n";
            break;
    }

    return $html;
}

// Returns region data as a JSON object for Visual Pinegrap Editor (used by edit_system_style.php).
// The output is json_encode'd so the caller can assign it to a single JS variable.
function get_style_designer_regions_as_json()
{
    $data = array(
        'ad_regions'           => array(),
        'common_regions'       => array(),
        'designer_regions'     => array(),
        'dynamic_regions'      => array(),
        'login_regions'        => array(),
        'menu_regions'         => array(),
        'menu_sequence_regions'=> array(),
        'tag_cloud_regions'    => array(),
        'tag_cloud_widget_pages' => array(),
        'tag_cloud_page_info'  => array(),
        'system_region_pages'  => array(),
    );

    $result = mysqli_query(db::$con, "SELECT name FROM ad_regions ORDER BY name ASC") or output_error(lang('Query failed.'));
    while ($row = mysqli_fetch_assoc($result)) { $data['ad_regions'][] = $row['name']; }

    $result = mysqli_query(db::$con, "SELECT cregion_name as name FROM cregion WHERE cregion_designer_type = 'no' ORDER BY name ASC") or output_error(lang('Query failed.'));
    while ($row = mysqli_fetch_assoc($result)) { $data['common_regions'][] = $row['name']; }

    $result = mysqli_query(db::$con, "SELECT cregion_name as name FROM cregion WHERE cregion_designer_type = 'yes' ORDER BY name ASC") or output_error(lang('Query failed.'));
    while ($row = mysqli_fetch_assoc($result)) { $data['designer_regions'][] = $row['name']; }

    $result = mysqli_query(db::$con, "SELECT dregion_name as name FROM dregion ORDER BY name ASC") or output_error(lang('Query failed.'));
    while ($row = mysqli_fetch_assoc($result)) { $data['dynamic_regions'][] = $row['name']; }

    $result = mysqli_query(db::$con, "SELECT name FROM login_regions ORDER BY name ASC") or output_error(lang('Query failed.'));
    while ($row = mysqli_fetch_assoc($result)) { $data['login_regions'][] = $row['name']; }

    $result = mysqli_query(db::$con, "SELECT name FROM menus ORDER BY name ASC") or output_error(lang('Query failed.'));
    while ($row = mysqli_fetch_assoc($result)) {
        $data['menu_regions'][]            = $row['name'];
        $data['menu_sequence_regions'][]   = $row['name'];
    }

    // The pages of these lists; one in the Recycle Bin is not offered.
    $not_binned = pg_designer_not_binned_sql('page_folder');

    $result = mysqli_query(db::$con, "SELECT page_name, page_folder, page_style FROM page WHERE (page_type = 'search results')" . $not_binned . " ORDER BY page_name ASC") or output_error(lang('Query failed.'));
    $tag_cloud_pages = array();
    while ($row = mysqli_fetch_assoc($result)) {
        $data['tag_cloud_regions'][] = $row['page_name'];
        $tag_cloud_pages[] = $row;
    }

    // Pages built with the Search Results widget: the Tag Cloud widget links
    // to them too (the classic tag cloud region does not).
    foreach (pg_sw_widget_pages('search_results') as $row) {
        $data['tag_cloud_widget_pages'][] = (string)$row['page_name'];
    }
    $data['tag_cloud_widget_pages'] = array_values(array_unique($data['tag_cloud_widget_pages']));
    sort($data['tag_cloud_widget_pages']);

    // The design and the audience of each of those pages, so the picker
    // can mark another design's page or a draft, and a new widget takes an
    // open page of the design being edited.
    pg_widget_load('tag_cloud');
    $styles = array();
    $result = mysqli_query(db::$con, "SELECT style_id, style_name FROM style") or output_error(lang('Query failed.'));
    while ($row = mysqli_fetch_assoc($result)) { $styles[(int)$row['style_id']] = (string)$row['style_name']; }
    $tag_cloud_pages = array_merge($tag_cloud_pages, pg_sw_widget_pages('search_results'));
    $data['tag_cloud_page_info'] = (object)pg_tcw_page_info($tag_cloud_pages, $styles, 'get_access_control_type');

    $result = mysqli_query(db::$con, "SELECT page_name as name FROM page WHERE (
            (page_type = 'folder view') OR (page_type = 'photo gallery') OR (page_type = 'custom form') OR
            (page_type = 'form list view') OR (page_type = 'form view directory') OR (page_type = 'calendar view') OR
            (page_type = 'catalog') OR (page_type = 'express order') OR (page_type = 'order form') OR
            (page_type = 'shopping cart') OR (page_type = 'search results')
        )" . $not_binned . "
        ORDER BY page_name ASC") or output_error(lang('Query failed.'));
    while ($row = mysqli_fetch_assoc($result)) { $data['system_region_pages'][] = $row['name']; }

    // The city and state label words of the store's default country, for
    // the address widgets' starters and canvas (İlçe and İl for Turkey).
    $data['address_labels'] = pg_address_labels_editor_config(pg_address_default_country());
    // The store's word for its tax and whether an order asks a tax office.
    $data['country_words'] = pg_country_words_editor_config();

    // JSON_HEX_TAG ensures < and > are Unicode-escaped (\u003C / \u003E),
    // so a value containing "</script>" never closes the surrounding <script> tag.
    return json_encode($data, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
// create function that will look through $css_properties recursively and find Google font families
function get_google_font_families($array)
{
    $google_font_families = array();
    // loop through the array in order to find Google font families
    foreach ($array as $key => $value) {
        // if this item is a font_family item and the value is a Google font family,
        // then add it to the array
        if (($key == 'font_family') && (mb_substr($value, 0, 2) == '\'-')) {
            $google_font_families[] = $value;
            // else if the value is an array, then run this same function (i.e. by using recursion)
            // in order to look deeper into the array
        } else if (is_array($value) == true) {
            $google_font_families = array_merge($google_font_families, get_google_font_families($value));
        }
    }
    // remove duplicates
    $google_font_families = array_unique($google_font_families);
    return $google_font_families;
}
//this function returns the tint color (tint to white) from the color and degree passed to it
function color_tint($color, $degree)
{
    // gradient calc example: $color = 48823A $degree = 30 (for 30% percent shading)
    //      R = (48 * .3) + (FF * (1-.3)) = C8  //  G = (83 * .3) + (FF * (1-.3)) = D9  // B = (2A * .3) + (FF * (1-.3)) = BF
    //      darker bottom = #48832A; lighter top (30% white tint) = #C8D9BF
    $rgb = hexdec($color);
    $r = ($rgb >> 16) & 0xFF;
    $g = ($rgb >> 8) & 0xFF;
    $b = $rgb & 0xFF;
    $mixcolor1 = ($degree / 100);
    $mixcolor2 = (1 - $mixcolor1);
    // Shifting a float is deprecated since PHP 8.1, so truncate each channel to an
    // integer explicitly (the same conversion the shift used to apply implicitly,
    // which keeps generated colours identical) and clamp it to 0-255.
    $r_tint = min(255, max(0, (int) (($r * $mixcolor1) + (0xFF * $mixcolor2))));
    $g_tint = min(255, max(0, (int) (($g * $mixcolor1) + (0xFF * $mixcolor2))));
    $b_tint = min(255, max(0, (int) (($b * $mixcolor1) + (0xFF * $mixcolor2))));
    $tint_color = mb_strtoupper(dechex(($r_tint << 16) + ($g_tint << 8) + ($b_tint)));
    return $tint_color;
}
// this function prepares the module selector
function prepare_module_selector($module, $selector)
{
    // if the module is not one of the base modules, then add the module selector to the selector
    if (($module != 'base_module') && ($module != 'background_borders_and_spacing') && ($module != 'text') && ($module != 'layout')) {
        switch ($module) {
            case 'headings_general':
                $selector = $selector . ' h1,' . $selector . ' h2,' . $selector . ' h3,' . $selector . ' h4,' . $selector . ' h5,' . $selector . ' h6';
                break;
            case 'heading_1':
                $selector .= ' h1';
                break;
            case 'heading_2':
                $selector .= ' h2';
                break;
            case 'heading_3':
                $selector .= ' h3';
                break;
            case 'heading_4':
                $selector .= ' h4';
                break;
            case 'heading_5':
                $selector .= ' h5';
                break;
            case 'heading_6':
                $selector .= ' h6';
                break;
            case 'image_primary':
                $selector = $selector . ' img.image-primary,' . $selector . ' img.image-left-primary,' . $selector . ' img.image-right-primary';
                break;
            case 'image_secondary':
                $selector = $selector . ' img.image-secondary,' . $selector . ' img.image-left-secondary,' . $selector . ' img.image-right-secondary';
                break;
            case 'links':
                $selector = $selector . ' a:link,' . $selector . ' a:active,' . $selector . ' a:visited';
                break;
            case 'links_hover':
                $selector = $selector . ' a:hover,' . $selector . ' a:focus';
                break;
            case 'paragraph':
                $selector = $selector . ' p';
                break;
            case 'table':
                $selector = $selector . ' table';
                break;
        }
    }
    return $selector;
}
// A theme designer field labelled "px" (border size, corner radius, shadow,
// ad region button offsets) stores what was typed: a bare number gets "px",
// a value typed with its unit ("5px", "0.2em") is kept as typed, so "5px"
// does not become "5pxpx", which the browser drops with the whole rule.
function pg_theme_css_px($value)
{
    $value = trim((string) $value);
    if (preg_match('/^-?(\d+(\.\d*)?|\.\d+)$/', $value)) {
        return $value . 'px';
    }
    return $value;
}
// this function prepares and returns the css properties
function output_css_properties($properties, $object = '')
{
    $output = '';
    // if there are properties, then continue
    if (empty($properties) == false) {
        foreach ($properties as $property => $value) {
            // force importance for button styling so, for example, the theme designer that sets #site_footer a:link {...}
            // doesn't override the custom format buttons.
            if (($object == 'primary_buttons') || ($object == 'secondary_buttons') || ($object == 'primary_buttons_hover') || ($object == 'secondary_buttons_hover')) {
                $make_important = ' !important';
            } else {
                $make_important = '';
            }
            switch ($property) {
                case 'background_type':
                case 'background_color':
                case 'background_image':
                case 'background_horizontal_position':
                case 'background_vertical_position':
                case 'background_repeat':
                    $output_background = '';
                    // if there is a background color, then output the background css property and the add the color to it
                    if ($properties['background_color'] != '') {
                        // add a space so that there is one between the property and value
                        $output_background .= ' ';
                        // if the background color is not transparent, then add a pound sign to the background
                        if ($properties['background_color'] != 'transparent') {
                            $output_background .= '#';
                        }
                        // add the background color value to the background property
                        $output_background .= $properties['background_color'];
                        // unset the property so that we do not loop throug it again
                        unset($properties['background_color']);
                    }
                    // if there is a background image then add it to the background property
                    if ($properties['background_image'] != '') {
                        $output_background .= ' url({path}' . $properties['background_image'] . ')';
                        // unset the property so that we do not loop throug it again
                        unset($properties['background_image']);
                    }
                    // if there is a background horizontal position then add it to the background property
                    if ($properties['background_horizontal_position'] != '') {
                        $output_background .= ' ' . $properties['background_horizontal_position'];
                        // unset the property so that we do not loop throug it again
                        unset($properties['background_horizontal_position']);
                    }
                    // if there is a background horizontal position then add it to the background property
                    if ($properties['background_vertical_position'] != '') {
                        $output_background .= ' ' . $properties['background_vertical_position'];
                        // unset the property so that we do not loop throug it again
                        unset($properties['background_vertical_position']);
                    }
                    // if there is a background repeat then add it to the background property
                    if ($properties['background_repeat'] != '') {
                        $output_background .= ' ' . str_replace('_', '-', $properties['background_repeat']);
                        // unset the property so that we do not loop throug it again
                        unset($properties['background_repeat']);
                    }
                    // if there are properties, then output them
                    if ($output_background != '') {
                        //  if (($object == 'primary_buttons') || ($object == 'secondary_buttons')) {
                        //      $output .= 'background:' . $output_background . ' !important;' . "\r\n";
                        //  } else {
                        $output .= 'background:' . $output_background . $make_important . ';' . "\r\n";
                        //  }
                    }
                    break;
                case 'borders_toggle':
                case 'border_size':
                case 'border_style':
                case 'border_color':
                case 'border_position':
                    $output_border = '';
                    // if the border size is not blank, then add it and remove the property from the array
                    if ($properties['border_size'] != '') {
                        $output_border .= ' ' . pg_theme_css_px($properties['border_size']);
                        unset($properties['border_size']);
                    }
                    // if the border color is not blank, then add it and remove the property from the array
                    if ($properties['border_color'] != '') {
                        $output_border .= ' #' . $properties['border_color'];
                        unset($properties['border_color']);
                    }
                    // if there are properties then determine and add position
                    if ($output_border != '') {
                        // add border style
                        $output_border .= ' ' . $properties['border_style'];
                        // if the position is not all, then output the appropriate border property
                        if ($properties['border_position'] != 'all') {
                            switch ($properties['border_position']) {
                                case 'top':
                                    $output_border = 'border-top:' . $output_border;
                                    break;
                                case 'right':
                                    $output_border = 'border-right:' . $output_border;
                                    break;
                                case 'bottom':
                                    $output_border = 'border-bottom:' . $output_border;
                                    break;
                                case 'left':
                                    $output_border = 'border-left:' . $output_border;
                                    break;
                            }
                            // else output the general border property
                        } else {
                            $output_border = 'border:' . $output_border;
                        }
                        // output borders if enabled
                        if ($properties['borders_toggle'] == 1) {
                            $output .= $output_border . $make_important . ';' . "\r\n";
                        }
                    }
                    // unset properties
                    unset($properties['border_style']);
                    unset($properties['border_position']);
                    break;
                case 'font_color':
                    if ($value != '') {
                        //    if (($object == 'primary_buttons') || ($object == 'secondary_buttons')) {
                        //       $output .= 'color: #' . $value . ' !important;' . "\r\n";
                        //   } else {
                        $output .= 'color: #' . $value . $make_important . ';' . "\r\n";
                        //   }
                    }
                    break;
                case 'font_family':
                    if ($value != '') {
                        // check for google font and remove leading font (used only to identify a google font)
                        if (mb_substr($value, 0, 2) == '\'-') {
                            $output .= 'font-family: ' . mb_substr($value, mb_strpos($value, ',', 2) + 1) . $make_important . ';' . "\r\n";
                        } else {
                            // else use total font stack
                            $output .= 'font-family: ' . $value . $make_important . ';' . "\r\n";
                        }
                    }
                    break;
                case 'rounded_corners_toggle':
                case 'rounded_corner_top_left':
                case 'rounded_corner_top_right':
                case 'rounded_corner_bottom_left':
                case 'rounded_corner_bottom_right':
                    // Do nothing. We will handle these below.
                    break;
                case 'shadows_toggle':
                case 'shadow_horizontal_offset':
                case 'shadow_vertical_offset':
                case 'shadow_blur_radius':
                case 'shadow_color':
                    // Do nothing. We will handle these below.
                    break;
                case 'margin_top':
                case 'margin_right':
                case 'margin_bottom':
                case 'margin_left':
                    // if the margin top is not blank, then add it and remove the property from the array
                    if ($properties['margin_top'] != '') {
                        $output .= 'margin-top: ' . $properties['margin_top'] . $make_important . ';' . "\r\n";
                        unset($properties['margin_top']);
                    }
                    // if there is a right margin, and if the position is not the center, then output the margin right property
                    if (($property == 'margin_right') && ($properties['margin_right'] != '') && ($properties['position'] != 'center')) {
                        $output .= 'margin-right: ' . $properties['margin_right'] . $make_important . ';' . "\r\n";
                        unset($properties['margin_right']);
                    }
                    // if the margin bottom is not blank, then add it and remove the property from the array
                    if ($properties['margin_bottom'] != '') {
                        $output .= 'margin-bottom: ' . $properties['margin_bottom'] . $make_important . ';' . "\r\n";
                        unset($properties['margin_bottom']);
                    }
                    // if there is a left margin, and if the position is not the center, then output the margin left property
                    if (($property == 'margin_left') && ($properties['margin_left'] != '') && ($properties['position'] != 'center')) {
                        $output .= 'margin-left: ' . $properties['margin_left'] . $make_important . ';' . "\r\n";
                        unset($properties['margin_left']);
                    }
                    break;
                case 'padding_top':
                case 'padding_right':
                case 'padding_bottom':
                case 'padding_left':
                    // if the padding is not blank, output and add !important to override style designer default padding, then remove from array
                    if ($properties['padding_top'] != '') {
                        $output .= 'padding-top: ' . $properties['padding_top'] . ' !important;' . "\r\n";
                        unset($properties['padding_top']);
                    }
                    if ($properties['padding_right'] != '') {
                        $output .= 'padding-right: ' . $properties['padding_right'] . ' !important;' . "\r\n";
                        unset($properties['padding_right']);
                    }
                    if ($properties['padding_bottom'] != '') {
                        $output .= 'padding-bottom: ' . $properties['padding_bottom'] . ' !important;' . "\r\n";
                        unset($properties['padding_bottom']);
                    }
                    if ($properties['padding_left'] != '') {
                        $output .= 'padding-left: ' . $properties['padding_left'] . ' !important;' . "\r\n";
                        unset($properties['padding_left']);
                    }
                    break;
                case 'position':
                    // if the postion has a value then set a float property or margins
                    if ($value != '') {
                        if ($value != 'center') {
                            $output .= 'float: ' . $value . ';' . "\r\n";
                            // else the position is set to center
                        } else {
                            $output .= 'margin-left: auto;' . "\r\n" . 'margin-right: auto;' . "\r\n";
                        }
                    }
                    break;
                // if width has a value, output and add !important to override style designer default padding
                case 'width':
                    if ($value != '') {
                        $output .= 'width: ' . $value . ' !important;' . "\r\n";
                    }
                    break;
                default:
                    if ($value != '') {
                        $output .= str_replace('_', '-', $property) . ': ' . $value . $make_important . ';' . "\r\n";
                    }
                    break;
            }
        }
        // if this is the primary buttons or secondary buttons object or their hover equivalents, then force values for rounded corners,
        // even if there are no properties because we need to override the rounded corners for form fields
        if (($object == 'primary_buttons') || ($object == 'primary_buttons_hover') || ($object == 'secondary_buttons') || ($object == 'secondary_buttons_hover')) {
            $properties['rounded_corners_toggle'] = 1;
            // if the top left property is blank, then set it to 0
            if ($properties['rounded_corner_top_left'] == '') {
                $properties['rounded_corner_top_left'] = 0;
            }
            // if the top right property is blank, then set it to 0
            if ($properties['rounded_corner_top_right'] == '') {
                $properties['rounded_corner_top_right'] = 0;
            }
            // if the bottom left property is blank, then set it to 0
            if ($properties['rounded_corner_bottom_left'] == '') {
                $properties['rounded_corner_bottom_left'] = 0;
            }
            // if the bottom right property is blank, then set it to 0
            if ($properties['rounded_corner_bottom_right'] == '') {
                $properties['rounded_corner_bottom_right'] = 0;
            }
        }
        // if rounded corners are enabled then output CSS for them
        if ($properties['rounded_corners_toggle'] == 1) {
            // if there is a top left corner radius then output CSS for it
            if ((string) $properties['rounded_corner_top_left'] !== '') {
                $output .= '-moz-border-radius-topleft: ' . pg_theme_css_px($properties['rounded_corner_top_left']) . $make_important . ';' . "\r\n" . '-webkit-border-top-left-radius: ' . pg_theme_css_px($properties['rounded_corner_top_left']) . $make_important . ';' . "\r\n" . 'border-top-left-radius: ' . pg_theme_css_px($properties['rounded_corner_top_left']) . $make_important . ';' . "\r\n";
            }
            // if there is a top right corner radius, then output CSS for it
            if ((string) $properties['rounded_corner_top_right'] !== '') {
                $output .= '-moz-border-radius-topright: ' . pg_theme_css_px($properties['rounded_corner_top_right']) . $make_important . ';' . "\r\n" . '-webkit-border-top-right-radius: ' . pg_theme_css_px($properties['rounded_corner_top_right']) . $make_important . ';' . "\r\n" . 'border-top-right-radius: ' . pg_theme_css_px($properties['rounded_corner_top_right']) . $make_important . ';' . "\r\n";
            }
            // if there is a bottom left corner radius, then output CSS for it
            if ((string) $properties['rounded_corner_bottom_left'] !== '') {
                $output .= '-moz-border-radius-bottomleft: ' . pg_theme_css_px($properties['rounded_corner_bottom_left']) . $make_important . ';' . "\r\n" . '-webkit-border-bottom-left-radius: ' . pg_theme_css_px($properties['rounded_corner_bottom_left']) . $make_important . ';' . "\r\n" . 'border-bottom-left-radius: ' . pg_theme_css_px($properties['rounded_corner_bottom_left']) . $make_important . ';' . "\r\n";
            }
            // if there is a bottom right corner radius, then output CSS for it
            if ((string) $properties['rounded_corner_bottom_right'] !== '') {
                $output .= '-moz-border-radius-bottomright: ' . pg_theme_css_px($properties['rounded_corner_bottom_right']) . $make_important . ';' . "\r\n" . '-webkit-border-bottom-right-radius: ' . pg_theme_css_px($properties['rounded_corner_bottom_right']) . $make_important . ';' . "\r\n" . 'border-bottom-right-radius: ' . pg_theme_css_px($properties['rounded_corner_bottom_right']) . $make_important . ';' . "\r\n";
            }
        }
        // If shadows are enabled then output CSS for them.
        if ($properties['shadows_toggle'] == 1) {
            // If the horizontal offset is blank, then set it to 0.
            if ($properties['shadow_horizontal_offset'] == '') {
                $properties['shadow_horizontal_offset'] = 0;
            }
            // If the veritical offset is blank, then set it to 0.
            if ($properties['shadow_vertical_offset'] == '') {
                $properties['shadow_vertical_offset'] = 0;
            }
            // Add horizontal and vertical offset values regardless of whether there is a value because those values are required.
            $output_shadow = pg_theme_css_px($properties['shadow_horizontal_offset']) . ' ' . pg_theme_css_px($properties['shadow_vertical_offset']);
            // If the shadow blur radius is not blank then add it.
            if ($properties['shadow_blur_radius'] != '') {
                $output_shadow .= ' ' . pg_theme_css_px($properties['shadow_blur_radius']);
            }
            // If the shadow color is not blank then add it.
            if ($properties['shadow_color'] != '') {
                $output_shadow .= ' #' . $properties['shadow_color'];
            }
            // Output shadow CSS properties.
            $output .= '-moz-box-shadow: ' . $output_shadow . $make_important . ';' . "\r\n" . '-webkit-box-shadow: ' . $output_shadow . $make_important . ';' . "\r\n" . 'box-shadow: ' . $output_shadow . $make_important . ';' . "\r\n";
        }
    }
    return $output;
}
// Gets the sequence of the given menu
function get_menu_sequence($menu_id, $parent_id = 0, $menu_sequence = array())
{
    global $page_names_in_menu_sequence;
    // if this is the first time we are running this function, then set the page names in menu sequence array
    if (is_array($page_names_in_menu_sequence) == false) {
        $page_names_in_menu_sequence = array();
    }
    // This level's items, from the menu read once for the request
    // (pg_menu_tree(), includes/fn/content.php).
    $menu_tree = pg_menu_tree($menu_id);
    $menu_items = isset($menu_tree['children'][(int) $parent_id]) ? $menu_tree['children'][(int) $parent_id] : array();
    // loop through all menu items in order to get child menu items, and add to the array
    foreach ($menu_items as $menu_item) {
        // An item linked to a page not yet in the sequence adds it, unless
        // the page is offline (Recycle Bin, drafts): its link leads nowhere.
        if (($menu_item['link_page_name'] != '') && (in_array($menu_item['link_page_name'], $page_names_in_menu_sequence) == false)
            && !pg_menu_page_offline($menu_item['link_page_folder_id'])) {
            // add the item's link page name to the array
            $page_names_in_menu_sequence[] = $menu_item['link_page_name'];
            // add the menu item to the array
            $menu_sequence[] = array(
                'name' => defined('FRONTEND_LANGUAGE') ? pg_tr_text($menu_item['name'], 'text') : $menu_item['name'],
                'link_page_name' => $menu_item['link_page_name']
            );
        }
        // if sub menu exists, then add sub menu content to the array
        if (!empty($menu_tree['counts'][(int) $menu_item['id']])) {
            $menu_sequence = get_menu_sequence($menu_id, $menu_item['id'], $menu_sequence);
        }
    }
    return $menu_sequence;
}

// ─────────────────────────────────────────────────────────────────────────────
// Smart active state
// ─────────────────────────────────────────────────────────────────────────────
// A navigation element whose designer switch "Smart active state" is on
// (props.smartActive) is rendered between <!--pg-active:begin--> and
// <!--pg-active:end--> markers (see _render_tree_node). At page-render time
// pg_apply_smart_active() looks inside each marked fragment for the link that
// points to the page being served and marks it active (class "active" and
// aria-current="page"), after clearing the active states that were set by
// hand in the designer. Elements without the switch are never touched, so
// hand-made states and every other use of the "active" class keep working.

/**
 * Resolve every smart-active fragment in $html and drop the markers.
 *
 * @param string     $html
 * @param array|null $ctx  array('page_name' => string, 'home' => bool) for the
 *                         page being served, or null to only strip the markers
 *                         (e-mail output has no "current page"). 'language'
 *                         names the language served; unset, the request's.
 * @return string
 */
function pg_apply_smart_active($html, $ctx = null)
{
    $begin = '<!--pg-active:begin-->';
    $end   = '<!--pg-active:end-->';

    if (strpos($html, '<!--pg-active:') === false) {
        return $html;
    }
    if (!is_array($ctx)) {
        return str_replace(array($begin, $end), '', $html);
    }

    $target = _pg_smart_active_target($ctx);

    // Innermost fragment first: the first end marker closes the last begin
    // marker before it. A switch nested in another one is simply resolved
    // twice, which gives the same result.
    $guard = 0;
    while ((($e = strpos($html, $end)) !== false) && ($guard++ < 500)) {
        $b = strrpos(substr($html, 0, $e), $begin);
        if ($b === false) {
            $html = substr($html, 0, $e) . substr($html, $e + strlen($end));
            continue;
        }
        $inner = substr($html, $b + strlen($begin), $e - $b - strlen($begin));
        $html  = substr($html, 0, $b) . _pg_smart_active_fragment($inner, $target) . substr($html, $e + strlen($end));
    }

    return str_replace(array($begin, $end), '', $html);
}

/**
 * What "the current page" looks like as a link: the requested path, the
 * page's own name path and, for the home page, the site root.
 */
function _pg_smart_active_target($ctx)
{
    $uri = defined('REQUEST_URL') ? (string) REQUEST_URL : (isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '');
    $raw_path = (string) parse_url($uri, PHP_URL_PATH);
    if ($raw_path === '' || $raw_path[0] !== '/') {
        $raw_path = '/' . $raw_path;
    }
    $base = defined('PATH') ? (string) PATH : '/';

    // On a translated page the request carries the language directory
    // (/en/about) while the links of the tree, compared below, do not yet:
    // the prefix is added to them on the way out (pg_tr_finalize()).
    if (defined('LANGUAGE_PATH') && (strpos($raw_path, (string) LANGUAGE_PATH) === 0)) {
        $raw_path = $base . substr($raw_path, strlen((string) LANGUAGE_PATH));
    } elseif (defined('LANGUAGE_PATH') && (rtrim($raw_path, '/') === rtrim((string) LANGUAGE_PATH, '/'))) {
        $raw_path = $base;
    }

    $current = _pg_smart_active_path($raw_path);
    $root    = _pg_smart_active_path($base);

    $exact = array($current => true);
    $page_name = isset($ctx['page_name']) ? (string) $ctx['page_name'] : '';
    if ($page_name !== '') {
        $exact[_pg_smart_active_path($base . encode_url_path($page_name))] = true;
    }
    if (!empty($ctx['home'])) {
        $exact[$root] = true;
    }

    $query = array();
    parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
    ksort($query);

    $hosts = array();
    foreach (array(isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '', defined('HOSTNAME') ? HOSTNAME : '') as $h) {
        $h = strtolower(preg_replace('~:\d+$~', '', trim((string) $h)));
        if ($h !== '') {
            $hosts[$h] = true;
        }
    }

    // The language the page is served in: a link carrying hreflang (a
    // language switcher's row) names this page in that language, so it is
    // compared by its language, never by its address.
    $language = '';
    if (isset($ctx['language'])) {
        $language = (string) $ctx['language'];
    } elseif (function_exists('pg_tr_ready') && pg_tr_ready()) {
        $language = pg_tr_active() ? (string) pg_tr_language() : (string) pg_tr_source_language();
    }

    return array(
        'current'  => $current,
        'root'     => $root,
        'exact'    => $exact,
        'query'    => $query,
        'dir'      => substr($raw_path, 0, strrpos($raw_path, '/') + 1),
        'hosts'    => $hosts,
        'language' => strtolower($language),
    );
}

/** Decode, resolve dot segments, drop the trailing slash, lower-case. */
function _pg_smart_active_path($path)
{
    $out = array();
    foreach (explode('/', rawurldecode((string) $path)) as $seg) {
        if ($seg === '' || $seg === '.') {
            continue;
        }
        if ($seg === '..') {
            array_pop($out);
            continue;
        }
        $out[] = $seg;
    }
    return mb_strtolower('/' . implode('/', $out));
}

/**
 * Normalize a link for comparison. Returns array(path, query) or null when
 * the link cannot point to a page of this site (anchor, mailto:, other host…).
 */
function _pg_smart_active_link($href, $target)
{
    $href = trim(html_entity_decode((string) $href, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($href === '' || $href[0] === '#') {
        return null;
    }
    if (preg_match('~^[a-z][a-z0-9+.\-]*:~i', $href) && !preg_match('~^https?:~i', $href)) {
        return null;
    }
    $parts = parse_url($href);
    if ($parts === false) {
        return null;
    }
    if (isset($parts['host'])) {
        if (!isset($target['hosts'][strtolower($parts['host'])])) {
            return null;
        }
        $path = isset($parts['path']) && $parts['path'] !== '' ? $parts['path'] : '/';
    } else {
        // "?sort=new" alone is a view of whatever page it sits on, not a menu link.
        if (!isset($parts['path']) || $parts['path'] === '') {
            return null;
        }
        $path = $parts['path'];
        if ($path[0] !== '/') {
            $path = $target['dir'] . $path;
        }
    }
    $query = array();
    if (isset($parts['query'])) {
        parse_str($parts['query'], $query);
        ksort($query);
    }
    return array(_pg_smart_active_path($path), $query);
}

/**
 * Attributes of a start tag, in source order: name (lower case), raw value
 * and the byte range of the whole "name=value" piece inside $attrs.
 */
function _pg_smart_active_attrs($attrs)
{
    $out = array();
    if (preg_match_all('~([^\s=/>"\']+)(?:\s*=\s*(?|"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?~', $attrs, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($m as $a) {
            $out[] = array(
                'name'  => strtolower($a[1][0]),
                'value' => (isset($a[2]) && $a[2][1] >= 0) ? $a[2][0] : '',
                'off'   => $a[0][1],
                'len'   => strlen($a[0][0]),
            );
        }
    }
    return $out;
}

/** Decoded value of an attribute (the first one wins, as in browsers), or null. */
function _pg_smart_active_attr($attrs, $name)
{
    foreach (_pg_smart_active_attrs($attrs) as $a) {
        if ($a['name'] === $name) {
            return html_entity_decode($a['value'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
    }
    return null;
}

/** Rebuild a start tag with classes added/removed and aria-current set. */
function _pg_smart_active_retag($name, $attrs, $add, $remove, $aria)
{
    $list = $attrs === '' ? array() : _pg_smart_active_attrs($attrs);
    $class_done = false;

    // Right to left, so earlier offsets stay valid while pieces change.
    for ($k = count($list) - 1; $k >= 0; $k--) {
        $a = $list[$k];
        $piece = null;
        if ($a['name'] === 'aria-current' && $aria !== null) {
            $piece = '';
        } elseif ($a['name'] === 'class' && !$class_done && !_pg_smart_active_has_earlier($list, $k, 'class')) {
            $class_done = true;
            $classes = preg_split('~\s+~', trim($a['value']), -1, PREG_SPLIT_NO_EMPTY);
            $classes = array_values(array_diff($classes, $remove));
            foreach ($add as $c) {
                if (!in_array($c, $classes, true)) {
                    $classes[] = $c;
                }
            }
            $piece = $classes ? 'class="' . implode(' ', $classes) . '"' : '';
        }
        if ($piece !== null) {
            $off = $a['off'];
            $len = $a['len'];
            if ($piece === '') {
                // Take the blank before a dropped attribute with it.
                while ($off > 0 && ctype_space($attrs[$off - 1])) {
                    $off--;
                    $len++;
                }
            }
            $attrs = substr_replace($attrs, $piece, $off, $len);
        }
    }

    $extra = '';
    if (!$class_done && $add) {
        $extra .= ' class="' . implode(' ', $add) . '"';
    }
    if ($aria === 'page') {
        $extra .= ' aria-current="page"';
    }
    if ($extra !== '') {
        if (preg_match('~\s*/\s*$~', $attrs, $m)) {
            $attrs = substr($attrs, 0, -strlen($m[0])) . $extra . $m[0];
        } else {
            $attrs = rtrim($attrs) . $extra;
        }
    }

    return '<' . $name . $attrs . '>';
}

function _pg_smart_active_has_earlier($list, $k, $name)
{
    for ($i = 0; $i < $k; $i++) {
        if ($list[$i]['name'] === $name) {
            return true;
        }
    }
    return false;
}

/** Mark the current-page link inside one fragment. */
function _pg_smart_active_fragment($html, $target)
{
    // Comments and raw-text elements are blanked out (same byte length) so
    // markup inside them is not taken for real elements.
    $scan = preg_replace_callback('~<!--.*?-->|<(script|style|textarea|template)\b[^>]*>.*?</\1\s*>~is', function ($m) {
        return str_repeat(' ', strlen($m[0]));
    }, $html);
    if (!is_string($scan) || strlen($scan) !== strlen($html)) {
        return $html;
    }
    if (!preg_match_all('~<(/?)([a-zA-Z][a-zA-Z0-9\-]*)((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>~', $scan, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        return $html;
    }

    $void = array('area'=>1,'base'=>1,'br'=>1,'col'=>1,'embed'=>1,'hr'=>1,'img'=>1,'input'=>1,'link'=>1,'meta'=>1,'param'=>1,'source'=>1,'track'=>1,'wbr'=>1);
    $els = array();
    $stack = array();
    foreach ($tags as $t) {
        $name = strtolower($t[2][0]);
        if ($t[1][0] === '/') {
            for ($k = count($stack) - 1; $k >= 0; $k--) {
                if ($els[$stack[$k]]['name'] === $name) {
                    for ($j = count($stack) - 1; $j >= $k; $j--) {
                        $els[$stack[$j]]['end'] = $t[0][1];
                    }
                    array_splice($stack, $k);
                    break;
                }
            }
            continue;
        }
        $attrs = substr($html, $t[3][1], strlen($t[3][0]));
        $cls = _pg_smart_active_attr($attrs, 'class');
        $els[] = array(
            'name'   => $name,
            'off'    => $t[0][1],
            'len'    => strlen($t[0][0]),
            'nameraw'=> $t[2][0],
            'attrs'  => $attrs,
            'class'  => $cls === null ? array() : preg_split('~\s+~', trim($cls), -1, PREG_SPLIT_NO_EMPTY),
            'parent' => $stack ? $stack[count($stack) - 1] : -1,
            'end'    => strlen($html),
        );
        $idx = count($els) - 1;
        if (!isset($void[$name]) && !preg_match('~/\s*$~', $attrs)) {
            $stack[] = $idx;
        }
    }

    $edits = array();
    $edit = function ($i, $add, $remove, $aria) use (&$edits) {
        if (!isset($edits[$i])) {
            $edits[$i] = array('add' => array(), 'remove' => array(), 'aria' => null);
        }
        $edits[$i]['add']    = array_merge($edits[$i]['add'], $add);
        $edits[$i]['remove'] = array_merge($edits[$i]['remove'], $remove);
        if ($aria !== null && $edits[$i]['aria'] !== 'page') {
            $edits[$i]['aria'] = $aria;
        }
    };

    // 1. Clear the states that were set by hand, and collect candidates.
    $languages = array();
    $exact = array();
    $prefix = array();
    $best_prefix = 0;
    foreach ($els as $i => $el) {
        $toggle = _pg_smart_active_attr($el['attrs'], 'data-bs-toggle');
        $is_nav_link = ($el['name'] === 'a') && ($toggle === null || $toggle === 'dropdown');
        $is_toggle = in_array('dropdown-toggle', $el['class'], true) || $toggle === 'dropdown';

        if (in_array('active', $el['class'], true) && ($el['name'] === 'li' || $is_nav_link || ($el['name'] === 'button' && $is_toggle))) {
            $edit($i, array(), array('active'), null);
        }
        if ($is_nav_link && _pg_smart_active_attr($el['attrs'], 'aria-current') !== null) {
            $edit($i, array(), array(), 'remove');
        }

        if (!$is_nav_link || $is_toggle || in_array('navbar-brand', $el['class'], true)) {
            continue;
        }
        // A link carrying hreflang is this page in another language: it is
        // the current one exactly when its language is the one served,
        // whatever its address (the source row's address is the address the
        // request is compared by on a translated page). Also when it is drawn
        // as a button (EN | TR side by side): its marking was cleared above.
        $hreflang = _pg_smart_active_attr($el['attrs'], 'hreflang');
        if ($hreflang !== null) {
            if ((trim($hreflang) !== '') && isset($target['language']) && (strtolower(trim($hreflang)) === $target['language'])) {
                $languages[] = $i;
            }
            continue;
        }
        if (in_array('btn', $el['class'], true)) {
            continue;
        }
        $href = _pg_smart_active_attr($el['attrs'], 'href');
        if ($href === null) {
            continue;
        }
        $link = _pg_smart_active_link($href, $target);
        if ($link === null) {
            continue;
        }
        list($path, $query) = $link;
        if (isset($target['exact'][$path])) {
            // Same path: a link carrying the very query of this request beats
            // a plain link, which beats a link to another view of the page.
            $tier = $query ? ($query == $target['query'] ? 3 : 1) : 2;
            $exact[$tier][] = $i;
        } elseif ($path !== $target['root'] && strpos($target['current'] . '/', $path . '/') === 0) {
            // A section link (/shop) stays lit on its sub pages (/shop/shoes).
            $len = strlen($path);
            if ($len > $best_prefix) {
                $best_prefix = $len;
                $prefix = array();
            }
            if ($len === $best_prefix) {
                $prefix[] = $i;
            }
        }
    }

    if ($exact) {
        krsort($exact);
        $chosen = reset($exact);
    } else {
        $chosen = $prefix;
    }

    // 2. Mark the chosen links, their menu item and the dropdown they sit in.
    // A language row lights its own menu item only: the switcher's button
    // names a language, not a section of the site.
    $language_rows = array_flip($languages);
    foreach (array_merge($chosen, $languages) as $i) {
        $edit($i, array('active'), array(), 'page');
        $li_done = false;
        $p = $els[$i]['parent'];
        while ($p >= 0) {
            $pel = $els[$p];
            if (!$li_done && $pel['name'] === 'li') {
                $li_done = true;
                if (in_array('nav-item', $pel['class'], true) || in_array('list-group-item', $pel['class'], true)) {
                    $edit($p, array('active'), array(), null);
                }
            }
            if (isset($language_rows[$i]) && in_array('dropdown-menu', $pel['class'], true)) {
                break;
            }
            if (in_array('dropdown-menu', $pel['class'], true) && $pel['parent'] >= 0) {
                $owner = $pel['parent'];
                $oel = $els[$owner];
                foreach ($els as $j => $cand) {
                    if ($cand['off'] <= $oel['off'] || $cand['off'] >= $oel['end']) {
                        continue;
                    }
                    if ($cand['off'] >= $pel['off'] && $cand['off'] < $pel['end']) {
                        continue;
                    }
                    if (($cand['name'] === 'a' || $cand['name'] === 'button')
                        && (in_array('dropdown-toggle', $cand['class'], true) || _pg_smart_active_attr($cand['attrs'], 'data-bs-toggle') === 'dropdown')) {
                        $edit($j, array('active'), array(), null);
                        break;
                    }
                }
                if ($oel['name'] === 'li' && in_array('nav-item', $oel['class'], true)) {
                    $edit($owner, array('active'), array(), null);
                }
                $li_done = true;
                $p = $owner;
                continue;
            }
            $p = $pel['parent'];
        }
    }

    if (!$edits) {
        return $html;
    }

    // 3. Rewrite the touched start tags, last first so offsets stay valid.
    krsort($edits);
    foreach ($edits as $i => $ed) {
        $el = $els[$i];
        $add = array_values(array_unique($ed['add']));
        $remove = array_values(array_diff(array_unique($ed['remove']), $add));
        $tag = _pg_smart_active_retag($el['nameraw'], $el['attrs'], $add, $remove, $ed['aria']);
        $html = substr_replace($html, $tag, $el['off'], $el['len']);
    }

    return $html;
}


// ========================= DESIGN FRAMEWORKS =====================================================
//
// The page framework a visual-editor design is built on. A design picks one
// when it is created and keeps it: style.style_framework (2026.4.5). The key
// decides which framework files the front end and the canvas load and which
// palette the editor offers. A design from before the column is Bootstrap 5,
// which is what every design was until then.
//
// A later framework (Bootstrap 6) is one more entry here: its files, and
// whether the Bootstrap palette applies to it. Callers ask an entry's flags
// (pg_design_framework_has()), never its key text, so a new key only needs
// its flags set right.

function pg_design_frameworks()
{
    return array(
        'bootstrap5' => array(
            'label'     => 'Bootstrap 5',
            'css'       => 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css',
            'js'        => 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js',
            // The version in the two addresses above; it changes with them.
            'version'   => '5.3.8',
            // The grid, the Bootstrap components and the blocks are written
            // against this version.
            'bootstrap' => true,
            // A classic (legacy) style moved into the editor.
            'legacy'    => false,
        ),
        'custom' => array(
            'label'     => lang('Custom'),
            'css'       => '',
            'js'        => '',
            'version'   => '',
            'bootstrap' => false,
            'legacy'    => false,
        ),
        // A classic style moved into the editor (Design, Edit in Visual
        // Page Editor, or the bulk move). It loads no framework files, like
        // a custom design: the style's own CSS and the frame component carry
        // the look. The key marks it so the editor and the Visual Designs
        // list can tell it from a design made in the editor. Never offered
        // for a new design.
        'legacy' => array(
            'label'     => lang('Legacy'),
            'css'       => '',
            'js'        => '',
            'version'   => '',
            'bootstrap' => false,
            'legacy'    => true,
        ),
    );
}

// Whether a framework key carries a flag of its registry entry ('bootstrap',
// 'legacy'). An unknown key reads as Bootstrap 5, like pg_design_framework().
function pg_design_framework_has($key, $flag)
{
    $fw = pg_design_framework($key);
    return !empty($fw[$flag]);
}

// A framework key the registry knows; anything else (an empty column, a key
// from a newer release) reads as Bootstrap 5.
function pg_design_framework_key($value)
{
    $value = is_scalar($value) ? strtolower(trim((string)$value)) : '';
    $all = pg_design_frameworks();
    return isset($all[$value]) ? $value : 'bootstrap5';
}

// The registry entry for a key, with the key itself.
function pg_design_framework($key)
{
    $key = pg_design_framework_key($key);
    $all = pg_design_frameworks();
    return array('key' => $key) + $all[$key];
}

// The Bootstrap Icons stylesheet a visual design loads: on the site, on the
// canvas and in the previews. The editor's icon picker lists the icons of the
// copy under assets/fonts/bootstrap-icons/, so this is the same version; an
// older one draws the newer icons the picker offers as empty boxes.
function pg_design_icons_url()
{
    return 'https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css';
}

// Whether a stylesheet address is a Bootstrap Icons sheet. A design that
// links its own (an import keeps the project's) is not given the stock one
// on top of it: the same classes twice and two copies of the font.
function pg_design_is_icons_url($url)
{
    return (bool) preg_match('~bootstrap-icons~i', (string) $url);
}

// Whether a design asset row (style_custom_css / style_custom_js) loads on a
// page. `pages` lists the pages the row is limited to, as page ids, or as
// `tab:<key>` for a page the editor had not saved yet (the save turns it into
// the id). No list, or an empty one, means every page of the design.
function pg_design_asset_on_page($entry, $page_id)
{
    if (!is_array($entry) || empty($entry['pages']) || !is_array($entry['pages'])) return true;
    foreach ($entry['pages'] as $ref) {
        if (is_scalar($ref) && (string) $ref === (string) (int) $page_id) return true;
    }
    return false;
}

// The address a linked asset row (external-css / external-js) loads on the
// page, '' when it is none the page prints. {path} and {software_directory}
// are filled in first, with the raw PATH and SOFTWARE_DIRECTORY (the caller
// escapes the address once when it prints it): a classic style's files are
// written "{path}name", which is neither an http(s) address nor root-relative,
// so the check below refused them before the page filled them in. The row
// itself keeps the placeholders.
function pg_design_asset_address($content, $path, $software_directory)
{
    $url = trim((string) $content);
    if ($url === '') return '';
    $url = trim(pg_designer_resolve_output_placeholders($url, (string) $path, (string) $software_directory));
    if ($url === '') return '';
    // Absolute URLs (http/https) and root-relative ones: the file picker
    // gives "/filename.css" (OUTPUT_PATH is a root-relative path such as
    // "/"), which FILTER_VALIDATE_URL refuses.
    return (filter_var($url, FILTER_VALIDATE_URL) || strpos($url, '/') === 0) ? $url : '';
}

// A design's script list (page_custom_js / style_custom_js) as the page reads
// it: whatever JSON decodes to an array, an object included; null for legacy
// plain code. The page printer and the Security Scan both call this, so the
// scan reads the entries the page prints. A JSON text that decodes to an
// array starts with `[` or `{`, so other text (a long region) is refused
// without decoding.
function pg_design_asset_list($json)
{
    if (!is_string($json)) return null;
    $start = ltrim($json, " \t\n\r");
    if ($start === '' || ($start[0] !== '[' && $start[0] !== '{')) return null;
    $list = json_decode($json, true);
    return is_array($list) ? $list : null;
}

// Whether a script list entry is a sentinel row: it prints the software's own
// CDN script (Bootstrap's bundle, jQuery) at its position, not its content.
// Every other `meta` value is printed by its type like any entry.
function pg_design_asset_is_sentinel($entry)
{
    return is_array($entry) && isset($entry['meta'])
        && in_array($entry['meta'], array('bootstrap-js', 'jquery-js'), true);
}

// A script list's `json` entry as the page prints it: a data block. `</` in
// the content is written `<\/` (the same JSON value), so `</script>` in it
// cannot end the block and open a script of its own.
function pg_design_asset_json_block($name, $content)
{
    return '<script type="application/json" id="' . htmlspecialchars((string) $name, ENT_QUOTES, 'UTF-8') . '">' . "\n"
        . str_replace('</', '<\\/', (string) $content) . "\n</script>\n";
}

// The design's asset list (style_custom_css / style_custom_js JSON) with its
// page references moved to new pages: `$prefix<key>` becomes the page id
// $ids[<key>]. The editor's save turns `tab:<key>` into the ids it has just
// handed out, a design made from a template turns `key:<template page key>`
// into its own, a duplicated design maps the original's ids ($prefix '') to
// the copies'. A reference with no match stays as it is (a tab that was
// closed matches no page). Returns the JSON untouched when nothing moved.
function pg_designer_resolve_asset_page_refs($json, $prefix, $ids)
{
    $list = json_decode((string) $json, true);
    if (!is_array($list) || !$ids) return $json;
    $prefix = (string) $prefix;
    $changed = false;
    foreach ($list as $i => $entry) {
        if (!is_array($entry) || empty($entry['pages']) || !is_array($entry['pages'])) continue;
        $refs = array();
        foreach ($entry['pages'] as $ref) {
            $ref = is_scalar($ref) ? (string) $ref : '';
            $key = ($prefix === '' || strncmp($ref, $prefix, strlen($prefix)) === 0) ? substr($ref, strlen($prefix)) : null;
            if ($key !== null && $key !== false && isset($ids[$key])) {
                $ref = (string) (int) $ids[$key];
                $changed = true;
            }
            if ($ref !== '' && !in_array($ref, $refs, true)) $refs[] = $ref;
        }
        $list[$i]['pages'] = $refs;
    }
    return $changed ? json_encode($list, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $json;
}

// The design's asset list as one of its pages loads it, for a page that
// leaves to become a design of its own: the files limited to other pages go,
// and the ones limited to this page load everywhere (the new design has no
// other page). Returns the JSON untouched when nothing is limited.
function pg_design_assets_for_page($json, $page_id)
{
    $list = json_decode((string) $json, true);
    if (!is_array($list)) return $json;
    $out = array();
    $changed = false;
    foreach ($list as $entry) {
        if (!is_array($entry) || !isset($entry['pages'])) { $out[] = $entry; continue; }
        $changed = true;
        if (!pg_design_asset_on_page($entry, $page_id)) continue;
        unset($entry['pages']);
        $out[] = $entry;
    }
    return $changed ? json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $json;
}

// The framework columns (style_framework, style_template,
// style_template_version) exist - 2026.4.5.
function pg_style_framework_ready($recheck = false)
{
    static $cached = null;
    if ($cached !== null && !$recheck) return $cached;
    $cached = false;
    if (!isset(db::$con) || !db::$con) return false;
    $result = @mysqli_query(db::$con,
        "SHOW COLUMNS FROM style WHERE Field IN ('style_framework', 'style_template', 'style_template_version')");
    $cached = ($result && @mysqli_num_rows($result) == 3);
    return $cached;
}

// ========================= DESIGN TEMPLATES ======================================================
//
// Ready-made designs the editor can start from. Each template is one file in
// includes/design_templates/, returning its description and its pages. They
// ship with the software, so a template changes only with an update; its
// version is recorded on the design made from it (style_template_version) so
// a later release can tell which edition a design started from.
//
// A template is only a starting point: choosing one opens its pages as
// unsaved tabs. Nothing is written until the operator publishes, except the
// system widgets and shared components the pages place (the header, the
// footer, a band several pages carry) - each is a row of its own that the
// canvas draws from, the same as one dropped from the palette. Leaving the
// editor without publishing discards them (pg_design_template_discard());
// one left behind anyway (a closed browser) is used again the next time the
// same template is opened, instead of piling up.

// A template's id, version and framework as the gallery and the editor read
// them: a version that is not x.y.z reads as 1.0.0, an unknown framework as
// Bootstrap 5.
function _pg_tpl_normalize($tpl, $id)
{
    $tpl['id']        = $id;
    $tpl['version']   = (isset($tpl['version']) && preg_match('/^\d+\.\d+\.\d+$/', (string)$tpl['version'])) ? (string)$tpl['version'] : '1.0.0';
    $tpl['framework'] = pg_design_framework_key(isset($tpl['framework']) ? $tpl['framework'] : '');
    return $tpl;
}

// Every template, keyed by id, in the order they are offered: the ones that
// ship with the software (includes/design_templates/), then the ones made
// from a design (includes/fn/design_templates_custom.php), which share the
// shape and are opened the same way.
function pg_design_templates()
{
    static $templates = null;
    if ($templates !== null) return $templates;
    $templates = array();
    $files = glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php');
    if ($files) sort($files);
    foreach ($files ? $files : array() as $file) {
        $tpl = _pg_tpl_builtin_load($file);
        if ($tpl) $templates[$tpl['id']] = $tpl;
    }
    _pg_tpl_add_custom($templates);
    _pg_tpl_sort($templates);
    return $templates;
}

// One shipped template file as the list offers it, or null: a bad file
// name, a file without pages, or a template made for a feature the site
// does not use (a store without the shop), which is not offered at all.
function _pg_tpl_builtin_load($file)
{
    $id = basename((string)$file, '.php');
    if (!preg_match('/^[a-z0-9-]{1,64}$/', $id) || !is_file($file)) return null;
    $tpl = _pg_tpl_include($file);
    if (!is_array($tpl) || empty($tpl['pages']) || !is_array($tpl['pages'])) return null;
    if (!_pg_tpl_requirement_met(isset($tpl['requires']) ? $tpl['requires'] : '')) return null;
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_links.php');
    $tpl = pg_withdrawal_template_footer($tpl);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_way_back.php');
    $tpl = pg_design_template_way_back($tpl);
    require_once(PG_FUNCTIONS_DIR . '/includes/translate/content.php');
    $tpl = pg_tr_template_record_widgets($tpl);
    $tpl['builtin'] = true;
    return _pg_tpl_normalize($tpl, $id);
}

// Adds the templates made from a design to $templates; a shipped template
// keeps its id.
function _pg_tpl_add_custom(&$templates)
{
    if (!function_exists('pg_design_templates_custom') || !pg_design_template_custom_ready()) return;
    foreach (pg_design_templates_custom() as $id => $tpl) {
        if (isset($templates[$id])) continue;
        if (!_pg_tpl_requirement_met(isset($tpl['requires']) ? $tpl['requires'] : '')) continue;
        $templates[$id] = _pg_tpl_normalize($tpl, $id);
    }
}

// The order the templates are offered in: their 'order', 100 by default.
function _pg_tpl_sort(&$templates)
{
    uasort($templates, function ($a, $b) {
        return (isset($a['order']) ? (int)$a['order'] : 100) - (isset($b['order']) ? (int)$b['order'] : 100);
    });
}

// Every template as the editor home lists it, keyed and ordered as
// pg_design_templates(): each without its pages' trees, its widgets, shared
// components and assets, with the pages a preview can show worked out first
// ('preview_pages', which pg_design_template_preview_pages() then gives).
// Whole, the shipped templates take some 250 MB of memory; read and
// thinned one at a time, the list takes a few. Enough for
// pg_design_template_summary(), pg_design_template_theme() and the
// template cards; never for drawing or opening a template.
function pg_design_templates_light()
{
    static $light = null;
    if ($light !== null) return $light;
    $light = array();
    $files = glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php');
    if ($files) sort($files);
    foreach ($files ? $files : array() as $file) {
        $tpl = _pg_tpl_builtin_load($file);
        if ($tpl) $light[$tpl['id']] = pg_design_template_thin($tpl);
        unset($tpl);
        // A template read whole leaves circular references behind (some 4 MB
        // each), which an older PHP keeps past its memory_limit.
        gc_collect_cycles();
    }
    $custom = array();
    _pg_tpl_add_custom($custom);
    foreach ($custom as $id => $tpl) {
        if (!isset($light[$id])) $light[$id] = pg_design_template_thin($tpl);
    }
    unset($custom);
    _pg_tpl_sort($light);
    return $light;
}

// A template without what only drawing or opening it needs: its pages keep
// every setting but the tree, and the pages a preview can show are kept
// beside them. Pure.
function pg_design_template_thin($tpl)
{
    if (!is_array($tpl)) return $tpl;
    $preview = pg_design_template_preview_pages($tpl);
    unset($tpl['widgets'], $tpl['shared'], $tpl['assets']);
    $pages = array();
    foreach ((isset($tpl['pages']) && is_array($tpl['pages'])) ? $tpl['pages'] : array() as $p) {
        if (is_array($p)) $p['tree'] = array();
        $pages[] = $p;
    }
    $tpl['pages'] = $pages;
    $tpl['preview_pages'] = $preview;
    return $tpl;
}

// The moment the shipped templates date their samples from: the time it was
// first asked for in this request. A template is read in parts and kept
// (pg_design_template()), so a part that read the clock itself could fall on
// the other side of midnight and date an event a day off its twin.
function pg_design_template_now()
{
    static $now = null;
    if ($now === null) $now = time();
    return $now;
}

// The day of pg_design_template_now() as Y-m-d, in the default time zone.
function pg_design_template_today()
{
    return date('Y-m-d', pg_design_template_now());
}

// Runs a template file in a scope of its own: the variables it sets while
// building its pages (an $id in a loop) cannot overwrite the list above. The
// one place a template is read: what the templates name is loaded here.
function _pg_tpl_include($file)
{
    pg_widget_load('template');
    return include $file;
}

// One template, or null, read alone: its own file, or its own row for one
// made from a design (so one written earlier in this request, as the
// Migration installs them, is found too). Reading the whole list to find
// one cost every template picture of the New design window some 250 MB and
// seconds.
function pg_design_template($id)
{
    static $one = array();
    $id = is_scalar($id) ? (string)$id : '';
    if (!preg_match('/^[a-z0-9-]{1,64}$/', $id)) return null;
    if (array_key_exists($id, $one)) return $one[$id];
    $file = PG_FUNCTIONS_DIR . '/includes/design_templates/' . $id . '.php';
    if (is_file($file)) {
        // In the words of the store's country (its tax, the sample number).
        $tpl = pg_design_template_for_store(_pg_tpl_builtin_load($file));
    } else {
        $tpl = function_exists('pg_design_template_custom_get') ? pg_design_template_custom_get($id) : null;
        if ($tpl && !_pg_tpl_requirement_met(isset($tpl['requires']) ? $tpl['requires'] : '')) $tpl = null;
    }
    // A template written later in this request is read again.
    if ($tpl) $one[$id] = $tpl;
    return $tpl;
}

// What the gallery shows of a template - no trees.
function pg_design_template_summary($tpl)
{
    $pages = array();
    foreach ($tpl['pages'] as $p) {
        if (!_pg_tpl_requirement_met(isset($p['requires']) ? $p['requires'] : '')) continue;
        $pages[] = isset($p['title']) ? (string)$p['title'] : '';
    }
    $fw = pg_design_framework($tpl['framework']);
    $theme = pg_design_template_theme($tpl);
    return array(
        'id'          => $tpl['id'],
        'name'        => isset($tpl['name']) ? (string)$tpl['name'] : $tpl['id'],
        'version'     => $tpl['version'],
        'framework'   => $fw['key'],
        'framework_label' => $fw['label'],
        'framework_version' => isset($fw['version']) ? (string)$fw['version'] : '',
        // Shipped with the software (cannot be deleted), or made from a
        // design (row_id: its design_template row).
        'builtin'     => !empty($tpl['builtin']),
        'row_id'      => isset($tpl['row_id']) ? (int)$tpl['row_id'] : 0,
        'description' => isset($tpl['description']) ? (string)$tpl['description'] : '',
        'icon'        => isset($tpl['icon']) ? (string)$tpl['icon'] : 'bi-grid-1x2',
        // The drawing it is shown with (pg_design_thumb_svg()).
        'thumb'       => (isset($tpl['thumb']) && is_string($tpl['thumb'])) ? $tpl['thumb'] : '',
        'pages'       => $pages,
        'look'        => $theme['look'],
        'palette'     => $theme['palette'],
        'highlights'  => (isset($tpl['highlights']) && is_array($tpl['highlights'])) ? array_values(array_map('strval', $tpl['highlights'])) : array(),
    );
}

// The look and the colour palette a template is made for, each checked
// against the built-in ones: the first of its 'looks' and 'palettes' lists
// (pg_design_template_suggestions()), else its single 'look' and
// 'palette'. null where the template names none, or one this installation
// does not have: the pickers then keep their own default.
function pg_design_template_theme($tpl)
{
    $out = array('look' => null, 'palette' => null);
    if (!is_array($tpl) || !function_exists('pg_design_looks')) return $out;
    if (isset($tpl['look']) && is_string($tpl['look'])) {
        $looks = pg_design_looks();
        if ($tpl['look'] === '' || isset($looks[$tpl['look']])) $out['look'] = $tpl['look'];
    }
    if (isset($tpl['palette']) && is_string($tpl['palette'])) {
        $palettes = pg_design_palettes();
        if ($tpl['palette'] === '' || isset($palettes[$tpl['palette']])) $out['palette'] = $tpl['palette'];
    }
    $sug = pg_design_template_suggestions($tpl);
    if (isset($tpl['looks']) && $sug['looks']) $out['look'] = $sug['looks'][0];
    if (isset($tpl['palettes']) && $sug['palettes']) $out['palette'] = $sug['palettes'][0];
    return $out;
}

// How many palettes and looks a template may suggest.
function pg_design_template_suggestion_limits()
{
    return array('palettes' => 3, 'looks' => 2);
}

/**
 * The palettes and looks a template suggests, in its order: its top-level
 * 'palettes' (up to three) and 'looks' (up to two), else its single
 * 'palette' and 'look'. The first of each is worn at Publish; the Theme
 * pane lists them all first, under "Suggested for this template". A key
 * this installation does not have, a repeat or a non-string is dropped.
 *
 * @param array|null $tpl a template (shipped or made from a design)
 * @return array array('palettes' => string[], 'looks' => string[])
 */
function pg_design_template_suggestions($tpl)
{
    $out = array('palettes' => array(), 'looks' => array());
    if (!is_array($tpl) || !function_exists('pg_design_looks')) return $out;
    $have   = array('palettes' => pg_design_palettes(), 'looks' => pg_design_looks());
    $single = array('palettes' => 'palette', 'looks' => 'look');
    $limits = pg_design_template_suggestion_limits();
    foreach ($have as $list => $known) {
        if (isset($tpl[$list]) && is_array($tpl[$list])) {
            $keys = $tpl[$list];
        } else {
            $keys = isset($tpl[$single[$list]]) ? array($tpl[$single[$list]]) : array();
        }
        foreach ($keys as $k) {
            if (count($out[$list]) >= $limits[$list]) break;
            if (!is_string($k) || $k === '' || !isset($known[$k]) || in_array($k, $out[$list], true)) continue;
            $out[$list][] = $k;
        }
    }
    return $out;
}

/**
 * A template's ready themes for the theme picker, in order: its first
 * suggested look with each suggested palette, then its second look with
 * each (pg_design_template_suggestions()). The first pair is the one the
 * template wears (pg_design_template_theme()), so where the template names
 * a single look or palette that has no suggestion (the empty key), that
 * worn value stands in. A template that leaves its look or its palette to
 * the picker's default, or no template, has none.
 *
 * @param array|null $tpl a template (shipped or made from a design)
 * @return array[] each array('look' => string, 'palette' => string)
 */
function pg_design_template_pairs($tpl)
{
    $sug   = pg_design_template_suggestions($tpl);
    $theme = pg_design_template_theme($tpl);
    $looks    = $sug['looks'];
    $palettes = $sug['palettes'];
    if ($theme['look'] !== null && (!$looks || $looks[0] !== $theme['look'])) {
        $looks = array_values(array_unique(array_merge(array($theme['look']), $looks)));
    }
    if ($theme['palette'] !== null && (!$palettes || $palettes[0] !== $theme['palette'])) {
        $palettes = array_values(array_unique(array_merge(array($theme['palette']), $palettes)));
    }
    $pairs = array();
    if (!$looks || !$palettes) return $pairs;
    foreach ($looks as $look) {
        foreach ($palettes as $palette) {
            $pairs[] = array('look' => (string)$look, 'palette' => (string)$palette);
        }
    }
    return $pairs;
}

/**
 * What is wrong with a template's 'palettes' and 'looks' lists, one line
 * each (the test over the shipped templates expects none): a list that is
 * not a list, too long, a key that is not a built-in palette or look, or a
 * key named twice. A template without the lists has nothing wrong.
 *
 * @param array $tpl
 * @return string[]
 */
function pg_design_template_suggestions_unknown($tpl)
{
    $bad = array();
    if (!is_array($tpl)) return $bad;
    $have   = array('palettes' => pg_design_palettes(), 'looks' => pg_design_looks());
    $limits = pg_design_template_suggestion_limits();
    foreach ($have as $list => $known) {
        if (!array_key_exists($list, $tpl)) continue;
        $keys = $tpl[$list];
        if (!is_array($keys) || array_values($keys) !== $keys || !$keys) {
            $bad[] = $list . ': not a list';
            continue;
        }
        if (count($keys) > $limits[$list]) $bad[] = $list . ': more than ' . $limits[$list];
        $seen = array();
        foreach ($keys as $k) {
            $name = is_scalar($k) ? (string)$k : gettype($k);
            if (!is_string($k) || !isset($known[$k])) {
                $bad[] = $list . ': ' . $name;
            } elseif (isset($seen[$k])) {
                $bad[] = $list . ': ' . $name . ' twice';
            }
            if (is_string($k)) $seen[$k] = true;
        }
    }
    return $bad;
}

/**
 * A page name as a template's page gets it: plain letters, a space as a
 * dash ("menü" is "menu", "bilans de santé" is "bilans-de-sante"), so its
 * address reads the same when it is copied. A name in plain letters already
 * stays as it is, and the slashes of a name in parts are kept. '' for a name
 * in a script an address is not written from (Arabic, Chinese). Pure.
 *
 * @param mixed $name
 * @return string
 */
function pg_design_template_plain_name($name)
{
    $name = is_scalar($name) ? trim((string)$name) : '';
    if (preg_match('~^[A-Za-z0-9._\-\[\]/]*$~', $name)) return $name;
    $parts = array();
    foreach (explode('/', $name) as $part) {
        $part = pg_ascii_file_name(preg_replace('/\s+/', '-', trim($part)));
        if ($part !== '') $parts[] = $part;
    }
    return implode('/', $parts);
}

/**
 * The name a template's page asks for: its `name` in plain letters, else
 * its key. Opening the template, Publish onto a site that has pages and the
 * widget gallery all read it here. Pure.
 *
 * @param array $page an entry of the template's `pages`
 * @return string
 */
function pg_design_template_page_name($page)
{
    foreach (array('name', 'key') as $field) {
        $name = isset($page[$field]) ? pg_design_template_plain_name($page[$field]) : '';
        if ($name !== '') return $name;
    }
    return 'page';
}

/**
 * The names a template's pages open with, key => name, in the pages' order:
 * the one each asks for (pg_design_template_page_name()), numbered when the
 * site or an earlier page of the template has it. $keep: the names as they
 * are written, for a design carried from another site, whose pages keep
 * their addresses. Pure when $is_free is.
 *
 * @param array         $pages   the template's pages
 * @param bool          $keep
 * @param callable|null $is_free function (string $name): bool, whether the
 *                               site has no use of the name; null asks it
 * @return array
 */
function pg_design_template_open_names($pages, $keep = false, $is_free = null)
{
    $taken = array();
    $names = array();
    foreach ($pages as $p) {
        $key  = (string)$p['key'];
        $base = $keep ? (isset($p['name']) ? $p['name'] : $key) : pg_design_template_page_name($p);
        $name = _pg_tpl_unique_page_name($base, $taken, $is_free);
        $taken[mb_strtolower($name, 'UTF-8')] = true;
        $names[$key] = $name;
    }
    return $names;
}

// A page name nobody uses yet: the one given, else with -2, -3 … A
// bracketed suffix (get_unique_name()) would be part of the address.
// $is_free: whether the site has no use of a name; null asks the site.
function _pg_tpl_unique_page_name($base, $taken, $is_free = null)
{
    $base = trim((string)$base);
    if ($base === '') $base = 'page';
    for ($n = 1; $n < 500; $n++) {
        $name = ($n === 1) ? $base : $base . '-' . $n;
        $lower = mb_strtolower($name, 'UTF-8');
        if (isset($taken[$lower])) continue;
        if (!($is_free ? call_user_func($is_free, $name) : check_name_availability(array('name' => $name)))) continue;
        return $name;
    }
    return $base . '-' . time();
}

/**
 * The page names a template design's first save writes. Pure.
 *
 * The names are chosen when the template opens (_pg_tpl_unique_page_name())
 * and nothing holds them until the design is saved, so another design, an
 * operator or a file may have taken one in the meantime. Such a name moves
 * on to the next free one: "anasayfa-4" to "anasayfa-5" and on, a name
 * without a number to "-2" and on. A name another tab of the same save
 * carries is never chosen. Free names stay as they are.
 *
 * @param array    $names    tab key => page name, in tab order
 * @param callable $is_taken function (string $name): bool, whether the site
 *                           already uses the name
 * @return array tab key => page name
 */
function pg_design_template_free_page_names($names, $is_taken)
{
    $names = is_array($names) ? $names : array();
    $held = array();
    foreach ($names as $name) $held[mb_strtolower(trim((string)$name), 'UTF-8')] = true;
    $out = array();
    foreach ($names as $key => $name) {
        $name = trim((string)$name);
        if ($name === '' || !call_user_func($is_taken, $name)) {
            $out[$key] = $name;
            continue;
        }
        if (preg_match('/^(.*\S)-(\d+)$/u', $name, $m)) {
            $base = $m[1];
            $n = (int)$m[2] + 1;
        } else {
            $base = $name;
            $n = 2;
        }
        $new = $name;
        for ($tries = 0; $tries < 500; $tries++, $n++) {
            $candidate = $base . '-' . $n;
            $lower = mb_strtolower($candidate, 'UTF-8');
            if (isset($held[$lower]) || call_user_func($is_taken, $candidate)) continue;
            $new = $candidate;
            break;
        }
        $held[mb_strtolower($new, 'UTF-8')] = true;
        $out[$key] = $new;
    }
    return $out;
}

/**
 * Point the links of a template design at the addresses its pages were
 * saved under (pg_design_template_free_page_names()). Pure.
 *
 * $value is a tree, a setting or JSON text; every string in it is read. An
 * old address is replaced where it is a whole value or a quoted attribute
 * value, and may carry a query, a fragment or an address below the page
 * ("/iletisim-4?x", "#form", "/magaza-2/Taki"); "/iletisim-40" and an
 * address in running text stay as they are.
 *
 * @param mixed $value
 * @param array $map old address => new address
 * @return mixed
 */
function pg_design_template_relink($value, $map)
{
    if (!$map) return $value;
    if (is_array($value)) {
        foreach ($value as $k => $v) $value[$k] = pg_design_template_relink($v, $map);
        return $value;
    }
    if (!is_string($value) || $value === '') return $value;
    foreach ($map as $old => $new) {
        $old = (string)$old;
        if ($old === '' || strpos($value, $old) === false) continue;
        $value = preg_replace(
            '/(?<=^|["\'])' . preg_quote($old, '/') . '(?=$|["\'?#\/\\\\])/u',
            str_replace(array('\\', '$'), array('\\\\', '\\$'), (string)$new),
            $value);
    }
    return $value;
}

// Replace the template's placeholders in every string of a tree or a
// setting: {{page:<key>}} the address of that template page, {{tab:<key>}}
// the page as a page picker names a tab that has no id yet (resolved to the
// page id when it is published, pg_designer_resolve_tab_refs()),
// {{folder:<key>}} the id of that template folder, {{product_group:root}}
// the id of the site's top product group (or of a group of the template's
// own catalog, by its key), {{product_group_path:<key>}} that group's
// address on a catalog page, {{product_group_image:<key>}} its picture,
// {{contact_group:<key>}} the id of a contact group the template made,
// {{ad_region:<key>}} the name of its sample ad region (the ad widget names a
// region by its name), {{queue_place:<key>}} the number of its sample queue
// place, for queue.php?place=,
// {{site_name}}, {{year}}.
// {{tab:<key>}} may also be the page a link to another page opens
// (props._bindParams.href.page_id in a widget tree); Publish resolves it
// there too (pg_sw_page_link_resolve_tabs()).
// Walks props, _attrs and children.
// {{year}} is the digits of the day, but in the copyright line of a content
// node's text, where it is a marked year (pg_year_mark()).
function _pg_tpl_fill($node, $vars)
{
    if (is_array($node)) {
        if (isset($node['type'], $node['props']['text'], $vars['year']) && $node['type'] === 'content' && is_string($node['props']['text'])
            && in_array(isset($node['props']['contentType']) ? $node['props']['contentType'] : '', array('heading', 'link', 'paragraph', 'span', 'text'), true)) {
            $node['props']['text'] = pg_year_mark($node['props']['text'], $vars['year']);
        }
        foreach ($node as $k => $v) $node[$k] = _pg_tpl_fill($v, $vars);
        return $node;
    }
    if (!is_string($node) || strpos($node, '{{') === false) return $node;
    // A value that is a folder and nothing else becomes the folder's id as a
    // number, the way the settings that hold one store it.
    if (preg_match('/^\{\{folder:([a-z0-9_-]+)\}\}$/', $node, $fm)) {
        return isset($vars['folders'][$fm[1]]) ? (int)$vars['folders'][$fm[1]] : 0;
    }
    // A product group the same way: a catalog widget stores the group it
    // lists as a number. 0 when the site has no such group.
    if (preg_match('/^\{\{product_group:([a-z0-9_-]+)\}\}$/', $node, $gm)) {
        return isset($vars['product_groups'][$gm[1]]) ? (int)$vars['product_groups'][$gm[1]] : 0;
    }
    // A contact group too: a form's "add to contact group" setting.
    if (preg_match('/^\{\{contact_group:([a-z0-9_-]+)\}\}$/', $node, $cm)) {
        return isset($vars['contact_groups'][$cm[1]]) ? (int)$vars['contact_groups'][$cm[1]] : 0;
    }
    // A product of the template's catalog by its key (a form's fee product):
    // its id as a number, 0 when the site has none (no shop).
    if (preg_match('/^\{\{product:([a-z0-9_-]+)\}\}$/', $node, $pm)) {
        return isset($vars['products'][$pm[1]]) ? (int)$vars['products'][$pm[1]] : 0;
    }
    if (preg_match('/^\{\{queue_place:([a-z0-9_-]+)\}\}$/', $node, $qm)) {
        return isset($vars['queue_places'][$qm[1]]) ? (int)$vars['queue_places'][$qm[1]] : 0;
    }
    return preg_replace_callback('/\{\{([a-z_]+)(?::([a-z0-9_-]+))?\}\}/', function ($m) use ($vars) {
        $key = isset($m[2]) ? $m[2] : '';
        if ($m[1] === 'page') {
            return isset($vars['pages'][$key]) ? $vars['pages'][$key] : '#';
        }
        if ($m[1] === 'tab') {
            return isset($vars['tabs'][$key]) ? 'tab:' . $vars['tabs'][$key] : '0';
        }
        // A page by the name it gets on this site (a setting that names a
        // page by its name, like the Tag Cloud's search page); '' when the
        // site does not get the page.
        if ($m[1] === 'page_name') {
            return isset($vars['page_names'][$key]) ? (string)$vars['page_names'][$key] : '';
        }
        if ($m[1] === 'folder') {
            return isset($vars['folders'][$key]) ? (string)(int)$vars['folders'][$key] : '0';
        }
        if ($m[1] === 'product_group') {
            return isset($vars['product_groups'][$key]) ? (string)(int)$vars['product_groups'][$key] : '0';
        }
        // The group's address on a catalog page (/<catalog page>/<address>).
        if ($m[1] === 'product_group_path') {
            return isset($vars['product_group_paths'][$key]) ? rawurlencode((string)$vars['product_group_paths'][$key]) : '';
        }
        // The group's picture; a sample photo where the site has none (the
        // installer's preview, a site without the shop).
        if ($m[1] === 'product_group_image') {
            return isset($vars['product_group_images'][$key]) && $vars['product_group_images'][$key] !== ''
                ? (string)$vars['product_group_images'][$key]
                : 'https://picsum.photos/seed/pinegrap-' . $key . '/800/600';
        }
        if ($m[1] === 'contact_group') {
            return isset($vars['contact_groups'][$key]) ? (string)(int)$vars['contact_groups'][$key] : '0';
        }
        if ($m[1] === 'product') {
            return isset($vars['products'][$key]) ? (string)(int)$vars['products'][$key] : '0';
        }
        if ($m[1] === 'ad_region') {
            return isset($vars['ad_regions'][$key]) ? (string)$vars['ad_regions'][$key] : '';
        }
        if ($m[1] === 'queue_place') {
            return isset($vars['queue_places'][$key]) ? (string)(int)$vars['queue_places'][$key] : '0';
        }
        return isset($vars[$m[1]]) ? $vars[$m[1]] : $m[0];
    }, $node);
}

// The catalog's top product group, for {{product_group:root}}: the group
// without a parent that the others descend from ("All Product Groups" on a
// fresh site). A catalog widget set to it lists the categories and the
// variant sets as cards; set to 0 it lists every product flat, each variant
// on a card of its own. A variant set saved without a parent sits at the top
// too, so the category with the most groups under it is taken, not simply
// the first. $shop: the site has the shop, or Publish of the template being
// opened switches it on (pg_design_template_requirement_met()). 0 without
// it or without groups.
function _pg_tpl_root_product_group($shop)
{
    if (!$shop) return 0;
    return (int)db_value(
        "SELECT g.id FROM product_groups g
         WHERE g.parent_id = 0
         ORDER BY (g.display_type = 'browse') DESC,
                  (SELECT COUNT(*) FROM product_groups c WHERE c.parent_id = g.id) DESC,
                  g.sort_order, g.id
         LIMIT 1");
}

// A picture shipped with a template (includes/design_templates/<id>/), put in
// the file manager: the file of that name already there is used again,
// otherwise the picture is copied in under that name (numbered if the name
// is taken by another file) into $folder_id. Returns the file name, or ''.
function _pg_tpl_catalog_file($tpl_id, $source, $folder_id, $user_id)
{
    if (!defined('FILE_DIRECTORY_PATH') || !preg_match('/^[a-z0-9-]{1,64}$/', (string)$tpl_id)) return '';
    $source = basename((string)$source);
    if (!preg_match('/^[a-z0-9_-]+\.(jpg|jpeg|png|webp)$/', $source)) return '';
    $path = PG_FUNCTIONS_DIR . '/includes/design_templates/' . $tpl_id . '/' . $source;
    if (!is_file($path)) return '';

    $name = 'store-' . $source;
    $found = (string)db_value("SELECT name FROM files WHERE name = '" . e($name) . "' LIMIT 1");
    if ($found !== '' && is_file(FILE_DIRECTORY_PATH . '/' . $found)) return $found;

    if (function_exists('get_unique_name')) $name = get_unique_name(array('name' => $name, 'type' => 'file'));
    $target = FILE_DIRECTORY_PATH . '/' . $name;
    if (file_exists($target) || !@copy($path, $target)) return '';
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    db("INSERT INTO files (name, folder, description, type, size, user, design, timestamp)
        VALUES ('" . e($name) . "', '" . (int)$folder_id . "', '', '" . e($ext) . "', '" . (int)@filesize($target) . "', '" . (int)$user_id . "', '0', UNIX_TIMESTAMP())");
    if ((int)mysqli_insert_id(db::$con) <= 0) {
        @unlink($target);
        return '';
    }
    return $name;
}

/**
 * The template's own catalog ('catalog' in the template file): its product
 * groups and products, made when the template is opened so that the pages
 * listing them show them on the canvas, as the folders and the widgets are.
 *
 * Opening the same template again makes nothing twice: a group is known by
 * its name ('title', in the language the template is opened in) under its
 * parent, and a group already there is used as it is - with whatever
 * products the operator has put in it or taken out since; one in the Recycle
 * Bin is not taken, nor is a parent that is gone or in it
 * (pg_catalog_open_parent()): 'notes' says so. Only a group that
 * is not there is made, with its products; a product already on the site
 * with the template's SKU is placed in it rather than made again. The pictures go to a folder of their own under the site's root
 * folder ('folder'), found again by its name.
 *
 * A product made here ships to every shipping zone the site has,
 * International included: a shippable product with no zone cannot be
 * shipped anywhere, so the sample sells wherever the shop delivers until the
 * operator narrows it on the product's Shipping tab.
 * A product with 'shippable' => false (a ticket) is made not shippable and
 * in no zone.
 *
 * A group's parent is 'root' (the site's top product group, if any) or the
 * key of another group of the template, listed before it. A product's price
 * is per currency ('USD' => 89, 'TRY' => 3499): the site's base currency, or
 * the USD figure for any other; in major units. 'details' are lines every
 * product's Details tab lists.
 *
 * 'fees' are hidden products a form's payment setting names
 * ('{{product:<key>}}'): key => sku, title, price; in no group, so no
 * catalog lists them, not shipped and not taxed (_pg_tpl_fee_product()).
 * One already on the site with the template's SKU is used as it is.
 *
 * A product with 'bundle' is made once every other product is, so its
 * contents may be listed after it (_pg_tpl_bundle()); contents that cannot
 * be in a bundle make no product.
 *
 * Returns array('groups' => key => id, 'paths' => key => address name,
 * 'images' => key => picture address, 'products' => fee key => id,
 * 'notes' => sentences for the person opening it, plain text). Empty
 * without the shop: $shop is true when it is on, or when Publish of this
 * template switches it on (pg_design_template_requirement_met()), since the
 * listings written now name the groups made here.
 */
function _pg_tpl_catalog($tpl, $user_id, $root_group_id, $folders, $shop)
{
    $out = array('groups' => array(), 'paths' => array(), 'images' => array(), 'products' => array(), 'notes' => array());
    if (!$shop) return $out;
    $def = (isset($tpl['catalog']) && is_array($tpl['catalog'])) ? $tpl['catalog'] : array();
    $fees = (isset($def['fees']) && is_array($def['fees'])) ? $def['fees'] : array();
    if ((empty($def['groups']) || !is_array($def['groups'])) && !$fees) return $out;
    if (!isset($def['groups']) || !is_array($def['groups'])) $def['groups'] = array();
    if (!function_exists('pg_pb_create_product')) {
        if (!is_file(PG_FUNCTIONS_DIR . '/product_builder.php')) return $out;
        require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
    }

    // The pictures' folder, public, beside the site's other top folders.
    $folder_id = 0;
    $folder_name = isset($def['folder']) ? trim((string)$def['folder']) : '';
    $root_folder = (int)db_value("SELECT folder_id FROM folder WHERE folder_parent = '0' ORDER BY folder_id LIMIT 1");
    if ($folder_name !== '' && $root_folder > 0) {
        $folder_id = (int)db_value("SELECT folder_id FROM folder WHERE folder_parent = '$root_folder' AND folder_name = '" . e($folder_name) . "' ORDER BY folder_id LIMIT 1");
        if ($folder_id <= 0) {
            db("INSERT INTO folder (folder_name, folder_parent, folder_level, folder_order, folder_access_control_type, folder_archived, folder_timestamp, folder_user)
                VALUES ('" . e(mb_substr($folder_name, 0, 100)) . "', '$root_folder', '" . ((int)db_value("SELECT folder_level FROM folder WHERE folder_id = '$root_folder' LIMIT 1") + 1) . "', '0', 'public', '0', UNIX_TIMESTAMP(), '" . (int)$user_id . "')");
            $folder_id = (int)mysqli_insert_id(db::$con);
        }
    }
    if ($folder_id <= 0) $folder_id = $root_folder;

    $currency = defined('BASE_CURRENCY_CODE') ? strtoupper((string)BASE_CURRENCY_CODE) : 'USD';
    // The lines every product's details carry ('details'), as a list.
    $details = '';
    foreach ((isset($def['details']) && is_array($def['details'])) ? $def['details'] : array() as $line) {
        $details .= '<li>' . h((string)$line) . '</li>';
    }
    if ($details !== '') $details = '<ul>' . $details . '</ul>';
    $base_path = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/');
    $today = date('Y-m-d');
    $zone_ids = array();
    foreach (pg_pb_zones() as $zone) {
        $zone_ids[] = (int)$zone['id'];
    }

    // One product of a group, at its place in it: found again by its SKU, else
    // made. A bundle is one made with its contents (_pg_tpl_bundle()).
    $add = function ($p, $sku, $gid, $n) use ($tpl, $user_id, $folders, $folder_id, $currency, $details, $zone_ids, $today) {
        $pid = (int)db_value("SELECT id FROM products WHERE name = '" . e($sku) . "' ORDER BY id LIMIT 1");
        if ($pid <= 0) {
            $bundle = isset($p['bundle']) ? _pg_tpl_bundle($p['bundle']) : null;
            if (isset($p['bundle']) && $bundle === null) return;
            $prices = (isset($p['price']) && is_array($p['price'])) ? $p['price'] : array();
            $price  = isset($prices[$currency]) ? $prices[$currency] : (isset($prices['USD']) ? $prices['USD'] : 0);
            $label  = isset($p['title']) ? (string)$p['title'] : $sku;
            $text   = isset($p['description']) ? (string)$p['description'] : '';
            // A product nobody ships (a ticket, a download) says
            // 'shippable' => false: no shipping step, no zones. A gift
            // says 'donation' => true (_pg_tpl_product_kind()).
            $kind   = _pg_tpl_product_kind($p);
            $ships  = $kind['shippable'] === '1';
            $product = array(
                'name' => $sku, 'enabled' => '1', 'price' => (int)round((float)$price * 100), 'taxable' => $kind['taxable'], 'shippable' => $kind['shippable'],
                'free_shipping' => '0', 'title' => '', 'short_description' => mb_substr($label, 0, 255), 'meta_description' => mb_substr($text, 0, 255),
                'brand' => '', 'gtin' => '', 'mpn' => '', 'keywords' => isset($p['keywords']) ? (string)$p['keywords'] : '',
                'weight' => 0, 'length' => 0, 'width' => 0, 'height' => 0, 'inventory' => '0', 'inventory_quantity' => 0,
                'user' => (int)$user_id, 'full_description' => ($text !== '') ? '<p>' . h($text) . '</p>' : '', 'meta_keywords' => '',
                'notes' => '', 'details' => $details, 'seo_analysis' => '', 'code' => '', 'out_of_stock_message' => '',
                'order_receipt_message' => '', 'add_comment_message' => '', 'gift_card_email_body' => '',
                'google_product_category' => '', 'tax_rate' => null, 'default_quantity' => 1,
            );
            if ($kind['selection_type'] !== '') $product['selection_type'] = $kind['selection_type'];
            $product = array_merge($product, _pg_tpl_product_access($p, $folders), _pg_tpl_gift_card_columns($p), _pg_tpl_recurring_columns($p),
                _pg_tpl_ticket_columns($p, function_exists('pg_event_tickets_product_mark_ready') && pg_event_tickets_product_mark_ready()));
            if ($bundle !== null) {
                $product = array_merge($product, $bundle['columns']);
                $product['price'] = pg_bundle_price($bundle['columns']['bundle_pricing'], $product['price'], $bundle['items'], $bundle['columns']['bundle_discount_bp']);
            }
            $ships = $product['shippable'] === '1';
            $img = isset($p['image']) ? _pg_tpl_catalog_file($tpl['id'], $p['image'], $folder_id, $user_id) : '';
            $pid = (int)pg_pb_create_product($product, array('images' => ($img !== '') ? array($img) : array(), 'group_ids' => array(), 'zone_ids' => $ships ? $zone_ids : array(), 'attributes' => array(), 'submit_form' => array()));
            if ($pid <= 0) return;
            if ($bundle !== null) {
                pg_bundle_items_save($pid, $bundle['items']);
                pg_bundle_refresh($pid);
            }
        }
        if ((int)db_value("SELECT COUNT(*) FROM products_groups_xref WHERE product = '$pid' AND product_group = '$gid'") === 0) {
            db("INSERT INTO products_groups_xref (product, product_group, sort_order, featured, featured_sort_order, new_date)
                VALUES ('$pid', '$gid', '$n', '" . (!empty($p['featured']) ? 1 : 0) . "', '" . (!empty($p['featured']) ? $n : 0) . "',
                        '" . (!empty($p['new']) ? $today : '0000-00-00') . "')");
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/tag_cloud_products.php');
            pg_tag_cloud_follow_products($pid);
        }
    };

    $bundles = array();
    foreach ($def['groups'] as $key => $g) {
        $key   = (string)$key;
        $title = isset($g['title']) ? trim((string)$g['title']) : '';
        if ($title === '' || !preg_match('/^[a-z0-9_-]+$/', $key)) continue;
        $name  = mb_substr($title, 0, 100);
        $parent_key = isset($g['parent']) ? (string)$g['parent'] : 'root';
        $parent = ($parent_key === 'root') ? (int)$root_group_id : (isset($out['groups'][$parent_key]) ? (int)$out['groups'][$parent_key] : -1);
        if ($parent < 0) continue;
        $open = pg_catalog_open_parent($parent);
        $parent = $open['id'];

        $same = "SELECT id, address_name, image_name FROM product_groups
                 WHERE name = '" . e($name) . "' AND parent_id = '" . (int)$parent . "'";
        $row = db_item($same . pg_catalog_bin_live_sql('product_groups') . " ORDER BY id LIMIT 1");
        if (is_array($row) && (int)$row['id'] > 0) {
            $out['groups'][$key] = (int)$row['id'];
            $out['paths'][$key]  = (string)$row['address_name'];
            if ((string)$row['image_name'] !== '') $out['images'][$key] = pg_product_picture_url($row['image_name'], $base_path);
            continue;
        }

        if ($open['reason'] !== '') {
            $out['notes'][] = pg_catalog_restore_note($name, $open, $open['live'], $open['binned']);
        } elseif (is_array(db_item($same . " LIMIT 1"))) {
            $out['notes'][] = lang(array('string' => 'A new product group {var:1} was made: the one there was is in the Recycle Bin.', 'vars' => array($name)));
        }

        $image = isset($g['image']) ? _pg_tpl_catalog_file($tpl['id'], $g['image'], $folder_id, $user_id) : '';
        $address = prepare_catalog_item_address_name($title);

        db("INSERT INTO product_groups (name, enabled, parent_id, sort_order, short_description, full_description, details, code, keywords,
                image_name, display_type, address_name, title, meta_description, meta_keywords, seo_analysis, attributes, user, timestamp)
            VALUES (
                '" . e($name) . "', '1', '" . (int)$parent . "', '" . (int)(isset($g['sort_order']) ? $g['sort_order'] : 0) . "',
                '" . e($name) . "',
                '" . e(isset($g['description']) ? '<p>' . h((string)$g['description']) . '</p>' : '') . "',
                '', '', '" . e(isset($g['keywords']) ? (string)$g['keywords'] : '') . "',
                '" . e($image) . "', 'browse', '" . e($address) . "', '',
                '" . e(isset($g['description']) ? mb_substr((string)$g['description'], 0, 255) : '') . "',
                '', '', '1', '" . (int)$user_id . "', UNIX_TIMESTAMP())");
        $gid = (int)mysqli_insert_id(db::$con);
        if ($gid <= 0) continue;
        $out['groups'][$key] = $gid;
        $out['paths'][$key]  = (string)db_value("SELECT address_name FROM product_groups WHERE id = '$gid' LIMIT 1");
        if ($image !== '') $out['images'][$key] = pg_product_picture_url($image, $base_path);

        // The group's products: made here only, with the group.
        $n = 0;
        foreach ((isset($g['products']) && is_array($g['products'])) ? $g['products'] : array() as $p) {
            $sku = isset($p['sku']) ? trim((string)$p['sku']) : '';
            if ($sku === '') continue;
            $n++;
            if (isset($p['bundle'])) {
                $bundles[] = array($p, $sku, $gid, $n);
            } else {
                $add($p, $sku, $gid, $n);
            }
        }
    }

    // The hidden fee products: found again by their SKU, else made in no group.
    foreach ($fees as $key => $p) {
        $key = (string)$key;
        $sku = (is_array($p) && isset($p['sku'])) ? trim((string)$p['sku']) : '';
        if ($sku === '' || !preg_match('/^[a-z0-9_-]+$/', $key)) continue;
        $pid = (int)db_value("SELECT id FROM products WHERE name = '" . e($sku) . "' ORDER BY id LIMIT 1");
        if ($pid <= 0) {
            $pid = (int)pg_pb_create_product(_pg_tpl_fee_product($p, $currency, $user_id),
                array('images' => array(), 'group_ids' => array(), 'zone_ids' => array(), 'attributes' => array(), 'submit_form' => array()));
        }
        if ($pid > 0) $out['products'][$key] = $pid;
    }

    foreach ($bundles as $b) $add($b[0], $b[1], $b[2], $b[3]);
    return $out;
}

// A template product's bundle: 'bundle' => array('items' => SKU => quantity,
// 'pricing' => 'fixed' (the product's own price) or 'sum', 'discount' => the
// percent off the sum), as the Bundle card of Edit Product stores it. Returns
// array('columns' => products columns, 'items' => rows with product_id,
// quantity and price); null when the site has no bundles yet or one of the
// contents cannot be used: a SKU not on the site, a bundle, a subscription
// (pg_bundle_items_refusal()).
function _pg_tpl_bundle($def)
{
    if (!pg_bundles_ready() || !is_array($def) || empty($def['items']) || !is_array($def['items'])) return null;
    $items = array();
    foreach ($def['items'] as $sku => $quantity) {
        $items[] = array(
            'product_id' => (int)db_value("SELECT id FROM products WHERE name = '" . e(trim((string)$sku)) . "' ORDER BY id LIMIT 1"),
            'quantity'   => (int)$quantity,
        );
    }
    // Shorter when a SKU is unknown or a quantity is not one.
    $clean = pg_bundle_items_normalize($items);
    if (count($clean) !== count($items)) return null;
    $refusal = pg_bundle_items_refusal(0, $clean);
    if ($refusal['problem'] !== '') return null;

    $prices = array();
    foreach (db_items("SELECT id, price FROM products WHERE id IN (" . implode(',', array_column($clean, 'product_id')) . ")") as $row) {
        $prices[(int)$row['id']] = (int)$row['price'];
    }
    foreach ($clean as $i => $item) $clean[$i]['price'] = $prices[$item['product_id']];
    $sum = isset($def['pricing']) && $def['pricing'] === 'sum';
    return array(
        'columns' => array(
            'bundle'             => 1,
            'bundle_pricing'     => $sum ? 'sum' : 'fixed',
            'bundle_discount_bp' => $sum ? pg_bundle_discount_bp_from_input(isset($def['discount']) ? $def['discount'] : '') : 0,
        ),
        'items' => $clean,
    );
}

// The products row of a template's fee product ('fees' in its catalog):
// enabled, in minor units of $currency (the USD figure for a currency not
// listed), not shipped and not taxed, since the form's order adds nothing on
// top of the fee. Pure.
function _pg_tpl_fee_product($p, $currency, $user_id)
{
    $prices = (isset($p['price']) && is_array($p['price'])) ? $p['price'] : array();
    $price  = isset($prices[$currency]) ? $prices[$currency] : (isset($prices['USD']) ? $prices['USD'] : 0);
    $sku    = trim((string)$p['sku']);
    $label  = isset($p['title']) ? (string)$p['title'] : $sku;
    $text   = isset($p['description']) ? (string)$p['description'] : '';
    return array(
        'name' => $sku, 'enabled' => '1', 'price' => max(0, (int)round((float)$price * 100)), 'taxable' => '0', 'shippable' => '0',
        'free_shipping' => '0', 'title' => '', 'short_description' => mb_substr($label, 0, 255), 'meta_description' => mb_substr($text, 0, 255),
        'brand' => '', 'gtin' => '', 'mpn' => '', 'keywords' => '',
        'weight' => 0, 'length' => 0, 'width' => 0, 'height' => 0, 'inventory' => '0', 'inventory_quantity' => 0,
        'user' => (int)$user_id, 'full_description' => ($text !== '') ? '<p>' . h($text) . '</p>' : '', 'meta_keywords' => '',
        'notes' => '', 'details' => '', 'seo_analysis' => '', 'code' => '', 'out_of_stock_message' => '',
        'order_receipt_message' => '', 'add_comment_message' => '', 'gift_card_email_body' => '',
        'google_product_category' => '', 'tax_rate' => null, 'default_quantity' => 1,
    );
}

// What kind of product a template product is, as products columns.
// 'donation' => true: a gift whose amount the visitor types in the cart
// (selection type donation, the product's price the suggested amount); it
// is neither taxed nor shipped. 'shippable' => false: a product nobody
// ships (a ticket, a download). Otherwise a plain taxed product that ships.
// selection_type '' leaves the column's own default.
function _pg_tpl_product_kind($p)
{
    if (is_array($p) && !empty($p['donation'])) {
        return array('selection_type' => 'donation', 'taxable' => '0', 'shippable' => '0');
    }
    $ships = !(is_array($p) && array_key_exists('shippable', $p) && !$p['shippable']);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/new_product_defaults.php');
    return array('selection_type' => '', 'taxable' => pg_new_product_defaults()['taxable'] ? '1' : '0', 'shippable' => $ships ? '1' : '0');
}

// A gift card product's columns: 'gift_card' => array('subject' => …,
// 'body' => …) sells a card whose code the buyer's recipient gets by e-mail
// (the plain-text e-mail of the product screen's Gift Card tab; ^^code^^,
// ^^amount^^ and the others are filled when the order completes). A card is
// neither shipped nor taxed: the tax is paid when it is spent. Empty for any
// other product. Pure.
function _pg_tpl_gift_card_columns($p)
{
    if (!is_array($p) || !isset($p['gift_card']) || !is_array($p['gift_card'])) return array();
    $card = $p['gift_card'];
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/new_product_defaults.php');
    return array(
        'gift_card'               => '1',
        'shippable'               => pg_new_product_defaults(true)['shippable'] ? '1' : '0',
        'taxable'                 => pg_new_product_defaults(true)['taxable'] ? '1' : '0',
        'gift_card_email_subject' => isset($card['subject']) ? mb_substr((string)$card['subject'], 0, 255) : '',
        'gift_card_email_format'  => 'plain_text',
        'gift_card_email_body'    => isset($card['body']) ? (string)$card['body'] : '',
    );
}

// A subscription product's columns: 'recurring' => array('period' =>
// 'Monthly') charges the buyer again every period until they cancel it
// (the product screen's Recurring fields; store-run renewals charge the
// card the order stored). 'payments' is the number of charges in all, the
// order's own included; 0 or none runs until cancelled. A period the
// products column does not know makes no subscription. Not shipped. Empty
// for any other product. Pure.
function _pg_tpl_recurring_columns($p)
{
    if (!is_array($p) || !isset($p['recurring']) || !is_array($p['recurring'])) return array();
    $periods = array('Monthly', 'Weekly', 'Every Two Weeks', 'Twice every Month', 'Every Four Weeks', 'Quarterly', 'Twice every Year', 'Yearly');
    $period  = isset($p['recurring']['period']) ? (string)$p['recurring']['period'] : '';
    if (!in_array($period, $periods, true)) return array();
    return array(
        'recurring'          => '1',
        'payment_period'     => $period,
        'number_of_payments' => max(0, (int)(isset($p['recurring']['payments']) ? $p['recurring']['payments'] : 0)),
        'start'              => 0,
        'shippable'          => '0',
    );
}

// A ticket product's column: 'gives_tickets' => true marks the product
// "Gives tickets" (the product screen's Event Tickets switch), so each unit
// sold gives a ticket with its code while Tickets is on under Site
// Settings, Features. $ready: products.gives_tickets exists; without it the
// product is made without the mark. Empty for any other product. Pure.
function _pg_tpl_ticket_columns($p, $ready)
{
    if (!$ready || !is_array($p) || empty($p['gives_tickets'])) return array();
    return array('gives_tickets' => '1');
}

// The access a template product gives once its order is paid, as products
// columns (the product screen's Grant Access and Membership fields):
// 'private_folder' => '<folder key>' grants that folder of the template for
// 'private_days' days (0: no end); 'membership_days' renews the buyer's
// membership. A folder key the template did not make grants nothing.
function _pg_tpl_product_access($p, $folders)
{
    $out = array();
    $key = isset($p['private_folder']) ? (string)$p['private_folder'] : '';
    if ($key !== '' && isset($folders[$key]) && (int)$folders[$key] > 0) {
        $out['grant_private_access'] = '1';
        $out['private_folder']       = (int)$folders[$key];
        $out['private_days']         = max(0, (int)(isset($p['private_days']) ? $p['private_days'] : 0));
    }
    $days = isset($p['membership_days']) ? (int)$p['membership_days'] : 0;
    if ($days > 0) $out['membership_renewal'] = $days;
    return $out;
}

// The template's contact groups ('contact_groups' in the template file), for
// {{contact_group:<key>}}: one of that name already on the site is used,
// otherwise it is made. 'subscription' makes it a mailing list visitors can
// join and leave on their e-mail preferences page. Returns key => id.
function _pg_tpl_contact_groups($tpl, $user_id)
{
    $out = array();
    foreach ((isset($tpl['contact_groups']) && is_array($tpl['contact_groups'])) ? $tpl['contact_groups'] : array() as $key => $g) {
        $name = isset($g['name']) ? trim((string)$g['name']) : '';
        if ($name === '') continue;
        $name = mb_substr($name, 0, 100);
        $id = (int)db_value("SELECT id FROM contact_groups WHERE name = '" . e($name) . "' ORDER BY id LIMIT 1");
        if ($id <= 0) {
            db("INSERT INTO contact_groups (name, description, email_subscription, email_subscription_type,
                    created_user_id, created_timestamp, last_modified_user_id, last_modified_timestamp)
                VALUES ('" . e($name) . "', '" . e(mb_substr(isset($g['description']) ? (string)$g['description'] : '', 0, 255)) . "',
                    '" . (!empty($g['subscription']) ? 1 : 0) . "', 'open',
                    '" . (int)$user_id . "', UNIX_TIMESTAMP(), '" . (int)$user_id . "', UNIX_TIMESTAMP())");
            $id = (int)mysqli_insert_id(db::$con);
        }
        if ($id > 0) $out[(string)$key] = $id;
    }
    return $out;
}

// Whether a module is on, or Publish of this template switches it on for
// this user (the template's `features`).
function _pg_tpl_feature_met($tpl, $name, $user)
{
    if (!pg_design_template_feature_available($name)) return false;
    return pg_design_template_feature_on($name)
        || (pg_design_template_publish_may($user) && in_array($name, pg_design_template_features($tpl), true));
}

// The template's sample ad regions ('ad_regions' in the template file), for
// {{ad_region:<key>}}: key => 'name' (English letters, digits and dashes, as
// the ad region screen takes it), 'behavior' (the screen's fields by their
// names; static, slide and continuous unless given) and 'ads', each with
// 'name', 'content', 'caption' (HTML, placeholders filled) and 'label'. A
// region of that name already on the site is used as it is, its ads left
// alone; an ad whose name is taken is not made. Made for a user who may add
// an ad region (a designer) while ads are on or switched on by Publish.
// Returns key => name.
function _pg_tpl_ad_regions($tpl, $user, $vars)
{
    $out  = array();
    $defs = (isset($tpl['ad_regions']) && is_array($tpl['ad_regions'])) ? $tpl['ad_regions'] : array();
    if (!$defs || !isset($user['role']) || (int)$user['role'] > 1 || !_pg_tpl_feature_met($tpl, 'ads', $user)) return $out;
    require_once(PG_FUNCTIONS_DIR . '/includes/forms/ad_region_form.php');
    // The ads hold HTML: a text filled into them is escaped.
    $vars['site_name'] = h(isset($vars['site_name']) ? (string)$vars['site_name'] : '');
    $free = function () { return false; };

    foreach ($defs as $key => $r) {
        $name  = isset($r['name']) ? (string)$r['name'] : '';
        $found = (string)db_value("SELECT name FROM ad_regions WHERE name = '" . e($name) . "' ORDER BY id LIMIT 1");
        if ($found !== '') {
            $out[(string)$key] = $found;
            continue;
        }
        $behavior = array_merge(
            array('display_type' => 'static', 'transition_type' => 'slide', 'slideshow_continuous' => '1'),
            (isset($r['behavior']) && is_array($r['behavior'])) ? $r['behavior'] : array());
        if (pg_ad_region_name_error($name, null, $free) !== '' || pg_ad_region_behavior_errors($behavior)) continue;
        $region_id = pg_ad_region_save(0, $name, pg_ad_region_behavior_values($behavior), (int)$user['id']);
        if ($region_id <= 0) continue;
        $out[(string)$key] = $name;

        $n = 0;
        foreach ((isset($r['ads']) && is_array($r['ads'])) ? $r['ads'] : array() as $ad) {
            $ad_name = isset($ad['name']) ? trim((string)$ad['name']) : '';
            if ($ad_name === '' || pg_name_too_long($ad_name, 100) || pg_ad_name_in_use('ads', $ad_name, null) !== false) continue;
            pg_ad_save(0, array(
                'name'         => $ad_name,
                'content'      => prepare_rich_text_editor_content_for_input((string)_pg_tpl_fill(isset($ad['content']) ? (string)$ad['content'] : '', $vars)),
                'caption'      => prepare_rich_text_editor_content_for_input((string)_pg_tpl_fill(isset($ad['caption']) ? (string)$ad['caption'] : '', $vars)),
                'ad_region_id' => $region_id,
                'label'        => mb_substr(isset($ad['label']) ? (string)$ad['label'] : '', 0, 255),
                'sort_order'   => ++$n,
            ), (int)$user['id']);
        }
    }
    return $out;
}

// The template's sample walk-in queue places ('queue_places' in the template
// file), for {{queue_place:<key>}}: key => 'name', 'address', 'services'
// (each 'name', 'letter', 'minutes'; a service without a letter of its own
// gets the next free one), 'hours' (ISO weekday => list of from and to) and
// 'desks' (names; each serves every service). A place of that name already
// on the site is used as it is. A new one is closed until somebody opens
// the queue. Made for a user who may add a place (a manager) while Calendars
// is on or switched on by Publish. Returns key => id.
function _pg_tpl_queue_places($tpl, $user)
{
    $out  = array();
    $defs = (isset($tpl['queue_places']) && is_array($tpl['queue_places'])) ? $tpl['queue_places'] : array();
    if (!$defs || !isset($user['role']) || (int)$user['role'] > 2 || !pg_waiting_ready() || !_pg_tpl_feature_met($tpl, 'calendars', $user)) return $out;

    foreach ($defs as $key => $p) {
        $name = pg_waiting_text(isset($p['name']) ? $p['name'] : '', 150);
        if ($name === '') continue;
        $id = (int)db_value("SELECT id FROM waiting_places WHERE name = '" . e($name) . "' ORDER BY id LIMIT 1");
        if ($id > 0) {
            $out[(string)$key] = $id;
            continue;
        }
        $services = array();
        foreach (pg_waiting_services_clean(isset($p['services']) ? $p['services'] : array()) as $service) {
            if ($service['letter'] === '' || in_array($service['letter'], array_column($services, 'letter'), true)) {
                $service['letter'] = pg_waiting_free_letter($services);
            }
            $services[] = $service;
        }
        if (!$services) continue;
        $id = pg_waiting_place_create($name, $services[0]['name'], (int)$user['id']);
        if ($id <= 0) continue;
        $out[(string)$key] = $id;

        $place = pg_waiting_place_get($id);
        $place['address']  = pg_waiting_text(isset($p['address']) ? $p['address'] : '', 255);
        $place['services'] = $services;
        $place['hours']    = pg_booking_hours_clean(isset($p['hours']) ? $p['hours'] : array());
        $place['settings']['key_top']['s'] = pg_waiting_key_top($services, 's');
        pg_waiting_place_save($id, $place);
        foreach ((isset($p['desks']) && is_array($p['desks'])) ? $p['desks'] : array() as $desk) {
            $desk = pg_waiting_text($desk, 100);
            if ($desk !== '') pg_waiting_desk_add($id, $desk, array_column($services, 'key'));
        }
    }
    return $out;
}

// A template tree without its links to a queue place that was not made: a
// node whose href holds {{queue_place:<key>}} for a key not in $places goes
// with what it holds, since queue.php has no page for it. Pure.
function _pg_tpl_drop_queue_links($node, $places)
{
    if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) return $node;
    $children = array();
    foreach ($node['children'] as $child) {
        $href = (isset($child['props']['href']) && is_string($child['props']['href'])) ? $child['props']['href'] : '';
        if (preg_match('/\{\{queue_place:([a-z0-9_-]+)\}\}/', $href, $m) && !isset($places[$m[1]])) continue;
        $children[] = _pg_tpl_drop_queue_links($child, $places);
    }
    $node['children'] = $children;
    return $node;
}

// Whether a template part that names a requirement belongs on this site:
// 'ecommerce' - the shop is switched on. A part that names none always does.
function _pg_tpl_requirement_met($requirement)
{
    if ($requirement === '' || $requirement === null) return true;
    if ($requirement === 'ecommerce') return defined('ECOMMERCE') && ECOMMERCE;
    return false;
}

// The template's folders, under the site's root folder: array(key => id).
//
// A folder the pages go into has to exist before they are published, and the
// page settings list it as soon as the tabs open, so the folders are made
// when the template is opened - like its widgets. A top folder made when the
// same template was opened before and never published into (nothing in it or
// under it) is taken again rather than making another beside it; one that
// holds a published copy is left alone and the next is numbered like a page
// name (pinegrap_hello-2). Access is the template's: 'public', 'private'
// (users given access to the folder, and the site staff), 'registration'
// (any signed-in visitor) or 'membership' (members whose membership runs).
function _pg_tpl_folders($tpl, $user_id)
{
    $out  = array();
    $defs = (isset($tpl['folders']) && is_array($tpl['folders'])) ? $tpl['folders'] : array();
    if (!$defs) return $out;
    $root = (int)db_value("SELECT folder_id FROM folder WHERE folder_parent = '0' ORDER BY folder_id LIMIT 1");
    if ($root <= 0) return $out;

    $subtree = function ($folder_id) {
        $ids = array((int)$folder_id);
        for ($i = 0; $i < count($ids) && $i < 500; $i++) {
            foreach ((array)db_values("SELECT folder_id FROM folder WHERE folder_parent = '" . (int)$ids[$i] . "'") as $child) {
                $ids[] = (int)$child;
            }
        }
        return $ids;
    };
    $is_empty = function ($folder_id) use ($subtree) {
        $in = implode(',', $subtree($folder_id));
        return (int)db_value("SELECT COUNT(*) FROM page WHERE page_folder IN ($in)") === 0
            && (int)db_value("SELECT COUNT(*) FROM files WHERE folder IN ($in)") === 0;
    };
    $make = function ($name, $parent, $access) use ($user_id) {
        $level = (int)db_value("SELECT folder_level FROM folder WHERE folder_id = '" . (int)$parent . "' LIMIT 1") + 1;
        db("INSERT INTO folder (folder_name, folder_parent, folder_level, folder_order, folder_access_control_type, folder_archived, folder_timestamp, folder_user)
            VALUES ('" . e(mb_substr($name, 0, 100)) . "', '" . (int)$parent . "', '$level', '0', '" . e($access) . "', '0', UNIX_TIMESTAMP(), '" . (int)$user_id . "')");
        return (int)mysqli_insert_id(db::$con);
    };

    foreach ($defs as $key => $d) {
        $key    = (string)$key;
        $name   = trim((string)(isset($d['name']) ? $d['name'] : $key));
        $access = pg_dtc_folder_access(isset($d['access']) ? $d['access'] : '');
        $parent_key = isset($d['parent']) ? (string)$d['parent'] : '';
        if ($name === '') continue;
        $id = 0;
        if ($parent_key !== '') {
            // Inside a folder of this template, taken or made just above: its
            // subfolder of this name is the one.
            if (!isset($out[$parent_key])) continue;
            $parent = (int)$out[$parent_key];
            $id = (int)db_value("SELECT folder_id FROM folder WHERE folder_parent = '$parent' AND folder_name = '" . e($name) . "' ORDER BY folder_id LIMIT 1");
            if ($id > 0) {
                pg_cloudflare_note_files(array(), array($id));
                db("UPDATE folder SET folder_access_control_type = '" . e($access) . "' WHERE folder_id = '$id'");
            } else {
                $id = $make($name, $parent, $access);
            }
        } else {
            for ($n = 1; $n < 100; $n++) {
                $try   = ($n === 1) ? $name : $name . '-' . $n;
                $found = (int)db_value("SELECT folder_id FROM folder WHERE folder_parent = '$root' AND folder_name = '" . e($try) . "' ORDER BY folder_id LIMIT 1");
                if ($found <= 0) { $id = $make($try, $root, $access); break; }
                if ($is_empty($found)) {
                    db("UPDATE folder SET folder_access_control_type = '" . e($access) . "' WHERE folder_id = '$found'");
                    $id = $found;
                    break;
                }
            }
        }
        if ($id > 0) $out[$key] = $id;
    }
    return $out;
}

// Give every node of a widget tree its editor id. A page tree gets its ids in
// the editor when the tab opens; a widget tree is stored first and read back
// later by the prefetch, which takes the ids as they are.
function _pg_tpl_assign_ids(&$node, $prefix, &$n)
{
    if (!is_array($node)) return;
    if (empty($node['_id'])) $node['_id'] = $prefix . (++$n);
    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$child) _pg_tpl_assign_ids($child, $prefix, $n);
        unset($child);
    }
}

// Point every shared_ref that names a template widget (props.templateWidget)
// or a template shared component (props.templateShared) at the row made for
// it.
function _pg_tpl_link_widgets($node, $widgets, $shared = array(), $depth = 0)
{
    if (!is_array($node) || $depth > 80) return $node;
    if (isset($node['type']) && $node['type'] === 'shared_ref'
        && (isset($node['props']['templateWidget']) || isset($node['props']['templateShared']))) {
        $row = null;
        if (isset($node['props']['templateWidget'])) {
            $key = (string)$node['props']['templateWidget'];
            if (isset($widgets[$key])) $row = $widgets[$key];
        } else {
            $key = (string)$node['props']['templateShared'];
            if (isset($shared[$key])) $row = $shared[$key];
        }
        if ($row) {
            // What the place sets (a widget's narrowed content, a
            // component's per-place values and variant) stays on it.
            $keep = array_intersect_key($node['props'], array_flip(pg_dtc_place_prop_keys()));
            $node['props'] = array('sharedId' => (int)$row['id'], 'sharedName' => (string)$row['name']) + $keep;
            $node['children'] = array();
        }
        return $node;
    }
    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as $i => $child) $node['children'][$i] = _pg_tpl_link_widgets($child, $widgets, $shared, $depth + 1);
    }
    return $node;
}

// A row made for a template is taken again only once it has sat unused for a
// while: a template open in another tab right now holds rows of its own, and
// leaving that tab discards them (pg_design_template_discard()).
function _pg_tpl_reuse_cutoff()
{
    return time() - 12 * 3600;
}

// Whether a shared_components row is placed on any page, the recycle bin
// included (a page brought back from the bin must find it where it left it),
// or inside another shared component or widget (a login region in a header),
// or shown by a pop-up (_pg_tpl_pop_up_component_ids()).
// $used: the answer for every row at once (_pg_tpl_used_rows()); without it
// the trees are read for this one row.
function _pg_tpl_row_in_use($sid, $used = null)
{
    $sid = (int)$sid;
    if (is_array($used)) return isset($used[$sid]);
    if (in_array($sid, _pg_tpl_pop_up_component_ids(), true)) return true;
    if ((int)db_value(
        "SELECT COUNT(*) FROM page
         LEFT JOIN style ON page.page_style = style.style_id
         WHERE " . pg_page_tree_sql_expr() . " LIKE '%\"sharedId\":" . $sid . ",%'
            OR " . pg_page_tree_sql_expr() . " LIKE '%\"sharedId\":" . $sid . "}%'") > 0) {
        return true;
    }
    return (int)db_value(
        "SELECT COUNT(*) FROM shared_components
         WHERE id <> '$sid'
           AND (tree_json LIKE '%\"sharedId\":" . $sid . ",%' OR tree_json LIKE '%\"sharedId\":" . $sid . "}%')") > 0;
}

// The shared components a pop-up shows (Auto Dialogs, content 'component'):
// without its row the site leaves the pop-up out (pg_auto_dialogs_for_page()).
function _pg_tpl_pop_up_component_ids()
{
    if (!function_exists('pg_schema_has') || !pg_schema_has('auto_dialogs', 'component_id')) return array();
    return array_map('intval', (array)db_values(
        "SELECT DISTINCT component_id FROM auto_dialogs WHERE content = 'component' AND component_id > 0"));
}

/**
 * The shared_components ids some tree places, from the page trees and the
 * component rows given, and the ones a pop-up shows ($shown_ids). Pure.
 *
 * A component naming its own id does not count. The whole digit run is
 * read, so id 1 never matches a reference to 12.
 *
 * @param array $page_trees     tree JSON strings
 * @param array $component_rows rows with id and tree_json
 * @param array $shown_ids      the components pop-ups show
 * @return array id => true
 */
function _pg_tpl_used_shared_ids($page_trees, $component_rows, $shown_ids = array())
{
    $used = array();
    foreach ((array)$shown_ids as $sid) {
        if (is_scalar($sid)) $used[(int)$sid] = true;
    }
    foreach ((array)$page_trees as $json) {
        $json = (string)$json;
        if (strpos($json, '"sharedId"') === false) continue;
        if (!preg_match_all('/"sharedId":\s*"?(\d+)/', $json, $m)) continue;
        foreach ($m[1] as $sid) $used[(int)$sid] = true;
    }
    foreach ((array)$component_rows as $row) {
        $json = isset($row['tree_json']) ? (string)$row['tree_json'] : '';
        if (strpos($json, '"sharedId"') === false) continue;
        if (!preg_match_all('/"sharedId":\s*"?(\d+)/', $json, $m)) continue;
        $self = isset($row['id']) ? (int)$row['id'] : 0;
        foreach ($m[1] as $sid) {
            if ((int)$sid !== $self) $used[(int)$sid] = true;
        }
    }
    unset($used[0]);
    return $used;
}

// Every shared_components row placed somewhere, in one reading of the page
// trees (the recycle bin included), of the component trees and of the
// pop-ups' components: opening a
// template asks this of each earlier row it might take again, and asking
// per row read every page once or twice for each.
function _pg_tpl_used_rows()
{
    $tree_expr = pg_page_tree_sql_expr();
    $pages = db_values(
        "SELECT " . $tree_expr . " FROM page
         LEFT JOIN style ON page.page_style = style.style_id
         WHERE " . $tree_expr . " LIKE '%sharedId%'");
    $rows = db_items("SELECT id, tree_json FROM shared_components WHERE tree_json LIKE '%sharedId%'");
    return _pg_tpl_used_shared_ids(is_array($pages) ? $pages : array(), is_array($rows) ? $rows : array(), _pg_tpl_pop_up_component_ids());
}

// The row for one template shared component (a header, a footer, a band
// several pages carry): an unused one made for the same template earlier,
// brought back to the template's layout, else a new one. A plain shared
// component has no system_region_config, so where it came from is kept in
// `category` ("template:<template>/<key>"), which nothing else writes for
// these rows. Returns array(id, name) or null.
function _pg_tpl_shared_row($origin, $name, $tree, $user_id, &$used = null)
{
    $tree_json = pg_designer_tree_encode($tree);
    if ($tree_json === '') return null;
    $marker = mb_substr('template:' . $origin, 0, 100);
    $now = time();
    $candidates = db_items(
        "SELECT id, name FROM shared_components
         WHERE category = '" . e($marker) . "'
           AND (system_region_config IS NULL OR system_region_config = '')
           AND updated_at < '" . (int)_pg_tpl_reuse_cutoff() . "'
         ORDER BY id ASC");
    if ($candidates && $used === null) $used = _pg_tpl_used_rows();
    foreach ((array)$candidates as $row) {
        $sid = (int)$row['id'];
        if (_pg_tpl_row_in_use($sid, $used)) continue;
        db("UPDATE shared_components SET tree_json = '" . e($tree_json) . "', updated_at = '$now' WHERE id = '$sid' LIMIT 1");
        return array('id' => $sid, 'name' => (string)$row['name']);
    }
    $unique = $name;
    for ($i = 1; (int)db_value("SELECT COUNT(*) FROM shared_components WHERE name = '" . e($unique) . "'") > 0 && $i < 1000; $i++) {
        $unique = $name . ' [' . $i . ']';
    }
    db("INSERT INTO shared_components (name, description, tree_json, category, created_by, created_at, updated_at)
        VALUES ('" . e($unique) . "', '', '" . e($tree_json) . "', '" . e($marker) . "', '" . (int)$user_id . "', '$now', '$now')");
    $sid = (int)mysqli_insert_id(db::$con);
    if ($sid <= 0) return null;
    return array('id' => $sid, 'name' => $unique);
}

/**
 * Throw away the rows a template made for tabs that were never published.
 *
 * Opening a template writes its system widgets and shared components at
 * once, because the canvas draws them from their rows. When the operator
 * leaves without publishing, the editor sends the ids it was given; each is
 * deleted if it is one a template made (a widget whose config names its
 * template_origin, a shared component whose category says "template:") or
 * an import made out of the blocks its pages repeat (category "import:"),
 * and no page places it. Anything published, or made any other way, stays.
 *
 * Returns the number of rows deleted.
 */
function pg_design_template_discard($ids)
{
    $clean = array();
    foreach ((array)$ids as $raw) {
        $sid = (int)$raw;
        if ($sid > 0) $clean[$sid] = $sid;
        if (count($clean) >= 100) break;
    }
    if (!$clean) return 0;
    $rows = db_items("SELECT id, category, system_region_config FROM shared_components WHERE id IN (" . implode(',', $clean) . ")");
    $made_rows = array();
    foreach ((array)$rows as $row) {
        $sid = (int)$row['id'];
        $made = (strpos((string)$row['category'], 'template:') === 0) || (strpos((string)$row['category'], 'import:') === 0);
        if (!$made && (string)$row['system_region_config'] !== '') {
            $cfg = json_decode((string)$row['system_region_config'], true);
            $made = is_array($cfg) && !empty($cfg['template_origin']);
        }
        if ($made) $made_rows[$sid] = $sid;
    }
    // A row placed inside another row of the same set (a widget in a
    // header) is free once that one is gone, so the set is gone over again,
    // with the trees read once a pass, until a pass deletes nothing.
    $deleted = 0;
    for ($pass = 0; $made_rows && $pass < 8; $pass++) {
        $before = $deleted;
        $used = _pg_tpl_used_rows();
        foreach ($made_rows as $sid) {
            if (_pg_tpl_row_in_use($sid, $used)) continue;
            db("DELETE FROM shared_components WHERE id = '$sid' LIMIT 1");
            unset($made_rows[$sid]);
            $deleted++;
        }
        if ($deleted === $before) break;
    }
    return $deleted;
}

// The row for one template widget: an unused one made for the same template
// earlier (brought back to the template's layout), else a new one.
// Returns array(id, name, tree_json, system_region_config) or null.
function _pg_tpl_widget_row($origin, $name, $tree, $cfg, $user_id, &$used = null)
{
    $tree_json = pg_designer_tree_encode($tree);
    $cfg_json  = json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($tree_json === '' || $cfg_json === false) return null;

    $now = time();
    $candidates = db_items(
        "SELECT id, name, system_region_config FROM shared_components
         WHERE system_region_config LIKE '%\"template_origin\":\"" . e($origin) . "\"%'
           AND updated_at < '" . (int)_pg_tpl_reuse_cutoff() . "'
         ORDER BY id ASC");
    if ($candidates && $used === null) $used = _pg_tpl_used_rows();
    foreach ((array)$candidates as $row) {
        $row_cfg = json_decode((string)$row['system_region_config'], true);
        if (!is_array($row_cfg) || !isset($row_cfg['template_origin']) || $row_cfg['template_origin'] !== $origin) continue;
        $sid = (int)$row['id'];
        if (_pg_tpl_row_in_use($sid, $used)) continue;
        db("UPDATE shared_components
            SET tree_json = '" . e($tree_json) . "', system_region_config = '" . e($cfg_json) . "', updated_at = '$now'
            WHERE id = '$sid' LIMIT 1");
        return array('id' => $sid, 'name' => (string)$row['name'], 'tree_json' => $tree_json, 'system_region_config' => $cfg_json);
    }

    // Same uniqueness rule as the editor's own create (api.php).
    $unique = $name;
    for ($i = 1; (int)db_value("SELECT COUNT(*) FROM shared_components WHERE name = '" . e($unique) . "'") > 0 && $i < 1000; $i++) {
        $unique = $name . ' [' . $i . ']';
    }
    db("INSERT INTO shared_components (name, description, tree_json, system_region_config, created_by, created_at, updated_at)
        VALUES ('" . e($unique) . "', '', '" . e($tree_json) . "', '" . e($cfg_json) . "', '" . (int)$user_id . "', '$now', '$now')");
    $sid = (int)mysqli_insert_id(db::$con);
    if ($sid <= 0) return null;
    return array('id' => $sid, 'name' => $unique, 'tree_json' => $tree_json, 'system_region_config' => $cfg_json);
}

/**
 * Everything the editor needs to open a template as unsaved tabs.
 *
 * Page names are made unique against the site, the links between the
 * template's pages point at those names, each system widget the pages place
 * gets its row (_pg_tpl_widget_row()) and the template's folders are made or
 * found again (_pg_tpl_folders()). The design name is unique too, so
 * publishing does not stop on "the name is already in use".
 *
 * Each page gets the key its tab opens under, so that a widget setting can
 * name a page before it exists ({{tab:<key>}}); the save turns those into
 * page ids. A widget whose tree is 'starter' opens with the layout the
 * editor gives a widget of its kind dropped from the palette - the editor
 * builds it, and publishing writes it.
 *
 * home_key names the page that opens marked as the site's home page - the
 * page keyed 'home', else the first - and is set only while the site has no
 * home page outside the recycle bin; a site that has one keeps it.
 *
 * $keep_names: the pages keep the names the template writes
 * (pg_design_template_open_names()).
 *
 * Returns array('ok' => true, ...payload) or array('ok' => false, 'error' => text).
 */
function pg_design_template_prepare($template_id, $user, $keep_names = false)
{
    $tpl = pg_design_template($template_id);
    if (!$tpl) return array('ok' => false, 'error' => lang('The template could not be found.'));
    if ($keep_names) $tpl['keep_page_names'] = true;
    return pg_design_template_prepare_from(pg_design_template_opened($tpl, $user), $user);
}

// pg_design_template_prepare() for a template array already read: the
// feature pages a new design is missing are a part of hello-pinegrap cut
// out of it (pg_feature_pages_template()).
function pg_design_template_prepare_from($tpl, $user)
{
    if (function_exists('pg_multi_page_design_ready') && !pg_multi_page_design_ready()) {
        return array('ok' => false, 'error' => lang('The database has not been upgraded yet. Run the software update first.'));
    }

    // The parts this site has: a page for a feature it does not use (the shop
    // pages without the shop) is left out, and a widget goes with its page.
    // A feature the template's own `features` switch on at Publish counts as
    // used when the user may run that set-up.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_publish.php');
    $tpl_pages = array();
    foreach ($tpl['pages'] as $p) {
        if (pg_design_template_requirement_met($tpl, isset($p['requires']) ? $p['requires'] : '', $user)) $tpl_pages[] = $p;
    }
    $page_keys = array();
    foreach ($tpl_pages as $p) $page_keys[(string)$p['key']] = true;
    $tpl_widgets = array();
    foreach ((isset($tpl['widgets']) && is_array($tpl['widgets'])) ? $tpl['widgets'] : array() as $wkey => $w) {
        if (!pg_design_template_requirement_met($tpl, isset($w['requires']) ? $w['requires'] : '', $user)) continue;
        $wpage = isset($w['page']) ? (string)$w['page'] : '';
        if ($wpage !== '' && !isset($page_keys[$wpage])) continue;
        $tpl_widgets[$wkey] = $w;
    }

    // Page names, then the addresses the links use and the keys the tabs
    // open under.
    $names = pg_design_template_open_names($tpl_pages, !empty($tpl['keep_page_names']));
    $site_name = (defined('ORGANIZATION_NAME') && trim((string)ORGANIZATION_NAME) !== '') ? (string)ORGANIZATION_NAME : lang('My Site');
    $tab_prefix = 'tpl' . substr(md5(uniqid('', true)), 0, 6) . '_';
    // The template's folders, then its own product groups and products (a
    // product may grant one of the folders) and its contact groups: found
    // again or made, before anything names them. The catalog is made under
    // the condition the shop pages open under.
    $folders = _pg_tpl_folders($tpl, (int)$user['id']);
    $shop = pg_design_template_requirement_met($tpl, 'ecommerce', $user);
    $root_group = _pg_tpl_root_product_group($shop);
    $catalog = _pg_tpl_catalog($tpl, (int)$user['id'], $root_group, $folders, $shop);
    $vars = array(
        'product_group_paths'  => $catalog['paths'],
        'product_group_images' => $catalog['images'],
        'contact_groups'       => _pg_tpl_contact_groups($tpl, (int)$user['id']),
        'site_name' => $site_name,
        // The site's own address (Settings → e-mail), for the notification
        // settings a template fills in.
        'site_email' => defined('EMAIL_ADDRESS') ? (string)EMAIL_ADDRESS : '',
        'year'      => date('Y'),
        'pages'     => array(),
        'tabs'      => array(),
        'page_names' => $names,
        'folders'   => $folders,
        'product_groups' => array_merge($catalog['groups'], array('root' => $root_group)),
        'products'  => $catalog['products'],
    );
    foreach ($names as $key => $name) {
        $vars['pages'][$key] = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . encode_url_path($name);
        $vars['tabs'][$key]  = $tab_prefix . preg_replace('/[^a-z0-9_-]/', '', strtolower($key));
    }
    // Pages of the template another page stands for (the site kit's
    // contact page is a "Describe it" plan's own): links reach them by the
    // name given, and no tab is made for them.
    foreach ((isset($tpl['page_links']) && is_array($tpl['page_links'])) ? $tpl['page_links'] : array() as $key => $name) {
        if (isset($names[$key]) || !is_string($name) || $name === '') continue;
        $vars['pages'][(string)$key] = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . encode_url_path($name);
        $vars['page_names'][(string)$key] = $name;
    }
    // A setting naming such a page names the editor's tab of the page
    // standing for it, which the save resolves like the template's own.
    foreach ((isset($tpl['tab_links']) && is_array($tpl['tab_links'])) ? $tpl['tab_links'] : array() as $key => $tab) {
        if (!isset($names[$key]) && is_string($tab) && preg_match('/^[A-Za-z0-9_-]{1,64}$/', $tab)) $vars['tabs'][(string)$key] = $tab;
    }
    // The sample queue places, then the sample ad regions, whose ads may
    // link to the pages and the places. A link to a place not made goes.
    $vars['queue_places'] = _pg_tpl_queue_places($tpl, $user);
    $vars['ad_regions'] = _pg_tpl_ad_regions($tpl, $user, $vars);
    foreach ($tpl_pages as $i => $p) $tpl_pages[$i]['tree'] = _pg_tpl_drop_queue_links($p['tree'], $vars['queue_places']);
    foreach ($tpl_widgets as $wkey => $w) {
        if (isset($w['tree'])) $tpl_widgets[$wkey]['tree'] = _pg_tpl_drop_queue_links($w['tree'], $vars['queue_places']);
    }

    // System widgets, named after the page that places them (a widget of no
    // one page, like the header's login region, after the template).
    $widgets = array();
    $widget_out = array();
    // Which earlier rows are placed somewhere: read once, on the first row
    // that has an earlier one to take again, for every widget and shared
    // component below.
    $used = null;
    // The widget and shared component trees as written, for the second pass
    // below: 'w:<key>' / 's:<key>' => tree.
    $row_trees = array();
    foreach ($tpl_widgets as $wkey => $w) {
        $page_key  = isset($w['page']) ? (string)$w['page'] : '';
        $page_name = isset($names[$page_key]) ? $names[$page_key] : $tpl['id'];
        $slug      = isset($w['slug']) ? (string)$w['slug'] : 'widget';
        $cfg       = _pg_tpl_fill((isset($w['config']) && is_array($w['config'])) ? $w['config'] : array(), $vars);
        $cfg['template_origin'] = $tpl['id'] . '/' . $wkey;
        $starter   = (isset($w['tree']) && $w['tree'] === 'starter');
        $tree = $starter
            ? array('type' => 'root', 'props' => array(), 'children' => array(array('type' => 'loop_area', 'props' => array(), 'children' => array())))
            : _pg_tpl_fill((isset($w['tree']) && is_array($w['tree'])) ? $w['tree'] : array('type' => 'root', 'props' => array(), 'children' => array()), $vars);
        $id_count = 0;
        _pg_tpl_assign_ids($tree, 'tpl_' . substr(md5(uniqid('', true)), 0, 6) . '_', $id_count);
        // <page>-<kind>-widget, the name the editor gives a dropped widget
        // (_swAutoName), so the editor still treats it as one it named.
        $wname = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(pg_ascii_file_name($page_name . '-' . $slug))), '-') . '-widget';
        $row  = _pg_tpl_widget_row($cfg['template_origin'], $wname, $tree, $cfg, (int)$user['id'], $used);
        if (!$row) return array('ok' => false, 'error' => lang('The template\'s widgets could not be created.'));
        $widgets[$wkey] = $row;
        if (!$starter) $row_trees['w:' . $wkey] = $tree;
        $widget_out[$wkey] = array(
            'id'                   => (int)$row['id'],
            'name'                 => $row['name'],
            'tree'                 => $starter ? null : $tree,
            'starter'              => $starter,
            // Parts the template puts into the starter's layout.
            'starter_add'          => ($starter && isset($w['starter_add'])) ? _pg_tpl_fill($w['starter_add'], $vars) : null,
            'system_region_config' => $row['system_region_config'],
        );
    }

    // Shared components: the parts several pages carry, one row each, so an
    // edit to the header or the footer is made once for every page. Only
    // the ones some page of this site places are made (the shop's pages are
    // not there without the shop). One placed inside another shared
    // component or inside a widget (a template made from a design carries
    // what the design nested) counts as placed too; each tree is walked once.
    $shared = array();
    $shared_out = array();
    $shared_used = array();
    $tpl_shared = (isset($tpl['shared']) && is_array($tpl['shared'])) ? $tpl['shared'] : array();
    foreach ($tpl_shared as $skey => $sdef) {
        if (isset($sdef['tree'])) $tpl_shared[$skey]['tree'] = _pg_tpl_drop_queue_links($sdef['tree'], $vars['queue_places']);
    }
    $collect_shared = function ($node, $depth = 0) use (&$collect_shared, &$shared_used, $tpl_shared) {
        if (!is_array($node) || $depth > 80) return;
        if (isset($node['type']) && $node['type'] === 'shared_ref' && isset($node['props']['templateShared'])) {
            $skey = (string)$node['props']['templateShared'];
            if (isset($shared_used[$skey])) return;
            $shared_used[$skey] = true;
            if (isset($tpl_shared[$skey]['tree']) && is_array($tpl_shared[$skey]['tree'])) $collect_shared($tpl_shared[$skey]['tree'], $depth + 1);
            return;
        }
        if (!empty($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $child) $collect_shared($child, $depth + 1);
        }
    };
    foreach ($tpl_pages as $p) $collect_shared($p['tree']);
    // One placed on a page of the caller's own ('stood', the list a
    // "Describe it" plan page takes from a capability) is made too.
    foreach ($tpl_shared as $skey => $sdef) {
        if (!empty($sdef['stood'])) $collect_shared(array('type' => 'shared_ref', 'props' => array('templateShared' => (string)$skey)));
    }
    foreach ($tpl_widgets as $w) {
        if (isset($w['tree']) && is_array($w['tree'])) $collect_shared($w['tree']);
    }
    foreach ($tpl_shared as $skey => $sdef) {
        if (!isset($shared_used[$skey]) || empty($sdef['tree']) || !is_array($sdef['tree'])) continue;
        $stree = _pg_tpl_fill($sdef['tree'], $vars);
        $id_count = 0;
        _pg_tpl_assign_ids($stree, 'tpl_' . substr(md5(uniqid('', true)), 0, 6) . '_', $id_count);
        $sname = trim((string)(isset($sdef['name']) ? $sdef['name'] : $skey));
        $row = _pg_tpl_shared_row($tpl['id'] . '/' . $skey, $sname !== '' ? $sname : $skey, $stree, (int)$user['id'], $used);
        if (!$row) return array('ok' => false, 'error' => lang('The template\'s shared components could not be created.'));
        $shared[$skey] = $row;
        $row_trees['s:' . $skey] = $stree;
        $shared_out[$skey] = array('key' => (string)$skey, 'id' => (int)$row['id'], 'name' => $row['name'], 'tree' => $stree);
    }

    // Second pass, once every row exists: a widget or shared component
    // placed inside another one's tree is pointed at its row the way the
    // pages are below, and the row is written again (the News template
    // nests most_read in its article view and two lists in a shared strip).
    foreach ($row_trees as $rkey => $rtree) {
        $linked = _pg_tpl_link_widgets($rtree, $widgets, $shared);
        if ($linked === $rtree) continue;
        $rjson = pg_designer_tree_encode($linked);
        if ($rjson === '') continue;
        $is_widget = (strpos($rkey, 'w:') === 0);
        $ekey = substr($rkey, 2);
        $rid = $is_widget ? (int)$widgets[$ekey]['id'] : (int)$shared[$ekey]['id'];
        db("UPDATE shared_components SET tree_json = '" . e($rjson) . "', updated_at = '" . time() . "' WHERE id = '$rid' LIMIT 1");
        if ($is_widget) {
            $widget_out[$ekey]['tree'] = $linked;
        } else {
            $shared_out[$ekey]['tree'] = $linked;
        }
    }
    foreach ($widget_out as $wkey => $wo) {
        if (is_array($wo['tree'])) pg_designer_tree_objects($widget_out[$wkey]['tree']);
    }
    foreach ($shared_out as $skey => $so) {
        pg_designer_tree_objects($shared_out[$skey]['tree']);
    }
    $widget_out = array_values($widget_out);
    $shared_out = array_values($shared_out);

    // The blog form page's settings carry the mark that records it.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/blog_form.php');
    $pages = array();
    foreach ($tpl_pages as $p) {
        $key  = (string)$p['key'];
        $tree = _pg_tpl_link_widgets(_pg_tpl_fill($p['tree'], $vars), $widgets, $shared);
        pg_designer_tree_objects($tree);
        $folder_key = isset($p['folder']) ? (string)$p['folder'] : '';
        $c = (isset($p['comments']) && is_array($p['comments'])) ? $p['comments'] : array();
        $pages[] = array(
            'key'                   => $key,
            'tab_key'               => $vars['tabs'][$key],
            'page_name'             => $names[$key],
            'page_folder'           => isset($vars['folders'][$folder_key]) ? (int)$vars['folders'][$folder_key] : 0,
            'page_title'            => isset($p['title']) ? (string)$p['title'] : '',
            'page_meta_description' => isset($p['meta_description']) ? (string)$p['meta_description'] : '',
            'page_search'           => isset($p['search']) ? (int)(bool)$p['search'] : 1,
            'page_sitemap'          => isset($p['sitemap']) ? (int)(bool)$p['sitemap'] : 1,
            'page_noindex'          => !empty($p['noindex']) ? 1 : 0,
            'formSettings'          => pg_blog_form_template_form_settings($key, (isset($p['form']) && is_array($p['form'])) ? _pg_tpl_fill($p['form'], $vars) : null),
            'tree'                  => $tree,
        ) + pg_design_template_page_comments($c, $vars);
    }

    // The folders, for the page settings' folder list.
    $folders = array();
    $folder_names = array();
    foreach ($vars['folders'] as $fkey => $fid) {
        $row = db_item("SELECT folder_name, folder_parent FROM folder WHERE folder_id = '" . (int)$fid . "' LIMIT 1");
        if (!is_array($row)) continue;
        $folder_names[(int)$fid] = (string)$row['folder_name'];
        $label = isset($folder_names[(int)$row['folder_parent']])
            ? $folder_names[(int)$row['folder_parent']] . ' › ' . $row['folder_name'] : (string)$row['folder_name'];
        $folders[] = array('key' => (string)$fkey, 'folder_id' => (int)$fid, 'label' => $label);
    }

    $style_name = isset($tpl['name']) ? (string)$tpl['name'] : $tpl['id'];
    $base = $style_name;
    for ($n = 2; (int)db_value("SELECT COUNT(*) FROM style WHERE style_name = '" . e($style_name) . "'") > 0 && $n < 1000; $n++) {
        $style_name = $base . ' [' . $n . ']';
    }

    // The design's own files, head code and body classes: a template made
    // from a design carries them; a shipped one may carry User Styles and
    // fonts (pg_design_template_user_styles()).
    $assets = array();
    foreach (array('css', 'js', 'fonts', 'head', 'body_classes') as $asset_key) {
        $assets[$asset_key] = (isset($tpl['assets'][$asset_key]) && is_string($tpl['assets'][$asset_key])) ? $tpl['assets'][$asset_key] : '';
    }

    // A site without a home page gets the template's, chosen the way
    // pg_design_template_install() chooses it. A page in the bin does not
    // count: it is not served at the site root.
    $home_key = '';
    if ($pages && (int)db_value("SELECT COUNT(*) FROM page WHERE page_home = 'yes'" . pg_designer_not_binned_sql('page_folder')) === 0) {
        foreach ($pages as $p) {
            if ($p['key'] === 'home') { $home_key = 'home'; break; }
        }
        if ($home_key === '') $home_key = (string)$pages[0]['key'];
    }

    return array(
        'ok'         => true,
        'template'   => array('id' => $tpl['id'], 'name' => $base, 'version' => $tpl['version'], 'framework' => $tpl['framework']),
        'style_name' => $style_name,
        'pages'      => $pages,
        'home_key'   => $home_key,
        'widgets'    => $widget_out,
        'shared'     => $shared_out,
        'folders'    => $folders,
        'assets'     => $assets,
        // What the person opening it is told: a product group made anew or
        // put under the top because the one there was is in the bin.
        'notes'      => $catalog['notes'],
    );
}

/**
 * The pages of one save, those another page of it names as its comment
 * e-mail page marked with 'comments_email_page' for pg_designer_save_page():
 * on the first save that page is named by its tab ('tab:<key>') and no
 * stored row names it yet. A mark already there is dropped. Pure.
 *
 * @param array $pages
 * @return array
 */
function pg_designer_mark_comment_email_pages($pages)
{
    $named = array();
    foreach ($pages as $p) {
        $value = (is_array($p) && isset($p['pg_comments_email_page']) && is_scalar($p['pg_comments_email_page']))
            ? (string)$p['pg_comments_email_page'] : '';
        if ($value !== '' && $value !== '0') $named[$value] = true;
    }
    foreach ($pages as $i => $p) {
        if (!is_array($p)) continue;
        unset($pages[$i]['comments_email_page']);
        $key = isset($p['key']) ? (string)$p['key'] : '';
        $id  = isset($p['page_id']) ? (int)$p['page_id'] : 0;
        if (($key !== '' && isset($named['tab:' . $key])) || ($id > 0 && isset($named[(string)$id]))) {
            $pages[$i]['comments_email_page'] = 1;
        }
    }
    return $pages;
}

/**
 * The first save of a design opened from a template: the page names chosen
 * when it opened that the site has taken since move on to the next free
 * ones (pg_design_template_free_page_names()), and every link of the saved
 * pages to such a page follows (pg_design_template_relink()). Its comment
 * e-mail page is marked (pg_designer_mark_comment_email_pages()).
 *
 * Only pages saved for the first time (no page_id) are renamed. $pages is
 * the save's page list, returned changed; 'map' (old address => new) goes
 * to pg_design_template_relink_rows() once the save has been checked;
 * 'renamed' is old name => new name.
 *
 * @return array('pages' => array, 'map' => array, 'renamed' => array)
 */
function pg_design_template_first_save_names($pages)
{
    $pages = pg_designer_mark_comment_email_pages(is_array($pages) ? $pages : array());
    $names = array();
    foreach ($pages as $i => $p) {
        if (!is_array($p) || !empty($p['page_id']) || !empty($p['unchanged'])) continue;
        $name = trim((string)(isset($p['page_name']) ? $p['page_name'] : ''));
        if ($name !== '') $names[$i] = $name;
    }
    $none = array('pages' => $pages, 'map' => array(), 'renamed' => array());
    if (!$names) return $none;
    $free = pg_design_template_free_page_names($names, function ($name) {
        return !check_name_availability(array('name' => $name));
    });
    $map = array();
    $renamed = array();
    $base = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
    foreach ($names as $i => $old) {
        if ($free[$i] === $old) continue;
        $pages[$i]['page_name'] = $free[$i];
        $renamed[$old] = $free[$i];
        $map[$base . encode_url_path($old)] = $base . encode_url_path($free[$i]);
    }
    if (!$map) return $none;
    foreach ($pages as $i => $p) {
        if (!is_array($p)) continue;
        foreach ($p as $field => $value) {
            if ($field === 'page_name' || $field === 'key') continue;
            $pages[$i][$field] = pg_design_template_relink($value, $map);
        }
    }
    return array('pages' => $pages, 'map' => $map, 'renamed' => $renamed);
}

/**
 * The links of the opened template's own widget and shared component rows
 * that these pages place, through any number of levels, pointed at the new
 * addresses (pg_design_template_first_save_names()). A row this template
 * did not make (another design's header, another template's band) is never
 * touched (pg_design_template_relink_row_changes()).
 *
 * @param array  $pages       the save's page list
 * @param string $template_id the template the design was opened from
 * @param array  $map         old address => new address
 */
function pg_design_template_relink_rows($pages, $template_id, $map)
{
    if (!$map || (string)$template_id === '') return;
    $sids = array();
    foreach ((array)$pages as $p) {
        if (!is_array($p) || !isset($p['tree_json'])) continue;
        foreach (array_keys(_pg_tpl_used_shared_ids(array($p['tree_json']), array())) as $sid) $sids[$sid] = true;
    }
    $frontier = $sids;
    $rows = array();
    for ($depth = 0; $depth < 8 && $frontier; $depth++) {
        $found = db_items("SELECT id, category, system_region_config, tree_json FROM shared_components
                           WHERE id IN (" . implode(',', array_map('intval', array_keys($frontier))) . ")");
        $nested = array();
        foreach ((is_array($found) ? $found : array()) as $row) {
            $rows[(int)$row['id']] = $row;
            foreach (array_keys(_pg_tpl_used_shared_ids(array($row['tree_json']), array())) as $sid) $nested[$sid] = true;
        }
        $frontier = array_diff_key($nested, $sids);
        $sids += $frontier;
    }
    foreach ($rows as $sid => $row) {
        $changes = pg_design_template_relink_row_changes($row, $template_id, $map);
        if (!$changes) continue;
        $set = array();
        foreach ($changes as $column => $value) $set[] = $column . " = '" . e($value) . "'";
        db("UPDATE shared_components SET " . implode(', ', $set) . ", updated_at = '" . time() . "' WHERE id = '" . (int)$sid . "' LIMIT 1");
    }
}

/**
 * The columns of one shared_components row that relinking to the new
 * addresses changes, as column => new stored text; empty when the row was
 * not made by this template (pg_design_leftover_marked(): its
 * template_origin or its "template:" category names the template) or
 * nothing in it changes. Pure.
 *
 * @param array  $row         category, system_region_config, tree_json
 * @param string $template_id
 * @param array  $map         old address => new address
 * @return array
 */
function pg_design_template_relink_row_changes($row, $template_id, $map)
{
    if (!$map || !is_array($row)) return array();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_leftovers.php');
    if (!pg_design_leftover_marked($row, $template_id)) return array();
    $changes = array();
    $cfg = json_decode(isset($row['system_region_config']) ? (string)$row['system_region_config'] : '', true);
    if (is_array($cfg)) {
        $new_cfg = pg_design_template_relink($cfg, $map);
        if ($new_cfg !== $cfg) {
            $changes['system_region_config'] = json_encode($new_cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
    }
    $tree = json_decode(isset($row['tree_json']) ? (string)$row['tree_json'] : '', true);
    if (is_array($tree)) {
        $new_tree = pg_design_template_relink($tree, $map);
        $tree_json = ($new_tree !== $tree) ? pg_designer_tree_encode($new_tree) : '';
        if ($tree_json !== '') $changes['tree_json'] = $tree_json;
    }
    return $changes;
}

/**
 * A template page's comment settings, as the editor's page fields
 * (pg_comment_editor_keys()), from the page's 'comments' array. Pure.
 *
 * A page without the array has comments off; with it, on. Keys: label,
 * allow_new (on unless given), rating, auto_publish, show_date, login,
 * email_page (a page of the template, '{{tab:<key>}}'), email_subject,
 * notify_email ('{{site_email}}' for the site's address), attachments,
 * select_name, message (shown with the form) and closed_message (shown while
 * new comments are off). Whether the record's sender manages the watchers
 * is not a template key: it stays off.
 *
 * @param mixed $c    the page's 'comments' array
 * @param array $vars the placeholders _pg_tpl_fill() fills
 * @return array
 */
function pg_design_template_page_comments($c, $vars)
{
    $c = is_array($c) ? $c : array();
    $vars = is_array($vars) ? $vars : array();
    $text = function ($key) use ($c) {
        return (isset($c[$key]) && is_scalar($c[$key])) ? (string)$c[$key] : '';
    };

    return array(
        'pg_comments'              => !empty($c) ? 1 : 0,
        'pg_comments_label'        => $text('label'),
        'pg_comments_allow_new'    => isset($c['allow_new']) ? (int)(bool)$c['allow_new'] : 1,
        'pg_comments_rating'       => !empty($c['rating']) ? 1 : 0,
        'pg_comments_auto_publish' => !empty($c['auto_publish']) ? 1 : 0,
        'pg_comments_show_date'    => !empty($c['show_date']) ? 1 : 0,
        'pg_comments_login'        => !empty($c['login']) ? 1 : 0,
        // The comment e-mails: a page of the template ({{tab:<key>}}), its
        // subject, the staff address ({{site_email}}).
        'pg_comments_email_page'    => isset($c['email_page']) ? _pg_tpl_fill((string)$c['email_page'], $vars) : 0,
        'pg_comments_email_subject' => $text('email_subject'),
        'pg_comments_notify_email'  => isset($c['notify_email']) ? _pg_tpl_fill((string)$c['notify_email'], $vars) : '',
        'pg_comments_attachments'    => !empty($c['attachments']) ? 1 : 0,
        'pg_comments_select_name'    => !empty($c['select_name']) ? 1 : 0,
        'pg_comments_message'        => $text('message'),
        'pg_comments_closed_message' => $text('closed_message'),
    );
}

// The kinds of system widget a template leaves to the editor ('tree' =>
// 'starter'). Their layouts are built by the editor's JavaScript
// (StyleDesigner.starterTree()), so writing the template anywhere else needs
// them handed in. $all: every such widget of the template; otherwise only
// the ones this site gets (a shop widget without the shop is left out, the
// way pg_design_template_prepare() leaves it out). $user: the user opening
// the template, whose Publish may switch on a feature the template names
// (pg_design_template_requirement_met()); null reads the site as it is.
function pg_design_template_starter_kinds($tpl, $all = false, $user = null)
{
    $kinds = array();
    if (!is_array($tpl)) return $kinds;
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_publish.php');
    $met = function ($requirement) use ($tpl, $user) {
        return pg_design_template_requirement_met($tpl, $requirement, $user);
    };
    $page_keys = array();
    foreach ((isset($tpl['pages']) && is_array($tpl['pages'])) ? $tpl['pages'] : array() as $p) {
        if ($all || $met(isset($p['requires']) ? $p['requires'] : '')) {
            $page_keys[(string)$p['key']] = true;
        }
    }
    foreach ((isset($tpl['widgets']) && is_array($tpl['widgets'])) ? $tpl['widgets'] : array() as $w) {
        if (!isset($w['tree']) || $w['tree'] !== 'starter') continue;
        if (!$all) {
            if (!$met(isset($w['requires']) ? $w['requires'] : '')) continue;
            $wpage = isset($w['page']) ? (string)$w['page'] : '';
            if ($wpage !== '' && !isset($page_keys[$wpage])) continue;
        }
        // The kind, so a comments widget in the recent mode asks for the
        // list's starter ('comments_recent'), not the thread's.
        $kind = pg_sw_widget_kind(isset($w['config']) ? $w['config'] : null);
        if (preg_match('/^[a-z0-9_]{1,64}$/', $kind)) $kinds[$kind] = $kind;
    }
    return array_values($kinds);
}

// A widget layout that did not come from the template file: an array rooted
// at 'root', every node of a type a widget tree carries, no deeper than the
// validator lets a page be, with no shared component and no PHP node in it
// (a widget row never holds the first, and the second is eval()ed on every
// render). Returns the tree with fresh ids under $prefix, or null.
function _pg_tpl_clean_starter($tree, $prefix)
{
    if (!is_array($tree) || !isset($tree['type']) || $tree['type'] !== 'root') return null;
    $types = array('root', 'container', 'area', 'row', 'col', 'component', 'content', 'region', 'semantic', 'loop_area');
    $ok = true;
    $walk = function (&$node, $depth) use (&$walk, &$ok, $types) {
        if (!$ok) return;
        if (!is_array($node) || $depth > 60
            || !isset($node['type']) || !in_array($node['type'], $types, true)
            || (isset($node['props']) && !is_array($node['props']))
            || (isset($node['children']) && !is_array($node['children']))
            || ($node['type'] === 'content' && isset($node['props']['contentType']) && $node['props']['contentType'] === 'custom_php')) {
            $ok = false;
            return;
        }
        unset($node['_id']);
        if (!empty($node['children'])) {
            foreach ($node['children'] as &$child) $walk($child, $depth + 1);
            unset($child);
        }
    };
    $walk($tree, 0);
    if (!$ok) return null;
    $n = 0;
    _pg_tpl_assign_ids($tree, $prefix, $n);
    return $tree;
}

/**
 * Publish a template as a new design, with no editor open.
 *
 * The server half of what the editor does when a template is opened and
 * published: pg_design_template_prepare() makes the folders and the rows of
 * the widgets and shared components, the design and every page are written
 * the way the editor's save writes them (save_system_style(),
 * pg_designer_save_page()), the pages the widget settings name before they
 * exist become ids (pg_designer_resolve_tab_refs()) and each page's form is
 * made from its form widget (pg_cf_reconcile_page_form()), sample records
 * included.
 *
 * A widget the template leaves to the editor ('tree' => 'starter') gets the
 * layout the editor's own code builds for its kind; that code is JavaScript,
 * so the caller hands the layouts in (StyleDesigner.starterTree()). A
 * template that needs one the caller did not hand in is refused before
 * anything is written.
 *
 * $opts:
 *   starters  array  kind (pg_sw_widget_kind(), e.g. 'comments_recent' for a
 *                    comments widget in the recent mode) => tree, for the
 *                    widgets left to the editor
 *                    (pg_design_template_starter_kinds())
 *   home      bool   make the template's home page - the page keyed 'home',
 *                    else its first page - the site's home page
 *   look      string the design's look (pg_design_looks()); left out: none
 *   palette   string its colour palette (pg_design_palettes()); left out: none
 *   keep_names bool  the pages keep the names the template writes, accented
 *                    letters included (a design carried from another site)
 *   seo       bool   score the pages now, as the editor's save does (default).
 *                    Scoring renders each page, the cart widget included,
 *                    which opens an order for whoever is asking; a caller
 *                    with no visitor behind it leaves the pages to the SEO
 *                    job, which scores every page not scored yet.
 *
 * The pages are validated before anything is written, and a write that
 * fails after that takes back what this call wrote: the pages, the design,
 * the widget and shared component rows and the template's folders that are
 * still empty.
 *
 * Returns array('ok' => true, 'style_id', 'style_name', 'pages' => array(key => page_id),
 * 'home_page_id', 'warnings') or array('ok' => false, 'error' => text).
 */
function pg_design_template_install($template_id, $user, $opts = array())
{
    $tpl = pg_design_template($template_id);
    if (!$tpl) return array('ok' => false, 'error' => lang('The template could not be found.'));
    if (!is_array($user) || empty($user['id']) || !isset($user['role']) || (int)$user['role'] > 1) {
        return array('ok' => false, 'error' => lang('You do not have access to add a design.'));
    }
    $starters = (isset($opts['starters']) && is_array($opts['starters'])) ? $opts['starters'] : array();
    foreach (pg_design_template_starter_kinds($tpl, false, $user) as $kind) {
        if (!isset($starters[$kind]) || !is_array($starters[$kind])) {
            return array('ok' => false, 'error' => lang(array('string' => 'The layout of the "{var:1}" widget is missing.', 'vars' => $kind)));
        }
    }

    $tp = pg_design_template_prepare($template_id, $user, !empty($opts['keep_names']));
    if (empty($tp['ok'])) {
        return array('ok' => false, 'error' => isset($tp['error']) ? $tp['error'] : lang('An error occurred'));
    }

    $row_ids = array();
    foreach (array_merge($tp['widgets'], $tp['shared']) as $r) $row_ids[] = (int)$r['id'];
    $written_pages = array();
    $style_id = 0;
    // Takes back what this call wrote. The folders go only while nothing is
    // in them, deepest first (a template lists a folder after its parent).
    $undo = function () use (&$written_pages, &$style_id, $row_ids, $tp) {
        foreach ($written_pages as $pid) {
            db("DELETE FROM page WHERE page_id = '" . (int)$pid . "' LIMIT 1");
            if (function_exists('pg_cf_page_form_ready') && pg_cf_page_form_ready()) {
                db("DELETE FROM custom_form_pages WHERE page_id = '" . (int)$pid . "'");
                db("DELETE FROM form_fields WHERE page_id = '" . (int)$pid . "'");
            }
        }
        if ($style_id > 0) db("DELETE FROM style WHERE style_id = '" . (int)$style_id . "' LIMIT 1");
        pg_design_template_discard($row_ids);
        foreach (array_reverse($tp['folders']) as $f) {
            $fid = (int)$f['folder_id'];
            if ($fid <= 0) continue;
            if ((int)db_value("SELECT COUNT(*) FROM folder WHERE folder_parent = '$fid'") > 0) continue;
            if ((int)db_value("SELECT COUNT(*) FROM page WHERE page_folder = '$fid'") > 0) continue;
            if ((int)db_value("SELECT COUNT(*) FROM files WHERE folder = '$fid'") > 0) continue;
            db("DELETE FROM folder WHERE folder_id = '$fid' LIMIT 1");
        }
    };

    // The widgets left to the editor: the layouts handed in, written to the
    // rows prepare made with an empty placeholder.
    foreach ($tp['widgets'] as $w) {
        if (empty($w['starter'])) continue;
        $cfg  = json_decode((string)$w['system_region_config'], true);
        $kind = pg_sw_widget_kind($cfg);
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_publish.php');
        $tree = ($kind !== '' && isset($starters[$kind]))
            ? _pg_tpl_clean_starter(pg_design_template_starter_add(pg_design_starter_for_store($starters[$kind]), isset($w['starter_add']) ? $w['starter_add'] : null), 'tpl_' . substr(md5(uniqid('', true)), 0, 6) . '_')
            : null;
        $json = is_array($tree) ? pg_designer_tree_encode($tree) : '';
        if ($json === '') {
            $undo();
            return array('ok' => false, 'error' => lang(array('string' => 'The layout of the "{var:1}" widget is missing.', 'vars' => $kind)));
        }
        db("UPDATE shared_components SET tree_json = '" . e($json) . "', updated_at = '" . time() . "' WHERE id = '" . (int)$w['id'] . "' LIMIT 1");
    }

    $home_key = '';
    if (!empty($opts['home'])) {
        foreach ($tp['pages'] as $p) {
            if ($p['key'] === 'home') { $home_key = 'home'; break; }
        }
        if ($home_key === '' && !empty($tp['pages'])) $home_key = (string)$tp['pages'][0]['key'];
    }

    // The pages, shaped the way the editor sends them. Their trees get the
    // ids the editor would give them when the tabs open.
    $pages = array();
    foreach ($tp['pages'] as $p) {
        $tree = $p['tree'];
        $n = 0;
        _pg_tpl_assign_ids($tree, 'sd_', $n);
        $pages[] = array(
            'key'                      => (string)$p['tab_key'],
            'template_key'             => (string)$p['key'],
            'page_id'                  => 0,
            'page_name'                => (string)$p['page_name'],
            'page_folder'              => (int)$p['page_folder'],
            'page_title'               => (string)$p['page_title'],
            'page_meta_description'    => (string)$p['page_meta_description'],
            'page_search'              => (int)$p['page_search'],
            'page_search_keywords'     => '',
            'page_sitemap'             => (int)$p['page_sitemap'],
            'page_noindex'             => (int)$p['page_noindex'],
            'page_nofollow'            => 0,
            'page_home'                => ($home_key !== '' && $p['key'] === $home_key) ? 1 : 0,
            'pg_comments'              => (int)$p['pg_comments'],
            'pg_comments_label'        => (string)$p['pg_comments_label'],
            'pg_comments_allow_new'    => (int)$p['pg_comments_allow_new'],
            'pg_comments_rating'       => (int)$p['pg_comments_rating'],
            'pg_comments_auto_publish' => (int)$p['pg_comments_auto_publish'],
            'pg_comments_show_date'    => (int)$p['pg_comments_show_date'],
            'pg_comments_login'        => (int)$p['pg_comments_login'],
            // The comment e-mails; a page named by tab key is written below,
            // once the ids are known (pg_designer_resolve_page_tab_refs()).
            'pg_comments_email_page'    => isset($p['pg_comments_email_page']) ? $p['pg_comments_email_page'] : 0,
            'pg_comments_email_subject' => isset($p['pg_comments_email_subject']) ? (string)$p['pg_comments_email_subject'] : '',
            'pg_comments_notify_email'  => isset($p['pg_comments_notify_email']) ? (string)$p['pg_comments_notify_email'] : '',
            'pg_comments_attachments'    => isset($p['pg_comments_attachments']) ? (int)$p['pg_comments_attachments'] : 0,
            'pg_comments_select_name'    => isset($p['pg_comments_select_name']) ? (int)$p['pg_comments_select_name'] : 0,
            'pg_comments_message'        => isset($p['pg_comments_message']) ? (string)$p['pg_comments_message'] : '',
            'pg_comments_closed_message' => isset($p['pg_comments_closed_message']) ? (string)$p['pg_comments_closed_message'] : '',
            'form_settings'            => is_array($p['formSettings']) ? $p['formSettings'] : array(),
            'tree_json'                => pg_designer_tree_encode($tree),
        );
    }
    $pages = pg_designer_mark_comment_email_pages($pages);

    $errors = array();
    $warnings = array();
    foreach ($pages as $p) {
        $r = pg_designer_save_page(0, $p, $user, true);
        foreach ($r['errors'] as $err) $errors[] = $err;
    }
    if ($errors) {
        $undo();
        return array('ok' => false, 'error' => implode(' ', $errors));
    }

    // The design's assets: a template made from a design carries its CSS,
    // JS and fonts, head code and body classes; a shipped template may carry
    // User Styles and fonts (pg_design_template_user_styles()). A template
    // without them gives the design none. A list without the framework rows
    // gets them, so User Styles print after Bootstrap and the look.
    // The inline assets are written into the files directory under their
    // names: one this site already uses (another design's file, an upload,
    // the file of an earlier install of this template) gets a free name in
    // the new design's list, so no file of the site is overwritten. A
    // managed JSON file carries its content in the list and is written the
    // same way, so it is renamed too.
    foreach (array('css', 'js') as $asset_key) {
        $tp['assets'][$asset_key] = (string)pg_designer_asset_free_names((string)$tp['assets'][$asset_key], 'pg_designer_asset_name_taken');
    }
    $style_data = array(
        'style_id'                          => 0,
        'name'                              => (string)$tp['style_name'],
        'theme_id'                          => 0,
        'additional_body_classes'           => (string)$tp['assets']['body_classes'],
        'collection'                        => 'a',
        'social_networking_position'        => (defined('SOCIAL_NETWORKING') && SOCIAL_NETWORKING == TRUE) ? 'bottom_left' : '',
        'style_head'                        => (string)$tp['assets']['head'],
        'style_empty_cell_width_percentage' => '',
        'style_custom_css'                  => pg_design_template_asset_sentinels($tp['assets']['css'], $tp['template']['framework']),
        'style_custom_js'                   => (string)$tp['assets']['js'],
        'style_custom_fonts'                => (string)$tp['assets']['fonts'],
        'user_id'                           => (int)$user['id'],
        'framework'                         => $tp['template']['framework'],
        'template'                          => $tp['template']['id'],
        'template_version'                  => $tp['template']['version'],
    );
    // Written only when asked for, the way the editor's save writes them
    // (save_system_style() checks the keys).
    foreach (array('look', 'palette') as $theme_key) {
        if (array_key_exists($theme_key, $opts)) $style_data[$theme_key] = (string)$opts[$theme_key];
    }
    $style_id = (int)save_system_style($style_data);
    if ($style_id <= 0) {
        $style_id = 0;
        $undo();
        return array('ok' => false, 'error' => lang('The design could not be saved. Please try again.'));
    }
    // The inline asset files in the file manager, as the editor's save
    // writes them.
    if ($style_data['style_custom_css'] !== '' || $style_data['style_custom_js'] !== '') {
        pg_designer_sync_asset_files($style_data['style_custom_css'], $style_data['style_custom_js'], (int)$user['id']);
    }

    $tab_ids = array();
    $id_map  = array();
    foreach ($pages as $p) {
        // A page built from a template is an import for the revision history.
        $p['revision_source'] = 'import';
        $r = pg_designer_save_page($style_id, $p, $user, false);
        if (empty($r['ok']) || (int)$r['page_id'] <= 0) {
            $undo();
            return array('ok' => false, 'error' => implode(' ', (array)$r['errors']));
        }
        $written_pages[] = (int)$r['page_id'];
        $tab_ids[$p['key']] = (int)$r['page_id'];
        $id_map[$p['template_key']] = (int)$r['page_id'];
        foreach ($r['warnings'] as $wn) $warnings[] = $wn;
    }

    // Widget settings that named a page before it had an id, then the forms,
    // in the order the editor's save runs them: a form's "next page" may be
    // a page written after it.
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
    pg_designer_resolve_tab_refs($pages, $tab_ids);
    $tab_id_map = array();
    foreach ($tab_ids as $tab_key => $tab_page_id) $tab_id_map[] = array('key' => (string)$tab_key, 'page_id' => (int)$tab_page_id);
    pg_designer_resolve_page_tab_refs($pages, $tab_id_map, $tab_ids);
    // A file the design limited to some of its pages names them by their
    // template keys (pg_dtc_asset_page_keys()); now they are pages.
    $asset_css = pg_designer_resolve_asset_page_refs($style_data['style_custom_css'], 'key:', $id_map);
    $asset_js  = pg_designer_resolve_asset_page_refs($style_data['style_custom_js'], 'key:', $id_map);
    if ($asset_css !== $style_data['style_custom_css'] || $asset_js !== $style_data['style_custom_js']) {
        db("UPDATE style
            SET style_custom_css = '" . escape($asset_css) . "', style_custom_js = '" . escape($asset_js) . "'
            WHERE style_id = '" . (int)$style_id . "'");
    }
    // A form after the forms its reference fields point into, as the
    // editor's save makes them (pg_cf_reconcile_plan()).
    if (function_exists('pg_cf_reconcile_page_form')) {
        $form_settings = array();
        foreach ($pages as $p) {
            $settings = pg_designer_resolve_tab_values($p['form_settings'], $tab_ids);
            if (trim((string)(isset($settings['form_name']) ? $settings['form_name'] : '')) === '') unset($settings['form_name']);
            $form_settings[(int)$tab_ids[$p['key']]] = $settings;
        }
        $form_plan = pg_cf_reconcile_plan(array_keys($form_settings));
        foreach (array_merge($form_plan['order'], $form_plan['again']) as $form_page_id) {
            pg_cf_reconcile_page_form($form_page_id, (int)$user['id'], $form_settings[$form_page_id]);
        }
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_binding_save.php');
        if (($binding_refused = pg_cf_contact_field_refused_text()) !== '') $warnings[] = $binding_refused;
    }

    // One home page: the one just marked.
    $home_page_id = ($home_key !== '' && isset($id_map[$home_key])) ? (int)$id_map[$home_key] : 0;
    if ($home_page_id > 0) {
        pg_page_home_claim($home_page_id);
    }

    // The scores the pages list shows, as the editor's save leaves them.
    if ((!isset($opts['seo']) || $opts['seo']) && is_file(PG_FUNCTIONS_DIR . '/seo.php')) {
        require_once(PG_FUNCTIONS_DIR . '/seo.php');
        if (function_exists('pg_seo_schema_ready') && pg_seo_schema_ready() && is_file(PG_FUNCTIONS_DIR . '/seo_structure.php')) {
            require_once(PG_FUNCTIONS_DIR . '/seo_structure.php');
            foreach ($written_pages as $pid) {
                try { pg_seo_analyze_record('page', $pid); } catch (Throwable $t) { /* the score is advisory */ }
            }
            try { pg_seo_recalculate('page', $written_pages); } catch (Throwable $t) {}
        }
    }

    // The new design's pages and records are in the site search at once when
    // the caller has the noted pages read (update_search_index.php for new
    // pages, as the installer does), else after the next scheduled tick.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_search_new_pages.php');
    pg_search_new_pages_note($written_pages);
    if (function_exists('pg_search_index_refresh_soon')) pg_search_index_refresh_soon();

    // The template's blog form, for the dashboard's "Write a post": nothing
    // else keeps which page the key blog_new became.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/blog_form.php');
    pg_blog_form_record_template($id_map);

    log_activity(lang(array('string' => 'style ({var:1}) was created', 'vars' => array($tp['style_name']))), isset($user['username']) ? (string)$user['username'] : '');

    return array(
        'ok'           => true,
        'style_id'     => $style_id,
        'style_name'   => (string)$tp['style_name'],
        'pages'        => $id_map,
        'home_page_id' => $home_page_id,
        'warnings'     => $warnings,
    );
}

// The flags a template widget shows a part for, as a first-time visitor sees
// the page: signed out, looking at a record that exists, at a list page
// whose address names no value, at a listing that found records. Every other
// flag (signed in, has orders, just submitted, a list that found nothing...)
// is off in a preview, but for a flag of the sample row drawn
// (_pg_tpl_preview_bind()).
function _pg_tpl_preview_flag_on($flag)
{
    return in_array((string)$flag, array('is_signed_out', 'record_found', 'no_filter_value', 'has_records'), true);
}

// A template tree made drawable without a site: every shared component the
// tree names is put in its place, every widget is drawn from its own layout
// with its bindings turned into the template's samples or, where it ships
// none, left with the words and pictures the canvas shows
// (_pg_tpl_preview_bind()). A listing draws a card a sample, three at most
// (fewer when its own limit is lower: a buy box lists one product), and one
// card when it has no sample (_pg_tpl_preview_context()). A widget whose
// layout the editor builds ('starter') is left out, but for the sign-in ones
// (_pg_tpl_preview_starter_tree()). $context: the widget being drawn.
function _pg_tpl_preview_tree($node, $tpl, $depth = 0, $context = null)
{
    if (!is_array($node) || $depth > 60) return null;
    if (isset($node['type']) && $node['type'] === 'shared_ref') {
        if (isset($node['props']['templateShared'])) {
            $key = (string)$node['props']['templateShared'];
            return (isset($tpl['shared'][$key]['tree']) && is_array($tpl['shared'][$key]['tree']))
                ? _pg_tpl_preview_tree($tpl['shared'][$key]['tree'], $tpl, $depth + 1) : null;
        }
        if (isset($node['props']['templateWidget'])) {
            $key = (string)$node['props']['templateWidget'];
            $w = isset($tpl['widgets'][$key]) ? $tpl['widgets'][$key] : null;
            if (!$w || !isset($w['tree'])) return null;
            if (!_pg_tpl_requirement_met(isset($w['requires']) ? $w['requires'] : '')) return null;
            $layout = ($w['tree'] === 'starter') ? _pg_tpl_preview_starter_tree(pg_sw_widget_kind(isset($w['config']) ? $w['config'] : array())) : $w['tree'];
            if (!is_array($layout)) return null;
            $kind = pg_sw_widget_kind(isset($w['config']) ? $w['config'] : array());
            if ($kind === 'custom_form') {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_preview_forms.php');
                $layout = _pg_tpl_preview_form_tree($layout);
            }
            // A form without a <form> element is named for the preview's script.
            $is_form = in_array($kind, array('custom_form', 'login_form', 'registration', 'forgot_password'), true);
            $wrap = array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => '')
                              + ($is_form ? array('_attrs' => array(array('name' => 'data-pg-preview-form', 'value' => ''))) : array()),
                          'children' => isset($layout['children']) ? $layout['children'] : array());
            return _pg_tpl_preview_tree($wrap, $tpl, $depth + 1, _pg_tpl_preview_context($tpl, $w));
        }
        return null;
    }
    $node = _pg_tpl_preview_bind($node, $tpl, $context);
    if ($node === null) return null;
    $children = array();
    foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
        if (is_array($child) && isset($child['type']) && $child['type'] === 'loop_area') {
            // The repeated part: the sample records. A list inside a record
            // is drawn once, in that record.
            $rows = ($context && !$context['row']) ? $context['rows'] : array(null);
            foreach ($rows as $row) {
                $inner = $context;
                if ($row) $inner['row'] = $row;
                foreach ((isset($child['children']) && is_array($child['children'])) ? $child['children'] : array() as $c) {
                    $r = _pg_tpl_preview_tree($c, $tpl, $depth + 1, $inner);
                    if ($r !== null) $children[] = $r;
                }
            }
            continue;
        }
        $r = _pg_tpl_preview_tree($child, $tpl, $depth + 1, $context);
        if ($r !== null) $children[] = $r;
    }
    $node['children'] = $children;
    return $node;
}

// The pages of a template a preview can show: the public ones a visitor
// finds from the menu, drawn from their own layouts - none with a widget
// whose layout only the editor builds. array(key => title), in the
// template's order. $any_folder: every page drawn from its own layouts,
// wherever it is (pg_design_template_email_pages() picks from those).
function pg_design_template_preview_pages($tpl, $any_folder = false)
{
    $out = array();
    if (!is_array($tpl) || empty($tpl['pages'])) return $out;
    // A thinned template (pg_design_template_thin()) brings them along.
    if (!$any_folder && isset($tpl['preview_pages']) && is_array($tpl['preview_pages'])) return $tpl['preview_pages'];
    $starter = function ($node) use (&$starter, $tpl) {
        if (!is_array($node)) return false;
        if (isset($node['type']) && $node['type'] === 'shared_ref' && isset($node['props']['templateWidget'])) {
            $key = (string)$node['props']['templateWidget'];
            $w = isset($tpl['widgets'][$key]) ? $tpl['widgets'][$key] : null;
            // A widget of no one page (the cart link on every page) is left
            // out of the picture, not the page with it.
            if ($w && isset($w['tree']) && $w['tree'] === 'starter' && (string)(isset($w['page']) ? $w['page'] : '') !== '') return true;
        }
        foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
            if ($starter($child)) return true;
        }
        return false;
    };
    foreach ($tpl['pages'] as $p) {
        if (!_pg_tpl_requirement_met(isset($p['requires']) ? $p['requires'] : '')) continue;
        if (!$any_folder) {
            if ((isset($p['folder']) ? (string)$p['folder'] : '') !== 'public') continue;
            if (!empty($p['noindex']) || (isset($p['sitemap']) && !$p['sitemap'])) continue;
        }
        if ($starter($p['tree'])) continue;
        $out[(string)$p['key']] = isset($p['title']) ? (string)$p['title'] : (string)$p['key'];
    }
    return $out;
}

// The pages a template sends as e-mails: the ones its own settings name as
// an e-mail page - a form's notification or reply ('notify_page_id',
// 'confirm_page_id'), a page's comment e-mail ('email_page'), a widget's
// e-mail page (a setting ending in '_email_page_id'). Those drawn from their
// own layouts, as pg_design_template_preview_pages() takes them, in the
// template's order: array(key => title).
function pg_design_template_email_pages($tpl)
{
    $out = array();
    if (!is_array($tpl) || empty($tpl['pages'])) return $out;
    $named = array();
    $take = function ($value) use (&$named) {
        if (is_string($value) && preg_match('/^\{\{tab:([a-z0-9_-]+)\}\}$/', $value, $m)) $named[$m[1]] = true;
    };
    foreach ($tpl['pages'] as $p) {
        foreach (array('notify_page_id', 'confirm_page_id') as $k) {
            if (isset($p['form'][$k])) $take($p['form'][$k]);
        }
        if (isset($p['comments']['email_page'])) $take($p['comments']['email_page']);
    }
    foreach ((isset($tpl['widgets']) && is_array($tpl['widgets'])) ? $tpl['widgets'] : array() as $w) {
        foreach ((isset($w['config']) && is_array($w['config'])) ? $w['config'] : array() as $k => $v) {
            if (substr((string)$k, -14) === '_email_page_id') $take($v);
        }
    }
    foreach (pg_design_template_preview_pages($tpl, true) as $key => $title) {
        if (isset($named[$key])) $out[$key] = $title;
    }
    return $out;
}

/**
 * The Google Fonts stylesheet URLs for one font of a design (an entry of
 * the editor's `fonts` JSON: family, weights, enabled), in link order.
 * Google answers 400 for a whole css2 request when the family lacks one
 * of the weights asked (or they are out of order), so the regular face is
 * linked on its own first and the weighted request beside it: a family
 * without a ticked weight still loads, and the browser draws the missing
 * weight from the face it has. Weights are kept as unique numbers from 1
 * to 1000 in ascending order; regular alone is one link. A disabled or
 * nameless font gives none. Twin: _sdGfHrefs() in style_designer.src.js.
 */
function pg_google_font_hrefs($font)
{
    if (!is_array($font) || (isset($font['enabled']) && $font['enabled'] === false)) return array();
    if (empty($font['family']) || !is_string($font['family'])) return array();
    $base = 'https://fonts.googleapis.com/css2?family=' . rawurlencode($font['family']);
    $weights = array();
    foreach ((isset($font['weights']) && is_array($font['weights'])) ? $font['weights'] : array() as $w) {
        if (!is_int($w) && !(is_string($w) && ctype_digit($w))) continue;
        $w = (int)$w;
        if ($w >= 1 && $w <= 1000) $weights[$w] = $w;
    }
    sort($weights);
    $hrefs = array($base . '&display=swap');
    if ($weights && $weights !== array(400)) $hrefs[] = $base . ':wght@' . implode(';', $weights) . '&display=swap';
    return $hrefs;
}

/**
 * The head markup for a template's own fonts and CSS (its `assets` 'fonts'
 * and 'css', JSON as the editor stores them), printed the way a published
 * page prints them (get_page_content.php): a Google Fonts link per enabled
 * font, the external stylesheets in their order, the inline CSS as
 * <style id="pg-page-css">, and User Styles last as
 * <style id="pg-user-styles">. The framework sentinels are left out: the
 * preview links the framework itself. An entry limited to some pages
 * (`pages`, `key:<page key>` in a template) is printed on those only.
 */
function _pg_tpl_preview_assets($tpl, $page_key)
{
    $assets = (isset($tpl['assets']) && is_array($tpl['assets'])) ? $tpl['assets'] : array();
    $head = '';

    $fonts = isset($assets['fonts']) && is_string($assets['fonts']) ? json_decode($assets['fonts'], true) : null;
    foreach (is_array($fonts) ? $fonts : array() as $font) {
        foreach (pg_google_font_hrefs($font) as $href) {
            $head .= '<link rel="stylesheet" href="' . h($href) . '">';
        }
    }

    $css = isset($assets['css']) && is_string($assets['css']) ? json_decode($assets['css'], true) : null;
    $links = '';
    $inline = '';
    $user_styles = '';
    foreach (is_array($css) ? $css : array() as $entry) {
        if (!is_array($entry) || (isset($entry['enabled']) && $entry['enabled'] === false)) continue;
        if (!empty($entry['pages']) && is_array($entry['pages']) && !in_array('key:' . $page_key, $entry['pages'], true)) continue;
        $meta = isset($entry['meta']) ? (string)$entry['meta'] : '';
        $content = (isset($entry['content']) && is_string($entry['content'])) ? $entry['content'] : '';
        if ($meta === 'user-styles') {
            if ($content !== '') $user_styles .= $content . "\n";
            continue;
        }
        if ($meta !== '') continue;
        if (isset($entry['type']) && $entry['type'] === 'external-css') {
            $url = trim($content);
            if ($url !== '' && (filter_var($url, FILTER_VALIDATE_URL) || strpos($url, '/') === 0)) {
                $links .= '<link rel="stylesheet" href="' . h($url) . '">';
            }
        } elseif ($content !== '') {
            $name = isset($entry['name']) && is_scalar($entry['name']) ? (string)$entry['name'] : 'file';
            $inline .= '/* ' . str_replace('*/', '', $name) . " */\n" . $content . "\n";
        }
    }
    // A stylesheet's text cannot close the element it is printed in.
    $head .= $links;
    if (trim($inline) !== '') {
        $head .= '<style id="pg-page-css">' . "\n" . str_ireplace('</style', '<\\/style', $inline) . '</style>';
    }
    if ($user_styles !== '') {
        $head .= '<style id="pg-user-styles">' . "\n" . str_ireplace('</style', '<\\/style', $user_styles) . '</style>';
    }
    return $head;
}

/**
 * One page of a template as a visitor would see it, drawn without a site.
 *
 * Nothing is read from or written to a database: the page's tree, the
 * shared components and the widget layouts all come from the template file
 * (_pg_tpl_preview_tree()), and the framework's and the chosen look's and
 * palette's stylesheets are linked the way a published design links them,
 * followed by the template's own fonts and CSS (_pg_tpl_preview_assets());
 * <html> names the look it wears (data-pg-look), as the site's does.
 * For the installer, which offers a template before a site exists.
 *
 * $link: the address a link to another page of the template gets, with
 * {page} for the page's key; '#' by default. The page tells the frame it is
 * in which page it shows (postMessage {pgDesignPreview: key}).
 *
 * Returns the whole HTML document, or '' when the template or the page is
 * not one a preview can show (pg_design_template_preview_pages(),
 * pg_design_template_visitor_pages(), pg_design_template_email_pages()).
 */
function pg_design_template_preview_html($template_id, $page_key, $look = '', $palette = '', $link = '#')
{
    $tpl = pg_design_template($template_id);
    if (!$tpl) return '';
    $pages = pg_design_template_preview_pages($tpl) + pg_design_template_visitor_pages($tpl) + pg_design_template_email_pages($tpl);
    if (!isset($pages[$page_key])) return '';
    $page = null;
    foreach ($tpl['pages'] as $p) {
        if ((string)$p['key'] === (string)$page_key) { $page = $p; break; }
    }
    if (!$page) return '';

    $vars = array(
        'site_name'  => (defined('ORGANIZATION_NAME') && trim((string)ORGANIZATION_NAME) !== '') ? (string)ORGANIZATION_NAME : lang('My Site'),
        'site_email' => (defined('EMAIL_ADDRESS') && trim((string)EMAIL_ADDRESS) !== '') ? (string)EMAIL_ADDRESS : 'hello@example.com',
        'year'       => date('Y'),
        'pages'      => array(),
        'tabs'       => array(),
        'folders'    => array(),
    );
    foreach ($tpl['pages'] as $p) {
        $key = (string)$p['key'];
        $vars['pages'][$key] = isset($pages[$key]) ? str_replace('{page}', rawurlencode($key), (string)$link) : '#';
    }
    $tree = _pg_tpl_fill(_pg_tpl_preview_tree($page['tree'], $tpl), $vars);
    if (!is_array($tree)) return '';
    $html = generate_style_code_from_tree($tree, (string)$page_key, '');
    if ($html === '') return '';

    $fw = pg_design_framework($tpl['framework']);
    $head = '';
    if ($fw['css'] !== '') $head .= '<link rel="stylesheet" href="' . h($fw['css']) . '">';
    if (!empty($fw['bootstrap'])) $head .= '<link rel="stylesheet" href="' . h(pg_design_icons_url()) . '">';
    if (function_exists('pg_design_theme_links')) $head .= pg_design_theme_links($look, $palette, $tpl['framework']);
    $head .= _pg_tpl_preview_assets($tpl, (string)$page_key);
    // A picture of the page has no script to stop a form being sent; where the
    // scripts run, _pg_tpl_preview_foot() takes this off and answers instead.
    $head .= '<style id="pg-preview-still">form{pointer-events:none}</style>';
    $foot = ($fw['js'] !== '') ? '<script src="' . h($fw['js']) . '"></script>' : '';
    $foot .= '<script>try{parent.postMessage({pgDesignPreview:' . json_encode((string)$page_key) . '},"*")}catch(e){}</script>';
    $html = pg_sw_hide_empty_fields($html);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_preview_forms.php');
    $foot .= _pg_tpl_preview_foot($html);

    $html = preg_replace('~<!--pg-active:(?:begin|end)-->~', '', $html);
    $html = preg_replace('~<html lang="[^"]*">~', '<html lang="' . h(lang(array('info' => true))) . '">', $html, 1);
    $html = str_replace('<title></title>', '<title>' . h(isset($page['title']) ? (string)$page['title'] : '') . '</title>', $html);
    $html = str_replace('<meta_tags></meta_tags>', $head, $html);
    $html = str_replace('</body>', $foot . '</body>', $html);
    // The look it wears, on <html> as the site writes it: a template's own
    // fonts are scoped under it.
    if (function_exists('pg_design_look_attr_apply')) $html = pg_design_look_attr_apply($html, pg_design_worn_look($look, $tpl['framework']));
    return $html;
}

/**
 * Where the converted common regions among $sids are drawn: a component made
 * from a common region (category common_region:<id>) is drawn by the
 * region's <cregion> tag, so it is used on every page printing that tag. The
 * tag counts in a style's code (desktop or mobile style of the page), in a
 * page region, in a designer region that embeds it (one level, as
 * get_page_content.php expands them), and as a common region node of a
 * page's designer tree. Only the row that draws the region counts (the
 * lowest id, pg_common_region_components_read()); deleting it brings the
 * region's earlier content back on those pages.
 *
 * @param int[]    $sids   shared component ids
 * @param array    $trees  page rows with page_id and tree_json, as
 *                         pg_shared_component_usage() read them
 * @param callable $fetch  runs a SELECT and returns its rows (db_items())
 * @return array sid => list of {page_id, page_name, page_folder, style_id,
 *               style_name, common_region}; only the sids with pages
 */
function pg_shared_component_region_usage_read(array $sids, array $trees, $fetch)
{
    $ids = array();
    foreach ($sids as $sid) {
        if ((int)$sid > 0) $ids[(int)$sid] = (int)$sid;
    }
    if (!$ids) return array();

    $rows = call_user_func($fetch,
        "SELECT id, category FROM shared_components
         WHERE id IN (" . implode(',', $ids) . ")
           AND category LIKE 'common\\_region:%'
           AND ((system_region_config IS NULL) OR (system_region_config = ''))");
    $region_of = array();
    foreach ((is_array($rows) ? $rows : array()) as $row) {
        $rid = pg_common_region_ids_from_categories(array((string)$row['category']));
        if ($rid) $region_of[(int)$row['id']] = $rid[0];
    }
    if (!$region_of) return array();

    // A second row made from the same region draws nothing.
    $read = array();
    $drawn_by = pg_common_region_components_read($read, array_values(array_unique($region_of)), $fetch);
    foreach ($region_of as $sid => $rid) {
        if ($drawn_by[$rid] !== $sid) unset($region_of[$sid]);
    }
    if (!$region_of) return array();

    // Region name => the component drawing it.
    $sid_of = array();
    $rows = call_user_func($fetch,
        "SELECT cregion_id, cregion_name FROM cregion WHERE cregion_id IN (" . implode(',', array_unique($region_of)) . ")");
    foreach ((is_array($rows) ? $rows : array()) as $row) {
        $sid = array_search((int)$row['cregion_id'], $region_of, true);
        if ($sid !== false) $sid_of[(string)$row['cregion_name']] = array('sid' => $sid, 'region' => (string)$row['cregion_name']);
    }
    if (!$sid_of) return array();

    $like = function (array $names, $column) {
        $parts = array();
        foreach ($names as $name) {
            $parts[] = $column . " LIKE '%" . e(escape_like('<cregion>' . $name . '</cregion>')) . "%'";
        }
        return '(' . implode(' OR ', $parts) . ')';
    };
    $tagged = function ($html) use (&$sid_of) {
        $found = array();
        foreach ($sid_of as $name => $to) {
            if (stripos((string)$html, '<cregion>' . $name . '</cregion>') !== false) $found[] = $to;
        }
        return $found;
    };

    // A designer region printing the tag prints the component too.
    $rows = call_user_func($fetch,
        "SELECT cregion_name, cregion_content FROM cregion
         WHERE cregion_designer_type = 'yes' AND " . $like(array_keys($sid_of), 'cregion_content'));
    foreach ((is_array($rows) ? $rows : array()) as $row) {
        $outer = (string)$row['cregion_name'];
        if (isset($sid_of[$outer])) continue;
        $inner = $tagged($row['cregion_content']);
        if ($inner) $sid_of[$outer] = $inner[0];
    }

    // page id => sid => region name
    $pages = array();
    $styles = array();
    $rows = call_user_func($fetch,
        "SELECT style_id, style_code FROM style WHERE " . $like(array_keys($sid_of), 'style_code'));
    foreach ((is_array($rows) ? $rows : array()) as $row) {
        foreach ($tagged($row['style_code']) as $to) $styles[(int)$row['style_id']][$to['sid']] = $to['region'];
    }
    $rows = call_user_func($fetch,
        "SELECT pregion_page, pregion_content FROM pregion WHERE " . $like(array_keys($sid_of), 'pregion_content'));
    foreach ((is_array($rows) ? $rows : array()) as $row) {
        foreach ($tagged($row['pregion_content']) as $to) $pages[(int)$row['pregion_page']][$to['sid']] = $to['region'];
    }
    foreach ($trees as $row) {
        $json = (string)$row['tree_json'];
        if (strpos($json, '"regionName"') === false) continue;
        $tree = json_decode($json, true);
        if (!is_array($tree)) continue;
        $stack = array($tree);
        while ($stack) {
            $node = array_pop($stack);
            if (!is_array($node)) continue;
            $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
            if (isset($node['type'], $props['regionType'], $props['regionName']) && $node['type'] === 'region'
                && in_array($props['regionType'], array('common', 'designer'), true)
                && isset($sid_of[(string)$props['regionName']])) {
                $to = $sid_of[(string)$props['regionName']];
                $pages[(int)$row['page_id']][$to['sid']] = $to['region'];
            }
            if (!empty($node['children']) && is_array($node['children'])) {
                foreach ($node['children'] as $child) $stack[] = $child;
            }
        }
    }

    $where = array();
    if ($styles) {
        $in = implode(',', array_keys($styles));
        $where[] = "page.page_style IN ($in) OR page.mobile_style_id IN ($in)";
    }
    if ($pages) $where[] = 'page.page_id IN (' . implode(',', array_keys($pages)) . ')';
    if (!$where) return array();

    $usage = array();
    $rows = call_user_func($fetch,
        "SELECT page.page_id, page.page_name, page.page_folder, page.page_style AS style_id, page.mobile_style_id,
                style.style_name
         FROM page
         LEFT JOIN style ON page.page_style = style.style_id
         WHERE " . implode(' OR ', $where));
    foreach ((is_array($rows) ? $rows : array()) as $row) {
        $page_id = (int)$row['page_id'];
        $found = isset($pages[$page_id]) ? $pages[$page_id] : array();
        foreach (array('style_id', 'mobile_style_id') as $col) {
            $style = isset($row[$col]) ? (int)$row[$col] : 0;
            if (isset($styles[$style])) $found += $styles[$style];
        }
        foreach ($found as $sid => $region) {
            $usage[$sid][] = array(
                'page_id'       => $page_id,
                'page_name'     => (string)$row['page_name'],
                'page_folder'   => (int)$row['page_folder'],
                'style_id'      => (int)$row['style_id'],
                'style_name'    => (string)$row['style_name'],
                'common_region' => $region,
            );
        }
    }
    return $usage;
}

/**
 * Where shared components and system widgets are placed.
 *
 * sid → the pages whose tree references it, each with the design it belongs
 * to ({page_id, page_name, style_id, style_name, binned}). Every page counts,
 * the recycle bin included: a page brought back from the bin must find its
 * widget where it left it; `binned` tells such a page apart. That includes
 * a binned page whose design has since been deleted: its style row is gone
 * (LEFT JOIN), style_name is then '' and style_id the id it still carries.
 * A binned page's page_name is the name it had before the bin parked it
 * (pg_recycle_parked_original()). Trees live on the page since the multi-page designer; an un-migrated
 * database falls back to the per-style scan and page_id is 0. $ids limits
 * the answer to those rows (null = every row).
 *
 * A component placed inside another one (a widget in a header) is used on
 * every page that places that one, through any number of levels.
 */
function pg_shared_component_usage($ids = null)
{
    if ($ids === null) {
        $ids  = array();
        $rows = db_items("SELECT id FROM shared_components");
        foreach ((is_array($rows) ? $rows : array()) as $r) $ids[] = (int)$r['id'];
    }
    $usage = array();
    foreach ((array)$ids as $sid) {
        $sid = (int)$sid;
        if ($sid > 0) $usage[$sid] = array();
    }
    if (empty($usage)) return $usage;

    if (pg_multi_page_design_ready()) {
        $trees = db_items(
            "SELECT page.page_id, page.page_name, page.page_folder, page.page_style AS style_id, style.style_name,
                    " . pg_page_tree_sql_expr() . " AS tree_json
             FROM page
             LEFT JOIN style ON page.page_style = style.style_id
             WHERE " . pg_page_visual_design_sql() . "
             HAVING tree_json IS NOT NULL AND tree_json != ''"
        );
    } else {
        $trees = db_items(
            "SELECT 0 AS page_id, style_name AS page_name, 0 AS page_folder, style_id, style_name, style_tree_json AS tree_json
             FROM style
             WHERE style_tree_json IS NOT NULL AND style_tree_json != ''"
        );
    }
    $bin_folders = array_flip(pg_recycle_bin_folder_ids());
    if ($bin_folders) require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
    // Placements on the pages themselves, for every component named — the
    // ones asked about and the ones that may contain them.
    $direct = array();
    foreach ((is_array($trees) ? $trees : array()) as $row) {
        $json = (string)$row['tree_json'];
        if (strpos($json, '"sharedId"') === false) continue;
        // The whole digit run, so id 1 never matches a reference to 10.
        if (!preg_match_all('/"sharedId":\s*"?(\d+)/', $json, $m)) continue;
        $binned    = isset($bin_folders[(int)$row['page_folder']]);
        $page_name = (string)$row['page_name'];
        if ($binned) {
            $original = pg_recycle_parked_original($page_name, (int)$row['page_id']);
            if ($original !== '') $page_name = $original;
        }
        foreach (array_unique($m[1]) as $sid) {
            $direct[(int)$sid][] = array(
                'page_id'    => (int)$row['page_id'],
                'page_name'  => $page_name,
                'style_id'   => (int)$row['style_id'],
                'style_name' => (string)$row['style_name'],
                'binned'     => $binned,
            );
        }
    }

    // A converted common region is drawn by its tag (#11502): the pages
    // printing the tag use the component that draws it.
    $region_usage = pg_shared_component_region_usage_read(array_keys($usage), is_array($trees) ? $trees : array(), 'db_items');
    foreach ($region_usage as $sid => $places) {
        foreach ($places as $u) {
            $binned = isset($bin_folders[$u['page_folder']]);
            if ($binned) {
                $original = pg_recycle_parked_original($u['page_name'], $u['page_id']);
                if ($original !== '') $u['page_name'] = $original;
            }
            $u['binned'] = $binned;
            unset($u['page_folder']);
            $direct[$sid][] = $u;
        }
    }

    // Which components place which: child id => parent ids.
    $parents = array();
    $nested  = db_items("SELECT id, tree_json FROM shared_components WHERE tree_json LIKE '%sharedId%'");
    foreach ((is_array($nested) ? $nested : array()) as $row) {
        $pid = (int)$row['id'];
        if (!preg_match_all('/"sharedId":\s*"?(\d+)/', (string)$row['tree_json'], $m)) continue;
        foreach (array_unique($m[1]) as $cid) {
            $cid = (int)$cid;
            if ($cid > 0 && $cid !== $pid) $parents[$cid][$pid] = true;
        }
    }

    foreach (array_keys($usage) as $sid) {
        $seen  = array($sid => true);
        $queue = array($sid);
        $keys  = array();
        while (!empty($queue)) {
            $cur = array_shift($queue);
            foreach ((isset($direct[$cur]) ? $direct[$cur] : array()) as $u) {
                $key = $u['page_id'] . ':' . $u['style_id'] . ':' . $u['page_name'];
                if (isset($keys[$key])) continue;
                $keys[$key] = true;
                $usage[$sid][] = $u;
            }
            foreach ((isset($parents[$cur]) ? array_keys($parents[$cur]) : array()) as $pid) {
                if (!isset($seen[$pid])) {
                    $seen[$pid] = true;
                    $queue[] = $pid;
                }
            }
        }
    }
    return $usage;
}

/**
 * The ids a bulk delete of shared components names, cleaned: positive
 * integers, each once, in the order given. There is no upper bound: the
 * statements take them in slices (pg_shared_component_id_slices()). Pure.
 *
 * @param mixed $raw the request's ids (array, or a single value)
 * @return int[]
 */
function pg_shared_component_delete_ids($raw)
{
    $ids = array();
    foreach ((array)$raw as $one) {
        if (!is_scalar($one)) continue;
        $one = (int)$one;
        if ($one > 0) $ids[$one] = $one;
    }
    return array_values($ids);
}

/**
 * Any number of shared component ids cut into the comma lists of IN (…)
 * clauses, 500 to a list, so one statement never grows past what a server
 * packet holds however many rows a bulk delete names. Pure.
 *
 * @param int[] $ids
 * @return string[] e.g. array('4,7,9')
 */
function pg_shared_component_id_slices($ids)
{
    $lists = array();
    foreach (array_chunk(array_values(array_map('intval', (array)$ids)), 500) as $slice) {
        $lists[] = implode(',', $slice);
    }
    return $lists;
}

/**
 * What a bulk delete of shared components does with each id asked for
 * (shared_component/delete_many). A row already gone is skipped. A row a
 * saved page still places is kept, with where it is placed, unless $force:
 * the operator has seen those places and confirmed. Pure.
 *
 * @param int[] $ids   cleaned ids (pg_shared_component_delete_ids())
 * @param array $names id => name of the rows that exist
 * @param array $usage id => placements (pg_shared_component_usage())
 * @param bool  $force delete rows that are still placed too
 * @return array 'deleted' => int[], 'kept' => list of {id, name, usage}
 */
function pg_shared_component_delete_split($ids, $names, $usage, $force)
{
    $deleted = array();
    $kept    = array();
    foreach ((array)$ids as $id) {
        $id = (int)$id;
        if (!isset($names[$id])) continue;
        if (!$force && !empty($usage[$id])) {
            $kept[] = array('id' => $id, 'name' => (string)$names[$id], 'usage' => $usage[$id]);
            continue;
        }
        $deleted[] = $id;
    }
    return array('deleted' => $deleted, 'kept' => $kept);
}

/**
 * Widget trees and settings the current request renders in place of the
 * saved ones: sid => {tree_json, cfg}. Set only by the editor's Preview.
 */
function pg_sw_preview_overrides($set = null)
{
    static $overrides = array();
    if ($set !== null) $overrides = is_array($set) ? $set : array();
    return $overrides;
}

// A page an unsaved tab stands for has no id yet: a `tab:<key>` setting is
// "nothing chosen" in a preview.
function _pg_preview_drop_tab_refs($value)
{
    if (is_array($value)) {
        foreach ($value as $k => $v) $value[$k] = _pg_preview_drop_tab_refs($v);
        return $value;
    }
    return (is_string($value) && strncmp($value, 'tab:', 4) === 0) ? 0 : $value;
}

/**
 * What the Preview may use of a request: the page and the editor's comment
 * settings, by what the user may do with that page
 * (pg_designer_page_access()). A page they may not know is drawn as an
 * unsaved one (no thread). A page they may see but not edit is drawn with
 * its stored comment settings: the editor's would switch its comments on, or
 * change who may read them, on a page they cannot change. Pure.
 *
 * @param mixed  $page_id  the page the request names
 * @param mixed  $settings the request's comment_settings
 * @param string $access   'edit' | 'locked' | 'hidden'
 * @return array page_id, comment_settings
 */
function pg_designer_preview_input($page_id, $settings, $access)
{
    $page_id = (int)$page_id;
    if ($page_id <= 0 || $access === 'hidden') $page_id = 0;

    return array(
        'page_id'          => $page_id,
        'comment_settings' => ($page_id > 0 && $access === 'edit' && is_array($settings)) ? $settings : array(),
    );
}

/**
 * Whether the tree renderer marks elements with their node ids
 * (data-pg-node): on only while the editor's SEO check renders a draft
 * (pg_seo_check_draft_render()), whose findings badge the canvas by them.
 *
 * @param bool|null $set true/false to switch, null to read
 * @return bool
 */
function pg_designer_audit_render($set = null)
{
    static $on = false;
    if ($set !== null) $on = (bool)$set;
    return $on;
}

/**
 * The editor's widget payload as pg_sw_preview_overrides() rows: sid =>
 * tree_json and settings (a `tab:` page reads as nothing chosen), at most
 * 40. Shared by the Preview and the SEO check on the draft. Pure.
 *
 * @param array $widgets [{id, tree_json, system_region_config}]
 * @return array sid => array(tree_json, cfg)
 */
function pg_designer_preview_override_rows($widgets)
{
    $overrides = array();
    foreach ((array)$widgets as $w) {
        if (!is_array($w) || count($overrides) >= 40) continue;
        $sid = isset($w['id']) ? (int)$w['id'] : 0;
        if ($sid <= 0) continue;
        $cfg = isset($w['system_region_config']) ? json_decode((string)$w['system_region_config'], true) : null;
        $overrides[$sid] = array(
            'tree_json' => isset($w['tree_json']) ? (string)$w['tree_json'] : '',
            'cfg'       => is_array($cfg) ? _pg_preview_drop_tab_refs($cfg) : null,
            // The Preview's case for this widget alone ("Check all cases").
            'case'      => (isset($w['case']) && is_string($w['case'])) ? $w['case'] : '',
            // The record chosen for this widget alone, 0 none (the "Record"
            // chooser of a page with more than one single-record widget).
            'record'    => (isset($w['record']) && (is_int($w['record']) || (is_string($w['record']) && ctype_digit($w['record']) && strlen($w['record']) <= 18)))
                ? max(0, (int)$w['record']) : 0,
        );
    }
    return $overrides;
}

/**
 * One widget row of a Preview request, by the caller's level. A full
 * designer previews the tree and settings the editor holds, saved or not;
 * anyone else names the widget, its case and its record only, and the
 * widget is drawn from its stored tree and settings
 * (pg_designer_preview_override_rows() reads the missing ones as "stored").
 * Pure.
 *
 * @param mixed $widget {id, tree_json, system_region_config, case, record}
 * @param bool  $full   pg_designer_is_full() of the caller
 * @return array the row the Preview may use
 */
function pg_designer_preview_request_widget($widget, $full)
{
    if (!is_array($widget)) return array();
    if ($full) return $widget;
    $out = array();
    foreach (array('id', 'case', 'record') as $key) {
        if (array_key_exists($key, $widget)) $out[$key] = $widget[$key];
    }
    return $out;
}

/**
 * The pages of a preview_widgets_batch request (the Prototype view's
 * pictures: assets/js/pg_proto_hotspots.js picBatches()): each entry's page
 * id, widget rows and comment settings, at most 12 entries, the most a
 * request draws. Every entry keeps its place, a malformed one as a page
 * with no widgets, so each picture reads its answer by its place. Pure.
 *
 * @param mixed $batch the request's `batch`
 * @return array [{page_id, widgets, comment_settings}]
 */
function pg_designer_preview_batch($batch)
{
    $out = array();
    if (!is_array($batch)) return $out;
    foreach (array_slice(array_values($batch), 0, 12) as $one) {
        $one = is_array($one) ? $one : array();
        $out[] = array(
            'page_id'          => isset($one['page_id']) ? (int)$one['page_id'] : 0,
            'widgets'          => (isset($one['widgets']) && is_array($one['widgets'])) ? array_values($one['widgets']) : array(),
            'comment_settings' => (isset($one['comment_settings']) && is_array($one['comment_settings'])) ? $one['comment_settings'] : null,
        );
    }
    return $out;
}

/**
 * The editor's Preview: the system widgets on a page, rendered by the server,
 * which the blob page the editor opens cannot do.
 *
 * Each widget renders from the tree and settings the editor holds now, saved
 * or not, and inside the page once it has been saved: the address the
 * widgets read ($_GET['page']) is that page's. A widget that shows one
 * record gets a real one - the newest submission of its form, the first
 * product of its group - the way the SEO pass picks one
 * (pg_seo_render_context()); the renderer's own access rules still decide
 * whether the editor may see it. The render is a background one:
 * output_error() throws, no status code is written, nobody is redirected,
 * and it is drawn as a visitor who is not signed in would see it.
 *
 * A comments widget draws the saved page's thread: the page is the drawn
 * page (pg_sw_render_context()'s 'page_id'), the page's record widget (the
 * stored one, the widget pg_sw_record_comment_context() reads) gets its
 * newest record in ?r=, and the page's comment settings are the ones the
 * editor holds ($comment_settings, the editor's pg_comments* fields, saved
 * or not: pg_comments_preview_page()). A page not saved yet has no thread:
 * the widget draws nothing.
 *
 * "Preview as" ($preview_as, with the operator in $user): the page's
 * choice of record, visitor and case (pg_preview_as_choice()), a widget
 * row's own 'case' and 'record' over the page's. Each widget is drawn with its setup
 * (pg_preview_as_setup()) held for its renderers in pg_preview_as_while(),
 * which also puts the session back after it; a single-record widget draws
 * the record of its pick (pg_preview_as_record_target()), within what the
 * operator may open. With no operator the default pick is drawn, as before.
 * $setups, when given, receives sid => {case, record, source, cases}: the
 * case and record drawn, and what the "Preview as" bar offers the widget.
 *
 * @param int        $page_id          the page, 0 when it has not been saved
 * @param array      $widgets          [{id, tree_json, system_region_config, case, record}]
 * @param array      $comment_settings the page's comment settings as the editor
 *                                     holds them (pg_comment_editor_keys())
 * @param mixed      $preview_as       {record, visitor, case, page: {access_rules, audience}}
 * @param array|null $user             validate_user(), null for no operator
 * @param array|null $setups           out: sid => {case, record, source, cases}
 * @return array sid => html
 */
function pg_designer_preview_widgets($page_id, $widgets, $comment_settings = array(), $preview_as = null, $user = null, &$setups = null)
{
    $page_id   = (int)$page_id;
    $overrides = pg_designer_preview_override_rows($widgets);
    $setups    = array();
    if (empty($overrides)) return array();

    $page_name = ($page_id > 0) ? (string)db_value("SELECT page_name FROM page WHERE page_id = '" . $page_id . "' LIMIT 1") : '';

    $saved_get   = $_GET;
    $saved_seo   = pg_seo_rendering();
    $saved_throw = pg_error_throws();
    // Figures read as on the page, not in the panel's language
    // (pg_page_language()).
    $drawing = new PgPageDrawing();
    pg_seo_rendering(true);
    pg_error_throws(true);
    pg_sw_preview_overrides($overrides);

    $out = array();
    // The drawn page, for a widget whose data is the page's own (the comments
    // widget's thread); a pass of its own, so the claims of the page drawn
    // around this request are neither read nor cleared; the comment settings
    // the editor holds for the page.
    $saved_ctx      = pg_sw_render_context(array('email' => false, 'page_id' => $page_id));
    $saved_comments = pg_comments_widget_pages(array());
    $saved_preview  = null;
    $preview_set    = $page_id > 0
        && is_array($comment_settings) && !empty($comment_settings);
    if ($preview_set) {
        $saved_preview = pg_comments_preview_page(array('page_id' => $page_id, 'columns' => pg_comment_editor_columns($comment_settings)));
    }
    try {
        // The settings of every widget first: the page's choice is read
        // back against the kinds the page holds.
        $cfgs = array();
        foreach ($overrides as $sid => $ov) {
            $cfg = $ov['cfg'];
            if (!is_array($cfg)) {
                $cfg = json_decode((string)db_value("SELECT system_region_config FROM shared_components WHERE id = '" . (int)$sid . "' LIMIT 1"), true);
            }
            $cfgs[$sid] = $cfg;
        }
        $kinds = array();
        foreach ($cfgs as $cfg) $kinds[] = pg_sw_widget_kind($cfg);
        $pa     = is_array($preview_as) ? $preview_as : array();
        $choice = pg_preview_as_choice($pa, $kinds, (isset($pa['page']) && is_array($pa['page'])) ? $pa['page'] : array());

        foreach ($overrides as $sid => $ov) {
            $_GET = array();
            if ($page_name !== '') $_GET['page'] = $page_name;

            $cfg = $cfgs[$sid];
            // The kind: a list of recent comments reads its own source
            // pages and takes no record of this page.
            $type = pg_sw_widget_kind($cfg);
            $own  = pg_preview_as_row_choice($choice, $ov);
            $setup = pg_preview_as_setup($type, $own);

            $target = array('get' => array(), 'address' => '', 'id' => 0);
            if ($type === 'form_item_view' || $type === 'calendar_event_view') {
                $target = pg_preview_as_record_target($setup, $cfg, $page_id, $user);
            } elseif ($type === 'comments' && $page_id > 0) {
                // A record page's thread is the shown record's: the record
                // the page's stored record widget draws here, with that
                // widget's own chosen record and case when it is drawn too.
                $fiv = pg_sw_page_widget($page_id, 'form_item_view');
                if ($fiv) {
                    $target = pg_preview_as_record_target(pg_preview_as_setup('form_item_view', pg_preview_as_row_choice($choice, isset($overrides[(int)$fiv['id']]) ? $overrides[(int)$fiv['id']] : null)), $fiv['cfg'], $page_id, $user);
                    $target['id'] = 0;
                }
            } elseif ($type === 'catalog_item_view' && $page_name !== '') {
                $target = pg_preview_as_record_target($setup, $cfg, $page_id, $user);
                if ($target['address'] !== '') $_GET['page'] = $page_name . '/' . $target['address'];
            }
            foreach ($target['get'] as $k => $v) $_GET[$k] = $v;
            // What the "Preview as" bar offers for this widget: its record
            // source ('' none) and its cases (pg_preview_as_kind_cases()).
            $setups[(int)$sid] = array(
                'case'   => $setup['case'],
                'record' => (int)$target['id'],
                'source' => pg_preview_as_record_source($type),
                'cases'  => pg_preview_as_kind_cases($type),
            );
            // A Data view of a table for members or named people offers
            // "Visitor" ("Signed out" / "Signed in").
            if ($type === 'data_view') {
                pg_widget_load('data_view');
                if (pg_data_view_widget_offers_visitor($cfg)) $setups[(int)$sid]['visitor'] = true;
            }

            $html = pg_preview_as_while($setup, function () use ($sid) {
                ob_start();
                try {
                    $html = _expand_system_widgets('<!--pg-system-widget:' . (int)$sid . '-->', 'preview');
                    // What the widget's own layout places (nested components).
                    $html = pg_expand_nested_components($html, 'preview');
                } catch (Throwable $t) {
                    $html = '';
                }
                ob_end_clean();
                return $html;
            });
            $out[(int)$sid] = pg_designer_resolve_output_placeholders((string)$html);
        }
    } finally {
        $_GET = $saved_get;
        pg_seo_rendering($saved_seo);
        pg_error_throws($saved_throw);
        pg_sw_preview_overrides(array());
        pg_sw_render_context($saved_ctx);
        pg_comments_widget_pages($saved_comments);
        if ($preview_set) {
            pg_comments_preview_page(array());
            if (is_array($saved_preview)) pg_comments_preview_page($saved_preview);
        }
    }
    return $out;
}

/**
 * The address placeholders a page's output resolves last
 * (get_page_content.php): rich text keeps its images and links as
 * "{path}name.jpg". The Preview and the canvas's ghost records take widget
 * HTML straight from the renderer, so they resolve the same placeholders
 * here, or every image in a record is a request for "/%7Bpath%7Dname.jpg".
 *
 * @param string      $html
 * @param string|null $path               OUTPUT_PATH when null
 * @param string|null $software_directory OUTPUT_SOFTWARE_DIRECTORY when null
 * @return string
 */
function pg_designer_resolve_output_placeholders($html, $path = null, $software_directory = null)
{
    $html = (string)$html;
    if ($html === '' || strpos($html, '{') === false) return $html;
    if ($path === null) $path = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
    if ($software_directory === null) $software_directory = defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : '';
    $html = preg_replace('/{path}/i', pg_regex_replacement((string)$path), $html);
    return preg_replace('/{software_directory}/i', pg_regex_replacement((string)$software_directory), $html);
}

/**
 * Real records for the canvas: a listing widget's repeated part rendered by
 * the server, one HTML string per record. The card on the canvas stands for
 * the first record the page shows, so this returns the rest of the page's
 * first page (its items per page, capped by its maximum), at most $limit.
 *
 * The widget renders from the editor's tree and settings (saved or not; the
 * stored ones where the row carries none) with
 * a marker around every repetition of its loop area, and the repetitions are
 * cut out of the answer; whatever the widget draws once - search box,
 * pagination, headings - is left behind. Same background render as the
 * Preview (pg_designer_preview_widgets()): what a visitor who is not signed
 * in would see.
 *
 * @param int   $page_id the page, 0 when it has not been saved
 * @param array $widget  {id, tree_json, system_region_config}
 * @param int   $limit   1..24
 * @return string[]
 */
function pg_designer_widget_ghosts($page_id, $widget, $limit = 10)
{
    if (!is_array($widget)) return array();
    $sid   = isset($widget['id']) ? (int)$widget['id'] : 0;
    $limit = max(1, min(24, (int)$limit));
    // A row without a tree (a caller who may not change the widget) draws
    // the stored one.
    $tree_json = isset($widget['tree_json']) ? (string)$widget['tree_json']
               : (($sid > 0) ? (string)db_value("SELECT tree_json FROM shared_components WHERE id = '" . $sid . "' LIMIT 1") : '');
    $tree  = ($tree_json !== '') ? json_decode($tree_json, true) : null;
    if ($sid <= 0 || !is_array($tree)) return array();

    $cfg = isset($widget['system_region_config']) ? json_decode((string)$widget['system_region_config'], true) : null;
    if (!is_array($cfg)) {
        $cfg = json_decode((string)db_value("SELECT system_region_config FROM shared_components WHERE id = '" . $sid . "' LIMIT 1"), true);
    }
    if (!is_array($cfg)) return array();
    $type = isset($cfg['regionType']) ? (string)$cfg['regionType'] : 'form_list_view';
    if (in_array($type, array('submitted_forms_list', 'form_list', 'blog_list'), true)) $type = 'form_list_view';
    if (!in_array($type, array('form_list_view', 'catalog_listing'), true)) return array();

    // Mark every repetition of the first loop area, the main loop: a list
    // inside a record (props.source) is skipped with everything in it.
    $marked = false;
    $mark = function (&$node) use (&$mark, &$marked) {
        if ($marked || !is_array($node) || empty($node['children']) || !is_array($node['children'])) return;
        foreach ($node['children'] as $i => $child) {
            if (pg_sw_list_is_sourced($child)) continue;
            if (is_array($child) && isset($child['type']) && $child['type'] === 'loop_area') {
                $kids = (isset($child['children']) && is_array($child['children'])) ? $child['children'] : array();
                if (empty($kids)) return;
                array_unshift($kids, array('type' => 'content', 'props' => array('contentType' => 'custom_html', 'html' => '<!--pg-ghost-start-->'), 'children' => array()));
                $kids[] = array('type' => 'content', 'props' => array('contentType' => 'custom_html', 'html' => '<!--pg-ghost-end-->'), 'children' => array());
                $node['children'][$i]['children'] = $kids;
                $marked = true;
                return;
            }
            $mark($node['children'][$i]);
            if ($marked) return;
        }
    };
    $mark($tree);
    if (!$marked) return array();

    // The canvas holds as many cards as the page's first page: that page is
    // rendered and everything after its first record follows the card, each
    // record in the place it takes on the page. A widget set to three
    // records shows the card and two records, not the card and ten.
    $shown = isset($cfg['items_per_page']) ? (int)$cfg['items_per_page'] : 10;
    if ($shown <= 0) $shown = 10;
    $max = isset($cfg['max_results']) ? (int)$cfg['max_results'] : 0;
    if ($max > 0 && $max < $shown) $shown = $max;
    if ($shown < 2) return array();
    $fetch = min($shown, $limit + 1);

    $cfg['items_per_page'] = $fetch;
    unset($cfg['max_results']);

    $html = pg_designer_preview_widgets($page_id, array(array(
        'id'                   => $sid,
        'tree_json'            => json_encode($tree, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'system_region_config' => json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    )));
    $html = isset($html[$sid]) ? (string)$html[$sid] : '';
    if ($html === '' || !preg_match_all('/<!--pg-ghost-start-->(.*?)<!--pg-ghost-end-->/s', $html, $m)) return array();

    $rows = array();
    foreach ($m[1] as $row) {
        $row = trim(preg_replace('/<!--pg-custom-php:[^>]*-->/', '', $row));
        if ($row !== '') $rows[] = $row;
        if (count($rows) >= $fetch) break;
    }
    // The first record's place is the card's.
    return array_slice($rows, 1);
}

// ========================= PAGE TAB LAYOUT ======================================================
//
// The order of a design's page tabs in the editor and the named, coloured
// groups they sit in (2026.4.8; style.style_tab_layout). The layout is an
// editor preference, not page content: it is written by its own endpoint
// (designer/tab_layout) the moment it changes, never by Save, and the site
// does not read it. Collapsing a group is kept per browser (localStorage).
//
// Stored shape, version 1:
//   {"v":1,
//    "groups":{"g1":{"name":"Docs","color":"orange"}},
//    "tabs":[{"id":12},{"id":13,"g":"g1"},{"id":14,"g":"g1"},{"id":15}],
//    "proto":{"p12":{"x":0,"y":0},"s5":{"x":408,"y":0}}}
// `proto` (optional) holds the Prototype view's frame places.
// `id` is a page_id of the design. The editor keeps a twin of the
// normaliser (_pgTabsNormalizeGroups()); the two are changed together.

/**
 * Whether style.style_tab_layout exists (2026.4.8, 8.19). Without it the
 * editor shows the plain tab strip and the endpoint refuses.
 */
function pg_style_tab_layout_ready($recheck = false)
{
    static $cached = null;
    if ($cached !== null && !$recheck) return $cached;
    $cached = false;
    if (!isset(db::$con) || !db::$con) return false;
    $result = @mysqli_query(db::$con, "SHOW COLUMNS FROM style WHERE Field = 'style_tab_layout'");
    $cached = ($result && @mysqli_num_rows($result) == 1);
    return $cached;
}

/**
 * The colours a tab group may wear, in the order a new group takes them.
 * The editor's palette (_PG_TAB_GROUP_COLORS, style_designer.css) uses the
 * same keys.
 */
function pg_designer_tab_layout_colors()
{
    return array('grey', 'blue', 'red', 'yellow', 'green', 'pink', 'purple', 'cyan', 'orange');
}

/**
 * Brings a tab layout into its valid shape for the given pages.
 *
 * Anything that is not part of the shape is dropped; ids that are not among
 * $page_ids, and repeated ids, are dropped; pages missing from the list are
 * added at the end in page_id order; a tab pointing at a group that does not
 * exist loses the group; a group left without tabs is dropped. The tabs of a
 * group are made consecutive: they are pulled together where the group's
 * first tab stands, in the order they were listed. Names are cut to 60
 * characters, an unknown colour becomes grey, at most 50 groups are kept and
 * a group id has to match ^[a-z0-9_-]{1,20}$.
 *
 * @param array|string|null $layout   decoded layout or its JSON
 * @param int[]             $page_ids the pages of the design
 * @return array {v: 1, groups: {id: {name, color}}, tabs: [{id[, g]}]}
 */
function pg_designer_tab_layout_normalize($layout, $page_ids)
{
    if (is_string($layout)) {
        $layout = ($layout === '') ? null : json_decode($layout, true);
    }
    if (!is_array($layout)) $layout = array();

    $known = array();
    foreach ((array)$page_ids as $pid) {
        $pid = (int)$pid;
        if ($pid > 0) $known[$pid] = true;
    }

    $colors = pg_designer_tab_layout_colors();
    $groups = array();
    if (isset($layout['groups']) && is_array($layout['groups'])) {
        foreach ($layout['groups'] as $gid => $g) {
            if (count($groups) >= 50) break;
            $gid = (string)$gid;
            if (!preg_match('/^[a-z0-9_-]{1,20}$/', $gid) || !is_array($g)) continue;
            $name = (isset($g['name']) && is_scalar($g['name'])) ? (string)$g['name'] : '';
            $name = trim((string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $name));
            $name = mb_substr($name, 0, 60);
            $color = (isset($g['color']) && is_string($g['color']) && in_array($g['color'], $colors, true)) ? $g['color'] : 'grey';
            $groups[$gid] = array('name' => $name, 'color' => $color);
        }
    }

    // Listed tabs, then the pages the list does not name.
    $listed = array();
    $seen   = array();
    if (isset($layout['tabs']) && is_array($layout['tabs'])) {
        foreach ($layout['tabs'] as $t) {
            if (!is_array($t) || !isset($t['id']) || !is_numeric($t['id'])) continue;
            $id = (int)$t['id'];
            if (!isset($known[$id]) || isset($seen[$id])) continue;
            $seen[$id] = true;
            $g = (isset($t['g']) && is_scalar($t['g'])) ? (string)$t['g'] : '';
            $listed[] = array('id' => $id, 'g' => isset($groups[$g]) ? $g : '');
        }
    }
    $missing = array_diff(array_keys($known), array_keys($seen));
    sort($missing, SORT_NUMERIC);
    foreach ($missing as $id) $listed[] = array('id' => (int)$id, 'g' => '');

    // A group's tabs stand together where its first tab stands.
    $members = array();
    foreach ($listed as $t) {
        if ($t['g'] !== '') $members[$t['g']][] = $t['id'];
    }
    $tabs = array();
    $placed = array();
    foreach ($listed as $t) {
        if ($t['g'] === '') {
            $tabs[] = array('id' => $t['id']);
            continue;
        }
        if (isset($placed[$t['g']])) continue;
        $placed[$t['g']] = true;
        foreach ($members[$t['g']] as $id) $tabs[] = array('id' => $id, 'g' => $t['g']);
    }

    // Groups nobody is in are gone.
    foreach (array_keys($groups) as $gid) {
        if (!isset($members[$gid])) unset($groups[$gid]);
    }

    $out = array('v' => 1, 'groups' => $groups, 'tabs' => $tabs);
    $proto = pg_designer_tab_layout_proto(isset($layout['proto']) ? $layout['proto'] : null, $known);
    if ($proto) $out['proto'] = $proto;
    $flows = pg_designer_tab_layout_flows(isset($layout['flows']) ? $layout['flows'] : null, $known);
    if ($flows) $out['flows'] = $flows;
    return $out;
}

/**
 * The Prototype view's flows: named paths through the design's pages, each
 * {id, name, pages: [{p, note}]}. An id is `f<n>` and appears once; a name
 * is one line of at most 60 characters; a page is a page of the design, once
 * a flow; a note is plain text of at most 280 characters. At most 20 flows
 * of 30 pages are kept; a flow may stand without pages. Twin:
 * PGProtoHotspots.flows() reads the same shape.
 *
 * @param mixed $flows decoded `flows` of a layout
 * @param array $known page_id => true, the pages of the design
 * @return array list of {id, name, pages}
 */
function pg_designer_tab_layout_flows($flows, $known)
{
    $out = array();
    if (!is_array($flows)) return $out;
    $ids = array();
    foreach ($flows as $f) {
        if (count($out) >= 20) break;
        if (!is_array($f) || !isset($f['id']) || !is_string($f['id'])) continue;
        // \z, not $: a trailing line end is no id (the twin's /$/ refuses it).
        if (!preg_match('/^f[1-9][0-9]{0,5}\z/', $f['id']) || isset($ids[$f['id']])) continue;
        $ids[$f['id']] = true;
        $name = (isset($f['name']) && is_scalar($f['name'])) ? (string)$f['name'] : '';
        $name = mb_substr(trim((string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $name)), 0, 60);
        $pages = array();
        $seen = array();
        foreach ((isset($f['pages']) && is_array($f['pages'])) ? $f['pages'] : array() as $row) {
            if (count($pages) >= 30) break;
            $p = (is_array($row) && isset($row['p'])) ? $row['p'] : null;
            // A whole number decoded as a float (14.0) is that page, as the
            // twin, which cannot tell 14.0 from 14, reads it.
            if (is_float($p) && is_finite($p) && $p === floor($p) && abs($p) < 1e10) $p = (int)$p;
            if (!is_int($p) && !(is_string($p) && preg_match('/^[1-9][0-9]{0,9}\z/', $p))) continue;
            $pid = (int)$p;
            if (!isset($known[$pid]) || isset($seen[$pid])) continue;
            $seen[$pid] = true;
            $note = (isset($row['note']) && is_scalar($row['note'])) ? (string)$row['note'] : '';
            $note = str_replace("\r\n", "\n", $note);
            $note = mb_substr(trim((string)preg_replace('/[\x00-\x09\x0B-\x1F\x7F]+/u', ' ', $note)), 0, 280);
            $pages[] = array('p' => $pid, 'note' => $note);
        }
        $out[] = array('id' => $f['id'], 'name' => $name, 'pages' => $pages);
    }
    return $out;
}

/**
 * The places of the Prototype view's frames (designer/prototype-view.md),
 * shared by everyone who opens the design. Keys are `p<page_id>` for a page
 * of the design and `s<shared component id>`; a place is {x, y}, whole
 * canvas units within ±1,000,000. Other keys and values are dropped, at most
 * 500 places are kept. Twin: PGProtoHotspots.places() reads the same shape.
 *
 * @param mixed $proto decoded `proto` of a layout
 * @param array $known page_id => true, the pages of the design
 * @return array key => {x, y}
 */
function pg_designer_tab_layout_proto($proto, $known)
{
    $out = array();
    if (!is_array($proto)) return $out;
    foreach ($proto as $key => $at) {
        if (count($out) >= 500) break;
        if (!preg_match('/^([ps])([1-9][0-9]{0,9})$/', (string)$key, $m) || !is_array($at)) continue;
        if ($m[1] === 'p' && !isset($known[(int)$m[2]])) continue;
        $pos = array();
        foreach (array('x', 'y') as $axis) {
            $v = isset($at[$axis]) ? $at[$axis] : null;
            if (!is_numeric($v) || !is_finite((float)$v)) continue 2;
            $pos[$axis] = (int)max(-1000000, min(1000000, round((float)$v)));
        }
        $out[(string)$key] = $pos;
    }
    return $out;
}

/**
 * A normalised layout as it is stored and handed to the editor: `groups`
 * stays a JSON object when it is empty or its ids look like numbers.
 */
function pg_designer_tab_layout_export($layout)
{
    $layout['groups'] = (object)$layout['groups'];
    if (isset($layout['proto'])) $layout['proto'] = (object)$layout['proto'];
    // `flows` is a list and stays one.
    return $layout;
}

/**
 * Stores the tab layout of a design (designer/tab_layout). The caller has
 * checked that the operator is a full designer.
 *
 * @return array {ok, error, layout}
 */
function pg_designer_tab_layout_save($style_id, $layout, $user)
{
    $style_id = (int)$style_id;
    $out = array('ok' => false, 'error' => '', 'layout' => null);

    if (!pg_style_tab_layout_ready()) {
        $out['error'] = lang('Page tab groups are not available on this site yet.');
        return $out;
    }
    if ($style_id <= 0 || !db_value("SELECT COUNT(*) FROM style WHERE style_id = '$style_id'")) {
        $out['error'] = lang('The style could not be found.');
        return $out;
    }

    // The pages the editor shows as tabs: the design's own, not the ones
    // waiting in the Recycle Bin.
    $ids = db_items(
        "SELECT page.page_id
         FROM page
         WHERE page.page_style = '$style_id'
           AND " . pg_page_visual_design_sql() . pg_designer_not_binned_sql() . "
         ORDER BY page.page_id ASC");
    $page_ids = array();
    foreach ((array)$ids as $row) $page_ids[] = (int)$row['page_id'];

    $norm = pg_designer_tab_layout_normalize($layout, $page_ids);
    $json = json_encode(pg_designer_tab_layout_export($norm), JSON_UNESCAPED_UNICODE);
    db("UPDATE style SET style_tab_layout = '" . e($json) . "' WHERE style_id = '$style_id'");

    $out['ok'] = true;
    $out['layout'] = pg_designer_tab_layout_export($norm);
    return $out;
}

/**
 * The messages a request left for the visual designer screen, as the list its
 * own toasts show (sdDesign.messages, sdToast() in style_designer.js).
 *
 * The editor is a full-height application screen: the panel's alert boxes
 * printed above it pushed the toolbar, canvas and side panels down by their
 * own height. Errors come first and stay until closed; warnings next; the
 * notices last, in the panel's success tone. Each message is markup already
 * escaped by whoever added it to the liveform, as the alert boxes print it.
 *
 * Pure: no query.
 *
 * @return array list of array('type' => 'error'|'warning'|'success', 'message' => string)
 */
function pg_designer_screen_messages($errors, $warnings, $notices)
{
    $out = array();
    foreach (array('error' => $errors, 'warning' => $warnings, 'success' => $notices) as $type => $list) {
        foreach ((array)$list as $message) {
            if (!is_string($message) || trim($message) === '') continue;
            $out[] = array('type' => $type, 'message' => $message);
        }
    }
    return $out;
}

/**
 * The editor's blank tab (sdDesign.pages entry): a page not saved yet,
 * created by the first save. Opened in add mode, for a design with no page,
 * and for a classic style opened in the designer that no page names as its
 * own style; that one starts with the tree placing the style's frame
 * (pg_classic_style_page_tree()) and is marked converted, so it opens
 * unsaved and the frame shows on the canvas and in the tree.
 *
 * Pure: no query.
 *
 * @param int        $draft  1 when the new page starts as a draft
 * @param array|null $tree   decoded tree, null for an empty canvas
 * @return array
 */
function pg_designer_blank_page($draft, $tree = null)
{
    $tree = is_array($tree) ? $tree : null;
    return array(
        'key'                   => 'new1',
        'page_id'               => 0,
        'page_name'             => '',
        'page_folder'           => 0,
        'page_draft'            => $draft ? 1 : 0,
        'page_title'            => '',
        'page_meta_description' => '',
        'page_search'           => 1,
        'page_search_keywords'  => '',
        'page_sitemap'          => 1,
        'page_home'             => 0,
        'page_noindex'          => 0,
        'page_nofollow'         => 0,
        'pg_comments'           => 0,
        'pg_comments_label'     => '',
        'pg_comments_allow_new' => 1,
        'pg_comments_rating'    => 0,
        'pg_comments_auto_publish' => 0,
        'pg_comments_show_date'    => 0,
        'pg_comments_login'        => 0,
        'pg_comments_email_page'    => 0,
        'pg_comments_email_subject' => '',
        'pg_comments_notify_email'  => '',
        'pg_comments_attachments'      => 0,
        'pg_comments_select_name'      => 0,
        'pg_comments_message'          => '',
        'pg_comments_closed_message'   => '',
        'pg_comments_watchers_managed' => 0,
        'page_meta_tags'        => '',
        'page_custom_jsonld'    => '',
        'page_canonical_url'    => '',
        'page_noarchive'        => 0,
        'page_max_snippet'      => '',
        'page_publish_at'       => '',
        'page_unpublish_at'     => '',
        'tree'                  => $tree,
        'treeLoadWarning'       => false,
        'formSettings'          => array(),
        'access'                => 'edit',
        'converted'             => $tree !== null ? 1 : 0,
    );
}
