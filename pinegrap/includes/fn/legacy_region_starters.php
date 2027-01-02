<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The layouts of the widgets the bulk move makes from a classic Menu, Menu
 * Sequence, Login, Cart and Tag Cloud region in a design that keeps its
 * classic theme: the markup the region itself drew, as nodes. The theme's
 * stylesheet and scripts know that markup and not the Bootstrap 5 of the
 * editor's own starters (widgets_region_starters.php), which a design on
 * Bootstrap 5 still gets. Loaded by the run (legacy_to_designer_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_region_import.php');

/**
 * Whether what a run makes for a style stands in a design drawn with its
 * classic theme: every moved style does (framework 'legacy'), a design on
 * Bootstrap does not.
 *
 * Pure: no query.
 *
 * @param array $row  style row: style_layout, style_framework
 * @return bool
 */
function pg_lrs_keeps_classic_theme($row)
{
    return (string)($row['style_layout'] ?? '') !== 'visual_designer'
        || !pg_design_framework_has((string)($row['style_framework'] ?? ''), 'bootstrap');
}

/**
 * The classic layout of a region target, with what its region row says.
 *
 * @param array $target  a pg_ltd_part_targets() widget entry
 * @return array|null  null for a kind that has none here
 */
function pg_lrs_tree($target)
{
    $kind = (string)$target['kind'];
    $name = (string)$target['name'];
    $row = null;
    if ($kind === 'menu_region') {
        $row = db_item("SELECT class FROM menus WHERE name = '" . e($name) . "' LIMIT 1");
    } elseif ($kind === 'login_region') {
        $row = db_item("SELECT not_logged_in_header, login_form, not_logged_in_footer, logged_in_header, logged_in_footer
                        FROM login_regions WHERE name = '" . e($name) . "' LIMIT 1");
    }
    return pg_lrs_kind_tree($kind, is_array($row) ? $row : array());
}

/**
 * Pure: no query.
 *
 * @param string $kind
 * @param array  $row  the menu's class, or the login region's row
 * @return array|null
 */
function pg_lrs_kind_tree($kind, $row = array())
{
    $el = function ($tag, $class, $props = array(), $children = array()) {
        return pg_di_mk('semantic', array_merge(array('tag' => $tag, 'cssClass' => $class), $props), $children);
    };
    $loop = pg_di_mk('loop_area', array(), array());

    switch ((string)$kind) {
        case 'menu_region':
            $class = trim('software_menu ' . (string)($row['class'] ?? ''));
            $tree = pg_di_root(array(
                // The menu's name is a token, so the list follows the menu
                // chosen in the widget's settings.
                $el('ul', $class, array('id' => 'software_menu_^^__menu_name^^', 'customName' => lang('Menu'), '_tight' => 'all',
                    '_bindings' => array('eo_visible_if' => 'has_menu_items')), array(
                    pg_di_mk('loop_area', array(), array(pg_lrs_menu_item(PG_LRS_MENU_LEVELS))),
                )),
                // The menu region's tag carries it: a theme floats the items.
                $el('div', '', array('inlineStyle' => 'clear: both', 'customName' => lang('Spacer'))),
            ));
            break;

        case 'menu_sequence_region':
            $tree = pg_di_root(array(
                $el('div', 'software_menu_sequence', array('customName' => lang('Menu Sequence'), '_bindings' => array('eo_visible_if' => 'in_sequence')), array(
                    $el('a', 'previous', array('text' => '<', 'href' => '#', 'customName' => lang('Previous'),
                        '_bindings' => array('href' => '__previous_url', 'eo_visible_if' => 'has_previous'))),
                    $el('span', '', array('text' => "\u{00A0}\u{00A0}\u{00A0}", 'customName' => lang('Spacer'), '_bindings' => array('eo_visible_if' => 'has_previous'))),
                    $el('a', 'next', array('text' => '>', 'href' => '#', 'customName' => lang('Next'), '_bindings' => array('href' => '__next_url'))),
                )),
                $loop,
            ));
            break;

        case 'cart_link':
            $label = function ($text, $op) use ($el) {
                return $el('span', 'items', array('text' => $text . "\u{00A0}", 'customName' => lang('Label'),
                    '_bindings' => array('show_if' => '__cart_count'), '_bindParams' => array('show_if' => array('op' => $op, 'value' => '1'))));
            };
            // What a visitor reads is in the site's language, whatever the
            // panel of the person moving the style speaks.
            list($one, $many) = pg_site_lang(function () {
                return array(lang(array('string' => 'Item{suffix:1}', 'suffix' => '')), lang(array('string' => 'Item{suffix:1}', 'suffix' => 's')));
            });
            $tree = pg_di_root(array(
                $el('div', 'software_cart_region empty', array('customName' => lang('Empty cart'), '_bindings' => array('eo_visible_if' => 'cart_is_empty'))),
                $el('div', 'software_cart_region full', array('customName' => lang('Shopping Cart'), '_bindings' => array('eo_visible_if' => 'cart_has_items')), array(
                    $el('a', 'cart-url', array('href' => '#', 'customName' => lang('Link'), '_bindings' => array('href' => '__cart_url')), array(
                        // A theme's script puts its icon in front of it.
                        $el('span', '', array('text' => ' ', 'customName' => lang('Spacer'))),
                        $el('span', 'cart-number-of-items', array('text' => '3', 'customName' => lang('Count'), '_bindings' => array('text' => '__cart_count'))),
                        $label($one, 'eq'),
                        $label($many, 'neq'),
                        $el('span', 'cart-subtotal-prices', array('text' => '0', 'customName' => lang('Subtotal'), '_bindings' => array('text' => '__cart_subtotal'))),
                        $el('span', 'arrows', array('text' => "\u{00BB}", 'inlineStyle' => 'font-size: 120%', 'customName' => lang('Icon'))),
                    )),
                )),
                $loop,
            ));
            break;

        case 'login_region':
            // A region that is gone drew nothing in either state.
            $tree = pg_di_root($row ? array(
                $el('div', 'software_login_region', array('customName' => lang('Signed Out'), '_bindings' => array('eo_visible_if' => 'is_signed_out')),
                    pg_lrs_login_nodes($row['not_logged_in_header'] ?? '', $row['not_logged_in_footer'] ?? '',
                        !empty($row['login_form']) ? pg_di_mk('semantic', array('tag' => 'div', 'cssClass' => '', 'customName' => lang('Login')),
                            pg_di_designer_region_tree(pg_site_lang('pg_lrs_login_form_html'), null)['tree']['children']) : null)),
                $el('div', 'software_login_region', array('customName' => lang('Signed In'), '_bindings' => array('eo_visible_if' => 'is_signed_in')),
                    pg_lrs_login_nodes($row['logged_in_header'] ?? '', $row['logged_in_footer'] ?? '',
                        $el('span', '', array('customName' => lang('Username')), array(
                            $el('span', '', array('text' => lang('Username'), 'customName' => lang('Username'), '_bindings' => array('text' => '__user_username'))),
                            $el('span', 'software_badge', array('text' => lang('Badge'), 'customName' => lang('Badge'),
                                '_bindings' => array('text' => '__user_badge', 'cssClass' => '__user_badge_class', 'eo_visible_if' => 'has_badge'))),
                        )))),
                $loop,
            ) : array($loop));
            break;

        case 'tag_cloud_region':
            $tree = pg_di_root(array(
                $el('div', 'software_tag_cloud', array('customName' => lang('Tag Cloud'), '_bindings' => array('eo_visible_if' => 'has_tags')), array(
                    pg_di_mk('loop_area', array(), array(
                        $el('a', '', array('text' => lang('Keyword'), 'href' => '#', 'customName' => lang('Keyword'),
                            'inlineStyle' => 'font-size: ^^__tag_size^^% !important', '_bindings' => array('href' => '__tag_url', 'text' => '__tag_name'))),
                        // Not a <span>: a theme that styles every one would move the line.
                        $el('bdi', '', array('text' => " \u{00A0} ", 'customName' => lang('Spacer'))),
                    )),
                )),
            ));
            break;

        default:
            return null;
    }
    $seq = 0;
    pg_di_assign_ids($tree, $seq);
    return $tree;
}

// The levels a menu's list is drawn to: the top one and as many lists in
// lists as a widget draws (pg_sw_lists_expand()).
if (!defined('PG_LRS_MENU_LEVELS')) define('PG_LRS_MENU_LEVELS', 5);

// One item of the classic menu's list with the list of its sub-items inside,
// $levels deep. _tight: the classic menu writes nothing between its items,
// and a space there moves the columns of a theme that sets them inline-block.
function pg_lrs_menu_item($levels)
{
    $link = pg_di_mk('semantic', array('tag' => 'a', 'cssClass' => '', 'text' => lang('Menu item'), 'href' => '#', 'customName' => lang('Link'),
        '_bindings' => array('href' => '__menu_item_url', 'text' => '__menu_item_name', 'cssClass' => '__menu_item_class')));
    $children = array($link);
    if ($levels > 1) {
        $children[] = pg_di_mk('semantic', array('tag' => 'ul', 'cssClass' => '', 'customName' => lang('Sub-items of a menu item'), '_tight' => 'all',
            '_bindings' => array('show_if' => '__menu_item_has_children'), '_bindParams' => array('show_if' => array('op' => 'not_empty'))), array(
            pg_di_mk('loop_area', array('source' => 'menu.children'), array(pg_lrs_menu_item($levels - 1))),
        ));
    }
    return pg_di_mk('semantic', array('tag' => 'li', 'cssClass' => '', 'customName' => lang('Menu Item'), '_tight' => 'all',
        '_bindings' => array('cssClass' => '__menu_item_class')), $children);
}

/**
 * A login region's header and footer with what stands between them. The two
 * are one piece of markup cut in half (a link opened in the header and
 * closed in the footer), so they are read together; when that cannot be read
 * as elements, each half stays the HTML it was.
 *
 * @param string     $header
 * @param string     $footer
 * @param array|null $body  the node between them
 * @return array  nodes
 */
function pg_lrs_login_nodes($header, $footer, $body)
{
    $opts = array();
    $html = $header . ' ' . $footer;
    if ($body !== null) {
        $opts['lifted'] = array('region:0' => $body);
        $html = $header . ' <pg-region data-i="0"></pg-region> ' . $footer;
    }
    $nodes = pg_di_designer_region_tree($html, null, $opts)['tree']['children'];
    if ($body === null || strpos((string)json_encode($nodes, JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR), 'pg-region data-i') === false) return $nodes;
    $raw = function ($part) {
        return pg_di_mk('content', array('contentType' => 'custom_html', 'html' => (string)$part, 'cssClass' => ''));
    };
    return array($raw($header), $body, $raw($footer));
}

// The fields of the classic login region's form. The widget puts the <form>
// around a signed-out part that holds an email and a password field.
function pg_lrs_login_form_html()
{
    return '<div class="username_label"><label for="email">' . h(lang('Email or username')) . ':</label></div>'
        . '<div><input type="text" id="email" name="email" class="software_input_text form-control" required autocomplete="username" spellcheck="false"></div>'
        . '<div class="password_label"><label for="password">' . h(lang('Password')) . ':</label></div>'
        . '<div><input type="password" id="password" name="password" class="software_input_password form-control" required autocomplete="current-password" spellcheck="false"></div>'
        . '<div><input type="checkbox" id="remember_me" name="remember_me" value="1" class="software_input_checkbox form-check-input"><label for="remember_me">' . h(lang('Remember Me')) . '</label></div>'
        . '<div style="margin-top: .5em;"><button type="submit" name="submit_login" value="Login" class="software_input_submit_primary login_button">' . h(lang('Login')) . '</button></div>'
        . ((defined('FORGOT_PASSWORD_LINK') && FORGOT_PASSWORD_LINK)
            ? '<div><a class="forgot_button" rel="nofollow" href="{path}{software_directory}/forgot_password.php">' . h(lang('Forgot password?')) . '</a></div>' : '');
}
