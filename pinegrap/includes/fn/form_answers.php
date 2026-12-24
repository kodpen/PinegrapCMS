<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The question before a save takes a form field that has answers off a page.
 *
 * A designed form's fields are the controls its widget draws, so a control
 * deleted on the canvas deletes the field's row, and its answers with it, at
 * the page's save (pg_cf_sync_page_form()). The widget may stand on several
 * pages, each with fields and answers of its own: changing it on one page
 * takes the question off all of them. Before either is written the server
 * works out which answered fields would go, and refuses until the request
 * names them (`form_answers`, the ids of the fields).
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The rows of a page's form a save would delete: the ones it does not keep.
 * An information or signature row is never deleted by the sync. Pure.
 *
 * @param array $existing rows by id: name, label, type
 * @param int[] $kept     ids of the rows the form still draws
 * @return array the rows that go, by id
 */
function pg_form_answers_dropped($existing, $kept)
{
    $kept = array_flip(array_map('intval', (array) $kept));
    $gone = array();

    foreach ((array) $existing as $id => $row) {
        if (!isset($kept[(int) $id]) && !in_array((string) $row['type'], array('information', 'signature'), true)) {
            $gone[(int) $id] = $row;
        }
    }

    return $gone;
}

/**
 * How many submissions answered each field. A question left empty is stored
 * as an empty row, which is no answer; several choices of one submission are
 * one answer.
 *
 * @param int[] $field_ids
 * @return array field id => count, the fields nobody answered left out
 */
function pg_form_answers_counts($field_ids)
{
    $ids = array_filter(array_map('intval', (array) $field_ids));
    $counts = array();

    if (!$ids) {
        return $counts;
    }

    foreach ((array) db_items("SELECT form_field_id, COUNT(DISTINCT form_id) AS answers FROM form_data
        WHERE form_field_id IN (" . implode(',', $ids) . ") AND (data <> '' OR file_id > 0)
        GROUP BY form_field_id") as $row) {
        $counts[(int) $row['form_field_id']] = (int) $row['answers'];
    }

    return $counts;
}

/**
 * The field ids a request says may go with their answers: a list, or the
 * JSON text of one. Anything else is no word at all. Pure.
 *
 * @param mixed $word
 * @return int[]
 */
function pg_form_answers_word($word)
{
    if (is_string($word)) {
        $word = json_decode($word, true);
    }

    $ids = array();

    foreach (is_array($word) ? $word : array() as $id) {
        if ((is_int($id) || (is_string($id) && ctype_digit($id))) && ((int) $id > 0)) {
            $ids[(int) $id] = (int) $id;
        }
    }

    return array_values($ids);
}

/**
 * The answered fields a page would lose if its form widgets were these.
 *
 * @param int   $page_id
 * @param array $widgets _pg_cf_page_form_widgets(); a page without one keeps
 *                       its form as it is, so it loses nothing
 * @return array[] page_id, page_name, field_id, label, answers
 */
function pg_form_answers_page_losses($page_id, $widgets)
{
    $page_id = (int) $page_id;

    if (($page_id <= 0) || empty($widgets) || !pg_cf_page_form_ready()) {
        return array();
    }

    $existing = array();

    foreach ((array) db_items("SELECT id, name, label, type FROM form_fields
        WHERE page_id = '$page_id' AND form_type = 'custom' ORDER BY sort_order, id") as $row) {
        $existing[(int) $row['id']] = $row;
    }

    if (!$existing) {
        return array();
    }

    $gone = pg_form_answers_dropped($existing, array_column(_pg_cf_wanted_fields($widgets, $page_id, $existing), 'id'));
    $counts = pg_form_answers_counts(array_keys($gone));
    $losses = array();
    $page_name = $counts ? (string) db_value("SELECT page_name FROM page WHERE page_id = '$page_id' LIMIT 1") : '';

    foreach ($gone as $id => $row) {
        if (isset($counts[$id])) {
            $label = trim(strip_tags((string) $row['label']));
            $losses[] = array(
                'page_id' => $page_id,
                'page_name' => $page_name,
                'field_id' => $id,
                'label' => ($label !== '') ? $label : (string) $row['name'],
                'answers' => $counts[$id],
            );
        }
    }

    return $losses;
}

/**
 * The answered fields a widget's new layout or settings would take off the
 * pages it stands on. What a page lost before this change is not asked again
 * here (its own save asks for it), nor is a page in the Recycle Bin.
 *
 * @param int          $widget_id
 * @param string       $tree_json
 * @param string|false $config the new settings, false when they stay
 * @return array[] pg_form_answers_page_losses()
 */
function pg_form_answers_widget_losses($widget_id, $tree_json, $config = false)
{
    $widget_id = (int) $widget_id;
    $stored = db_item("SELECT system_region_config FROM shared_components WHERE id = '$widget_id' LIMIT 1");
    $settings = is_array($stored) ? json_decode((string) $stored['system_region_config'], true) : null;

    if (!is_array($settings) || (($settings['regionType'] ?? '') !== 'custom_form') || !pg_multi_page_design_ready()) {
        return array();
    }

    $instead = array('tree_json' => (string) $tree_json);

    if ($config !== false) {
        $instead['system_region_config'] = (string) $config;
    }

    $bin = array_filter(array_map('intval', (array) pg_recycle_bin_folder_ids()));
    $losses = array();

    foreach ((array) db_values("SELECT page_id FROM page
        WHERE " . pg_tree_search_shared_ref_sql('page_tree_json', array($widget_id))
        . ($bin ? " AND page_folder NOT IN (" . implode(',', $bin) . ")" : '') . " ORDER BY page_id") as $page_id) {
        $after = pg_form_answers_page_losses($page_id, _pg_cf_page_form_widgets($page_id, null, array($widget_id => $instead)));

        if ($after) {
            $before = array_column(pg_form_answers_page_losses($page_id, _pg_cf_page_form_widgets($page_id)), 'field_id');

            foreach ($after as $loss) {
                if (!in_array($loss['field_id'], $before, true)) {
                    $losses[] = $loss;
                }
            }
        }
    }

    return $losses;
}

/**
 * The refusal of a save that would take answered fields away, as the answer
 * of a request: null when there is nothing left to ask. Pure but for lang().
 *
 * @param array[] $losses
 * @param mixed   $word   the request's `form_answers`
 * @return array|null status, code 'form_answers', message, form_answers
 *                    (the ids that say yes when they are sent back), page_ids
 */
function pg_form_answers_refusal($losses, $word)
{
    $said = pg_form_answers_word($word);
    $open = array_filter((array) $losses, function ($loss) use ($said) {
        return !in_array((int) $loss['field_id'], $said, true);
    });

    if (!$open) {
        return null;
    }

    return array(
        'status' => 'error',
        'code' => 'form_answers',
        'message' => pg_form_answers_sentence($open),
        'form_answers' => array_values(array_map('intval', array_column($open, 'field_id'))),
        'page_ids' => array_values(array_unique(array_map('intval', array_column($open, 'page_id')))),
    );
}

/**
 * The sentence every refused save says: each page with its questions and how
 * many submissions answered them, then what happens to the answers.
 *
 * @param array[] $losses
 * @return string plain text, a line per page
 */
function pg_form_answers_sentence($losses)
{
    $pages = array();

    foreach ($losses as $loss) {
        $pages[(int) $loss['page_id']][] = $loss;
    }

    $lines = array(lang('This save takes questions with answers out of a form.'));

    foreach ($pages as $rows) {
        $questions = array();

        foreach ($rows as $loss) {
            $questions[] = lang(array(
                'string' => '"{var:1}" ({var:2} answer{suffix:2})',
                'vars' => array($loss['label'], (int) $loss['answers']),
                'suffix' => array('', ((int) $loss['answers'] === 1) ? '' : 's')));
        }

        $lines[] = lang(array(
            'string' => 'Page "{var:1}": {var:2}.',
            'vars' => array($rows[0]['page_name'], implode(', ', $questions))));
    }

    $lines[] = lang('The questions are no longer asked there, and their answers are deleted for good when that page is saved.');

    return implode("\n", $lines);
}
