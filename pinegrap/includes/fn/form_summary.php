<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The answers summary of one custom form (Submitted Forms, "Summary"): for
 * the list's period and filters and the viewer's folder rule
 * (pg_submitted_form_list_filter()), one entry per field in the form's
 * order, shaped by the field's kind (pg_cf_field_kind()):
 *
 *   number   a rating or a scale: answers, average, a count per value
 *   total    a number box: the total, the average, the smallest, the largest,
 *            how many left it empty or wrote no number
 *            (includes/fn/form_number_box.php)
 *   choice   a list, a radio group, check boxes, a picture choice: a count
 *            per option, an "Other" option as one bar with its latest texts
 *   table    the rows of one table question together: a count per column
 *            of each row
 *   ranking  the options by their average place
 *   duration the "Duration" kind: the shortest, the longest, the average
 *   text     a text box, a text area, an e-mail: answers, five latest
 *   count    anything else (a date, a time, a file, a signature): answers
 *
 * A form name standing on several pages is one summary: the pages' fields
 * are matched by name (pg_form_summary_merge()), the first page's order
 * first.
 *
 * Everything is counted in SQL over form_data, complete submissions only,
 * never by loading the submissions: one query for the fields, one for their
 * options, one for the submission total, one for the answer counts of the
 * fields that are not counted by their values (a text, a date, check boxes),
 * one for a number, a total, a choice, a ranking or a text field, one for an "Other"
 * option's texts and one for a table's answers.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_number_box.php');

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
 * shape falls back to its control's (pg_cf_field_kind() answers the
 * control's type for a kind it does not know). Pure.
 *
 * @param array $kind pg_cf_field_kind()'s answer
 * @return string number|total|choice|table|ranking|text|count
 */
function pg_form_summary_shape($kind)
{
    $is = (is_array($kind) && isset($kind['is']) && is_string($kind['is'])) ? $kind['is'] : '';

    if (($is === 'rating') || ($is === 'scale')) {
        return 'number';
    }

    if ($is === 'number') {
        return 'total';
    }

    if (in_array($is, array('pick list', 'radio button', 'check box', 'picture'), true)) {
        return 'choice';
    }

    if (($is === 'table') || ($is === 'ranking')) {
        return $is;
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
 * The pages of a summary as ids, each once, in the order given. Pure.
 *
 * @param int|int[]|string $page_ids one page or a form name's pages
 * @return int[]
 */
function pg_form_summary_page_ids($page_ids)
{
    $ids = array();

    foreach ((array) $page_ids as $id) {
        $id = (int) $id;

        if (($id > 0) && !in_array($id, $ids, true)) {
            $ids[] = $id;
        }
    }

    return $ids;
}

/**
 * "column = ?" for one value, "column IN (?, …)" for several. Pure.
 *
 * @param string $column
 * @param int    $count
 * @return string
 */
function pg_form_summary_in_sql($column, $count)
{
    return ($count === 1) ? '(' . $column . ' = ?)' : '(' . $column . ' IN (' . implode(', ', array_fill(0, max(1, $count), '?')) . '))';
}

/**
 * The FROM and WHERE every summary query shares: the list's tables and
 * conditions, complete submissions only, narrowed to the form's pages.
 * Pure.
 *
 * @param array     $filter   pg_submitted_form_list_filter()'s answer
 * @param int|int[] $page_ids the form's page, or a form name's pages
 * @param bool      $answers  join form_data (the queries over the answers)
 * @return array array('sql' => "FROM … WHERE …", 'params' => values)
 */
function pg_form_summary_base($filter, $page_ids, $answers)
{
    $pages = pg_form_summary_page_ids($page_ids);
    $condition = (isset($filter['condition']) && ($filter['condition'] !== '')) ? '(' . $filter['condition'] . ') AND ' : '';

    return array(
        'sql' => 'FROM ' . $filter['tables']
            . ($answers ? ' INNER JOIN form_data ON form_data.form_id = forms.id' : '')
            . ' WHERE ' . $condition . "(forms.complete = '1') AND " . pg_form_summary_in_sql('forms.page_id', count($pages)),
        'params' => array_merge(isset($filter['params']) ? array_values($filter['params']) : array(), array_map('strval', $pages)),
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
 * The queries over one field (values, latest, ranks, other, table) hold
 * "(form_data.form_field_id = ?)": pg_form_summary_for_fields() puts the
 * field's ids in, one id or the ids of its namesakes on the other pages.
 *
 * @param array     $filter   pg_submitted_form_list_filter()'s answer
 * @param int|int[] $page_ids
 * @param int[]     $counted  the fields whose answers are counted apart
 * @return array keys total, page_totals, answers (null without a field to count),
 *               values, latest, ranks, other, table
 */
function pg_form_summary_queries($filter, $page_ids, array $counted = array())
{
    $plain = pg_form_summary_base($filter, $page_ids, false);
    $joined = pg_form_summary_base($filter, $page_ids, true);
    $field = ' AND (form_data.form_field_id = ?)';

    return array(
        'total' => array(
            'sql' => 'SELECT COUNT(*) AS total ' . $plain['sql'],
            'params' => $plain['params'],
        ),
        // Of a form name's pages, for a field that only some of them ask.
        'page_totals' => array(
            'sql' => 'SELECT forms.page_id AS page_id, COUNT(*) AS submissions ' . $plain['sql'] . ' GROUP BY forms.page_id',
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
            // Grouped by the exact text: the column's collation folds case,
            // accents and trailing spaces, so an option renamed from "yes"
            // to "Yes" would share one group with its old answers under
            // either spelling, and the option's bar could read 0.
            'sql' => 'SELECT CAST(LEFT(form_data.data, 255) AS BINARY) AS answer, COUNT(DISTINCT forms.id) AS answers '
                . $joined['sql'] . $field . " AND (form_data.data <> '')"
                . ' GROUP BY answer',
            'params' => $joined['params'],
        ),
        'latest' => array(
            'sql' => 'SELECT forms.id AS form_id, forms.submitted_timestamp AS submitted, form_data.type AS type, LEFT(form_data.data, '
                . pg_form_summary_latest_length() . ') AS answer '
                . $joined['sql'] . $field . " AND (TRIM(form_data.data) <> '')"
                . ' ORDER BY forms.submitted_timestamp DESC, forms.id DESC LIMIT ' . pg_form_summary_latest_count(),
            'params' => $joined['params'],
        ),
        // A ranking's answer is its options one a line: each order once,
        // by its exact text as the values are.
        'ranks' => array(
            'sql' => 'SELECT CAST(form_data.data AS BINARY) AS answer, COUNT(DISTINCT forms.id) AS answers '
                . $joined['sql'] . $field . " AND (form_data.data <> '')"
                . ' GROUP BY answer',
            'params' => $joined['params'],
        ),
        // An "Other" answer with a text is "<label>: <text>"; the LIKE
        // patterns are appended after the field's ids
        // (pg_form_summary_other_query()).
        'other' => array(
            'sql' => 'SELECT forms.id AS form_id, forms.submitted_timestamp AS submitted, LEFT(form_data.data, '
                . pg_form_summary_latest_length() . ') AS answer '
                . $joined['sql'] . $field . " AND (form_data.data LIKE ? ESCAPE '!')"
                . ' ORDER BY forms.submitted_timestamp DESC, forms.id DESC LIMIT ' . pg_form_summary_latest_count(),
            'params' => $joined['params'],
        ),
        // The submissions that answered a row of a table question.
        'table' => array(
            'sql' => 'SELECT COUNT(DISTINCT forms.id) AS answers '
                . $joined['sql'] . $field . " AND (form_data.data <> '')",
            'params' => $joined['params'],
        ),
    );
}

/**
 * The query of a duration field's figures, in seconds: how many answers are
 * a length, the shortest, the longest and the average; a submission counts
 * once. Pure.
 *
 * @param array     $filter   pg_submitted_form_list_filter()'s answer
 * @param int|int[] $page_ids
 * @param string    $unit     pg_duration_unit()
 * @return array array('sql', 'params'), for pg_form_summary_for_fields()
 */
function pg_form_summary_duration_query($filter, $page_ids, $unit)
{
    $joined = pg_form_summary_base($filter, $page_ids, true);

    return array(
        'sql' => 'SELECT COUNT(seconds) AS lengths, MIN(seconds) AS shortest, MAX(seconds) AS longest, AVG(seconds) AS average FROM ('
            . 'SELECT forms.id, MAX(' . pg_duration_seconds_sql('form_data.data', $unit) . ') AS seconds '
            . $joined['sql'] . " AND (form_data.form_field_id = ?) AND (form_data.data <> '') GROUP BY forms.id) AS answers",
        'params' => $joined['params'],
    );
}

/**
 * One of pg_form_summary_queries()'s field queries for a field's ids, and
 * the values that follow them. Pure.
 *
 * @param array $query array('sql', 'params')
 * @param int[] $ids   the field and its namesakes on the other pages
 * @param array $more  values bound after the ids
 * @return array array('sql', 'params')
 */
function pg_form_summary_for_fields($query, $ids, array $more = array())
{
    $ids = array_values(array_map(function ($id) { return (string) (int) $id; }, (array) $ids));

    return array(
        'sql' => str_replace('(form_data.form_field_id = ?)', pg_form_summary_in_sql('form_data.form_field_id', count($ids)), $query['sql']),
        'params' => array_merge($query['params'], $ids, array_values($more)),
    );
}

/**
 * The query of an "Other" option's latest texts for a field's ids: the
 * answers behind any of the option's texts. Pure.
 *
 * @param array    $query  pg_form_summary_queries()'s 'other'
 * @param int[]    $ids    the field and its namesakes on the other pages
 * @param string[] $labels pg_cf_other_labels()'s answer
 * @return array array('sql', 'params')
 */
function pg_form_summary_other_query($query, $ids, $labels)
{
    $like = "(form_data.data LIKE ? ESCAPE '!')";
    $query['sql'] = str_replace($like, '(' . implode(' OR ', array_fill(0, count($labels), $like)) . ')', $query['sql']);

    return pg_form_summary_for_fields($query, $ids, array_map(function ($label) {
        return pg_form_summary_like_start($label . ': ');
    }, $labels));
}

/**
 * The fields of a form name's pages as one form: a field joins the first
 * field of its name (trimmed, without case) from an earlier page; a new
 * name is a field of its own after the ones before it. A field without a
 * name is always its own. Pure.
 *
 * @param int[] $page_ids the pages, the first page's order first
 * @param array $fields   form_fields rows with page_id, in each page's order
 * @return array the first row of each name, with `ids` (its id first, then
 *               its namesakes' ids), `pages` (the pages it stands on) and `earlier`, the values their options
 *               had (pg_cf_option_earlier())
 */
function pg_form_summary_merge($page_ids, $fields)
{
    $by_page = array();

    foreach ((array) $fields as $field) {
        $by_page[(int) ($field['page_id'] ?? 0)][] = $field;
    }

    $pages = pg_form_summary_page_ids($page_ids);

    // A row without a page id (one page asked) stands with the first page.
    if (isset($by_page[0]) && $pages) {
        $by_page[$pages[0]] = array_merge($by_page[$pages[0]] ?? array(), $by_page[0]);
    }

    $out = array();
    $names = array();

    foreach ($pages as $page_id) {
        foreach ($by_page[$page_id] ?? array() as $field) {
            $key = mb_strtolower(trim((string) ($field['name'] ?? '')), 'UTF-8');

            if (($key !== '') && isset($names[$key])) {
                $out[$names[$key]]['ids'][] = (int) $field['id'];
                $out[$names[$key]]['pages'][] = $page_id;
                $out[$names[$key]]['earlier'] += pg_cf_option_earlier($field);

                if (empty($field['retired'])) {
                    unset($out[$names[$key]]['retired']);
                }

                continue;
            }

            $field['ids'] = array((int) $field['id']);
            $field['pages'] = array($page_id);
            $field['earlier'] = pg_cf_option_earlier($field);
            $out[] = $field;

            if ($key !== '') {
                $names[$key] = count($out) - 1;
            }
        }
    }

    return $out;
}

/**
 * A number field's entry: a count per value of the rating (1..N) or the
 * scale (From..To), none skipped, the values outside them left out, and the
 * average of the values in it rounded to two places (null with none). Pure.
 *
 * @param array $kind pg_cf_field_kind()'s answer (a rating or a scale)
 * @param array $rows the values query's rows (answer, answers)
 * @return array array('values' => list of (value, count), 'average')
 */
function pg_form_summary_number($kind, $rows)
{
    $numbers = pg_cf_kind_numbers($kind);

    if (!$numbers) {
        $numbers = pg_cf_rating_options(isset($kind['count']) ? (int) $kind['count'] : 5);
    }

    $counts = array_fill_keys($numbers, 0);

    foreach ((array) $rows as $row) {
        $value = trim((string) ($row['answer'] ?? ''));

        if (isset($counts[$value]) && preg_match('/^[0-9]{1,2}$/', $value)) {
            $counts[$value] += (int) ($row['answers'] ?? 0);
        }
    }

    $values = array();
    $sum = 0;
    $n = 0;

    foreach ($counts as $value => $count) {
        $values[] = array('value' => (string) $value, 'count' => $count);
        $sum += ((int) $value) * $count;
        $n += $count;
    }

    return array('values' => $values, 'average' => $n ? round($sum / $n, 2) : null);
}

/**
 * A choice field's entry: one bar per option with its count and its share
 * of the field's answers (0..1), most first, the form's option order
 * breaking a tie; a stored value that is no option (an option removed
 * later) is a bar of its own after the options with the same count. With
 * an "Other" option every "<label>" and "<label>: <text>" answer is one bar
 * (`other` true, value pg_cf_other_value()), an answer behind a text the
 * option had before too. An answer given before its option was renamed
 * counts in the option's bar. Pure.
 *
 * @param array       $options the field's form_field_options rows (label, value) in order
 * @param array       $rows    the values query's rows (answer, answers)
 * @param int|float   $answers the field's answer count, or what the whole comes
 *                             to when each row carries a sum (pg_form_summary_weighted())
 * @param array|null  $other   pg_cf_field_other()'s answer, null without one
 * @param array       $earlier pg_cf_option_earlier()'s answer
 * @return array list of array('value', 'label', 'count', 'share', 'option', 'other')
 */
function pg_form_summary_choice($options, $rows, $answers, $other = null, $earlier = array())
{
    $bars = array();

    foreach ((array) $options as $option) {
        $value = (string) ($option['value'] ?? '');

        if (($value === '') || isset($bars[$value])) {
            continue;
        }

        $label = trim((string) ($option['label'] ?? ''));
        $bars[$value] = array('value' => $value, 'label' => ($label !== '') ? $label : $value, 'count' => 0, 'option' => true, 'other' => false);
    }

    $mark = pg_cf_other_value();
    $labels = ($other !== null) ? pg_cf_other_labels($other) : array();

    if ($other !== null) {
        unset($bars[$mark]);
        $bars[$mark] = array('value' => $mark, 'label' => (string) $other['label'], 'count' => 0, 'option' => true, 'other' => true);
    }

    foreach ((array) $rows as $row) {
        $value = (string) ($row['answer'] ?? '');

        if ($value === '') {
            continue;
        }

        if (!isset($bars[$value]) && isset($earlier[$value], $bars[$earlier[$value]])) {
            $value = (string) $earlier[$value];
        }

        if ($labels && !isset($bars[$value]) && (pg_cf_other_typed($labels, $value) !== null)) {
            $value = $mark;
        }

        if (!isset($bars[$value])) {
            $bars[$value] = array('value' => $value, 'label' => $value, 'count' => 0, 'option' => false, 'other' => false);
        }

        $bars[$value]['count'] += ($row['answers'] ?? 0) + 0;
    }

    $list = array();
    $place = 0;

    foreach ($bars as $bar) {
        $bar['share'] = ($answers > 0) ? round($bar['count'] / $answers, 4) : 0;
        $bar['place'] = $place++;
        $list[] = $bar;
    }

    usort($list, function ($a, $b) {
        if ($a['count'] != $b['count']) {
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
 * The choices counted by a number box, out of the address: "12-34,15-34" is
 * the choice 12 counted by the box 34 and the choice 15 too. Pure.
 *
 * @param mixed $text
 * @return array choice field id => number box id, array() for anything else
 */
function pg_form_summary_sums($text)
{
    $out = array();

    if (is_string($text) && preg_match('/^[0-9]{1,10}-[0-9]{1,10}(?:,[0-9]{1,10}-[0-9]{1,10}){0,99}$/D', $text)) {
        foreach (explode(',', $text) as $pair) {
            list($choice, $box) = array_map('intval', explode('-', $pair));

            if ($box > 0) {
                $out[$choice] = $box;
            }
        }
    }

    return $out;
}

// The same as the address writes it, '' for none.
function pg_form_summary_sums_text($sums)
{
    return implode(',', array_map(function ($choice, $box) {
        return (int) $choice . '-' . (int) $box;
    }, array_keys($sums), $sums));
}

/**
 * The query of a choice's answers beside what the same submission wrote into
 * a number box ('' for nothing); each pair once with how many submissions
 * gave it. Without $by_answer a submission counts once however many boxes it
 * ticked. Pure.
 *
 * @param array     $filter    pg_submitted_form_list_filter()'s answer
 * @param int|int[] $page_ids
 * @param int[]     $box_ids   the number box and its namesakes
 * @param bool      $by_answer
 * @return array array('sql', 'params'), for pg_form_summary_for_fields()
 */
function pg_form_summary_weighted_query($filter, $page_ids, $box_ids, $by_answer = true)
{
    $joined = pg_form_summary_base($filter, $page_ids, true);
    $on = ' INNER JOIN form_data ON form_data.form_id = forms.id';

    return array(
        'sql' => 'SELECT ' . ($by_answer ? 'CAST(LEFT(form_data.data, 255) AS BINARY) AS answer, ' : '')
            . "CAST(LEFT(COALESCE(counted_by.data, ''), 255) AS BINARY) AS number, COUNT(DISTINCT forms.id) AS answers "
            . str_replace($on, $on . ' LEFT JOIN form_data AS counted_by ON (counted_by.form_id = forms.id)'
                . ' AND (counted_by.form_field_id IN (' . implode(', ', array_map('intval', $box_ids)) . '))', $joined['sql'])
            . " AND (form_data.form_field_id = ?) AND (form_data.data <> '')"
            . ' GROUP BY ' . ($by_answer ? 'answer, ' : '') . 'number',
        'params' => $joined['params'],
    );
}

/**
 * What a choice's answers come to when a number box counts them. An answer
 * whose number is empty, or is none, counts 0 and is told apart. Pure.
 *
 * @param array $pairs   the weighted query's rows (answer, number, answers)
 * @param array $once    its rows without the answer (number, answers), each
 *                       submission once
 * @param array $numbers pg_form_number_answers() of all of the box's answers, so
 *                       that a number reads as it does on the box's own card
 * @return array array('rows' => list of (answer, answers => the sum), 'total',
 *               'places', 'empty' and 'unread' => how many submissions)
 */
function pg_form_summary_weighted($pairs, $once, $numbers)
{
    $out = array('rows' => array(), 'total' => 0.0, 'places' => 0, 'empty' => 0, 'unread' => 0);
    $sums = array();

    foreach ((array) $once as $row) {
        $text = (string) ($row['number'] ?? '');
        $times = (int) ($row['answers'] ?? 0);

        if (!array_key_exists($text, $numbers)) {
            $out['empty'] += $times;
        } elseif ($numbers[$text] === null) {
            $out['unread'] += $times;
        } else {
            $out['total'] += $numbers[$text]['value'] * $times;
            $out['places'] = max($out['places'], min(6, $numbers[$text]['places']));
        }
    }

    foreach ((array) $pairs as $row) {
        $answer = (string) ($row['answer'] ?? '');
        $sums[$answer] = ($sums[$answer] ?? 0.0) + ($numbers[(string) ($row['number'] ?? '')]['value'] ?? 0.0) * (int) ($row['answers'] ?? 0);
    }

    foreach ($sums as $answer => $sum) {
        $out['rows'][] = array('answer' => (string) $answer, 'answers' => round($sum, $out['places']));
    }

    $out['total'] = round($out['total'], $out['places']);

    return $out;
}

/**
 * The bars of a field that points at records, products or pages, named by
 * their titles. A title two bars share gets the code after it, as in the
 * field's own choices (pg_coll_reference_labels()).
 *
 * @param array    $bars     pg_form_summary_choice()'s answer
 * @param array    $kind     one of pg_submitted_form_reference_kinds()
 * @param callable $label_of ($kind, $code) => label or null
 * @return array the bars, in their order
 */
function pg_form_summary_reference_labels($bars, $kind, $label_of = 'pg_sw_feed_reference_label')
{
    if ($label_of === 'pg_sw_feed_reference_label') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/reference_labels.php');
        pg_reference_labels_prepare($kind, array_column($bars, 'value'));
    }

    foreach ($bars as $i => $bar) {
        $bars[$i]['label'] = pg_submitted_form_reference_text($kind, $bar['value'], $label_of);
    }

    $shared = array_count_values(array_column($bars, 'label'));

    foreach ($bars as $i => $bar) {
        if (($shared[$bar['label']] > 1) && ($bar['label'] !== $bar['value'])) {
            $bars[$i]['label'] = $bar['label'] . ' (' . $bar['value'] . ')';
        }
    }

    return $bars;
}

/**
 * A ranking's entry: each option with its average place (1 is first,
 * rounded to two places, null when no answer placed it) and how many
 * answers placed it, first place first; options without a place last, in
 * the form's order. A line that is no option is left out. Pure.
 *
 * @param string[] $options the kind's options
 * @param array    $rows    the ranks query's rows (answer: one option a line, answers)
 * @return array list of array('label', 'average', 'count')
 */
function pg_form_summary_ranking($options, $rows)
{
    $sums = array();
    $counts = array();

    foreach ((array) $options as $option) {
        $sums[(string) $option] = 0;
        $counts[(string) $option] = 0;
    }

    foreach ((array) $rows as $row) {
        $times = (int) ($row['answers'] ?? 0);
        $seen = array();

        foreach (pg_cf_ranking_lines($row['answer'] ?? '') as $index => $line) {
            if (!isset($sums[$line]) || isset($seen[$line])) {
                continue;
            }

            $seen[$line] = true;
            $sums[$line] += ($index + 1) * $times;
            $counts[$line] += $times;
        }
    }

    $list = array();
    $place = 0;

    foreach ($sums as $label => $sum) {
        $list[] = array(
            'label' => (string) $label,
            'average' => $counts[$label] ? round($sum / $counts[$label], 2) : null,
            'count' => $counts[$label],
            'place' => $place++,
        );
    }

    usort($list, function ($a, $b) {
        if (($a['average'] === null) !== ($b['average'] === null)) {
            return ($a['average'] === null) ? 1 : -1;
        }
        if ($a['average'] != $b['average']) {
            return ($a['average'] < $b['average']) ? -1 : 1;
        }
        return $a['place'] - $b['place'];
    });

    foreach ($list as &$item) {
        unset($item['place']);
    }
    unset($item);

    return $list;
}

/**
 * A table question's title from a row's label ("Table · Row",
 * pg_cf_table_row_label()): the part before the row's statement, or before
 * its start when the stored label was cut; '' when the label holds no
 * title. Pure.
 *
 * @param string $label the row field's label
 * @param string $row   the row's statement
 * @return string
 */
function pg_form_summary_table_title($label, $row)
{
    $label = trim((string) $label);
    $row = trim((string) $row);
    $mark = ' · ';

    if ($row === '') {
        return '';
    }

    // The label is cut at form_fields.label's 255 characters, so the part
    // after the last mark is the row's statement or the start of it.
    $at = strrpos($label, $mark);

    while ($at !== false) {
        $tail = rtrim(substr($label, $at + strlen($mark)));

        if (($tail !== '') && ($at > 0) && (strpos($row, $tail) === 0)) {
            return trim(substr($label, 0, $at));
        }

        $at = ($at > 0) ? strrpos(substr($label, 0, $at), $mark) : false;
    }

    return '';
}

// A text cut at $limit characters with "…", as the cards cut a label.
function pg_form_summary_cut($text, $limit)
{
    $text = (string) $text;

    return (mb_strlen($text, 'UTF-8') > $limit) ? rtrim(mb_substr($text, 0, $limit - 1, 'UTF-8')) . '…' : $text;
}

/**
 * The rows of one table question as one entry, at the place of its first
 * row: each row its statement, its answers and a count per column in the
 * columns' order (the stacked bar); the columns the first row's options,
 * then any other row's new ones. Pure.
 *
 * @param array $entries the summary's entries, the rows shaped as choices
 *                       with `table` (the table id), `row`, `table_title`
 *                       and `order` (option value => label, the form's order)
 * @return array the entries with each table's rows folded into the first
 */
function pg_form_summary_tables($entries)
{
    $out = array();
    $at = array();

    foreach ((array) $entries as $entry) {
        if (($entry['shape'] ?? '') !== 'table') {
            $out[] = $entry;
            continue;
        }

        $table = (string) ($entry['table'] ?? '');

        if (!isset($at[$table])) {
            $at[$table] = count($out);
            $out[] = array(
                'id' => $entry['id'],
                'name' => $entry['name'],
                'label' => ($entry['table_title'] !== '') ? pg_form_summary_cut($entry['table_title'], 120) : $entry['label'],
                'title' => ($entry['table_title'] !== '') ? $entry['table_title'] : $entry['title'],
                'kind' => 'table',
                'shape' => 'table',
                'answers' => 0,
                'table' => $table,
                'ids' => array(),
                'columns' => array(),
                'rows' => array(),
            );
        }

        $card = &$out[$at[$table]];
        $card['ids'] = array_merge($card['ids'], $entry['ids'] ?? array($entry['id']));
        $counts = array();

        // The row's columns in the form's order, then a stored value that
        // is no column (the bars come most first).
        foreach ($entry['order'] ?? array() as $value => $label) {
            if (!isset($card['columns'][(string) $value])) {
                $card['columns'][(string) $value] = array('value' => (string) $value, 'label' => $label, 'option' => true, 'place' => count($card['columns']));
            }
        }

        foreach ($entry['options'] as $bar) {
            if (!isset($card['columns'][$bar['value']])) {
                $card['columns'][$bar['value']] = array('value' => $bar['value'], 'label' => $bar['label'], 'option' => $bar['option'], 'place' => count($card['columns']));
            }
            $counts[$bar['value']] = $bar['count'];
        }

        $card['rows'][] = array('id' => $entry['id'], 'label' => ($entry['row'] !== '') ? $entry['row'] : $entry['label'], 'answers' => $entry['answers'], 'counts' => $counts);
        $card['answers'] = max($card['answers'], $entry['answers']);
        unset($card);
    }

    // The columns in the form's order: the options first, a stored value
    // that is no column (a column renamed later) after them.
    foreach ($at as $index) {
        $columns = array_values($out[$index]['columns']);

        usort($columns, function ($a, $b) {
            if ($a['option'] !== $b['option']) {
                return $a['option'] ? -1 : 1;
            }
            return $a['place'] - $b['place'];
        });

        $out[$index]['columns'] = array_map(function ($column) {
            return array('value' => $column['value'], 'label' => $column['label']);
        }, $columns);

        foreach ($out[$index]['rows'] as &$row) {
            $cells = array();

            foreach ($out[$index]['columns'] as $column) {
                $cells[] = (int) ($row['counts'][$column['value']] ?? 0);
            }

            $row['counts'] = $cells;
        }
        unset($row);
    }

    return $out;
}

/**
 * A text answer as the summary shows it: a rich-text text area's answer
 * (stored as HTML, form_data.type 'html') as its words, the markup and a
 * tag cut by the length limit taken off; any other answer as stored. Pure.
 *
 * @param string $answer the stored answer
 * @param string $type   form_data.type
 * @return string
 */
function pg_form_summary_answer_text($answer, $type)
{
    $answer = (string) $answer;

    if ((string) $type !== 'html') {
        return $answer;
    }

    $answer = preg_replace('/<(br|\/p|\/div|\/li|\/h[1-6])\b[^>]*>/i', '$0 ', $answer);

    return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', html_entity_decode(strip_tags($answer), ENT_QUOTES, 'UTF-8')));
}

// A LIKE pattern that matches $text at the start, with '!' as the escape.
function pg_form_summary_like_start($text)
{
    return str_replace(array('!', '%', '_'), array('!!', '!%', '!_'), (string) $text) . '%';
}

/**
 * The summary of one form, or of a form name's pages. The database is
 * reached only through $deps:
 *   run    callable($sql, $params) => list of rows or false; db_q() by default
 *   filter pg_submitted_form_list_filter()'s answer; the viewer's by default
 *   rules  whether form_fields.rules exists; read by default
 *   sums   pg_form_summary_sums()'s answer: the choices counted by a number box
 *   waits  callable($page_ids) => whether a design may hold a number box its
 *          rows do not tell; pg_form_number_box_waits() beside the default run
 *
 * @param array            $user     the viewer (validate_user())
 * @param int|int[]|string $page_ids the form's page, or a form name's pages
 * @param array            $deps
 * @return array array('submissions' => int, 'waits' => the totals of its number
 *               boxes come with the next save of the design, 'fields' => list of entries:
 *               id, ids, name, label, title, kind, shape, answers, and by
 *               shape values + average + scale + from + look (number), the
 *               figures of pg_form_number_totals() + empty (total), options
 *               (choice, with other_latest beside an "Other" bar, and `boxes`,
 *               the number boxes it can be counted by; counted by one, `counted_by`,
 *               its id, and pg_form_summary_weighted()'s places, empty and unread), columns
 *               + rows (table), ranks (ranking), latest (text), lengths +
 *               shortest + longest + average as stored values (duration))
 */
function pg_form_summary($user, $page_ids, array $deps = array())
{
    $run = isset($deps['run']) ? $deps['run'] : 'pg_form_summary_rows';
    $filter = isset($deps['filter']) ? $deps['filter'] : pg_submitted_form_list_filter($user);
    $rules = array_key_exists('rules', $deps) ? (bool) $deps['rules'] : pg_schema_has('form_fields', 'rules');
    $pages = pg_form_summary_page_ids($page_ids);
    $out = array('submissions' => 0, 'waits' => false, 'fields' => array());

    if (!$pages) {
        return $out;
    }

    $fields = $run(
        'SELECT id, page_id, name, label, type, multiple, office_use_only, ' . (pg_coll_ready() ? 'collection_kind, ' : '') . ($rules ? 'rules' : "'' AS rules")
        . ' FROM form_fields WHERE ' . pg_form_summary_in_sql('page_id', count($pages)) . ' ORDER BY sort_order, id',
        array_map('strval', $pages));
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_answers.php');
    $fields = pg_form_answers_flagged(is_array($fields) ? $fields : array());
    $fields = pg_form_summary_merge($pages, array_values(array_filter($fields, 'pg_form_summary_field_listed')));

    // A field with one answer a submission is counted by its values; the
    // others in one query together.
    $counted = array();

    foreach ($fields as $i => $field) {
        $fields[$i]['_kind'] = pg_cf_field_kind($field);
        $collection_kind = pg_coll_field_kind($field['collection_kind'] ?? '', (string) ($field['type'] ?? ''));
        $unit = pg_duration_unit($collection_kind);

        // A collection's Number field is one too; a code is none.
        if ($collection_kind === 'number') {
            $fields[$i]['_kind'] = array('is' => 'number');
        } elseif (($collection_kind !== '') && ($fields[$i]['_kind']['is'] === 'number')) {
            $fields[$i]['_kind'] = array('is' => (string) $field['type']);
        }

        $fields[$i]['_shape'] = pg_form_summary_shape($fields[$i]['_kind']);

        if ($unit !== '') {
            $fields[$i]['_kind'] = array('is' => 'duration', 'unit' => $unit);
            $fields[$i]['_shape'] = 'duration';
        }

        $by_values = in_array($fields[$i]['_shape'], array('number', 'total', 'choice', 'table', 'ranking'), true);

        if (!$by_values || pg_form_summary_multiple($field)) {
            $counted = array_merge($counted, $field['ids']);
        }
    }

    // A field that points at records, products or pages is read by their
    // titles; its stored answers are codes.
    $kinds = isset($deps['kinds']) ? $deps['kinds']
        : pg_submitted_form_reference_kinds($fields ? array_merge(...array_column($fields, 'ids')) : array());

    $queries = pg_form_summary_queries($filter, $pages, $counted);
    $total = $run($queries['total']['sql'], $queries['total']['params']);
    $out['submissions'] = (int) (is_array($total) && isset($total[0]['total']) ? $total[0]['total'] : 0);

    if (!$fields) {
        return $out;
    }

    // With no submission every count is 0: no query over the answers.
    $live = ($out['submissions'] > 0);
    $answers = array();
    $waits = $deps['waits'] ?? (isset($deps['run']) ? null : 'pg_form_number_box_waits');

    if ($live && $waits && in_array('text', array_column($fields, '_shape'), true)) {
        $out['waits'] = (bool) $waits($pages);
    }

    // How many submissions were asked a number box: the ones of the pages it
    // stands on.
    $asked = array();

    if ($live && (count($pages) > 1) && in_array('total', array_column($fields, '_shape'), true)) {
        $rows = $run($queries['page_totals']['sql'], $queries['page_totals']['params']);
        $asked = is_array($rows) ? array_column($rows, 'submissions', 'page_id') : array();
    }

    if ($live && $queries['answers']) {
        $rows = $run($queries['answers']['sql'], $queries['answers']['params']);

        foreach ((is_array($rows) ? $rows : array()) as $row) {
            $answers[(int) $row['field_id']] = (int) $row['answers'];
        }
    }

    $options = array();

    if (array_intersect(array('choice', 'table'), array_column($fields, '_shape'))) {
        $rows = $run('SELECT form_field_id, label, value FROM form_field_options WHERE ' . pg_form_summary_in_sql('page_id', count($pages))
            . ' ORDER BY sort_order, id', array_map('strval', $pages));

        foreach ((is_array($rows) ? $rows : array()) as $row) {
            $options[(int) $row['form_field_id']][] = $row;
        }
    }

    // The number boxes a choice can be counted by, and the answers of those
    // that count one: the same reading as on the box's own card.
    $boxes = array();
    $sums = array_intersect_key($deps['sums'] ?? array(), array_flip(array_keys(array_column($fields, null, 'id'))));
    $read = array();

    foreach ($fields as $field) {
        if ($field['_shape'] !== 'total') {
            continue;
        }

        $id = (int) $field['id'];
        $boxes[$id] = pg_submitted_form_list_field_label($field['label'] ?? '', $field['name'] ?? '', 60)['text'];

        if ($live && in_array($id, $sums, true)) {
            $query = pg_form_summary_for_fields($queries['values'], $field['ids']);
            $rows = $run($query['sql'], $query['params']);
            $read[$id] = array('ids' => $field['ids'], 'rows' => is_array($rows) ? $rows : array());
        }
    }

    foreach ($fields as $field) {
        $id = (int) $field['id'];
        $ids = $field['ids'];
        $kind = $field['_kind'];
        $shape = $field['_shape'];
        $label = pg_submitted_form_list_field_label($field['label'] ?? '', $field['name'] ?? '', 120);
        $count = 0;

        foreach ($ids as $one) {
            $count += isset($answers[$one]) ? $answers[$one] : 0;
        }

        $entry = array(
            'id' => $id,
            'ids' => $ids,
            'name' => (string) ($field['name'] ?? ''),
            'label' => pg_form_answers_label($label['text'], !empty($field['retired'])),
            'title' => $label['title'],
            'kind' => $kind['is'],
            'shape' => $shape,
            'answers' => $count,
        );

        $values = array();
        $by_values = in_array($shape, array('number', 'total', 'choice', 'table'), true);

        if ($live && $by_values) {
            if (isset($read[$id])) {
                $values = $read[$id]['rows'];
            } else {
                $query = pg_form_summary_for_fields($queries['values'], $ids);
                $values = $run($query['sql'], $query['params']);
                $values = is_array($values) ? $values : array();
            }

            if (!in_array($id, $counted, true)) {
                $entry['answers'] = $count = (int) array_sum(array_column($values, 'answers'));
            }
        }

        // The options of the field and of its namesakes, each value once.
        $field_options = array();

        foreach ($ids as $one) {
            $field_options = array_merge($field_options, $options[$one] ?? array());
        }

        if ($shape === 'number') {
            $entry = array_merge($entry, pg_form_summary_number($kind, $values));
            $entry['scale'] = ($kind['is'] === 'scale') ? $kind['to'] : $kind['count'];
            $entry['from'] = ($kind['is'] === 'scale') ? $kind['from'] : 1;
            $entry['look'] = ($kind['is'] === 'rating') ? $kind['shape'] : '';

            // A stored number outside the scale is no answer of it.
            if (!in_array($id, $counted, true)) {
                $entry['answers'] = (int) array_sum(array_column($entry['values'], 'count'));
            }
        } elseif ($shape === 'total') {
            $entry = array_merge($entry, pg_form_number_totals($values, $deps['comma'] ?? null));
            $total = (count($pages) > 1) ? (int) array_sum(array_intersect_key($asked, array_flip($field['pages']))) : $out['submissions'];
            $entry['empty'] = max(0, $total - $entry['answers']);
        } elseif (($shape === 'choice') || ($shape === 'table')) {
            $other = ($shape === 'choice') ? pg_cf_field_other($field) : null;
            $whole = $count;

            if ($shape === 'choice') {
                $entry['boxes'] = $boxes;
                $box = $sums[$id] ?? 0;

                if (isset($boxes[$box])) {
                    $entry['counted_by'] = $box;
                    $pairs = $once = array();

                    if ($live && $count) {
                        $ask = function ($by_answer) use ($run, $filter, $pages, $read, $box, $ids) {
                            $query = pg_form_summary_for_fields(pg_form_summary_weighted_query($filter, $pages, $read[$box]['ids'], $by_answer), $ids);
                            $rows = $run($query['sql'], $query['params']);

                            return is_array($rows) ? $rows : array();
                        };
                        $pairs = $ask(true);
                        // With one answer a submission every pair is one already.
                        $once = pg_form_summary_multiple($field) ? $ask(false) : $pairs;
                    }

                    $weighted = pg_form_summary_weighted($pairs, $once, pg_form_number_answers($read[$box]['rows'] ?? array(), $deps['comma'] ?? null));
                    $values = $weighted['rows'];
                    $whole = $weighted['total'];
                    $entry += array('places' => $weighted['places'], 'empty' => $weighted['empty'], 'unread' => $weighted['unread']);
                }
            }

            $entry['options'] = pg_form_summary_choice($field_options, $values, $whole, $other, $field['earlier']);

            if (isset($kinds[$id])) {
                $entry['options'] = pg_form_summary_reference_labels($entry['options'], $kinds[$id]);
            }

            if ($other) {
                $entry['other_latest'] = array();

                if ($live && $count) {
                    $query = pg_form_summary_other_query($queries['other'], $ids, pg_cf_other_labels($other));
                    $rows = $run($query['sql'], $query['params']);

                    foreach ((is_array($rows) ? $rows : array()) as $row) {
                        $text = pg_cf_other_text($field, (string) $row['answer']);

                        if (($text !== null) && (trim($text) !== '')) {
                            $entry['other_latest'][] = array('form_id' => (int) $row['form_id'], 'submitted' => (int) $row['submitted'], 'text' => $text);
                        }
                    }
                }
            }

            if ($shape === 'table') {
                $entry['order'] = array();

                foreach ($field_options as $option) {
                    $value = (string) ($option['value'] ?? '');

                    if (($value !== '') && !isset($entry['order'][$value])) {
                        $label = trim((string) ($option['label'] ?? ''));
                        $entry['order'][$value] = ($label !== '') ? $label : $value;
                    }
                }

                $entry['table'] = $kind['table'];
                $entry['row'] = $kind['row'];
                $entry['table_title'] = pg_form_summary_table_title($field['label'] ?? '', $kind['row']);
            }
        } elseif ($shape === 'ranking') {
            $rows = array();

            if ($live) {
                $query = pg_form_summary_for_fields($queries['ranks'], $ids);
                $rows = $run($query['sql'], $query['params']);
                $rows = is_array($rows) ? $rows : array();
                $entry['answers'] = (int) array_sum(array_column($rows, 'answers'));
            }

            $entry['ranks'] = pg_form_summary_ranking($kind['options'], $rows);
        } elseif ($shape === 'duration') {
            $rows = array();

            if ($count) {
                $query = pg_form_summary_for_fields(pg_form_summary_duration_query($filter, $pages, $kind['unit']), $ids);
                $rows = $run($query['sql'], $query['params']);
            }

            $row = (is_array($rows) && isset($rows[0])) ? $rows[0] : array();
            $entry['unit'] = $kind['unit'];
            $entry['lengths'] = (int) ($row['lengths'] ?? 0);

            foreach (array('shortest', 'longest', 'average') as $figure) {
                // An extreme keeps every part stored; the average is
                // rounded to the unit.
                $entry[$figure] = $entry['lengths']
                    ? pg_duration_of_seconds($row[$figure], ($figure === 'average') ? $kind['unit'] : 'milliseconds') : null;
            }
        } elseif ($shape === 'text') {
            $entry['latest'] = array();

            if ($count) {
                $query = pg_form_summary_for_fields($queries['latest'], $ids);
                $rows = $run($query['sql'], $query['params']);

                foreach ((is_array($rows) ? $rows : array()) as $row) {
                    $text = pg_form_summary_answer_text($row['answer'] ?? '', $row['type'] ?? '');

                    if (isset($kinds[$id])) {
                        $text = pg_submitted_form_reference_text($kinds[$id], $text);
                    }

                    if ($text !== '') {
                        $entry['latest'][] = array('form_id' => (int) $row['form_id'], 'submitted' => (int) $row['submitted'], 'text' => $text);
                    }
                }
            }
        }

        $out['fields'][] = $entry;
    }

    $out['fields'] = pg_form_summary_tables($out['fields']);

    // A table's answers: the submissions that answered any of its rows.
    foreach ($out['fields'] as $i => $entry) {
        if (($entry['shape'] === 'table') && $live && (count($entry['rows']) > 1)) {
            $query = pg_form_summary_for_fields($queries['table'], $entry['ids']);
            $rows = $run($query['sql'], $query['params']);
            $out['fields'][$i]['answers'] = (int) (is_array($rows) && isset($rows[0]['answers']) ? $rows[0]['answers'] : $entry['answers']);
        }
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

/**
 * A count and a share as the bars show them: "3 · 60%". Pure but for the
 * site's number separators.
 *
 * @param int   $count
 * @param float $share 0..1
 * @return string
 */
function pg_form_summary_count_text($count, $share)
{
    return pg_format_number((int) $count, 0) . ' · ' . pg_format_number($share * 100, 0) . '%';
}

/**
 * One bar: its label and its figure on a line, the bar under them. Pure.
 *
 * @param string $label_html the label, escaped
 * @param string $figure     the figure, plain
 * @param float  $share      the bar's width, 0..1
 * @return string
 */
function pg_form_summary_bar_html($label_html, $figure, $share)
{
    $width = max(0, min(100, round($share * 100, 1)));

    return '<div class="pg-form-summary-bar-line"><span class="pg-text-2">' . $label_html . '</span>'
        . '<span class="pg-text-meta pg-tabular">' . h($figure) . '</span></div>'
        . '<div class="progress" role="presentation"><div class="progress-bar" style="width:' . $width . '%"></div></div>';
}

/**
 * Texts cut at two lines (a text field's latest answers, an "Other"
 * option's texts). Pure.
 *
 * @param array  $latest list of array('text')
 * @param string $class  more classes
 * @return string
 */
function pg_form_summary_texts_html($latest, $class = '')
{
    if (!$latest) {
        return '';
    }

    $html = '<ul class="pg-form-summary-texts' . $class . '">';

    foreach ($latest as $item) {
        $html .= '<li class="pg-text-2">' . h(trim((string) $item['text'])) . '</li>';
    }

    return $html . '</ul>';
}

// The ending of a counted word in English: "1 answer", "2 answers". Pure.
function pg_form_summary_plural($count)
{
    return ((int) $count === 1) ? '' : 's';
}

// The colours of a table question's columns, in turn.
function pg_form_summary_tones()
{
    return array('blue', 'teal', 'amber', 'violet', 'rose', 'gray');
}

/**
 * What a choice is counted by: its answers, or the sum of one of the form's
 * number boxes. '' for a form without a number box. The tab's script writes
 * the pick into the address (view_submitted_forms.php).
 *
 * @param array $entry a choice's entry
 * @return string
 */
function pg_form_summary_count_select($entry)
{
    if (empty($entry['boxes'])) {
        return '';
    }

    $id = 'pg_form_summary_count_' . (int) $entry['id'];
    $html = '<div class="pg-form-summary-count"><label class="pg-text-meta" for="' . $id . '">' . h(lang('Counted by')) . '</label>'
        . '<select class="form-control form-control-sm" id="' . $id . '" data-pg-summary-count="' . (int) $entry['id'] . '"><option value="">' . h(lang('Answers')) . '</option>';

    foreach ($entry['boxes'] as $box => $label) {
        $html .= '<option value="' . (int) $box . '"' . (((int) $box === ($entry['counted_by'] ?? 0)) ? ' selected' : '') . '>'
            . h(lang(array('string' => 'Sum of {var:1}', 'vars' => $label))) . '</option>';
    }

    return $html . '</select></div>';
}

/**
 * A card's body by its entry's shape (board S1, lines 4 to 9). Pure but
 * for lang() and the number separators.
 *
 * @param array  $entry    an entry of pg_form_summary()
 * @param string $list_url the list's address ("All answers")
 * @return string
 */
function pg_form_summary_card_body($entry, $list_url)
{
    $answers = (int) $entry['answers'];

    switch ($entry['shape']) {
        case 'number':
            $average = ($entry['average'] === null) ? '–' : pg_format_number($entry['average'], 1);
            $beside = '';

            // A star or heart rating shows its icons filled to the average,
            // to the nearest half; a numbered rating and a scale "of N".
            if (($entry['kind'] === 'rating') && (($entry['look'] ?? '') !== 'number') && ($entry['average'] !== null)) {
                $icon = (($entry['look'] ?? '') === 'heart') ? 'heart' : 'star';
                $filled = round($entry['average'] * 2) / 2;

                for ($i = 1; $i <= (int) $entry['scale']; $i++) {
                    $beside .= '<i class="bi bi-' . $icon . (($i <= $filled) ? '-fill' : ((($i - 0.5) == $filled) ? '-half' : '')) . '" aria-hidden="true"></i>';
                }

                $beside = '<span class="visually-hidden">' . h(lang(array('string' => 'of {var:1}', 'vars' => $entry['scale']))) . '</span>' . $beside;
            } else {
                $beside = h(lang(array('string' => 'of {var:1}', 'vars' => $entry['scale'])));
            }

            $html = '<p class="pg-figure-value">' . h($average) . ' <small class="fg-emphasis-warning">' . $beside . '</small></p>'
                . '<ul class="list-unstyled mb-0 pg-form-summary-bars">';

            foreach ($entry['values'] as $value) {
                $html .= '<li>' . pg_form_summary_bar_html(h($value['value']), pg_format_number($value['count'], 0), $answers ? $value['count'] / $answers : 0) . '</li>';
            }

            return $html . '</ul>';

        case 'total':
            $places = (int) $entry['places'];
            $html = '<p class="pg-figure-value">' . h(pg_form_number_shown($entry['total'], $places)) . ' <small class="pg-text-meta">' . h(lang('in total')) . '</small></p>'
                . '<ul class="list-unstyled mb-0 pg-form-summary-bars">';

            foreach (array(
                array(lang('Average'), pg_form_number_shown($entry['average'], 2)),
                array(lang('Smallest'), pg_form_number_shown($entry['smallest'], $places)),
                array(lang('Largest'), pg_form_number_shown($entry['largest'], $places)),
                array(lang('Left empty'), pg_format_number($entry['empty'], 0)),
            ) as $line) {
                $html .= '<li class="pg-form-summary-bar-line"><span class="pg-text-2">' . h($line[0]) . '</span><span class="pg-text-meta pg-tabular">' . h($line[1]) . '</span></li>';
            }

            $html .= '</ul>';

            if ($entry['unread'] > 0) {
                $html .= '<p class="pg-text-meta mt-3 mb-0">' . h(lang(array('string' => '{var:1} answer{suffix:1} left out: not written as a number.', 'vars' => pg_format_number($entry['unread'], 0), 'suffix' => pg_form_summary_plural((int) $entry['unread'])))) . '</p>';
            }

            // Whoever typed 1.000 for a thousand finds out why it counts as 1.
            if ($entry['points'] > 0) {
                $html .= '<p class="pg-text-meta mt-3 mb-0">' . h(lang(array('string' => 'A point is read as the decimal mark: {var:1} answer{suffix:1} written like {var:2}.', 'vars' => array(pg_format_number($entry['points'], 0), $entry['point']), 'suffix' => array(((int) $entry['points'] === 1) ? '' : 's')))) . '</p>';
            }

            return $html;

        case 'choice':
            $weighted = isset($entry['counted_by']);
            $html = pg_form_summary_count_select($entry) . '<ul class="list-unstyled mb-0 pg-form-summary-bars">';

            foreach ($entry['options'] as $bar) {
                $html .= '<li>' . pg_form_summary_bar_html(h($bar['label']), $weighted
                    ? pg_form_number_shown($bar['count'], $entry['places']) . ' · ' . pg_format_number($bar['share'] * 100, 0) . '%'
                    : pg_form_summary_count_text($bar['count'], $bar['share']), $bar['share']);

                if (!empty($bar['other'])) {
                    $html .= pg_form_summary_texts_html($entry['other_latest'] ?? array(), ' pg-form-summary-other');
                }

                $html .= '</li>';
            }

            $html .= '</ul>';

            if ($weighted && ($entry['empty'] > 0)) {
                $html .= '<p class="pg-text-meta mt-3 mb-0">' . h(lang(array('string' => '{var:1} answer{suffix:1} counted as 0: the number was left empty.', 'vars' => $entry['empty'], 'suffix' => pg_form_summary_plural($entry['empty'])))) . '</p>';
            }

            if ($weighted && ($entry['unread'] > 0)) {
                $html .= '<p class="pg-text-meta mt-3 mb-0">' . h(lang(array('string' => '{var:1} answer{suffix:1} counted as 0: the number is not written as one.', 'vars' => pg_format_number($entry['unread'], 0), 'suffix' => pg_form_summary_plural($entry['unread'])))) . '</p>';
            }

            return $html;

        case 'table':
            $tones = pg_form_summary_tones();
            $html = '<ul class="pg-form-summary-legend pg-text-meta">';

            foreach ($entry['columns'] as $i => $column) {
                $html .= '<li><i class="pg-form-summary-dot pg-tone-' . $tones[$i % count($tones)] . '" aria-hidden="true"></i>' . h($column['label']) . '</li>';
            }

            $html .= '</ul><ul class="list-unstyled mb-0 pg-form-summary-bars">';

            foreach ($entry['rows'] as $row) {
                $total = array_sum($row['counts']);
                $said = array();
                $parts = '';

                foreach ($entry['columns'] as $i => $column) {
                    $count = $row['counts'][$i];
                    $said[] = $column['label'] . ' ' . $count;

                    if ($count > 0) {
                        $parts .= '<div class="progress" style="width:' . round($count / $total * 100, 1) . '%"><div class="progress-bar pg-tone-' . $tones[$i % count($tones)] . '"></div></div>';
                    }
                }

                $html .= '<li><div class="pg-form-summary-bar-line"><span class="pg-text-2">' . h($row['label']) . '</span>'
                    . '<span class="pg-text-meta pg-tabular">' . h(lang(array('string' => '{var:1} answer{suffix:1}', 'vars' => pg_format_number($row['answers'], 0), 'suffix' => pg_form_summary_plural((int) $row['answers'])))) . '</span></div>'
                    . '<div class="progress-stacked" role="img" aria-label="' . h(implode(', ', $said)) . '">' . $parts . '</div></li>';
            }

            return $html . '</ul>';

        case 'ranking':
            $html = '<ol class="list-unstyled mb-0 pg-form-summary-bars">';

            foreach ($entry['ranks'] as $place => $rank) {
                $html .= '<li class="pg-form-summary-bar-line"><span class="pg-text-2"><b class="pg-tabular">' . ($place + 1) . '.</b> ' . h($rank['label']) . '</span>'
                    . '<span class="pg-text-meta pg-tabular" title="' . h(lang('Average place')) . '">' . h(($rank['average'] === null) ? '–' : pg_format_number($rank['average'], 1)) . '</span></li>';
            }

            return $html . '</ol>';

        case 'duration':
            $figure = function ($name) use ($entry) {
                return h(($entry[$name] === null) ? '–' : pg_duration_shown($entry[$name], $entry['unit']));
            };
            $html = '<p class="pg-figure-value">' . $figure('average') . ' <small class="pg-text-meta">' . h(lang('on average')) . '</small></p>'
                . '<ul class="list-unstyled mb-0 pg-form-summary-bars">';

            foreach (array('shortest' => lang('Shortest'), 'longest' => lang('Longest')) as $name => $label) {
                $html .= '<li class="pg-form-summary-bar-line"><span class="pg-text-2">' . h($label) . '</span><span class="pg-text-meta pg-tabular">' . $figure($name) . '</span></li>';
            }

            $html .= '</ul>';

            // Answers from before the field became a duration.
            if ($entry['lengths'] < $answers) {
                $html .= '<p class="pg-text-meta mt-3 mb-0">' . h(lang(array('string' => '{var:1} answer{suffix:1} left out: not written as a length of time.', 'vars' => $answers - $entry['lengths'], 'suffix' => pg_form_summary_plural($answers - $entry['lengths'])))) . '</p>';
            }

            return $html;

        case 'text':
            if (!$entry['latest']) {
                return '<p class="pg-text-meta mb-0">' . h(lang('No answer in this period.')) . '</p>';
            }

            return pg_form_summary_texts_html($entry['latest'])
                . '<p class="mt-3 mb-0"><a class="pg-button pg-button-quiet pg-button-sm" href="' . h($list_url) . '"><i class="bi bi-list-ul" aria-hidden="true"></i>' . h(lang('All answers')) . '</a></p>';
    }

    return '';
}

/**
 * Does the list's Status filter ask for incomplete submissions only? The
 * advanced filters' Status, applied only while they are on
 * (pg_submitted_form_list_filter()); the summary counts sent submissions,
 * so it is then empty. Pure.
 *
 * @param array $state the list's session filters
 * @return bool
 */
function pg_form_summary_incomplete_only($state)
{
    return (($state['advanced_filters'] ?? false) == true)
        && (pg_submitted_form_list_value((array) $state, 'status') === 'incomplete');
}

/**
 * The Summary tab's content (board S1): the head line "N submissions ·
 * <period>", then one card per question, two columns from 992 px; the
 * look's empty state when no submission is in the period. Pure but for
 * lang() and the number separators.
 *
 * @param array  $summary    pg_form_summary()'s answer
 * @param string $period     the list's period as text (pg_list_period_heading())
 * @param string $list_url   the list's address
 * @param bool   $incomplete the list's Status filter asks for incomplete
 *                           submissions (pg_form_summary_incomplete_only()):
 *                           the empty state says the summary counts sent ones
 * @return string markup
 */
function pg_form_summary_cards_html($summary, $period, $list_url = 'view_submitted_forms.php', $incomplete = false)
{
    $count = (int) $summary['submissions'];
    $html = '<p class="pg-text-2 mb-5"><b class="pg-tabular">'
        . h(lang(array('string' => '{var:1} submission{suffix:1}', 'vars' => pg_format_number($count, 0), 'suffix' => pg_form_summary_plural($count)))) . '</b>'
        . ((trim((string) $period) !== '') ? ' · ' . h($period) : '') . '</p>';

    if (!$count || !$summary['fields']) {
        return $html . '<div class="pg-card-inner"><div class="ws-empty py-5"><i class="bi bi-bar-chart" aria-hidden="true"></i>'
            . h($count ? lang('This form has no question to sum up.')
                : ($incomplete ? lang('The summary counts sent submissions only, and the Status filter shows incomplete ones.') : lang('No submissions in this period.')))
            . '</div></div>';
    }

    if (!empty($summary['waits'])) {
        $html .= '<p class="pg-text-meta mb-5">' . h(lang('If this form has number boxes, their totals come once its design is saved again.')) . '</p>';
    }

    $html .= '<div class="row row-cols-1 lg:row-cols-2 g-7">';

    foreach ($summary['fields'] as $entry) {
        $id = 'pg_form_summary_' . (int) $entry['id'];
        $html .= '<div class="col"><section class="pg-card pg-look-pad h-100" aria-labelledby="' . $id . '">'
            . '<div class="pg-form-summary-card-head"><h3 class="pg-title-status" id="' . $id . '"'
            . (($entry['title'] ?? '') !== '' ? ' title="' . h($entry['title']) . '"' : '') . '>' . h($entry['label']) . '</h3>'
            . '<span class="pg-text-meta pg-tabular">' . h(lang(array('string' => '{var:1} answer{suffix:1}', 'vars' => pg_format_number($entry['answers'], 0), 'suffix' => pg_form_summary_plural((int) $entry['answers'])))) . '</span></div>'
            . pg_form_summary_card_body($entry, $list_url)
            . '</section></div>';
    }

    return $html . '</div>';
}
