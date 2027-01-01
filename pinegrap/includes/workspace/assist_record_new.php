<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - new records and products of an assistant's job (the
 * "Complete with an assistant" flow box): the change kinds record_new (a
 * new record of a collection, saved for later as Add Submitted Form's "Save
 * for Later" makes it) and product_new (a new product, on sale only once a
 * person applied one that asks for it), the
 * tool propose_record, their difference drawer, and the checklist of the
 * box's instruction: its "[ ]" lines, marked for each record with the tool
 * mark_checks, counted on the work card's row ("3 / 3"), given to the boxes
 * after as the value checks, and lowering "Applies" to "Proposes" for a
 * record with a check not met.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Checks one instruction holds at most. */
define('WS_ASSIST_CHECKS_MAX', 20);

/** A reason given for a check not met, at most, in characters. */
define('WS_ASSIST_CHECKS_WHY_MAX', 200);

/** Answers one new record is given at most. */
define('WS_ASSIST_RN_ANSWERS_MAX', 50);

/**
 * The checklist of an instruction: every line starting with "[ ]" (spaces
 * before it allowed) is a check, its text the rest of the line. A line
 * with no text after the mark is not a check. Pure.
 *
 * @param mixed $instruction
 * @return string[]
 */
function ws_assist_checklist($instruction)
{
    $out = array();

    foreach (preg_split('/\R/u', is_scalar($instruction) ? (string) $instruction : '') as $line) {
        if (!preg_match('/^\s*\[ \]\s*(.*)$/u', $line, $m)) {
            continue;
        }

        $text = trim(preg_replace('/\s+/u', ' ', $m[1]));

        if (($text !== '') && (count($out) < WS_ASSIST_CHECKS_MAX)) {
            $out[] = mb_substr($text, 0, 255);
        }
    }

    return $out;
}

/**
 * The marks the assistant gives a record's checks, one for each check in
 * the checklist's order: met, or not met with why it could not be. The
 * sentence for the assistant when they do not fit the checklist. Pure.
 *
 * @param string[] $checks ws_assist_checklist()
 * @param mixed    $marks  [{met, why}]
 * @return array|string met (count), of, missed (the first reason, '' for none)
 */
function ws_assist_checks_marks($checks, $marks)
{
    $checks = array_values((array) $checks);

    if (empty($checks)) {
        return 'The instruction has no checklist: no line starts with "[ ]". Leave this tool.';
    }

    if (!is_array($marks) || (count($marks) !== count($checks))) {
        return 'checks: give one mark for each of the ' . count($checks) . ' checks, in their order: ' . implode(' | ', $checks) . '.';
    }

    $met = 0;
    $missed = '';

    foreach (array_values($marks) as $n => $mark) {
        $mark = is_array($mark) ? $mark : array();
        $ok = in_array($mark['met'] ?? null, array(true, 1, '1', 'true', 'yes'), true);
        $why = is_scalar($mark['why'] ?? null) ? trim(preg_replace('/\s+/u', ' ', (string) $mark['why'])) : '';

        if ($ok) {
            $met++;
            continue;
        }

        if ($why === '') {
            return 'checks[' . $n . ']: say why "' . $checks[$n] . '" could not be met.';
        }

        $missed = ($missed === '') ? mb_substr($why, 0, WS_ASSIST_CHECKS_WHY_MAX) : $missed;
    }

    return array('met' => $met, 'of' => count($checks), 'missed' => $missed);
}

/**
 * The marks of a job by record, from its log's "checks" lines: the last
 * marks of each record (its item's kind and id), with the request they
 * were given in. Pure.
 *
 * @param array $lines ws_assist_log_lines()
 * @return array "type:id" => met, of, missed, request
 */
function ws_assist_checks_of($lines)
{
    $out = array();

    foreach ((array) $lines as $line) {
        if ((string) ($line['kind'] ?? '') !== 'checks') {
            continue;
        }

        $values = (array) ($line['values'] ?? array());
        $out[(string) ($values['record_type'] ?? '') . ':' . (int) ($values['record_id'] ?? 0)] = array(
            'met'     => (int) ($values['met'] ?? 0),
            'of'      => (int) ($values['of'] ?? 0),
            'missed'  => (string) ($values['missed'] ?? ''),
            'request' => (int) ($values['request'] ?? 0),
        );
    }

    return $out;
}

/**
 * Whether a change of a job stays proposed for its checks: the job's
 * instruction has a checklist and the change's record was not marked in
 * the change's request with every check met. A new record (id 0) counts
 * the marks of any record given in its request. Pure.
 *
 * @param string[] $checks ws_assist_checklist()
 * @param array    $marks  ws_assist_checks_of()
 * @param string   $key    the change's item kind and id, "type:id"
 * @param int      $request the change's request
 * @return bool
 */
function ws_assist_checks_held($checks, $marks, $key, $request)
{
    if (empty($checks)) {
        return false;
    }

    $new = (substr((string) $key, -2) === ':0');
    $found = false;

    foreach ((array) $marks as $at => $mark) {
        if (((string) $at !== (string) $key) && !($new && ((int) $mark['request'] === (int) $request))) {
            continue;
        }

        if ((int) $mark['met'] < (int) $mark['of']) {
            return true;
        }

        $found = true;
    }

    return !$found;
}

/**
 * A record's marks on the work card's row: the pill "3 / 3" (teal with
 * every check met, amber with one not) and the line's part, "3 / 3 checks"
 * or the reason of the first check not met. Pure but for the words.
 *
 * @param array $mark met, of, missed
 * @return array pill (label, tone), line
 */
function ws_assist_checks_row($mark)
{
    $met = (int) ($mark['met'] ?? 0);
    $of = (int) ($mark['of'] ?? 0);
    $count = $met . ' / ' . $of;

    return array(
        'pill' => array('label' => $count, 'tone' => ($met >= $of) ? 'teal' : 'amber'),
        'line' => ($met >= $of) ? lang(array('string' => '{var:1} check{suffix:1} met', 'vars' => $count, 'suffix' => ($of === 1) ? '' : 's')) : (string) ($mark['missed'] ?? ''),
    );
}

/**
 * The work card with its records' marks: each row of a record the job
 * marked shows its count as the pill (beside its buttons; a state pill
 * stays but for "Applied") and the count or the reason of a check not met
 * at the end of its line. A row is found by its change, or by its title
 * among the job's items.
 *
 * @param array $card    ws_assist_card_data()
 * @param array $job     ws_assist_jobs
 * @param array $items   ws_assist_items of the job
 * @param array $changes ws_ai_changes of the job (id, record_type, record_id)
 * @return array
 */
function ws_assist_checks_card($card, $job, $items, $changes)
{
    $marks = ws_assist_checks_of(ws_assist_log_lines((string) ($job['log'] ?? '')));

    if (empty($marks) || empty($card['rows'])) {
        return $card;
    }

    $by_change = array();
    $by_title = array();

    foreach ((array) $changes as $change) {
        $by_change[(int) $change['id']] = ws_assist_change_item($change, $items);
    }

    foreach ((array) $items as $item) {
        // "A record" stands for any of them, so its row is not found by it.
        if ((string) $item['title'] === lang('A record')) {
            continue;
        }

        $by_title[(string) $item['title']] = $by_title[(string) $item['title']] ?? ((string) $item['record_type'] . ':' . (int) $item['record_id']);
    }

    foreach ($card['rows'] as $n => $row) {
        $key = ((int) ($row['change'] ?? 0) > 0) ? ($by_change[(int) $row['change']] ?? '') : ($by_title[(string) $row['title']] ?? '');

        if (($key === '') || !isset($marks[$key]) || ((string) ($row['kind'] ?? '') === 'fold')) {
            continue;
        }

        $shown = ws_assist_checks_row($marks[$key]);

        if (($row['pill'] === null) || ((string) ($row['pill']['tone'] ?? '') === 'teal')) {
            $card['rows'][$n]['pill'] = $shown['pill'];
        }

        if (($shown['line'] !== '') && empty($row['closed'])) {
            $card['rows'][$n]['line'] = (((string) $row['line'] !== '') ? $row['line'] . ' · ' : '') . $shown['line'];
        }
    }

    return $card;
}

/**
 * The value checks for the boxes after: a line for each record marked,
 * "<title>: 3 / 3" or "<title>: 2 / 3 · <reason>". Pure.
 *
 * @param array $job   ws_assist_jobs (log)
 * @param array $items ws_assist_items (record_type, record_id, title)
 * @return string
 */
function ws_assist_checks_text($job, $items)
{
    $marks = ws_assist_checks_of(ws_assist_log_lines((string) ($job['log'] ?? '')));
    $lines = array();

    foreach ((array) $items as $item) {
        $mark = $marks[(string) $item['record_type'] . ':' . (int) $item['record_id']] ?? null;

        if ($mark !== null) {
            $lines[] = (string) $item['title'] . ': ' . $mark['met'] . ' / ' . $mark['of'] . (($mark['missed'] !== '') ? ' · ' . $mark['missed'] : '');
        }
    }

    return implode("\n", $lines);
}

/**
 * The job record's line of a record's marks: "Checks marked", the count
 * and the reason of a check not met. Pure but for the words.
 *
 * @param array $values met, of, missed
 * @return array text, detail
 */
function ws_assist_checks_record_sentence($values)
{
    $detail = array(((int) ($values['met'] ?? 0)) . ' / ' . ((int) ($values['of'] ?? 0)));

    if ((string) ($values['missed'] ?? '') !== '') {
        $detail[] = (string) $values['missed'];
    }

    return array('text' => lang('Checks marked'), 'detail' => $detail);
}

/**
 * Why a job may not apply one of its changes at once now, '' when it may:
 * asked by ws_change_apply_check() while the job applies its own changes
 * (ws_assist_applying()), never for a person's approval, the deciders'
 * included (ws_assist_decide_apply()). A record with a check not met stays
 * proposed; a change asked every time (ws_change_asks_always()), a new
 * product put on sale among them, and a new record outside the forms its
 * area is narrowed to too.
 *
 * @param array $change ws_ai_changes
 * @return string
 */
function ws_assist_rn_apply_refusal($change)
{
    if (!function_exists('ws_assist_applying') || !ws_assist_applying() || ((int) ($change['assist_job_id'] ?? 0) <= 0)
        || (ws_assist_deciding() === 'person')) {
        return '';
    }

    // What the Site keeper's permission names is not asked again.
    $asks = !ws_change_keeper_writes($change, 'assist');

    if ($asks && ws_assist_rn_on_sale((string) $change['record_type'], (string) $change['action'], ws_assist_change_fields($change))) {
        return lang('A new product goes on sale only once a person applies it.');
    }

    if ($asks && ws_change_row_asks_always($change)) {
        return lang('Only a person applies this change, with the button on its card.');
    }

    $job = ws_assist_job((int) $change['assist_job_id']);

    if (!$job) {
        return '';
    }

    $config = ws_assist_job_settings($job);
    $key = ws_assist_item_type((string) $change['record_type']) . ':' . (int) $change['record_id'];

    if (ws_assist_checks_held($config['checks'], ws_assist_checks_of(ws_assist_log_lines((string) $job['log'])), $key, (int) $change['request_id'])) {
        return lang('A check of the instruction is not met, so the change waits for a person.');
    }

    if ((string) $change['record_type'] === 'record_new') {
        $values = ws_assist_rn_change_values($change);

        if (!ws_assist_rn_inside($config, (int) ($values['form'] ?? 0))) {
            return lang('This form is outside the forms the job may change.');
        }
    }

    return '';
}

/**
 * A change's values by field name, as proposed. Pure.
 *
 * @param array $change ws_ai_changes (fields as JSON)
 * @return array
 */
function ws_assist_rn_change_values($change)
{
    $values = array();

    foreach ((array) json_decode((string) ($change['fields'] ?? ''), true) as $item) {
        $values[(string) ($item['name'] ?? '')] = $item['to'] ?? '';
    }

    return $values;
}

/**
 * Whether a form is inside the forms the box's "Blog and collection
 * records" area is narrowed to (every form when it is not). Pure but for
 * the area's registry.
 *
 * @param array $config ws_step_assist_normalize()
 * @param int   $form   the form's page id
 * @return bool
 */
function ws_assist_rn_inside($config, $form)
{
    $narrowed = $config['scope']['records'] ?? null;

    return !is_array($narrowed) || ws_assist_scope_inside($narrowed, array('form' => (int) $form));
}

/**
 * Whether a change is a new product put on sale as it is made, which waits
 * for a person's Apply whatever a job's box, an agent's tier or a leave
 * given in a talk allows. Pure.
 *
 * @param string   $type
 * @param string   $action
 * @param string[] $fields the names of the fields it writes
 * @return bool
 */
function ws_assist_rn_on_sale($type, $action, $fields)
{
    return ((string) $type === 'product_new') && ((string) $action === 'create') && in_array('enabled', (array) $fields, true);
}

/**
 * The kinds of a new record and a new product. A new record is one of a
 * collection, written through Add Submitted Form's writer and saved for
 * later, so it is live only once another change publishes it; its answers are
 * every field the window of "New post" can fill, by name. A new product is
 * written as the product kind writes one (ws_change_write_product()); put
 * on sale, it waits for a person's Apply (ws_assist_rn_on_sale()), and its
 * price is a money field, so tier 3. Pure but for the words.
 *
 * @param array $types the catalogue so far
 * @return array type => kind
 */
function ws_assist_rn_kinds($types)
{
    $product = array();

    foreach ((array) ($types['product']['fields'] ?? array()) as $name => $field) {
        if (!in_array($name, ws_pf_all_names(), true)) {
            $product[$name] = $field;
        }
    }

    return array(
        'record_new' => array(
            'label'    => lang('New record'),
            'area'     => 'forms', 'hint' => 'in a job',
            'right'    => 'forms',
            'tag'      => 'form',
            'table'    => 'forms',
            'actions'  => array('create', 'delete'),
            'required' => array('form'),
            'names'    => array('reference_code'),
            'fields'   => array(
                'form'    => array('int', array(1, 2147483647), lang('Collection'), 'page_id'),
                'answers' => array('answers', array(WS_ASSIST_RN_ANSWERS_MAX, 60000), lang('Answers'), '__rn_answers'),
                'files'   => array('record_files', array(20), lang('Files'), '__rn_files'),
            ),
        ),
        'product_new' => array(
            'label'    => lang('New product'),
            'area'     => 'products', 'hint' => 'in a job',
            'right'    => 'ecommerce',
            'tag'      => 'product',
            'table'    => 'products',
            'actions'  => array('create', 'delete'),
            'required' => array('name'),
            'names'    => array('short_description', 'name'),
            'asks'     => array('enabled'),
            // What waits for a person on a product waits on a new one.
            'tier3'    => (array) ($types['product']['tier3'] ?? array()),
            'fields'   => $product,
        ),
    );
}

/**
 * May an assistant fill this field of a new record? The window of "New post"
 * draws no control for a time, a date and time, or a field that points at a
 * record, a product or a page.
 *
 * @param array $field pg_rec_new_fields() row
 * @return bool
 */
function ws_assist_rn_fills($field)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');

    return ((string) $field['control'] !== '') || ws_answer_is_date($field['type'] ?? '') || ws_answer_points($field) || ws_answer_is_several($field);
}

/**
 * The fields of a collection a new record's answers may fill, in the
 * form's order: those "New post" asks with a control (text, formatted
 * text, number, date, a choice of one answer), a time, a date and time, and
 * the record, product or page a field points at.
 *
 * @param int $form the form's page id
 * @return array name => field (pg_rec_new_fields())
 */
function ws_assist_rn_fields($form)
{
    $out = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');

    foreach (ws_answer_fields_optioned((array) pg_rec_new_fields((int) $form), (int) $form) as $field) {
        if (((string) $field['name'] !== '') && ws_assist_rn_fills($field)) {
            // Its starting value as the record will keep it.
            if (ws_answer_is_date($field['type'])) {
                $field['start'] = (string) ws_answer_date_value($field['type'], $field['start'] ?? '', ws_answer_zone(), true);
            }

            $out[(string) $field['name']] = $field;
        }
    }

    return $out;
}

/**
 * A new record's answers as it will hold them: each fillable field in the
 * form's order, the answer given (a number as the item screen stores it)
 * or the field's starting value; an unknown name or an answer that is no
 * text is refused. Pure over the fields.
 *
 * @param array $fields  ws_assist_rn_fields()
 * @param mixed $answers name => answer
 * @return array|string name => answer, or the sentence for the assistant
 */
function ws_assist_rn_answers($fields, $answers)
{
    $answers = is_array($answers) ? $answers : array();

    foreach ($answers as $name => $answer) {
        if (!isset($fields[(string) $name])) {
            return 'answers: "' . $name . '" is not a field that can be filled. Use: ' . implode(', ', array_keys($fields)) . '.';
        }

        // Several answers of one field, one a line.
        if (is_array($answer) && ws_answer_is_several($fields[(string) $name])) {
            $answers[$name] = implode("\n", array_filter($answer, 'is_scalar'));
        } elseif (($answer !== null) && !is_scalar($answer)) {
            return 'answers: "' . $name . '" takes one text, not a list.';
        }
    }

    $out = array();

    foreach ($fields as $name => $field) {
        $given = array_key_exists($name, $answers);
        $value = $given ? $answers[$name] : (string) ($field['start'] ?? '');
        $value = is_scalar($value) ? trim(str_replace("\r\n", "\n", (string) $value)) : '';

        if ($given && ((string) $field['control'] === 'number') && function_exists('pg_coll_number_value') && (pg_coll_number_value($value) !== null)) {
            $value = (string) pg_coll_number_value($value);
        }

        if (isset($field['kind'])) {
            $value = pg_duration_answer(array(1 => array('kind' => $field['kind'])), 1, $value);
        }

        $out[$name] = $value;
    }

    return $out;
}

/**
 * A record read as a new record's: its collection and its answers by
 * name, as ws_assist_rn_answers() gives them, so undo finds it as made.
 *
 * @param string $type
 * @param array  $row  the forms row
 * @return array
 */
function ws_assist_rn_record_of($type, $row)
{
    if ($type !== 'record_new') {
        return $row;
    }

    $data = array();

    foreach ((array) db_items("SELECT form_field_id, data FROM form_data WHERE form_id = '" . (int) $row['id'] . "' ORDER BY id") as $answer) {
        $data[(int) $answer['form_field_id']][] = trim(str_replace("\r\n", "\n", (string) $answer['data']));
    }

    $row['__rn_answers'] = array();

    foreach (ws_assist_rn_fields((int) $row['page_id']) as $name => $field) {
        $kept = $data[(int) $field['id']] ?? array('');
        $row['__rn_answers'][$name] = ws_answer_is_several($field) ? trim(implode("\n", $kept)) : $kept[0];
    }

    $row['__rn_files'] = ws_cp_record_files((int) $row['id'], (int) $row['page_id']);

    return $row;
}

/**
 * Who may take back a new record: whoever may edit the folder of its
 * collection's page. Making one is asked of the collection itself when it
 * is written (pg_rec_new_form()). Null for another kind.
 *
 * @param array  $viewer
 * @param string $type
 * @param int    $record_id
 * @return bool|null
 */
function ws_assist_rn_allowed($viewer, $type, $record_id)
{
    if (($type !== 'record_new') || ((int) $record_id <= 0)) {
        return null;
    }

    $page = db_item("SELECT p.page_id, p.page_folder FROM forms f JOIN page p ON p.page_id = f.page_id WHERE f.id = '" . (int) $record_id . "'");

    return is_array($page) && $page && pg_page_person_edit_access($page['page_id'], $page['page_folder'], $viewer['id'], $viewer['role']);
}

/**
 * The person a new record is made in the name of, as "New post" takes it.
 *
 * @param array $viewer
 * @return array
 */
function ws_assist_rn_user($viewer)
{
    return array('username' => ws_account_username($viewer['id'])) + (array) $viewer;
}

/**
 * Why a new record or product cannot be made or taken back, '' when it
 * can. A record: a collection the person may add to, answers of its
 * fields that "New post" and Add Submitted Form take; taken back only
 * while nobody has published it. A product: only the fields the kind has,
 * its pictures, options, prices by market and catalog name as the product
 * kind answers for them (ws_pr_check()), the rest as the route reads them
 * (ws_pf_check()), a name no product holds.
 *
 * @param array      $viewer
 * @param string     $type   record_new or product_new
 * @param string     $action create or delete
 * @param array|null $record
 * @param array      $values
 * @return string
 */
function ws_assist_rn_check($viewer, $type, $action, $record, $values)
{
    if ($type === 'product_new') {
        if ($action !== 'create') {
            return '';
        }

        // The writer is the product kind's, which would write a field left
        // out of this kind, or drop it: neither happens without a word.
        $fields = ws_change_types()['product_new']['fields'];

        foreach (array_keys($values) as $name) {
            if (!isset($fields[$name])) {
                return lang(array('string' => '{var:1} cannot be changed. The fields are: {var:2}.', 'vars' => array((string) $name, implode(', ', array_keys($fields)))));
            }
        }

        $refusal = ws_pr_check($viewer, $action, $record, $values);
        $refusal = ($refusal !== '') ? $refusal : ws_pf_check($action, $record, $values, $fields);

        if ($refusal !== '') {
            return $refusal;
        }

        $name = trim((string) ($values['name'] ?? ''));
        $taken = ($name !== '') ? (int) db_value("SELECT id FROM products WHERE name = '" . e($name) . "' LIMIT 1") : 0;

        return ($taken > 0) ? lang(array('string' => 'A product with the name {var:1} already exists (id {var:2}).', 'vars' => array($name, $taken))) : '';
    }

    if ($action === 'delete') {
        return empty($record['complete']) ? '' : lang('This record is published, so it is not deleted from here.');
    }

    $form = (int) ($values['form'] ?? 0);
    $got = pg_rec_new_form(ws_assist_rn_user($viewer), $form, pg_rec_new_io(ws_assist_rn_user($viewer)));

    if ($got['status'] !== 'ok') {
        return (string) $got['message'];
    }

    $prepared = ws_assist_rn_prepare($got, (array) ($values['answers'] ?? array()));

    return is_string($prepared) ? $prepared : ws_cp_files_refusal($viewer, (int) $got['form']['page_id'], $values['files'] ?? array());
}

/**
 * The values a new record is written with, by field id, checked as "New
 * post" checks them (its refusals, then the writer's own checks); the
 * first refusal as a sentence.
 *
 * @param array $got     pg_rec_new_form() (form, fields)
 * @param array $answers name => answer
 * @return array|string field id => value
 */
function ws_assist_rn_prepare($got, $answers)
{
    $fields = array();
    $values = array();

    $several = array();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');

    foreach (ws_answer_fields_optioned((array) $got['fields'], (int) $got['form']['page_id']) as $field) {
        $fields[(string) $field['name']] = $field;
    }

    $set = pg_rec_new_asked($got['fields'], array());
    $asked = $set['asked'];

    foreach ($answers as $name => $answer) {
        if (!isset($fields[(string) $name]) || !ws_assist_rn_fills($fields[(string) $name])) {
            return lang(array('string' => '{var:1} cannot be filled here.', 'vars' => (string) $name));
        }

        $values[(int) $fields[(string) $name]['id']] = (string) $answer;

        if (ws_answer_is_several($fields[(string) $name])) {
            $refusal = ws_answer_choice_refusal($fields[(string) $name]['options'], (string) $answer, (string) $name, true);

            if ($refusal !== '') {
                return $refusal;
            }

            $several[(int) $fields[(string) $name]['id']] = ((string) $answer !== '') ? ws_answer_lines($answer) : '';
            continue;
        }

        // A required time left empty is asked for when the record is published.
        if (!in_array($fields[(string) $name], $asked, true) && (((string) $fields[(string) $name]['control'] !== '') || ((string) $answer !== ''))) {
            $asked[] = $fields[(string) $name];
        }
    }

    $errors = pg_rec_new_refusals($asked, $values, (int) $set['title'], '');
    // Written as a row for each.
    $values = array_replace($values, $several);
    $errors = $errors ? $errors : pg_rec_new_check((int) $got['form']['page_id'], $got['fields'], $values);

    return $errors ? (string) reset($errors) : $values;
}

/**
 * Makes a new record, or takes one back. Made: through "New post"'s writer
 * (pg_rec_new_write(), Add Submitted Form's own), saved for later with the
 * workspace as its revision's source. Taken back: deleted as the panel
 * deletes a record (pg_submitted_form_delete()) while it is not published.
 *
 * @param array      $viewer
 * @param string     $action create or delete
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_record_new($viewer, $action, $record, $values)
{
    $fail = function ($error) use ($record) {
        return array('ok' => false, 'error' => $error, 'id' => is_array($record) ? (int) $record['id'] : 0);
    };

    if ($action === 'delete') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');

        if (!empty($record['complete'])) {
            return $fail(lang('This record is published, so it is not deleted from here.'));
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');
        $beside = array();
        $pictures = ws_assist_pictures_of_record((int) $record['id'], $beside);

        // The names of the files deleted with it: an empty list is no failure.
        if (pg_submitted_form_delete((int) $record['id']) === false) {
            return $fail(lang('The operation failed.'));
        }

        ws_assist_pictures_take_back($viewer, $pictures, $beside);

        return array('ok' => true, 'error' => '', 'id' => (int) $record['id']);
    }

    $user = ws_assist_rn_user($viewer);
    $got = pg_rec_new_form($user, (int) ($values['form'] ?? 0), pg_rec_new_io($user));

    if ($got['status'] !== 'ok') {
        return $fail((string) $got['message']);
    }

    $prepared = ws_assist_rn_prepare($got, (array) ($values['answers'] ?? array()));

    if (is_string($prepared)) {
        return $fail($prepared);
    }

    $made = pg_rec_new_write($user, $got['form'], $got['fields'], $prepared, false, 'workspace', ws_cp_new_files($got['fields'], $values['files'] ?? array()));

    return is_array($made) ? array('ok' => true, 'error' => '', 'id' => (int) $made['id']) : $fail(lang('The record could not be made. Please try again.'));
}

/**
 * Makes a new product as the product kind does, after the
 * checks of its proposal asked again for the person it is written for;
 * takes one back to the Recycle Bin as a deleted product goes.
 *
 * @param array      $viewer
 * @param string     $action create or delete
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_product_new($viewer, $action, $record, $values)
{
    $refusal = ($action === 'create') ? ws_assist_rn_check($viewer, 'product_new', $action, null, (array) $values) : '';

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => 0);
    }

    return ws_change_write_product($viewer, $action, $record, $values);
}

/**
 * The tools of new records: propose_record while the job may propose a
 * new record or a new product, mark_checks while it may propose anything
 * (it answers that there is no checklist when the instruction has none).
 *
 * @param array  $changes type => actions the job may propose
 * @param string $which   record or checks
 * @return array|null the tool, in the chat API's function format
 */
function ws_assist_rn_tool($changes, $which = 'record')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_everyday_words.php');
    // A job that only reads changes nothing a check could hold back.
    if (($which === 'checks') && empty($changes)) {
        return null;
    }

    if ($which === 'checks') {
        return array('type' => 'function', 'function' => array(
            'name'        => 'mark_checks',
            'description' => 'Only when the instruction has lines starting with "[ ]": those lines are its checks. For each record you change or make, mark every check, in order, as met or not; for one not met, say why. A record with a check not met is never changed at once: it waits for a person. Use id 0 for the new record you propose in this turn.',
            'parameters'  => array('type' => 'object', 'properties' => (object) array(
                'type'   => array('type' => 'string', 'description' => 'The record\'s type, as read; record_new or product_new for a new one.'),
                'id'     => array('type' => 'integer'),
                'checks' => array('type' => 'array', 'items' => array('type' => 'object', 'properties' => (object) array(
                    'met' => array('type' => 'boolean'),
                    'why' => array('type' => 'string', 'description' => 'Why it could not be met.'),
                ), 'required' => array('met'))),
            ), 'required' => array('type', 'id', 'checks')),
        ));
    }

    $kinds = array();

    foreach (array('record_new' => 'a record of a collection (a blog post, an event...)', 'product_new' => 'a product') as $type => $words) {
        if (in_array('create', (array) ($changes[$type] ?? array()), true)) {
            $kinds[$type] = $words;
        }
    }

    if (empty($kinds)) {
        return null;
    }

    return array('type' => 'function', 'function' => array(
        'name'        => 'propose_record',
        'description' => 'Propose one new ' . implode(' or ', $kinds) . '. A new record is saved for later; publishing it is a change of its own, and who publishes depends on the permission. A new product is not on sale; one that asks for enabled always waits for a person to approve it. A product\'s price, prices by market, stock tracking and back orders need the box\'s "Changes that cannot be undone". read_record of a collection gives its field names. After an error nothing of it is proposed: correct what the error names and call it again with every value. A record_new\'s cover may come after its text, so propose the text first: then call it with files alone. A picture that fails never holds the text back.',
        'parameters'  => array('type' => 'object', 'properties' => (object) array(
            'type'    => array('type' => 'string', 'enum' => array_keys($kinds)),
            'form'    => array('type' => 'integer', 'description' => 'For record_new: the collection\'s form page id.'),
            'answers' => array('type' => 'object', 'additionalProperties' => array('type' => 'string'), 'description' => 'For record_new: field name => answer. A field that points at another record takes its name or reference code; a choice of several, its options one a line.'),
            'another' => array('type' => 'boolean', 'description' => 'record_new: true for one more record beside the one proposed, which stays; false puts this one in its place.'),
            'files'   => array('type' => 'object', 'description' => 'For record_new: upload field name => the id of a file already on the site, not an address or a name, or a picture made in this job (m1) or a photo {source, id}.'),
            'fields'  => array('type' => 'object', 'additionalProperties' => array('type' => 'string'), 'description' => 'For product_new: field => value; name (its Product ID / SKU, a code) is required, product_name is its Product Name, which customers see; images is a JSON list of file names already on the site, the main picture first; zone_ids is a JSON list of shipping zone ids, every zone when left out; options is a JSON list of {"attribute_id": n, "option_id": n}, one per attribute, or a row for each option of an attribute a product can have several of; market_prices is a JSON object of market id: minor units; compare_at_price is the "was" price in minor units; address is the last part of the page address. enabled: true only when the instruction asks for the product on sale: such a proposal always waits for a person.'),
            'reason'  => array('type' => 'string', 'description' => ws_ai_reason_told()),
            'rule'    => array('type' => 'string', 'description' => 'Title of the memory entry whose rule this follows.'),
        ), 'required' => array('type')),
    ));
}

/**
 * The arguments of propose_record as propose_change calls of the kind, a
 * field each, in order; an error for the assistant when one is wrong or
 * would be left out. Pure.
 *
 * @param array $args type, form, answers, fields, reason, rule
 * @return array list of propose_change arguments, or error
 */
function ws_assist_rn_tool_args($args)
{
    $type = (string) ($args['type'] ?? '');
    $values = array();
    $takes = array('record_new' => array('form', 'answers', 'files', 'another'), 'product_new' => array('fields'));

    // A value given in a place the kind does not read.
    foreach (isset($takes[$type]) ? $args : array() as $key => $given) {
        if (!empty($given) && !in_array($key, array_merge(array('type', 'reason', 'rule'), $takes[$type]), true)) {
            return array('error' => $key . ': ' . $type . ' does not take it, so nothing was proposed. Give the values in ' . implode(' and ', $takes[$type]) . '.');
        }
    }

    if ($type === 'record_new') {
        if ((int) ($args['form'] ?? 0) <= 0) {
            return array('error' => 'form: give the collection\'s form page id.');
        }

        if (!is_array($args['answers'] ?? null) || empty($args['answers'])) {
            return array('error' => 'answers: give the new record\'s answers, field name => answer.');
        }

        $values = array('form' => (int) $args['form'], 'answers' => $args['answers']);

        if (!empty($args['files'])) {
            $values['files'] = $args['files'];
        }
    } elseif ($type === 'product_new') {
        // "product.name" is the name field, as propose_change reads it.
        foreach (is_array($args['fields'] ?? null) ? $args['fields'] : array() as $field => $value) {
            $field = strtolower(trim((string) $field));
            $values[(strpos($field, '.') !== false) ? substr($field, strrpos($field, '.') + 1) : $field] = $value;
        }

        if (trim((string) ($values['name'] ?? '')) === '') {
            return array('error' => 'fields: give the product its name (its code).');
        }

        $unsaid = ws_change_measures_unsaid(ws_change_types()['product_new'] ?? null, $values);

        if ($unsaid !== '') {
            return array('error' => 'fields: ' . $unsaid);
        }

        // Off sale is how a new product starts: only the other answer is a
        // field of it, which waits for a person (ws_assist_rn_on_sale()).
        if (array_key_exists('enabled', $values) && (ws_change_value(array('bool', 0, 'enabled', ''), $values['enabled']) === false)) {
            unset($values['enabled']);
        }

        // The name first, as the record is known by it.
        $values = array('name' => $values['name']) + $values;
    } else {
        return array('error' => 'type: record_new or product_new.');
    }

    $out = array();

    foreach ($values as $field => $value) {
        $out[] = array('type' => $type, 'action' => 'create', 'id' => 0, 'field' => (string) $field, 'value' => $value,
            'reason' => (string) ($args['reason'] ?? ''), 'rule' => empty($out) ? (string) ($args['rule'] ?? '') : '');
    }

    return $out;
}

/**
 * Why the fields of a new record or product cannot be proposed together, ''
 * when they can. They are laid over what the turn proposed of the kind
 * before, on a copy of the conversation, by propose_change's own runner, and
 * the whole is checked as the answer will be. propose_change alone keeps a
 * new record it finds wrong, as one whose fields are still to come; here
 * they have all been given.
 *
 * @param array $row   the request
 * @param array $state the conversation
 * @param array $calls ws_assist_rn_tool_args()
 * @param bool  $over  by reference, set when the limit of changes refused it
 * @return string
 */
function ws_assist_rn_refusal($row, $state, $calls, &$over = false)
{
    $key = $calls[0]['type'] . ':create:new';
    $out = array();
    unset($state['changes_over']);

    foreach ($calls as $call) {
        $out = ws_assist_picture_within((int) $row['assist_job_id'], function () use ($row, &$state, $call) {
            return ws_ai_propose_change($row, $state, $call);
        });

        if (!empty($out['error'])) {
            $over = $over || isset($state['changes_over']);

            return (string) $out['error'];
        }
    }

    $checked = ws_assist_changes_input(array(ws_ai_change_out($state['proposals']['changes'][$key])), $row);

    return $checked['ok'] ? '' : preg_replace('/^changes\[0\]: /', '', (string) $checked['error']);
}

/**
 * The first field of a new record or product the job's permission does not
 * reach (a price while "Changes that cannot be undone" is off), '' for none.
 *
 * @param array $job   ws_assist_jobs
 * @param array $calls ws_assist_rn_tool_args()
 * @return string
 */
function ws_assist_rn_outside_field($job, $calls)
{
    $may = function ($fields) use ($job, $calls) {
        return in_array(ws_assist_gate($job, $calls[0]['type'], 'create', 0, $fields), array('propose', 'apply'), true);
    };
    $fields = array_column($calls, 'field');

    if ($may($fields)) {
        return '';
    }

    foreach ($fields as $field) {
        if (!$may(array($field))) {
            return (string) $field;
        }
    }

    return '';
}

/**
 * Runs propose_record and mark_checks for a job (assist_jobs.php).
 * propose_record: a record's collection and answers checked against the
 * area's forms and the collection's fields, the whole of it against the
 * job's permission and the kind's checks, so that a refused one leaves
 * nothing half proposed, then each field proposed as
 * propose_change of the kind through the job's own runner, so the gate,
 * the limit and the log are the job's. mark_checks: the marks checked
 * against the instruction's checklist and logged for the record.
 *
 * @param array  $row   the request
 * @param array  $state the conversation, by reference
 * @param string $name  propose_record or mark_checks
 * @param array  $args
 * @return array what the assistant is told
 */
function ws_assist_rn_tool_run($row, &$state, $name, $args)
{
    $job = ws_assist_job((int) $row['assist_job_id']);

    if (!$job) {
        return array('error' => 'The job is no longer open.');
    }

    $config = ws_assist_job_settings($job);

    if ($name === 'mark_checks') {
        $marks = ws_assist_checks_marks($config['checks'], $args['checks'] ?? null);

        if (is_string($marks)) {
            return array('error' => $marks);
        }

        $type = ws_assist_item_type(strtolower(trim((string) ($args['type'] ?? ''))));
        $id = (int) ($args['id'] ?? 0);
        ws_assist_log((int) $job['id'], 'checks', array('record_type' => $type, 'record_id' => $id, 'request' => (int) $row['id']) + $marks, isset($state['item']) ? (int) $state['item'] : 0);

        return array('ok' => true, 'note' => ($marks['met'] < $marks['of']) ? 'Marked; a change to this record waits for a person.' : 'Marked.');
    }

    $new = ((string) ($args['type'] ?? '') === 'record_new');
    // A trial keeps its proposals in a list of its own (assist_trial.php).
    $begun = $new ? ((empty($job['trial']) ? ($state['proposals']['changes'] ?? array()) : ($state['trial_changes'] ?? array()))['record_new:create:new']['fields'] ?? null) : null;
    $args = $new ? ws_assist_rn_args_on((array) $args, $begun) : (array) $args;

    if (isset($args['error'])) {
        ws_assist_rn_refused_keep((int) $job['id'], 'record_new');

        return $args;
    }

    // What stood before comes back when this record cannot be proposed.
    $earlier = $state;
    // One more record beside the one before.
    $aside = $begun && !empty($args['another']);

    if ($aside && isset($state['proposals']['changes'])) {
        $state['proposals']['changes'] = ws_assist_rn_aside($state['proposals']['changes']);
    }

    if ($aside && isset($state['trial_changes'])) {
        $state['trial_changes'] = ws_assist_rn_aside($state['trial_changes']);
    }

    $ready = ws_assist_rn_ready($row, $state, $job, $config, $args);
    $out = isset($ready['error']) ? array('error' => $ready['error']) : null;

    // Without the line the run would end as one that had nothing to do.
    if (!empty($ready['over']) && empty($state['limit_logged'])) {
        $state['limit_logged'] = 1;
        ws_assist_log((int) $job['id'], 'stopped', array('why' => 'changes'));
    }

    // A turn of a list works on its record in hand; the new record is the
    // turn's own while it is proposed.
    $record = $state['record'] ?? null;

    foreach ($ready['calls'] ?? array() as $call) {
        if ($record !== null) {
            $state['record'] = $call['type'] . ':0';
        }

        $out = ws_assist_tool_run($row, $state, 'propose_change', $call);

        if ($record !== null) {
            $state['record'] = $record;
        }

        if (!empty($out['error'])) {
            // The first field stands for the kind: refused, nothing may be made.
            $out = (($ready['outside'] === '') || ($ready['outside'] === $ready['first'])) ? $out : array('error' => 'Outside the job\'s permission: ' . $ready['outside']
                . ' cannot be set in this job. Nothing of it was proposed: call propose_record again without ' . $ready['outside'] . ', and say so in the answer.');
            break;
        }
    }

    if (!empty($out['error'])) {
        ws_assist_proposed_back($state, $earlier);
        ws_assist_rn_refused_keep((int) $job['id'], (string) ($args['type'] ?? ''));

        return $out;
    }

    ws_assist_rn_refused_keep((int) $job['id'], '');

    if ($new) {
        ws_assist_rn_left_keep((int) $job['id'], ws_assist_rn_left_key($ready['calls'][1]['value'] ?? array()), array_keys($ready['left']), ws_assist_rn_left_why($ready['left']));
    }

    if (!empty($state['site_fields'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_article_fields.php');
        ws_keeper_article_left_log($job, $state['site_fields']);
        $out['note'] = trim('The site sets these itself, so your values were left out: ' . implode(', ', $state['site_fields']) . '. Do not say that you set them. ' . (string) ($out['note'] ?? ''));
        unset($state['site_fields']);
    }

    if ($ready['left']) {
        $out['note'] = trim('Proposed WITHOUT ' . implode('; ', array_map(function ($name, $why) {
            return '"' . $name . '": ' . $why;
        }, array_keys($ready['left']), $ready['left'])) . ' The text is kept whatever a picture says above. Give another picture with files alone, or say in the answer that it has none. ' . (string) ($out['note'] ?? ''));
    }

    return $out;
}

/**
 * Takes back what a refused call proposed: the changes stand as they did
 * before it, none where there was none. A tool that proposes a record in
 * several fields would leave the first of them behind, and the corrected
 * call would meet it as a record of its own. Pure.
 *
 * @param array $state   by reference, the conversation
 * @param array $earlier the conversation as the call began
 */
function ws_assist_proposed_back(&$state, $earlier)
{
    unset($state['proposals']['changes']);

    if (isset($earlier['proposals']['changes'])) {
        $state['proposals']['changes'] = $earlier['proposals']['changes'];
    }

    foreach (array('trial_changes', 'fields_refused') as $name) {
        unset($state[$name]);

        if (isset($earlier[$name])) {
            $state[$name] = $earlier[$name];
        }
    }
}

/**
 * The changes of a turn with its new record under a number of its own, so
 * that one more can be begun. Pure.
 *
 * @param array $list key => change
 * @return array
 */
function ws_assist_rn_aside($list)
{
    $moved = array();
    $number = 1;

    while (isset($list['record_new:create:' . $number])) {
        $number++;
    }

    foreach ((array) $list as $at => $change) {
        $moved[($at === 'record_new:create:new') ? 'record_new:create:' . $number : $at] = $change;
    }

    return $moved;
}

/**
 * The arguments of propose_record for a new record beside the one proposed
 * before in the turn: files alone take its form, its answers and its other
 * files. Answers that share none with it are of another record, so without
 * "another" they would lay that one over: an error. Pure.
 *
 * @param array      $args
 * @param array|null $begun the fields proposed before: form, answers, files
 * @return array the arguments, or error
 */
function ws_assist_rn_args_on($args, $begun)
{
    if (!$begun) {
        return $args;
    }

    $answers = is_array($args['answers'] ?? null) ? $args['answers'] : array();
    $had = array_map('strval', array_filter((array) ($begun['answers'] ?? array()), 'is_scalar'));

    if (!$answers) {
        if (!empty($args['files']) && empty($args['another'])) {
            $args['form'] = (int) ($begun['form'] ?? 0);
            $args['answers'] = $had;
            $args['files'] = ws_assist_rn_files_read($args['files']) + ws_assist_rn_files_read($begun['files'] ?? array());
        }

        return $args;
    }

    if (isset($args['another'])) {
        return $args;
    }

    foreach ($answers as $name => $answer) {
        if (is_scalar($answer) && (trim((string) $answer) !== '') && (trim(str_replace("\r\n", "\n", (string) $answer)) === ($had[(string) $name] ?? ''))) {
            return $args;
        }
    }

    return array('error' => 'A new record is proposed already: "' . mb_substr((string) (array_values(array_filter($had, 'strlen'))[0] ?? ''), 0, 80)
        . '". Call it again with another: true for one more record beside it, or another: false to put this one in its place. Nothing was changed.');
}

/**
 * The files of a new record as upload field => file; a value of another
 * shape stands under no name. Pure.
 *
 * @param mixed $files
 * @return array
 */
function ws_assist_rn_files_read($files)
{
    $read = is_string($files) ? json_decode($files, true) : $files;

    return is_array($read) ? $read : (empty($files) ? array() : array('' => $files));
}

/**
 * The files a new record can be proposed with: all of them, or those left
 * when each that cannot be given is taken out. Pure over $refusal.
 *
 * @param array    $files   upload field => file
 * @param callable $refusal files => why the record cannot be proposed with
 *                          them, '' when it can
 * @return array files, left (upload field => why), error (why it cannot be
 *               proposed without them either)
 */
function ws_assist_rn_files_kept($files, $refusal)
{
    $why = $refusal($files);

    if ($why === '') {
        return array('files' => $files, 'left' => array(), 'error' => '');
    }

    $kept = array();
    $left = array();

    foreach ($files as $name => $file) {
        $one = $refusal($kept + array($name => $file));

        if ($one === '') {
            $kept[$name] = $file;
        } else {
            $left[$name] = $one;
        }
    }

    // What the record itself is refused for is said, not the picture.
    return array('files' => $kept, 'left' => $left, 'error' => $kept ? '' : $refusal(array()));
}

/**
 * What a new record past the job's limit of changes is refused with: the
 * job's own words, as no other values would pass. Pure.
 *
 * @param array $state the conversation
 * @param array $list  its changes
 * @return array error, over
 */
function ws_assist_rn_over($state, $list)
{
    return array('error' => ws_assist_change_refusal($list, 'record_new:create:more', min(ws_ai_changes_count($list), (int) ($state['changes_max'] ?? WS_ASSIST_CHANGES_DEFAULT))), 'over' => true);
}

/**
 * The propose_change calls of a propose_record, checked as a whole before a
 * field is proposed (ws_assist_rn_tool_run()).
 *
 * @param array $row
 * @param array $state  by reference
 * @param array $job
 * @param array $config
 * @param array $args
 * @return array error (over with it when the limit of changes refused it), or calls, left (upload field => why it is left out),
 *               outside (the field the permission does not reach), first
 */
function ws_assist_rn_ready($row, &$state, $job, $config, $args)
{
    $calls = ws_assist_rn_tool_args($args);

    if (isset($calls['error'])) {
        return array('error' => $calls['error']);
    }

    if ($calls[0]['type'] === 'record_new') {
        $form = (int) $calls[0]['value'];

        if (!ws_assist_rn_inside($config, $form)) {
            return array('error' => 'Outside the job\'s permission: this collection is not one the job may change. Leave it and go on.');
        }

        $answers = function_exists('pg_rec_new_form_row') && pg_rec_new_form_row($form) ? ws_assist_rn_answers(ws_assist_rn_fields($form), $calls[1]['value']) : 'form: there is no collection with this id.';

        if (is_string($answers)) {
            return array('error' => $answers);
        }

        $calls[1]['value'] = $answers;
    }

    // A trial keeps its proposals in a list of its own (assist_trial.php).
    $list = empty($job['trial']) ? (array) ($state['proposals']['changes'] ?? array()) : (array) ($state['trial_changes'] ?? array());
    $outside = ws_assist_rn_outside_field($job, $calls);
    $first = (string) $calls[0]['field'];
    $left = array();
    $over = false;

    if ($outside !== '') {
        // Run alone, the field is refused and logged as any other.
        $calls = array_values(array_filter($calls, function ($call) use ($outside) {
            return $call['field'] === $outside;
        }));
    } else {
        $key = $calls[0]['type'] . ':create:new';

        // One begun with propose_change that could not be written as it is
        // makes room: laid over it, no corrected proposal would pass.
        if (isset($list[$key]) && !ws_assist_changes_input(array(ws_ai_change_out($list[$key])), $row)['ok']) {
            unset($list[$key], $state['proposals']['changes'][$key], $state['trial_changes'][$key]);
        }

        // Its pictures by the job's own ids (assist_picture.php).
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');

        $files = array_search('files', array_column($calls, 'field'), true);

        if ($calls[0]['type'] !== 'record_new') {
            $files = false;
        }

        // A new record's text does not wait for its pictures.
        if ($files !== false) {
            $sent = $calls[$files];
            unset($calls[$files], $list[$key]['fields']['files']);
            $kept = ws_assist_rn_files_kept(ws_assist_rn_files_read($sent['value']), function ($given) use ($row, &$state, $job, $list, $calls, $sent, &$over) {
                if ($given) {
                    $read = ws_assist_picture_args($row, $state, $job, array('value' => $given) + $sent);

                    if (isset($read['error'])) {
                        return (string) $read['error'];
                    }

                    $calls[] = $read;
                }

                $probe = $state;
                $probe['proposals']['changes'] = $list;

                return ws_assist_rn_refusal($row, $probe, $calls, $over);
            });

            if ($kept['error'] !== '') {
                if ($over) {
                    return ws_assist_rn_over($state, $list);
                }

                return array('error' => $kept['error'] . ' Nothing of it was proposed: correct this and call propose_record again with every value.');
            }

            $left = $kept['left'];
            // What was proposed before goes too, or it would stand for them.
            unset($state['proposals']['changes'][$key]['fields']['files'], $state['trial_changes'][$key]['fields']['files']);

            if ($kept['files']) {
                $calls[] = array('value' => $kept['files']) + $sent;
            }
        }

        foreach ($calls as $at => $call) {
            $calls[$at] = ws_assist_picture_args($row, $state, $job, $call);

            if (isset($calls[$at]['error'])) {
                return $calls[$at];
            }
        }

        $probe = $state;
        $probe['proposals']['changes'] = $list;
        $refusal = ws_assist_rn_refusal($row, $probe, $calls, $over);

        if ($refusal !== '') {
            if ($over) {
                return ws_assist_rn_over($state, $list);
            }

            return array('error' => $refusal . ' Nothing of it was proposed: correct this and call propose_record again with every value.');
        }
    }

    return array('calls' => array_values($calls), 'left' => $left, 'outside' => $outside, 'first' => $first);
}

/**
 * Which new record of a job its answers are of. Pure.
 *
 * @param mixed $answers
 * @return string
 */
function ws_assist_rn_left_key($answers)
{
    return substr(sha1((string) json_encode(array_map('strval', array_filter((array) $answers, 'is_scalar')))), 0, 16);
}

/**
 * Keeps in the job's config which pictures a new record goes without, for
 * the job's own sentence of itself (assist_words.php); none takes the note
 * away.
 *
 * @param int      $job_id
 * @param string   $key    ws_assist_rn_left_key()
 * @param string[] $names  the upload fields
 * @param string   $why    what a person is told, '' for the plain sentence
 */
function ws_assist_rn_left_keep($job_id, $key, $names, $why = '')
{
    $had = json_decode((string) db_value("SELECT config FROM ws_assist_jobs WHERE id = '" . (int) $job_id . "'"), true)['pictures_left'] ?? array();

    if (!$names && !isset($had[$key])) {
        return;
    }

    ws_assist_config_change((int) $job_id, function ($config) use ($key, $names, $why) {
        $left = (array) ($config['pictures_left'] ?? array());
        unset($left[$key]);

        if ($names) {
            $left[$key] = array('names' => array_map('strval', array_values($names)), 'why' => mb_substr((string) $why, 0, 255));
        }

        $config['pictures_left'] = $left;

        return $config;
    });
}

/**
 * What people read of the pictures a new record is proposed without: the
 * reasons written for the assistant are not theirs. Pure but for lang().
 *
 * @param string[] $left field => reason, ws_assist_rn_files_kept()
 * @return string '' for none
 */
function ws_assist_rn_left_why($left)
{
    if (!$left) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');

    return (strpos((string) reset($left), ws_assist_picture_missing()) !== false) ? lang('No picture the run named was there.') : lang('No picture the run named could be used there.');
}

/**
 * The line of a job whose new records were made without a picture they were
 * to have, '' for none. Pure but for lang().
 *
 * @param mixed $left ws_assist_rn_left_keep()
 * @return string
 */
function ws_assist_rn_left_said($left)
{
    $count = count((array) $left);

    if ($count === 0) {
        return '';
    }

    $said = ($count === 1) ? lang('A picture could not be added to the new record.') : lang(array('string' => 'A picture could not be added to {var:1} new records.', 'vars' => $count));
    $why = array_unique(array_filter(array_map('strval', array_column((array) $left, 'why')), 'strlen'));

    return trim($said . ' ' . implode(' ', $why));
}

/**
 * Keeps in the job's config that its last new record or product was refused,
 * for the job's own sentence of itself (assist_words.php); one that is
 * proposed takes the note away.
 *
 * @param int    $job_id
 * @param string $type   record_new, product_new, or '' for one proposed
 */
function ws_assist_rn_refused_keep($job_id, $type)
{
    $had = (string) (json_decode((string) db_value("SELECT config FROM ws_assist_jobs WHERE id = '" . (int) $job_id . "'"), true)['record_refused'] ?? '');

    if ($had === (string) $type) {
        return;
    }

    ws_assist_config_change((int) $job_id, function ($config) use ($type) {
        unset($config['record_refused']);

        return (($type !== '') ? array('record_refused' => (string) $type) : array()) + $config;
    });
}

/**
 * The line of a job whose last new record or product was refused and never
 * proposed again, '' for none. Where one of the same kind stands beside it
 * the refusal is of that proposal alone, whether it was for one more record
 * or for the same one again. Pure but for lang().
 *
 * @param mixed $type ws_assist_rn_refused_keep()
 * @param bool  $made ws_assist_rn_made()
 * @return string
 */
function ws_assist_rn_refused_said($type, $made = false)
{
    if (!is_string($type) || ($type === '')) {
        return '';
    }

    if ($made) {
        return ($type === 'product_new') ? lang('One more proposal for a new product was not accepted.') : lang('One more proposal for a new record was not accepted.');
    }

    return ($type === 'product_new') ? lang('A new product could not be made.') : lang('A new record could not be made.');
}

/**
 * Whether a job has a new record or product that waits, was made or was
 * taken back since; no query where none was refused. A trial keeps its
 * proposals as "stale" (ws_assist_trial_keep()).
 *
 * @param array $job  ws_assist_jobs
 * @param mixed $type ws_assist_rn_refused_keep()
 * @return bool
 */
function ws_assist_rn_made($job, $type)
{
    if (!in_array($type, array('record_new', 'product_new'), true)) {
        return false;
    }

    return (bool) db_items("SELECT id FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' AND record_type = '" . $type . "'
        AND status IN ('pending', 'applying', 'applied', 'undone'" . (empty($job['trial']) ? '' : ", 'stale'") . ") LIMIT 1");
}

/**
 * The drawer of a new record or product, as a new form's is drawn
 * (assist_form_new.php): the title, "New record · <collection> · not made
 * yet" (a product: "New product · not on sale · ..." or "on sale"), the pill "New"; the
 * values to make, a row each; "Why:", the notes, where it looked and the
 * rule; the foot "Approve and make", "Dismiss" and, while made, its "Open"
 * link. Pure but for the words.
 *
 * @param array  $data   ws_assist_diff_data()
 * @param array  $change ws_ai_changes (record_type, record_id, status, fields)
 * @param array  $labels field name => label
 * @param string $where  the collection's name, '' for a product
 * @return array head, body, foot (markup)
 */
function ws_assist_rn_diff_html($data, $change, $labels, $where)
{
    $values = ws_assist_rn_change_values($change);
    $product = ((string) $change['record_type'] === 'product_new');
    $rows = $product ? $values : (array) ($values['answers'] ?? array());
    $title = '';

    $product_kind = $product ? (ws_change_types()['product_new'] ?? array()) : array();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_plain_fields.php');

    // A product's name is plain text, whole ("Size <M>"); an answer may be
    // formatted.
    foreach ($rows as $name => $value) {
        if (($title === '') && is_scalar($value)) {
            $title = ($product ? ws_change_name_value($product_kind, ws_change_field($product_kind, (string) $name), $value) : null)
                ?? ws_plain_field_words($value);
        }
    }

    // Undone, the record is deleted: nothing to open.
    $made = ((int) $change['record_id'] > 0) && ((string) $change['status'] === 'applied');
    $state = $made ? lang('made, not published') : (((string) $change['status'] === 'pending') ? lang('not made yet') : ws_assist_diff_status_text((string) $change['status']));
    $kind = $product ? lang('New product') : lang('New record');
    $on_sale = $product && ws_pr_goes_on_sale('product_new', 'create', $values);
    $meta = array($kind, $product ? ($on_sale ? lang('on sale') : lang('not on sale')) : $where, $state);

    $head = '<div class="ws-diff-head">'
        . '<span class="pg-icon-tile pg-tone-violet" aria-hidden="true"><i class="bi ' . ($product ? 'bi-box-seam' : 'bi-journal-plus') . '"></i></span>'
        . '<div class="ws-diff-head-text"><h5 class="drawer-title ws-diff-title" title="' . h($title) . '">' . h(($title !== '') ? mb_substr($title, 0, 120) : $kind) . '</h5>'
        . '<p class="pg-text-meta ws-diff-meta">' . h(implode(' · ', array_filter($meta, 'strlen'))) . '</p></div>'
        . '<div class="ws-diff-head-side"><span class="pg-pill pg-tone-violet">' . h(lang('New')) . '</span></div></div>';

    if (!empty($data['hidden'])) {
        $body = '<p class="pg-text-2 ws-diff-empty">' . h(lang('You may not read this record, so the values are not shown.')) . '</p>';
    } else {
        $list = '';

        foreach ($rows as $name => $value) {
            // Its pictures stand as pictures under the values.
            if (isset($data['pictures'][$name])) {
                continue;
            }

            // A product's value as the card prints it: a price is kept in
            // minor units and a switch as true or false.
            // It comes as plain text: a "<" in it is part of the value.
            $text = $product
                ? ws_change_show('product_new', (string) $name, $value)
                : ws_plain_field_words($value);

            if ($text !== '') {
                $list .= '<tr class="ws-fn-row"><td>' . h((string) ($labels[$name] ?? $name)) . '</td><td>' . h((mb_strlen($text) > 300) ? rtrim(mb_substr($text, 0, 299)) . '…' : $text) . '</td></tr>';
            }
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture_card.php');

        // A record's files stand under their fields' labels, with their
        // pictures where the reader's right on each was asked.
        $pictures = (array) ($data['pictures'] ?? array());
        $files = $product ? array() : (array) ($pictures['files']['to'] ?? array());

        foreach ($files as $one) {
            $list .= '<tr class="ws-fn-row"><td>' . h((string) ($labels[$one['field']] ?? $one['field'])) . '</td><td>' . ws_assist_picture_list_html(array(array('label' => '') + $one)) . '</td></tr>';
        }

        foreach (($product || $files) ? array() : (array) ($values['files'] ?? array()) as $name => $file) {
            $text = !empty($file['canvas']) ? lang('A canvas') : (string) ($file['name'] ?? '');

            if ($text !== '') {
                $list .= '<tr class="ws-fn-row"><td>' . h((string) ($labels[$name] ?? $name)) . '</td><td>' . h($text) . '</td></tr>';
            }
        }

        $body = '<div class="ws-fn-fields"><h6 class="pg-field-label">' . h($product ? lang('The product to make') : lang('The record to make')) . '</h6>'
            . '<table class="ws-fn-table"><thead><tr><th scope="col">' . h(lang('Field')) . '</th><th scope="col">' . h(lang('Value')) . '</th></tr></thead>'
            . '<tbody>' . $list . '</tbody></table></div>';

        foreach ($product ? $pictures : array_diff_key($pictures, array('files' => 0)) as $sides) {
            $body .= '<div class="ws-fn-fields"><h6 class="pg-field-label">' . h(lang('Pictures')) . '</h6>' . ws_assist_picture_list_html($sides['to']) . '</div>';
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_publish.php');
        $notes = '';
        $lines = array_merge(array(array(lang('Why:'), (string) $data['reason'])), (array) ($data['notes'] ?? array()), array(
            array(lang('Publishing:'), $on_sale ? lang('goes on sale in the shop as soon as it is applied.')
                : ($product ? lang('made not on sale; a person puts it on sale.') : (ws_keeper_change_publishes($change) ? lang('goes on the site as soon as it is applied.') : lang('saved for later; publishing it is a change of its own.')))),
            array(lang('Where it looked:'), implode(' · ', (array) $data['looked'])),
            array(lang('Rule followed:'), ((string) $data['rule'] !== '') ? '"' . $data['rule'] . '"' : ''),
        ));

        foreach ($lines as $line) {
            if (trim((string) ($line[1] ?? '')) !== '') {
                $notes .= '<p class="ws-diff-note"><strong>' . h((string) $line[0]) . '</strong> ' . h((string) $line[1]) . '</p>';
            }
        }

        foreach (array('warning', 'approvals') as $key) {
            $notes .= ((string) $data[$key] !== '') ? '<p class="pg-text-meta ws-diff-note">' . h($data[$key]) . '</p>' : '';
        }

        $body .= '<div class="ws-diff-notes">' . $notes . '</div>';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');
    $foot = !empty($data['may_apply']) ? '<button type="button" class="pg-button pg-button-fill" data-ws-diff="apply"' . ws_change_asks_attribute($data['asks'] ?? '') . '><i class="bi bi-check2" aria-hidden="true"></i>' . h((string) ($data['words']['apply'] ?? lang('Approve and make'))) . '</button>' : '';
    $foot .= ws_assist_diff_correct_html($data);

    if (empty($data['may_apply']) && ((string) $change['status'] !== 'pending') && !$made) {
        $foot .= '<span class="pg-text-meta">' . h(ws_assist_diff_status_text((string) $change['status'])) . '</span>';
    }

    $foot .= '<span class="flex-grow-1"></span>';

    if (!empty($data['may_dismiss'])) {
        $foot .= '<button type="button" class="pg-button pg-button-ghost" data-ws-diff="dismiss">' . h((string) ($data['words']['dismiss'] ?? lang('Dismiss'))) . '</button>';
    }

    if ($made && ((string) $data['url'] !== '')) {
        $foot .= '<a class="pg-button pg-button-ghost" href="' . h((string) $data['url']) . '" target="_blank" rel="noopener" data-ws-diff="open">' . h((string) $data['open']) . '</a>';
    }

    return array('head' => $head, 'body' => $body, 'foot' => $foot);
}

/**
 * The drawer of a proposal when it is a new record or product
 * (ws_assist_diff()), null for any other.
 *
 * @param array $data ws_assist_diff_data()
 * @return array|null head, body, foot
 */
function ws_assist_rn_diff($data)
{
    $change = db_item("SELECT record_type, action, record_id, status, fields FROM ws_ai_changes WHERE id = '" . (int) $data['change_id'] . "' LIMIT 1");

    if (!is_array($change) || !in_array((string) $change['record_type'], array('record_new', 'product_new'), true)) {
        return null;
    }

    // Its pictures in words, as this reader sees them.
    $change['fields'] = $data['fields'] ?? $change['fields'];

    $labels = array();
    $where = '';

    if ((string) $change['record_type'] === 'record_new') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');
        $form = (int) (ws_assist_rn_change_values($change)['form'] ?? 0);
        $where = (string) db_value("SELECT form_name FROM custom_form_pages WHERE page_id = '" . $form . "' LIMIT 1");

        foreach ((array) db_items("SELECT name, label FROM form_fields WHERE page_id = '" . $form . "'") as $field) {
            $labels[(string) $field['name']] = ws_change_answer_label($field['label'], $field['name']);
        }
    } else {
        foreach ((array) (ws_change_types()['product_new']['fields'] ?? array()) as $name => $field) {
            $labels[$name] = (string) $field[2];
        }
    }

    return ws_assist_rn_diff_html($data, $change, $labels, $where);
}
