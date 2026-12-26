<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The contact form, shared by the create and the edit screens
 * (add_contact.php, edit_contact.php): the name and picture row, the work,
 * home, membership, notes, affiliate and contact group cards, the checks of
 * a posted contact, the column values it is saved with and the writes that
 * follow a save (same-address opt-in sync, group memberships, the affiliate
 * group offer key code). The screens keep what differs: the subscriber row,
 * the edit screen's toolbar, picture, connected account, Parasut field and
 * delete, the create screen's role-3 group check, the audit lines and the
 * activity log lines.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The folded parts of a card are the settings panes' fold rows.
if (!defined('PG_SETTINGS_ENTRY')) {
    define('PG_SETTINGS_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/settings/fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pasted_address.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_identity.php');

/**
 * The plain text columns a posted contact is saved with as they are posted.
 *
 * @return array
 */
function pg_contact_form_text_columns()
{
    return array(
        'salutation', 'first_name', 'last_name', 'suffix', 'nickname',
        'company', 'title', 'department', 'office_location',
        'business_address_1', 'business_address_2', 'business_city', 'business_state',
        'business_country', 'business_zip_code', 'business_phone', 'business_fax',
        'home_address_1', 'home_address_2', 'home_city', 'home_state',
        'home_country', 'home_zip_code', 'home_phone', 'home_fax', 'mobile_phone',
        'email_address', 'website', 'lead_source', 'description', 'member_id',
    );
}

/**
 * A posted value as a string; a missing field or one posted as an array is ''.
 *
 * @param array $post
 * @param string $name
 * @return string
 */
function pg_contact_form_posted($post, $name)
{
    return (isset($post[$name]) && is_scalar($post[$name])) ? (string) $post[$name] : '';
}

/**
 * A posted value for a number column, as text: a missing field, one posted
 * as an array, an empty box or an unticked box is '0'. The column stored 0
 * for '' anyway, but only with warning 1366 on every save.
 *
 * @param array $post
 * @param string $name
 * @return string
 */
function pg_contact_form_number_posted($post, $name)
{
    return (string) (int) pg_contact_form_posted($post, $name);
}

/**
 * The posted membership expiration date, trimmed, '' for every way "no end
 * date" is sent: an empty or a missing box, 0 or the zero date. Pure.
 *
 * @param array $post
 * @return string
 */
function pg_contact_form_expiration_posted($post)
{
    $text = trim(pg_contact_form_posted($post, 'expiration_date'));

    return preg_match('/^(0|0000-00-00( 00:00(:00)?)?)$/D', $text) ? '' : $text;
}

/**
 * The column values both screens save from a posted contact: the text
 * columns, the opt-in status, the expiration date, the tax fields (trimmed),
 * the picture (a file id, 0 when none, or an image URL, '' when none) and the
 * user who saved it.
 *
 * @param array $post
 * @param int|string $user_id
 * @return array  column => string value
 */
function pg_contact_form_columns($post, $user_id)
{
    $columns = array();

    foreach (pg_contact_form_text_columns() as $name) {
        $columns[$name] = pg_contact_form_posted($post, $name);
    }

    // An empty box is a lifetime membership (0000-00-00); a date that is no
    // date is refused before the save (pg_contact_form_refusal()).
    $expiration = pg_date_input_iso(pg_contact_form_posted($post, 'expiration_date'));
    $columns['expiration_date'] = ($expiration === '') ? '0000-00-00' : $expiration;
    $columns['tax_number'] = trim(pg_contact_form_posted($post, 'tax_number'));
    $columns['tax_office'] = trim(pg_contact_form_posted($post, 'tax_office'));
    $columns['opt_in'] = pg_contact_form_number_posted($post, 'opt_in');
    $columns['file_id'] = pg_contact_form_number_posted($post, 'file_id');
    $columns['image'] = pg_contact_form_posted($post, 'image_url');
    $columns['user'] = (string) $user_id;

    return $columns;
}

/**
 * Why a posted contact cannot be saved and the box it is marked on, array()
 * when it can: no name, company, e-mail address or phone (an empty contact
 * was created and announced to integrations as a new contact), a membership
 * expiration date that is no date (dotted, impossible or with a two-digit
 * year was stored as a lifetime membership or the year 0027), a negative
 * commission rate (its minus was dropped, so -7,5 was saved as 7.50) or one
 * above 100 (the column holds up to 999.99, which would credit the affiliate
 * more than the order is worth). A date or a rate nobody touched is not
 * checked. Pure.
 *
 * @param array $post
 * @param array $untouched pg_contact_form_untouched()'s columns
 * @return array  array('field' => box name, 'message' => text) or array()
 */
function pg_contact_form_refusal_at($post, $untouched = array())
{
    $identified = false;

    foreach (pg_contact_identity_fields() as $name) {
        if (trim(pg_contact_form_posted($post, $name)) !== '') {
            $identified = true;
            break;
        }
    }

    if (!$identified) {
        return array('field' => 'first_name', 'message' => pg_contact_identity_message());
    }

    $expiration = pg_contact_form_expiration_posted($post);

    if (($expiration !== '') && (pg_date_input_iso($expiration) === '') && !in_array('expiration_date', $untouched, true)) {
        return array('field' => 'expiration_date', 'message' => lang('The membership expiration date is not valid.'));
    }

    $rate = in_array('affiliate_commission_rate', $untouched, true) ? '' : trim(pg_contact_form_posted($post, 'affiliate_commission_rate'));

    if (strpos($rate, '-') === 0) {
        return array('field' => 'affiliate_commission_rate', 'message' => lang('The commission rate cannot be negative.'));
    }

    if (($rate !== '') && ((float) pg_parse_commission_rate($rate) > 100)) {
        return array('field' => 'affiliate_commission_rate', 'message' => lang('The commission rate cannot be more than 100.'));
    }

    return array();
}

/**
 * Why a posted contact cannot be saved, '' when it can
 * (pg_contact_form_refusal_at()). Pure.
 *
 * @param array $post
 * @return string
 */
function pg_contact_form_refusal($post)
{
    $refusal = pg_contact_form_refusal_at($post);

    return $refusal ? $refusal['message'] : '';
}

/**
 * The answer to "Opt-In Status" as Create Contact posts it, and as a refused
 * save draws it again: '1' agreed, '0' refused, '' not asked yet. A first
 * visit, a post without the field (a page opened while it was a switch, left
 * off) and anything else count as not asked, never as a refusal nobody gave;
 * the switch turned on posted the same '1'. Pure.
 *
 * @param array $post The post, or the fields of a refused save (pg_contact_form_sent_values())
 * @return string
 */
function pg_contact_form_new_opt_in($post)
{
    $answer = pg_contact_form_posted($post, 'opt_in');

    return in_array($answer, array('1', '0'), true) ? $answer : '';
}

/**
 * The "Opt-In Status" choice of Create Contact. Pure.
 *
 * @param string $answer pg_contact_form_new_opt_in()'s answer, the one chosen
 * @return string
 */
function pg_contact_form_new_opt_in_field($answer)
{
    $output = '';

    foreach (array(
        array('', 'opt_in_not_asked', lang('Not asked yet')),
        array('1', 'opt_in_agreed', lang('Has agreed')),
        array('0', 'opt_in_refused', lang('Has refused')),
    ) as list($value, $id, $label)) {
        $output .= '
                                                    <label class="pg-seg-item" for="' . $id . '"><input type="radio" class="visually-hidden" id="' . $id . '" name="opt_in" value="' . $value . '"' . (($answer === $value) ? ' checked="checked"' : '') . '>' . h($label) . '</label>';
    }

    return '
                                            <fieldset aria-describedby="opt_in_hint">
                                                <legend class="form-label pg-field-label">' . h(lang('Opt-In Status')) . '</legend>
                                                <div class="pg-seg pg-seg-wrap">' . $output . '
                                                </div>
                                                <div class="pg-field-help" id="opt_in_hint">' . h(lang('Choose "Has agreed" only for a person who agreed to receive commercial messages.')) . '</div>
                                            </fieldset>';
}

/**
 * Whether the address of a contact about to be created refused marketing
 * e-mail before: a contact on file opted out of it, or its last recorded
 * answer is a refusal, also one whose contact is gone. Ask it before the
 * INSERT.
 *
 * @param string $email_address
 * @return bool
 */
function pg_contact_form_address_refused($email_address)
{
    if ((string) $email_address === '') {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketing_refusal.php');

    return ((int) db_value("SELECT COUNT(*) FROM contacts WHERE (" . pg_email_address_sql('email_address', $email_address) . ") AND " . pg_contact_refused_sql()) > 0)
        || pg_marketing_refused_before($email_address, 'email', false);
}

/**
 * The opt-in columns Create Contact stores: the answer chosen, the mark where
 * nobody was asked, and a refusal for an address that refused before,
 * whatever was chosen.
 *
 * @param string    $answer          pg_contact_form_new_opt_in()
 * @param bool      $address_refused pg_contact_form_address_refused()
 * @param bool|null $ready           as pg_contact_opt_in_columns() takes it
 * @return array  column => '0' or '1'
 */
function pg_contact_form_new_opt_in_columns($answer, $address_refused, $ready = null)
{
    return $address_refused
        ? pg_contact_opt_in_columns(true, true, 0, $ready)
        : pg_contact_opt_in_columns($answer !== '', true, $answer, $ready);
}

/**
 * Right after the INSERT, before the contact is announced: a refusal a
 * contact on file holds reaches every contact of the address. A refusal
 * chosen on the screen is passed on by pg_contact_form_new_opt_in_pass_on().
 *
 * @param int    $contact_id
 * @param string $email_address
 * @param string $answer pg_contact_form_new_opt_in()
 * @return bool  whether a contact on file held one
 */
function pg_contact_form_new_opt_in_keep($contact_id, $email_address, $answer)
{
    if ($answer === '0') {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');

    // The new contact's own 0 is no refusal of a contact on file.
    return pg_email_keep_opt_out($contact_id, $email_address, false, false, false);
}

/**
 * Once the contact is announced: the answer chosen goes to the address's
 * other contacts and to the consent log, as a moved switch of Edit Contact
 * does. Where nobody was asked nothing is written, and where the address
 * refused before, only that refusal is kept in the log.
 *
 * @param int    $contact_id
 * @param string $email_address
 * @param string $answer          pg_contact_form_new_opt_in()
 * @param bool   $address_refused pg_contact_form_address_refused()
 * @param bool   $kept            pg_contact_form_new_opt_in_keep()
 * @return void
 */
function pg_contact_form_new_opt_in_pass_on($contact_id, $email_address, $answer, $address_refused, $kept)
{
    if (($answer === '0') || (($answer === '1') && !$address_refused)) {
        pg_contact_form_sync_opt_in($contact_id, $email_address, $answer);
    } elseif ($kept) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/consent_staff.php');
        pg_consent_log_staff((int) $contact_id, $email_address, false);
    }
}

/**
 * The fields a refused save of the form stored in the session
 * (add_fields_to_session()), array() until a save was refused.
 *
 * @param string $form The liveform name (add_contact, edit_contact)
 * @return array name => value
 */
function pg_contact_form_sent_values($form)
{
    $fields = $_SESSION['software']['liveforms'][$form][0] ?? array();

    if (!is_array($fields) || (($fields['__prefill'] ?? true) !== false)) {
        return array();
    }

    $values = array();

    foreach ($fields as $name => $field) {
        if (is_array($field) && array_key_exists('value', $field)) {
            $values[$name] = $field['value'];
        }
    }

    return $values;
}

/**
 * The box a refused save was marked on (pg_contact_form_refuse()), '' when
 * none.
 *
 * @param string $form The liveform name (add_contact, edit_contact)
 * @return string
 */
function pg_contact_form_error_field($form)
{
    foreach (($_SESSION['software']['liveforms'][$form][0] ?? array()) as $name => $field) {
        if (is_array($field) && !empty($field['error'])) {
            return (string) $name;
        }
    }

    return '';
}

/**
 * The form's markup with the refused box marked is-invalid, so the panel
 * puts the message under it and sets aria-invalid (backend.src.js,
 * pgInjectAriaAndRequiredMarkers()). A name that is no box of the form
 * (contact_groups) changes nothing. Pure.
 *
 * @param string $html  The form's markup
 * @param string $field The box's id, '' for none
 * @return string
 */
function pg_contact_form_mark_invalid($html, $field)
{
    if ($field === '') {
        return $html;
    }

    return preg_replace_callback('/<(input|select|textarea)\s[^>]*\bid="' . preg_quote($field, '/') . '"[^>]*>/', function ($match) {
        // A box inside a .pg-input wrapper has no class of its own: it gets
        // one, and the wrapper shows the mark through aria-invalid.
        if (!preg_match('/\sclass="/', $match[0])) {
            return preg_replace('/^<(input|select|textarea)\s/', '<$1 class="is-invalid" ', $match[0], 1);
        }

        return preg_replace('/\bclass="([^"]*)"/', 'class="$1 is-invalid"', $match[0], 1);
    }, $html, 1);
}

/**
 * The values the form is drawn with after a refused save: what was posted
 * over the stored contact (array() on the create screen). The text boxes
 * as typed, an unticked switch off, the picture as posted (file_id, else
 * image_url, else none); what the form does not post stays as stored.
 * Pure.
 *
 * @param array $stored The stored contact (raw values), array() for a new one
 * @param array $sent   pg_contact_form_sent_values(), array() when nothing was refused
 * @return array
 */
function pg_contact_form_redraw_values($stored, $sent)
{
    if (!$sent) {
        return $stored;
    }

    $values = $stored;
    $names = array_merge(pg_contact_form_text_columns(), array(
        'expiration_date', 'tax_number', 'tax_office', 'parasut_contact_id',
        'affiliate_name', 'affiliate_code', 'affiliate_commission_rate',
    ));

    foreach ($names as $name) {
        $values[$name] = pg_contact_form_posted($sent, $name);
    }

    $values['opt_in'] = pg_contact_form_number_posted($sent, 'opt_in');
    $values['affiliate_approved'] = pg_contact_form_number_posted($sent, 'affiliate_approved');
    $values['file_id'] = pg_contact_form_number_posted($sent, 'file_id');
    $values['image'] = pg_contact_form_posted($sent, 'image_url');

    return $values;
}

/**
 * The contact group switches after a refused save: each group the form
 * printed a switch for as posted, a group filled by rules as stored (it has
 * no switch). Pure.
 *
 * @param array $contact_groups Rows of pg_contact_form_groups()
 * @param array $stored         pg_contact_form_group_states(), array() for a new contact
 * @param array $sent           pg_contact_form_sent_values()
 * @return array group id => array('in' => bool, 'opt_in' => bool)
 */
function pg_contact_form_sent_group_states($contact_groups, $stored, $sent)
{
    if (!$sent) {
        return $stored;
    }

    $states = $stored;

    foreach ($contact_groups as $contact_group) {
        if (($contact_group['kind'] ?? 'static') === 'dynamic') {
            continue;
        }

        $id = (string) $contact_group['id'];
        $states[$id] = array(
            'in' => (pg_contact_form_posted($sent, 'contact_group_' . $id) === '1'),
            'opt_in' => (pg_contact_form_posted($sent, 'contact_group_opt_in_' . $id) === '1'),
        );
    }

    return $states;
}

/**
 * The edit screen's browser title, escaped: "Edit Contact : name", or
 * "Edit Contact" alone for a contact with no name, company or address.
 *
 * @param array $contact The stored contact
 * @return string
 */
function pg_contact_form_edit_title($contact)
{
    $name = pg_contact_heading_name($contact);

    return h(lang('Edit Contact')) . (($name !== '') ? ' : ' . h($name) : '');
}

/**
 * Whether a user with the user role (3) keeps the contact in at least one
 * group they may edit; the other roles always do. Create asked it, edit did
 * not: a role 3 user could uncheck every group and lose the contact.
 *
 * @param array    $user           the viewer (role)
 * @param array    $contact_groups list of array('id')
 * @param array    $post
 * @param callable $may_edit       group id => bool (validate_contact_group_access() for $user)
 * @param bool     $kept_by_rule   the contact stays in a group of theirs filled by
 *                                 rules (pg_contact_form_rule_group_kept()): the form
 *                                 has no switch for it and the save leaves it alone
 * @return bool
 */
function pg_contact_form_keeps_a_group($user, $contact_groups, $post, $may_edit, $kept_by_rule = false)
{
    if (((int) ($user['role'] ?? 0) != 3) || $kept_by_rule) {
        return true;
    }

    foreach ($contact_groups as $contact_group) {
        if ((pg_contact_form_posted($post, 'contact_group_' . $contact_group['id']) == '1') && call_user_func($may_edit, $contact_group['id'])) {
            return true;
        }
    }

    return false;
}

/**
 * Whether a stored contact stays in a group filled by rules that the user
 * may edit. Such a group has no switch on the form and no save takes the
 * contact out of it, so a user with the user role keeps reaching the
 * contact through it. Pure.
 *
 * @param array    $user      the viewer (role)
 * @param array    $group_ids the contact's groups filled by rules (pg_contact_form_rule_group_ids())
 * @param callable $may_edit  group id => bool (validate_contact_group_access() for $user)
 * @return bool
 */
function pg_contact_form_rule_group_kept($user, array $group_ids, $may_edit)
{
    foreach ($group_ids as $group_id) {
        if (call_user_func($may_edit, $group_id)) {
            return true;
        }
    }

    return false;
}

/**
 * The ids of the groups filled by rules a stored contact is in; none for a
 * new contact or before the rules exist.
 *
 * @param int $contact_id 0 for a new contact
 * @return array
 */
function pg_contact_form_rule_group_ids($contact_id)
{
    if (((int) $contact_id < 1) || !pg_audience_ready()) {
        return array();
    }

    return (array) db_values(
        "SELECT contacts_contact_groups_xref.contact_group_id
        FROM contacts_contact_groups_xref
        INNER JOIN contact_groups ON contact_groups.id = contacts_contact_groups_xref.contact_group_id
        WHERE (contacts_contact_groups_xref.contact_id = '" . (int) $contact_id . "') AND (contact_groups.kind = 'dynamic')");
}

/**
 * The affiliate column values of a posted contact; the code is the one
 * pg_contact_form_affiliate_code() settled on.
 *
 * @param array $post
 * @param string $affiliate_code
 * @return array  column => string value
 */
function pg_contact_form_affiliate_columns($post, $affiliate_code)
{
    return array(
        'affiliate_approved' => pg_contact_form_number_posted($post, 'affiliate_approved'),
        'affiliate_name' => pg_contact_form_posted($post, 'affiliate_name'),
        'affiliate_code' => (string) $affiliate_code,
        'affiliate_commission_rate' => pg_contact_form_commission_rate_posted($post),
    );
}

/**
 * The posted commission rate as the decimal(5,2) column stores it: "8,25"
 * and "8.25" are both 8.25 (pg_parse_commission_rate(), as the importer and
 * Site Settings read it), so a comma is not dropped into 825 or cut to 8.
 * A blank box is 0, which the contact reads as the default rate; a bound ''
 * stored the same 0 with warning 1366.
 *
 * @param array $post
 * @return string
 */
function pg_contact_form_commission_rate_posted($post)
{
    $raw = trim(pg_contact_form_posted($post, 'affiliate_commission_rate'));

    return ($raw === '') ? '0' : pg_parse_commission_rate($raw);
}

/**
 * A value of the record the form is filled from, escaped for an attribute;
 * '' on the create screen, which passes no record.
 *
 * @param array $values
 * @param string $name
 * @return string
 */
function pg_contact_form_value($values, $name)
{
    return h((string) ($values[$name] ?? ''));
}

/**
 * The commission rate the affiliate card shows: a stored 0 is shown blank,
 * as "leave blank for default".
 *
 * @param mixed $rate
 * @return string
 */
function pg_contact_form_commission_rate_value($rate)
{
    if (($rate === null) || ($rate === '') || ((float) $rate == 0)) {
        return '';
    }

    return (string) $rate;
}

/**
 * The e-mail mask of the address box, '' for a value that is no address: the
 * mask would take its spaces out while the page loads, and the save would
 * read that as a change.
 *
 * @param mixed $email_address
 * @return string
 */
function pg_contact_form_email_mask($email_address)
{
    $email_address = trim((string) $email_address);

    return (($email_address === '') || validate_email_address($email_address)) ? ' data-inputmask-alias="email"' : '';
}

/**
 * One folded part of a card (pg_settings_fold_row(), the Design examples'
 * Advanced fold): open when one of its fields holds a value, so nothing
 * stored, and no box a refused save marked, stays out of sight.
 *
 * @param string $key   The part's key
 * @param string $name  Its name
 * @param string $icon  A bi- icon class
 * @param string $line  The one line under the name
 * @param bool   $open
 * @param string $html  The fields
 * @param array|null $pill words and a tone class beside the line, or null
 * @return string
 */
function pg_contact_form_fold($key, $name, $icon, $line, $open, $html, $pill = null)
{
    return '
                                    <div class="pg-set-fold mt-5">' . pg_settings_fold_row(array(
                                        'key' => 'contact-' . $key,
                                        'name' => $name,
                                        'icon' => $icon,
                                        'tone' => '',
                                        'line' => $line,
                                        'pill' => $pill,
                                        'html' => '<div class="row">' . $html . '</div>',
                                    ), $open) . '
                                    </div>';
}

/**
 * Whether any of the named values is filled in. Pure.
 *
 * @param array $values
 * @param array $names
 * @return bool
 */
function pg_contact_form_any_filled($values, $names)
{
    foreach ($names as $name) {
        if (trim((string) ($values[$name] ?? '')) !== '') {
            return true;
        }
    }

    return false;
}

/**
 * The fold's line: the filled values of its fields, else what it holds.
 * Pure.
 *
 * @param array  $values
 * @param array  $names
 * @param string $empty  The line when none is filled
 * @return string
 */
function pg_contact_form_fold_line($values, $names, $empty)
{
    $filled = array();

    foreach ($names as $name) {
        $value = trim((string) ($values[$name] ?? ''));

        if ($value !== '') {
            $filled[] = $value;
        }
    }

    return $filled ? implode(', ', $filled) : $empty;
}

/**
 * The first card of the form column: the name and the ways to reach the
 * contact. First and last name, the screen's e-mail box with its opt-in
 * switch, the mobile phone; the salutation, suffix and nickname, which few
 * fill in, folded.
 *
 * @param array  $values     The stored contact (raw values), array() for a new one
 * @param string $reach_html The screen's e-mail and opt-in columns
 * @return string
 */
function pg_contact_form_name_card($values, $reach_html)
{
    $more = array('salutation' => lang('Salutation'), 'suffix' => lang('Suffix'), 'nickname' => lang('Nickname'));
    $output_more = '';

    foreach ($more as $name => $label) {
        $output_more .= pg_contact_form_text_field($values, $name, $label, 50, '', 'col-12 md:col-4');
    }

    return '
                            <div class="card pg-card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Name and contact details') . '</h2>
                                <div class="card-body">
                                    <div class="row">' .
                                        pg_contact_form_text_field($values, 'first_name', lang('First Name'), 50, '', 'col-12 md:col-6') .
                                        pg_contact_form_text_field($values, 'last_name', lang('Last Name'), 50, '', 'col-12 md:col-6') .
                                        pg_contact_form_text_field($values, 'mobile_phone', lang('Mobile Phone'), 50, 'tel', 'col-12 md:col-6') . '
                                        ' . $reach_html . '
                                    </div>' .
                                    pg_contact_form_fold('name', lang('More name fields'), 'bi-person-vcard', pg_contact_form_fold_line($values, array_keys($more), lang('Salutation, suffix, nickname')), pg_contact_form_any_filled($values, array_keys($more)), $output_more) . '
                                </div>
                            </div>';
}

/**
 * What the picture card knows of a contact's photo. Pure: the caller reads
 * the files row (pg_contact_form_photo()).
 *
 * A file id with its files row is a file, drawn from the site with the
 * change stamp and its facts printed for the tile's menu; a file id whose
 * row was deleted in the File Manager is gone: the letters are drawn and
 * the id is posted again, so a Save changes nothing
 * (ui/deleted-picture-fallback.md); with no file id, contacts.image (an
 * Unsplash pick's address, a bare name on older rows) is an address.
 *
 * @param array      $values   the contact's raw values (file_id, image)
 * @param array|null $row      the files row of file_id (id, name, folder,
 *                             type, size, image_width, image_height,
 *                             optimized, timestamp), null when there is none
 * @param bool       $may_edit the person may change the file (the File
 *                             Manager's rule), so the menu offers its file
 *                             actions
 * @param string     $base     the site's root address
 * @return array state ('file', 'address', 'gone' or 'none'), file_id,
 *               image, name, src, facts (id, folder, width, height, bytes,
 *               type, optimized, edit)
 */
function pg_contact_form_photo_facts($values, $row, $may_edit, $base)
{
    $file_id = (int) ($values['file_id'] ?? 0);
    $image = (string) ($values['image'] ?? '');
    $row = (is_array($row) && ((string) ($row['name'] ?? '') !== '')) ? $row : null;
    $photo = array('state' => 'none', 'file_id' => $file_id, 'image' => '', 'name' => '', 'src' => '', 'facts' => array());

    if ($file_id > 0) {
        if (!$row) {
            $photo['state'] = 'gone';

            return $photo;
        }

        $name = (string) $row['name'];

        $photo['state'] = 'file';
        $photo['name'] = $name;
        $photo['src'] = pg_file_stamped_address($base, encode_url_path($name), $row['timestamp'] ?? 0);
        $photo['facts'] = array(
            'id'        => (int) $row['id'],
            'folder'    => (int) ($row['folder'] ?? 0),
            'width'     => (int) ($row['image_width'] ?? 0),
            'height'    => (int) ($row['image_height'] ?? 0),
            'bytes'     => (int) ($row['size'] ?? 0),
            'type'      => strtolower((string) (($row['type'] ?? '') !== '' ? $row['type'] : pathinfo($name, PATHINFO_EXTENSION))),
            'optimized' => !empty($row['optimized']),
            'edit'      => (bool) $may_edit);

        return $photo;
    }

    if ($image !== '') {
        $photo['state'] = 'address';
        $photo['image'] = $image;
        $photo['name'] = $image;
        $photo['src'] = pg_contact_image_address($image, $base);
    }

    return $photo;
}

/**
 * A contact's photo as the picture card draws it: the files row of its
 * file id read once (a size not measured yet is measured once), the edit
 * right the File Manager's (edit rights on the folder, Designer for a
 * design file); the picture_file endpoint checks it again.
 *
 * @param array $values the contact's raw values (file_id, image)
 * @return array pg_contact_form_photo_facts()
 */
function pg_contact_form_photo($values)
{
    $file_id = (int) ($values['file_id'] ?? 0);
    $row = null;

    if ($file_id > 0) {
        $result = db_q('SELECT id, name, folder, type, size, design, image_width, image_height, optimized, timestamp FROM files WHERE id = ?', array($file_id));
        $row = $result ? mysqli_fetch_assoc($result) : null;

        if ($row && !(int) $row['image_width'] && function_exists('pg_file_image_dimensions') && in_array(strtolower((string) $row['type']), array('jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'), true)) {
            list($row['image_width'], $row['image_height']) = pg_file_image_dimensions(array('id' => $row['id'], 'name' => $row['name'], 'type' => $row['type'], 'image_width' => null, 'image_height' => null));
        }
    }

    $may_edit = $row
        && check_edit_access($row['folder'])
        && (empty($row['design']) || (defined('USER_ROLE') && ((int) USER_ROLE <= 1)));

    return pg_contact_form_photo_facts($values, $row, $may_edit, PATH);
}

/**
 * The contact photo's one picture tile (the "picture tiles" recipe of
 * backend.src.css, as pgPicsTile() draws a pick in backend.src.js): the
 * picture whole in the square, the menu's dots and Remove at its top right,
 * "Address" at its foot for a picture kept as its address. No grip and no
 * cover: there is one picture and no order. It posts what the save reads:
 * file_id, and image_url for an address. A gone file posts its id alone
 * and draws no tile. Pure.
 *
 * @param array $photo pg_contact_form_photo_facts()
 * @return string
 */
function pg_contact_form_photo_tile($photo)
{
    $state = (string) ($photo['state'] ?? 'none');

    if ($state === 'gone') {
        return '<input type="hidden" name="file_id" value="' . (int) $photo['file_id'] . '" />';
    }

    if (($state !== 'file') && ($state !== 'address')) {
        return '';
    }

    $facts = (array) ($photo['facts'] ?? array());
    $name = (string) $photo['name'];
    $attributes = ' data-pg-state="' . $state . '"';

    foreach (array('id' => 'id', 'folder' => 'folder', 'width' => 'w', 'height' => 'h', 'bytes' => 'bytes') as $key => $attribute) {
        if (!empty($facts[$key])) {
            $attributes .= ' data-pg-' . $attribute . '="' . (int) $facts[$key] . '"';
        }
    }

    if (!empty($facts['type']) && preg_match('/^[a-z0-9]+$/', (string) $facts['type'])) {
        $attributes .= ' data-pg-type="' . $facts['type'] . '"';
    }

    if (!empty($facts['optimized'])) {
        $attributes .= ' data-pg-opt="1"';
    }

    if (!empty($facts['edit'])) {
        $attributes .= ' data-pg-edit="1"';
    }

    $inputs = ($state === 'file')
        ? '<input type="hidden" name="file_id" value="' . (int) $facts['id'] . '" />'
        : '<input type="hidden" name="file_id" value="0" /><input type="hidden" name="image_url" value="' . h($photo['image']) . '" />';

    $marks = ($state === 'address')
        ? '<span class="pg-pic-mark pg-pic-mark-address"><i class="bi bi-link-45deg" aria-hidden="true"></i>' . h(lang('Address')) . '</span>'
        : '';

    return
        '<div class="item pg-pic" data-pg-name="' . h($name) . '"' . $attributes . '>'
        . $inputs
        . '<img class="pg-pic-img" src="' . h($photo['src']) . '" data-pg-full="' . h($photo['src']) . '" data-pg-thumb="' . h($photo['src']) . '" alt="" draggable="false" loading="lazy" />'
        . '<span class="pg-pic-tools pg-pic-tools-end">'
        . '<button type="button" class="pg-pic-tool pg-pic-menu" aria-haspopup="menu" aria-expanded="false" aria-label="' . h(lang('Picture menu')) . '" title="' . h(lang('Picture menu')) . '"><i class="bi bi-three-dots" aria-hidden="true"></i></button>'
        . '<button type="button" class="pg-pic-tool pg-pic-remove" aria-label="' . h(lang('Remove')) . '" title="' . h(lang('Remove')) . '"><i class="bi bi-x-lg" aria-hidden="true"></i></button></span>'
        . '<span class="pg-pic-marks">' . $marks . '</span>'
        . '</div>';
}

/**
 * The words the contact photo's script says (pg_contact_photo.js): the
 * picture's menu (pg_pics_menu.js, 'pic_menu_' and its own key) and the
 * line under the tile.
 *
 * @return array
 */
function pg_contact_form_photo_labels()
{
    return array(
        'pic_menu_menu'         => lang('Picture menu'),
        'pic_menu_px'           => lang('{w} × {h} px'),
        'pic_menu_gone'         => lang('File is gone'),
        'pic_menu_address'      => lang('Address'),
        'pic_menu_view'         => lang('View'),
        'pic_menu_replace'      => lang('Replace…'),
        'pic_menu_files'        => lang('Show in File Manager'),
        'pic_menu_remove'       => lang('Remove'),
        'pic_menu_edit'         => lang('Edit in Artifact Canvas'),
        'pic_menu_optimize'     => lang('Optimize'),
        'pic_menu_not_yet'      => lang('not yet'),
        'pic_menu_optimized'    => lang('Optimized'),
        'pic_menu_rotate_left'  => lang('Rotate left'),
        'pic_menu_rotate_right' => lang('Rotate right'),
        'Undo'                  => lang('Undo'),
        'pics_removed'          => lang('{file} removed from this contact.'),
        'pics_removed_kept'     => lang('The file stays in the File Manager.'),
        'pics_put_back'         => lang('{file} put back.'),
        'pics_replaced'         => lang('{file} replaced.'),
        'pics_optimizing'       => lang('Working on {file}…'),
        'pics_optimized'        => lang('{file} optimized.'),
        'pics_scaled'           => lang('{file} scaled down to {w} × {h} px.'),
        'pics_as_small'         => lang('{file} is already as small as we can make it.'),
        'pics_turned_left'      => lang('{file} turned left.'),
        'pics_turned_right'     => lang('{file} turned right.'),
        'pics_bytes'            => lang('{before} → {after}'),
        'pics_failed'           => lang('Sorry, we could not accept your request.'),
        'no_picker'             => lang('The picker is not loaded on this screen.'));
}

/**
 * The picture card of the status column: the contact's one photo on a
 * picture tile with its menu (View, Replace, Remove, the file actions), or
 * a dashed tile that opens the picker, holding the contact's letters on
 * the edit screen. One line under the tile says what the last action did,
 * with Undo after Remove. pg_contact_photo.js drives it.
 *
 * Both screens post the picture under file_id (and an Unsplash photo's
 * address under image_url), the names the save reads; a removed photo
 * posts neither, so the contact is saved without one.
 *
 * @param array      $values the contact's raw values (file_id, image), array() for none
 * @param string     $avatar the letters drawn in the empty tile, '' for the plus
 * @param array|null $photo  pg_contact_form_photo_facts(); null reads it
 * @return string
 */
function pg_contact_form_picture_card($values, $avatar = '', $photo = null)
{
    $photo = is_array($photo) ? $photo : pg_contact_form_photo((array) $values);
    $tile = pg_contact_form_photo_tile($photo);
    $empty = !in_array($photo['state'] ?? 'none', array('file', 'address'), true);

    $empty_mark = ($avatar !== '')
        ? $avatar
        : '<span class="pg-pic-add-icon" aria-hidden="true"><i class="bi bi-plus-lg"></i></span>';

    // The picker, the picture viewer and the menu come with the card; each
    // is printed once per request.
    return pg_editor_bridge_script()
        . (function_exists('_pg_lightbox_assets_once') ? _pg_lightbox_assets_once() : '') . '
                                <section class="card pg-card mb-7 pg-pics pg-pics-single' . ($empty ? ' is-none' : '') . '" id="pg_contact_photo" aria-labelledby="pg_contact_photo_title" data-pg-labels="' . h(encode_json(pg_contact_form_photo_labels())) . '">
                                    <div class="card-body">
                                        <div class="pg-pics-head">
                                            <h2 class="pg-title-section" id="pg_contact_photo_title">' . h(lang('Picture')) . '</h2>
                                        </div>
                                        <div id="software_image_picker_container" class="pg-pics-one">' . $tile . '</div>
                                        <button type="button" class="pg-pic pg-pic-add pg-pics-one-add" data-pg-contact-photo-choose>' . $empty_mark . '<span>' . h(lang('Choose from Files')) . '</span></button>
                                        <p class="pg-pics-foot" id="pg_contact_photo_foot" aria-live="polite"></p>
                                    </div>
                                </section>
                                <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_pics_menu.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_pics_menu.js') . '" defer></script>
                                <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_contact_photo.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_contact_photo.js') . '" defer></script>';
}

/**
 * The edit screen layout (ui/edit-screen-wide-layout.md): the form column
 * with the cards the operator fills, the status column whose box sticks
 * below the 50px top bar, and the sticky save bar. Below lg the status
 * column follows the form column, so the name fields stay first on a phone.
 *
 * @param string $form_html    The form column's cards
 * @param string $status_html  The status column's cards
 * @param string $buttons_html The save bar's buttons
 * @return string
 */
function pg_contact_form_layout($form_html, $status_html, $buttons_html)
{
    return '
                    <div class="row">
                        <div class="col-12 lg:col-8 2xl:col-9 order-1">' . $form_html . '
                        </div>
                        <div class="col-12 lg:col-4 2xl:col-3 order-2">
                            <!-- 3.3rem: the fixed control panel header covers the top of the window. -->
                            <div class="position-sticky" style="top:3.3rem;">' . $status_html . '
                            </div>
                        </div>
                        <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                            <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                                <div class="container">
                                    <div class="btn-group flex-wrap justify-content-center">' . $buttons_html . '
                                    </div>
                                </div>
                            </nav>
                        </div>
                    </div>';
}

/**
 * The attributes that open the right phone keyboard on a text box: 'tel'
 * opens the telephone keypad, 'url' the web address keyboard without
 * capitalising or spellchecking. The box stays type="text" because phone
 * values carry spaces, + and parentheses and a bare www.example.com is a
 * valid website.
 *
 * @param string $keyboard 'tel', 'url' or '' for the default keyboard
 * @return string
 */
function pg_contact_form_keyboard_attributes($keyboard)
{
    if ($keyboard === 'tel') {
        return ' inputmode="tel"';
    }

    if ($keyboard === 'url') {
        return ' inputmode="url" spellcheck="false" autocapitalize="off"';
    }

    return '';
}

/**
 * One text field of the work and home cards.
 *
 * @param array $values
 * @param string $name
 * @param string $label
 * @param int $maxlength
 * @param string $keyboard Phone keyboard (pg_contact_form_keyboard_attributes())
 * @param string $column   The column classes: the whole row for a name, a
 *                         text or a web address, 3 for a city, state, zip
 *                         or country (one row of quarters), 4 for a code or
 *                         a phone (ui/look-field-widths.md)
 * @return string
 */
function pg_contact_form_text_field($values, $name, $label, $maxlength, $keyboard = '', $column = 'col-12')
{
    $call = in_array($name, array('mobile_phone', 'business_phone', 'home_phone'), true) ? pg_phone_call_address($values[$name] ?? '') : '';

    // A stored number is called from its own box, as the e-mail box writes
    // to its address.
    if ($call !== '') {
        return '
                                        <div class="' . $column . ' my-3">
                                            <label for="' . $name . '" class="form-label pg-field-label">' . $label . '</label>
                                            <span class="pg-input">
                                                <input value="' . pg_contact_form_value($values, $name) . '" type="text" name="' . $name . '" id="' . $name . '" maxlength="' . (int) $maxlength . '"' . pg_contact_form_keyboard_attributes($keyboard) . ' />
                                                <a class="pg-icon-button pg-icon-button-sm" href="' . h($call) . '" aria-label="' . h(lang('Call this number')) . '"><span class="bi bi-telephone" aria-hidden="true"></span></a>
                                            </span>
                                        </div>';
    }

    return '
                                        <div class="' . $column . ' my-3">
                                            <label for="' . $name . '" class="form-label pg-field-label">' . $label . '</label>
                                            <input value="' . pg_contact_form_value($values, $name) . '" type="text" name="' . $name . '" id="' . $name . '" class="pg-input" maxlength="' . (int) $maxlength . '"' . pg_contact_form_keyboard_attributes($keyboard) . ' />
                                        </div>';
}

/**
 * The address of the home or the work group: two address lines the whole
 * row, then city, state, zip code and country two by two on a phone, in
 * one row of quarters from md up, two by two again from xl where the group
 * takes half the card. The labels do not repeat the group's name.
 *
 * @param array  $values The stored contact (raw values), array() for a new one
 * @param string $kind   'home' or 'business', the columns' prefix
 * @return string
 */
function pg_contact_form_address_fields($values, $kind)
{
    $quarter = 'col-6 md:col-3 xl:col-6';

    return
        pg_contact_form_text_field($values, $kind . '_address_1', lang('Address 1'), pg_address_line_length()) .
        pg_contact_form_text_field($values, $kind . '_address_2', lang('Address 2'), pg_address_line_length()) .
        pg_contact_form_text_field($values, $kind . '_city', lang('City'), 50, '', $quarter) .
        pg_contact_form_text_field($values, $kind . '_state', lang('State'), 50, '', $quarter) .
        pg_contact_form_text_field($values, $kind . '_zip_code', lang('Zip Code'), 10, '', $quarter) .
        pg_contact_form_text_field($values, $kind . '_country', lang('Country'), 50, '', $quarter);
}

/**
 * The lead source field: a select of the referral sources with an empty
 * choice; a stored value outside the list stays as its own selected choice
 * (pg_contact_lead_source_options()).
 *
 * @param array $values  The stored contact (raw values), array() for a new one
 * @param array $sources Rows of name and code (pg_referral_sources())
 * @return string
 */
function pg_contact_form_lead_source_field($values, $sources)
{
    $current = (string) ($values['lead_source'] ?? '');
    $options = '';
    $hint = '';

    foreach (pg_contact_lead_source_options($sources, $current) as $option) {
        $options .= '<option value="' . h($option['value']) . '"' . (($option['value'] === $current) ? ' selected="selected"' : '') . '>' . h($option['label']) . '</option>';

        if ($option['kept']) {
            $hint = '<div class="form-text pg-field-help">' . lang('The stored value is not one of the referral sources; it is kept until another one is chosen.') . '</div>';
        }
    }

    return '<div class="col-12 pg-field-span-6 my-5">
                                            <label for="lead_source" class="form-label pg-field-label">' . lang('Lead Source') . '</label>
                                            <select name="lead_source" id="lead_source" class="pg-input">' . $options . '</select>' . $hint . '
                                        </div>';
}

/**
 * The work, home, contact group, notes and membership cards.
 *
 * Home and work are one card with a group each, side by side on a wide
 * screen, home first as most contacts are people: the address and the
 * phone, and for work the company, job title and tax fields. The home fax
 * is a fold of its own; the work fax, department, office location, website
 * and what the screen adds ($work_extra) are folded together. A fold that
 * holds a value opens by itself. The groups are a list that can
 * be searched (pg_contact_form_groups_card()). Membership and the affiliate
 * fields, which few contacts have, are folded in the last card.
 *
 * @param array $values      The stored contact (raw values), array() for a new one
 * @param string $work_extra Columns added to the work group's folded fields
 * @param string $groups_html The contact group cells (pg_contact_form_group_cells())
 * @param array|null $sources Referral sources (pg_referral_sources()), read when null
 * @param string $store_country ISO code of the seller (pg_erp_store_country())
 * @param string $under_addresses A card of the screen's own under Home and work
 * @return string
 */
function pg_contact_form_detail_cards($values, $work_extra, $groups_html, $sources = null, $store_country = '', $under_addresses = '')
{
    $sources = ($sources === null) ? pg_referral_sources() : $sources;
    // A Turkish store's card asks a VKN or TCKN; elsewhere an EU VAT id with
    // its letters has to fit (contacts.tax_number is VARCHAR(20)).
    $store_country = strtoupper((string) $store_country);

    if ($store_country === 'TR') {
        $tax_number_hint = lang('11-digit TCKN for individuals, 10-digit VKN for companies.');
    } elseif (($store_country === '') || pg_vat_eu_member($store_country)) {
        $tax_number_hint = lang('An EU VAT id with its country prefix, for example DE123456789.');
    } else {
        // An EU VAT id decides nothing in a store outside the EU.
        $tax_number_hint = lang('Printed on the customer\'s invoices.');
    }

    $output_work =
        pg_contact_form_text_field($values, 'company', lang('Company'), 50, '', 'col-12 md:col-6') .
        pg_contact_form_text_field($values, 'title', lang('Job Title'), 50, '', 'col-12 md:col-6') .
        pg_contact_form_address_fields($values, 'business') .
        pg_contact_form_text_field($values, 'business_phone', lang('Phone'), 50, 'tel', 'col-12 md:col-6') . '
                                                <div class="col-12 md:col-6 my-3">
                                                    <label for="tax_number" class="form-label pg-field-label">' . h(pg_vat_tax_number_label($store_country)) . '</label>
                                                    <input value="' . pg_contact_form_value($values, 'tax_number') . '" type="text" name="tax_number" id="tax_number" class="pg-input" maxlength="' . pg_vat_tax_number_width($store_country) . '"' . (($store_country === 'TR') ? ' inputmode="numeric"' : '') . ' aria-describedby="tax_number_hint" />
                                                    <div class="pg-field-help" id="tax_number_hint">' . h($tax_number_hint) . '</div>
                                                </div>
                                                <div class="col-12 md:col-6 my-3">
                                                    <label for="tax_office" class="form-label pg-field-label">' . lang('Tax Office') . '</label>
                                                    <input value="' . pg_contact_form_value($values, 'tax_office') . '" type="text" name="tax_office" id="tax_office" class="pg-input" maxlength="100" />
                                                </div>';

    // The fax, which few contacts have, folds with the work group's other
    // rarely filled fields; at home it is a fold of its own.
    $more_work = array('department', 'office_location', 'website', 'business_fax');
    $output_more_work =
        pg_contact_form_text_field($values, 'department', lang('Department'), 50) .
        pg_contact_form_text_field($values, 'office_location', lang('Office Location'), 50) .
        pg_contact_form_text_field($values, 'website', lang('Website'), 255, 'url') .
        pg_contact_form_text_field($values, 'business_fax', lang('Fax'), 50, 'tel', 'col-12 pg-field-span-6') .
        $work_extra;

    $output_home =
        pg_contact_form_address_fields($values, 'home') .
        pg_contact_form_text_field($values, 'home_phone', lang('Phone'), 50, 'tel', 'col-12 md:col-6');

    return '
                            <div class="card pg-card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Home and work') . '</h2>
                                <div class="card-body">
                                    <div class="row gx-7">
                                        <section class="col-12 xl:col-6" aria-labelledby="contact_home_label">
                                            <h3 class="pg-group-label" id="contact_home_label">' . lang('Home') . '</h3>
                                            <div class="row">' . $output_home . '
                                            </div>' .
                                            pg_contact_form_fold('home-fax', lang('Fax'), 'bi-printer', pg_contact_form_fold_line($values, array('home_fax'), lang('No fax number')), pg_contact_form_any_filled($values, array('home_fax')), pg_contact_form_text_field($values, 'home_fax', lang('Fax'), 50, 'tel', 'col-12 pg-field-span-6')) . '
                                        </section>
                                        <section class="col-12 xl:col-6 mt-7 xl:mt-0" aria-labelledby="contact_work_label">
                                            <h3 class="pg-group-label" id="contact_work_label">' . lang('Work') . '</h3>
                                            <div class="row">' . $output_work . '
                                            </div>' .
                                            pg_contact_form_fold('work', lang('More work fields'), 'bi-briefcase', pg_contact_form_fold_line($values, $more_work, lang('Department, office location, website, fax')), pg_contact_form_any_filled($values, $more_work), $output_more_work) . '
                                        </section>
                                    </div>
                                </div>
                            </div>' . $under_addresses . '
                            ' . pg_contact_form_groups_card($groups_html) . '
                            <div class="card pg-card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Additional Notes') . '</h2>
                                <div class="card-body">
                                    <div class="row">
                                        ' . pg_contact_form_lead_source_field($values, $sources) . '
                                        <div class="col-12 my-3">
                                            <label for="description" class="form-label pg-field-label">' . lang('Description') . '</label>
                                            <textarea name="description" id="description" class="pg-input" rows="6">' . pg_contact_form_value($values, 'description') . '</textarea>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            ' . pg_contact_form_more_card($values);
}

/**
 * The contact groups card: a search box over the groups, a line that counts
 * the chosen ones, the groups as one list (pg_contact_groups.js filters and
 * counts it). The search box has no name, so nothing new is posted.
 *
 * @param string $groups_html The contact group cells (pg_contact_form_group_cells())
 * @return string
 */
function pg_contact_form_groups_card($groups_html)
{
    return '
                            <section class="card pg-card mb-7" id="contact_groups_card" aria-labelledby="contact_groups_title" data-pg-contact-groups data-pg-count-text="' . h(lang('{var:1} of {var:2} chosen')) . '">
                                <div class="card-header bg-reset border-0 d-flex flex-wrap align-items-center gap-3">
                                    <h2 class="pg-title-section m-0 me-auto" id="contact_groups_title">' . lang('Contact Groups & Subscriptions') . '</h2>
                                    <span class="pg-text-meta" data-pg-contact-groups-count aria-live="polite"></span>
                                </div>
                                <div class="card-body pt-0">
                                    <label class="pg-input pg-input-sm mb-3"><i class="bi bi-search" aria-hidden="true"></i><input type="search" id="contact_groups_search" placeholder="' . h(lang('Search groups')) . '" aria-label="' . h(lang('Search groups')) . '" aria-controls="contact_groups_list" autocomplete="off"></label>
                                    <div class="row" id="contact_groups_list">
                                        ' . $groups_html . '
                                    </div>
                                    <p class="pg-text-meta my-3" data-pg-contact-groups-none hidden>' . lang('No group matches the search.') . '</p>
                                </div>
                            </section>
                            <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_contact_groups.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_contact_groups.js') . '" defer></script>';
}

/**
 * The Membership Access row's line and pill: the member id, and when the
 * expiration date has passed, the date it ended with an Ended pill. The
 * date is read as the form shows it (the site's format, or as typed after a
 * refused save); the last day still counts (pg_membership_ended()). Pure
 * but for lang().
 *
 * @param array  $values the form's values (member_id, expiration_date)
 * @param string $today  the site's date, Y-m-d
 * @return array line, pill (array words, tone class; or null)
 */
function pg_contact_form_membership_state($values, $today)
{
    $member_id = trim((string) ($values['member_id'] ?? ''));

    if ($member_id === '') {
        return array('line' => lang('No membership'), 'pill' => null);
    }

    $shown = trim((string) ($values['expiration_date'] ?? ''));

    if (pg_membership_ended($shown, $today)) {
        return array(
            'line' => lang(array('string' => '{var:1}, ended on {var:2}', 'vars' => array($member_id, $shown))),
            'pill' => array(lang('Ended'), 'pg-tone-amber'));
    }

    return array('line' => $member_id, 'pill' => null);
}

/**
 * The last card: membership access and, while the affiliate program is on,
 * the affiliate fields, each folded under one line of its state.
 *
 * @param array $values The stored contact (raw values), array() for a new one
 * @return string
 */
function pg_contact_form_more_card($values)
{
    $membership = array('member_id', 'expiration_date');

    $state = pg_contact_form_membership_state($values, date('Y-m-d'));

    $output = pg_contact_form_fold('membership', lang('Membership Access'), 'bi-person-badge', $state['line'], pg_contact_form_any_filled($values, $membership), '
                                        <div class="col-12 md:col-6 my-3">
                                            <label for="member_id" class="form-label pg-field-label">' . h(MEMBER_ID_LABEL) . '</label>
                                            <input value="' . pg_contact_form_value($values, 'member_id') . '" type="text" name="member_id" id="member_id" class="pg-input" maxlength="50" aria-describedby="member_id_hint" />
                                            <div class="pg-field-help" id="member_id_hint">' . lang('leave blank for no membership') . '</div>
                                        </div>
                                        <div class="col-12 md:col-6 my-3">
                                            <label for="expiration_date" class="form-label pg-field-label">' . lang('Membership Expiration Date') . '</label>
                                            <input value="' . pg_contact_form_value($values, 'expiration_date') . '" type="text" name="expiration_date" id="expiration_date" class="pg-input" data-pg-date aria-describedby="expiration_date_hint" />
                                            <div class="pg-field-help" id="expiration_date_hint">' . lang('leave blank for lifetime membership') . '</div>
                                            ' . get_date_picker_format() . pg_fields_script() . '
                                        </div>', $state['pill']);

    if (AFFILIATE_PROGRAM == true) {
        $rate = pg_contact_form_commission_rate_value($values['affiliate_commission_rate'] ?? '');
        $affiliate_open = !empty($values['affiliate_approved']) || pg_contact_form_any_filled($values, array('affiliate_name', 'affiliate_code')) || ($rate !== '');

        if (!empty($values['affiliate_approved'])) {
            $line = lang('Approved affiliate');
        } else {
            $line = $affiliate_open ? lang('Not approved') : lang('Not an affiliate');
        }

        // A new contact has no earlier sales and no code to close.
        $switch_help = !empty($values['id']) ? '
                                            <div class="pg-field-help" id="affiliate_approved_hint">' . lang('The affiliate\'s offer code closes and opens with this switch, also one closed by hand. Recurring commissions from earlier sales go on.') . '</div>' : '';

        $commissions_note = pg_affiliate_approval_commissions_note($values['affiliate_commission_count'] ?? 0);

        if (($switch_help !== '') && ($commissions_note !== '')) {
            $switch_help .= '
                                            <div class="pg-field-help" id="affiliate_commissions_hint">' . h($commissions_note) . '</div>';
        }

        $output .= pg_contact_form_fold('affiliate', lang('Affiliate Information'), 'bi-share', $line, $affiliate_open, '
                                        <div class="col-12 my-1">
                                            <div class="d-flex align-items-center gap-3">
                                                <input type="checkbox" class="pg-switch" id="affiliate_approved" name="affiliate_approved" value="1"' . (($switch_help !== '') ? ' aria-describedby="affiliate_approved_hint' . (($commissions_note !== '') ? ' affiliate_commissions_hint' : '') . '"' : '') . (!empty($values['affiliate_approved']) ? ' checked' : '') . '>
                                                <label class="pg-text-2" for="affiliate_approved">' . lang('Approved') . '</label>
                                            </div>' . $switch_help . '
                                        </div>
                                        <div class="col-12 my-3">
                                            <label for="affiliate_name" class="form-label pg-field-label">' . lang('Affiliate Name') . '</label>
                                            <input value="' . pg_contact_form_value($values, 'affiliate_name') . '" type="text" name="affiliate_name" id="affiliate_name" class="pg-input" maxlength="100" />
                                        </div>
                                        <div class="col-12 md:col-6 my-3">
                                            <label for="affiliate_code" class="form-label pg-field-label">' . lang('Affiliate Code') . '</label>
                                            <input value="' . pg_contact_form_value($values, 'affiliate_code') . '" type="text" name="affiliate_code" id="affiliate_code" class="pg-input" maxlength="100" aria-describedby="affiliate_code_hint" />
                                            <div class="pg-field-help" id="affiliate_code_hint">' . lang('leave blank to generate a code when the affiliate is approved') . '</div>
                                        </div>
                                        <div class="col-12 md:col-6 my-3">
                                            <label for="affiliate_commission_rate" class="form-label pg-field-label">' . lang('Commission Rate') . '</label>
                                            <span class="pg-input">
                                                <input value="' . h($rate) . '" type="text" name="affiliate_commission_rate" id="affiliate_commission_rate" size="6" maxlength="6" inputmode="decimal" data-inputmask-alias="decimal" data-inputmask-allowminus="false"' . (((float) $rate > 100) ? '' : ' data-inputmask-max="100"') . ' data-inputmask-placeholder="0" style="text-align: right;" aria-describedby="affiliate_commission_rate_hint">
                                                <span class="pg-input-end" aria-hidden="true">%</span>
                                            </span>
                                            <div class="pg-field-help" id="affiliate_commission_rate_hint">' . lang(array('string'=>'leave blank for default: {var:1}%','vars'=>pg_format_number(AFFILIATE_DEFAULT_COMMISSION_RATE, 2))) . '</div>
                                        </div>');
    }

    return '
                            <div class="card pg-card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">' . ((AFFILIATE_PROGRAM == true) ? lang('Membership and affiliate') : lang('Membership Access')) . '</h2>
                                <div class="card-body pt-0">' . $output . '
                                </div>
                            </div>';
}

/**
 * The contact groups the user may put a contact in, by name:
 * validate_contact_group_access()'s answer for each, with the user's own
 * groups read once for the whole list.
 *
 * @param array $user
 * @return array  Rows of id, name, email_subscription, kind
 */
function pg_contact_form_groups($user)
{
    $open = ($user['role'] < 3) ? null : array_flip(array_map('intval', (array) db_values(
        "SELECT contact_group_id FROM users_contact_groups_xref WHERE user_id = '" . (int) $user['id'] . "'")));

    $contact_groups = array();

    foreach ((array) db_items("SELECT id, name, email_subscription, " . pg_contact_form_kind_column() . " FROM contact_groups ORDER BY name") as $row) {
        if (($open === null) || isset($open[(int) $row['id']])) {
            $contact_groups[] = $row;
        }
    }

    return $contact_groups;
}

/**
 * Whether a stored contact is in each group and opted in to it: opted in
 * when the group's opt-in row is missing or set. Two reads, however many
 * groups there are.
 *
 * @param int|string $contact_id
 * @param array $contact_groups Rows of pg_contact_form_groups()
 * @return array  group id => array('in' => bool, 'opt_in' => bool)
 */
function pg_contact_form_group_states($contact_id, $contact_groups)
{
    if (!$contact_groups) {
        return array();
    }

    $in = array_flip(array_map('intval', (array) db_values(
        "SELECT contact_group_id FROM contacts_contact_groups_xref WHERE contact_id = '" . (int) $contact_id . "'")));
    $opt_ins = array();

    if (in_array(1, array_map('intval', array_column($contact_groups, 'email_subscription')), true)) {
        foreach ((array) db_items("SELECT contact_group_id, opt_in FROM opt_in WHERE contact_id = '" . (int) $contact_id . "'") as $row) {
            // The table has no unique key: of several rows of a group the
            // first counts.
            $opt_ins += array((int) $row['contact_group_id'] => ((int) $row['opt_in'] === 1));
        }
    }

    $states = array();

    foreach ($contact_groups as $contact_group) {
        $id = (int) $contact_group['id'];
        $states[$contact_group['id']] = array(
            'in'     => isset($in[$id]),
            'opt_in' => ((int) $contact_group['email_subscription'] !== 1) || ($opt_ins[$id] ?? true),
        );
    }

    return $states;
}

/**
 * The contact group switches, each with its opt-in switch in a row under
 * it when the group has e-mail subscription on, the groups the contact is in first; each cell
 * carries its name in lower case for the search (pg_contact_groups.js). A
 * group missing from $states is unticked and opted in, as on the create
 * screen.
 *
 * @param array $contact_groups Rows of pg_contact_form_groups()
 * @param array $states         pg_contact_form_group_states(), array() for a new contact
 * @return string
 */
function pg_contact_form_group_cells($contact_groups, $states)
{
    $output = '';
    $output_rest = '';
    $output_by_rule = '';

    foreach ($contact_groups as $contact_group) {
        $id = h($contact_group['id']);
        $state = $states[$contact_group['id']] ?? array('in' => false, 'opt_in' => true);

        // A group filled by rules shows as a read-only chip when the contact
        // is in it, and has no switch.
        if (($contact_group['kind'] ?? 'static') === 'dynamic') {
            if ($state['in']) {
                $output_by_rule .= '<li><a class="badge theme-secondary fw-normal" href="edit_contact_group.php?id=' . $id . '">' . h($contact_group['name']) . '</a></li>';
            }

            continue;
        }

        // A subscription group's opt-in is a row of the form under its
        // switch, shown while the contact is in the group
        // (pg_contact_groups.js); hidden, it is still posted, as before.
        $output_opt_in = '';

        if ($contact_group['email_subscription'] == 1) {
            $output_opt_in = '
            <div class="d-flex align-items-center gap-3 mt-3 ps-12" data-pg-contact-group-opt-in' . ($state['in'] ? '' : ' hidden') . '>
                <input type="checkbox" class="pg-switch" name="contact_group_opt_in_' . $id . '" id="contact_group_opt_in_' . $id . '" value="1"' . ($state['opt_in'] ? ' checked="checked"' : '') . ' />
                <label class="pg-text-2" for="contact_group_opt_in_' . $id . '">' . lang('Opted in to its e-mails') . '</label>
            </div>';
        }

        $cell =
        '<div class="col-12 md:col-6 xl:col-4 my-3" data-pg-contact-group="' . h(function_exists('mb_strtolower') ? mb_strtolower((string) $contact_group['name'], 'UTF-8') : strtolower((string) $contact_group['name'])) . '">
            <div class="d-flex align-items-center gap-3">
                <input type="checkbox" class="pg-switch" name="contact_group_' . $id . '" id="contact_group_' . $id . '" value="1"' . ($state['in'] ? ' checked="checked"' : '') . ' />
                <label class="pg-text-2" for="contact_group_' . $id . '">' . h($contact_group['name']) . '</label>
            </div>' . $output_opt_in . '
        </div>';

        // The chosen groups come first, so the edit screen shows what the
        // contact is in without a search.
        if ($state['in']) {
            $output .= $cell;
        } else {
            $output_rest .= $cell;
        }
    }

    $output .= $output_rest;

    if ($output_by_rule !== '') {
        $output .= '
        <div class="col-12 my-3">
            <div class="form-label pg-field-label" id="contact_groups_by_rule_label">' . lang('Members by rule') . '</div>
            <ul class="list-unstyled d-flex flex-wrap gap-2 m-0" aria-labelledby="contact_groups_by_rule_label">' . $output_by_rule . '</ul>
            <div class="pg-field-help">' . lang('The rules of these groups decide who is in them; they are not changed here.') . '</div>
        </div>';
    }

    return $output;
}

/**
 * The kind column of contact_groups for a SELECT list: the column once the
 * upgrade has added it, 'static' for every group before.
 *
 * @return string
 */
function pg_contact_form_kind_column()
{
    return pg_audience_ready() ? 'kind' : "'static' AS kind";
}

/**
 * The refusal of an affiliate code another contact already uses, marked on
 * the code box, array() when the code is free, blank (one is generated on
 * approval) or the affiliate program is off. Pure but for $taken.
 *
 * @param array    $post
 * @param int      $contact_id   the contact itself, 0 for a new one
 * @param bool     $affiliate_on whether the affiliate program is on
 * @param callable $taken        pg_contact_form_affiliate_code_taken() (tests stub it)
 * @return array  array('field', 'message') or array()
 */
function pg_contact_form_affiliate_code_refusal($post, $contact_id, $affiliate_on, $taken = 'pg_contact_form_affiliate_code_taken')
{
    $affiliate_code = trim(pg_contact_form_posted($post, 'affiliate_code'));

    if (!$affiliate_on || ($affiliate_code === '') || !call_user_func($taken, $affiliate_code, (int) $contact_id)) {
        return array();
    }

    return array('field' => 'affiliate_code', 'message' => lang('That affiliate code is already in use. Please use a different code') . '.');
}

/**
 * The refusal of a posted affiliate code that would take a code with
 * commissions away from its contact, marked on the code box; array()
 * otherwise, or while the affiliate program is off (the box is not saved
 * then). A contact without its code can be switched off and on again; with
 * another one its commissions would name nobody. Pure but for $loses.
 *
 * @param array    $post
 * @param int      $contact_id   0 for a new contact
 * @param bool     $affiliate_on whether the affiliate program is on
 * @param callable $loses        pg_contact_form_affiliate_code_loses() (tests stub it)
 * @return array  array('field', 'message') or array()
 */
function pg_contact_form_affiliate_code_change_refusal($post, $contact_id, $affiliate_on, $loses = 'pg_contact_form_affiliate_code_loses')
{
    if (!$affiliate_on || ((int) $contact_id <= 0) || !call_user_func($loses, trim(pg_contact_form_posted($post, 'affiliate_code')), (int) $contact_id)) {
        return array();
    }

    return array('field' => 'affiliate_code', 'message' => lang('This affiliate code has commissions, so it stays as it is: they are found by the code. To stop new commissions, switch Approved off.'));
}

/**
 * Whether saving the contact with the posted code would leave commissions
 * without a person: the stored code has earned (pg_aff_code_earned()), the
 * posted one is another as the database compares them, and no other contact
 * holds the stored one.
 *
 * @param string $affiliate_code the posted code, trimmed
 * @param int    $contact_id
 * @return bool
 */
function pg_contact_form_affiliate_code_loses($affiliate_code, $contact_id)
{
    $result = db_q("SELECT affiliate_code FROM contacts WHERE id = ? AND affiliate_code <> '' AND affiliate_code <> ?", array((string) (int) $contact_id, (string) $affiliate_code)) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);

    return is_array($row)
        && !pg_contact_form_affiliate_code_taken($row['affiliate_code'], $contact_id)
        && pg_aff_code_earned($row['affiliate_code']);
}

/**
 * Why the posted contact cannot be saved and the box it is marked on,
 * array() when it can: an e-mail address that is not one, a refusal of
 * pg_contact_form_refusal_at(), an affiliate code another contact uses or
 * one taken from commissions, or a user with the user role leaving it in no group they may edit
 * (pg_contact_form_keeps_a_group()). A stored value nobody touched is not
 * checked: one that today's check would refuse may not stop another box.
 *
 * @param array $user           the viewer (validate_user())
 * @param array $contact_groups pg_contact_form_all_groups()'s answer
 * @param array $post           with the e-mail address trimmed (pg_contact_form_email())
 * @param int   $contact_id     the contact saved, 0 for a new one
 * @param array $untouched      pg_contact_form_untouched()'s columns
 * @return array  array('field', 'message') or array()
 */
function pg_contact_form_problem($user, $contact_groups, $post, $contact_id = 0, $untouched = array())
{
    $email_address = pg_contact_form_posted($post, 'email_address');

    if (($email_address !== '') && !in_array('email_address', $untouched, true) && (validate_email_address($email_address) == false)) {
        return array('field' => 'email_address', 'message' => lang('The email address is invalid') . '.');
    }

    $refusal = pg_contact_form_refusal_at($post, $untouched);

    if ($refusal) {
        return $refusal;
    }

    // Refused here, the form comes back with what was typed; the code's own
    // check at the save (pg_contact_form_affiliate_code()) drew an error page.
    $check_code = (AFFILIATE_PROGRAM == true) && !pg_contact_form_affiliate_code_kept($post, $untouched);
    $refusal = pg_contact_form_affiliate_code_refusal($post, $contact_id, $check_code)
        ?: pg_contact_form_affiliate_code_change_refusal($post, $contact_id, $check_code);

    if ($refusal) {
        return $refusal;
    }

    $may_edit = function ($group_id) use ($user) {
        return validate_contact_group_access($user, $group_id) == true;
    };

    if (!pg_contact_form_keeps_a_group($user, $contact_groups, $post, $may_edit, pg_contact_form_rule_group_kept($user, pg_contact_form_rule_group_ids($contact_id), $may_edit))) {
        return array('field' => 'contact_groups', 'message' => lang('Please select at least one contact group for the contact') . '.');
    }

    return array();
}

/**
 * Sends a refused save back to its form: the message marked on its box,
 * what was posted kept for the redraw (pg_contact_form_sent_values()).
 * Ends the request.
 *
 * @param string $form    The liveform name (add_contact, edit_contact)
 * @param array  $problem pg_contact_form_problem()'s answer
 * @param string $url     The screen's address, from the software directory
 * @return void
 */
function pg_contact_form_refuse($form, $problem, $url)
{
    $liveform = new liveform($form);
    $liveform->add_fields_to_session();
    $liveform->mark_error($problem['field'], h($problem['message']));

    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/' . $url);
    exit();
}

/**
 * The send to address a screen was opened with, as the query part of its
 * own address after a refused save: '' or 'send_to=…'.
 *
 * @return string
 */
function pg_contact_form_send_to_query()
{
    $send_to = (isset($_REQUEST['send_to']) && is_string($_REQUEST['send_to'])) ? $_REQUEST['send_to'] : '';

    return ($send_to !== '') ? 'send_to=' . urlencode($send_to) : '';
}

/**
 * The posted e-mail address, trimmed and without the marks it was pasted
 * with; pg_contact_form_problem() refuses one that is not an address.
 *
 * @param mixed $email_address
 * @return string
 */
function pg_contact_form_email($email_address)
{
    return pg_email_address_pasted(trim(is_scalar($email_address) ? (string) $email_address : ''));
}

/**
 * The affiliate code a posted contact is saved with: the posted one,
 * trimmed, which no other contact may use (an error ends the request), or a
 * new one when the contact is approved without a code. A code of only
 * spaces is blank: under PAD SPACE it would match every contact with the
 * empty code, and checkout matches the trimmed offer code, so a padded code
 * would never credit its affiliate.
 *
 * @param array $post
 * @param int|string $contact_id The contact itself, 0 for a new one
 * @param callable $taken Lookup as pg_contact_form_affiliate_code_taken() (tests stub it)
 * @param callable $generate Code generator (tests stub it)
 * @return string
 */
function pg_contact_form_affiliate_code($post, $contact_id, $taken = 'pg_contact_form_affiliate_code_taken', $generate = 'generate_affiliate_code')
{
    $affiliate_code = trim(pg_contact_form_posted($post, 'affiliate_code'));

    if ($affiliate_code && $taken($affiliate_code, $contact_id)) {
        output_error(lang('That affiliate code is already in use. Please use a different code') . '. <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
    }

    // An unticked Approved box is not posted at all.
    if (!empty($post['affiliate_approved']) && (!$affiliate_code)) {
        $affiliate_code = $generate();
    }

    return $affiliate_code;
}

/**
 * Whether another contact already has the affiliate code.
 *
 * @param string $affiliate_code
 * @param int|string $contact_id The contact itself (left out), 0 for a new one
 * @return bool
 */
function pg_contact_form_affiliate_code_taken($affiliate_code, $contact_id)
{
    $result = db_q("SELECT id FROM contacts WHERE affiliate_code = ? AND id != ?", array((string) $affiliate_code, (string) $contact_id)) or output_error('Query failed.');

    return mysqli_num_rows($result) > 0;
}

/**
 * Gives every other contact with the same address the saved contact's
 * opt-in status, with their audit lines (read before, written after), and
 * keeps the answer in the consent log.
 *
 * @param int $contact_id
 * @param string $email_address
 * @param string $opt_in
 * @param bool $log false where the caller writes the consent log itself
 */
function pg_contact_form_sync_opt_in($contact_id, $email_address, $opt_in, $log = true)
{
    if ($email_address == '') {
        return;
    }

    $audit_address = pg_audit_fetch_by('contacts', 'email_address', $email_address);
    unset($audit_address[(int) $contact_id]);

    db_q("UPDATE contacts SET opt_in = ?" . pg_contact_answered_sql() . " WHERE " . pg_email_address_sql('email_address', $email_address), array((string) $opt_in));

    pg_audit_record_many('update', 'contacts', $audit_address);

    if ($log) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/consent_staff.php');
        pg_consent_log_staff((int) $contact_id, $email_address, (string) $opt_in === '1');
    }
}

/**
 * The ticked contacts the Contacts list writes, in order: a contact whose
 * address an earlier one already has is left out, because the address-wide
 * sync of the earlier one covers it. Contacts without an address stay.
 *
 * @param array $contacts Rows of id, email_address
 * @return array
 */
function pg_contact_bulk_opt_in_targets(array $contacts)
{
    $targets = array();
    $addresses = array();

    foreach ($contacts as $contact) {
        $address = mb_strtolower(trim((string) $contact['email_address']), 'UTF-8');

        if ($address !== '') {
            if (isset($addresses[$address])) {
                continue;
            }

            $addresses[$address] = true;
        }

        $targets[] = $contact;
    }

    return $targets;
}

/**
 * How many contacts the bulk write changes: those whose status before differs
 * from the new one.
 *
 * @param array $before Contact id => opt_in before the write
 * @param string $opt_in '1' or '0'
 * @return int
 */
function pg_contact_bulk_opt_in_changed(array $before, $opt_in)
{
    $changed = 0;

    foreach ($before as $status) {
        if ((int) $status !== (int) $opt_in) {
            $changed++;
        }
    }

    return $changed;
}

/**
 * Opt-In Selected and Opt-Out Selected of the Contacts list: each ticked
 * contact the user may access gets the status, and every contact with the
 * same address follows as on the single save, with their audit lines.
 *
 * @param array $user
 * @param array $contact_ids Posted contact ids
 * @param string $opt_in '1' or '0'
 * @return int Contacts whose status changed
 */
function pg_contact_bulk_set_opt_in($user, $contact_ids, $opt_in)
{
    $contacts = array();

    foreach ((array) $contact_ids as $contact_id) {
        if (!is_scalar($contact_id) || validate_contact_access($user, $contact_id) == false) {
            continue;
        }

        $result = db_q("SELECT id, email_address FROM contacts WHERE id = ?", array((string) $contact_id)) or output_error('Query failed.');

        if ($row = mysqli_fetch_assoc($result)) {
            $contacts[] = array('id' => (int) $row['id'], 'email_address' => (string) $row['email_address']);
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/consent_staff.php');

    $before = array();
    $answered = array();

    foreach (pg_contact_bulk_opt_in_targets($contacts) as $contact) {
        $result = db_q(
            "SELECT id, opt_in FROM contacts WHERE (id = ?) OR ((" . pg_email_address_sql('email_address', $contact['email_address']) . ") AND (email_address != ''))",
            array((string) $contact['id'])) or output_error('Query failed.');

        while ($row = mysqli_fetch_assoc($result)) {
            $before[(int) $row['id']] = $row['opt_in'];
        }

        $audit_before = pg_audit_fetch_many('contacts', array($contact['id']));

        // Stamped also when the status stands: Undo in the Workspace reads
        // from it that the status was given again.
        db_q("UPDATE contacts SET opt_in = ?" . pg_contact_answered_sql() . ", timestamp = UNIX_TIMESTAMP() WHERE id = ?", array((string) $opt_in, (string) $contact['id'])) or output_error('Query failed.');

        pg_audit_record_many('update', 'contacts', $audit_before);

        pg_contact_form_sync_opt_in((int) $contact['id'], $contact['email_address'], $opt_in, false);
        $answered[] = array('contact_id' => $contact['id'], 'email' => $contact['email_address']);

        // Kept in groups, so a long selection cut short loses few of them.
        if (count($answered) >= 200) {
            pg_consent_log_staff_many($answered, (string) $opt_in === '1');
            $answered = array();
        }
    }

    pg_consent_log_staff_many($answered, (string) $opt_in === '1');

    return pg_contact_bulk_opt_in_changed($before, $opt_in);
}

/**
 * The switches of Edit Contact as they stood when the screen opened, as
 * hidden fields: the opt-in status and, per group, whether the contact is in
 * it and opted in to its e-mails. The save reads them
 * (pg_contact_form_keep_unmoved()). After a refused save the fields it
 * posted are carried on, so the opening values stay those of the first visit.
 * Pure.
 *
 * @param mixed $opt_in         the stored contacts.opt_in
 * @param array $contact_groups rows of id
 * @param array $states         pg_contact_form_group_states()
 * @param array $sent           pg_contact_form_sent_values(), array() on a first visit
 * @return string
 */
function pg_contact_form_was_fields($opt_in, $contact_groups, $states, $sent = array())
{
    $values = array('opt_in_was' => ($opt_in == 1));

    foreach ($contact_groups as $contact_group) {
        $id = $contact_group['id'];

        if ((($contact_group['kind'] ?? 'static') === 'dynamic') || !isset($states[$id])) {
            continue;
        }

        $values['contact_group_' . $id . '_was'] = $states[$id]['in'];
        $values['contact_group_opt_in_' . $id . '_was'] = $states[$id]['opt_in'];
    }

    $output = '';

    foreach ($values as $name => $on) {
        if (isset($sent[$name])) {
            $on = (pg_contact_form_posted($sent, $name) === '1');
        }

        $output .= '<input type="hidden" name="' . h($name) . '" value="' . ($on ? '1' : '0') . '" />';
    }

    return $output;
}

/**
 * The posted contact with every switch nobody moved on the screen put back
 * to what is stored now. A person who unsubscribed, or was taken out of a
 * group, while Edit Contact was open was subscribed and put back in by a
 * save that only corrected a phone number. A switch without its "_was" field
 * (a form opened before the field existed) stays as posted. Pure.
 *
 * @param array $post
 * @param mixed $opt_in the stored contacts.opt_in
 * @param array $states pg_contact_form_group_states() now
 * @return array
 */
function pg_contact_form_keep_unmoved($post, $opt_in, $states)
{
    $stored = array('opt_in' => ($opt_in == 1));

    foreach ($states as $id => $state) {
        $stored['contact_group_' . $id] = $state['in'];
        $stored['contact_group_opt_in_' . $id] = $state['opt_in'];
    }

    foreach ($stored as $name => $on) {
        if (!isset($post[$name . '_was'])) {
            continue;
        }

        $posted_on = (pg_contact_form_posted($post, $name) === '1');
        $opened_on = (pg_contact_form_posted($post, $name . '_was') === '1');

        if ($posted_on !== $opened_on) {
            continue;
        }

        if ($on) {
            $post[$name] = '1';
        } else {
            unset($post[$name]);
        }
    }

    return $post;
}

/**
 * The columns of Edit Contact compared with what the form was drawn with;
 * the opt-in status and the groups have fields of their own
 * (pg_contact_form_was_fields()).
 *
 * @return array column => kind (includes/fn/form_opened_values.php)
 */
function pg_contact_form_opened_kinds()
{
    return array_fill_keys(array_merge(pg_contact_form_text_columns(), array(
        'tax_number', 'tax_office', 'image', 'parasut_contact_id', 'affiliate_name', 'affiliate_code',
    )), 'text') + array(
        'expiration_date' => 'date',
        'file_id' => 'number',
        'affiliate_approved' => 'number',
        'affiliate_commission_rate' => 'number',
    );
}

/**
 * What a posted Edit Contact form says, column by column as it compares with
 * the digests the form was drawn with. A date that is none stands as it is
 * written, so one stored that way reads as untouched. Pure.
 *
 * @param array $post
 * @param bool  $affiliate_on the form draws the affiliate fields
 * @return array column => value
 */
function pg_contact_form_compared_values($post, $affiliate_on)
{
    $values = pg_contact_form_columns($post, 0);
    $values['parasut_contact_id'] = trim(pg_contact_form_posted($post, 'parasut_contact_id'));
    $expiration = pg_contact_form_expiration_posted($post);

    if (pg_date_input_iso($expiration) === '') {
        $values['expiration_date'] = $expiration;
    }

    if ($affiliate_on) {
        $values += pg_contact_form_affiliate_columns($post, trim(pg_contact_form_posted($post, 'affiliate_code')));
    }

    return $values;
}

/**
 * The columns whose box nobody changed on Edit Contact; none for a form
 * without opened_values. Pure.
 *
 * @param array $post
 * @param bool  $affiliate_on the form draws the affiliate fields
 * @return array column names
 */
function pg_contact_form_untouched($post, $affiliate_on)
{
    // A picture is its file or its address, never one of each.
    return pg_form_opened_untouched($post['opened_values'] ?? null, pg_contact_form_compared_values($post, $affiliate_on), pg_contact_form_opened_kinds(), array(array('file_id', 'image')));
}

/**
 * The posted contact with every box nobody changed on the form holding what
 * is stored now: a member who moved house, or renewed, while Edit Contact was
 * open got the old address and end date back. A box whose record did not move
 * stays as posted, and a stored empty form (0000-00-00, 0, NULL) goes in as
 * the empty box it is drawn as. A form without opened_values stays as posted.
 * Pure.
 *
 * @param array $post
 * @param array $stored       the contacts row now
 * @param bool  $affiliate_on the form draws the affiliate fields
 * @return array
 */
function pg_contact_form_keep_unchanged($post, $stored, $affiliate_on)
{
    $values = pg_contact_form_compared_values($post, $affiliate_on);
    $kinds = pg_contact_form_opened_kinds();

    foreach (pg_contact_form_untouched($post, $affiliate_on) as $column) {
        if (!array_key_exists($column, $stored)) {
            continue;
        }

        $digest = pg_form_opened_digest($stored[$column], $kinds[$column]);

        if ($digest !== pg_form_opened_digest($values[$column], $kinds[$column])) {
            $post[($column === 'image') ? 'image_url' : $column] = ($digest === pg_form_opened_digest('', $kinds[$column])) ? '' : (string) $stored[$column];
        }
    }

    return $post;
}

/**
 * Whether the affiliate code is the stored one, left alone, so its checks
 * are not asked. A contact approved with this save has its code checked.
 * Pure.
 *
 * @param array $post
 * @param array $untouched pg_contact_form_untouched()'s columns
 * @return bool
 */
function pg_contact_form_affiliate_code_kept($post, $untouched)
{
    return in_array('affiliate_code', $untouched, true)
        && (in_array('affiliate_approved', $untouched, true) || (pg_contact_form_number_posted($post, 'affiliate_approved') === '0'));
}

/**
 * The columns a save leaves unwritten because nobody changed their box, with
 * what is stored: NULL stays NULL. A code generated for a contact approved
 * without one is written. Pure.
 *
 * @param array $columns   column => value the save would write
 * @param array $stored    the contacts row now
 * @param array $untouched pg_contact_form_untouched()'s columns
 * @return array column => stored value
 */
function pg_contact_form_kept_columns($columns, $stored, $untouched)
{
    $kept = array_intersect_key($stored, $columns, array_flip($untouched));

    if (isset($kept['affiliate_code']) && (trim($kept['affiliate_code']) !== $columns['affiliate_code'])) {
        unset($kept['affiliate_code']);
    }

    return $kept;
}

/**
 * Whether the opt-in switch of Edit Contact was moved: the posted position
 * differs from the one the form was drawn with (pg_contact_form_was_fields()).
 * Measured against the form, not against the row, which may have changed
 * while the screen was open. A post without the drawn value moved nothing:
 * nobody is known to have answered. Call it before
 * pg_contact_form_keep_unmoved(). Pure.
 *
 * @param array $post
 * @return bool
 */
function pg_contact_form_opt_in_moved($post)
{
    if (!isset($post['opt_in_was']) || !is_string($post['opt_in_was'])) {
        return false;
    }

    return (pg_contact_form_posted($post, 'opt_in') === '1') !== ($post['opt_in_was'] === '1');
}

/**
 * Every contact group, unordered, for the save.
 *
 * @return array  Rows of id, name, email_subscription
 */
function pg_contact_form_all_groups()
{
    // A group filled by rules is never ticked by hand: its members come from
    // the recompute (includes/fn/audiences.php), so the save neither adds to
    // it nor takes an unticked contact out of it.
    $where = pg_audience_ready() ? " WHERE kind <> 'dynamic'" : '';
    $result = mysqli_query(db::$con, "SELECT id, name, email_subscription FROM contact_groups" . $where) or output_error('Query failed.');

    $contact_groups = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $contact_groups[] = $row;
    }

    return $contact_groups;
}

/**
 * Puts the saved contact in the ticked groups the user may manage and takes
 * it out of the unticked ones, with the group opt-in rows; joins and leaves
 * are announced.
 *
 * @param array $user
 * @param int $contact_id
 * @param array $contact_groups Rows of pg_contact_form_all_groups()
 * @param array $post
 */
function pg_contact_form_save_groups($user, $contact_id, $contact_groups, $post)
{
    foreach ($contact_groups as $contact_group) {
        if (validate_contact_group_access($user, $contact_group['id']) == false) {
            continue;
        }

        $ids = array((string) $contact_id, (string) $contact_group['id']);

        if (pg_contact_form_posted($post, 'contact_group_' . $contact_group['id']) == 1) {
            $result = db_q("SELECT contact_id FROM contacts_contact_groups_xref WHERE (contact_id = ?) AND (contact_group_id = ?)", $ids) or output_error('Query failed.');

            if (mysqli_num_rows($result) == 0) {
                db_q("INSERT INTO contacts_contact_groups_xref (contact_id, contact_group_id) VALUES (?, ?)", $ids) or output_error('Query failed.');

                pg_announce_contact_group_members($contact_group['id'], array((int) $contact_id), array(), $contact_group['name']);
            }

            if ($contact_group['email_subscription'] == 1) {
                // An unticked opt-in switch is not posted: 0, not '' (warning 1366).
                $opt_in = pg_contact_form_number_posted($post, 'contact_group_opt_in_' . $contact_group['id']);

                $result = db_q("SELECT contact_id FROM opt_in WHERE (contact_id = ?) AND (contact_group_id = ?)", $ids) or output_error('Query failed.');

                if (mysqli_num_rows($result) == 0) {
                    db_q("INSERT INTO opt_in (contact_id, contact_group_id, opt_in) VALUES (?, ?, ?)", array($ids[0], $ids[1], $opt_in)) or output_error('Query failed.');
                } else {
                    db_q("UPDATE opt_in SET opt_in = ? WHERE (contact_id = ?) AND (contact_group_id = ?)", array($opt_in, $ids[0], $ids[1])) or output_error('Query failed.');
                }
            }

        } else {
            db_q("DELETE FROM contacts_contact_groups_xref WHERE (contact_id = ?) AND (contact_group_id = ?)", $ids) or output_error('Query failed.');

            // Every group the contact is not ticked in comes through here, so
            // only the ones it was actually in are announced.
            if (mysqli_affected_rows(db::$con) > 0) {
                pg_announce_contact_group_members($contact_group['id'], array(), array((int) $contact_id), $contact_group['name']);
            }
        }
    }
}

/**
 * Whether saving the contact owes its affiliate code a key code for the
 * affiliate group offer: the contact is approved with this save, or was and
 * its code changed. Pure.
 *
 * @param array  $post
 * @param array  $stored         the contact before the save: affiliate_approved, affiliate_code
 * @param string $affiliate_code the code saved
 * @return bool
 */
function pg_contact_form_affiliate_key_code_due($post, $stored, $affiliate_code)
{
    if (pg_contact_form_number_posted($post, 'affiliate_approved') != 1) {
        return false;
    }

    return ((int) ($stored['affiliate_approved'] ?? 0) !== 1)
        || (mb_strtolower(trim((string) ($stored['affiliate_code'] ?? ''))) !== mb_strtolower((string) $affiliate_code));
}

/**
 * Gives an approved affiliate a key code for the affiliate group offer, when
 * the offer exists and the affiliate has none for it yet.
 *
 * @param string $affiliate_code
 * @param int|string $user_id
 */
function pg_contact_form_affiliate_key_code($affiliate_code, $user_id)
{
    if (AFFILIATE_GROUP_OFFER_ID == 0) {
        return;
    }

    $result = db_q("SELECT code FROM offers WHERE id = ?", array((string) AFFILIATE_GROUP_OFFER_ID)) or output_error('Query failed.');

    if (mysqli_num_rows($result) == 0) {
        return;
    }

    $offer = mysqli_fetch_assoc($result);

    $result = db_q("SELECT id FROM key_codes WHERE (code = ?) AND (offer_code = ?)", array((string) $affiliate_code, (string) $offer['code'])) or output_error('Query failed.');

    if (mysqli_num_rows($result) == 0) {
        db_q(
            "INSERT INTO key_codes (code, offer_code, enabled, user, timestamp)
            VALUES (?, ?, '1', ?, UNIX_TIMESTAMP())",
            array((string) $affiliate_code, (string) $offer['code'], (string) $user_id)) or output_error('Query failed.');
    }
}

/**
 * Sends the user on after a save or delete: to the screen the form was
 * opened from (send_to), else to the contact list.
 */
function pg_contact_form_redirect()
{
    if (isset($_REQUEST['send_to']) && ($_REQUEST['send_to'] != '')) {
        header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path(($_REQUEST['send_to'] ?? '')));
    } else {
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_contacts.php');
    }
}
