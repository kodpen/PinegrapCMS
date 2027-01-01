<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the Site keeper is given of a form record visitors read:
 * an article, a post. The site itself says whether somebody who is not signed
 * in finds the record on its page and which fields the page draws; those
 * answers are given whole, as an article is renewed from its own words, and
 * stay marked as words that may be a visitor's. And the other side of it: a
 * field of a record about a person that a run is not given is one it cannot
 * change, as it would replace words it never read.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_customers.php');

/**
 * The fields of a form whose answers a run is given of a record visitors
 * read: those the record's page draws. A classic page has no such list; of
 * its fields the ones that hold a way to reach somebody and a file stay out.
 * Never one for office use only, one that fills a contact or one whose type
 * could not be read. Pure.
 *
 * @param array[]    $rows  form_fields: id, name, type, office_use_only, contact_field
 * @param array|null $drawn the names the page draws, null when it has no list
 * @return array id => name
 */
function ws_keeper_shown_of($rows, $drawn)
{
    $drawn = ($drawn === null) ? null : array_map('mb_strtolower', array_map('strval', $drawn));
    $out = array();

    foreach ((array) $rows as $row) {
        $read = true;
        $shown = ($drawn === null)
            ? (!ws_keeper_reading('match', '/e-?mail|phone|address|file/i', $row['type'], $read) && $read)
            : in_array(mb_strtolower((string) $row['name']), $drawn, true);

        if ($shown && ((string) $row['name'] !== '') && ((int) $row['office_use_only'] === 0) && ((string) $row['contact_field'] === '')) {
            $out[(int) $row['id']] = (string) $row['name'];
        }
    }

    return $out;
}

/**
 * The same of one record; null when somebody who is not signed in does not
 * find it on a page of its own: not complete, a draft, before or after its
 * dates, for members, or shown to whom it belongs alone. A draft this keeper's
 * duty wrote and nobody touched since is its own words, given whole too, so
 * that it is not put on the site unread.
 *
 * @param int    $form_id forms.id
 * @param string $duty    the duty that asks, a job's node_id (d_<key>), '' for none
 * @return array|null id => name
 */
function ws_keeper_shown_fields($form_id, $duty = '')
{
    $page_id = (int) db_value("SELECT page_id FROM forms WHERE id = '" . (int) $form_id . "'");

    if ($page_id <= 0) {
        return null;
    }

    $rows = (array) db_items("SELECT id, name, type, office_use_only, contact_field FROM form_fields WHERE page_id = '" . $page_id . "'");
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_own_draft.php');

    if (((string) $duty !== '') && ws_keeper_own_draft((int) $form_id, (string) $duty)) {
        return array_filter(array_column($rows, 'name', 'id'), 'strlen');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');
    ws_report_ai_api_load();
    require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');

    if ((api_form_record_page($page_id) === null) || !isset(api_form_visible_ids($page_id, array((int) $form_id))[(int) $form_id])) {
        return null;
    }

    return ws_keeper_shown_of($rows, (pg_ap_record_page($page_id) !== null) ? array_column(api_form_frame($page_id)['parts'], 'field') : null);
}

/**
 * The texts of a record's translation that belong to the fields a run is
 * given. A field split into several texts has one use for each: "r8:2#0", an
 * attribute's "r8:2@alt#0". Pure.
 *
 * @param array[] $uses  translation_uses: string_id, field
 * @param int     $id    forms.id
 * @param array   $shown ws_keeper_shown_fields(), id => name
 * @return int[] string ids
 */
function ws_keeper_shown_texts_of($uses, $id, $shown)
{
    $out = array();

    foreach ((array) $uses as $use) {
        // One that could not be read is none of them.
        $of = ws_keeper_reading('match', '/\Ar(\d+):(\d+)(?:[#@]|\z)/', $use['field'], $read);

        if ($of && ((int) $of[1] === (int) $id) && isset($shown[(int) $of[2]])) {
            $out[(int) $use['string_id']] = (int) $use['string_id'];
        }
    }

    return array_values($out);
}

/**
 * The same of one record, as the store has it.
 *
 * @param int        $form_id forms.id
 * @param array|null $shown   ws_keeper_shown_fields(), null for a record nobody finds
 * @return int[] string ids
 */
function ws_keeper_shown_texts($form_id, $shown)
{
    if (!$shown) {
        return array();
    }

    return ws_keeper_shown_texts_of((array) db_items("SELECT string_id, field FROM translation_uses WHERE owner_type = 'form_records'
        AND owner_id = (SELECT page_id FROM forms WHERE id = '" . (int) $form_id . "') AND field LIKE 'r" . (int) $form_id . ":%'"), $form_id, $shown);
}

/**
 * A form record visitors read as read_record gives it to a run. Its texts by
 * id, which write_translation asks for, come for the same fields. Pure.
 *
 * @param array $record as read_record answers it
 * @param array $shown  ws_keeper_shown_fields()
 * @param int[] $texts  ws_keeper_shown_texts()
 * @return array
 */
function ws_keeper_shown_record($record, $shown, $texts = array())
{
    $names = array_flip($shown);
    $out = array_intersect_key($record, array_flip(array('tag', 'name', 'status', 'can_now')));
    $translations = is_array($record['translations'] ?? null) ? $record['translations'] : array();
    $given = array_values(array_filter((array) ($translations['texts'] ?? array()), function ($text) use ($texts) {
        return in_array((int) $text['id'], $texts, true);
    }));

    if ($given) {
        $out['translations'] = array('texts' => $given, 'missing' => array_map(function ($ids) use ($texts) {
            return array_values(array_intersect(array_map('intval', (array) $ids), $texts));
        }, (array) ($translations['missing'] ?? array()))) + $translations;
    }

    $out['fields'] = array_intersect_key((array) ($record['fields'] ?? array()), array('complete' => true));

    foreach (array('answers', 'files') as $part) {
        if (is_array($record['fields'][$part] ?? null)) {
            $out['fields'][$part] = array_intersect_key($record['fields'][$part], $names);
        }
    }

    return $out;
}

/**
 * The fields of a change a run is not given: of a record about a person each
 * that is stored and not on its closed list; of a form record each answer and
 * file $shown does not name. What an action takes and the record does not
 * keep, as the amount of a refund, is none. Pure.
 *
 * @param string     $type   kind of change
 * @param array      $fields name => value
 * @param array|null $shown  ws_keeper_shown_fields(), null for a record nobody finds
 * @param array      $types  ws_change_types()
 * @return string[]
 */
function ws_keeper_fields_not_given($type, $fields, $shown, $types)
{
    $given = ws_keeper_customer_kinds()[(string) $type] ?? null;
    $out = array();

    foreach (($given === null) ? array() : (array) $fields as $name => $value) {
        $field = ws_change_field((array) ($types[$type] ?? array()), (string) $name);

        if (in_array((string) $name, $given, true) || ($field && ((string) ($field[3] ?? '') === ''))) {
            continue;
        }

        $parts = is_string($value) ? json_decode($value, true) : $value;

        if (((string) $type === 'form') && in_array((string) $name, array('answers', 'files'), true) && is_array($parts) && $parts) {
            $known = array_map('mb_strtolower', (array) $shown);

            foreach (array_keys($parts) as $part) {
                if (!in_array(mb_strtolower((string) $part), $known, true)) {
                    $out[] = (string) $part;
                }
            }

            continue;
        }

        $out[] = (string) $name;
    }

    return $out;
}

/**
 * The same of a change a run asks for or that stands in ws_ai_changes: a new
 * record replaces nobody's words, so $made says whether one is asked about.
 *
 * @param string $type
 * @param string $action
 * @param int    $id
 * @param array  $fields name => value
 * @param bool   $made   ask of a new record too
 * @param string $duty   the duty that asks (d_<key>)
 * @return string[]
 */
function ws_keeper_change_not_given($type, $action, $id, $fields, $made = false, $duty = '')
{
    // The texts of a translation, by their ids.
    if ((string) $type === 'record_translation') {
        $texts = ws_keeper_shown_texts($id, ws_keeper_shown_fields($id, $duty));
        $ids = array();

        foreach ((array) $fields as $value) {
            $value = is_string($value) ? json_decode($value, true) : $value;
            $ids = array_merge($ids, is_array($value) ? array_keys($value) : array());
        }

        return array_map(function ($text) {
            return 'text ' . $text;
        }, array_values(array_diff($ids, $texts)));
    }

    if (!isset(ws_keeper_customer_kinds()[(string) $type]) || (((string) $action === 'create') && !$made)) {
        return array();
    }

    $asks = ((string) $type === 'form') && ((int) $id > 0) && array_intersect_key((array) $fields, array('answers' => 1, 'files' => 1));

    return ws_keeper_fields_not_given($type, $fields, $asks ? ws_keeper_shown_fields($id, $duty) : null, ws_change_types());
}

/**
 * The names of the fields a run is given that answers, or files, fill. Pure.
 *
 * @param array[] $rows  form_fields: id, name, type, multiple, options
 * @param array   $shown ws_keeper_shown_fields()
 * @param string  $part  answers | files
 * @return string[]
 */
function ws_keeper_settable_of($rows, $shown, $part)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');

    return array_values(array_unique(array_column(array_filter((array) $rows, function ($row) use ($shown, $part) {
        return ((string) $row['name'] !== '') && isset($shown[(int) $row['id']]) && (($part === 'files') ? ((string) $row['type'] === 'file upload') : ws_answer_fills($row));
    }), 'name')));
}

/**
 * The same of one record.
 *
 * @param int    $form_id forms.id
 * @param string $part    answers | files
 * @param string $duty    the duty that asks (d_<key>)
 * @return string[]
 */
function ws_keeper_settable($form_id, $part, $duty = '')
{
    $shown = ((int) $form_id > 0) ? ws_keeper_shown_fields($form_id, $duty) : null;

    if (!$shown) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');
    $page_id = (int) db_value("SELECT page_id FROM forms WHERE id = '" . (int) $form_id . "'");

    return ws_keeper_settable_of(ws_answer_fields_optioned((array) db_items("SELECT id, name, type, multiple FROM form_fields WHERE page_id = '" . $page_id . "' ORDER BY sort_order, id"), $page_id), $shown, $part);
}

/**
 * Why a change of a form record names a field its run may not set. A refused
 * name is answered alike, whatever it is, with the names the run may set; a
 * record not opened yet says to open it.
 *
 * @param array    $change type, action, id, fields
 * @param string[] $opened the records the run opened, "kind:id"
 * @param string   $duty   the duty that asks (d_<key>)
 * @return array what (the name) and said; empty where none is refused
 */
function ws_keeper_field_refused($change, $opened, $duty = '')
{
    if (((string) $change['type'] !== 'form') || in_array((string) $change['action'], array('create', 'delete'), true)) {
        return array();
    }

    $id = (int) $change['id'];
    $type = ws_change_types()['form'];

    foreach ((array) $change['fields'] as $name => $value) {
        $name = (string) $name;
        $shape = 'field answers, with value a JSON object of field name => answer, {"name": "answer"}';

        if (!ws_change_field($type, $name)) {
            return array('what' => $name, 'said' => 'Refused: ' . (($name === '') ? 'the change names no field.' : '"' . mb_substr($name, 0, 100) . '" is no field that a form record takes.') . ' Its answers go together in ' . $shape . '.');
        }

        if (!in_array($name, array('answers', 'files'), true)) {
            continue;
        }

        $parts = is_string($value) ? json_decode($value, true) : $value;

        if (!is_array($parts) || !$parts || isset($parts[0])) {
            return array('what' => $name, 'said' => 'Refused: ' . $name . ' is no JSON object that names a field. ' . (($name === 'files')
                ? 'The files of a form go in field files, with value a JSON object of field name => file.' : 'A form\'s answers go together in ' . $shape . '.'));
        }

        $can = ws_keeper_settable($id, $name, $duty);
        $none = array_values(array_diff(array_map('strval', array_keys($parts)), $can));

        if (!$none) {
            continue;
        }

        if (($id > 0) && !in_array('form:' . $id, (array) $opened, true)) {
            $then = 'Open the record with read_record for those you can set, or leave it out.';
        } elseif (!$can) {
            $then = 'You can set none of its ' . $name . ': leave it out, or hand the matter over.';
        } else {
            $then = 'Those you can set are: ' . implode(', ', array_slice($can, 0, 30)) . ((count($can) > 30) ? ' and ' . (count($can) - 30) . ' more' : '') . '. Use one of them, leave it out, or hand the matter over.';
        }

        return array('what' => $none[0], 'said' => 'Refused: there is no field named "' . mb_substr($none[0], 0, 100) . '" that you can set here. ' . $then);
    }

    return array();
}
