<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whose a form's record is on a site set not to say whether an e-mail address
 * has an account (account_existence.php): it is stored without the account the
 * form opened, and the set password link of the e-mail to its address gives it
 * to that account, once. Loaded where it is needed (require_once), not by
 * functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_confirmation.php');

/**
 * Ties records to the set password link an e-mail is about to carry. The row
 * holds the hash of that link's own token, so the link needs nothing more and
 * no other link of the account opens it.
 *
 * @param int    $user_id the account a form or an order opened
 * @param string $email   its address
 * @param string $url     pg_set_password_link()
 * @param int[]  $records the account each record was stored with (0, or that of
 *                        a signed-in visitor), keyed by forms.id
 * @return bool
 */
function pg_form_record_link_keep($user_id, $email, $url, array $records)
{
    if (!$records || ((int) $user_id <= 0) || !pg_schema_has('email_confirmations')
        || (preg_match('/[?&]k=([0-9a-f]{64})/', (string) $url, $match) !== 1)) {
        return false;
    }

    return pg_email_confirmation_save('form_record', (int) $user_id, $email, array('records' => $records), $match[1], pg_link_request_token());
}

/**
 * Gives the records tied to a set password link to its account. Called once
 * the link has set the password. Tells nothing: a link without records, one
 * that was used or has run out, and a record that is gone or has another
 * account since leave everything as it is.
 *
 * @param int    $user_id the account the link belongs to
 * @param string $token   the link's
 * @return int how many records it got
 */
function pg_form_record_link_open($user_id, $token)
{
    $row = pg_email_confirmation_by_token('form_record', $token);

    if ((pg_link_request_state($row, $token, time()) !== 'confirm') || ((int) $row['user_id'] !== (int) $user_id)
        || !pg_link_request_claim('email_confirmations', $row['id'], $token)) {
        return 0;
    }

    pg_link_request_forget('email_confirmations', $row['id']);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_sender.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/rich_text_record.php');
    $given = 0;

    foreach ((array) ($row['data']['records'] ?? array()) as $form_id => $stored) {
        $claim = function () use ($user_id, $form_id, $stored) {
            return (db_q("UPDATE forms SET user_id = ? WHERE (id = ?) AND (user_id = ?)", array((int) $user_id, (int) $form_id, (int) $stored)) !== false)
                && (mysqli_affected_rows(db::$con) === 1);
        };

        if (!pg_record_give_claimed($form_id, $claim)) {
            continue;
        }

        $given++;
        pg_record_likes_forget_own($form_id);
        // Its threads were seen to at the send, when it had no account.
        pg_record_sender_follow((int) $form_id, (int) db_value("SELECT page_id FROM forms WHERE id = '" . (int) $form_id . "'"));
    }

    return $given;
}
