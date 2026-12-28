<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the words a proposed change's card uses for what it is about,
 * as the record's own screen does: a submission by its title and its form,
 * its answers by their labels, an attribute by its title, a stored word by
 * the string of its screen. For readers who may open the record: a decision,
 * which a whole channel reads, keeps ws_change_record_name().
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
 * Whether a kind of change is about a submitted form: its answers belong to a
 * form, whose words the card uses. Pure.
 *
 * @param string $type
 * @return bool
 */
function ws_change_is_submission($type)
{
    return in_array((string) $type, array('form', 'record_new'), true);
}

/**
 * What a record is called where its reader may open it: a submission by its
 * title, or its form and code; every other kind by ws_change_record_name().
 *
 * @param string $type
 * @param array  $row column => value; a submission that is not made yet: its
 *                    form (form_id, form) and answers
 * @return string
 */
function ws_change_card_name($type, $row)
{
    $name = ws_change_record_name($type, $row);

    if (!ws_change_is_submission($type)) {
        return $name;
    }

    $form_id = (int) ($row['page_id'] ?? ($row['form_id'] ?? ($row['form'] ?? 0)));
    $title = ws_change_form_title($form_id, $row['__answers'] ?? ($row['__rn_answers'] ?? ($row['answers'] ?? array())));

    return ($title !== '') ? $title : trim(ws_change_form_known($form_id)['name'] . ' ' . $name);
}

/**
 * The form a proposed change's submission is of: the one a new submission
 * names, the one a deleted one was of, else that of the record. 0 when it is
 * not known.
 *
 * @param array $row    ws_ai_changes
 * @param array $values field => new value
 * @return int the form's page
 */
function ws_change_form_id_of($row, $values)
{
    $kept = is_string($row['snapshot'] ?? null) ? json_decode($row['snapshot'], true) : null;
    $id = (int) ($values['form_id'] ?? ($values['form'] ?? ($kept['page_id'] ?? 0)));

    if (($id < 1) && ((int) ($row['record_id'] ?? 0) > 0)) {
        $id = (int) db_value("SELECT page_id FROM forms WHERE id = '" . (int) $row['record_id'] . "'");
    } elseif ($id < 1) {
        $made = ws_change_step_makes($row);
        $id = (int) ($made['form_id'] ?? ($made['form'] ?? 0));
    }

    return $id;
}

/**
 * What the earlier step of a chain writes that makes the record this step is
 * made on.
 *
 * @param array $row ws_ai_changes
 * @return array field => new value; empty for a change that is no such step,
 *               and once its record is there
 */
function ws_change_step_makes($row)
{
    if (((int) ($row['chain_id'] ?? 0) < 1) || ((int) $row['record_id'] > 0)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_steps.php');
    $on = (int) (ws_change_chain_meta($row)['on'] ?? 0);
    $fields = ($on > 0) ? db_value("SELECT fields FROM ws_ai_changes WHERE chain_id = '" . (int) $row['chain_id'] . "' AND chain_position = '" . $on . "'") : '';

    return array_column((array) json_decode((string) $fields, true), 'to', 'name');
}

/**
 * The name of a record an earlier step of the chain makes, for a card of a
 * reader who may open it: the one that step's own card has.
 *
 * @param array $row  ws_ai_changes
 * @param array $kind its kind (ws_change_types())
 * @param int   $form_id a submission's form, else 0
 * @return string '' when there is none
 */
function ws_change_step_name($row, $kind, $form_id)
{
    $made = ws_change_step_makes($row);
    $names = array();

    foreach ($made as $name => $value) {
        $field = ws_change_field($kind, (string) $name);

        if ($field && in_array($field[3], $kind['names'] ?? array(), true)) {
            $names[$field[3]] = $value;
        }
    }

    $title = ($form_id > 0) ? ws_change_form_title($form_id, $made['answers'] ?? array()) : '';

    return ($title !== '') ? $title : ($names ? ws_change_record_name((string) $row['record_type'], $names) : '');
}

/**
 * A form as its cards need it: what it goes by, and its fields in form
 * order. Kept for the request.
 *
 * @param int $form_id the form's page
 * @return array name ('' when the form is gone), fields: name => label, title,
 *               contact (its answer is a contact value, contact_values.php)
 */
function ws_change_form_known($form_id)
{
    static $known = array();
    $form_id = (int) $form_id;

    if (isset($known[$form_id])) {
        return $known[$form_id];
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_plain_fields.php');
    $out = array('name' => '', 'fields' => array());

    if (($form_id > 0) && (ws_ai_agenda_form_page($form_id) !== null)) {
        $out['name'] = ws_change_name_text(ws_ai_agenda_form_name($form_id));

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');

        foreach (ws_answer_fields_optioned((array) db_items("SELECT id, name, label, type, multiple, wysiwyg, contact_field, rss_field, office_use_only FROM form_fields
            WHERE page_id = '" . $form_id . "' AND name <> '' ORDER BY sort_order, id"), $form_id) as $field) {
            $out['fields'] += array((string) $field['name'] => array(
                'label' => (string) $field['label'],
                'rich'  => ws_plain_field_answer_rich($field),
                'several' => ws_answer_is_several($field),
                'title' => ((string) $field['rss_field'] === 'title') && ((int) $field['office_use_only'] === 0),
                'contact' => ((string) ($field['type'] ?? '') === 'email address') || ws_contact_value_called($field['contact_field'] ?? '') || ws_contact_value_called($field['label']) || ws_contact_value_called($field['name']),
            ));
        }
    }

    return $known[$form_id] = $out;
}

/**
 * The title of a submission: its answer to the form's Title field, '' when
 * it has none.
 *
 * @param int   $form_id
 * @param mixed $answers field name => answer
 * @return string
 */
function ws_change_form_title($form_id, $answers)
{
    foreach (is_array($answers) ? ws_change_form_known($form_id)['fields'] : array() as $name => $field) {
        if ($field['title'] && is_scalar($answers[$name] ?? null) && (trim((string) $answers[$name]) !== '')) {
            return ws_form_ref_name('', '', ws_change_name_text($answers[$name]))[0];
        }
    }

    return '';
}

/**
 * A form field's label as plain text on one line, without its closing colon;
 * the field's name when it has none. Pure.
 *
 * @param string $label form_fields.label, which may hold markup
 * @param string $name
 * @return string
 */
function ws_change_answer_label($label, $name)
{
    $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $label), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    $text = rtrim(($text !== '') ? $text : (string) $name, ': ');

    return (mb_strlen($text) > 60) ? rtrim(mb_substr($text, 0, 59)) . '…' : $text;
}

/**
 * Answers under the labels of their fields; one without a field, or with the
 * label of another, stays under its name. Pure.
 *
 * @param mixed $answers field name => answer
 * @param array $fields  field name => label
 * @return array label => answer
 */
function ws_change_answers_by_label($answers, $fields)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');
    $out = array();

    foreach (is_array($answers) ? $answers : array() as $name => $answer) {
        $label = isset($fields[$name]) ? ws_change_answer_label($fields[$name]['label'] ?? '', $name) : (string) $name;
        // Several answers of one field, in one line.
        $answer = (!empty($fields[$name]['several']) && is_string($answer)) ? implode(', ', ws_answer_lines($answer)) : $answer;
        $out[isset($out[$label]) ? (string) $name : $label] = $answer;
    }

    return $out;
}

/**
 * The answers of a proposed submission as rows of its card, one a field: of
 * a change the ones it changes, of a new or a deleted one those that hold
 * something.
 *
 * @param string $action
 * @param array  $item    from, to: field name => answer
 * @param int    $form_id
 * @param int    $limit   characters of each side, 0: whole
 * @return array[] name, label, from, to, html, cut (ws_change_pair_show())
 */
function ws_change_answer_rows($action, $item, $form_id, $limit = 300)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_difference.php');

    $from = (array) ($item['from'] ?? array());
    $to = ($action === 'delete') ? array() : (array) ($item['to'] ?? array());
    $fields = ws_change_form_known($form_id)['fields'];
    $rows = array();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');
    $pointed = ws_answers_pointed_names(array_merge(array_values($from), array_values($to)));

    // In the form's order, what the form does not know last.
    foreach (array_keys(array_intersect_key($fields, $from + $to) + $from + $to) as $name) {
        $old = trim((string) ($from[$name] ?? ''));
        $new = trim((string) ($to[$name] ?? ''));

        if ($old === $new) {
            continue;
        }

        // Several answers of one field, in one line.
        if (!empty($fields[$name]['several'])) {
            $old = implode(', ', ws_answer_lines($old));
            $new = implode(', ', ws_answer_lines($new));
        }

        // The record an answer points at, by its name.
        $old = $pointed[$old] ?? $old;
        $new = $pointed[$new] ?? $new;

        $row = array('name' => 'answers', 'label' => ws_change_answer_label($fields[$name]['label'] ?? '', $name), 'html' => '')
            // A plain answer as it is stored; one stored as HTML, or that
            // the form does not know, by its words.
            + ws_change_text_show((($fields[$name]['rich'] ?? null) === false) ? ws_change_text_stored($old, $new) : ws_change_text_pair($old, $new), $limit);
        $row[($action === 'create') ? 'from' : 'to'] = in_array($action, array('create', 'delete'), true) ? '' : $row['to'];
        $rows[] = $row;
    }

    return $rows;
}

/**
 * The title of an attribute a variant set names by its number or its name
 * (pg_product_attribute_title()); a new attribute by the name it is given.
 *
 * @param array $axis attribute_id, attribute
 * @return string
 */
function ws_change_attribute_title($axis)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attributes.php');
    $id = (int) ($axis['attribute_id'] ?? 0);
    $name = trim((string) ($axis['attribute'] ?? ''));
    $row = ((($id > 0) || ($name !== '')) && pg_schema_has('product_attributes'))
        ? db_item("SELECT name, label FROM product_attributes WHERE " . (($id > 0) ? "id = '" . $id . "'" : "name = '" . e($name) . "' ORDER BY id LIMIT 1"))
        : null;
    $title = is_array($row) ? rtrim(pg_product_attribute_title($row['label'], $row['name']), ': ') : $name;

    return ($title !== '') ? $title : '#' . $id;
}

/**
 * The words the screens show for the values some kinds keep as they are
 * stored: a payment period, a carrier's service, a short link's destination,
 * a contact group's subscription type, a subscription's move, a commission's status, the site's date
 * and time format.
 *
 * @param string $type
 * @return string[] stored => shown
 */
function ws_change_stored_words($type)
{
    switch ((string) $type) {
        case 'product':
        case 'product_new':
            return array_flip(array_filter(get_payment_period_options(), 'strlen'));

        case 'shipping_method':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_methods.php');
            $services = pg_shipping_method_services();

            return array_combine($services, array_map('get_shipping_service_name', $services));

        case 'short_link':
            return array('page' => lang('Page'), 'product_group' => lang('Product Group'), 'product' => lang('Product'), 'url' => lang('URL'), 'file' => lang('File'));

        case 'subscription':
            return ws_subscription_moves();

        case 'erp_make':
            return array('done' => lang('Done'), 'cancelled' => lang('Undone'), 'weight' => lang('Weight'), 'quantity' => lang('Quantity'));

        case 'commission':
            return array('pending' => lang('Pending'), 'payable' => lang('Payable'), 'ineligible' => lang('Ineligible'), 'paid' => lang('Paid'));

        case 'setting':
            return array(
                'month_day'         => lang('month') . '/' . lang('day') . '/' . lang('year'),
                'day_month'         => lang('day') . '/' . lang('month') . '/' . lang('year'),
                'twelve_hours'      => lang('hour') . ':' . lang('minute') . ' am/pm (11:30 pm)',
                'twenty_four_hours' => lang('hour') . ':' . lang('minute') . ' (23:30)',
            );

        case 'contact_group':
            return array('open' => lang('Open'), 'closed' => lang('Closed'));
    }

    return array();
}
