<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Site keeper while its assistant is an application agent:
 * whether an agent may work as the keeper, what it can read by the routes of
 * the Site API, and what a person is told of it before they choose it.
 *
 * A caller loads this file itself, after bootstrap.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');

/**
 * May an application agent work as the keeper now: active, and held to what
 * it is asked, so that every call names its job.
 *
 * @param string $assistant agent:<id>
 * @return bool
 */
function ws_keeper_outside_may($assistant)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_agent_asked.php');
    $agent = ws_assist_agent_row($assistant);

    return $agent && ws_agent_asked_only($agent['id']);
}

/**
 * The read routes a keeper's run may call, by the kind they read: a kind's
 * list and one record of it, as the site's own runner searches and opens
 * records. Every other route of a kind (a customer's journey, an event's
 * reservations, a document) tells more than the kind the permission names,
 * so a route that does not stand here is refused, a new one too. Tasks are
 * not here: they are read by who is in their channel, and the keeper is in
 * none. Pure.
 *
 * @return array route id => the tool of the site's own runner it stands for
 */
function ws_keeper_outside_routes()
{
    $routes = array('forms.submission_get' => 'read_record', 'forms.submissions' => 'search_records', 'forms.fields' => 'search_records', 'calendars.event_get' => 'read_record');

    foreach (array('products', 'product_groups', 'offers', 'orders', 'cart_quotes', 'customers', 'pages', 'files', 'forms', 'bookings', 'erp.accounts', 'erp.invoices', 'erp.waybills', 'erp.receipts', 'erp.quotes') as $kind) {
        $routes[$kind . '.list'] = 'search_records';
        // A form by its id is its definition, not a record (ws_assist_api_record_routes()).
        $routes[$kind . '.get'] = ($kind === 'forms') ? 'search_records' : 'read_record';
    }

    return $routes;
}

/**
 * The kinds of record the routes of ws_keeper_outside_routes() give. Pure.
 *
 * @return array type => true
 */
function ws_keeper_outside_given()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_assist_jobs.php');
    $given = array();

    foreach (array_keys(ws_keeper_outside_routes()) as $route) {
        $given[ws_assist_api_record($route, array())[0]] = true;
    }

    return $given;
}

/**
 * The kinds of record an application agent reads as the keeper: those of its
 * application that a route of its run gives.
 *
 * @param string $assistant agent:<id>
 * @param array  $viewer
 * @return array type => label
 */
function ws_keeper_outside_readable($assistant, $viewer)
{
    return array_intersect_key(ws_assist_agents_readable($assistant, $viewer), ws_keeper_outside_given());
}

/**
 * May an area be offered to an application agent: one of whose kinds it
 * reads. The Workspace's is not, as its tasks and notes stand in channels the
 * keeper reads none of. Pure.
 *
 * @param string $area
 * @param array  $row      ws_assist_area_rows()
 * @param array  $types    ws_change_types()
 * @param array  $readable type => label
 * @return bool
 */
function ws_keeper_outside_area($area, $row, $types, $readable)
{
    $tags = array_map(function ($type) use ($types) {
        return (string) ($types[$type]['tag'] ?? '');
    }, array_keys($row['kinds']));

    return ((string) $area !== 'workspace') && (bool) array_intersect(array_filter($tags, 'strlen'), array_keys((array) $readable));
}

/**
 * What a person is told of an application agent before they choose it. Pure
 * but for lang().
 *
 * @param bool $checked another assistant can check its changes (ws_keeper_second_assistant())
 * @return string[]
 */
function ws_keeper_outside_notes($checked)
{
    return array_merge(array(
        lang('It cannot work on tasks and notes, answer comments, watch the site\'s own alerts or delete anything.'),
        lang('It reports its own model, so this site cannot see when the model changes.'),
        lang('This site cannot count what it uses; the cost is on the agent\'s own account.'),
    ), $checked ? array() : array(lang('No other assistant can check its changes on this site, so these changes wait for you.')));
}

/**
 * The ready duties an application agent cannot do: each is about a kind of
 * record it does not read, or about what no route gives. Pure.
 *
 * @param string[] $kinds the kinds it reads
 * @return string[] keys of ws_keeper_ready_duties()
 */
function ws_keeper_outside_ready_not($kinds)
{
    $needs = array('watch_site' => '', 'watch_security' => '', 'comments' => '', 'orders' => 'order', 'forms' => 'form', 'blog' => 'page', 'catalogue' => 'product');

    return array_keys(array_filter($needs, function ($kind) use ($kinds) {
        return !in_array($kind, (array) $kinds, true);
    }));
}
