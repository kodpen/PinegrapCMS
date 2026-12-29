<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Visual Page Editor - the Affiliate Sign Up Form system widget (kind
 * 'affiliate_sign_up_form'): the classic "affiliate sign up form" page
 * drawn by the designer. A signed-in visitor applies to the affiliate
 * programme with their business address and the affiliate code they want.
 *
 * The widget posts to affiliate_sign_up_form.php with the classic page's
 * field names (first_name, last_name, address_1, address_2, city, state,
 * zip_code, country, phone_number, fax_number, email_address,
 * affiliate_name, affiliate_website, affiliate_code, terms_and_conditions,
 * submit, hidden current_page_id and next_page_id), so the handler's
 * checks, the contact it updates, its e-mails and its redirects stay what
 * they were. The handler asks for the terms check box when the page's
 * affiliate_sign_up_form_pages row names a terms page: a page of the
 * classic type keeps its own row, any other page gets one written from the
 * widget's settings when it is drawn.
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
 * The columns of the page's affiliate_sign_up_form_pages row the widget's
 * settings change. Only a key the widget has is written; a terms or next
 * page of 0 means "the page's own setting" and leaves the stored one.
 *
 * @param array|null $row the stored row, null when there is none
 * @param array      $cfg the widget's settings
 * @return array column => value, empty when nothing changes
 */
function pg_aff_page_row_changes($row, $cfg)
{
    $cfg = is_array($cfg) ? $cfg : array();
    $want = array();
    foreach (array('terms_page_id', 'next_page_id') as $k) {
        if (isset($cfg[$k]) && (int)$cfg[$k] > 0) $want[$k] = (int)$cfg[$k];
    }
    if (array_key_exists('submit_button_label', $cfg)) $want['submit_button_label'] = mb_substr(trim((string)$cfg['submit_button_label']), 0, 50);
    if (!is_array($row)) return $want;
    $changes = array();
    foreach ($want as $col => $value) {
        if (!isset($row[$col]) || (string)$row[$col] !== (string)$value) $changes[$col] = $value;
    }
    return $changes;
}

/**
 * The page affiliate_sign_up_form.php sends the applicant to and mails as
 * the confirmation: the one the posting page's affiliate_sign_up_form_pages
 * row names. The posted next_page_id is not trusted, as the handler draws
 * that page into the applicant's own e-mail without any access check.
 *
 * @param array|null $row the row of the posted current_page_id, null when there is none
 * @return int the page id, 0 for none
 */
function pg_aff_handler_next_page_id($row)
{
    if (!is_array($row) || !isset($row['next_page_id'])) return 0;
    $id = (int)$row['next_page_id'];
    return $id > 0 ? $id : 0;
}

/**
 * The form's starting values for a visitor who has not posted it: the
 * contact's business address, affiliate name and website, as the classic page
 * prefills them; the website box opens empty when there is none
 * (pg_aff_website_box()).
 *
 * @param array|null $contact contacts columns and affiliate_earned
 *                            (pg_aff_code_earned()), null without a contact
 * @return array control name => value
 */
function pg_aff_prefill($contact)
{
    $c = is_array($contact) ? $contact : array();
    $v = function ($k) use ($c) {
        return isset($c[$k]) ? (string)$c[$k] : '';
    };
    return array(
        'first_name'        => $v('first_name'),
        'last_name'         => $v('last_name'),
        'address_1'         => $v('business_address_1'),
        'address_2'         => $v('business_address_2'),
        'city'              => $v('business_city'),
        'state'             => $v('business_state'),
        'zip_code'          => $v('business_zip_code'),
        'country'           => $v('business_country'),
        'phone_number'      => $v('business_phone'),
        'fax_number'        => $v('business_fax'),
        'email_address'     => $v('email_address'),
        'affiliate_name'    => pg_aff_name_box($v('affiliate_name'), $v('company')),
        'affiliate_website' => pg_aff_website_box($v('website')),
        'affiliate_code'    => pg_aff_kept_code('', $v('affiliate_code'), $v('affiliate_approved'), !empty($c['affiliate_earned'])),
    );
}

/**
 * The value the Affiliate / Company Name box opens with: the affiliate name
 * the contact has, else its company. Pure.
 *
 * @param mixed $affiliate_name contacts.affiliate_name
 * @param mixed $company        contacts.company
 * @return string
 */
function pg_aff_name_box($affiliate_name, $company)
{
    return (trim((string) $affiliate_name) !== '') ? (string) $affiliate_name : (string) $company;
}

/**
 * The company the sign-up form writes beside the affiliate name: the posted
 * name, unless the contact is known under an affiliate name and has a
 * company of another name, which stays. The company takes what its column
 * holds (pg_contact_company_length()); one that is the first 50 characters of
 * the name, as a shorter column kept it, goes on following it.
 *
 * @param mixed $posted         the posted affiliate_name
 * @param mixed $affiliate_name contacts.affiliate_name before the save
 * @param mixed $company        contacts.company before the save
 * @return string
 */
function pg_aff_company($posted, $affiliate_name, $company)
{
    $affiliate_name = trim((string) $affiliate_name);
    $own_company = trim((string) $company);
    $follows = in_array($own_company, array($affiliate_name, trim(mb_substr($affiliate_name, 0, 50, 'UTF-8'))), true);

    return (($affiliate_name !== '') && ($own_company !== '') && !$follows) ? (string) $company : trim(mb_substr((string) $posted, 0, pg_contact_company_length(), 'UTF-8'));
}

/**
 * Marks the boxes of the sign-up form that hold more than their contacts
 * column: the session is not strict, and a postcode, an address or a website
 * without its end was stored as if it had been typed that way. A box that
 * carries an error keeps it.
 *
 * @param liveform $liveform
 * @return void
 */
function pg_aff_text_lengths($liveform)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/address_lengths.php');

    $country = (string) $liveform->get_field_value('country');
    $fields = array(
        'affiliate_name'    => array(100, lang('Affiliate/Company Name')),
        'affiliate_website' => array(255, lang('Affiliate Website')),
        'zip_code'          => pg_address_text_field('business_zip_code', $country),
    );

    foreach (array('address_1', 'address_2', 'city', 'state', 'phone_number', 'fax_number') as $name) {
        $fields[$name] = pg_address_text_field($name, $country);
    }

    foreach ($fields as $name => $field) {
        if (($liveform->check_field_error($name) == false) && pg_name_too_long($liveform->get_field_value($name), $field[0])) {
            $liveform->mark_error($name, lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array($field[1], $field[0]))));
        }
    }
}

/**
 * The value the website box opens with. The widget's box is a URL box
 * (type="url"), and a browser refuses to send a form whose URL box holds a
 * bare scheme: the classic page's "http://" placeholder, also kept by the
 * handler in a refused post, stopped an applicant with no website from
 * sending the form at all. A bare scheme opens empty; the handler stores an
 * empty box as no website, as it does "http://". Pure.
 *
 * @param mixed $value the stored website or the posted box
 * @return string
 */
function pg_aff_website_box($value)
{
    $value = (string)$value;
    return preg_match('~^\s*https?://\s*$~i', $value) ? '' : $value;
}

/**
 * Whether the program approves this application by itself: the setting is on
 * and the contact holds no affiliate code yet. A contact that has a code and
 * is not approved waits for the staff. Pure.
 *
 * @param bool  $automatic AFFILIATE_AUTOMATIC_APPROVAL
 * @param mixed $stored    contacts.affiliate_code, null without a contact
 * @return bool
 */
function pg_aff_approves_itself($automatic, $stored)
{
    return $automatic && (trim((string) $stored) === '');
}

/**
 * The mail the sign-up form sends after the applicant's confirmation:
 * 'welcome' when the program approves by itself, 'approval' (the staff's
 * request with the approval link) otherwise, '' for an affiliate approved
 * before the form was sent again: it is no new member and no request.
 * Pure.
 *
 * @param bool  $automatic    pg_aff_approves_itself()
 * @param mixed $was_approved contacts.affiliate_approved before the save
 * @return string
 */
function pg_aff_sign_up_mail($automatic, $was_approved)
{
    if ((int) $was_approved === 1) {
        return '';
    }

    return $automatic ? 'welcome' : 'approval';
}

/**
 * The affiliate code the sign-up form writes. An approved affiliate who
 * sends the form again (to change the address or the website) keeps the
 * code it has: its links, the group offer's key code and its commissions
 * carry that code, and a new one would leave them with no affiliate. So
 * does an affiliate who was switched off and applies again, when the code
 * has earned. An applicant who waits for approval may post another code; an
 * empty box keeps the stored one. A new applicant writes the posted code.
 * Pure.
 *
 * @param mixed $posted   the posted affiliate_code
 * @param mixed $stored   contacts.affiliate_code, null without a contact
 * @param mixed $approved contacts.affiliate_approved
 * @param bool  $earned   pg_aff_code_earned() of the stored code
 * @return string
 */
function pg_aff_kept_code($posted, $stored, $approved, $earned = false)
{
    $stored_code = trim((string) $stored);

    if (pg_aff_code_is_kept($stored, $approved, $earned) || (($stored_code !== '') && (trim((string) $posted) === ''))) {
        return $stored_code;
    }

    return (string) $posted;
}

/**
 * Whether the contact's affiliate application waits for the staff: it has an
 * affiliate name and a code and is not approved. A code that has earned
 * belongs to an affiliate who was switched off, not to an applicant. Pure.
 *
 * @param array|null $contact contacts columns and affiliate_earned
 *                            (pg_aff_code_earned()), null without a contact
 * @return bool
 */
function pg_aff_is_waiting($contact)
{
    return is_array($contact)
        && (trim((string) ($contact['affiliate_name'] ?? '')) !== '')
        && (trim((string) ($contact['affiliate_code'] ?? '')) !== '')
        && ((int) ($contact['affiliate_approved'] ?? 0) !== 1)
        && empty($contact['affiliate_earned']);
}

// What the form says above itself to an applicant who waits for approval.
function pg_aff_waiting_notice()
{
    return lang('We received your application. We will write to you when it is approved.');
}

/**
 * Whether a sent form holds the application the contact already has, box by
 * box: such a send asks the staff nothing new. Pure.
 *
 * @param array|null $contact contacts columns before the save
 * @param array      $posted  control name => posted value
 * @return bool
 */
function pg_aff_same_application($contact, $posted)
{
    if (!is_array($contact)) {
        return false;
    }

    foreach (pg_aff_prefill($contact) as $name => $value) {
        $sent = (string) ($posted[$name] ?? '');

        if ($name === 'affiliate_website') {
            $sent = pg_aff_website_box($sent);
        }

        if (trim($value) !== trim($sent)) {
            return false;
        }
    }

    return true;
}

/**
 * Whether the sign-up form keeps the stored code (pg_aff_kept_code()): an
 * approved affiliate with a code, or a code that has earned. A kept code is not checked again for its
 * length, shape or owner: one stored before those checks, or typed by staff
 * on the contact screen, would refuse every later send, and the affiliate
 * could never change the address. Pure.
 *
 * @param mixed $stored   contacts.affiliate_code, null without a contact
 * @param mixed $approved contacts.affiliate_approved
 * @param bool  $earned   pg_aff_code_earned() of the stored code
 * @return bool
 */
function pg_aff_code_is_kept($stored, $approved, $earned = false)
{
    return (((int) $approved === 1) || $earned) && (trim((string) $stored) !== '');
}

/**
 * Whether a commission or a recurring commission profile names the code. It
 * is the only thing that ties them to their affiliate, so such a code stays
 * with its contact.
 *
 * @param mixed $code contacts.affiliate_code
 * @return bool
 */
function pg_aff_code_earned($code)
{
    $code = trim((string) $code);

    if ($code === '') {
        return false;
    }

    foreach (array('commissions', 'recurring_commission_profiles') as $table) {
        $result = db_q("SELECT id FROM " . $table . " WHERE affiliate_code = ? LIMIT 1", array($code)) or output_error('Query failed.');

        if (mysqli_num_rows($result) > 0) {
            return true;
        }
    }

    return false;
}

/**
 * Where the sign-in a signed-out post is sent to brings the visitor back:
 * the page the form was posted from, else the request (the classic screen).
 * Before, a designed page's post whose sign-in had ended came back to the
 * classic screen instead of the page. Pure.
 *
 * @param string      $path      PATH
 * @param string|null $page_name the posting page's name, '' or null for none
 * @param string      $request   the request's address
 * @return string
 */
function pg_aff_sign_in_send_to($path, $page_name, $request)
{
    $page_name = (string) $page_name;

    return ($page_name !== '') ? (string) $path . encode_url_path($page_name) : (string) $request;
}

/**
 * Why the sign-up form refuses a posted affiliate code, '' when it may be
 * stored (an empty code is the required check's). 'too_long' past 50
 * characters: the group offer's key code (key_codes.code) holds 50, and a
 * code cut there leaves the affiliate's link and typed code finding no
 * offer. 'reserved' for the shape of a referral code
 * (pg_referral_code_shaped()): its commissions would read as referral rows,
 * left out of the Commissions screen's totals and closed to their edit.
 * Pure.
 *
 * @param mixed $code the posted affiliate_code, trimmed
 * @return string '', 'too_long' or 'reserved'
 */
function pg_aff_code_refusal($code)
{
    $code = (string) $code;

    if (mb_strlen($code, 'UTF-8') > 50) {
        return 'too_long';
    }

    if (pg_referral_code_shaped($code)) {
        return 'reserved';
    }

    return '';
}

/**
 * The widget's visibility flags.
 *
 * @param bool $terms     the page names a terms page
 * @param bool $signed_in the visitor is signed in
 * @return array
 */
function pg_aff_flags($terms, $signed_in = true)
{
    $aff_flags = array(
        'has_terms'     => (bool)$terms,
        'no_terms'      => !$terms,
        'is_signed_in'  => (bool)$signed_in,
        'is_signed_out' => !$signed_in,
    );
    return $aff_flags;
}

/**
 * A tree designed before the widget had a signed-out part gets one, so a
 * signed-out visitor sees the message and the sign-in link instead of the
 * form's bare labels. The children of the node holding the submit button
 * go, after its leading headings, into a group shown to a signed-in
 * visitor, and the signed-out part follows it (the starter's shape). With
 * no submit button the part is added at the end of the tree. A tree that
 * already has a node shown to a signed-out visitor is returned as it is.
 * Pure.
 *
 * @param array $tree the widget's tree
 * @return array
 */
function pg_aff_fit_signed_out($tree)
{
    if (!is_array($tree)) return $tree;
    if (_pg_aff_tree_has_flag($tree, 'is_signed_out')) return $tree;
    $signed_out = array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => 'text-center', 'customName' => 'Signed Out',
        '_bindings' => array('eo_visible_if' => 'is_signed_out')), 'children' => array(
        array('type' => 'content', 'props' => array('contentType' => 'paragraph', 'text' => lang('You must be logged in to view this page.'),
            'cssClass' => 'text-muted mb-3', '_bindings' => array('text' => '__not_logged_in')), 'children' => array()),
        array('type' => 'content', 'props' => array('contentType' => 'link', 'text' => lang('Log In'), 'href' => '#',
            'cssClass' => 'btn btn-primary', '_bindings' => array('href' => '__login_url')), 'children' => array()),
    ));
    if (!_pg_aff_fit_submit_parent($tree, $signed_out)) {
        if (!isset($tree['children']) || !is_array($tree['children'])) $tree['children'] = array();
        $tree['children'][] = $signed_out;
    }
    return $tree;
}

// Whether a node of the tree is shown only under the flag $flag.
function _pg_aff_tree_has_flag($node, $flag)
{
    if (!is_array($node)) return false;
    if (isset($node['props']['_bindings']['eo_visible_if']) && $node['props']['_bindings']['eo_visible_if'] === $flag) return true;
    if (empty($node['children']) || !is_array($node['children'])) return false;
    foreach ($node['children'] as $child) {
        if (_pg_aff_tree_has_flag($child, $flag)) return true;
    }
    return false;
}

// Find the node whose direct child is the submit button and split its
// children as pg_aff_fit_signed_out() describes; false when there is none.
function _pg_aff_fit_submit_parent(&$node, $signed_out)
{
    if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) return false;
    foreach ($node['children'] as $child) {
        if (_pg_member_control_name($child) !== 'submit') continue;
        $lead = array();
        $rest = $node['children'];
        while ($rest && is_array($rest[0]) && isset($rest[0]['props']['contentType']) && $rest[0]['props']['contentType'] === 'heading') {
            $lead[] = array_shift($rest);
        }
        $form = array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => '', 'customName' => 'Affiliate Form',
            '_bindings' => array('eo_visible_if' => 'is_signed_in')), 'children' => $rest);
        $node['children'] = array_merge($lead, array($form, $signed_out));
        return true;
    }
    foreach ($node['children'] as &$c) {
        if (_pg_aff_fit_submit_parent($c, $signed_out)) return true;
    }
    unset($c);
    return false;
}

// The page's affiliate_sign_up_form_pages row, made when missing and
// brought in line with the widget's settings; returned as it now stands.
function _pg_aff_page_settings($page_id, $cfg, $write)
{
    $page_id = (int)$page_id;
    if ($page_id <= 0) return array();
    $row = db_item("SELECT * FROM affiliate_sign_up_form_pages WHERE page_id = '" . $page_id . "'");
    if (!$write) return is_array($row) ? $row : array();
    if (!is_array($row)) {
        db("INSERT IGNORE INTO affiliate_sign_up_form_pages (page_id) VALUES ('" . $page_id . "')");
        $row = db_item("SELECT * FROM affiliate_sign_up_form_pages WHERE page_id = '" . $page_id . "'");
        if (!is_array($row)) return array();
    }
    foreach (array('terms_page_id', 'next_page_id') as $k) {
        // A page that is gone is not stored.
        if (!empty($cfg[$k]) && !(int)db_value("SELECT page_id FROM page WHERE page_id = '" . (int)$cfg[$k] . "' LIMIT 1")) unset($cfg[$k]);
    }
    $changes = pg_aff_page_row_changes($row, $cfg);
    if ($changes) {
        $set = array();
        foreach ($changes as $col => $value) {
            $set[] = $col . " = '" . e((string)$value) . "'";
            $row[$col] = $value;
        }
        db("UPDATE affiliate_sign_up_form_pages SET " . implode(', ', $set) . " WHERE page_id = '" . $page_id . "'");
    }
    return $row;
}

// ============================================================================
// affiliate_sign_up_form
// ============================================================================

// Render an 'affiliate_sign_up_form' system widget.
//
// Controls by name (the classic page's): first_name, last_name, address_1,
// address_2, city, country (a <select> the server fills), state (a text
// box and a pick list, the page's script shows the one the country uses),
// zip_code, phone_number, fax_number, email_address, affiliate_name,
// affiliate_website, affiliate_code, terms_and_conditions (dropped without
// a terms page) and the submit button.
// Tokens: ^^__submit_button_label^^, ^^__terms_url^^.
// For a visitor who is not signed in: ^^__login_url^^ (back to this page
// once signed in), ^^__not_logged_in^^; the controls go.
// Flags: pg_aff_flags(). Errors: liveform 'affiliate_sign_up_form'.
// cfg: terms_page_id, submit_button_label, next_page_id, confirmation_message
// (shown on this page once the application is sent, when no next page is
// set; the handler reads it through pg_widget_id), login_page_id,
// not_logged_in_message.
function _render_system_widget_affiliate_sign_up_form($tree_json, $widget_id, $cfg = array(), $mode = 'preview')
{
    pg_widget_load('account');
    pg_widget_load('shipping_address');
    $widget_id = (int)$widget_id;
    if ($tree_json === '' || $tree_json === null) return '';
    if (!is_array($cfg)) $cfg = array();
    $tree = json_decode($tree_json, true);
    if (!is_array($tree)) return '';
    // The visitor's own address and a refused post's values.
    if (function_exists('pg_page_cache_personal')) pg_page_cache_personal('account');

    $page_id = _pg_sa_page_id();
    $row = _pg_aff_page_settings($page_id, $cfg, pg_preview_as_page_row_write($mode));
    $settings = array_merge($row, pg_aff_page_row_changes(null, $cfg));
    $terms_name = !empty($settings['terms_page_id']) ? (string)get_page_name((int)$settings['terms_page_id']) : '';
    $terms_url = ($terms_name !== '') ? (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . encode_url_path($terms_name) : '';
    $label = trim((string)($settings['submit_button_label'] ?? ''));
    if ($label === '') $label = lang('Sign Up');

    // A tree designed before the signed-out part gets it.
    $tree = pg_aff_fit_signed_out($tree);
    // A signed-out visitor is asked to sign in before the form is shown, as
    // on a page of the classic type, and comes back here: a form filled in
    // first would be lost at sign-in, as affiliate_sign_up_form.php sends a
    // signed-out post to sign in and then to the classic screen.
    if ($mode !== 'edit' && !_pg_acct_signed_in()) {
        return _pg_acct_render_signed_out($tree, $cfg, pg_aff_flags(false, false), array('__terms_url', '__submit_button_label'),
            'affiliate_sign_up_form', function_exists('get_request_uri') ? (string)get_request_uri() : '');
    }

    $lf = new liveform('affiliate_sign_up_form');
    // The Preview's case "Error": as after a submission with a required
    // field left empty.
    pg_preview_as_form_error($lf, 'affiliate_sign_up_form');
    // Sent without a next page: the handler came back here with the
    // confirmation notice. The design stays; its controls, the terms link
    // and the form go, as on the other sign-up widgets' confirmation.
    if ($mode !== 'edit' && (string)$lf->get_field_value('screen') === 'confirm') {
        _pg_member_drop_all_controls($tree);
        _eo_apply_visibility_bindings($tree, pg_aff_flags(false));
        _pg_member_drop_empty_links($tree, array('__terms_url' => ''));
        pg_cf_link_labels($tree);
        _pg_inject_messages_node($tree, 'affiliate_sign_up_form');
        $split = _split_widget_tree($tree);
        $rendered = str_replace('<!--pg-loop-slot-->', '', trim(_render_tree_node($split['static_tree'], 0, 0)));
        $lf->remove();
        return _pg_member_apply_tokens($rendered, array('__submit_button_label' => '', '__terms_url' => ''));
    }
    $names = array_keys(pg_aff_prefill(null));
    // The viewer's own contact: nobody's in an e-mail body or for a
    // signed-out visitor (a Preview's included), the sample account's in
    // a Preview, else the account of the session's user id. The session's
    // username is a copy taken at sign-in that a rename leaves stale.
    $contact = null;
    if ($mode !== 'background' && _pg_acct_signed_in()) {
        if (pg_preview_as_viewer()['sample']) {
            $contact = pg_preview_as_sample_account()['contact'];
        } elseif (($user_id = pg_session_user_id(isset($_SESSION) ? $_SESSION : null)) > 0) {
            $contact = db_item("SELECT contacts.* FROM user LEFT JOIN contacts ON contacts.id = user.user_contact
                WHERE user.user_id = '" . (int)$user_id . "'");
        }
    }
    if (is_array($contact)) {
        $contact['affiliate_earned'] = pg_aff_code_earned($contact['affiliate_code'] ?? '');
    }
    // An application that waits is told so, and its button changes it.
    $waiting = pg_aff_is_waiting($contact);
    if ($waiting) {
        $label = lang('Update application');
        if (!$lf->check_form_errors()) $lf->add_notice(pg_aff_waiting_notice());
    }
    if (!$lf->field_in_session('submit')) {
        $values = pg_aff_prefill($contact);
    } else {
        $values = array();
        foreach ($names as $n) $values[$n] = (string)$lf->get_field_value($n);
    }
    if ($values['country'] === '') $values['country'] = _pg_acct_default_country();
    $values['affiliate_website'] = pg_aff_website_box($values['affiliate_website']);

    $aff_flags = pg_aff_flags($terms_url !== '');
    _eo_apply_visibility_bindings($tree, $aff_flags);
    _pg_member_drop_empty_links($tree, array('__terms_url' => $terms_url));
    if ($terms_url === '') {
        _pg_member_drop_control($tree, 'terms_and_conditions');
    } else {
        _pg_member_fill_control($tree, 'terms_and_conditions', '1', (string)$lf->get_field_value('terms_and_conditions') !== '');
        _pg_member_edit_control($tree, 'terms_and_conditions', function (&$node) { _pg_member_set_attr($node, 'required', ''); });
    }

    $states = array();
    foreach (pg_state_rows() as $s) {
        $states[(string)$s['country_code']][] = array((string)$s['code'], (string)$s['name']);
    }
    $zip = array();
    foreach ((array)db_items("SELECT code FROM countries WHERE zip_code_required = 1") as $c) $zip[] = (string)$c['code'];
    $fill = $values;
    unset($fill['state']);
    pg_sa_address_labels($tree, '', $values['country']);
    _pg_acct_fill_values($tree, $fill, array('country' => _pg_acct_country_options()));
    _pg_sa_state_controls($tree, $values['state'], isset($states[$values['country']]) ? $states[$values['country']] : array());
    _pg_sa_zip_control($tree, in_array((string)$values['country'], $zip, true));
    _pg_member_edit_control($tree, 'submit', function (&$node) use ($label) {
        _pg_member_set_attr($node, 'value', $label);
    });
    pg_cf_link_labels($tree);
    _pg_inject_messages_node($tree, 'affiliate_sign_up_form');

    $split = _split_widget_tree($tree);
    $rendered = str_replace('<!--pg-loop-slot-->', '', trim(_render_tree_node($split['static_tree'], 0, 0)));
    $lf->remove();
    $form_id = 'pg-aff-form-w' . $widget_id;
    $rendered = _pg_member_form_wrap($rendered . pg_sa_state_script($form_id, $states, $zip) . pg_ship_to_district_script(), _pg_acct_software_path() . '/affiliate_sign_up_form.php', array(
        'current_page_id' => $page_id,
        'next_page_id'    => (int)($settings['next_page_id'] ?? 0),
        // Which widget drew the form: its confirmation message, when there
        // is no next page.
        'pg_widget_id'    => $widget_id,
    ), 'pg-affiliate-sign-up-form');
    $rendered = preg_replace('/^<form /', '<form id="' . h($form_id) . '" ', $rendered, 1);
    return _pg_member_apply_tokens($rendered, array(
        '__submit_button_label' => h($label),
        '__terms_url'           => h($terms_url),
    ));
}
