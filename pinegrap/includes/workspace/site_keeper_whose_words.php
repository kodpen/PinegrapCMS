<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - whose words a run of the Site keeper that may write by itself is
 * given. A page, a product, a group, a file or an offer known to come from another hand
 * (an application, a visitor, an import, a supplier's feed) is told by its
 * number and figures in a report or a list, and a run that opens one knows
 * words from outside from then on. One of which nothing is known counts as the
 * site's own.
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

define('WS_KEEPER_WORDS_LEFT_OUT', 'Titles, names and descriptions that came from outside the site are left out; the record\'s number stands.');

// A changed side of the audit trail (audit_log.after_json) with no words in it:
// every field a number, a date, a yes or no, or emptied. A side too large to
// keep its values, a secret or a list of its own is none of them.
define('WS_KEEPER_WORDS_NONE', '^[{]("[^"]+": ?("[-0-9.,: ]*"|-?[0-9.]+|null|true|false),? ?)+[}]$');

/**
 * The lists looked through: tool => kind => what a row is about. Pure.
 *
 * @return array tool => kind => row kind, '' where the row names it
 */
function ws_keeper_words_looked()
{
    return array(
        'read_report' => array('top_content' => '', 'page_clicks' => 'page', 'page' => '', 'vitals' => '', 'seo_issues' => '', 'products_sold' => 'product'),
        'read_site'   => array('pages' => 'page', 'products' => 'product', 'products_picture_no_text' => 'product', 'inventory' => 'product', 'product_groups' => 'product_group', 'files' => 'file', 'artifacts' => 'file',
            'offers' => 'offer', 'inventory_moves' => 'product'),
        // A form is the page it stands on.
        'read_module' => array('forms' => 'page'),
        'search_records' => array('page' => 'page', 'product' => 'product', 'product_group' => 'product_group', 'file' => 'file', 'offer' => 'offer'),
    );
}

/**
 * What the rows of a list are about, null for an answer not looked through.
 * Pure.
 *
 * @param string $name
 * @param array  $args
 * @return string|null
 */
function ws_keeper_words_kind($name, $args)
{
    $key = array('read_report' => 'report', 'search_records' => 'type')[(string) $name] ?? 'kind';
    $word = is_scalar($args[$key] ?? null) ? strtolower(trim((string) $args[$key])) : '';

    return ws_keeper_words_looked()[(string) $name][$word] ?? null;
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

    // A line of a search has its tag alone.
    if (!isset($row['id']) && preg_match('/^<#([a-z_]+:\d+)>$/', is_string($row['tag'] ?? null) ? $row['tag'] : '', $found)) {
        return $found[1];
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
    $codes = array('tag', 'item_type', 'entity_type', 'severity', 'source', 'area', 'role', 'kind', 'date', 'day', 'month', 'from', 'to', 'start_date', 'end_date', 'created_at', 'offer_status', 'reason', 'type', 'price', 'updated_at', 'uploaded_at', 'canvas_url', 'artifact_kind');

    // A finding's code; an offer's is written by hand.
    if (isset($row['severity'])) {
        $codes[] = 'code';
    }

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
 * text of a page as it was drawn, a visitor's too, so they are never told; nor
 * are the note and the reference of a stock move, whose writer its product
 * does not name.
 * Pure.
 *
 * @param array    $answer
 * @param string   $kind   the row's kind where a row does not name it
 * @param string[] $own    records whose words are told: "kind:id"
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

        foreach (isset($row['quantity_after']) ? array('ref', 'note') : array() as $key) {
            $left = $left || ((string) ($row[$key] ?? '') !== '');
            unset($row[$key]);
        }

        // The page a proved record is drawn on may be of another hand.
        if ((strpos($record, 'page:') !== 0) && ((int) ($row['page_id'] ?? 0) > 0) && !isset($own['page:' . (int) $row['page_id']])) {
            foreach (array('page_name', 'label', 'url', 'path') as $key) {
                $left = $left || ((string) ($row[$key] ?? '') !== '');
                unset($row[$key]);
            }
        }

        return $row;
    });

    return $left ? array('words_left_out' => WS_KEEPER_WORDS_LEFT_OUT) + $answer : $answer;
}

/**
 * Of these pages, products, groups, files or offers, those known to come from another
 * hand: a line of the audit trail of an application that brought words
 * (WS_KEEPER_WORDS_NONE), of a member or of a visitor who made it; what an assistant that knew words from outside wrote
 * with no person's yes; the site importer's list; a supplier feed's rows; a
 * file somebody sent in. What left no such mark is not seen here.
 *
 * @param string $kind page | product | product_group | file | offer
 * @param int[]  $ids
 * @return int[]
 */
function ws_keeper_words_foreign($kind, $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    $types = array(
        'page'          => array('page', 'page_new', 'page_text', 'page_publish'),
        'product'       => array('product', 'stock'),
        'product_group' => array('product_group', 'variant_set'),
        'file'          => array('file'),
        'offer'         => array('offer'),
    )[$kind] ?? null;

    if (!$ids || ($types === null)) {
        return array();
    }

    $in = implode(',', $ids);
    $others = 'SELECT user_id FROM user WHERE user_role >= 3';
    $out = array();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');

    foreach ((array) db_items("SELECT record_id, assist_job_id FROM ws_ai_changes WHERE record_type IN ('" . implode("','", $types) . "') AND record_id IN (" . $in . ")
        AND status IN ('applied', 'applying') AND applied_by_kind <> 'user'") as $entry) {
        $job = ((int) $entry['assist_job_id'] > 0) ? ws_assist_job((int) $entry['assist_job_id']) : null;

        if (!$job || ws_outside_words_read($job)) {
            $out[] = (int) $entry['record_id'];
        }
    }

    $asked = pg_audit_ready() ? array("SELECT entity_id FROM audit_log WHERE entity_type = '" . $kind . "' AND entity_id IN (" . $in . ")
        AND ((source = 'api' AND (action <> 'update' OR COALESCE(after_json, '') NOT REGEXP '" . WS_KEEPER_WORDS_NONE . "')) OR (source = 'site' AND action = 'create') OR (source IN ('panel', 'site') AND user_id IN (" . $others . ")))") : array();

    if (($kind !== 'product_group') && pg_schema_has('import_items', 'kind')) {
        $asked[] = "SELECT item_id FROM import_items WHERE kind = '" . $kind . "' AND item_id IN (" . $in . ")";
    }

    if (($kind === 'product') && pg_schema_has('supplier_feed_items')) {
        $asked[] = "SELECT product_id FROM supplier_feed_items WHERE product_id IN (" . $in . ") AND dismissed = 0";
    }

    if ($kind === 'file') {
        $asked[] = "SELECT id FROM files WHERE id IN (" . $in . ") AND (attachment <> 0 OR user IN (" . $others . "))";
    }

    foreach ($asked as $query) {
        $out = array_merge($out, array_map('intval', (array) db_values($query)));
    }

    return array_values(array_unique($out));
}

/**
 * The marks of a run whose duty an event began, where its text is filled with
 * values of a record known to be of another hand. A run without them opens
 * that record itself, or not. Pure but for the function given.
 *
 * @param array         $run     ws_flow_runs row
 * @param string        $text    the duty's, its values not filled
 * @param callable|null $foreign kind, ids => the ids of another hand
 * @return array outside_words, outside_else, or none
 */
function ws_keeper_words_start($run, $text, $foreign = null)
{
    $context = ws_flow_run_context($run);

    if (((string) ($context['trigger'] ?? '') !== 'event') || !preg_match(WS_STEP_VALUE_PATTERN, (string) $text)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_jobs.php');
    list($kind, $id) = explode(':', ws_assist_started_record($context)) + array('', 0);

    return call_user_func($foreign ?: 'ws_keeper_words_foreign', $kind, array((int) $id)) ? array('outside_words' => 1, 'outside_else' => 1) : array();
}

/**
 * The pages, products, groups, files and offers whose words one opened record's answer
 * holds, itself and those it names, by kind. Pure.
 *
 * @param string $name
 * @param array  $args
 * @param array  $result
 * @return array kind => ids
 */
function ws_keeper_words_opened($name, $args, $result)
{
    list($name, $args) = ws_keeper_page_read($name, $args);

    // The fields are the text of the form's page.
    if (($name === 'read_module') && (($args['kind'] ?? '') === 'form_fields')) {
        return (is_scalar($args['of_id'] ?? null) && ((int) $args['of_id'] > 0)) ? array('page' => array((int) $args['of_id'])) : array();
    }

    if ($name !== 'read_record') {
        return array();
    }

    $kinds = array('page' => 'page', 'page_text' => 'page', 'product' => 'product', 'product_group' => 'product_group', 'variant_set' => 'product_group', 'file' => 'file', 'offer' => 'offer');
    $type = is_scalar($args['type'] ?? null) ? strtolower(trim((string) $args['type'])) : '';
    $id = is_scalar($args['id'] ?? null) ? (int) $args['id'] : 0;

    if (!isset($kinds[$type]) || ($id <= 0)) {
        return array();
    }

    $out = array($kinds[$type] => array($id));
    preg_match_all('/<#([a-z_]+):(\d+)>/', (string) json_encode($result, JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR), $found, PREG_SET_ORDER);

    foreach ($found as $one) {
        if (isset($kinds[$one[1]])) {
            $out[$kinds[$one[1]]][] = (int) $one[2];
        }
    }

    return array_map(function ($ids) {
        return array_values(array_unique($ids));
    }, $out);
}

/**
 * An answer judged: a list without the words of others, and whether the record
 * it opened, or one named in it, is of another hand. Pure.
 *
 * @param string   $name
 * @param array    $args
 * @param array    $result
 * @param callable $foreign kind, ids => the ids of another hand
 * @param callable $texts   ids of forms' records => those that are inside
 * @return array result (as given), outside (bool: the run knows words from outside now)
 */
function ws_keeper_words_judged($name, $args, $result, $foreign, $texts)
{
    foreach (ws_keeper_words_opened($name, $args, $result) as $type => $of) {
        if ($foreign($type, $of)) {
            return array('result' => $result, 'outside' => true);
        }
    }

    $kind = ws_keeper_words_kind($name, $args);

    if ($kind === null) {
        return array('result' => $result, 'outside' => false);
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

    // Any other kind of record is told by its number.
    foreach (array_intersect_key($ids, array_flip(array('form', 'page', 'product', 'product_group', 'file', 'offer'))) as $type => $of) {
        // A form's record has a rule of its own, for lists and opened ones alike.
        foreach (($type === 'form') ? $texts($of) : array_diff($of, $foreign($type, $of)) as $id) {
            $own[] = $type . ':' . $id;
        }
    }

    return array('result' => ws_keeper_words_clean($result, $kind, $own), 'outside' => false);
}

/**
 * The answer as a run of the Site keeper is given it. Only a run that may
 * still write by itself is looked at: any other waits for a person.
 *
 * @param array  $job
 * @param string $name
 * @param array  $args
 * @param array  $result
 * @return array
 */
function ws_keeper_whose_words_given($job, $name, $args, $result)
{
    if ((ws_keeper_words_kind($name, $args) === null) && !ws_keeper_words_opened($name, $args, $result)) {
        return $result;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_site_text.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_after_web.php');

    if (!ws_keeper_run_clean($job) && !ws_keeper_after_web_open($job)) {
        return $result;
    }

    $judged = ws_keeper_words_judged($name, $args, $result, 'ws_keeper_words_foreign', function ($ids) {
        return array_keys(ws_keeper_site_texts($ids, true));
    });

    if ($judged['outside']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');
        ws_outside_words_mark($job);
    }

    return $judged['result'];
}
