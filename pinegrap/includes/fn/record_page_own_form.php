<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The fields an edit form written by hand on a form item view page offers.
 *
 * Such a form posts to edit_submitted_form.php and stands wherever a site
 * owner can write markup: the page's design or style (desktop or mobile), a
 * page, common, designer, dynamic, ad or login region, a shared component,
 * a designed pop-up, a script. The page's texts are put together the way
 * get_page_content.php does, without running any code of the site, and read
 * for the forms of this save (pg_submitted_form_page_offers()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The ids of the fields the forms of this save print or send in a page's
 * text. A form is of this save when it posts to edit_submitted_form.php (its
 * own action, or a button's formaction), holds the hidden
 * form_item_view_page_id, or has no address of its own and a script that
 * names edit_submitted_form.php also names the form. One that names another
 * form item view page is not. A script that names edit_submitted_form.php
 * offers the fields it sends by their written id. Pure.
 *
 * @param string $text     the page's text, its regions filled in
 * @param int    $page_id  the form item view page
 * @return array  field id => true
 */
function pg_own_form_fields($text, $page_id)
{
    $text = pg_own_form_without_comments((string) $text);

    if (stripos($text, 'edit_submitted_form.php') === false && stripos($text, 'form_item_view_page_id') === false) {
        return array();
    }

    $scripts = pg_own_form_scripts($text, $page_id);
    $offered = array();
    $form_ids = array();

    // An attribute's value may hold ">" and PHP code; a tag with a quote left
    // open ends at its first ">".
    $tag = '(?:(?:<\?.*?\?>|"(?:<\?.*?\?>|[^"])*+"|\'(?:<\?.*?\?>|[^\'])*+\'|[^>"\'])*+>|[^>]*+>)';

    if (preg_match_all('~<form(?=[\s>])' . $tag . '~is', $text, $forms, PREG_OFFSET_CAPTURE)) {
        $read_to = 0;

        foreach ($forms[0] as $form) {
            // A form inside a form is no form of its own to a browser.
            if ($form[1] < $read_to) {
                continue;
            }

            $start = $form[1] + strlen($form[0]);
            $end = stripos($text, '</form', $start);
            $body = ($end === false) ? substr($text, $start) : substr($text, $start, $end - $start);
            $read_to = ($end === false) ? strlen($text) : $end;

            if (!pg_own_form_saves_here($form[0], $body, $form[1], $scripts, $page_id)) {
                continue;
            }

            $offered += pg_own_form_controls($body, $tag);
            $id = pg_own_form_attribute($form[0], 'id');

            if ($id !== '') {
                $form_ids[$id] = true;
            }
        }
    }

    // A control outside a form belongs to the one its form attribute names.
    if ($form_ids && preg_match_all('~<(?:input|select|textarea|button)(?=[\s/])' . $tag . '~is', $text, $controls)) {
        foreach ($controls[0] as $control) {
            if (isset($form_ids[pg_own_form_attribute($control, 'form')])) {
                $offered += pg_own_form_controls($control, $tag);
            }
        }
    }

    foreach ($scripts as $script) {
        $offered += pg_own_form_sent_by_script($script['code']);
    }

    return $offered;
}

/**
 * A page's text without its HTML comments, those inside a script or PHP code
 * kept. Pure.
 *
 * @param string $text
 * @return string
 */
function pg_own_form_without_comments($text)
{
    $without = preg_replace('~(<script\b.*?</script\s*>|<\?.*?\?>)|<!--.*?-->~is', '$1', $text);

    return is_string($without) ? $without : $text;
}

/**
 * The scripts of a text that name edit_submitted_form.php, an event
 * attribute's included, without those that name another form item view page.
 * Pure.
 *
 * @param string $text
 * @param int    $page_id
 * @return array  rows of code, start, end (0 and 0 of an event attribute)
 */
function pg_own_form_scripts($text, $page_id)
{
    $scripts = array();

    if (preg_match_all('~<script\b[^>]*+>(.*?)</script\s*>~is', $text, $found, PREG_OFFSET_CAPTURE)) {
        foreach ($found[1] as $code) {
            $scripts[] = array('code' => $code[0], 'start' => $code[1], 'end' => $code[1] + strlen($code[0]));
        }
    }

    if (preg_match_all('~\son[a-z]+\s*=\s*("[^"]*+"|\'[^\']*+\')~i', $text, $found)) {
        foreach ($found[1] as $code) {
            $scripts[] = array('code' => html_entity_decode(substr($code, 1, -1), ENT_QUOTES, 'UTF-8'), 'start' => 0, 'end' => 0);
        }
    }

    return array_values(array_filter($scripts, function ($script) use ($page_id) {
        return (stripos($script['code'], 'edit_submitted_form.php') !== false)
            && !pg_own_form_names_other_page($script['code'], $page_id);
    }));
}

/**
 * Whether a piece of text gives form_item_view_page_id, and only as the
 * number of another page. Pure.
 *
 * @param string $text
 * @param int    $page_id
 * @return bool
 */
function pg_own_form_names_other_page($text, $page_id)
{
    preg_match_all('~form_item_view_page_id(?:[\\\\"\'\])\s]*[,:=]|[\\\\"\']*\s[^<>]*?\bvalue\s*=)[\\\\"\'\s]*(\d+)~i', $text, $after);
    preg_match_all('~<input\s[^<>]*?(?<![\w-])value\s*=\s*[\\\\"\']*(\d+)[\\\\"\'\s][^<>]*?(?<![\w-])name\s*=\s*[\\\\"\']*form_item_view_page_id~i', $text, $before);

    $named = array_map('intval', array_merge($after[1], $before[1]));

    return $named && !in_array((int) $page_id, $named, true);
}

/**
 * The value of a tag's attribute as it is written, '' for none. Pure.
 *
 * @param string $tag
 * @param string $name
 * @return string
 */
function pg_own_form_attribute($tag, $name)
{
    $pattern = '~(?<![\w-])' . $name . '\s*=\s*(?:\\\\?"((?:<\?.*?\?>|[^"])*+)"|\\\\?\'((?:<\?.*?\?>|[^\'])*+)\'|([^\s"\'>]+))~is';

    return preg_match($pattern, $tag, $match) ? trim(end($match), "\\ \t\r\n") : '';
}

/**
 * Whether a form's answers go to this save of this page. Pure.
 *
 * @param string $tag      the <form …> tag
 * @param string $body     the text up to its end
 * @param int    $at       where the tag stands
 * @param array  $scripts  pg_own_form_scripts()
 * @param int    $page_id
 * @return bool
 */
function pg_own_form_saves_here($tag, $body, $at, $scripts, $page_id)
{
    if (pg_own_form_names_other_page($body, $page_id)) {
        return false;
    }

    if (
        (stripos($tag, 'edit_submitted_form.php') !== false)
        || preg_match('~(?<![\w-])name\s*=\s*[\\\\"\']*form_item_view_page_id\b~i', $body)
        || preg_match('~(?<![\w-])formaction\s*=[^<]*?edit_submitted_form\.php~i', $body)
    ) {
        return true;
    }

    $action = pg_own_form_attribute($tag, 'action');

    foreach ($scripts as $script) {
        // Written by the script, whose code gives the address.
        if (($at >= $script['start']) && ($at < $script['end']) && (($action === '') || preg_match('~[+$]~', $action))) {
            return true;
        }

        if (!in_array(strtolower($action), array('', '#', 'javascript:void(0)', 'javascript:;'), true)) {
            continue;
        }

        foreach (array('id', 'name') as $attribute) {
            $name = pg_own_form_attribute($tag, $attribute);

            if (($name !== '') && preg_match('~(?:["\'`#]|\bforms\.)' . preg_quote($name, '~') . '(?![\w-])~', $script['code'])) {
                return true;
            }
        }
    }

    return false;
}

/**
 * The fields a form's controls print by their id: name="12", 12[], rows_12.
 * Pure.
 *
 * @param string $text
 * @param string $tag   the pattern of a tag's attributes and its end
 * @return array  field id => true
 */
function pg_own_form_controls($text, $tag)
{
    $fields = array();

    if (preg_match_all('~<(?:input|select|textarea|button)(?=[\s/])' . $tag . '~is', $text, $controls)) {
        foreach ($controls[0] as $control) {
            if (preg_match('/^(?:rows_)?(\d+)(?:\[[^\]]*\])?$/', pg_own_form_attribute($control, 'name'), $match)) {
                $fields[(int) $match[1]] = true;
            }
        }
    }

    return $fields;
}

/**
 * The fields a script sends by their written id: append('12', …), set(), a
 * key of an object, "12=" in a query string, or the name it gives a control.
 * Pure.
 *
 * @param string $code
 * @return array  field id => true
 */
function pg_own_form_sent_by_script($code)
{
    $id = '(?:rows_)?(\d+)(?:\[[^\]]*\]|%5B%5D)?';
    $fields = array();
    $patterns = array(
        '~\b(?:append|set)\(\s*["\'`]' . $id . '["\'`]\s*,~i',
        '~[{,]\s*(?:["\']' . $id . '["\']|(\d+))\s*:~i',
        '~\[\s*["\']' . $id . '["\']\s*\]\s*=(?!=)~i',
        '~["\'`&?]' . $id . '=~i',
        '~\.name\s*=\s*["\'`]' . $id . '["\'`]~i',
        '~\bsetAttribute\(\s*["\']name["\']\s*,\s*["\'`]' . $id . '["\'`]~i',
    );

    foreach ($patterns as $pattern) {
        if (preg_match_all($pattern, $code, $found, PREG_SET_ORDER)) {
            foreach ($found as $match) {
                $fields[(int) end($match)] = true;
            }
        }
    }

    return $fields;
}

/**
 * The ids of the fields the hand-written edit forms of a form item view page
 * offer, on whichever device, collection or experiment variant.
 *
 * @param int|string $page_id
 * @return array  field id => true
 */
function pg_own_form_page_fields($page_id)
{
    $offered = array();

    foreach (pg_own_form_page_texts($page_id) as $text) {
        $offered += pg_own_form_fields($text, (int) $page_id);
    }

    return $offered;
}

/**
 * The texts a form item view page is drawn from, one for each style
 * (desktop, mobile) and body (the page's own, a running experiment's
 * variants), in the order get_page_content.php fills them in. No code of the
 * site runs: PHP stays as it is written.
 *
 * @param int|string $page_id
 * @param bool       $signed_out  with what a login region shows a visitor
 *                                who is not signed in
 * @return array
 */
function pg_own_form_page_texts($page_id, $signed_out = false)
{
    $page_id = (int) $page_id;
    $page = db_item("SELECT * FROM page WHERE page_id = '" . $page_id . "'");

    if (!$page) {
        return array();
    }

    $bodies = array($page_id => (string) ($page['page_tree_code'] ?? ''));
    $experiment = function_exists('pg_experiment_for_page') ? pg_experiment_for_page($page_id) : null;

    foreach ((array) ($experiment['variants'] ?? array()) as $variant) {
        $code = pg_experiment_variant_code($variant['draft_page_id']);

        if ($code !== '') {
            $bodies[(int) $variant['draft_page_id']] = $code;
        }
    }

    $texts = array();
    $popups = pg_own_form_popup_text((string) $page['page_name']);
    $styles = array();

    foreach (array('desktop', 'mobile') as $device_type) {
        $activated = get_activated_style(array(
            'page_id' => $page_id,
            'folder_id' => $page['page_folder'],
            'page_style_id' => $page['page_style'],
            'page_mobile_style_id' => $page['mobile_style_id'],
            'device_type' => $device_type,
        ));
        $styles[(int) $activated['id']] = true;
    }

    foreach (array_keys($styles) as $style_id) {
        $style = db_item("SELECT * FROM style WHERE style_id = '" . $style_id . "'");
        $style = is_array($style) ? $style : array();

        foreach ($bodies as $body_id => $body) {
            $text = ($body !== '') ? $body : (string) ($style['style_code'] ?? '');

            if (($style['style_type'] ?? '') === 'system') {
                $scripts = trim((string) ($style['style_custom_js'] ?? ''));
                $scripts = ($scripts !== '') ? $scripts : trim((string) ($page['page_custom_js'] ?? ''));
                $text .= (string) ($style['style_head'] ?? '') . pg_own_form_design_scripts($scripts, $body_id);
            }

            $texts[] = pg_own_form_regions_in($text, $page, (($style['collection'] ?? '') === 'b') ? 'b' : 'a', $signed_out) . $popups;
        }
    }

    return array_values(array_unique($texts));
}

/**
 * A design's inline scripts as script tags. Pure.
 *
 * @param string $code     a script list, or plain code
 * @param int    $body_id  the page whose body is drawn
 * @return string
 */
function pg_own_form_design_scripts($code, $body_id)
{
    if ($code === '') {
        return '';
    }

    $list = pg_design_asset_list($code);

    if (!is_array($list)) {
        return (strpos($code, '<script') !== false) ? $code : '<script>' . $code . '</script>';
    }

    $scripts = '';

    foreach ($list as $entry) {
        if (
            is_array($entry)
            && (!isset($entry['enabled']) || ($entry['enabled'] !== false))
            && in_array($entry['type'] ?? 'js', array('js', 'json'), true)
            && !pg_design_asset_is_sentinel($entry)
            && pg_design_asset_on_page($entry, $body_id)
        ) {
            $scripts .= '<script>' . str_ireplace('</script', '<\\/script', (string) ($entry['content'] ?? '')) . '</script>';
        }
    }

    return $scripts;
}

/**
 * Shared components filled in, those nested in one and the widgets' own
 * layouts too, and custom PHP put back as code. A comment with a widget's id
 * stands before its layout (pg_checkout_page_widgets_drawn()).
 *
 * @param string $text
 * @return string
 */
function pg_own_form_components_in($text)
{
    for ($level = 0; $level < 4; $level++) {
        $text = _expand_shared_refs($text);

        if (!preg_match_all('/<!--pg-system-widget:(\d+)-->/', $text, $found)) {
            break;
        }

        $drawn = array();
        $ids = implode(',', array_unique(array_map('intval', $found[1])));

        foreach ((array) db_items("SELECT id, tree_json FROM shared_components WHERE (id IN (" . $ids . ")) AND (system_region_config != '')") as $row) {
            $tree = json_decode((string) $row['tree_json'], true);
            $drawn[(int) $row['id']] = '<!--pg-widget-drawn:' . (int) $row['id'] . '-->' . (is_array($tree) ? _render_tree_node($tree, 0) : '');
        }

        $text = preg_replace_callback('/<!--pg-system-widget:(\d+)-->/', function ($match) use ($drawn) {
            return $drawn[(int) $match[1]] ?? '';
        }, $text);
    }

    // A hosted site runs no custom PHP.
    return preg_replace_callback('/<!--pg-custom-php:([A-Za-z0-9+\/=]*)-->/', function ($match) {
        return pg_hosted() ? '' : '<?php ' . base64_decode($match[1]) . ' ?>';
    }, $text);
}

/**
 * The components of the designed pop-ups that open on a page.
 *
 * @param string $page_name
 * @return string
 */
function pg_own_form_popup_text($page_name)
{
    $rows = (array) db_items("SELECT * FROM auto_dialogs WHERE enabled = '1' ORDER BY id");
    $rows = pg_auto_dialogs_for_page($rows, pg_auto_dialog_components_found($rows));

    return pg_own_form_components_in(pg_auto_dialog_templates(
        pg_auto_dialogs_on_page($rows, $page_name, true),
        function ($component_id) {
            return '<!--pg-shared-ref:' . (int) $component_id . '-->';
        }
    ));
}

/**
 * A page's text with the regions it names filled in.
 *
 * @param string $text
 * @param array  $page        page row
 * @param string $collection  a or b, the style's
 * @param bool   $signed_out  see pg_own_form_page_texts()
 * @return string
 */
function pg_own_form_regions_in($text, $page, $collection, $signed_out = false)
{
    $page_id = (int) $page['page_id'];
    $text = pg_own_form_components_in($text);

    // Designer regions, one inside another too.
    $text = pg_own_form_common_regions_in($text, 'yes');
    $text = pg_own_form_common_regions_in($text, 'yes');

    if (defined('DYNAMIC_REGIONS') && DYNAMIC_REGIONS) {
        $text = pg_own_form_region_in($text, 'dregion', function ($name) {
            return '<?php ' . db_value("SELECT dregion_code FROM dregion WHERE dregion_name = '" . e($name) . "'") . ' ?>';
        });
    }

    if (defined('ADS') && (ADS === true)) {
        $text = pg_own_form_region_in($text, 'ad', function ($name) {
            return implode("\n", array_column((array) db_items(
                "SELECT ads.content
                FROM ads
                INNER JOIN ad_regions ON ads.ad_region_id = ad_regions.id
                WHERE ad_regions.name = '" . e($name) . "'
                ORDER BY ads.sort_order"), 'content'));
        });
    }

    // Who saves is signed in.
    $login = 'logged_in_header, logged_in_footer' . ($signed_out ? ', not_logged_in_header, not_logged_in_footer' : '');
    $text = pg_own_form_region_in($text, 'login', function ($name) use ($login) {
        return implode("\n", (array) db_item(
            "SELECT " . $login . " FROM login_regions WHERE name = '" . e($name) . "' LIMIT 1"));
    });

    $text = pg_own_form_region_in($text, 'system', function ($name) use ($page, $page_id, $collection) {
        if (($name === '') || ($name === (string) $page['page_name'])) {
            return (string) db_value(
                "SELECT layout FROM form_item_view_pages
                WHERE (page_id = '" . $page_id . "') AND (collection = '" . $collection . "')")
                . "\n" . ($page['system_region_header'] ?? '') . "\n" . ($page['system_region_footer'] ?? '');
        }

        return implode("\n", (array) db_item(
            "SELECT system_region_header, system_region_footer FROM page WHERE page_name = '" . e($name) . "' LIMIT 1"));
    });

    $text = pg_own_form_common_regions_in($text, 'no');
    $regions = array_column((array) db_items(
        "SELECT pregion_content FROM pregion
        WHERE (pregion_page = '" . $page_id . "') AND (collection = '" . $collection . "')
        ORDER BY pregion_order ASC"), 'pregion_content');

    return pg_own_form_region_in($text, 'pregion', function () use (&$regions) {
        return (string) array_shift($regions);
    });
}

/**
 * The <cregion> tags of a text filled in: the designer regions ('yes') or
 * the common ones ('no').
 *
 * @param string $text
 * @param string $designer_type
 * @return string
 */
function pg_own_form_common_regions_in($text, $designer_type)
{
    preg_match_all('/<cregion>(.*?)<\/cregion>/i', $text, $found);

    if (!$found[1]) {
        return $text;
    }

    $rows = array_filter(pg_common_regions(array_map('strip_tags', $found[1])), function ($row) use ($designer_type) {
        return ($row !== null) && ($row['cregion_designer_type'] === $designer_type);
    });
    $components = ($rows && ($designer_type === 'no'))
        ? pg_common_region_components(array_map('intval', array_column($rows, 'cregion_id')))
        : array();

    return preg_replace_callback('/<cregion>(.*?)<\/cregion>/i', function ($match) use ($rows, $components) {
        $row = $rows[strip_tags($match[1])] ?? null;

        if ($row === null) {
            return $match[0];
        }

        $component_id = (int) ($components[(int) $row['cregion_id']] ?? 0);

        return ($component_id > 0)
            ? pg_own_form_components_in('<!--pg-shared-ref:' . $component_id . '-->')
            : (string) $row['cregion_content'];
    }, $text);
}

/**
 * The region tags of one kind in a text replaced by what $read gives for
 * the name each holds. Pure but for $read.
 *
 * @param string   $text
 * @param string   $tag
 * @param callable $read  region name => text
 * @return string
 */
function pg_own_form_region_in($text, $tag, $read)
{
    $filled = preg_replace_callback('/<' . $tag . '(?:\s[^>]*)?>(.*?)<\/' . $tag . '>/i', function ($match) use ($read) {
        return call_user_func($read, strip_tags($match[1]));
    }, $text);

    return is_string($filled) ? $filled : $text;
}
