<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a person's "Dismiss" of a proposal means to the Site
 * keeper: a line on the duty's page (site_keeper_lesson.php), the field is
 * only proposed from then on until a person applies one of its proposals for
 * it, the value turned down is not proposed again, and the subject of an
 * article turned down is not written on again. An administrator who deletes
 * the line lets it go on. A card that nobody answered, or that the end of its
 * run or a newer one closed, is no "no".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_lesson.php');

/** Decided proposals of one record, and articles turned down, that are read. */
define('WS_KEEPER_DISMISSED_BACK', 200);

/**
 * A person set proposals aside (from ws_change_dismiss() and
 * ws_assist_decide_set_aside()): a keeper's run learns of it.
 *
 * @param int   $by  the person
 * @param int[] $ids ws_ai_changes; a page design's is negative (assist_design.php)
 * @param int   $now
 */
function ws_keeper_dismissed_told($by, $ids, $now)
{
    if (((int) $by <= 0) || pg_user_id_is_keeper($by)) {
        return;
    }

    $ids = array_map('intval', (array) $ids);
    $designs = array_filter($ids, function ($id) {
        return $id < 0;
    });
    $ids = array_diff($ids, $designs, array(0));

    foreach ($designs ? (array) db_items("SELECT p.page_id AS record_id, r.assist_job_id FROM design_proposals p JOIN ws_ai_requests r ON r.id = p.request_id
        WHERE p.id IN (" . implode(',', array_map('abs', $designs)) . ") AND p.status = 'dismissed' AND p.decided_by = '" . (int) $by . "' ORDER BY p.id") : array() as $design) {
        ws_keeper_lesson(array('id' => (int) $by), $design + array('record_type' => 'page_design', 'action' => 'update'), $now, true);
    }

    foreach (!$ids ? array() : (array) db_items("SELECT * FROM ws_ai_changes WHERE id IN (" . implode(',', $ids) . ") AND requested_by = '" . PG_SITE_KEEPER_ID . "'
        AND status = 'dismissed' AND decided_by = '" . (int) $by . "' ORDER BY id") as $change) {
        ws_keeper_lesson(array('id' => (int) $by), $change, $now, true);
    }
}

/**
 * The proposals turned down that still count: those whose line an
 * administrator has not deleted. Pure.
 *
 * @param array[] $lines ws_keeper_line()
 * @return array job:type.action => true
 */
function ws_keeper_dismissed_stand($lines)
{
    $out = array();

    foreach ((array) $lines as $line) {
        if (($line['kind'] === 'lesson') && !empty($line['no'])) {
            $out[$line['job'] . ':' . $line['about']] = true;
        }
    }

    return $out;
}

/**
 * What a change writes, as it is compared: its fields, or '' for a deletion
 * as a whole. Of a field that holds a whole set (a form's answers, prices by
 * market) each entry that differs stands for itself, without those the site
 * filled in at a publication. Pure.
 *
 * @param array $change record_type, action, fields (the list, or its JSON)
 * @return array name => value as text
 */
function ws_keeper_dismissed_values($change)
{
    if ((string) $change['action'] === 'delete') {
        return array('' => '');
    }

    $text = function ($value) {
        return is_scalar($value) ? trim((string) $value) : (string) json_encode($value);
    };
    $out = array();

    foreach (ws_keeper_dismissed_fields($change) as $field) {
        $name = (string) ($field['name'] ?? '');

        // The site works it out from the rhythm.
        if ((string) ($change['record_type'] ?? '') . '.' . $name === 'keeper_rhythm.cost') {
            continue;
        }

        if (!ws_keeper_dismissed_is_set($field)) {
            $out[$name] = $text($field['to'] ?? null);
            continue;
        }

        foreach (array_diff_key($field['to'], array_flip(array_map('strval', (array) ($field['filled'] ?? array())))) as $key => $value) {
            if (!array_key_exists($key, $field['from']) || ($text($value) !== $text($field['from'][$key]))) {
                $out[$name . ':' . $key] = $text($value);
            }
        }
    }

    return $out;
}

/** The fields of a change, given as their list or its JSON. Pure. */
function ws_keeper_dismissed_fields($change)
{
    return (array) (is_array($change['fields']) ? $change['fields'] : json_decode((string) $change['fields'], true));
}

/** Whether a field holds a set by name, before and after. Pure. */
function ws_keeper_dismissed_is_set($field)
{
    return is_array($field['from'] ?? null) && is_array($field['to'] ?? null) && (array_values($field['to']) !== $field['to']);
}

/**
 * The values people turned down for the fields of a record, back to the last
 * proposal a person applied there. Pure.
 *
 * @param string  $action
 * @param array[] $rows   what people decided there, newest first: action, record_type, status, fields, assist_job_id
 * @param array   $stand  ws_keeper_dismissed_stand()
 * @return array name => values as text
 */
function ws_keeper_dismissed_of($action, $rows, $stand)
{
    $out = array();
    $freed = array();

    foreach ((array) $rows as $row) {
        if ((string) $row['action'] !== (string) $action) {
            continue;
        }

        $stands = isset($stand[(int) $row['assist_job_id'] . ':' . $row['record_type'] . '.' . $row['action']]);

        foreach (ws_keeper_dismissed_values($row) as $name => $value) {
            if ((string) $row['status'] === 'applied') {
                $freed[$name] = true;
            } elseif ($stands && !isset($freed[$name])) {
                $out[$name][] = $value;
            }
        }
    }

    return $out;
}

/**
 * The same for the record of a change, read now.
 *
 * @param array $change record_type, action, record_id
 * @return array name => values as text
 */
function ws_keeper_dismissed_there($change)
{
    $keeper = ws_site_keeper();
    $stand = ((int) $change['record_id'] > 0) ? ws_keeper_dismissed_stand(ws_keeper_lines($keeper)) : array();

    return !$stand ? array() : ws_keeper_dismissed_of((string) $change['action'], (array) db_items("SELECT record_type, action, fields, status, assist_job_id FROM ws_ai_changes
        WHERE record_type = '" . e((string) $change['record_type']) . "' AND record_id = '" . (int) $change['record_id'] . "' AND requested_by = '" . PG_SITE_KEEPER_ID . "'
            AND status IN ('applied', 'dismissed') AND decided_by > 0 AND decided_by <> '" . PG_SITE_KEEPER_ID . "'
        ORDER BY decided_at DESC, id DESC LIMIT " . WS_KEEPER_DISMISSED_BACK), $stand);
}

/**
 * Whether a person turned down what the keeper proposed for a field of this
 * change, so that it is not written without one.
 *
 * @param array $change ws_ai_changes row
 * @return bool
 */
function ws_keeper_dismissed_holds($change)
{
    return (bool) array_intersect_key(ws_keeper_dismissed_values($change), ws_keeper_dismissed_there($change));
}

/**
 * The fields of a change without those that would bring back a value a person
 * turned down; an entry of a set stays as it is. None where nothing is left
 * but what the site fills in. Pure.
 *
 * @param array $change  action, fields (the list, or its JSON)
 * @param array $refused ws_keeper_dismissed_there()
 * @return array[] fields
 */
function ws_keeper_dismissed_left($change, $refused)
{
    $values = ws_keeper_dismissed_values($change);
    $again = function ($name) use ($values, $refused) {
        return in_array($values[$name] ?? null, $refused[$name] ?? array(), true);
    };

    if ((string) $change['action'] === 'delete') {
        return $again('') ? array() : ws_keeper_dismissed_fields($change);
    }

    $left = array();

    foreach (ws_keeper_dismissed_fields($change) as $field) {
        $name = (string) ($field['name'] ?? '');

        if (ws_keeper_dismissed_is_set($field)) {
            foreach (array_keys($field['to']) as $key) {
                if ($again($name . ':' . $key)) {
                    $was = array_key_exists($key, $field['from']) ? array($key => $field['from'][$key]) : array();
                    $field['to'] = $was ? array_replace($field['to'], $was) : array_diff_key($field['to'], array($key => true));
                }
            }
        } elseif ($again($name)) {
            continue;
        }

        $left[] = $field;
    }

    return ws_keeper_dismissed_values(array('fields' => $left) + $change) ? $left : array();
}

/**
 * A proposal of a run as it may be made: without the values turned down
 * before, null where nothing of it is left. A new record is turned down as a
 * whole.
 *
 * @param array $row a row of ws_changes_input()
 * @return array|null
 */
function ws_keeper_dismissed_row($row)
{
    $change = array('record_type' => (string) $row['type'], 'action' => (string) $row['action'], 'record_id' => (int) $row['record_id'], 'fields' => (string) json_encode($row['fields'], JSON_PARTIAL_OUTPUT_ON_ERROR));

    if ($change['action'] === 'create') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_apply.php');

        foreach (ws_keeper_dismissed_new(array($change['record_type'])) as $other) {
            if (ws_keeper_same_new($change['fields'], (string) $other['fields'])) {
                return null;
            }
        }

        return $row;
    }

    $refused = ws_keeper_dismissed_there($change);

    if (!array_intersect_key(ws_keeper_dismissed_values($change), $refused)) {
        return $row;
    }

    if ($change['action'] === 'delete') {
        return isset($refused['']) ? null : $row;
    }

    $row['fields'] = ws_keeper_dismissed_left(array('fields' => (array) $row['fields']) + $change, $refused);

    return $row['fields'] ? $row : null;
}

/**
 * What a person turned down of the keeper's designs of a page since they last
 * applied one there.
 *
 * @param int $page_id
 * @return string[] their operations (design_proposals.ops), none where no "no" stands
 */
function ws_keeper_dismissed_designs($page_id)
{
    $stand = ws_keeper_dismissed_stand(ws_keeper_lines(ws_site_keeper()));
    $out = array();

    foreach (!$stand ? array() : (array) db_items("SELECT p.status, p.ops, r.assist_job_id FROM design_proposals p JOIN ws_ai_requests r ON r.id = p.request_id JOIN ws_assist_jobs j ON j.id = r.assist_job_id
        WHERE p.page_id = '" . (int) $page_id . "' AND j.actor_id = '" . PG_SITE_KEEPER_ID . "' AND p.status IN ('applied', 'dismissed') AND p.decided_by > 0 AND p.decided_by <> '" . PG_SITE_KEEPER_ID . "'
        ORDER BY p.decided_at DESC, p.id DESC LIMIT " . WS_KEEPER_DISMISSED_BACK) as $row) {
        if ((string) $row['status'] === 'applied') {
            break;
        }

        if (isset($stand[(int) $row['assist_job_id'] . ':page_design.update'])) {
            $out[] = (string) $row['ops'];
        }
    }

    return $out;
}

/**
 * The new records of some kinds that people turned down, the newest first.
 *
 * @param string[] $types
 * @return array[] record_type, record_id, status, fields, assist_job_id
 */
function ws_keeper_dismissed_new($types)
{
    $stand = ws_keeper_dismissed_stand(ws_keeper_lines(ws_site_keeper()));

    return !$stand ? array() : array_values(array_filter((array) db_items("SELECT record_type, action, record_id, status, fields, assist_job_id FROM ws_ai_changes
        WHERE requested_by = '" . PG_SITE_KEEPER_ID . "' AND action = 'create' AND record_type IN ('" . implode("','", array_map('e', $types)) . "')
            AND status = 'dismissed' AND decided_by > 0 AND decided_by <> '" . PG_SITE_KEEPER_ID . "'
        ORDER BY id DESC LIMIT " . WS_KEEPER_DISMISSED_BACK), function ($row) use ($stand) {
            return isset($stand[(int) $row['assist_job_id'] . ':' . $row['record_type'] . '.create']);
        }));
}

/**
 * The refusal of a new article or page on a subject a person turned down,
 * with its line in the run's log; '' for any other call.
 *
 * @param array  $job
 * @param string $name
 * @param array  $args
 * @return string what the assistant is told
 */
function ws_keeper_dismissed_twin_refused($job, $name, $args)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_twins.php');
    $new = ws_keeper_article_new($name, $args);

    if (!$new) {
        return '';
    }

    $words = ws_keeper_article_words($new['home'], $new['values']);
    $there = ws_keeper_nearest_same($words['title'], $words['text'], array_map(function ($row) {
        return ws_keeper_change_words($row) + $row;
    }, ws_keeper_dismissed_new(array('record_new', 'page_new'))));

    if (!$there) {
        return '';
    }

    ws_assist_log((int) $job['id'], 'refused', array('why' => 'dismissed_twin', 'what' => ''));

    return 'Not written: a person turned down what an earlier run of yours proposed on this subject. Choose another subject.';
}
