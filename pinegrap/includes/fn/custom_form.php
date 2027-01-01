<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: Custom forms on pages (pg_cf_*): fields, settings, bindings, submission.
//
// Loaded by functions.php through require_once, never on its own. The
// functions were moved here from functions.php as they were; PG_FUNCTIONS_DIR
// is the software directory (what dirname(__FILE__) was in functions.php),
// see the note at the top of functions.php.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * A designed form's fields ARE its controls.
 *
 * A custom_form widget drawn in the visual editor keeps no field list of its
 * own. Every form control inside the widget tree - <input>, <select>,
 * <textarea>, whatever put it there - is one field of the page's form, and the
 * control carries the whole definition:
 *
 *   name          the `name` attribute, which is also the field's name
 *   type          the tag, and for <input> its `type` attribute
 *   required      the `required` attribute
 *   label         the <label for> that names the control (a radio / checkbox
 *                 group: the <legend> of the enclosing <fieldset>)
 *   options       the <option> children, or the group's controls
 *   default       the `value` attribute / the textarea text
 *   regex         the `pattern` attribute
 *
 * What markup cannot say sits on the node as `props._cf`:
 *
 *   ids             field row id per page ({page_id: form_fields.id}), so a
 *                   renamed control keeps its row and its submissions
 *   label           the label when the designer removed the <label>
 *   rss_field       title / description / media / category / content role
 *   contact_field   the contact column the field fills and updates
 *   office_use_only staff see and fill it; the visitor never does
 *   url_param       a page-address parameter the field starts with
 *                   (?topic=…), read at render time, never stored in a row
 *   validation_message, upload_folder_id, quiz_question, quiz_answer
 *
 * On every page save the server reads the widget trees and writes the
 * `form_fields` rows to match (pg_cf_reconcile_page_form). A control with a
 * row id keeps its row whatever its name is now; a control without one is
 * matched by name, then created; a row with no control left is deleted and
 * the caller is told how many submitted values went with it. The editor has
 * nothing to send but the form-level settings.
 */

// The `form_fields`.`type` enum, in the order the field editor offers them.
function pg_cf_field_types()
{
    return array(
        'text box', 'text area', 'pick list', 'radio button', 'check box',
        'file upload', 'date', 'date and time', 'time', 'email address',
        'information',
    );
}

// Types whose choices live in `form_field_options`.
function pg_cf_type_has_options($type)
{
    return in_array($type, array('pick list', 'radio button', 'check box'), true);
}

// Values `rss_field` accepts. Mirrors select_rss_field(); kept as data here
// because the editor needs the list as JSON, not as <option> HTML.
function pg_cf_rss_fields()
{
    return array(
        ''            => lang('None'),
        'category'    => lang('Category'),
        'title'       => lang('Title'),
        'description' => lang('Description'),
        'media'       => lang('Media'),
        'content'     => lang('Content'),
    );
}

// Whether one field of a form at most holds RSS role $role: title,
// description, category and content name the record once; media may sit on every
// picture field, read in field order by the feed and the share image
// (pg_record_media_field_ids()). Twin of _cfRoleSingle() in the designer.
function pg_cf_rss_role_single($role)
{
    return (string)$role !== 'media';
}

// A control of a form widget tree with an RSS role (`_cf.rss_field`) on it,
// for code that builds form trees itself - the design templates. The role is
// what names a record: its page title and description, its feed item and its
// share picture. A role outside the ones pg_cf_rss_fields() offers leaves the
// control as it is.
function pg_cf_with_role($node, $role)
{
    $role = (string)$role;
    if (!is_array($node) || !in_array($role, array('category', 'title', 'description', 'media', 'content'), true)) return $node;
    if (!isset($node['props']) || !is_array($node['props'])) $node['props'] = array();
    if (!isset($node['props']['_cf']) || !is_array($node['props']['_cf'])) $node['props']['_cf'] = array();
    $node['props']['_cf']['rss_field'] = $role;
    return $node;
}

// Values `contact_field` accepts, read out of the same list the legacy field
// screen uses so the two screens can never offer different sets.
function pg_cf_contact_fields()
{
    $out = array('' => lang('None'));
    if (!function_exists('select_contact_field')) return $out;
    // select_contact_field() returns <option> HTML; parsing it is ugly but it
    // is one list in one place, and a second hand-written copy here would be
    // the thing that drifts.
    if (preg_match_all('/<option value="([^"]*)"[^>]*>(.*?)<\/option>/i',
                       select_contact_field(), $m, PREG_SET_ORDER)) {
        foreach ($m as $hit) {
            $value = html_entity_decode($hit[1], ENT_QUOTES, 'UTF-8');
            if ($value === '') continue;
            $out[$value] = html_entity_decode(strip_tags($hit[2]), ENT_QUOTES, 'UTF-8');
        }
    }
    return $out;
}

/**
 * Whether a field's binding is the name of a contacts column: one of
 * pg_cf_contact_fields() but the SMS question. Every path that reads or writes
 * contacts.<contact_field> asks; any other value is no binding.
 *
 * @param mixed $contact_field form_fields.contact_field
 * @return bool
 */
function pg_cf_contact_column($contact_field)
{
    static $columns = null;
    if ($columns === null) $columns = array_diff_key(pg_cf_contact_fields(), array('' => 1, 'opt_in_sms' => 1));
    return is_string($contact_field) && isset($columns[$contact_field]);
}

/**
 * Whether a field is the SMS marketing question, whose answer is kept only as
 * a consent_log row.
 *
 * @param mixed $contact_field form_fields.contact_field
 * @return bool
 */
function pg_cf_contact_sms($contact_field)
{
    return $contact_field === 'opt_in_sms';
}

/**
 * The `autocomplete` token of a form field, '' when none fits: by the contact
 * field it is bound to, else `email` for an e-mail field. The boxes post
 * under row ids and carry the site's own labels, so without it the browser
 * has only the label to go by and leaves "E-posta" empty. Pure.
 *
 * @param string $type          form_fields.type
 * @param string $contact_field form_fields.contact_field
 * @return string
 */
function pg_cf_autocomplete($type, $contact_field)
{
    if (!in_array((string)$type, array('text box', 'email address', 'pick list'), true)) return '';

    if ((string)$type === 'email address') return 'email';

    $contact_field = (string)$contact_field;
    $tokens = array(
        'salutation'    => 'honorific-prefix',
        'first_name'    => 'given-name',
        'last_name'     => 'family-name',
        'suffix'        => 'honorific-suffix',
        'nickname'      => 'nickname',
        'company'       => 'organization',
        'title'         => 'organization-title',
        'mobile_phone'  => 'tel',
        'email_address' => 'email',
        'website'       => 'url',
    );
    if (isset($tokens[$contact_field])) return $tokens[$contact_field];

    // The business and home columns share their endings.
    $endings = array(
        'address_1' => 'address-line1',
        'address_2' => 'address-line2',
        'city'      => 'address-level2',
        'state'     => 'address-level1',
        'zip_code'  => 'postal-code',
        'country'   => 'country-name',
        'phone'     => 'tel',
    );
    $ending = preg_replace('/^(business|home)_/', '', $contact_field, 1, $bound);

    return ($bound && isset($endings[$ending])) ? $endings[$ending] : '';
}

/**
 * Whether a custom form asks a mobile number: a field bound to mobile_phone
 * that is not office use only and not hidden by ?show_<id>=false in $query.
 * Pure.
 *
 * @param array $fields form_fields rows (id, contact_field, office_use_only)
 * @param array $query  the form page's query parameters
 * @return bool
 */
function pg_cf_fields_ask_mobile($fields, $query = array())
{
    foreach ((array)$fields as $field) {
        if (!is_array($field) || !isset($field['contact_field']) || (string)$field['contact_field'] !== 'mobile_phone') continue;
        if (!empty($field['office_use_only'])) continue;
        $id = isset($field['id']) ? (string)$field['id'] : '';
        if (is_array($query) && isset($query['show_' . $id]) && $query['show_' . $id] === 'false') continue;
        return true;
    }
    return false;
}

/**
 * Whether a custom form draws its SMS question (a field bound to
 * opt_in_sms) for a visitor: while SMS is ready and the form asks a mobile
 * number or the visitor's contact holds one. No SMS, no number, no box. The
 * editor always draws it. Pure when $sms_ready is given.
 *
 * @param bool       $asks_mobile    pg_cf_fields_ask_mobile()
 * @param mixed      $contact_number the visitor's contacts.mobile_phone, or ''
 * @param bool|null  $sms_ready      pg_sms_ready(), read when null
 * @param string|array $country      the contact's, as pg_sms_number() takes it
 * @return bool
 */
function pg_cf_sms_question_drawn($asks_mobile, $contact_number, $sms_ready = null, $country = '')
{
    return pg_consent_sms_offered($asks_mobile || pg_consent_sms_number_known($contact_number, $country), $sms_ready);
}

/**
 * The fields of a custom form a visitor is shown: an opt_in_sms field goes
 * when pg_cf_sms_question_drawn() says no. Keys are kept.
 *
 * @param array $fields  form_fields rows (id, contact_field, office_use_only)
 * @param array $contact the visitor's contacts row, or none
 * @param array $query   the form page's query parameters
 * @return array
 */
function pg_cf_drop_sms_question($fields, $contact, $query = array())
{
    $fields = (array)$fields;
    $number = (is_array($contact) && isset($contact['mobile_phone'])) ? $contact['mobile_phone'] : '';
    $drawn  = null;
    foreach ($fields as $key => $field) {
        if (!is_array($field) || !isset($field['contact_field']) || !pg_cf_contact_sms($field['contact_field'])) continue;
        if ($drawn === null) $drawn = pg_cf_sms_question_drawn(pg_cf_fields_ask_mobile($fields, $query), $number, null, pg_sms_contact_countries($contact));
        if (!$drawn) unset($fields[$key]);
    }
    return $fields;
}

/**
 * The value an opt_in_sms field starts with for the visitor's contact:
 * '1' (ticked) unless the person's last sms:marketing row is a refusal,
 * then '0'. '' without a contact: the field's own default applies.
 *
 * @param array $contact the visitor's contacts row, or none
 * @return string
 */
function pg_cf_sms_start_value($contact)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_opt_in.php');
    return pg_marketing_box_start('sms', $contact);
}

/**
 * The sms:marketing answer of a custom form submission, for
 * pg_consent_log_answers(): only when the visitor was asked and the contact
 * has a mobile number after the save. Ticked is a posted 1, as the opt_in
 * column stores it; a check box group counts when one of its boxes posted
 * 1. Pure.
 *
 * @param bool  $asked  a visible choice field bound to opt_in_sms
 * @param mixed $number the contact's mobile_phone after the save
 * @param mixed $posted the field's posted value
 * @param string|array $country the contact's, as pg_sms_number() takes it
 * @return array
 */
function pg_cf_sms_answers($asked, $number, $posted, $country = '')
{
    if (is_array($posted)) {
        $posted = in_array('1', array_map('strval', array_filter($posted, 'is_scalar')), true) ? '1' : '0';
    }
    $ticked = is_scalar($posted) && ((int)$posted === 1);
    return pg_consent_sms_answers($asked, pg_consent_sms_number_known($number, $country), $ticked ? '1' : '0');
}

/**
 * What a visitor reads who sends a form that closed while it was open before
 * them: that nothing was saved, or an application programme's own text, and
 * the way back to the page the form stood on. Pure but for lang().
 *
 * @param string $page_url the page's path (pg_safe_redirect_path())
 * @param string $text     the programme's text, '' for the form switched off
 * @return string HTML for output_error()
 */
function pg_cf_late_refusal_html($page_url, $text = '')
{
    if ((string)$text === '') $text = lang('This form was closed before your answers arrived, so they were not saved.');
    return h($text) . ' <a class="pg-error-link" href="' . h($page_url) . '">' . h(lang('Back to the page')) . '</a>';
}

/**
 * The answer of a check box that is its field's only one, as one value. A
 * designed form posts every check box as a list, so the answer of a lone box
 * bound to a contact column was taken for a group's, which writes nothing.
 * A group's list, and anything that is no list of one, is returned as it is.
 * Pure.
 *
 * @param mixed $value   the posted value
 * @param int   $options how many options the field has stored
 * @return mixed
 */
function pg_cf_lone_box_value($value, $options)
{
    if (!is_array($value) || (count($value) !== 1) || ((int)$options > 1)) return $value;
    $only = reset($value);
    return is_scalar($only) ? (string)$only : $value;
}

/**
 * What an answer says to a marketing question (a field bound to opt_in or
 * opt_in_sms): a ticked check box is a yes whatever its value is, but for a
 * value of 0. Any other field answers by its value. Pure.
 *
 * @param array $field a form_fields row with type and contact_field
 * @param mixed $value the answer as stored
 * @return mixed
 */
function pg_cf_opt_in_answer($field, $value)
{
    if (((string)$field['type'] !== 'check box') || !in_array((string)$field['contact_field'], array('opt_in', 'opt_in_sms'), true) || !is_scalar($value)) return $value;
    return in_array(trim((string)$value), array('', '0'), true) ? $value : '1';
}

/**
 * Whether a signed-in person's form submission is about somebody else: the
 * e-mail address the form writes to the contact (a field wired to the
 * contact's email_address) is none of the addresses that person has. Only
 * then can the two be told apart - a form with no such field, or a person
 * with no address on file, is about the person submitting it.
 *
 * @param string $typed the value of the form's contact e-mail field
 * @param array  $known the signed-in person's addresses (account, contact)
 * @return bool
 */
function pg_cf_email_is_someone_else($typed, $known)
{
    $typed = mb_strtolower(trim((string)$typed), 'UTF-8');
    if ($typed === '') return false;

    $mine = array();
    foreach ((array)$known as $address) {
        $address = mb_strtolower(trim((string)$address), 'UTF-8');
        if ($address !== '') $mine[] = $address;
    }

    return !empty($mine) && !in_array($typed, $mine, true);
}

/**
 * custom_form.php: whether the contact this submission fills in is not the
 * signed-in person's own (pg_cf_email_is_someone_else()). False for a
 * visitor who is not signed in, and for a submission that writes nothing to
 * a contact.
 *
 * @param string     $typed       the form's contact e-mail value
 * @param int|string $contact_id  the signed-in person's contact, or ''
 * @param string     $sql_update  the contact columns the form writes
 * @param string     $first_name  the form's contact first name, '' to go by
 *                                the address alone
 * @param bool       $asked       the form has a contact e-mail box
 *                                (pg_cf_form_asks_contact_email())
 * @return bool
 */
function pg_cf_contact_is_someone_else($typed, $contact_id, $sql_update, $first_name = '', $asked = false)
{
    if (!defined('USER_LOGGED_IN') || !USER_LOGGED_IN || (string)$sql_update === '') return false;

    $known = array(defined('USER_EMAIL_ADDRESS') ? USER_EMAIL_ADDRESS : '');
    $contact = null;
    if ((int)$contact_id > 0) {
        $contact = db_item("SELECT email_address, first_name FROM contacts WHERE id = '" . (int)$contact_id . "'");
        $known[] = (string)($contact['email_address'] ?? '');
    }

    return pg_cf_email_is_someone_else($typed, $known)
        || pg_cf_first_name_is_someone_else($typed, $first_name, $contact['first_name'] ?? '', $asked);
}

/**
 * Whether the first name a form writes to a contact is another person's than
 * the contact's (pg_person_told_apart()): two children booked with their
 * parent's address, or a visitor of a shared device somebody else is signed
 * in on, who left the address empty. Only a form that also asks for the
 * address says who it is about. Pure.
 *
 * @param string $typed       the form's contact e-mail value
 * @param mixed  $first_name  the form's contact first name
 * @param mixed  $known       the contact's first name
 * @param bool   $asked       the form has a contact e-mail box, also when it
 *                            was left empty
 * @return bool
 */
function pg_cf_first_name_is_someone_else($typed, $first_name, $known, $asked = false)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_of_person.php');

    return ($asked || (trim((string)$typed) !== '')) && is_scalar($first_name) && pg_person_told_apart($first_name, $known);
}

/**
 * Whether the visitor had a box for the contact's e-mail address: a field
 * bound to it that only staff see, or that "Shown when" hid, is none. Pure.
 *
 * @param array $fields the form's fields
 * @param array $hidden pg_cf_shown_when_hidden()
 * @return bool
 */
function pg_cf_form_asks_contact_email($fields, $hidden)
{
    foreach ($fields as $field) {
        if (($field['contact_field'] === 'email_address') && ($field['office_use_only'] == 0) && !isset($hidden[$field['id']])) {
            return true;
        }
    }

    return false;
}

/**
 * Whether a form's own contact group is a mailing list: the e-mail
 * preferences screen shows it, and sending the form asks for its mail.
 *
 * @param int $form_group_id the form's own contact group, 0 for none
 * @return bool
 */
function pg_cf_group_is_list($form_group_id)
{
    return ((int) $form_group_id > 0)
        && ((int) db_value("SELECT email_subscription FROM contact_groups WHERE id = '" . (int) $form_group_id . "'") === 1);
}

/**
 * The e-mail opt-in a contact made by a submission starts with, as the SET
 * list of its INSERT: a sign-up to a mailing list is a yes, any other form
 * starts it off and marked as not asked. A field bound to opt_in that the
 * visitor answered is written over it.
 *
 * @param int $form_group_id the form's own contact group, 0 for none
 * @return string
 */
function pg_cf_new_contact_opt_in_sql($form_group_id)
{
    return pg_cf_group_is_list($form_group_id) ? pg_contact_opt_in_sql(true, true, 1) : pg_contact_opt_in_sql(false, true, 0);
}

/**
 * custom_form.php: whether a contact the submission just made takes the
 * e-mail opt-out of the other contacts with its address. An opt-in field the
 * visitor did not see can still write a 1, and an address that turned off all
 * e-mail ("unsubscribe from all", one-click unsubscribe) would become a
 * recipient of commercial campaigns again by sending the form, as each
 * submission of a visitor who is not signed in makes a contact of its own.
 * With the opt-out taken over the new contact is a refusal too, not one
 * nobody asked. The contact import keeps the opt-out the same way. Left alone when the form asked the
 * opt-in question (the posted answer is the person's) and when the form's
 * own group is a mailing list (the e-mail preferences screen shows it): a
 * sign-up to a list is the person asking for mail again.
 *
 * @param bool $is_new            the submission created the contact
 * @param bool $opt_in_asked      a field bound to opt_in was on the form
 * @param bool $sign_up_list      the form's group has e-mail subscription on
 * @param bool $address_opted_out another contact with the address refused
 * @return bool
 */
function pg_cf_new_contact_keeps_opt_out($is_new, $opt_in_asked, $sign_up_list, $address_opted_out)
{
    return $is_new && !$opt_in_asked && !$sign_up_list && $address_opted_out;
}

/**
 * Applies pg_cf_new_contact_keeps_opt_out() to a contact a form submission
 * made, reading the address's other contacts and the form's group.
 *
 * @param int  $contact_id
 * @param bool $opt_in_asked
 * @param int  $form_group_id the form's own contact group, 0 for none
 * @return bool  true when the opt-out was written
 */
function pg_cf_new_contact_keep_opt_out($contact_id, $opt_in_asked, $form_group_id)
{
    $contact_id = (int) $contact_id;

    if (($contact_id <= 0) || $opt_in_asked) {
        return false;
    }

    $email = trim((string) db_value("SELECT email_address FROM contacts WHERE id = '" . $contact_id . "'"));

    if ($email === '') {
        return false;
    }

    $sign_up_list = pg_cf_group_is_list($form_group_id);

    $address_opted_out = (int) db_value(
        "SELECT COUNT(*)
        FROM contacts
        WHERE
            (" . pg_email_address_sql('email_address', $email) . ")
            AND (id != '" . $contact_id . "')
            AND " . pg_contact_refused_sql()) > 0;

    if (!pg_cf_new_contact_keeps_opt_out(true, $opt_in_asked, $sign_up_list, $address_opted_out)) {
        return false;
    }

    db("UPDATE contacts SET opt_in = '0'" . pg_contact_answered_sql() . " WHERE id = '" . $contact_id . "'");

    return true;
}

// A field name is written into an HTML attribute and, on form list views, into
// a ^^name^^ token. add_field.php refuses the characters that break either;
// the same set is refused here so a form drawn in the editor and one drawn on
// the legacy screen cannot disagree about what a legal name is.
function pg_cf_clean_field_name($name)
{
    $name = str_replace(array('^', '&', '[', ']', '<', '>', '/', '"', "'", "\\"), '', (string)$name);
    $name = preg_replace('/\s+/u', ' ', $name);
    return mb_substr(trim($name), 0, 100);
}

// True when this installation can store a designed form. Same defensive shape
// as pg_page_noindex_ready(): take the code without the database and the
// feature disappears quietly instead of erroring.
function pg_cf_page_form_ready()
{
    static $ready = null;
    if ($ready !== null) return $ready;
    $ready = false;
    if (!db::$con) return $ready;
    $need = array('custom_form_pages', 'form_fields', 'form_field_options');
    foreach ($need as $t) {
        if (!pg_schema_has($t)) return $ready;
    }
    $ready = true;
    return $ready;
}

/**
 * A page's whole form, shaped for the editor.
 *
 * Every column the field screen can set comes back, plus the options. The
 * save reply carries it so the editor learns the row ids; the API answers
 * with it when a widget is set to show an existing form and the editor
 * rebuilds its controls from that form's fields.
 */
function pg_cf_load_page_fields($page_id)
{
    $page_id = (int)$page_id;
    if ($page_id <= 0 || !pg_cf_page_form_ready()) return array();

    $rows = db_items(
        "SELECT id, name, label, type, required, information, default_value,
                use_folder_name_for_default_value, size, maxlength, wysiwyg,
                `rows`, cols, multiple, spacing_above, spacing_below,
                contact_field, office_use_only, rss_field, quiz_question,
                quiz_answer, sort_order
         FROM form_fields
         WHERE page_id = '$page_id' AND form_type = 'custom'
         ORDER BY sort_order ASC, id ASC");
    if (!is_array($rows) || empty($rows)) return array();

    // Optional in older schemas — probed, never assumed.
    $has_upload_folder = pg_cf_form_fields_has_column('upload_folder_id');
    $has_validation    = pg_cf_form_fields_has_column('validation_regex');
    $kind_by_field = array();
    if (pg_coll_ready()) {
        foreach ((array)db_items(
            "SELECT id, collection_kind, reference_page_id FROM form_fields
             WHERE page_id = '$page_id' AND form_type = 'custom'") as $k) {
            $kind_by_field[(int)$k['id']] = array((string)$k['collection_kind'], (int)$k['reference_page_id']);
        }
    }
    $rules_by_field = array();
    if (pg_schema_has('form_fields', 'rules')) {
        foreach ((array)db_items(
            "SELECT id, rules FROM form_fields
             WHERE page_id = '$page_id' AND form_type = 'custom' AND rules IS NOT NULL") as $u) {
            $rules_by_field[(int)$u['id']] = (string)$u['rules'];
        }
    }
    $translate_by_field = array();
    if (pg_schema_has('form_fields', 'translate_values')) {
        foreach ((array)db_items(
            "SELECT id, translate_values FROM form_fields
             WHERE page_id = '$page_id' AND form_type = 'custom'") as $t) {
            $translate_by_field[(int)$t['id']] = (int)$t['translate_values'];
        }
    }
    $collects = $translate_by_field && pg_tr_form_collects($page_id);
    $validation_by_field = array();
    if ($has_validation) {
        foreach ((array)db_items(
            "SELECT id, validation_regex, validation_message FROM form_fields
             WHERE page_id = '$page_id' AND form_type = 'custom'") as $v) {
            $validation_by_field[(int)$v['id']] = array(
                'regex'   => (string)$v['validation_regex'],
                'message' => (string)$v['validation_message'],
            );
        }
    }
    $upload_by_field   = array();
    if ($has_upload_folder) {
        foreach ((array)db_items(
            "SELECT id, upload_folder_id FROM form_fields
             WHERE page_id = '$page_id' AND form_type = 'custom'") as $u) {
            $upload_by_field[(int)$u['id']] = (int)$u['upload_folder_id'];
        }
    }

    // Options in one query rather than one per field.
    $ids = array();
    foreach ($rows as $r) $ids[] = (int)$r['id'];
    $options_by_field = array();
    if (!empty($ids)) {
        foreach ((array)db_items(
            "SELECT id, form_field_id, label, value, email_address, default_selected,
                    upload_folder_id, target_form_field_id, sort_order
             FROM form_field_options
             WHERE form_field_id IN (" . implode(',', $ids) . ")
             ORDER BY sort_order ASC, id ASC") as $o) {
            $options_by_field[(int)$o['form_field_id']][] = array(
                'id'            => (int)$o['id'],
                'label'         => (string)$o['label'],
                'value'         => (string)$o['value'],
                'email_address' => (string)$o['email_address'],
                'default'       => ((int)$o['default_selected'] === 1),
                'upload_folder' => (int)$o['upload_folder_id'],
                'trigger'       => pg_cf_option_trigger_text($o),
            );
        }
    }

    $out = array();
    foreach ($rows as $r) {
        $id = (int)$r['id'];
        $out[] = array(
            'id'              => $id,
            'name'            => (string)$r['name'],
            'label'           => (string)$r['label'],
            'type'            => (string)$r['type'],
            'required'        => ((int)$r['required'] === 1),
            'multiple'        => ((int)$r['multiple'] === 1),
            'office_use_only' => ((int)$r['office_use_only'] === 1),
            'wysiwyg'         => ((int)$r['wysiwyg'] === 1),
            // The stored value (0, 1, 2) and what it means for this field.
            'translate'       => isset($translate_by_field[$id]) ? $translate_by_field[$id] : 1,
            'translate_on'    => pg_tr_field_on(isset($translate_by_field[$id]) ? $translate_by_field[$id] : null, $r['office_use_only'], $collects),
            'kind'            => isset($kind_by_field[$id]) ? $kind_by_field[$id][0] : '',
            'reference_page_id' => isset($kind_by_field[$id]) ? $kind_by_field[$id][1] : 0,
            'rss_field'       => (string)$r['rss_field'],
            'contact_field'   => (string)$r['contact_field'],
            'default_value'   => (string)$r['default_value'],
            'folder_default'  => ((int)$r['use_folder_name_for_default_value'] === 1),
            'size'            => (int)$r['size'],
            'maxlength'       => (int)$r['maxlength'],
            'rows'            => (int)$r['rows'],
            'cols'            => (int)$r['cols'],
            'spacing_above'   => ((int)$r['spacing_above'] === 1),
            'spacing_below'   => ((int)$r['spacing_below'] === 1),
            'upload_folder'   => isset($upload_by_field[$id]) ? $upload_by_field[$id] : 0,
            'quiz_question'   => ((int)$r['quiz_question'] === 1),
            'quiz_answer'     => (string)$r['quiz_answer'],
            'information'     => (string)$r['information'],
            'regex'           => isset($validation_by_field[$id]) ? $validation_by_field[$id]['regex'] : '',
            'regex_message'   => isset($validation_by_field[$id]) ? $validation_by_field[$id]['message'] : '',
            'rules'           => pg_cf_visitor_rules(isset($rules_by_field[$id]) ? $rules_by_field[$id] : '', (string)$r['type']),
            'options'         => isset($options_by_field[$id]) ? $options_by_field[$id] : array(),
            // Marked as taken off the page with its answers kept.
            'retired'         => (isset($rules_by_field[$id]) && strpos($rules_by_field[$id], '"retired":true') !== false),
        );
    }
    return $out;
}

/**
 * Folders the operator may upload into, flat, for the field editor's pickers.
 *
 * Only folders they can actually edit: an upload folder they cannot manage is
 * not a folder they may send visitors' files to, which is the check
 * add_field.php makes at write time. Doing it here as well means the editor
 * never offers a choice the save would silently drop.
 */
function pg_cf_folder_options()
{
    $out  = array();
    $rows = db_items("SELECT folder_id, folder_name, folder_parent FROM folder ORDER BY folder_name ASC");
    if (!is_array($rows)) return $out;
    foreach ($rows as $r) {
        $id = (int)$r['folder_id'];
        if (function_exists('check_edit_access') && !check_edit_access($id)) continue;
        $out[] = array('id' => $id, 'name' => (string)$r['folder_name']);
    }
    return $out;
}

/**
 * Is this form's own page gone?
 *
 * A form belongs to a page: `custom_form.php` needs that page to check access
 * and to build the confirmation redirect, and the legacy form screens edit it
 * from there. So a form whose page has been deleted - or sent to the recycle
 * bin - is a form nothing renders and nobody can edit. THAT is the form a
 * widget may adopt.
 *
 * A form whose page is alive is off limits: adding or removing a field here
 * would change what the other page renders and validates, and that page would
 * start refusing submissions for a field it never draws. The editor shows it
 * read-only instead.
 */
function pg_cf_form_is_orphaned($page_id)
{
    $page_id = (int)$page_id;
    if ($page_id <= 0 || !pg_cf_page_form_ready()) return false;

    $row = db_item("SELECT page_id, page_folder FROM page WHERE page_id = '$page_id' LIMIT 1");
    if (!is_array($row)) return true;                       // page deleted outright

    if (function_exists('pg_recycle_bin_folder_ids')) {
        $binned = pg_recycle_bin_folder_ids();
        if (is_array($binned) && in_array((int)$row['page_folder'], array_map('intval', $binned), true)) {
            return true;                                    // page is in the recycle bin
        }
    }
    return false;
}

/**
 * The tables whose rows of a form are keyed by its page and move with it
 * when an orphaned form is adopted by another page. A renamed record's old
 * address names (form_old_address) are looked up by page and joined to
 * forms on page_id, so they move too, or the old addresses stop answering.
 * Pure.
 *
 * @param bool $old_address_ready whether form_old_address exists yet
 * @return string[]
 */
function pg_cf_adopt_tables($old_address_ready)
{
    $tables = array('custom_form_pages', 'form_fields', 'form_field_options', 'target_options', 'forms');
    if ($old_address_ready) $tables[] = 'form_old_address';
    return $tables;
}

/**
 * Move an orphaned form onto a page that now renders it.
 *
 * Everything moves together - the settings row, the fields, their options and
 * the submissions - because they are one record addressed by page_id. Moving
 * only the fields would leave the submissions pointing at a page that no
 * longer has a form, and the submissions list would go blank.
 *
 * Refused when the source page is alive: see pg_cf_form_is_orphaned().
 */
function pg_cf_adopt_form($from_page_id, $to_page_id, $user)
{
    $from = (int)$from_page_id;
    $to   = (int)$to_page_id;
    if ($from <= 0 || $to <= 0 || $from === $to) return false;
    if (!pg_cf_page_form_ready() || !pg_cf_form_is_orphaned($from)) return false;

    $target = db_item("SELECT page_id, page_folder, page_name, page_title FROM page WHERE page_id = '$to' LIMIT 1");
    if (!is_array($target)) return false;
    if (!pg_page_edit_access($target['page_id'], $target['page_folder'])) return false;

    // The destination must not already have a form of its own — merging two
    // field sets by name would silently join two histories of submissions.
    if (db_value("SELECT COUNT(*) FROM form_fields WHERE page_id = '$to'") > 0) return false;

    $name = trim((string)$target['page_title']);
    if ($name === '') $name = (string)$target['page_name'];

    if (db_value("SELECT COUNT(*) FROM custom_form_pages WHERE page_id = '$to'") > 0) {
        db("DELETE FROM custom_form_pages WHERE page_id = '$to'");
    }
    $old_address = function_exists('pg_record_old_address_ready') && pg_record_old_address_ready();
    foreach (pg_cf_adopt_tables($old_address) as $table) {
        db("UPDATE $table SET page_id = '$to' WHERE page_id = '$from'");
    }
    pg_cf_ensure_form_page($to, $name);

    log_activity(lang(array(
        'string' => 'orphaned form was moved to page ({var:1})',
        'vars'   => array($target['page_name']))), isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : '');
    return true;
}

/**
 * A row of a form table (form_fields, form_field_options, target_options)
 * as its copy for another page: every column of $row but its id, with
 * $over written on top, so a column a later upgrade adds is copied too.
 * Pure.
 *
 * @param array $row  a SELECT * row
 * @param array $over column => value
 * @return array
 */
function pg_cf_copy_row($row, $over)
{
    $row = (array)$row;
    unset($row['id']);
    foreach ((array)$over as $column => $value) $row[$column] = $value;
    return $row;
}

/**
 * Insert a pg_cf_copy_row() row and return its new id (0 on failure). A
 * NULL stays NULL (form_fields.rules).
 */
function pg_cf_insert_copied_row($table, $row)
{
    if (empty($row)) return 0;
    $cols = array();
    $vals = array();
    foreach ($row as $column => $value) {
        $cols[] = '`' . str_replace('`', '', (string)$column) . '`';
        $vals[] = ($value === null) ? 'NULL' : "'" . e((string)$value) . "'";
    }
    db("INSERT INTO `" . $table . "` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ")");
    return (int)mysqli_insert_id(db::$con);
}

/**
 * A form_field_options row as its copy: every column, $over on top, the
 * field moved to the copy's field and a pick list target to the copy's field
 * of that target (0 when the target is not copied). Pure.
 *
 * @param array $option    a SELECT * row
 * @param array $field_map original field id => the copy's field id
 * @param array $over      column => value (page_id or product_id)
 * @return array
 */
function pg_cf_copied_option_row($option, $field_map, $over)
{
    $over = (array)$over;
    $over['form_field_id'] = isset($field_map[(int)$option['form_field_id']]) ? $field_map[(int)$option['form_field_id']] : 0;
    if (array_key_exists('target_form_field_id', (array)$option)) {
        $target = (int)$option['target_form_field_id'];
        $over['target_form_field_id'] = isset($field_map[$target]) ? $field_map[$target] : 0;
    }
    return pg_cf_copy_row($option, $over);
}

/**
 * A target_options row (an option that shows another field) as its copy,
 * pointing at the copy's field and option; array() when either is not
 * copied, so the copy never reacts to a row of the original. Pure.
 *
 * @param array $trigger    a SELECT * row
 * @param array $field_map  original field id => the copy's field id
 * @param array $option_map original option id => the copy's option id
 * @param array $over       column => value
 * @return array
 */
function pg_cf_copied_trigger_row($trigger, $field_map, $option_map, $over)
{
    $field  = (int)$trigger['trigger_form_field_id'];
    $option = (int)$trigger['trigger_option_id'];
    if (!isset($field_map[$field]) || !isset($option_map[$option])) return array();
    $over = (array)$over;
    $over['trigger_form_field_id'] = $field_map[$field];
    $over['trigger_option_id']     = $option_map[$option];
    return pg_cf_copy_row($trigger, $over);
}

/**
 * Copy the choices and show/hide triggers of copied form fields. The rows
 * point at each other by id and every id changes in the copy, so the
 * fields are copied first (by the caller, which builds $field_map), then
 * the options, then the triggers through the option map. Used by a page
 * copy, a variant set's form template and both product copies.
 *
 * @param int[] $copied_ids original ids of the fields whose choices are copied
 * @param array $field_map  original field id => the copy's field id (may hold
 *                          more fields than $copied_ids, for pick list targets)
 * @param array $over       columns written on every copied row
 * @return array original option id => the copy's option id
 */
function pg_cf_copy_field_choices($copied_ids, $field_map, $over)
{
    $ids = array();
    foreach ((array)$copied_ids as $id) {
        if (isset($field_map[(int)$id])) $ids[] = (int)$id;
    }
    $option_map = array();
    if (!$ids) return $option_map;
    $in = implode(',', $ids);

    foreach ((array)db_items("SELECT * FROM form_field_options WHERE form_field_id IN ($in) ORDER BY form_field_id, sort_order, id") as $option) {
        $id = pg_cf_insert_copied_row('form_field_options', pg_cf_copied_option_row($option, $field_map, $over));
        if ($id > 0) $option_map[(int)$option['id']] = $id;
    }

    foreach ((array)db_items("SELECT * FROM target_options WHERE trigger_form_field_id IN ($in) ORDER BY id") as $trigger) {
        pg_cf_insert_copied_row('target_options', pg_cf_copied_trigger_row($trigger, $field_map, $option_map, $over));
    }

    return $option_map;
}

/**
 * The key that pairs a page's field with its duplicate's: the form type and
 * the lower-cased name. Names are unique within one form only, so an
 * Express Order page's shipping and billing forms may share one; the rows a
 * designed form widget writes are form type 'custom', like a classic custom
 * form page's, so they still pair by name. Pure.
 *
 * @param array $row a form_fields row ('form_type', 'name')
 * @return string
 */
function pg_cf_copy_field_key($row)
{
    return (string)(isset($row['form_type']) ? $row['form_type'] : '') . "\0"
        . mb_strtolower((string)(isset($row['name']) ? $row['name'] : ''), 'UTF-8');
}

/**
 * Copy a page's form fields to its duplicate (duplicate_page_f.php), with
 * every column: options with their administrator addresses, upload folders
 * and pick list targets, the targets' choices, quiz answers, RSS roles,
 * patterns and rules. A field whose name the copy already has is not copied
 * again: a designed form widget on the copied page wrote it
 * (pg_cf_reconcile_page_form()), and a W22b page keeps its classic layout
 * beside the widget, so only the rows the widget does not draw
 * (information, signature) come from here. A field is matched by its form
 * and name (pg_cf_copy_field_key()): an Express Order page's shipping and
 * billing forms may each hold a field of the same name. A pick list target
 * is the copy's field of the same form and name. Returns how many fields
 * were copied.
 *
 * @param int $from_page_id
 * @param int $to_page_id
 * @param int $user_id
 * @return int
 */
function pg_cf_copy_page_fields($from_page_id, $to_page_id, $user_id)
{
    $from = (int)$from_page_id;
    $to   = (int)$to_page_id;
    if ($from <= 0 || $to <= 0 || $from === $to) return 0;

    $have = array();
    foreach ((array)db_items("SELECT id, form_type, name FROM form_fields WHERE page_id = '$to'") as $row) {
        $have[pg_cf_copy_field_key($row)] = (int)$row['id'];
    }

    // Original field id => the copy's field id, for every field of the
    // original (those the widget wrote included, for the pick list targets).
    $field_map = array();
    $drawn     = array();
    $copied    = array();
    foreach ((array)db_items("SELECT * FROM form_fields WHERE page_id = '$from' ORDER BY sort_order, id") as $row) {
        $key = pg_cf_copy_field_key($row);
        if (isset($have[$key])) {
            $field_map[(int)$row['id']] = $have[$key];
            $drawn[] = (int)$row['id'];
            continue;
        }
        // Kept only for the answers it has, and the copy has none.
        if (isset($row['rules']) && strpos((string)$row['rules'], '"retired":true') !== false) continue;
        $id = pg_cf_insert_copied_row('form_fields', pg_cf_copy_row($row,
            array('page_id' => $to, 'user' => (int)$user_id, 'timestamp' => time())));
        if ($id <= 0) continue;
        $have[$key] = $id;
        $field_map[(int)$row['id']] = $id;
        $copied[] = (int)$row['id'];
    }

    pg_cf_copy_field_choices($copied, $field_map, array('page_id' => $to));
    pg_cf_copy_choice_settings($field_map, $drawn);

    return count($copied);
}

/**
 * The settings that name a field by id (schema_author 'field:<id>',
 * share_image_field_id) moved from the original form's fields to its
 * copy's: the copy's field of the same name, else the contact's author and
 * no share image field. Pure.
 *
 * @param array $settings  'schema_author' and/or 'share_image_field_id'
 * @param array $old_names original field id => field name
 * @param array $new_ids   lower-cased field name => the copy's field id
 * @return array the same keys, moved
 */
function pg_cf_copied_field_settings($settings, $old_names, $new_ids)
{
    $moved = function ($old_id) use ($old_names, $new_ids) {
        $old_id = (int)$old_id;
        if ($old_id <= 0 || !isset($old_names[$old_id])) return 0;
        $key = mb_strtolower((string)$old_names[$old_id], 'UTF-8');
        return isset($new_ids[$key]) ? (int)$new_ids[$key] : 0;
    };

    $out = array();
    if (array_key_exists('schema_author', $settings)) {
        $stored = trim((string)$settings['schema_author']);
        $out['schema_author'] = preg_match('/^field:([1-9][0-9]*)$/', $stored, $m)
            ? pg_blogposting_author_setting_value('field', $moved($m[1]))
            : $settings['schema_author'];
    }
    if (array_key_exists('share_image_field_id', $settings)) {
        $out['share_image_field_id'] = $moved($settings['share_image_field_id']);
    }
    return $out;
}

/**
 * Give a duplicated page's designed form the original form's settings
 * (notification and auto-reply e-mails, confirmation, fee, record pages...)
 * under the form name the caller made unique, before the page's first form
 * sync writes the fields (pg_cf_reconcile_page_form(), which then keeps
 * them). A classic custom form page copies its settings with the page type
 * properties instead. Returns the original's field names by id for
 * pg_cf_copy_form_field_settings(), or false when nothing was copied (no
 * original settings, or the copy already has a form).
 *
 * @param int    $from_page_id
 * @param int    $to_page_id
 * @param string $form_name
 * @return array|false
 */
function pg_cf_copy_form_settings($from_page_id, $to_page_id, $form_name)
{
    $from = (int)$from_page_id;
    $to   = (int)$to_page_id;
    if ($from <= 0 || $to <= 0 || $from === $to || !pg_cf_page_form_ready()) return false;
    if (db_value("SELECT COUNT(*) FROM custom_form_pages WHERE page_id = '$to'") > 0) return false;

    $row = db_item("SELECT * FROM custom_form_pages WHERE page_id = '$from' LIMIT 1");
    if (!is_array($row) || empty($row)) return false;

    pg_cf_insert_copied_row('custom_form_pages', pg_cf_copy_row($row, array(
        'page_id'   => $to,
        'form_name' => mb_substr((string)$form_name, 0, 100))));

    $names = array();
    foreach ((array)db_items("SELECT id, name FROM form_fields WHERE page_id = '$from' AND form_type = 'custom'") as $field) {
        $names[(int)$field['id']] = (string)$field['name'];
    }
    return $names;
}

/**
 * After the copy's fields are written, give their choices the original's
 * e-mail addresses, upload folders and pick list targets, and point its
 * settings that name a field by id at the copy's own fields
 * (pg_cf_copied_field_settings()).
 *
 * @param int   $to_page_id
 * @param array $old_names pg_cf_copy_form_settings()'s answer
 * @return void
 */
function pg_cf_copy_form_field_settings($to_page_id, $old_names)
{
    $to = (int)$to_page_id;
    if ($to <= 0 || !is_array($old_names)) return;

    $new_ids = array();
    foreach ((array)db_items("SELECT id, name FROM form_fields WHERE page_id = '$to' AND form_type = 'custom'") as $field) {
        $new_ids[mb_strtolower((string)$field['name'], 'UTF-8')] = (int)$field['id'];
    }
    $field_map = array();
    foreach ($old_names as $old_id => $name) {
        $key = mb_strtolower((string)$name, 'UTF-8');
        if (isset($new_ids[$key])) $field_map[(int)$old_id] = $new_ids[$key];
    }
    pg_cf_copy_choice_settings($field_map, array_keys($field_map));

    $columns = array();
    if (pg_schema_has('custom_form_pages', 'schema_author'))        $columns[] = 'schema_author';
    if (pg_schema_has('custom_form_pages', 'share_image_field_id')) $columns[] = 'share_image_field_id';
    if (!$columns) return;

    $row = db_item("SELECT " . implode(', ', $columns) . " FROM custom_form_pages WHERE page_id = '$to' LIMIT 1");
    if (!is_array($row)) return;

    $pairs = array();
    foreach (pg_cf_copied_field_settings($row, $old_names, $new_ids) as $column => $value) {
        $pairs[] = $column . " = '" . e((string)$value) . "'";
    }
    if ($pairs) db("UPDATE custom_form_pages SET " . implode(', ', $pairs) . " WHERE page_id = '$to' LIMIT 1");
}

/**
 * The form-level settings of a page, for the editor.
 *
 * Read from `custom_form_pages` rather than kept on the widget: the form
 * belongs to the PAGE, and the same widget placed on two pages must not make
 * them share one notification address.
 */
function pg_cf_load_page_form_settings($page_id)
{
    $page_id  = (int)$page_id;
    $defaults = array(
        'exists' => false, 'orphan' => false, 'form_name' => '', 'enabled' => 1, 'quiz' => 0,
        'notify_email' => '', 'notify_subject' => '', 'notify_page_id' => 0,
        'confirm_email' => 0, 'confirm_subject' => '', 'confirm_page_id' => 0,
        'confirmation_message' => '', 'confirmation_page_id' => 0, 'contact_group_id' => 0,
        'return_type' => 'custom_form', 'return_message' => '', 'return_page_id' => 0,
        'membership' => 0, 'membership_days' => 0, 'auto_registration' => 0,
        'pretty_urls' => 0, 'double_opt_in' => 0, 'collection' => 0,
        'schema_type' => 'BlogPosting', 'schema_author' => 'contact', 'share_image_field' => '',
        'payment' => pg_form_fee_settings_decode(null),
        // "Waits for a reply" (includes/fn/form_reply.php): the designer
        // draws its switch only while this is not null, so before the
        // 11.0.312 column it is null and nothing is written from there.
        'awaits_reply' => pg_cf_awaits_reply_ready() ? 2 : null,
        'content_form' => 0,
        'choice_mail'  => array(),
    );
    if ($page_id <= 0 || !pg_cf_page_form_ready()) return $defaults;
    // The 11.0.27 column is read once it is there.
    $double_opt_in_ready = pg_fs_ready();

    $row = db_item(
        "SELECT form_name, enabled, quiz, save, auto_registration,
                administrator_email, administrator_email_to_email_address, administrator_email_subject,
                administrator_email_format, administrator_email_page_id,
                submitter_email, submitter_email_subject, submitter_email_format, submitter_email_page_id,
                confirmation_type, confirmation_message, confirmation_page_id, contact_group_id,
                return_type, return_message, return_page_id,
                membership, membership_days, pretty_urls" . ($double_opt_in_ready ? ', double_opt_in' : '')
                . (pg_coll_ready() ? ', collection' : '')
                . (pg_record_schema_type_setting_ready() ? ', schema_type' : '')
                . (pg_blogposting_author_setting_ready() ? ', schema_author' : '')
                . (pg_record_share_image_setting_ready() ? ', share_image_field_id' : '')
                . (pg_form_payment_ready() ? ', payment' : '')
                . ($defaults['awaits_reply'] !== null ? ', awaits_reply' : '') . "
         FROM custom_form_pages WHERE page_id = '$page_id' LIMIT 1");
    if (!is_array($row)) return $defaults;

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/blog_form.php');

    return array(
        'exists'               => true,
        // An orphan may be adopted by the page that renders it; a form whose
        // own page is alive may only be looked at from here.
        'orphan'               => pg_cf_form_is_orphaned($page_id),
        'form_name'            => (string)$row['form_name'],
        'enabled'              => (int)$row['enabled'] === 1 ? 1 : 0,
        'quiz'                 => (int)$row['quiz'] === 1 ? 1 : 0,
        'notify_email'         => ((int)$row['administrator_email'] === 1)
                                      ? (string)$row['administrator_email_to_email_address'] : '',
        'notify_subject'       => (string)$row['administrator_email_subject'],
        // A page sent as the e-mail (HTML); zero is the plain field list.
        'notify_page_id'       => ((string)$row['administrator_email_format'] === 'html')
                                      ? (int)$row['administrator_email_page_id'] : 0,
        'confirm_email'        => (int)$row['submitter_email'] === 1 ? 1 : 0,
        'confirm_subject'      => (string)$row['submitter_email_subject'],
        'confirm_page_id'      => ((string)$row['submitter_email_format'] === 'html')
                                      ? (int)$row['submitter_email_page_id'] : 0,
        'confirmation_message' => (string)$row['confirmation_message'],
        // "Next page": where the visitor lands after submitting. Zero means
        // the message above is shown instead.
        'confirmation_page_id' => ((string)$row['confirmation_type'] === 'page')
                                      ? (int)$row['confirmation_page_id'] : 0,
        // What a signed-in visitor who already sent the form gets.
        'return_type'          => pg_cf_return_type_shown($row['return_type'], $row['return_message'], $row['return_page_id']),
        'return_message'       => (string)$row['return_message'],
        'return_page_id'       => (int)$row['return_page_id'],
        'contact_group_id'     => (int)$row['contact_group_id'],
        'membership'           => (int)$row['membership'] === 1 ? 1 : 0,
        'membership_days'      => (int)$row['membership_days'],
        'auto_registration'    => (int)$row['auto_registration'] === 1 ? 1 : 0,
        // Records addressed by their name (/<page>/<title>) rather than by
        // their reference code; the name comes from the Title field.
        'pretty_urls'          => (int)$row['pretty_urls'] === 1 ? 1 : 0,
        // The contact joins the group only through the link mailed to it.
        'double_opt_in'        => ($double_opt_in_ready && (int)$row['double_opt_in'] === 1) ? 1 : 0,
        // A collection: its records are items other forms' records may
        // point at (includes/fn/collections.php).
        'collection'           => (isset($row['collection']) && (int)$row['collection'] === 1) ? 1 : 0,
        // How the structured data of the record pages names them
        // (includes/fn/seo.php); BlogPosting before the 11.0.55 column.
        'schema_type'          => pg_record_schema_type($row['schema_type'] ?? ''),
        // Who the record pages' structured data names as the author, with a
        // field by its name: the editor knows its controls by name, and a
        // field made in this very save has no id yet. The save turns the
        // name back into the id (pg_cf_template_schema_author()).
        'schema_author'        => pg_cf_editor_schema_author($row['schema_author'] ?? '', function ($field_id) use ($page_id) {
            return (string)db_value("SELECT name FROM form_fields
                                     WHERE id = '" . (int)$field_id . "' AND page_id = '$page_id' AND form_type = 'custom' LIMIT 1");
        }),
        // The file field whose upload is the record pages' share image, by
        // its name as above; '' is the RSS media field (includes/fn/seo.php).
        'share_image_field'    => ((int)($row['share_image_field_id'] ?? 0) > 0)
                                      ? (string)db_value("SELECT name FROM form_fields
                                                          WHERE id = '" . (int)$row['share_image_field_id'] . "' AND page_id = '$page_id'
                                                            AND form_type = 'custom' AND type = 'file upload' LIMIT 1")
                                      : '',
        // The fee (includes/fn/form_payments.php); product_id 0 is none.
        'payment'              => pg_form_fee_settings_decode($row['payment'] ?? null),
        // 1 waits, 0 does not, 2 not chosen (its fields decide); null before
        // the column, which hides the designer's switch.
        'awaits_reply'         => ($defaults['awaits_reply'] !== null) ? pg_form_awaits_reply_stored($row['awaits_reply'] ?? null) : null,
        // The blog form waits for no reply and is not offered the switch; a
        // collection is told by 'collection' above.
        'content_form'         => ($page_id === (int)pg_blog_form_page_id()) ? 1 : 0,
        // Who gets the answer of each choice.
        'choice_mail'          => pg_cf_choice_mail_load($page_id),
    );
}

/**
 * custom_form_pages.schema_author as the designer's form settings hold it:
 * 'contact', 'organization' or 'field:<field name>'. A field the form no
 * longer has is the contact, as the record pages read it
 * (pg_blogposting_author_choice()).
 *
 * Pure apart from $name_of.
 *
 * @param string   $stored   custom_form_pages.schema_author
 * @param callable $name_of  function ($field_id): the form field's name, '' when there is none
 */
function pg_cf_editor_schema_author($stored, $name_of)
{
    $choice = pg_blogposting_author_choice($stored);
    if ($choice['source'] !== 'field') return $choice['source'];
    $name = (string)$name_of($choice['field_id']);
    return ($name !== '') ? 'field:' . $name : 'contact';
}

// `form_fields` grew columns over twenty years and not every installation has
// all of them. Probed once per column per request, same shape as
// waf_table_has_column().
function pg_cf_form_fields_has_column($column)
{
    static $seen = array();
    if (isset($seen[$column])) return $seen[$column];
    $seen[$column] = false;
    if (!db::$con) return false;
    $r = db_q("SHOW COLUMNS FROM form_fields WHERE Field = ?", array((string)$column));
    $seen[$column] = ($r && mysqli_num_rows($r) > 0);
    return $seen[$column];
}

// The conditional-display rule an option carries, rebuilt in the "field=a,b"
// text the legacy screen accepts so the editor can show and re-save it
// without a second UI for `target_options`.
function pg_cf_option_trigger_text($option_row)
{
    $target = (int)(isset($option_row['target_form_field_id']) ? $option_row['target_form_field_id'] : 0);
    if ($target <= 0) return '';
    $name = (string)db_value("SELECT name FROM form_fields WHERE id = '$target' LIMIT 1");
    if ($name === '') return '';
    $values = db_values("SELECT value FROM target_options
                         WHERE trigger_option_id = '" . (int)$option_row['id'] . "'
                         ORDER BY id ASC");
    if (!is_array($values) || empty($values)) return '';
    return $name . '=' . implode(',', $values);
}

/**
 * The name a form is given when another form already holds it: "[2]", "[3]"
 * and on after the first 90 characters, while a page outside $share_with
 * holds it. $names_by_page is page_id => form_name of the forms that may
 * clash. The pages of one form widget share one name; every other form is
 * numbered. Pure; pg_cf_free_form_name() reads the names.
 */
function pg_cf_number_form_name($form_name, $names_by_page, $share_with = array())
{
    $form_name = trim((string)$form_name);
    if ($form_name === '') $form_name = 'Form';
    $share = array();
    foreach ((array)$share_with as $pid) $share[(int)$pid] = true;
    $held = array();
    foreach ((array)$names_by_page as $pid => $name) {
        if (isset($share[(int)$pid])) continue;
        $held[mb_strtolower(trim((string)$name), 'UTF-8')] = true;
    }
    $base = mb_substr($form_name, 0, 90);
    $try  = $base;
    for ($n = 2; $n < 100; $n++) {
        if (!isset($held[mb_strtolower($try, 'UTF-8')])) break;
        $try = $base . '[' . $n . ']';
    }
    return $try;
}

/**
 * pg_cf_number_form_name() over the forms whose name starts like this one.
 */
function pg_cf_free_form_name($form_name, $share_with = array())
{
    $form_name = trim((string)$form_name);
    if ($form_name === '') $form_name = 'Form';
    $like  = addcslashes(mb_substr($form_name, 0, 90), '\\%_');
    $names = array();
    foreach ((array)db_items("SELECT page_id, form_name FROM custom_form_pages
                              WHERE form_name LIKE '" . e($like) . "%'") as $row) {
        $names[(int)$row['page_id']] = (string)$row['form_name'];
    }
    return pg_cf_number_form_name($form_name, $names, $share_with);
}

// Make sure `custom_form_pages` has a row for this page, and that the form is
// enabled - custom_form.php refuses a submission when it is not, and a form
// the operator just drew is a form they want to receive.
//
// The column list is read from the table rather than written out: this table
// has grown for twenty years and carries columns some installations do not,
// and a NOT NULL column with no default would otherwise fail the INSERT under
// strict mode. Only the three columns we actually mean are given values; the
// rest get a type-appropriate empty so the row can exist.
function pg_cf_ensure_form_page($page_id, $form_name, $share_with = array())
{
    $page_id = (int)$page_id;
    if ($page_id <= 0) return false;

    $existing = db_value("SELECT page_id FROM custom_form_pages WHERE page_id = '$page_id' LIMIT 1");
    if ($existing !== '' && $existing !== null) {
        // Never overwrite a form_name the operator typed on the legacy screen.
        db("UPDATE custom_form_pages SET enabled = '1' WHERE page_id = '$page_id' AND enabled = '0'");
        return true;
    }

    // Form names are treated as unique across the site (the form screens
    // number duplicates the same way), and the name is what an operator picks
    // the form by on every other screen. Two forms called "İletişim" is a
    // support call waiting to happen.
    // The pages of one form widget ($share_with) may hold one name: they are
    // one form in the lists (pg_cf_number_form_name()).
    $form_name = pg_cf_free_form_name($form_name, $share_with);

    $cols = db_items("SHOW COLUMNS FROM custom_form_pages");
    if (!is_array($cols) || empty($cols)) return false;

    $names  = array();
    $values = array();
    foreach ($cols as $c) {
        $field = isset($c['Field']) ? (string)$c['Field'] : '';
        if ($field === '' || $field === 'id') continue;                 // auto-increment
        if (strpos((string)$c['Extra'], 'auto_increment') !== false) continue;

        // Values we actually mean. The confirmation defaults matter: with an
        // empty confirmation_type custom_form.php has nothing to show the
        // visitor after a successful submission, and a form that thanks
        // nobody looks broken even when it worked.
        $meant = array(
            'page_id'                    => (string)$page_id,
            'form_name'                  => $form_name,
            'enabled'                    => '1',
            'confirmation_type'          => 'message',
            'confirmation_message'       => lang('Thank you. Your message has been received.'),
            'return_type'                => 'custom_form',
            'submitter_email_format'     => 'plain_text',
            'administrator_email_format' => 'plain_text',
            'submit_button_label'        => lang('Submit'),
        );
        if (array_key_exists($field, $meant)) {
            $names[]  = $field;
            $values[] = "'" . e($meant[$field]) . "'";
            continue;
        }

        // Nullable or defaulted columns can be left out entirely.
        if (strtoupper((string)$c['Null']) === 'YES') continue;
        if ($c['Default'] !== null) continue;

        $type = strtolower((string)$c['Type']);
        $names[] = $field;
        if (strpos($type, 'int') === 0 || strpos($type, 'tinyint') === 0
            || strpos($type, 'smallint') === 0 || strpos($type, 'mediumint') === 0
            || strpos($type, 'bigint') === 0 || strpos($type, 'decimal') === 0
            || strpos($type, 'float') === 0 || strpos($type, 'double') === 0) {
            $values[] = "'0'";
        } elseif (strpos($type, 'datetime') === 0 || strpos($type, 'timestamp') === 0) {
            $values[] = "'0000-00-00 00:00:00'";
        } elseif (strpos($type, 'date') === 0) {
            $values[] = "'0000-00-00'";
        } else {
            $values[] = "''";
        }
    }
    if (empty($names)) return false;

    db("INSERT INTO custom_form_pages (" . implode(', ', $names) . ") VALUES (" . implode(', ', $values) . ")");
    return true;
}

/**
 * The notification e-mail body a form gets when nobody has written one.
 *
 * `get_variable_submitted_form_data_for_content()` replaces ^^field_name^^
 * with the submitted value, and does nothing at all to an empty body - so a
 * form with no body sends a blank e-mail. Listing the fields is the only
 * default that is actually useful, and it is exactly what the operator would
 * have typed.
 */
function pg_cf_default_email_body($fields)
{
    $lines = array();
    foreach ((array)$fields as $f) {
        $name  = isset($f['name'])  ? (string)$f['name']  : '';
        $label = isset($f['label']) ? (string)$f['label'] : $name;
        if ($name === '') continue;
        $lines[] = $label . ': ^^' . $name . '^^';
    }
    return implode("\n", $lines);
}

/**
 * Whether a body is still the list pg_cf_default_email_body() wrote for these
 * fields, in their order. The save asks it before it writes the list anew, so
 * a list the operator changed is kept. Pure.
 *
 * @param string $body
 * @param array  $fields rows with `name`, `label` and `optional`: true for a
 *                       field whose line may be missing
 * @return bool
 */
function pg_cf_list_is_generated($body, $fields)
{
    $rest = trim(str_replace(array("\r\n", "\r"), "\n", (string)$body));
    if ($rest === '') return false;

    $rest .= "\n";
    foreach ((array)$fields as $f) {
        $line = trim(pg_cf_default_email_body(array($f)));
        if ($line === '') continue;
        if (strncmp($rest, $line . "\n", strlen($line) + 1) === 0) {
            $rest = (string)substr($rest, strlen($line) + 1);
        } elseif (empty($f['optional'])) {
            return false;
        }
    }
    return $rest === '';
}

/**
 * A text without the blanks at its ends, the no-break space and the writing
 * direction marks a translation may bring among them. Pure.
 */
function pg_cf_line_trim($text)
{
    $blank = '(?:\s|\xC2\xA0|\xE2\x80[\x8E\x8F\xAF])+';
    return (string)preg_replace(array('/^' . $blank . '/', '/' . $blank . '$/D'), '', (string)$text);
}

/**
 * Whether a plain text body is an automatic list: nothing but lines of one
 * field each, blank lines aside. A line is `^^field^^`, with or without a
 * label ending in a colon before it and a format (`%%relative%%`) right behind
 * it, as get_variable_submitted_form_data_for_content() reads one; the field
 * need not exist. One other line and the body is somebody's own text. Pure.
 */
function pg_cf_is_field_list($body)
{
    $found = false;
    foreach (preg_split('/\r\n|\r|\n/', (string)$body) as $line) {
        $line = pg_cf_line_trim($line);
        if ($line === '') continue;

        $parts = explode('^^', $line);
        if (count($parts) !== 3 || $parts[1] === '') return false;
        if ($parts[2] !== '' && !preg_match('/^%%(?:(?!%%).)*%%$/D', $parts[2])) return false;

        // The wide colon is the one of a Chinese or Japanese translation.
        $label = pg_cf_line_trim($parts[0]);
        if ($label !== '' && substr($label, -1) !== ':' && substr($label, -3) !== "\xEF\xBC\x9A") return false;
        $found = true;
    }
    return $found;
}

/**
 * An automatic list without the lines of the fields marked "Hide This Field
 * from Submitter": the sender's copy of a form holds only the fields the
 * visitor sees. A list with no such line comes back as it is, one with
 * nothing else comes back empty. Pure.
 *
 * @param string $body
 * @param array  $fields rows with `name` and `office_use_only`
 * @return string
 */
function pg_cf_sender_list($body, $fields)
{
    $body = (string)$body;
    $office = array();
    foreach ((array)$fields as $f) {
        if (!empty($f['office_use_only'])) $office[(string)$f['name']] = true;
    }

    $kept = array();
    $left_out = false;
    $after_left_out = false;
    foreach (preg_split('/\r\n|\r|\n/', $body) as $line) {
        preg_match_all('/\^\^(.*?)\^\^/', $line, $names);
        if (array_intersect_key(array_flip($names[1]), $office)) {
            $left_out = $after_left_out = true;
            continue;
        }
        // The blank line under a line left out goes with it when there is
        // one above already.
        $blank = (pg_cf_line_trim($line) === '');
        if ($blank && $after_left_out && (!$kept || pg_cf_line_trim(end($kept)) === '')) continue;
        $after_left_out = false;
        $kept[] = $line;
    }
    if (!$left_out) return $body;

    return rtrim(implode((strpos($body, "\r\n") !== false) ? "\r\n" : "\n", $kept));
}

/**
 * A form page's fields as the e-mail lists read them.
 *
 * @return array rows with `name`, `label` and `office_use_only`
 */
function pg_cf_list_fields($page_id)
{
    $page_id = (int)$page_id;
    if ($page_id <= 0) return array();

    $fields = db_items(
        "SELECT id, name, label, office_use_only" . (pg_schema_has('form_fields', 'rules') ? ", rules" : "") . " FROM form_fields
         WHERE page_id = '$page_id' AND form_type = 'custom'
             AND name != '' AND type != 'information'
         ORDER BY sort_order ASC, id ASC");
    return is_array($fields) ? pg_cf_asked_fields($fields, $page_id) : array();
}

/**
 * Whether the sender's copy leaves lines out of this body, which the form's
 * settings then say beside it.
 */
function pg_cf_sender_list_shortened($page_id, $body)
{
    return pg_cf_is_field_list($body) && pg_cf_sender_list($body, pg_cf_list_fields($page_id)) !== (string)$body;
}

/**
 * The plain text body a submission e-mail goes out with.
 *
 * The mailer refuses an empty message, so an empty body sat in the mail
 * queue until its retries ran out and nobody got the e-mail. A body left
 * empty is replaced by the form's fields, the way the visual editor writes
 * it; a form without a named field still names the submission. Labels come
 * from the legacy field screen too, where they may be empty or end in a
 * colon. $fields: rows with `name`, `label` and `office_use_only`. The
 * submitter's copy ($for_submitter) leaves out the fields marked "Hide This
 * Field from Submitter": the visitor never saw them, and the site fills
 * their values in for the office.
 */
function pg_cf_email_body_fallback($body, $fields, $for_submitter = false)
{
    if (trim((string)$body) !== '') return (string)$body;

    $rows = array();
    foreach ((array)$fields as $f) {
        $name = isset($f['name']) ? (string)$f['name'] : '';
        if ($name === '') continue;
        if ($for_submitter && !empty($f['office_use_only'])) continue;
        $label = rtrim(trim(strip_tags(isset($f['label']) ? (string)$f['label'] : '')), ': ');
        $rows[] = array('name' => $name, 'label' => ($label !== '') ? $label : $name);
    }

    $default = pg_cf_default_email_body($rows);
    if ($default !== '') return $default;

    return lang('Reference Code') . ': ^^reference_code^^' . "\n"
        . lang('Date Submitted') . ': ^^submitted_date_and_time^^';
}

/**
 * pg_cf_email_body_fallback() for a form page. $for_submitter: the e-mail
 * goes to the submitter, and the fields' labels read in their language, as on
 * the form; an automatic list goes through pg_cf_sender_list(), and a body
 * somebody wrote is sent as written. $body may be a translation, whose lines
 * can lose the list's shape: it is a list as well when the stored body is one.
 */
function pg_cf_email_body_or_default($page_id, $body, $for_submitter = false)
{
    $page_id = (int)$page_id;
    $body = (string)$body;
    $written = (trim($body) !== '');
    if ($written && (!$for_submitter || $page_id <= 0)) return $body;

    if ($written && !pg_cf_is_field_list($body)
        && !pg_cf_is_field_list(db_value("SELECT submitter_email_body FROM custom_form_pages WHERE page_id = '$page_id' LIMIT 1"))) {
        return $body;
    }

    $fields = pg_cf_list_fields($page_id);
    if ($written) {
        $body = pg_cf_sender_list($body, $fields);
        if (trim($body) !== '') return $body;
    }
    if ($for_submitter && function_exists('pg_tr_text')) {
        foreach ($fields as $i => $field) {
            $label = (string)$field['label'];
            $fields[$i]['label'] = (string)pg_tr_text($label, (strpos($label, '<') === false) ? 'text' : 'inline');
        }
    }
    return pg_cf_email_body_fallback($body, $fields, $for_submitter);
}

/**
 * Whether a submission ends on the form's confirmation message rather than
 * on its next page.
 *
 * A next page that was never chosen, has been deleted since or is in the
 * Recycle Bin used to send the visitor to the home page, or to a binned page
 * in a private folder, without a word; the message is shown instead.
 * Deleting a page in the panel keeps its row and moves it into the bin
 * (pg_recycle_page()), so the row alone does not prove the page is on the
 * site. The page is looked up only when a next page is chosen.
 */
function pg_cf_confirmation_shows_message($type, $page_id)
{
    if ((string)$type !== 'page') return true;
    $page_id = (int)$page_id;
    if ($page_id <= 0) return true;
    if (!db_value("SELECT COUNT(*) FROM page WHERE page_id = '$page_id'")) return true;
    return function_exists('pg_recycle_page_binned') && pg_recycle_page_binned($page_id);
}

/**
 * Whether the registration folder gate lets a visitor without a session
 * through to a custom form's confirmation page: the request must carry the
 * reference code (r=) of a form this session submitted. A form that opens an
 * account on its first submission puts its own thank-you page behind sign-in
 * otherwise. The record shown there keeps its own submitter_only rule.
 * Codes compare as strings, strictly.
 */
function pg_cf_submitter_gate_pass($is_confirmation_page, $code, $session_codes)
{
    if (!$is_confirmation_page) return false;
    if (!is_string($code) || $code === '') return false;
    if (!is_array($session_codes)) return false;
    foreach ($session_codes as $known) {
        if (is_scalar($known) && (string)$known === $code) return true;
    }
    return false;
}

/**
 * pg_cf_submitter_gate_pass() for the requested page: whether the page is a
 * custom form's confirmation page (its main or its alternative one) is looked
 * up only when the request and the session both carry a code.
 */
function pg_cf_registration_gate_lets_submitter($page_id)
{
    $code = isset($_GET['r']) ? $_GET['r'] : null;
    $codes = isset($_SESSION['software']['submitted_form_reference_codes'])
        ? $_SESSION['software']['submitted_form_reference_codes'] : null;
    if (!pg_cf_submitter_gate_pass(true, $code, $codes)) return false;
    $page_id = (int)$page_id;
    if ($page_id <= 0) return false;
    $is_confirmation = (bool)db_value(
        "SELECT COUNT(*) FROM custom_form_pages
         WHERE confirmation_page_id = '$page_id' OR confirmation_alternative_page_id = '$page_id'");
    return pg_cf_submitter_gate_pass($is_confirmation, $code, $codes);
}

/**
 * The confirmation message as the visitor sees it: an empty one would leave
 * the page blank where the form was, so it says thank you instead.
 */
function pg_cf_confirmation_message_or_default($message)
{
    return pg_cf_message_has_content($message) ? (string)$message : lang('Thank you. Your message has been received.');
}

/**
 * Whether a message typed in the rich text editor shows anything: an empty
 * one is stored as <p></p> or a non-breaking space. Pure.
 */
function pg_cf_message_has_content($message)
{
    return trim(str_replace("\xC2\xA0", ' ', html_entity_decode(strip_tags((string)$message, '<img><iframe><video>'), ENT_QUOTES, 'UTF-8'))) !== '';
}

/**
 * What a form shows in place of itself to a visitor who already sent it
 * ("If User has already submitted form in the past, then show"): 'message',
 * 'page', or '' for the form. The classic form page, the designed form and
 * custom_form.php all ask here, so what is not drawn is not accepted. Pure.
 *
 * The setting counts only with something to show: every form the designer
 * created up to 2026.11.0 carries 'message' with an empty text.
 *
 * @param  array    $form         return_type, return_message, return_page_id
 * @param  bool     $signed_in
 * @param  bool     $sees_form    staff from the panel, the editor
 * @param  callable $answers      how many answers the visitor sent
 * @param  callable $page_on_site whether the page to show is on the site
 * @return string
 */
function pg_cf_answered_before($form, $signed_in, $sees_form, $answers, $page_on_site)
{
    if (!is_array($form) || !$signed_in || $sees_form) return '';
    $show = pg_cf_return_type_shown($form['return_type'] ?? '', $form['return_message'] ?? '', $form['return_page_id'] ?? 0);
    if ($show === 'custom_form') return '';
    if ((int)$answers() <= 0) return '';
    if ($show === 'page' && !$page_on_site()) return '';
    return $show;
}

/**
 * The stored return_type as it takes effect: a message without a text and a
 * page never chosen are the form itself. Pure.
 */
function pg_cf_return_type_shown($type, $message, $page_id)
{
    if ((string)$type === 'message' && pg_cf_message_has_content($message)) return 'message';
    if ((string)$type === 'page' && (int)$page_id > 0) return 'page';
    return 'custom_form';
}

/**
 * The condition of the records that count as a visitor's answers to a form.
 * A draft saved for later is none, and neither is a record whose fee was
 * never paid, also once its order is cancelled (no longer "unpaid" in the
 * lists: pg_form_payment_unpaid_where()); a fee paid and given back leaves
 * paid_at, so that record goes on counting. $drafts keeps the drafts, for the classic page that leads a visitor
 * back to one. Pure.
 */
function pg_cf_answers_where($page_id, $user_id, $drafts, $payment_ready)
{
    return "(forms.page_id = '" . (int)$page_id . "') AND (forms.user_id = '" . (int)$user_id . "')"
        . ($drafts ? '' : " AND (forms.complete = '1')")
        . ($payment_ready ? ' AND NOT (forms.order_id > 0 AND forms.paid_at = 0)' : '');
}

/**
 * pg_cf_answered_before() for the signed-in visitor of this request.
 *
 * @param  int   $page_id            the form's page
 * @param  array $form               its return_* columns
 * @param  bool  $sees_form
 * @param  bool  $drafts_open_page   the classic page: 'page' leads to a draft as well
 * @return array show ('', 'message', 'page'), page_id and url of the page
 */
function pg_cf_answered_screen($page_id, $form, $sees_form, $drafts_open_page = false)
{
    $page_id = (int)$page_id;
    $result = array('show' => '', 'page_id' => 0, 'url' => '');
    if ($page_id <= 0 || !is_array($form)) return $result;

    $user_id = (defined('USER_LOGGED_IN') && USER_LOGGED_IN && defined('USER_ID')) ? (int)USER_ID : 0;
    $where = pg_cf_answers_where($page_id, $user_id,
        $drafts_open_page && (string)($form['return_type'] ?? '') === 'page', pg_form_payment_ready());
    $target = 0;

    $result['show'] = pg_cf_answered_before($form, $user_id > 0, $sees_form,
        function () use ($where) {
            return db_value("SELECT COUNT(*) FROM forms WHERE $where");
        },
        function () use ($form, $page_id, &$target) {
            $target = pg_cf_return_target($form);
            // The form's own page would lead to itself without end.
            return $target !== $page_id && !pg_cf_confirmation_shows_message('page', $target);
        });
    if ($result['show'] !== 'page') return $result;

    $result['page_id'] = $target;
    $result['url'] = URL_SCHEME . HOSTNAME . PATH . encode_url_path(get_page_name($target));
    // A form item view shows the visitor's own latest record.
    if ((string)db_value("SELECT page_type FROM page WHERE page_id = '$target'") === 'form item view'
        || pg_sw_page_widget($target, 'form_item_view')) {
        $result['url'] .= '?r=' . urlencode((string)db_value(
            "SELECT forms.reference_code FROM forms WHERE $where ORDER BY forms.submitted_timestamp DESC, forms.id DESC LIMIT 1"));
    }
    return $result;
}

/**
 * The page an answered form leads to: the alternative page for a visitor in
 * its contact group while that page is on the site, else the return page.
 */
function pg_cf_return_target($form)
{
    $group = (int)($form['return_alternative_page_contact_group_id'] ?? 0);
    $other = (int)($form['return_alternative_page_id'] ?? 0);
    if ((int)($form['return_alternative_page'] ?? 0) === 1 && $group > 0 && $other > 0
        && defined('USER_CONTACT_ID') && (int)USER_CONTACT_ID > 0
        && !pg_cf_confirmation_shows_message('page', $other)
        && db_value("SELECT COUNT(*) FROM contact_groups WHERE id = '$group'") > 0
        && db_value("SELECT COUNT(*) FROM contacts_contact_groups_xref WHERE (contact_id = '" . (int)USER_CONTACT_ID . "') AND (contact_group_id = '$group')") > 0) {
        return $other;
    }
    return (int)($form['return_page_id'] ?? 0);
}

/** Whether the address a form was drawn on is the panel's link to it. Pure. */
function pg_cf_answered_from_panel($address)
{
    if (!is_string($address)) return false;
    $query = array();
    parse_str((string)parse_url($address, PHP_URL_QUERY), $query);
    return ($query['from'] ?? '') === 'control_panel';
}

/** That address without the panel's mark, where the message is shown. Pure. */
function pg_cf_answered_address($address)
{
    return rtrim((string)preg_replace('/(?<=[?&])from=control_panel(?:&|$)/', '', (string)$address), '?&');
}

/**
 * What the legacy page screen refuses to save for a custom form: an e-mail
 * that is switched on with a broken address or with nothing to send (plain
 * text without a body, HTML without a page) and a "Next Page" confirmation
 * without a page. Only the
 * 'page' confirmation type needs a page: an empty or missing type is the
 * message, as on submit (pg_cf_confirmation_shows_message()).
 *
 * $settings: the 'custom form' properties of
 * pg_page_form_type_properties_from_post(). $page_exists: callable that
 * answers whether a page id names a page on the site, neither deleted nor in
 * the Recycle Bin. Returns the screen's
 * field id => message, in the order of the screen.
 */
function pg_cf_legacy_settings_errors($settings, $page_exists)
{
    $errors = array();
    $value = function ($key) use ($settings) {
        return isset($settings[$key]) ? (string)$settings[$key] : '';
    };

    // The addresses of each e-mail, one address per box (a blank box is allowed).
    $addresses = array(
        'submitter' => array('submitter_email_from_email_address'),
        'administrator' => array('administrator_email_to_email_address', 'administrator_email_bcc_email_address'),
    );

    foreach (array('submitter' => lang('E-mail Submitter'), 'administrator' => lang('E-mail Administrator')) as $who => $label) {
        if ($value($who . '_email') !== '1') continue;

        $typed = array();
        foreach ($addresses[$who] as $key) {
            $typed['custom_form_' . $key] = $value($key);
        }
        $errors += pg_email_field_errors($typed);

        // custom_form.php sends plain text only for 'plain_text'; anything else is the page.
        if ($value($who . '_email_format') === 'plain_text') {
            if (trim($value($who . '_email_body')) === '') {
                $errors['custom_form_' . $who . '_email_body'] = lang(array(
                    'string' => '{var:1} is on with the Plain Text format, but its Body is empty. Write the body of the e-mail, or choose HTML and select a page.',
                    'vars' => array($label)));
            }
        } elseif (!call_user_func($page_exists, (int)$value($who . '_email_page_id'))) {
            $errors['custom_form_' . $who . '_email_page_id'] = lang(array(
                'string' => '{var:1} is on with the HTML format, but no page is selected. Select the page to send, or choose Plain Text and write a body.',
                'vars' => array($label)));
        }
    }

    if ($value('confirmation_type') === 'page' && !call_user_func($page_exists, (int)$value('confirmation_page_id'))) {
        $errors['custom_form_confirmation_page_id'] = lang('The Confirmation Type is Next Page, but no page is selected. Select the page the visitor goes to after submitting, or choose Message.');
    }

    return $errors;
}

/**
 * Whether custom_form_pages carries awaits_reply (2026.11.0, 11.0.312).
 * Files land before the upgrade runs, so the column is probed before it is
 * written.
 */
function pg_cf_awaits_reply_ready()
{
    return pg_schema_has('custom_form_pages', 'awaits_reply');
}

/**
 * A form's "waits for a reply" choice as custom_form_pages.awaits_reply
 * stores it: 1 its submissions wait for a reply, 0 they do not, 2 not
 * chosen (the form's fields decide). true / false and '1' / '0' are the
 * two choices; anything else is not chosen. Pure.
 *
 * @param mixed $value
 * @return int 0, 1 or 2
 */
function pg_cf_awaits_reply_value($value)
{
    if ($value === true) return 1;
    if ($value === false) return 0;
    if (is_int($value) || (is_string($value) && preg_match('/^[0-9]+$/', trim($value)))) {
        $value = (int)$value;
        if ($value === 1 || $value === 0) return $value;
    }
    return 2;
}

/**
 * The columns of a form's notification addresses. A list the column cannot
 * hold (100 characters) would be cut inside an address, so it writes nothing
 * and is noted for the save's answer (pg_cf_notify_email_refused()): what is
 * stored stays.
 *
 * @param mixed $value one address or several with commas
 * @return array column => value, empty for a list that is too long
 */
function pg_cf_notify_email_columns($value)
{
    $to = trim((string)$value);
    if (mb_strlen($to, 'UTF-8') > 100) {
        pg_cf_notify_email_refused($to);
        return array();
    }
    return array('administrator_email_to_email_address' => $to, 'administrator_email' => ($to !== '') ? '1' : '0');
}

/**
 * The notification addresses this request's saves refused. A text adds one;
 * without one the list is returned and emptied.
 *
 * @param string|null $text
 * @return string[]
 */
function pg_cf_notify_email_refused($text = null)
{
    static $list = array();

    if ($text !== null) {
        $list[$text] = $text;
        return array();
    }
    $refused = array_values($list);
    $list = array();
    return $refused;
}

/**
 * Settings the editor owns for a page's own form.
 *
 * Only keys the widget actually carries are written, and the e-mail bodies are
 * only rewritten while they are still exactly what we generated last time -
 * the moment an operator edits one, it is theirs and we stop touching it.
 * $old_fields is the field set as it was BEFORE this save, which is what makes
 * that comparison possible.
 *
 * Returns the columns of the e-mail bodies written, which name the fields as
 * they are now.
 */
function pg_cf_write_form_settings($page_id, $settings, $old_fields, $new_fields)
{
    $page_id = (int)$page_id;
    if ($page_id <= 0 || !is_array($settings)) return array();

    $row = db_item(
        "SELECT administrator_email_body, submitter_email_body
         FROM custom_form_pages WHERE page_id = '$page_id' LIMIT 1");
    if (!is_array($row)) return array();

    $set = array();

    if (array_key_exists('notify_email', $settings)) {
        // One address or a comma-separated list, same as the form screen.
        $set = pg_cf_notify_email_columns($settings['notify_email']) + $set;
        // The addresses of the choices are written to by the same e-mail: it
        // goes out for them without a notification address too.
        if (($set['administrator_email'] ?? '') === '0'
            && db_value("SELECT COUNT(*) FROM form_field_options WHERE page_id = '$page_id' AND email_address != ''")) {
            $set['administrator_email'] = '1';
        }
    }
    if (array_key_exists('notify_subject', $settings)) {
        $set['administrator_email_subject'] = mb_substr(trim((string)$settings['notify_subject']), 0, 255);
    }
    if (array_key_exists('confirm_email', $settings)) {
        $set['submitter_email'] = !empty($settings['confirm_email']) ? '1' : '0';
    }
    if (array_key_exists('confirm_subject', $settings)) {
        $set['submitter_email_subject'] = mb_substr(trim((string)$settings['confirm_subject']), 0, 255);
    }
    // A page to send as the e-mail instead of the plain list of fields: the
    // page is drawn for the submission (its Form Item View widget shows the
    // record just sent). Zero, or a page that no longer exists, goes back to
    // the plain text body.
    foreach (array('notify_page_id' => 'administrator', 'confirm_page_id' => 'submitter') as $key => $who) {
        if (!array_key_exists($key, $settings)) continue;
        $mail_page = (int)$settings[$key];
        if ($mail_page > 0 && !db_value("SELECT COUNT(*) FROM page WHERE page_id = '$mail_page'")) $mail_page = 0;
        $set[$who . '_email_page_id'] = $mail_page;
        $set[$who . '_email_format']  = ($mail_page > 0) ? 'html' : 'plain_text';
    }
    if (array_key_exists('contact_group_id', $settings)) {
        $set['contact_group_id'] = (int)$settings['contact_group_id'];
    }
    if (array_key_exists('form_name', $settings)) {
        $fn = mb_substr(trim((string)$settings['form_name']), 0, 100);
        // Never blank it: form_name is how every other screen names this form.
        if ($fn !== '') $set['form_name'] = $fn;
    }
    if (array_key_exists('enabled', $settings)) {
        $set['enabled'] = !empty($settings['enabled']) ? '1' : '0';
    }
    if (array_key_exists('quiz', $settings)) {
        $set['quiz'] = !empty($settings['quiz']) ? '1' : '0';
    }
    // Membership is what turns a contact form into a sign-up. It only works
    // with a day count, and without auto-registration it demands the visitor
    // already be signed in — so the two travel together and a membership of
    // zero days is no membership at all.
    if (array_key_exists('membership', $settings)) {
        $days = max(0, (int)(isset($settings['membership_days']) ? $settings['membership_days'] : 0));
        $on   = (!empty($settings['membership']) && $days > 0);
        $set['membership']      = $on ? '1' : '0';
        $set['membership_days'] = $on ? (string)$days : '0';
    }
    if (array_key_exists('auto_registration', $settings)) {
        $set['auto_registration'] = !empty($settings['auto_registration']) ? '1' : '0';
    }
    // The records' names are written by pg_cf_sync_page_form() once the
    // fields (the Title field among them) are in place.
    if (array_key_exists('pretty_urls', $settings)) {
        $set['pretty_urls'] = !empty($settings['pretty_urls']) ? '1' : '0';
    }
    if (array_key_exists('collection', $settings) && pg_coll_ready()) {
        $set['collection'] = !empty($settings['collection']) ? '1' : '0';
    }
    if (array_key_exists('schema_type', $settings) && pg_record_schema_type_setting_ready()) {
        $set['schema_type'] = pg_record_schema_type($settings['schema_type']);
    }
    if (array_key_exists('payment', $settings) && pg_form_payment_ready()) {
        $set['payment'] = pg_form_fee_settings_encode($settings['payment']);
    }
    if (array_key_exists('double_opt_in', $settings) && pg_fs_ready()) {
        $set['double_opt_in'] = !empty($settings['double_opt_in']) ? '1' : '0';
    }
    // A template's form may say whether it waits for a reply; a form that
    // says nothing keeps what it holds.
    if (array_key_exists('awaits_reply', $settings) && pg_cf_awaits_reply_ready()) {
        $set['awaits_reply'] = (string)pg_cf_awaits_reply_value($settings['awaits_reply']);
    }
    if (array_key_exists('confirmation_message', $settings)) {
        // Emptied: pg_cf_confirmation_message_or_default() thanks instead.
        $set['confirmation_message'] = trim((string)$settings['confirmation_message']);
    }
    // Where the visitor lands after submitting: a page, or the message.
    // custom_form.php reads confirmation_type; the page id alone is not
    // enough, and a page that no longer exists falls back to the message.
    if (array_key_exists('confirmation_page_id', $settings)) {
        $next = (int)$settings['confirmation_page_id'];
        if ($next > 0 && !db_value("SELECT COUNT(*) FROM page WHERE page_id = '$next'")) $next = 0;
        $set['confirmation_page_id'] = $next;
        $set['confirmation_type']    = ($next > 0) ? 'page' : 'message';
    }
    // What a visitor who already sent the form gets. The text and the page are
    // kept whichever is chosen; a choice with nothing to show is the form.
    if (array_key_exists('return_type', $settings)) {
        $return_text = trim((string)($settings['return_message'] ?? ''));
        $return_page = (int)($settings['return_page_id'] ?? 0);
        if ($return_page > 0 && !db_value("SELECT COUNT(*) FROM page WHERE page_id = '$return_page'")) $return_page = 0;
        $set['return_type']    = pg_cf_return_type_shown($settings['return_type'], $return_text, $return_page);
        $set['return_message'] = $return_text;
        $set['return_page_id'] = $return_page;
    }

    // Bodies: still auto-generated → regenerate for the new field list. A
    // field no longer drawn may have left the list at an earlier save, while
    // its row stays for its answers; one drawn again was still out of it.
    $was = array_map(function ($f) {
        return array('optional' => !empty($f['gone'])) + $f;
    }, (array)$old_fields);
    if ((string)$row['administrator_email_body'] === '' || pg_cf_list_is_generated($row['administrator_email_body'], $was)) {
        $set['administrator_email_body'] = pg_cf_default_email_body($new_fields);
    }
    // The sender's list holds only the fields the visitor sees.
    $was = array_map(function ($f) {
        return array('optional' => $f['optional'] || !empty($f['office_use_only'])) + $f;
    }, $was);
    if ((string)$row['submitter_email_body'] === '' || pg_cf_list_is_generated($row['submitter_email_body'], $was)) {
        $set['submitter_email_body'] = pg_cf_default_email_body(array_filter((array)$new_fields, function ($f) {
            return empty($f['office_use_only']);
        }));
    }

    if (empty($set)) return array();
    $sql = array();
    foreach ($set as $col => $val) $sql[] = $col . " = '" . e($val) . "'";
    db("UPDATE custom_form_pages SET " . implode(', ', $sql) . " WHERE page_id = '$page_id'");
    return array_values(array_intersect(array('administrator_email_body', 'submitter_email_body'), array_keys($set)));
}

/**
 * The `wysiwyg` (rich-text editor) column a designed field is written with.
 *
 * Only a text area can be rich. $wanted is what the control's `_cf.wysiwyg`
 * says: true or false once the designer's switch has been used, and the
 * control then decides. null means the control does not say - a tree drawn
 * before the switch existed, or a flag set on the classic field screen - and
 * the row keeps the flag it has ($stored, the existing form_fields row with
 * its `type` and `wysiwyg`), so a designer save no longer switches it off.
 */
function pg_cf_rich_text_flag($wanted, $type, $stored = null)
{
    if ((string)$type !== 'text area') return 0;
    if ($wanted === null) {
        return (is_array($stored) && isset($stored['type']) && (string)$stored['type'] === 'text area'
                && !empty($stored['wysiwyg'])) ? 1 : 0;
    }
    return $wanted ? 1 : 0;
}

/**
 * The value of `translate_values` a control's `_cf.translate` stands for: 0
 * (or false) switched off, 2 switched on by hand, anything else 1, a switch
 * nobody turned (pg_tr_field_on()). `true` is 1: a converted classic layout
 * has it on every field that was not switched off. Pure.
 */
function pg_cf_translate_value($said)
{
    if (is_array($said)) return 1;
    if ($said !== null && !$said) return 0;
    return ($said !== true && (string)$said === '2') ? 2 : 1;
}

/**
 * The `translate_values` column a designed field is written with: whether
 * the answers given in the field are listed for translation and translated
 * where a widget shows them, as pg_tr_field_on() reads it.
 *
 * Only a text box or a text area has its answers translated, so any other
 * field is 1. The row is the record: $stored, with `translate_values` when
 * the column was read, keeps its value whatever the design says, so an open
 * tab or an earlier version of the page never puts a switch back
 * (pg_tr_field_switch_set() writes it). $wanted, the control's
 * `_cf.translate` (pg_cf_translate_value()), is the first value of a new
 * row; null means the control does not say.
 */
function pg_cf_translate_flag($wanted, $type, $stored = null)
{
    if (!in_array((string)$type, array('text box', 'text area'), true)) return 1;
    if (is_array($stored) && isset($stored['translate_values'])) {
        return pg_cf_translate_value((string)$stored['translate_values']);
    }
    return pg_cf_translate_value($wanted);
}

/**
 * Write a page's form: `custom_form_pages` + `form_fields` + `form_field_options`.
 *
 * The list is AUTHORITATIVE - pg_cf_reconcile_page_form() derives it from the
 * controls the page's widgets draw - so this writes exactly it: rows with an
 * id are updated in place, rows without one are created, and rows that are
 * gone from the list are deleted.
 *
 * Updating in place is what keeps submissions attached: `form_data` points at
 * `form_fields.id`, so renaming a field or changing its type must not become a
 * delete plus an insert. That is why the control carries the id and this
 * function trusts it over the name.
 *
 * Deleting is never silent: the count of fields removed - and of answers
 * that go with them - comes back so the caller can say so. A field that has
 * answers is deleted only when its id is in $settings['__delete_answers']
 * (the caller asked first: includes/fn/form_answers.php); without that word
 * its row and answers stay, no longer required, and its id is in 'kept'. An
 * id in $settings['__keep_answers'] stays too, marked as no longer asked:
 * from then on it is neither asked about nor in 'kept'.
 *
 * With $settings['__fields_only'] a form that is there is left on or off as
 * it is, and with $settings['__hold_fields'] no field is deleted, answered
 * or not. With $settings['__add_only'] the missing rows are added and
 * nothing else is written but pg_cf_ease_undrawn_fields(). A row and choices that already hold what is written are left alone.
 *
 * Every field is an array with the keys pg_cf_load_page_fields() returns.
 * Returns array('written', 'created', 'deleted', 'orphaned', 'lost_values',
 * 'kept').
 */
function pg_cf_sync_page_form($page_id, $fields, $form_name, $user_id, $settings = array())
{
    $page_id = (int)$page_id;
    $result  = array('written' => 0, 'created' => 0, 'deleted' => 0,
                     'orphaned' => 0, 'lost_values' => 0, 'kept' => array(), 'created_ids' => array(), 'eased' => 0);
    if ($page_id <= 0 || !is_array($fields) || !pg_cf_page_form_ready()) return $result;

    $form_name = trim((string)$form_name);
    if ($form_name === '') {
        $form_name = (string)db_value("SELECT page_name FROM page WHERE page_id = '$page_id' LIMIT 1");
    }
    $share_with = (isset($settings['__share_with']) && is_array($settings['__share_with'])) ? $settings['__share_with'] : array();
    if ((empty($settings['__fields_only']) || !db_value("SELECT page_id FROM custom_form_pages WHERE page_id = '$page_id' LIMIT 1"))
        && !pg_cf_ensure_form_page($page_id, $form_name, $share_with)) return $result;

    // Guard rail, on the server where it counts: a form that belongs to a
    // LIVE page of its own is only rendered here, never rewritten from here.
    // Adding or removing a field would change what that page draws and what
    // it validates, and it would start rejecting submissions for a field it
    // does not show. The editor greys the manager out; this is the half that
    // a hand-made POST cannot get past.
    $result['read_only'] = false;
    if (isset($settings['__foreign']) && $settings['__foreign'] && !pg_cf_form_is_orphaned($page_id)) {
        $result['read_only'] = true;
        return $result;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_upload_folder.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_binding_save.php');

    $valid_types    = pg_cf_field_types();
    $valid_rss      = pg_cf_rss_fields();
    $valid_contact  = pg_cf_contact_fields();
    $has_upload_col = pg_cf_form_fields_has_column('upload_folder_id');
    $has_validation = pg_cf_form_fields_has_column('validation_regex');
    $has_translate  = pg_schema_has('form_fields', 'translate_values');
    $has_rules      = pg_schema_has('form_fields', 'rules');
    $has_coll       = pg_coll_ready();
    $user_id        = (int)$user_id;

    // What is on the page's form right now, so we can tell an update from an
    // insert and find what the operator removed.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_answers.php');
    $existing = array();
    $old_list = array();
    foreach ((array)db_items(
        "SELECT * FROM form_fields
         WHERE page_id = '$page_id' AND form_type = 'custom'
         ORDER BY sort_order ASC, id ASC") as $row) {
        $existing[(int)$row['id']] = $row;
        $old_list[] = array('name' => $row['name'], 'label' => $row['label'], 'office_use_only' => !empty($row['office_use_only']), 'id' => (int)$row['id'], 'off' => pg_form_answers_marked($row));
    }
    $add_only    = !empty($settings['__add_only']);
    $names_there = array();
    foreach ($add_only ? $existing : array() as $row) $names_there[mb_strtolower((string)$row['name'], 'UTF-8')] = true;
    // The fields records are named after, before this save moves them.
    $sources_before = pg_cf_address_sources($page_id);

    $kept         = array();
    $leaves_index = false;
    $seen_names   = array();
    $written_list = array();
    $order        = 0;

    foreach ($fields as $f) {
        if (!is_array($f)) continue;

        $type = isset($f['type']) ? (string)$f['type'] : '';
        if (!in_array($type, $valid_types, true)) $type = 'text box';

        // Information blocks are rich text, not inputs; they still need a name
        // because every other screen addresses fields by one.
        $name = pg_cf_clean_field_name(isset($f['name']) ? $f['name'] : '');
        if ($name === '') continue;
        // Two fields with one name would make ^^name^^ ambiguous on every
        // list view. First wins, same rule the legacy screen enforces.
        $key = mb_strtolower($name, 'UTF-8');
        if (isset($seen_names[$key])) continue;
        $seen_names[$key] = true;

        $label = trim((string)(isset($f['label']) ? $f['label'] : ''));
        if ($label === '') $label = $name;

        $id = isset($f['id']) ? (int)$f['id'] : 0;
        if ($id > 0 && !isset($existing[$id])) $id = 0;   // not ours: treat as new
        $order++;

        // Only what is missing is added: a row that is there stays as it is,
        // and a new one never takes the name of one that is there.
        if ($add_only && ($id > 0 || isset($names_there[$key]))) {
            if ($id > 0) {
                $kept[$id] = $existing[$id]['name'];
                $written_list[] = array('name' => $existing[$id]['name'], 'label' => $existing[$id]['label'], 'office_use_only' => !empty($existing[$id]['office_use_only']));
            }
            continue;
        }

        $set = array(
            'name'                              => $name,
            'label'                             => mb_substr($label, 0, 255),
            'type'                              => $type,
            'required'                          => !empty($f['required']) ? 1 : 0,
            'multiple'                          => !empty($f['multiple']) ? 1 : 0,
            'office_use_only'                   => !empty($f['office_use_only']) ? 1 : 0,
            'wysiwyg'                           => pg_cf_rich_text_flag(
                                                       array_key_exists('wysiwyg', $f) ? $f['wysiwyg'] : false, $type,
                                                       ($id > 0 && isset($existing[$id])) ? $existing[$id] : null),
            'rss_field'                         => (isset($f['rss_field']) && isset($valid_rss[(string)$f['rss_field']]))
                                                       ? (string)$f['rss_field'] : '',
            'contact_field'                     => pg_cf_contact_field_save_value($f, (string)($existing[$id]['contact_field'] ?? ''), $valid_contact),
            'default_value'                     => mb_substr((string)(isset($f['default_value']) ? $f['default_value'] : ''), 0, 255),
            'use_folder_name_for_default_value' => !empty($f['folder_default']) ? 1 : 0,
            'size'                              => max(0, (int)(isset($f['size']) ? $f['size'] : 0)),
            'maxlength'                         => max(0, (int)(isset($f['maxlength']) ? $f['maxlength'] : 0)),
            'rows'                              => max(0, min(200, (int)(isset($f['rows']) ? $f['rows'] : 0))),
            'cols'                              => max(0, min(500, (int)(isset($f['cols']) ? $f['cols'] : 0))),
            'spacing_above'                     => !empty($f['spacing_above']) ? 1 : 0,
            'spacing_below'                     => !empty($f['spacing_below']) ? 1 : 0,
            'quiz_question'                     => pg_cf_quiz_save_values($f, $id)['question'],
            'quiz_answer'                       => pg_cf_quiz_save_values($f, $id)['answer'],
            'information'                       => (string)(isset($f['information']) ? $f['information'] : ''),
            'sort_order'                        => $order,
        );
        if ($has_validation) {
            // Stored verbatim. It is an HTML `pattern`, which is anchored by
            // definition, and the server compiles it with delimiters of its
            // own — so nothing here has to guess at the operator's intent.
            $set['validation_regex']   = mb_substr((string)(isset($f['regex']) ? $f['regex'] : ''), 0, 255);
            $set['validation_message'] = mb_substr((string)(isset($f['regex_message']) ? $f['regex_message'] : ''), 0, 255);
        }
        if ($has_translate) {
            // A row that is there keeps its value; the control's is the first
            // one of a new row. A field saved as another type is written as
            // 1 and comes back with the default.
            $set['translate_values'] = pg_cf_translate_flag(
                array_key_exists('translate', $f) ? $f['translate'] : null, $type,
                ($id > 0 && isset($existing[$id])) ? $existing[$id] : null);
        }

        // The visitor rules (form_fields.rules), NULL when there are none. A
        // reworded "Other" option keeps the texts its answers stand behind.
        if ($has_rules) {
            $set['rules'] = pg_cf_rules_json(pg_cf_other_keep_earlier(isset($f['rules']) ? $f['rules'] : array(), $type,
                ($id > 0 && isset($existing[$id])) ? $existing[$id] : null)
                // A control never says it; a draft written onto its page does.
                + (!empty($f['retired']) ? array('retired' => true) : array()), $type);
        }

        // A collection field's kind, kept only where the field's type can
        // have it, and the form a reference points into, kept only while that
        // page holds a form (includes/fn/collections.php).
        if ($has_coll) {
            $kind = pg_coll_field_kind(isset($f['kind']) ? $f['kind'] : '', $type);
            $set['collection_kind']   = $kind;
            $set['reference_page_id'] = pg_coll_reference_target(
                pg_coll_field_reference($kind, isset($f['reference_page_id']) ? $f['reference_page_id'] : 0));
        }

        // The folder the field already has stays, whoever saves: only a new
        // one asks for the right to edit it, as on edit_field.php.
        if ($has_upload_col) {
            $set['upload_folder_id'] = pg_form_upload_folder_for_save($id, isset($f['upload_folder']) ? $f['upload_folder'] : null, $label);
        }

        if ($id > 0) {
            if (pg_form_field_leaves_index($existing[$id]['office_use_only'], $set['office_use_only'])) $leaves_index = true;
            if (!pg_cf_row_holds($existing[$id], $set)) {
                $pairs = array();
                foreach ($set as $col => $val) {
                    $pairs[] = '`' . $col . '` = ' . (($val === null && $col === 'rules') ? 'NULL' : "'" . e($val) . "'");
                }
                $pairs[] = "user = '$user_id'";
                $pairs[] = 'timestamp = UNIX_TIMESTAMP()';
                db("UPDATE form_fields SET " . implode(', ', $pairs) . " WHERE id = '$id'");
            }
        } else {
            $set['form_type'] = 'custom';
            $set['page_id']   = $page_id;
            $cols = array();
            $vals = array();
            foreach ($set as $col => $val) { $cols[] = '`' . $col . '`'; $vals[] = ($val === null && $col === 'rules') ? 'NULL' : "'" . e($val) . "'"; }
            $cols[] = '`user`';      $vals[] = "'$user_id'";
            $cols[] = '`timestamp`'; $vals[] = 'UNIX_TIMESTAMP()';
            db("INSERT INTO form_fields (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ")");
            $id = (int)mysqli_insert_id(db::$con);
            if ($id > 0) {
                $result['created']++;
                $result['created_ids'][$key] = $id;
            }
        }
        if ($id <= 0) continue;

        $kept[$id] = $name;
        $result['written']++;
        $written_list[] = array('name' => $name, 'label' => $label, 'office_use_only' => !empty($f['office_use_only']));

        pg_cf_write_field_options($page_id, $id, $type,
            isset($f['options']) ? $f['options'] : array());
    }

    // Removed by the operator. Counted first so the caller can report how much
    // submitted data goes with them - a field deleted is a column heading gone
    // from every past submission, and that has to be said out loud.
    // An information or signature row has no control a designed form could
    // carry: a classic layout drawn beside the widget still prints it, and a
    // signature's evidence is never deleted from here.
    $gone    = pg_form_answers_dropped($existing, array_keys($kept));
    if ($add_only) {
        $result['eased'] = pg_cf_ease_undrawn_fields($page_id, $gone);
        // A mail body still the generated list names the new fields too;
        // written later, it would pass for one the operator wrote.
        if ($result['created'] > 0) {
            foreach ($old_list as $i => $row) $old_list[$i]['gone'] = $row['off'] || !isset($kept[$row['id']]);
            pg_cf_write_form_settings($page_id, array(), $old_list, $written_list);
        }
        return $result;
    }
    $answers = pg_form_answers_counts(array_keys($gone));
    $stay    = pg_form_answers_word(isset($settings['__keep_answers']) ? $settings['__keep_answers'] : null);
    $may_go  = array_diff(pg_form_answers_word(isset($settings['__delete_answers']) ? $settings['__delete_answers'] : null), $stay);
    $stays   = array_diff_key($existing, $kept);
    foreach ($gone as $id => $row) {
        $count = isset($answers[$id]) ? $answers[$id] : 0;
        if (($count > 0 || !empty($settings['__hold_fields'])) && !in_array((int)$id, $may_go, true)) {
            // Nobody said these answers may go: the row and its answers stay.
            // A question the person chose to take off that way is remembered
            // as such and reported no more.
            $was = $has_rules && pg_form_answers_marked($row);
            $retire = $was || ($has_rules && in_array((int)$id, $stay, true));
            if (!$was) pg_form_answers_keep_row($row, $retire);
            if (!$retire) $result['kept'][] = (int)$id;
            continue;
        }
        $result['deleted']++;
        $result['lost_values'] += $count;
        pg_form_answers_delete_field((int)$id);
        unset($stays[(int)$id]);
    }
    // The name of a row that stays may be a drawn field's by now.
    $moved = pg_form_answers_yield_names($stays, $seen_names);

    // The pretty URL state before the settings are written: turning it on,
    // or moving the Title role or a slug kind to another field, renames the
    // records.
    $was_pretty = check_if_pretty_urls_are_enabled($page_id) == true;

    foreach ($old_list as $i => $row) $old_list[$i]['gone'] = $row['off'] || !isset($kept[$row['id']]);
    $lists = pg_cf_write_form_settings($page_id, $settings, $old_list, $written_list);

    // Fields taken out of the translation, or no text fields any more. After
    // the settings: whether the form is a collection has a say.
    require_once(PG_FUNCTIONS_DIR . '/includes/translate/record_texts.php');
    pg_tr_form_fields_saved($page_id);

    // After the settings: a mail body still the generated one was written new
    // there, one the operator changed only has its variables renamed.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_field_rename.php');
    pg_form_fields_renamed($page_id, pg_form_field_renames(array_map(function ($row) {
        return $row['name'];
    }, $existing), $kept + $moved), $lists);

    $result['addresses'] = pg_cf_refresh_address_names($page_id, $was_pretty, $sources_before);

    if ($leaves_index) pg_search_index_rebuild_soon();

    return $result;
}

/**
 * Takes "required" off the fields of a form nobody draws: a visitor who
 * cannot see one could never send the form. The rows, their answers and
 * everything else they hold stay.
 *
 * A field stays required when a widget on another page of the site draws it,
 * when the page has the classic form layout, which prints every row, and when
 * a design of the page cannot be read.
 *
 * @param int   $page_id
 * @param array $gone    form_fields rows by id the page's own widgets do not draw
 * @return int how many were required
 */
function pg_cf_ease_undrawn_fields($page_id, $gone)
{
    $page_id = (int)$page_id;
    $eased   = array();
    foreach ((array)$gone as $id => $row) {
        $rules = pg_cf_rules_clean(isset($row['rules']) ? $row['rules'] : '', (string)$row['type']);
        $when  = isset($rules['required_when']);
        unset($rules['required_when']);
        if (!empty($row['required']) || $when) {
            $eased[(int)$id] = array('name' => mb_strtolower((string)$row['name'], 'UTF-8'), 'rules' => $when ? pg_cf_rules_json($rules, (string)$row['type']) : false);
        }
    }
    if (!$eased) return 0;

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_number_box.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_widget_settle.php');
    if ((string)db_value("SELECT page_type FROM page WHERE page_id = '$page_id' LIMIT 1") === 'custom form'
        || pg_form_number_box_broken(pg_page_tree_json($page_id))) {
        return 0;
    }

    $drawn = pg_form_widget_names_elsewhere($page_id);
    $count = 0;
    foreach ($eased as $id => $field) {
        if (isset($drawn[$field['name']])) continue;
        db("UPDATE form_fields SET required = 0"
            . (($field['rules'] === false) ? '' : ', rules = ' . (($field['rules'] === null) ? 'NULL' : "'" . e($field['rules']) . "'"))
            . " WHERE id = '" . (int)$id . "'");
        $count++;
    }
    return $count;
}

/**
 * Whether a stored row already holds these values, so writing them would
 * change nothing. A column the row was not read with counts as different.
 * Pure.
 *
 * @param array $row
 * @param array $set column => value
 * @return bool
 */
function pg_cf_row_holds($row, $set)
{
    foreach ($set as $col => $val) {
        if (!array_key_exists($col, $row) || ($row[$col] === null) !== ($val === null) || (string)$row[$col] !== (string)$val) return false;
    }
    return true;
}

/**
 * Give a form's records the names its pretty URLs need.
 *
 * The name comes from the record's slug field, else its Title field
 * (update_submitted_form_address_name()), and custom_form.php writes it on
 * every new submission while the setting is on. What was there before has
 * none: turning the setting on, or moving the Title role or a slug kind to
 * another field (pg_cf_address_sources() changes), renames every record, as
 * the classic page and field screens do (edit_page.php, edit_field.php).
 * While the setting stays on, a record that still has no name (written while
 * it was off, or through the API) gets one; not one whose title is in another
 * alphabet, which is named at its own next save. Returns how many records were
 * given a name.
 */
function pg_cf_refresh_address_names($page_id, $was_pretty, $sources_before)
{
    $page_id = (int)$page_id;
    if ($page_id <= 0 || !pg_cf_page_form_ready()) return 0;
    if (check_if_pretty_urls_are_enabled($page_id) != true) return 0;
    if (function_exists('pg_sw_form_pretty_urls')) pg_sw_form_pretty_urls(0, true);

    $sources_now = pg_cf_address_sources($page_id);
    if ($sources_now === '') return 0;

    // Every record when the names may all be stale; otherwise only the
    // unnamed ones that have a slug or a title to be named after, so a save
    // does not walk the records that never will.
    $every = !$was_pretty || (string)$sources_before !== $sources_now;
    if ($every) {
        $records = db_items(
            "SELECT id FROM forms
             WHERE page_id = '$page_id'
             ORDER BY submitted_timestamp ASC, id ASC");
    } else {
        $records = db_items(
            "SELECT DISTINCT forms.id, forms.submitted_timestamp
             FROM forms
             INNER JOIN form_data ON form_data.form_id = forms.id AND form_data.data != ''
             INNER JOIN form_fields ON form_fields.id = form_data.form_field_id
                 AND (" . (pg_coll_ready() ? "form_fields.collection_kind = 'slug' OR " : '') . "(form_fields.rss_field = 'title' AND form_fields.office_use_only = 0))
             WHERE forms.page_id = '$page_id' AND forms.address_name = ''
             ORDER BY forms.submitted_timestamp ASC, forms.id ASC");
    }
    $named = 0;
    foreach ((array)$records as $record) {
        if (update_submitted_form_address_name($record['id'], $every) !== '') $named++;
    }
    return $named;
}

/**
 * The fields a form's records are named after, as a string to compare
 * before and after a save: its slug fields ('s<id>', collections.php) and
 * its first Title field ('t<id>'), in field order; '' when there is none.
 *
 * @param int $page_id
 * @return string
 */
function pg_cf_address_sources($page_id)
{
    $page_id = (int)$page_id;
    $slug    = pg_coll_ready();
    $list    = array();
    $title   = false;
    foreach ((array)db_items(
        "SELECT id, rss_field" . ($slug ? ", collection_kind" : "") . " FROM form_fields
         WHERE page_id = '$page_id' AND form_type = 'custom'
         ORDER BY sort_order ASC, id ASC") as $row) {
        if ($slug && (string)$row['collection_kind'] === 'slug') {
            $list[] = 's' . (int)$row['id'];
        } elseif (!$title && (string)$row['rss_field'] === 'title') {
            $list[] = 't' . (int)$row['id'];
            $title  = true;
        }
    }
    return implode(',', $list);
}

/**
 * A field's stored choices in order, each with the values it shows of its
 * target pick list (`targets`).
 *
 * @param int $field_id
 * @return array[]
 */
function pg_cf_stored_choices($field_id)
{
    $field_id = (int)$field_id;
    $targets  = array();
    foreach ((array)db_items("SELECT trigger_option_id, value FROM target_options WHERE trigger_form_field_id = '$field_id' ORDER BY id") as $row) {
        $targets[(int)$row['trigger_option_id']][] = (string)$row['value'];
    }
    $out = array();
    foreach ((array)db_items(
        "SELECT id, label, value, email_address, default_selected, sort_order, upload_folder_id, target_form_field_id
         FROM form_field_options WHERE form_field_id = '$field_id' ORDER BY sort_order, id") as $row) {
        $row['targets'] = isset($targets[(int)$row['id']]) ? $targets[(int)$row['id']] : array();
        $out[] = $row;
    }
    return $out;
}

/**
 * Which stored choice each choice of a new list is, so it keeps what the
 * list does not say. A choice is its value, the text a submission stores and
 * the e-mail address is looked up by; among several of one value the one with
 * the same label, then the first. A value that is gone is the same choice
 * under a new value only when its label is still there, once on both sides. A
 * choice whose value and label are both new is another choice: what belonged
 * to the old one must not send its visitors to that person. Texts are
 * compared as they are written: "Istanbul" and "İstanbul" are two choices,
 * and what a case fold joins differs between PHP versions. Pure.
 *
 * @param array[] $stored  choices with `label` and `value`
 * @param array[] $options the new list, the same keys
 * @return array key of $options => key of $stored
 */
function pg_cf_same_choices($stored, $options)
{
    $text = function ($choice, $key) {
        return trim((string)(isset($choice[$key]) ? $choice[$key] : ''));
    };
    $same = array(
        function ($a, $b) use ($text) { return $text($a, 'value') === $text($b, 'value') && $text($a, 'label') === $text($b, 'label'); },
        function ($a, $b) use ($text) { return $text($a, 'value') === $text($b, 'value'); },
    );
    $out = array();
    foreach ($same as $is) {
        foreach ($options as $i => $option) {
            if (isset($out[$i])) continue;
            foreach ($stored as $k => $row) {
                if (in_array($k, $out, true) || !$is($row, $option)) continue;
                $out[$i] = $k;
                break;
            }
        }
    }

    $by_label = function ($list, $taken) use ($text) {
        $keys = array();
        foreach ($list as $key => $choice) {
            if (!isset($taken[$key]) && $text($choice, 'label') !== '') $keys[$text($choice, 'label')][] = $key;
        }
        return $keys;
    };
    $left = $by_label($stored, array_flip($out));
    foreach ($by_label($options, $out) as $label => $keys) {
        if (count($keys) === 1 && isset($left[$label]) && count($left[$label]) === 1) $out[$keys[0]] = $left[$label][0];
    }
    ksort($out);
    return $out;
}

/**
 * The e-mail addresses of a form's choices as the designer's form settings
 * hold them ("Send the answer by choice"): each field with choices, its id
 * and name, and of each choice its value, label and addresses. They belong to
 * the page's form, like the notification address: the design, its export and
 * a template made from it carry none.
 *
 * @param int $page_id
 * @return array[] array('id', 'name', 'options' => array('value', 'label', 'mail'))
 */
function pg_cf_choice_mail_load($page_id)
{
    $out = array();
    foreach ((array)db_items(
        "SELECT form_fields.id, form_fields.name, form_field_options.value, form_field_options.label, form_field_options.email_address
         FROM form_fields
         INNER JOIN form_field_options ON form_field_options.form_field_id = form_fields.id
         WHERE form_fields.page_id = '" . (int)$page_id . "' AND form_fields.form_type = 'custom'
         ORDER BY form_fields.sort_order, form_fields.id, form_field_options.sort_order, form_field_options.id") as $row) {
        $id = (int)$row['id'];
        if (!isset($out[$id])) $out[$id] = array('id' => $id, 'name' => (string)$row['name'], 'options' => array());
        $out[$id]['options'][] = array('value' => (string)$row['value'], 'label' => (string)$row['label'], 'mail' => (string)$row['email_address']);
    }
    return array_values($out);
}

/**
 * Hand the addresses the editor sent to the choices of the fields a save is
 * about to write. Every entry is one choice of the design as it is now
 * (`field`, `value`, `label`) with what it was when the editor read it
 * (`from`, null for a new choice), its addresses then (`was`) and now
 * (`mail`). The writer reads them from the option's `choice` key; a choice no
 * entry names keeps what is stored for it. Pure.
 *
 * @param array[] $wanted  field key => field, _pg_cf_wanted_fields()
 * @param mixed   $entries
 * @return array[]
 */
function pg_cf_choice_mail_apply($wanted, $entries)
{
    $text = function ($from, $key) {
        return (is_array($from) && isset($from[$key]) && is_scalar($from[$key])) ? trim((string)$from[$key]) : '';
    };
    $by_field = array();
    foreach (is_array($entries) ? $entries : array() as $entry) {
        $key = mb_strtolower($text($entry, 'field'), 'UTF-8');
        if ($key === '' || !isset($wanted[$key]['options'])) continue;
        $from = (isset($entry['from']) && is_array($entry['from']))
            ? array('value' => $text($entry['from'], 'value'), 'label' => $text($entry['from'], 'label')) : null;
        $by_field[$key][] = array('value' => $text($entry, 'value'), 'label' => $text($entry, 'label'),
            'choice' => array('from' => $from, 'was' => $text($entry, 'was'), 'mail' => $text($entry, 'mail')));
    }
    foreach ($by_field as $key => $list) {
        foreach (array(true, false) as $with_label) {
            foreach ($wanted[$key]['options'] as $i => $option) {
                if (isset($option['choice'])) continue;
                foreach ($list as $k => $entry) {
                    if ($entry['value'] !== $text($option, 'value') || ($with_label && $entry['label'] !== $text($option, 'label'))) continue;
                    $wanted[$key]['options'][$i]['choice'] = $entry['choice'];
                    unset($list[$k]);
                    break;
                }
            }
        }
    }
    return $wanted;
}

/**
 * A choice's addresses after a save: what is stored now, less the ones the
 * editor took out, with the ones it added. The stored ones may have been
 * changed on another screen since the editor read them, and both changes
 * stay. An address that is not one is refused as on the field screen, and so
 * is a list the column cannot hold (pg_cf_choice_lengths()): what is stored stays.
 *
 * @param string $stored
 * @param string $was  as the editor read it
 * @param string $mail as the editor sends it
 * @return array array('mail' => string, 'refused' => string[])
 */
function pg_cf_choice_mail_merged($stored, $was, $mail)
{
    $list = function ($text) {
        $out = array();
        foreach (explode(',', (string)$text) as $address) {
            $address = pg_email_one_spelling(trim($address));
            if ($address !== '') $out += array(mb_strtolower($address, 'UTF-8') => $address);
        }
        return $out;
    };
    $was  = $list($was);
    $mail = $list($mail);
    $keep = array_diff_key($list($stored), array_diff_key($was, $mail));
    $refused = array();
    $added   = array();
    foreach (array_diff_key($mail, $was) as $key => $address) {
        if (validate_email_address($address)) $added[$key] = $address;
        else $refused[] = $address;
    }
    if ($keep == $list($stored) && !array_diff_key($added, $keep)) return array('mail' => (string)$stored, 'refused' => $refused);
    $merged = implode(', ', $keep + $added);
    if (strlen($merged) > pg_cf_choice_lengths()['mail']) return array('mail' => (string)$stored, 'refused' => array_merge($refused, array_values($added)));
    return array('mail' => $merged, 'refused' => $refused);
}

/**
 * The addresses this request's saves refused for a choice, as
 * "address (choice)". A text adds one; without one the list is returned and
 * emptied.
 *
 * @param string|null $text
 * @return string[]
 */
function pg_cf_choice_mail_refused($text = null)
{
    static $list = array();

    if ($text !== null) {
        $list[$text] = $text;
        return array();
    }
    $refused = array_values($list);
    $list = array();
    return $refused;
}

/**
 * Which stored choice each choice of a list about to be written is:
 * pg_cf_same_choices(), asked for a choice the editor followed by what it was
 * when the editor read it, so a choice whose value and label both changed is
 * still itself, and never for one the editor says is new. Before all that a
 * choice is its element in the design (`key`), which a new text leaves as it
 * is. Pure.
 *
 * @param array[]  $stored
 * @param array[]  $list
 * @param string[] $keys   the element ids of $stored, in its order
 * @return array key of $list => key of $stored
 */
function pg_cf_kept_choices($stored, $list, $keys = array())
{
    $out  = array();
    $ask  = array();
    $uses = array_count_values(array_filter($keys, 'strlen'));
    $here = array_count_values(array_filter(array_map('strval', array_column($list, 'key')), 'strlen'));
    $at   = array_flip($keys);
    foreach ($list as $i => $option) {
        $from = isset($option['choice']) ? $option['choice']['from'] : $option;
        if ($from === null) continue;
        $key = isset($option['key']) ? (string)$option['key'] : '';
        if ($key !== '' && isset($uses[$key], $here[$key]) && $uses[$key] === 1 && $here[$key] === 1) {
            $out[$i] = $at[$key];
        } else {
            $ask[$i] = $from;
        }
    }
    $out += pg_cf_same_choices(array_diff_key($stored, array_flip($out)), $ask);
    ksort($out);
    return $out;
}

/**
 * Give a copied form's choices the e-mail addresses, upload folders and pick
 * list targets of the original's. The copy's fields were written from its
 * design, which holds none of them. A choice that already has one of its own
 * is left as it is.
 *
 * @param array $field_map original field id => the copy's field id
 * @param int[] $drawn     original ids of the fields the design wrote
 * @return void
 */
function pg_cf_copy_choice_settings($field_map, $drawn)
{
    foreach ((array)$drawn as $from) {
        $from = (int)$from;
        $to   = isset($field_map[$from]) ? (int)$field_map[$from] : 0;
        if ($from <= 0 || $to <= 0 || $from === $to) continue;
        $stored = pg_cf_stored_choices($from);
        $copies = $stored ? pg_cf_stored_choices($to) : array();
        foreach (pg_cf_same_choices($stored, $copies) as $i => $k) {
            $copy = $copies[$i];
            $row  = $stored[$k];
            if ((string)$copy['email_address'] !== '' || (int)$copy['upload_folder_id'] > 0 || (int)$copy['target_form_field_id'] > 0) continue;
            $target = isset($field_map[(int)$row['target_form_field_id']]) ? (int)$field_map[(int)$row['target_form_field_id']] : 0;
            if ((string)$row['email_address'] === '' && (int)$row['upload_folder_id'] <= 0 && $target <= 0) continue;
            db("UPDATE form_field_options
                SET email_address = '" . e((string)$row['email_address']) . "',
                    upload_folder_id = '" . (int)$row['upload_folder_id'] . "',
                    target_form_field_id = '$target'
                WHERE id = '" . (int)$copy['id'] . "'");
            foreach (($target > 0) ? $row['targets'] : array() as $value) {
                db("INSERT INTO target_options (page_id, trigger_form_field_id, trigger_option_id, value)
                    SELECT page_id, form_field_id, id, '" . e($value) . "' FROM form_field_options WHERE id = '" . (int)$copy['id'] . "'");
            }
        }
    }
}

/**
 * How many characters form_field_options holds: 'text' of a choice's label
 * and of its value, which stand in for each other, and 'mail' of its e-mail
 * addresses together; 255 and 100 before the steps that widen them.
 * target_options holds the value of a choice too, so it counts for 'text'.
 *
 * @return array array('text' => int, 'mail' => int)
 */
function pg_cf_choice_lengths()
{
    return array(
        'text' => min(
            pg_schema_text_length('form_field_options', 'label', 255, 1000),
            pg_schema_text_length('form_field_options', 'value', 255, 1000),
            pg_schema_text_length('target_options', 'value', 255, 1000)),
        'mail' => pg_schema_text_length('form_field_options', 'email_address', 100, 255),
    );
}

/**
 * The choices of a list as they are stored: label and value trimmed and no
 * longer than their columns, each standing in for the other where one is
 * empty, a choice with neither left out.
 *
 * @param mixed $options
 * @return array[]
 */
function pg_cf_option_list($options)
{
    $list = array();
    $length = pg_cf_choice_lengths()['text'];
    foreach (is_array($options) ? $options : array() as $opt) {
        if (!is_array($opt)) continue;
        $label = mb_substr(trim((string)(isset($opt['label']) ? $opt['label'] : '')), 0, $length);
        $value = mb_substr(trim((string)(isset($opt['value']) ? $opt['value'] : '')), 0, $length);
        if ($label === '' && $value === '') continue;
        $opt['value'] = ($value === '') ? $label : $value;
        $opt['label'] = ($label === '') ? $value : $label;
        $list[] = $opt;
    }
    return $list;
}

/**
 * Rewrite one field's choices.
 *
 * Wholesale, because `form_data` stores the submitted VALUE and a copy of the
 * field name, never an option id - no submission points at the rows being
 * replaced. `target_options` does point at them, so it is rebuilt in step.
 *
 * An option without the key `email_address`, `upload_folder` or `trigger`
 * says nothing about it: the choice keeps what is stored for it
 * (pg_cf_same_choices()), whatever kind of choice field it becomes. A key
 * that is there is written, an empty one clears. The addresses typed in the
 * designer's form settings come as `choice` (pg_cf_choice_mail_apply()).
 */
function pg_cf_write_field_options($page_id, $field_id, $type, $options)
{
    $page_id  = (int)$page_id;
    $field_id = (int)$field_id;
    if ($field_id <= 0) return;

    $stored = pg_cf_stored_choices($field_id);
    $list   = pg_cf_type_has_options($type) ? pg_cf_option_list($options) : array();
    $same   = $list ? pg_cf_save_option_names($field_id, $stored, $list) : array();

    $choices = array();
    $order = 0;
    foreach ($list as $i => $opt) {
        $label = $opt['label'];
        $value = $opt['value'];
        $kept  = isset($same[$i]) ? $stored[$same[$i]] : null;

        // Conditional admin notification addresses, comma separated, each
        // validated exactly as the legacy screen validates them.
        $emails = array();
        foreach (explode(',', (string)(isset($opt['email_address']) ? $opt['email_address'] : '')) as $address) {
            $address = pg_email_one_spelling(trim($address));
            if ($address === '') continue;
            if (function_exists('validate_email_address') && !validate_email_address($address)) continue;
            $emails[] = $address;
        }
        $email_address = implode(', ', $emails);
        if (!isset($opt['email_address']) && $kept) $email_address = (string)$kept['email_address'];
        if (isset($opt['choice'])) {
            $merged = pg_cf_choice_mail_merged($kept ? $kept['email_address'] : '', $opt['choice']['was'], $opt['choice']['mail']);
            $email_address = $merged['mail'];
            foreach ($merged['refused'] as $address) pg_cf_choice_mail_refused($address . ' (' . $label . ')');
        }

        // The folder the choice already has stays, whoever saves: only a new
        // one asks for the right to edit it.
        $kept_folder = $kept ? (int)$kept['upload_folder_id'] : 0;
        $folder = isset($opt['upload_folder']) ? (int)$opt['upload_folder'] : $kept_folder;
        if ($folder > 0 && $folder !== $kept_folder && (!db_value("SELECT COUNT(*) FROM folder WHERE folder_id = '$folder'")
                            || (function_exists('check_edit_access') && !check_edit_access($folder)))) {
            $folder = 0;
        }

        // "otherField=a,b" — show otherField's options a and b when this
        // choice is picked. Resolved to ids here, same as add_field.php.
        $target_field_id = 0;
        $target_values   = array();
        $trigger = trim((string)(isset($opt['trigger']) ? $opt['trigger'] : ''));
        if ($trigger !== '' && strpos($trigger, '=') !== false) {
            list($target_name, $target_list) = explode('=', $trigger, 2);
            $target_name = pg_cf_clean_field_name($target_name);
            if ($target_name !== '') {
                $target_field_id = (int)db_value(
                    "SELECT id FROM form_fields
                     WHERE page_id = '$page_id' AND form_type = 'custom'
                       AND name = '" . e($target_name) . "' AND type = 'pick list' LIMIT 1");
                foreach (explode(',', $target_list) as $tv) {
                    $tv = trim($tv);
                    if ($tv !== '') $target_values[] = $tv;
                }
            }
            if ($target_field_id <= 0 || empty($target_values)) {
                $target_field_id = 0;
                $target_values   = array();
            }
        } elseif (!isset($opt['trigger']) && $kept) {
            // By id, so a target renamed in the same save is still it.
            $target_field_id = (int)$kept['target_form_field_id'];
            $target_values   = $kept['targets'];
        }

        $order++;
        $choices[] = array(
            'row' => array(
                'page_id'              => (string)$page_id,
                'label'                => $label,
                'value'                => $value,
                'email_address'        => $email_address,
                'default_selected'     => !empty($opt['default']) ? '1' : '0',
                'sort_order'           => (string)$order,
                'target_form_field_id' => (string)$target_field_id,
                'upload_folder_id'     => (string)$folder),
            'targets' => $target_values);
    }

    // The choices are there as they are written: their rows stay.
    $changed = count($stored) !== count($choices);
    foreach ($choices as $i => $choice) {
        $changed = $changed || !pg_cf_row_holds($stored[$i], array_diff_key($choice['row'], array('page_id' => true)))
            || $stored[$i]['targets'] !== array_map('strval', $choice['targets']);
    }
    if (!$changed) return;

    // Old rows go whatever the new type is: a field that stopped being a pick
    // list must not keep choices nothing reads.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_rows_replace.php');
    if (!pg_form_field_choices_replace($field_id, $choices, array('page_id' => (string)$page_id))) {
        output_error(lang('Query failed.'));
    }
}

/**
 * A form's rows without the questions taken off the page while their answers
 * were kept: no visitor is asked them, and a rule that names one is skipped,
 * as for a field that is gone. Keys are kept.
 *
 * @param array[] $rows    form_fields rows: id, name, rules
 * @param int     $page_id
 * @return array[]
 */
function pg_cf_asked_fields($rows, $page_id)
{
    if (strpos(implode('', array_column((array)$rows, 'rules')), '"retired":true') === false) return $rows;
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_answers.php');
    return pg_form_answers_asked($rows, $page_id);
}

/**
 * Field rows of a designed form, keyed by lower-cased name, for the render
 * walker. Static per request: a page can carry the same widget more than once.
 */
function pg_cf_field_map($page_id)
{
    static $cache = array();
    $page_id = (int)$page_id;
    if ($page_id <= 0) return array();
    if (isset($cache[$page_id])) return $cache[$page_id];

    $map = array();
    foreach ((array)db_items(
        "SELECT id, page_id, name, label, type, required, multiple, maxlength, size,
                `rows`, cols, default_value, use_folder_name_for_default_value,
                contact_field, office_use_only, wysiwyg, information, rss_field"
         . (pg_cf_form_fields_has_column('validation_regex')
                ? ", validation_regex, validation_message" : ", '' AS validation_regex, '' AS validation_message")
         . (pg_coll_ready() ? ", collection_kind, reference_page_id" : ", '' AS collection_kind, 0 AS reference_page_id")
         . (pg_schema_has('form_fields', 'rules') ? ", rules" : ", NULL AS rules") . "
         FROM form_fields
         WHERE page_id = '$page_id' AND form_type = 'custom'
         ORDER BY sort_order ASC, id ASC") as $row) {
        $map[mb_strtolower((string)$row['name'], 'UTF-8')] = $row;
    }
    $map = pg_cf_asked_fields($map, $page_id);
    $cache[$page_id] = $map;
    return $map;
}

/**
 * The submitter's contact record, when there is one to pre-fill from.
 *
 * A field wired to `contact_field` is filled from the signed-in visitor's
 * contact and writes back to it on submit - that is the whole point of the
 * wiring, and it is why a returning member does not retype their address.
 * Resolved once per request; an anonymous visitor gets an empty array and
 * every contact-wired field simply falls through to its own default.
 */
function pg_cf_submitter_contact()
{
    static $contact = null;
    if ($contact !== null) return $contact;
    $contact = array();
    if (pg_cf_connect_to_contact_off()) return $contact;
    if (defined('USER_LOGGED_IN') && USER_LOGGED_IN && defined('USER_ID')) {
        $row = db_item(
            "SELECT contacts.*
             FROM user
             LEFT JOIN contacts ON user.user_contact = contacts.id
             WHERE user.user_id = '" . e(USER_ID) . "' LIMIT 1");
        if (is_array($row)) $contact = $row;
    }
    return $contact;
}

/**
 * ?connect_to_contact=false - the legacy switch for filling a form in on
 * someone else's behalf. Nothing is pre-filled from the signed-in visitor's
 * contact, and the form carries the flag to custom_form.php so nothing is
 * written back to it either.
 */
function pg_cf_connect_to_contact_off()
{
    // Only a string can be the switch; connect_to_contact[]= counts as not passed.
    return isset($_GET['connect_to_contact'])
        && is_string($_GET['connect_to_contact'])
        && trim(mb_strtolower($_GET['connect_to_contact'], 'UTF-8')) === 'false';
}

/**
 * The value of page-address parameter $name a designed form control starts
 * with (props._cf.url_param, ?topic=…). The list-filter rule of
 * pg_sw_url_param_value() with a longer cap: a string only (?topic[]=x is no
 * value), trimmed, valid UTF-8 without control or format characters (C0 and
 * C1 controls, zero-width characters, the byte order mark, bidi controls) or
 * line and paragraph separators, cut to $max characters.
 *
 * $multiline (a text area) keeps line breaks and tabs; \r\n and \r become \n.
 * A value holding '^^' is refused: the renderer replaces ^^__…^^ tokens over
 * the drawn form and pg_sw_sweep_tokens() would cut the text between two
 * pairs. '' when there is no usable value.
 *
 * @param array  $request   the query parameters (pg_sw_filter_request())
 * @param string $name      a parameter name pg_sw_url_param_name() accepted
 * @param bool   $multiline whether line breaks and tabs are kept
 * @param int    $max       the longest value kept, in characters
 * @return string
 */
function pg_cf_url_prefill_value($request, $name, $multiline = false, $max = 1000)
{
    if (!is_string($name) || $name === '' || !is_array($request)
        || !isset($request[$name]) || !is_string($request[$name])) return '';

    $value = trim($request[$name]);
    // The encoding is checked before any /u pattern runs: preg_match() gives
    // up on invalid UTF-8 and would let the value through unchecked.
    if ($value === '' || !mb_check_encoding($value, 'UTF-8')) return '';

    if ($multiline) {
        $value = str_replace(array("\r\n", "\r"), "\n", $value);
        $refused = '/(?![\t\n])\p{Cc}|[\p{Cf}\p{Zl}\p{Zp}]/u';
    } else {
        $refused = '/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]/u';
    }
    if (preg_match($refused, $value) || strpos($value, '^^') !== false) return '';

    return mb_substr($value, 0, max(1, (int)$max), 'UTF-8');
}

/**
 * The option $value names, in the option's own spelling: an exact match
 * first, then one that differs only in upper and lower case (UTF-8). '' when
 * nothing matches. An empty option value never matches, so a "Choose…"
 * prompt is never picked.
 *
 * @param string $value
 * @param array  $option_values the option values the control draws
 * @return string
 */
function pg_cf_match_option($value, array $option_values)
{
    $value = is_scalar($value) ? (string)$value : '';
    if ($value === '') return '';

    foreach ($option_values as $option) {
        if (is_scalar($option) && (string)$option !== '' && (string)$option === $value) return (string)$option;
    }
    $lower = mb_strtolower($value, 'UTF-8');
    foreach ($option_values as $option) {
        if (!is_scalar($option) || (string)$option === '') continue;
        if (mb_strtolower((string)$option, 'UTF-8') === $lower) return (string)$option;
    }
    return '';
}

/**
 * The starting values a designed form takes from the page address, keyed by
 * the lower-cased field names that key $map.
 *
 * A field takes one only when its lead control (the first control with its
 * name, _pg_cf_controls()) names a parameter in `_cf.url_param` that
 * pg_sw_url_param_name() accepts, its row exists, it is not hidden from the
 * visitor (office_use_only on the control or the row: a crafted link must
 * not preset a staff-only field staff might then send unnoticed), it is not
 * a file upload, and it is not a lone check box (fewer than two distinct
 * values: a consent box is never ticked from a link).
 *
 * A radio or check-box group keeps only a value one of its boxes carries
 * (pg_cf_match_option()); the boxes of a reference are drawn from the records
 * later, so its value is matched there. A pick list is matched later, in
 * pg_cf_apply_field_bindings(), against the options it actually draws.
 *
 * @param array $controls _pg_cf_controls() of the widget tree, names as drawn
 * @param array $map      pg_cf_field_map() of the form's page
 * @param array $request  the query parameters (pg_sw_filter_request())
 * @return array field key => value
 */
function pg_cf_url_prefill_values($controls, $map, $request)
{
    $out = array();
    if (!is_array($controls) || !is_array($map) || !is_array($request) || empty($request)) return $out;

    foreach ($controls as $key => $control) {
        if (!is_array($control) || !isset($map[$key]) || !is_array($map[$key])) continue;
        $name = pg_sw_url_param_name(isset($control['url_param']) ? $control['url_param'] : '');
        if ($name === '') continue;

        $row = $map[$key];
        if (!empty($control['office_use_only']) || !empty($row['office_use_only'])) continue;

        // The row's type is what custom_form.php validates; the control's is
        // what the page draws until the next save. Both must allow it.
        $types = array(
            isset($row['type']) ? (string)$row['type'] : '',
            isset($control['type']) ? (string)$control['type'] : '',
        );
        if (in_array('file upload', $types, true)) continue;

        // The values the boxes draw, each once: a group that repeats one
        // value is still a single yes/no box.
        $options = array();
        $drawn   = (isset($control['options']) && is_array($control['options'])) ? $control['options'] : array();
        foreach ($drawn as $option) {
            if (!is_array($option) || !isset($option['value'])) continue;
            $option_value = (string)$option['value'];
            if ($option_value !== '' && !in_array($option_value, $options, true)) $options[] = $option_value;
        }
        $reference = pg_coll_field_kind(isset($row['collection_kind']) ? $row['collection_kind'] : '', $types[0]) === 'reference';
        if (in_array('check box', $types, true) && count($options) < 2 && !$reference) continue;

        $max = 1000;
        $maxlength = isset($row['maxlength']) ? (int)$row['maxlength'] : 0;
        if ($maxlength > 0 && $maxlength < $max) $max = $maxlength;

        $multiline = ($types[0] === 'text area' && $types[1] === 'text area');
        $value = pg_cf_url_prefill_value($request, $name, $multiline, $max);
        if ($value === '') continue;

        if (!$reference && (in_array('radio button', $types, true) || in_array('check box', $types, true))) {
            $value = pg_cf_match_option($value, $options);
            if ($value === '') continue;
        }
        $out[$key] = $value;
    }
    return $out;
}

/**
 * What a bound control should start out showing. The legacy form screen's
 * order, with a designed form's named address parameter after ?value_<id>
 * (a source the legacy screen does not have). The order matters and is not
 * arbitrary:
 *
 *   1. what the visitor typed before a failed submission - never lose that
 *   2. ?value_<id> in the URL - a link that pre-fills the form on purpose
 *   3. $url_value, the control's `_cf.url_param` read from the page address
 *      (pg_cf_url_prefill_values()) - a link that names the field instead
 *      of its row id
 *   4. the visitor's own contact record - the reason contact_field exists
 *   5. the folder name, when the field is set to use it
 *   6. the field's default value
 */
function pg_cf_field_initial_value($field, $lf, $folder_id = 0, $url_value = '')
{
    $id = (int)$field['id'];

    if ($lf) {
        $stored = $lf->get_field_value($id);
        if (is_array($stored) || ($stored !== '' && $stored !== null)) return $stored;
    }
    // An array (value_<id>[]=) is not a value for one control, so it counts as not passed.
    if (isset($_GET['value_' . $id]) && is_string($_GET['value_' . $id]) && trim($_GET['value_' . $id]) !== '') {
        return trim($_GET['value_' . $id]);
    }
    if (is_string($url_value) && $url_value !== '') return $url_value;
    if (!empty($field['contact_field'])) {
        $contact = pg_cf_submitter_contact();
        $key     = (string)$field['contact_field'];
        if (pg_cf_contact_sms($key)) {
            $start = pg_cf_sms_start_value($contact);
            if ($start !== '') return $start;
        } elseif (pg_cf_contact_column($key) && isset($contact[$key]) && $contact[$key] !== '') {
            return (string)$contact[$key];
        }
    }
    if (!empty($field['use_folder_name_for_default_value']) && (int)$folder_id > 0) {
        $name = (string)db_value("SELECT folder_name FROM folder WHERE folder_id = '" . (int)$folder_id . "' LIMIT 1");
        if ($name !== '') return $name;
    }
    if (isset($field['default_value']) && (string)$field['default_value'] !== '') {
        return (string)$field['default_value'];
    }
    return '';
}

/**
 * The posted values of a pick list, radio button or check box group that its
 * option list does not have, each once, in the order sent. An empty value is
 * no value (a field left blank); values are compared exactly, spaces around
 * either side aside. A nested array is skipped here: pg_cf_option_values_ok()
 * refuses it.
 *
 * @param mixed $value          The posted or stored value, a string or a list
 * @param array $option_values  The option values of the field
 * @return string[]
 */
function pg_cf_values_outside_options($value, $option_values)
{
    $known = array();
    foreach ((array) $option_values as $option_value) {
        if (is_scalar($option_value)) $known[trim((string) $option_value)] = true;
    }

    $outside = array();
    foreach ((is_array($value) ? $value : array($value)) as $item) {
        if (!is_scalar($item)) continue;
        $item = trim((string) $item);
        if ($item === '' || isset($known[$item]) || in_array($item, $outside, true)) continue;
        $outside[] = $item;
    }

    return $outside;
}

/**
 * The message of a required field the visitor left empty, as HTML. A lone
 * check box (no more than one option) is a consent whose label is a whole
 * sentence: "<sentence> is required." reads broken, so it gets the short
 * text the browser gives for the same box. Any other field with a label
 * says "<label> is required."; a field without a label gets ''.
 *
 * @param string $type         form_fields.type
 * @param string $label        the field's label as shown, not escaped
 * @param int    $option_count the field's number of options
 * @return string
 */
function pg_cf_required_message($type, $label, $option_count)
{
    if (($type === 'check box') && ((int) $option_count <= 1)) {
        return lang('Check this box to continue.');
    }

    if ((string) $label === '') {
        return '';
    }

    return lang(array('string' => '{var:1} is required.', 'vars' => h((string) $label)));
}

/**
 * A notification subject whose date tokens take a date format: each bare
 * ^^<name>^^ of $names (one with no %%…%% after it) becomes
 * ^^<name>^^%%<format>%%, so the subject writes the date as the e-mail's body
 * does instead of the plain day/month/year of an unformatted token. A token
 * that already has a format, other tokens and an empty format leave the
 * subject as it is.
 *
 * @param string $subject
 * @param array  $names   field names of the date fields
 * @param string $format  a PHP date() format
 * @return string
 */
function pg_cf_subject_date_format($subject, $names, $format)
{
    $subject = (string) $subject;
    $format = (string) $format;

    if (($format === '') || (strpos($format, '%') !== false)) {
        return $subject;
    }

    foreach ((array) $names as $name) {
        $token = '^^' . $name . '^^';
        $subject = preg_replace('/' . preg_quote($token, '/') . '(?!%%)/', $token . '%%' . str_replace(array('\\', '$'), array('\\\\', '\\$'), $format) . '%%', $subject);
    }

    return $subject;
}

/**
 * Whether a posted pick list, radio button or check box value holds only
 * values of the field's option list (or nothing). The browser can send only
 * those; anything else was made up outside the form.
 *
 * @param mixed $value
 * @param array $option_values
 * @return bool
 */
function pg_cf_option_values_ok($value, $option_values)
{
    foreach ((is_array($value) ? $value : array($value)) as $item) {
        if (($item !== null) && !is_scalar($item)) return false;
    }

    return pg_cf_values_outside_options($value, $option_values) === array();
}

/**
 * The error a pick list, radio button or check box value gets when it holds
 * a value outside the field's option list, as HTML; null when it passes. A
 * field of another type, or one with no option rows (a lone box posting
 * "on"), is not held to a list.
 *
 * @param array $field         the field's row, with type and label
 * @param mixed $value         the posted value, a string or a list
 * @param array $option_values the field's form_field_options values
 * @return string|null
 */
function pg_cf_option_value_error($field, $value, $option_values)
{
    if (!pg_cf_type_has_options(isset($field['type']) ? (string) $field['type'] : '')) return null;

    $option_values = (array) $option_values;
    if (($option_values === array()) || pg_cf_option_values_ok($value, $option_values)) return null;

    $label = isset($field['label']) ? (string) $field['label'] : '';
    if (function_exists('pg_tr_label')) $label = pg_tr_label($label);

    return lang(array('string' => 'Please choose a valid option for {var:1}', 'vars' => h($label)));
}

/**
 * Give every label the control it names.
 *
 * A <label> without `for` only reaches its control by wrapping it, which the
 * Bootstrap block does not do - label and control are siblings. So a label
 * drawn by hand names nothing: clicking it does not focus the field, and a
 * screen reader reads the field as unlabelled. The ids are known only after
 * pg_cf_apply_field_bindings() has run (it invents one for a control that had
 * none), so this is a pass of its own, after it.
 *
 * A wrapper holding several controls is left alone - which of them the label
 * belongs to is a guess, and a wrong `for` is worse than a missing one.
 */
function pg_cf_link_labels(&$tree)
{
    if (!is_array($tree)) return;

    $tag_of = function ($n) {
        return (is_array($n) && isset($n['type']) && $n['type'] === 'semantic' && isset($n['props']['tag']))
            ? strtolower((string)$n['props']['tag']) : '';
    };
    $attr_of = function ($n, $name) {
        if (!is_array($n) || empty($n['props']['_attrs']) || !is_array($n['props']['_attrs'])) return null;
        foreach ($n['props']['_attrs'] as $a) {
            if (is_array($a) && isset($a['name']) && $a['name'] === $name) {
                return isset($a['value']) ? (string)$a['value'] : '';
            }
        }
        return null;
    };
    $id_of = function ($n) use ($attr_of) {
        if (is_array($n) && isset($n['props']['id']) && trim((string)$n['props']['id']) !== '') {
            return trim((string)$n['props']['id']);
        }
        $a = $attr_of($n, 'id');
        return ($a === null) ? '' : trim($a);
    };

    // Every id in this tree, so a `for` pointing at something that is no
    // longer here can be told apart from one that is correct. A dangling
    // `for` is worse than a missing one: the label reaches nothing AND the
    // renderer would leave it alone, so nothing on screen says it is broken.
    // It happens the ordinary way - the control's id was edited and the
    // label was written before that.
    $ids = array();
    $collect_ids = function ($node) use (&$collect_ids, &$ids, $id_of) {
        if (!is_array($node)) return;
        $id = $id_of($node);
        if ($id !== '') $ids[$id] = true;
        if (!empty($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $c) { $collect_ids($c); }
        }
    };
    $collect_ids($tree);

    $walk = function (&$node) use (&$walk, $tag_of, $attr_of, $id_of, $ids) {
        if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) return;

        $labels   = array();
        $controls = array();
        foreach ($node['children'] as $i => $child) {
            $t = $tag_of($child);
            if ($t === 'label') {
                $for = $attr_of($child, 'for');
                $for = ($for === null) ? '' : trim($for);
                if ($for === '' || !isset($ids[$for])) $labels[] = $i;
            } elseif (in_array($t, array('input', 'select', 'textarea'), true)) {
                $type = strtolower((string)$attr_of($child, 'type'));
                // A hidden field has nothing to label.
                if ($type !== 'hidden') $controls[] = $i;
            }
        }
        if (count($labels) === 1 && count($controls) === 1) {
            $target = $id_of($node['children'][$controls[0]]);
            if ($target !== '') {
                $li =& $node['children'][$labels[0]];
                if (!isset($li['props']['_attrs']) || !is_array($li['props']['_attrs'])) {
                    $li['props']['_attrs'] = array();
                }
                // Replace, not append: a dangling `for` is still in the list
                // and two `for` attributes on one element is undefined.
                $li['props']['_attrs'] = array_values(array_filter($li['props']['_attrs'],
                    function ($a) { return !(is_array($a) && isset($a['name']) && $a['name'] === 'for'); }));
                $li['props']['_attrs'][] = array('name' => 'for', 'value' => $target);
                unset($li);
            }
        }

        foreach ($node['children'] as &$child) { $walk($child); }
        unset($child);
    };
    $walk($tree);
}

/**
 * Give every hint to the control it stands under.
 *
 * A hint is a text with the class `form-text` beside a control. Seen, it
 * belongs to the field; a screen reader reads it with the field only when the
 * control names it in aria-describedby, which a design seldom writes. The
 * control is the one the hint's element holds; over several, a fieldset (a
 * radio group, a table question) takes the hint itself, and any other element
 * is left alone: whose hint it is would be a guess. A hint without an id gets
 * one, a control keeps what it named before. After pg_cf_link_labels(), when
 * the ids are final.
 */
function pg_cf_link_hints(&$tree)
{
    $class_of = function ($n) {
        return ' ' . (is_array($n) ? trim((string) ($n['props']['cssClass'] ?? '')) : '') . ' ';
    };
    $id_of = function ($n, $attrs) {
        $id = trim((string) ($n['props']['id'] ?? ''));

        return ($id !== '') ? $id : trim((string) ($attrs['id'] ?? ''));
    };
    // The controls an element holds, as paths of child indexes from it.
    $controls = function ($node, $path) use (&$controls) {
        $tag = ((($node['type'] ?? '') === 'semantic') && isset($node['props']['tag'])) ? strtolower((string) $node['props']['tag']) : '';

        if (in_array($tag, array('input', 'select', 'textarea'), true)) {
            $type = strtolower((string) (_pg_cf_node_attrs($node)['type'] ?? ''));

            return in_array($type, array('hidden', 'submit', 'reset', 'button', 'image'), true) ? array() : array($path);
        }

        $out = array();

        foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $i => $child) {
            if (is_array($child)) $out = array_merge($out, $controls($child, array_merge($path, array($i))));
        }

        return $out;
    };
    $describe = function (&$node, $ids) {
        $named = preg_split('/\s+/', trim((string) (_pg_cf_node_attrs($node)['aria-describedby'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
        $all = array_merge($named, array_diff($ids, $named));

        if ($all !== $named) _pg_form_node_set_attr($node, 'aria-describedby', implode(' ', $all));
    };
    $walk = function (&$node) use (&$walk, $class_of, $id_of, $controls, $describe) {
        if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) return;

        $hints = array();
        foreach ($node['children'] as $i => $child) {
            if (strpos($class_of($child), ' form-text ') !== false) $hints[] = $i;
        }

        if ($hints) {
            $found = $controls($node, array());
            $group = (($node['type'] ?? '') === 'semantic') && (strtolower((string) ($node['props']['tag'] ?? '')) === 'fieldset');
            $base = '';

            if (count($found) === 1) {
                $control = &_pg_form_node_at($node, $found[0]);
                $base = $id_of($control, _pg_cf_node_attrs($control));
            } elseif ((count($found) > 1) && $group) {
                $control = &$node;
                $first = &_pg_form_node_at($node, $found[0]);
                $base = $id_of($first, _pg_cf_node_attrs($first));
                unset($first);
            }

            if ($base !== '') {
                $ids = array();

                foreach ($hints as $n => $i) {
                    $id = $id_of($node['children'][$i], _pg_cf_node_attrs($node['children'][$i]));

                    if ($id === '') {
                        $id = $base . '-hint' . (($n > 0) ? '-' . ($n + 1) : '');
                        $node['children'][$i]['props']['id'] = $id;
                    }

                    $ids[] = $id;
                }

                $describe($control, $ids);
            }

            unset($control);
        }

        foreach ($node['children'] as &$child) { $walk($child); }
        unset($child);
    };
    $walk($tree);
}

/**
 * Resolve every control of a designed form against the page's field rows.
 *
 * custom_form.php addresses fields by their numeric row id ($_POST[<id>]), so
 * the id is what has to reach the browser - but the designer only ever wrote
 * a name. This walker looks the name up in the page's rows at render time and
 * rewrites `name` to the id. A control whose name has no row (the page has not
 * been saved since it was drawn) is left as it is: it posts under its own
 * name, custom_form.php ignores it, and nothing breaks.
 *
 * Office-use-only controls are kept only for $staff (the page in edit mode,
 * viewed by someone who may edit it); for a visitor the control goes, its
 * label goes with it, and a wrapper left empty goes after them. That is the
 * legacy rule: custom_form.php reads such a field from the POST only when the
 * form says `office_use_only=true`, and otherwise stores its default value.
 *
 * $lf is the page's liveform, used to re-fill what the visitor typed when the
 * submission came back with an error.
 *
 * $url_values are the starting values the controls' `_cf.url_param` read from
 * the page address (pg_cf_url_prefill_values(), field key => value). They
 * come after ?value_<id> (pg_cf_field_initial_value()). A pick list keeps
 * one only when an option it draws carries it; otherwise the next source
 * applies.
 *
 * A text area whose row is rich text (`wysiwyg`) gets `data-pg-rich-text`,
 * and the page brings the editor for it (pg_cf_rich_text_inject()). Its
 * `required` moves to `aria-required`, because the editor hides the control
 * the browser would check; the server still refuses an empty answer. Its
 * starting value goes through pg_sanitize_rich_text(), because the editor
 * reads that text as HTML and a pre-fill link can put anything there.
 */
function pg_cf_apply_field_bindings(&$tree, $map, $lf = null, $cf_folder_id = 0, $staff = false, $url_values = array())
{
    if (!is_array($tree)) return;

    $tag_lc = (isset($tree['type']) && $tree['type'] === 'semantic' && isset($tree['props']['tag']))
        ? strtolower((string)$tree['props']['tag']) : '';

    if (in_array($tag_lc, array('input', 'select', 'textarea'), true)) {
        if (!isset($tree['props']['_attrs']) || !is_array($tree['props']['_attrs'])) {
            $tree['props']['_attrs'] = array();
        }
        $attrs      = _pg_cf_node_attrs($tree);
        $input_type = ($tag_lc === 'input') ? strtolower((string)(isset($attrs['type']) ? $attrs['type'] : 'text')) : '';
        $name       = pg_cf_clean_field_name(isset($attrs['name']) ? $attrs['name'] : '');
        $key        = mb_strtolower($name, 'UTF-8');

        if ($name !== '' && isset($map[$key])
            && !in_array($input_type, array('submit', 'reset', 'button', 'image'), true)) {

            $row      = $map[$key];
            $field_id = (int)$row['id'];

            $set_attr = function (&$list, $attr, $value) {
                $list = array_values(array_filter($list, function ($a) use ($attr) {
                    return !(is_array($a) && isset($a['name']) && $a['name'] === $attr);
                }));
                if ($value !== null) $list[] = array('name' => $attr, 'value' => $value);
            };

            // `id` is left exactly as drawn: the designer's <label for="…">
            // points at it. One is only INVENTED for a control that has none.
            $existing_id = isset($attrs['id']) ? trim((string)$attrs['id']) : '';
            $set_attr($tree['props']['_attrs'], 'id', null);
            if ($existing_id !== '') {
                $tree['props']['id'] = $existing_id;
            } else {
                static $cf_seq = array();
                $cf_seq[$field_id] = isset($cf_seq[$field_id]) ? $cf_seq[$field_id] + 1 : 0;
                $tree['props']['id'] = 'cf_' . $field_id . ($cf_seq[$field_id] > 0 ? '_' . $cf_seq[$field_id] : '');
            }

            // A multi-select, a checkbox group and a ranking's pick lists
            // (one a place, pg_cf_ranking_mark()) post an array.
            $cf_rank = isset($tree['props']['_pg_cf_rank']) ? (int)$tree['props']['_pg_cf_rank'] : null;
            unset($tree['props']['_pg_cf_rank']);
            $array_post = ($tag_lc === 'select' && (!empty($row['multiple']) || $cf_rank !== null))
                       || ($input_type === 'checkbox' && !empty($row['multiple']));
            $set_attr($tree['props']['_attrs'], 'name', $field_id . ($array_post ? '[]' : ''));

            // A rich-text text area is marked for the page, which loads one
            // editor for every marked control once the page is drawn in
            // (pg_cf_rich_text_inject()). The editor hides the text area and
            // removes `required` itself (CKEditor), so a browser check on the hidden
            // control would block every submit: `required` becomes
            // aria-required and the server's required check stands.
            $cf_rich = ($tag_lc === 'textarea') && !empty($row['wysiwyg'])
                    && isset($row['type']) && (string)$row['type'] === 'text area';
            if ($cf_rich) {
                $set_attr($tree['props']['_attrs'], 'data-pg-rich-text', '');
                if (array_key_exists('required', $attrs)) {
                    $set_attr($tree['props']['_attrs'], 'required', null);
                    $set_attr($tree['props']['_attrs'], 'aria-required', 'true');
                }
            }

            // `required` on every box of a checkbox GROUP would make the
            // browser demand all of them ticked. The server checks that one
            // is; the browser is told nothing. A lone consent box keeps it.
            if ($input_type === 'checkbox' && array_key_exists('required', $attrs)) {
                static $cf_option_count = array();
                if (!isset($cf_option_count[$field_id])) {
                    $cf_ref_boxes = pg_cf_reference_choices_for($row);
                    $cf_option_count[$field_id] = ($cf_ref_boxes !== null) ? count($cf_ref_boxes) : (int)db_value(
                        "SELECT COUNT(*) FROM form_field_options WHERE form_field_id = '$field_id'");
                }
                if ($cf_option_count[$field_id] > 1) $set_attr($tree['props']['_attrs'], 'required', null);
            }

            // The message the browser shows when `pattern` refuses the value.
            // The pattern itself is the designer's own attribute.
            $cf_msg = isset($row['validation_message']) ? trim((string)$row['validation_message']) : '';
            if ($cf_msg !== '' && isset($attrs['pattern']) && trim((string)$attrs['pattern']) !== '') {
                $set_attr($tree['props']['_attrs'], 'title', $cf_msg);
            }

            // The visitor rules in the browser (custom_form.php checks them
            // again): a day picker starts at today, and a field required for
            // some answers of another names that field's control and the
            // answers, for pg_cf_validation_script() to switch `required`.
            // Not on a box of a group, which never carries `required` here,
            // nor on a field that is always required.
            $cf_rules = pg_cf_rules_clean(isset($row['rules']) ? $row['rules'] : '', (string)$row['type']);
            if (isset($cf_rules['min_date']) && $input_type === 'date') {
                $set_attr($tree['props']['_attrs'], 'min', pg_cf_rules_today());
            }
            // "Not before this field": the script moves `min` with that field.
            if (isset($cf_rules['not_before']) && in_array($input_type, array('date', 'datetime-local'), true)) {
                foreach (pg_cf_not_before_attrs($row, $map) as $cf_attr => $cf_val) {
                    $set_attr($tree['props']['_attrs'], $cf_attr, $cf_val);
                }
            }
            // A rule in the first shape keeps the first attributes; a rule
            // of conditions is one JSON attribute (pg_cf_rule_attrs()).
            if (isset($cf_rules['required_when']) && empty($row['required']) && $input_type !== 'checkbox' && !$cf_rich) {
                foreach (pg_cf_rule_attrs($cf_rules['required_when'], $map, 'data-pg-required', null, empty($row['office_use_only'])) as $cf_attr => $cf_val) {
                    $set_attr($tree['props']['_attrs'], $cf_attr, $cf_val);
                }
            }
            // A field shown only for some answers of another: every control
            // of it (each box of a group too) names that field's control and
            // the answers, for pg_cf_validation_script() to hide the field's
            // row and disable its controls at load and on every change. A
            // required field carries it too: while hidden it is not required
            // (custom_form.php drops its value and skips its checks).
            // A condition naming the field itself asks nothing.
            if (isset($cf_rules['shown_when'])) {
                foreach (pg_cf_rule_attrs($cf_rules['shown_when'], $map, 'data-pg-shown', (string)$field_id, empty($row['office_use_only'])) as $cf_attr => $cf_val) {
                    $set_attr($tree['props']['_attrs'], $cf_attr, $cf_val);
                }
            }

            // A field's kind draws its control: a number field takes decimal
            // numbers, an image field offers images; a reference pick list
            // lists the records of the form it points into (a product or
            // page pick list the products or pages), below the
            // designer's empty-valued prompt row (one whose form is gone
            // keeps its drawn choices). The server checks them again
            // (pg_coll_check_field()). A reference radio button or check box
            // group was drawn from the records one level up
            // (pg_cf_reference_choice_nodes()).
            $cf_kind = pg_coll_field_kind(isset($row['collection_kind']) ? $row['collection_kind'] : '', (string)$row['type']);
            if ($tag_lc === 'input') {
                foreach (pg_coll_input_attrs($cf_kind, (string)$row['type']) as $attr => $value) {
                    $set_attr($tree['props']['_attrs'], $attr, $value);
                }
            }
            $cf_ref_options = ($tag_lc === 'select') ? pg_cf_reference_choices_for($row) : null;

            // What the browser may fill in; the designer's own attribute wins.
            $cf_autocomplete = pg_cf_autocomplete(
                isset($row['type']) ? $row['type'] : '', isset($row['contact_field']) ? $row['contact_field'] : '');
            if ($cf_autocomplete !== '' && !isset($attrs['autocomplete'])
                && ($tag_lc === 'select' || in_array($input_type, array('text', 'email', 'tel', 'url'), true))) {
                $set_attr($tree['props']['_attrs'], 'autocomplete', $cf_autocomplete);
            }

            // A <select> shows the FIELD's choices. They were written from
            // this very markup on save, so normally the two are identical -
            // but a list edited on the legacy field screen has to reach the
            // visitor without anybody re-drawing the control. The designer's
            // empty-valued prompt row is kept.
            if ($tag_lc === 'select') {
                if ($cf_ref_options !== null) {
                    $opts = array();
                    foreach ($cf_ref_options as $code => $label) {
                        $opts[] = array('label' => $label, 'value' => $code, 'default_selected' => 0);
                    }
                } else {
                    $opts = db_items(
                        "SELECT label, value, default_selected FROM form_field_options
                         WHERE form_field_id = '$field_id' ORDER BY sort_order ASC, id ASC");
                }
                if ((is_array($opts) && !empty($opts)) || $cf_ref_options !== null) {
                    $kept = array();
                    foreach ((array)(isset($tree['children']) ? $tree['children'] : array()) as $child) {
                        if (!is_array($child) || !isset($child['props']['tag'])) continue;
                        if (strtolower((string)$child['props']['tag']) !== 'option') continue;
                        $ca = _pg_cf_node_attrs($child);
                        if (isset($ca['value']) && $ca['value'] === '') { $kept[] = $child; break; }
                    }
                    foreach ((array)$opts as $o) {
                        $oattrs = array(array('name' => 'value', 'value' => (string)$o['value']));
                        if ((int)$o['default_selected'] === 1) $oattrs[] = array('name' => 'selected', 'value' => '');
                        $kept[] = array(
                            'type'     => 'semantic',
                            'props'    => array('tag' => 'option', 'text' => (string)$o['label'], '_attrs' => $oattrs),
                            'children' => array(),
                        );
                    }
                    $tree['children'] = $kept;
                }
            }

            // The value the control's named address parameter carries. A
            // pick list takes it only when one of the options drawn above
            // carries it (in that option's spelling); otherwise it falls
            // through to the contact record, the folder or the default.
            $url_value = (is_array($url_values) && isset($url_values[$key]) && is_string($url_values[$key]))
                ? $url_values[$key] : '';
            if ($tag_lc === 'select' && $url_value !== '') {
                $url_value = pg_cf_match_option($url_value, pg_cf_select_option_values($tree));
            }

            // Starting value: what the visitor typed before a failed
            // submission, a pre-fill link (?value_<id>, then the named
            // address parameter), their own contact record, the folder name,
            // the field default - in that order.
            $stored = pg_cf_field_initial_value($row, $lf, $cf_folder_id, $url_value);
            // A duration box shows a length as the page does, and never starts
            // with a text the save would refuse (a default or an address
            // value); what the visitor typed so comes back as typed.
            $cf_unit = pg_duration_unit($cf_kind);
            if ($cf_unit !== '') {
                if (pg_duration_read($stored, $cf_unit) !== null) $stored = pg_duration_shown($stored, $cf_unit);
                elseif (!$lf || (string)$lf->get_field_value($field_id) === '') $stored = '';
            }
            if ($tag_lc === 'textarea') {
                // The editor parses a rich text area's text as HTML, and the
                // text can come from the address (?value_<id> or the named
                // parameter): it is filtered the way the stored answer will be.
                if (!is_array($stored) && $stored !== '') {
                    $tree['props']['text'] = $cf_rich ? pg_sanitize_rich_text((string)$stored) : (string)$stored;
                }
            } elseif ($input_type === 'checkbox' || $input_type === 'radio') {
                $own = isset($attrs['value']) ? (string)$attrs['value'] : '';
                $hit = is_array($stored) ? in_array($own, $stored, true) : ((string)$stored === $own && $own !== '');
                if ($hit) $set_attr($tree['props']['_attrs'], 'checked', '');
                elseif ($stored !== '' && $stored !== null) $set_attr($tree['props']['_attrs'], 'checked', null);
            } elseif ($tag_lc === 'select' && $cf_rank !== null) {
                $cf_pick = pg_cf_ranking_pick($row, $stored, $cf_rank);
                if ($cf_pick !== null) pg_cf_select_stored_option($tree, $cf_pick);
            } elseif ($tag_lc === 'select') {
                pg_cf_select_stored_option($tree, $stored);
            } elseif ($input_type !== 'file' && $input_type !== 'password') {
                if (!is_array($stored) && $stored !== '') {
                    // A date, date-and-time or time input holds ISO only: a
                    // default in the site's format would be dropped.
                    if (in_array($input_type, array('date', 'datetime-local', 'time'), true)) {
                        $stored = pg_native_date_value($stored, $input_type);
                    }
                    $set_attr($tree['props']['_attrs'], 'value', (string)$stored);
                }
            }
        }
    }

    // A field group or a step break with "Show this group if": its rule for
    // pg_cf_validation_script(), which hides the whole group or step (the
    // step's fieldset takes it over, pg_cf_step_groups()). The server drops
    // the values of its fields (`shown_with`, pg_cf_shown_when_hidden()).
    // A break's rule was settled by the element around it, below.
    $cf_group_rule = ($tag_lc !== '') ? pg_cf_node_group_rule($tree) : null;
    if ($cf_group_rule !== null && !pg_cf_is_step_break($tree)) {
        $cf_group_rule = pg_cf_group_rule_asked($tree, isset($tree['children']) ? $tree['children'] : array(), pg_cf_staff_keys($map));
    }
    if ($cf_group_rule !== null) {
        $cf_group_attrs = (isset($tree['props']['_attrs']) && is_array($tree['props']['_attrs'])) ? $tree['props']['_attrs'] : array();
        foreach (pg_cf_rule_attrs($cf_group_rule, $map, 'data-pg-group') as $cf_attr => $cf_val) {
            $cf_group_attrs[] = array('name' => $cf_attr, 'value' => $cf_val);
        }
        $tree['props']['_attrs'] = $cf_group_attrs;
    }

    if (isset($tree['children']) && is_array($tree['children'])) {
        // What a step holds stands beside its break: "Show this step if" is
        // settled here, before a field is left out or renamed.
        foreach ($tree['children'] as $i => $child) {
            if (!is_array($child) || !isset($child['props']['_cf']['rules']['shown_when']) || !pg_cf_is_step_break($child)) continue;
            $cf_step_rule = pg_cf_group_rule_asked($child, pg_cf_step_span($tree['children'], $i), pg_cf_staff_keys($map));
            if ($cf_step_rule === null) unset($tree['children'][$i]['props']['_cf']['rules']['shown_when']);
            else $tree['children'][$i]['props']['_cf']['rules']['shown_when'] = $cf_step_rule;
        }

        $tree['children'] = pg_cf_reference_choice_nodes(pg_cf_reference_sign_in_nodes($tree['children'], $map), $map);

        // Office-use-only fields never appear on the public form. Dropping
        // just the input would leave its label and an empty Bootstrap block
        // behind, so the label pointing at it goes too, and a wrapper left
        // with nothing in it goes after them. A rows field
        // (includes/fn/collection_rows.php) that the visitor may fill is
        // replaced by the rows editor, which prints its own label; one that
        // cannot draw goes the same way as an office-use-only field.
        $drop_ids = array();
        foreach ($tree['children'] as $child) {
            if (!is_array($child)) continue;
            $ct = (isset($child['type']) && $child['type'] === 'semantic' && isset($child['props']['tag']))
                ? strtolower((string)$child['props']['tag']) : '';
            if (!in_array($ct, array('input', 'select', 'textarea'), true)) continue;
            $ca = _pg_cf_node_attrs($child);
            $ck = mb_strtolower(pg_cf_clean_field_name(isset($ca['name']) ? $ca['name'] : ''), 'UTF-8');
            if ($ck === '' || !isset($map[$ck])) continue;
            $rows_kind = pg_coll_field_kind(isset($map[$ck]['collection_kind']) ? $map[$ck]['collection_kind'] : '',
                isset($map[$ck]['type']) ? (string)$map[$ck]['type'] : '') === 'rows';
            $shown = $staff || (empty($map[$ck]['office_use_only']) && empty($map[$ck]['_pg_cf_sms_dropped']));
            if (!$rows_kind && $shown) continue;
            $drop_ids[] = array('node' => $child, 'id' => isset($ca['id']) ? (string)$ca['id'] : '',
                'html' => ($rows_kind && $shown) ? pg_coll_rows_site_editor($map[$ck], $lf, $staff) : '');
        }
        if (!empty($drop_ids)) {
            $tree['children'] = pg_cf_drop_control_nodes($tree['children'], $drop_ids);
            if (empty($tree['children']) && isset($tree['type']) && $tree['type'] === 'semantic') {
                $tree['props']['_pg_cf_empty'] = true;   // parent prunes it below
            }
        }

        // A star rating's row takes its shape from the stored kind; read
        // while its radios still carry the names they were drawn with.
        pg_cf_rating_draw($tree, $map);
        pg_cf_ranking_mark($tree, $map);
        pg_cf_other_draw($tree, $map, $lf);
        pg_cf_picture_draw($tree, $map);
        pg_duration_draw_hints($tree, $map);

        foreach ($tree['children'] as &$child) {
            pg_cf_apply_field_bindings($child, $map, $lf, $cf_folder_id, $staff, $url_values);
        }
        unset($child);

        $tree['children'] = array_values(array_filter($tree['children'], function ($c) {
            return !(is_array($c) && !empty($c['props']['_pg_cf_empty']));
        }));
    }
}

/**
 * The children of an element without the controls a visitor does not get:
 * each goes with the label naming it and its help text
 * (pg_cf_drop_field_hints()); one with `html` has that in its place. The site
 * and a template's preview (_pg_tpl_preview_form_tree()) leave a field out
 * by this one rule. Pure.
 *
 * @param array $children the element's children
 * @param array $dropped  the controls taken out: rows with `node`, `id` and `html`
 * @return array an empty list when nothing is left
 */
function pg_cf_drop_control_nodes($children, $dropped)
{
    $labels_for = array();
    foreach ($dropped as $d) if ($d['id'] !== '') $labels_for[$d['id']] = true;
    $kept = array();
    foreach ($children as $child) {
        if (!is_array($child)) { $kept[] = $child; continue; }
        $skip = false;
        foreach ($dropped as $d) {
            if ($child !== $d['node']) continue;
            $skip = true;
            if ($d['html'] !== '') {
                $kept[] = array('type' => 'content', 'children' => array(),
                    'props' => array('contentType' => 'custom_html', 'html' => $d['html']));
            }
            break;
        }
        if (!$skip && isset($child['props']['tag'])
            && strtolower((string)$child['props']['tag']) === 'label') {
            $la = _pg_cf_node_attrs($child);
            if (isset($la['for']) && isset($labels_for[(string)$la['for']])) $skip = true;
        }
        if (!$skip) $kept[] = $child;
    }
    // Its help text goes too; a rows editor drawn in the control's place
    // keeps the one written for it.
    return pg_cf_drop_field_hints($kept, array_filter($dropped, function ($d) {
        return $d['html'] === '';
    }));
}

/**
 * The children of an element whose controls were taken out, without the
 * help texts of those controls: an element the control names in
 * aria-describedby or whose id is the control's with "-help", and every
 * Bootstrap help text (class form-text) once nothing else is left there.
 * Pure.
 *
 * @param array $children what is left of the element's children
 * @param array $dropped  the controls taken out: rows with `node` and `id`
 * @return array
 */
function pg_cf_drop_field_hints($children, $dropped)
{
    if (!$dropped) return $children;
    $ids = array();
    foreach ($dropped as $d) {
        $attrs = _pg_cf_node_attrs($d['node']);
        $named = isset($attrs['aria-describedby']) ? (string)$attrs['aria-describedby'] : '';
        foreach (preg_split('/\s+/', $named, -1, PREG_SPLIT_NO_EMPTY) as $id) $ids[$id] = true;
        if ($d['id'] !== '') $ids[$d['id'] . '-help'] = true;
    }
    $kept = array();
    $only_help = true;
    foreach ($children as $child) {
        $props = (is_array($child) && isset($child['props']) && is_array($child['props'])) ? $child['props'] : array();
        $attrs = $props ? _pg_cf_node_attrs($child) : array();
        $id = (string)(isset($props['id']) && $props['id'] !== '' ? $props['id'] : (isset($attrs['id']) ? $attrs['id'] : ''));
        if ($id !== '' && isset($ids[$id])) continue;
        $kept[] = $child;
        $class = isset($props['cssClass']) ? ' ' . $props['cssClass'] . ' ' : '';
        if (strpos($class, ' form-text ') === false) $only_help = false;
    }
    return $only_help ? array() : $kept;
}

/**
 * The choices a reference, product or page field's control offers
 * (pg_coll_kind_options()), or null when its choices stay the drawn ones:
 * the field has none of those kinds, or the form a reference points into
 * is gone. A reference offers the records the site shows the visitor
 * (pg_reference_visitor_options()), and the one the field starts with
 * (reference_asked, pg_cf_reference_ask()). The row's reference_options, when
 * given, stand for that read.
 *
 * @param array $row form_fields row (pg_cf_field_map())
 * @return array|null value => label
 */
function pg_cf_reference_choices_for($row)
{
    $kind = pg_coll_field_kind(isset($row['collection_kind']) ? $row['collection_kind'] : '', isset($row['type']) ? (string)$row['type'] : '');
    $field = array('kind' => $kind, 'reference_page_id' => isset($row['reference_page_id']) ? (int)$row['reference_page_id'] : 0);
    if (isset($row['reference_options']) && is_array($row['reference_options'])) $field['options'] = $row['reference_options'];
    elseif ($kind === 'reference' && $field['reference_page_id'] > 0) $field['options'] = pg_reference_visitor_options($field['reference_page_id'], array(), isset($row['reference_asked']) ? $row['reference_asked'] : array());
    return pg_coll_kind_options($field);
}

/**
 * $map with the value each reference field starts with (what was typed before
 * a refusal, or an address gives) as reference_asked, so a record older than
 * the list is drawn when the visitor may choose it.
 *
 * @param array       $map        pg_cf_field_map()
 * @param object|null $lf         the form's liveform
 * @param array       $url_values pg_cf_url_prefill_values()
 * @return array
 */
function pg_cf_reference_ask($map, $lf, $url_values)
{
    foreach ((array)$map as $key => $row) {
        if (pg_coll_field_kind(isset($row['collection_kind']) ? $row['collection_kind'] : '', isset($row['type']) ? (string)$row['type'] : '') !== 'reference') continue;
        $map[$key]['reference_asked'] = pg_cf_field_initial_value($row, $lf, 0, isset($url_values[$key]) ? $url_values[$key] : '');
    }
    return $map;
}

/**
 * The sign-in line of a reference field that has nothing to offer, as a list
 * of one node, or an empty list (pg_reference_sign_in_hint()). A field for
 * the office is not drawn for a visitor; choices given with the row name no
 * site to sign in to.
 *
 * @param array $row     form_fields row (pg_cf_field_map())
 * @param array $choices what the field offers
 * @return array
 */
function pg_cf_reference_sign_in_node($row, $choices)
{
    $html = (!empty($row['office_use_only']) || isset($row['reference_options'])) ? '' : pg_reference_sign_in_hint((int)$row['reference_page_id'], $choices);
    return ($html === '') ? array() : array(array('type' => 'content', 'children' => array(),
        'props' => array('contentType' => 'custom_html', 'html' => $html)));
}

/**
 * The children of one element with the sign-in line after each reference
 * pick list or text box that has nothing to offer; a radio button or check
 * box group gets it where its options would be
 * (pg_cf_reference_choice_nodes()).
 *
 * @param array $children
 * @param array $map pg_cf_field_map()
 * @return array
 */
function pg_cf_reference_sign_in_nodes($children, $map)
{
    $out = array();
    foreach ($children as $child) {
        $out[] = $child;
        $tag = (is_array($child) && isset($child['type']) && $child['type'] === 'semantic' && isset($child['props']['tag']))
            ? strtolower((string)$child['props']['tag']) : '';
        if ($tag !== 'select' && $tag !== 'input') continue;
        $attrs = _pg_cf_node_attrs($child);
        if (in_array(isset($attrs['type']) ? strtolower($attrs['type']) : '', array('radio', 'checkbox'), true)) continue;
        $key = mb_strtolower(pg_cf_clean_field_name(isset($attrs['name']) ? $attrs['name'] : ''), 'UTF-8');
        if ($key === '' || !isset($map[$key]['type']) || !in_array((string)$map[$key]['type'], array('pick list', 'text box'), true)
            || empty($map[$key]['reference_page_id'])
            || pg_coll_field_kind(isset($map[$key]['collection_kind']) ? $map[$key]['collection_kind'] : '', (string)$map[$key]['type']) !== 'reference') continue;
        foreach (pg_cf_reference_sign_in_node($map[$key], (array)pg_cf_reference_choices_for($map[$key])) as $node) $out[] = $node;
    }
    return $out;
}

/**
 * The children of one element with each reference radio button or check
 * box group drawn from the records it may point at: the group's first
 * option (the box, or the wrapper holding only the box and its label, or
 * the box and the label right after it) is repeated once per record, in
 * place of every option the designer drew; the box carries the record's
 * code, its label the record's label, and each box an id of its own the
 * label points at. A group with nothing to offer keeps no option: a
 * drawn value is not a record and the server refuses it
 * (pg_coll_check_field()); the sign-in line stands in its place where a
 * sign-in could give one (pg_cf_reference_sign_in_node()). Name, checked state and the rest are settled
 * by pg_cf_apply_field_bindings() afterwards.
 *
 * @param array $children
 * @param array $map pg_cf_field_map()
 * @return array
 */
function pg_cf_reference_choice_nodes($children, $map)
{
    $any = false;
    foreach ((array)$map as $row) {
        if (in_array(isset($row['type']) ? (string)$row['type'] : '', array('radio button', 'check box'), true)
            && pg_coll_field_kind(isset($row['collection_kind']) ? $row['collection_kind'] : '', (string)$row['type']) === 'reference') {
            $any = true;
            break;
        }
    }
    if (!$any) return $children;

    $tag_of = function ($n) {
        return (is_array($n) && isset($n['type']) && $n['type'] === 'semantic' && isset($n['props']['tag']))
            ? strtolower((string)$n['props']['tag']) : '';
    };
    // The field key of a reference radio button or check box, else ''. A box
    // already drawn from a record is not drawn again one level down.
    $box_key = function ($n) use ($tag_of, $map) {
        if ($tag_of($n) !== 'input' || !empty($n['props']['_pg_cf_ref_drawn'])) return '';
        $a = _pg_cf_node_attrs($n);
        $t = isset($a['type']) ? strtolower($a['type']) : '';
        if ($t !== 'radio' && $t !== 'checkbox') return '';
        $key = mb_strtolower(pg_cf_clean_field_name(isset($a['name']) ? $a['name'] : ''), 'UTF-8');
        return ($key !== '' && isset($map[$key])) ? $key : '';
    };
    $controls = function ($n) use (&$controls, $tag_of) {
        $count = in_array($tag_of($n), array('input', 'select', 'textarea'), true) ? 1 : 0;
        if (is_array($n) && !empty($n['children']) && is_array($n['children'])) {
            foreach ($n['children'] as $c) $count += $controls($c);
        }
        return $count;
    };

    // Every option of a group: field key => list of (first index, last
    // index, kind of unit); the box sits at the unit's 'box' path.
    $units = array();
    $count = count($children);
    $list  = array_values($children);
    for ($i = 0; $i < $count; $i++) {
        $child = $list[$i];
        $key = $box_key($child);
        if ($key !== '') {
            $last = ($i + 1 < $count && $tag_of($list[$i + 1]) === 'label' && $controls($list[$i + 1]) === 0) ? $i + 1 : $i;
            $units[$key][] = array('from' => $i, 'to' => $last, 'wrapped' => false);
            $i = $last;
            continue;
        }
        // A wrapper holds the box and one label, beside inline text only
        // (div.form-check); one holding a legend or the question's own
        // label too is looked into instead.
        if (!is_array($child) || empty($child['children']) || !is_array($child['children']) || $controls($child) !== 1) continue;
        $key = '';
        $labels = 0;
        $plain = true;
        foreach ($child['children'] as $inner) {
            $inner_key = $box_key($inner);
            if ($inner_key !== '') { $key = $inner_key; continue; }
            $inner_tag = $tag_of($inner);
            if ($inner_tag === 'label') $labels++;
            elseif (!in_array($inner_tag, array('span', 'small', 'strong', 'em', 'b', 'i'), true)) $plain = false;
        }
        if ($key !== '' && $plain && $labels <= 1) $units[$key][] = array('from' => $i, 'to' => $i, 'wrapped' => true);
    }

    $replace = array();
    $skip    = array();
    foreach ($units as $key => $found) {
        $choices = pg_cf_reference_choices_for($map[$key]);
        if ($choices === null) continue;
        $first = $found[0];
        $template = array_slice($list, $first['from'], $first['to'] - $first['from'] + 1);
        $new = array();
        $k = 0;
        foreach ($choices as $code => $label) {
            foreach (pg_cf_reference_choice_unit($template, $first['wrapped'], (string)$code, (string)$label, (int)$map[$key]['id'], $k++, $box_key) as $node) {
                $new[] = $node;
            }
        }
        if (!$choices) $new = pg_cf_reference_sign_in_node($map[$key], $choices);
        $replace[$first['from']] = $new;
        foreach ($found as $unit) {
            for ($j = $unit['from']; $j <= $unit['to']; $j++) $skip[$j] = true;
        }
    }
    if (!$replace) return $children;

    $out = array();
    foreach ($list as $i => $child) {
        if (isset($replace[$i])) foreach ($replace[$i] as $node) $out[] = $node;
        if (!isset($skip[$i])) $out[] = $child;
    }
    return $out;
}

/**
 * One option of a reference group (pg_cf_reference_choice_nodes()) for one
 * record: the template's box takes the code and an id of its own, without
 * the designer's checked state; its label takes the record's label and
 * points at the box.
 *
 * @param array    $template the option's nodes: the box and its label, or the wrapper
 * @param bool     $wrapped  the template is one wrapper holding both
 * @param string   $code
 * @param string   $label
 * @param int      $field_id
 * @param int      $k        the record's place in the group, from 0
 * @param callable $box_key  the field key of a reference box, else ''
 * @return array
 */
function pg_cf_reference_choice_unit($template, $wrapped, $code, $label, $field_id, $k, $box_key)
{
    $without = function ($attrs, $names) {
        return array_values(array_filter(is_array($attrs) ? $attrs : array(), function ($a) use ($names) {
            return !(is_array($a) && isset($a['name']) && in_array(strtolower((string)$a['name']), $names, true));
        }));
    };
    $nodes = $wrapped ? $template[0]['children'] : $template;

    $id = '';
    foreach ($nodes as $n) {
        if ($box_key($n) === '') continue;
        $a  = _pg_cf_node_attrs($n);
        $id = isset($a['id']) ? trim($a['id']) : '';
        break;
    }
    $id = (($id !== '') ? $id : 'cf_' . $field_id) . ($k > 0 ? '_r' . $k : '');

    foreach ($nodes as &$n) {
        if ($box_key($n) !== '') {
            $n['props']['id'] = $id;
            $n['props']['_attrs'] = $without(isset($n['props']['_attrs']) ? $n['props']['_attrs'] : array(), array('id', 'value', 'checked'));
            $n['props']['_attrs'][] = array('name' => 'value', 'value' => $code);
            $n['props']['_pg_cf_ref_drawn'] = true;
        } elseif (isset($n['props']['tag']) && strtolower((string)$n['props']['tag']) === 'label') {
            $n['props']['text'] = $label;
            unset($n['props']['html']);
            $n['children'] = array();
            $n['props']['_attrs'] = $without(isset($n['props']['_attrs']) ? $n['props']['_attrs'] : array(), array('for'));
            $n['props']['_attrs'][] = array('name' => 'for', 'value' => $id);
        }
    }
    unset($n);

    if (!$wrapped) return $nodes;
    $wrapper = $template[0];
    $wrapper['children'] = $nodes;
    return array($wrapper);
}

/**
 * Bootstrap's validation switch-on, once per page.
 *
 * Bootstrap ships the CSS for :invalid feedback but leaves the "only after
 * they try to submit" behaviour to the site — without it every field is red
 * before the visitor has typed anything, which reads as "you already got it
 * wrong". This is Bootstrap's own documented snippet, scoped to the forms
 * this widget renders.
 *
 * Emitted once even when a page carries two forms: it binds by class.
 *
 * A refused field also says what is wrong in text (WCAG 3.3.1, #9054): the
 * form carries `novalidate`, so the browser shows none of its own messages,
 * and Bootstrap's :invalid styles only draw a red border. The text is the
 * one the server gives (pg_form_mark_invalid_controls(), liveform), in the
 * markup it uses: an `invalid-feedback` element after the field with an id
 * every control of the field names in aria-describedby, and
 * aria-invalid="true". The wording is pg_cf_validation_messages(), in the
 * page's language, with the field's label read from the page; a check the
 * wording does not cover (a pattern, a range, a length) takes the browser's
 * own message. A field the server refused keeps its text until this script
 * finds the field wrong itself; once it has, the text follows the field
 * after every change and goes when the field is right. A stepped form's
 * Next asks for the same text (form.pgFieldErrors(step)).
 */
function pg_cf_validation_script()
{
    static $emitted = false;
    if ($emitted) return '';
    $emitted = true;
    $messages = json_encode(pg_cf_validation_messages(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    // Emitted once, inside the first form on the page; the forms below it are
    // not in the document yet at that point, so the binding waits for
    // DOMContentLoaded and then takes every .pg-cf-form on the page (custom
    // forms and the member widgets' forms alike).
    return '<script>' . pg_cf_rules_script_source() . '(function(){'
         . 'var M=' . $messages . ',R=window.PgFormRules;'
         . 'var bind=function(){var f=document.querySelectorAll(".pg-cf-form");'
         . 'Array.prototype.forEach.call(f,function(form){'
         . 'if(form.getAttribute("data-pg-validated"))return;form.setAttribute("data-pg-validated","1");'
         // The fields of the form (or of one step, root): its controls
         // grouped by name, a check box group's "[]" left off.
         . 'var fields=function(root){var g={},list=[];Array.prototype.forEach.call(form.elements,function(c){'
         . 'var t=(c.type||"").toLowerCase();'
         . 'if(!c.name||!/^(INPUT|SELECT|TEXTAREA)$/.test(c.tagName)||["hidden","submit","button","reset","image"].indexOf(t)!==-1)return;'
         . 'if(root&&!root.contains(c))return;var n=c.name.replace(/\[\]$/,"");'
         . 'if(!g[n]){g[n]=[];list.push(g[n]);}g[n].push(c);});return list;};'
         . 'var wrong=function(cs){for(var i=0;i<cs.length;i++){if(cs[i].willValidate&&!cs[i].validity.valid)return cs[i];}return null;};'
         // The field's label as the page shows it: a group's own legend
         // (not a step's) and a table row's statement, else the control's label or aria-label; a
         // closing "*" or ":" left off, a sentence-long one not used.
         . 'var tidy=function(s){return String(s||"").replace(/\s+/g," ").replace(/[\s*:]+$/,"").trim();};'
         . 'var label=function(cs){var c=cs[0],s="";'
         . 'if(c.type==="radio"||cs.length>1){var fs=c.closest("fieldset");'
         . 'if(fs&&!fs.hasAttribute("data-pg-step")&&cs.every(function(o){return fs.contains(o);})){'
         . 'for(var k=0;k<fs.children.length;k++){if(fs.children[k].tagName==="LEGEND"){s=fs.children[k].textContent;break;}}}'
         // A table question's row is "Table · Row", as the server names
         // it: the statement is its cell's own text, never an error in it.
         . 'var tr=(c.type==="radio"&&c.parentElement&&c.parentElement.tagName==="TD")?c.closest("tr"):null,th=tr?tr.firstElementChild:null;'
         . 'if(th&&th.tagName==="TH"){var r=tidy(Array.prototype.filter.call(th.childNodes,function(x){return x.nodeType===3;}).map(function(x){return x.nodeValue;}).join(" "));'
         . 'if(r)s=tidy(s)?tidy(s)+" · "+r:r;}}'
         . 'else{if(c.labels&&c.labels.length)s=c.labels[0].textContent;if(!tidy(s))s=c.getAttribute("aria-label");}'
         . 's=tidy(s);return(s.length>80)?"":s;};'
         . 'var put=function(t,l){return t.split("{label}").join(l);};'
         . 'var say=function(cs,c){var v=c.validity,t=(c.type||"").toLowerCase(),l=label(cs);'
         . 'if(v.valueMissing){if(t==="checkbox"&&cs.length===1)return M.box;if(l)return put(M.required,l);'
         . 'return(t==="radio"||t==="checkbox")?M.choose:M.fill;}'
         . 'if(v.typeMismatch&&t==="email")return l?put(M.email,l):M.emailBare;'
         // A date before the one in the field it may not come before; one
         // before today as well keeps the browser's own words.
         . 'if(v.rangeUnderflow&&c.pgNotBefore&&!(c.pgFirstMin&&c.value<c.pgFirstMin))return c.pgNotBefore;'
         . 'return c.validationMessage||M.fill;};'
         // The text a control names in aria-describedby, the server's
         // included; a new one goes where the server puts it: after the
         // last control (and a label right behind it), last in a
         // form-check row, last in a table question row's statement cell,
         // after a ranking's list, last in an input group.
         . 'var textOf=function(cs){for(var i=0;i<cs.length;i++){var ids=(cs[i].getAttribute("aria-describedby")||"").split(/\s+/);'
         . 'for(var j=0;j<ids.length;j++){var e=ids[j]?document.getElementById(ids[j]):null;if(e&&e.classList.contains("invalid-feedback"))return e;}}return null;};'
         . 'var place=function(cs,fb){var c=cs[cs.length-1],t=(c.type||"").toLowerCase(),p=c.parentElement,n=c.nextElementSibling;'
         // A date or time field's posted input is hidden behind the box
         // people type in (pg_fields.js): the text goes after the box.
         . 'if(n&&c.classList.contains("pg-field-native")){c=n;n=c.nextElementSibling;}'
         // A table question's radio: last in its row's statement cell.
         . 'var tr=(p&&t==="radio"&&p.tagName==="TD")?p.closest("tr"):null,th=tr?tr.firstElementChild:null;'
         . 'if(th&&th.tagName==="TH"){th.appendChild(fb);return;}'
         // A ranking's pick list: after the whole list.
         . 'var rr=c.closest(".pg-ranking-row");if(rr&&rr.parentElement){rr.parentElement.insertAdjacentElement("afterend",fb);return;}'
         . 'if(p&&(t==="checkbox"||t==="radio")&&(p.classList.contains("form-check")||p.classList.contains("pg-picture-opt"))){p.appendChild(fb);return;}'
         . 'if(p&&p.classList.contains("input-group")){p.classList.add("has-validation");p.appendChild(fb);return;}'
         . '((n&&n.tagName==="LABEL")?n:c).insertAdjacentElement("afterend",fb);};'
         . 'var describe=function(c,id,on){var ids=(c.getAttribute("aria-describedby")||"").split(/\s+/).filter(function(x){return x&&x!==id;});'
         . 'if(on)ids.push(id);if(ids.length){c.setAttribute("aria-describedby",ids.join(" "));}else{c.removeAttribute("aria-describedby");}};'
         // live: after a change, a field this script has not reported on
         // gets its text only once the form (or its step) shows the
         // checks; a field it reported on that is right again loses the
         // text, its marks and the server's is-invalid.
         . 'var mark=function(cs,live){var c=wrong(cs),own=cs[0].hasAttribute("data-pg-checked"),fb=textOf(cs);'
         . 'if(!c){if(!own)return;cs.forEach(function(o){o.removeAttribute("data-pg-checked");o.removeAttribute("aria-invalid");'
         . 'o.classList.remove("is-invalid");if(fb)describe(o,fb.id,false);});if(fb&&fb.parentNode)fb.parentNode.removeChild(fb);return;}'
         . 'if(live&&!own&&!c.closest(".was-validated"))return;'
         . 'if(!fb){var base=(cs[0].id||("pg-field-"+cs[0].name.replace(/\[\]$/,"").replace(/[^A-Za-z0-9_-]+/g,"-")))+"-feedback",id=base,k=1;'
         . 'while(document.getElementById(id))id=base+"-"+(++k);'
         . 'fb=document.createElement("div");fb.id=id;fb.className="invalid-feedback d-block pg-inline-feedback";fb.setAttribute("data-pg-source","check");place(cs,fb);}'
         . 'fb.textContent=say(cs,c);'
         . 'cs.forEach(function(o){o.setAttribute("data-pg-checked","");o.setAttribute("aria-invalid","true");describe(o,fb.id,true);});};'
         . 'var check=function(root,live){fields(root).forEach(function(cs){mark(cs,live);});};'
         . 'form.pgFieldErrors=function(root){check(root||null,false);};'
         // A button carrying formnovalidate (a Cancel beside a required
         // field) submits without the check, as the browser itself would.
         . 'form.addEventListener("submit",function(e){'
         . 'if(e.submitter&&e.submitter.hasAttribute("formnovalidate"))return;'
         . 'if(!form.checkValidity()){e.preventDefault();e.stopPropagation();check(null,false);'
         // Controls only: a <fieldset> holding an invalid control (a step,
         // a box group) matches :invalid too and takes no focus. The text
         // is in place first, so a screen reader reads it with the field.
         . 'var bad=form.querySelector("input:invalid,select:invalid,textarea:invalid");if(bad&&bad.focus)bad.focus();}'
         . 'form.classList.add("was-validated");},false);'
         // An image field (data-pg-image-preview) shows the chosen picture
         // below itself before the form is sent.
         . 'Array.prototype.forEach.call(form.querySelectorAll("input[type=file][data-pg-image-preview]"),function(input){'
         . 'var img=null,url="";input.addEventListener("change",function(){'
         . 'if(url){URL.revokeObjectURL(url);url="";}'
         . 'var file=input.files&&input.files[0];'
         . 'if(!file||!/^image\\//.test(file.type)||!window.URL){if(img)img.hidden=true;return;}'
         . 'if(!img){img=document.createElement("img");img.className="img-thumbnail d-block mt-2";img.alt="";'
         . 'img.style.maxHeight="12rem";input.insertAdjacentElement("afterend",img);}'
         . 'url=URL.createObjectURL(file);img.src=url;img.hidden=false;});});'
         // A rule's answers: the values of the controls posted as a
         // field's id (or id[]) that skip() leaves, ticked or chosen ones
         // only, by field for PgFormRules.ruleHolds(). A rule is the
         // control's -rule attribute, or the first shape: -when (the other
         // field's id) and -answers.
         . 'var valsOf=function(id,skip){var vals=[];Array.prototype.forEach.call(form.elements,function(o){'
         . 'if((o.name!==id&&o.name!==id+"[]")||skip(o))return;if((o.type==="radio"||o.type==="checkbox")&&!o.checked)return;'
         . 'if(o.tagName==="SELECT"){Array.prototype.forEach.call(o.options,function(p){if(p.selected)vals.push(p.value);});}else{vals.push(o.value);}});return vals;};'
         . 'var answersOf=function(r,skip){var m={};R.conds(r).conds.forEach(function(k){var id=String(k.field);m[id.trim().toLowerCase()]=valsOf(id,skip);});return m;};'
         . 'var ruleOf=function(c,p){var r=null;try{r=c.hasAttribute(p+"-rule")?JSON.parse(c.getAttribute(p+"-rule"))'
         . ':{field:c.getAttribute(p+"-when"),answers:JSON.parse(c.getAttribute(p+"-answers")||"[]")};}catch(x){}return r;};'
         // A field shown only when its rule holds: while it does not, its
         // row is hidden and its controls disabled, so they are neither
         // checked nor posted. The row is the largest box around the
         // control holding no control of another field, up to the form or
         // a step. Worked out from "all shown" on every change and at load
         // (a cached page never keeps a stale branch): a hidden field
         // answers nothing, so a field it shows is hidden too. Bound before
         // the rule below, which then reads a hidden field as no answer.
         // Only a control this switch disabled is enabled again.
         // rules: every rule's own function, in the order they are bound.
         . 'var shown={},names=[],rules=[];'
         . 'Array.prototype.forEach.call(form.querySelectorAll("[data-pg-shown-when],[data-pg-shown-rule]"),function(c){'
         . 'if(!c.name)return;var r=shown[c.name];'
         . 'if(!r){r=shown[c.name]={rule:ruleOf(c,"data-pg-shown"),rows:[]};names.push(c.name);}'
         . 'var row=c,p=c.parentElement;'
         . 'while(p&&p!==form&&!(p.tagName==="FIELDSET"&&p.hasAttribute("data-pg-step"))){'
         . 'if(Array.prototype.some.call(p.querySelectorAll("input,select,textarea"),function(o){return o.name&&o.name!==c.name;}))break;'
         . 'row=p;p=p.parentElement;}'
         . 'if(r.rows.indexOf(row)===-1)r.rows.push(row);});'
         // A field group or a step with "Show this group if"
         // (data-pg-group-rule): while its rule does not hold the whole box
         // is hidden (data-pg-rule-off) and every field in it is off as
         // above. A step of a stepped form is shown again by the steps
         // script, which reads data-pg-rule-off, never here.
         . 'var groups=[];Array.prototype.forEach.call(form.querySelectorAll("[data-pg-group-rule]"),function(g){'
         . 'var r=ruleOf(g,"data-pg-group");if(r)groups.push({el:g,rule:r,step:g.hasAttribute("data-pg-step")});});'
         . 'if(names.length||groups.length){var syncShown=function(){var off={},goff=[],more=true,skip=function(o){return !!off[o.name];};'
         . 'while(more){more=false;names.forEach(function(n){var r=shown[n].rule;'
         . 'if(!off[n]&&R.ruleHolds(r,answersOf(r,skip))===false){off[n]=true;more=true;}});'
         . 'groups.forEach(function(g,i){if(goff[i]||R.ruleHolds(g.rule,answersOf(g.rule,skip))!==false)return;goff[i]=true;more=true;'
         . 'Array.prototype.forEach.call(g.el.querySelectorAll("input,select,textarea"),function(o){if(o.name)off[o.name]=true;});});}'
         . 'names.forEach(function(n){var h=!!off[n];shown[n].rows.forEach(function(row){row.hidden=h;});});'
         . 'groups.forEach(function(g,i){if(goff[i]){g.el.setAttribute("data-pg-rule-off","");g.el.hidden=true;}'
         . 'else if(g.el.hasAttribute("data-pg-rule-off")){g.el.removeAttribute("data-pg-rule-off");'
         . 'if(!g.step||!form.hasAttribute("data-pg-stepped"))g.el.hidden=false;}});'
         . 'Array.prototype.forEach.call(form.elements,function(o){if(!o.name)return;'
         . 'if(off[o.name]){if(!o.disabled){o.disabled=true;o.setAttribute("data-pg-shown-off","");}}'
         . 'else if(o.hasAttribute("data-pg-shown-off")){o.disabled=false;o.removeAttribute("data-pg-shown-off");}});};'
         . 'form.addEventListener("change",syncShown);form.addEventListener("input",syncShown);syncShown();rules.push(syncShown);}'
         // A field required only while its rule holds. A disabled control
         // (hidden by the switch above) is no answer.
         . 'Array.prototype.forEach.call(form.querySelectorAll("[data-pg-required-when],[data-pg-required-rule]"),function(c){'
         . 'var r=ruleOf(c,"data-pg-required"),skip=function(o){return o.disabled;};'
         . 'var sync=function(){c.required=R.ruleHolds(r,answersOf(r,skip))===true;};'
         . 'form.addEventListener("change",sync);form.addEventListener("input",sync);sync();rules.push(sync);});'
         // A date that may not come before another field's: its first day
         // follows that field, and is the drawn one again while that field
         // is empty or hidden.
         . 'Array.prototype.forEach.call(form.querySelectorAll("[data-pg-not-before]"),function(c){'
         . 'var first=c.getAttribute("min")||"";c.pgFirstMin=first;'
         . 'var sync=function(){var v=valsOf(c.getAttribute("data-pg-not-before"),function(o){return o.disabled;})[0]||"",'
         . 'm=R.firstDay(v,c.getAttribute("data-pg-not-before-same")!=="0",c.type==="datetime-local",first);'
         . 'c.pgNotBefore=(m!==first)?c.getAttribute("data-pg-not-before-text"):"";'
         . 'if((c.getAttribute("min")||"")===m)return;if(m){c.setAttribute("min",m);}else{c.removeAttribute("min");}};'
         . 'form.addEventListener("change",sync);form.addEventListener("input",sync);sync();rules.push(sync);});'
         // After the rules above, so a field shown or required by this
         // change is read as it now is.
         . 'var again=function(){check(null,true);};form.addEventListener("input",again);form.addEventListener("change",again);'
         // After Back or a reload the browser fills the answers in again
         // once the page is read, with no change event: the rules are worked
         // out once more when the page is shown. A step that comes or goes
         // is told to the steps script by the change event it follows; an
         // ordinary load sends none, so it writes no draft.
         . 'var stepsOff=function(){return groups.map(function(g){return(g.step&&g.el.hasAttribute("data-pg-rule-off"))?"1":"0";}).join("");};'
         . 'if(rules.length)window.addEventListener("pageshow",function(){var was=stepsOff();rules.forEach(function(r){r();});again();'
         . 'if(stepsOff()!==was)form.dispatchEvent(new Event("change"));});});};'
         . 'if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",bind);}else{bind();}'
         . '})();</script>';
}

/**
 * The rule verdict's JavaScript twin (assets/js/pg_form_rules.js) as
 * pg_cf_validation_script() carries it inline: without its comments and
 * indentation. It defines window.PgFormRules.
 *
 * @return string
 */
function pg_cf_rules_script_source()
{
    static $js = null;
    if ($js !== null) return $js;
    $src = (string)@file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_form_rules.js');
    $src = preg_replace('#/\*.*?\*/#s', '', $src);
    $lines = array();
    foreach (preg_split('/\r\n|\r|\n/', $src) as $line) {
        $line = trim($line);
        if ($line !== '' && strpos($line, '//') !== 0) $lines[] = $line;
    }
    $js = implode("\n", $lines) . "\n";
    return $js;
}

/**
 * The wording pg_cf_validation_script() gives a field the browser refuses,
 * in the page's language; {label} stands for the field's label. The same
 * sentences as the server's: pg_cf_required_message() for a missing answer,
 * the e-mail check of a custom form for a malformed address.
 *
 * @return array<string, string>
 */
function pg_cf_validation_messages()
{
    return array(
        'required'  => lang(array('string' => '{var:1} is required.', 'vars' => '{label}')),
        'box'       => lang('Check this box to continue.'),
        'email'     => lang(array('string' => 'Please enter a valid e-mail address for {var:1}', 'vars' => '{label}')),
        'emailBare' => lang('Enter a valid e-mail address.'),
        'fill'      => lang('Fill in this field.'),
        'choose'    => lang('Choose one of the options.'),
    );
}

/**
 * A field's visitor rules (form_fields.rules) in their one shape: an array
 * with `min_date` => 'today' (a date control only), `not_before` (a date, or
 * a date and time, pg_cf_not_before_clean()), and `required_when` and/or
 * `shown_when`. Anything else is dropped; no rule is an empty array.
 *
 * A rule is array('join' => 'all'|'any', 'conds' => array(...)) with one to
 * three conditions array('field' => <other field's name>, 'op' => one of
 * pg_cf_rule_ops(), 'answers' => array(...)): `filled` keeps no answer,
 * `gt` and `lt` keep one. A rule in the first shape, array('field' =>
 * ..., 'answers' => array(...)), is read as one `is` condition and kept in
 * that shape, so a stored rule is never rewritten.
 *
 * The other field is named the way the design names it, never by its row id
 * (a re-sync may renumber it), and is looked up when the form is checked.
 * Answers may come as a list or as text, one answer per line.
 *
 * @param array|string|null $rules the stored JSON or the control's `_cf.rules`
 * @param string            $type  form_fields.type; '' when not known
 * @return array
 */
function pg_cf_rules_clean($rules, $type = '')
{
    if (is_string($rules)) {
        $rules = (trim($rules) === '') ? array() : json_decode($rules, true);
    }
    if (!is_array($rules)) return array();

    $out = array();
    if (isset($rules['min_date']) && $rules['min_date'] === 'today' && ($type === '' || $type === 'date')) {
        $out['min_date'] = 'today';
    }
    // The other date of the form this one may not come before.
    $not_before = isset($rules['not_before']) ? pg_cf_not_before_clean($rules['not_before'], $type) : null;
    if ($not_before !== null) $out['not_before'] = $not_before;
    // `required_when` and `shown_when` share one shape.
    foreach (array('required_when', 'shown_when') as $kind) {
        if (!isset($rules[$kind]) || !is_array($rules[$kind])) continue;
        $rule = pg_cf_rule_clean($rules[$kind]);
        if ($rule !== null) $out[$kind] = $rule;
    }
    // The rules of the field groups and the step the field stands in,
    // written by the design save (_pg_cf_controls()), every one to hold.
    if (isset($rules['shown_with']) && is_array($rules['shown_with'])) {
        $with = pg_cf_shown_with_clean($rules['shown_with']);
        if (!empty($with)) $out['shown_with'] = $with;
    }
    // What the control stands for (pg_cf_kind_clean()): a star rating.
    if (isset($rules['kind'])) {
        $field_kind = pg_cf_kind_clean($rules['kind'], $type);
        if ($field_kind !== null) $out['kind'] = $field_kind;
    }
    // An "Other" option at the end of the group (pg_cf_other_clean()).
    if (isset($rules['other'])) {
        $other = pg_cf_other_clean($rules['other'], $type, isset($out['kind']['is']) ? $out['kind']['is'] : '');
        if ($other !== null) $out['other'] = $other;
    }
    // Taken off the page with its answers kept (form_answers.php).
    if (isset($rules['retired']) && $rules['retired'] === true) $out['retired'] = true;
    // The values the field's options had, and the design's element of each
    // (form_option_names.php).
    if ($type === '' || pg_cf_type_has_options($type)) {
        $names = array_filter(array(
            'earlier'     => pg_cf_option_earlier_clean(isset($rules['earlier']) ? $rules['earlier'] : null),
            'option_keys' => pg_cf_option_keys_clean(isset($rules['option_keys']) ? $rules['option_keys'] : null)));
        $out += $names;
    }
    return $out;
}

/**
 * A field's `shown_with`: the "Show this group if" / "Show this step if"
 * rules of the field groups and the step around it, in the shape of
 * conditions, each cleaned by pg_cf_rule_clean(); at most
 * pg_cf_shown_with_max(), the outermost first. Pure.
 *
 * @param array $list
 * @return array
 */
function pg_cf_shown_with_clean($list)
{
    $out = array();
    foreach (array_values((array)$list) as $r) {
        if (count($out) >= pg_cf_shown_with_max()) break;
        $r = is_array($r) ? pg_cf_rule_clean($r) : null;
        if ($r !== null) $out[] = pg_cf_rule_conds($r);
    }
    return $out;
}

// The most group and step rules one field carries.
function pg_cf_shown_with_max()
{
    return 8;
}

/**
 * The "Show this group if" rule a field group or a step break of a design
 * tree carries (`_cf.rules.shown_when` on a node that is no control),
 * cleaned, in the shape of conditions; null when it has none.
 *
 * @param array $node
 * @return array|null
 */
function pg_cf_node_group_rule($node)
{
    if (!is_array($node) || !isset($node['props']['_cf']['rules']['shown_when'])) return null;
    $tag = isset($node['props']['tag']) ? strtolower((string)$node['props']['tag']) : '';
    if (in_array($tag, array('input', 'select', 'textarea'), true)) return null;
    $rule = $node['props']['_cf']['rules']['shown_when'];
    $rule = is_array($rule) ? pg_cf_rule_clean($rule) : null;
    return ($rule === null) ? null : pg_cf_rule_conds($rule);
}

// The tests a rule's condition may make: the other field's answer is one of
// the answers, is none of them, is given at all, is greater or less than the
// one answer (numbers as numbers, dates as dates).
function pg_cf_rule_ops()
{
    return array('is', 'is_not', 'filled', 'gt', 'lt');
}

// The most conditions one rule holds.
function pg_cf_rule_max_conds()
{
    return 3;
}

/**
 * One `required_when` or `shown_when` rule cleaned (pg_cf_rules_clean()),
 * null when nothing of it is left. A rule without `conds` is the first
 * shape and stays in it.
 *
 * @param array $rule
 * @return array|null
 */
function pg_cf_rule_clean($rule)
{
    if (!array_key_exists('conds', $rule)) {
        $cond = pg_cf_rule_cond_clean(array(
            'field'   => isset($rule['field']) ? $rule['field'] : '',
            'op'      => 'is',
            'answers' => isset($rule['answers']) ? $rule['answers'] : array(),
        ));
        return ($cond === null) ? null : array('field' => $cond['field'], 'answers' => $cond['answers']);
    }
    $conds = array();
    foreach ((is_array($rule['conds']) ? $rule['conds'] : array()) as $c) {
        if (count($conds) >= pg_cf_rule_max_conds()) break;
        $c = is_array($c) ? pg_cf_rule_cond_clean($c) : null;
        if ($c !== null) $conds[] = $c;
    }
    if (empty($conds)) return null;
    return array('join' => (isset($rule['join']) && $rule['join'] === 'any') ? 'any' : 'all', 'conds' => $conds);
}

// One condition cleaned: the field's name, a known test (`is` when none is
// given), the answers trimmed, one per line, no repeats. Null without a
// field, or without the answer its test needs.
function pg_cf_rule_cond_clean($c)
{
    $field = pg_cf_clean_field_name((isset($c['field']) && is_scalar($c['field'])) ? (string)$c['field'] : '');
    $op    = (isset($c['op']) && is_string($c['op']) && $c['op'] !== '') ? $c['op'] : 'is';
    if ($field === '' || !in_array($op, pg_cf_rule_ops(), true)) return null;
    $given = isset($c['answers']) ? $c['answers'] : array();
    if (is_string($given)) $given = preg_split('/\r\n|\r|\n/', $given);
    $answers = array();
    foreach ((array)$given as $a) {
        if (!is_scalar($a)) continue;
        $a = mb_substr(trim((string)$a), 0, 255);
        if ($a !== '' && !in_array($a, $answers, true)) $answers[] = $a;
    }
    if ($op === 'filled') {
        $answers = array();
    } elseif (empty($answers)) {
        return null;
    } elseif ($op === 'gt' || $op === 'lt') {
        $answers = array($answers[0]);
    }
    return array('field' => $field, 'op' => $op, 'answers' => $answers);
}

/**
 * A cleaned rule of either shape as array('join' => ..., 'conds' => ...);
 * the first shape is one `is` condition.
 *
 * @param array $rule
 * @return array
 */
function pg_cf_rule_conds($rule)
{
    if (!is_array($rule)) return array('join' => 'all', 'conds' => array());
    if (isset($rule['conds']) && is_array($rule['conds'])) {
        return array('join' => (isset($rule['join']) && $rule['join'] === 'any') ? 'any' : 'all', 'conds' => $rule['conds']);
    }
    if (!isset($rule['field'])) return array('join' => 'all', 'conds' => array());
    return array('join' => 'all', 'conds' => array(array(
        'field' => $rule['field'], 'op' => 'is', 'answers' => isset($rule['answers']) ? $rule['answers'] : array(),
    )));
}

// A rule's key for a field: its name trimmed and without case.
function pg_cf_rule_key($name)
{
    return mb_strtolower(trim((string)$name), 'UTF-8');
}

// A value's texts, trimmed: a list for a box group or a multiple pick list.
function pg_cf_rule_texts($value)
{
    $out = array();
    foreach ((is_array($value) ? $value : array($value)) as $v) {
        if (is_string($v) || is_int($v) || is_float($v)) $out[] = trim((string)$v);
    }
    return $out;
}

// -1, 0 or 1 for two numbers (a decimal comma too), two ISO dates (with a
// time or without) or two times of day (HH:MM, seconds optional, as a time
// control posts them), null for anything else.
function pg_cf_rule_compare($a, $b)
{
    $num  = '/^[+-]?(?:\d+(?:[.,]\d*)?|[.,]\d+)$/';
    $day  = '/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2})?)?$/';
    $time = '/^\d{2}:\d{2}(?::\d{2})?$/';
    if (preg_match($num, $a) && preg_match($num, $b)) {
        $x = (float)str_replace(',', '.', $a);
        $y = (float)str_replace(',', '.', $b);
        return ($x < $y) ? -1 : (($x > $y) ? 1 : 0);
    }
    if ((preg_match($day, $a) && preg_match($day, $b)) || (preg_match($time, $a) && preg_match($time, $b))) {
        $c = strcmp(str_replace('T', ' ', $a), str_replace('T', ' ', $b));
        return ($c < 0) ? -1 : (($c > 0) ? 1 : 0);
    }
    return null;
}

// Whether one condition holds for the value of its field.
function pg_cf_rule_cond_holds($cond, $value)
{
    $vals    = pg_cf_rule_texts($value);
    $answers = pg_cf_rule_texts(isset($cond['answers']) ? $cond['answers'] : array());
    $op      = isset($cond['op']) ? (string)$cond['op'] : 'is';
    if ($op === 'filled') {
        foreach ($vals as $v) if ($v !== '') return true;
        return false;
    }
    if ($op === 'gt' || $op === 'lt') {
        if (empty($answers)) return false;
        foreach ($vals as $v) {
            if (pg_cf_rule_compare($v, $answers[0]) === (($op === 'gt') ? 1 : -1)) return true;
        }
        return false;
    }
    $is = pg_cf_rule_answers_match($answers, $vals);
    return ($op === 'is_not') ? !$is : $is;
}

/**
 * Whether a rule (either shape) holds: true or false, null when no
 * condition names a field given in $values (the rule asks nothing). $values
 * are the answers of the fields by pg_cf_rule_key() of their name; a field
 * with no entry, or a null one, is gone and its condition asks nothing.
 * The JavaScript twin is PgFormRules.ruleHolds() (assets/js/pg_form_rules.js),
 * both read tests/fixtures/form_rules/vectors.json. Pure.
 *
 * @param array $rule
 * @param array $values
 * @return bool|null
 */
function pg_cf_rule_holds($rule, $values)
{
    $r = pg_cf_rule_conds($rule);
    $seen = 0;
    $any = false;
    $all = true;
    foreach ($r['conds'] as $c) {
        if (!is_array($c)) continue;
        $k = pg_cf_rule_key(isset($c['field']) ? $c['field'] : '');
        if (!isset($values[$k])) continue;
        $h = pg_cf_rule_cond_holds($c, $values[$k]);
        $seen++;
        $any = $any || $h;
        $all = $all && $h;
    }
    if ($seen === 0) return null;
    return ($r['join'] === 'any') ? $any : $all;
}

/**
 * The field rows a rule's conditions name, in order, each null when that
 * field is gone; a condition naming $self_id (the rule's own field) is
 * gone too when $self_id is given. For a visitor a field only staff see is
 * as good as gone: with $seen (the rule belongs to a field, a group or a
 * step visitors see) its row is null as well, so the condition asks nothing
 * in the browser, in a submission or for the stored record.
 *
 * @param array       $rule
 * @param array       $fields  field rows, each with `id`, `name` and `office_use_only`
 * @param string|null $self_id
 * @param bool        $seen
 * @return array
 */
function pg_cf_rule_field_rows($rule, $fields, $self_id = null, $seen = false)
{
    $rows = array();
    foreach (pg_cf_rule_conds($rule)['conds'] as $c) {
        $row = pg_cf_rule_other_field(array('r' => array('field' => isset($c['field']) ? $c['field'] : '')), $fields, 'r');
        if ($row !== null && $self_id !== null && (string)$row['id'] === (string)$self_id) $row = null;
        if ($row !== null && $seen && !empty($row['office_use_only'])) $row = null;
        $rows[] = $row;
    }
    return $rows;
}

// The keys (pg_cf_rule_key()) of the fields only staff see, as key => true.
function pg_cf_staff_keys($fields)
{
    $keys = array();
    foreach ((array)$fields as $f) {
        if (is_array($f) && isset($f['name']) && !empty($f['office_use_only'])) $keys[pg_cf_rule_key($f['name'])] = true;
    }
    return $keys;
}

// The fields of a design's nodes as key => whether only staff see it, read
// from the field's first control as _pg_cf_controls() does.
function _pg_cf_nodes_fields($nodes, $out = array())
{
    foreach ((array)$nodes as $n) {
        if (!is_array($n)) continue;
        $tag = (isset($n['type'], $n['props']['tag']) && $n['type'] === 'semantic') ? strtolower((string)$n['props']['tag']) : '';
        if (in_array($tag, array('input', 'select', 'textarea'), true) && !pg_cf_other_is_text($n)) {
            $a    = _pg_cf_node_attrs($n);
            $key  = pg_cf_rule_key(pg_cf_clean_field_name(isset($a['name']) ? $a['name'] : ''));
            $type = ($tag === 'input' && isset($a['type'])) ? strtolower((string)$a['type']) : '';
            if ($key !== '' && !isset($out[$key]) && !in_array($type, array('submit', 'reset', 'button', 'image'), true)) {
                $out[$key] = !empty($n['props']['_cf']['office_use_only']);
            }
        }
        if (!empty($n['children']) && is_array($n['children'])) $out = _pg_cf_nodes_fields($n['children'], $out);
    }
    return $out;
}

/**
 * Whether visitors see a field group or a step: it holds a field they see,
 * or no field at all. Pure.
 *
 * @param array $nodes what the group or the step holds
 * @param array $staff pg_cf_staff_keys() of the form
 * @return bool
 */
function pg_cf_nodes_seen($nodes, $staff)
{
    $keys = array_keys(_pg_cf_nodes_fields($nodes));
    foreach ($keys as $key) {
        if (!isset($staff[$key])) return true;
    }
    return empty($keys);
}

/**
 * The "Show this … if" rule of a field group or a step break
 * (pg_cf_node_group_rule()) as it is asked: for one visitors see without
 * its conditions on fields only staff see. Null when none is left. Pure.
 *
 * @param array $node
 * @param array $holds what the group or the step holds
 * @param array $staff pg_cf_staff_keys() of the form
 * @return array|null
 */
function pg_cf_group_rule_asked($node, $holds, $staff)
{
    $rule = pg_cf_node_group_rule($node);
    if ($rule === null || empty($staff) || !pg_cf_nodes_seen($holds, $staff)) return $rule;
    $rule['conds'] = array_values(array_filter($rule['conds'], function ($c) use ($staff) {
        return !isset($staff[pg_cf_rule_key($c['field'])]);
    }));
    return empty($rule['conds']) ? null : $rule;
}

// The nodes the step break at the key $at opens: its siblings up to the
// next break.
function pg_cf_step_span($children, $at)
{
    $span = array();
    $open = false;
    foreach ($children as $i => $c) {
        if ($open && pg_cf_is_step_break($c)) break;
        if ($open) $span[] = $c;
        if ($i === $at) $open = true;
    }
    return $span;
}

/**
 * The answers a rule asks for, as pg_cf_rule_verdict() takes them:
 * array('by_field' => <pg_cf_rule_key() of a field's name => its value>),
 * read with $value_of($row) for each field the rule names that is there;
 * null when none is.
 *
 * @param array       $rule
 * @param array       $fields
 * @param callable    $value_of
 * @param string|null $self_id see pg_cf_rule_field_rows()
 * @param bool        $seen    see pg_cf_rule_field_rows()
 * @return array|null
 */
function pg_cf_rule_answers($rule, $fields, $value_of, $self_id = null, $seen = false)
{
    $by = array();
    $conds = pg_cf_rule_conds($rule)['conds'];
    foreach (pg_cf_rule_field_rows($rule, $fields, $self_id, $seen) as $i => $row) {
        if ($row === null) continue;
        $v = call_user_func($value_of, $row);
        $by[pg_cf_rule_key($conds[$i]['field'])] = ($v === null) ? '' : $v;
    }
    return empty($by) ? null : array('by_field' => $by);
}

/**
 * The attributes that carry a rule to the browser (pg_cf_validation_script()),
 * $prefix being `data-pg-shown` or `data-pg-required`. A rule in the first
 * shape keeps the first attributes: `-when` = the other field's id (its
 * posted name, `id` or `id[]`) and `-answers` (JSON). A rule of conditions
 * gets `-rule`, the rule as JSON with each field's id for its name and the
 * conditions on gone fields left out. Empty when no field it names is there.
 *
 * @param array       $rule
 * @param array       $fields
 * @param string      $prefix
 * @param string|null $self_id see pg_cf_rule_field_rows()
 * @param bool        $seen    see pg_cf_rule_field_rows()
 * @return array<string, string>
 */
function pg_cf_rule_attrs($rule, $fields, $prefix, $self_id = null, $seen = false)
{
    $json  = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    $rows  = pg_cf_rule_field_rows($rule, $fields, $self_id, $seen);
    if (!isset($rule['conds'])) {
        if (empty($rows) || $rows[0] === null) return array();
        return array(
            $prefix . '-when'    => (string)(int)$rows[0]['id'],
            $prefix . '-answers' => json_encode(array_values((array)$rule['answers']), $json),
        );
    }
    $conds = array();
    foreach (pg_cf_rule_conds($rule)['conds'] as $i => $c) {
        if ($rows[$i] === null) continue;
        $conds[] = array('field' => (string)(int)$rows[$i]['id'], 'op' => $c['op'], 'answers' => array_values((array)$c['answers']));
    }
    if (empty($conds)) return array();
    return array($prefix . '-rule' => json_encode(array('join' => $rule['join'], 'conds' => $conds), $json));
}

// The form_fields.rules value for a field: its cleaned rules as JSON, or null
// (NULL in the column) when it has none.
function pg_cf_rules_json($rules, $type = '')
{
    $rules = pg_cf_rules_clean($rules, $type);
    return empty($rules) ? null : json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * The private access expiry date a custom form grants: $days calendar days
 * after $today (Y-m-d). Counted on the date itself, not in 86400-second
 * steps, so a 25-hour day at the autumn clock change does not end the access
 * a day early. It ends on 9999-12-30 at the latest: a date column holds no
 * year after 9999, and its last day marks a deleted note's author
 * (PG_FILE_AUTHOR_KEPT).
 *
 * @param string $today Y-m-d
 * @param int    $days  the form's private access length in days
 * @return string Y-m-d, or '' for a bad date or no days
 */
function pg_cf_private_expiry_date($today, $days)
{
    $days = (int) $days;
    if (($days <= 0) || !is_string($today)
        || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $today, $m)
        || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        return '';
    }

    return gmdate('Y-m-d', min(gmmktime(0, 0, 0, (int) $m[2], (int) $m[3] + $days, (int) $m[1]), gmmktime(0, 0, 0, 12, 30, 9999)));
}

/**
 * The PCRE the server checks a field's validation pattern (the input's HTML
 * pattern attribute) with: anchored on both ends like HTML's pattern, UTF-8,
 * '/' as the delimiter. Only a bare slash is escaped; an escaped pair
 * (`\/`, `\\`) is kept, so a pattern that already escapes its slashes
 * still compiles.
 *
 * @param string $pattern the field's validation_regex
 * @return string
 */
function pg_cf_field_pattern_regex($pattern)
{
    $pattern = preg_replace('#\\\\.(*SKIP)(*FAIL)|/#s', '\\/', trim((string) $pattern));
    return '/^(?:' . $pattern . ')$/u';
}

// Today as Y-m-d in the site's time zone, the default init.php sets from
// TIMEZONE.
function pg_cf_rules_today()
{
    return date('Y-m-d');
}

/**
 * The field a `required_when` (or, with $kind, `shown_when`) rule depends
 * on, among the form's field rows (each with `name`), compared without case;
 * null when the rule names no field or the field is gone or renamed, and
 * then the rule asks nothing.
 */
function pg_cf_rule_other_field($rules, $fields, $kind = 'required_when')
{
    if (!isset($rules[$kind]['field'])) return null;
    $want = mb_strtolower((string)$rules[$kind]['field'], 'UTF-8');
    foreach ((array)$fields as $f) {
        if (is_array($f) && isset($f['name']) && mb_strtolower((string)$f['name'], 'UTF-8') === $want) return $f;
    }
    return null;
}

// Whether a value (a list for a box group or a multi-select) is one of a
// rule's answers, trimmed and without case on both sides.
function pg_cf_rule_answers_match($answers, $value)
{
    $want = array();
    foreach ((array)$answers as $a) $want[] = mb_strtolower(trim((string)$a), 'UTF-8');
    foreach ((array)$value as $v) {
        if (is_scalar($v) && in_array(mb_strtolower(trim((string)$v), 'UTF-8'), $want, true)) return true;
    }
    return false;
}

/**
 * Which visitor rule a field's value breaks: '' (none), 'hidden',
 * 'min_date', 'not_before' or 'required'.
 *
 * $shown answers the fields `shown_when` names: array('by_field' => ...)
 * from pg_cf_rule_answers(), or the one named field's value (a rule of one
 * condition); null when none of them exists (or nothing is given). A field
 * whose `shown_when` does not hold is 'hidden', on submit and on save for
 * later alike; it is neither required nor kept (custom_form.php,
 * pg_cf_shown_when_hidden()).
 *
 * $value is the field's value, an ISO date (Y-m-d) for a date field, or an
 * array for a box group. $other answers the fields `required_when` names,
 * as $shown does. A date before $today is refused whenever it is given; an
 * empty value is the required check's business, and a value that is no ISO
 * date the type check's. `required_when` holds only for a submission
 * ($submit), as a field's own `required` does. $before is the answer of the
 * field `not_before` names (pg_cf_not_before_day()), '' when it has none;
 * $value is then given in the same form.
 */
function pg_cf_rule_verdict($rules, $value, $other, $today, $submit, $shown = null, $before = '')
{
    $rules = is_array($rules) ? $rules : array();
    if (isset($rules['shown_when']) && pg_cf_rule_verdict_holds($rules['shown_when'], $shown) === false) {
        return 'hidden';
    }
    $empty = is_array($value)
        ? (count(array_filter($value, function ($v) { return trim((string)$v) !== ''; })) === 0)
        : (trim((string)$value) === '');

    if (isset($rules['min_date']) && $rules['min_date'] === 'today' && !$empty && !is_array($value)
        && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string)$value)) === 1
        && strcmp(trim((string)$value), (string)$today) < 0) {
        return 'min_date';
    }

    if (isset($rules['not_before']) && !is_array($value) && pg_cf_not_before_broken($rules['not_before'], trim((string)$value), $before)) {
        return 'not_before';
    }

    if ($submit && $empty && isset($rules['required_when'])
        && pg_cf_rule_verdict_holds($rules['required_when'], $other) === true) {
        return 'required';
    }
    return '';
}

// pg_cf_rule_holds() for the answers pg_cf_rule_verdict() is given: the
// `by_field` list, or one value for every field the rule names; null
// answers nothing.
function pg_cf_rule_verdict_holds($rule, $given)
{
    if ($given === null) return null;
    if (is_array($given) && array_key_exists('by_field', $given)) {
        return pg_cf_rule_holds($rule, (array)$given['by_field']);
    }
    $by = array();
    foreach (pg_cf_rule_conds($rule)['conds'] as $c) {
        $by[pg_cf_rule_key(isset($c['field']) ? $c['field'] : '')] = $given;
    }
    return pg_cf_rule_holds($rule, $by);
}

/**
 * The fields of a submission that `shown_when` hides, as id => true.
 *
 * $fields are the form's field rows (`id`, `name`, `type`, `rules`), $values
 * the posted values by field id (a list for a box group). A field is hidden
 * when its rule does not hold for the answers of the fields it names that
 * are there (a gone field, or the field itself, asks nothing); a hidden
 * field answers nothing, so a field shown by it is hidden as well. Worked
 * out from "all shown" and only ever hiding more, so two fields that show
 * each other cannot flip back and forth. A field in a field group or a
 * step whose rule does not hold (`shown_with`) is hidden the same way.
 * A condition of a field visitors see on a field only staff see
 * (`office_use_only`) asks nothing either (pg_cf_rule_field_rows()). Pure.
 */
function pg_cf_shown_when_hidden($fields, $values)
{
    $fields = array_values(array_filter((array)$fields, 'is_array'));
    $rules  = array();
    foreach ($fields as $i => $f) {
        $r = pg_cf_rules_clean(isset($f['rules']) ? $f['rules'] : '', isset($f['type']) ? (string)$f['type'] : '');
        if (isset($r['shown_when']) || isset($r['shown_with'])) $rules[$i] = $r;
    }

    $hidden = array();
    $value_of = function ($row) use (&$hidden, $values) {
        $oid = (string)$row['id'];
        return (isset($hidden[$oid]) || !isset($values[$oid])) ? '' : $values[$oid];
    };
    do {
        $changed = false;
        foreach ($rules as $i => $r) {
            $id = (string)$fields[$i]['id'];
            if (isset($hidden[$id])) continue;
            // A condition that names its own field is not drawn in the
            // browser (pg_cf_rule_attrs()), so it asks nothing here either.
            $off = false;
            $seen = empty($fields[$i]['office_use_only']);
            if (isset($r['shown_when'])) {
                $shown = pg_cf_rule_answers($r['shown_when'], $fields, $value_of, $id, $seen);
                $off = (pg_cf_rule_verdict($r, '', null, '', false, $shown) === 'hidden');
            }
            // A group or a step hides every field in it. Its rule may name
            // a field of its own: the browser reads that one too.
            if (!$off && isset($r['shown_with'])) {
                foreach ($r['shown_with'] as $with) {
                    $given = pg_cf_rule_answers($with, $fields, $value_of, null, $seen);
                    if ($given !== null && pg_cf_rule_holds($with, $given['by_field']) === false) { $off = true; break; }
                }
            }
            if ($off) {
                $hidden[$id] = true;
                $changed = true;
            }
        }
    } while ($changed);
    return $hidden;
}

// A field's value in a site submission: the posted value (a list for a box
// group), the chosen file's name for an upload, '' when nothing came.
function pg_cf_rule_value($liveform, $row)
{
    if ((string)$row['type'] === 'file upload') {
        return (isset($_FILES[$row['id']]['name']) && is_string($_FILES[$row['id']]['name'])) ? $_FILES[$row['id']]['name'] : '';
    }
    $v = $liveform->get_field_value($row['id']);
    return ($v === null) ? '' : $v;
}

/**
 * Checks a field's visitor rules on a site submission (custom_form.php),
 * after its type checks, and marks the error on the liveform: the field's own
 * message when it has one, otherwise the standard refusal. A visitor's edit
 * on a record page is held to them too
 * (pg_submitted_form_check_visitor_rules()). Staff paths (the panel edit, the
 * API, MCP) never call this: the rules are about what a visitor may send, and
 * staff may record a past booking.
 *
 * @param object $liveform
 * @param array  $field    the field's row, with `rules`
 * @param array  $fields   every field row of the form
 * @param bool   $submit   false when the visitor saves for later
 * @param callable|null $value_of a field row => its answer; null reads the
 *                         post (pg_cf_rule_value())
 */
function pg_cf_check_rules($liveform, $field, $fields, $submit, $value_of = null)
{
    $rules = pg_cf_rules_clean(isset($field['rules']) ? $field['rules'] : '', (string)$field['type']);
    if (empty($rules) || $liveform->check_field_error($field['id'])) return;

    if ($value_of === null) {
        $value_of = function ($row) use ($liveform) {
            return pg_cf_rule_value($liveform, $row);
        };
    }

    $value = call_user_func($value_of, $field);
    if ((string)$field['type'] === 'date' && is_string($value) && trim($value) !== '') {
        $value = prepare_form_data_for_input($value, 'date');
    }
    // The date this one may not come before. A hidden field has no answer,
    // and one refused already is not compared with.
    $earlier = isset($rules['not_before']) ? pg_cf_not_before_of($field, $fields) : null;
    $before  = '';
    if ($earlier !== null && !$liveform->check_field_error($earlier['id'])) {
        $before = pg_cf_not_before_day(call_user_func($value_of, $earlier), (string)$earlier['type']);
        if ($before !== '' && (string)$field['type'] === 'date and time') $value = pg_cf_not_before_day($value, 'date and time');
    }
    $other = isset($rules['required_when'])
        ? pg_cf_rule_answers($rules['required_when'], $fields, $value_of, null, empty($field['office_use_only']))
        : null;

    $verdict = pg_cf_rule_verdict($rules, $value, $other, pg_cf_rules_today(), $submit, null, $before);
    if ($verdict === '') return;
    if ($verdict === 'not_before') {
        $liveform->mark_error($field['id'], pg_cf_not_before_message($field, $earlier, $rules['not_before']));
        return;
    }

    $label   = h(function_exists('pg_tr_label') ? pg_tr_label($field['label']) : $field['label']);
    $message = isset($field['validation_message']) ? trim((string)$field['validation_message']) : '';
    if ($message !== '') {
        $message = h(function_exists('pg_tr_label') ? pg_tr_label($message) : $message);
    } elseif ($verdict === 'min_date') {
        $message = lang(array('string' => '{var:1} cannot be before today.', 'vars' => $label));
    } else {
        $message = lang(array('string' => '{var:1} is required.', 'vars' => $label));
    }
    $liveform->mark_error($field['id'], $message);
}

/**
 * The ids of the rich-text text areas in a drawn page, in document order,
 * each once: the `<textarea>` tags pg_cf_apply_field_bindings() marked with
 * `data-pg-rich-text`.
 *
 * get_wysiwyg_editor_code() writes every id into a script as it is, so only
 * an id of letters, digits and `_ : . -` that starts with a letter is kept;
 * a text area with any other id gets no editor and stays a plain text area.
 *
 * Both editors attach to the first element in the document with the id, so
 * an id that more than one element of the page carries is left out too: the
 * editor would otherwise take over another control (a plain text area whose
 * starting value never went through pg_sanitize_rich_text()).
 */
function pg_cf_rich_text_ids($html)
{
    $ids = array();
    $html = (string)$html;
    if (strpos($html, 'data-pg-rich-text') === false) return $ids;
    if (!preg_match_all('~<textarea\b[^>]*>~i', $html, $tags)) return $ids;
    foreach ($tags[0] as $tag) {
        if (!preg_match('~\sdata-pg-rich-text(?:\s*=|[\s>/])~i', $tag)) continue;
        // The leading space keeps data-id and the like out.
        if (!preg_match('~\sid\s*=\s*"([^"]*)"~i', $tag, $m)) continue;
        $id = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (!preg_match('~^[A-Za-z][A-Za-z0-9_:.\-]*$~', $id)) continue;
        if (in_array($id, $ids, true)) continue;
        if (pg_cf_id_count($html, $id) + ($m[1] !== $id ? pg_cf_id_count($html, $m[1]) : 0) > 1) continue;
        $ids[] = $id;
    }
    return $ids;
}

/**
 * How many tags in $html carry the id attribute $id, quoted either way or
 * bare. The leading space keeps `data-id` and the like out, and `for=` never
 * matches; the value compares case-sensitively, as getElementById() does.
 */
function pg_cf_id_count($html, $id)
{
    $q = preg_quote((string)$id, '~');
    return (int)preg_match_all('~\s(?i:id)\s*=\s*(?:"' . $q . '"|\'' . $q . '\'|' . $q . '(?=[\s/>]))~', (string)$html);
}

/**
 * Bring the rich-text editor to a drawn page that has rich-text text areas.
 *
 * Asked once the whole page is drawn in (get_page_content.php), so one editor
 * serves every designed form on the page: two forms, and a form inside a
 * shared component, alike. The editor is CKEditor, the one the classic form
 * pages load. The code goes before the last `</body>`.
 */
function pg_cf_rich_text_inject($content)
{
    $content = (string)$content;
    if (strpos($content, 'data-pg-rich-text') === false) return $content;
    $ids = pg_cf_rich_text_ids($content);
    if (!$ids) return $content;

    // No media button: a visitor's text is printed without any player.
    $code = get_wysiwyg_editor_code($ids, true, 0, false, '', false) . "\n";

    // The last </body>: an earlier one can belong to markup the page shows
    // as text or carries in an attribute.
    $body = strripos($content, '</body>');
    return ($body !== false) ? substr_replace($content, $code, $body, 0) : $content . $code;
}

/**
 * Fill containers the designer bound to a server-built section.
 *
 * Unlike the express-order walker this one DROPS the container when the
 * section comes back empty. The only section today is the CAPTCHA, which is
 * absent for a signed-in visitor and when the setting is off - and a heading
 * with an empty box under it reads as something that failed to load.
 */
function pg_cf_apply_section_bindings(&$tree, $sections_html)
{
    if (!is_array($tree)) return;

    if (!empty($tree['children']) && is_array($tree['children'])) {
        $kept = array();
        foreach ($tree['children'] as $child) {
            if (!is_array($child)) { $kept[] = $child; continue; }
            $sec = isset($child['props']['_bindings']['section'])
                 ? (string)$child['props']['_bindings']['section'] : '';
            if ($sec !== '' && array_key_exists($sec, $sections_html)) {
                $html = (string)$sections_html[$sec];
                if ($html === '') continue;                 // nothing to show → no container
                $child['children'] = array(array(
                    'type'     => 'content',
                    'props'    => array('contentType' => 'custom_html', 'html' => $html),
                    'children' => array(),
                ));
                $kept[] = $child;
                continue;                                   // don't recurse into what we replaced
            }
            pg_cf_apply_section_bindings($child, $sections_html);
            $kept[] = $child;
        }
        $tree['children'] = $kept;
    }
}

/**
 * Whether a node below $tree is bound to a section.
 *
 * @param array  $tree
 * @param string $section
 * @return bool
 */
function pg_cf_tree_has_section($tree, $section)
{
    if (!is_array($tree) || empty($tree['children']) || !is_array($tree['children'])) {
        return false;
    }

    foreach ($tree['children'] as $child) {
        if (!is_array($child)) {
            continue;
        }

        if ((string) ($child['props']['_bindings']['section'] ?? '') === (string) $section) {
            return true;
        }

        if (pg_cf_tree_has_section($child, $section)) {
            return true;
        }
    }

    return false;
}

/**
 * Adds an empty node bound to a section the form's tree lacks, right before
 * the first submit button (in its container), or at the end of the form when
 * there is none. pg_cf_apply_section_bindings() fills it, or drops it when
 * the section has nothing to show. A form whose CAPTCHA block was removed in
 * the designer would otherwise never print the question custom_form.php
 * checks, and refuse every visitor. Pure.
 *
 * @param array  $tree    the form's tree (by reference)
 * @param string $section
 * @return bool whether a node was added
 */
function pg_cf_ensure_section(&$tree, $section)
{
    if (!is_array($tree) || pg_cf_tree_has_section($tree, $section)) {
        return false;
    }

    $node = array('type' => 'semantic', 'children' => array(), 'props' => array(
        'tag' => 'div', 'cssClass' => 'mb-3', '_bindings' => array('section' => (string) $section)));
    $path = _pg_cf_submit_path($tree);

    if ($path === null) {
        $tree['children'] = (isset($tree['children']) && is_array($tree['children'])) ? array_values($tree['children']) : array();
        $tree['children'][] = $node;

        return true;
    }

    $holder = &$tree;

    for ($i = 0; $i < count($path) - 1; $i++) {
        $holder = &$holder['children'][$path[$i]];
    }

    $holder['children'] = array_values($holder['children']);
    array_splice($holder['children'], end($path), 0, array($node));

    return true;
}

// The values of a <select> node's <option> children, read the way
// pg_cf_select_stored_option() reads them: the `value` attribute, or the text
// when there is none. Empty values (a "Choose…" prompt) are left out.
function pg_cf_select_option_values($select_node)
{
    $out = array();
    if (!is_array($select_node) || !isset($select_node['children']) || !is_array($select_node['children'])) return $out;

    foreach ($select_node['children'] as $opt) {
        if (!is_array($opt) || !isset($opt['props']['tag'])) continue;
        if (strtolower((string)$opt['props']['tag']) !== 'option') continue;
        $val = null;
        if (isset($opt['props']['_attrs']) && is_array($opt['props']['_attrs'])) {
            foreach ($opt['props']['_attrs'] as $a) {
                if (is_array($a) && isset($a['name']) && $a['name'] === 'value') {
                    $val = isset($a['value']) ? (string)$a['value'] : '';
                    break;
                }
            }
        }
        if ($val === null) $val = isset($opt['props']['text']) ? (string)$opt['props']['text'] : '';
        if ($val !== '') $out[] = $val;
    }
    return $out;
}

// Mark the <option> matching what the visitor picked. Only touches `selected`,
// so an option the designer marked selected in the tree stays that way until
// there is a submitted value to honour instead.
function pg_cf_select_stored_option(&$select_node, $stored)
{
    if ($stored === '' || $stored === null) return;
    $wanted = is_array($stored) ? array_map('strval', $stored) : array((string)$stored);
    if (!isset($select_node['children']) || !is_array($select_node['children'])) return;

    foreach ($select_node['children'] as &$opt) {
        if (!is_array($opt) || !isset($opt['props']['tag'])) continue;
        if (strtolower((string)$opt['props']['tag']) !== 'option') continue;
        if (!isset($opt['props']['_attrs']) || !is_array($opt['props']['_attrs'])) $opt['props']['_attrs'] = array();
        $val = null;
        foreach ($opt['props']['_attrs'] as $a) {
            if (is_array($a) && isset($a['name']) && $a['name'] === 'value') { $val = (string)$a['value']; break; }
        }
        if ($val === null) $val = isset($opt['props']['text']) ? (string)$opt['props']['text'] : '';
        $opt['props']['_attrs'] = array_values(array_filter($opt['props']['_attrs'],
            function ($a) { return !(is_array($a) && isset($a['name']) && $a['name'] === 'selected'); }));
        if (in_array($val, $wanted, true)) {
            $opt['props']['_attrs'][] = array('name' => 'selected', 'value' => '');
        }
    }
    unset($opt);
}

/**
 * SQL that says "this page has a form", for the table alias given.
 *
 * Two kinds of page collect submissions. The legacy custom form page is a
 * page TYPE (page_type = 'custom form'). A visual-designer page that draws a
 * custom_form widget of its own keeps page_type = 'standard' — the editor
 * never changes a page's type — and until this predicate existed every screen
 * that enumerates forms tested the type alone: a submission arrived, was
 * stored, and could not be found on the Submitted Forms screen because the
 * form it belonged to was not in the list.
 *
 * The designer-owned form is recognised by its custom_form_pages row, which
 * pg_cf_ensure_form_page() creates for it. The row alone is not enough: a
 * legacy page whose type was changed away from 'custom form' keeps its row
 * (nothing deletes it), and making that page a form again would change what
 * sites have shown for years. So the page must ALSO be a visual design — its
 * own layout tree, or a style the editor made.
 */
function pg_form_page_sql($alias = 'page')
{
    $a = preg_replace('/[^A-Za-z0-9_]/', '', (string)$alias);
    if ($a === '') $a = 'page';

    $visual = (function_exists('pg_multi_page_design_ready') && pg_multi_page_design_ready())
        ? "($a.page_tree_json IS NOT NULL AND $a.page_tree_json <> '')"
        : "0";
    $visual_style = "$a.page_style IN (SELECT s.style_id FROM style s WHERE s.style_layout = 'visual_designer')";

    return "(($a.page_type = 'custom form')
             OR ($a.page_id IN (SELECT cfp.page_id FROM custom_form_pages cfp)
                 AND ($visual OR $visual_style)))";
}

/**
 * Does this custom_form widget render the form of the page it sits on?
 *
 * Twin of _cfWidgetOwnsPageForm() in style_designer.js. 'page' is the
 * editor's default; 'existing' points at a form built on the form screens; a
 * config written before the setting existed has no form_source, and is
 * 'existing' exactly when it carries a form id.
 */
function _pg_cf_widget_owns_page_form($cfg)
{
    if (!is_array($cfg)) return false;
    if (!isset($cfg['regionType']) || $cfg['regionType'] !== 'custom_form') return false;
    $source = isset($cfg['form_source']) ? (string)$cfg['form_source'] : '';
    if ($source === 'page')     return true;
    if ($source === 'existing') return false;
    $fid = (int)(isset($cfg['form_id']) ? $cfg['form_id'] : 0);
    if ($fid <= 0) $fid = (int)(isset($cfg['custom_form_page_id']) ? $cfg['custom_form_page_id'] : 0);
    return $fid <= 0;
}

/**
 * The visible text of a node and everything under it, as plain text. A
 * content node's text is markup, so its tags are taken out and its entities
 * decoded; a semantic node's is plain text already.
 */
function _pg_cf_node_text($node)
{
    $out = array();
    $words = function ($markup) {
        return html_entity_decode(strip_tags(preg_replace('/<br\b[^>]*>/i', ' ', $markup)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    };
    $walk = function ($n) use (&$walk, &$out, $words) {
        if (!is_array($n)) return;
        if (isset($n['props']) && is_array($n['props'])) {
            if (!empty($n['props']['text']) && is_string($n['props']['text'])) {
                $out[] = (isset($n['type']) && $n['type'] === 'content') ? $words($n['props']['text']) : $n['props']['text'];
            } elseif (!empty($n['props']['html']) && is_string($n['props']['html'])) $out[] = $words($n['props']['html']);
        }
        if (!empty($n['children']) && is_array($n['children'])) foreach ($n['children'] as $c) $walk($c);
    };
    $walk($node);
    return trim(preg_replace('/\s+/u', ' ', implode(' ', $out)));
}

// Mark the controls a failed server check named, as the classic liveform
// fields are marked: each control of a failed field gets `is-invalid` and
// aria-invalid="true", and one `invalid-feedback` text with an id is added
// after the field's last control (after the label right behind it, so a
// check box keeps its label beside it; at the end of the `form-check` row
// for a check box or radio inside one) and named by every control's
// aria-describedby. $errors maps a control's name (a trailing "[]" is
// ignored) to the message as plain text; an empty message marks the
// controls without a text. Returns the number of fields marked.
function pg_form_mark_invalid_controls(&$tree, $errors)
{
    if (!is_array($tree) || !is_array($errors) || empty($errors)) return 0;

    // Every control in document order, by name, as a path of child indexes.
    $found = array();
    $walk = function ($node, $path) use (&$walk, &$found, $errors) {
        if (!is_array($node)) return;
        $tag = (isset($node['type']) && $node['type'] === 'semantic' && isset($node['props']['tag']))
            ? strtolower((string)$node['props']['tag']) : '';
        if (in_array($tag, array('input', 'select', 'textarea'), true)) {
            $attrs = _pg_cf_node_attrs($node);
            $type  = strtolower(isset($attrs['type']) ? $attrs['type'] : 'text');
            $name  = isset($attrs['name']) ? preg_replace('/\[\]$/', '', (string)$attrs['name']) : '';
            if ($name !== '' && array_key_exists($name, $errors)
                && !in_array($type, array('hidden', 'submit', 'reset', 'button', 'image'), true)) {
                $found[$name][] = array('path' => $path, 'id' => isset($attrs['id']) ? $attrs['id'] : '', 'type' => $type, 'tag' => $tag);
            }
        }
        if (!empty($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $i => $child) {
                $walk($child, array_merge($path, array($i)));
            }
        }
    };
    $walk($tree, array());
    if (empty($found)) return 0;

    static $seq = 0;
    $inserts = array();
    foreach ($found as $name => $controls) {
        $text = trim((string)$errors[$name]);
        $fb_id = '';
        if ($text !== '') {
            $base  = ($controls[0]['id'] !== '') ? $controls[0]['id'] : 'pg-field-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string)$name) . '-' . (++$seq);
            $fb_id = $base . '-feedback';
        }
        foreach ($controls as $c) {
            $node = &_pg_form_node_at($tree, $c['path']);
            $cls = isset($node['props']['cssClass']) ? trim((string)$node['props']['cssClass']) : '';
            if (!preg_match('/(^|\s)is-invalid(\s|$)/', $cls)) {
                $node['props']['cssClass'] = trim($cls . ' is-invalid');
            }
            $attrs = _pg_cf_node_attrs($node);
            _pg_form_node_set_attr($node, 'aria-invalid', 'true');
            if ($fb_id !== '') {
                $described = isset($attrs['aria-describedby']) ? trim($attrs['aria-describedby']) : '';
                if (!in_array($fb_id, preg_split('/\s+/', $described), true)) {
                    _pg_form_node_set_attr($node, 'aria-describedby', trim($described . ' ' . $fb_id));
                }
            }
            unset($node);
        }
        if ($fb_id !== '') {
            $last = $controls[count($controls) - 1]['path'];
            // A check box or radio in a `form-check` row: the text goes last
            // in that row, after the label and anything after it (a privacy
            // link), so the sentence and its link stay together; so too in a
            // picture choice's tile box (`pg-picture-opt`), where the "Other"
            // tile's text box stays under its tile. A control in
            // an `input-group` (an e-mail box with its button): last in the
            // group, which wraps it onto a line of its own (Bootstrap's
            // has-validation) instead of putting it between box and button.
            $row_end = false;
            $append = false;
            if (count($last) > 0) {
                $parent_path = $last;
                array_pop($parent_path);
                $parent = &_pg_form_node_at($tree, $parent_path);
                $pcls = isset($parent['props']['cssClass']) ? (string)$parent['props']['cssClass'] : '';
                $check_row = in_array($controls[count($controls) - 1]['type'], array('checkbox', 'radio'), true)
                    && preg_match('/(^|\s)(form-check|pg-picture-opt)(\s|$)/', $pcls);
                $input_group = (bool)preg_match('/(^|\s)input-group(\s|$)/', $pcls);
                // A radio in a table question's answer cell: the text goes
                // last in the row's statement cell (`th`), so no answer's
                // cell grows and the row's radios stay on one line.
                $ptag = isset($parent['props']['tag']) ? strtolower((string)$parent['props']['tag']) : '';
                if ($ptag === 'td' && $controls[count($controls) - 1]['type'] === 'radio' && count($parent_path) > 0) {
                    $row_path = $parent_path;
                    array_pop($row_path);
                    $row = _pg_form_node_at($tree, $row_path);
                    $kids = (isset($row['children']) && is_array($row['children'])) ? $row['children'] : array();
                    $first_key = key($kids);
                    $first = reset($kids);
                    if (isset($row['props']['tag']) && strtolower((string)$row['props']['tag']) === 'tr'
                        && is_array($first) && isset($first['props']['tag']) && strtolower((string)$first['props']['tag']) === 'th') {
                        $last = array_merge($row_path, array($first_key));
                        $append = true;
                    }
                }
                // A ranking's pick list in its row (`pg-ranking-row`): the
                // text goes after the whole list, not into the last row's
                // line beside its place number, option and buttons.
                if (!$append && $controls[count($controls) - 1]['tag'] === 'select'
                    && preg_match('/(^|\s)pg-ranking-row(\s|$)/', $pcls) && count($parent_path) > 0) {
                    $last = $parent_path;
                    array_pop($last);
                    $row_end = true;
                    unset($parent);
                }
                if (!$append && !$row_end && ($check_row || $input_group) && !empty($parent['children'])) {
                    if ($input_group && !preg_match('/(^|\s)has-validation(\s|$)/', $pcls)) {
                        $parent['props']['cssClass'] = trim($pcls . ' has-validation'); /* @pg-site-output */
                    }
                    $keys = array_keys($parent['children']);
                    $parent_path[] = end($keys);
                    $last = $parent_path;
                    $row_end = true;
                }
                unset($parent);
            }
            $inserts[] = array('path' => $last, 'row_end' => $row_end, 'append' => $append, 'node' => array(
                'type'     => 'semantic',
                'props'    => array('tag' => 'div', 'id' => $fb_id, 'cssClass' => 'invalid-feedback d-block pg-inline-feedback', 'text' => $text),
                'children' => array(),
            ));
        }
    }

    // Insert from the last position in document order back, so an insertion
    // never moves a position still to be used.
    usort($inserts, function ($a, $b) {
        $n = min(count($a['path']), count($b['path']));
        for ($i = 0; $i < $n; $i++) {
            if ($a['path'][$i] !== $b['path'][$i]) return $b['path'][$i] - $a['path'][$i];
        }
        return count($b['path']) - count($a['path']);
    });
    foreach ($inserts as $ins) {
        $path  = $ins['path'];
        if (!empty($ins['append'])) {
            // Last child of the node at the path (a table row's statement).
            $holder = &_pg_form_node_at($tree, $path);
            $kids = (isset($holder['children']) && is_array($holder['children'])) ? array_values($holder['children']) : array();
            $kids[] = $ins['node'];
            $holder['children'] = $kids;
            unset($holder);
            continue;
        }
        $index = array_pop($path);
        $parent = &_pg_form_node_at($tree, $path);
        $pos = array_search($index, array_keys($parent['children']), true);
        $children = array_values($parent['children']);
        $at = (int)$pos + 1;
        if (empty($ins['row_end']) && isset($children[$at]) && is_array($children[$at]) && isset($children[$at]['props']['tag'])
            && strtolower((string)$children[$at]['props']['tag']) === 'label') {
            $at++;
        }
        array_splice($children, $at, 0, array($ins['node']));
        $parent['children'] = $children;
        unset($parent);
    }
    return count($found);
}

// The node at a path of child indexes, by reference.
function &_pg_form_node_at(&$tree, $path)
{
    $node = &$tree;
    foreach ($path as $i) $node = &$node['children'][$i];
    return $node;
}

// Set one attribute in a node's `_attrs` list, replacing an earlier entry.
function _pg_form_node_set_attr(&$node, $attr, $value)
{
    $list = (isset($node['props']['_attrs']) && is_array($node['props']['_attrs'])) ? $node['props']['_attrs'] : array();
    $list = array_values(array_filter($list, function ($a) use ($attr) {
        return !(is_array($a) && isset($a['name']) && strtolower((string)$a['name']) === $attr);
    }));
    $list[] = array('name' => $attr, 'value' => $value);
    $node['props']['_attrs'] = $list;
}

function _pg_cf_node_attrs($node)
{
    $attrs = array();
    if (!is_array($node) || !isset($node['props']) || !is_array($node['props'])) return $attrs;
    if (!empty($node['props']['id'])) $attrs['id'] = (string)$node['props']['id'];
    if (!empty($node['props']['_attrs']) && is_array($node['props']['_attrs'])) {
        foreach ($node['props']['_attrs'] as $a) {
            if (is_array($a) && isset($a['name']) && $a['name'] !== '') {
                $attrs[strtolower((string)$a['name'])] = isset($a['value']) ? (string)$a['value'] : '';
            }
        }
    }
    return $attrs;
}

// form_fields.type for an <input type>. Anything not listed is a text box:
// the storage does not distinguish `tel` from `text`, and inventing enum
// values here would give custom_form.php types it cannot validate.
function _pg_cf_type_by_input()
{
    return array(
        'email' => 'email address', 'date' => 'date', 'month' => 'date', 'week' => 'date',
        'time' => 'time', 'datetime-local' => 'date and time', 'file' => 'file upload',
        'checkbox' => 'check box', 'radio' => 'radio button',
    );
}

// A control's `_cf.rules` with `shown_with` set to the rules of the groups
// and the step around it ($with), never to what the control itself carries.
function _pg_cf_rules_with($rules, $with)
{
    $rules = is_array($rules) ? $rules : array();
    unset($rules['shown_with']);
    if (!empty($with)) $rules['shown_with'] = array_values($with);
    return $rules;
}

// The `_cf` record a control carries, with every key present. `wysiwyg`,
// `translate` and `upload_folder_id` are null when the control does not say
// (the field row keeps what it has). `url_param` is kept as
// written; pg_sw_url_param_name() decides where it is used.
function _pg_cf_node_record($node)
{
    $cf = (is_array($node) && isset($node['props']['_cf']) && is_array($node['props']['_cf']))
        ? $node['props']['_cf'] : array();
    return array(
        'ids'                => (isset($cf['ids']) && is_array($cf['ids'])) ? $cf['ids'] : array(),
        'label'              => isset($cf['label']) ? trim((string)$cf['label']) : '',
        'rss_field'          => isset($cf['rss_field']) ? (string)$cf['rss_field'] : '',
        'contact_field'      => isset($cf['contact_field']) ? (string)$cf['contact_field'] : '',
        'office_use_only'    => !empty($cf['office_use_only']),
        'validation_message' => isset($cf['validation_message']) ? trim((string)$cf['validation_message']) : '',
        'upload_folder_id'   => isset($cf['upload_folder_id']) ? (int)$cf['upload_folder_id'] : null,
        'quiz_question'      => !empty($cf['quiz_question']),
        'quiz_answer'        => isset($cf['quiz_answer']) ? (string)$cf['quiz_answer'] : '',
        'wysiwyg'            => array_key_exists('wysiwyg', $cf) ? !empty($cf['wysiwyg']) : null,
        'translate'          => array_key_exists('translate', $cf) ? pg_cf_translate_value($cf['translate']) : null,
        'url_param'          => (isset($cf['url_param']) && is_scalar($cf['url_param'])) ? trim((string)$cf['url_param']) : '',
        // A collection field's kind and the form a reference points into
        // (pg_coll_field_kind(), pg_coll_field_reference()).
        'kind'               => (isset($cf['kind']) && is_string($cf['kind'])) ? $cf['kind'] : '',
        'ref'                => (isset($cf['ref']) && (is_int($cf['ref']) || is_string($cf['ref']))) ? $cf['ref'] : 0,
        // The visitor rules, as written (pg_cf_rules_clean()).
        'rules'              => isset($cf['rules']) ? $cf['rules'] : array(),
    );
}

/**
 * The fields standing under a fieldset's own legend: name key => number of
 * its visible controls, in document order; a fieldset inside it has its own. The
 * first is the question the legend names. Twin of `guest` in _cfControls()
 * (style_designer.src.js). Pure.
 */
function _pg_cf_legend_names($fieldset)
{
    $names = array();
    $walk  = function ($n) use (&$walk, &$names) {
        foreach ((is_array($n) && !empty($n['children']) && is_array($n['children'])) ? $n['children'] : array() as $c) {
            $tag = (is_array($c) && isset($c['type']) && $c['type'] === 'semantic' && isset($c['props']['tag']))
                ? strtolower((string)$c['props']['tag']) : '';
            if ($tag === 'fieldset') continue;
            if (in_array($tag, array('input', 'select', 'textarea'), true) && !pg_cf_other_is_text($c)) {
                $a    = _pg_cf_node_attrs($c);
                $type = ($tag === 'input' && isset($a['type'])) ? strtolower((string)$a['type']) : '';
                $name = pg_cf_clean_field_name(isset($a['name']) ? $a['name'] : '');
                if ($name !== '' && !in_array($type, array('submit', 'reset', 'button', 'image', 'hidden'), true)) {
                    $key = mb_strtolower($name, 'UTF-8');
                    $names[$key] = isset($names[$key]) ? $names[$key] + 1 : 1;
                }
            }
            $walk($c);
        }
    };
    $walk($fieldset);
    return $names;
}

/**
 * Every field a widget tree defines, keyed by lower-cased name, in document
 * order, with everything the writer needs.
 *
 * Twin of the editor's reading of the same markup (_cfControls in
 * style_designer.js): the label rule, the type rule and the grouping rule are
 * the same on both sides, so what the panel shows is what gets stored.
 *
 * A radio / checkbox group shares one name and comes back as ONE field whose
 * options are the group's controls; a second text control with a name already
 * taken is ignored (the first wins). A role (rss_field) taken by an earlier
 * field is cleared on a later one - one title per form - but for the media
 * role, which every picture field of the form may hold
 * (pg_cf_rss_role_single()).
 *
 * $page_id selects which row id the control's `_cf.ids` map carries for this
 * page; a shared widget drawn on two pages has a row on each.
 *
 * `wysiwyg` (rich text) is read for a text area only and stays null when
 * the control's `_cf` has no such key: the writer then keeps the row's own
 * flag (pg_cf_rich_text_flag()). The editor's twin is _cfFieldsOf().
 * `translate` (include the answers in translation) is null in the same way,
 * and only the first value of a new row (pg_cf_translate_flag()).
 * `url_param` (the page-address parameter the field starts with) is read
 * from the field's first control, like every `_cf` key, and is never written
 * to a row: the renderer reads it (pg_cf_url_prefill_values()).
 *
 * An option carries `label`, `value`, `default` and, as `key`, the id of its
 * element in the design, by which a renamed option is still itself
 * (pg_cf_save_option_names()). The markup has no
 * place for a choice's e-mail address, upload folder and pick list target, so
 * those keys are absent and the writer keeps the stored ones
 * (pg_cf_write_field_options()).
 */
function _pg_cf_controls($widget_tree, $page_id = 0)
{
    $page_id  = (int)$page_id;
    $by_input = _pg_cf_type_by_input();
    $skip     = array('submit' => 1, 'reset' => 1, 'button' => 1, 'image' => 1);
    $tag_of   = function ($n) {
        return (is_array($n) && isset($n['type']) && $n['type'] === 'semantic' && isset($n['props']['tag']))
            ? strtolower((string)$n['props']['tag']) : '';
    };

    // <label for> texts, so a field gets the word the designer wrote beside it.
    $labels = array();
    $collect_labels = function ($n) use (&$collect_labels, &$labels, $tag_of) {
        if (!is_array($n)) return;
        if ($tag_of($n) === 'label') {
            $a = _pg_cf_node_attrs($n);
            if (!empty($a['for'])) $labels[(string)$a['for']] = _pg_cf_node_text($n);
        }
        if (!empty($n['children']) && is_array($n['children'])) foreach ($n['children'] as $c) $collect_labels($c);
    };
    $collect_labels($widget_tree);

    $out = array();
    $roles_taken = array();
    // The "Other" option a group ends with: field key => the option's text.
    $others = array();
    // The fields whose box holds a month or a week, stored as a date.
    $not_a_day = array();
    // The row a group's boxes name: field key => id.
    $group_ids = array();
    // $with: the rules of the field groups and the step around the node,
    // outermost first. Only the first container holding step breaks is
    // stepped, as pg_cf_apply_steps() draws it.
    $stepped = false;
    // A group or a step visitors see never waits for a field only staff
    // see: its rule reaches its fields without that condition.
    $staff = array_filter(_pg_cf_nodes_fields(array($widget_tree)));
    // $names: the fields the legend stands over (_pg_cf_legend_names()).
    $walk = function ($n, $legend, $with, $names) use (&$walk, &$out, &$roles_taken, &$stepped, &$others, &$not_a_day, &$group_ids, $labels, $by_input, $skip, $tag_of, $page_id, $staff) {
        if (!is_array($n)) return;
        $tag = $tag_of($n);

        // The nearest enclosing <fieldset>'s <legend> names a radio /
        // checkbox group. Bootstrap's own group markup, and the one thing a
        // per-option <label> cannot say.
        if ($tag === 'fieldset') {
            $legend = '';
            foreach ((array)(isset($n['children']) ? $n['children'] : array()) as $c) {
                if ($tag_of($c) === 'legend') { $legend = _pg_cf_node_text($c); break; }
            }
            $names = ($legend !== '') ? _pg_cf_legend_names($n) : array();
        }

        // The text box beside an "Other" option is part of its group,
        // never a field of its own.
        if (in_array($tag, array('input', 'select', 'textarea'), true) && !pg_cf_other_is_text($n)) {
            $a    = _pg_cf_node_attrs($n);
            $it   = ($tag === 'input') ? strtolower((string)(isset($a['type']) ? $a['type'] : 'text')) : '';
            $name = pg_cf_clean_field_name(isset($a['name']) ? $a['name'] : '');
            if ($name !== '' && ($tag !== 'input' || !isset($skip[$it]))) {
                $key   = mb_strtolower($name, 'UTF-8');
                $cf    = _pg_cf_node_record($n);
                $id    = isset($a['id']) ? (string)$a['id'] : '';
                $check = ($it === 'checkbox' || $it === 'radio');

                $label = '';
                if ($check) {
                    // A table question's row is "Table · Row" (pg_cf_table_row_label()).
                    $label = pg_cf_table_row_label($legend, $cf['rules']);
                    if ($label === '') {
                        // The legend names the fieldset's first question: a
                        // lone box beside it is a field with a label of its own.
                        $own = $legend !== '' && isset($names[$key]) && $names[$key] === 1 && (string)key($names) !== $key
                            && ($cf['label'] !== '' || ($id !== '' && isset($labels[$id]) && $labels[$id] !== ''));
                        if ($legend !== '' && !$own)                $label = $legend;
                        elseif ($cf['label'] !== '')                $label = $cf['label'];
                        elseif ($id !== '' && isset($labels[$id]))  $label = $labels[$id];
                    }
                } elseif ($legend !== '' && $tag === 'select' && pg_cf_rules_are_ranking($cf['rules'])) {
                    // A ranking's pick lists are one field; each <label for>
                    // is a place number.
                    $label = $legend;
                } else {
                    if ($id !== '' && isset($labels[$id]))      $label = $labels[$id];
                    elseif ($cf['label'] !== '')                $label = $cf['label'];
                    elseif (!empty($a['placeholder']))          $label = (string)$a['placeholder'];
                    elseif (!empty($a['aria-label']))           $label = (string)$a['aria-label'];
                }
                if ($label === '') $label = $name;

                $type = ($tag === 'textarea') ? 'text area'
                      : (($tag === 'select') ? 'pick list'
                      : (isset($by_input[$it]) ? $by_input[$it] : 'text box'));

                $row_id = (isset($cf['ids'][(string)$page_id])) ? (int)$cf['ids'][(string)$page_id] : 0;
                if ($row_id <= 0 && isset($cf['ids'][$page_id])) $row_id = (int)$cf['ids'][$page_id];
                if ($check && $row_id > 0 && !isset($group_ids[$key])) $group_ids[$key] = $row_id;

                if (!isset($out[$key])) {
                    $rss = $cf['rss_field'];
                    if ($rss !== '' && isset($roles_taken[$rss])) $rss = '';
                    if ($rss !== '' && pg_cf_rss_role_single($rss)) $roles_taken[$rss] = true;

                    $default = '';
                    if ($tag === 'textarea')      $default = isset($n['props']['text']) && is_string($n['props']['text']) ? $n['props']['text'] : '';
                    elseif ($tag === 'input' && !$check && $it !== 'file' && $it !== 'password') {
                        $default = isset($a['value']) ? (string)$a['value'] : '';
                    } elseif ($tag === 'select' && !array_key_exists('multiple', $a) && !empty($n['children']) && is_array($n['children'])) {
                        // A single pick list's default is the answer marked
                        // selected: what an office-use-only list stores for
                        // a visitor, who never sees it.
                        foreach ($n['children'] as $o) {
                            if ($tag_of($o) !== 'option') continue;
                            $oa = _pg_cf_node_attrs($o);
                            if (!array_key_exists('selected', $oa)) continue;
                            $default = isset($oa['value']) ? (string)$oa['value'] : _pg_cf_node_text($o);
                            break;
                        }
                    }

                    $pattern = ($tag === 'input' && !$check
                                && !in_array($it, array('file', 'range', 'color', 'hidden'), true)
                                && isset($a['pattern'])) ? trim((string)$a['pattern']) : '';

                    $out[$key] = array(
                        'id'              => $row_id,
                        'name'            => $name,
                        'label'           => $label,
                        'type'            => $type,
                        'required'        => array_key_exists('required', $a),
                        'multiple'        => ($tag === 'select' && array_key_exists('multiple', $a)) || $it === 'checkbox',
                        'office_use_only' => $cf['office_use_only'],
                        'wysiwyg'         => ($tag === 'textarea') ? $cf['wysiwyg'] : false,
                        'translate'       => $cf['translate'],
                        'rss_field'       => $rss,
                        'contact_field'   => $cf['contact_field'],
                        'url_param'       => $cf['url_param'],
                        'kind'            => $cf['kind'],
                        'reference_page_id' => $cf['ref'],
                        'default_value'   => $default,
                        'folder_default'  => false,
                        'size'            => (int)(isset($a['size']) ? $a['size'] : 0),
                        'maxlength'       => (int)(isset($a['maxlength']) ? $a['maxlength'] : 0),
                        'rows'            => ($tag === 'textarea') ? (int)(isset($a['rows']) ? $a['rows'] : 0) : 0,
                        'cols'            => ($tag === 'textarea') ? (int)(isset($a['cols']) ? $a['cols'] : 0) : 0,
                        'spacing_above'   => false,
                        'spacing_below'   => false,
                        'upload_folder'   => ($it === 'file') ? $cf['upload_folder_id'] : 0,
                        'quiz_question'   => $cf['quiz_question'],
                        'quiz_answer'     => $cf['quiz_answer'],
                        'information'     => '',
                        'regex'           => $pattern,
                        'regex_message'   => $cf['validation_message'],
                        // The rules on a day are for a day picker, not a
                        // month or week control that is stored as a date.
                        'rules'           => pg_cf_rules_clean(pg_cf_rules_number_box(_pg_cf_rules_with($cf['rules'], $with), $it), ($type === 'date' && $it !== 'date') ? 'month' : $type),
                        'options'         => array(),
                    );
                    if ($type === 'date' && $it !== 'date') $not_a_day[] = $key;
                    // A <select> carries its answers as <option> children.
                    if ($tag === 'select' && !empty($n['children']) && is_array($n['children'])) {
                        foreach ($n['children'] as $o) {
                            if ($tag_of($o) !== 'option') continue;
                            $oa = _pg_cf_node_attrs($o);
                            $ot = _pg_cf_node_text($o);
                            $ov = isset($oa['value']) ? (string)$oa['value'] : $ot;
                            if ($ov === '') continue;               // the "Choose…" prompt is not a choice
                            $out[$key]['options'][] = array('label' => ($ot !== '' ? $ot : $ov), 'value' => $ov,
                                'default' => array_key_exists('selected', $oa)) + (empty($o['_id']) ? array() : array('key' => (string)$o['_id']));
                        }
                    }
                }
                // Each radio / checkbox of the group is one answer of the field,
                // labelled by its own <label for>.
                // The "Other" option is no answer of the list: the field
                // keeps its text as `rules.other`.
                if ($check && array_key_exists('data-pg-other', $a)) {
                    if (!isset($others[$key])) $others[$key] = ($id !== '' && isset($labels[$id])) ? $labels[$id] : '';
                } elseif ($check) {
                    $ov = isset($a['value']) ? (string)$a['value'] : '';
                    if ($ov !== '') {
                        $dup = false;
                        foreach ($out[$key]['options'] as $ex) {
                            if ($ex['value'] === $ov) { $dup = true; break; }
                        }
                        if (!$dup) {
                            $ol = ($id !== '' && isset($labels[$id])) ? $labels[$id] : $ov;
                            $out[$key]['options'][] = array('label' => $ol, 'value' => $ov,
                                'default' => array_key_exists('checked', $a)) + (empty($n['_id']) ? array() : array('key' => (string)$n['_id']));
                        }
                    }
                }
            }
        }
        if (!empty($n['children']) && is_array($n['children'])) {
            $own = pg_cf_group_rule_asked($n, $n['children'], $staff);
            if ($own !== null) $with[] = $own;
            $steps = false;
            if (!$stepped && function_exists('pg_cf_step_groups')) {
                $groups = pg_cf_step_groups($n['children']);
                $steps = ($groups !== null && !empty($groups['steps']));
                if ($steps) $stepped = true;
            }
            $step_rule = null;
            foreach ($n['children'] as $i => $c) {
                if ($steps && pg_cf_is_step_break($c)) {
                    $step_rule = pg_cf_group_rule_asked($c, pg_cf_step_span($n['children'], $i), $staff);
                    continue;
                }
                $walk($c, $legend, ($step_rule !== null) ? array_merge($with, array($step_rule)) : $with, $names);
            }
        }
    };
    $walk($widget_tree, '', array(), array());
    // A group whose first choice is a new one is the question its other
    // choices were, unless another field of the form has that row.
    $named = array_flip(array_column($out, 'id'));
    foreach ($group_ids as $key => $row_id) {
        if ($out[$key]['id'] <= 0 && !isset($named[$row_id])) $out[$key]['id'] = $row_id;
    }
    foreach ($others as $key => $other_label) {
        $out[$key]['rules'] = pg_cf_rules_clean(array_merge($out[$key]['rules'], array('other' => array('label' => $other_label))), $out[$key]['type']);
    }
    $out = pg_cf_not_before_settle($out, $not_a_day);
    // A star rating's answers are its numbers, whatever the markup holds.
    foreach ($out as $key => $control) {
        $out[$key] = pg_cf_kind_options($control);
        foreach ($out[$key]['options'] as $i => $option) {
            unset($option['email_address'], $option['upload_folder'], $option['trigger']);
            $out[$key]['options'][$i] = $option;
        }
    }
    return $out;
}

/**
 * The pages a form widget's controls carry a row on (`_cf.ids` keys), in
 * id order. A widget in "new form" mode standing on several pages makes one
 * form on each. Pure.
 */
function pg_cf_widget_tree_page_ids($tree)
{
    $ids  = array();
    $walk = function ($n) use (&$walk, &$ids) {
        if (!is_array($n)) return;
        if (isset($n['props']['_cf']['ids']) && is_array($n['props']['_cf']['ids'])) {
            foreach ($n['props']['_cf']['ids'] as $pid => $fid) {
                if ((int)$pid > 0) $ids[(int)$pid] = true;
            }
        }
        if (!empty($n['children']) && is_array($n['children'])) foreach ($n['children'] as $c) $walk($c);
    };
    $walk($tree);
    $ids = array_keys($ids);
    sort($ids);
    return $ids;
}

/**
 * The name a form widget was saved with ("Form name" typed while it stands
 * on several pages), cut to the column; '' when it never was, and each page
 * then keeps the name it has. Pure.
 */
function pg_cf_widget_form_name($config)
{
    if (!is_array($config) || !isset($config['form_name'])) return '';
    return mb_substr(trim((string)$config['form_name']), 0, 100);
}

/**
 * Keep "Form name", typed on a widget that stands on several pages, on the
 * widget itself, so every page it stands on takes it at the save
 * (`form_name` in its config). A blank name is never kept. Returns $widgets
 * with the config as written.
 */
function _pg_cf_widget_keep_name($widgets, $page_id, $form_name)
{
    $form_name = mb_substr(trim((string)$form_name), 0, 100);
    if ($form_name === '') return $widgets;
    foreach ($widgets as $i => $w) {
        $pages = pg_cf_widget_tree_page_ids($w['tree']);
        if (!in_array((int)$page_id, $pages, true)) $pages[] = (int)$page_id;
        if (count($pages) < 2) continue;
        $cfg = is_array($w['config']) ? $w['config'] : array();
        if (pg_cf_widget_form_name($cfg) !== $form_name) {
            $cfg['form_name'] = $form_name;
            db("UPDATE shared_components
                SET system_region_config = '" . e(json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . "',
                    updated_at = " . time() . "
                WHERE id = '" . (int)$w['id'] . "' LIMIT 1");
            $widgets[$i]['config'] = $cfg;
        }
        break;
    }
    return $widgets;
}

/**
 * The shared name of the first form widget on the page saved with one, and
 * the pages that may hold it: this page and the widget's other pages that
 * still place it. array('name' => '', 'pages' => array()) when none.
 */
function _pg_cf_widget_shared_name($widgets, $page_id)
{
    $page_id = (int)$page_id;
    foreach ((array)$widgets as $w) {
        $name = pg_cf_widget_form_name(isset($w['config']) ? $w['config'] : null);
        if ($name === '') continue;
        $pages = array($page_id);
        foreach (pg_cf_widget_tree_page_ids($w['tree']) as $pid) {
            if ($pid === $page_id) continue;
            // A page the widget was taken off keeps its id in the tree; it is
            // no longer this form and its name is not shared.
            $json = (string)pg_page_tree_json($pid);
            if (preg_match('/"sharedId":\s*"?' . (int)$w['id'] . '(?!\d)/', $json)) {
                $pages[] = $pid;
                continue;
            }
            // Placed through another component.
            list(, $rows) = _pg_cf_placed_components(json_decode($json, true));
            if (isset($rows[(int)$w['id']])) $pages[] = $pid;
        }
        return array('name' => $name, 'pages' => $pages);
    }
    return array('name' => '', 'pages' => array());
}

/**
 * The pages holding a form name that are not the given page's own share:
 * the pages its form widget gives the same name (pg_cf_page_form_share_pages())
 * hold it by that widget, every other page holds it against it. Pure.
 *
 * @param array $holders    page ids of the other forms with the name
 * @param array $share_with page ids sharing the name with this page
 * @return int[]
 */
function pg_cf_form_name_held_by($holders, $share_with)
{
    $share = array();
    foreach ((array)$share_with as $pid) $share[(int)$pid] = true;
    $held = array();
    foreach ((array)$holders as $pid) {
        if (!isset($share[(int)$pid])) $held[] = (int)$pid;
    }
    return $held;
}

/**
 * The pages a page's form widget gives its form name: the page and the
 * widget's other pages that still place it; array() when no widget on the
 * page was saved with a name.
 *
 * @param int $page_id
 * @return int[]
 */
function pg_cf_page_form_share_pages($page_id)
{
    $page_id = (int)$page_id;
    if ($page_id <= 0) return array();
    $shared = _pg_cf_widget_shared_name(_pg_cf_page_form_widgets($page_id), $page_id);
    return ($shared['name'] !== '') ? $shared['pages'] : array();
}

/**
 * Whether a form name saved in a page's own settings is the shared name of
 * its form widget changed: the widget has one, and the page is saved with a
 * name other than the one it has. Pure.
 *
 * @param string $shared the name the widget was saved with, '' for none
 * @param string $stored the page's form name before the save
 * @param string $name   the name the save writes
 * @return bool
 */
function pg_cf_form_name_spreads($shared, $stored, $name)
{
    $name = trim((string)$name);
    return (string)$shared !== '' && $name !== '' && $name !== (string)$stored && $name !== (string)$shared;
}

/**
 * Give a form name changed in a page's own settings (Edit Page, the
 * designer's Page Type pane, the Pages list) to the form widget that names
 * the page and to the widget's other pages. Without it the page left the
 * form the lists group by name, and the next save in the designer wrote the
 * widget's old name back. Called before the page's own row is written.
 *
 * @param int    $page_id
 * @param string $name the name the save writes, already checked as free
 * @return void
 */
function pg_cf_page_form_name_spread($page_id, $name)
{
    $page_id = (int)$page_id;
    $name = mb_substr(trim((string)$name), 0, 100);
    if ($page_id <= 0) return;
    $stored = db_value("SELECT form_name FROM custom_form_pages WHERE page_id = '$page_id' LIMIT 1");
    // No form row: the page is only now becoming a form.
    if ($stored === null || $stored === false || $stored === $name) return;
    foreach (_pg_cf_page_form_widgets($page_id) as $w) {
        // The first widget saved with a name names the page
        // (_pg_cf_widget_shared_name()).
        $shared = _pg_cf_widget_shared_name(array($w), $page_id);
        if ($shared['name'] === '') continue;
        if (!pg_cf_form_name_spreads($shared['name'], $stored, $name)) return;
        $cfg = $w['config'];
        $cfg['form_name'] = $name;
        db("UPDATE shared_components
            SET system_region_config = '" . e(json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . "',
                updated_at = " . time() . "
            WHERE id = '" . (int)$w['id'] . "' LIMIT 1");
        $others = array_diff(array_map('intval', $shared['pages']), array($page_id));
        if ($others) {
            db("UPDATE custom_form_pages SET form_name = '" . e($name) . "' WHERE page_id IN (" . implode(',', $others) . ")");
        }
        return;
    }
}

/**
 * What a save of a page's "Waits for a reply" choice writes to the other
 * pages its form name is shared with: one form name holds one setting. Only
 * a changed choice spreads ($stored_before is the page's awaits_reply before
 * the save), so an unchanged save leaves pages that still differ as they are.
 * Pure.
 *
 * @param array $settings      the form settings of the save
 * @param mixed $stored_before custom_form_pages.awaits_reply before the save
 * @param int   $page_id       the page saved
 * @param array $share_pages   pg_cf_page_form_share_pages() of the page
 * @return array|null array('value' => 0|1|2, 'pages' => int[]) or null
 */
function pg_cf_awaits_reply_spread($settings, $stored_before, $page_id, $share_pages)
{
    if (!is_array($settings) || !array_key_exists('awaits_reply', $settings)) return null;
    $others = array();
    foreach ((array)$share_pages as $pid) {
        $pid = (int)$pid;
        if ($pid > 0 && $pid !== (int)$page_id && !in_array($pid, $others, true)) $others[] = $pid;
    }
    if (!$others) return null;
    $value = pg_cf_awaits_reply_value($settings['awaits_reply']);
    if ($value === pg_cf_awaits_reply_value($stored_before)) return null;
    return array('value' => $value, 'pages' => $others);
}

/**
 * Write a "Waits for a reply" choice to the given pages' forms (a page with
 * no form row has none to write). Pages written are remembered for the
 * request, so a later page of the same save, sent with the value it was
 * loaded with, keeps the new one (pg_cf_awaits_reply_spread_written()).
 */
function pg_cf_awaits_reply_spread_write($value, $pages)
{
    $ids = array_values(array_filter(array_map('intval', (array)$pages)));
    if (!$ids || !pg_cf_awaits_reply_ready()) return;
    $value = pg_cf_awaits_reply_value($value);
    db("UPDATE custom_form_pages SET awaits_reply = '$value'
        WHERE page_id IN (" . implode(',', $ids) . ") AND awaits_reply <> '$value'");
    foreach ($ids as $pid) pg_cf_awaits_reply_spread_written($pid, true);
}

/**
 * Whether this request already wrote a page's choice from another page of
 * its form name; $mark records it.
 */
function pg_cf_awaits_reply_spread_written($page_id, $mark = false)
{
    static $written = array();
    if ($mark) $written[(int)$page_id] = true;
    return isset($written[(int)$page_id]);
}

/**
 * The components a tree places and the ones inside them, as the page draws
 * them: eight deep, each read once.
 *
 * @param array $tree
 * @param array $instead component id => values to read instead of its row's
 * @return array array(ids placed by the tree itself => true, id => row)
 */
function _pg_cf_placed_components($tree, $instead = array())
{
    $placed = array();
    if (is_array($tree)) _vt_collect_shared_ids($tree, $placed);
    $rows = array();
    if ($placed) {
        pg_shared_component_reach_read(array_keys($placed), function ($sql) use ($instead, &$rows) {
            $level = array();
            foreach ((array)db_items($sql) as $row) {
                $id = (int)$row['id'];
                $level[] = $rows[$id] = isset($instead[$id]) ? array_merge($row, $instead[$id]) : $row;
            }
            return $level;
        });
    }
    // In the order the page draws them.
    $sorted = array();
    $walk = function ($ids) use (&$walk, &$sorted, $rows) {
        foreach (array_keys($ids) as $id) {
            if (isset($sorted[$id]) || !isset($rows[$id])) continue;
            $sorted[$id] = $rows[$id];
            $inside = array();
            $tree = (strpos((string)$rows[$id]['tree_json'], 'shared_ref') !== false) ? json_decode((string)$rows[$id]['tree_json'], true) : null;
            if (is_array($tree)) _vt_collect_shared_ids($tree, $inside);
            $walk($inside);
        }
    };
    $walk($placed);
    return array($placed, $sorted);
}

/**
 * The custom_form widgets on a page that own the page's form: rows of
 * shared_components (id, tree_json, decoded tree), in page order.
 *
 * A widget set to "existing form" that points at this very page is the
 * page's own form as well - the controls on the canvas are its fields.
 *
 * A widget inside another component counts too, eight components deep, the
 * depth the page is drawn to; its entry carries 'nested' => true, and one the
 * page also places itself is read once, as the page's own.
 *
 * $tree is read instead of the page's stored one; $instead holds rows not
 * saved yet (id => tree_json, system_region_config), read instead of the
 * stored ones.
 */
function _pg_cf_page_form_widgets($page_id, $tree = null, $instead = array())
{
    $page_id = (int)$page_id;
    if ($tree === null) $tree = json_decode((string)pg_page_tree_json($page_id), true);
    if (!is_array($tree)) return array();

    list($placed, $by_id) = _pg_cf_placed_components($tree, $instead);

    $out = array();
    foreach ($by_id as $sid => $row) {
        $cfg = json_decode((string)$row['system_region_config'], true);
        if (!is_array($cfg) || !isset($cfg['regionType']) || $cfg['regionType'] !== 'custom_form') continue;
        $owns = _pg_cf_widget_owns_page_form($cfg);
        if (!$owns) {
            $fid = (int)(isset($cfg['form_id']) ? $cfg['form_id'] : 0);
            if ($fid <= 0) $fid = (int)(isset($cfg['custom_form_page_id']) ? $cfg['custom_form_page_id'] : 0);
            $owns = ($fid > 0 && $fid === $page_id);
        }
        if (!$owns) continue;
        $wt = json_decode((string)$row['tree_json'], true);
        if (!is_array($wt)) continue;
        $out[] = array('id' => $sid, 'tree' => $wt, 'tree_json' => (string)$row['tree_json'], 'config' => $cfg, 'nested' => !isset($placed[$sid]));
    }
    return $out;
}

/**
 * The page's own form widgets that its layout places itself. One inside
 * another component is left out: it belongs to that component and stays
 * shared with the other pages showing it.
 *
 * @param int $page_id
 * @return array as _pg_cf_page_form_widgets()
 */
function _pg_cf_page_direct_forms($page_id)
{
    return array_values(array_filter(_pg_cf_page_form_widgets($page_id), function ($widget) { return empty($widget['nested']); }));
}

/**
 * Write the row ids the save handed out back onto the controls that own
 * them, in the widget's stored tree.
 *
 * The id is what keeps a renamed control attached to its row and its
 * submissions on the NEXT save; without it the rename would read as delete
 * plus create. Keyed by page, because a shared widget drawn on two pages has
 * a row on each. Only touched when something actually changes.
 */
function _pg_cf_stamp_ids($widget, $page_id, $ids_by_name)
{
    $page_id = (int)$page_id;
    if ($page_id <= 0 || !is_array($widget) || empty($widget['tree']) || empty($ids_by_name)) return false;
    $tree    = $widget['tree'];
    $changed = false;
    $skip    = array('submit' => 1, 'reset' => 1, 'button' => 1, 'image' => 1);

    $walk = function (&$n) use (&$walk, &$changed, $ids_by_name, $page_id, $skip) {
        if (!is_array($n)) return;
        if (isset($n['type']) && $n['type'] === 'semantic' && isset($n['props']['tag'])) {
            $tag = strtolower((string)$n['props']['tag']);
            if (in_array($tag, array('input', 'select', 'textarea'), true)) {
                $a    = _pg_cf_node_attrs($n);
                $it   = ($tag === 'input') ? strtolower((string)(isset($a['type']) ? $a['type'] : 'text')) : '';
                $name = mb_strtolower(pg_cf_clean_field_name(isset($a['name']) ? $a['name'] : ''), 'UTF-8');
                if ($name !== '' && ($tag !== 'input' || !isset($skip[$it])) && isset($ids_by_name[$name])) {
                    $want = (int)$ids_by_name[$name];
                    if (!isset($n['props']['_cf']) || !is_array($n['props']['_cf'])) $n['props']['_cf'] = array();
                    if (!isset($n['props']['_cf']['ids']) || !is_array($n['props']['_cf']['ids'])) $n['props']['_cf']['ids'] = array();
                    $have = isset($n['props']['_cf']['ids'][(string)$page_id]) ? (int)$n['props']['_cf']['ids'][(string)$page_id] : 0;
                    if ($have !== $want) {
                        $n['props']['_cf']['ids'][(string)$page_id] = $want;
                        $changed = true;
                    }
                }
            }
        }
        if (!empty($n['children']) && is_array($n['children'])) {
            foreach ($n['children'] as &$c) $walk($c);
            unset($c);
        }
    };
    $walk($tree);
    if (!$changed) return false;

    db("UPDATE shared_components
        SET tree_json = '" . e(pg_designer_tree_encode($tree)) . "',
            updated_at = " . time() . "
        WHERE id = '" . (int)$widget['id'] . "' LIMIT 1");
    return true;
}

/**
 * The fields the form widgets of a page draw, by lower-cased name, each with
 * the id of the page's row it is ('id', 0 for a new field). The writer and
 * the question before a save that deletes answers (form_answers.php) both
 * read it, so they always mean the same fields.
 *
 * @param array $widgets  _pg_cf_page_form_widgets()
 * @param int   $page_id
 * @param array $existing the page's rows: id, name
 * @return array
 */
function _pg_cf_wanted_fields($widgets, $page_id, $existing)
{
    // One list across every owning widget on the page; the first control to
    // claim a name defines the field.
    $wanted = array();
    foreach ($widgets as $w) {
        foreach (_pg_cf_controls($w['tree'], $page_id) as $key => $field) {
            if (!isset($wanted[$key])) $wanted[$key] = $field;
        }
    }

    // Resolve row ids: a stamped id that is really this page's row wins; a
    // control with no id takes the row of the same name. Every stamped id
    // is read first, or a new control given a renamed field's old name would
    // take the renamed field's row and answers.
    $by_id = array();
    $by_name = array();
    foreach ((array)$existing as $f) {
        $by_id[(int)$f['id']] = $f;
        $by_name[mb_strtolower((string)$f['name'], 'UTF-8')] = (int)$f['id'];
    }
    $claimed = array();
    foreach ($wanted as $key => &$field) {
        $id = (int)$field['id'];
        if ($id > 0 && (!isset($by_id[$id]) || isset($claimed[$id]))) $id = 0;
        $field['id'] = $id;
        if ($id > 0) $claimed[$id] = true;
    }
    unset($field);
    foreach ($wanted as $key => &$field) {
        if ($field['id'] > 0 || !isset($by_name[$key]) || isset($claimed[$by_name[$key]])) continue;
        $field['id'] = $by_name[$key];
        $claimed[$field['id']] = true;
    }
    unset($field);

    return $wanted;
}

/**
 * The fields to write with what each renamed option was, read from the
 * widget as it stood before (pg_form_widget_options()). A new option that
 * took a renamed one's old text is told apart from it. Pure.
 *
 * @param array $wanted _pg_cf_wanted_fields()
 * @param array $were   element id => array('value', 'label')
 * @return array
 */
function pg_cf_options_were($wanted, $were)
{
    foreach ($wanted as $key => $field) {
        $renamed = array();
        $options = isset($field['options']) ? (array)$field['options'] : array();
        foreach ($options as $i => $option) {
            $was = (!empty($option['key']) && isset($were[$option['key']])) ? $were[$option['key']] : null;
            if ($was === null || ($was['value'] === (string)$option['value'] && $was['label'] === (string)$option['label'])) continue;
            // No address was typed: the choice keeps the one it has.
            $options[$i]['choice'] = array('from' => $was, 'was' => '', 'mail' => '');
            $renamed[] = $was['value'];
        }
        if (!$renamed) continue;
        foreach ($options as $i => $option) {
            if (!empty($option['key']) && !isset($were[$option['key']]) && in_array((string)$option['value'], $renamed, true)) {
                $options[$i]['choice'] = array('from' => null, 'was' => '', 'mail' => '');
            }
        }
        $wanted[$key]['options'] = $options;
    }
    return $wanted;
}

/**
 * Make the page's form_fields rows match what its custom_form widgets draw.
 *
 * Run on every page save, after the page tree is written. The field list is
 * READ FROM THE WIDGET TREES - there is no other list. What the markup names
 * is written: a control with a row id keeps that row (renamed, retyped, it
 * does not matter), a control without one takes the row of the same name if
 * there is one and is created otherwise, and a row no control draws any more
 * is deleted - counted, and reported back, never silent. A row with answers
 * goes only with the caller's word for it ($settings['__delete_answers'],
 * see pg_cf_sync_page_form()).
 *
 * $settings are the form-level settings the editor sent for this page (name,
 * notification address, confirmation...); an empty array writes none.
 * With '__fields_only' (includes/fn/form_widget_settle.php) a form that is
 * there keeps its row and its name, and no other page is written.
 *
 * A page with no form widget of its own is left untouched - the form it may
 * have had is not this function's to delete. Returns the writer's result plus
 * 'synced' (whether anything was written at all).
 */
function pg_cf_reconcile_page_form($page_id, $user_id, $settings = array())
{
    $page_id = (int)$page_id;
    $none    = array('synced' => false, 'written' => 0, 'created' => 0, 'deleted' => 0, 'orphaned' => 0, 'lost_values' => 0, 'kept' => array());
    if ($page_id <= 0 || !pg_cf_page_form_ready()) return $none;

    $widgets = _pg_cf_page_form_widgets($page_id);
    if (empty($widgets)) return $none;

    $wanted = _pg_cf_wanted_fields($widgets, $page_id, pg_cf_load_page_fields($page_id));

    // Whether this save is the one that creates the form (sample records go
    // only into a form made just now).
    $had_form = (bool)db_value("SELECT id FROM custom_form_pages WHERE page_id = '$page_id' LIMIT 1");

    // A widget saved with a name stands on all its pages under that name:
    // this page takes it, and so do the other pages it stands on.
    if (!is_array($settings)) $settings = array();
    if (!empty($settings['form_name_shared'])) {
        $widgets = _pg_cf_widget_keep_name($widgets, $page_id, isset($settings['form_name']) ? $settings['form_name'] : '');
    }
    unset($settings['form_name_shared']);
    // Once a page: a form written a second time in one save (one of a loop
    // of references) already holds its choices under their new texts, and
    // what they were before could name another choice now.
    static $mail_sent = array();
    if (isset($settings['choice_mail']) && !isset($mail_sent[$page_id])) {
        $wanted = pg_cf_choice_mail_apply($wanted, $settings['choice_mail']);
        $mail_sent[$page_id] = true;
    }
    unset($settings['choice_mail']);
    if (!empty($settings['__options_were'])) $wanted = pg_cf_options_were($wanted, $settings['__options_were']);
    $fields_only = !empty($settings['__fields_only']);
    $shared = ($fields_only && $had_form) ? array('name' => '', 'pages' => array()) : _pg_cf_widget_shared_name($widgets, $page_id);
    if ($shared['name'] !== '') {
        $settings['form_name']    = pg_cf_free_form_name($shared['name'], $shared['pages']);
        $settings['__share_with'] = $shared['pages'];
    }

    // "Waits for a reply" follows the form name: the choice as it was before
    // this save tells a change from a page sent with what it was loaded
    // with. A page another page of this save already wrote keeps that value.
    $awaits_before = null;
    if ($shared['name'] !== '' && array_key_exists('awaits_reply', $settings) && pg_cf_awaits_reply_ready()) {
        if (pg_cf_awaits_reply_spread_written($page_id)) {
            unset($settings['awaits_reply']);
        } else {
            $awaits_before = db_value("SELECT awaits_reply FROM custom_form_pages WHERE page_id = '$page_id' LIMIT 1");
        }
    }

    $form_name = trim((string)(isset($settings['form_name']) ? $settings['form_name'] : ''));
    if ($form_name === '') {
        $form_name = (string)db_value("SELECT form_name FROM custom_form_pages WHERE page_id = '$page_id' LIMIT 1");
    }
    if ($form_name === '') {
        $form_name = trim((string)db_value("SELECT page_title FROM page WHERE page_id = '$page_id' LIMIT 1"));
        if ($form_name === '') $form_name = (string)db_value("SELECT page_name FROM page WHERE page_id = '$page_id' LIMIT 1");
    }

    $res = pg_cf_sync_page_form($page_id, array_values($wanted), $form_name, (int)$user_id, $settings);
    $res['synced'] = true;

    // The same name on the widget's other pages that already have a form;
    // their fields, settings and submissions are left as they are.
    if ($shared['name'] !== '' && empty($res['read_only']) && !$fields_only) {
        $others = array_diff(array_map('intval', $shared['pages']), array($page_id));
        if ($others) {
            db("UPDATE custom_form_pages SET form_name = '" . e($settings['form_name']) . "'
                WHERE page_id IN (" . implode(',', $others) . ")
                  AND form_name <> '" . e($settings['form_name']) . "'");
        }
        // A page with no form row yet (before this save) holds no choice to
        // compare: its first save is not a change.
        if ($had_form && $awaits_before !== null && $awaits_before !== false) {
            $spread = pg_cf_awaits_reply_spread($settings, $awaits_before, $page_id, $shared['pages']);
            if ($spread) pg_cf_awaits_reply_spread_write($spread['value'], $spread['pages']);
        }
    }

    // Nobody saves here: nothing goes to a translation engine, and only the
    // controls of the rows just made learn their ids.
    if (!empty($settings['__add_only'])) {
        foreach ($widgets as $w) _pg_cf_stamp_ids($w, $page_id, $res['created_ids']);
        $res['form_made'] = !$had_form;
        return $res;
    }

    // Translate on save: the form's new texts go to the engine.
    if (empty($res['read_only']) && function_exists('pg_tr_owner_auto_saved')) {
        pg_tr_owner_auto_saved('form', (int)$page_id, (int)$user_id);
    }

    // Hand the ids back to the controls, so the next save recognises them
    // by row and not by name.
    $ids_by_name = array();
    $saved_fields = pg_cf_load_page_fields($page_id);
    foreach ($saved_fields as $f) {
        $ids_by_name[mb_strtolower((string)$f['name'], 'UTF-8')] = (int)$f['id'];
    }
    foreach ($widgets as $w) _pg_cf_stamp_ids($w, $page_id, $ids_by_name);

    // A design template's form can ask for sample records (the setting
    // `sample_records`: the records themselves, or 'blog' for the site's
    // sample blog), so the pages listing it do not open empty. Only into the
    // form this save created.
    if (!$had_form && is_array($settings) && !empty($settings['sample_records'])) {
        $sample = $settings['sample_records'];
        $res['seeded'] = pg_cf_seed_sample_records($page_id, is_array($sample) ? $sample : (string)$sample, (int)$user_id);
    }

    // A design template's blog form (the mark pg_design_template_prepare()
    // gives it) becomes the site's blog, for the dashboard's "Write a post",
    // when this save created it: the editor's Publish knows no page keys.
    if (!$had_form && empty($res['read_only'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/blog_form.php');
        pg_blog_form_record_settings($page_id, $settings);
    }

    // The BlogPosting author (`schema_author`, 'field:<field name>' for a
    // field): the designer's Schema Author choice, or a template's on the
    // form Publish makes. Written after the fields, so a field added in this
    // save has its id. A form only shown here is never written from here.
    if (is_array($settings) && isset($settings['schema_author']) && empty($res['read_only']) && pg_blogposting_author_setting_ready()) {
        db("UPDATE custom_form_pages
            SET schema_author = '" . e(pg_cf_template_schema_author($settings['schema_author'], $ids_by_name)) . "'
            WHERE page_id = '$page_id' LIMIT 1");
    }

    // The share image field (`share_image_field`, a file field's name; ''
    // for the RSS media field), written after the fields like the author.
    if (is_array($settings) && isset($settings['share_image_field']) && empty($res['read_only']) && pg_record_share_image_setting_ready()) {
        db("UPDATE custom_form_pages
            SET share_image_field_id = '" . pg_cf_share_image_field_id($settings['share_image_field'], $saved_fields) . "'
            WHERE page_id = '$page_id' LIMIT 1");
    }

    return $res;
}

/**
 * The custom_form_pages.share_image_field_id a field name stands for: the id
 * of the form's file field of that name ($fields: the form's fields with id,
 * name and type), 0 for anything else, which keeps the RSS media field as
 * the record pages' share image (pg_record_share_image_sources()).
 *
 * @param mixed $wanted  A field name, as a template or the designer gives it
 * @param array $fields  pg_cf_load_page_fields()
 * @return int
 */
function pg_cf_share_image_field_id($wanted, $fields)
{
    $name = is_scalar($wanted) ? mb_strtolower(trim((string)$wanted), 'UTF-8') : '';
    if ($name === '' || !is_array($fields)) return 0;
    foreach ($fields as $f) {
        if (mb_strtolower((string)($f['name'] ?? ''), 'UTF-8') === $name && ($f['type'] ?? '') === 'file upload') {
            return (int)$f['id'];
        }
    }
    return 0;
}

/**
 * The custom_form_pages.schema_author value a design template's form setting
 * names: 'contact', 'organization' or 'field:<field name>', the name turned
 * into the id of the form's field ($ids_by_name: lowercased name => id). A
 * field the form does not have, or anything else, is the contact, the
 * column's default (pg_blogposting_author_setting_value(), includes/fn/seo.php).
 */
function pg_cf_template_schema_author($wanted, $ids_by_name)
{
    $wanted = is_scalar($wanted) ? trim((string)$wanted) : '';
    if (strpos($wanted, 'field:') === 0) {
        $name = mb_strtolower(pg_cf_clean_field_name(substr($wanted, 6)), 'UTF-8');
        $id   = (is_array($ids_by_name) && $name !== '' && isset($ids_by_name[$name])) ? (int)$ids_by_name[$name] : 0;
        return pg_blogposting_author_setting_value('field', $id);
    }
    return pg_blogposting_author_setting_value($wanted, 0);
}

/**
 * The order in which the forms of these pages are written: a form after the
 * forms its reference fields point into, because a field keeps its form only
 * while that form exists (pg_coll_reference_target()). Pages a save makes
 * together name each other before they have forms (a template's posts and
 * its categories).
 *
 * @param int[] $page_ids the pages, in the order the save met them
 * @return array array('order' => page ids, 'again' => page ids to write once
 *               more, after all the others: pg_cf_reconcile_order())
 */
function pg_cf_reconcile_plan($page_ids)
{
    $refs = array();
    $coll = function_exists('pg_coll_ready') && pg_coll_ready();
    foreach ((array)$page_ids as $page_id) {
        $page_id = (int)$page_id;
        if ($page_id <= 0 || isset($refs[$page_id])) continue;
        $refs[$page_id] = array();
        if (!$coll) continue;
        foreach (_pg_cf_page_form_widgets($page_id) as $w) {
            foreach (_pg_cf_controls($w['tree'], $page_id) as $field) {
                $target = pg_coll_field_reference($field['kind'], $field['reference_page_id']);
                if ($target > 0 && !in_array($target, $refs[$page_id], true)) $refs[$page_id][] = $target;
            }
        }
    }
    return pg_cf_reconcile_order($refs);
}

/**
 * The pages of $refs (page id => the page ids its reference fields point
 * into) with every page after the pages it points at, otherwise in the
 * given order. A page pointing at itself (related posts) needs nothing: its
 * form is made before its fields are written. In a loop of references one
 * page has to come first and loses its reference; it is listed in 'again',
 * to be written once more when the others exist.
 *
 * @param array $refs
 * @return array array('order' => int[], 'again' => int[])
 */
function pg_cf_reconcile_order($refs)
{
    $refs  = is_array($refs) ? $refs : array();
    $order = array();
    $seen  = array();
    $visit = function ($id) use (&$visit, &$order, &$seen, $refs) {
        if (isset($seen[$id])) return;
        $seen[$id] = true;
        foreach ((array)$refs[$id] as $target) {
            $target = (int)$target;
            if ($target !== $id && isset($refs[$target])) $visit($target);
        }
        $order[] = $id;
    };
    foreach (array_keys($refs) as $id) $visit((int)$id);

    $pos   = array_flip($order);
    $again = array();
    foreach ($order as $id) {
        foreach ((array)$refs[$id] as $target) {
            $target = (int)$target;
            if ($target !== $id && isset($pos[$target]) && $pos[$target] > $pos[$id]) {
                $again[] = $id;
                break;
            }
        }
    }
    return array('order' => $order, 'again' => $again);
}

/**
 * Copy sample records into a new form.
 *
 * An array: the records a design template brings along, each a list of
 * field name => value (a file field takes the address of a picture). They
 * are written newest first, dated over the last weeks, so the template's
 * blog opens the same on every site - a site installed from a template has
 * no sample data of its own to copy. At most twenty-four (a café's menu);
 * a name the form has no field for is skipped, and a list of values fills a
 * field that holds several (a check box group, a multiple pick list).
 *
 * 'blog': the posts of the sample blog (the form the sample data names
 * BLOG) become posts of this form - title, a short summary, the body as
 * plain text with its paragraphs (as filtered HTML when the form's body is a
 * rich-text text area), and a cover: the post's own picture when
 * it has one in the file manager, otherwise a sample photo. The newest six,
 * dated over the last weeks and signed by the operator who published the
 * page, so the blog looks alive on the first visit and every post can be
 * edited or deleted like any other. Nothing happens when the form already
 * has records or the site has no sample blog. Returns the number copied.
 */
function pg_cf_seed_sample_records($page_id, $source, $user_id)
{
    $page_id = (int)$page_id;
    if ($page_id <= 0) return 0;
    if (is_array($source)) return _pg_cf_seed_given_records($page_id, $source, $user_id);
    if ($source !== 'blog') return 0;
    if ((int)db_value("SELECT COUNT(*) FROM forms WHERE page_id = '$page_id'") > 0) return 0;

    $src_page = (int)db_value(
        "SELECT page_id FROM custom_form_pages
         WHERE UPPER(form_name) = 'BLOG' AND page_id <> '$page_id'
         ORDER BY page_id ASC LIMIT 1");
    if ($src_page <= 0) return 0;

    $fields_of = function ($pid) {
        $out = array();
        foreach ((array)db_items("SELECT id, name, type, wysiwyg FROM form_fields WHERE page_id = '" . (int)$pid . "'") as $f) {
            $out[mb_strtolower((string)$f['name'], 'UTF-8')] = $f;
        }
        return $out;
    };
    $src = $fields_of($src_page);
    $dst = $fields_of($page_id);
    if (!isset($src['title']) || !isset($dst['title'])) return 0;

    // Rich text to the plain text the template's fields hold: paragraphs
    // kept as blank lines, everything else flattened.
    $plain = function ($html) {
        $text = preg_replace('~<(script|style|iframe)\b[^>]*>.*?</\1\s*>~is', ' ', (string)$html);
        $text = preg_replace('~<\s*br\s*/?>~i', "\n", (string)$text);
        $text = preg_replace('~</(p|div|li|h[1-6]|blockquote)\s*>~i', "\n\n", (string)$text);
        $text = html_entity_decode(strip_tags((string)$text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('~[ \t\x{00A0}]+~u', ' ', (string)$text);
        $text = preg_replace('~ *\n *~', "\n", (string)$text);
        return trim((string)preg_replace('~\n{3,}~', "\n\n", (string)$text));
    };
    $short = function ($text, $max) {
        $text = trim(preg_replace('~\s+~u', ' ', (string)$text));
        if (mb_strlen($text, 'UTF-8') <= $max) return $text;
        $cut = mb_substr($text, 0, $max - 1, 'UTF-8');
        $space = mb_strrpos($cut, ' ', 0, 'UTF-8');
        if ($space !== false && $space > $max * 0.6) $cut = mb_substr($cut, 0, $space, 'UTF-8');
        return rtrim($cut, " ,.;:-") . "\u{2026}";
    };

    $records = db_items(
        "SELECT id FROM forms
         WHERE page_id = '$src_page' AND complete = '1'
         ORDER BY submitted_timestamp DESC, id DESC
         LIMIT 6");
    if (!$records) return 0;

    $pretty = (bool)db_value("SELECT pretty_urls FROM custom_form_pages WHERE page_id = '$page_id' LIMIT 1");
    $now = time();
    $copied = 0;
    foreach ($records as $i => $record) {
        $values = array();
        foreach ((array)db_items("SELECT form_field_id, data FROM form_data WHERE form_id = '" . (int)$record['id'] . "'") as $d) {
            foreach ($src as $name => $f) {
                if ((int)$f['id'] === (int)$d['form_field_id']) { $values[$name] = (string)$d['data']; break; }
            }
        }
        $title = trim($plain(isset($values['title']) ? $values['title'] : ''));
        if ($title === '') continue;
        $summary = $plain(isset($values['summary']) && trim(strip_tags($values['summary'])) !== '' ? $values['summary'] : (isset($values['description']) ? $values['description'] : ''));
        $body_html = isset($values['details']) ? $values['details'] : (isset($values['content']) ? $values['content'] : '');
        $body = $plain($body_html);

        // The cover: a picture of the post's media that is in the file
        // manager ("{path}name.jpg" in the sample data), else a sample photo.
        $cover_data = '';
        $cover_file = 0;
        if (isset($values['media']) && preg_match('~<img\b[^>]*\bsrc\s*=\s*["\']([^"\']+)["\']~i', $values['media'], $im)) {
            $src_url = html_entity_decode($im[1], ENT_QUOTES, 'UTF-8');
            $file_name = basename(preg_replace('~^\{path\}~', '', $src_url));
            $cover_file = (int)db_value("SELECT id FROM files WHERE name = '" . e($file_name) . "' LIMIT 1");
            if ($cover_file > 0) $cover_data = $file_name;
        }
        if ($cover_file <= 0) $cover_data = 'https://picsum.photos/seed/pinegrap-post-' . ($i + 1) . '/1200/675.jpg';

        $when = $now - ($i * 4 + 1) * 86400;
        db("INSERT INTO forms (page_id, complete, user_id, reference_code, submitted_timestamp, last_modified_user_id, last_modified_timestamp)
            VALUES ('$page_id', '1', '" . (int)$user_id . "', '" . e(generate_form_reference_code()) . "', '$when', '" . (int)$user_id . "', '$when')");
        $form_id = (int)mysqli_insert_id(db::$con);
        if ($form_id <= 0) continue;
        pg_record_revisions_forget($form_id);

        $put = function ($name, $data, $file_id = 0, $type = 'standard') use ($dst, $form_id) {
            if (!isset($dst[$name])) return;
            db("INSERT INTO form_data (form_id, form_field_id, file_id, data, name, type)
                VALUES ('$form_id', '" . (int)$dst[$name]['id'] . "', '" . (int)$file_id . "', '" . e($data) . "', '" . e($dst[$name]['name']) . "', '" . e($type) . "')");
        };
        $put('title', $title);
        $put('summary', $short($summary, 220));
        // A rich-text body keeps the post's own markup, filtered like an
        // editor's answer; a plain one gets the text with its paragraphs.
        if (isset($dst['content']) && (string)$dst['content']['type'] === 'text area' && !empty($dst['content']['wysiwyg'])) {
            $put('content', prepare_rich_text_editor_content_for_input(pg_cf_seed_rich_value($body_html)), 0, 'html');
        } else {
            $put('content', $body);
        }
        $put('cover_image', $cover_data, $cover_file);

        if ($pretty && function_exists('update_submitted_form_address_name')) update_submitted_form_address_name($form_id);
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_app_saves.php');
        pg_form_app_saved($form_id, '', '');
        $copied++;
    }
    return $copied;
}

/**
 * A sample value for a rich-text text area, as the HTML its editor would have
 * stored: text without block markup gets a paragraph per blank-line-separated
 * part and a <br> per single line break (its characters escaped); markup is
 * kept. Either way it is filtered like a visitor's answer.
 *
 * The {path} placeholder is the store's business
 * (prepare_rich_text_editor_content_for_input(), which needs the site path),
 * so the caller adds it when it writes the row.
 */
function pg_cf_seed_rich_value($value)
{
    $value = trim(str_replace(array("\r\n", "\r"), "\n", (string)$value));
    if ($value === '') return '';
    if (!preg_match('~<(p|h[1-6]|ul|ol|blockquote|div|table|pre|figure|hr|br)\b~i', $value)) {
        $html = '';
        foreach (preg_split('~\n\s*\n~', $value) as $para) {
            $para = trim($para);
            if ($para === '') continue;
            $html .= '<p>' . nl2br(h($para), false) . '</p>';
        }
        $value = $html;
    }
    return pg_sanitize_rich_text($value);
}

// The records a template hands pg_cf_seed_sample_records(), written into the
// form of $page_id while it has none.
function _pg_cf_seed_given_records($page_id, $records, $user_id)
{
    $page_id = (int)$page_id;
    if ($page_id <= 0 || !$records) return 0;
    if ((int)db_value("SELECT COUNT(*) FROM forms WHERE page_id = '$page_id'") > 0) return 0;

    $fields = array();
    foreach ((array)db_items(
        "SELECT id, name, type, wysiwyg, multiple"
        . (pg_coll_ready() ? ", collection_kind, reference_page_id" : ", '' AS collection_kind, 0 AS reference_page_id") . "
         FROM form_fields WHERE page_id = '$page_id'") as $f) {
        $fields[mb_strtolower((string)$f['name'], 'UTF-8')] = $f;
    }
    if (!$fields) return 0;

    // A reference field's sample value names the record it points at by its
    // label; the form it points into is written and seeded first
    // (pg_cf_reconcile_plan()), so its records' codes can be looked up now.
    $ref_codes = array();
    foreach ($fields as $key => $f) {
        $target = (int)$f['reference_page_id'];
        if ((string)$f['collection_kind'] === 'reference' && $target > 0) {
            $ref_codes[$key] = _pg_cf_seed_reference_labels($target);
        }
    }

    $pretty = (bool)db_value("SELECT pretty_urls FROM custom_form_pages WHERE page_id = '$page_id' LIMIT 1");
    $now = time();
    $copied = 0;
    foreach (array_slice(array_values($records), 0, 24) as $i => $record) {
        $values = _pg_cf_seed_record_values($record, $fields);
        foreach ($ref_codes as $key => $codes) {
            if (!isset($values[$key])) continue;
            $type = (string)$fields[$key]['type'];
            $rows = $type === 'check box' || ($type === 'pick list' && !empty($fields[$key]['multiple']));
            $values[$key] = pg_cf_seed_reference_codes($values[$key], $codes, $rows);
            if (!$values[$key]) unset($values[$key]);
        }
        if (!$values) continue;

        $when = $now - ($i * 4 + 1) * 86400;
        db("INSERT INTO forms (page_id, complete, user_id, reference_code, submitted_timestamp, last_modified_user_id, last_modified_timestamp)
            VALUES ('$page_id', '1', '" . (int)$user_id . "', '" . e(generate_form_reference_code()) . "', '$when', '" . (int)$user_id . "', '$when')");
        $form_id = (int)mysqli_insert_id(db::$con);
        if ($form_id <= 0) continue;
        pg_record_revisions_forget($form_id);
        // One row per value: a check box group keeps each ticked answer in
        // a row of its own, which is what its filters and the edit screen read.
        // A rich-text text area holds HTML, stored the way its editor's
        // answer is (type html): the record page then prints paragraphs and
        // the RSS feed reads text, not tags.
        foreach ($values as $key => $list) {
            $rich = (string)$fields[$key]['type'] === 'text area' && !empty($fields[$key]['wysiwyg']);
            foreach ($list as $value) {
                if ($rich) $value = prepare_rich_text_editor_content_for_input(pg_cf_seed_rich_value($value));
                db("INSERT INTO form_data (form_id, form_field_id, file_id, data, name, type)
                    VALUES ('$form_id', '" . (int)$fields[$key]['id'] . "', '0', '" . e($value) . "', '" . e($fields[$key]['name']) . "', '" . ($rich ? 'html' : 'standard') . "')");
            }
        }
        if ($pretty && function_exists('update_submitted_form_address_name')) update_submitted_form_address_name($form_id);
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_app_saves.php');
        pg_form_app_saved($form_id, '', '');
        $copied++;
    }
    return $copied;
}

/**
 * A sample record's reference value: the labels it names, each turned into
 * the reference code of the target record carrying that label (trimmed,
 * case-insensitive). A label that names no record is left out, without an
 * error. Several codes are one value joined by ', ' (a text box or a single
 * pick list holds them so), or with $rows a value each (a check box group
 * and a multiple pick list keep each choice in a row of its own).
 *
 * @param array $labels the sample record's labels
 * @param array $codes  label => reference code of the target form's records
 * @param bool  $rows   one value per code
 * @return array the values to store; empty when no label matched
 */
function pg_cf_seed_reference_codes($labels, $codes, $rows = false)
{
    $by_label = array();
    foreach ((array)$codes as $label => $code) {
        $label = mb_strtolower(trim((string)$label), 'UTF-8');
        if ($label !== '' && (string)$code !== '' && !isset($by_label[$label])) $by_label[$label] = (string)$code;
    }
    $out = array();
    foreach ((array)$labels as $label) {
        $label = mb_strtolower(trim((string)$label), 'UTF-8');
        if (isset($by_label[$label]) && !in_array($by_label[$label], $out, true)) $out[] = $by_label[$label];
    }
    if (!$out || $rows) return $out;
    return array(implode(', ', $out));
}

// The records of the form on $page_id by their label, as the reference pick
// list shows them (the Title field, pg_coll_reference_options()): label =>
// reference code, the oldest record first when two share a label. Read
// fresh: the records were written in this request.
function _pg_cf_seed_reference_labels($page_id)
{
    $page_id = (int)$page_id;
    $out = array();
    foreach ((array)db_items(
        "SELECT
            forms.reference_code,
            (SELECT form_data.data
             FROM form_data
             JOIN form_fields ON form_data.form_field_id = form_fields.id
             WHERE form_data.form_id = forms.id
               AND form_fields.rss_field = 'title'
               AND form_fields.office_use_only = 0
             LIMIT 1) AS title
         FROM forms
         WHERE forms.page_id = '$page_id'
           AND forms.complete = 1
           AND forms.reference_code != ''
         ORDER BY forms.id ASC
         LIMIT 500") as $row) {
        $title = trim((string)$row['title']);
        if ($title !== '' && !isset($out[$title])) $out[$title] = (string)$row['reference_code'];
    }
    return $out;
}

// The values of one sample record that its form can hold, by the field's
// lowercased name: a list of one value, or of several for a list of values
// (a check box group, a multiple pick list). Names the form has no field
// for, empty values and anything that is not a scalar are left out.
function _pg_cf_seed_record_values($record, $fields)
{
    $out = array();
    if (!is_array($record) || !is_array($fields)) return $out;
    foreach ($record as $name => $value) {
        $key = mb_strtolower((string)$name, 'UTF-8');
        if (!isset($fields[$key])) continue;
        $list = array();
        foreach ((is_array($value) ? array_values($value) : array($value)) as $v) {
            if (!is_scalar($v)) continue;
            $v = trim((string)$v);
            if ($v !== '' && !in_array($v, $list, true)) $list[] = $v;
        }
        if ($list) $out[$key] = $list;
    }
    return $out;
}
// Prepares custom shipping & billing form fields for custom layouts on express order, shipping
// address, and billing info pages.  It prefills data, sets attributes for fields, and returns
// info about the form.
function prepare_custom_form($properties)
{
    // liveform object so we can update fields
    $form = $properties['form'];
    $page_id = $properties['page_id'];
    $page_type = $properties['page_type'];
    // Form type is used by express order to specify whether custom shipping or billing fields
    // should be dealt with
    $form_type = $properties['form_type'];
    // Only the shipping form has a recipient; the billing form passes none.
    $ship_to_id = $properties['ship_to_id'] ?? '';
    // Prefix is used on express order for custom shipping fields in order to make the field names
    // unique for each recipient, because fields might appear multiple times for multiple recipients
    // Only the express order screen passes a prefix.
    $prefix = isset($properties['prefix']) ? $properties['prefix'] : '';
    // Used to set the default value for fields that use the folder id for default value feature
    $folder_id = $properties['folder_id'];
    // Is edit mode on or off.
    $edit = $properties['edit'];
    // Added to the edit-mode title when a caller names the form.
    $form_name = $properties['form_name'] ?? '';
    $order_id = ($_SESSION['ecommerce']['order_id'] ?? '');
    // If the necessary ids were passed, then get values that visitor has submitted in the past,
    // that are stored in the db, and prefill.
    if (($form_type == 'shipping' and $ship_to_id) or ($form_type == 'billing' and $order_id)) {
        $form_type_filter = "";
        switch ($form_type) {
            case 'shipping':
                $form_type_filter = "form_data.ship_to_id = '" . e($ship_to_id) . "'";
                break;
            case 'billing':
                $form_type_filter = "(form_data.order_id = '" . e($order_id) . "')

                    AND (form_data.ship_to_id = '0')

                    AND (form_data.order_item_id = '0')";
                break;
        }
        // Get values from db that visitor has submitted
        $fields = db_items("SELECT

                form_data.form_field_id,

                form_data.data,

                count(*) as number_of_values,

                form_fields.type

            FROM form_data

            LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id

            WHERE $form_type_filter

            GROUP BY form_data.form_field_id");
        // Loop through all field data in order to prefill fields.
        foreach ($fields as $field) {
            // If there is more than one value, get all values.
            if ($field['number_of_values'] > 1) {
                $field['data'] = db_values("SELECT data

                    FROM form_data

                    WHERE

                        $form_type_filter

                        AND (form_field_id = '" . $field['form_field_id'] . "')

                    ORDER BY id");
            }
            $html_name = $prefix . 'field_' . $field['form_field_id'];
            $form->set($html_name, prepare_form_data_for_output($field['data'], $field['type'], $prepare_for_html = false));
        }
    }
    $date_fields = array();
    $date_and_time_fields = array();
    $time_fields = array();
    $wysiwyg_fields = array();
    $form_type_filter = "";
    if ($form_type) {
        $form_type_filter = " AND (form_type = '" . e($form_type) . "')";
    }
    $fields = db_items("SELECT

            id,

            name,

            label,

            type,

            default_value,

            use_folder_name_for_default_value,

            multiple,

            required,

            size,

            maxlength,

            wysiwyg,

            `rows`, # Backticks for reserved word.

            cols,

            information

        FROM form_fields

        WHERE

            (form_fields.page_id = '" . e($page_id) . "')

            $form_type_filter

        ORDER BY sort_order", 'id');
    foreach ($fields as $field) {
        $html_name = $prefix . 'field_' . $field['id'];
        // If this is a radio, check box group, or pick list,
        // then get options for the field, because we will need them below.
        if (($field['type'] == 'radio button') || ($field['type'] == 'check box') || ($field['type'] == 'pick list')) {
            $field['options'] = db_items("SELECT

                    label,

                    value,

                    default_selected

                FROM form_field_options

                WHERE form_field_id = '" . $field['id'] . "'

                ORDER BY sort_order");
        }
        // If the value for this field has not been set yet,
        // (e.g. the form has not been submitted by the customer),
        // then set default value.
        if (!$form->field_in_session($html_name)) {
            // An array (value_<id>[]=) is not a value for one field, so it counts as not passed.
            $value_from_query_string = trim((isset($_GET['value_' . $field['id']]) && is_string($_GET['value_' . $field['id']])) ? $_GET['value_' . $field['id']] : '');
            // If a default value was passed in the query string, then use that.
            if ($value_from_query_string != '') {
                $form->set($html_name, $value_from_query_string);
                // Otherwise, if field is set to use folder name for default value,
                // then use it.
            } else if ($field['use_folder_name_for_default_value']) {
                $default_value = db_value("SELECT folder_name

                    FROM folder

                    WHERE folder_id = '" . e($folder_id) . "'");
                $form->set($html_name, $default_value);
                // Otherwise if there is a default value, then use that.
            } else if ($field['default_value'] != '') {
                $form->set($html_name, $field['default_value']);
                // Otherwise if this is a check box group or pick list,
                // then use on/off values (default_selected) from choices.
            } else if (($field['type'] == 'check box') || ($field['type'] == 'pick list')) {
                $values = array();
                foreach ($field['options'] as $option) {
                    if ($option['default_selected']) {
                        $values[] = $option['value'];
                    }
                }
                // If there is at least one default-selected value, then continue to set it.
                if ($values) {
                    // If there is only one value, then set it.
                    if (count($values) == 1) {
                        $form->set($html_name, $values[0]);
                        // Otherwise, there is more than one value, so set all of them.
                    } else {
                        $form->set($html_name, $values);
                    }
                }
            }
        }
        switch ($field['type']) {
            case 'date':
                $date_fields[] = $html_name;
                break;
            case 'date and time':
                $date_and_time_fields[] = $html_name;
                break;
            case 'time':
                $time_fields[] = $html_name;
                break;
            case 'pick list':
                $field['pick_list_options'] = array();
                foreach ($field['options'] as $option) {
                    $field['pick_list_options'][$option['label']] = array(
                        'value' => $option['value'],
                        'default_selected' => $option['default_selected']
                    );
                }
                $form->set($html_name, 'options', $field['pick_list_options']);
                break;
            case 'text area':
                // If field is a rich-text editor, then remember that,
                // so we can prepare JS later.
                if ($field['wysiwyg']) {
                    $wysiwyg_fields[] = $html_name;
                }
                if ($field['rows']) {
                    $form->set($html_name, 'rows', $field['rows']);
                }
                if ($field['cols']) {
                    $form->set($html_name, 'cols', $field['cols']);
                }
                break;
        }
        if ($field['size'] and (($field['type'] == 'text box') or ($field['type'] == 'pick list') or ($field['type'] == 'file upload') or ($field['type'] == 'date') or ($field['type'] == 'date and time') or ($field['type'] == 'email address') or ($field['type'] == 'time'))) {
            $form->set($html_name, 'size', $field['size']);
        }
        if ($field['type'] == 'date') {
            $form->set($html_name, 'maxlength', 10);
        } else if ($field['type'] == 'date and time') {
            $form->set($html_name, 'maxlength', 22);
        } else if ($field['type'] == 'time') {
            $form->set($html_name, 'maxlength', 11);
        } else if ($field['maxlength'] and (($field['type'] == 'text box') or ($field['type'] == 'text area') or ($field['type'] == 'file upload') or ($field['type'] == 'email address'))) {
            $form->set($html_name, 'maxlength', $field['maxlength']);
        }
        // If this field is required, and it is not a check box,
        // or it is a check box and there is just one check box option,
        // then add required attribute.  We don't add the required attribute,
        // when there are multiple check box options, because it would require
        // that all of them be checked.
        if ($field['required'] and (($field['type'] != 'check box') or (count($field['options']) == 1))) {
            $form->set($html_name, 'required', true);
        }
    }
    $edit_start = '';
    $edit_end = '';
    // If edit mode is enabled, then prepare start and end HTML code to create edit grid around form
    if ($edit) {
        $url_form_type = '';
        // If this is an express order page, then determine if we should forward to shipping
        // or billing form.
        if ($page_type == 'express order') {
            $url_form_type = '&amp;form_type=';
            if ($form_type == 'shipping') {
                $url_form_type .= 'shipping';
            } else {
                $url_form_type .= 'billing';
            }
        }
        if ($form_type == 'shipping') {
            $title = lang('Custom Shipping Form');
        } else {
            $title = lang('Custom Billing Form');
        }
        // If there is a form name, then add to the end of the title
        if ($form_name) {
            $title .= ': ' . h($form_name);
        }
        $edit_start = '<div class="edit_mode" style="position: relative; outline: 1px dashed #4780C5; margin: -1px;"><a href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_fields.php?page_id=' . h($page_id) . $url_form_type . '&from=pages&send_to=' . h(urlencode(REQUEST_URL)) . '" style="background: #4780C5; position: absolute; display: block;  text-decoration: none; z-index: 10; line-height: normal; padding: 5px 8px; margin: -1px 25px 0 -1px; border: none; -webkit-border-bottom-right-radius: 6px; -moz-border-bottom-right-radius: 6px; border-bottom-right-radius: 6px;" title="' . $title . '">' . lang('Edit') . '</a>';
        $edit_end = '</div>';
    }
    return array(
        'fields' => $fields,
        'date_fields' => $date_fields,
        'date_and_time_fields' => $date_and_time_fields,
        'time_fields' => $time_fields,
        'wysiwyg_fields' => $wysiwyg_fields,
        'edit_start' => $edit_start,
        'edit_end' => $edit_end
    );
}
// What a custom shipping, billing or product form field keeps of the value a visitor posted,
// for submit_custom_form() and the product forms of the shopping cart and the express order.
// A check box group and a multi-select keep their list of strings, any other field one
// string; a list where one value belongs (name[]=x from a hand-made request) counts as not
// given, as it does in a form list's advanced search. The validators and the escaping that
// follow then only ever see strings.
function pg_cf_posted_value($value, $field)
{
    return pg_form_list_search_value($value, ($field['type'] == 'check box') || (($field['type'] == 'pick list') && !empty($field['multiple'])));
}
// Replaces the value a liveform holds for a custom shipping, billing or product form field
// with what pg_cf_posted_value() keeps of it, before the field is validated and stored. A
// value that is kept as posted is left untouched. The field needs its type and multiple
// columns.
function pg_cf_keep_posted_value($liveform, $html_field_name, $field)
{
    $posted_value = $liveform->get_field_value($html_field_name);
    $kept_value = pg_cf_posted_value($posted_value, $field);

    if ($kept_value !== $posted_value) {
        $liveform->assign_field_value($html_field_name, $kept_value);
    }
}
// This function is used by custom shipping and billing forms to process the custom form that was
// submitted by the visitor.  This function is not used by custom form pages or product forms,
// because those areas require different code.
function submit_custom_form($properties)
{
    // liveform object so we can update fields
    $form = $properties['form'];
    $page_id = $properties['page_id'];
    $page_type = $properties['page_type'];
    $form_type = $properties['form_type'];
    // Only the shipping form has a recipient; the billing form passes none.
    $ship_to_id = $properties['ship_to_id'] ?? '';
    // Prefix is used on express order for custom shipping fields in order to make the field names
    // unique for each recipient, because fields might appear multiple times for multiple recipients
    // Only the express order screen passes a prefix.
    $prefix = isset($properties['prefix']) ? $properties['prefix'] : '';
    // Require is used in order to determine if we should require fields or not
    if (isset($properties['require']) == true) {
        $require = $properties['require'];
    } else {
        $require = true;
    }
    $order_id = ($_SESSION['ecommerce']['order_id'] ?? '');
    $sql_ship_to_id_name = "";
    $sql_ship_to_id_value = "";
    // Delete existing form data and set SQL ship to id values differently,
    // based on the form type.
    switch ($form_type) {
        case 'shipping':
            db("DELETE FROM form_data

                WHERE

                    (ship_to_id = '" . e($ship_to_id) . "')

                    AND (ship_to_id != '0')");
            $sql_ship_to_id_name = "ship_to_id,";
            $sql_ship_to_id_value = "'" . e($ship_to_id) . "',";
            break;
        case 'billing':
            db("DELETE FROM form_data

                WHERE

                    (order_id = '" . e($order_id) . "')

                    AND (order_id != '0')

                    AND (ship_to_id = '0')

                    AND (order_item_id = '0')");
            break;
    }
    // Only the rows of the form's own form_type: an express order page holds
    // two forms, and a page type change keeps the page's earlier form rows.
    require_once(PG_FUNCTIONS_DIR . '/includes/forms/field_form.php');
    $form_type_filter = pg_field_form_page_type_filter($page_type, $form_type);
    // Get fields for this form.
    $fields = db_items("SELECT

            id,

            name,

            label,

            type,

            required,

            wysiwyg,

            multiple

        FROM form_fields

        WHERE

            (page_id = '" . e($page_id) . "')

            $form_type_filter

            AND (type != 'information')

        ORDER BY sort_order");
    // Loop through all form fields, so that we can save form data.
    foreach ($fields as $field) {
        $html_field_name = $prefix . 'field_' . $field['id'];
        pg_cf_keep_posted_value($form, $html_field_name, $field);
        // If validation for required fields should be completed and field is required, then validate field.
        if (($require == true) && ($field['required'] == 1)) {
            $error_message = '';
            // If there is a field label, then prepare error message.
            if ($field['label']) {
                $error_message = lang(array('string' => '{var:1} is required.', 'vars' => h($field['label'])));
            }
            $form->validate_required_field($html_field_name, $error_message);
        }
        // Validate data differently depending on field type.
        switch ($field['type']) {
            case 'date':
                // If value is not blank and date is not valid, then mark error.
                if (($form->get_field_value($html_field_name) != '') && (validate_date($form->get_field_value($html_field_name)) == false)) {
                    $form->mark_error($html_field_name, lang(array('string' => 'Please enter a valid date for {var:1}', 'vars' => h($field['label']))));
                }
                break;
            case 'date and time':
                // If value is not blank and date and time is not valid, then mark error.
                if (($form->get_field_value($html_field_name) != '') && (validate_date_and_time($form->get_field_value($html_field_name)) == false)) {
                    $form->mark_error($html_field_name, lang(array('string' => 'Please enter a valid date & time for {var:1}', 'vars' => h($field['label']))));
                }
                break;
            case 'email address':
                // If value is not blank and e-mail address is not valid, then mark error.
                if (($form->get_field_value($html_field_name) != '') && (validate_email_address($form->get_field_value($html_field_name)) == false)) {
                    $form->mark_error($html_field_name, lang(array('string' => 'Please enter a valid e-mail address for {var:1}', 'vars' => h($field['label']))));
                }
                break;
            case 'time':
                // If value is not blank and time is not valid, then mark error.
                if (($form->get_field_value($html_field_name) != '') && (validate_time($form->get_field_value($html_field_name)) == false)) {
                    $form->mark_error($html_field_name, lang(array('string' => 'Please enter a valid time for {var:1}', 'vars' => h($field['label']))));
                }
                break;
        }
        // A pick list, radio button or check box group takes only values of
        // its option list; the browser sends nothing else.
        if (pg_cf_type_has_options($field['type']) && ($form->check_field_error($html_field_name) == false)) {
            $option_error = pg_cf_option_value_error($field, $form->get_field_value($html_field_name),
                db_values("SELECT value FROM form_field_options WHERE form_field_id = '" . (int) $field['id'] . "'"));
            if ($option_error !== null) {
                $form->mark_error($html_field_name, $option_error);
            }
        }
        // If the field does not have an error, then store data for field.
        if ($form->check_field_error($html_field_name) == false) {
            // Assume that the form data type is standard until we find out otherwise.
            $form_data_type = 'standard';
            // If the form field's type is date, date and time, or time, then set form data type to the form field type.
            if (($field['type'] == 'date') || ($field['type'] == 'date and time') || ($field['type'] == 'time')) {
                $form_data_type = $field['type'];
                // Otherwise if the form field is a wysiwyg text area, then set type to html and prepare content for input.
            } elseif (($field['type'] == 'text area') && ($field['wysiwyg'] == 1)) {
                $form_data_type = 'html';
                $form->assign_field_value($html_field_name, prepare_rich_text_editor_content_for_input(pg_sanitize_rich_text($form->get_field_value($html_field_name))));
            }
            // If this field has multiple values (i.e. check box group or pick list),
            // then loop through values in order to add them to database.
            if (is_array($form->get_field_value($html_field_name)) == true) {
                foreach ($form->get_field_value($html_field_name) as $value) {
                    db("INSERT INTO form_data (

                            order_id,

                            $sql_ship_to_id_name

                            form_field_id,

                            data,

                            name,

                            type)

                        VALUES (

                            '" . e($order_id) . "',

                            $sql_ship_to_id_value

                            '" . $field['id'] . "',

                            '" . e(prepare_form_data_for_input($value, $field['type'])) . "',

                            '" . e($field['name']) . "',

                            '$form_data_type')");
                }
                // Otherwise this field does not have multiple values,
                // so just insert one value in database.
            } else {
                db("INSERT INTO form_data (

                        order_id,

                        $sql_ship_to_id_name

                        form_field_id,

                        data,

                        name,

                        type)

                    VALUES (

                        '" . e($order_id) . "',

                        $sql_ship_to_id_value

                        '" . $field['id'] . "',

                        '" . e(prepare_form_data_for_input($form->get_field_value($html_field_name), $field['type'])) . "',

                        '" . e($field['name']) . "',

                        '$form_data_type')");
            }
        }
    }
}

/**
 * What a check box variable written as ^^name^^%%Yes|No%% prints.
 *
 * The text before the first | is printed when the box was ticked, the text
 * after it when it was not; either may be empty. A box counts as ticked when
 * any of its values is something other than blank or 0, so a group of boxes
 * prints the first text when at least one of them was ticked. Returns null
 * when the format holds no |: then it is not a yes/no pair and the caller
 * prints the value the usual way.
 */
function pg_cf_checkbox_format_text($data, $format)
{
    $format = (string)$format;
    if (strpos($format, '|') === false) return null;

    list($ticked_text, $empty_text) = explode('|', $format, 2);

    $values = is_array($data) ? $data : array($data);
    foreach ($values as $value) {
        $value = trim((string)$value);
        if ($value !== '' && $value !== '0') return $ticked_text;
    }

    return $empty_text;
}

/**
 * The variables a form item view layout can use, shaped for the screen.
 *
 * $fields are form_fields rows (name, label, type), $standard_fields the
 * list get_standard_fields_for_view() returns. Each entry carries the token
 * (^^name^^), a label, the field type and, for check box and date fields, an
 * example of the format that goes with them ($yes / $no fill the check box
 * one, a date takes the site's date order and clock of today; without a
 * format the token follows the site's settings by itself). Information fields and fields without a name print nothing and are
 * left out. 'syntax' holds one sample line per format (conditional, date,
 * checkbox), taken from the first fitting form field. 'mail' lists the links
 * only the e-mail to the person who sent the form fills in
 * (pg_cf_mail_link_names()); $mail_links maps each name to its label.
 */
function pg_cf_variables_help_build($fields, $standard_fields, $yes = 'Yes', $no = 'No', $mail_links = array())
{
    $example = function ($name, $type) use ($yes, $no) {
        switch ($type) {
            case 'check box':     return '^^' . $name . '^^%%' . $yes . '|' . $no . '%%';
            case 'date':          return '^^' . $name . '^^%%' . pg_short_time_pattern('date') . '%%';
            case 'date and time': return '^^' . $name . '^^%%' . pg_short_time_pattern() . '%%';
        }
        return '';
    };

    $help = array('fields' => array(), 'standard' => array());

    foreach ((array)$fields as $field) {
        $name = (string)($field['name'] ?? '');
        $type = (string)($field['type'] ?? '');
        if ($name === '' || $type === 'information') continue;
        $label = trim((string)($field['label'] ?? ''));
        $help['fields'][] = array(
            'token'   => '^^' . $name . '^^',
            'label'   => ($label !== '') ? $label : $name,
            'type'    => $type,
            'example' => $example($name, $type),
        );
    }

    foreach ((array)$standard_fields as $field) {
        $name = (string)($field['value'] ?? '');
        if ($name === '') continue;
        $type = (string)($field['type'] ?? '');
        $help['standard'][] = array(
            'token'   => '^^' . $name . '^^',
            'label'   => (string)($field['name'] ?? $name),
            'type'    => $type,
            'example' => $example($name, $type),
        );
    }

    // Ready-made lines for the three formats, on the form's own fields when
    // it has a fitting one: a conditional block, a date format, a check box.
    $help['syntax'] = array(
        'conditional' => '[[example: ^^example^^ || -]]',
        'date'        => $example('submitted_date_and_time', 'date and time'),
        'checkbox'    => $example('example', 'check box'),
    );
    if (!empty($help['fields'])) {
        $first = $help['fields'][0];
        $help['syntax']['conditional'] = '[[' . $first['label'] . ': ' . $first['token'] . ' || -]]';
    }
    foreach (array_reverse($help['fields']) as $item) {
        if ($item['type'] === 'date' || $item['type'] === 'date and time') $help['syntax']['date'] = $item['example'];
        if ($item['type'] === 'check box') $help['syntax']['checkbox'] = $item['example'];
    }

    $help['mail'] = array();
    foreach (pg_cf_mail_link_names() as $name) {
        $label = trim((string)($mail_links[$name] ?? ''));
        $help['mail'][] = array(
            'token'   => '^^' . $name . '^^',
            'label'   => ($label !== '') ? $label : $name,
            'type'    => '',
            'example' => '',
        );
    }

    return $help;
}

/**
 * The variables of the form on page $page_id plus the standard fields, for
 * the form item view screen (see pg_cf_variables_help_build()). Each entry
 * also gets a translated name for its type (type_label, empty when the type
 * says nothing worth showing).
 */
function pg_cf_variables_help($page_id)
{
    $page_id = (int)$page_id;

    $fields = array();
    if ($page_id > 0) {
        $rows = db_items(
            "SELECT name, label, type
             FROM form_fields
             WHERE page_id = '$page_id' AND type != 'information' AND name != ''
             ORDER BY sort_order ASC, id ASC");
        if (is_array($rows)) $fields = $rows;
    }

    $help = pg_cf_variables_help_build($fields, get_standard_fields_for_view(), lang('Yes'), lang('No'), array(
        'email_preferences_url'    => lang('E-mail preferences link'),
        'confirm_subscription_url' => lang('Subscription confirmation link'),
    ));

    $type_labels = array(
        'text box'      => lang('Text Box'),
        'text area'     => lang('Text Area'),
        'pick list'     => lang('Pick List'),
        'radio button'  => lang('Radio Button'),
        'check box'     => lang('Check Box'),
        'file upload'   => lang('File Upload'),
        'date'          => lang('Date'),
        'date and time' => lang('Date & Time'),
        'time'          => lang('Time'),
        'email address' => lang('E-mail Address'),
        'signature'     => lang('Signature'),
    );
    foreach (array('fields', 'standard', 'mail') as $group) {
        foreach ($help[$group] as $i => $item) {
            $help[$group][$i]['type_label'] = $type_labels[$item['type']] ?? '';
        }
    }

    return $help;
}

/**
 * The mail merge fields that hold a link for the person who sent the form:
 * the signed e-mail preferences page and the subscription confirmation.
 * They are not standard fields (get_standard_fields_for_view()), which list
 * views, the search index and the designer also read: a signed link must
 * only ever reach the mailbox of the address it was signed for.
 *
 * @return array
 */
function pg_cf_mail_link_names()
{
    return array('email_preferences_url', 'confirm_subscription_url');
}

/**
 * Who the links are being drawn for, within the request that sends a form's
 * e-mails. Set it (an array: email_address, contact_id, custom_form_page_id,
 * form_id) just before the copy for the person who sent the form is drawn,
 * clear it (false) right after; pass nothing to ask. A watcher's copy, the
 * administrator's e-mail and the confirmation page are drawn without it, so
 * they get no link.
 *
 * @param array|false|null $context
 * @return array|null
 */
function pg_cf_mail_links_context($context = null)
{
    static $current = null;

    if ($context === false) {
        $current = null;
    } elseif (is_array($context)) {
        $current = $context;
    }

    return $current;
}

/**
 * The values of the link fields for what is being drawn now, each '' when
 * there is no link to give: no context set, or the administrator's e-mail
 * (drawn while pg_tr_suspend() holds the request for the site's own people).
 *
 * @return array name => value
 */
function pg_cf_mail_link_values()
{
    return pg_cf_mail_link_values_build(
        pg_cf_mail_links_context(),
        function_exists('pg_tr_suspend') && pg_tr_suspend(),
        function ($email_address, $contact_id) {
            return pg_email_preferences_url($email_address, pg_contact_of_recipient($email_address, $contact_id));
        },
        'pg_cf_confirm_subscription_url');
}

/**
 * The link field values for $context (pg_cf_mail_links_context()): each ''
 * without a context or while $suspended (the administrator's e-mail), else
 * what the two link builders give for the context's address, form and contact.
 *
 * @param array|null $context
 * @param bool       $suspended
 * @param callable   $preferences_url function (string $email_address, int $contact_id): string
 * @param callable   $confirm_url     function (int $form_id, int $contact_id, string $email_address): string
 * @return array name => value
 */
function pg_cf_mail_link_values_build($context, $suspended, $preferences_url, $confirm_url)
{
    $values = array_fill_keys(pg_cf_mail_link_names(), '');

    if (!is_array($context) || $suspended) {
        return $values;
    }

    $values['email_preferences_url'] = (string) call_user_func($preferences_url, (string)($context['email_address'] ?? ''), (int)($context['contact_id'] ?? 0));
    $values['confirm_subscription_url'] = (string) call_user_func($confirm_url, (int)($context['form_id'] ?? 0), (int)($context['contact_id'] ?? 0), (string)($context['email_address'] ?? ''));

    return $values;
}

/**
 * The link that confirms a subscription made with a form: the signed,
 * stateless link pg_fs_hold_submission() made for this submission when the
 * form asks for a double opt-in and held the contact group back
 * (pg_fs_pending_url()). Given only to the contact's own address
 * (pg_cf_confirm_subscription_url_for()); '' for any other submission, a
 * submission without a contact and a site without ENCRYPTION_KEY.
 *
 * @param int    $form_id       the submitted form (forms.id)
 * @param int    $contact_id
 * @param string $email_address where the e-mail being drawn goes
 * @return string
 */
function pg_cf_confirm_subscription_url($form_id, $contact_id, $email_address)
{
    $url = pg_fs_pending_url($form_id);

    if ($url === '') {
        return '';
    }

    return pg_cf_confirm_subscription_url_for($url, $email_address, pg_fs_contact_email($contact_id));
}

/**
 * $url when $email_address is the contact's own address once both are
 * normalised (pg_privacy_normalize_email()), '' otherwise. The link is signed
 * for the contact's address, while the submitter's e-mail can go to another
 * one (the signed-in user's, or an e-mail field not bound to the contact): a
 * confirmation pressed there would not prove the address owner agreed.
 *
 * @param string $url
 * @param string $email_address
 * @param string $contact_address
 * @return string
 */
function pg_cf_confirm_subscription_url_for($url, $email_address, $contact_address)
{
    $address = pg_privacy_normalize_email($email_address);

    if ((string) $url === '' || $address === '' || $address !== pg_privacy_normalize_email($contact_address)) {
        return '';
    }

    return (string) $url;
}

/**
 * Fills the link fields (pg_cf_mail_link_names()) in a template with
 * $values, '' for a missing one: an empty value takes the other half of a
 * [[...||...]] block and never leaves the token as written. In HTML the
 * value is escaped, and the http:// the editor's Link dialog puts in front
 * of href="^^email_preferences_url^^" is taken off first.
 * A field the editor stored percent-encoded in a tag (%5E%5Ename%5E%5E) is
 * filled the same way (pg_cf_mail_link_decode_tokens()).
 *
 * Only for text that carries no submitted value yet (a subject or plain
 * text body before get_variable_submitted_form_data_for_content(), a form
 * item view's layout): [[...]] blocks are evaluated here, so a value that
 * holds "[[" or "]]" would otherwise open or close one around other text.
 * Text that already holds the submitted values goes through
 * pg_cf_fill_mail_link_tokens().
 *
 * @param string $content
 * @param array  $values name => value (pg_cf_mail_link_values())
 * @param string $format 'html' or 'plain_text'
 * @return string
 */
function pg_cf_fill_mail_links($content, $values, $format)
{
    $content = (string)$content;

    if ((strpos($content, '^^') === false) && (stripos($content, '%5E%5E') === false)) {
        return $content;
    }

    $format = ($format === 'html') ? 'html' : 'plain_text';

    if ($format === 'html') {
        $content = pg_mail_merge_address_hrefs(pg_cf_mail_link_decode_tokens($content), pg_cf_mail_link_names());
    }

    $fields = array();
    foreach (pg_cf_mail_link_names() as $name) {
        $fields[] = array('name' => $name, 'data' => (string)($values[$name] ?? ''), 'type' => '');
    }

    return replace_variables(array('content' => $content, 'fields' => $fields, 'format' => $format));
}

/**
 * Replaces the bare link fields (^^email_preferences_url^^,
 * ^^confirm_subscription_url^^) in text that already holds the submitted
 * values, such as an HTML e-mail drawn by get_page_content(): no [[...]]
 * block is evaluated, so a submitted value can neither hide nor reveal
 * other text. In HTML the value is escaped and the Link dialog's http:// in
 * front of the field is taken off; '' for a missing value. A percent-encoded
 * field in a tag is filled too (pg_cf_mail_link_decode_tokens()).
 *
 * @param string $content
 * @param array  $values name => value (pg_cf_mail_link_values())
 * @param string $format 'html' or 'plain_text'
 * @return string
 */
function pg_cf_fill_mail_link_tokens($content, $values, $format)
{
    $content = (string)$content;

    if ((strpos($content, '^^') === false) && (stripos($content, '%5E%5E') === false)) {
        return $content;
    }

    $html = ($format === 'html');

    if ($html) {
        $content = pg_mail_merge_address_hrefs(pg_cf_mail_link_decode_tokens($content), pg_cf_mail_link_names());
    }

    $replace = array();
    foreach (pg_cf_mail_link_names() as $name) {
        $value = (string)($values[$name] ?? '');
        $replace['^^' . $name . '^^'] = $html ? h($value) : $value;
    }

    return strtr($content, $replace);
}

/**
 * Turns a link field the editor stored percent-encoded inside a tag
 * (href="%5E%5Eemail_preferences_url%5E%5E", the hex digits in either case)
 * back into ^^email_preferences_url^^, so it is filled like the plain form.
 * Only the names of pg_cf_mail_link_names() and only text inside a tag (an
 * attribute value); other percent-encoded text and text between tags stay
 * as written.
 *
 * @param string $html
 * @return string
 */
function pg_cf_mail_link_decode_tokens($html)
{
    return pg_mail_decode_merge_fields($html, pg_cf_mail_link_names());
}

/**
 * Whether a filled message carries one of the links in $values, so email()
 * keeps its body out of the failure log and the "delivery failed" notice.
 *
 * @param string $text
 * @param array  $values
 * @return bool
 */
function pg_cf_mail_links_in($text, $values)
{
    foreach ((array)$values as $value) {
        if (((string)$value !== '') && (strpos((string)$text, (string)$value) !== false)) {
            return true;
        }
    }

    return false;
}

/**
 * Who the form's output is being drawn for, within the request that handles
 * a submission: true while the copy for the person who sent the form is
 * drawn, false while a watcher's copy is. Pass a bool to set it, nothing to
 * ask. Outside custom_form.php (the confirmation page) it stays true: the
 * page is the visitor's own.
 *
 * @param bool|null $submitter
 * @return bool
 */
function pg_cf_new_account_recipient($submitter = null)
{
    static $is_submitter = true;

    if ($submitter !== null) {
        $is_submitter = (bool) $submitter;
    }

    return $is_submitter;
}

/**
 * Whether the account a form's auto-registration opened may be handed over
 * in what is being drawn now: the copy for the person who sent the form and
 * their confirmation page, never a watcher's copy or the administrator's
 * e-mail (drawn while pg_tr_suspend() holds the request for the site's own
 * people).
 *
 * @return bool
 */
function pg_cf_new_account_for_submitter()
{
    if (function_exists('pg_tr_suspend') && pg_tr_suspend()) {
        return false;
    }

    return pg_cf_new_account_recipient();
}

/**
 * The e-mail address of the account a form's auto-registration opened in
 * this session for a submitted form, or ''.
 *
 * @param int $form_id the submitted form (forms.id)
 * @return string
 */
function pg_cf_new_account_email($form_id)
{
    $entry = pg_form_account_note('custom_form_auto_registration', (int) $form_id);

    // A note that says the same for every address names one to staff alone.
    if (!empty($entry['one_answer']) && !pg_tr_suspend()) {
        return '';
    }

    return (is_array($entry) && isset($entry['email_address'])) ? (string) $entry['email_address'] : '';
}

/**
 * Whether the form's e-mails are being drawn (pg_cf_form_mails_send()), not
 * a page. Pass a bool to set it, nothing to ask.
 *
 * @param bool|null $mailing
 * @return bool
 */
function pg_cf_new_account_mailing($mailing = null)
{
    static $is_mailing = false;

    if ($mailing !== null) {
        $is_mailing = (bool) $mailing;
    }

    return $is_mailing;
}

/**
 * Whether the page drawn now says that the account's set password link went
 * by e-mail (kiosk mode, where the page never draws the link). The page tells
 * it once: this takes the note out of the session. In an e-mail: whether an
 * e-mail of its own took the link before (pg_form_account_tell_new()).
 *
 * @param int $form_id the submitted form (forms.id)
 * @return bool
 */
function pg_cf_new_account_link_mailed($form_id)
{
    if (pg_cf_new_account_mailing()) {
        $entry = pg_form_account_note('custom_form_auto_registration', (int) $form_id);

        return is_array($entry) && !empty($entry['own_mail']);
    }

    $entry = pg_form_account_note('custom_form_auto_registration', (int) $form_id, true);

    return is_array($entry) && !empty($entry['link_mailed']);
}

/**
 * The set password link of that account for the person who sent the form,
 * or '' (someone else's copy, no account, a page in kiosk mode, a copy sent
 * after an e-mail of its own took the link, or the link was used or expired).
 *
 * @param int $form_id the submitted form (forms.id)
 * @return string
 */
function pg_cf_new_account_link($form_id)
{
    $entry = pg_form_account_note('custom_form_auto_registration', (int) $form_id);

    if (!is_array($entry) || empty($entry['user_id']) || !empty($entry['one_answer']) || !pg_cf_new_account_for_submitter()) {
        return '';
    }

    if (!pg_cf_new_account_mailing() && (!empty($entry['kiosk']) || pg_form_account_in_kiosk($_SESSION))) {
        return '';
    }

    if (pg_cf_new_account_mailing() && !empty($entry['own_mail'])) {
        return '';
    }

    return pg_set_password_link((int) $entry['user_id']);
}

/**
 * The "new account" block a plain-text form e-mail ends with. The person who
 * sent the form gets the address and the link to set a password; anyone else
 * only learns that an account was opened for the address. No password is
 * ever written: the account's password is random and nobody is told it.
 *
 * @param string $email_address
 * @param string $set_password_url '' when there is no live link
 * @param bool   $for_submitter
 * @param bool   $link_mailed pg_cf_new_account_link_mailed()
 * @return string '' without an account
 */
function pg_cf_new_account_plain_text($email_address, $set_password_url, $for_submitter, $link_mailed = false)
{
    $email_address = (string) $email_address;
    $set_password_url = (string) $set_password_url;

    if ($email_address === '') {
        return '';
    }

    $text = "\n\n" . lang('New Account') . ':' . "\n" . '------------' . "\n";

    if (!$for_submitter) {
        return $text . lang(array('string' => 'A new account was created with this submission: {var:1}', 'vars' => array($email_address)));
    }

    $text .=
        lang('We have created a new account for you on our site.') . "\n" .
        "\n" .
        lang('Email') . ': ' . $email_address . "\n";

    if ($set_password_url !== '') {
        return $text . lang(array('string' => 'Set your password: {var:1}', 'vars' => array($set_password_url)));
    }

    return $text . pg_form_account_no_link_text($link_mailed);
}

/**
 * The same block for the built-in (system) layouts of the form item view and
 * the confirmation screen.
 *
 * @param string $email_address
 * @param string $set_password_url
 * @param bool   $for_submitter
 * @param bool   $link_mailed pg_cf_new_account_link_mailed()
 * @return string HTML, '' without an account
 */
function pg_cf_new_account_html($email_address, $set_password_url, $for_submitter, $link_mailed = false)
{
    $email_address = (string) $email_address;
    $set_password_url = (string) $set_password_url;

    if ($email_address === '') {
        return '';
    }

    $html = '<div class="account heading" style="margin-top: 1em">' . lang('New Account') . '</div>' . "\n" . '<div class="account data">' . "\n";

    if (!$for_submitter) {
        return $html . '<p>' . lang(array('string' => 'A new account was created with this submission: {var:1}', 'vars' => array(h($email_address)))) . '</p>' . "\n" . '</div>';
    }

    $html .=
        '<p>' . lang('We have created a new account for you on our site.') . '</p>' . "\n" .
        '<p>' . lang('Email') . ': ' . h($email_address) . '</p>' . "\n";

    if ($set_password_url !== '') {
        $html .= '<p><a href="' . h($set_password_url) . '">' . lang('Set your password') . '</a></p>' . "\n";
    } else {
        $html .= '<p>' . h(pg_form_account_no_link_text($link_mailed)) . '</p>' . "\n";
    }

    return $html . '</div>';
}

/**
 * The link of a file field on the classic confirmation screen
 * (get_custom_form_confirmation_screen_content.php). A field sent without a
 * file, or whose file was deleted since, has no name and shows nothing.
 *
 * @param string|null $file_name files.name, '' or null when there is none
 * @param string      $output_path OUTPUT_PATH
 * @return string
 */
function pg_cf_confirmation_file_link_html($file_name, $output_path)
{
    $file_name = (string) $file_name;

    if ($file_name === '') {
        return '';
    }

    return '<a href="' . h($output_path . $file_name) . '" target="_blank">' . h($file_name) . '</a>';
}

/**
 * The Continue button of the classic confirmation screen to the page's next
 * page, or '' when there is none to open (none set, deleted or binned: the
 * caller passes ''). The label is the page's own text, escaped here once;
 * an empty label is the translated default.
 *
 * @param string $next_page_name
 * @param string $label continue_button_label
 * @param string $output_path OUTPUT_PATH
 * @return string
 */
function pg_cf_confirmation_continue_html($next_page_name, $label, $output_path)
{
    $next_page_name = (string) $next_page_name;

    if ($next_page_name === '') {
        return '';
    }

    $label = (string) $label;

    if ($label === '') {
        $label = lang('Continue');
    }

    return '<div style="text-align: right; margin-bottom: 5px"><a href="' . h($output_path . $next_page_name) . '" class="software_button_primary">' . h($label) . '</a></div>';
}

/**
 * What a layout's $auto_registration_password (and the designer's
 * __new_account_password token) shows now that no password is handed out.
 * Layouts written before - the ones in data/backups and every layout an
 * operator modified from them - print it as text under a "Password" label,
 * so it carries a sentence with the set password link instead of the secret.
 *
 * @param string $set_password_url
 * @param bool   $for_submitter
 * @param bool   $link_mailed pg_cf_new_account_link_mailed()
 * @return string plain text ('' for anyone but the person who sent the form)
 */
function pg_cf_new_account_password_note($set_password_url, $for_submitter, $link_mailed = false)
{
    if (!$for_submitter) {
        return '';
    }

    if ((string) $set_password_url !== '') {
        return lang(array('string' => 'Set it with this link: {var:1}', 'vars' => array((string) $set_password_url)));
    }

    return pg_form_account_no_link_text($link_mailed);
}

/* Form submission protections: a signed fill time and per address, per
   e-mail and per domain limits. custom_form.php applies them to everyone
   but staff (pg_user_has_panel_access()). */

/**
 * The key the fill time is signed with: the site's encryption key, or ''
 * when the site has none (then the check is skipped).
 *
 * @return string
 */
function pg_cf_issued_key()
{
    return defined('ENCRYPTION_KEY') ? (string) ENCRYPTION_KEY : '';
}

/**
 * The value of the pg_form_issued field: when the form was drawn, and a
 * signature over that second, so a script cannot write a time of its own.
 * Stateless: no session entry, so a reopened page still verifies.
 *
 * @param int    $time Unix time the form is drawn at
 * @param string $key
 * @return string "<time>.<32 hex>", or '' without a key
 */
function pg_cf_issued_token($time, $key)
{
    $key = (string) $key;

    if ($key === '') {
        return '';
    }

    $time = (int) $time;

    return $time . '.' . substr(hash_hmac('sha256', 'pg-form-issued|' . $time, $key), 0, 32);
}

/**
 * Judge a posted pg_form_issued value.
 *
 * @param mixed  $token   The posted value
 * @param int    $now
 * @param string $key
 * @param int    $min     Seconds a person needs at least
 * @param int    $max_age Seconds after which the form counts as expired
 * @return string ok, missing, bad, fast or old; always ok without a key
 */
function pg_cf_issued_verdict($token, $now, $key, $min = 3, $max_age = 86400)
{
    $key = (string) $key;

    if ($key === '') {
        return 'ok';
    }

    if (!is_string($token) || ($token === '')) {
        return 'missing';
    }

    if (!preg_match('/^(\d{1,12})\.([0-9a-f]{32})$/', $token, $match)) {
        return 'bad';
    }

    if (!hash_equals(pg_cf_issued_token((int) $match[1], $key), $token)) {
        return 'bad';
    }

    $age = (int) $now - (int) $match[1];

    // A time ahead of the clock is signed by this site but not reached yet;
    // it counts as too fast rather than as a free pass.
    if ($age < (int) $min) {
        return 'fast';
    }

    if ($age > (int) $max_age) {
        return 'old';
    }

    return 'ok';
}

/**
 * The time a form is signed at. A visitor sent back to the form with an error
 * (custom_form.php keeps when in the session) has spent the time once
 * already, so the form drawn for them is signed as if drawn the minimum time
 * ago: correcting one field and submitting again within seconds is not
 * refused as too fast. A note older than ten minutes is ignored.
 *
 * @param int $now
 * @param int $retry_at When the visitor was last sent back, or 0
 * @param int $min      The minimum fill time pg_cf_issued_verdict() checks
 * @return int
 */
function pg_cf_issued_time($now, $retry_at, $min = 3)
{
    $now      = (int) $now;
    $retry_at = (int) $retry_at;

    if (($retry_at > 0) && ($retry_at <= $now) && ($now - $retry_at <= 600)) {
        return $now - (int) $min;
    }

    return $now;
}

/**
 * Whether a protected submission sent back with an error has the next form
 * drawn for the visitor signed the minimum time ago (pg_cf_issued_time()),
 * so correcting one field and submitting again within seconds is not refused
 * as too fast. Not after a refusal for being too fast itself: then the next
 * post would pass at once, and a script would beat the fill time by posting
 * twice.
 *
 * @param bool   $protected  the submission is held to the protections
 * @param bool   $has_errors it is sent back with an error
 * @param string $issued     pg_cf_issued_verdict(), '' when not judged
 * @return bool
 */
function pg_cf_retry_noted($protected, $has_errors, $issued)
{
    return $protected && $has_errors && ((string) $issued !== 'fast');
}

/**
 * The hidden key of one drawing of a site form, by which the same form sent
 * again is known (includes/fn/form_sent_once.php). Back loads the page anew,
 * as it is never stored, and the browser fills the answers in again: the
 * history entry keeps the drawing's key and the script puts it back. A page
 * may hold several forms, so each has its own place in the entry. A reload
 * and a form opened anew keep the new key.
 *
 * @return string
 */
function pg_cf_drawing_field()
{
    return '<input type="hidden" name="pg_form_drawing" value="' . bin2hex(random_bytes(16)) . '">'
        . '<script>(function(f){try{var i=document.getElementsByName("pg_form_drawing").length,s=history.state||{},d=Object.assign({},s.pgFormDrawing),n=performance.getEntriesByType("navigation")[0];'
        . 'if(d[i]&&n&&n.type==="back_forward"){f.value=d[i];}'
        . 'else{d[i]=f.value;history.replaceState(Object.assign({},s,{pgFormDrawing:d}),"");}}catch(e){}})(document.currentScript.previousElementSibling);</script>';
}

/**
 * The hidden fields every form posting to custom_form.php carries: when it
 * was drawn (left out on a site without an encryption key) and the drawing's
 * key.
 *
 * @param bool $sent_back false for a form the visitor was not sent back to:
 *                        the time kept for the other stays
 * @return string
 */
function pg_cf_issued_field($sent_back = true)
{
    $retry_at = ($sent_back && isset($_SESSION['software']['pg_form_retry'])) ? (int) $_SESSION['software']['pg_form_retry'] : 0;

    // Used once: the next form drawn is the one the visitor was sent back to.
    if ($retry_at) {
        unset($_SESSION['software']['pg_form_retry']);
    }

    $token = pg_cf_issued_token(pg_cf_issued_time(time(), $retry_at), pg_cf_issued_key());

    return (($token === '') ? '' : '<input type="hidden" name="pg_form_issued" value="' . h($token) . '">')
        . pg_cf_drawing_field();
}

/**
 * The three limits from the Security settings, each 0..10000; 0 turns one
 * off. The defaults apply until the 2026.11.0 step adds the columns. The
 * domain limit is off by default: its counter is shared by every visitor at
 * that domain, so a few submissions naming gmail.com addresses would refuse
 * every Gmail user for the hour; the per-address and per-visitor limits
 * already stop one inbox from being flooded.
 *
 * @return array ip_hour, recipient_day, domain_hour
 */
function pg_cf_throttle_limits()
{
    $limits = array();

    foreach (array(
        'ip_hour'       => array('form_limit_ip_hour', 10),
        'recipient_day' => array('form_limit_recipient_day', 3),
        'domain_hour'   => array('form_limit_domain_hour', 0),
    ) as $name => $setting) {
        $value = function_exists('waf_setting') ? waf_setting($setting[0], $setting[1]) : $setting[1];

        $limits[$name] = max(0, min(10000, (int) $value));
    }

    return $limits;
}

/**
 * The limits one submission is held against. The address's limit for the day
 * keeps strangers from filling somebody's inbox: a person signed in with an
 * account that has confirmed this very address writes to themselves (a parent
 * who sends a form for each child), so it neither holds nor counts them. The
 * visitor's and the domain's limits stay.
 *
 * @param string     $email   The address the form writes to, or ''
 * @param int|string $user_id The signed-in account, 0 or '' for none
 * @return array pg_cf_throttle_limits()
 */
function pg_cf_throttle_limits_for($email, $user_id)
{
    $limits = pg_cf_throttle_limits();

    if (($limits['recipient_day'] > 0) && ((int) $user_id > 0) && ((string) $email !== '')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');

        if (pg_email_address_proven_by($user_id, $email)) {
            $limits['recipient_day'] = 0;
        }
    }

    return $limits;
}

/**
 * The counters one submission is held against, in waf_rate:
 *
 *   cfi  the visitor's address (its /64 for IPv6), per hour
 *   cfr  the e-mail address the form writes to, per day (waf_rate_long_scopes())
 *   cfd  that address's domain, per hour
 *
 * The address is folded to the inbox it reaches (pg_cf_throttle_mailbox()),
 * so Foo@, foo+1@ and, at Gmail, f.oo@ share one counter; waf_rate_key()
 * hashes every subject, so no address is stored. A limit of 0 drops its row,
 * an empty subject too.
 *
 * @param string $email      The address the form writes to, or ''
 * @param string $ip_subject waf_ip_subject() of the visitor, or ''
 * @param array  $limits     pg_cf_throttle_limits_for()
 * @return array Rows of subject, scope, window (seconds) and limit
 */
function pg_cf_throttle_subjects($email, $ip_subject, $limits)
{
    $rows = array();

    $ip_subject = (string) $ip_subject;

    if (($ip_subject !== '') && !empty($limits['ip_hour'])) {
        $rows[] = array('subject' => 'i|' . $ip_subject, 'scope' => 'cfi', 'window' => 3600, 'limit' => (int) $limits['ip_hour']);
    }

    $email = pg_cf_throttle_mailbox($email);
    $at    = strrpos($email, '@');

    if (($at === false) || ($at === 0) || ($at === strlen($email) - 1)) {
        return $rows;
    }

    if (!empty($limits['recipient_day'])) {
        $rows[] = array('subject' => 'r|' . $email, 'scope' => 'cfr', 'window' => 86400, 'limit' => (int) $limits['recipient_day']);
    }

    if (!empty($limits['domain_hour'])) {
        $rows[] = array('subject' => 'd|' . substr($email, $at + 1), 'scope' => 'cfd', 'window' => 3600, 'limit' => (int) $limits['domain_hour']);
    }

    return $rows;
}

/**
 * Whether the visitor's address gets a counter of its own. A private or
 * reserved address (10/8, 172.16/12, 192.168/16, fc00::/7, loopback...) is
 * the peer of a reverse proxy or load balancer not listed as a Trusted Proxy,
 * or of a local network, and is shared by every visitor behind it: counting
 * it would hold the whole site to one visitor's allowance.
 *
 * @param string $ip
 * @return bool
 */
function pg_cf_visitor_address_counted($ip)
{
    return filter_var((string) $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
}

/**
 * An e-mail address folded to the inbox it reaches, for the counters only:
 * trimmed and lower-cased, a "+tag" dropped from the name (plus addressing
 * delivers name+anything@ to name@ at every large provider), and at Gmail the
 * dots dropped too, googlemail.com being the same domain. Without this one
 * inbox could be flooded through any number of counters of its own.
 *
 * @param string $email
 * @return string The folded address, or the trimmed text when it is not one
 */
function pg_cf_throttle_mailbox($email)
{
    $email = mb_strtolower(trim((string) $email), 'UTF-8');
    $at    = strrpos($email, '@');

    if (($at === false) || ($at === 0) || ($at === strlen($email) - 1)) {
        return $email;
    }

    $local  = substr($email, 0, $at);
    $domain = substr($email, $at + 1);

    // A quoted name is taken as it is.
    if ($local[0] !== '"') {
        $plus = strpos($local, '+');

        if ($plus) {
            $local = substr($local, 0, $plus);
        }

        if (($domain == 'gmail.com') || ($domain == 'googlemail.com')) {
            $domain = 'gmail.com';
            $bare   = str_replace('.', '', $local);

            if ($bare !== '') {
                $local = $bare;
            }
        }
    }

    return $local . '@' . $domain;
}

/**
 * The submitter's address as custom_form.php settles it after the form row
 * is written, worked out before it so the limits can be checked first: the
 * field connected to the contact's e-mail address, else the signed-in
 * account's address, else the form's only e-mail field. Fields whose value
 * is a list (check box groups, multi-selects) are skipped, as there.
 *
 * @param array  $fields     form_fields rows (id, type, contact_field)
 * @param array  $values     Posted value per field id
 * @param string $user_email USER_EMAIL_ADDRESS, or ''
 * @return string
 */
function pg_cf_submitter_address_guess($fields, $values, $user_email)
{
    $email_fields  = 0;
    $email_value   = '';
    $contact_value = '';

    foreach ($fields as $field) {
        $id    = isset($field['id']) ? $field['id'] : '';
        $value = isset($values[$id]) ? $values[$id] : '';

        if (is_array($value)) {
            continue;
        }

        $value = (string) $value;

        if (isset($field['type']) && ($field['type'] == 'email address')) {
            $email_fields++;
            $email_value = $value;
        }

        if (isset($field['contact_field']) && ($field['contact_field'] == 'email_address')) {
            $contact_value = $value;
        }
    }

    if ($contact_value != '') {
        return $contact_value;
    }

    if ((string) $user_email !== '') {
        return (string) $user_email;
    }

    if ($email_fields == 1) {
        return $email_value;
    }

    return '';
}

/**
 * Whether a form writes to the submitter's address: it mails them, adds
 * them to a contact group or opens an account for them. Only then is the
 * address a recipient the per-address and per-domain limits protect; a
 * form that only stores what was typed has no one to flood.
 *
 * @param array $settings submitter_email, contact_group_id, auto_registration
 * @return bool
 */
function pg_cf_form_writes_to_submitter($settings)
{
    return !empty($settings['submitter_email'])
        || !empty($settings['contact_group_id'])
        || !empty($settings['auto_registration']);
}

/**
 * Count one submission on its counters, in order, and return the first row
 * the count took past its limit; the rows after it are not counted, so a
 * refused submission uses up no one else's allowance. Counting and testing
 * are one atomic step (waf_rate_record() is a single INSERT ... ON DUPLICATE
 * KEY UPDATE), so parallel requests, each with a session of its own, cannot
 * all read room under the limit and all pass. A refused submission is
 * counted too. Fails open: a counter that cannot be written returns 0.
 *
 * With $address_full the per-address row ('cfr') refuses nothing: a stranger
 * who typed a customer's address a few times would close every form to that
 * customer for the day. It is handed back there instead, and the rows after
 * it are counted, as the submission is taken (pg_cf_address_limit_outcome()).
 *
 * Runs before the form's hook code, so a hook that ends the request (go(),
 * exit) cannot skip the count.
 *
 * @param array         $rows   pg_cf_throttle_subjects()
 * @param callable|null $record (subject, scope, window) => new total;
 *                              waf_rate_record() when null
 * @param array         $address_full receives the per-address row when it is
 *                              over its limit; without it that row refuses
 *                              as the others do
 * @return array The row over its limit, or an empty array
 */
function pg_cf_throttle_take($rows, $record = null, &$address_full = null)
{
    $live = ($record === null);
    $hands_back = (func_num_args() > 2);
    $address_full = array();

    if ($live) {
        if (!function_exists('waf_rate_record')) {
            return array();
        }

        $record = 'waf_rate_record';
    }

    $full = array();

    foreach ($rows as $row) {
        if ((int) call_user_func($record, $row['subject'], $row['scope'], $row['window']) > $row['limit']) {
            if ($hands_back && ($row['scope'] === 'cfr')) {
                $address_full = $row;
                continue;
            }

            $full = $row;
            break;
        }
    }

    // The firewall's sweep runs only while the firewall is on; these counters
    // work without it, so they bring their own, as the sign-in throttle does.
    if ($live && $rows && function_exists('waf_rate_sweep') && (mt_rand(1, 50) === 1)) {
        waf_rate_sweep();
    }

    return $full;
}

/**
 * Log a refusal by a form limit in the firewall log and in data/firewall.log,
 * so a limit never refuses silently. A submission taken without writing to
 * its address (pg_cf_address_limit_outcome()) is no refusal: it gets the
 * firewall log's line alone, as a DENY line may ban the visitor's address.
 *
 * @param array $row     The row over its limit, from pg_cf_throttle_take()
 * @param bool  $refused
 * @return void
 */
function pg_cf_throttle_log($row, $refused = true)
{
    $rule = 'form-' . $row['scope'];

    if (function_exists('waf_log_event') && isset(db::$con) && db::$con) {
        waf_log_event('rate', $rule, 'rate', 5, 'custom_form.php', (int) $row['limit'] . (($row['window'] >= 86400) ? '/day' : '/hour'));
    }

    if ($refused && function_exists('waf_text_log') && function_exists('waf_client_ip')) {
        waf_text_log('DENY', waf_client_ip(), array('status' => 429, 'rule' => $rule));
    }
}

/**
 * What becomes of a submission whose typed address is over its limit for the
 * day. The one place that decides it; pure.
 *
 *   ''      the address has room: nothing changes
 *   hold    the submission is stored and staff are told, and nothing is
 *           mailed to, subscribed with or registered for the address
 *   paid    a fee is paid online and the form sets nothing up for the address
 *           before that: the submission goes on, and what the form writes to
 *           the address goes once the fee is paid, the receipt included
 *   refuse  a fee is owed, and the form would subscribe or register the
 *           address or mail it before the money comes (an offline payment):
 *           held back, a payer would be left without what the fee is for
 *
 * @param array      $full     the per-address row over its limit, or empty
 * @param array|null $fee      pg_form_payment_check(), null for no fee
 * @param array      $settings contact_group_id, auto_registration, membership
 * @return string
 */
function pg_cf_address_limit_outcome($full, $fee, array $settings)
{
    if (!$full) {
        return '';
    }

    if ($fee === null) {
        return 'hold';
    }

    $sets_up = !empty($settings['contact_group_id']) || !empty($settings['auto_registration']) || !empty($settings['membership']);

    return ($sets_up || ((string) ($fee['method'] ?? '') === 'Offline Payment')) ? 'refuse' : 'paid';
}

/**
 * Keeps, in the audit trail, that a submission wrote nothing to its address
 * and why: Edit Submitted Form shows it (pg_cf_address_limit_note()). No
 * address is stored.
 *
 * @param int    $form_id
 * @param string $reference_code
 * @param string $outcome hold or paid, pg_cf_address_limit_outcome()
 * @param int    $limit   submissions an address may send a day
 * @return void
 */
function pg_cf_address_limit_keep($form_id, $reference_code, $outcome, $limit)
{
    pg_audit('mail_held', 'submitted_form', (int) $form_id, array(), array('outcome' => (string) $outcome, 'limit' => (int) $limit), (string) $reference_code);
}

/**
 * The sentence of such a submission for staff, '' for any other. Pure.
 *
 * @param array|null $kept outcome and limit, as kept
 * @return string plain text
 */
function pg_cf_address_limit_sentence($kept)
{
    $outcome = is_array($kept) ? (string) ($kept['outcome'] ?? '') : '';
    $limit = is_array($kept) ? (int) ($kept['limit'] ?? 0) : 0;

    if ($outcome === 'hold') {
        return lang(array('string' => 'Held back: the e-mail address was already used {var:1} times that day, so nothing was sent to it and it was not subscribed or registered.', 'vars' => array($limit)));
    }

    if ($outcome === 'paid') {
        return lang(array('string' => 'Held back until the payment: the e-mail address was already used {var:1} times that day.', 'vars' => array($limit)));
    }

    return '';
}

/**
 * pg_cf_address_limit_sentence() of a stored submission.
 *
 * @param int    $form_id
 * @param string $reference_code the record's own; an id used again after a
 *                               delete names another submission
 * @return string plain text, '' for none
 */
function pg_cf_address_limit_note($form_id, $reference_code)
{
    if (((int) $form_id <= 0) || !pg_audit_ready()) {
        return '';
    }

    $json = db_value(
        "SELECT after_json FROM audit_log
        WHERE (entity_type = 'submitted_form') AND (entity_id = '" . (int) $form_id . "')
            AND (action = 'mail_held') AND (label = '" . e((string) $reference_code) . "')
        ORDER BY id DESC LIMIT 1");

    return pg_cf_address_limit_sentence(json_decode((string) $json, true));
}

/**
 * Whether a posted value is longer than the field's maximum length, counted
 * as the browser counts its maxlength: letters, not bytes, and a line break
 * once (a text area posts it as CRLF). Pure.
 *
 * @param mixed $value     the posted value; a list of choices is never too long
 * @param int   $maxlength form_fields.maxlength, 0 for no limit
 * @return bool
 */
function pg_cf_value_too_long($value, $maxlength)
{
    $maxlength = (int) $maxlength;

    if (($maxlength <= 0) || is_array($value)) {
        return false;
    }

    return mb_strlen(str_replace("\r\n", "\n", (string) $value), 'UTF-8') > $maxlength;
}

/**
 * The field as its length is checked on a form that opens an account for
 * its sender (auto-registration): an e-mail address holds at most the 100
 * characters of user.user_email, whatever longer or no limit the field has,
 * so no account is opened under a cut address. Any other field, and every
 * field of another form, comes back as it is. Pure.
 *
 * @param array $field             form_fields row: type, maxlength
 * @param mixed $auto_registration custom_form_pages.auto_registration
 * @return array
 */
function pg_cf_account_email_field($field, $auto_registration)
{
    if (((int) $auto_registration !== 1) || !isset($field['type']) || ($field['type'] !== 'email address')) {
        return $field;
    }

    $maxlength = (int) ($field['maxlength'] ?? 0);
    $field['maxlength'] = ($maxlength > 0) ? min($maxlength, 100) : 100;

    return $field;
}

/**
 * The error a text box, text area or e-mail address value gets when it is
 * longer than the field's maximum length, as HTML; null when it passes. A
 * rich text area is left out: its value is HTML, not the text that was
 * counted.
 *
 * @param array $field  form_fields row: type, wysiwyg, maxlength, label
 * @param mixed $value  the posted value
 * @return string|null
 */
function pg_cf_max_length_error($field, $value)
{
    $type = isset($field['type']) ? (string) $field['type'] : '';

    if (
        !in_array($type, array('text box', 'text area', 'email address'), true)
        || (($type === 'text area') && isset($field['wysiwyg']) && ($field['wysiwyg'] == 1))
        || !pg_cf_value_too_long($value, $field['maxlength'] ?? 0)
    ) {
        return null;
    }

    $label = isset($field['label']) ? (string) $field['label'] : '';
    if (function_exists('pg_tr_label')) $label = pg_tr_label($label);

    return lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array(h($label), (int) $field['maxlength'])));
}

/**
 * The error a value gets when it does not match the field's validation
 * pattern as a whole (pg_cf_field_pattern_regex()), as HTML: the field's own
 * message in the visitor's language, else a sentence naming the field; null
 * when it passes. An empty value, a list of choices, a field with no pattern
 * and a malformed pattern pass: a typo in a regex must not take the form
 * down for everybody.
 *
 * @param array $field  form_fields row: validation_regex, validation_message, label
 * @param mixed $value  the posted value
 * @return string|null
 */
function pg_cf_pattern_error($field, $value)
{
    $regex = isset($field['validation_regex']) ? (string) $field['validation_regex'] : '';

    if ((trim($regex) === '') || is_array($value) || ((string) $value === '')) {
        return null;
    }

    if (@preg_match(pg_cf_field_pattern_regex($regex), (string) $value) !== 0) {
        return null;
    }

    // The message the designer wrote is text; a liveform message is HTML.
    $message = isset($field['validation_message']) ? trim((string) $field['validation_message']) : '';

    if ($message !== '') {
        return h(function_exists('pg_tr_label') ? pg_tr_label($message) : $message);
    }

    $label = isset($field['label']) ? (string) $field['label'] : '';
    if (function_exists('pg_tr_label')) $label = pg_tr_label($label);

    return lang(array('string' => 'Please enter a valid value for {var:1}', 'vars' => h($label)));
}

/**
 * The file upload fields the form did not draw for this visitor: an office
 * use only field outside staff's edit mode, and a field the form dropped
 * (the SMS question it could not ask). A file posted for one anyway is no
 * answer, and the validation of what was drawn never saw it. Pure.
 *
 * @param array $fields          form_fields rows (id, type, office_use_only), keyed as read
 * @param bool  $office_use_only whether office use only fields were drawn
 * @param array $dropped         keys of $fields the form dropped
 * @return string[] field ids
 */
function pg_cf_undrawn_upload_ids(array $fields, $office_use_only, array $dropped)
{
    $ids = array();

    foreach ($fields as $key => $field) {
        if (($field['type'] ?? '') !== 'file upload') {
            continue;
        }

        if (isset($dropped[$key]) || (!$office_use_only && ((int) ($field['office_use_only'] ?? 0) === 1))) {
            $ids[] = (string) $field['id'];
        }
    }

    return $ids;
}

/**
 * Copies a custom form's uploaded file to where it is kept.
 *
 * Only a whole upload is copied: an error code (a file over
 * upload_max_filesize arrives with an empty tmp_name), an empty or missing
 * temporary file and a copy that fails (a full disk, a folder the web server
 * cannot write) answer false, and a partly written file is removed, so no
 * files row is written for a file that is not there.
 *
 * @param mixed  $upload one $_FILES entry
 * @param string $path   the full path to copy to
 * @return bool
 */
function pg_cf_place_upload($upload, $path)
{
    if (
        !is_array($upload)
        || !isset($upload['error'], $upload['tmp_name'])
        || is_array($upload['error'])
        || is_array($upload['tmp_name'])
        || ((int) $upload['error'] !== UPLOAD_ERR_OK)
        || ((string) $upload['tmp_name'] === '')
        || !is_file((string) $upload['tmp_name'])
    ) {
        return false;
    }

    if (@copy((string) $upload['tmp_name'], $path) && pg_photo_location_clean_file($path)) {
        return true;
    }

    if (is_file($path)) {
        @unlink($path);
    }

    return false;
}

/**
 * Takes back the files a custom form submission placed before one of its
 * uploads could not be copied: the files on disk and their files rows.
 *
 * @param array $placed list of array('id' => files.id, 'name' => files.name)
 */
function pg_cf_remove_placed_uploads($placed)
{
    foreach ($placed as $file) {
        if ((string) $file['name'] !== '') {
            @unlink(FILE_DIRECTORY_PATH . '/' . $file['name']);
        }

        if ((int) $file['id'] > 0) {
            db_q("DELETE FROM files WHERE id = ?", array((string) (int) $file['id']));
        }
    }
}

/**
 * Marks the controls set to offer articles as the visitor types
 * (`_cf.suggest_folder`, "Offer articles from"): a text or search box or a
 * text area the visitor sees gets data-pg-suggest, the address of
 * article_suggest.php narrowed to that folder, and autocomplete="off" so the
 * browser's own list does not cover the suggestions. Returns how many
 * controls were marked; marking twice changes nothing. Pure.
 *
 * @param array  $tree     a custom form widget tree, changed in place
 * @param string $endpoint the address of article_suggest.php
 * @return int
 */
function pg_cf_mark_article_suggest(array &$tree, $endpoint)
{
    $count = 0;
    $walk = function (array &$n) use (&$walk, &$count, $endpoint) {
        $tag = (isset($n['type']) && $n['type'] === 'semantic' && isset($n['props']['tag'])) ? strtolower((string) $n['props']['tag']) : '';
        if ($tag === 'input' || $tag === 'textarea') {
            $cf = (isset($n['props']['_cf']) && is_array($n['props']['_cf'])) ? $n['props']['_cf'] : array();
            $folder = (isset($cf['suggest_folder']) && is_scalar($cf['suggest_folder'])) ? (int) $cf['suggest_folder'] : 0;
            $attrs = _pg_cf_node_attrs($n);
            $type = ($tag === 'input') ? strtolower(isset($attrs['type']) ? (string) $attrs['type'] : 'text') : '';
            if ($folder > 0 && empty($cf['office_use_only']) && ($tag === 'textarea' || $type === 'text' || $type === 'search' || $type === '')) {
                // Asked in the page's language: its articles' translated
                // texts are searched and offered.
                $set = array('data-pg-suggest' => pg_tr_script_url($endpoint . '?folder=' . $folder), 'autocomplete' => 'off');
                $list = (isset($n['props']['_attrs']) && is_array($n['props']['_attrs'])) ? $n['props']['_attrs'] : array();
                foreach ($list as $i => $a) {
                    if (is_array($a) && isset($a['name']) && isset($set[strtolower((string) $a['name'])])) unset($list[$i]);
                }
                foreach ($set as $name => $value) $list[] = array('name' => $name, 'value' => $value);
                $n['props']['_attrs'] = array_values($list);
                $count++;
            }
        }
        if (!empty($n['children']) && is_array($n['children'])) {
            foreach ($n['children'] as &$child) {
                if (is_array($child)) $walk($child);
            }
            unset($child);
        }
    };
    $walk($tree);
    return $count;
}

/**
 * The script of the controls pg_cf_mark_article_suggest() marked: a pause in
 * typing asks article_suggest.php with what was typed (three characters or
 * more) and lists the articles it offers under the control, each opening in
 * a new tab so the form keeps what was typed. An answer that came late for
 * the text is dropped. Emitted once a page.
 *
 * @return string
 */
function pg_cf_article_suggest_script()
{
    static $emitted = false;
    if ($emitted) return '';
    $emitted = true;
    $label = json_encode(lang('These articles may answer your question:'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    return '<script>(function(){var L=' . $label . ';'
         . 'var bind=function(){Array.prototype.forEach.call(document.querySelectorAll("[data-pg-suggest]"),function(c){'
         . 'if(c.getAttribute("data-pg-suggest-bound"))return;c.setAttribute("data-pg-suggest-bound","1");'
         . 'var box=document.createElement("div");box.className="pg-cf-suggest mt-2";box.hidden=true;box.setAttribute("aria-live","polite");'
         . 'c.insertAdjacentElement("afterend",box);var timer=0,last="",seq=0;'
         . 'var draw=function(rows){box.textContent="";if(!rows.length){box.hidden=true;return;}'
         . 'var h=document.createElement("div");h.className="small text-body-secondary mb-1";h.textContent=L;box.appendChild(h);'
         . 'var list=document.createElement("div");list.className="list-group";'
         . 'rows.forEach(function(r){if(!r||typeof r.url!=="string"||r.url.charAt(0)!=="/")return;'
         . 'var a=document.createElement("a");a.className="list-group-item list-group-item-action";a.href=r.url;a.target="_blank";a.rel="noopener";'
         . 'var t=document.createElement("div");t.className="fw-semibold";t.textContent=String(r.title||"");a.appendChild(t);'
         . 'if(r.excerpt){var e=document.createElement("div");e.className="small text-body-secondary";e.textContent=String(r.excerpt);a.appendChild(e);}'
         . 'list.appendChild(a);});box.appendChild(list);box.hidden=!list.children.length;};'
         . 'var ask=function(){var q=c.value.trim();if(q===last)return;last=q;var n=++seq;'
         // Three letters, two in a script without blanks (pg_search_text_length()).
         . 'if(q.length+(q.match(/[\\u0E00-\\u0E7F\\u3041-\\u30FA\\u3400-\\u9FFF\\uAC00-\\uD7A3]/g)||[]).length<3){draw([]);return;}'
         . 'var x=new XMLHttpRequest();x.open("GET",c.getAttribute("data-pg-suggest")+"&q="+encodeURIComponent(q),true);'
         . 'x.onload=function(){if(n!==seq||x.status!==200)return;var d=null;try{d=JSON.parse(x.responseText);}catch(e){}'
         . 'draw(d&&Array.isArray(d.results)?d.results:[]);};x.send();};'
         . 'c.addEventListener("input",function(){clearTimeout(timer);timer=setTimeout(ask,350);});'
         . '});};'
         . 'if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",bind);else bind();})();</script>';
}

// ── A form that is a quiz ───────────────────────────────────────────────
//
// custom_form_pages.quiz makes the fields with form_fields.quiz_question
// questions; the share answered with their quiz_answer is forms.quiz_score.

/**
 * The score of a quiz form's answers, in percent: the questions answered
 * right of those the visitor was asked, 100 with no question. Pure.
 *
 * @param array $fields form_fields rows (id, type, multiple, quiz_question, quiz_answer, rules)
 * @param array $values the answers by field id, a list for several choices
 * @param array $hidden the fields the visitor was not shown, id => true
 *                      (pg_cf_shown_when_hidden())
 * @param array $options the choices by field id (pg_cf_quiz_options())
 * @return int
 */
function pg_cf_quiz_score($fields, $values, $hidden = array(), $options = array())
{
    $questions = 0;
    $right = 0;

    foreach ((array) $fields as $field) {
        if (!pg_cf_quiz_asks($field) || isset($hidden[$field['id']])) {
            continue;
        }

        $questions++;

        if (pg_cf_quiz_right(
            $field,
            isset($values[$field['id']]) ? $values[$field['id']] : '',
            isset($options[$field['id']]) ? $options[$field['id']] : array())) {
            $right++;
        }
    }

    return ($questions > 0) ? (int) round($right / $questions * 100) : 100;
}

/**
 * Whether a submission passed: the one rule for the result a quiz form
 * shows, what the form gives and the quiz a course lesson asks. A needed
 * score of 0 (no quiz, or no pass percentage) lets everybody pass. Pure.
 *
 * @param int|null $score the score of a completed submission, null for none
 * @param int      $need  the score needed, in percent
 * @return bool
 */
function pg_cf_quiz_passed($score, $need)
{
    if ((int) $need <= 0) {
        return true;
    }

    return ($score !== null) && ((int) $score >= (int) $need);
}

/**
 * Whether a contact comes from submissions of a form that gave nothing: it was
 * made by at least one, and each did not pass the quiz or waits for its fee.
 * Pure.
 *
 * @param array $makers the submissions that made the contact (quiz_score, and
 *                      waits when the fee is owed)
 * @param int   $need   the form's pass percentage, 0 for none
 * @return bool
 */
function pg_cf_quiz_only_failed($makers, $need)
{
    foreach ((array) $makers as $maker) {
        if (empty($maker['waits']) && pg_cf_quiz_passed($maker['quiz_score'], $need)) {
            return false;
        }
    }

    return (bool) $makers;
}

/**
 * Whether an e-mail address is a contact already, for an offer given to new
 * or to existing contacts. A contact that only failed or unpaid submissions of
 * the same form made does not count, so trying first changes nothing for the
 * submission that passes and is paid. The audit trail tells which submission made a
 * contact; without its line the contact counts.
 *
 * @param string $email_address
 * @param int    $page_id the form's page
 * @param int    $need    the form's pass percentage, 0 for none
 * @return bool
 */
function pg_cf_quiz_address_known($email_address, $page_id, $need)
{
    $contacts = (array) db_items("SELECT id FROM contacts WHERE " . pg_email_address_sql('email_address', $email_address));

    $paid = pg_form_payment_ready() && pg_schema_has('forms', 'gives_waiting');

    if ((((int) $need <= 0) && !$paid) || !pg_audit_ready()) {
        return (bool) $contacts;
    }

    // An unpaid submission keeps what it gives (pg_form_gives_keep()).
    $waits = $paid ? "((forms.paid_at = 0) AND (forms.gives_waiting IS NOT NULL))" : "0";

    foreach ($contacts as $contact) {
        // The contact is made within the request that stored the submission.
        $makers = (array) db_items(
            "SELECT forms.quiz_score, " . $waits . " AS waits FROM audit_log
            INNER JOIN forms ON (forms.contact_id = audit_log.entity_id)
                AND (audit_log.created_at BETWEEN forms.submitted_timestamp AND forms.submitted_timestamp + 60)
            WHERE (audit_log.entity_type = 'contact')
                AND (audit_log.entity_id = '" . (int) $contact['id'] . "')
                AND (audit_log.action = 'create')
                AND (audit_log.source = 'site')
                AND (forms.page_id = '" . (int) $page_id . "')
                AND (forms.complete = '1')");

        if (!pg_cf_quiz_only_failed($makers, $need)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether any field is a question with a correct answer
 * (pg_cf_quiz_asks()); without one every submission scores 100. Pure.
 *
 * @param array $fields form_fields rows (type, quiz_question, quiz_answer)
 * @return bool
 */
function pg_cf_quiz_has_question($fields)
{
    return (bool) array_filter((array) $fields, 'pg_cf_quiz_asks');
}

/**
 * Whether a field is a question that can be answered right: it is marked as
 * one, is no upload or signature and has a correct answer. Check boxes need
 * none: the right answer may be to leave them empty. Pure.
 *
 * @param array $field a form_fields row
 * @return bool
 */
function pg_cf_quiz_asks($field)
{
    if (((int) $field['quiz_question'] !== 1) || in_array($field['type'], array('file upload', 'signature', 'information'), true)) {
        return false;
    }

    return ($field['type'] === 'check box') || (trim((string) $field['quiz_answer']) !== '');
}

/**
 * Whether a question's answer is its correct one. The correct answer holds
 * one right answer a line: with several choices what is ticked is exactly
 * those lines, a ranking is in their order, any other question takes any
 * one of them. Pure.
 *
 * @param array $field a form_fields row
 * @param mixed $given the answer, or a list of them
 * @param array $options the field's choices: label and value
 * @return bool
 */
function pg_cf_quiz_right($field, $given, $options = array())
{
    $lines = pg_cf_quiz_answer_lines($field['quiz_answer']);
    $given = is_array($given) ? $given : array($given);

    if ((count($lines) > 1) && (pg_cf_field_kind($field)['is'] === 'ranking')) {
        $places = pg_cf_quiz_answer_lines(implode("\n", $given));

        if (count($places) !== count($lines)) {
            return false;
        }

        foreach ($lines as $place => $line) {
            if (!pg_cf_quiz_same($places[$place], $line)) {
                return false;
            }
        }

        return true;
    }

    $exact = pg_cf_quiz_takes_several($field);
    $met = array();

    foreach ($given as $value) {
        if (trim((string) $value) === '') {
            continue;
        }

        $found = false;

        foreach ($lines as $i => $line) {
            if (pg_cf_quiz_meets($field, $value, pg_cf_quiz_accepted($field, $line, $options))) {
                $met[$i] = true;
                $found = true;
            }
        }

        if ($exact && !$found) {
            return false;
        }
    }

    return $exact ? (count($met) === count($lines)) : (count($met) > 0);
}

/**
 * A correct answer's lines, one right answer each: spaces around a line and
 * empty lines are left out. Pure.
 *
 * @param string $text form_fields.quiz_answer
 * @return string[]
 */
function pg_cf_quiz_answer_lines($text)
{
    return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $text)), 'strlen'));
}

/**
 * The Correct Answer box as it is stored: one right answer a line, each in
 * the field type's stored form.
 *
 * @param string $text the posted text
 * @param string $type form_fields.type
 * @return string
 */
function pg_cf_quiz_answer_for_input($text, $type)
{
    $lines = array();

    foreach (pg_cf_quiz_answer_lines($text) as $line) {
        $lines[] = prepare_form_data_for_input($line, $type);
    }

    return implode("\n", $lines);
}

/**
 * A stored correct answer as the Correct Answer box shows it: each line the
 * way the site writes the field type. Not escaped.
 *
 * @param string $text form_fields.quiz_answer
 * @param string $type form_fields.type
 * @return string
 */
function pg_cf_quiz_answer_for_output($text, $type)
{
    $lines = array();

    foreach (pg_cf_quiz_answer_lines($text) as $line) {
        // The designer stores a date as it was typed.
        $lines[] = prepare_form_data_for_output(prepare_form_data_for_input($line, $type), $type, false);
    }

    return implode("\n", $lines);
}

/**
 * What is wrong with a correct answer that is longer than its column: a cut
 * one would be another answer, so it is refused instead. Pure.
 *
 * @param string $text the answer as it would be stored
 * @return string|null the message, null when it fits
 */
function pg_cf_quiz_answer_error($text)
{
    $length = mb_strlen((string) $text, 'UTF-8');

    if ($length <= 255) {
        return null;
    }

    return lang(array('string' => 'The right answers do not fit and are not saved: {var:1} characters, at most 255. Shorten them; a choice may be named by its value.', 'vars' => $length));
}

/**
 * The quiz columns a design's save writes for one field. A correct answer
 * that does not fit is not written, and the field is named to the person
 * saving (pg_cf_quiz_refused()).
 *
 * @param array $field the field a control draws (label, name, quiz_question, quiz_answer)
 * @param int   $id    form_fields.id, 0 for a new field
 * @return array question (0 or 1) and answer
 */
function pg_cf_quiz_save_values($field, $id)
{
    $answer = (string) ($field['quiz_answer'] ?? '');
    $stored = '';

    if (pg_cf_quiz_answer_error($answer) !== null) {
        pg_cf_quiz_refused((string) (($field['label'] ?? '') !== '' ? $field['label'] : ($field['name'] ?? '')));

        if ((int) $id > 0) {
            $stored = (string) db_value("SELECT quiz_answer FROM form_fields WHERE id = '" . (int) $id . "'");
        }
    }

    return pg_cf_quiz_kept(!empty($field['quiz_question']), $answer, $stored);
}

/**
 * The quiz columns of a field from the answer sent and the one stored: an
 * answer that does not fit leaves the stored one, and a field with none is
 * no question, as check boxes with no correct answer would be right when
 * left empty. Pure.
 *
 * @param bool   $question
 * @param string $answer the answer sent
 * @param string $stored the field's stored answer, '' for a new field
 * @return array question (0 or 1) and answer
 */
function pg_cf_quiz_kept($question, $answer, $stored)
{
    if (pg_cf_quiz_answer_error($answer) === null) {
        return array('question' => $question ? 1 : 0, 'answer' => (string) $answer);
    }

    return array('question' => ($question && (trim((string) $stored) !== '')) ? 1 : 0, 'answer' => (string) $stored);
}

/**
 * The fields whose correct answer this request's saves refused. A label adds
 * one; without one the list is returned and emptied.
 *
 * @param string|null $label
 * @return string[]
 */
function pg_cf_quiz_refused($label = null)
{
    static $labels = array();

    if ($label !== null) {
        $labels[$label] = $label;

        return array();
    }

    $refused = array_values($labels);
    $labels = array();

    return $refused;
}

// Whether a question's answer is a set of choices: check boxes, or a pick
// list that takes several.
function pg_cf_quiz_takes_several($field)
{
    return ($field['type'] === 'check box') || (($field['type'] === 'pick list') && !empty($field['multiple']));
}

/**
 * What answers one line of a correct answer: the line itself and the values
 * of the choices it names by their text or by a value they had. Pure.
 *
 * @param array  $field   a form_fields row
 * @param string $line    a line of its correct answer
 * @param array  $options the field's choices: label and value
 * @return string[]
 */
function pg_cf_quiz_accepted($field, $line, $options)
{
    // The designer stores a date as it was typed.
    $answer = prepare_form_data_for_input($line, $field['type']);

    // A choice sends its value; a correct answer that is no choice's value
    // is read as the text of one.
    $named = array();

    foreach ((array) $options as $option) {
        if (pg_cf_quiz_same($option['value'], $answer)) {
            return array($answer);
        }

        if (((string) $option['value'] !== '') && pg_cf_quiz_same($option['label'], $answer)) {
            $named[] = $option['value'];
        }
    }

    // The value an option had when the correct answer was written.
    foreach ($named ? array() : pg_cf_option_earlier($field) as $was => $is) {
        if (pg_cf_quiz_same($was, $answer)) {
            $named[] = $is;
        }
    }

    return array_merge(array($answer), $named);
}

/**
 * Whether one value of a visitor's answer is among the accepted ones. Pure.
 *
 * @param array    $field    a form_fields row
 * @param string   $value    one value of the answer
 * @param string[] $accepted pg_cf_quiz_accepted()
 * @return bool
 */
function pg_cf_quiz_meets($field, $value, $accepted)
{
    // A choice given before it was renamed is the choice of today.
    $value = pg_cf_option_today($field, $value);
    $said = array(prepare_form_data_for_input($value, $field['type']));

    // "Other" is stored with the text typed beside it: the option and the
    // text alone are the visitor's answer as well.
    $other_text = pg_cf_other_text($field, $value);

    if ($other_text !== null) {
        $said[] = pg_cf_field_other($field)['label'];

        if ($other_text !== '') {
            $said[] = $other_text;
        }
    }

    foreach ($said as $one) {
        foreach ($accepted as $answer) {
            if (pg_cf_quiz_same($one, $answer)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * The choices of a quiz's questions, for pg_cf_quiz_score().
 *
 * @param array $fields form_fields rows
 * @return array field id => rows of label and value
 */
function pg_cf_quiz_options($fields)
{
    $ids = array();

    foreach ((array) $fields as $field) {
        if (((int) $field['quiz_question'] === 1) && pg_cf_type_has_options($field['type'])) {
            $ids[] = (int) $field['id'];
        }
    }

    $options = array();

    if ($ids) {
        foreach ((array) db_items("SELECT form_field_id, label, value FROM form_field_options WHERE form_field_id IN (" . implode(', ', $ids) . ") ORDER BY sort_order, id") as $row) {
            $options[$row['form_field_id']][] = $row;
        }
    }

    return $options;
}

/**
 * Whether two answers are the same words: letter case and spaces aside,
 * numbers by value. The case is read by the default rules and by the
 * Turkish ones (I is a capital ı, İ a capital i), as the answer's language
 * is not known. Pure.
 *
 * @param string $a
 * @param string $b
 * @return bool
 */
function pg_cf_quiz_same($a, $b)
{
    $default = array();
    $turkish = array();

    foreach (array($a, $b) as $text) {
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $text));
        $default[] = str_replace("\u{0307}", '', mb_strtolower($text, 'UTF-8'));
        $turkish[] = mb_strtolower(strtr($text, array('I' => "\u{0131}", "\u{0130}" => 'i')), 'UTF-8');
    }

    return ($default[0] == $default[1]) || ($turkish[0] === $turkish[1]);
}

/**
 * A submission's stored answers as the site's post gives them, by field id:
 * one row a value, several a list, a file its id. With $mark_other a
 * chosen "Other" is its mark and a choice renamed since its value of today,
 * as the rules of other fields name them. Pure.
 *
 * @param array $fields     form_fields rows
 * @param array $rows       form_data rows (form_field_id, data, file_id)
 * @param bool  $mark_other
 * @return array
 */
function pg_cf_quiz_stored_values($fields, $rows, $mark_other = false)
{
    $by_id = array();

    foreach ((array) $fields as $field) {
        $by_id[(string) $field['id']] = $field;
    }

    $values = array();

    foreach ((array) $rows as $row) {
        $id = (string) $row['form_field_id'];

        if (!isset($by_id[$id])) {
            continue;
        }

        $value = ((int) $row['file_id'] > 0) ? (string) $row['file_id'] : (string) $row['data'];

        if ($mark_other && (pg_cf_other_text($by_id[$id], $value) !== null)) {
            $value = pg_cf_other_value();
        } elseif ($mark_other) {
            $value = pg_cf_option_today($by_id[$id], $value);
        }

        $values[$id][] = $value;
    }

    foreach ($values as $id => $list) {
        if (count($list) === 1) {
            $values[$id] = $list[0];
        }
    }

    return $values;
}

/**
 * Scores a submission from its stored answers and writes forms.quiz_score:
 * for a record completed outside the site's form (one saved for later and
 * finished on its page or in the panel, one the API completes). Does
 * nothing for a form that is no quiz.
 *
 * @param int $form_id forms.id
 * @return int|null the score written, null when there is none
 */
function pg_cf_quiz_rescore($form_id)
{
    $form_id = (int) $form_id;
    $page_id = (int) db_value(
        "SELECT forms.page_id FROM forms
        INNER JOIN custom_form_pages ON custom_form_pages.page_id = forms.page_id
        WHERE (forms.id = '" . $form_id . "') AND (custom_form_pages.quiz = '1')");

    if ($page_id === 0) {
        return null;
    }

    $fields = (array) db_items(
        "SELECT id, name, type, office_use_only, quiz_question, quiz_answer, multiple, "
            . (pg_schema_has('form_fields', 'rules') ? "rules" : "NULL AS rules") . "
        FROM form_fields
        WHERE (page_id = '" . $page_id . "') AND (type != 'information')
        ORDER BY sort_order");
    $rows = (array) db_items("SELECT form_field_id, data, file_id FROM form_data WHERE form_id = '" . $form_id . "' ORDER BY id");

    $score = pg_cf_quiz_score(
        $fields,
        pg_cf_quiz_stored_values($fields, $rows),
        pg_cf_shown_when_hidden(pg_cf_asked_fields($fields, $page_id), pg_cf_quiz_stored_values($fields, $rows, true)),
        pg_cf_quiz_options($fields));

    db_q("UPDATE forms SET quiz_score = ? WHERE id = ?", array((string) $score, (string) $form_id));

    return $score;
}
