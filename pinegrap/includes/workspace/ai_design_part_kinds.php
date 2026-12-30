<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the ads, ad regions, auto dialogs and common regions an
 * assistant proposes, made, changed or deleted, as kinds of
 * ws_change_types() (joined through ws_ai_dk_kinds()). Each is checked by
 * the prepare step of its Site API route (/design/ads, /design/ad-regions,
 * /design/auto-dialogs, /design/common-regions) and written by the function
 * that route and its screen write with.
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
 * The kinds of this file. A page style places an ad region and a common
 * region by its name, so a new name for one is tier 3; a delete is for
 * every kind (ws_change_tier()).
 *
 * @return array kind => as ws_change_types() holds one
 */
function ws_ai_dp_kinds()
{
    $kind = function ($label, $table, $fields, $guide, $more = array()) {
        return $more + array('label' => $label, 'area' => 'site', 'right' => 'designs', 'tag' => '', 'scope' => 'design:read', 'table' => $table,
            'actions' => array('create', 'update', 'delete'), 'required' => array('name'), 'names' => array('name'), 'fields' => $fields, 'guide' => $guide);
    };
    $name = function ($label) {
        return array('text', 100, $label, 'name');
    };
    $pixels = array(0, 9999);

    return array(
        'ad' => $kind(lang('Ad'), 'ads', array(
            'name'         => $name(lang(array('string' => '{var:1} Name', 'vars' => lang('Ad')))),
            'ad_region_id' => array('int', array(1, 2147483647), lang('Ad Region'), 'ad_region_id'),
            'content'      => array('long', 200000, lang('Ad Content'), 'content', 'whole'),
            'caption'      => array('long', 200000, lang('Caption'), 'caption', 'whole'),
            'label'        => array('text', 255, lang('Label'), 'label'),
            'sort_order'   => array('int', $pixels, lang('Sort Order'), 'sort_order'),
        ), 'A new one names name and ad_region_id (search_records type ad_region). content and caption are HTML; label is its tab and sort_order its place in a dynamic region, 0 for random'),

        'ad_region' => $kind(lang('Ad Region'), 'ad_regions', array(
            'name'                => $name(lang(array('string' => '{var:1} Name', 'vars' => lang('Ad Region')))),
            'display_type'        => array('enum', array('static', 'dynamic'), lang('Display Type'), 'display_type'),
            'transition_type'     => array('enum', array('slide', 'fade'), lang('Transition Type'), 'transition_type'),
            'transition_duration' => array('int', $pixels, lang('Transition Duration'), 'transition_duration'),
            'autoplay'            => array('bool', 0, lang('Enable Autoplay'), 'slideshow'),
            'interval'            => array('int', array(1, 999), lang('Interval'), 'slideshow_interval'),
            'continuous'          => array('bool', 0, lang('Play Continuously'), 'slideshow_continuous'),
        ), 'static shows one ad at a time, dynamic all of them with tabs and transitions. transition_duration in milliseconds, interval in seconds. Page styles place it by its name (English letters, numbers, dashes). One that still has ads is not deleted', array('tier3' => array('name'))),

        'auto_dialog' => $kind(lang('Auto Dialog'), 'auto_dialogs', array(
            'name'         => $name(lang('Name')),
            'enabled'      => array('bool', 0, lang('Enable Auto Dialog'), 'enabled'),
            'content'      => array('enum', array('url', 'component'), lang('What does it show?'), 'content'),
            'url'          => array('text', 255, lang('URL'), 'url'),
            'component_id' => array('int', array(0, 2147483647), lang('Shared Component'), 'component_id'),
            'width'        => array('int', $pixels, lang('Width'), 'width'),
            'height'       => array('int', $pixels, lang('Height'), 'height'),
            'delay'        => array('int', array(0, 2147483), lang('Delay'), 'delay'),
            'frequency'    => array('int', array(0, 999999), lang('Frequency'), 'frequency'),
            'page'         => array('text', 100, lang('Only on Page'), 'page'),
            'open_on'      => array('enum', array('delay', 'scroll', 'leave'), lang('Opens'), 'open_on'),
            'open_scroll'  => array('int', array(1, 100), lang('Scrolled'), 'open_scroll'),
            'audience'     => array('enum', array('all', 'cart'), lang('Shown To'), 'audience'),
            'place'        => array('enum', array('centre', 'top', 'bottom', 'corner'), (lang(array('string' => 'Place (on the screen)', 'if_known' => true)) ?? lang('Place')), 'place'),
        ), 'A pop-up that opens for visitors by itself, off until enabled is true. A new one names name and url (http, https or a path on this site), or content component with component_id. width and height in pixels (0 fits its content), delay in seconds, frequency in hours (0 opens once a visitor), page the name of the only page it opens on. audience cart: only visitors with a product in the cart', array('hint' => 'pop-up')),

        'common_region' => $kind(lang('Common Region'), 'cregion', array(
            'name'    => array('text', 100, lang('Common Region Name'), 'cregion_name'),
            'content' => array('long', 200000, lang('Content'), 'cregion_content', 'whole'),
        ), 'content is HTML shown on every page whose style places the region by its name. One drawn by a shared component keeps its content in the Page Design Studio and is not deleted', array('hint' => 'text on every page', 'key' => 'cregion_id', 'names' => array('cregion_name'), 'tier3' => array('name'))),
    );
}

/**
 * An auto dialog's settings with the defaults a site without their columns
 * has, so a card compares what the screen shows.
 *
 * @param string $type
 * @param array  $row
 * @return array
 */
function ws_ai_dp_record_of($type, $row)
{
    return ($type === 'auto_dialog') ? array_merge($row, pg_auto_dialog_open_settings($row), pg_auto_dialog_content($row)) : $row;
}

/**
 * A change checked by the prepare step of its route: what that step hands
 * the write, or its refusal. A record is read again by the route's loader,
 * so a designer's region, which shares the common regions' table, is not
 * found.
 *
 * @param string     $type
 * @param array|null $record null for a new one
 * @param array      $values
 * @return array value, error
 */
function ws_ai_dp_prepare($type, $record, $values)
{
    return ws_ai_setting_call(function () use ($type, $record, $values) {
        ws_ai_dp_load();

        $row = is_array($record) ? call_user_func('api_design_' . $type . '_load_or_fail', (int) $record['id']) : null;

        return call_user_func('api_design_' . $type . '_prepare', (array) $values, $row);
    });
}

/**
 * Loads the routes' own functions of these kinds, which this file calls by a
 * name put together.
 *
 * @return void
 */
function ws_ai_dp_load()
{
    ws_report_ai_api_load();
    require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/design_ads.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/design_dialogs_regions.php');
}

/**
 * ws_change_check() for this file's kinds. A delete is refused where its
 * route refuses it: an ad region with ads, a region its shared component
 * draws.
 *
 * @param string     $type
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return string why not, or ''
 */
function ws_ai_dp_check($type, $action, $record, $values)
{
    if ($action !== 'delete') {
        return ws_ai_dp_prepare($type, ($action === 'create') ? null : $record, $values)['error'];
    }

    $id = (int) $record['id'];

    if (($type === 'ad_region') && (pg_ad_region_has_ads($id) !== false)) {
        return lang('Please delete or remove all ads from this ad region before deleting this ad region.');
    }

    if ($type !== 'common_region') {
        return '';
    }

    $component = ws_ai_setting_call(function () use ($id) {
        ws_ai_dp_load();

        api_design_common_region_load_or_fail($id);

        return api_design_common_region_component($id);
    });

    return ($component['error'] !== '') ? $component['error']
        : (($component['value'] > 0) ? lang('This common region is a shared component: its content is edited in the Page Design Studio.') : '');
}

/**
 * The words of an ad region's and an auto dialog's choices, as their
 * screens name them, an ad's region and a dialog's shared component by its
 * name; null for the rest.
 *
 * @param string $type
 * @param string $name
 * @param mixed  $value
 * @return string|null
 */
function ws_ai_dp_show($type, $name, $value)
{
    if (($type === 'ad') && ($name === 'ad_region_id')) {
        $region = (string) db_value("SELECT name FROM ad_regions WHERE id = '" . (int) $value . "'");

        return ($region !== '') ? $region : '#' . (int) $value;
    }

    if (($type === 'auto_dialog') && ($name === 'component_id')) {
        $component = ((int) $value > 0) ? (string) db_value("SELECT name FROM shared_components WHERE id = '" . (int) $value . "'") : lang('None');

        return ($component !== '') ? $component : '#' . (int) $value;
    }

    if (!in_array($type, array('ad_region', 'auto_dialog'), true) || !is_string($value)) {
        return null;
    }

    $words = array(
        'display_type'    => array('static' => lang('Static'), 'dynamic' => lang('Dynamic')),
        'transition_type' => array('slide' => lang('Slide'), 'fade' => lang('Fade')),
        'content'         => array('url' => lang('An address'), 'component' => lang('A designed pop-up')),
        'open_on'         => array('delay' => lang('After the delay'), 'scroll' => lang('When the page is scrolled'), 'leave' => lang('When the visitor is leaving')),
        'audience'        => array('all' => lang('All visitors'), 'cart' => lang('Visitors with a cart')),
        'place'           => array('centre' => lang('In the centre'), 'top' => lang('Bar at the top'), 'bottom' => lang('Bar at the bottom'), 'corner' => lang('Corner')),
    );

    return $words[$name][$value] ?? null;
}

/**
 * Rows of a kind, newest first.
 *
 * @param string $kind
 * @param int    $id   one row by id, 0 for a search
 * @param string $like the search on the name
 * @param int    $max
 * @return array[]
 */
function ws_ai_dp_rows($kind, $id, $like, $max)
{
    $type = ws_ai_dp_kinds()[$kind];
    $key = $type['key'] ?? 'id';
    $rows = (array) db_items("SELECT *" . ws_ai_changed_sql($type['table'], '', $key) . " FROM " . $type['table'] . " WHERE " . (($id > 0) ? $key . " = '" . (int) $id . "'" : $type['names'][0] . ' ' . $like)
        . (($kind === 'common_region') ? " AND cregion_designer_type = 'no'" : '') . " ORDER BY " . $key . " DESC LIMIT " . (int) $max);
    $out = array();

    foreach ($rows as $row) {
        $row = ws_ai_dp_record_of($kind, $row);
        $line = array('id' => (int) $row[$key]) + ws_ai_changed_of($row);

        foreach ($type['fields'] as $name => $field) {
            $line[$name] = ws_change_current_value($field, $row);
        }

        $out[] = ws_ai_dp_cut_line($line, ($id > 0) ? 8000 : 200);
    }

    return $out;
}

/**
 * A row with its long texts cut, and beside them which were and how much is
 * left: a change of such a field replaces the whole text, so one written
 * from its start alone would lose the rest. Pure.
 *
 * @param array $line
 * @param int   $max characters of a text
 * @return array
 */
function ws_ai_dp_cut_line($line, $max)
{
    $cut = array();

    foreach ($line as $name => $value) {
        if (is_string($value) && (mb_strlen($value) > (int) $max)) {
            $cut[$name] = 'the first ' . (int) $max . ' of ' . mb_strlen($value) . ' characters';
            $line[$name] = mb_substr($value, 0, (int) $max);
        }
    }

    return $line + ($cut ? array('shortened' => $cut, 'note' => 'A change of a shortened field replaces the whole text: do not propose one from this start alone, or the rest is lost.') : array());
}

/* ---------------------------------------------------------------------------
   Writers
   --------------------------------------------------------------------------- */

/**
 * Makes, changes or deletes a record of this file's kinds with the function
 * its screen and its route write with.
 *
 * @param array      $viewer
 * @param string     $type
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_ai_dp_write($viewer, $type, $action, $record, $values)
{
    $id = is_array($record) ? (int) $record['id'] : 0;
    $refusal = ws_ai_dk_check($viewer, $type, $action, $record, $values);
    $made = ($refusal === '') && ($action !== 'delete') ? ws_ai_dp_prepare($type, ($action === 'create') ? null : $record, $values) : array('value' => array(), 'error' => $refusal);

    if ($made['error'] !== '') {
        return array('ok' => false, 'error' => $made['error'], 'id' => $id);
    }

    $kind = ws_ai_dp_kinds()[$type];
    $name = (string) ($values['name'] ?? ($record[$kind['names'][0]] ?? ''));

    if ($action === 'delete') {
        $delete = array('ad' => 'pg_ad_delete', 'ad_region' => 'pg_ad_region_delete', 'auto_dialog' => 'pg_auto_dialog_delete', 'common_region' => 'pg_cregion_delete');
        $done = call_user_func($delete[$type], $id) ? $id : 0;
    } else {
        $done = ws_ai_dp_save($type, $made['value'], (int) $viewer['id']);
    }

    if ($done <= 0) {
        return array('ok' => false, 'error' => lang('The record could not be saved.'), 'id' => $id);
    }

    $words = array(
        'create' => '{var:1} ({var:2}) was created in the Workspace.',
        'update' => '{var:1} ({var:2}) was modified in the Workspace.',
        'delete' => '{var:1} ({var:2}) was deleted in the Workspace.',
    );
    ws_change_log(lang(array('string' => $words[$action], 'vars' => array($kind['label'], $name))));

    return array('ok' => true, 'error' => '', 'id' => $done);
}

/**
 * Saves what a route's prepare step checked.
 *
 * @param string $type
 * @param array  $made
 * @param int    $user_id
 * @return int the record's id, 0 when it could not be saved
 */
function ws_ai_dp_save($type, $made, $user_id)
{
    switch ($type) {
        case 'ad':
            return (int) pg_ad_save($made['id'], $made['values'], $user_id);

        case 'ad_region':
            return (int) pg_ad_region_save($made['id'], $made['name'], $made['behavior'], $user_id);

        case 'auto_dialog':
            $open = array_intersect_key($made['values'], pg_auto_dialog_open_settings(array()));
            $content = array_intersect_key($made['values'], pg_auto_dialog_content(array()));

            return (int) pg_auto_dialog_save($made['id'], array_diff_key($made['values'], $open, $content), $user_id, $open, $content);
    }

    return (int) pg_cregion_save($made['id'], $made['name'], $made['content'], ($made['id'] <= 0) ? 'no' : null, $user_id);
}

// The writers ws_change_write() calls by the kind's name.
function ws_change_write_ad($viewer, $action, $record, $values)
{
    return ws_ai_dp_write($viewer, 'ad', $action, $record, $values);
}

function ws_change_write_ad_region($viewer, $action, $record, $values)
{
    return ws_ai_dp_write($viewer, 'ad_region', $action, $record, $values);
}

function ws_change_write_auto_dialog($viewer, $action, $record, $values)
{
    return ws_ai_dp_write($viewer, 'auto_dialog', $action, $record, $values);
}

function ws_change_write_common_region($viewer, $action, $record, $values)
{
    return ws_ai_dp_write($viewer, 'common_region', $action, $record, $values);
}
