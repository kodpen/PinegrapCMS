<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The account a form or an order opens, on a site set not to say whether an
 * e-mail address has an account (account_existence.php): nobody is signed in,
 * the set password link goes by an e-mail of its own, and every address is
 * told one sentence. Loaded where an account is opened or its sentence is
 * drawn, not by functions.php.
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
 * The session's note after a form or an order that asked for an account: the
 * same for every address, so it keeps none. A page tells it once, as a
 * kiosk's (pg_form_account_note()).
 *
 * @return array
 */
function pg_account_opening_note()
{
    return array('kiosk' => true, 'one_answer' => true);
}

/**
 * Whether a note is one that says the same for every address. Pure.
 *
 * @param mixed $entry pg_form_account_note(), pg_order_new_account_entry()
 * @return bool
 */
function pg_account_opening_one_answer($entry)
{
    return is_array($entry) && !empty($entry['one_answer']);
}
