<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_answer.php');

// Nothing is sold while the shop is switched off.
pg_shop_off_refuse();

validate_token_field();

// The billing information is checked with the settings of the page it was
// posted from (custom fields, custom billing form). An id that names no such
// page the visitor may open (unknown, empty or posted as an array) stops here,
// instead of marking the billing information complete without them.
if (pg_page_for_visitor($_POST['page_id'] ?? '', 'billing information', true) === null) {
    pg_page_not_found();
}

initialize_order();

$liveform = new liveform('billing_information');

$ghost = $_SESSION['software']['ghost'] ?? false;

$liveform->add_fields_to_session();

// The billing fields post one value each (the custom billing form's fields are checked by
// submit_custom_form()).
pg_liveform_single_values($liveform, array('billing_salutation', 'billing_first_name', 'billing_last_name', 'billing_company', 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state', 'billing_zip_code', 'billing_country', 'billing_phone_number', 'billing_fax_number', 'billing_email_address', 'custom_field_1', 'custom_field_2', 'opt_in', 'opt_in_displayed', 'opt_in_sms', 'opt_in_sms_shown', 'tax_exempt', 'tax_number', 'tax_office', 'po_number', 'referral_source', 'update_contact', 'update_contact_displayed', 'notes'));
pg_consent_checkout_staff_quiet($liveform);
pg_liveform_salutation_values($liveform, array('billing_salutation'));

// The form names this page and the next one by id, each one string. One posted as an array
// (page_id[]=) counts as empty, so every read of them below gets a string.
foreach (array('page_id', 'next_page_id') as $pg_post_field) {
    if (isset($_POST[$pg_post_field]) && !is_string($_POST[$pg_post_field])) {
        $_POST[$pg_post_field] = '';
    }
}

// Get page info.
$query =
    "SELECT
        custom_field_1_label,
        custom_field_1_required,
        custom_field_2_label,
        custom_field_2_required,
        form
    FROM billing_information_pages
    WHERE page_id = ?";
$result = db_q($query, array((string) ($_POST['page_id'] ?? ''))) or output_error('Query failed.');
// No row when the id names no billing page: no custom fields and no custom form then.
$row = mysqli_fetch_assoc($result) ?: array();

$custom_field_1_label = $row['custom_field_1_label'] ?? '';
$custom_field_1_required = $row['custom_field_1_required'] ?? '';
$custom_field_2_label = $row['custom_field_2_label'] ?? '';
$custom_field_2_required = $row['custom_field_2_required'] ?? '';
$form = $row['form'] ?? '';

// if there is a custom field 1 label and custom field 1 is required, then validate required field
if (($custom_field_1_label != '') && ($custom_field_1_required == 1)) {
    $liveform->validate_required_field('custom_field_1', lang(array('string' => '{var:1} is required.', 'vars' => h($custom_field_1_label))));
}

// if there is a custom field 2 label and custom field 2 is required, then validate required field
if (($custom_field_2_label != '') && ($custom_field_2_required == 1)) {
    $liveform->validate_required_field('custom_field_2', lang(array('string' => '{var:1} is required.', 'vars' => h($custom_field_2_label))));
}

$liveform->validate_required_field('billing_first_name', lang('First Name is required.'));
$liveform->validate_required_field('billing_last_name', lang('Last Name is required.'));
$liveform->validate_required_field('billing_address_1', lang('Address 1 is required.'));
$liveform->validate_required_field('billing_city', pg_address_required_error('city', $liveform->get('billing_country')));
$liveform->validate_required_field('billing_country', lang('Country is required.'));

// If a country has been selected and then determine if state and zip code are required.
if ($liveform->get('billing_country')) {

    // If there is a state in this system for the selected country, then require state.
    if (db(
        "SELECT states.id FROM states
        LEFT JOIN countries ON countries.id = states.country_id
        WHERE countries.code = '" . e($liveform->get('billing_country')) . "'
        LIMIT 1")
    ) {
        $liveform->validate_required_field('billing_state', pg_address_required_error('state', $liveform->get('billing_country')));
    }

    // If this country requires a zip code, then require it.
    if (
        db(
            "SELECT zip_code_required FROM countries
            WHERE code = '" . e($liveform->get('billing_country')) . "'")
    ) {
        $liveform->validate_required_field('billing_zip_code', pg_address_required_error('zip', $liveform->get('billing_country')));
    }
}

$liveform->validate_required_field('billing_phone_number', lang('Phone is required.'));
$liveform->validate_required_field('billing_email_address', lang('Email is required.'));

// if there is not already an error for the e-mail address field, validate e-mail address
if ($liveform->check_field_error('billing_email_address') == false) {
    if (validate_email_address($liveform->get_field_value('billing_email_address')) == false) {
        $liveform->mark_error('billing_email_address', lang('Email is invalid.'));
    }
}

// If a custom billing form is enabled, then submit form.
if ($form == 1) {

    submit_custom_form(array(
        'form' => $liveform,
        'page_id' => $_POST['page_id'],
        'page_type' => 'billing information',
        'form_type' => 'billing',
        'require' => true));
}

// get old address verified value from the database
$query = "SELECT billing_address_verified FROM orders WHERE id = ?";
$result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error('Query failed.');
$row = mysqli_fetch_assoc($result);

// The query above selects billing_address_verified, so that is the key to read.
$address_verified = isset($row['billing_address_verified']) ? $row['billing_address_verified'] : '';

// Verify address if address verification is enabled and it is a US address

require_once(dirname(__FILE__) . '/shipping.php');

$address_verified = verify_address(array(
    'liveform' => $liveform,
    'address_type' => 'billing',
    'old_address_verified' => $address_verified));

// if there was no opt-in field on previous screen or if the opt-in checkbox was checked
if (($liveform->get_field_value('opt_in_displayed') == 'false') || ($liveform->get_field_value('opt_in') == '1')) {
    $opt_in = 1;
    
// else this order is not opted in
} else {
    $opt_in = 0;
}

// if tax-exempt was checked
if ($liveform->get_field_value('tax_exempt')) {
    $tax_exempt = 1;
    
// else tax-exempt was not checked
} else {
    $tax_exempt = 0;
}

// An EU VAT id typed for a member state other than the site's is checked
// against VIES: a confirmed one sets the reverse charge, a refused one stops
// the form, and the order preview shows what was decided.
$tax_exempt = pg_vat_checkout_apply($liveform, $tax_exempt, $_SESSION['ecommerce']['order_id'] ?? 0, new liveform('order_preview'));

pg_referral_source_liveform_check($liveform, pg_referral_sources(), isset($_POST['referral_source']));

// A Turkish district is saved in its listed spelling.
pg_place_liveform_fix($liveform, 'billing_');

// A text longer than its column would lose its end in the database.
pg_address_liveform_lengths($liveform, 'billing_', array('tax_office', 'po_number'));

// A country or a state the form does not offer comes back to be chosen.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/address_places.php');
pg_address_liveform_places($liveform, 'billing_');

// add data to orders table
$query =
    "UPDATE orders
     SET
        billing_salutation = ?,
        billing_first_name = ?,
        billing_last_name = ?,
        billing_company = ?,
        billing_address_1 = ?,
        billing_address_2 = ?,
        billing_city = ?,
        billing_state = ?,
        billing_zip_code = ?,
        billing_country = ?,
        billing_address_verified = ?,
        billing_phone_number = ?,
        billing_fax_number = ?,
        billing_email_address = ?,
        custom_field_1 = ?,
        custom_field_2 = ?,
        opt_in = ?,
        tax_exempt = ?,
        po_number = ?,
        referral_source_code = ?,
        billing_complete = '0'
    WHERE id = ?";
$result = db_q($query, array((string) ($liveform->get_field_value('billing_salutation')), (string) ($liveform->get_field_value('billing_first_name')), (string) ($liveform->get_field_value('billing_last_name')), (string) ($liveform->get_field_value('billing_company')), (string) ($liveform->get_field_value('billing_address_1')), (string) ($liveform->get_field_value('billing_address_2')), (string) ($liveform->get_field_value('billing_city')), (string) ($liveform->get_field_value('billing_state')), (string) ($liveform->get_field_value('billing_zip_code')), (string) ($liveform->get_field_value('billing_country')), (string) $address_verified, (string) ($liveform->get_field_value('billing_phone_number')), (string) ($liveform->get_field_value('billing_fax_number') ?? ''), (string) ($liveform->get_field_value('billing_email_address')), (string) ($liveform->get_field_value('custom_field_1') ?? ''), (string) ($liveform->get_field_value('custom_field_2') ?? ''), (string) $opt_in, (string) $tax_exempt, (string) ($liveform->get_field_value('po_number')), (string) ($liveform->get_field_value('referral_source')), (string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error('Query failed.');

// The buyer's note, where the page has a control named `notes`. An empty one
// clears what this draft order held.
if ($liveform->field_in_session('notes')) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_note.php');
    pg_order_note_save($_SESSION['ecommerce']['order_id'] ?? 0, $liveform->get_field_value('notes'));
}

// if an error does not exist
if ($liveform->check_form_errors() == false) {

    // A guest has no user: 0, as the contact and order columns hold it.
    $user_id = 0;
    $contact_id = 0;

    // If the user is logged in and not ghosting, then use this user and contact.
    if (USER_LOGGED_IN and !$ghost) {
        $user_id = USER_ID;
        $contact_id = USER_CONTACT_ID;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_contact.php');
    $contact_taken = pg_checkout_contact_take((int) ($_SESSION['ecommerce']['order_id'] ?? 0), $user_id, $contact_id, true);
    $contact_id = $contact_taken['contact_id'];

    // a contact made above is traced once it is filled in, as a create
    pg_checkout_contact_write((int) ($_SESSION['ecommerce']['order_id'] ?? 0), $contact_id, $user_id, $contact_taken['made'], $opt_in, $ghost, $liveform, !$contact_taken['made']);

    // Announced only now: the row above was created empty and has just been
    // filled in, so a receiver that fetches the customer gets a real one.
    if ($contact_taken['made']) {
        pg_audit_site_record('create', 'contacts', (int) $contact_id);
    }

    pg_checkout_contact_announce($contact_id, $contact_taken['made'], true);

    // if visitor tracking is on, update geographic data for visitor, using billing information
    // (a bot, or a post without a page view first, has no visitor record)
    if ((VISITOR_TRACKING == true) && !empty($_SESSION['software']['visitor_id'])) {
        $query = "UPDATE visitors
                 SET
                    city = ?,
                    state = ?,
                    zip_code = ?,
                    country = ?,
                    stop_timestamp = UNIX_TIMESTAMP()
                 WHERE id = ?";
        $result = db_q($query, array((string) ($liveform->get_field_value('billing_city')), (string) ($liveform->get_field_value('billing_state')), (string) ($liveform->get_field_value('billing_zip_code')), (string) ($liveform->get_field_value('billing_country')), (string) $_SESSION['software']['visitor_id'])) or output_error('Query failed.');
    }

    // The next page this page has set. One that is not set, deleted or in
    // the Recycle Bin: the order preview page is found instead. None: the
    // billing details stay saved and the visitor comes back here with the
    // reason.
    $pg_next_page_id = pg_checkout_posted_next_page_id('billing_information', (int) $_POST['page_id'], $_POST['next_page_id'] ?? '');
    $pg_next_page_name = ($pg_next_page_id > 0) ? (string) get_page_name($pg_next_page_id) : '';
    if ($pg_next_page_name === '') {
        $liveform->mark_error('', pg_checkout_next_page_missing_message());
        $pg_back_page_name = (string) get_page_name($_POST['page_id'] ?? 0);
        if ($pg_back_page_name === '') output_error(pg_checkout_next_page_missing_message());
        header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . $pg_back_page_name);
        exit();
    }

    // remove liveform because software does not need it anymore
    $liveform->remove_form('billing_information');

    // send user to next form
    header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . $pg_next_page_name);
    
// else an error does exist
} else {
    // send user back to previous form
    header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . get_page_name($_POST['page_id']));
}