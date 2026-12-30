<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What an application of Application Access may reach, area by area: from
 * its granted scopes the level of each area of the permission picker (none,
 * reads, writes), whether it moves money there, and the counts; and the
 * parts drawn from that: a row's area tiles with their counts line, the
 * details that open over them and the legend under the list (block "Look A:
 * area tiles" of backend.src.css). The areas and their icons are
 * api_app_permission_areas(), the picker's own.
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
 * The level a stored scope list gives one row of the picker. Pure.
 *
 * @param array $granted the application's scopes
 * @param array $group   one group of api_scope_groups()
 * @return string 'write', 'read' or ''
 */
function api_app_reach_choice($granted, $group)
{
    foreach (array('write', 'read') as $level) {
        if (($group[$level] !== '') && in_array($group[$level], (array) $granted, true)) {
            return $level;
        }
    }

    return '';
}

/**
 * What a scope list reaches, area by area. An area's level is its highest
 * granted row; a scope no row has any more is left out. For an application
 * people sign in to (oauth, device) this is what it may ask for at most.
 * Pure.
 *
 * @param array $granted      the application's scopes
 * @param array $groups       api_scope_groups()
 * @param array $money_scopes api_app_permission_money_scopes()
 * @return array array('areas' => area key => array('level' => 'write',
 *               'read' or '', 'money' => bool, 'on' => granted rows,
 *               'total' => rows of the area), 'permissions' => granted rows,
 *               'writes' => those of them that write)
 */
function api_app_reach($granted, $groups, $money_scopes)
{
    $areas = array_fill_keys(array_keys(api_app_permission_areas()), array('level' => '', 'money' => false, 'on' => 0, 'total' => 0));
    $permissions = 0;
    $writes = 0;

    foreach ($groups as $key => $group) {
        $area = api_app_permission_area($key, $group);
        $choice = api_app_reach_choice($granted, $group);
        $areas[$area]['total']++;

        if ($choice === '') {
            continue;
        }

        $areas[$area]['on']++;
        $permissions++;

        if ($choice === 'write') {
            $areas[$area]['level'] = 'write';
            $writes++;
        } elseif ($areas[$area]['level'] === '') {
            $areas[$area]['level'] = 'read';
        }

        // A write holds its row's read, so a read that moves money marks both.
        $money = api_app_permission_money($group, $money_scopes);

        if (($money === 'read') || (($money !== '') && ($money === $choice))) {
            $areas[$area]['money'] = true;
        }
    }

    return array('areas' => $areas, 'permissions' => $permissions, 'writes' => $writes);
}

/**
 * An area's state in words, for a screen reader: "Store: writes, moves money".
 *
 * @param string $title the area's title, plain text
 * @param array  $area  one area of api_app_reach()
 * @return string plain text
 */
function api_app_reach_words($title, $area)
{
    if ($area['level'] === 'write') {
        return $area['money']
            ? lang(array('string' => '{var:1}: writes, moves money', 'vars' => $title))
            : lang(array('string' => '{var:1}: writes', 'vars' => $title));
    }

    if ($area['level'] === 'read') {
        return $area['money']
            ? lang(array('string' => '{var:1}: reads, moves money', 'vars' => $title))
            : lang(array('string' => '{var:1}: reads', 'vars' => $title));
    }

    return lang(array('string' => '{var:1}: no permission', 'vars' => $title));
}

/**
 * The line beside the tiles: "12 permissions · 4 write".
 *
 * @param array $reach api_app_reach()
 * @return string plain text
 */
function api_app_reach_count_text($reach)
{
    if ($reach['permissions'] === 0) {
        return lang('No permission yet');
    }

    $suffix = ($reach['permissions'] === 1) ? '' : 's';

    if ($reach['writes'] === 0) {
        return lang(array('string' => '{var:1} permission{suffix:1}', 'vars' => $reach['permissions'], 'suffix' => $suffix));
    }

    return lang(array('string' => '{var:1} permission{suffix:1} · {var:2} write', 'vars' => array($reach['permissions'], $reach['writes']), 'suffix' => $suffix));
}

/**
 * One area tile.
 *
 * @param string $icon  a Bootstrap icon's class
 * @param string $level 'write', 'read' or ''; 'outline' for a read drawn as an
 *                      outline (an assistant's permissions)
 * @param bool   $money draws the dot on the corner
 * @param string $title the tile's tooltip, plain text
 * @return string HTML
 */
function api_app_reach_tile_html($icon, $level, $money = false, $title = '')
{
    return '<span class="pg-area-tile' . (($level !== '') ? ' is-' . $level : '') . ($money ? ' has-money' : '') . '"' . (($title !== '') ? ' title="' . h($title) . '"' : '') . '><i class="bi ' . $icon . '" aria-hidden="true"></i></span>';
}

/**
 * The details over the tiles: an area a line with its level in words and
 * "3 of 11", the granted rows of all it has. No permission name.
 *
 * @param array  $reach api_app_reach()
 * @param string $kind  'server', 'oauth' or 'device'
 * @return string HTML
 */
function api_app_reach_details_html($reach, $kind = 'server')
{
    $words = array('' => lang('No permission'), 'read' => lang('Reads'), 'write' => lang('Writes'));
    $lines = '';

    foreach (api_app_permission_areas() as $key => $face) {
        $area = $reach['areas'][$key];

        if ($area['total'] === 0) {
            continue;
        }

        $lines .= '<li' . (($area['level'] === '') ? ' class="is-none"' : '') . '><span class="pg-area-name">' . h($face[0]) . '</span>'
            . '<span class="pg-area-level">' . h($words[$area['level']]) . ($area['money'] ? '<small>' . h(lang('Moves money')) . '</small>' : '') . '</span>'
            . '<span class="pg-area-count">' . h(lang(array('string' => '{var:1} of {var:2}', 'vars' => array($area['on'], $area['total'])))) . '</span></li>';
    }

    return '<div class="pg-area-details-title">' . h(($kind === 'server') ? lang('What it may do') : lang('What it may ask for at most')) . '</div>'
        . '<ul class="pg-area-details">' . $lines . '</ul>';
}

/**
 * The tiles of one application with the counts line beside them. The tiles
 * are one button, named with every area's state; its details wait in a
 * <template>, whose text is not the row's, and a script opens them. An area
 * the site has no row of (its module is off) has no tile, as in the picker.
 *
 * @param array  $reach api_app_reach()
 * @param string $kind  'server', 'oauth' or 'device'
 * @return string HTML
 */
function api_app_reach_html($reach, $kind = 'server')
{
    $tiles = '';
    $words = array();

    foreach (api_app_permission_areas() as $key => $face) {
        $area = $reach['areas'][$key];

        if ($area['total'] === 0) {
            continue;
        }

        $tiles .= api_app_reach_tile_html($face[1], $area['level'], $area['money']);
        $words[] = api_app_reach_words($face[0], $area);
    }

    return '<div class="pg-areas"><button type="button" class="pg-area-tiles no-popover" aria-label="' . h(implode('; ', $words)) . '">' . $tiles . '</button>'
        . '<template>' . api_app_reach_details_html($reach, $kind) . '</template>'
        . '<span class="pg-area-sum">' . h(api_app_reach_count_text($reach)) . '</span></div>';
}

/**
 * The line under the list that says the four states in words.
 *
 * @return string HTML
 */
function api_app_reach_legend_html()
{
    $states = array(
        array('', false, lang('No permission')),
        array('read', false, lang('Reads')),
        array('write', false, lang('Writes')),
        array('', true, lang('Moves money'))
    );
    $items = '';

    foreach ($states as $state) {
        $items .= '<li>' . api_app_reach_tile_html('bi-bag', $state[0], $state[1]) . h($state[2]) . '</li>';
    }

    return '<ul class="pg-area-legend">' . $items . '</ul>';
}
