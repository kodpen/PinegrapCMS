<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The answers summary of one custom form (Submitted Forms, "Summary"): for
 * the list's period and filters and the viewer's folder rule
 * (pg_submitted_form_list_filter()), one entry per field in the form's
 * order, shaped by the field's kind (pg_cf_field_kind()):
 *
 *   number  a rating: answers, average, a count per value 1..N
 *   choice  a list, a radio group, check boxes: a count per option
 *   text    a text box, a text area, an e-mail: answers, five latest
 *   count   anything else (a date, a time, a file, a signature): answers
 *
 * Everything is counted in SQL over form_data, complete submissions only,
 * never by loading the submissions: one query for the fields, one for their
 * options, one for the submission total, one for the answer counts of the
 * fields that are not counted by their values (a text, a date, check boxes),
 * and one for a number, a choice or a text field.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');

// How many latest answers a text field's entry carries, and how many
// characters of each are read.
function pg_form_summary_latest_count()
{
    return 5;
}

function pg_form_summary_latest_length()
{
    return 500;
}

/**
 * The summary shape of a field from its kind. A kind no step has given a
 * shape yet falls back to its control's (pg_cf_field_kind() answers the
 * control's type for a kind it does not know). Pure.
 *
 * @param array $kind pg_cf_field_kind()'s answer
 * @return string number|choice|text|count
 */
function pg_form_summary_shape($kind)
{
    $is = (is_array($kind) && isset($kind['is']) && is_string($kind['is'])) ? $kind['is'] : '';

    if ($is === 'rating') {
        return 'number';
    }

    if (in_array($is, array('pick list', 'radio button', 'check box'), true)) {
        return 'choice';
    }

    if (in_array($is, array('text box', 'text area', 'email address'), true)) {
        return 'text';
    }

    return 'count';
}

/**
 * Does a field get an entry? Not an information block (no answer) and not a
 * staff-only field (the visitor never answers it). Pure.
 *
 * @param array $field a form_fields row
 * @return bool
 */
function pg_form_summary_field_listed($field)
{
    if (!is_array($field) || (($field['type'] ?? '') === 'information')) {
        return false;
    }

    return empty($field['office_use_only']);
}

/**
 * Can a field hold several answers in one submission (check boxes, a pick
 * list with "multiple")? Then its answer count is counted apart; a field
 * with one answer a submission gets it from its count per value. Pure.
 *
 * @param array $field a form_fields row
 * @return bool
 */
function pg_form_summary_multiple($field)
{
    $type = (string) ($field['type'] ?? '');

    return ($type === 'check box') || (($type === 'pick list') && !empty($field['multiple']));
}

/**
 * The FROM and WHERE every summary query shares: the list's tables and
 * conditions, complete submissions only, narrowed to the one form. Pure.
 *
 * @param array $filter  pg_submitted_form_list_filter()'s answer
 * @param int   $page_id the form's page
 * @param bool  $answers join form_data (the queries over the answers)
 * @return array array('sql' => "FROM … WHERE …", 'params' => values)
 */
function pg_form_summary_base($filter, $page_id, $answers)
{
    $condition = (isset($filter['condition']) && ($filter['condition'] !== '')) ? '(' . $filter['condition'] . ') AND ' : '';

    return array(
        'sql' => 'FROM ' . $filter['tables']
            . ($answers ? ' INNER JOIN form_data ON form_data.form_id = forms.id' : '')
            . ' WHERE ' . $condition . "(forms.complete = '1') AND (forms.page_id = ?)",
        'params' => array_merge(isset($filter['params']) ? array_values($filter['params']) : array(), array((string) (int) $page_id)),
    );
}

// An answer that counts: a value typed or chosen, or a file kept.
function pg_form_summary_answered_sql()
{
    return "((form_data.data <> '') OR (form_data.file_id <> 0))";
}

/**
 * The queries of a summary, each as array('sql', 'params'). Pure.
 *
 * @param array $filter  pg_submitted_form_list_filter()'s answer
 * @param int   $page_id
 * @param int[] $counted the fields whose answers are counted apart
 * @return array keys total, answers, values, latest; values and latest take
 *               the field id as their last value (append it); no answers
 *               query without a field to count
 */
function pg_form_summary_queries($filter, $page_id, array $counted = array())
{
    $plain = pg_form_summary_base($filter, $page_id, false);
    $joined = pg_form_summary_base($filter, $page_id, true);

    return array(
        'total' => array(
            'sql' => 'SELECT COUNT(*) AS total ' . $plain['sql'],
            'params' => $plain['params'],
        ),
        'answers' => $counted ? array(
            'sql' => 'SELECT form_data.form_field_id AS field_id, COUNT(DISTINCT forms.id) AS answers '
                . $joined['sql'] . ' AND (form_data.form_field_id IN (' . implode(', ', array_fill(0, count($counted), '?')) . '))'
                . ' AND ' . pg_form_summary_answered_sql()
                . ' GROUP BY form_data.form_field_id',
            'params' => array_merge($joined['params'], array_map(function ($id) { return (string) (int) $id; }, array_values($counted))),
        ) : null,
        'values' => array(
            'sql' => 'SELECT LEFT(form_data.data, 255) AS answer, COUNT(DISTINCT forms.id) AS answers '
                . $joined['sql'] . " AND (form_data.form_field_id = ?) AND (form_data.data <> '')"
                . ' GROUP BY answer',
            'params' => $joined['params'],
        ),
        'latest' => array(
            'sql' => 'SELECT forms.id AS form_id, forms.submitted_timestamp AS submitted, LEFT(form_data.data, '
                . pg_form_summary_latest_length() . ') AS answer '
                . $joined['sql'] . " AND (form_data.form_field_id = ?) AND (TRIM(form_data.data) <> '')"
                . ' ORDER BY forms.submitted_timestamp DESC, forms.id DESC LIMIT ' . pg_form_summary_latest_count(),
            'params' => $joined['params'],
        ),
    );
}

/**
 * A number field's entry: a count per value 1..N (none skipped), the values
 * outside that range left out, and the average of the values in it rounded
 * to two places (null with none). Pure.
 *
 * @param array $kind pg_cf_field_kind()'s answer (a rating)
 * @param array $rows the values query's rows (answer, answers)
 * @return array array('values' => list of (value, count), 'average')
 */
function pg_form_summary_number($kind, $rows)
{
    $max = isset($kind['count']) ? (int) $kind['count'] : 5;
    $counts = array_fill(1, max(1, $max), 0);

    foreach ((array) $rows as $row) {
        $value = trim((string) ($row['answer'] ?? ''));

        if (preg_match('/^[0-9]{1,2}$/', $value) && isset($counts[(int) $value])) {
            $counts[(int) $value] += (int) ($row['answers'] ?? 0);
        }
    }

    $values = array();
    $sum = 0;
    $n = 0;

    foreach ($counts as $value => $count) {
        $values[] = array('value' => (string) $value, 'count' => $count);
        $sum += $value * $count;
        $n += $count;
    }

    return array('values' => $values, 'average' => $n ? round($sum / $n, 2) : null);
}

/**
 * A choice field's entry: one bar per option with its count and its share
 * of the field's answers (0..1), most first, the form's option order
 * breaking a tie; a stored value that is no option (an option removed
 * later) is a bar of its own after the options with the same count. Pure.
 *
 * @param array $options the field's form_field_options rows (label, value) in order
 * @param array $rows    the values query's rows (answer, answers)
 * @param int   $answers the field's answer count
 * @return array list of array('value', 'label', 'count', 'share', 'option')
 */
function pg_form_summary_choice($options, $rows, $answers)
{
    $bars = array();

    foreach ((array) $options as $option) {
        $value = (string) ($option['value'] ?? '');

        if (($value === '') || isset($bars[$value])) {
            continue;
        }

        $label = trim((string) ($option['label'] ?? ''));
        $bars[$value] = array('value' => $value, 'label' => ($label !== '') ? $label : $value, 'count' => 0, 'option' => true);
    }

    foreach ((array) $rows as $row) {
        $value = (string) ($row['answer'] ?? '');

        if ($value === '') {
            continue;
        }

        if (!isset($bars[$value])) {
            $bars[$value] = array('value' => $value, 'label' => $value, 'count' => 0, 'option' => false);
        }

        $bars[$value]['count'] += (int) ($row['answers'] ?? 0);
    }

    $list = array();
    $place = 0;

    foreach ($bars as $bar) {
        $bar['share'] = ($answers > 0) ? round($bar['count'] / $answers, 4) : 0;
        $bar['place'] = $place++;
        $list[] = $bar;
    }

    usort($list, function ($a, $b) {
        if ($a['count'] !== $b['count']) {
            return ($a['count'] > $b['count']) ? -1 : 1;
        }
        if ($a['option'] !== $b['option']) {
            return $a['option'] ? -1 : 1;
        }
        return $a['place'] - $b['place'];
    });

    foreach ($list as &$bar) {
        unset($bar['place']);
    }
    unset($bar);

    return $list;
}

/**
 * The summary of one form. The database is reached only through $deps:
 *   run    callable($sql, $params) => list of rows or false; db_q() by default
 *   filter pg_submitted_form_list_filter()'s answer; the viewer's by default
 *   rules  whether form_fields.rules exists; read by default
 *
 * @param array $user    the viewer (validate_user())
 * @param int   $page_id the form's page
 * @param array $deps
 * @return array array('submissions' => int, 'fields' => list of entries:
 *               id, name, label, title, kind, shape, answers, and by shape
 *               values + average (number), options (choice), latest (text))
 */
function pg_form_summary($user, $page_id, array $deps = array())
{
    $run = isset($deps['run']) ? $deps['run'] : 'pg_form_summary_rows';
    $filter = isset($deps['filter']) ? $deps['filter'] : pg_submitted_form_list_filter($user);
    $rules = array_key_exists('rules', $deps) ? (bool) $deps['rules'] : pg_schema_has('form_fields', 'rules');
    $page_id = (int) $page_id;

    $fields = $run(
        'SELECT id, name, label, type, multiple, office_use_only, ' . ($rules ? 'rules' : "'' AS rules")
        . ' FROM form_fields WHERE page_id = ? ORDER BY sort_order, id',
        array((string) $page_id));
    $fields = array_values(array_filter(is_array($fields) ? $fields : array(), 'pg_form_summary_field_listed'));

    // A field with one answer a submission is counted by its values; the
    // others in one query together.
    $counted = array();

    foreach ($fields as $field) {
        $shape = pg_form_summary_shape(pg_cf_field_kind($field));

        if ((($shape !== 'number') && ($shape !== 'choice')) || pg_form_summary_multiple($field)) {
            $counted[] = (int) $field['id'];
        }
    }

    $queries = pg_form_summary_queries($filter, $page_id, $counted);
    $total = $run($queries['total']['sql'], $queries['total']['params']);
    $out = array('submissions' => (int) (is_array($total) && isset($total[0]['total']) ? $total[0]['total'] : 0), 'fields' => array());

    if (!$fields) {
        return $out;
    }

    // With no submission every count is 0: no query over the answers.
    $live = ($out['submissions'] > 0);
    $answers = array();

    if ($live && $queries['answers']) {
        $rows = $run($queries['answers']['sql'], $queries['answers']['params']);

        foreach ((is_array($rows) ? $rows : array()) as $row) {
            $answers[(int) $row['field_id']] = (int) $row['answers'];
        }
    }

    $options = array();
    $choices = false;

    foreach ($fields as $field) {
        if (pg_form_summary_shape(pg_cf_field_kind($field)) === 'choice') {
            $choices = true;
        }
    }

    if ($choices) {
        $rows = $run('SELECT form_field_id, label, value FROM form_field_options WHERE page_id = ? ORDER BY sort_order, id', array((string) $page_id));

        foreach ((is_array($rows) ? $rows : array()) as $row) {
            $options[(int) $row['form_field_id']][] = $row;
        }
    }

    foreach ($fields as $field) {
        $id = (int) $field['id'];
        $kind = pg_cf_field_kind($field);
        $shape = pg_form_summary_shape($kind);
        $label = pg_submitted_form_list_field_label($field['label'] ?? '', $field['name'] ?? '', 120);
        $count = isset($answers[$id]) ? $answers[$id] : 0;

        $entry = array(
            'id' => $id,
            'name' => (string) ($field['name'] ?? ''),
            'label' => $label['text'],
            'title' => $label['title'],
            'kind' => $kind['is'],
            'shape' => $shape,
            'answers' => $count,
        );

        $values = array();

        if ($live && (($shape === 'number') || ($shape === 'choice'))) {
            $values = $run($queries['values']['sql'], array_merge($queries['values']['params'], array((string) $id)));
            $values = is_array($values) ? $values : array();

            if (!in_array($id, $counted, true)) {
                $entry['answers'] = $count = (int) array_sum(array_column($values, 'answers'));
            }
        }

        if ($shape === 'number') {
            $entry = array_merge($entry, pg_form_summary_number($kind, $values));
            $entry['scale'] = $kind['count'];

            // A stored number outside the scale is no answer of it.
            if (!in_array($id, $counted, true)) {
                $entry['answers'] = (int) array_sum(array_column($entry['values'], 'count'));
            }
        } elseif ($shape === 'choice') {
            $entry['options'] = pg_form_summary_choice(isset($options[$id]) ? $options[$id] : array(), $values, $count);
        } elseif ($shape === 'text') {
            $entry['latest'] = array();

            if ($count) {
                $rows = $run($queries['latest']['sql'], array_merge($queries['latest']['params'], array((string) $id)));

                foreach ((is_array($rows) ? $rows : array()) as $row) {
                    $entry['latest'][] = array('form_id' => (int) $row['form_id'], 'submitted' => (int) $row['submitted'], 'text' => (string) $row['answer']);
                }
            }
        }

        $out['fields'][] = $entry;
    }

    return $out;
}

/**
 * Every row of a query with bound values, false when it failed.
 *
 * @param string $sql
 * @param array  $params
 * @return array|false
 */
function pg_form_summary_rows($sql, $params)
{
    $result = db_q($sql, $params);

    if (!$result) {
        return false;
    }

    $rows = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }

    return $rows;
}
