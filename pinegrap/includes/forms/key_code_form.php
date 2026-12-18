<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The key code form, shared by the create and the edit screens
 * (add_key_code.php, edit_key_code.php): the checks of a posted key code,
 * the values a save writes and the generated code. Both screens draw
 * includes/templates/edit_key_code.php, chosen with $screen. The screens
 * keep what differs: the create screen's quantity checks and INSERT loop;
 * the edit screen's not-found guard, record load, delete and UPDATE.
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
 * Whether a code is already in a table: 'key_codes' (leaving the record
 * being edited out) or 'offers'. Codes compare as the database compares
 * them, so case does not make a second code.
 *
 * @param string $table      'key_codes' or 'offers'
 * @param string $code
 * @param mixed  $except_id  the edited key code's id, null on create
 * @return bool
 */
function pg_key_code_form_taken($table, $code, $except_id = null)
{
    $query = ($table == 'offers') ? "SELECT id FROM offers WHERE code = ?" : "SELECT id FROM key_codes WHERE code = ?";
    $values = array((string) $code);

    if (($table != 'offers') && ($except_id !== null)) {
        $query .= " AND id != ?";
        $values[] = (string) $except_id;
    }

    $result = db_q($query . " LIMIT 1", $values) or output_error('Query failed.');

    return mysqli_num_rows($result) > 0;
}

/**
 * The checks a posted key code shares between create and edit: offer code
 * required and an offer found for it; the key code not used by another key
 * code and not an offer's own code, which checkout would apply as the offer
 * without ever reading the key code; neither code longer than the 50
 * characters of its column (MySQL would cut it, and the clash check would
 * have read the uncut value); a typed expiration date a real date as a
 * whole (pg_date_input_iso()). Create may leave the code empty for the
 * generator; edit requires it first.
 *
 * On edit, the code the row already has is not looked up: the affiliate
 * flows give one code a row per offer, so the other row read as "already in
 * use" and no save of either row went through (the API's update skips it
 * the same way). A changed code, even in case alone, is checked.
 *
 * @param liveform    $liveform
 * @param mixed       $id           null on create, the edited key code's id on edit
 * @param callable    $taken        lookup as pg_key_code_form_taken() (tests stub it)
 * @param string|null $stored_code  the edited row's code now (edit only)
 */
function pg_key_code_form_validate($liveform, $id = null, $taken = null, $stored_code = null)
{
    if ($taken === null) {
        $taken = 'pg_key_code_form_taken';
    }

    $liveform->validate_required_field('offer_code', lang('Offer Code is required.'));

    foreach (array('code', 'offer_code') as $name) {
        $value = (string) $liveform->get_field_value($name);

        if (!$liveform->check_field_error($name) && (mb_strlen($value) > 50)) {
            $liveform->mark_error($name, h(lang(array('string' => '"{var:1}" is longer than 50 characters.', 'vars' => array($value)))));
        }
    }

    $code = (string) $liveform->get_field_value('code');

    $unchanged = ($id !== null) && ($stored_code !== null) && ($code === (string) $stored_code);

    if (!$liveform->check_field_error('code') && ($code !== '') && !$unchanged) {
        if ($taken('key_codes', $code, $id)) {
            $liveform->mark_error('code', lang('Sorry, the key code that you entered is already in use, so please enter a different key code.'));
        } elseif ($taken('offers', $code, null)) {
            $liveform->mark_error('code', lang('This is an offer\'s own code. Checkout would apply that offer and never read the key code.'));
        }
    }

    if (
        !$liveform->check_field_error('offer_code')
        && !$taken('offers', (string) $liveform->get_field_value('offer_code'), null)
    ) {
        $liveform->mark_error('offer_code', lang('Sorry, we cannot find an offer for the offer code that you entered.'));
    }

    $expiration_date = (string) $liveform->get_field_value('expiration_date');

    if ((trim($expiration_date) !== '') && (pg_date_input_iso($expiration_date) === '')) {
        $liveform->mark_error('expiration_date', lang('Please enter a valid expiration date.'));
    }
}

/**
 * Leaves the typed code out when the create screen makes several key codes:
 * each of them gets a generated code and the typed one is never written, so
 * it must not be checked either. A typed code already in use (or an offer's
 * own code, or one too long) stopped the whole batch with an error on a
 * field the screen had folded away.
 *
 * @param liveform $liveform
 * @param int      $quantity  the number of key codes asked for
 */
function pg_key_code_form_batch_code($liveform, $quantity)
{
    if ((int) $quantity > 1) {
        $liveform->assign_field_value('code', '');
    }
}

/**
 * The seven key code values a save writes, in INSERT/UPDATE order: code,
 * offer code, enabled, expiration date (as stored), notes, single use,
 * report. The screens add the user and the timestamp after them.
 *
 * The edit screen passes the stored enabled value: when the posted box
 * equals enabled_was (the value the screen opened with) the stored value is
 * written back, so a single-use code a completed order disabled while the
 * screen was open stays disabled. A form without enabled_was writes the box.
 *
 * @param liveform    $liveform
 * @param string      $code            the code to write (generated or typed on create)
 * @param string|null $stored_enabled  the row's enabled value now (edit only)
 * @return array
 */
function pg_key_code_form_values($liveform, $code, $stored_enabled = null)
{
    $enabled = (string) $liveform->get_field_value('enabled');
    $enabled_was = (string) $liveform->get_field_value('enabled_was');

    if (($stored_enabled !== null) && ($enabled_was !== '') && (($enabled == 1) === ($enabled_was == 1))) {
        $enabled = (string) $stored_enabled;
    }

    return array(
        (string) $code,
        (string) $liveform->get_field_value('offer_code'),
        $enabled,
        pg_key_code_form_expiration((string) $liveform->get_field_value('expiration_date')),
        (string) $liveform->get_field_value('notes'),
        (string) $liveform->get_field_value('single_use'),
        (string) $liveform->get_field_value('report'),
    );
}

/**
 * The expiration date a save writes: '' (never expires) for an empty box,
 * else the typed date as ISO through the same reading the check used.
 *
 * @param string $typed
 * @return string
 */
function pg_key_code_form_expiration($typed)
{
    return (trim((string) $typed) === '') ? '' : pg_date_input_iso($typed);
}

/**
 * A new random key code of ten characters (0-9, A-Z) that is neither
 * another key code nor an offer's own code; '' when 50 tries all clash.
 * A key code is a secret that unlocks a discount, so it comes from the
 * CSPRNG.
 *
 * @param callable $taken  lookup as pg_key_code_form_taken() (tests stub it)
 * @return string
 */
function pg_key_code_form_generate($taken = null)
{
    if ($taken === null) {
        $taken = 'pg_key_code_form_taken';
    }

    $characters = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    for ($attempt = 0; $attempt < 50; $attempt++) {
        $code = '';

        for ($i = 0; $i < 10; $i++) {
            $code .= $characters[random_int(0, 35)];
        }

        if (!$taken('key_codes', $code, null) && !$taken('offers', $code, null)) {
            return $code;
        }
    }

    return '';
}

/**
 * The number of key codes the create screen is asked for: a whole number
 * above 0 (commas as thousands separators allowed), 0 for anything else.
 * A decimal is refused rather than cut: the number box turns a typed ","
 * into ".", so "2,5" posts 2.5, which created two codes, and 0.5 created
 * none while the screen reported them created.
 *
 * @param mixed $typed
 * @return int
 */
function pg_key_code_form_quantity($typed)
{
    if (!is_scalar($typed)) {
        return 0;
    }

    $quantity = str_replace(',', '', trim((string) $typed));

    if (!preg_match('/^[0-9]{1,9}$/', $quantity)) {
        return 0;
    }

    return (int) $quantity;
}
