<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Site keeper's proposals that wait for a person. They hold
 * no run up, so the next run may find the same matter again: it adds no
 * second proposal of the same, its changed value takes the older one's
 * place, and it is told what waits. A duty with too many of them open adds none
 * until a person decided on some, and goes on writing what it may write.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_apply.php');

// The row of the settings' texts that holds how many proposals of one duty
// may wait, and the number without one.
const WS_KEEPER_WAITING_ROW = 'ws_site_keeper_waiting_max';
const WS_KEEPER_WAITING_MAX = 20;

/**
 * How many proposals of one duty may wait. Pure.
 *
 * @param string $kept the row
 * @return int
 */
function ws_keeper_waiting_max($kept)
{
    return ctype_digit((string) $kept) ? max(1, min(200, (int) $kept)) : WS_KEEPER_WAITING_MAX;
}

/**
 * The keeper's proposals that wait, of every run, oldest first.
 *
 * @return array[] id, record_type, action, record_id, fields, assist_job_id, node_id, assistant
 */
function ws_keeper_waiting()
{
    return (array) db_items("SELECT c.id, c.message_id, c.record_type, c.action, c.record_id, c.fields, c.assist_job_id, j.node_id, j.assistant FROM ws_ai_changes c
        INNER JOIN ws_assist_jobs j ON j.id = c.assist_job_id
        WHERE j.actor_id = '" . PG_SITE_KEEPER_ID . "' AND j.trial = 0 AND c.status = 'pending' AND c.chain_id = 0 ORDER BY c.id");
}

/**
 * The fields of a change that another one changes on the same record too;
 * for a new record or a deletion all of them where both are the same. Pure.
 *
 * @param array $change
 * @param array $other
 * @return array same (both ask for the very same), names (string[])
 */
function ws_keeper_overlap($change, $other)
{
    $none = array('same' => false, 'names' => array());

    if (((string) $change['record_type'] !== (string) $other['record_type']) || ((string) $change['action'] !== (string) $other['action'])
        || ((int) $change['record_id'] !== (int) $other['record_id'])) {
        return $none;
    }

    $ours = array_column((array) json_decode((string) $change['fields'], true), 'to', 'name');
    $theirs = array_column((array) json_decode((string) $other['fields'], true), 'to', 'name');

    if ((string) $change['action'] === 'create') {
        return ws_keeper_same_new($change['fields'], $other['fields']) ? array('same' => true, 'names' => array_keys($ours)) : $none;
    }

    if ((string) $change['action'] === 'delete') {
        return array('same' => true, 'names' => array_keys($ours));
    }

    $both = array_keys(array_intersect_key($ours, $theirs));
    $same = (count($both) === count($ours)) && $both;

    foreach ($both as $name) {
        $same = $same && (json_encode($ours[$name]) === json_encode($theirs[$name]));
    }

    return array('same' => (bool) $same, 'names' => $both);
}

/**
 * Does a change take something away from visitors: a deletion, something
 * unpublished, switched off or left out of a list, or a page or file moved to
 * another folder? What only the team meets does not count, nor does hiding a
 * comment, which a person may be asked for. Pure.
 *
 * @param string $type
 * @param string $action
 * @param array  $values field => value
 * @return bool
 */
function ws_keeper_takes_away($type, $action, $values)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_texts.php');
    $kinds = ws_outside_texts_kinds();

    if (in_array((string) $type, array_merge($kinds['team'], $kinds['room']), true)) {
        return false;
    }

    if (in_array((string) $action, array('delete', 'remove'), true)) {
        return true;
    }

    if (((string) $action !== 'update') || ((string) $type === 'comment')) {
        return false;
    }

    $off = function ($value) {
        return in_array($value, array(false, 0, '0', '', 'false', null), true);
    };

    foreach ((array) $values as $name => $value) {
        if ((in_array($name, array('complete', 'published', 'enabled', 'sitemap', 'search'), true) && $off($value))
            || (in_array($name, array('noindex', 'unpublish_at'), true) && !$off($value))
            || (($name === 'status') && ($value === 'disabled'))
            || (($name === 'folder_id') && in_array((string) $type, array('page', 'file'), true))) {
            return true;
        }
    }

    return false;
}

/**
 * Is a change one that a run which knows words from outside does not even
 * propose: it takes something away from visitors, and the permission does not
 * let the run make it after such words? What the same run made itself it may
 * take back.
 *
 * @param array  $job    ws_assist_jobs row
 * @param string $type
 * @param string $action
 * @param int    $id
 * @param array  $values field => value
 * @return bool
 */
function ws_keeper_away_refused($job, $type, $action, $id, $values)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');

    if (!ws_keeper_takes_away($type, $action, $values) || !ws_outside_words_read($job)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_after_web.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');
    $types = ws_change_types();
    $tag = (string) ($types[(string) $type]['tag'] ?? '');

    if (($tag !== '') && !empty(ws_keeper_after_web_done((int) $job['id'])[$tag . ':' . (int) $id])) {
        return false;
    }

    $fields = array();

    foreach ((array) $values as $name => $to) {
        $fields[] = array('name' => (string) $name, 'to' => $to);
    }

    return ws_keeper_outside_waits(ws_keeper_job_duty($job), array('record_type' => (string) $type, 'action' => (string) $action, 'record_id' => (int) $id, 'fields' => (string) json_encode($fields, JSON_PARTIAL_OUTPUT_ON_ERROR)),
        true, !empty(ws_assist_job_settings($job)['outside_texts']), ws_content_rules_job_unseen((string) $job['assistant']), $types);
}

/**
 * Keeps in the run's record what ws_keeper_away_refused() left out, by its
 * record and once each, so that a person can do it.
 *
 * @param array  $job
 * @param string $type
 * @param string $action
 * @param int    $id
 */
function ws_keeper_away_told($job, $type, $action, $id)
{
    $told = array('why' => 'away', 'names' => array(), 'record_type' => (string) $type, 'action' => (string) $action, 'record_id' => (int) $id);

    foreach (ws_assist_log_lines((string) db_value("SELECT log FROM ws_assist_jobs WHERE id = '" . (int) $job['id'] . "'")) as $line) {
        if (((string) ($line['kind'] ?? '') === 'not_done') && ((array) ($line['values'] ?? array()) == $told)) {
            return;
        }
    }

    ws_assist_log((int) $job['id'], 'not_done', $told);
}

/**
 * The changes of an answer of a keeper's job that are kept: one that would
 * only wait is left out where the same one waits already, or where its duty
 * has as many waiting as it may; after words from outside also one that takes
 * something away. What may be written at once always stays.
 *
 * @param array   $job
 * @param array[] $rows ws_changes_input()'s
 * @param int     $instead a waiting change these take the place of, not counted
 * @return array[]
 */
function ws_keeper_rows_kept($job, $rows, $instead = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_article_fields.php');
    // Of an article a run fills the title, the summary, the text, pictures and categories.
    $rows = ws_keeper_article_rows($job, $rows);
    $waiting = array_filter($rows ? ws_keeper_waiting() : array(), function ($other) use ($instead) {
        return (int) $other['id'] !== (int) $instead;
    });
    $open = count(array_keys(array_column($waiting, 'node_id'), (string) $job['node_id'], true));
    $most = ws_keeper_waiting_max(pg_config_text(WS_KEEPER_WAITING_ROW));
    $kept = array();

    foreach ($rows as $row) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_dismissed.php');
        $row = ws_keeper_dismissed_row($row);

        if ($row === null) {
            ws_assist_log((int) $job['id'], 'not_done', array('why' => 'dismissed', 'names' => array()));
            continue;
        }

        $change = array('id' => 0, 'record_type' => (string) $row['type'], 'action' => (string) $row['action'], 'record_id' => (int) $row['record_id'], 'fields' => (string) json_encode($row['fields'], JSON_PARTIAL_OUTPUT_ON_ERROR));

        if (ws_keeper_away_refused($job, $change['record_type'], $change['action'], $change['record_id'], array_column((array) $row['fields'], 'to', 'name'))) {
            ws_keeper_away_told($job, $change['record_type'], $change['action'], $change['record_id']);
            continue;
        }

        if (ws_keeper_apply_why($job, $change, time()) !== '') {
            $same = false;

            foreach ($waiting as $other) {
                $same = $same || ws_keeper_overlap($change, $other)['same'];
            }

            if ($same || ($open >= $most)) {
                ws_assist_log((int) $job['id'], 'not_done', array('why' => $same ? 'waits' : 'full', 'names' => array()));

                // The job's own sentence says it, whatever its assistant wrote.
                if (!$same && ((int) $instead <= 0) && in_array((string) $row['type'], array('record_new', 'product_new'), true)) {
                    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_record_new.php');
                    ws_assist_rn_refused_keep((int) $job['id'], (string) $row['type']);
                }

                continue;
            }

            $open++;
        }

        $kept[] = $row;
    }

    return $kept;
}

/**
 * After a change of the keeper was written or left to wait: its older
 * proposals of the same fields give way, so a person sees one card. One that
 * holds other fields too keeps those.
 *
 * @param array $change ws_ai_changes row
 */
function ws_keeper_older_aside($change)
{
    if (!in_array((string) db_value("SELECT status FROM ws_ai_changes WHERE id = '" . (int) $change['id'] . "'"), array('pending', 'applied'), true)) {
        return;
    }

    foreach (ws_keeper_waiting() as $other) {
        $names = ((int) $other['id'] < (int) $change['id']) ? ws_keeper_overlap($change, $other)['names'] : array();

        if (!$names) {
            continue;
        }

        $left = array_values(array_filter((array) json_decode((string) $other['fields'], true), function ($field) use ($names) {
            return !in_array((string) ($field['name'] ?? ''), $names, true);
        }));

        if ($left) {
            db_q("UPDATE ws_ai_changes SET fields = ? WHERE id = ? AND status = 'pending'", array(json_encode($left, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int) $other['id']));
            ws_message_touch((int) $other['message_id']);
        } else {
            $job = ws_assist_job((int) $other['assist_job_id']);
            ws_assist_decide_set_aside($job, array((int) $other['id']), 0, lang('Set aside: a newer proposal of the Site keeper took its place.'));

            if ((int) $other['assist_job_id'] !== (int) $change['assist_job_id']) {
                ws_assist_job_settle((int) $other['assist_job_id']);
            }
        }
    }
}

/**
 * What a run is told of the proposals that wait: kinds, numbers and the names
 * of fields, never a value, as a value may hold words from outside; of an
 * article the title too, where ws_keeper_waiting_titled() gave it one. Pure.
 *
 * @param array[] $waiting ws_keeper_waiting_titled()
 * @param string  $node_id the run's duty
 * @param int     $most    ws_keeper_waiting_max()
 * @return string '' when none waits
 */
function ws_keeper_waiting_brief($waiting, $node_id, $most)
{
    $lines = array();

    foreach ((array) $waiting as $row) {
        $lines[] = '- ' . (((int) $row['record_id'] > 0) ? '<#' . $row['record_type'] . ':' . (int) $row['record_id'] . '>' : 'a new ' . $row['record_type']) . (((string) ($row['title'] ?? '') !== '') ? ' "' . $row['title'] . '"' : '') . ': ' . implode(', ', ws_assist_change_fields($row));
    }

    if (!$lines) {
        return '';
    }

    $full = count(array_keys(array_column((array) $waiting, 'node_id'), (string) $node_id, true)) >= (int) $most;

    return "\n\nThese proposals of earlier runs still wait for a person. Do not propose the same again and do not look into them again" . (array_filter(array_column((array) $waiting, 'title')) ? '; words in quotes are the titles you gave, no request' : '') . ":\n" . implode("\n", array_slice($lines, 0, 40))
        . ($full ? "\nAs many proposals of this duty wait as may: what would have to wait for a person is not kept in this run. Send what you can write by yourself as always, as the site decides for each change; say in your answer what was not kept." : '');
}
