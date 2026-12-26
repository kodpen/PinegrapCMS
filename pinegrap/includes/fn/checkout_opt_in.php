<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The marketing boxes of a checkout: what they start with, and what the
 * e-mail box's answer writes to the contacts of the address. A buyer who has
 * refused finds the box empty and changes nothing by leaving it so. Used by
 * Billing Information, Express Order and the order's submit, classic and
 * designed.
 *
 * Loaded by them (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_preference_lists.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_answers_unproven.php');

/**
 * What a marketing box starts with for a person's contact: '0' (empty) once
 * the person refused, else '1' (ticked). An e-mail refusal is the address's,
 * whichever of its contacts gave it.
 *
 * @param string $channel email or sms
 * @param mixed  $contact the contacts row (id, email_address), or none
 * @return string  '1', '0', or '' without a contact
 */
function pg_marketing_box_start($channel, $contact)
{
    if (!is_array($contact) || empty($contact['id'])) {
        return '';
    }

    $id = (int) $contact['id'];
    $email = isset($contact['email_address']) ? (string) $contact['email_address'] : '';

    if ($channel === 'sms') {
        return pg_consent_sms_start_for(array('email' => $email, 'contact_id' => $id)) ? '1' : '0';
    }

    $refused = ((int) db_value("SELECT COUNT(*) FROM contacts WHERE (id = '" . $id . "') AND " . pg_contact_refused_sql()) > 0)
        || pg_marketing_address_refused($email);

    return $refused ? '0' : '1';
}

/**
 * The value a checkout fills one of its marketing boxes with: the order's own
 * for a guest and a buyer nobody has asked, empty over a refusal.
 *
 * @param string $channel email or sms
 * @param mixed  $contact the signed-in buyer's contacts row, or none
 * @param mixed  $value   the value the order has for it, '1' for ticked
 * @return string  '1' or ''
 */
function pg_marketing_box_value($channel, $contact, $value)
{
    return (is_scalar($value) && ((string) $value === '1') && (pg_marketing_box_start($channel, $contact) !== '0')) ? '1' : '';
}

/**
 * What the e-mail box of a checkout writes. Ask before the contact is
 * written, with the address it is about to take.
 *
 * - A box drawn empty over a refusal and left empty is no answer.
 * - A yes for an address that refused counts only where the box was drawn
 *   empty, so that the buyer ticked it. It is written when the buyer has proven
 *   the address, and then for all of it; else it waits for the proof.
 * - Any other yes is the order's contact's alone, and so is a no, unless the
 *   buyer has proven the address: then it is the address's.
 *
 * @param bool   $drawn       the page that posted drew the box
 * @param bool   $new_contact the contact is made by this order
 * @param mixed  $posted      1 or '1' when ticked
 * @param int    $contact_id
 * @param string $email       the billing address
 * @param int    $user_id     the buyer's account, 0 for a guest and a ghost
 * @return array  answered (bool), set (SQL for the contact's UPDATE, with its
 *                comma, or ''), kept (bool: a yes that waits for the proof),
 *                whole (bool: the address's), yes (bool), sms_empty (bool:
 *                the SMS box was drawn empty)
 */
function pg_checkout_opt_in($drawn, $new_contact, $posted, $contact_id, $email, $user_id)
{
    $contact_id = (int) $contact_id;
    $user_id = (int) $user_id;
    $yes = (pg_consent_contact_opt_in(true, $new_contact, $posted) === '1');
    $answered = (bool) $drawn;
    $kept = false;
    $whole = false;
    // Read as the page read it, before the contact takes another address.
    $contact = (($user_id > 0) && !$new_contact) ? db_item("SELECT id, email_address FROM contacts WHERE id = '" . $contact_id . "'") : array();

    if ($answered) {
        $held = (pg_marketing_box_start('email', $contact) === '0');
        // What staff tick while signed in as the customer is not the owner's word.
        $proven = pg_email_address_proven_by($user_id, $email) && !pg_consent_staff_session($_SESSION['software'] ?? null);

        if (!$yes) {
            $answered = !$held;
            $whole = $answered && $proven;
        } else {
            // A guest who comes back to the box and ticks it takes back an
            // answer of this very order.
            $refused = $held || pg_marketing_address_refused($email, ($user_id > 0) ? 0 : $contact_id);
            $whole = $refused && $held && $proven;
            $answered = !$refused || $whole;
            $kept = $refused && $held && !$proven;
        }
    }

    $set = pg_contact_opt_in_sql($answered, $new_contact, $yes ? '1' : '0');

    return array(
        'answered'  => $answered,
        'set'       => ($set !== '') ? ($set . ', ') : '',
        'kept'      => $kept,
        'whole'     => $whole,
        'yes'       => $yes,
        'sms_empty' => (pg_marketing_box_start('sms', $contact) === '0'),
    );
}

/**
 * The rest of pg_checkout_opt_in(), once the contact is written: the other
 * contacts of a proven address, and a yes that waits for the proof. A no of an
 * address that is not proven waits by its row in the consent log
 * (pg_email_answers_kept()).
 *
 * @param array  $written    pg_checkout_opt_in()
 * @param int    $contact_id
 * @param string $email      the billing address
 * @param int    $user_id    the buyer's account, 0 for a guest
 * @return void
 */
function pg_checkout_opt_in_spread(array $written, $contact_id, $email, $user_id)
{
    if ($written['whole']) {
        pg_email_opt_in_write(pg_email_contacts_where($contact_id, $email, true), $written['yes']);
    }

    if ($written['kept']) {
        pg_email_answer_keep($user_id, $contact_id, $email, 'marketing', true);
    }
}

/**
 * The SMS box's answer as it may be written: a yes over an earlier refusal of
 * the person counts only where the box was drawn empty, as the e-mail box's.
 *
 * @param array  $written    pg_checkout_opt_in()
 * @param array  $answers    pg_consent_checkout_sms_answers()
 * @param int    $contact_id
 * @param string $email      the address the answer is written for
 * @param int    $user_id    the buyer's account, 0 for a guest
 * @return array  $answers, or array() for a yes that lifts nothing
 */
function pg_checkout_sms_answers(array $written, array $answers, $contact_id, $email, $user_id)
{
    if (empty($answers['sms:marketing']) || $written['sms_empty']) {
        return $answers;
    }

    $contact_id = (int) $contact_id;
    $user_id = (int) $user_id;

    // A guest who comes back to the box takes back an answer of this order.
    $refused = pg_marketing_refused_before($email, 'sms', false, '', ($user_id > 0) ? 0 : $contact_id)
        || (($user_id > 0) && !pg_consent_sms_start_for(array('email' => $email, 'user_id' => $user_id, 'contact_id' => $contact_id)));

    return $refused ? array() : $answers;
}

/**
 * The answers of a checkout's marketing boxes that count for the contact's own
 * address and mobile number, where the order leaves the contact as it is. A no
 * counts whatever was typed; a yes only where it was given beside that address
 * or number, or the contact has none. Pure.
 *
 * @param array $asked  the boxes the page drew: email and sms, true when ticked
 * @param array $own    the contact's email and sms, '' for none
 * @param array $typed  the billing address, and the billing phone as a number
 *                      an SMS can go to, '' for none
 * @return bool[]  as $asked, without what does not count
 */
function pg_checkout_opt_in_own(array $asked, array $own, array $typed)
{
    $beside = array(
        'email' => (trim((string) $own['email']) === '') || pg_email_address_matches($typed['email'], $own['email']),
        'sms'   => ((string) $typed['sms'] !== '') && (((string) $own['sms'] === '') || ((string) $own['sms'] === (string) $typed['sms'])),
    );

    return array_filter($asked, function ($yes, $box) use ($beside) {
        return !$yes || $beside[$box];
    }, ARRAY_FILTER_USE_BOTH);
}

/**
 * Writes the answers of a signed-in buyer's marketing boxes where the order
 * does not update the contact: on the contact and in the consent log, nothing
 * else of the billing block. They are the contact's own address's and
 * number's (pg_checkout_opt_in_own()); the typed address stands in for a
 * contact without any. A box the page did not draw writes nothing.
 *
 * @param object $form        the checkout's posted form
 * @param int    $contact_id
 * @param bool   $new_contact the contact is made by this order
 * @param int    $user_id     the buyer's account
 * @param bool   $audit       false for a contact whose create line is written
 *                            once it is filled in
 * @return void
 */
function pg_checkout_opt_in_alone($form, $contact_id, $new_contact, $user_id, $audit = true)
{
    $contact_id = (int) $contact_id;
    $user_id = (int) $user_id;
    $asked = array();

    if ($form->get_field_value('opt_in_displayed') === 'true') {
        $asked['email'] = ((string) $form->get_field_value('opt_in') === '1');
    }

    if ((string) $form->get_field_value('opt_in_sms_shown') === '1') {
        $asked['sms'] = ((string) $form->get_field_value('opt_in_sms') === '1');
    }

    if (($contact_id <= 0) || ($user_id <= 0) || !$asked) {
        return;
    }

    $typed = trim((string) $form->get_field_value('billing_email_address'));
    $country = $form->get_field_value('billing_country');
    $contact = db_item("SELECT email_address, mobile_phone, home_country, business_country FROM contacts WHERE id = '" . $contact_id . "'");
    $contact = is_array($contact) ? $contact : array();
    $own = trim((string) ($contact['email_address'] ?? ''));

    // A card without a country has its number read by the order's; one that
    // still cannot be read is another number than the typed one, not none.
    $mobile = trim((string) ($contact['mobile_phone'] ?? ''));
    $number = pg_sms_number($mobile, array_merge(pg_sms_contact_countries($contact), array($country)));
    $email = ($own !== '') ? $own : $typed;
    $answers = pg_checkout_opt_in_own($asked,
        array('email' => $own, 'sms' => ($number !== '') ? $number : $mobile),
        array('email' => $typed, 'sms' => pg_sms_number($form->get_field_value('billing_phone_number'), $country)));

    $written = pg_checkout_opt_in(isset($answers['email']), $new_contact, !empty($answers['email']) ? '1' : '', $contact_id, $email, $user_id);

    if ($written['answered']) {
        if ($audit) {
            pg_email_opt_in_write("contacts.id = '" . $contact_id . "'", $written['yes']);
        } else {
            db("UPDATE contacts SET " . $written['set'] . "timestamp = UNIX_TIMESTAMP() WHERE id = '" . $contact_id . "'");
        }
    }

    pg_checkout_opt_in_spread($written, $contact_id, $email, $user_id);
    pg_consent_log_checkout($email, $user_id, $contact_id, ($written['answered'] ? 'true' : ''), false, ($written['yes'] ? 1 : 0),
        pg_checkout_sms_answers($written, isset($answers['sms']) ? array('sms:marketing' => $answers['sms']) : array(), $contact_id, $email, $user_id));
}
