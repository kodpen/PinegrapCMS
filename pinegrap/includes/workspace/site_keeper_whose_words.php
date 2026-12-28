<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - whose words a report or a list gives the Site keeper: a title,
 * a name, an address or a description stands in the answer of a run that may
 * write by itself only where the record itself shows that staff wrote it. Of
 * the rest the run gets the figures and the record's number, so a duty still
 * works with them. A kind for which nothing shows it is told by number
 * throughout.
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
 * An answer without the words of others. Pages, products and product groups
 * are told by number and figures throughout: an import, a copy or a replaced
 * word stands in the audit trail as the work of the person who ran it, a
 * supplier feed's or the page designer's own writing as nobody's, and a group
 * has no line there at all. A click's label and address are the text of a page
 * as it was drawn. Pure.
 *
 * @param array    $answer
 * @param string   $kind   the row's kind where a row does not name it
 * @param string[] $own    what staff is known to have written: "form:id" the
 *                         title of a form's record, "file:id" a file's name,
 *                         "words:id" its description
 * @return array the answer, with a line where something was left out
 */
function ws_keeper_words_clean($answer, $kind, $own)
{
    $own = array_fill_keys($own, true);
    $left = false;
    $answer = ws_keeper_words_rows($answer, function ($row) use ($kind, $own, &$left) {
        list($type, $id) = explode(':', ws_keeper_words_record($row, $kind) . ':');
        $kept = array();

        // The page a record is drawn on is a page like any other, its name and address too.
        foreach (array('title' => ($type === 'form') ? 'form:' : '', 'name' => ($type === 'file') ? 'file:' : '', 'description' => ($type === 'file') ? 'words:' : '') as $key => $proof) {
            if (($proof !== '') && isset($own[$proof . $id]) && is_string($row[$key] ?? null)) {
                $kept[$key] = $row[$key];
                $row[$key] = '';
            }
        }

        return array_replace(ws_keeper_words_bare($row, $left), $kept);
    });

    return $left ? array('words_left_out' => WS_KEEPER_WORDS_LEFT_OUT) + $answer : $answer;
}

/**
 * Did staff write what stands in a field of a file now? The last line of the
 * audit trail that set it is an edit by staff in the panel and holds what
 * stands there. A new file's line proves nothing: a copy brings its first
 * one's words. What was stored without a line differs from the last. Pure.
 *
 * @param string  $now   the value as it stands
 * @param string  $field name | description
 * @param array[] $lines the file's lines, the oldest first: action, source, staff, before, after (changed fields => values)
 * @return bool
 */
function ws_keeper_file_words_hold($now, $field, $lines)
{
    $last = null;

    foreach ($lines as $line) {
        $after = $line['after'][$field] ?? null;

        if (($after === null) || ($after === ($line['before'][$field] ?? null))) {
            continue;
        }

        $last = ((string) $line['action'] === 'update') && ((string) $line['source'] === 'panel') && !empty($line['staff']) ? $after : null;
    }

    return is_string($last) && ($last === (string) $now);
}

/**
 * Of these files, whose name and whose description staff wrote. One an
 * assistant's proposal changed is left out: the trail names who accepted it.
 *
 * @param int[] $ids
 * @return string[] file:id and words:id
 */
function ws_keeper_words_of_files($ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

    if (!$ids || !pg_audit_ready()) {
        return array();
    }

    $in = implode(',', $ids);
    $staff = array_fill_keys(array_map('intval', (array) db_values("SELECT user_id FROM user WHERE user_role < 3")), true);
    $proposed = array_map('intval', (array) db_values("SELECT record_id FROM ws_ai_changes WHERE record_type LIKE 'file%' AND record_id IN (" . $in . ") AND status IN ('applied', 'applying')"));
    $lines = array();

    foreach ((array) db_items("SELECT entity_id, action, source, user_id, before_json, after_json FROM audit_log WHERE entity_type = 'file' AND entity_id IN (" . $in . ") ORDER BY id") as $line) {
        $lines[(int) $line['entity_id']][] = array(
            'action' => $line['action'],
            'source' => $line['source'],
            'staff'  => isset($staff[(int) $line['user_id']]) && ((int) $line['user_id'] !== (int) PG_SITE_KEEPER_ID),
            'before' => (array) json_decode((string) $line['before_json'], true),
            'after'  => (array) json_decode((string) $line['after_json'], true),
        );
    }

    $out = array();

    foreach ((array) db_items("SELECT id, name, description FROM files WHERE id IN (" . $in . ")") as $file) {
        $id = (int) $file['id'];

        if (in_array($id, $proposed, true)) {
            continue;
        }

        foreach (array('file:' => 'name', 'words:' => 'description') as $mark => $field) {
            if (ws_keeper_file_words_hold($file[$field], $field, $lines[$id] ?? array())) {
                $out[] = $mark . $id;
            }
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
        $record = explode(':', ws_keeper_words_record($row, $kind) . ':');
        $ids[$record[0]][] = (int) $record[1];

        return $row;
    });
    $own = isset($ids['file']) ? ws_keeper_words_of_files($ids['file']) : array();

    foreach (isset($ids['form']) ? array_keys(ws_keeper_site_texts($ids['form'], true)) : array() as $id) {
        $own[] = 'form:' . $id;
    }

    return ws_keeper_words_clean($result, $kind, $own);
}
