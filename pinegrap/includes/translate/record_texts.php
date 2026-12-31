<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A form's records leave the translation store: with a deleted record, with
 * a field that is taken out of the translation or deleted, with a widget
 * that includes the records no more, and with an erased person. A file that
 * came with a submission takes its texts along when it is deleted. Their uses
 * go, and with them the source texts, and the translations of these, that
 * nothing else uses.
 *
 * An answer that is edited or emptied leaves the wordings no use names any
 * more (pg_tr_records_reworded()).
 *
 * What goes is read first (pg_tr_records_texts(), pg_tr_field_texts(),
 * pg_tr_files_texts()), while the records still hold their answers, and
 * dropped once the records are gone (pg_tr_texts_drop()).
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
 * Whether the store holds anything. A site that was never translated asks
 * this one question and no more.
 *
 * @return bool
 */
function pg_tr_texts_kept()
{
    return pg_schema_has('translation_uses', 'prev_string_id')
        && ((int) db_value("SELECT id FROM translation_strings LIMIT 1") > 0);
}

/**
 * The texts of records about to be deleted: where the store uses them, and
 * the texts their answers hold now, so a record whose field left the
 * translation earlier is found as well.
 *
 * @param int[] $record_ids forms.id
 * @return array for pg_tr_texts_drop()
 */
function pg_tr_records_texts(array $record_ids)
{
    $texts = array('uses' => array(), 'strings' => array());
    $record_ids = array_values(array_unique(array_filter(array_map('intval', $record_ids))));

    if (!$record_ids || !pg_tr_texts_kept()) {
        return $texts;
    }

    $ask = array();

    foreach ($record_ids as $record_id) {
        $rows = pg_tr_records_ahead(array(), $record_id);

        if ($rows === null) {
            $ask[] = $record_id;
        } else {
            $texts = pg_tr_texts_add_rows($texts, $rows);
        }
    }

    foreach (pg_tr_records_uses($ask) as $rows) {
        $texts = pg_tr_texts_add_rows($texts, $rows);
    }

    return pg_tr_texts_add_answers($texts, 'form_id', $record_ids);
}

/**
 * Names records about to be deleted one by one. The uses have no index on
 * the record, so each record on its own would read those of its whole form
 * again; named ahead, 200 of them are read at once, with the first of these.
 *
 * @param int[] $record_ids forms.id
 * @param int   $take       instead: the record whose uses are asked, once
 * @return array|null its rows of pg_tr_records_uses(), null when it was not
 *                    named ahead
 */
function pg_tr_records_ahead(array $record_ids, $take = 0)
{
    static $block_of = array();
    static $blocks = array();
    static $last = 0;

    if ($take > 0) {
        if (!isset($block_of[$take])) {
            return null;
        }

        $block = $block_of[$take];
        unset($block_of[$take]);

        if (isset($blocks[$block]['ids'])) {
            $blocks[$block] = array('uses' => pg_tr_records_uses($blocks[$block]['ids']));
        }

        $rows = isset($blocks[$block]['uses'][$take]) ? $blocks[$block]['uses'][$take] : null;
        unset($blocks[$block]['uses'][$take]);

        if (empty($blocks[$block]['uses'])) {
            unset($blocks[$block]);
        }

        return $rows;
    }

    $record_ids = array_values(array_unique(array_filter(array_map('intval', $record_ids))));

    if (count($record_ids) > 1) {
        foreach (array_chunk($record_ids, 200) as $ids) {
            $blocks[++$last] = array('ids' => $ids);
            $block_of = array_fill_keys($ids, $last) + $block_of;
        }
    }

    return null;
}

/**
 * The texts of files about to be deleted that came with a submission, read
 * through idx_owner. What a page or another file uses too stays
 * (pg_tr_texts_drop()).
 *
 * @param int[] $file_ids files.id
 * @return array for pg_tr_texts_drop()
 */
function pg_tr_files_texts(array $file_ids)
{
    $texts = array('uses' => array(), 'strings' => array());
    $file_ids = array_values(array_unique(array_filter(array_map('intval', $file_ids))));

    if (!$file_ids || !pg_tr_texts_kept()) {
        return $texts;
    }

    foreach (array_chunk($file_ids, 500) as $ids) {
        $texts = pg_tr_texts_add_rows($texts, (array) db_items("SELECT id, string_id, prev_string_id FROM translation_uses
                          WHERE owner_type = 'file' AND owner_id IN (" . implode(',', $ids) . ")"));
    }

    return $texts;
}

/**
 * Where the store uses the texts of records. Read through idx_owner, once
 * for every 200 records of a form.
 *
 * @param int[] $record_ids forms.id, each once
 * @return array forms.id => list of array(id, string_id, prev_string_id), an
 *               empty one for a record without a use
 */
function pg_tr_records_uses(array $record_ids)
{
    $uses = array();

    foreach (array_chunk($record_ids, 200) as $ids) {
        $by_form = array();

        foreach ((array) db_items("SELECT id, page_id FROM forms WHERE id IN (" . implode(',', $ids) . ")") as $row) {
            $uses[(int) $row['id']] = array();
            $by_form[(int) $row['page_id']][] = "'r" . (int) $row['id'] . "'";
        }

        foreach ($by_form as $form_page_id => $marks) {
            $rows = db_items("SELECT id, string_id, prev_string_id, SUBSTRING_INDEX(field, ':', 1) AS record FROM translation_uses
                              WHERE owner_type = 'form_records' AND owner_id = '" . (int) $form_page_id . "'
                                AND SUBSTRING_INDEX(field, ':', 1) IN (" . implode(',', $marks) . ")");

            foreach ((array) $rows as $row) {
                $uses[(int) substr($row['record'], 1)][] = array('id' => (int) $row['id'], 'string_id' => (int) $row['string_id'], 'prev_string_id' => (int) $row['prev_string_id']);
            }
        }
    }

    return $uses;
}

/**
 * The texts of a form field about to be deleted with its answers.
 *
 * @param int $field_id form_fields.id
 * @return array for pg_tr_texts_drop()
 */
function pg_tr_field_texts($field_id)
{
    $texts = array('uses' => array(), 'strings' => array());
    $field_id = (int) $field_id;

    if (($field_id <= 0) || !pg_tr_texts_kept()) {
        return $texts;
    }

    $form_page_id = (int) db_value("SELECT page_id FROM form_fields WHERE id = '$field_id'");

    if ($form_page_id <= 0) {
        return $texts;
    }

    $texts = pg_tr_texts_add_uses($texts, $form_page_id, pg_tr_use_field_sql() . " = '$field_id'");

    return pg_tr_texts_add_answers($texts, 'form_field_id', array($field_id));
}

/**
 * After a form's fields were saved: the texts of the fields that are not in
 * the translation (pg_tr_field_on() answers no, or they are no text field any
 * more) leave the store.
 *
 * @param int $form_page_id
 */
function pg_tr_form_fields_saved($form_page_id)
{
    $form_page_id = (int) $form_page_id;

    if (($form_page_id <= 0) || !pg_schema_has('form_fields', 'translate_values') || !pg_tr_texts_kept()) {
        return;
    }

    $in = array_map(function ($id) {
        return "'" . (int) $id . "'";
    }, (array) db_values("SELECT id FROM form_fields WHERE page_id = '$form_page_id' AND type IN ('text box', 'text area') AND " . pg_tr_field_on_sql()));

    pg_tr_texts_drop(pg_tr_texts_add_uses(
        array('uses' => array(), 'strings' => array()),
        $form_page_id,
        $in ? pg_tr_use_field_sql() . " NOT IN (" . implode(',', $in) . ")" : '1 = 1'));
}

/**
 * After a list or detail widget was saved: the records of the form it
 * included in the translation leave the store when it includes them no more
 * and no other widget does.
 *
 * @param string|null $before system_region_config as it was
 */
function pg_tr_widget_records_saved($before)
{
    // The settings name the switch only on a widget that shows records.
    if ((strpos((string) $before, 'translate_records') === false) || !pg_tr_texts_kept()) {
        return;
    }

    pg_tr_load();
    $form_page_id = pg_tr_widget_record_form($before);

    if ($form_page_id <= 0) {
        return;
    }

    // Read again: pg_tr_record_forms() keeps the list it read first.
    $widgets = db_items("SELECT system_region_config FROM shared_components WHERE system_region_config LIKE '%translate_records%'");

    foreach ((array) $widgets as $widget) {
        if (pg_tr_widget_record_form($widget['system_region_config']) === $form_page_id) {
            return;
        }
    }

    pg_tr_form_records_drop($form_page_id);
}

/**
 * The records of every form no widget includes in the translation any more
 * leave the store, as after a switch turned off: its last list was deleted,
 * or saved by a road that does not ask pg_tr_widget_records_saved().
 *
 * @param int[] $included the forms a widget includes (pg_tr_record_forms())
 */
function pg_tr_forms_records_left(array $included)
{
    foreach ((array) db_values("SELECT DISTINCT owner_id FROM translation_uses WHERE owner_type = 'form_records'") as $form_page_id) {
        if (!in_array((int) $form_page_id, array_map('intval', $included), true)) {
            pg_tr_form_records_drop((int) $form_page_id);
        }
    }
}

/**
 * All the records of a form leave the store.
 *
 * @param int $form_page_id
 */
function pg_tr_form_records_drop($form_page_id)
{
    pg_tr_texts_drop(pg_tr_texts_add_uses(array('uses' => array(), 'strings' => array()), $form_page_id, '1 = 1'));
}

/**
 * After the uses of records were written again: the wordings they had that no
 * use names any more, neither as its text nor as its earlier one, leave the
 * store. A record that is not complete has no uses but keeps its answers:
 * their present texts wait for it, and its delete finds them.
 *
 * @param array $rows the uses that changed or are gone, as they were
 *                    (pg_tr_uses_rewrite())
 */
function pg_tr_records_reworded(array $rows)
{
    $strings = array();
    $records = array();

    foreach ($rows as $row) {
        $strings += array((int) $row['string_id'] => true, (int) $row['prev_string_id'] => true);
        $records[(int) substr($row['field'], 1)] = true;
    }

    // Uses are read through idx_string.
    $free = array();

    foreach (array_chunk(array_keys($strings), 500) as $ids) {
        foreach ((array) db_values("SELECT id FROM translation_strings WHERE id IN (" . implode(',', $ids) . ") AND kind = 'content'
                                    AND NOT EXISTS (SELECT 1 FROM translation_uses WHERE translation_uses.string_id = translation_strings.id)") as $id) {
            $free[(int) $id] = true;
        }
    }

    if (!$free) {
        return;
    }

    $waiting = array();

    foreach (array_chunk(array_keys($records), 500) as $ids) {
        $waiting = array_merge($waiting, (array) db_values("SELECT id FROM forms WHERE id IN (" . implode(',', $ids) . ") AND complete <> '1'"));
    }

    if ($waiting) {
        $free = array_diff_key($free, pg_tr_texts_add_answers(array('strings' => array()), 'form_id', $waiting)['strings']);
    }

    // prev_string_id has no index, so this reads every use: once for up to
    // 20,000 wordings, a statement well inside max_allowed_packet.
    foreach (array_chunk(array_keys($free), 20000) as $ids) {
        foreach ((array) db_values("SELECT DISTINCT prev_string_id FROM translation_uses WHERE prev_string_id IN (" . implode(',', $ids) . ")") as $id) {
            unset($free[(int) $id]);
        }
    }

    pg_tr_texts_drop(array('uses' => array(), 'strings' => $free));
}

/**
 * Removes uses, then the strings among those named that nothing uses, with
 * their translations. A text another record, a page or anything else uses
 * stays.
 *
 * @param array $texts    'uses' => translation_uses.id list, 'strings' => translation_strings.id => true
 * @param bool  $previous also clear them where another text names them as its
 *                        earlier wording. Reads every use, so only an erasure
 *                        asks for it: a reader passes over a string that is gone
 */
function pg_tr_texts_drop(array $texts, $previous = false)
{
    foreach (array_chunk($texts['uses'], 500) as $ids) {
        db("DELETE FROM translation_uses WHERE id IN (" . implode(',', $ids) . ")");
    }

    foreach (array_chunk(array_keys($texts['strings']), 500) as $ids) {
        $used = db_values("SELECT DISTINCT string_id FROM translation_uses WHERE string_id IN (" . implode(',', $ids) . ")");
        $free = implode(',', array_diff($ids, array_map('intval', (array) $used)));

        if ($free === '') {
            continue;
        }

        // The texts first: pg_tr_save_translation() writes for a text that is there.
        db("DELETE FROM translation_strings WHERE id IN ($free)");
        db("DELETE FROM translations WHERE string_id IN ($free)");

        if ($previous) {
            db("UPDATE translation_uses SET prev_string_id = 0 WHERE prev_string_id IN ($free)");
        }
    }
}

/**
 * Adds the uses of a form's records that match. Read through idx_owner.
 *
 * @param array  $texts
 * @param int    $form_page_id
 * @param string $where on translation_uses, made of numbers only
 * @return array
 */
function pg_tr_texts_add_uses(array $texts, $form_page_id, $where)
{
    return pg_tr_texts_add_rows($texts, (array) db_items("SELECT id, string_id, prev_string_id FROM translation_uses
                      WHERE owner_type = 'form_records' AND owner_id = '" . (int) $form_page_id . "' AND " . $where));
}

/**
 * Adds uses that were read, with their strings and the earlier wordings
 * these name (pure).
 *
 * @param array $texts
 * @param array $rows  translation_uses: id, string_id, prev_string_id
 * @return array
 */
function pg_tr_texts_add_rows(array $texts, array $rows)
{
    foreach ($rows as $row) {
        $texts['uses'][] = (int) $row['id'];

        foreach (array((int) $row['string_id'], (int) $row['prev_string_id']) as $string_id) {
            if ($string_id > 0) {
                $texts['strings'][$string_id] = true;
            }
        }
    }

    return $texts;
}

/**
 * Adds the strings the answers of records hold, read the way the extraction
 * reads them whatever their field's switch says. A text area is read both as
 * rich text and as plain: which it was may have changed since.
 *
 * @param array  $texts
 * @param string $column form_id | form_field_id
 * @param int[]  $ids
 * @return array
 */
function pg_tr_texts_add_answers(array $texts, $column, array $ids)
{
    $column = ($column === 'form_field_id') ? 'form_field_id' : 'form_id';

    pg_tr_load();

    foreach ($ids as $id) {
        $last = 0;

        do {
            $rows = db_items("SELECT form_data.id, form_data.data, form_fields.type
                              FROM form_data
                              INNER JOIN form_fields ON form_fields.id = form_data.form_field_id
                              WHERE form_data.$column = '" . (int) $id . "' AND form_data.id > '$last'
                                AND form_data.form_id > 0 AND form_data.data <> ''
                                AND form_fields.type IN ('text box', 'text area')
                              ORDER BY form_data.id
                              LIMIT 500");
            $rows = (array) $rows;
            $hashes = array();
            $position = 0;

            foreach ($rows as $row) {
                $last = (int) $row['id'];
                $segments = pg_tr_record_value_segments('', $row['data'], false, $position);

                if ($row['type'] === 'text area') {
                    $segments = array_merge($segments, pg_tr_record_value_segments('', $row['data'], true, $position));
                }

                foreach ($segments as $segment) {
                    $hashes[$segment['hash']] = true;
                }
            }

            foreach (array_chunk(array_map('strval', array_keys($hashes)), 500) as $some) {
                foreach ((array) db_values("SELECT id FROM translation_strings WHERE kind = 'content' AND hash IN ('" . implode("','", array_map('e', $some)) . "')") as $string_id) {
                    $texts['strings'][(int) $string_id] = true;
                }
            }
        } while (count($rows) === 500);
    }

    return $texts;
}

/**
 * The form field a use of a record names: r<record>:<form field>, with "#n"
 * or "@attribute#n" after it when the answer holds several texts.
 *
 * @return string SQL expression, a string
 */
function pg_tr_use_field_sql()
{
    return "SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(field, ':', -1), '#', 1), '@', 1)";
}
