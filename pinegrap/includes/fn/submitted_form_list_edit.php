<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The submitted forms list's quick edit (view_submitted_forms.php): the
 * values the submitted form screen (edit_submitted_form.php) changes for
 * the record itself, the status and the form editor, are fields, checked
 * and written as that screen does. The field values differ per custom form
 * and stay on the screen. The list's bulk actions "Form Editor" and "Status"
 * make the same change on every selected record.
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

require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/bulk_result.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_finish.php');

/**
 * The quick edit fields: the status (the screen's Convert Complete and
 * Convert Incomplete buttons) and the form editor's username (empty for
 * none, at most 100 characters as on the screen). Pure but for lang().
 *
 * @return array field => definition
 */
function pg_submitted_form_quick_edit_columns()
{
    return array(
        'status' => array('type' => 'select', 'label' => lang('Status'), 'options' => array(
            '1' => lang('Complete'),
            '0' => lang('Incomplete'),
        )),
        'form_editor' => array('type' => 'text', 'label' => lang('Form Editor'), 'max' => 100),
    );
}

/**
 * The value a form's field opens with: the stored one. Pure.
 *
 * @param string $field a pg_submitted_form_quick_edit_columns() field
 * @param array  $record a record of the list's read
 * @return string
 */
function pg_submitted_form_quick_value($field, array $record)
{
    if ($field === 'status') {
        return !empty($record['complete']) ? '1' : '0';
    }

    if ($field === 'form_editor') {
        return (string) ($record['form_editor_username'] ?? '');
    }

    return '';
}

/**
 * Whether a value posted for a field differs from the stored one. A form
 * editor is a username, matched whatever its case (the screen's lookup
 * finds 'Ed' for 'ed'), so the same user typed in another case is no
 * change and writes no revision. Pure.
 *
 * @param string $field  a pg_submitted_form_quick_edit_columns() field
 * @param array  $record a record of the list's read
 * @param string $value  the posted value
 * @return bool
 */
function pg_submitted_form_quick_changed($field, array $record, $value)
{
    $stored = pg_submitted_form_quick_value($field, $record);

    if ($field === 'form_editor') {
        return mb_strtolower($stored, 'UTF-8') !== mb_strtolower((string) $value, 'UTF-8');
    }

    return $stored !== (string) $value;
}

/**
 * A list row with the quick edit attributes on its field cells. Pure.
 *
 * @param array $row        pg_submitted_form_list_row()
 * @param array $record     the record it was drawn from
 * @param array $quick_edit field => definition, empty for none
 * @return array the row
 */
function pg_submitted_form_quick_cells(array $row, array $record, array $quick_edit)
{
    foreach (array_keys($quick_edit) as $field) {
        if (isset($row['cells'][$field])) {
            $row['cells'][$field]['attributes'] = pg_list_edit_cell_attributes($quick_edit, $field, $row['id'], pg_submitted_form_quick_value($field, $record))
                + (array) ($row['cells'][$field]['attributes'] ?? array());
        }
    }

    return $row;
}

/**
 * Why a form cannot be completed: the first required field without a
 * stored value (a file for an upload field), as the screen's Complete
 * button checks; '' when every one is filled. Pure but for lang().
 *
 * @param array $fields form_fields rows (id, name, label, type, required)
 * @param array $stored form_field_id => stored value (file id for an upload)
 * @param array $hidden pg_submitted_form_rule_hidden(): not asked, so not missing
 * @return string the message, '' when nothing is missing
 */
function pg_submitted_form_quick_missing(array $fields, array $stored, array $hidden = array())
{
    foreach ($fields as $field) {
        if (empty($field['required']) || isset($hidden[(string) $field['id']]) || (($field['type'] ?? '') === 'information')) {
            continue;
        }

        $value = $stored[(string) $field['id']] ?? '';

        if (trim((string) $value) !== '' && !((($field['type'] ?? '') === 'file upload') && ((int) $value <= 0))) {
            continue;
        }

        // Named as the screen names it: its label, else its field name.
        $caption = pg_submitted_form_field_caption($field);

        return ($caption !== '')
            ? lang(array('string' => '{var:1} is required.', 'vars' => $caption))
            : lang('A required field is empty.');
    }

    return '';
}

/**
 * The stored values of a form's fields, for pg_submitted_form_quick_missing():
 * the first value of a multi-value field, the file id for an upload whose
 * file is still in Files (the screen's Complete reads the file the same
 * way, so an upload whose file was deleted is missing).
 *
 * @param int $form_id
 * @param int $page_id the custom form
 * @return array array('fields' => form_fields rows, 'stored' => id => value)
 */
function pg_submitted_form_quick_stored_fields($form_id, $page_id)
{
    $fields = (array) db_items(
        "SELECT id, name, label, type, required
         FROM form_fields
         WHERE (page_id = '" . (int) $page_id . "') AND (type != 'information')
         ORDER BY sort_order");

    $stored = array();
    $result = db_q(
        "SELECT form_data.form_field_id, form_data.data, files.id AS file_id
         FROM form_data
         LEFT JOIN files ON form_data.file_id = files.id
         WHERE form_data.form_id = ?",
        array((string) (int) $form_id));

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $key = (string) $row['form_field_id'];
        $value = ((int) $row['file_id'] > 0) ? (string) (int) $row['file_id'] : trim((string) $row['data']);

        if (trim((string) ($stored[$key] ?? '')) === '') {
            $stored[$key] = $value;
        }
    }

    return array('fields' => $fields, 'stored' => $stored);
}

/**
 * What a record just completed sends, as the submitted form screen's
 * Complete button does: the custom form's e-mails and auto campaigns (for a
 * form with save for later) and its entry in the form's open application
 * programme.
 *
 * @param int $page_id    the custom form
 * @param int $form_id    forms.id
 * @param int $contact_id forms.contact_id
 * @param array|null $finish pg_form_finish(), null when it was not the sender
 *                           who finished it, or not for the first time
 */
function pg_submitted_form_completed_actions($page_id, $form_id, $contact_id, $finish = null)
{
    $finish = ($finish !== null) ? $finish : pg_form_finish_staff_fee($page_id, $form_id, $contact_id);
    $contact_id = ($finish !== null) ? $finish['contact_id'] : $contact_id;
    $address_held = ($finish !== null) && ($finish['outcome'] !== '');

    // Announced as a sent form is (custom_form.php), for the forms whose
    // e-mails a completed record sends: a flow or webhook waiting for the
    // form hears of a draft once it is finished.
    $sent = ($finish !== null) ? pg_form_finish_send($page_id, $form_id, $finish) : pg_send_custom_form_notifications($page_id, $form_id, $contact_id, true);

    if ($sent) {
        pg_announce('form.submitted', array(
            'id'             => (int) $form_id,
            'form_id'        => (int) $page_id,
            'form_name'      => (string) db_value("SELECT form_name FROM custom_form_pages WHERE page_id = '" . (int) $page_id . "'"),
            'reference_code' => (string) db_value("SELECT reference_code FROM forms WHERE id = '" . (int) $form_id . "'"),
            'contact_id'     => ((int) $contact_id > 0) ? (int) $contact_id : null,
            'source'         => 'draft',
            'address_held'   => (bool) $address_held), array('listeners' => !$address_held));
    }

    pg_application_entry_record($page_id, $form_id);
}

/**
 * Why a record cannot be completed yet: the first required field that is
 * empty, those the form's rules hide left out.
 *
 * @param int   $id
 * @param int   $page_id the form's page
 * @param array $given   field id => the value being saved, over the stored one
 * @param array $left    field id => anything: fields not asked for here
 *                       (pg_submitted_form_statements())
 * @return string '' when every required field is filled
 */
function pg_submitted_form_complete_missing($id, $page_id, array $given = array(), array $left = array())
{
    $data = pg_submitted_form_quick_stored_fields($id, $page_id);

    return pg_submitted_form_quick_missing($data['fields'], $given + $data['stored'], pg_submitted_form_rule_hidden($page_id, $id, $given) + $left);
}

/**
 * The statements a person makes on a form about themselves ("I wrote this
 * article myself"): a required check box with a single option. An assistant
 * never ticks one and is not asked for it when it completes a record; every
 * other door asks for it.
 *
 * @param array $fields  form_fields rows (id, name, label, type, required)
 * @param array $options field id => how many options it has
 * @return array field id => how the field is called. Pure.
 */
function pg_submitted_form_statements_of(array $fields, array $options)
{
    $out = array();

    foreach ($fields as $field) {
        if (!empty($field['required']) && (($field['type'] ?? '') === 'check box') && ((int) ($options[(int) $field['id']] ?? 0) === 1)) {
            $out[(string) $field['id']] = pg_submitted_form_field_caption($field);
        }
    }

    return $out;
}

/**
 * pg_submitted_form_statements_of() a form.
 *
 * @param int $page_id the custom form
 * @return array field id => how the field is called
 */
function pg_submitted_form_statements($page_id)
{
    $options = array();

    foreach ((array) db_items("SELECT form_field_id, COUNT(*) AS options FROM form_field_options WHERE page_id = '" . (int) $page_id . "' GROUP BY form_field_id") as $row) {
        $options[(int) $row['form_field_id']] = (int) $row['options'];
    }

    return pg_submitted_form_statements_of((array) db_items("SELECT id, name, label, type, required FROM form_fields
        WHERE page_id = '" . (int) $page_id . "' AND type = 'check box' AND required = '1' ORDER BY sort_order, id"), $options);
}

/**
 * A flow's graph as one form sees it: null when it starts on another form's
 * submission, else the graph with the form taken off its start, so that
 * pg_event_flow_box_sure() does not count the form as a filter. Pure.
 *
 * @param array|null $graph   a flow's published graph
 * @param int        $page_id the custom form
 * @return array|null
 */
function pg_submitted_form_flow_graph($graph, $page_id)
{
    foreach ((array) ($graph['nodes'] ?? array()) as $index => $node) {
        if (((string) ($node['kind'] ?? '') !== 'event') || ((string) ($node['config']['event'] ?? '') !== 'form.submitted')) {
            continue;
        }

        if (!in_array((int) ($node['config']['page_id'] ?? 0), array(0, (int) $page_id), true)) {
            return null;
        }

        $graph['nodes'][$index]['config']['page_id'] = 0;
    }

    return $graph;
}

/**
 * Whether a live flow on an event mails the event's person
 * (pg_event_flow_mails()).
 *
 * @param string   $event
 * @param callable $of a flow's graph => the graph to ask, null to leave it out
 * @return string 'sure' at every run, 'maybe' when it may, '' for no flow
 */
function pg_submitted_form_event_flow_mails($event, $of)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');

    if (!pg_event_flow_mails($event, false, $of)) {
        return '';
    }

    return pg_event_flow_mails($event, true, $of) ? 'sure' : 'maybe';
}

/**
 * Whether a live flow mails the sender of a form's record when it is
 * submitted.
 *
 * @param int $page_id the custom form
 * @return string pg_submitted_form_event_flow_mails()
 */
function pg_submitted_form_flow_mails($page_id)
{
    return pg_submitted_form_event_flow_mails('form.submitted', function ($graph) use ($page_id) {
        return pg_submitted_form_flow_graph($graph, $page_id);
    });
}

/**
 * A flow's graph with the Conditions whose answer is known before it starts
 * taken out: the arrows into one go on to where its answer leads, and what
 * only the other answer leads to is left out. Any other Condition stays, so
 * a box behind it is not sure (pg_event_flow_box_sure()). Pure.
 *
 * @param array|null $graph a flow's published graph
 * @param array      $told  the start's values that are known, by field
 * @return array|null
 */
function pg_submitted_form_flow_graph_told($graph, array $told)
{
    $nodes = (array) ($graph['nodes'] ?? array());
    $edges = (array) ($graph['edges'] ?? array());
    $reached = array();

    foreach ($nodes as $node) {
        $id = (string) ($node['id'] ?? '');
        $rule = (array) ($node['config']['rule'] ?? array());

        if ((string) ($node['kind'] ?? '') === 'event') {
            $reached[$id] = true;
        }

        if (((string) ($node['kind'] ?? '') !== 'condition') || ((string) ($rule['type'] ?? '') !== 'value')
            || (preg_match('/^\{\{trigger\.([a-z_]+)\}\}\z/', (string) ($rule['ref'] ?? ''), $match) !== 1) || !array_key_exists($match[1], $told)) {
            continue;
        }

        // Without the graph, which only words the answer's sentence.
        $answer = ws_flow_condition_value_holds($rule + array('op' => 'eq', 'value' => ''), array(WS_STEP_TRIGGER => $told))['holds'] ? 'yes' : 'no';
        $into = array();
        $on = array();
        $rest = array();

        foreach ($edges as $edge) {
            if ((string) $edge['to'] === $id) {
                $into[] = $edge;
            } elseif ((string) $edge['from'] !== $id) {
                $rest[] = $edge;
            } elseif (ws_flow_edge_takes($edge['on'] ?? '', $answer)) {
                $on[] = $edge;
            }
        }

        foreach ($into as $before) {
            foreach ($on as $after) {
                $rest[] = array('to' => $after['to']) + $before + array_intersect_key($after, array('back' => true));
            }
        }

        $edges = $rest;
    }

    do {
        $known = count($reached);

        foreach ($edges as $edge) {
            if (isset($reached[(string) $edge['from']])) {
                $reached[(string) $edge['to']] = true;
            }
        }
    } while (count($reached) > $known);

    $graph['nodes'] = array_values(array_filter($nodes, function ($node) use ($reached) {
        return isset($reached[(string) ($node['id'] ?? '')]);
    }));
    $graph['edges'] = $edges;

    return $graph;
}

/**
 * Whether a live flow mails the payer of the fee's order that completing a
 * record writes: one on a placed order, or on an ordered product. Both start
 * as the order is completed, before its money is recorded.
 *
 * @param int   $id    forms.id
 * @param array $fee   an accepted fee that is owed
 * @param array $given field id => the value being saved, over the stored one
 * @return string pg_submitted_form_event_flow_mails()
 */
function pg_submitted_form_fee_flow_mails($id, array $fee, array $given = array())
{
    if (!filter_var(trim((string) pg_typed_fee_payer(pg_typed_fee_answers($id, $given))['email_address']), FILTER_VALIDATE_EMAIL)) {
        return '';
    }

    $product = (array) db_item("SELECT id, name, short_description FROM products WHERE id = '" . (int) ($fee['product_id'] ?? 0) . "'");
    $title = trim((string) ($product['short_description'] ?? ''));

    // What both starts tell of such an order; its number comes with it.
    $order = array('follows_kind' => '', 'follows_kind_text' => '', 'follows_order_number' => '');
    $told = array(
        'order.created'         => $order,
        'order.product_ordered' => $order + array('product_id' => (string) ($product['id'] ?? ''), 'product_name' => ($title !== '') ? $title : (string) ($product['name'] ?? ''), 'quantity' => '1'),
    );
    $mails = '';

    foreach ($told as $event => $values) {
        $said = pg_submitted_form_event_flow_mails($event, function ($graph) use ($values) {
            return pg_submitted_form_flow_graph_told($graph, $values);
        });

        if ($said === 'sure') {
            return 'sure';
        }

        $mails = ($said !== '') ? $said : $mails;
    }

    return $mails;
}

/**
 * What goes out when a record of a form is completed: the e-mail to its
 * sender, how many staff addresses the form's notification goes to, and
 * whether an automatic campaign starts. Read as
 * pg_submitted_form_completed_actions() sends them; counts alone, no
 * address. A campaign is of a record that is paid or has nothing to pay:
 * while the fee is owed it starts with the payment. A flow starts when the
 * record is completed, the fee owed or not, as form.submitted is announced
 * then. The page of the fee's product goes, and a flow on a placed order
 * starts, when completing writes the fee's order, also from a form that sends
 * nothing itself.
 *
 * @param int   $page_id
 * @param int   $id
 * @param int   $contact_id
 * @param array $given field id => the value being saved, over the stored one
 * @return array visitor (bool), staff (int), campaigns (bool), flow ('sure'
 *               when a live flow on the record or on its fee's order mails
 *               the sender at every run, 'maybe' when one may, else ''),
 *               fee_page (bool: the e-mail of the fee's
 *               product goes to the payer)
 */
function pg_submitted_form_completing_sends($page_id, $id, $contact_id, array $given = array())
{
    $page_id = (int) $page_id;
    $sends = array('visitor' => false, 'staff' => 0, 'campaigns' => false, 'flow' => '', 'fee_page' => false);
    $owed = pg_form_finish_staff_owed($page_id, $id, $given);
    $sends['fee_page'] = ($owed !== null) && pg_typed_fee_mails_page($id, $owed['fee'], $given);
    $sends['flow'] = ($owed !== null) ? pg_submitted_form_fee_flow_mails($id, $owed['fee'], $given) : '';
    $form = db_item("SELECT enabled, save, submitter_email, administrator_email, administrator_email_to_email_address, administrator_email_bcc_email_address
        FROM custom_form_pages WHERE page_id = '" . $page_id . "'");

    if (!$form || !$form['enabled'] || !$form['save']) {
        return $sends;
    }

    $flow = ($sends['flow'] === 'sure') ? '' : pg_submitted_form_flow_mails($page_id);
    $addressed = false;

    if ($form['submitter_email'] || ($flow !== '')) {
        $addresses = $given ? db_values("SELECT id FROM form_fields WHERE (page_id = '" . $page_id . "') AND ((type = 'email address') OR (contact_field = 'email_address'))") : array();

        $addressed = (get_submitter_email_address($id) !== '')
            || (bool) array_filter(array_intersect_key($given, array_flip((array) $addresses)), 'strlen');
    }

    $sends['flow'] = ($addressed && ($flow !== '')) ? $flow : $sends['flow'];

    // While a fee is owed the form's own e-mails and campaigns wait for the
    // payment.
    if ($owed !== null) {
        return $sends;
    }

    if ($form['administrator_email']) {
        $lists = array($form['administrator_email_to_email_address'], $form['administrator_email_bcc_email_address']);

        // The staff an answer names.
        $stored = (array) db_items("SELECT form_field_options.form_field_id, form_field_options.email_address
            FROM form_field_options
            INNER JOIN form_data ON form_field_options.form_field_id = form_data.form_field_id
            WHERE (form_field_options.page_id = '" . $page_id . "') AND (form_data.form_id = '" . (int) $id . "')
                AND (form_field_options.email_address != '') AND " . pg_cf_option_answer_sql($page_id));

        foreach ($stored as $option) {
            if (!array_key_exists($option['form_field_id'], $given)) {
                $lists[] = $option['email_address'];
            }
        }

        foreach ($given ? (array) db_items("SELECT form_field_id, value, email_address FROM form_field_options WHERE (page_id = '" . $page_id . "') AND (email_address != '')") : array() as $option) {
            if (isset($given[$option['form_field_id']]) && ((string) $given[$option['form_field_id']] === (string) $option['value'])) {
                $lists[] = $option['email_address'];
            }
        }

        $sends['staff'] = count(array_unique(array_filter(array_map('trim', explode(',', strtolower(implode(',', $lists)))), 'strlen')));
    }

    $sends['visitor'] = $form['submitter_email'] && $addressed;

    // A record that has its fee's order already may still wait for the money.
    $payment = pg_form_payment_record($id);

    $sends['campaigns'] = ((int) $contact_id > 0) && (($payment['state'] ?? '') !== 'unpaid')
        && ((int) db_value("SELECT COUNT(*) FROM email_campaign_profiles
            WHERE (enabled = '1') AND (action = 'custom_form_submitted') AND (action_item_id = '" . $page_id . "')") > 0);

    return $sends;
}

/**
 * Marks a record that is not complete as complete, as the screen's Convert
 * Complete button and the list's Status do: every required field filled,
 * then the status, the modifier and time, the record's revision under
 * $source and what a completed record sends. Rights are the caller's.
 *
 * Answers saved together with it come in $with, so they count as filled and
 * are written once nothing refuses, in the same revision and before anything
 * is sent.
 *
 * @param array  $form    forms row: id, page_id, contact_id, complete
 * @param int    $user_id
 * @param string $source  the revision's source (edit, designer, workspace)
 * @param array  $with    given: field id => value; write: a callable that
 *                        stores them; leave: a callable that takes the
 *                        sender off the record, after the revision; left:
 *                        the fields not asked for, by id;
 *                        silent: true to send nothing, neither an e-mail nor
 *                        a campaign, and announce nothing that could
 * @return string '' when completed (or complete already), else why not
 */
function pg_submitted_form_complete(array $form, $user_id, $source = 'edit', array $with = array())
{
    if (!empty($form['complete'])) {
        return '';
    }

    $id = (int) $form['id'];
    $missing = pg_submitted_form_complete_missing($id, $form['page_id'], (array) ($with['given'] ?? array()), (array) ($with['left'] ?? array()));

    if ($missing !== '') {
        return $missing;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');

    $revision_before = pg_record_revision_before($id);

    // Completed by somebody else since $form was read: its e-mails are out.
    // Answers saved with it are still kept.
    $taken = pg_submitted_form_take_complete($id);

    if (!$taken && !isset($with['write'])) {
        return '';
    }

    if (isset($with['write'])) {
        $with['write']();
    }

    $updated = db_q(
        "UPDATE forms
         SET complete = '1', last_modified_user_id = ?, last_modified_timestamp = UNIX_TIMESTAMP()
         WHERE id = ?",
        array((string) (int) $user_id, (string) $id));

    if ($updated === false) {
        return lang('The change could not be saved.');
    }

    pg_record_revision_after($id, $revision_before, (string) $source, (int) $user_id);
    $contact_id = (int) ($form['contact_id'] ?? 0);

    // Before what a completed record sends, so that goes to the record's
    // account and contact as they are now.
    if (isset($with['leave'])) {
        $with['leave']();
        $contact_id = (int) db_value("SELECT contact_id FROM forms WHERE id = '" . $id . "'");
    }

    if ($taken) {
        pg_form_status_keep($id, (string) ($form['reference_code'] ?? db_value("SELECT reference_code FROM forms WHERE id = '" . $id . "'")), 0, 1);

        if (empty($with['silent'])) {
            pg_submitted_form_completed_actions((int) $form['page_id'], $id, $contact_id);
        }
    }

    return '';
}

/**
 * The user a form editor's username names, whatever its case.
 *
 * @param string $username
 * @return array|null user row (user_id, user_username), null for nobody
 */
function pg_submitted_form_quick_editor($username)
{
    $result = db_q("SELECT user_id, user_username FROM user WHERE " . pg_email_address_sql('user_username', $username));
    $editor = $result ? mysqli_fetch_assoc($result) : null;

    return ($editor && ((int) $editor['user_id'] > 0)) ? $editor : null;
}

/**
 * Writes one value of a record as the submitted form screen does, for the
 * list's quick edit and its bulk actions alike: the user's rights on the
 * form's folder (a manager or above, or a user who manages forms with edit
 * access), the required fields before a form is completed, a known username
 * for the form editor; then the change, the modifier and time, the form's
 * revision, the custom form's e-mails and auto campaigns when it was just
 * completed, and the log.
 *
 * @param array  $user  validate_user()
 * @param int    $id    forms.id
 * @param string $field a pg_submitted_form_quick_edit_columns() field
 * @param string $value the parsed value (pg_list_edit_parse())
 * @return array array('ok' => false, 'code', 'message') when refused, else
 *               array('ok' => true, 'changed' => bool, 'value' => as stored,
 *               'answered' => bool); 'reference_code' once the record is read
 */
function pg_submitted_form_quick_write(array $user, $id, $field, $value)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');

    $form = null;

    $refuse = function ($message, $code = 'invalid') use (&$form) {
        return array('ok' => false, 'code' => $code, 'message' => (string) $message)
            + ($form ? array('reference_code' => (string) $form['reference_code']) : array());
    };

    $form = db_item(
        "SELECT
            forms.id,
            forms.page_id,
            forms.contact_id,
            forms.complete,
            forms.reference_code,
            forms.address_name,
            forms.form_editor_user_id,
            page.page_folder,
            custom_form_pages.form_name,
            form_editor_user.user_username AS form_editor_username,
            " . pg_form_answered_sql('forms') . " AS answered
        FROM forms
        LEFT JOIN page ON forms.page_id = page.page_id
        LEFT JOIN custom_form_pages ON forms.page_id = custom_form_pages.page_id
        LEFT JOIN user AS form_editor_user ON forms.form_editor_user_id = form_editor_user.user_id
        WHERE forms.id = '" . (int) $id . "'");

    if (!$form) {
        return $refuse(lang('Record not found.'), 'not_found');
    }

    if (((int) $user['role'] > 2) && ((($user['manage_forms'] ?? false) != true) || !pg_page_edit_access($form['page_id'], $form['page_folder']))) {
        return $refuse(lang('Access denied.'), 'denied');
    }

    $id = (int) $form['id'];
    $value = (string) $value;
    $changed = pg_submitted_form_quick_changed($field, $form, $value);

    if ($changed && ($field === 'status') && ($value === '1')) {
        $refusal = pg_submitted_form_complete($form, (int) $user['id']);

        if ($refusal !== '') {
            return $refuse($refusal);
        }

        log_activity(lang(array('string' => 'submitted form (form name: {var:1}, reference code: {var:2}) was modified', 'vars' => array($form['form_name'], $form['reference_code']))), $_SESSION['sessionusername'] ?? '');

        // Completed by someone who may edit the form's records: its texts go
        // to the languages that translate on save, as the screen's Complete
        // and the designer's Publish send them (includes/fn/translate.php).
        pg_tr_records_saved((int) $form['page_id'], (int) $user['id']);
    } else if ($changed) {
        if ($field === 'status') {
            $set = "complete = '0'";
        } else {
            $editor_id = 0;

            if ($value !== '') {
                $editor = pg_submitted_form_quick_editor($value);

                if ($editor === null) {
                    return $refuse(lang('Please enter a valid username for the form editor.'));
                }

                $editor_id = (int) $editor['user_id'];

                // The username as stored, whatever case it was typed in.
                $value = (string) $editor['user_username'];
            }

            $set = "form_editor_user_id = '" . $editor_id . "'";
        }

        $revision_before = pg_record_revision_before($id);

        // $set is built above from the field's own column, never the request.
        $updated = db_q(
            "UPDATE forms
             SET " . $set . ", last_modified_user_id = ?, last_modified_timestamp = UNIX_TIMESTAMP()
             WHERE id = ?",
            array((string) (int) $user['id'], (string) $id));

        if ($updated === false) {
            return $refuse(lang('The change could not be saved.'), 'failed');
        }

        pg_record_revision_after($id, $revision_before, 'edit', (int) $user['id']);

        if ($field === 'status') {
            pg_form_status_keep($id, (string) $form['reference_code'], 1, 0);
        }

        // A record of a form that is no collection has no revision, which
        // keeps the name of one taken off the site.
        if (($field === 'status') && ($revision_before === null)) {
            pg_record_old_address_taken_off($id, (int) $form['page_id'], (string) $form['address_name']);
        }

        log_activity(lang(array('string' => 'submitted form (form name: {var:1}, reference code: {var:2}) was modified', 'vars' => array($form['form_name'], $form['reference_code']))), $_SESSION['sessionusername'] ?? '');
    }

    // A form editor typed in another case keeps the stored spelling.
    if (!$changed && ($field === 'form_editor')) {
        $value = pg_submitted_form_quick_value($field, $form);
    }

    return array(
        'ok' => true,
        'changed' => $changed,
        'value' => ($field === 'status') ? (($value === '1') ? '1' : '0') : $value,
        'answered' => !empty($form['answered']),
        'reference_code' => (string) $form['reference_code'],
    );
}

/**
 * A value changed in place on the list, written by
 * pg_submitted_form_quick_write(), and the row as the list draws it now.
 *
 * @param array  $user  validate_user()
 * @param int    $id    forms.id
 * @param string $field a pg_submitted_form_quick_edit_columns() field
 * @param string $value pg_list_edit_request()'s value
 * @param mixed  $list_tab the key of the page's filters (includes/fn/list_tab.php)
 * @return array the answer for pg_list_edit_reply()
 */
function pg_submitted_form_quick_update(array $user, $id, $field, $value, $list_tab = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table_edit.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');

    $written = pg_submitted_form_quick_write($user, $id, $field, $value);

    if (!$written['ok']) {
        return array('ok' => false, 'code' => $written['code'], 'message' => $written['message']);
    }

    // The row as the list draws it, by the filters its page shows: the edited
    // cell and Last Modified.
    $source = pg_submitted_form_list_source($user, array('list_tab' => $list_tab));
    $row = $source ? pg_list_table_record_row($source, (int) $id) : null;
    $now = $written['value'];
    $answer = array('ok' => true, 'value' => $now)
        + pg_list_table_edit_answer($row, $field, array('last_modified'));

    // Out of the list's filter now (the Incomplete view, say): the cell
    // still says what was stored.
    if (!isset($answer['html'])) {
        $answer['html'] = ($field === 'status')
            ? pg_submitted_form_list_status_html($now === '1', $written['answered'])
            : h($now);
    }

    return $answer;
}

/**
 * The change a bulk action of the list posts: "bulk_field" names the field,
 * "bulk_<field>" holds its value, read as the quick edit reads it. Pure but
 * for lang().
 *
 * @param array $post the request
 * @return array array('field' => string, 'value' => string, 'error' => plain
 *               text, '' when the change can be made)
 */
function pg_submitted_form_bulk_change(array $post)
{
    $columns = pg_submitted_form_quick_edit_columns();
    $field = $post['bulk_field'] ?? '';

    if (!is_string($field) || !isset($columns[$field]) || !is_string($post['bulk_' . $field] ?? null)) {
        return array('field' => '', 'value' => '', 'error' => lang('The change could not be saved.'));
    }

    $parsed = pg_list_edit_parse($columns[$field], $post['bulk_' . $field]);

    return array('field' => $field, 'value' => (string) $parsed['value'], 'error' => $parsed['ok'] ? '' : (string) $parsed['error']);
}

/**
 * Makes a change on records one by one and counts what became of each. A
 * record that cannot be changed never ends the run. Pure.
 *
 * @param array    $ids    forms ids
 * @param callable $change function ($id): array pg_submitted_form_quick_write()
 * @return array array('changed', 'already' (had the value), 'denied', 'gone'
 *               => int, 'refused' => message => reference codes)
 */
function pg_submitted_form_bulk_run(array $ids, $change)
{
    $result = array('changed' => 0, 'already' => 0, 'denied' => 0, 'gone' => 0, 'refused' => array());

    foreach ($ids as $id) {
        $answer = $change((int) $id);

        if (!empty($answer['ok'])) {
            $result[!empty($answer['changed']) ? 'changed' : 'already']++;
        } else if (($answer['code'] ?? '') === 'denied') {
            $result['denied']++;
        } else if (($answer['code'] ?? '') === 'not_found') {
            $result['gone']++;
        } else {
            $result['refused'][(string) ($answer['message'] ?? '')][] = (string) ($answer['reference_code'] ?? '');
        }
    }

    return $result;
}

/**
 * The bulk change of the selected records, each written as its single change
 * is (pg_submitted_form_quick_write()).
 *
 * @param array  $user  validate_user()
 * @param array  $ids   forms ids
 * @param string $field a pg_submitted_form_quick_edit_columns() field
 * @param string $value pg_submitted_form_bulk_change()'s value
 * @return array pg_submitted_form_bulk_run()
 */
function pg_submitted_form_bulk_apply(array $user, array $ids, $field, $value)
{
    // Completing records sends their e-mails, which can outlast the browser's
    // wait and one request's time limit: the run goes on to the last record.
    pg_ignore_user_abort(true);

    return pg_submitted_form_bulk_run($ids, function ($id) use ($user, $field, $value) {
        pg_time_limit(60);

        return pg_submitted_form_quick_write($user, $id, $field, $value);
    });
}

/**
 * What the list says after a bulk change: how many records were changed and
 * how many were not, then why. Plain text, escaped by the caller.
 *
 * @param array $result pg_submitted_form_bulk_run()
 * @param int   $gone   picked rows the list no longer held when the selection
 *                      was read back (pg_bulk_result_gone_count())
 * @return array array('notice' => string, 'errors' => list, 'warnings' => list)
 */
function pg_submitted_form_bulk_texts(array $result, $gone = 0)
{
    $texts = array('notice' => '', 'errors' => array(), 'warnings' => array());
    $gone = (int) $gone + (int) $result['gone'];
    $left = $gone + (int) $result['already'] + (int) $result['denied'];

    foreach ($result['refused'] as $codes) {
        $left += count($codes);
    }

    $number = function ($count) {
        return pg_format_number($count, 0);
    };

    if ($result['changed'] > 0) {
        $texts['notice'] = ($left > 0)
            ? lang(array('string' => '{var:1} form(s) were changed, {var:2} were not.', 'vars' => array($number($result['changed']), $number($left))))
            : lang(array('string' => '{var:1} form(s) were changed.', 'vars' => array($number($result['changed']))));
    } else {
        $texts['errors'][] = lang(array('string' => 'No form was changed: {var:1} were left as they are.', 'vars' => array($number($left))));
    }

    if ($result['denied'] > 0) {
        $texts['errors'][] = lang(array('string' => 'You may not change {var:1} of the selected forms.', 'vars' => array($number($result['denied']))));
    }

    foreach ($result['refused'] as $message => $codes) {
        $texts['errors'][] = lang(array('string' => '{var:1} form(s) were left as they are ({var:2}): {var:3}', 'vars' => array($number(count($codes)), pg_bulk_result_names($codes), $message)));
    }

    if ($result['already'] > 0) {
        $texts['warnings'][] = lang(array('string' => '{var:1} of the selected forms already had this value.', 'vars' => array($number($result['already']))));
    }

    if ($gone > 0) {
        $texts['warnings'][] = pg_bulk_result_gone_sentence($gone);
    }

    return $texts;
}

/**
 * The dialog a bulk action asks its value in: a form of its own, posted to
 * the list's screen with the list's selection, so Return in its field sends
 * this change and no other.
 *
 * @param string $field       form_editor or status
 * @param string $input       the field "bulk_<field>", markup, with the id
 *                            submitted_forms_bulk_<field>
 * @param string $token_field get_token_field()
 * @param string $list_params the list's parameters, JSON
 * @return string HTML
 */
function pg_submitted_form_bulk_dialog($field, $input, $token_field, $list_params)
{
    $status = ($field === 'status');
    $id = 'submitted_forms_bulk_' . $field . '_dialog';
    $title = $status ? lang('Status') : lang('Form Editor');
    $label = $status ? lang('Status') : lang('Username');
    $help = $status
        ? lang('Completing a form sends its e-mails, as it does for a single form. A form with an empty required field is left as it is.')
        : lang('Leave it empty to take the form editor off the selected forms.');

    // The user search opens its list out of the dialog's short body.
    return '<dialog class="dialog pg-dialog-centered' . ($status ? '' : ' pg-dialog-overflow') . '" id="' . $id . '" aria-labelledby="' . $id . '_label">
    <form action="view_submitted_forms.php" method="post" class="disable_shortcut">
        ' . $token_field . '
        <input type="hidden" name="bulk_field" value="' . h($field) . '">
        <input type="hidden" name="selection">
        <input type="hidden" name="list_params" value="' . h($list_params) . '">
        <div class="dialog-header">
            <h5 class="dialog-title" id="' . $id . '_label">' . h($title) . '</h5>
            <button type="button" class="btn-close no-submit" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
        </div>
        <div class="dialog-body">
            <p class="pg-text-2 fg-secondary mt-0" data-pg-bulk-count></p>
            <label class="pg-field-label" for="submitted_forms_bulk_' . h($field) . '">' . h($label) . '</label>
            ' . $input . '
            <p class="pg-field-help pg-text-meta fg-secondary">' . h($help) . '</p>
        </div>
        <div class="dialog-footer">
            <button type="button" class="pg-button pg-button-ghost no-submit" data-bs-dismiss="dialog">' . h(lang('Cancel')) . '</button>
            <button type="submit" class="pg-button pg-button-fill">' . h(lang('Save')) . '</button>
        </div>
    </form>
</dialog>';
}

/**
 * The dialogs of "Form Editor" and "Status". The username is found as on Edit
 * Submitted Form: a manager or above searches the accounts, a role-3 forms
 * manager types it.
 *
 * @param array  $user        validate_user()
 * @param string $list_params the list's parameters, JSON
 * @return string HTML
 */
function pg_submitted_form_bulk_dialogs(array $user, $list_params)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_picker.php');

    $editor = pg_user_picker_may_search($user['role'])
        ? '<select class="form-control" id="submitted_forms_bulk_form_editor" name="bulk_form_editor" data-pg-combobox data-pg-source="user_search_action.php?value=username" data-pg-min-length="2" data-pg-free-text data-placeholder="' . h(lang('Search for a user')) . '"><option value=""></option></select>' . pg_fields_script()
        : '<input type="text" class="pg-input" id="submitted_forms_bulk_form_editor" name="bulk_form_editor" maxlength="100" autocomplete="off">';

    $options = '<option value=""></option>';

    foreach (pg_submitted_form_quick_edit_columns()['status']['options'] as $value => $label) {
        $options .= '<option value="' . h((string) $value) . '">' . h($label) . '</option>';
    }

    return pg_submitted_form_bulk_dialog('form_editor', $editor, get_token_field(), $list_params)
        . pg_submitted_form_bulk_dialog('status', '<select class="pg-input" id="submitted_forms_bulk_status" name="bulk_status" required>' . $options . '</select>', get_token_field(), $list_params);
}
