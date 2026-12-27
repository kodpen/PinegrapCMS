<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The link back on the pages of a shipped design template: "Back to my
 * account" on the pages My Account opens and "Back to the staff page" on the
 * ones the staff page opens. The pages are worked out from the template's own
 * links, so a page added to a template needs nothing written here. Profile,
 * Change Password, Email Preferences and Address Book have the link in their
 * widget's own layout (_swAcctLinks() in style_designer.src.js), which this
 * one copies.
 *
 * Loaded by its caller with require_once.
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
 * A shipped template with the links back in its pages. A page without a main
 * element stays as it is.
 *
 * @param array $tpl a file of includes/design_templates/
 * @return array
 */
function pg_design_template_way_back(array $tpl)
{
    $targets = pg_design_template_way_back_targets($tpl);

    foreach ($tpl['pages'] as $index => $page) {
        $key = (string) ($page['key'] ?? '');

        if (isset($targets[$key]) && isset($page['tree']) && is_array($page['tree'])) {
            // Favourites and an order's page open without an account as well.
            pg_design_template_way_back_insert($page['tree'], pg_design_template_way_back_line($targets[$key], in_array($key, array('favourites', 'order'), true)));
            $tpl['pages'][$index]['tree'] = $page['tree'];
        }
    }

    return $tpl;
}

/**
 * Which pages lead back, and where to: a page both My Account and the staff
 * page open leads back to My Account. The public pages the two link to are
 * left out, as they are opened from everywhere.
 *
 * @param array $tpl
 * @return array page key => 'my_account' or 'staff'
 */
function pg_design_template_way_back_targets(array $tpl)
{
    $pages = array();

    foreach ($tpl['pages'] as $page) {
        $pages[(string) ($page['key'] ?? '')] = $page;
    }

    $targets = array();

    if (isset($pages['my_account'])) {
        foreach (pg_design_template_way_back_links($pages['my_account']['tree'] ?? array(), $tpl) as $key) {
            if (isset($pages[$key]) && (($pages[$key]['folder'] ?? 'public') !== 'public')) {
                $targets[$key] = 'my_account';
            }
        }

        $targets += array_fill_keys(array_intersect(array('staff', 'favourites', 'order'), array_keys($pages)), 'my_account');
        unset($targets['my_account']);
    }

    if (isset($pages['staff'])) {
        $linked = pg_design_template_way_back_links($pages['staff']['tree'] ?? array(), $tpl);
        // Not every staff page names the form that fills the staff directory.
        $linked[] = 'staff_entry';

        foreach ($linked as $key) {
            if (($key !== 'staff') && isset($pages[$key]) && (($pages[$key]['folder'] ?? '') === 'private')) {
                $targets += array($key => 'staff');
            }
        }
    }

    return $targets;
}

/**
 * The pages a tree links to, those of its widgets and of the staff bar
 * included; the header and the footer stand on every page and tell nothing.
 *
 * @param array $node
 * @param array $tpl
 * @return array page keys, one may come twice
 */
function pg_design_template_way_back_links(array $node, array $tpl)
{
    $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
    $keys = preg_match('/^\{\{page:([a-z0-9_-]+)\}\}/', (string) ($props['href'] ?? ''), $match) ? array($match[1]) : array();
    $nodes = (isset($node['children']) && is_array($node['children'])) ? $node['children'] : array();

    if (isset($props['templateWidget'])) {
        $nodes[] = $tpl['widgets'][$props['templateWidget']]['tree'] ?? null;
    } elseif (($props['templateShared'] ?? '') === 'staff_bar') {
        $nodes[] = $tpl['shared']['staff_bar']['tree'] ?? null;
    }

    foreach ($nodes as $child) {
        // A widget that opens with the editor's layout has the word 'starter'.
        if (is_array($child)) {
            $keys = array_merge($keys, pg_design_template_way_back_links($child, $tpl));
        }
    }

    return $keys;
}

/**
 * The line with the link, as _swAcctLinks() draws it.
 *
 * @param string $target    'my_account' or 'staff'
 * @param bool   $signed_in shown to a signed-in visitor alone
 * @return array node
 */
function pg_design_template_way_back_line($target, $signed_in)
{
    $props = array('tag' => 'div', 'cssClass' => 'text-center mt-3 small', 'customName' => lang('Links'));

    if ($signed_in) {
        $props += array('_bindings' => array('show_if' => '__visit_signed_in'), '_bindParams' => array('show_if' => array('op' => 'not_empty')));
    }

    return array('type' => 'semantic', 'props' => $props, 'children' => array(
        array('type' => 'content', 'props' => array(
            'contentType' => 'link',
            'text'        => ($target === 'staff') ? lang('Back to the staff page') : lang('Back to my account'),
            'href'        => '{{page:' . $target . '}}',
            'cssClass'    => '',
        ), 'children' => array()),
    ));
}

/**
 * Puts the line at the end of a page's main element: into the container its
 * last section ends with, or into one of its own where main ends in a widget.
 *
 * @param array $node changed in place
 * @param array $line
 * @return bool whether it was put in
 */
function pg_design_template_way_back_insert(array &$node, array $line)
{
    if (($node['props']['tag'] ?? '') !== 'main') {
        foreach (array_keys($node['children'] ?? array()) as $index) {
            if (is_array($node['children'][$index]) && pg_design_template_way_back_insert($node['children'][$index], $line)) {
                return true;
            }
        }

        return false;
    }

    $last = &$node;

    while (!empty($last['children']) && (($last['type'] ?? '') !== 'container')) {
        $last = &$last['children'][count($last['children']) - 1];
    }

    if (($last['type'] ?? '') === 'container') {
        $last['children'][] = $line;
    } else {
        // The condition goes to the container, or a visitor who does not see
        // the link would have its empty space.
        $condition = array_intersect_key($line['props'], array('_bindings' => 1, '_bindParams' => 1));
        $line['props'] = array_diff_key($line['props'], $condition);
        $node['children'][] = array('type' => 'container', 'props' => array('fluid' => false, 'cssClass' => 'pb-5') + $condition, 'children' => array($line));
    }

    return true;
}
