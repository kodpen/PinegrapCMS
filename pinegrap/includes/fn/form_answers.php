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
 * names them: `form_answers`, the ids whose answers may be deleted, or
 * `form_answers_keep`, the ids taken off the page with their answers kept.
 *
 * The second choice is remembered in the field's own row, as `retired` in
 * form_fields.rules (pg_cf_rules_clean()): the row is what the answers hang
 * on, so the choice lives as long as they do. It counts only while no control
 * of the page draws the question (pg_form_answers_retired()), and the next
 * save that finds it drawn takes it away.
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
 * @return array[] page_id, page_name, field_id, label, answers; a question
 *                 taken off with its answers kept is no loss any more
 */
function pg_form_answers_page_losses($page_id, $widgets)
{
    $page_id = (int) $page_id;

    if (($page_id <= 0) || empty($widgets) || !pg_cf_page_form_ready()) {
        return array();
    }

    $existing = array();

    foreach ((array) db_items("SELECT id, name, label, type, " . (pg_schema_has('form_fields', 'rules') ? 'rules' : "'' AS rules") . " FROM form_fields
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
        if (isset($counts[$id]) && !pg_form_answers_marked($row)) {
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
 * here (its own save asks for it).
 *
 * @param int          $widget_id
 * @param string       $tree_json
 * @param string|false $config the new settings, false when they stay
 * @param int[]        $pages  the pages to ask about: the ones placing the
 *                             widget whose content the person may change
 *                             (includes/fn/form_widget_settle.php)
 * @return array[] pg_form_answers_page_losses()
 */
function pg_form_answers_widget_losses($widget_id, $tree_json, $config, $pages)
{
    $widget_id = (int) $widget_id;
    $instead = array('tree_json' => (string) $tree_json);

    if ($config !== false) {
        $instead['system_region_config'] = (string) $config;
    }

    $losses = array();

    foreach ($pages as $page_id) {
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
 * @param mixed   $word     the request's `form_answers`
 * @param mixed   $keep     the request's `form_answers_keep`
 * @param bool    $can_keep whether the choice can be remembered
 *                          (form_fields.rules is there)
 * @return array|null status, code 'form_answers', message, form_answers
 *                    (the ids to send back in either word), page_ids, keep
 *                    ($can_keep), questions (id and a line of text each)
 */
function pg_form_answers_refusal($losses, $word, $keep = null, $can_keep = false)
{
    $said = array_merge(pg_form_answers_word($word), $can_keep ? pg_form_answers_word($keep) : array());
    $open = array_filter((array) $losses, function ($loss) use ($said) {
        return !in_array((int) $loss['field_id'], $said, true);
    });

    if (!$open) {
        return null;
    }

    return array(
        'status' => 'error',
        'code' => 'form_answers',
        'message' => pg_form_answers_sentence($open, $can_keep),
        'form_answers' => array_values(array_map('intval', array_column($open, 'field_id'))),
        'page_ids' => array_values(array_unique(array_map('intval', array_column($open, 'page_id')))),
        'keep' => (bool) $can_keep,
        'questions' => array_map(function ($loss) {
            return array('id' => (int) $loss['field_id'], 'text' => pg_form_answers_line(array($loss)));
        }, array_values($open)),
    );
}

/**
 * The sentence every refused save says: each page with its questions and how
 * many submissions answered them, then what happens to the answers.
 *
 * @param array[] $losses
 * @param bool    $can_keep whether the answers can stay
 * @return string plain text, a line per page
 */
function pg_form_answers_sentence($losses, $can_keep = false)
{
    $pages = array();

    foreach ($losses as $loss) {
        $pages[(int) $loss['page_id']][] = $loss;
    }

    $lines = array(lang('This save takes questions with answers out of a form.'));

    foreach ($pages as $rows) {
        $lines[] = pg_form_answers_line($rows);
    }

    $lines[] = $can_keep
        ? lang('The questions are no longer asked there. Their answers can stay with the submissions, or be deleted for good with this save.')
        : lang('The questions are no longer asked there, and their answers are deleted for good with this save.');

    return implode("\n", $lines);
}

/**
 * One page's line of that sentence.
 *
 * @param array[] $losses of one page
 * @return string plain text
 */
function pg_form_answers_line($losses)
{
    $questions = array();

    foreach ($losses as $loss) {
        $questions[] = lang(array(
            'string' => '"{var:1}" ({var:2} answer{suffix:2})',
            'vars' => array($loss['label'], (int) $loss['answers']),
            'suffix' => array('', ((int) $loss['answers'] === 1) ? '' : 's')));
    }

    return lang(array(
        'string' => 'Page "{var:1}": {var:2}.',
        'vars' => array($losses[0]['page_name'], implode(', ', $questions))));
}

/**
 * Whether a row carries the mark of a question taken off the page with its
 * answers kept. Whether it is really off is pg_form_answers_retired()'s to
 * say. Pure.
 *
 * @param array $row a form_fields row with `rules` as it is stored
 * @return bool
 */
function pg_form_answers_marked($row)
{
    // A quote inside a stored text is escaped, so this is the key alone.
    return strpos((string) ($row['rules'] ?? ''), '"retired":true') !== false;
}

/**
 * The fields among a form's rows that are no longer asked: marked, and drawn
 * by no control of their page.
 *
 * @param array[]    $rows    form_fields rows: id, name, rules, and page_id
 *                            unless $page_id says it
 * @param int        $page_id 0 for rows of several pages
 * @param array|null $widgets the page's form widgets, null to read them
 * @return array field id => true
 */
function pg_form_answers_retired($rows, $page_id = 0, $widgets = null)
{
    $pages = array();
    $marked = array();

    foreach ((array) $rows as $row) {
        $on = ((int) $page_id > 0) ? (int) $page_id : (int) ($row['page_id'] ?? 0);
        $pages[$on][] = $row;

        if (pg_form_answers_marked($row)) {
            $marked[$on][(int) $row['id']] = true;
        }
    }

    $retired = array();

    foreach ($marked as $on => $ids) {
        $drawn = _pg_cf_wanted_fields(($widgets !== null) ? $widgets : _pg_cf_page_form_widgets($on), $on, $pages[$on]);
        $retired += array_diff_key($ids, array_flip(array_column($drawn, 'id')));
    }

    return $retired;
}

/**
 * The rows of a form a visitor is asked: those no longer asked left out.
 * pg_cf_asked_fields() is the way here for the site's own screens.
 *
 * @param array[]    $rows    see pg_form_answers_retired()
 * @param int        $page_id
 * @param array|null $widgets
 * @return array[] under the keys they had
 */
function pg_form_answers_asked($rows, $page_id = 0, $widgets = null)
{
    $retired = pg_form_answers_retired($rows, $page_id, $widgets);

    return array_filter((array) $rows, function ($row) use ($retired) {
        return !isset($retired[(int) $row['id']]);
    });
}

/**
 * The same rows, those no longer asked with `retired` => true, for a list
 * that shows them with their label and says so (pg_form_answers_label()).
 *
 * @param array[] $rows see pg_form_answers_retired()
 * @param int     $page_id
 * @return array[]
 */
function pg_form_answers_flagged($rows, $page_id = 0)
{
    $retired = pg_form_answers_retired($rows, $page_id);

    foreach ($retired ? $rows : array() as $i => $row) {
        if (isset($retired[(int) $row['id']])) {
            $rows[$i]['retired'] = true;
        }
    }

    return $rows;
}

/**
 * A question's label as the panel shows it.
 *
 * @param string $label
 * @param bool   $retired
 * @return string plain text
 */
function pg_form_answers_label($label, $retired)
{
    return $retired ? lang(array('string' => '{var:1} (no longer asked)', 'vars' => array($label))) : (string) $label;
}

/**
 * Leaves a question's row and answers with the form when its control is
 * gone. It must not refuse the submissions, so it is required no more and
 * its visitor rules go. What it is (a scale, its "Other" option, the values
 * its options had) stays: its answers are read by it.
 *
 * @param array $row     form_fields row: id, type, rules
 * @param bool  $retired remember that this was the choice
 */
function pg_form_answers_keep_row($row, $retired)
{
    $set = 'required = 0';

    if (pg_schema_has('form_fields', 'rules')) {
        $is = array_intersect_key(
            pg_cf_rules_clean(isset($row['rules']) ? $row['rules'] : '', (string) $row['type']),
            array('kind' => true, 'other' => true, 'earlier' => true, 'option_keys' => true));
        $is = pg_cf_rules_json($retired ? $is + array('retired' => true) : $is, (string) $row['type']);
        $set .= ', rules = ' . (($is === null) ? 'NULL' : "'" . e($is) . "'");
    }

    db("UPDATE form_fields SET " . $set . " WHERE id = '" . (int) $row['id'] . "'");
}

/**
 * The first name with a number behind it that no field of the form has. Pure.
 *
 * @param string $name
 * @param array  $taken names in small letters => anything
 * @return string within the 100 characters a field's name has
 */
function pg_form_answers_free_name($name, $taken)
{
    for ($n = 2; ; $n++) {
        $free = mb_substr((string) $name, 0, 99 - strlen((string) $n), 'UTF-8') . '_' . $n;

        if (!isset($taken[mb_strtolower($free, 'UTF-8')])) {
            return $free;
        }
    }
}

/**
 * Gives a row that stays without a control another name where the form draws
 * a field under the one it has. Of two rows with one name a control was
 * joined to the wrong one: answers changed places, and a required field that
 * was drawn nowhere refused every visitor.
 *
 * @param array $stay  form_fields rows by id: name
 * @param array $drawn the drawn fields' names, in small letters => true
 * @return array id => the new name, of the rows renamed
 */
function pg_form_answers_yield_names($stay, $drawn)
{
    $names = array();
    $taken = $drawn;

    foreach ((array) $stay as $row) {
        $taken[mb_strtolower((string) $row['name'], 'UTF-8')] = true;
    }

    foreach ((array) $stay as $id => $row) {
        if (!isset($drawn[mb_strtolower((string) $row['name'], 'UTF-8')])) {
            continue;
        }

        $names[(int) $id] = $free = pg_form_answers_free_name($row['name'], $taken);
        $taken[mb_strtolower($free, 'UTF-8')] = true;
        db("UPDATE form_fields SET name = '" . e($free) . "' WHERE id = '" . (int) $id . "'");
    }

    return $names;
}

/**
 * Deletes a field of a designed form with its choices, its answers and the
 * texts of these in the translation store that nothing else uses.
 *
 * @param int $id
 */
function pg_form_answers_delete_field($id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/translate/record_texts.php');
    $texts = pg_tr_field_texts($id);
    $of_field = "form_field_id = '" . (int) $id . "'";
    db("DELETE FROM form_field_options WHERE " . $of_field);
    db("DELETE FROM target_options WHERE trigger_form_field_id = '" . (int) $id . "'");
    db("DELETE FROM product_submit_form_fields WHERE " . $of_field);

    // The uploads its records own go with it, as on Edit Field's Delete;
    // what something else names stays (pg_record_files_owned()).
    $owned = pg_record_files_owned(db_values("SELECT file_id FROM form_data WHERE $of_field AND file_id > 0"), $of_field);

    foreach (pg_record_files_delete($owned) as $file_name) {
        log_activity(lang(array('string'=>'file ({var:1}) from a submitted form was deleted because a custom form field was deleted','vars'=>$file_name)));
    }

    db("DELETE FROM form_data WHERE " . $of_field);
    pg_record_old_file_delete('form_field_id', (int) $id);
    db("DELETE FROM form_fields WHERE id = '" . (int) $id . "'");
    pg_tr_texts_drop($texts);
}
