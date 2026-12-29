<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a run of the Site keeper tells at once. A duty whose
 * permission says "By e-mail at once" ends its run with a yes or a no and
 * with lines of codes; what it did and what waits is the site's own reading
 * of the run's changes. A failed run of such a duty is told too. No word of
 * the run goes into a mail (site_keeper_report.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');

/** An alert of the site a run may name: sent within this many days. */
define('WS_KEEPER_TELL_ALERT_DAYS', 7);

/**
 * Does a duty tell at once? Pure.
 *
 * @param array|null $duty ws_keeper_duty()
 * @return bool
 */
function ws_keeper_tells($duty)
{
    return is_array($duty) && (($duty['report'] ?? '') === 'at_once');
}

/**
 * A run's tools with the closing answer's own fields where its duty tells at
 * once; as they are elsewhere. Pure but for lang().
 *
 * @param array[]    $tools
 * @param array|null $duty
 * @return array[]
 */
function ws_keeper_tell_tools($tools, $duty)
{
    if (!ws_keeper_tells($duty)) {
        return $tools;
    }

    foreach ($tools as $at => $tool) {
        if (($tool['function']['name'] ?? '') !== 'answer') {
            continue;
        }

        $fields = array(
            'tell' => array('type' => 'boolean', 'description' => 'true when what you found is what the duty wants told at once: people get an e-mail. false for an ordinary run.'),
            'saw'  => array('type' => 'array', 'description' => 'With tell true, what you saw, a line a record you opened. Leave out what no code names.', 'items' => array('type' => 'object', 'properties' => (object) array(
                'code'  => array('type' => 'string', 'description' => 'pages_missing, backup_none, backup_old, sign_ins_refused and firewall_blocked only after read_watch gave them; the site puts the figure.', 'enum' => array_values(array_diff(array_keys(ws_keeper_report_codes()['saw']), ws_keeper_report_own()))),
                'type'  => array('type' => 'string', 'description' => 'The record\'s kind.'),
                'id'    => array('type' => 'integer'),
                'count' => array('type' => 'integer'),
                'alert' => array('type' => 'string', 'description' => 'With site_alert: the alert\'s code, as read.'),
            ), 'required' => array('code'))),
        );
        $tools[$at]['function']['parameters']['properties'] = (object) ((array) $tool['function']['parameters']['properties'] + $fields);
    }

    return $tools;
}

/**
 * The lines of a closing answer: codes a run may name, with the record and
 * the count. The keeper's own stops are the site's to say, and an alert is
 * one the site itself sent of late. Pure.
 *
 * @param mixed $saw    the answer's lines
 * @param array $alerts pg_ops_alert_recent()
 * @return array[] code, type, id, count, about
 */
function ws_keeper_tell_lines($saw, $alerts)
{
    $lines = array();

    foreach (is_array($saw) ? $saw : array() as $line) {
        $line = is_array($line) ? $line : array();
        $own = in_array($line['code'] ?? '', ws_keeper_report_own(), true);
        $lines[] = array('code' => $own ? '' : ($line['code'] ?? ''), 'type' => $line['type'] ?? '', 'id' => $line['id'] ?? 0, 'count' => $line['count'] ?? 1, 'about' => (is_string($line['alert'] ?? null) && isset($alerts[$line['alert']])) ? $line['alert'] : '');
    }

    return $lines;
}

/**
 * What became of a run's changes, as lines of a mail: written, published, or
 * waiting for a person. What it changed by itself is no line here: the end of
 * the run tells that whatever the run says (ws_keeper_run_told()), and until
 * it has, the run's yes is about it.
 *
 * @param int $job_id
 * @return array did, waits, run, tell false where something is told after this
 */
function ws_keeper_tell_changes($job_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_held.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_pages_changed.php');
    $rows = (array) db_items("SELECT id, record_type, record_id, action, fields, status, applied_by_kind FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job_id . "' AND status IN ('applied', 'pending') ORDER BY id");
    $alone = array_filter($rows, function ($change) {
        return ((string) $change['status'] === 'applied') && ((string) $change['applied_by_kind'] === 'assist');
    });
    // A mended design is among the pages alone.
    $owed = array_merge(array_column($alone, 'id'), array_column(ws_keeper_pages_changed((int) $job_id), 'id'));

    if ($owed) {
        $config = json_decode((string) db_value("SELECT config FROM ws_assist_jobs WHERE id = '" . (int) $job_id . "'"), true);
        $owed = array_diff(array_map('intval', $owed), array_map('intval', (array) ($config['keeper_told'] ?? array())));
    }

    $out = array('did' => array(), 'waits' => array(), 'run' => (int) $job_id) + ($owed ? array('tell' => false) : array());

    foreach (array_diff_key($rows, $alone) as $change) {
        // A page's publication, a new product and a new record are told as
        // the page, the product and the record.
        $type = preg_replace('/_(publish|new)$/', '', ws_assist_item_type((string) $change['record_type']));
        $line = array('type' => ($type === 'record') ? 'form' : $type, 'id' => (int) $change['record_id']);

        if ((string) $change['status'] === 'applied') {
            $act = ws_keeper_held_act($change);
            $out['did'][] = array('code' => ($act === 'publish') ? 'published' : (($act === 'customer_mail') ? 'mailed' : 'changed')) + $line;
        } else {
            $out['waits'][] = array('code' => 'proposal') + $line;
        }
    }

    $out['did'] = array_merge($out['did'], ws_keeper_boxes_left($job_id, array_column($out['did'], 'id')));

    return $out;
}

/**
 * A person's statement a record was completed without, by the run's record,
 * as lines of a mail.
 *
 * @param int   $job_id
 * @param int[] $records the records the mail tells of
 * @return array[]
 */
function ws_keeper_boxes_left($job_id, $records)
{
    $out = array();

    foreach (ws_assist_log_lines($records ? db_value("SELECT log FROM ws_assist_jobs WHERE id = '" . (int) $job_id . "'") : '') as $line) {
        $id = (int) ($line['values']['record_id'] ?? 0);

        if (($line['kind'] === 'box_left') && in_array($id, array_map('intval', $records), true)) {
            $out[$id] = array('code' => 'box_left', 'type' => 'form', 'id' => $id);
        }
    }

    return array_values($out);
}

/**
 * Mails what a run asked to be told. Where nothing is left of it but what the
 * end of the run tells, no mail goes now, and what waits for a person goes
 * with that one.
 *
 * @param int   $job_id
 * @param array $told   duty, saw
 * @param int   $now
 * @return array ws_keeper_tell_now()
 */
function ws_keeper_yes_told($job_id, $told, $now)
{
    $matter = ws_keeper_tell_changes($job_id) + array('tell' => true, 'saw' => (array) $told['saw']);

    if (!$matter['tell'] && !$matter['saw'] && $matter['waits']) {
        ws_assist_config_change((int) $job_id, function ($config) {
            return array('keeper_tell_waits' => 1) + $config;
        });
    }

    return ws_keeper_tell_duty((string) $told['duty'], $matter, $now);
}

/**
 * A run's closing answer is stored: tells the report addresses when it said
 * yes and its duty tells at once (from ws_ai_finish_answer()). A line of a
 * record the run did not open is taken out first. While the second check
 * still reads its changes the lines are kept with the job, so that the mail
 * can say what became of them (ws_keeper_checked_told()).
 *
 * @param array $row   ws_ai_requests
 * @param array $state the conversation, with answer_args
 * @param int   $now
 * @return array|null ws_keeper_tell_now(), null where nothing is to be told now
 */
function ws_keeper_answer_told($row, $state, $now)
{
    if ((($state['answer_args']['tell'] ?? false) !== true) || !pg_user_id_is_keeper($row['requested_by'] ?? 0) || ws_assist_second_is($row)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_proof.php');
    $job = ws_assist_job((int) $row['assist_job_id']);
    $duty = $job ? ws_keeper_job_duty($job) : null;

    if (!ws_keeper_tells($duty)) {
        return null;
    }

    // Codes and numbers alone go on; the words stay with the run's record.
    $matter = ws_keeper_matter_read($job, $state, array('saw' => ws_keeper_tell_lines($state['answer_args']['saw'] ?? null, (array) pg_ops_alert_recent(WS_KEEPER_TELL_ALERT_DAYS))));
    $told = array('duty' => (string) $duty['key'], 'saw' => array_values($matter['saw']));

    if (db_value("SELECT id FROM ws_ai_requests WHERE assist_job_id = '" . (int) $job['id'] . "' AND status IN ('queued', 'sent', 'running') AND note_text LIKE '" . e(WS_ASSIST_SECOND_MARK) . "%' LIMIT 1")) {
        ws_assist_config_change((int) $job['id'], function ($config) use ($told) {
            return array('keeper_tells' => $told) + $config;
        });

        return null;
    }

    return ws_keeper_yes_told((int) $job['id'], $told, $now);
}

/**
 * The second check of a run's changes ended (from ws_assist_second_keep()):
 * what the run's yes kept goes out, once.
 *
 * @param array $job ws_assist_jobs row
 * @param int   $now
 * @return array|null ws_keeper_tell_now()
 */
function ws_keeper_checked_told($job, $now)
{
    $told = json_decode((string) $job['config'], true)['keeper_tells'] ?? null;

    if (!is_array($told)) {
        return null;
    }

    ws_assist_config_change((int) $job['id'], function ($config) {
        unset($config['keeper_tells']);

        return $config;
    });

    return ws_keeper_yes_told((int) $job['id'], $told, $now);
}

/**
 * A run of a duty failed (from ws_keeper_run_ended()): told once a day a
 * duty and a kind of failure, where the duty tells at once.
 *
 * @param string $key    the duty's
 * @param int    $job_id
 * @param bool   $limit  its own ceiling cut it
 * @param int    $now
 * @return array|null ws_keeper_tell_now()
 */
function ws_keeper_failure_told($key, $job_id, $limit, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');

    if (!ws_keeper_tells(ws_keeper_plan_duty(ws_keeper_permission(ws_site_keeper())['allowed'], $key))) {
        return null;
    }

    $kind = $limit ? 'limit' : (string) (json_decode((string) db_value("SELECT config FROM ws_assist_jobs WHERE id = '" . (int) $job_id . "'"), true)['failed_by'] ?? '');

    return ws_keeper_tell_duty($key, array('saw' => array(array('code' => 'duty_failed', 'about' => $key . ':' . $kind))), $now);
}

/**
 * One matter of a duty by mail, with the trial week's end.
 *
 * @param string $key
 * @param array  $matter tell, saw, did, waits, run
 * @param int    $now
 * @return array ws_keeper_tell_now()
 */
function ws_keeper_tell_duty($key, $matter, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
    $keeper = ws_site_keeper();

    return ws_keeper_tell_now($keeper, array('duty' => $key) + $matter, ws_keeper_permission($keeper)['trial_until'], $now);
}
