<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the Site keeper may write and the quiet hours hold: a
 * publication and a mail to a customer. The change stays on its card, its
 * time is kept in one row of config_text, and the first tick after it takes it
 * through the same door as any write of the keeper, so the permission, the
 * second check and a record changed meanwhile are asked again. One that may
 * not be written then stays a proposal with its reason. The same tick takes up
 * a run that was cut between its answer and the check of its changes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The row of config_text: change id => the time it is held until. */
define('WS_KEEPER_HELD_ROW', 'ws_site_keeper_held');

/** Changes one tick writes. */
define('WS_KEEPER_HELD_BATCH', 20);

/** Seconds without a sign of life after which an answered run counts as cut. */
define('WS_KEEPER_CUT_AFTER', 600);

/** Seconds after its answer in which a cut run is still taken up. */
define('WS_KEEPER_CUT_FOR', 86400);

/**
 * What the quiet hours see in a change: a publication, a customer's mail, or
 * nothing they hold. Pure.
 *
 * @param array $change ws_ai_changes row
 * @return string publish | customer_mail | ''
 */
function ws_keeper_held_act($change)
{
    $type = (string) $change['record_type'];

    if (ws_keeper_mails_customer($change['action'])) {
        return 'customer_mail';
    }

    // A draft put on the site.
    if ($type === 'form') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_publish.php');

        return ws_keeper_change_publishes($change) ? 'publish' : '';
    }

    // A new record and a new page are always drafts (ws_change_write_record_new(),
    // ws_change_write_page_new()): the page's publication is a change of its own.
    return ($type === 'page_publish') ? 'publish' : '';
}

/**
 * The changes that are held, read anew, with the text they stand in.
 *
 * @return array text, held (id => until)
 */
function ws_keeper_held()
{
    $kept = &pg_config_texts_kept();
    unset($kept[WS_KEEPER_HELD_ROW]);
    $text = pg_config_text(WS_KEEPER_HELD_ROW);
    $held = json_decode($text, true);

    return array('text' => $text, 'held' => is_array($held) ? array_map('intval', $held) : array());
}

/**
 * Changes what is held: of two that write at once the second reads again.
 *
 * @param callable $change held => held
 * @return bool whether it was written, or nothing was to write
 */
function ws_keeper_held_change($change)
{
    for ($try = 0; $try < 5; $try++) {
        $was = ws_keeper_held();
        $next = $change($was['held']);

        if (($next === $was['held']) || pg_config_text_claim(WS_KEEPER_HELD_ROW, $was['text'], (string) json_encode((object) $next))) {
            return true;
        }
    }

    return false;
}

/**
 * Holds a change until a time.
 *
 * @param int $id
 * @param int $until
 * @return bool
 */
function ws_keeper_hold($id, $until)
{
    return ws_keeper_held_change(function ($held) use ($id, $until) {
        $held[(int) $id] = (int) $until;

        return $held;
    });
}

/**
 * The change that a tick writes now, whose job no longer runs but waits.
 *
 * @param int|null $id the change, 0 for none; null to read
 * @return int
 */
function ws_keeper_held_now($id = null)
{
    static $now = 0;

    if ($id !== null) {
        $now = (int) $id;
    }

    return $now;
}

/**
 * Writes the changes whose quiet hours are over (ws_scheduled_run()). Each is
 * taken out of the row first, so two ticks never write one twice.
 *
 * @param int $now
 * @return int how many were written
 */
function ws_keeper_held_apply($now)
{
    $due = array_keys(array_filter(ws_keeper_held()['held'], function ($until) use ($now) {
        return $until <= (int) $now;
    }));
    $written = 0;

    // Not while the software is replaced: they stay held for a later tick.
    if ($due) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_guards.php');

        if (ws_keeper_updating($now)) {
            return 0;
        }
    }

    foreach (array_slice($due, 0, WS_KEEPER_HELD_BATCH) as $id) {
        $mine = false;
        $taken = ws_keeper_held_change(function ($held) use ($id, &$mine) {
            $mine = isset($held[$id]);
            unset($held[$id]);

            return $held;
        });
        $change = ($taken && $mine) ? db_item("SELECT * FROM ws_ai_changes WHERE id = '" . (int) $id . "' AND status = 'pending'") : null;
        $job = is_array($change) ? ws_assist_job((int) $change['assist_job_id']) : null;

        // A person decided it meanwhile, or its job ended.
        if (!$job || !in_array((string) $job['status'], array('running', 'waiting'), true)) {
            continue;
        }

        // The gate asks what the assistant in hand may read, and a tick has none.
        // Without the row of one that is gone it would ask Pinegrap AI's.
        $model_id = ws_model_agent_id_of((string) $job['assistant']);
        $model = ($model_id > 0) ? ws_model_agent_row($model_id) : null;

        if (($model_id > 0) && !$model) {
            continue;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_apply.php');
        $actor = ws_ai_viewer((int) $job['actor_id']);
        $item = (int) db_value("SELECT id FROM ws_assist_items WHERE job_id = '" . (int) $job['id'] . "' AND record_type = '" . e(ws_assist_item_type((string) $change['record_type'])) . "'
            AND record_id = '" . (int) $change['record_id'] . "' LIMIT 1");
        ws_keeper_held_now($id);

        try {
            $written += ws_model_run_as($model, function () use ($job, $actor, $change, $item) {
                return ws_assist_apply_at_once($job, (array) $actor, $change, $item);
            }) ? 1 : 0;
        } finally {
            ws_keeper_held_now(0);
        }

        ws_assist_job_settle((int) $job['id']);
    }

    return $written;
}

/**
 * Whether a run was cut between its answer and the check of its changes: a
 * change it never went over, words it never kept, or a check it never asked.
 * One that went over them all and waits is no such run, whatever it left as a
 * proposal. Pure.
 *
 * @param string $status  the job's
 * @param array  $config  the job's
 * @param array  $lines   ws_assist_log_lines()
 * @param int[]  $changes all changes of the request
 * @param int[]  $pending those of them nobody decided
 * @return int the change to go on from, 0 where it was not cut
 */
function ws_keeper_cut_from($status, $config, $lines, $changes, $pending)
{
    $over = array();

    foreach ($lines as $line) {
        // The check was asked, so the run came to its end.
        if (($line['kind'] === 'second_asked') && array_intersect(array_map('intval', (array) ($line['values']['changes'] ?? array())), $changes)) {
            return 0;
        }

        if ($line['kind'] === 'proposed') {
            $over[] = (int) ($line['values']['change'] ?? 0);
        }
    }

    $over = array_intersect($changes, $over);
    // The oldest line goes first where a log is too long: without it a line
    // that is missing says nothing.
    $left = in_array('started', array_column($lines, 'kind'), true) ? array_diff($pending, $over) : array();
    $said = isset($config['said']);

    if (!$pending || (!$left && $said && (($status !== 'running') || !empty($config['keeper_looks'])))) {
        return 0;
    }

    // The last one it began with may have been cut before its write.
    $last = $over ? max($over) : 0;
    $from = array_merge($left, in_array($last, $pending, true) ? array($last) : array());

    return (int) min($from ? $from : $pending);
}

/**
 * Goes on with the runs that were cut between the model's answer and the
 * check of their changes (ws_scheduled_run()). The answer is in the site's
 * hands, so the model is not asked for it again; the changes nobody decided go
 * through ws_assist_answered() as they would have, each guard asked anew. A
 * request is taken up once, whatever comes of it.
 *
 * @param int $now
 * @return int how many were taken up
 */
function ws_keeper_cut_take_up($now)
{
    $last = (int) $now - WS_KEEPER_CUT_AFTER;
    $rows = (array) db_items("SELECT r.* FROM ws_ai_requests r INNER JOIN ws_assist_jobs j ON j.id = r.assist_job_id
        WHERE j.actor_id = '" . PG_SITE_KEEPER_ID . "' AND j.trial = 0 AND j.status IN ('running', 'waiting') AND j.updated_at < '" . $last . "'
        AND r.status = 'answered' AND COALESCE(r.ai_state, '') NOT LIKE '%\"assist_finish\":%' AND r.message_id = 0 AND r.answered_at < '" . $last . "' AND r.answered_at > '" . ((int) $now - WS_KEEPER_CUT_FOR) . "'
        AND EXISTS (SELECT 1 FROM ws_ai_changes c WHERE c.request_id = r.id AND c.assist_job_id = j.id AND c.status = 'pending')
        AND NOT EXISTS (SELECT 1 FROM ws_ai_requests o WHERE o.assist_job_id = j.id AND o.status IN ('queued', 'sent', 'running'))
        ORDER BY r.id LIMIT " . WS_KEEPER_HELD_BATCH);
    $taken = 0;

    foreach ($rows as $row) {
        $job = ws_assist_job((int) $row['assist_job_id']);
        $config = $job ? json_decode((string) $job['config'], true) : null;

        if (!is_array($config) || in_array((int) $row['id'], (array) ($config['taken_up'] ?? array()), true)) {
            continue;
        }

        $changes = (array) db_items("SELECT id, status FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' AND request_id = '" . (int) $row['id'] . "'");
        $from = ws_keeper_cut_from((string) $job['status'], $config, ws_assist_log_lines((string) $job['log']), array_map('intval', array_column($changes, 'id')),
            array_map('intval', array_column(array_filter($changes, function ($change) {
                return (string) $change['status'] === 'pending';
            }), 'id')));

        if ($from < 1) {
            continue;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_guards.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_second.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_digest_job.php');

        // Not while the software is replaced: a later tick takes it up.
        if (ws_keeper_updating($now)) {
            break;
        }

        $model_id = ws_model_agent_id_of((string) $job['assistant']);
        $model = ($model_id > 0) ? ws_model_agent_row($model_id) : null;

        // The digest is its words, which would be posted a second time.
        if ((($model_id > 0) && !$model) || ws_assist_second_is($row) || ws_keeper_digest_duty($job)) {
            continue;
        }

        $mine = false;
        $kept = ws_assist_config_change((int) $job['id'], function ($config) use ($row, &$mine) {
            $had = (array) ($config['taken_up'] ?? array());
            $mine = !in_array((int) $row['id'], $had, true);
            $config['taken_up'] = $mine ? array_merge($had, array((int) $row['id'])) : $had;

            return $config;
        });

        // The door asks for a run that goes on; the end of the look settles it.
        if (!$kept || !$mine || !db_q("UPDATE ws_assist_jobs SET status = 'running', updated_at = ? WHERE id = ? AND status IN ('waiting', 'running')", array((int) $now, (int) $job['id']))) {
            continue;
        }

        $text = (string) ($config['said']['text'] ?? $job['summary']);
        $text = ($text !== '') ? $text : lang('After its answer this run was cut, so its own words are missing. What it proposed was taken up again.');
        ws_model_run_as($model, function () use ($row, $text, $from) {
            ws_assist_answered($row, $text, $from - 1);
        });
        $taken++;
    }

    return $taken;
}
