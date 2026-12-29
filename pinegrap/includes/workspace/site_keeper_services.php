<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The connected services (MCP servers) of a Site keeper's duty: a person
 * ticks each one, as a service receives what the run knows. The ticks stand
 * in the duty's `services`, by the server's number. A service without its tick
 * is a wish: the duty does not use it, and its runs and the keeper's page say so.
 * A duty with a tick publishes nothing by itself (ws_keeper_held_more()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    http_response_code(403);
    exit('Forbidden');
}

/**
 * The ticks a duty may hold: numbers of its own servers, once each. Pure.
 *
 * @param mixed   $ticked
 * @param array[] $servers the duty's `mcp`
 * @return int[]
 */
function ws_keeper_services($ticked, $servers)
{
    $ticked = array_map('strval', array_filter(is_array($ticked) ? $ticked : array(), 'is_scalar'));

    return array_values(array_filter(array_map('intval', array_column((array) $servers, 'id')), function ($id) use ($ticked) {
        return in_array((string) $id, $ticked, true);
    }));
}

/**
 * The ticks that still hold for a duty asked about again: those given for the
 * same words, of a server that brings no tool the person was not shown. Pure.
 *
 * @param array|null $was  the allowed duty
 * @param array      $duty ws_keeper_duty()
 * @return int[]
 */
function ws_keeper_services_stay($was, $duty)
{
    if (!$was || ($was['text'] !== $duty['text'])) {
        return array();
    }

    $shown = array_column($was['mcp'], 'tools', 'id');

    return ws_keeper_services($was['services'], array_filter($duty['mcp'], function ($server) use ($shown) {
        return !array_diff_assoc($server['tools'], $shown[$server['id']] ?? array());
    }));
}

/**
 * The names of the services a duty has newly ticked. Pure.
 *
 * @param array|null $was
 * @param array      $duty
 * @return string[]
 */
function ws_keeper_services_new($was, $duty)
{
    $new = array_diff($duty['services'], $was ? $was['services'] : array());

    return array_values(array_column(array_filter($duty['mcp'], function ($server) use ($new) {
        return in_array($server['id'], $new, true);
    }), 'name'));
}

/**
 * The switches of the permission step, one a service, off until a person
 * turns it on.
 *
 * @param array $duty ws_keeper_duty()
 * @return string HTML, '' for a duty with no service
 */
function ws_keeper_services_html($duty)
{
    $rows = '';

    foreach ($duty['mcp'] as $server) {
        $rows .= ws_keeper_allow_switch_html('ws-keeper-may-' . $duty['key'] . '-service-' . $server['id'], 'amber', 'bi-plug', $server['name'],
            lang('This service receives what the run knows: the records it read and what it read from outside. Ticked: this duty publishes no page, no article and no comment by itself, each waits for a person\'s approval; everything else it may do goes on. Not ticked: this duty does not use the service.'),
            in_array($server['id'], $duty['services'], true), ' data-service="' . (int) $server['id'] . '"', true);
    }

    return ($rows !== '') ? '<div class="pg-group-label ws-keeper-may-label">' . h(lang('Connected services')) . '</div><div class="pg-set-fold">' . $rows . '</div>' : '';
}

/**
 * The names of the services a duty wants and a person has not ticked. Pure.
 *
 * @param array|null $duty
 * @return string[]
 */
function ws_keeper_services_wait($duty)
{
    if (!$duty || !$duty['can']) {
        return array();
    }

    return array_values(array_column(array_filter($duty['mcp'], function ($server) use ($duty) {
        return !in_array($server['id'], $duty['services'], true);
    }), 'name'));
}

/**
 * Does a change put something new before visitors, which a duty with a
 * connected service leaves to a person: a page, a post, an answer to a comment
 * or a comment let through? Pure.
 *
 * @param array $change ws_ai_changes row
 * @return bool
 */
function ws_keeper_services_hold($change)
{
    if (((string) $change['record_type'] !== 'comment') || ((string) $change['action'] === 'delete')) {
        return ws_keeper_change_publishes($change);
    }

    $fields = json_decode((string) ($change['fields'] ?? ''), true);
    $values = array_column(is_array($fields) ? $fields : array(), 'to', 'name');

    return (trim((string) ($values['reply'] ?? '')) !== '') || !in_array($values['published'] ?? false, array(false, 0, '0', '', 'false'), true);
}

/**
 * Whether a run has had a connected service: one ticked as it began, or one
 * it asked since. It holds for the whole run, whatever the tick is now. Pure.
 *
 * @param array $job ws_assist_jobs, as it is kept now
 * @return bool
 */
function ws_keeper_services_had($job)
{
    $config = json_decode((string) ($job['config'] ?? ''), true);

    return !is_array($config) || !empty($config['mcp']) || !empty($config['service_asked']);
}

/**
 * Notes on a run that it asks a connected service, before the service is asked.
 *
 * @param array $job
 * @return bool false: it could not be noted, so the service is not asked
 */
function ws_keeper_services_asks($job)
{
    return ws_assist_config_change((int) $job['id'], function ($config) {
        return array('service_asked' => 1) + $config;
    });
}

/**
 * What a run is told of its duty's services as it begins: that what it
 * publishes waits where one is ticked, and which are not, so that it loses no
 * turn on them; the job's log says the latter once.
 *
 * @param array      $job  ws_assist_jobs
 * @param array|null $duty
 * @return string '' with nothing to say
 */
function ws_keeper_services_brief($job, $duty)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_publish.php');
    $names = ws_keeper_services_wait($duty);
    $waits = ($duty && $duty['services'] && (ws_keeper_duty_publishes($duty) || (($duty['areas']['comments'] ?? '') === 'apply')))
        ? "\n\n" . 'This duty uses a connected service, so what you propose to put on the site waits for a person: propose it once as usual, and say in your answer that it waits.' : '';

    if (!$names) {
        return $waits;
    }

    $told = array('why' => 'service', 'names' => $names);
    $said = array_filter(ws_assist_log_lines((string) db_value("SELECT log FROM ws_assist_jobs WHERE id = '" . (int) $job['id'] . "'")), function ($line) use ($told) {
        return ((string) ($line['kind'] ?? '') === 'not_done') && ((array) ($line['values'] ?? array()) == $told);
    });

    if (!$said) {
        ws_assist_log((int) $job['id'], 'not_done', $told);
    }

    // A name is a person's or the service's own words, so it is given as data.
    return $waits . "\n\n" . 'These connected services are not allowed for this duty and you have no tool of theirs. Do not look for them; do the work without them and say in your answer what you could not look up:' . "\n"
        . pg_ai_data_block('services not allowed', implode("\n", $names));
}
