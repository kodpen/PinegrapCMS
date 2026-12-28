<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - whose words a report or a list gives the Site keeper: a title,
 * a name, an address or a description stands in the answer of a run that may
 * write by itself only where staff, or a run of the keeper that knew nothing
 * from outside, wrote it. Of the rest the run gets the figures and the
 * record's number, so a duty still works with them. What cannot be proved is
 * not told.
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

define('WS_KEEPER_WORDS_LEFT_OUT', 'Titles, names and descriptions the site\'s own people did not write, or of which that cannot be told, are left out; the record\'s number stands.');

/**
 * The answers looked through: tool => kind => the rows' lists and what a row
 * is about. Pure.
 *
 * @return array tool => kind => row kind, '' where the row names it
 */
function ws_keeper_words_looked()
{
    return array(
        'read_report' => array('top_content' => '', 'page_clicks' => 'page', 'page' => '', 'vitals' => '', 'seo_issues' => ''),
        'read_site'   => array('pages' => 'page', 'products' => 'product', 'products_picture_no_text' => 'product', 'inventory' => 'product', 'product_groups' => 'product_group', 'files' => 'file', 'artifacts' => 'file'),
    );
}

/**
 * The record a row is about, '' for one that names none. Pure.
 *
 * @param array  $row
 * @param string $kind the kind of a row that does not name its own
 * @return string kind:id
 */
function ws_keeper_words_record($row, $kind)
{
    if ((int) ($row['record_id'] ?? 0) > 0) {
        return 'form:' . (int) $row['record_id'];
    }

    if (!empty($row['item_type'])) {
        return $row['item_type'] . ':' . (int) ($row['item_id'] ?? 0);
    }

    if (!empty($row['entity_type'])) {
        return $row['entity_type'] . ':' . (int) ($row['entity_id'] ?? 0);
    }

    // A stock line names its product and has a number of its own.
    if (($kind === 'product') && ((int) ($row['product_id'] ?? 0) > 0)) {
        return 'product:' . (int) $row['product_id'];
    }

    $id = (int) ($row['page_id'] ?? 0);

    return ($id > 0) ? 'page:' . $id : (((int) ($row['id'] ?? 0) > 0) && ($kind !== '') ? $kind . ':' . (int) $row['id'] : '');
}

/**
 * An answer with each of its rows changed, wherever its lists stand; the
 * answer about one record is a row itself. Pure.
 *
 * @param array    $value
 * @param callable $change row => row
 * @param bool     $top    it is the answer itself
 * @return array
 */
function ws_keeper_words_rows($value, $change, $top = true)
{
    if ($top && ((int) ($value['id'] ?? 0) > 0)) {
        return $change($value);
    }

    foreach ($value as $key => $one) {
        if (is_array($one)) {
            $row = !isset($one[0]) && (is_int($key) || ($key === 'page') || ((int) ($one['id'] ?? 0) > 0));
            $value[$key] = $row ? $change($one) : ws_keeper_words_rows($one, $change, false);
        }
    }

    return $value;
}

/**
 * A row without its words: its figures stand, and the few values that are the
 * software's own codes and dates. Pure.
 *
 * @param array $row
 * @param bool  $left set where something was left out, by reference
 * @return array
 */
function ws_keeper_words_bare($row, &$left)
{
    $codes = array('tag', 'item_type', 'entity_type', 'code', 'severity', 'source', 'area', 'role', 'kind', 'date', 'day', 'month', 'from', 'to', 'type', 'price', 'updated_at', 'uploaded_at', 'canvas_url', 'artifact_kind');

    foreach ($row as $key => $value) {
        if (is_array($value)) {
            $row[$key] = ws_keeper_words_bare($value, $left);
        } elseif (is_string($value) && ($value !== '') && !is_numeric($value) && !in_array($key, $codes, true)) {
            unset($row[$key]);
            $left = true;
        }
    }

    return $row;
}

/**
 * An answer without the words of others. A click's label and address are the
 * text of a page as it was drawn, a visitor's too, so they are never told.
 * Pure.
 *
 * @param array    $answer
 * @param string   $kind   the row's kind where a row does not name it
 * @param string[] $own    records whose words are staff's: "kind:id"; for a
 *                         file "file:id" its name and "words:id" its description
 * @return array the answer, with a line where something was left out
 */
function ws_keeper_words_clean($answer, $kind, $own)
{
    $own = array_fill_keys($own, true);
    $left = false;
    $answer = ws_keeper_words_rows($answer, function ($row) use ($kind, $own, &$left) {
        $record = ws_keeper_words_record($row, $kind);

        if (!isset($own[$record])) {
            return ws_keeper_words_bare($row, $left);
        }

        foreach (array('elements', 'trouble', 'top') as $list) {
            if (isset($row[$list]) && is_array($row[$list])) {
                $row[$list] = ws_keeper_words_bare($row[$list], $left);
            }
        }

        $gone = array();

        // The page a proved record is drawn on may have a name of another hand.
        if ((strpos($record, 'page:') !== 0) && ((int) ($row['page_id'] ?? 0) > 0) && !isset($own['page:' . (int) $row['page_id']])) {
            $gone = array('page_name', 'label', 'url', 'path');
        }

        if ((strpos($record, 'file:') === 0) && !isset($own['words:' . substr($record, 5)])) {
            $gone = array('description');
        }

        foreach ($gone as $key) {
            $left = $left || ((string) ($row[$key] ?? '') !== '');
            unset($row[$key]);
        }

        return $row;
    });

    return $left ? array('words_left_out' => WS_KEEPER_WORDS_LEFT_OUT) + $answer : $answer;
}

/**
 * Did staff write a file's description? Only the audit trail can say: every
 * line that set one is staff's own in the panel, and the last holds what
 * stands there now. A photo service's words are stored without a line, so the
 * two differ. Pure.
 *
 * @param string  $now   the description as it stands
 * @param array[] $lines the file's lines, the oldest first: source, staff, before, after (descriptions, null where the line has none)
 * @return bool
 */
function ws_keeper_file_words_hold($now, $lines)
{
    if (trim((string) $now) === '') {
        return true;
    }

    $last = null;

    foreach ($lines as $line) {
        if (($line['after'] === null) || ((string) $line['after'] === (string) $line['before'])) {
            continue;
        }

        $last = ((string) $line['source'] === 'panel') && !empty($line['staff']) ? (string) $line['after'] : null;
    }

    return ($last !== null) && ($last === (string) $now);
}

/**
 * Of these pages, products or groups, those whose words only staff or a clean
 * run of the keeper wrote: no application, import, feed or member, and no
 * assistant that knew words from outside, in the audit trail, the importer's
 * list or the journal.
 *
 * @param string $kind page | product | product_group
 * @param int[]  $ids
 * @return int[]
 */
function ws_keeper_words_of_staff($kind, $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

    if (!$ids) {
        return array();
    }

    // Without the trail nothing tells an application's hand from staff's.
    if (!pg_audit_ready()) {
        return array();
    }

    $in = implode(',', $ids);
    $other = array();
    $made = array();
    $types = array(
        'page'          => array('page', 'page_new', 'page_text', 'page_publish'),
        'product'       => array('product', 'stock'),
        'product_group' => array('product_group', 'variant_set'),
    )[$kind];
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');

    foreach ((array) db_items("SELECT record_id, record_type, action, assist_job_id FROM ws_ai_changes
        WHERE record_type IN ('" . implode("','", $types) . "') AND record_id IN (" . $in . ") AND status IN ('applied', 'applying')") as $entry) {
        $job = ((int) $entry['assist_job_id'] > 0) ? ws_assist_job((int) $entry['assist_job_id']) : null;

        if (!$job || !ws_keeper_job_is($job) || !empty($job['trial']) || ws_outside_words_read($job)) {
            $other[(int) $entry['record_id']] = true;
        } elseif ((string) $entry['action'] === 'create') {
            $made[(int) $entry['record_id']] = true;
        }
    }

    foreach ((array) db_items("SELECT DISTINCT entity_id, source, action FROM audit_log WHERE entity_type = '" . $kind . "' AND entity_id IN (" . $in . ")
        AND (source = 'api' OR (action = 'create' AND source <> 'panel')
            OR (source = 'panel' AND user_id > 0 AND user_id <> '" . PG_SITE_KEEPER_ID . "' AND user_id NOT IN (SELECT user_id FROM user WHERE user_role < 3)))") as $line) {
        // What the keeper itself made stands in the trail as a job's.
        if (((string) $line['source'] !== 'job') || !isset($made[(int) $line['entity_id']])) {
            $other[(int) $line['entity_id']] = true;
        }
    }

    if (in_array($kind, array('page', 'product'), true) && pg_schema_has('import_items', 'kind')) {
        $other += array_fill_keys(array_map('intval', (array) db_values("SELECT item_id FROM import_items WHERE kind = '" . $kind . "' AND item_id IN (" . $in . ")")), true);
    }

    return array_values(array_diff($ids, array_keys($other)));
}

/**
 * Of these files, whose name and whose description staff gave.
 *
 * @param int[] $ids
 * @return string[] file:id and words:id
 */
function ws_keeper_words_of_files($ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

    if (!$ids) {
        return array();
    }

    $in = implode(',', $ids);
    $staff = array_fill_keys(array_map('intval', (array) db_values("SELECT user_id FROM user WHERE user_role < 3")), true);
    $brought = pg_schema_has('import_items', 'kind') ? array_fill_keys(array_map('intval', (array) db_values("SELECT item_id FROM import_items WHERE kind = 'file' AND item_id IN (" . $in . ")")), true) : array();
    $lines = array();

    foreach (pg_audit_ready() ? (array) db_items("SELECT entity_id, source, user_id, before_json, after_json FROM audit_log WHERE entity_type = 'file' AND entity_id IN (" . $in . ") ORDER BY id") : array() as $line) {
        $after = (array) json_decode((string) $line['after_json'], true);
        $lines[(int) $line['entity_id']][] = array(
            'source' => $line['source'],
            'staff'  => isset($staff[(int) $line['user_id']]),
            'before' => ((array) json_decode((string) $line['before_json'], true))['description'] ?? '',
            'after'  => array_key_exists('description', $after) ? (string) $after['description'] : null,
        );
    }

    $out = array();

    foreach ((array) db_items("SELECT id, user, attachment, description FROM files WHERE id IN (" . $in . ")") as $file) {
        $id = (int) $file['id'];

        // A form's upload, a member's or an application's file.
        if (((int) $file['attachment'] !== 0) || !isset($staff[(int) $file['user']]) || isset($brought[$id])
            || in_array('api', array_column($lines[$id] ?? array(), 'source'), true)) {
            continue;
        }

        $out[] = 'file:' . $id;

        if (ws_keeper_file_words_hold($file['description'], $lines[$id] ?? array())) {
            $out[] = 'words:' . $id;
        }
    }

    return $out;
}

/**
 * The answer as a run of the Site keeper is given it. Only a run that may
 * still write by itself is narrowed: any other waits for a person.
 *
 * @param array  $job
 * @param string $name
 * @param array  $args
 * @param array  $result
 * @return array
 */
function ws_keeper_words_given($job, $name, $args, $result)
{
    $word = $args[($name === 'read_report') ? 'report' : 'kind'] ?? '';
    $kind = ws_keeper_words_looked()[(string) $name][is_scalar($word) ? strtolower(trim((string) $word)) : ''] ?? null;

    if ($kind === null) {
        return $result;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_site_text.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_after_web.php');

    if (!ws_keeper_run_clean($job) && !ws_keeper_after_web_open($job)) {
        return $result;
    }

    $ids = array();
    // The records the answer names, by kind.
    ws_keeper_words_rows($result, function ($row) use ($kind, &$ids) {
        foreach (array(ws_keeper_words_record($row, $kind), 'page:' . (int) ($row['page_id'] ?? 0)) as $record) {
            if ((int) substr((string) strrchr($record, ':'), 1) > 0) {
                $ids[explode(':', $record)[0]][] = (int) substr(strrchr($record, ':'), 1);
            }
        }

        return $row;
    });
    $own = array();

    foreach ($ids as $type => $of) {
        if ($type === 'file') {
            $own = array_merge($own, ws_keeper_words_of_files($of));
        } elseif (in_array($type, array('form', 'page', 'product', 'product_group'), true)) {
            foreach (($type === 'form') ? array_keys(ws_keeper_site_texts($of, true)) : ws_keeper_words_of_staff($type, $of) as $id) {
                $own[] = $type . ':' . $id;
            }
        }
    }

    return ws_keeper_words_clean($result, $kind, $own);
}
