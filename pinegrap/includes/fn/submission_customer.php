<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The customer of a submission staff type in for somebody else: the box "For
 * the customer" of Add a submission proposes the contacts of the typed e-mail
 * address or a new one, and only the choice made there ties the submission to
 * a contact (forms.contact_id). forms.user_id stays the person who typed it.
 * The external API and an assistant's proposal name one of the contacts the
 * box would offer (pg_submission_customer_named()) and make none.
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

/**
 * The field that holds the customer's address: the e-mail field connected to
 * the contact, else the form's only e-mail address field, the order the
 * form's e-mails ask in. Pure.
 *
 * @param array $fields pg_submitted_form_fields()
 * @return array|null
 */
function pg_submission_customer_field($fields)
{
    $emails = array();

    foreach ((array) $fields as $field) {
        if (($field['contact_field'] ?? '') === 'email_address') {
            return $field;
        }

        if (($field['type'] ?? '') === 'email address') {
            $emails[] = $field;
        }
    }

    return (count($emails) === 1) ? $emails[0] : null;
}

/**
 * The groups a new contact is put in, and whether one has to be picked. The
 * form's own group is joined unless it is a mailing list or asks for a
 * confirmation: an address staff typed asked for no mail. A person who
 * reaches contacts only through their groups needs the contact in one of
 * them, as on Create Contact. Pure.
 *
 * @param int   $form_group the form's own group, 0 for none or one not joined
 * @param array $own        id => name of the person's groups, null for a
 *                          person who reaches every contact
 * @param int   $picked     the group chosen in the box, 0 for none
 * @return array may (bool), groups (int[]), pick (id => name to choose from)
 */
function pg_submission_customer_groups($form_group, $own, $picked = 0)
{
    $form_group = (int) $form_group;

    if ($own === null) {
        return array('may' => true, 'groups' => ($form_group > 0) ? array($form_group) : array(), 'pick' => array());
    }

    if (isset($own[$form_group])) {
        return array('may' => true, 'groups' => array($form_group), 'pick' => array());
    }

    if (count($own) < 2) {
        return array('may' => (count($own) === 1), 'groups' => array_map('intval', array_keys($own)), 'pick' => array());
    }

    return array('may' => true, 'groups' => isset($own[(int) $picked]) ? array((int) $picked) : array(), 'pick' => $own);
}

/**
 * pg_submission_customer_groups() for a person and a form.
 *
 * @param array $user    validate_user()
 * @param int   $page_id the custom form
 * @param int   $picked
 * @return array
 */
function pg_submission_customer_groups_read($user, $page_id, $picked = 0)
{
    $form = db_item("SELECT contact_group_id, double_opt_in FROM custom_form_pages WHERE page_id = '" . (int) $page_id . "'");
    $form_group = (is_array($form) && ((int) $form['double_opt_in'] !== 1)) ? (int) $form['contact_group_id'] : 0;

    if (($form_group > 0) && pg_cf_group_is_list($form_group)) {
        $form_group = 0;
    }

    $own = null;

    if ((int) $user['role'] >= 3) {
        $own = array();

        // A group filled by rules takes nobody by hand.
        foreach ((array) db_items(
            "SELECT contact_groups.id, contact_groups.name FROM users_contact_groups_xref
            INNER JOIN contact_groups ON contact_groups.id = users_contact_groups_xref.contact_group_id
            WHERE (users_contact_groups_xref.user_id = '" . (int) $user['id'] . "') AND " . pg_audience_hand_sql('contact_groups.kind') . "
            ORDER BY contact_groups.name, contact_groups.id") as $group) {
            $own[(int) $group['id']] = (string) $group['name'];
        }
    }

    return pg_submission_customer_groups($form_group, $own, $picked);
}

/**
 * The contacts of an address the person may open, the oldest first. One they
 * may not open is left out without a word.
 *
 * @param array  $user
 * @param string $address
 * @return array contacts rows
 */
function pg_submission_customer_contacts($user, $address)
{
    $address = trim((string) $address);

    if (($address === '') || !validate_email_address($address)) {
        return array();
    }

    $contacts = array();

    foreach ((array) db_items(
        "SELECT id, first_name, last_name, company, business_country, mobile_phone, home_phone, business_phone, home_city, business_city
        FROM contacts
        WHERE " . pg_email_address_sql('email_address', $address) . "
        ORDER BY id") as $contact) {
        if (pg_can_open_contact($user, (int) $contact['id'], true)) {
            $contacts[] = $contact;
        }
    }

    return $contacts;
}

/**
 * What the box says of a posted choice, '' when it stands. Pure.
 *
 * @param string $choice  '' for no customer, 'ask', 'new' or a contact's id
 * @param string $address the address typed in the form
 * @param string $shown   the address the choices were shown for
 * @param int[]  $offered the contacts of the address now
 * @param int[]  $seen    the contacts that were shown
 * @param bool   $may_new whether the person may make a contact
 * @return string '', 'address' (none typed), 'ask' (choose now) or 'changed'
 */
function pg_submission_customer_refusal($choice, $address, $shown, array $offered, array $seen, $may_new)
{
    if ($choice === '') {
        return '';
    }

    if (trim((string) $address) === '') {
        return 'address';
    }

    if ($choice === 'ask') {
        return 'ask';
    }

    if (!pg_email_address_matches($shown, $address)) {
        return 'changed';
    }

    // A contact made since the choices were shown may be this very person.
    if ($choice === 'new') {
        return ($may_new && !array_diff($offered, $seen)) ? '' : 'changed';
    }

    return in_array((int) $choice, $offered, true) ? '' : 'changed';
}

/**
 * The box's values as a request or the live form carries them. Pure.
 *
 * @param mixed $choice
 * @param mixed $seen   ids, comma separated
 * @return array choice, seen
 */
function pg_submission_customer_posted($choice, $seen)
{
    $choice = is_scalar($choice) ? (string) $choice : '';
    $seen = is_scalar($seen) ? array_values(array_filter(array_map('intval', explode(',', (string) $seen)))) : array();

    if (!in_array($choice, array('ask', 'new'), true)) {
        $choice = ctype_digit($choice) && ((int) $choice > 0) ? (string) (int) $choice : '';
    }

    return array('choice' => $choice, 'seen' => $seen);
}

/**
 * Reads the box of a posted form and marks what is wrong with it.
 *
 * @param object $liveform
 * @param array  $user
 * @param int    $page_id
 * @param array  $fields pg_submitted_form_fields()
 * @return array|null contact_id (0 for a new one), address, groups; null when
 *                    no customer was confirmed
 */
function pg_submission_customer_check($liveform, $user, $page_id, $fields)
{
    $field = pg_submission_customer_field($fields);
    $posted = pg_submission_customer_posted($liveform->get_field_value('customer'), $liveform->get_field_value('customer_seen'));

    if (($field === null) || ($posted['choice'] === '') || !validate_contacts_access($user, true)) {
        return null;
    }

    $address = trim((string) $liveform->get_field_value($field['id']));
    $offered = array_map('intval', array_column(pg_submission_customer_contacts($user, $address), 'id'));
    $groups = pg_submission_customer_groups_read($user, $page_id, (int) $liveform->get_field_value('customer_group'));
    $refusal = pg_submission_customer_refusal($posted['choice'], $address, (string) $liveform->get_field_value('customer_address'), $offered, $posted['seen'], $groups['may']);

    if ($refusal !== '') {
        $messages = array(
            'address' => lang('Type the customer\'s e-mail address, or save the submission without a customer.'),
            'ask'     => lang('Choose whose submission it is under "For the customer", then save again.'),
            'changed' => lang('The e-mail address or its contacts changed since the customer was chosen. Choose the customer again, then save.'),
        );
        $liveform->assign_field_value('customer', ($refusal === 'address') ? $posted['choice'] : '');
        $liveform->mark_error('customer', h($messages[$refusal]));

        return null;
    }

    if ($posted['choice'] !== 'new') {
        return array('contact_id' => (int) $posted['choice'], 'address' => $address, 'groups' => array());
    }

    if ($groups['pick'] && !$groups['groups']) {
        $liveform->mark_error('customer_group', h(lang('Choose a contact group for the new contact.')));
    }

    // An answer longer than its contact column would lose its end there.
    foreach ($fields as $answer) {
        $width = pg_cf_contact_width($answer);
        $error = ($width > 0) ? pg_cf_answer_length_error(array('maxlength' => 0) + $answer, $liveform->get_field_value($answer['id']), $width) : null;

        if ($error !== null) {
            $liveform->mark_error($answer['id'], $error);
        }
    }

    return array('contact_id' => 0, 'address' => $address, 'groups' => $groups['groups']);
}

/**
 * The customer a request names for a new submission by the contact's id (the
 * external API, an assistant's proposal): one the box "For the customer"
 * would offer this person for the same answers. A contact that is not there
 * and one the person may not open are refused alike, before anything is said
 * of the form or the address. No contact is made here.
 *
 * @param array $user       id, role, manage_contacts
 * @param int   $contact_id
 * @param array $fields     pg_submitted_form_fields(), every field of the form
 * @param array $answers    field id => answer
 * @return array customer (pg_submission_customer_tie(), null when refused),
 *               error ('' when it stands)
 */
function pg_submission_customer_named($user, $contact_id, $fields, array $answers)
{
    $refuse = function ($error) {
        return array('customer' => null, 'error' => $error);
    };
    $contact_id = (int) $contact_id;

    if (!pg_can_open_contact($user, $contact_id) || ((int) db_value("SELECT id FROM contacts WHERE id = '" . $contact_id . "'") !== $contact_id)) {
        return $refuse(lang('That customer could not be found.'));
    }

    $field = pg_submission_customer_field($fields);

    if ($field === null) {
        return $refuse(lang('A submission of this form cannot name a customer: no e-mail address field of the form says whose it is.'));
    }

    $answer = $answers[$field['id']] ?? '';
    $address = is_scalar($answer) ? trim((string) $answer) : '';
    $offered = array_map('intval', array_column(pg_submission_customer_contacts($user, $address), 'id'));
    $refusal = pg_submission_customer_refusal((string) $contact_id, $address, $address, $offered, $offered, false);

    if ($refusal === 'address') {
        return $refuse(lang(array('string' => 'A submission names a customer by their e-mail address: answer {var:1} too.', 'vars' => (string) ($field['name'] ?? ''))));
    }

    if ($refusal !== '') {
        return $refuse(lang(array('string' => 'The e-mail address of that customer is not the one in {var:1}.', 'vars' => (string) ($field['name'] ?? ''))));
    }

    return array('customer' => array('contact_id' => $contact_id, 'address' => $address, 'groups' => array()), 'error' => '');
}

/**
 * How form.submitted is announced where it also reaches the in-process
 * listeners: without them for a submission made for a customer, who was not
 * on the site to be asked how it went, as Add a submission announces it. Pure.
 *
 * @param int $contact_id the customer, 0 for none
 * @return array pg_announce()'s options
 */
function pg_submission_customer_announce_options($contact_id)
{
    return ((int) $contact_id > 0) ? array('listeners' => false) : array();
}

/**
 * The columns a new contact takes from the stored answers: what the site's
 * form writes, without a marketing answer, which only the person gives, and
 * with the typed address where no field is connected to it. Pure.
 *
 * @param array  $columns pg_form_finish_answers()['columns']
 * @param string $address
 * @return array column => value
 */
function pg_submission_customer_columns(array $columns, $address)
{
    unset($columns['opt_in'], $columns['opt_in_unasked'], $columns['id']);

    if (trim((string) ($columns['email_address'] ?? '')) === '') {
        $columns['email_address'] = (string) $address;
    }

    return $columns;
}

/**
 * Ties a submission just written to the confirmed customer, making the
 * contact first when a new one was confirmed. A contact that was there keeps
 * its values, groups and consent.
 *
 * @param int   $page_id
 * @param int   $form_id  forms.id, its answers stored
 * @param string $reference_code
 * @param bool  $complete
 * @param int   $user_id  who typed it
 * @param array $customer pg_submission_customer_check()
 * @return int contact id
 */
function pg_submission_customer_tie($page_id, $form_id, $reference_code, $complete, $user_id, array $customer)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_finish.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_gives.php');

    $page_id = (int) $page_id;
    $form_id = (int) $form_id;
    $contact_id = (int) $customer['contact_id'];
    $is_new = ($contact_id <= 0);
    $sql = '';

    if ($is_new) {
        $options = array();

        foreach ((array) db_items("SELECT form_field_id, COUNT(*) AS number FROM form_field_options WHERE page_id = '" . $page_id . "' GROUP BY form_field_id") as $row) {
            $options[(int) $row['form_field_id']] = (int) $row['number'];
        }

        $answers = pg_form_finish_answers(
            (array) db_items("SELECT id, type, multiple, contact_field, office_use_only FROM form_fields WHERE (page_id = '" . $page_id . "') AND (type != 'information') ORDER BY sort_order"),
            (array) db_items("SELECT form_field_id, data, file_id FROM form_data WHERE form_id = '" . $form_id . "' ORDER BY id"),
            pg_submitted_form_rule_hidden($page_id, $form_id), $options, true, pg_contact_unasked_ready());

        foreach (pg_submission_customer_columns($answers['columns'], $customer['address']) as $column => $value) {
            $sql .= $column . " = '" . e($value) . "', ";
        }
    }

    // The site form's own door, without what the form gives its sender: no
    // membership, no mailing list, no account.
    $contact_id = (int) pg_form_contact_part(
        array('page_id' => $page_id, 'form_id' => $form_id, 'reference_code' => (string) $reference_code, 'complete' => $complete,
            'contact_group_id' => 0, 'double_opt_in' => 0, 'membership' => 0, 'membership_days' => 0, 'membership_start_page_id' => 0),
        array('user_id' => (int) $user_id, 'contact_id' => $is_new ? '' : $contact_id, 'connect' => true, 'for_someone_else' => true,
            'existing_user_found' => false, 'contact_groups' => (array) $customer['groups'], 'address_over' => false, 'by_staff' => true),
        array('sql' => $sql, 'opt_in_asked' => false, 'sms_opt_in_asked' => false, 'sms_opt_in' => ''));

    if ($is_new && ($contact_id > 0)) {
        // A list another contact of the address left stays left.
        if ($customer['groups']) {
            pg_contact_import_keep_list_opt_outs($contact_id, $customer['address'], $customer['groups']);
        }

        log_activity(lang(array('string' => '{var:1} ({var:2}) was created', 'vars' => array(lang('contact'), $customer['address']))), $_SESSION['sessionusername'] ?? '');
    }

    return $contact_id;
}

/**
 * The condition true for a submission staff typed in for somebody else: it
 * names a contact that is not its account's own, that account manages form
 * records, and no visitor's address was kept. Pure.
 *
 * @param string $forms the forms table's name or alias in the query
 * @return string a parenthesised SQL condition
 */
function pg_submission_typed_sql($forms = 'forms')
{
    return "((" . $forms . ".contact_id > 0) AND (" . $forms . ".ip_address = 0) AND EXISTS (SELECT 1 FROM user typed_by
        WHERE (typed_by.user_id = " . $forms . ".user_id) AND ((typed_by.user_role < 3) OR (typed_by.user_manage_forms = 'yes'))
            AND (COALESCE(typed_by.user_contact, 0) <> " . $forms . ".contact_id)))";
}

/**
 * The condition of the submissions My Account lists: those the account sent,
 * without the ones it typed in for somebody else, and those staff typed in
 * for a contact of its address, once the address is proven and while the
 * submission itself still names it, as the record's own page asks. Pure.
 *
 * @param int    $user_id
 * @param string $proven      pg_proven_email_address()
 * @param int[]  $contact_ids the contacts of that address
 * @return string a parenthesised SQL condition over forms
 */
function pg_submission_customer_account_sql($user_id, $proven, array $contact_ids)
{
    $own = "((forms.user_id = '" . (int) $user_id . "') AND NOT " . pg_submission_typed_sql() . ')';
    $contact_ids = array_filter(array_map('intval', $contact_ids));

    if (((string) $proven === '') || !$contact_ids) {
        return $own;
    }

    return '(' . $own . ' OR ((forms.contact_id IN (' . implode(',', $contact_ids) . ")) AND (forms.user_id > 0)
        AND NOT EXISTS (SELECT 1 FROM user sent_by WHERE (sent_by.user_id = forms.user_id) AND (sent_by.user_contact = forms.contact_id))
        AND " . pg_viewer_email_match_sql("(SELECT form_data.data FROM form_data INNER JOIN form_fields ON form_fields.id = form_data.form_field_id
            WHERE (form_data.form_id = forms.id) AND (form_fields.contact_field = 'email_address') LIMIT 1)", $proven) . '))';
}

/**
 * pg_submission_customer_account_sql() for a signed-in account.
 *
 * @param int    $user_id
 * @param string $address the account's address
 * @return string
 */
function pg_submission_customer_account_where($user_id, $address)
{
    $proven = pg_proven_email_address($user_id, $address);

    return pg_submission_customer_account_sql($user_id, $proven,
        ($proven === '') ? array() : (array) db_values("SELECT id FROM contacts WHERE " . pg_email_address_sql('email_address', $proven)));
}

/**
 * Whether a submission was typed in for an earlier holder of its contact
 * number: neither today's holder nor the account that typed it is its sender.
 *
 * @param int $form_id
 * @return bool
 */
function pg_submission_customer_earlier($form_id)
{
    $contact_id = (int) db_value("SELECT forms.contact_id FROM forms WHERE (forms.id = '" . (int) $form_id . "') AND " . pg_submission_typed_sql());

    return ($contact_id > 0) && (pg_contact_since_of('forms', $form_id, $contact_id) === 0);
}

/**
 * The address of the customer a submission was typed in for, '' for any
 * other: the form's e-mails go there where no field is connected to the
 * contact's address, not to the account that typed it.
 *
 * @param int $form_id
 * @return string
 */
function pg_submission_customer_address($form_id)
{
    if (pg_submission_customer_earlier($form_id)) {
        return '';
    }

    return trim((string) db_value(
        "SELECT contacts.email_address FROM forms INNER JOIN contacts ON contacts.id = forms.contact_id
        WHERE (forms.id = '" . (int) $form_id . "') AND " . pg_submission_typed_sql()));
}

/**
 * One choice of the box. Pure.
 *
 * @param string $value
 * @param string $label
 * @param string $line    second line, '' for none
 * @param bool   $checked
 * @return string HTML
 */
function pg_submission_customer_row($value, $label, $line, $checked)
{
    $id = 'customer_' . (($value === '') ? 'none' : $value);

    return '
                                            <div class="d-flex align-items-start gap-3 mb-3">
                                                <input class="radio mt-1 flex-shrink-0" type="radio" name="customer" value="' . h($value) . '" id="' . h($id) . '"' . (($line !== '') ? ' aria-describedby="' . h($id) . '_line"' : '') . ($checked ? ' checked' : '') . '>
                                                <div class="text-break" style="min-width:0;">
                                                    <label class="pg-text-2" for="' . h($id) . '">' . h($label) . '</label>'
        . (($line !== '') ? '<div class="pg-field-help mt-0" id="' . h($id) . '_line">' . h($line) . '</div>' : '') . '
                                                </div>
                                            </div>';
}

/**
 * What tells a contact from another of the same address. Pure but for lang().
 *
 * @param array $contact pg_submission_customer_contacts() row
 * @return array name, line
 */
function pg_submission_customer_contact_text(array $contact)
{
    $name = pg_person_name($contact['first_name'] ?? '', $contact['last_name'] ?? '', $contact['business_country'] ?? '');
    $company = trim((string) ($contact['company'] ?? ''));
    $parts = array();

    if ($name === '') {
        $name = $company;
        $company = '';
    }

    $first = function (array $columns) use ($contact) {
        foreach ($columns as $column) {
            if (trim((string) ($contact[$column] ?? '')) !== '') {
                return trim((string) $contact[$column]);
            }
        }

        return '';
    };

    foreach (array($company, $first(array('mobile_phone', 'home_phone', 'business_phone')), $first(array('home_city', 'business_city'))) as $part) {
        if ($part !== '') {
            $parts[] = $part;
        }
    }

    return array('name' => ($name !== '') ? $name : '[' . lang('No Name') . ']', 'line' => implode(' · ', $parts));
}

/**
 * The choices of the box for an address: no customer, the contacts of the
 * address, a new one. Nothing but "no customer" is chosen for the person.
 * Pure but for lang().
 *
 * @param string $address  '' while none is typed
 * @param array  $contacts pg_submission_customer_contacts()
 * @param array  $groups   pg_submission_customer_groups()
 * @param string $choice   the choice made before, kept while it is offered
 * @param int    $group    the group picked before
 * @return string HTML
 */
function pg_submission_customer_choices($address, array $contacts, array $groups, $choice = '', $group = 0)
{
    $address = trim((string) $address);
    $ids = array_map('intval', array_column($contacts, 'id'));
    $may_new = ($address !== '') && !empty($groups['may']);
    $kept = (($choice === 'new') && $may_new) || in_array((int) $choice, $ids, true);
    $html = pg_submission_customer_row('', lang('No customer'), '', !$kept);

    foreach ($contacts as $contact) {
        $text = pg_submission_customer_contact_text($contact);
        $html .= pg_submission_customer_row((string) (int) $contact['id'], $text['name'], $text['line'], $kept && ((string) $choice === (string) (int) $contact['id']));
    }

    if ($may_new) {
        $html .= pg_submission_customer_row('new', lang('A new contact'), $address, $kept && ($choice === 'new'));

        if ($groups['pick']) {
            $options = '<option value="">-' . h(lang('Select')) . '-</option>';

            foreach ($groups['pick'] as $id => $name) {
                $options .= '<option value="' . (int) $id . '"' . (((int) $group === (int) $id) ? ' selected' : '') . '>' . h($name) . '</option>';
            }

            $html .= '
                                            <div class="ps-8 mb-3">
                                                <label class="form-label pg-field-label" for="customer_group">' . h(lang('Contact group of the new contact')) . '</label>
                                                <select class="pg-input" name="customer_group" id="customer_group">' . $options . '</select>
                                            </div>';
        }
    }

    return '<input type="hidden" name="customer_address" value="' . h($address) . '"><input type="hidden" name="customer_seen" value="' . implode(',', $ids) . '">'
        . '<fieldset><legend class="visually-hidden">' . h(lang('For the customer')) . '</legend>' . $html . '
                                        </fieldset>';
}

/**
 * The choices for a person, read for an address.
 *
 * @param array  $user
 * @param int    $page_id
 * @param string $address
 * @param string $choice
 * @param int    $group
 * @return string HTML
 */
function pg_submission_customer_choices_read($user, $page_id, $address, $choice = '', $group = 0)
{
    $address = trim((string) $address);
    $address = (($address !== '') && validate_email_address($address)) ? $address : '';

    return pg_submission_customer_choices($address, pg_submission_customer_contacts($user, $address), pg_submission_customer_groups_read($user, $page_id), $choice, $group);
}

/**
 * The card "For the customer" of Add a submission, '' for a form without an
 * e-mail address field and for a person without the contacts right, who reads
 * nothing of contacts here.
 *
 * @param object $liveform
 * @param array  $user
 * @param int    $page_id
 * @param array  $fields pg_submitted_form_fields()
 * @return string HTML
 */
function pg_submission_customer_card($liveform, $user, $page_id, $fields)
{
    $field = pg_submission_customer_field($fields);

    if (($field === null) || !validate_contacts_access($user, true)) {
        return '';
    }

    $address = trim((string) $liveform->get_field_value($field['id']));
    $typed = ($address !== '') && validate_email_address($address);
    $choices = pg_submission_customer_choices_read($user, $page_id, $address,
        pg_submission_customer_posted($liveform->get_field_value('customer'), '')['choice'], (int) $liveform->get_field_value('customer_group'));

    // My Account finds a submission by the field connected to the contact.
    $help = (($field['contact_field'] ?? '') === 'email_address')
        ? lang('The submission then stands in the customer\'s record, and in their My Account once the address of their account is confirmed.')
        : lang('The submission then stands in the customer\'s record.');

    return pg_submitted_form_status_card(lang('For the customer'), '
                                        <p class="pg-field-help mt-0 mb-5">' . h($help) . '</p>
                                        <div id="pg_submission_customer" data-pg-field="' . (int) $field['id'] . '" data-pg-failed="' . h(lang('The contacts could not be read. Try again.')) . '">' . $choices . '</div>
                                        <p class="pg-field-help mt-0 mb-0" id="pg_submission_customer_hint" role="status"' . ($typed ? ' hidden' : '') . '>' . h(lang('Type the customer\'s e-mail address to choose their contact here.')) . '</p>
                                        <noscript>' . pg_submission_customer_row('ask', lang('Show me the contacts of the address when I save'), '', false) . '</noscript>'
        . pg_submission_customer_script());
}

/**
 * Keeps the choices those of the typed address: another address is asked for
 * and nothing is chosen for it. The choices last drawn stay in the history
 * entry, so Back shows the form as it was saved.
 *
 * @return string HTML
 */
function pg_submission_customer_script()
{
    return '
                                        <script>
                                        (function () {
                                            var box = document.getElementById("pg_submission_customer");
                                            var hint = document.getElementById("pg_submission_customer_hint");
                                            var form = box.closest("form");
                                            var timer = 0, asked = 0;
                                            var typed = function () {
                                                var field = document.getElementById(box.getAttribute("data-pg-field"));
                                                return field ? field.value.trim() : "";
                                            };
                                            var shown = function () { return box.querySelector("[name=customer_address]").value; };
                                            var keep = function () {
                                                var one = box.querySelector("[name=customer]:checked"), group = box.querySelector("[name=customer_group]");
                                                try {
                                                    history.replaceState(Object.assign({}, history.state || {}, { pgCustomer: { html: box.innerHTML, choice: one ? one.value : "", group: group ? group.value : "" } }), "");
                                                } catch (e) {}
                                            };
                                            var tell = function (text) { hint.textContent = text; hint.hidden = (text === ""); };
                                            var start = hint.textContent;
                                            var ask = function () {
                                                var address = typed(), turn = ++asked;
                                                if (address === shown()) { tell(address === "" ? start : ""); return; }
                                                var data = new FormData();
                                                data.append("token", form.querySelector("[name=token]").value);
                                                data.append("page_id", form.querySelector("[name=page_id]").value);
                                                data.append("customer_choices", "1");
                                                data.append("address", address);
                                                fetch(form.getAttribute("action"), { method: "POST", body: data, credentials: "same-origin" })
                                                    .then(function (answer) { return answer.json(); })
                                                    .then(function (answer) {
                                                        if (turn !== asked) return;
                                                        box.innerHTML = answer.html;
                                                        tell(shown() === "" ? start : "");
                                                        keep();
                                                    })
                                                    .catch(function () { if (turn === asked) tell(box.getAttribute("data-pg-failed")); });
                                            };
                                            form.addEventListener("input", function (event) {
                                                if (event.target.id !== box.getAttribute("data-pg-field")) return;
                                                var none = box.querySelector("#customer_none");
                                                if (none && typed() !== shown()) none.checked = true;
                                                clearTimeout(timer);
                                                timer = setTimeout(ask, 400);
                                            });
                                            form.addEventListener("change", function (event) {
                                                if (event.target.id === box.getAttribute("data-pg-field")) { clearTimeout(timer); ask(); }
                                                if (event.target.id === "customer_group" && box.contains(event.target)) box.querySelector("#customer_new").checked = true;
                                                if (box.contains(event.target)) keep();
                                            });
                                            var entry = performance.getEntriesByType("navigation")[0], kept = (history.state || {}).pgCustomer;
                                            window.addEventListener("load", function () {
                                                if (kept && entry && entry.type === "back_forward") {
                                                    box.innerHTML = kept.html;
                                                    var one = box.querySelector("[name=customer][value=\"" + kept.choice + "\"]"), group = box.querySelector("[name=customer_group]");
                                                    if (one) one.checked = true;
                                                    if (group) group.value = kept.group;
                                                }
                                                // The browser may bring back a choice of a list that is gone.
                                                if (!box.querySelector("[name=customer]:checked")) box.querySelector("#customer_none").checked = true;
                                                keep();
                                                ask();
                                            });
                                        })();
                                        </script>';
}
