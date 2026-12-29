<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The contact a checkout's order goes to, for submit_order.php,
 * express_order.php and billing_information.php: which one it is, and what the
 * billing block writes on it.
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
 * Takes the contact of an order: the buyer's own, else the one the order has
 * unless it is a user's, else a new one. It joins the Orders contact group and
 * the order keeps it.
 *
 * @param int        $order_id
 * @param int|string $user_id        the signed-in buyer, '' for a guest
 * @param int|string $contact_id     the buyer's own contact, '' for none known
 * @param bool       $billing_whole  the billing block is complete: the order is marked so, and the
 *                                   caller traces a new contact itself once it is filled in
 * @return array  contact_id, made (whether the contact is new)
 */
function pg_checkout_contact_take($order_id, $user_id, $contact_id, $billing_whole)
{
    $made = false;

    // If a contact has not been found, then look for one in order.
    if (!$contact_id) {

        // get contact id for this order
        $query = "SELECT contact_id FROM orders WHERE id = ?";
        $result = db_q($query, array((string) $order_id)) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);
        $contact_id = $row['contact_id'];

        // check to see if this contact is connected to a user
        $query = "SELECT user_id FROM user WHERE user_contact = ?";
        $result = db_q($query, array((string) $contact_id)) or output_error('Query failed.');

        // if the contact is connected to a user, then the contact should not be used
        if (mysqli_num_rows($result) > 0) {
            $contact_id = 0;
        }
    }

    // If a contact id has been found, then check to make sure contact still exists.
    if ($contact_id) {
        $contact_id = db("SELECT id FROM contacts WHERE id = '" . e($contact_id) . "'");
    }

    // If we could not find a contact, then create one.
    if (!$contact_id) {
        // The contact starts opted out: an answer of the e-mail box is
        // written below. description is NOT NULL with no default, so it is named.
        $query =
            "INSERT INTO contacts
            SET
                description = '',
                " . pg_contact_opt_in_sql(false, true, 0) . ",
                user = ?,
                timestamp = UNIX_TIMESTAMP()";
        $result = db_q($query, array((string) $user_id)) or output_error('Query failed.');
        $contact_id = mysqli_insert_id(db::$con);
        $made = true;

        if (!$billing_whole) {
            pg_audit_site_record('create', 'contacts', (int) $contact_id);
        }

        // if user is logged in, connect new contact record to user record
        if ($user_id) {
            $query = "UPDATE user SET user_contact = ? WHERE user_id = ?";
            $result = db_q($query, array((string) $contact_id, (string) $user_id)) or output_error('Query failed.');
        }
    }

    // add contact to the Orders contact group (unless already in it or the group
    // is filled by rules) and announce the join
    pg_audience_door_join($contact_id, pg_audience_orders_group_id());

    // add user id and contact id to order record in database
    $query = "UPDATE orders
             SET
                user_id = ?,
                contact_id = ?" . ($billing_whole ? ",
                billing_complete = '1'" : '') . "
             WHERE id = ?";
    $result = db_q($query, array((string) $user_id, (string) $contact_id, (string) (int) $order_id)) or output_error('Query failed.');

    return array('contact_id' => $contact_id, 'made' => $made);
}

/**
 * Whether a contact card names nobody yet: no name, company, e-mail address or
 * place. A phone, a tax number or a consent alone, which a refused submit may
 * have left, names nobody. Pure.
 *
 * @param array $card  the contacts row
 * @return bool
 */
function pg_checkout_card_names_nobody(array $card)
{
    foreach (array('first_name', 'last_name', 'company', 'email_address', 'business_address_1', 'business_address_2', 'business_city', 'business_state', 'business_zip_code', 'business_country') as $column) {
        if (trim((string) ($card[$column] ?? '')) !== '') {
            return false;
        }
    }

    return true;
}

/**
 * The postcode a contact keeps of an order's. contacts.business_zip_code
 * holds as many characters as an order once it is widened
 * (pg_contact_postcode_length()). Where it is shorter, a longer one goes in
 * without its spaces, and one that is still longer stays out, as a part of a
 * postcode is another one and the next checkout would be filled with it.
 *
 * @param mixed $postcode
 * @return string
 */
function pg_checkout_contact_postcode($postcode)
{
    $postcode = trim((string) $postcode);
    $length = pg_contact_postcode_length();

    if (mb_strlen($postcode, 'UTF-8') <= $length) {
        return $postcode;
    }

    $postcode = (string) preg_replace('/\s+/u', '', $postcode);

    return (mb_strlen($postcode, 'UTF-8') > $length) ? '' : $postcode;
}

/**
 * Writes the billing block of the checkout's form on the contact, or only what
 * an empty card takes when the buyer does not want it updated; the marketing
 * answers either way. A signed-in buyer's card that names nobody takes the
 * block too when the form had no box to ask it and no error, but keeps the phone, the fax,
 * the tax number and the lead source it has.
 *
 * @param int        $order_id
 * @param int|string $contact_id
 * @param int|string $user_id   the signed-in buyer, '' for a guest
 * @param bool       $made      pg_checkout_contact_take(): the contact is new
 * @param int|string $opt_in    the answer of the e-mail box
 * @param bool       $ghost     a member of staff shops for somebody
 * @param liveform   $liveform
 * @param bool       $traced    whether the change is written to the audit trail here
 * @return array|null  pg_checkout_opt_in(), null when the contact does not take the block
 */
function pg_checkout_contact_write($order_id, $contact_id, $user_id, $made, $opt_in, $ghost, $liveform, $traced)
{
    // The caller names a buyer who is signed in and not one staff shop for.
    $signed_in = ((int) $user_id > 0) && !$ghost;

    // If the user is logged in and not ghosting and the user selected that he/she
    // does not want his/her contact info updated with billing info,
    // then remember that in the session, so if the user comes back
    // to the billing information screen the check box will be unchecked.
    if ($signed_in && !$liveform->get_field_value('update_contact')) {
        $_SESSION['software']['update_contact'] = false;
    } else {
        unset($_SESSION['software']['update_contact']);
    }

    // The order keeps the number typed for it, whatever the card below keeps.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_number.php');
    pg_order_tax_save_typed((int) $order_id, $liveform);

    $card = array();

    if ($signed_in && ((string) $liveform->get_field_value('update_contact_displayed') === 'false') && !$liveform->check_form_errors()) {
        $card = (array) db_item("SELECT * FROM contacts WHERE id = '" . (int) $contact_id . "'");
    }

    $names_nobody = $card && pg_checkout_card_names_nobody($card);

    // If the user is not logged in or is ghosting or if the user is logged in and wants
    // his/her contact info updated with billing info, then update contact.
    if (!$signed_in or ((isset($_SESSION['software']['update_contact']) ? $_SESSION['software']['update_contact'] : null) !== false) or $names_nobody) {

        $sql_fax = '';

        // If a fax field appeared on the form, then update fax number for contact.
        // We don't want to clear the contact's fax number if there was no fax field.
        if ($liveform->field_in_session('billing_fax_number') && !($names_nobody && (trim((string) $card['business_fax']) !== ''))) {
            $sql_fax = "business_fax = '" . e($liveform->get('billing_fax_number')) . "',";
        }

        // Identity / tax number and tax office for the invoice, only
        // when the form had them: a layout without them must not
        // clear what the contact already carries.
        $sql_tax = '';
        if (!$names_nobody && ($liveform->field_in_session('tax_number') || $liveform->field_in_session('tax_office'))) {
            $sql_tax = "tax_number = '" . e(trim((string) $liveform->get_field_value('tax_number'))) . "', "
                     . "tax_office = '" . e(trim((string) $liveform->get_field_value('tax_office'))) . "',";
        }

        $phone = $liveform->get_field_value('billing_phone_number');
        $lead_source = $liveform->get_field_value('referral_source');

        if ($names_nobody) {
            $phone = (trim((string) $card['business_phone']) !== '') ? $card['business_phone'] : $phone;
            $lead_source = (trim((string) $card['lead_source']) !== '') ? $card['lead_source'] : $lead_source;
        }

        // The box's answer where the screen drew it; without the box a
        // contact made above starts at 0 and one found keeps its own opt_in.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_opt_in.php');
        $opt_in_written = pg_checkout_opt_in(($liveform->get_field_value('opt_in_displayed') === 'true'), $made, $opt_in, (int) $contact_id, $liveform->get_field_value('billing_email_address'), $user_id);
        $sql_opt_in = $opt_in_written['set'];

        $contact_old_email = db_value("SELECT email_address FROM contacts WHERE id = '" . (int) $contact_id . "'");

        // a contact the caller traces as made once it is filled in is not traced as changed
        $audit_before = $traced ? pg_audit_fetch('contacts', (int) $contact_id) : array();
        $query =
            "UPDATE contacts
            SET
                salutation = '" . escape($liveform->get_field_value('billing_salutation')) . "',
                first_name = '" . escape($liveform->get_field_value('billing_first_name')) . "',
                last_name = '" . escape($liveform->get_field_value('billing_last_name')) . "',
                company = '" . escape($liveform->get_field_value('billing_company')) . "',
                business_address_1 = '" . escape($liveform->get_field_value('billing_address_1')) . "',
                business_address_2 = '" . escape($liveform->get_field_value('billing_address_2')) . "',
                business_city = '" . escape($liveform->get_field_value('billing_city')) . "',
                business_state = '" . escape($liveform->get_field_value('billing_state')) . "',
                business_zip_code = '" . escape(pg_checkout_contact_postcode($liveform->get_field_value('billing_zip_code'))) . "',
                business_country = '" . escape($liveform->get_field_value('billing_country')) . "',
                business_phone = '" . escape($phone) . "',
                $sql_fax
                $sql_tax
                email_address = '" . escape($liveform->get_field_value('billing_email_address')) . "',
                lead_source = '" . escape($lead_source) . "',
                $sql_opt_in
                user = '$user_id',
                timestamp = UNIX_TIMESTAMP()
            WHERE id = '" . $contact_id . "'";
        $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

        // An address that had unsubscribed stays so when the contact takes it
        // and the box was not drawn; an answer given here stands. The contact's
        // own 0 is a refusal only for a signed-in buyer: one found through the
        // order started at 0 because nobody was asked.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');

        if (!$opt_in_written['answered'] && !$made && pg_email_given($contact_old_email, $liveform->get_field_value('billing_email_address'))) {
            pg_email_keep_opt_out((int) $contact_id, $liveform->get_field_value('billing_email_address'), true, ((int) $user_id > 0));
        }

        // The other contacts of a proven address, and an answer that waits.
        pg_checkout_opt_in_spread($opt_in_written, (int) $contact_id, $liveform->get_field_value('billing_email_address'), $user_id);

        pg_email_move_waiting_mail($contact_old_email, $liveform->get_field_value('billing_email_address'));

        if ($traced) {
            pg_audit_site_record('update', 'contacts', (int) $contact_id, $audit_before);
        }

        // The box's answer goes to the consent log as the contact now
        // holds it, here where the contact takes it: this runs also
        // for a submit whose billing or payment is refused, or that a
        // payment page never brings back, and the contact keeps the
        // answer then too. A gateway return skips this block.
        pg_consent_log_checkout($liveform->get_field_value('billing_email_address'), $user_id, $contact_id, ($opt_in_written['answered'] ? 'true' : ''), $ghost, $opt_in,
            pg_checkout_sms_answers($opt_in_written, pg_consent_checkout_sms_answers($liveform->get_field_value('opt_in_sms_shown'), $ghost, $liveform->get_field_value('billing_phone_number'), $liveform->get_field_value('opt_in_sms'), $liveform->get_field_value('billing_country')),
                (int) $contact_id, $liveform->get_field_value('billing_email_address'), (int) $user_id));

        if ($names_nobody && $liveform->field_in_session('tax_number')) {
            pg_checkout_fill_contact_tax((int) $contact_id, (string) $liveform->get_field_value('tax_number'), (string) $liveform->get_field_value('tax_office'), (string) $liveform->get_field_value('billing_country'), (int) $user_id, $traced);
        }

        return $opt_in_written;
    } else {
        if ($liveform->field_in_session('tax_number')) {
            // The card is not updated from the billing block, but a card with no
            // tax number still takes the one typed here, for the customer's next
            // order; this one keeps its own (pg_order_tax_save_typed()).
            pg_checkout_fill_contact_tax((int) $contact_id, (string) $liveform->get_field_value('tax_number'), (string) $liveform->get_field_value('tax_office'), (string) $liveform->get_field_value('billing_country'), (int) $user_id, $traced);
        }

        // So does a card without a phone, when the form had no "Update my
        // contact info" box for the buyer to answer.
        pg_checkout_fill_contact_phone((int) $contact_id, (string) $liveform->get_field_value('billing_phone_number'), $liveform->get_field_value('update_contact_displayed'), (int) $user_id, $traced);

        // The marketing boxes are questions of their own: their answers are
        // written whether or not the contact takes the billing block.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_opt_in.php');
        pg_checkout_opt_in_alone($liveform, (int) $contact_id, $made, (int) $user_id, $traced);
    }

    return null;
}

/**
 * Announces a contact a checkout made (customer.created), once and only when
 * the billing block that filled it was whole, so a receiver that fetches the
 * customer gets a real one. A submit takes its contact before it checks the
 * form: one it made and then refused waits in the visitor's session.
 *
 * @param int|string $contact_id
 * @param bool       $made           pg_checkout_contact_take(): the contact is new
 * @param bool       $billing_whole  the billing block was complete
 * @return void
 */
function pg_checkout_contact_announce($contact_id, $made, $billing_whole)
{
    if ($made) {
        $_SESSION['ecommerce']['contact_to_announce'] = (int) $contact_id;
    }

    if ($billing_whole && ((int) ($_SESSION['ecommerce']['contact_to_announce'] ?? 0) === (int) $contact_id)) {
        unset($_SESSION['ecommerce']['contact_to_announce']);
        pg_announce_contact_created((int) $contact_id);
    }
}
