<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The filters a list screen was drawn with. The big list screens keep their
 * filters in the session, and two tabs of one browser share it: the filter
 * picked in the second tab was read by the next rows, the export and the
 * deletion of the first one. Each drawn list keeps a copy of its filters in
 * the session under a key, the page sends the key back as 'list_tab', and
 * the action reads that copy.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * Keeps a copy of a list's filters and answers the key of the copy: the same
 * filters have the same key. A list keeps its latest 20 copies.
 *
 * @param string $list  the list's name
 * @param array  $state the list's session filters
 * @return string
 */
function pg_list_tab_keep($list, array $state)
{
    // What the request carried beside the filters is no filter.
    unset($state['list_tab'], $state['token'], $state['submit_data']);

    $key = substr(hash('sha256', serialize($state)), 0, 16);
    $kept = $_SESSION['software']['list_tabs'][$list] ?? array();
    $kept = is_array($kept) ? $kept : array();

    // The filters used last are the last to go.
    unset($kept['k' . $key]);
    $kept['k' . $key] = $state;
    $_SESSION['software']['list_tabs'][$list] = array_slice($kept, -20, null, true);

    return $key;
}

/**
 * The filters kept under a key, null when the list keeps none under it.
 *
 * @param string $list
 * @param mixed  $key the request's 'list_tab'
 * @return array|null
 */
function pg_list_tab_state($list, $key)
{
    if (!is_string($key) || ($key === '')) {
        return null;
    }

    $state = $_SESSION['software']['list_tabs'][$list]['k' . $key] ?? null;

    return is_array($state) ? $state : null;
}

/**
 * The key a posted selection of a list table driver list belongs to: a
 * whole-list selection carries the list's parameters itself, picked rows
 * come with them beside it (the form's 'list_params').
 *
 * @param mixed $selection   the posted selection, JSON
 * @param mixed $list_params the posted list parameters, JSON
 * @return string '' when neither names one
 */
function pg_list_tab_posted($selection, $list_params)
{
    $selection = is_string($selection) ? json_decode($selection, true) : null;
    $list_params = is_string($list_params) ? json_decode($list_params, true) : null;
    $key = $selection['condition']['params']['list_tab'] ?? ($list_params['list_tab'] ?? '');

    return is_string($key) ? $key : '';
}

/**
 * The hidden field a list screen's form names its filters with.
 *
 * @param string $key pg_list_tab_keep()'s answer
 * @return string HTML
 */
function pg_list_tab_field($key)
{
    return '<input type="hidden" name="list_tab" value="' . h($key) . '">';
}
