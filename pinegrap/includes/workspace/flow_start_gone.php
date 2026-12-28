<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a flow whose start names a record that is gone. A flow that
 * starts on one form, contact group, data table (or one column of it),
 * channel or board column keeps the record's id; once the record is deleted
 * nothing matches the id again (ws_events_rule_matches()) and nothing
 * refuses it, so the flow stays live and never starts. The canvas names it
 * under Problems and the Flows list marks the flow; the workspace's
 * scheduled job looks once an hour and tells the flow's owner once
 * (ws_flow_starts_gone_look()). A form in the Recycle Bin and a table among
 * the deleted tables can come back, and are said so.
 *
 * Also a start this site never raises for want of a setting
 * (ws_flow_starts_off()): the canvas warns of it, and a template it starts is
 * not usable.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

/** How often the job looks for starts whose record is gone, in seconds. */
define('WS_FLOW_GONE_LOOK', 3600);

/** The config_text row that keeps the last look and what was told of which flow. */
define('WS_FLOW_GONE_ROW', 'workspace_flow_starts_gone');

/**
 * The records a start's rule names, what holds another before it: the
 * channel before its board column, the table before its column. Pure.
 *
 * @param array $rule ws_flow_anchor_rule()
 * @return array[] what (form | group | table | table_column | channel | stage), id, in (the record that holds it, 0 for none)
 */
function ws_flow_start_records($rule)
{
    $type = (string) ($rule['type'] ?? '');
    $records = array();
    $add = function ($what, $id, $in = 0) use (&$records) {
        if ((int) $id > 0) {
            $records[] = array('what' => $what, 'id' => (int) $id, 'in' => (int) $in);
        }
    };

    if ($type === 'row') {
        $add('table', $rule['table_id'] ?? 0);
        $add('table_column', $rule['column_id'] ?? 0, $rule['table_id'] ?? 0);

        return $records;
    }

    if (!in_array($type, array('event', 'join', 'mention'), true)) {
        return $records;
    }

    $add('channel', $rule['channel_id'] ?? 0);

    if ($type === 'event') {
        $status = (string) ($rule['status'] ?? '');

        $add('form', $rule['page_id'] ?? 0);

        // Both keep the record's id as the status (ws_events_filter_value()).
        if (ctype_digit($status)) {
            if ((string) $rule['event'] === 'contact_group.joined') {
                $add('group', $status);
            } elseif ((string) $rule['event'] === 'workspace.task.column_changed') {
                $add('stage', $status, $rule['channel_id'] ?? 0);
            }
        }
    }

    return $records;
}

/**
 * Is a record a start names still there? A read that failed is no answer:
 * nobody is told that a record is gone because the database was busy.
 *
 * @param array $record ws_flow_start_records() line
 * @return string there | binned | gone | '' when it could not be read
 */
function ws_flow_start_record_state($record)
{
    static $states = array();

    $id = (int) $record['id'];
    $key = $record['what'] . ':' . $id . ':' . (int) $record['in'];

    if (isset($states[$key])) {
        return $states[$key];
    }

    $counts = array(
        'form'         => array('custom_form_pages', "SELECT COUNT(*) FROM custom_form_pages AS c INNER JOIN page AS p ON p.page_id = c.page_id WHERE c.page_id = '" . $id . "'"),
        'group'        => array('contact_groups', "SELECT COUNT(*) FROM contact_groups WHERE id = '" . $id . "'"),
        'table'        => array('ws_wtables', "SELECT COUNT(*) FROM ws_wtables WHERE id = '" . $id . "'"),
        'table_column' => array('ws_wtable_columns', "SELECT COUNT(*) FROM ws_wtable_columns WHERE id = '" . $id . "' AND table_id = '" . (int) $record['in'] . "'"),
        'channel'      => array('ws_channels', "SELECT COUNT(*) FROM ws_channels WHERE id = '" . $id . "'"),
        'stage'        => array('ws_channel_stages', "SELECT COUNT(*) FROM ws_channel_stages WHERE id = '" . $id . "' AND channel_id = '" . (int) $record['in'] . "'"),
    );

    if (!isset($counts[$record['what']]) || !pg_schema_has($counts[$record['what']][0])) {
        return '';
    }

    $count = db_value($counts[$record['what']][1]);

    if (!is_numeric($count)) {
        return '';
    }

    $state = ((int) $count > 0) ? 'there' : 'gone';

    if (($state === 'there') && ($record['what'] === 'form') && pg_recycle_page_binned($id)) {
        $state = 'binned';
    }

    if (($state === 'there') && ($record['what'] === 'table') && (ws_wtable_binned($id) !== null)) {
        $state = 'binned';
    }

    $states[$key] = $state;

    return $state;
}

/**
 * The first record a start's rule names that is not there, null when all
 * are. Pure but for its callable.
 *
 * @param array|null    $rule  ws_flow_anchor_rule(), null for a start by hand
 * @param callable|null $state function (array $record): string; ws_flow_start_record_state() when null
 * @return array|null what, id, in, state (gone | binned)
 */
function ws_flow_start_gone($rule, $state = null)
{
    foreach (ws_flow_start_records((array) $rule) as $record) {
        $found = ($state !== null) ? $state($record) : ws_flow_start_record_state($record);

        if (in_array($found, array('gone', 'binned'), true)) {
            return $record + array('state' => $found);
        }
    }

    return null;
}

/**
 * What the start of a graph names that is not there, null when all is.
 *
 * @param array $graph
 * @return array|null ws_flow_start_gone(), and node (its start box)
 */
function ws_flow_graph_start_gone($graph)
{
    $trigger = ws_flow_trigger_node($graph);

    if (!$trigger || !isset(ws_flow_anchor_kinds()[$trigger['kind']])) {
        return null;
    }

    $gone = ws_flow_start_gone(ws_flow_anchor_rule((string) $trigger['kind'], ws_flow_anchor_normalize((string) $trigger['kind'], $trigger['config'] ?? array())));

    return ($gone !== null) ? $gone + array('node' => $trigger) : null;
}

/**
 * What is not there, in a sentence. A record in the Recycle Bin, or a table
 * among the deleted tables, can come back. Pure but for lang().
 *
 * @param array $gone ws_flow_start_gone()
 * @return string
 */
function ws_flow_start_gone_text($gone)
{
    $binned = ((string) $gone['state'] === 'binned');

    switch ((string) $gone['what']) {
        case 'form':
            return $binned
                ? lang('The form it starts on is in the Recycle Bin; it starts again once the form is restored.')
                : lang('The form it starts on was deleted.');

        case 'group':
            return lang('The contact group it starts on was deleted.');

        case 'table':
            return $binned
                ? lang('The data table it starts on is among the deleted tables; it starts again once the table is restored.')
                : lang('The data table it starts on was deleted.');

        case 'table_column':
            return lang('The table column it starts on was deleted.');

        case 'stage':
            return lang('The board column it starts on was deleted.');
    }

    return lang('The channel it starts on was deleted.');
}

/**
 * The start box of a graph whose record is not there, as a line of the
 * canvas's Problems: a problem when it is gone, as Publish refuses it, only
 * a warning when it can come back.
 *
 * @param array $graph
 * @param bool  $warnings the warnings, else the problems
 * @return array[] ws_flow_problem() rows, one at most
 */
function ws_flow_start_gone_problems($graph, $warnings = false)
{
    $gone = ws_flow_graph_start_gone($graph);

    if (($gone === null) || (((string) $gone['state'] === 'binned') !== (bool) $warnings)) {
        return array();
    }

    $node = $gone['node'];
    $name = ws_flow_box_names($graph['nodes'])[(string) $node['id']] ?? ws_flow_box_name($node);

    return array(ws_flow_problem('start_gone', ((string) $node['id'] !== '') ? (string) $node['id'] : null, null,
        lang(array('string' => 'The box {var:1} cannot start the flow. {var:2}', 'vars' => array($name, ws_flow_start_gone_text($gone)))), (bool) $warnings));
}

/**
 * The start events a site offers but never raises as it is set up, each with
 * the code of what it lacks (ws_flow_start_off_text()): a product runs low by
 * its own minimum or the shop's threshold (pg_product_stock_low_line()), and
 * a site with neither has no line to cross. Pure.
 *
 * @param bool $store     the online store is on; off, the start is not offered
 * @param int  $threshold pg_product_stock_threshold()
 * @param bool $minimums  pg_product_stock_minimums_used()
 * @return string[] event => code
 */
function ws_flow_starts_off($store, $threshold, $minimums)
{
    return ($store && ((int) $threshold <= 0) && !$minimums) ? array('stock.low' => 'stock_line') : array();
}

/**
 * ws_flow_starts_off() of this site. Reads no product: at most one row of
 * the minimums, once a request.
 *
 * @return string[] event => code
 */
function ws_flow_starts_off_here()
{
    if (!defined('ECOMMERCE') || (ECOMMERCE !== true)) {
        return array();
    }

    $threshold = pg_product_stock_threshold();

    return ws_flow_starts_off(true, $threshold, ($threshold <= 0) && pg_product_stock_minimums_used());
}

/**
 * What to set so that a start of ws_flow_starts_off() is raised, the one
 * sentence the templates, the API and the canvas say.
 *
 * @param string    $code     stock_line
 * @param bool|null $minimums whether a product's own minimum counts;
 *                            pg_product_stock_minimums_on() when null
 * @return string
 */
function ws_flow_start_off_text($code, $minimums = null)
{
    if ((string) $code !== 'stock_line') {
        return '';
    }

    return ($minimums ?? pg_product_stock_minimums_on())
        ? lang('No product counts as low in stock yet: fill in “Low in stock at” under Site Settings › Ecommerce › Store, or give products their own minimum under ERP › Minimum stock.')
        : lang('No product counts as low in stock yet: fill in “Low in stock at” under Site Settings › Ecommerce › Store.');
}

/**
 * The start boxes of a graph this site never raises, as warnings of the
 * canvas: the flow may be published, and starts once the setting is there.
 *
 * @param array         $graph ws_flow_graph_normalize()
 * @param string[]|null $off   ws_flow_starts_off(); the site's when null
 * @return array[] ws_flow_problem() rows
 */
function ws_flow_start_off_warnings($graph, $off = null)
{
    $warnings = array();

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        $event = ((string) ($node['kind'] ?? '') === 'event') ? (string) ($node['config']['event'] ?? '') : '';

        if ($event === '') {
            continue;
        }

        $off = $off ?? ws_flow_starts_off_here();

        if (isset($off[$event])) {
            $name = ws_flow_box_names($graph['nodes'])[(string) $node['id']] ?? ws_flow_box_name($node);
            $warnings[] = ws_flow_problem('start_off', ((string) $node['id'] !== '') ? (string) $node['id'] : null, null,
                lang(array('string' => 'The box {var:1} cannot start the flow. {var:2}', 'vars' => array($name, ws_flow_start_off_text($off[$event])))), true);
        }
    }

    return $warnings;
}

/**
 * What the Flows list says of each flow listed whose start names a record
 * that is not there.
 *
 * @param array[] $rows ws_flows rows
 * @return array flow id => sentence, only for those flows
 */
function ws_flows_start_gone_texts($rows)
{
    $out = array();

    foreach (ws_flows_start_graphs($rows) as $id => $graph) {
        $gone = ws_flow_graph_start_gone($graph);

        if ($gone !== null) {
            $out[(int) $id] = ws_flow_start_gone_text($gone);
        }
    }

    return $out;
}

/**
 * What a look tells and keeps: a flow is told of once for each record and
 * state, so a form in the Recycle Bin is told once and once more when it is
 * deleted there. A paused flow is not told of; what was told of it before is
 * kept, and one resumed is told of then. A flow whose record is back is
 * forgotten. Pure.
 *
 * @param array $now  flow id => array(mark, live), the flows whose record is not there
 * @param array $told flow id => mark, as kept by the last look
 * @return array tell (flow ids), keep (flow id => mark)
 */
function ws_flow_starts_gone_news($now, $told)
{
    $tell = array();
    $keep = array();

    foreach ((array) $now as $id => $flow) {
        $known = ((string) ($told[$id] ?? '') === (string) $flow['mark']);

        if (!$known && empty($flow['live'])) {
            continue;
        }

        if (!$known) {
            $tell[] = (int) $id;
        }

        $keep[(int) $id] = (string) $flow['mark'];
    }

    return array('tell' => $tell, 'keep' => $keep);
}

/**
 * Who is told of a flow that starts no more: its owner while they are on
 * the team with an open account, else whoever may edit it now
 * (ws_flow_access()).
 *
 * @param array $flow ws_flows row
 * @return int[]
 */
function ws_flow_starts_gone_people($flow)
{
    $owner_id = (int) $flow['owner_id'];

    if (($owner_id > 0) && ws_is_team_member($owner_id) && !ws_flow_owner_disabled($owner_id)) {
        return array($owner_id);
    }

    if (pg_user_id_is_keeper($owner_id)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_actor.php');

        return ws_site_keeper_told();
    }

    $people = array();

    foreach (ws_team_members() as $person) {
        $viewer = ((int) $person['id'] !== $owner_id) ? ws_change_viewer_for_id((int) $person['id']) : null;

        if (is_array($viewer) && (ws_flow_access($viewer, $flow) === 'edit')) {
            $people[] = (int) $person['id'];
        }
    }

    return $people;
}

/**
 * Looks once an hour for flows whose start names a record that is not
 * there, and tells whoever looks after each of them once (the workspace's
 * scheduled job). What was told is written, by one request alone
 * (pg_config_text_claim()), before anybody is told.
 *
 * @return int how many flows were told of
 */
function ws_flow_starts_gone_look()
{
    if (!ws_flows_ready() || !ws_scheduled_chains_ready() || !pg_schema_has('config_text')) {
        return 0;
    }

    $now = time();
    $kept = pg_config_text(WS_FLOW_GONE_ROW);
    $was = json_decode($kept, true);
    $was = is_array($was) ? $was : array();

    if ((int) ($was['at'] ?? 0) > $now - WS_FLOW_GONE_LOOK) {
        return 0;
    }

    $gone = array();
    $flows = array();
    $texts = array();

    foreach ((array) db_items("SELECT f.*, a.rules FROM ws_flows AS f
        INNER JOIN ws_scheduled_actions AS a ON a.flow_id = f.id AND a.status IN ('active', 'paused')
        WHERE f.status IN ('live', 'paused')
        ORDER BY f.id") as $flow) {
        foreach ((array) json_decode((string) $flow['rules'], true) as $rule) {
            $found = is_array($rule) ? ws_flow_start_gone($rule) : null;

            if ($found !== null) {
                $id = (int) $flow['id'];
                $gone[$id] = array('mark' => $found['what'] . ':' . $found['id'] . ':' . $found['state'], 'live' => (string) $flow['status'] === 'live');
                $flows[$id] = $flow;
                $texts[$id] = ws_flow_start_gone_text($found);
                break;
            }
        }
    }

    $news = ws_flow_starts_gone_news($gone, (array) ($was['flows'] ?? array()));

    if (!pg_config_text_claim(WS_FLOW_GONE_ROW, $kept, (string) json_encode(array('at' => $now, 'flows' => (object) $news['keep'])))) {
        return 0;
    }

    foreach ($news['tell'] as $id) {
        $version = ws_flow_version((int) $flows[$id]['version_id']);
        $graph = is_array($version) ? ws_flow_graph_of($version) : null;
        $vars = array((string) $flows[$id]['name'], $texts[$id]);
        $text = (substr($gone[$id]['mark'], -7) === ':binned')
            ? lang(array('string' => 'Flow “{var:1}” does not start now. {var:2}', 'vars' => $vars))
            : lang(array('string' => 'Flow “{var:1}” starts no more. {var:2}', 'vars' => $vars));

        foreach (ws_flow_starts_gone_people($flows[$id]) as $user_id) {
            ws_flow_start_missed(array('owner_id' => $user_id) + $flows[$id], $graph, $text);
        }
    }

    return count($news['tell']);
}
