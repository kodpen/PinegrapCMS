<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the answers of a form's record a change gives beside its texts:
 * a date, a time and a date and time, read in the site's time zone and kept as
 * the form keeps them, and a choice of one answer or of several, held to its
 * field's options; each refused by the field's name. And what a record gets that the
 * Site keeper publishes, so that its page shows it: the Status the page asks
 * for, and this moment in a date it holds a record back to and that is empty.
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

/**
 * Is this a field of a stored record or a new submission that a change's
 * answers fill: a text, a date, a time, or a choice of one answer or of
 * several? Pure.
 *
 * @param array $field form_fields row: type, multiple, and the options of a
 *                     choice of several (ws_answer_fields_optioned())
 * @return bool
 */
function ws_answer_fills($field)
{
    $type = (string) ($field['type'] ?? '');

    return in_array($type, array('text box', 'text area', 'email address'), true) || ws_answer_is_date($type) || ws_answer_is_choice($field) || ws_answer_is_several($field);
}

/**
 * A choice of one answer? Pure.
 *
 * @param array $field form_fields row: type, multiple
 * @return bool
 */
function ws_answer_is_choice($field)
{
    $type = (string) ($field['type'] ?? '');

    return ($type === 'radio button') || (($type === 'pick list') && empty($field['multiple']));
}

/**
 * A choice of several answers: check boxes, or a pick list that takes more
 * than one? A single box is a person's own statement and is none. Pure.
 *
 * @param array $field type, multiple, options
 * @return bool
 */
function ws_answer_is_several($field)
{
    $type = (string) ($field['type'] ?? '');

    return (($type === 'check box') || (($type === 'pick list') && !empty($field['multiple']))) && (count((array) ($field['options'] ?? array())) > 1);
}

/**
 * Fields with the options of their choices of several, by which such a field
 * is told from a single box.
 *
 * @param array[] $fields form_fields rows: id, type, multiple
 * @param int     $form_id
 * @return array[]
 */
function ws_answer_fields_optioned($fields, $form_id)
{
    $options = null;

    foreach ((array) $fields as $at => $field) {
        if (((string) $field['type'] === 'check box') || (((string) $field['type'] === 'pick list') && !empty($field['multiple']))) {
            $options = $options ?? ws_answer_options($form_id);
            $fields[$at]['options'] = $options[(int) $field['id']] ?? array();
        }
    }

    return $fields;
}

/**
 * The answers of a choice of several, as a change carries them: one a line.
 * Pure.
 *
 * @param string $answer
 * @return string[]
 */
function ws_answer_lines($answer)
{
    return array_values(array_filter(array_map('trim', explode("\n", (string) $answer)), 'strlen'));
}

/**
 * What was given for a choice of several, one a line in the form's order: a
 * list, or a text with its answers on lines, between "|" or between commas,
 * where an option may hold a comma itself. Pure.
 *
 * @param string[] $options
 * @param mixed    $answer
 * @return string|null null when one of them is no option
 */
function ws_answer_several_text($options, $answer)
{
    $by_name = array();

    foreach ($options as $option) {
        $by_name += array(mb_strtolower(trim((string) $option), 'UTF-8') => (string) $option);
    }

    $read = function ($parts) use ($by_name, $options) {
        $found = array();

        foreach ($parts as $part) {
            $part = is_scalar($part) ? mb_strtolower(trim((string) $part), 'UTF-8') : null;

            if ($part === '') {
                continue;
            }

            if (($part === null) || !isset($by_name[$part])) {
                return null;
            }

            $found[] = $by_name[$part];
        }

        return implode("\n", array_unique(array_intersect($options, $found)));
    };

    if (is_array($answer)) {
        return $read($answer);
    }

    $text = $read(array($answer)) ?? $read(preg_split('/[\r\n|]+/', (string) $answer));

    if ($text !== null) {
        return $text;
    }

    // Between commas: the longest option that starts at each part. The spaces
    // beside a comma tell nothing, so "1,5 kg" is found as it is written.
    $close = function ($text) {
        return mb_strtolower(trim((string) preg_replace('/\s*,\s*/', ',', (string) $text)), 'UTF-8');
    };
    $by_close = array();

    foreach ($options as $option) {
        $by_close += array($close($option) => (string) $option);
    }

    $parts = explode(',', $close($answer));
    $found = array();

    while ($parts) {
        for ($length = count($parts); $length > 1; $length--) {
            if (isset($by_close[implode(',', array_slice($parts, 0, $length))])) {
                break;
            }
        }

        $part = implode(',', array_splice($parts, 0, $length));
        $found[] = $by_close[$part] ?? $part;
    }

    return $read($found);
}

/**
 * Answers with those of the choices of several as a change carries them
 * (ws_answer_several_text()); one that is no option is refused with the
 * options, unless the record holds just that answer already.
 *
 * @param mixed      $answers field name => answer, as given
 * @param int        $form_id
 * @param array|null $record  ws_change_record() of a stored record
 * @return array answers, error
 */
function ws_answers_several($answers, $form_id, $record = null)
{
    if (!is_array($answers) || ((int) $form_id <= 0)) {
        return array('answers' => $answers, 'error' => '');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');

    foreach (ws_answer_fields_optioned((array) pg_submitted_form_fields((int) $form_id), $form_id) as $field) {
        $name = (string) $field['name'];

        if (($answers[$name] ?? null) === null || !ws_answer_is_several($field)) {
            continue;
        }

        if (is_string($answers[$name]) && ($answers[$name] === ($record['__answers'][$name] ?? null))) {
            continue;
        }

        $text = ws_answer_several_text($field['options'], $answers[$name]);

        if ($text === null) {
            return array('answers' => $answers, 'error' => ws_answer_choice_refusal($field['options'], "\n", $name));
        }

        // The answers it has already, in the order they are stored.
        $kept = ws_answer_lines($record['__answers'][$name] ?? '');
        $same = $kept && (array_diff($kept, ws_answer_lines($text)) === array_diff(ws_answer_lines($text), $kept));
        $answers[$name] = $same ? implode("\n", $kept) : $text;
    }

    return array('answers' => $answers, 'error' => '');
}

/**
 * The options of a form's choice fields, but for a field that points at other
 * records: its choices are asked of its kind.
 *
 * @param int $form_id
 * @return array field id => values
 */
function ws_answer_options($form_id)
{
    $out = array();
    $kinds = pg_coll_field_kinds((int) $form_id);

    foreach ((array) db_items("SELECT f.id, o.value FROM form_fields f INNER JOIN form_field_options o ON o.form_field_id = f.id
        WHERE f.page_id = '" . (int) $form_id . "' AND f.type IN ('radio button', 'pick list', 'check box') ORDER BY o.sort_order, o.id") as $row) {
        if ((string) ($kinds[(int) $row['id']]['kind'] ?? '') === '') {
            $out[(int) $row['id']][] = (string) $row['value'];
        }
    }

    return $out;
}

/**
 * Why a choice field does not take an answer, '' when it does. Pure but for
 * the words.
 *
 * @param array|null $options the field's values, null where they are not known here
 * @param string     $answer
 * @param string     $name
 * @param bool       $several takes several answers, one a line
 * @return string
 */
function ws_answer_choice_refusal($options, $answer, $name, $several = false)
{
    if (!$options || ((string) $answer === '') || ($several ? !array_diff(ws_answer_lines($answer), $options) : in_array((string) $answer, $options, true))) {
        return '';
    }

    return lang(array('string' => 'The answer to {var:1} is not one of the choices the field offers.', 'vars' => (string) $name))
        . ' ' . ws_answer_options_said($options);
}

/**
 * Does a field point at one record, product or page? Pure.
 *
 * @param array $field type, multiple, kind (its kind on a collection)
 * @return bool
 */
function ws_answer_points($field)
{
    return ws_answer_is_choice($field) && in_array((string) ($field['kind'] ?? ''), array('reference', 'product', 'page'), true);
}

/**
 * The code a pointing field keeps for an answer: the code itself, or the one
 * record the field offers under this name. Pure.
 *
 * @param array  $choices code => name
 * @param string $answer
 * @return string|null null when it names none, or several
 */
function ws_answer_pointed($choices, $answer)
{
    $answer = trim((string) $answer);

    if (($answer === '') || isset($choices[$answer])) {
        return $answer;
    }

    $found = array_keys(array_map(function ($name) {
        return mb_strtolower(trim((string) $name), 'UTF-8');
    }, (array) $choices), mb_strtolower($answer, 'UTF-8'), true);

    return (count($found) === 1) ? (string) $found[0] : null;
}

/**
 * What a pointing field may be answered with by this person: a record of a
 * collection they may edit, else one every visitor is offered; a product on
 * sale; a page every visitor may open. No other is named to them.
 *
 * @param array  $viewer id, role
 * @param array  $kind   pg_coll_field_kinds() entry
 * @param string $asked  the answer, read by itself past the newest 500
 * @return array code => name
 */
function ws_answer_choices($viewer, $kind, $asked = '')
{
    if ($kind['kind'] === 'product') {
        return pg_coll_product_options();
    }

    if ($kind['kind'] === 'page') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reference_titles.php');
        $public = array();
        $out = array();

        foreach ((array) db_items("SELECT page.page_id, page.page_name, page.page_folder FROM page INNER JOIN folder ON folder.folder_id = page.page_folder
            WHERE folder.folder_archived = '0'" . pg_designer_not_binned_sql('page.page_folder') . " ORDER BY page.page_id DESC LIMIT 500") as $page) {
            $folder = (int) $page['page_folder'];
            $public[$folder] = $public[$folder] ?? pg_form_reference_folder_public($folder);

            if ($public[$folder]) {
                $out[(int) $page['page_id']] = (string) $page['page_name'];
            }
        }

        return $out;
    }

    $form = (int) $kind['reference_page_id'];
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/reference_choices.php');
    $shown = ws_answer_form_open($viewer, $form) ? null : pg_reference_shown_sql($form, true);

    return pg_reference_with_asked(pg_coll_reference_options($form, $shown), $asked, function ($codes) use ($form, $shown) {
        $codes = array_filter($codes, function ($code) {
            return strlen($code) <= 10;
        });

        return !$codes ? array() : pg_coll_reference_options($form, "forms.reference_code IN ('" . implode("', '", array_map('escape', $codes)) . "')"
            . (($shown === null) ? '' : ' AND ' . $shown));
    });
}

/**
 * May this person edit the form a record belongs to?
 *
 * @param array $viewer id, role
 * @param int   $form_id
 * @return bool
 */
function ws_answer_form_open($viewer, $form_id)
{
    $folder = db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) $form_id . "'");

    return is_numeric($folder) && pg_page_person_edit_access((int) $form_id, (int) $folder, (int) $viewer['id'], (int) $viewer['role']);
}

/**
 * Answers with the names of the records, products and pages they point at
 * turned into the codes a form keeps. One that names none is refused with
 * what the field may be answered with, and so is a required one left out of a
 * new record: nobody could publish it. A form the person may not edit is left
 * as given, for its own refusal, which names nothing.
 *
 * @param array $viewer  id, role
 * @param mixed $answers field name => answer, as given
 * @param int   $form_id
 * @param bool  $new     a new record of a collection
 * @return array answers, error
 */
function ws_answers_pointed($viewer, $answers, $form_id, $new = false)
{
    $kinds = pg_coll_field_kinds((int) $form_id);

    if (!is_array($answers) || !$kinds || !ws_answer_form_open($viewer, $form_id)) {
        return array('answers' => $answers, 'error' => '');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');

    foreach ((array) pg_submitted_form_fields((int) $form_id) as $field) {
        $name = (string) $field['name'];
        $kind = $kinds[(int) $field['id']] ?? array('kind' => '');
        $answer = $answers[$name] ?? '';

        if (!is_scalar($answer) || !ws_answer_points($field + $kind)) {
            continue;
        }

        $missing = (trim((string) $answer) === '');

        if ($missing && (!$new || empty($field['required']))) {
            continue;
        }

        $choices = ws_answer_choices($viewer, $kind, (string) $answer);
        $code = ws_answer_pointed($choices, $answer);

        // With nothing to choose yet the record is saved without it.
        if (($code === null) || ($missing && $choices)) {
            return array('answers' => $answers, 'error' => lang(array('string' => $missing ? '{var:1} is required.' : 'The answer to {var:1} is not one of the choices the field offers.', 'vars' => $name))
                . ' ' . ws_answer_options_said(array_map(function ($code, $label) {
                    return $label . ' (' . $code . ')';
                }, array_keys($choices), $choices)));
        }

        if (!$missing) {
            $answers[$name] = $code;
        }
    }

    return array('answers' => $answers, 'error' => '');
}

/**
 * The names of the records that answers point at by code, for a card and its
 * drawer. Whoever reads them is not known here, so only a record every
 * visitor may open is named (pg_form_reference_label()); another keeps its
 * code.
 *
 * @param array $answers field name => answer
 * @return array code => name
 */
function ws_answers_pointed_names($answers)
{
    $codes = array_unique(array_filter((array) $answers, function ($answer) {
        return is_string($answer) && preg_match('/^[A-Z0-9]{10}$/D', $answer);
    }));

    if (!$codes || !pg_coll_ready()) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reference_titles.php');
    $names = array();

    foreach ((array) db_items("SELECT DISTINCT forms.reference_code, forms.page_id FROM forms INNER JOIN form_fields ON form_fields.reference_page_id = forms.page_id AND form_fields.collection_kind = 'reference'
        WHERE forms.reference_code IN ('" . implode("', '", array_map('escape', $codes)) . "')") as $row) {
        $name = pg_form_reference_label(array('kind' => 'reference', 'reference_page_id' => (int) $row['page_id']), (string) $row['reference_code']);

        if ($name !== null) {
            $names[(string) $row['reference_code']] = (string) $name;
        }
    }

    return $names;
}

/**
 * A field's options in a line, the first forty. Pure.
 *
 * @param string[] $options
 * @return string
 */
function ws_answer_options_said($options)
{
    return implode(' | ', array_slice($options, 0, 40)) . ((count($options) > 40) ? ' | ...' : '');
}

/**
 * Does a form field's type hold a date or a time? Pure.
 *
 * @param string $type form_fields.type
 * @return bool
 */
function ws_answer_is_date($type)
{
    return in_array((string) $type, array('date', 'time', 'date and time'), true);
}

/**
 * The form a date or a time is written in, for a model. Pure.
 *
 * @param string $type
 * @return string '' for another type
 */
function ws_answer_date_form($type)
{
    $forms = array(
        'date'          => 'a date, YYYY-MM-DD',
        'time'          => 'a time, HH:MM (24 hours)',
        'date and time' => 'a date and time, YYYY-MM-DD HH:MM, in the site\'s time zone',
    );

    return $forms[(string) $type] ?? '';
}

/**
 * A date, a time or a date and time as the form keeps it. What an assistant
 * writes is read in the ISO form alone, as "05.06.2026" is another day on a
 * site that writes the month first; a moment with an offset is told in the
 * site's zone. What a person types on a card is read the site's way too.
 *
 * @param string $type  date, time or date and time
 * @param string $value
 * @param string $zone  the site's time zone
 * @param bool   $typed a person's own words
 * @return string|null '' for an empty one, null for one that cannot be read
 */
function ws_answer_date_value($type, $value, $zone, $typed = false)
{
    $value = trim((string) $value);

    if ($value === '') {
        return '';
    }

    $day = '(\d{4})-(\d{1,2})-(\d{1,2})';
    $clock = '(\d{1,2}):(\d{2})(?::(\d{2})(?:\.\d+)?)?';
    $right = function ($part) {
        return ((int) $part[0] > 0) && checkdate((int) $part[1], (int) $part[2], (int) $part[0]);
    };
    $hour = function ($part) {
        return ((int) $part[0] < 24) && ((int) $part[1] < 60) && ((int) ($part[2] ?? 0) < 60);
    };

    if (($type === 'date') && preg_match('/^' . $day . '$/D', $value, $m)) {
        return $right(array_slice($m, 1)) ? sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]) : null;
    }

    if (($type === 'time') && preg_match('/^' . $clock . '$/D', $value, $m)) {
        return $hour(array_slice($m, 1)) ? sprintf('%02d:%02d', $m[1], $m[2]) : null;
    }

    if (($type === 'date and time') && preg_match('/^' . $day . '(?:T| +)' . $clock . ' ?(Z|[+-]\d{2}:?\d{2})?$/Di', $value, $m)) {
        if (!$right(array_slice($m, 1, 3)) || !$hour(array_slice($m, 4, 3))) {
            return null;
        }

        $local = sprintf('%04d-%02d-%02d %02d:%02d', $m[1], $m[2], $m[3], $m[4], $m[5]);
        $offset = strtoupper((string) ($m[7] ?? ''));

        if ($offset === '') {
            return $local;
        }

        // Read by its parts: an offset past 14 hours is none.
        $minutes = ($offset === 'Z') ? 0 : ((int) substr($offset, 1, 2) * 60 + (int) substr($offset, -2));

        if (($minutes > 840) || (($offset !== 'Z') && ((int) substr($offset, -2) > 59))) {
            return null;
        }

        $at = (new DateTime($local . ':00', new DateTimeZone('UTC')))->getTimestamp() - ((strpos($offset, '-') === 0) ? -1 : 1) * $minutes * 60;

        return (new DateTime('@' . $at))->setTimezone(new DateTimeZone($zone))->format('Y-m-d H:i');
    }

    $checks = array('date' => 'validate_date', 'time' => 'validate_time', 'date and time' => 'validate_date_and_time');

    if ($typed && isset($checks[$type]) && $checks[$type]($value)) {
        return (string) prepare_form_data_for_input($value, $type);
    }

    return null;
}

/**
 * Why an answer is no date or time of its field, by the field's name.
 *
 * @param string $type
 * @param string $name
 * @return string
 */
function ws_answer_date_refusal($type, $name)
{
    $says = array(
        'date'          => 'The answer to {var:1} is not a date: send it as YYYY-MM-DD.',
        'time'          => 'The answer to {var:1} is not a time: send it as HH:MM.',
        'date and time' => 'The answer to {var:1} is not a date and time: send it as YYYY-MM-DD HH:MM.',
    );

    return lang(array('string' => $says[(string) $type], 'vars' => (string) $name));
}

/**
 * The site's time zone.
 *
 * @return string
 */
function ws_answer_zone()
{
    return (defined('TIMEZONE') && (TIMEZONE !== '')) ? (string) TIMEZONE : date_default_timezone_get();
}

/**
 * The answers of a change with their dates and times as the form keeps them.
 *
 * @param mixed  $answers field name => answer
 * @param array  $types   field name => form_fields.type
 * @param bool   $typed   a person's own words
 * @return array answers, error ('' when every one could be read)
 */
function ws_answer_dates_read($answers, $types, $typed = false)
{
    foreach (is_array($answers) ? $answers : array() as $name => $answer) {
        $type = (string) ($types[trim((string) $name)] ?? '');

        if (!ws_answer_is_date($type) || (!is_scalar($answer) && ($answer !== null))) {
            continue;
        }

        $value = ws_answer_date_value($type, (string) $answer, ws_answer_zone(), $typed);

        if ($value === null) {
            return array('answers' => $answers, 'error' => ws_answer_date_refusal($type, trim((string) $name)));
        }

        $answers[$name] = $value;
    }

    return array('answers' => $answers, 'error' => '');
}

/**
 * The types of the fields a change's answers name: the record's, or the form's
 * a new record is made on.
 *
 * @param array|null $record ws_change_record() of a submission
 * @param array      $fields the change's fields as sent: form_id or form
 * @return array field name => form_fields.type
 */
function ws_answer_types($record, $fields)
{
    $types = array();

    if (is_array($record)) {
        foreach ((array) ($record['__answer_kinds'] ?? array()) as $name => $kind) {
            $types[(string) $name] = (string) $kind['type'];
        }

        return $types;
    }

    $form = $fields['form_id'] ?? ($fields['form'] ?? 0);
    $form = is_scalar($form) ? (int) $form : 0;

    foreach (($form > 0) ? (array) db_items("SELECT name, type FROM form_fields WHERE page_id = '" . $form . "' AND name <> '' ORDER BY sort_order, id") : array() as $field) {
        $types += array((string) $field['name'] => (string) $field['type']);
    }

    return $types;
}

/**
 * The answers a record holds now, of the fields a change was made against and
 * in their order: a field the change never read is no reason that the record
 * moved. Pure.
 *
 * @param mixed $now the record's answers
 * @param mixed $was the answers the change was made against
 * @return mixed
 */
function ws_answers_now($now, $was)
{
    return (is_array($now) && is_array($was) && $was) ? array_intersect_key(array_replace(array_intersect_key($was, $now), $now), $was) : $now;
}

/**
 * What a record page asks of a record's fields before it shows it: the one
 * value of a choice (its Status), and the dates to be at most now. Pure.
 *
 * @param array $filters the page's live filters
 * @param array $kinds   field name => type, choice (bool)
 * @return array live (field name => the value), dates (field name => date or date and time)
 */
function ws_publish_asks($filters, $kinds)
{
    $by_name = array();

    foreach ((array) $kinds as $name => $kind) {
        $by_name += array(mb_strtolower((string) $name, 'UTF-8') => (string) $name);
    }

    $out = array('live' => array(), 'dates' => array());

    foreach ((array) $filters as $filter) {
        $name = $by_name[is_scalar($filter['field'] ?? null) ? mb_strtolower(trim((string) $filter['field']), 'UTF-8') : ''] ?? null;
        $operator = (string) ($filter['operator'] ?? '');
        $value = (string) ($filter['value'] ?? '');
        $dynamic = (string) ($filter['dynamic_value'] ?? '');

        if ($name === null) {
            continue;
        }

        if (!empty($kinds[$name]['choice']) && ($operator === 'is equal to') && ($value !== '') && ($dynamic === '')) {
            $out['live'] += array($name => $value);
        } elseif (in_array($kinds[$name]['type'], array('date', 'date and time'), true) && in_array($operator, array('is less than', 'is less than or equal to'), true)
            && ($value === '') && in_array($dynamic, array('current date', 'current date and time'), true)) {
            $out['dates'][$name] = (string) $kinds[$name]['type'];
        }
    }

    return $out;
}

/**
 * A publication's fields with what its page asks: the Status it shows, and
 * the moment in the dates neither the record nor the change has one for. Pure.
 *
 * @param array  $fields the change's fields: name, from, to
 * @param array  $stored the record's answers, field name => answer
 * @param array  $asks   ws_publish_asks()
 * @param int    $now
 * @param string $zone   the site's time zone
 * @return array fields, the "answers" with "filled", the names this filled;
 *               set (field name => what was written)
 */
function ws_publish_lay($fields, $stored, $asks, $now, $zone)
{
    $at = array_search('answers', array_column((array) $fields, 'name'), true);
    $to = ($at === false) ? $stored : (array) $fields[$at]['to'];
    $moment = (new DateTime('@' . (int) $now))->setTimezone(new DateTimeZone($zone));
    $set = array();

    foreach ($asks['live'] as $name => $value) {
        if (array_key_exists($name, $stored) && ((string) ($to[$name] ?? $stored[$name]) !== $value)) {
            $set[$name] = $value;
        }
    }

    foreach ($asks['dates'] as $name => $type) {
        if (array_key_exists($name, $stored) && (trim((string) ($to[$name] ?? $stored[$name])) === '')) {
            $set[$name] = $moment->format(($type === 'date') ? 'Y-m-d' : 'Y-m-d H:i');
        }
    }

    if (!$set) {
        return array('fields' => $fields, 'set' => array());
    }

    if ($at === false) {
        $fields[] = array('name' => 'answers', 'from' => $stored, 'to' => array_replace($stored, $set), 'filled' => array_keys($set));
    } else {
        // What it writes stands in "from" too, so the change tells what became of it.
        $fields[$at]['from'] = (array) $fields[$at]['from'] + array_intersect_key($stored, $set);
        $fields[$at]['to'] = array_replace($to, $set);
        $fields[$at]['filled'] = array_keys($set);
    }

    return array('fields' => $fields, 'set' => $set);
}

/**
 * ws_publish_lay() of a change that puts a record on the site.
 *
 * @param array $change ws_ai_changes row
 * @param array $laid   ws_change_apply_record_check(): record, fields, values
 * @param int   $now
 * @return array|null fields, values, set; null where nothing is to be filled
 */
function ws_publish_change($change, $laid, $now)
{
    $record = $laid['record'];

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_form_complete.php');

    if (((string) $change['record_type'] !== 'form') || ((string) $change['action'] !== 'update') || !is_array($record) || !ws_change_form_completes($record, $laid['values'])) {
        return null;
    }

    // The API's files end the request where its gate is closed.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');
    ws_report_ai_api_load();
    require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');
    $asks = ws_publish_asks(api_form_frame((int) $record['page_id'])['live_filters'], $record['__answer_kinds']);
    $done = ws_publish_lay($laid['fields'], $record['__answers'], $asks, $now, ws_answer_zone());

    return $done['set'] ? $done + array('values' => array_column($done['fields'], 'to', 'name')) : null;
}
