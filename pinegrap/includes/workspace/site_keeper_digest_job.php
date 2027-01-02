<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Site keeper's ready duty "Daily digest" at work. The site
 * gathers the digest's sheet (digest_sheet.php) with what the duty may read,
 * hands it to the job with its instruction, and posts the answer in the
 * digest's channel. Two parts are the site's own words, never the
 * assistant's: the subjects the permission does not cover, and what the
 * keeper did, did not do and leaves to a person since the last digest, told
 * by the duties' names alone with the reason behind a link only the readers
 * of the report channel can open. A channel with a reader from outside the
 * team is told nothing of the keeper.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_digest.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/digest_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/digest_sheet.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_reading.php');

/** Days the keeper's own part looks back at most, after days with no digest. */
define('WS_KEEPER_DIGEST_DAYS', 7);

/**
 * What a digest of the keeper covers: the subjects chosen in the setting its
 * duty may read, and the names of those it may not. A subject of two kinds
 * is named by the one that is left out. Pure but for lang().
 *
 * @param string[] $topics chosen in the setting
 * @param string[] $kinds  the kinds of record the duty's job may read
 * @param bool     $shop   the site sells
 * @return array topics (string[]), left (their names, string[])
 */
function ws_keeper_digest_cover($topics, $kinds, $shop)
{
    // Mail, approvals and flows are in no permission.
    $needs = array(
        'orders'  => array('order' => lang('Orders')),
        'tasks'   => array('task' => lang('Tasks'), 'form' => lang('Forms')),
        'stock'   => array('product' => lang('Stock'), 'offer' => lang('Campaigns')),
        'figures' => array('page' => lang('What changed')),
    );
    $out = array('topics' => array(), 'left' => array());

    foreach (ws_digest_topics() as $key => $topic) {
        if (!in_array($key, (array) $topics, true) || (!$shop && in_array($key, array('orders', 'stock'), true))) {
            continue;
        }

        $missing = array_diff_key($needs[$key] ?? array(), array_flip((array) $kinds));

        if (!isset($needs[$key]) || (count($missing) === count($needs[$key]))) {
            $out['left'][] = (string) $topic['label'];
            continue;
        }

        $out['topics'][] = $key;
        $out['left'] = array_merge($out['left'], array_values($missing));
    }

    return $out;
}

/**
 * The line that names the subjects left out. Pure but for lang().
 *
 * @param string[] $left
 * @return string '' when nothing was
 */
function ws_keeper_digest_left_line($left)
{
    return $left ? lang(array('string' => 'Not covered, as the Site keeper may not read it: {var:1}.', 'vars' => implode(', ', (array) $left))) : '';
}

/**
 * The sheet's rows without the records the duty may never touch, and without
 * a row whose tag was not read. Pure.
 *
 * @param array[]  $rows  ws_digest_sheet()
 * @param callable $never fn(string $type, int $id): bool
 * @return array[]
 */
function ws_keeper_digest_rows($rows, $never)
{
    return array_values(array_filter((array) $rows, function ($row) use ($never) {
        $tag = ws_keeper_reading('match', '/\A<#([a-z_]+):([0-9]+)>\z/', $row['tag'], $read);

        return $read && (!$tag || !call_user_func($never, $tag[1], (int) $tag[2]));
    }));
}

/**
 * What the keeper did, did not do and leaves to a person, each duty once at
 * its newest run that says so. Pure.
 *
 * @param array[]  $jobs  node_id, channel_id, message_id, applied, outcome,
 *                        status, refused, waits; the newest first
 * @param string[] $names duty key => its name now; a duty that is gone is
 *                        told of no more
 * @param string   $own   the digest's own duty, left out
 * @return array did, not, waits: duty key => name, channel, message
 */
function ws_keeper_digest_part($jobs, $names, $own)
{
    $part = array('did' => array(), 'not' => array(), 'waits' => array());

    foreach ((array) $jobs as $job) {
        $key = (strpos((string) $job['node_id'], 'd_') === 0) ? substr((string) $job['node_id'], 2) : '';

        if (!isset($names[$key]) || ($key === (string) $own)) {
            continue;
        }

        $says = array(
            'did'   => ((int) $job['applied'] > 0),
            'not'   => ((int) $job['refused'] > 0) || ((string) $job['status'] === 'stopped') || in_array((string) $job['outcome'], array('failed', 'partial', 'rejected'), true),
            'waits' => ((int) $job['waits'] > 0),
        );

        foreach (array_keys(array_filter($says)) as $about) {
            $part[$about] += array($key => array('name' => (string) $names[$key], 'channel' => (int) $job['channel_id'], 'message' => (int) $job['message_id']));
        }
    }

    return $part;
}

/**
 * The keeper's own part as lines: the duties' names, each a link to the card
 * of its run where the reason stands. Pure but for lang().
 *
 * @param array  $part    ws_keeper_digest_part()
 * @param string $base    the panel's address, "/pinegrap/"
 * @param bool   $outside a reader from outside the team reads the channel
 * @param array  $stuck   duty key => ws_keeper_stuck_said() of one that does not move on
 * @return string[]
 */
function ws_keeper_digest_part_lines($part, $base, $outside, $stuck = array())
{
    if ($outside) {
        return array();
    }

    $named = array();
    $lines = array();

    foreach ($part as $about => $duties) {
        foreach ($duties as $key => $duty) {
            // What would end the link, its line or start a mention.
            $name = trim((string) preg_replace('/\s+/u', ' ', strtr($duty['name'], array('[' => '', ']' => '', '<' => '', '>' => '', '@' => '＠', '`' => ''))));
            $named[$about][] = ($duty['message'] > 0) ? '[' . $name . '](' . $base . 'workspace.php?channel=' . $duty['channel'] . '&message=' . $duty['message'] . ')' : $name;

            if (($about === 'not') && isset($stuck[$key])) {
                $lines[] = $name . ': ' . $stuck[$key];
            }
        }
    }

    $names = array_map(function ($list) {
        return implode(', ', $list);
    }, $named);

    return array_values(array_filter(array_merge(array(
        isset($names['did']) ? lang(array('string' => 'The Site keeper did: {var:1}.', 'vars' => $names['did'])) : '',
        isset($names['not']) ? lang(array('string' => 'The Site keeper could not finish: {var:1}.', 'vars' => $names['not'])) : '',
    ), $lines, array(
        isset($names['waits']) ? lang(array('string' => 'Waits for a person\'s decision: {var:1}.', 'vars' => $names['waits'])) : '',
    ))));
}

/**
 * The duty of a job that is to write today's digest; null for any other job
 * and for a trial.
 *
 * @param array $job ws_assist_jobs row
 * @return array|null
 */
function ws_keeper_digest_duty($job)
{
    $duty = (ws_keeper_job_is($job) && empty($job['trial'])) ? ws_keeper_job_duty($job) : null;

    // A person's own order to that duty writes no digest.
    if ($duty) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_person.php');
        $duty = (ws_keeper_order_of($job) === '') ? $duty : null;
    }

    return $duty ? ws_keeper_ready_duty(array('assistant' => (string) $job['assistant'], 'duties' => array($duty)), 'daily_digest') : null;
}

/**
 * What a digest job may read, and what its digest covers.
 *
 * @param array $job
 * @param array $digest ws_digest_config()
 * @return array asker (null while the keeper is paused), topics, left
 */
function ws_keeper_digest_reads($job, $digest)
{
    $asker = ws_ai_viewer((int) $job['actor_id']);

    if (!$asker) {
        return array('asker' => null, 'topics' => array(), 'left' => array());
    }

    $read = function () use ($job, $asker) {
        return ws_assist_job_readable(array('assist_job_id' => (int) $job['id']), ws_ai_readable_types($asker));
    };
    $model = ws_talk_model_id((string) $job['assistant']);
    $types = ($model > 0) ? ws_model_run_as(ws_model_agent_row($model), $read) : $read();

    return array('asker' => array('sheet_types' => $types) + $asker)
        + ws_keeper_digest_cover(array_intersect((array) $digest['topics'], ws_digest_topics_offered(ws_ai_tool_names())), array_keys($types), !empty($asker['ecommerce']));
}

/**
 * The digest's sheet of a job, gathered with what the duty may read.
 *
 * @param array $job
 * @param array $reads ws_keeper_digest_reads()
 * @param int   $now
 * @return array[]
 */
function ws_keeper_digest_sheet($job, $reads, $now)
{
    if (!$reads['asker']) {
        return array();
    }

    $asker = $reads['asker'];
    $rows = ws_digest_sheet($asker, array_diff($reads['topics'], array('figures')), $now);

    if (in_array('figures', $reads['topics'], true)) {
        // The number of orders is a figure too.
        $rows = ws_digest_sheet_sorted(array_merge($rows, ws_digest_sheet(array('ecommerce' => !empty($asker['ecommerce']) && isset($asker['sheet_types']['order'])) + $asker, array('figures'), $now)));
    }

    $never = array_merge((array) ws_assist_site_settings()['never'], (array) ws_assist_job_settings($job)['never']);

    return ws_keeper_digest_rows($rows, function ($type, $id) use ($never) {
        return (bool) ws_assist_never_has($never, $type, $id);
    });
}

/**
 * Was a digest written or asked for today, by anybody? A failed one is not.
 *
 * @param int $now
 * @return bool
 */
function ws_keeper_digest_written($now)
{
    return (int) db_value("SELECT COUNT(*) FROM ws_ai_requests
        WHERE message_id = 0 AND note_text = '" . e(WS_CLAUDE_SUMMARY_MARK) . "' AND status NOT IN ('failed', 'cancelled')
            AND created_at >= '" . (int) strtotime(date('Y-m-d', (int) $now)) . "'") > 0;
}

/**
 * The moment a digest job counts as: now on the day it was made, the last
 * second of that day once midnight has passed. A digest begun at 23:50 and
 * answered at 00:02 is the old day's and takes nothing from the new one. Pure.
 *
 * @param array $job
 * @param int   $now
 * @return int
 */
function ws_keeper_digest_moment($job, $now)
{
    $made = (int) ($job['created_at'] ?? 0);

    return (($made > 0) && (date('Y-m-d', $made) < date('Y-m-d', (int) $now)))
        ? (int) strtotime(date('Y-m-d', $made) . ' 23:59:59')
        : (int) $now;
}

/**
 * The lines the site adds under a digest of the keeper: the subjects left
 * out and, with no reader from outside in the channel, the keeper's own part
 * since the last digest.
 *
 * @param array $duty    ws_keeper_digest_duty()
 * @param array $left    names of the subjects left out
 * @param array $channel the digest's
 * @param int   $now
 * @return string[]
 */
function ws_keeper_digest_tail($duty, $left, $channel, $now)
{
    $lines = array_filter(array(ws_keeper_digest_left_line($left)));

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_open.php');

    // A guest, or whoever holds the channel's link.
    if (ws_change_channel_outsider($channel) || ws_memory_guests_read($channel)) {
        return array_values($lines);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');
    $last = (int) db_value("SELECT MAX(created_at) FROM ws_ai_requests
        WHERE message_id = 0 AND note_text = '" . e(WS_CLAUDE_SUMMARY_MARK) . "' AND status = 'answered'");
    $from = max(($last > 0) ? $last : (int) $now - 86400, (int) $now - WS_KEEPER_DIGEST_DAYS * 86400);
    // A line of the log is written by ws_assist_log_line(): a title that
    // holds these words has its quotes escaped there.
    $jobs = (array) db_items("SELECT j.node_id, j.channel_id, j.message_id, j.applied, j.outcome, j.status,
            (INSTR(COALESCE(j.log, ''), '\"kind\":\"refused\"') > 0) AS refused,
            (SELECT COUNT(*) FROM ws_ai_changes c WHERE c.assist_job_id = j.id AND c.status = 'pending') AS waits
        FROM ws_assist_jobs j
        WHERE j.actor_id = '" . PG_SITE_KEEPER_ID . "' AND j.trial = 0
            AND ((j.status IN ('done', 'failed', 'stopped') AND j.updated_at >= '" . $from . "' AND j.finished_at >= '" . $from . "') OR j.status IN ('running', 'waiting'))
        ORDER BY j.id DESC LIMIT 500");

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_goes_on.php');

    return array_merge(array_values($lines), ws_keeper_digest_part_lines(
        ws_keeper_digest_part($jobs, ws_keeper_report_duties(ws_site_keeper()), (string) $duty['key']),
        OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/',
        false,
        array_map('ws_keeper_stuck_said', ws_keeper_cut_twice(PG_SITE_KEEPER_ID, $now))
    ));
}

/**
 * Posts a digest of the keeper in the digest's channel and keeps its row, by
 * which the dashboard and the setting's own run know today's is written. The
 * look for today's digest, the message and the row are one step under the
 * digest's lock, so a day has one.
 *
 * @param array  $job
 * @param string $text
 * @param int    $now  ws_keeper_digest_moment()
 * @return bool false when today's is there, or the channel cannot be written in
 */
function ws_keeper_digest_post($job, $text, $now)
{
    $held = false;
    $post = function () use ($job, $text, $now, &$held) {
        $held = true;
        $digest = ws_digest_config(true);
        $channel = ws_channel((int) $digest['channel_id']);

        if (!$digest['on'] || !$channel || !ws_digest_channel_allowed((string) $job['assistant'], $channel) || ws_keeper_digest_written($now)) {
            return false;
        }

        $by = ws_assist_card_writer($job, $channel, (string) $job['assistant']);
        $sent = $by ? ws_message_send($by['writer'], $channel, $text, array('app_id' => (int) $by['app_id'])) : array('ok' => false);

        if (!$sent['ok']) {
            return false;
        }

        // Its agent is the setting's writer, by which the digest's readers
        // look a day up; who wrote it is who asked for it.
        list($pv_column, $pv_value) = pg_ai_prompt_version_insert();
        db("INSERT INTO ws_ai_requests (channel_id, message_id, note_text, requested_by, status, agent, reply_message_id, created_at, answered_at" . $pv_column . ")
            VALUES ('" . (int) $channel['id'] . "', '0', '" . e(WS_CLAUDE_SUMMARY_MARK) . "', '" . PG_SITE_KEEPER_ID . "', 'answered',
                '" . e(((string) $digest['writer'] !== '') ? (string) $digest['writer'] : 'ai') . "', '" . (int) $sent['message_id'] . "', '" . (int) $now . "', '" . (int) $now . "'" . $pv_value . ")");
        ws_ai_log(lang(array('string' => 'The Site keeper wrote the daily digest in #{var:1}', 'vars' => $channel['name'])));

        return true;
    };

    // The setting's own run may be looking at this moment.
    for ($try = 0; !$held && ($try < 10); $try++) {
        if (ws_digest_queue_once($post)) {
            return true;
        }

        if (!$held) {
            usleep(200000);
        }
    }

    return false;
}

/**
 * A digest job before its card and its request: a day with nothing on the
 * sheet, one already written or a digest switched off asks the assistant
 * nothing. What the site itself has to say is posted all the same.
 *
 * @param array $job
 * @param int   $now
 * @return bool the job is ended here
 */
function ws_keeper_digest_ends($job, $now)
{
    $duty = ws_keeper_digest_duty($job);

    if (!$duty) {
        return false;
    }

    $digest = ws_digest_config(true);
    $channel = ws_channel((int) $digest['channel_id']);

    $day = ws_keeper_digest_moment($job, $now);

    if ($digest['on'] && $channel && !ws_keeper_digest_written($day)) {
        $reads = ws_keeper_digest_reads($job, $digest);

        if (ws_keeper_digest_sheet($job, $reads, $now)) {
            return false;
        }

        // A duty that covers none of the subjects has no digest to write: the
        // day goes back to the setting's own run.
        $tail = $reads['topics'] ? ws_keeper_digest_tail($duty, $reads['left'], $channel, $now) : null;

        if ($tail) {
            ws_keeper_digest_post($job, implode("\n", array_merge(array(lang('Nothing needs anybody today in what the Site keeper reads.')), $tail)), $day);
        } elseif ($tail !== null) {
            ws_digest_sheet_mark_quiet($day);
        }
    }

    db("UPDATE ws_assist_jobs SET status = 'done', outcome = 'nothing', finished_at = '" . (int) $now . "', updated_at = '" . (int) $now . "' WHERE id = '" . (int) $job['id'] . "'");
    ws_assist_log((int) $job['id'], 'ended', array('outcome' => 'nothing', 'empty' => true));

    return true;
}

/**
 * What a digest job is told beside its instruction: what a digest is, the
 * sheet as data and the rules of its words.
 *
 * @param array $job
 * @param int   $now
 * @return string '' for any other job
 */
function ws_keeper_digest_brief($job, $now)
{
    if (!ws_keeper_digest_duty($job)) {
        return '';
    }

    return "\n\n" . ws_digest_ai_instruction(ws_keeper_digest_sheet($job, ws_keeper_digest_reads($job, ws_digest_config()), $now), ws_ai_language_name())
        . "\n- " . 'The text you finish with is the digest itself, not a report on your work. The site adds what you did in your other duties; write nothing of them.';
}

/**
 * The answer of a digest job, posted as today's digest. The job's card
 * stands in the report channel, whose readers may not read the digest's, so
 * it says that the digest was written and not what it says.
 *
 * @param array  $job
 * @param array  $row  the answered request; an answer on the card is no digest
 * @param string $text
 * @param int    $now
 */
function ws_keeper_digest_answered($job, $row, $text, $now)
{
    $duty = ((int) $row['message_id'] === 0) ? ws_keeper_digest_duty($job) : null;

    if (!$duty) {
        return;
    }

    $digest = ws_digest_config(true);
    $channel = ws_channel((int) $digest['channel_id']);
    $text = ws_digest_ai_text($text);
    // Posted before this finish was cut: today's digest is this run's own.
    $had = !empty(ws_assist_finishing()['again']) && db_value("SELECT id FROM ws_ai_requests WHERE id > '" . (int) $row['id'] . "' AND note_text = '" . e(WS_CLAUDE_SUMMARY_MARK) . "'
        AND requested_by = '" . PG_SITE_KEEPER_ID . "' AND status = 'answered' LIMIT 1");
    $posted = $had || $channel && ($text !== '') && ws_keeper_digest_post($job, implode("\n", array_merge(array($text),
        ws_keeper_digest_tail($duty, ws_keeper_digest_reads($job, $digest)['left'], $channel, $now))), ws_keeper_digest_moment($job, $now));

    db_q("UPDATE ws_assist_jobs SET summary = ? WHERE id = ?", array($posted ? lang('The daily digest was written.') : lang('The daily digest was not posted: today\'s is written already, or its channel cannot be written in.'), (int) $job['id']));
}
