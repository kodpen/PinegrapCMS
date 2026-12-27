<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the daily digest's sheet (digest_sheet.php) as Claude's daily
 * summary reads it. The rows are the same as Pinegrap AI's; what may be told
 * of is asked of Claude: the scopes of its application's key and the
 * channels open to it, always beside what the person it is asked for may
 * read. The request itself is made and worded in claude.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/digest_sheet.php');

/**
 * Does Claude's application hold a scope?
 *
 * @param string $scope
 * @return bool
 */
function ws_digest_claude_scope_held($scope)
{
    $app = ws_claude_app();

    return $app && in_array((string) $scope, (array) $app['scopes'], true);
}

/**
 * The kinds of record Claude may be told of for the asker, as
 * ws_ai_readable_types() gives them for Pinegrap AI: what the asker may
 * see, narrowed to what Claude's key reads.
 *
 * @param array $asker ws_ai_viewer()
 * @return array type => label
 */
function ws_digest_claude_readable_types($asker)
{
    $app = ws_claude_app();

    return ws_digest_claude_types_held(ws_ref_types($asker), $app ? (array) $app['scopes'] : array());
}

/**
 * The kinds of record whose reading scope is held. Pure.
 *
 * @param array[]  $types  ws_ref_types(): type => info with its label
 * @param string[] $scopes
 * @return array type => label
 */
function ws_digest_claude_types_held($types, $scopes)
{
    $out = array();

    foreach ((array) $types as $type => $info) {
        if (in_array(ws_ai_type_scope($type), (array) $scopes, true)) {
            $out[$type] = (string) $info['label'];
        }
    }

    return $out;
}

/**
 * May the sheet hold e-mail for Claude? The mail tables in place and its
 * key holding the scope the mail routes read with.
 *
 * @return bool
 */
function ws_digest_claude_mail_offered()
{
    return function_exists('ws_mail_ready') && ws_mail_ready() && ws_digest_claude_scope_held('workspace:read');
}

/**
 * May the sheet hold failed flows for Claude? The scope of the flow run
 * routes, flows in place, and a person who may use them.
 *
 * @param array $asker ws_ai_viewer()
 * @return bool
 */
function ws_digest_claude_flows_offered($asker)
{
    return ws_digest_claude_scope_held('workspace:read')
        && function_exists('ws_flows_ready') && ws_flows_ready()
        && function_exists('ws_flow_runs_list')
        && ws_can_schedule($asker);
}

/**
 * May Claude be told of something in this channel for the asker? A channel
 * they read, open to Claude, not a direct message, a talk with an assistant
 * nor a box's own room.
 *
 * @param array      $asker   ws_ai_viewer()
 * @param array|null $channel
 * @return bool
 */
function ws_digest_claude_channel_reached($asker, $channel)
{
    return is_array($channel) && $channel
        && ((string) ($channel['kind'] ?? '') !== 'direct')
        && !ws_channel_is_assistant_talk($channel)
        && !ws_channel_is_mailbox($channel)
        && ws_claude_channel_allowed($channel)
        && ws_can_read_channel($asker, $channel);
}

/**
 * A channel by id, through the gate above; null when out of reach.
 *
 * @param array $asker
 * @param int   $channel_id
 * @return array|null
 */
function ws_digest_claude_channel($asker, $channel_id)
{
    $channel = ((int) $channel_id > 0) ? ws_channel((int) $channel_id) : null;

    return ws_digest_claude_channel_reached($asker, $channel) ? $channel : null;
}

/**
 * The channels whose e-mail conversations Claude may be told of.
 *
 * @param array $asker
 * @return int[]
 */
function ws_digest_claude_mail_channel_ids($asker)
{
    $out = array();

    foreach ((array) db_values("SELECT DISTINCT channel_id FROM ws_mail_conversations") as $channel_id) {
        if (ws_digest_claude_channel($asker, (int) $channel_id)) {
            $out[] = (int) $channel_id;
        }
    }

    return $out;
}

/**
 * May Claude be told of a flow's run? One started in no channel always, one
 * started in a channel only while that channel is open to Claude. Whether
 * the asker reads the run is decided before, by its access.
 *
 * @param array $run ws_flow_runs row
 * @return bool
 */
function ws_digest_claude_run_reached($run)
{
    $channel_id = ws_flow_run_channel_id($run);

    if ($channel_id <= 0) {
        return true;
    }

    $channel = ws_channel($channel_id);

    return is_array($channel) && $channel && ws_claude_channel_allowed($channel);
}

/**
 * Gathers the sheet for Claude's daily summary: the digest's topics the
 * asker and Claude's key may read, and their rows.
 *
 * @param array|null $asker ws_ai_viewer()
 * @param int        $now
 * @return array topics (ws_digest_sheet_topics()), rows (ws_digest_sheet())
 */
function ws_digest_claude_gather($asker, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_readers.php');

    $digest = ws_digest_config();
    $shape = array('channel_id' => (int) $digest['channel_id'], 'agent' => 'claude', 'requested_by' => (int) ($asker['id'] ?? 0));
    // For everybody who reads the digest's channel.
    $asker = $asker ? ws_ai_asker($shape, $asker) : null;
    $topics = ws_digest_sheet_topics($shape, $asker, $digest['topics']);

    return array('topics' => $topics, 'rows' => $topics ? ws_digest_sheet($asker, $topics, (int) $now, 'claude') : array());
}

/**
 * The rows for the summary's brief, gathered as the brief is read, for the
 * owner of Claude's application, in whose name the summary is asked.
 *
 * @return array[] ws_digest_sheet()
 */
function ws_digest_claude_rows()
{
    $app = ws_claude_app();

    return ws_digest_claude_gather($app ? ws_ai_viewer((int) $app['owner_user_id']) : null, time())['rows'];
}

/**
 * Why there is nothing to ask Claude, '' when there is something. Pure but
 * for lang().
 *
 * @param array $gathered ws_digest_claude_gather()
 * @return string
 */
function ws_digest_claude_nothing($gathered)
{
    if (!$gathered['topics']) {
        return lang('None of the digest\'s topics can be read for the owner of Claude\'s application.');
    }

    return $gathered['rows'] ? '' : lang('Nothing needs you today.');
}

/**
 * Closes a summary request that has nothing left to ask when a run comes to
 * take it: it may have waited through a daily limit. Nothing is written in
 * the channel; the day reads quiet when its sheet was read and empty, and
 * the digest is still Claude's to write.
 *
 * @param array $row      ws_ai_requests row
 * @param array $gathered ws_digest_claude_gather()
 * @param int   $now
 */
function ws_digest_claude_close($row, $gathered, $now)
{
    $digest = ws_digest_config();

    if ($gathered['topics'] && $digest['on'] && ($digest['writer'] === 'claude')) {
        ws_digest_sheet_mark_quiet((int) $now);
    }

    db("UPDATE ws_ai_requests SET status = 'failed', error = '" . e(ws_digest_claude_nothing($gathered)) . "'
        WHERE id = '" . (int) $row['id'] . "' AND status IN ('queued', 'sent')");
}
