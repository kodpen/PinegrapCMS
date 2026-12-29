<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which addresses a message that no person typed gets a link preview for
 * (link_preview.php). An assistant the site runs, a flow or a scheduled
 * action wrote it: an address of this site, one a person listed, or one the
 * run opened. The same address every time, never its host alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/link_preview.php');

/** How far back the jobs of the flow that wrote a message are looked at, in seconds and in number. */
const WS_LINK_PREVIEW_JOBS_BACK = 86400;
const WS_LINK_PREVIEW_JOBS_MAX = 50;

/**
 * Whether the address of a waiting preview may be read for the message it
 * stands in. Asked right before the read, so that it holds for a row from
 * before an update and for an edited message too. A person's message, and one
 * an application outside the site wrote with its key, may have any address.
 *
 * @param array  $message ws_messages: id, parent_id, sender_kind, sender_id, asked_place, created_at
 * @param string $url     the address of its row
 * @return bool
 */
function ws_link_preview_written_may($message, $url)
{
    if (!ws_link_preview_unattended($message)) {
        return true;
    }

    // An address of this site: ws_link_preview_wanted() has left out the
    // ones that lead to no page of it.
    if (ws_link_preview_own_places(array($url))) {
        return true;
    }

    $sources = ws_link_preview_sources($message);

    return ws_link_preview_known($url, $sources['listed'], $sources['opened']);
}

/**
 * Whether no person typed a message: a flow, a scheduled action or a press on
 * a card wrote it (ws_message_unattended_tag()), or an assistant the site runs
 * itself: Pinegrap AI or a model assistant.
 *
 * @param array $message
 * @return bool
 */
function ws_link_preview_unattended($message)
{
    if (strpos((string) ($message['asked_place'] ?? '') . ':', WS_MESSAGE_UNATTENDED . ':') === 0) {
        return true;
    }

    $app_id = (int) ($message['sender_id'] ?? 0);

    return ((string) ($message['sender_kind'] ?? '') === 'app') && ($app_id > 0)
        && (ws_ai_is_app($app_id)
            || (ws_agents_ready() && ((int) db_value("SELECT COUNT(*) FROM ws_agents WHERE app_id = '" . $app_id . "' AND kind = 'model'") > 0)));
}

/**
 * Whether an address is one of those listed or opened: scheme, host, port,
 * path and query the same, once written as ws_assist_outside_address() keeps
 * them. An address known as http may be read over https, never the other way
 * round. Pure.
 *
 * @param string   $url
 * @param string[] $listed
 * @param string[] $opened addresses as a job's log names them
 *                         (ws_assist_outside_address_label()): without their
 *                         scheme, so only https is taken for one
 * @return bool
 */
function ws_link_preview_known($url, $listed, $opened)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_outside.php');
    $url = ws_assist_outside_address($url);

    if ($url === '') {
        return false;
    }

    $secure = (strpos($url, 'https://') === 0);

    foreach ((array) $listed as $one) {
        $one = ws_assist_outside_address($one);

        if (($one !== '') && (($one === $url) || ($secure && ('https://' . preg_replace('#^http://#', '', $one) === $url)))) {
            return true;
        }
    }

    return $secure && in_array(ws_assist_outside_address_label($url), array_map('strval', (array) $opened), true);
}

/**
 * What a person listed for the message's writer and what its run opened.
 * Listed: the addresses in the published boxes of its flow or of its job's
 * flow, in the person's scheduled actions and in the person's message it
 * answers. The boxes and the actions are read as they are stored, never as a
 * run filled them: an address that came in through a placeholder is listed by
 * nobody. Opened: the web addresses its jobs read.
 *
 * @param array $message
 * @return array listed, opened: string[]
 */
function ws_link_preview_sources($message)
{
    $texts = array();
    $jobs = array();
    $place = (string) ($message['asked_place'] ?? '');
    $flow_id = (strpos($place, WS_MESSAGE_UNATTENDED . ':') === 0) ? (int) substr($place, strlen(WS_MESSAGE_UNATTENDED) + 1) : 0;

    if ($flow_id > 0) {
        $at = (int) $message['created_at'];
        $jobs = (array) db_items("SELECT flow_id, log FROM ws_assist_jobs
            WHERE flow_id = '" . $flow_id . "' AND created_at <= '" . $at . "' AND updated_at >= '" . ($at - WS_LINK_PREVIEW_JOBS_BACK) . "'
            ORDER BY id DESC LIMIT " . WS_LINK_PREVIEW_JOBS_MAX);
    } elseif ($place === WS_MESSAGE_UNATTENDED) {
        foreach ((array) db_items("SELECT action, then_action FROM ws_scheduled_actions
            WHERE created_by = '" . (int) $message['sender_id'] . "' AND flow_id = 0 ORDER BY last_run_at DESC, id DESC LIMIT " . WS_LINK_PREVIEW_JOBS_MAX) as $row) {
            array_push($texts, (string) $row['action'], (string) $row['then_action']);
        }
    }

    // The request this message answers, and the job it is a part of.
    foreach ((array) db_items("SELECT message_id, assist_job_id FROM ws_ai_requests WHERE reply_message_id = '" . (int) $message['id'] . "' LIMIT 1") as $request) {
        $asked = ((int) $request['message_id'] > 0) ? ws_message((int) $request['message_id']) : null;

        if (is_array($asked) && ((string) $asked['sender_kind'] === 'user') && !ws_link_preview_unattended($asked)) {
            $texts[] = (string) json_encode((string) $asked['body']);
        }

        if ((int) $request['assist_job_id'] > 0) {
            $jobs = array_merge($jobs, (array) db_items("SELECT flow_id, log FROM ws_assist_jobs WHERE id = '" . (int) $request['assist_job_id'] . "'"));
        }
    }

    $flows = array_filter(array_unique(array_map('intval', array_merge(array($flow_id), array_column($jobs, 'flow_id')))));

    foreach ($flows ? (array) db_values("SELECT v.graph FROM ws_flows f INNER JOIN ws_flow_versions v ON v.id = f.version_id WHERE f.id IN (" . implode(',', $flows) . ")") : array() as $graph) {
        $texts[] = (string) $graph;
    }

    $listed = array();
    $opened = array();

    foreach ($texts as $text) {
        $listed = array_merge($listed, ws_link_preview_urls_of(json_decode($text, true)));
    }

    foreach ($jobs as $job) {
        $opened = array_merge($opened, ws_link_preview_opened($job['log']));
    }

    return array('listed' => array_values(array_unique($listed)), 'opened' => array_values(array_unique($opened)));
}

/**
 * The web addresses a job's log says were read; a refused one is none. Pure.
 *
 * @param string $log ws_assist_jobs.log
 * @return string[] without their scheme, as the log names them
 */
function ws_link_preview_opened($log)
{
    $out = array();

    foreach (ws_assist_log_lines($log) as $line) {
        $values = (array) ($line['values'] ?? array());

        if (($line['kind'] === 'source_read') && (($values['source'] ?? '') === 'web') && empty($values['refused']) && is_string($values['name'] ?? null)) {
            $out[] = $values['name'];
        }
    }

    return $out;
}

/**
 * Every web address in the texts of a decoded value, at any depth. One a
 * box fills with a value ("https://example.com/?q={{…}}") comes with its
 * braces, so it equals no filled address. Pure.
 *
 * @param mixed $value
 * @return string[]
 */
function ws_link_preview_urls_of($value)
{
    $out = array();

    foreach (is_array($value) ? $value : array() as $one) {
        $out = array_merge($out, ws_link_preview_urls_of($one));
    }

    if (is_string($value) && preg_match_all('#\bhttps?://[^\s<>"\'`]+#i', $value, $found)) {
        foreach ($found[0] as $url) {
            $out[] = ws_link_preview_url_trimmed($url);
        }
    }

    return $out;
}
