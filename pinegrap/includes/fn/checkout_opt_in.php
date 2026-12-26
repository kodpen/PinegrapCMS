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
 *                whole (bool: the address's), yes (bool)
 */
function pg_checkout_opt_in($drawn, $new_contact, $posted, $contact_id, $email, $user_id)
{
    $contact_id = (int) $contact_id;
    $user_id = (int) $user_id;
    $yes = (pg_consent_contact_opt_in(true, $new_contact, $posted) === '1');
    $answered = (bool) $drawn;
    $kept = false;
    $whole = false;

    if ($answered) {
        // Read as the page read it, before the contact takes another address.
        $held = (($user_id > 0) && !$new_contact)
            && (pg_marketing_box_start('email', db_item("SELECT id, email_address FROM contacts WHERE id = '" . $contact_id . "'")) === '0');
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
        'answered' => $answered,
        'set'      => ($set !== '') ? ($set . ', ') : '',
        'kept'     => $kept,
        'whole'    => $whole,
        'yes'      => $yes,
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
