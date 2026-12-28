<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - translations written by an assistant's job (the area
 * "Translations" of the flow box "Complete with an assistant"). A page's or
 * a collection record's texts in the site's translation store
 * (includes/translate/) are a change of the catalogue (changes.php): kind
 * translation for a page, record_translation for a record, one field for
 * each target language, holding the record's texts by string id. The change
 * is written through the store's own functions, checked as every engine's
 * answer is, and undone like any field change: the texts are put back as
 * they were, each with the engine that wrote it (an engine's own text keeps
 * the mark its terms ask for), a text that had no translation loses the one
 * written.
 *
 * Here too: the tool write_translation and the source texts read_record
 * gives, the list filter "Translation missing", the languages a box may be
 * narrowed to, and the difference drawer's language tabs.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most texts of one record a translation change holds. */
define('WS_ASSIST_TR_TEXTS_MAX', 300);

/** Seconds a list may spend collecting the texts of the pages. */
define('WS_ASSIST_TR_COLLECT', 10);

/** The longest translated text, in characters. */
define('WS_ASSIST_TR_TEXT_MAX', 20000);

/** The texts a language tab of the drawer shows before "… N more". */
define('WS_ASSIST_TR_FOLD', 3);

/** The engine name a job's translation is stored with. */
define('WS_ASSIST_TR_ENGINE', 'assistant');

/**
 * The record kind a translation kind writes the texts of, and back. Pure.
 *
 * @return array translation kind => record kind
 */
function ws_assist_tr_kinds()
{
    return array('translation' => 'page', 'record_translation' => 'form');
}

/**
 * The translation kind of a record kind ('' for none). Pure.
 *
 * @param string $type page | form
 * @return string
 */
function ws_assist_tr_kind_of($type)
{
    $kind = array_search((string) $type, ws_assist_tr_kinds(), true);

    return ($kind === false) ? '' : (string) $kind;
}

/**
 * The record kind an item of a job is kept under for a change of this
 * kind: a translation is its page's or record's, as are a page's text and
 * a review date (assist_page_text.php), any other its own. Pure.
 *
 * @param string $type
 * @return string
 */
function ws_assist_item_type($type)
{
    $kinds = ws_assist_tr_kinds() + (function_exists('ws_assist_pt_item_kinds') ? ws_assist_pt_item_kinds() : array());

    return $kinds[(string) $type] ?? (string) $type;
}

/**
 * The target languages: the enabled ones but the source, code => label.
 *
 * @return array
 */
function ws_assist_tr_languages()
{
    if (!function_exists('pg_tr_ready') || !pg_tr_ready()) {
        return array();
    }

    $source = pg_tr_source_language();
    $out = array();

    // Read on every catalogue build, so the store's files are not loaded
    // for the labels: the language's own label, else its code.
    foreach (pg_tr_languages() as $code => $row) {
        if ((string) $code !== $source) {
            $out[(string) $code] = ((string) ($row['label'] ?? '') !== '') ? (string) $row['label'] : strtoupper((string) $code);
        }
    }

    return $out;
}

/**
 * The target languages as the canvas offers them: {code, label}, the code
 * in lower case as a box keeps it.
 *
 * @return array[]
 */
function ws_assist_tr_languages_offered()
{
    $out = array();

    foreach (ws_assist_tr_languages() as $code => $label) {
        $out[] = array('code' => strtolower((string) $code), 'label' => (string) $label);
    }

    return $out;
}

/**
 * The fields of a translation kind: one for each target language, named by
 * its code in lower case. Pure.
 *
 * @param array $languages code => label
 * @return array name => [texts, [at most, longest], label, __tr:code]
 */
function ws_assist_tr_fields($languages)
{
    $out = array();

    foreach ((array) $languages as $code => $label) {
        $out[strtolower((string) $code)] = array('texts', array(WS_ASSIST_TR_TEXTS_MAX, WS_ASSIST_TR_TEXT_MAX), (string) $label, '__tr:' . $code);
    }

    return $out;
}

/**
 * The two kinds of the catalogue (ws_change_types()), none on a site that
 * translates into no language.
 *
 * @param array $languages code => label
 * @return array
 */
function ws_assist_tr_types($languages)
{
    $fields = ws_assist_tr_fields($languages);

    if (empty($fields)) {
        return array();
    }

    return array(
        // A page's own texts: its body, title and description as the
        // Translations screen lists them.
        'translation' => array(
            'label'   => lang('Translation'),
            'area'    => 'translations', 'hint' => 'a page\'s',
            'right'   => '',
            'tag'     => 'page',
            'table'   => 'page',
            'key'     => 'page_id',
            'actions' => array('update'),
            'names'   => array('page_name'),
            'fields'  => $fields,
        ),
        // A collection record's texts (owner form_records of its form).
        'record_translation' => array(
            'label'   => lang('Translation'),
            'area'    => 'translations',
            'right'   => 'forms',
            'tag'     => 'form',
            'table'   => 'forms',
            'actions' => array('update'),
            'names'   => array('reference_code'),
            'fields'  => $fields,
        ),
    );
}

/**
 * The condition on translation_uses u for a record's own texts: a page's
 * body and search fields, a record's fields among its form's records. Pure.
 *
 * @param string $kind    translation | record_translation
 * @param int    $id      page id or record id
 * @param int    $form_id the record's form page, for a record
 * @return string SQL
 */
function ws_assist_tr_owner_where($kind, $id, $form_id = 0)
{
    if ($kind === 'record_translation') {
        return "u.owner_type = 'form_records' AND u.owner_id = '" . (int) $form_id . "' AND u.field LIKE 'r" . (int) $id . ":%'";
    }

    return "u.owner_type IN ('page', 'page_seo') AND u.owner_id = '" . (int) $id . "'";
}

/**
 * A map of texts by string id as a change keeps it: ids in order, texts as
 * strings. Pure.
 *
 * @param mixed $map
 * @return array id => text
 */
function ws_assist_tr_map($map)
{
    $out = array();

    foreach ((array) $map as $id => $text) {
        if (((int) $id > 0) && is_scalar($text)) {
            $out[(int) $id] = (string) $text;
        }
    }

    ksort($out);

    return $out;
}

/**
 * Texts given for a field: an object (or its JSON) of string id => text,
 * each id once, within the field's limits; null when it is none. An empty
 * text takes a translation away (an undo writes it). Pure.
 *
 * @param array $field [texts, [at most, longest], ...]
 * @param mixed $value
 * @return array|null
 */
function ws_assist_tr_value($field, $value)
{
    if (is_string($value) && (trim($value) !== '') && (trim($value)[0] === '{')) {
        $value = json_decode(trim($value), true);
    }

    if (!is_array($value) || (count($value) > (int) $field[1][0])) {
        return null;
    }

    $out = array();

    foreach ($value as $id => $text) {
        if (!preg_match('/^[1-9][0-9]{0,9}$/', (string) $id) || (!is_scalar($text) && ($text !== null))) {
            return null;
        }

        $text = trim(str_replace("\r\n", "\n", (string) $text));

        if (mb_strlen($text) > (int) $field[1][1]) {
            return null;
        }

        $out[(int) $id] = $text;
    }

    ksort($out);

    return $out;
}

/**
 * The texts given laid over the ones the record holds, so a change keeps
 * the whole set as it will be; ids the record does not use are named.
 * With the record's sources each text given is cleaned as the store cleans
 * it on write (pg_tr_sanitize_incoming()), so the set kept is the one the
 * record holds once applied: the stale check of an Undo compares the two.
 * A text the cleaning would empty is kept as given, for the check to
 * refuse rather than to take a translation away. Pure.
 *
 * @param array $from    id => text, the record's
 * @param array $to      id => text, given
 * @param array $sources id => [text, format], the record's __tr_sources
 * @return array to (the set), unknown (ids)
 */
function ws_assist_tr_merge($from, $to, $sources = array())
{
    $from = ws_assist_tr_map($from);
    $to = ws_assist_tr_map($to);
    $unknown = array_values(array_diff(array_keys($to), array_keys($from)));

    foreach ($to as $id => $text) {
        if (($text !== '') && isset($sources[$id])) {
            pg_tr_load();
            $clean = pg_tr_sanitize_incoming($text, (string) ($sources[$id]['format'] ?? 'text'));
            $to[$id] = ($clean !== '') ? $clean : $text;
        }
    }

    $set = array_replace($from, array_intersect_key($to, $from));
    ksort($set);

    return array('to' => $set, 'unknown' => $unknown);
}

/**
 * The ids whose text a change alters. Pure.
 *
 * @param array $from
 * @param array $to
 * @return int[]
 */
function ws_assist_tr_changed($from, $to)
{
    $from = ws_assist_tr_map($from);
    $out = array();

    foreach (ws_assist_tr_map($to) as $id => $text) {
        if ((string) ($from[$id] ?? '') !== $text) {
            $out[] = $id;
        }
    }

    return $out;
}

/**
 * A stored change's language laid against the record now. A text belongs to
 * every record that shows it, so another record's change may have
 * translated it meanwhile: that translation is kept and no longer part of
 * this change. Texts the change does not alter are taken as they are now.
 * Pure.
 *
 * @param array $item the change's field: name, from, to
 * @param mixed $now  id => text, the record's
 * @return array|null the field with from and to over the texts of now; null
 *                    when a text it replaces was written anew or is gone
 */
function ws_assist_tr_item_now($item, $now)
{
    $from = ws_assist_tr_map($item['from'] ?? array());
    $to = ws_assist_tr_map($item['to'] ?? array());
    $now = ws_assist_tr_map($now);
    $set = $now;

    foreach (ws_assist_tr_changed($from, $to) as $id) {
        $was = $from[$id] ?? '';

        if (!isset($now[$id])) {
            return null;
        }

        if ($now[$id] === $was) {
            $set[$id] = $to[$id];
        } elseif (($now[$id] !== $to[$id]) && ($was !== '')) {
            return null;
        }
    }

    return array('from' => $now, 'to' => $set) + $item;
}

/**
 * Reads a record's texts into its row for a translation kind: __tr_sources
 * (id => [text, format], in the order the record draws them), __tr:<code>
 * (id => translation, '' for none), __tr_engines:<code> (id => the engine
 * that wrote it) and __tr_reviewed:<code> (ids reviewed).
 *
 * @param string $kind
 * @param array  $row  the page or forms row
 * @return array the row
 */
function ws_assist_tr_record($kind, $row)
{
    $row['__tr_sources'] = array();
    $languages = ws_assist_tr_languages();

    foreach ($languages as $code => $label) {
        $row['__tr:' . $code] = array();
        $row['__tr_engines:' . $code] = array();
        $row['__tr_reviewed:' . $code] = array();
    }

    if (empty($languages)) {
        return $row;
    }

    $where = ws_assist_tr_owner_where($kind, (int) $row['id'], (int) ($row['page_id'] ?? 0));
    $sources = (array) db_items("SELECT s.id, s.source_text, s.format, MIN(u.position) AS position
        FROM translation_uses u JOIN translation_strings s ON s.id = u.string_id
        WHERE " . $where . " GROUP BY s.id, s.source_text, s.format ORDER BY position, s.id LIMIT " . WS_ASSIST_TR_TEXTS_MAX);

    foreach ($sources as $source) {
        $row['__tr_sources'][(int) $source['id']] = array('text' => (string) $source['source_text'], 'format' => (string) $source['format']);
    }

    $ids = array_keys($row['__tr_sources']);

    foreach ($languages as $code => $label) {
        $row['__tr:' . $code] = array_fill_keys($ids, '');
    }

    if (!empty($ids)) {
        $codes = "'" . implode("', '", array_map('e', array_keys($languages))) . "'";

        foreach ((array) db_items("SELECT string_id, language, text, engine, status FROM translations WHERE string_id IN (" . implode(',', $ids) . ") AND language IN (" . $codes . ")") as $text) {
            $row['__tr:' . $text['language']][(int) $text['string_id']] = (string) $text['text'];
            $row['__tr_engines:' . $text['language']][(int) $text['string_id']] = (string) $text['engine'];

            if ((string) $text['status'] === 'reviewed') {
                $row['__tr_reviewed:' . $text['language']][] = (int) $text['string_id'];
            }
        }
    }

    foreach ($languages as $code => $label) {
        ksort($row['__tr:' . $code]);
    }

    return $row;
}

/**
 * May the person write a record's translations? The Translations screen is
 * a manager's, and the record's folder must be one they may edit (a
 * record's: its form page's).
 *
 * @param array  $viewer
 * @param string $kind
 * @param int    $id
 * @return bool
 */
function ws_assist_tr_allowed($viewer, $kind, $id)
{
    if ((int) $viewer['role'] > 2) {
        return false;
    }

    if ((int) $id <= 0) {
        return true;
    }

    $folder = ($kind === 'record_translation')
        ? db_value("SELECT p.page_folder FROM forms f JOIN page p ON p.page_id = f.page_id WHERE f.id = '" . (int) $id . "'")
        : db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) $id . "'");

    return ($folder !== null) && ($folder !== false) && pg_folder_edit_access($folder, $viewer['id'], $viewer['role']);
}

/**
 * Is it an engine name the store keeps (translations.engine)? Pure.
 *
 * @param mixed $engine
 * @return bool
 */
function ws_assist_tr_engine_ok($engine)
{
    return is_string($engine) && (bool) preg_match('/^[a-z0-9_.-]{1,32}$/', $engine);
}

/**
 * The engine of each text a change replaces, kept on the change (its
 * field's from_engines) so an Undo writes the text back with it: a text a
 * translation engine wrote keeps that engine, and the page its mark. Only
 * texts the change alters that had a translation. Pure.
 *
 * @param array $engines id => engine, the record's __tr_engines:<code>
 * @param array $from    id => text, the record's
 * @param array $to      id => text, the change's
 * @return array id => engine
 */
function ws_assist_tr_from_engines($engines, $from, $to)
{
    $from = ws_assist_tr_map($from);
    $out = array();

    foreach (ws_assist_tr_changed($from, $to) as $id) {
        $engine = $engines[$id] ?? null;

        if ((($from[$id] ?? '') !== '') && ws_assist_tr_engine_ok($engine)) {
            $out[$id] = $engine;
        }
    }

    return $out;
}

/**
 * The values of a change laid against the record, with the engines an
 * Undo writes its texts back with (a reversed field's to_engines, see
 * ws_agent_undo_reverse()) under __engines. A change stored without them,
 * and every change that is not an Undo, adds nothing. Pure.
 *
 * @param array $values name => new value
 * @param array $fields the change's fields
 * @return array the values
 */
function ws_assist_tr_values_engines($values, $fields)
{
    foreach ((array) $fields as $item) {
        if (is_array($item['to_engines'] ?? null) && !empty($item['to_engines'])) {
            $values['__engines'][(string) $item['name']] = $item['to_engines'];
        }
    }

    return $values;
}

/**
 * The engine a text of a change is written with: the one an Undo puts
 * back (ws_assist_tr_values_engines()), else the assistant's. Pure.
 *
 * @param array  $values
 * @param string $name the language field
 * @param int    $id   the string id
 * @return string
 */
function ws_assist_tr_engine_for($values, $name, $id)
{
    $engine = $values['__engines'][(string) $name][(int) $id] ?? null;

    return ws_assist_tr_engine_ok($engine) ? $engine : WS_ASSIST_TR_ENGINE;
}

/**
 * Why a translation change cannot be written, '' when it can: each altered
 * text must be one of the record's, not a reviewed translation (that one
 * is kept), and pass the check every engine's answer passes.
 *
 * @param array $record ws_change_record()
 * @param array $values language field => id => text
 * @return string
 */
function ws_assist_tr_check($record, $values)
{
    pg_tr_load();

    foreach (ws_assist_tr_languages() as $code => $label) {
        $name = strtolower($code);

        if (!isset($values[$name])) {
            continue;
        }

        foreach (ws_assist_tr_changed($record['__tr:' . $code] ?? array(), $values[$name]) as $id) {
            $source = $record['__tr_sources'][$id] ?? null;
            $text = (string) $values[$name][$id];

            if ($source === null) {
                return lang('A text of the translation is not one of the record\'s texts.');
            }

            if (in_array($id, (array) ($record['__tr_reviewed:' . $code] ?? array()), true)) {
                return lang(array('string' => 'The translation of "{var:1}" was reviewed and is kept. Change it on the Translations screen.', 'vars' => mb_substr($source['text'], 0, 80)));
            }

            if ($text === '') {
                continue;
            }

            $error = ws_assist_tr_text_error($source['text'], $text, $source['format'], pg_tr_keep_terms($code));

            if ($error !== '') {
                return ws_assist_tr_refused_text($source['text'], $error);
            }
        }
    }

    return '';
}

/**
 * Why one translated text cannot be written, '' when it can: the check
 * every engine's answer passes (pg_tr_result_check()), which also refuses a
 * text that shows nothing where its source shows words. Pure.
 *
 * @param string $source     the source text
 * @param string $text       the translation, as given
 * @param string $format     text | inline
 * @param array  $keep_terms pg_tr_keep_terms()
 * @return string '' | empty | placeholders | markup
 */
function ws_assist_tr_text_error($source, $text, $format, $keep_terms = array())
{
    $clean = pg_tr_sanitize_incoming((string) $text, (string) $format);
    $check = pg_tr_result_check((string) $source, $clean, (string) $format, $keep_terms);

    return empty($check['ok']) ? (string) $check['error'] : '';
}

/**
 * Why a text's translation was refused, in words: the store's check names
 * its reason by a code (pg_tr_result_check()), read here as the CSV import
 * reads it. Pure but for lang().
 *
 * @param string $source the source text
 * @param string $error  placeholders | markup | empty
 * @return string
 */
function ws_assist_tr_refused_text($source, $error)
{
    if (!function_exists('pg_tr_csv_import_reason')) {
        pg_tr_load();
    }

    return lang(array('string' => 'The translation of "{var:1}" was refused: {var:2}', 'vars' => array(mb_substr((string) $source, 0, 80), pg_tr_csv_import_reason($error))));
}

/**
 * Why propose_change may not write a translation kind, '' when it may: the
 * texts go through write_translation, which leaves empty texts out, so a
 * job never takes a translation away. The tool's own call passes. Pure.
 *
 * @param string $type     the change kind
 * @param bool   $via_tool called by write_translation
 * @return string what the model is told
 */
function ws_assist_tr_propose_refusal($type, $via_tool)
{
    if ($via_tool || !isset(ws_assist_tr_kinds()[(string) $type])) {
        return '';
    }

    return 'Translations are written with write_translation (type page or form, the language and its texts by id), not with propose_change.';
}

/**
 * Writes the texts a change alters through the store: a text written as a
 * machine translation by the assistant engine (an Undo: by the engine that
 * wrote it before), an empty one taking the translation away. Pages drawing them are drawn again.
 *
 * @param array $viewer
 * @param array $record
 * @param array $values
 * @return array ok, error, id, written
 */
function ws_assist_tr_write($viewer, $record, $values)
{
    pg_tr_load();
    $written = 0;

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    foreach (ws_assist_tr_languages() as $code => $label) {
        $name = strtolower($code);

        foreach (ws_assist_tr_changed($record['__tr:' . $code] ?? array(), $values[$name] ?? array()) as $id) {
            $source = $record['__tr_sources'][$id] ?? null;
            $text = (string) $values[$name][$id];

            if ($source === null) {
                continue;
            }

            if ($text === '') {
                db("DELETE FROM translations WHERE string_id = '" . (int) $id . "' AND language = '" . e($code) . "' AND status = 'machine'");
                pg_tr_invalidate_pages($code);

                // A picture drawn with the emptied text is out of date.
                pg_picture_tr_translations_removed($code);

                $written++;
                continue;
            }

            $clean = pg_tr_sanitize_incoming($text, $source['format']);
            $check = pg_tr_result_check($source['text'], $clean, $source['format'], pg_tr_keep_terms($code));
            $written += pg_tr_save_translation($id, $code, $clean, ws_assist_tr_engine_for($values, $name, $id), 'machine', (int) $viewer['id'], !empty($check['suspicious']) ? 1 : 0) ? 1 : 0;
        }
    }

    if (function_exists('pg_page_cache_mark_dirty')) {
        pg_page_cache_mark_dirty();
    }

    return array('ok' => true, 'error' => '', 'id' => (int) $record['id'], 'written' => $written);
}

function ws_change_write_translation($viewer, $action, $record, $values)
{
    return ws_assist_tr_write($viewer, $record, $values);
}

function ws_change_write_record_translation($viewer, $action, $record, $values)
{
    return ws_assist_tr_write($viewer, $record, $values);
}

/**
 * What read_record adds for a page or a record a job may translate: the
 * source language, the texts by id and, for each language the box may
 * write, the ids that have no translation. Pure but for lang() of none.
 *
 * @param array    $record    ws_assist_tr_record() row
 * @param string   $source    the source language
 * @param string[] $languages the codes the job may write
 * @return array|null
 */
function ws_assist_tr_present($record, $source, $languages)
{
    if (empty($record['__tr_sources']) || empty($languages)) {
        return null;
    }

    $texts = array();
    $missing = array();

    foreach ($record['__tr_sources'] as $id => $text) {
        $texts[] = array('id' => (int) $id, 'text' => (string) $text['text']);
    }

    foreach ($languages as $code) {
        $missing[$code] = array_keys(array_filter((array) ($record['__tr:' . $code] ?? array()), function ($text) {
            return (string) $text === '';
        }));
    }

    return array(
        'source_language' => (string) $source,
        'texts'           => $texts,
        'missing'         => $missing,
        'note'            => 'Write a language\'s texts with write_translation: an object of text id => translation. Keep the markup and {placeholders} as they are.',
    );
}

/**
 * read_record's answer with the record's texts added, for a page or a
 * record of a job whose translations area is not off.
 *
 * @param array  $present ws_ai_record_present()
 * @param array  $job
 * @param string $type    page | form
 * @param int    $id
 * @return array
 */
function ws_assist_tr_read($present, $job, $type, $id)
{
    $kind = ws_assist_tr_kind_of($type);

    if (!empty($present['error']) || ($kind === '') || !isset(ws_change_types()[$kind]) || (ws_assist_gate($job, $kind, 'read', $id) === 'off')) {
        return $present;
    }

    $texts = ws_assist_tr_present((array) ws_change_record($kind, $id), pg_tr_source_language(), ws_assist_tr_codes_open(ws_assist_tr_languages(), ws_assist_job_settings($job)['scope']));

    if ($texts !== null) {
        $present['translations'] = $texts;
    }

    return $present;
}

/**
 * The codes a job may write: the target languages its narrowing keeps.
 * Pure.
 *
 * @param array $languages code => label
 * @param array $scope     ws_assist_scope_normalize()
 * @return string[]
 */
function ws_assist_tr_codes_open($languages, $scope)
{
    $narrowed = (array) ($scope['translations']['languages'] ?? array());
    $out = array();

    foreach (array_keys((array) $languages) as $code) {
        if (empty($narrowed) || in_array(strtolower((string) $code), $narrowed, true)) {
            $out[] = (string) $code;
        }
    }

    return $out;
}

/**
 * The codes the filter "Translation missing" looks at: the target languages
 * the box's narrowing keeps (ws_assist_tr_codes_open()), of those the ones
 * chosen on the filter when any are. A record that lacks only a language
 * the job may not write is no work for it. Pure.
 *
 * @param array    $languages code => label
 * @param string[] $chosen    the filter's codes, lower case
 * @param array    $scope     ws_assist_scope_normalize()
 * @return string[] codes as the store keeps them
 */
function ws_assist_tr_filter_codes($languages, $chosen, $scope)
{
    $chosen = (array) $chosen;
    $out = array();

    foreach (ws_assist_tr_codes_open($languages, $scope) as $code) {
        if (empty($chosen) || in_array(strtolower($code), $chosen, true)) {
            $out[] = $code;
        }
    }

    return $out;
}

/**
 * The tool's arguments as propose_change takes them: the translation kind
 * of the record, the language's field and its texts; an error for a
 * record or language it cannot write. Pure.
 *
 * @param array $args      type, id, language, texts, reason, rule
 * @param array $languages code => label
 * @return array args or error
 */
function ws_assist_tr_tool_args($args, $languages)
{
    $kind = ws_assist_tr_kind_of(strtolower(trim((string) ($args['type'] ?? ''))));
    $wanted = strtolower(trim((string) ($args['language'] ?? '')));
    $codes = array_change_key_case(array_combine(array_keys((array) $languages), array_keys((array) $languages)), CASE_LOWER);

    if ($kind === '') {
        return array('error' => 'type is page or form.');
    }

    if (!isset($codes[$wanted])) {
        return array('error' => 'language is one of: ' . implode(', ', array_keys($codes)) . '.');
    }

    $texts = $args['texts'] ?? array();
    $texts = is_string($texts) ? json_decode($texts, true) : $texts;

    // An empty text would take the text's translation away on approval
    // (the value an undo writes); the tool only writes translations.
    if (is_array($texts)) {
        $texts = array_filter($texts, function ($text) {
            return !(($text === null) || (is_scalar($text) && (trim((string) $text) === '')));
        });
    }

    if (!is_array($texts) || empty($texts)) {
        return array('error' => 'texts is an object of text id => translation, the ids read_record gave.');
    }

    return array(
        'type'   => $kind,
        'action' => 'update',
        'id'     => (int) ($args['id'] ?? 0),
        'field'  => $wanted,
        'value'  => $texts,
        'reason' => (string) ($args['reason'] ?? ''),
        'rule'   => (string) ($args['rule'] ?? ''),
    );
}

/**
 * The filter "Translation missing" on a source: some text of the record
 * has no translation in one of the languages. Pure.
 *
 * @param array    $source    ws_assist_source_sql() row (translation: page | record)
 * @param string[] $languages codes
 * @return string SQL
 */
function ws_assist_tr_missing_sql($source, $languages)
{
    $languages = array_values(array_filter(array_map('strval', (array) $languages), 'strlen'));

    if (empty($languages) || !in_array((string) ($source['translation'] ?? ''), array('page', 'record'), true)) {
        return '0 = 1';
    }

    $owner = ($source['translation'] === 'record')
        ? "u.owner_type = 'form_records' AND u.owner_id = forms.page_id AND u.field LIKE CONCAT('r', forms.id, ':%')"
        : "u.owner_type IN ('page', 'page_seo') AND u.owner_id = page.page_id";
    $parts = array();

    foreach ($languages as $code) {
        $parts[] = "NOT EXISTS (SELECT 1 FROM translations t WHERE t.string_id = u.string_id AND t.language = '" . e($code) . "')";
    }

    return "EXISTS (SELECT 1 FROM translation_uses u WHERE " . $owner . " AND (" . implode(' OR ', $parts) . "))";
}

/**
 * Whose texts a list has to collect before "Translation missing" is asked:
 * 'records:<form>', 'pages', or '' when it asks no such thing. Pure.
 *
 * @param array   $source  ws_assist_source_sql() row
 * @param array[] $filters ws_assist_filters_normalize()
 * @return string
 */
function ws_assist_tr_collect_scope($source, $filters)
{
    if (!in_array('translation_missing', array_column((array) $filters, 'kind'), true)) {
        return '';
    }

    if ((string) ($source['translation'] ?? '') === 'record') {
        return 'records:' . (int) ($source['form'] ?? 0);
    }

    return ((string) ($source['translation'] ?? '') === 'page') ? 'pages' : '';
}

/**
 * Collects the texts of a list's records as they are now. A save collects
 * them only for a language set to translate on save, and the Translations
 * screen when somebody has it look, so a new record had no text here and
 * nothing missing. Pages: the last changed first, for WS_ASSIST_TR_COLLECT
 * seconds; the rest keeps what was collected before.
 *
 * @param array   $source  ws_assist_source_sql() row
 * @param array[] $filters ws_assist_filters_normalize()
 */
function ws_assist_tr_collect($source, $filters)
{
    $scope = ws_assist_tr_collect_scope($source, $filters);

    if (($scope === '') || !pg_tr_ready()) {
        return;
    }

    pg_tr_load();

    if ($scope !== 'pages') {
        pg_tr_scope_extract($scope);

        return;
    }

    $pages = array_column(pg_tr_translatable_pages(), 'page_timestamp', 'page_id');
    $until = microtime(true) + WS_ASSIST_TR_COLLECT;
    $memo = array();
    arsort($pages);

    foreach (array_keys($pages) as $page_id) {
        pg_tr_extract_page((int) $page_id, $memo);

        if (microtime(true) >= $until) {
            break;
        }
    }
}

/**
 * The language tabs of a translation change in the drawer: one a language
 * it writes, its source texts beside the assistant's, the first
 * WS_ASSIST_TR_FOLD shown and the rest counted. Pure but for lang().
 *
 * @param array      $types  ws_change_types()
 * @param string     $type
 * @param array[]    $fields ws_ai_changes.fields (name, from, to)
 * @param array|null $record ws_change_record()
 * @param string     $source the source language's label
 * @return array[]
 */
function ws_assist_tr_diff_tabs($types, $type, $fields, $record, $source)
{
    $tabs = array();

    foreach ((array) $fields as $item) {
        $name = (string) ($item['name'] ?? '');
        $field = $types[$type]['fields'][$name] ?? null;

        if (!$field) {
            continue;
        }

        $code = substr((string) $field[3], 5);
        $from = ws_assist_tr_map($item['from'] ?? array());
        $to = ws_assist_tr_map($item['to'] ?? array());
        $rows = array();

        foreach (ws_assist_tr_changed($from, $to) as $id) {
            $text = $record['__tr_sources'][$id]['text'] ?? '';
            $rows[] = array('source' => ws_assist_diff_text($type, $name, array('long'), $text), 'text' => ws_assist_diff_text($type, $name, array('long'), $to[$id]), 'new' => ((string) ($from[$id] ?? '') === ''));
        }

        $new = count(array_filter($rows, function ($row) {
            return $row['new'];
        }));

        $tabs[] = array(
            'name'     => $name,
            'label'    => lang(array('string' => 'Translation {var:1}', 'vars' => strtoupper($code))),
            'count'    => count($rows),
            'counted'  => ($new === count($rows)) ? lang(array('string' => '{var:1} new', 'vars' => $new)) : lang(array('string' => '{var:1} changed', 'vars' => count($rows))),
            'texts'    => array_slice($rows, 0, WS_ASSIST_TR_FOLD),
            'more'     => max(0, count($rows) - WS_ASSIST_TR_FOLD),
            'source'   => (string) $source,
            'language' => (string) $field[2],
            'editable' => false,
            'raw'      => '',
            'long'     => true,
        );
    }

    return $tabs;
}

/**
 * A language tab's pane: "Source · <language>" beside "The assistant's
 * translation · <language>", a text a line, "… N more" under each side.
 * Pure but for lang().
 *
 * @param array  $tab ws_assist_tr_diff_tabs()
 * @param string $id  the pane's id
 * @param bool   $hidden
 * @return string
 */
function ws_assist_tr_pane_html($tab, $id, $hidden)
{
    $side = function ($key, $mark) use ($tab) {
        $html = '';

        foreach ($tab['texts'] as $row) {
            $html .= '<p class="ws-diff-line">' . ($mark ? '<ins>' . h($row[$key]) . '</ins>' : h($row[$key])) . '</p>';
        }

        if ($tab['more'] > 0) {
            $html .= '<p class="pg-text-meta ws-diff-line">' . h($mark
                ? lang(array('string' => '… {var:1} more', 'vars' => (int) $tab['more']))
                : lang(array('string' => '… {var:1} more text{suffix:1}', 'vars' => (int) $tab['more'], 'suffix' => ((int) $tab['more'] === 1) ? '' : 's'))) . '</p>';
        }

        return $html;
    };

    return '<div class="ws-diff-pane" role="tabpanel" id="' . h($id) . '" data-field="' . h($tab['name']) . '"' . ($hidden ? ' hidden' : '') . '>'
        . '<div class="ws-diff-cols">'
        . '<section class="ws-diff-col"><h6 class="pg-field-label">' . h(lang(array('string' => 'Source · {var:1}', 'vars' => $tab['source']))) . '</h6><div class="ws-diff-text">' . $side('source', false) . '</div></section>'
        . '<section class="ws-diff-col"><h6 class="pg-field-label">' . h(lang(array('string' => 'The assistant\'s translation · {var:1}', 'vars' => $tab['language']))) . '</h6><div class="ws-diff-text">' . $side('text', true) . '</div></section>'
        . '</div></div>';
}

/**
 * A translation change's row on the work card: the title with the
 * languages it writes ("Winter care · EN, DE"). Pure.
 *
 * @param string $title
 * @param array  $change ws_ai_changes row
 * @return string
 */
function ws_assist_tr_card_title($title, $change)
{
    $codes = array();

    foreach ((array) json_decode((string) ($change['fields'] ?? ''), true) as $item) {
        if (is_array($item) && ((string) ($item['name'] ?? '') !== '')) {
            $codes[] = strtoupper((string) $item['name']);
        }
    }

    return empty($codes) ? (string) $title : $title . ' · ' . implode(', ', array_unique($codes));
}
