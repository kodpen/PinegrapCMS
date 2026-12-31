<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The check and the write of a member's own profile: the contact fields, the
 * tax fields and the account's time zone. The My Account Profile form
 * (my_account_profile.php) and the storefront API both call them; each keeps
 * its own answer and its own log line.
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
 * The contact columns a profile holds besides the tax fields, in the form's
 * order. Pure.
 *
 * @return string[]
 */
function pg_member_profile_columns()
{
    return array(
        'salutation', 'first_name', 'last_name', 'suffix', 'company', 'title',
        'business_address_1', 'business_address_2', 'business_city', 'business_state',
        'business_zip_code', 'business_phone', 'business_fax', 'business_country',
        'home_phone', 'mobile_phone');
}

/**
 * Checks a profile and marks what is wrong on the form: the names that must
 * be there, the length of every text, the time zone.
 *
 * @param liveform   $liveform
 * @param array|null $controls the fields given (pg_sw_posted_controls()),
 *                             null for a form that names none
 * @return bool nothing was marked
 */
function pg_member_profile_check($liveform, $controls)
{
    pg_widget_load('account');

    // Every column written takes a single value. The timezone is left out: an
    // array is refused below as an invalid timezone.
    pg_liveform_single_values($liveform, array_merge(pg_member_profile_columns(), array('tax_number', 'tax_office')));
    pg_liveform_salutation_values($liveform, array('salutation'));

    if (pg_sw_posted_control($controls, 'first_name')) {
        $liveform->validate_required_field('first_name', lang('First Name is required.'));
    }

    if (pg_sw_posted_control($controls, 'last_name')) {
        $liveform->validate_required_field('last_name', lang('Last Name is required.'));
    }

    // A text longer than its column would lose its end in the database.
    pg_address_liveform_lengths($liveform, '', array(), pg_profile_text_fields());
    pg_address_liveform_lengths($liveform, 'business_');

    $timezone = $liveform->get_field_value('timezone');

    if (($timezone != '') && !in_array($timezone, get_timezones())) {
        $liveform->mark_error('timezone', lang('Sorry, that timezone is not valid.'));
    }

    return $liveform->check_form_errors() == false;
}

/**
 * Writes a checked profile to the account's contact, or to a new contact for
 * an account without one, and to the account.
 *
 * @param liveform   $liveform checked by pg_member_profile_check()
 * @param int        $user_id  whose profile it is
 * @param array|null $controls as in pg_member_profile_check()
 * @param string[]   $posted   the names a form without $controls sent
 * @return int the contact's id, 0 when the account is gone or a query failed
 */
function pg_member_profile_save($liveform, $user_id, $controls, $posted = array())
{
    pg_widget_load('account');
    $user_id = (int) $user_id;
    $result = db_q("SELECT user_contact, user_email FROM user WHERE user_id = ?", array((string) $user_id));
    $account = $result ? mysqli_fetch_assoc($result) : null;

    if (!is_array($account)) {
        return 0;
    }

    $contact_id = (int) $account['user_contact'];
    $user_email = (string) $account['user_email'];

    // Only the fields that were given are written, on a new contact too: the
    // others stay as they are, or empty.
    $columns = pg_my_account_profile_columns($controls, $posted);
    $values = array();

    foreach ($columns as $column) {
        if ($column !== 'timezone') {
            $values[$column] = (string) $liveform->get_field_value($column);
        }
    }

    $values += pg_my_account_profile_tax_columns($controls,
        $liveform->field_in_session('tax_number') || $liveform->field_in_session('tax_office'),
        array(
            'tax_number' => $liveform->get_field_value('tax_number'),
            'tax_office' => $liveform->get_field_value('tax_office')));
    $values['user'] = (string) $user_id;

    $result = db_q("SELECT id FROM contacts WHERE id = ?", array((string) $contact_id));

    if (!$result) {
        return 0;
    }

    if (mysqli_num_rows($result) > 0) {
        $before = pg_audit_fetch('contacts', $contact_id);

        if (!db_q("UPDATE contacts SET " . implode(' = ?, ', array_keys($values)) . " = ?, timestamp = UNIX_TIMESTAMP() WHERE id = ?",
            array_merge(array_values($values), array((string) $contact_id)))) {
            return 0;
        }

        pg_audit_site_record('update', 'contacts', $contact_id, $before);

        // The account's carts and coming bookings take the new details.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_details_moved.php');
        pg_contact_details_moved($contact_id, $before);
    } else {
        $contact_id = pg_member_profile_contact_create($user_email, $values);
    }

    if ($contact_id <= 0) {
        return 0;
    }

    $timezone = in_array('timezone', $columns, true);
    $result = db_q("UPDATE user SET user_contact = ?" . ($timezone ? ", timezone = ?" : "") . " WHERE user_id = ?",
        array_merge(array((string) $contact_id), $timezone ? array((string) $liveform->get_field_value('timezone')) : array(), array((string) $user_id)));

    return $result ? $contact_id : 0;
}

/**
 * The contact of an account that had none. It carries the account's address,
 * so the contact list and the campaigns know it, with the opt-in the address
 * already has: a refusal on any of its contacts wins, and the column's
 * default would opt it in unasked.
 *
 * @param string $user_email
 * @param array  $values column => value
 * @return int the contact's id, 0 when the insert failed
 */
function pg_member_profile_contact_create($user_email, array $values)
{
    pg_widget_load('account');
    $known = ($user_email !== '')
        ? db_item(
            "SELECT
                SUM(CASE WHEN " . pg_contact_refused_sql() . " THEN 1 ELSE 0 END) AS refused,
                SUM(CASE WHEN opt_in = '1' THEN 1 ELSE 0 END) AS opted_in
            FROM contacts
            WHERE " . pg_email_address_sql('email_address', $user_email))
        : array();
    $values = array('email_address' => $user_email)
        + pg_my_account_profile_new_contact_opt_in($known['refused'] ?? 0, $known['opted_in'] ?? 0)
        + $values
        + array_fill_keys(pg_member_profile_columns(), '');

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_number.php');
    $contact_id = pg_contact_insert(implode(' = ?, ', array_keys($values)) . " = ?, timestamp = UNIX_TIMESTAMP()",
        array_map('strval', array_values($values)));

    if ($contact_id === 0) {
        return 0;
    }

    pg_audit_site_record('create', 'contacts', $contact_id);
    pg_announce_contact_created($contact_id, $user_email);

    // Joined to the registration contact group when it exists and is not
    // filled by rules (pg_audience_hand_sql()), announcing the join.
    pg_audience_door_join($contact_id, (int) REGISTRATION_CONTACT_GROUP_ID);

    return $contact_id;
}
