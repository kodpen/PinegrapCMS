<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A page's custom layout: the PHP view template render_layout() includes
 * for a page whose layout type is 'custom'. While the page is unmodified the
 * layout is generated from the page type's template
 * (generate_layout_content()); once someone saves a text that differs from
 * the generated one it is written to data/layouts/<page id>.php and
 * page.layout_modified is set. A hosted site neither writes nor uses the
 * file. Read and saved through layout_code by the visual designer's layout
 * code tab and the layout editor screen (edit_page_layout.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The file name of a page's layout under LAYOUT_DIRECTORY_PATH, built from
// the page id alone so a request can never name another path; '' for an id
// that is not a positive number.
function pg_layout_file_name($page_id)
{
    if (is_int($page_id)) {
        $id = $page_id;
    } else if (is_string($page_id) && preg_match('/^[0-9]+$/', $page_id)) {
        $id = (int) $page_id;
    } else {
        return '';
    }

    return ($id > 0) ? $id . '.php' : '';
}

// Whether a layout text is the generated one. White space is ignored: the
// code editor and the generator do not agree on line endings and
// indentation, and a layout saved unchanged must stay unmodified, so it
// keeps following the form's fields.
function pg_layout_same_as_generated($content, $generated)
{
    return preg_replace('/\s+/', '', (string) $content) === preg_replace('/\s+/', '', (string) $generated);
}

// A view template without its file header: the Pinegrap comment block, the
// note under it and the PG_INIT_LOADED gate that keep the file from being
// requested on its own. A generated layout is code an operator copies or
// edits, so it holds the template markup only. A text that does not start
// with that block is returned as it is.
function pg_layout_strip_template_header($content)
{
    return preg_replace(
        '~\A<\?php\s*/\*\*.*?\*/\s*(?://[^\n]*\n\s*)*if\s*\(\s*!\s*defined\(\s*\'PG_INIT_LOADED\'\s*\)\s*\)\s*\{[^{}]*\}\s*\?>[ \t]*(?:\r?\n)?~s',
        '',
        (string) $content,
        1
    );
}

// The path of the page's own layout file that draws it, or '' when the
// generated layout does: the file only while the page is modified, on a
// site that is not hosted, and when it is there. A page marked modified
// without its file (copied in by the Migration screen, a restored database,
// a file deleted on the server) draws the generated layout instead of an
// empty region; render_layout() and pg_layout_read() both ask here, so the
// editor shows what the site draws.
function pg_layout_own_file($dir, $page_id, $modified, $hosted)
{
    $file = pg_layout_file_name($page_id);

    if (($file === '') || !$modified || $hosted) {
        return '';
    }

    $path = $dir . '/' . $file;

    return is_file($path) ? $path : '';
}

// Which layout render_layout() draws for a page: 'system' (the page type's
// system template), 'file' (the page's own layout file) or 'custom' (the
// generated layout); '' for a page type without a layout, which never calls
// render_layout(). A design style's layout type, when it has one, overrides
// the page's own, as pg_render_layout_type() does at render time. $own_file
// is whether pg_layout_own_file() finds the page's file. Pure.
function pg_layout_drawn($page_type, $layout_type, $style_layout_type, $own_file)
{
    if (!check_if_page_type_supports_layout((string) $page_type)) {
        return '';
    }

    $type = ((string) $style_layout_type !== '') ? (string) $style_layout_type : (string) $layout_type;

    if ($type === 'system') {
        return 'system';
    }

    return $own_file ? 'file' : 'custom';
}

// Whether a pg_layout_drawn() answer is a custom layout: the pages whose
// system region opens the layout code tab. Pure.
function pg_layout_drawn_custom($drawn)
{
    return ($drawn === 'file') || ($drawn === 'custom');
}

// A style's layout type override ('' for none or a missing style).
function pg_layout_style_override($style_id)
{
    return ((int) $style_id > 0)
        ? (string) db_value("SELECT layout_type FROM style WHERE style_id = '" . (int) $style_id . "'")
        : '';
}

// Of the given pages, page id => array('type' => page type, 'drawn' =>
// pg_layout_drawn()). $style_layout_type is the override of the style that
// draws them all (the design being edited, the design a move writes them
// to); null reads each page's own style: page_style, else its folder's
// (get_style()).
function pg_layout_drawn_pages(array $page_ids, $style_layout_type = null)
{
    $ids = array();

    foreach ($page_ids as $id) {
        if ((int) $id > 0) {
            $ids[(int) $id] = true;
        }
    }

    if (!$ids) {
        return array();
    }

    $rows = db_items(
        "SELECT page_id, page_type, layout_type, layout_modified, page_style, page_folder
        FROM page
        WHERE page_id IN (" . implode(',', array_keys($ids)) . ")"
    );
    $rows = is_array($rows) ? $rows : array();
    $overrides = array();

    if ($style_layout_type === null) {
        $folders = array();
        $styles = array();

        foreach ($rows as $i => $row) {
            $style_id = (int) $row['page_style'];

            if ($style_id <= 0) {
                $folder_id = (int) $row['page_folder'];

                if (!isset($folders[$folder_id])) {
                    $folders[$folder_id] = (int) get_style($folder_id);
                }

                $style_id = $folders[$folder_id];
            }

            $rows[$i]['style_id'] = $style_id;

            if ($style_id > 0) {
                $styles[$style_id] = true;
            }
        }

        if ($styles) {
            foreach ((array) db_items("SELECT style_id, layout_type FROM style WHERE style_id IN (" . implode(',', array_keys($styles)) . ")") as $style) {
                $overrides[(int) $style['style_id']] = (string) $style['layout_type'];
            }
        }
    }

    $hosted = pg_hosted();
    $out = array();

    foreach ($rows as $row) {
        $page_id = (int) $row['page_id'];
        $override = ($style_layout_type === null)
            ? (isset($overrides[$row['style_id']]) ? $overrides[$row['style_id']] : '')
            : (string) $style_layout_type;
        $own_file = pg_layout_own_file(LAYOUT_DIRECTORY_PATH, $page_id, $row['layout_modified'], $hosted) !== '';

        $out[$page_id] = array(
            'type'  => (string) $row['page_type'],
            'drawn' => pg_layout_drawn($row['page_type'], $row['layout_type'], $override, $own_file),
        );
    }

    return $out;
}

// The SET part that marks a page unmodified when its type changes, '' when
// the type stays: a layout edited for one page type is that type's template
// with its variables, and included for another type it draws the wrong
// markup and PHP warnings. The page follows its new type's generated layout;
// the file stays until a save writes or removes it.
function pg_layout_type_change_sql($current_type, $new_type)
{
    $new_type = (string) $new_type;

    return (($new_type !== '') && ($new_type !== (string) $current_type)) ? "layout_modified = '0'," : '';
}

function pg_layout_generated($page_id)
{
    require_once(PG_FUNCTIONS_DIR . '/generate_layout_content.php');

    return generate_layout_content($page_id);
}

// The page's layout as the site draws it: the saved file while the page is
// modified and the file is there, else the generated text (always the
// generated text on a hosted site, which ignores the file)
// (pg_layout_own_file()). False when the page does not exist.
function pg_layout_read($page_id)
{
    $file = pg_layout_file_name($page_id);

    if ($file === '') {
        return false;
    }

    $layout = db_item(
        "SELECT
            page_id AS id,
            page_name AS name,
            page_type AS type,
            layout_type,
            layout_modified AS modified
        FROM page
        WHERE page_id = '" . (int) $page_id . "'"
    );

    if (!$layout) {
        return false;
    }

    $own = pg_layout_own_file(LAYOUT_DIRECTORY_PATH, (int) $layout['id'], (int) $layout['modified'], pg_hosted());

    if ($own !== '') {
        $layout['content'] = (string) @file_get_contents($own);
    } else {
        $layout['content'] = pg_layout_generated($layout['id']);
    }

    return $layout;
}

// Saves a page's layout: a text equal to the generated one (white space
// aside) removes the file and marks the page unmodified, any other text is
// written to the page's file and marks it modified. Returns
// array('ok' => bool, 'modified' => 0|1, 'message' => string).
function pg_layout_save($page_id, $content)
{
    if (pg_hosted()) {
        return array('ok' => false, 'modified' => 0, 'message' => lang('Custom layouts are not available on this site.'));
    }

    $file = pg_layout_file_name($page_id);
    $layout = ($file !== '')
        ? db_item("SELECT page_id AS id, page_name AS name FROM page WHERE page_id = '" . (int) $page_id . "'")
        : false;

    if (!$layout) {
        return array('ok' => false, 'modified' => 0, 'message' => lang('Layout could not be found.'));
    }

    $path = LAYOUT_DIRECTORY_PATH . '/' . $file;

    if (pg_layout_same_as_generated($content, pg_layout_generated($layout['id']))) {
        if (file_exists($path)) {
            unlink($path);
        }

        $modified = 0;
    } else {
        // A page marked modified includes this file when it is drawn, so a
        // write that failed (folder missing or not writable, disk full)
        // leaves the page and its stored layout as they were instead of
        // drawing nothing or a cut-off layout.
        if (!pg_file_write_whole($path, $content)) {
            return array('ok' => false, 'modified' => 0, 'message' => lang('The layout could not be saved.'));
        }

        $modified = 1;
    }

    // Marked so the layout is no longer generated when the form's fields
    // change.
    db(
        "UPDATE page
        SET
            layout_modified = '$modified',
            page_user = '" . USER_ID . "',
            page_timestamp = UNIX_TIMESTAMP()
        WHERE page_id = '" . (int) $layout['id'] . "'"
    );

    log_activity(lang(array('string' => 'layout for page ({var:1}) was modified', 'vars' => $layout['name'])));

    return array('ok' => true, 'modified' => $modified, 'message' => '');
}

// The original form's field ids against its copy's (duplicate_page()), as
// pg_cf_copy_page_fields() pairs them: by name, case aside, the copy's first
// field of a name, within the same form ('form_type': an express order page
// holds a shipping and a billing form). A field the copy lacks, or one
// keeping its id, is left out. Rows hold 'id', 'name' and optionally
// 'form_type'. Pure.
function pg_layout_field_id_map(array $old_rows, array $new_rows)
{
    $key_of = function ($row) {
        return (isset($row['form_type']) ? (string) $row['form_type'] : '') . "\0" . mb_strtolower((string) $row['name'], 'UTF-8');
    };
    $new_ids = array();

    foreach ($new_rows as $row) {
        $key = $key_of($row);

        if (!isset($new_ids[$key])) {
            $new_ids[$key] = (int) $row['id'];
        }
    }

    $map = array();

    foreach ($old_rows as $row) {
        $key = $key_of($row);
        $old_id = (int) $row['id'];

        if (($old_id > 0) && isset($new_ids[$key]) && ($new_ids[$key] > 0) && ($new_ids[$key] !== $old_id)) {
            $map[$old_id] = $new_ids[$key];
        }
    }

    return $map;
}

// A layout file with its form field ids moved by $map (old id => new id):
// the label array ($field / $shipping_field), a control named field_<id>
// (shipping_<recipient>_field_<id> on an express order page) and, on a
// custom form page, whose controls are named by the bare id, the name, id
// and for attributes holding it. Each kind is moved in one pass, so a new id
// that is another field's old id is not moved again. Pure.
function pg_layout_remap_field_ids($code, array $map, $page_type)
{
    $code = (string) $code;

    if (!$map) {
        return $code;
    }

    $move = function ($id) use ($map) {
        return isset($map[(int) $id]) ? (string) $map[(int) $id] : $id;
    };

    $code = preg_replace_callback(
        '/(\$(?:shipping_)?field\[\s*([\'"]?))([0-9]+)(?=\2\s*\])/',
        function ($m) use ($move) {
            return $m[1] . $move($m[3]);
        },
        $code
    );

    $code = preg_replace_callback(
        '/(?<![A-Za-z0-9])(field_)([0-9]+)(?![0-9])/',
        function ($m) use ($move) {
            return $m[1] . $move($m[2]);
        },
        $code
    );

    if ((string) $page_type === 'custom form') {
        $code = preg_replace_callback(
            '/(\b(?:name|id|for)\s*=\s*([\'"]))([0-9]+)(?=(?:\[\])?\2)/i',
            function ($m) use ($move) {
                return $m[1] . $move($m[3]);
            },
            $code
        );
    }

    return $code;
}

// Of the given pages, the ids of those that draw a custom layout
// (pg_layout_drawn_custom(), the design style's override included): the
// pages whose system region opens the layout code tab in the visual
// designer. $style_layout_type as pg_layout_drawn_pages() takes it.
function pg_layout_custom_page_ids(array $page_ids, $style_layout_type = null)
{
    $out = array();

    foreach (pg_layout_drawn_pages($page_ids, $style_layout_type) as $page_id => $page) {
        if (pg_layout_drawn_custom($page['drawn'])) {
            $out[] = (int) $page_id;
        }
    }

    return $out;
}

// Of those pages (pg_layout_custom_page_ids()), the custom form pages: their
// layout converts into a custom_form widget (pg_layout_form_convert()).
function pg_layout_form_page_ids(array $page_ids)
{
    $ids = array();

    foreach ($page_ids as $id) {
        if ((int) $id > 0) {
            $ids[(int) $id] = true;
        }
    }

    if (!$ids) {
        return array();
    }

    $out = array();

    foreach ((array) db_values(
        "SELECT page_id FROM page
        WHERE page_id IN (" . implode(',', array_keys($ids)) . ") AND page_type = 'custom form'"
    ) as $id) {
        $out[] = (int) $id;
    }

    return $out;
}

// The parameter the toolbar's style designer button (Ctrl+G) adds so the
// visual designer opens on the page's layout tab, where the classic page
// designer used to open: for a page that draws a custom layout, for the
// layout editor's role (designers and administrators). Not on a hosted
// site, which draws the generated layout and keeps the tab read only; the
// button opens the canvas there.
function pg_layout_tab_param($page_id, array $layout_page_ids, $role, $hosted)
{
    $page_id = (int) $page_id;

    if (($page_id <= 0) || ((int) $role > 1) || $hosted) {
        return '';
    }

    return in_array($page_id, array_map('intval', $layout_page_ids), true) ? '&layout=1' : '';
}

// Where the form screen's "Edit Layout" link goes for a page that draws a
// custom layout. A page whose own style is a visual design opens the style
// designer on that page and, as Ctrl+G does (pg_layout_tab_param()), on its
// layout tab; any other page opens the layout-only editor screen
// (edit_page_layout.php), read only there on a hosted site. The URL is
// returned unescaped.
function pg_layout_edit_url($page_id, $style_id, $designed, $role, $hosted)
{
    $page_id = (int) $page_id;
    $style_id = (int) $style_id;

    if ($designed && ($style_id > 0)) {
        return 'edit_system_style.php?id=' . $style_id . '&page=' . $page_id
            . pg_layout_tab_param($page_id, array($page_id), $role, $hosted);
    }

    return 'edit_page_layout.php?id=' . $page_id;
}

// The page whose layout tab the designer opens on load (?layout=1): the page
// it lands on, when that page draws a custom layout; 0 otherwise.
function pg_layout_open_page_id($flag, $page_id, array $layout_page_ids)
{
    $page_id = (int) $page_id;

    if (!is_scalar($flag) || ((string) $flag === '') || ((string) $flag === '0') || ($page_id <= 0)) {
        return 0;
    }

    return in_array($page_id, array_map('intval', $layout_page_ids), true) ? $page_id : 0;
}

// While on, get_page_content() wraps every region tag of the page in markers
// (pg_layout_region_mark_tags()), so the visual designer's canvas can cut
// each region out of a whole page render (pg_layout_regions_preview()). Off
// in every ordinary request.
function pg_layout_region_marking($set = null)
{
    static $on = false;

    if ($set !== null) {
        $on = (bool) $set;
    }

    return $on;
}

// The region tags the page render fills, as the markers name them: a common
// and a designer region share <cregion>, a tag cloud is <tcloud>. The
// editor's twin is _sdRegionMarkType() in style_designer.js.
function pg_layout_region_tags()
{
    return array('system', 'cregion', 'dregion', 'menu_sequence', 'menu', 'login', 'ad', 'cart', 'tcloud', 'mobile_switch', 'pdf');
}

// Wraps each region tag of $content in a start and an end marker. The start
// marker carries a number unique in the request, the tag, the region's name
// (URL-encoded, so a comment never holds "--" or ">") and its order among
// the tags of the same type and name; the end marker repeats the number, so
// a region inside another (a common region in a designer region) is cut on
// its own. Markers sit outside the tag, so every region pass of
// get_page_content.php replaces the tag as before and its output lands
// between them. The tag is matched as the passes match it: case-insensitive,
// on one line.
function pg_layout_region_mark_tags($content)
{
    static $seq = 0;
    $seen = array();
    $tags = implode('|', pg_layout_region_tags());

    $marked = preg_replace_callback(
        '/<(' . $tags . ')((?:\s[^>]*)?)>(.*?)<\/\1>/i',
        function ($m) use (&$seen, &$seq) {
            $type = strtolower($m[1]);
            $name = trim(html_entity_decode(strip_tags($m[3]), ENT_QUOTES, 'UTF-8'));
            $key = $type . ':' . $name;
            $order = isset($seen[$key]) ? $seen[$key] : 0;
            $seen[$key] = $order + 1;
            $id = ++$seq;

            return '<!--pg-region-start:' . $id . ':' . $type . ':' . rawurlencode($name) . ':' . $order . '-->'
                . $m[0] . '<!--pg-region-end:' . $id . '-->';
        },
        (string) $content
    );

    return is_string($marked) ? $marked : (string) $content;
}

// Every marked region of a page render, in the page's order: type (the tag),
// name, order and the output between its markers, trimmed, with the markers
// of the regions inside it taken out. A start marker with no end is passed
// over.
function pg_layout_regions_cut($html)
{
    $html = (string) $html;
    $regions = array();

    if (!preg_match_all('/<!--pg-region-start:(\d+):([a-z_]+):([^:>]*):(\d+)-->/', $html, $starts, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        return $regions;
    }

    foreach ($starts as $start) {
        $from = $start[0][1] + strlen($start[0][0]);
        $end = strpos($html, '<!--pg-region-end:' . $start[1][0] . '-->', $from);

        if ($end === false) {
            continue;
        }

        $inner = preg_replace('/<!--pg-region-(?:start:\d+:[a-z_]+:[^:>]*:\d+|end:\d+)-->/', '', substr($html, $from, $end - $from));

        $regions[] = array(
            'type'  => $start[2][0],
            'name'  => rawurldecode($start[3][0]),
            'order' => (int) $start[4][0],
            'html'  => trim((string) $inner),
        );
    }

    return $regions;
}

// Every region of a page as the server draws it for the signed-in user, for
// the visual designer's canvas to show read only under each region node's
// band (pg_layout_regions_cut()). The page's saved state is drawn (its
// stored tree, type settings and layout file; a hosted site's generated
// layout). A background render, as the editor's Preview: no status code, no
// redirect, no view counted, and an error comes back as no region instead of
// a screen.
function pg_layout_regions_preview($page_id)
{
    $page_id = (int) $page_id;

    if ($page_id <= 0) {
        return array();
    }

    $page_name = (string) db_value("SELECT page_name FROM page WHERE page_id = '" . $page_id . "' LIMIT 1");

    if ($page_name === '') {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');

    if (function_exists('pg_rendered_page')) {
        pg_rendered_page($page_id);
    }

    $saved_get = $_GET;
    $saved_seo = pg_seo_rendering();
    $saved_throw = pg_error_throws();
    $saved_status = http_response_code();
    $_GET = array('page' => $page_name);
    pg_seo_rendering(true);
    pg_error_throws(true);
    pg_layout_region_marking(true);

    $html = '';
    ob_start();

    try {
        $html = (string) get_page_content($page_id, '', '', 'preview', false, array(), false, 'desktop');
    } catch (Throwable $t) {
        $html = '';
    } finally {
        ob_end_clean();
        pg_layout_region_marking(false);
        pg_seo_rendering($saved_seo);
        pg_error_throws($saved_throw);
        $_GET = $saved_get;

        // A detail region drawn without its record answers 404 for a
        // visitor; that is not this request's status.
        if (is_int($saved_status) && !headers_sent()) {
            http_response_code($saved_status);
        }
    }

    return pg_layout_regions_cut($html);
}

// The system widget kind that can stand in for a classic page type's custom
// layout, page type => kind: the types render_layout() draws that have a
// widget. A custom form page is left out: its layout converts into a widget
// of design elements instead (pg_layout_form_convert()). A type with no
// widget (order receipt) gets no offer. Pure.
function pg_layout_widget_kinds()
{
    return array(
        'catalog'                      => 'catalog_listing',
        'catalog detail'               => 'catalog_item_view',
        'form list view'               => 'form_list_view',
        'form item view'               => 'form_item_view',
        'my account'                   => 'my_account',
        'my account profile'           => 'account_profile',
        'email preferences'            => 'email_preferences',
        'update address book'          => 'address_book',
        'change password'              => 'change_password',
        'set password'                 => 'set_password',
        'login'                        => 'login_form',
        'forgot password'              => 'forgot_password',
        'registration entrance'        => 'registration',
        'membership entrance'          => 'membership',
        'search results'               => 'search_results',
        'shopping cart'                => 'shopping_cart',
        'express order'                => 'express_order',
        'shipping address and arrival' => 'shipping_address_and_arrival',
        'shipping method'              => 'shipping_method',
        'billing information'          => 'billing_information',
        'order preview'                => 'order_preview',
        'order form'                   => 'order_form',
        'photo gallery'                => 'photo_gallery',
        'view order'                   => 'order_view',
    );
}

// The widget settings that carry a classic page's type settings over, for
// the types whose widget keeps them in its own config: $row is the page's
// row of the type table, $field_names the custom form's field names by id
// (a list ordered by a form field). The other widgets read their page's type row themselves
// (checkout steps, order form, folder and gallery) or need nothing. What a
// widget has no setting for (featured items, the advanced search, who may
// edit a record) is named by pg_layout_widget_held(): a page that has it is
// not converted by the move. Pure.
function pg_layout_widget_seed($page_type, array $row, array $field_names = array())
{
    $int = function ($key) use ($row) {
        return isset($row[$key]) ? (int) $row[$key] : 0;
    };
    $cfg = array();

    switch ((string) $page_type) {
        case 'catalog':
            $cfg['product_group_id'] = $int('product_group_id');
            $cfg['detail_page_id'] = $int('catalog_detail_page_id');
            if (isset($row['back_button_label']) && ((string) $row['back_button_label'] !== '')) {
                $cfg['back_button_label'] = (string) $row['back_button_label'];
            }
            $cfg['search_enabled'] = ($int('search') === 1);
            break;

        case 'shopping cart':
            // Words left empty on the page keep the widget's own.
            foreach (array('update_button_label', 'checkout_button_label', 'shopping_cart_label') as $key) {
                if (trim((string) ($row[$key] ?? '')) !== '') {
                    $cfg[$key] = (string) $row[$key];
                }
            }
            foreach (array('next_page_id_with_shipping', 'next_page_id_without_shipping', 'quick_add_product_group_id') as $key) {
                if ($int($key) > 0) {
                    $cfg[$key] = $int($key);
                }
            }
            if ($int('quick_add_product_group_id') > 0) {
                $cfg['quick_add_label'] = (string) ($row['quick_add_label'] ?? '');
            }
            // An empty label and message hide the offer code box, as on the
            // classic page.
            if ($row) {
                $cfg['special_offer_code_label'] = (string) ($row['special_offer_code_label'] ?? '');
                $cfg['special_offer_code_message'] = (string) ($row['special_offer_code_message'] ?? '');
            }
            break;

        case 'catalog detail':
            if ($int('next_page_id') > 0) {
                $cfg['next_page_id'] = $int('next_page_id');
            }
            // The buttons' words (^^__add_button_label^^, ^^__back_label^^).
            foreach (array('add_button_label', 'back_button_label') as $key) {
                if (isset($row[$key]) && ((string) $row[$key] !== '')) {
                    $cfg[$key] = (string) $row[$key];
                }
            }
            // A page that only shows its products.
            if (isset($row['allow_customer_to_add_product_to_order']) && ($int('allow_customer_to_add_product_to_order') !== 1)) {
                $cfg['show_only'] = true;
            }
            break;

        case 'update address book':
            // The address type radios, asked for by the page's switch.
            $cfg['address_type'] = ($int('address_type') === 1);
            break;

        case 'my account profile':
            // The devices signed in, two-step verification and passkeys the
            // classic page prints after its form.
            $cfg['security_section'] = true;
            break;

        case 'form list view':
            // The record layout written for the page, read as it reads it.
            $cfg['classic_row'] = true;
            $cfg['form_page_id'] = $int('custom_form_page_id');
            $cfg['detail_page_id'] = $int('form_item_view_page_id');
            $cfg['max_results'] = $int('maximum_number_of_results');
            if ($int('maximum_number_of_results_per_page') > 0) {
                $cfg['items_per_page'] = $int('maximum_number_of_results_per_page');
            }
            $cfg['search_enabled'] = ($int('search') === 1);
            if (isset($row['search_label']) && ((string) $row['search_label'] !== '')) {
                $cfg['search_label'] = (string) $row['search_label'];
            }
            foreach (array('viewer_filter', 'viewer_filter_submitter', 'viewer_filter_watcher', 'viewer_filter_editor') as $key) {
                $cfg[$key] = ($int($key) === 1);
            }
            foreach (array(1 => '', 2 => '_2') as $n => $suffix) {
                $field = pg_layout_widget_order_field($row, $n, $field_names);
                if ($field === '') {
                    continue;
                }
                $cfg['order_by' . $suffix . '_field'] = $field;
                $type = isset($row['order_by_' . $n . '_type']) ? (string) $row['order_by_' . $n . '_type'] : '';
                $cfg['order_by' . $suffix . '_direction'] = (strpos($type, 'descending') === 0) ? 'DESC' : 'ASC';
                // Stored as "descending_numercial".
                if (strpos($type, '_num') !== false) {
                    $cfg['order_by' . $suffix . '_numeric'] = true;
                }
            }
            // With no order of its own a classic list shows the oldest first.
            if (!array_filter(array(1, 2), function ($n) use ($row, $int) {
                return ((string) ($row['order_by_' . $n . '_standard_field'] ?? '') !== '') || ($int('order_by_' . $n . '_form_field_id') > 0);
            })) {
                $cfg['order_by_field'] = 'submitted_form_id';
                $cfg['order_by_direction'] = 'ASC';
            }
            $filters = pg_layout_widget_filters($row, $field_names);
            if ($filters) {
                $cfg['filters'] = $filters;
            }
            break;

        case 'form item view':
            $cfg['classic_row'] = true;
            $cfg['form_page_id'] = $int('custom_form_page_id');
            if ($int('submitter_security') === 1) {
                $cfg['access_control'] = 'submitter_only';
            }
            // Read beside classic_row alone (classic_record_shown.php).
            if ($int('submitted_form_editable_by_registered_user') === 1) {
                $cfg['edit_by_members'] = true;
            }
            if ($int('submitted_form_editable_by_submitter') === 1) {
                $cfg['edit_by_submitter'] = true;
            }
            break;

        case 'calendar view':
        case 'calendar event view':
            if (!empty($row['calendar_ids'])) {
                $cfg['calendar_ids'] = array_map('intval', array_values((array) $row['calendar_ids']));
            }
            if (in_array($row['default_view'] ?? '', array('monthly', 'weekly', 'upcoming'), true)) {
                $cfg['default_view'] = $row['default_view'];
            }
            foreach (array('number_of_upcoming_events' => 'number_of_upcoming_events', 'calendar_event_view_page_id' => 'event_page_id') as $key => $setting) {
                if ($int($key) > 0) {
                    $cfg[$setting] = $int($key);
                }
            }
            break;

        case 'search results':
            if (isset($row['search_catalog_items'])) {
                $cfg['search_scope'] = ($int('search_catalog_items') === 1) ? 'all' : 'pages';
            }
            foreach (($int('search_catalog_items') === 1) ? array('product_group_id', 'catalog_detail_page_id') : array('search_folder_id') as $key) {
                if ($int($key) > 0) {
                    $cfg[$key] = $int($key);
                }
            }
            break;

        case 'folder view':
            // The page's Include Pages and Include Files; with no row the
            // widget's own defaults (pages on, files off).
            if (isset($row['pages']) || isset($row['files'])) {
                $cfg['include_pages'] = ($int('pages') === 1);
                $cfg['include_files'] = ($int('files') === 1);
            }
            break;

    }

    return $cfg;
}

// The form list widget's name for sort $n (1 or 2) of a classic form list
// view row: the submitted date or a record statistic as it is, a form field
// by its name; '' when the widget has no such order (random, the reference
// code, the submitter...) and the widget's own order applies. Pure.
function pg_layout_widget_order_field(array $row, $n, array $field_names)
{
    $standard = isset($row['order_by_' . $n . '_standard_field']) ? (string) $row['order_by_' . $n . '_standard_field'] : '';

    if ($standard !== '') {
        $kept = array_merge(array('submitted_date_and_time'), pg_sw_form_order_counters());

        return in_array($standard, $kept, true) ? $standard : '';
    }

    $field_id = isset($row['order_by_' . $n . '_form_field_id']) ? (int) $row['order_by_' . $n . '_form_field_id'] : 0;

    return (($field_id > 0) && isset($field_names[$field_id])) ? (string) $field_names[$field_id] : '';
}

// The stored filters of a classic form list view ($row 'filters',
// form_list_view_filters) as the list widget keeps them
// (pg_sw_form_list_filter_sql()); a row with no field is blank. Null when one
// cannot be carried: its field is gone, a standard field and a form field
// share the name, so the widget may compare the other, or there are more
// than the fifty it applies. Pure.
function pg_layout_widget_filters(array $row, array $field_names)
{
    $standard = pg_sw_standard_fields();
    $own = array_map(function ($name) { return mb_strtolower((string) $name, 'UTF-8'); }, $field_names);
    $filters = array();

    foreach ((array) ($row['filters'] ?? array()) as $filter) {
        $name = (string) $filter['standard_field'];
        $field_id = (int) $filter['form_field_id'];

        if (($name === '') && ($field_id === 0)) {
            continue;
        }

        $field = ($name !== '') ? $name : (string) ($field_names[$field_id] ?? '');
        $is_standard = isset($standard[$field]) && ($standard[$field]['sql'] !== '');
        $same_name = count(array_keys($own, mb_strtolower($field, 'UTF-8'), true));

        if (($field === '') || (($name !== '') ? (!$is_standard || $same_name) : ($is_standard || ($same_name > 1)))) {
            return null;
        }

        $filters[] = array(
            'field'                   => $field,
            'operator'                => (string) $filter['operator'],
            'value'                   => (string) $filter['value'],
            'dynamic_value'           => (string) $filter['dynamic_value'],
            'dynamic_value_attribute' => (int) $filter['dynamic_value_attribute'],
        );
    }

    return (count($filters) > 50) ? null : $filters;
}

// What a classic page's type settings set in the widget's layout rather than
// in its config: an event page that shows no notes leaves their block out
// ('without' => the flags of the blocks that go), and the catalog's number
// of columns and its image size, as
// array('columns' => n, 'image_width' => px, 'image_height' => px), each
// only when set. A column count the grid cannot split twelve by (5, more
// than 6) is left out; pg_layout_widget_held() names it. Pure.
function pg_layout_widget_tree_seed($page_type, array $row)
{
    $seed = array();

    if (((string) $page_type === 'calendar event view') && isset($row['notes']) && ((int) $row['notes'] !== 1)) {
        $seed['without'] = array('has_notes');
    }

    // The classic calendar page has no layout to read: its widget prints it.
    if ((string) $page_type === 'calendar view') {
        pg_widget_load('calendar');
        $seed['layout'] = pg_sw_classic_calendar_tree();
    }

    if ((string) $page_type !== 'catalog') {
        return $seed;
    }

    $columns = isset($row['number_of_columns']) ? (int) $row['number_of_columns'] : 0;

    if (in_array($columns, array(1, 2, 3, 4, 6), true)) {
        $seed['columns'] = $columns;
    }

    foreach (array('image_width', 'image_height') as $key) {
        if (isset($row[$key]) && ((int) $row[$key] > 0)) {
            $seed[$key] = (int) $row[$key];
        }
    }

    return $seed;
}

// The settings of a classic page's type row the widget can hold neither in
// its config (pg_layout_widget_seed()) nor in its layout
// (pg_layout_widget_tree_seed()), as codes (pg_layout_held_label()), in
// this order: the catalog's featured and new items and a column count the
// grid cannot split twelve by; the form list's advanced search, a first or
// second sort the widget has no order for, a third sort, its header and its
// footer, a filter the widget cannot apply, the browse form and a list shown
// only after a search; who may edit a record on its page; a calendar page
// with no calendar (the widget then shows every one); a search of one folder
// and the catalog together; a product page that takes no order; code run
// after the page's form was sent; an express order's own forms, its quick
// add box and the fields only its layout file draws ($file: the page draws
// one). A page that holds one stays a System region in the move's run.
// Pure.
function pg_layout_widget_held($page_type, array $row, array $field_names = array(), $file = false)
{
    $int = function ($key) use ($row) {
        return isset($row[$key]) ? (int) $row[$key] : 0;
    };
    $held = array();

    switch ((string) $page_type) {
        case 'catalog':
            if ($int('number_of_featured_items') > 0) {
                $held[] = 'featured_items';
            }
            if ($int('number_of_new_items') > 0) {
                $held[] = 'new_items';
            }
            if (($int('number_of_columns') > 1) && !in_array($int('number_of_columns'), array(2, 3, 4, 6), true)) {
                $held[] = 'columns';
            }
            break;

        case 'form list view':
            if ($int('search_advanced') === 1) {
                $held[] = 'advanced_search';
            }
            foreach (array(1, 2) as $n) {
                $set = (isset($row['order_by_' . $n . '_standard_field']) && ((string) $row['order_by_' . $n . '_standard_field'] !== ''))
                    || ($int('order_by_' . $n . '_form_field_id') > 0);
                if ($set && (pg_layout_widget_order_field($row, $n, $field_names) === '')) {
                    $held[] = 'sort';
                    break;
                }
            }
            if ((isset($row['order_by_3_standard_field']) && ((string) $row['order_by_3_standard_field'] !== '')) || ($int('order_by_3_form_field_id') > 0)) {
                $held[] = 'sort_3';
            }
            foreach (array('header', 'footer') as $key) {
                if (isset($row[$key]) && (trim(strip_tags((string) $row[$key], '<img><iframe><video><script><form><input><hr>')) !== '')) {
                    $held[] = $key;
                }
            }
            if (pg_layout_widget_filters($row, $field_names) === null) {
                $held[] = 'filters';
            }
            if ($int('browse') === 1) {
                $held[] = 'browse';
            }
            if (isset($row['show_results_by_default']) && ($int('show_results_by_default') !== 1) && (($int('search') === 1) || ($int('browse') === 1))) {
                $held[] = 'results_on_search';
            }
            break;

        case 'calendar view':
        case 'calendar event view':
            if (isset($row['calendar_ids']) && !$row['calendar_ids']) {
                $held[] = 'calendars';
            }
            break;

        case 'search results':
            if (($int('search_folder_id') > 0) && ($int('search_catalog_items') === 1)) {
                $held[] = 'search_folder';
            }
            break;

        case 'catalog detail':
            if (isset($row['allow_customer_to_add_product_to_order']) && ($int('allow_customer_to_add_product_to_order') !== 1)) {
                $held[] = 'ordering_off';
            }
            break;

        case 'express order':
            if (!$file && (trim(($row['custom_field_1_label'] ?? '') . ($row['custom_field_2_label'] ?? '')) !== '')) {
                $held[] = 'custom_fields';
            }
            if (!$file && ($int('po_number') === 1)) {
                $held[] = 'po_number';
            }
            foreach (array('quick_add_product_group_id' => 'quick_add', 'form' => 'billing_form', 'shipping_form' => 'shipping_form') as $key => $code) {
                if ($int($key) > 0) {
                    $held[] = $code;
                }
            }
            break;
    }

    if (in_array((string) $page_type, array('form list view', 'form item view'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_record_layout.php');
        if (pg_classic_layout_refused($row['layout'] ?? '')) {
            $held[] = 'record_layout';
        }
    }

    // An order's code is run by the checkout's handler, which the widgets
    // post to as the classic pages do.
    if (in_array((string) $page_type, array('form item view', 'shopping cart'), true) && (trim((string) ($row['hook_code'] ?? '')) !== '')) {
        $held[] = 'hook_code';
    }

    return $held;
}

// The codes of pg_layout_widget_held() whose loss would let more people see
// or do something than the classic page does: with one of them the page is
// not converted by hand either. Pure.
function pg_layout_held_refused(array $held)
{
    return array_values(array_intersect($held, array('filters', 'calendars', 'ordering_off')));
}

// The words for a code of pg_layout_widget_held(), as the dry run of the
// move names it.
function pg_layout_held_label($code)
{
    switch ((string) $code) {
        case 'featured_items':
            return lang('Featured items');
        case 'new_items':
            return lang('New items');
        case 'columns':
            return lang('Number of columns');
        case 'advanced_search':
            return lang('Advanced search');
        case 'sort':
            return lang('A sort order the widget does not have');
        case 'sort_3':
            return lang('Third sort order');
        case 'header':
            return lang('Header');
        case 'footer':
            return lang('Footer');
        case 'filters':
            return lang('Filters');
        case 'browse':
            return lang('Browse');
        case 'results_on_search':
            return lang('Results shown only after a search');
        case 'hook_code':
            return lang('Hook Code');
        case 'record_layout':
            return lang('PHP in the record layout');
        case 'calendars':
            return lang('No calendar chosen');
        case 'search_folder':
            return lang('A search of one folder and the products together');
        case 'ordering_off':
            return lang('Ordering switched off');
        case 'custom_fields':
            return lang('Custom Fields');
        case 'po_number':
            return lang('PO Number');
        case 'quick_add':
            return lang('Quick Add');
        case 'billing_form':
            return lang('Enable Custom Billing Form');
        case 'shipping_form':
            return lang('Enable Custom Shipping Form');
    }

    return (string) $code;
}

// A widget's layout with the settings of pg_layout_widget_tree_seed() put in:
// the column of its first loop area spans 12 / columns from the small
// screen up (one column: the whole row everywhere), the image bound to
// the product picture gets the width and height, and the blocks shown under a
// flag of 'without' go. The editor's twin is
// _sdClassicTreeSeed(). A record page's own layout ('layout') takes the place
// of the whole tree. Pure.
function pg_layout_widget_tree_apply(array $tree, array $seed)
{
    if (isset($seed['layout']) && is_array($seed['layout'])) {
        return $seed['layout'];
    }

    $columns = isset($seed['columns']) ? (int) $seed['columns'] : 0;
    $width = isset($seed['image_width']) ? (int) $seed['image_width'] : 0;
    $height = isset($seed['image_height']) ? (int) $seed['image_height'] : 0;
    $without = (array) ($seed['without'] ?? array());
    $state = array('col' => ($columns <= 0), 'image' => (($width <= 0) && ($height <= 0)));

    $walk = function (array $node, $in_loop) use (&$walk, &$state, $columns, $width, $height, $without) {
        $type = isset($node['type']) ? (string) $node['type'] : '';

        if (!$state['col'] && $in_loop && ($type === 'col')) {
            $state['col'] = true;
            $props = isset($node['props']) && is_array($node['props']) ? $node['props'] : array();
            $props['xs'] = '12';
            $props['sm'] = ($columns >= 2) ? '6' : '';
            $props['md'] = ($columns >= 3) ? '4' : '';
            $props['lg'] = ($columns >= 4) ? (string) (12 / $columns) : '';
            $props['xl'] = '';
            $props['xxl'] = '';
            $node['props'] = $props;
        }

        if (!$state['image'] && ($type === 'content') && isset($node['props']['_bindings']['src'])
            && ((string) $node['props']['_bindings']['src'] === '__image_url')) {
            $state['image'] = true;
            if ($width > 0) {
                $node['props']['width'] = (string) $width;
            }
            if ($height > 0) {
                $node['props']['height'] = (string) $height;
            }
        }

        if (isset($node['children']) && is_array($node['children'])) {
            if ($without) {
                $node['children'] = array_values(array_filter($node['children'], function ($child) use ($without) {
                    return !in_array($child['props']['_bindings']['eo_visible_if'] ?? '', $without, true);
                }));
            }
            foreach ($node['children'] as $i => $child) {
                if (is_array($child)) {
                    $node['children'][$i] = $walk($child, $in_loop || ($type === 'loop_area'));
                }
            }
        }

        return $node;
    };

    return $walk($tree, false);
}

/**
 * The page settings a type's conditions read (pg_layout_piece_map()
 * 'state', includes/fn/layout_convert.php), from the page's row of its
 * type table: a condition on a setting that is off is never drawn and is
 * left out unreported. Pure.
 *
 * @param string $type
 * @param array  $row
 * @return array  setting => bool (or its words)
 */
function pg_layout_convert_state($type, $row)
{
    if ((string)$type === 'catalog' || (string)$type === 'catalog detail') {
        return array('comments' => !empty($row['comments']));
    }
    if ((string)$type === 'shopping cart') {
        // The description the rows show, and the site's ship-to headings
        // ('multi_recipient', put in the row by the caller).
        return array(
            'full_description' => (string)($row['product_description_type'] ?? '') !== 'short_description',
            'multi_recipient'  => !empty($row['multi_recipient']),
        );
    }
    if ((string)$type === 'view order') {
        // The page has no description setting: the short one is drawn.
        return array('full_description' => false, 'multi_recipient' => !empty($row['multi_recipient']));
    }
    if ((string)$type === 'express order') {
        // The cart's two, the extras the page asks for and the parts the
        // widget has not (a quick add box, the page's own billing form).
        $text = function ($key) use ($row) { return trim((string)($row[$key] ?? '')); };
        return array(
            'full_description'        => (string)($row['product_description_type'] ?? '') !== 'short_description',
            'multi_recipient'         => !empty($row['multi_recipient']),
            'quick_add'               => (int)($row['quick_add_product_group_id'] ?? 0) > 0,
            'billing_form'            => !empty($row['form']),
            'po_number'               => !empty($row['po_number']),
            'custom_field_1'          => $text('custom_field_1_label') !== '',
            'custom_field_1_label'    => $text('custom_field_1_label'),
            'custom_field_1_required' => !empty($row['custom_field_1_required']),
            'custom_field_2'          => $text('custom_field_2_label') !== '',
            'custom_field_2_label'    => $text('custom_field_2_label'),
            'custom_field_2_required' => !empty($row['custom_field_2_required']),
        );
    }
    if (in_array((string)$type, array('billing information', 'shipping address and arrival', 'shipping method', 'order preview'), true)) {
        // The button's words, the billing step's required marks and which
        // description the items of the shipping method and the order preview
        // page show.
        return array(
            'full_description'        => (string)($row['product_description_type'] ?? '') === 'full_description',
            'submit_button_label'     => trim((string)($row['submit_button_label'] ?? '')),
            'custom_field_1_required' => !empty($row['custom_field_1_required']),
            'custom_field_2_required' => !empty($row['custom_field_2_required']),
        );
    }
    if ((string)$type === 'update address book') {
        // The page "What is this?" opens: the link goes without one.
        return array('address_type_page_id' => (int)($row['address_type_page_id'] ?? 0));
    }
    if ((string)$type !== 'form list view') return array();
    $on = function ($key) use ($row) {
        return !empty($row[$key]) && (int)$row[$key] === 1;
    };
    return array('browse' => $on('browse'), 'search' => $on('search'), 'show_results' => $on('show_results_by_default'));
}

// Of the pages that draw a custom layout (pg_layout_custom_page_ids()), those
// whose type has a widget, page id => ['kind' => widget kind, 'cfg' =>
// settings carried from the page's type settings, 'tree' => the settings
// its layout takes (pg_layout_widget_tree_seed()), 'held' => the words for
// the settings it cannot hold (pg_layout_widget_held()), 'refused' => those
// of them that refuse the conversion (pg_layout_held_refused())]: the visual designer offers
// to put that widget beside the page's system region, never on its own.
function pg_layout_widget_offers(array $layout_page_ids)
{
    return _pg_widget_offers($layout_page_ids, pg_layout_widget_kinds());
}

// Every classic page type a system widget stands in for, page type => kind:
// the layout types (pg_layout_widget_kinds()) and the account, checkout and
// calendar types the widget pages use (pg_sw_page_type_widgets()). A custom
// form page is left out (its layout converts into a widget of design
// elements), as are the types with no widget (e-mail a friend, form view
// directory, the affiliate pages but the sign up form, order receipt). Pure.
function pg_classic_widget_kinds()
{
    $kinds = pg_layout_widget_kinds();

    foreach (pg_sw_page_type_widgets() as $type => $kind) {
        if (!isset($kinds[$type])) {
            $kinds[$type] = $kind;
        }
    }

    return $kinds;
}

// Of the given pages, those whose type has a widget, in the shape of
// pg_layout_widget_offers(), custom layout or not: the visual designer's
// "Convert to design elements" on the page's own system region puts that
// widget in the region's place.
//
// A page that draws its own layout file (pg_layout_drawn() 'file', the
// design style's layout type override included) of a type the converter
// maps (pg_layout_convert_types()) also gets 'file' true and 'dropped': the
// pieces the file would lose (pg_layout_dropped_rows()), so the Region panel
// lists them and "Convert to design elements" builds the widget from the
// file (layout_code convert_type). A page whose file is not drawn (layout
// type System) gets neither and converts from the widget's starter, as the
// site draws it. A hosted site draws no layout file. $style_layout_type as
// pg_layout_drawn_pages() takes it.
function pg_classic_widget_offers(array $page_ids, $style_layout_type = null)
{
    $facts = _pg_widget_type_facts($page_ids, pg_classic_widget_kinds(), $style_layout_type);
    $out = _pg_widget_offers_of($facts);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');

    foreach ($facts as $page_id => $f) {
        $code = pg_layout_type_code($page_id, $f);
        if ($code === null) {
            continue;
        }

        $r = pg_layout_convert($f['type'], $code, array('state' => $f['state']) + (array) ($f['record'] ?? array()));
        if (!$r['ok']) {
            continue;
        }

        $out[$page_id]['file'] = true;
        $out[$page_id]['dropped'] = pg_layout_dropped_rows($r['dropped']);
    }

    return $out;
}

// The layout text a page's widget is built from: its own file while it draws
// the page (never on a hosted site), else the stock layout of a shop page
// (pg_layout_type_stock_code()); null for a page built from the starter.
function pg_layout_type_code($page_id, $facts)
{
    if (!empty($facts['modified'])) {
        return pg_hosted() ? null : pg_layout_type_file_code($page_id, $facts['type']);
    }

    return pg_layout_type_stock_code($facts['type']);
}

// The stock layout of the shop list, the product page, the order form, the
// shipping method and the order preview page, whose widgets are built from it
// as from a page's own file: the starter layout holds blocks the classic page
// has not. Null for another type.
function pg_layout_type_stock_code($type)
{
    if (!in_array((string) $type, array('catalog', 'catalog detail', 'order form', 'shipping method', 'order preview'), true)) {
        return null;
    }

    return pg_layout_strip_template_header((string) @file_get_contents(PG_FUNCTIONS_DIR . '/includes/templates/' . str_replace(' ', '_', (string) $type) . '.php'));
}

// A page's own layout file as it is on disk, null for a type the converter
// has no piece map for (pg_layout_convert_types()) or a file that cannot be
// read.
function pg_layout_type_file_code($page_id, $type)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');

    if (!in_array((string) $type, pg_layout_convert_types(), true)) {
        return null;
    }

    $file = pg_layout_file_name((int) $page_id);

    if ($file === '' || !is_file(LAYOUT_DIRECTORY_PATH . '/' . $file)) {
        return null;
    }

    $code = @file_get_contents(LAYOUT_DIRECTORY_PATH . '/' . $file);

    return is_string($code) ? $code : null;
}

// The classic page types with a System region that no widget stands in for:
// #2436 keeps them System regions, and a widget kind for one needs the
// owner's decision first. The designer shows a muted line instead of a
// converter on them. Pure.
function pg_classic_no_widget_types()
{
    return array(
        'email a friend', 'form view directory', 'affiliate sign up confirmation', 'affiliate welcome', 'order receipt',
        'custom form confirmation', 'registration confirmation', 'membership confirmation', 'error',
    );
}

// Of the given pages, the ids of those whose type is in
// pg_classic_no_widget_types().
function pg_classic_no_widget_page_ids(array $page_ids)
{
    $ids = array();

    foreach ($page_ids as $id) {
        if ((int) $id > 0) {
            $ids[(int) $id] = true;
        }
    }

    if (!$ids) {
        return array();
    }

    $types = array();

    foreach (pg_classic_no_widget_types() as $type) {
        $types[] = "'" . e($type) . "'";
    }

    $out = array();

    foreach ((array) db_items("SELECT page_id FROM page WHERE page_id IN (" . implode(',', array_keys($ids)) . ") AND page_type IN (" . implode(',', $types) . ")") as $page) {
        $out[] = (int) $page['page_id'];
    }

    return $out;
}

// The offers of pg_layout_widget_offers() for the given pages and kinds.
function _pg_widget_offers(array $page_ids, array $kinds)
{
    return _pg_widget_offers_of(_pg_widget_type_facts($page_ids, $kinds));
}

// The offers of the given _pg_widget_type_facts() entries.
function _pg_widget_offers_of(array $facts)
{
    $out = array();

    foreach ($facts as $page_id => $f) {
        $out[$page_id] = array(
            'kind' => $f['kind'],
            'cfg'  => (object) $f['cfg'],
            'tree' => (object) $f['tree'],
            'held' => array_map('pg_layout_held_label', $f['held']),
            'refused' => array_map('pg_layout_held_label', pg_layout_held_refused($f['held'])),
        );
    }

    return $out;
}

// Of the given pages, those whose type a system widget stands in for
// (pg_classic_widget_kinds()), page id => facts of _pg_widget_type_facts():
// what the move's run reads to put the widget in the System region's place.
// $style_layout_type as pg_layout_drawn_pages() takes it.
function pg_classic_type_facts(array $page_ids, $style_layout_type = null)
{
    return _pg_widget_type_facts($page_ids, pg_classic_widget_kinds(), $style_layout_type);
}

// Of the given pages, those whose type is in $kinds, page id => array(
// 'type' => page type, 'kind' => widget kind, 'modified' => whether the
// page draws its own layout file (pg_layout_drawn() 'file': modified, its
// file there and its layout type, or its style's override, custom), 'cfg' =>
// pg_layout_widget_seed(), 'tree' => pg_layout_widget_tree_seed(), 'held'
// => pg_layout_widget_held() codes, 'state' => pg_layout_convert_state()),
// read from the page's type row. $style_layout_type as
// pg_layout_drawn_pages() takes it.
function _pg_widget_type_facts(array $page_ids, array $kinds, $style_layout_type = null)
{
    $ids = array();

    foreach ($page_ids as $id) {
        if ((int) $id > 0) {
            $ids[(int) $id] = true;
        }
    }

    if (!$ids) {
        return array();
    }

    $tables = array(
        'catalog'        => array('catalog_pages', ''),
        'catalog detail' => array('catalog_detail_pages', ''),
        'form list view' => array('form_list_view_pages', " AND collection = 'a'"),
        'form item view' => array('form_item_view_pages', " AND collection = 'a'"),
        'shopping cart'  => array('shopping_cart_pages', ''),
        'express order'  => array('express_order_pages', ''),
        'billing information'          => array('billing_information_pages', ''),
        'shipping address and arrival' => array('shipping_address_and_arrival_pages', ''),
        'shipping method'              => array('shipping_method_pages', ''),
        'order preview'                => array('order_preview_pages', ''),
        'update address book'          => array('update_address_book_pages', ''),
        'folder view'                  => array('folder_view_pages', ''),
        'calendar view'                => array('calendar_view_pages', ''),
        'calendar event view'          => array('calendar_event_view_pages', ''),
        'search results'               => array('search_results_pages', ''),
    );
    $out = array();

    foreach (pg_layout_drawn_pages(array_keys($ids), $style_layout_type) as $page_id => $page) {
        $page_id = (int) $page_id;
        $type = (string) $page['type'];

        if (!isset($kinds[$type])) {
            continue;
        }

        $row = array();
        $field_names = array();

        if (isset($tables[$type])) {
            $found = db_item("SELECT * FROM " . $tables[$type][0] . " WHERE page_id = '" . $page_id . "'" . $tables[$type][1] . " LIMIT 1");
            $row = is_array($found) ? $found : array();
        }

        if ($type === 'shopping cart' || $type === 'express order' || $type === 'view order') {
            // A heading per recipient: only a site that ships to several.
            $row['multi_recipient'] = (!defined('ECOMMERCE_SHIPPING') || ECOMMERCE_SHIPPING)
                && defined('ECOMMERCE_RECIPIENT_MODE') && ECOMMERCE_RECIPIENT_MODE === 'multi-recipient';
        }

        // A shop page with its comments on draws them under its layout.
        if ($type === 'catalog' || $type === 'catalog detail') {
            $row['comments'] = (int) db_value("SELECT comments FROM page WHERE page_id = '" . $page_id . "'");
        }

        $record = in_array($type, array('form list view', 'form item view'), true);

        if ($record && !empty($row['custom_form_page_id'])) {
            foreach ((array) db_items("SELECT id, name FROM form_fields WHERE page_id = '" . (int) $row['custom_form_page_id'] . "'") as $field) {
                $field_names[(int) $field['id']] = (string) $field['name'];
            }
        }

        // The type's choices kept in a table of their own.
        if ($type === 'form list view') {
            $row['filters'] = (array) db_items("SELECT standard_field, form_field_id, operator, value, dynamic_value, dynamic_value_attribute FROM form_list_view_filters WHERE page_id = '" . $page_id . "' ORDER BY form_field_id, id");
        } elseif (($type === 'calendar view') || ($type === 'calendar event view')) {
            $row['calendar_ids'] = (array) db_values("SELECT calendar_id FROM " . (($type === 'calendar view') ? 'calendar_views_calendars_xref' : 'calendar_event_views_calendars_xref') . " WHERE page_id = '" . $page_id . "' ORDER BY calendar_id");
        } elseif ($type === 'search results') {
            // The classic page reads its folder in the advanced search alone;
            // a folder that is gone or the top one is the whole site.
            if ((SEARCH_TYPE !== 'advanced') || ((int) db_value("SELECT folder_parent FROM folder WHERE folder_id = '" . (int) ($row['search_folder_id'] ?? 0) . "'") === 0)) {
                $row['search_folder_id'] = 0;
            }
        }

        $out[$page_id] = array(
            'type'     => $type,
            'kind'     => $kinds[$type],
            'modified' => ($page['drawn'] === 'file'),
            'cfg'      => pg_layout_widget_seed($type, $row, $field_names),
            'tree'     => pg_layout_widget_tree_seed($type, $row),
            'held'     => pg_layout_widget_held($type, $row, $field_names, $page['drawn'] === 'file'),
            'state'    => pg_layout_convert_state($type, $row),
        );

        // The record layout the site wrote for the page (and the list's own
        // header and footer): the widget's row in place of the starter's.
        if ($record) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_record_layout.php');
            $out[$page_id]['record'] = pg_classic_record_facts($type, $row, $field_names);

            if ($page['drawn'] !== 'file') {
                $out[$page_id]['tree']['layout'] = pg_classic_record_tree($type, $out[$page_id]['record'], $out[$page_id]['state']);
            }
        }
    }

    return $out;
}
