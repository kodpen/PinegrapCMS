<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the date, time and date-and-time answers of a form's record as
 * a change gives them: read in the site's time zone, kept as the form keeps
 * them, refused by the field's name when they are not one. And the date a
 * record gets that the Site keeper publishes, where its page shows a record
 * from a date on and the record holds none.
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
 * The date fields a record page holds its records back to: those its filter
 * asks to be at most now. Pure.
 *
 * @param array $filters the page's live filters
 * @param array $types   field name => form_fields.type
 * @return array field name => date or date and time
 */
function ws_publish_dates_of($filters, $types)
{
    $by_name = array();

    foreach ((array) $types as $name => $type) {
        if (in_array($type, array('date', 'date and time'), true)) {
            $by_name += array(mb_strtolower((string) $name, 'UTF-8') => (string) $name);
        }
    }

    $out = array();

    foreach ((array) $filters as $filter) {
        $field = is_scalar($filter['field'] ?? null) ? mb_strtolower(trim((string) $filter['field']), 'UTF-8') : '';

        if (isset($by_name[$field]) && in_array((string) ($filter['operator'] ?? ''), array('is less than', 'is less than or equal to'), true)
            && (string) ($filter['value'] ?? '') === ''
            && in_array((string) ($filter['dynamic_value'] ?? ''), array('current date', 'current date and time'), true)) {
            $out[$by_name[$field]] = (string) $types[$by_name[$field]];
        }
    }

    return $out;
}

/**
 * A publication's fields with its moment in the dates the page holds a record
 * back to, where neither the record nor the change has one. Pure.
 *
 * @param array  $fields the change's fields: name, from, to
 * @param array  $stored the record's answers, field name => answer
 * @param array  $dates  ws_publish_dates_of()
 * @param int    $now
 * @param string $zone   the site's time zone
 * @return array fields, set (field name => the date written)
 */
function ws_publish_dates_lay($fields, $stored, $dates, $now, $zone)
{
    $at = array_search('answers', array_column((array) $fields, 'name'), true);
    $to = ($at === false) ? $stored : $fields[$at]['to'];
    $moment = (new DateTime('@' . (int) $now))->setTimezone(new DateTimeZone($zone));
    $set = array();

    foreach ($dates as $name => $type) {
        if (array_key_exists($name, $stored) && (trim((string) ($to[$name] ?? $stored[$name])) === '')) {
            $set[$name] = $moment->format(($type === 'date') ? 'Y-m-d' : 'Y-m-d H:i');
        }
    }

    if (!$set) {
        return array('fields' => $fields, 'set' => array());
    }

    if ($at === false) {
        $fields[] = array('name' => 'answers', 'from' => $stored, 'to' => array_replace($stored, $set));
    } else {
        // Every date it writes stands in "from" too, for an Undo.
        $fields[$at]['from'] = (array) $fields[$at]['from'] + array_intersect_key($stored, $set);
        $fields[$at]['to'] = array_replace((array) $to, $set);
    }

    return array('fields' => $fields, 'set' => $set);
}

/**
 * ws_publish_dates_lay() of a change that puts a record on the site.
 *
 * @param array $change ws_ai_changes row
 * @param array $laid   ws_change_apply_record_check(): record, fields, values
 * @param int   $now
 * @return array|null fields, values, set; null where nothing is to be filled
 */
function ws_publish_dates_change($change, $laid, $now)
{
    $record = $laid['record'];

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_form_complete.php');

    if (((string) $change['record_type'] !== 'form') || ((string) $change['action'] !== 'update') || !is_array($record) || !ws_change_form_completes($record, $laid['values'])) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');
    $dates = ws_publish_dates_of(api_form_frame((int) $record['page_id'])['live_filters'], ws_answer_types($record, array()));
    $done = $dates ? ws_publish_dates_lay($laid['fields'], $record['__answers'], $dates, $now, ws_answer_zone()) : array('set' => array());

    return $done['set'] ? $done + array('values' => array_column($done['fields'], 'to', 'name')) : null;
}
