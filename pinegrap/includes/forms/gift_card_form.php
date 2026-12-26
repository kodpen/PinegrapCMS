<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The gift card form, shared by the create and the edit screens
 * (add_gift_card.php, edit_gift_card.php): the Gift Card Options card (the
 * money-masked amount or balance, the expiration date, the create screen's
 * quantity, the notes), the expiration date the create screen opens with
 * and the check of the posted amount and date. The screens keep what
 * differs: the create screen's quantity limit and INSERT loop; the edit
 * screen's not-found guard, the balance_was field and its stale-save guard,
 * the order info and redemption history cards and delete.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The highest amount or balance gift_cards stores, in minor units: both
// columns are INT(10) UNSIGNED.
if (!defined('PG_GIFT_CARD_AMOUNT_MAX')) {
    define('PG_GIFT_CARD_AMOUNT_MAX', 4294967295);
}

/**
 * The expiration date a new gift card opens with: the number of validity
 * days from today, written the way the date field takes it; '' when no
 * validity days are set.
 *
 * @param mixed  $validity_days ECOMMERCE_GIFT_CARD_VALIDITY_DAYS
 * @param string $date_format   DATE_FORMAT ('month_day' or 'day_month')
 * @param int    $now           Unix time of today
 * @return string
 */
function pg_gift_card_form_default_expiration($validity_days, $date_format, $now)
{
    if (!$validity_days) {
        return '';
    }

    $month_and_day_format = ($date_format == 'month_day') ? 'n/j' : 'j/n';

    return date($month_and_day_format . '/Y', strtotime('+' . (int) $validity_days . ' day', (int) $now));
}

/**
 * The Gift Card Options card alone; the screens put it in the form column
 * of their row and print the form tag, their hidden fields and the save bar
 * around it.
 *
 * @param liveform $liveform
 * @param string   $mode     'add' (amount and quantity) or 'edit' (balance)
 * @param array    $options  'symbol' the currency symbol beside the amount,
 *                           as HTML (BASE_CURRENCY_SYMBOL);
 *                           'scripts' the date picker format and field
 *                           scripts; 'quantity_max' (add) the highest
 *                           quantity, '' for none; 'original_amount' (edit)
 *                           the card's first amount, formatted
 * @return string  HTML
 */
function pg_gift_card_form_card($liveform, $mode, $options)
{
    $add = ($mode === 'add');
    $field = $add ? 'amount' : 'balance';

    if ($add) {
        $output_label = lang('Amount');
        // The box is focused on document ready, once it carries its money
        // mask. Focused while the page was still being parsed, the mask was
        // bound to a box that already had focus, with the caret after the
        // decimals, so digits typed without a click went into the decimals
        // (50 became 0,50). The binding's ready handler is registered in the
        // head and runs first; a box it has not masked is masked here.
        $output_help = '<script>$(function () {'
            . ' var box = document.getElementById("amount");'
            . ' if (!box) { return; }'
            . ' if ((box.inputmask === undefined) && (typeof window.Inputmask === "function")) { window.Inputmask().mask(box); }'
            . ' box.focus();'
            . ' });</script>';
    } else {
        $output_label = lang('Balance');
        $output_help = '<div class="form-text">' . lang(array('string'=>'Original Amount: {var:1}','vars'=>array($options['original_amount'] ?? ''))) . '</div>';
    }

    // The edit screen names the card it changes: its code in the list's
    // colour, with the word the list prints under a card that no longer works.
    $output_code = '';

    if (!$add && (($options['code'] ?? '') !== '')) {
        $output_code = '
                                    <div class="mb-5">
                                        <span class="fg-secondary">' . lang('Code') . ':</span>
                                        <span class="fs-xl fw-bold ' . h($options['status_class'] ?? '') . '" id="gift_card_code">' . h($options['code']) . '</span>
                                        ' . ($options['status_word'] ?? '') . '
                                    </div>';
    }

    $output_quantity = '';

    if ($add) {
        // Four digits under the 1,000 limit; without it (limit=false) as
        // many as pg_gift_card_form_quantity() reads, or the box cuts the
        // typed number short and fewer cards are made without a word.
        $quantity_max = (string) ($options['quantity_max'] ?? '');

        $output_quantity = '
                                        <div class="col-12 md:col-3 my-3">
                                            <label for="quantity" class="form-label">' . lang('Quantity') . '</label>
                                            <div class="input-group number-controls">
                                                <button class="btn material-icons minus border border-end-0" type="button" aria-label="' . h(lang('Decrease')) . '">remove</button>
                                                ' . $liveform->output_field(array(
                                                    'type' => 'text',
                                                    'name' => 'quantity',
                                                    'id' => 'quantity',
                                                    'value' => '1',
                                                    'min' => '1',
                                                    'max' => $quantity_max,
                                                    'class' => 'form-control text-center border-start-0 border-end-0',
                                                    'maxlength' => ($quantity_max !== '') ? '4' : '9',
                                                    'inputmode'=>'numeric',
                                                    'data-inputmask-alias'=>'integer',
                                                    'data-inputmask-allowminus'=>'false',
                                                    'data-inputmask-rightalign'=>'false',
                                                    'data-inputmask-placeholder'=>'0')) . '
                                                <button class="btn material-icons plus border border-start-0" type="button" aria-label="' . h(lang('Increase')) . '">add</button>
                                            </div>
                                            <div class="form-text">' . lang('increase quantity to create multiple gift cards at once') . '</div>
                                        </div>';
    }

    // The money mask counts its grouping and decimals against maxlength:
    // 13 holds 42.949.672,95, the column top (PG_GIFT_CARD_AMOUNT_MAX).
    return '
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Gift Card Options') . '
                                </h2>
                                <div class="card-body">' . $output_code . '
                                    <div class="row">
                                        <div class="col-12 md:col-3 my-3">
                                            <label for="' . $field . '" class="form-label">' . $output_label . '</label>
                                            <label class="form-control form-adorn form-adorn-end">
                                                <span class="form-adorn-text" aria-hidden="true">' . ($options['symbol'] ?? '') . '</span>
                                                ' . $liveform->output_field(array('type' => 'text', 'id' => $field, 'name' => $field, 'class' => 'form-ghost text-end', 'maxlength'=>'13', 'inputmode'=>'decimal', 'required'=>'required') + pg_money_box_mask(pg_shop_currency_code())) . '
                                            </label>
                                            ' . $output_help . '
                                        </div>
                                        <div class="col-12 md:col-3 my-3">
                                            <label for="expiration_date" class="form-label">' . lang('Expiration Date') . '</label>
                                            ' . $liveform->output_field(array(
                                                'type' => 'text',
                                                'id' => 'expiration_date',
                                                'name' => 'expiration_date',
                                                'size' => '10',
                                                'maxlength' => '10',
                                                'class'=>'form-control',
                                                'autocomplete'=>'off',
                                                'data-pg-date' => '')) . '
                                                ' . ($options['scripts'] ?? '') . '
                                            <div class="form-text">' . lang('leave blank for no expiration') . '</div>
                                        </div>' . $output_quantity . '
                                        <div class="col-12 my-3">
                                            <label for="notes" class="form-label">' . lang('Notes') . '</label>
                                            ' . $liveform->output_field(array(
                                                'type' => 'textarea',
                                                'name' => 'notes',
                                                'id' => 'notes',
                                                'rows' => '5',
                                                'class' => 'form-control')) . '
                                        </div>
                                    </div>
                                </div>
                            </div>';
}

/**
 * Checks the posted amount (create) or balance (edit) and the expiration
 * date, marking the liveform's errors: the amount is required and above 0,
 * the balance is required and 0 or above, a typed date must be valid.
 *
 * @param liveform $liveform
 * @param string   $mode 'add' or 'edit'
 * @param int|null $stored the balance the screen opened with, in minor units
 * @return string|false  the amount read either way it is typed (12,50 /
 *                       1.234,56 / 1,234.56), as pg_normalize_amount() returns it
 */
function pg_gift_card_form_check($liveform, $mode, $stored = null)
{
    if ($mode === 'add') {
        $field = 'amount';
        $liveform->validate_required_field('amount', lang(array('string'=>'{var:1} is required','vars'=>lang('Amount'))));
    } else {
        $field = 'balance';
        $liveform->validate_required_field('balance', lang(array('string'=>'{var:1} is required','vars'=>lang('Balance'))));
    }

    $amount = pg_normalize_amount($liveform->get_field_value($field));

    if (
        ($liveform->check_field_error($field) == false)
        && ((is_numeric($amount) == false) || (($mode === 'add') ? ($amount <= 0) : ($amount < 0)))
    ) {
        $liveform->mark_error($field, ($mode === 'add') ? lang('Please enter a valid amount.') : lang('Please enter a valid balance.'));
    }

    // Above the column's ceiling MySQL keeps the ceiling (or refuses the
    // write in strict mode) while the screen says the card was saved.
    if (($liveform->check_field_error($field) == false) && !pg_gift_card_form_amount_fits($amount)) {
        $liveform->mark_error($field, lang(array('string' => 'The highest amount a gift card holds is {var:1}.', 'vars' => html_entity_decode(pg_format_money(PG_GIFT_CARD_AMOUNT_MAX / 100, BASE_CURRENCY_SYMBOL), ENT_QUOTES, 'UTF-8'))));
    }

    if ($liveform->check_field_error($field) == false) {
        $refusal = pg_money_fraction_refusal(($mode === 'add') ? lang('Amount') : lang('Balance'), round((float) $amount * 100), pg_shop_currency_code(), $stored, $liveform->get_field_value($field));

        if ($refusal !== '') {
            $liveform->mark_error($field, h($refusal));
        }
    }

    if (pg_gift_card_form_expiration($liveform->get_field_value('expiration_date')) === '') {
        $liveform->mark_error('expiration_date', lang('Please enter a valid expiration date.'));
    }

    return $amount;
}

/**
 * The expiration date typed on the create or edit screen as the value the
 * expiration_date column stores: '0000-00-00' (no expiration) when blank,
 * the ISO date when the whole value is a real date (pg_date_input_iso():
 * the site's day and month order with '/', '-', ',' or '.', or ISO), else
 * ''. validate_date() found a date anywhere in the value, so '5/5/20271'
 * passed and was stored as 0000-00-00, a card that never expires.
 *
 * @param mixed $value
 * @return string
 */
function pg_gift_card_form_expiration($value)
{
    if (is_scalar($value) && (trim((string) $value) === '')) {
        return '0000-00-00';
    }

    return pg_date_input_iso($value);
}

/**
 * The expiration date a save of Edit Gift Card writes: the stored one while
 * the box still says the date the screen opened with, so a date set
 * meanwhile stays, else the typed one. Without the opened date (a form
 * opened before it was sent) it is the typed one. Pure.
 *
 * @param mixed  $typed  the posted box
 * @param mixed  $was    the date the screen opened with, null when not sent
 * @param string $stored the date read now
 * @return string pg_gift_card_form_expiration()
 */
function pg_gift_card_form_expiration_kept($typed, $was, $stored)
{
    $date = pg_gift_card_form_expiration($typed);

    return (is_string($was) && ($was !== '') && ($date === $was)) ? (string) $stored : $date;
}

/**
 * The quantity typed on the create screen as a whole number of cards above
 * 0, or false. Spaces around are dropped; a separator, a fraction, an
 * exponent or a sign is refused, since the create loop would make only the
 * whole part and a Turkish '1,5' read as fifteen.
 *
 * @param mixed $value
 * @return int|false
 */
function pg_gift_card_form_quantity($value)
{
    if (!is_scalar($value)) {
        return false;
    }

    $quantity = trim((string) $value);

    if ((preg_match('/^[0-9]{1,9}$/', $quantity) !== 1) || ((int) $quantity < 1)) {
        return false;
    }

    return (int) $quantity;
}

/**
 * The notes a save may be written over (pg_gift_card_form_write()'s
 * notes_was): the stored ones while they are the ones the screen opened
 * with ($was), so a line a cancelled order added since, with the expiration
 * date it set, is not overwritten; the stored ones too when the screen sent
 * none (a form opened before it did). Line ends are compared as "\n" and the
 * ends trimmed: a browser posts a stored "\r\n" as "\n". Null when the notes
 * changed meanwhile. Pure.
 *
 * @param mixed  $was    the notes the screen opened with, null when not sent
 * @param string $stored the notes read now
 * @return string|null
 */
function pg_gift_card_form_notes_was($was, $stored)
{
    $stored = (string) $stored;

    if (($was === null) || !is_scalar($was)) {
        return $stored;
    }

    $lines = function ($text) {
        return trim(preg_replace('/\r\n?/', "\n", (string) $text));
    };

    return ($lines($was) === $lines($stored)) ? $stored : null;
}

/**
 * Whether an amount (major units, as pg_normalize_amount() returns it) fits
 * the gift_cards amount and balance columns once rounded to minor units.
 *
 * @param string|float $amount
 * @return bool
 */
function pg_gift_card_form_amount_fits($amount)
{
    return round((float) $amount * 100) <= PG_GIFT_CARD_AMOUNT_MAX;
}

/**
 * Why a card cannot be deleted from the gift card screen, or ''. Store credit
 * (a card bound to a customer, gift_cards.user_id > 0) is voided on the
 * customer's screen (pg_credit_void()), which keeps the row, its redemption
 * history and its audit trail; deleting it would lose the credit unrecorded.
 *
 * @param array $gift_card  the edit screen's row (credit_user_id)
 * @return string
 */
function pg_gift_card_form_delete_refusal($gift_card)
{
    if ((int) ($gift_card['credit_user_id'] ?? 0) > 0) {
        return lang('Store credit is not deleted: void it on the customer\'s Store credit card.');
    }

    return '';
}

/**
 * Writes a gift card's balance, expiration date and notes: the one save of
 * the gift card screen (edit_gift_card.php) and of the list's quick edit
 * (pg_gift_card_quick_update()), stamped with who made it.
 *
 * The balance is written only when it differs from balance_was, and then
 * only over that balance: an order takes its amount off with
 * balance - amount, so a save must not put a spent amount back. A null
 * balance_was (a form opened before the field existed) writes it as typed.
 * With notes_was, the save only lands on those notes: cancelling the order
 * that bought a card adds a line to them.
 *
 * Nothing is written when a guard does not hold; the row read afterwards
 * tells which.
 *
 * @param int   $id
 * @param array $save    'balance' (minor units), 'balance_was' (minor units
 *                       or null), 'expiration_date' (as
 *                       pg_gift_card_form_expiration() returns it), 'notes',
 *                       and optionally 'notes_was'
 * @param int   $user_id
 * @return array 'ok' => bool; 'field' => 'balance' (it changed meanwhile),
 *               'notes' (they changed meanwhile) or '' (the write failed);
 *               'balance' => the balance stored now, in minor units
 */
function pg_gift_card_form_write($id, array $save, $user_id)
{
    $id = (int) $id;

    // Converted first while the shop moves to another base currency: the
    // balance the screen opened with is then no longer the card's. The whole
    // table, as the notes written here may lack the mark of a converted card.
    if (!pg_base_move_settle('gift_cards', null, true)) {
        return array('ok' => false, 'field' => '', 'balance' => (int) $save['balance']);
    }

    $balance = (int) $save['balance'];
    $balance_was = $save['balance_was'];
    $guard_balance = ($balance_was !== null);
    $write_balance = !$guard_balance || ((int) $balance_was !== $balance);
    $guard_notes = array_key_exists('notes_was', $save);

    $params = $write_balance ? array((string) $balance) : array();
    $params = array_merge($params, array((string) $save['expiration_date'], (string) $save['notes'], (string) (int) $user_id, (string) $id));

    if ($write_balance && $guard_balance) {
        $params[] = (string) (int) $balance_was;
    }

    if ($guard_notes) {
        $params[] = (string) $save['notes_was'];
    }

    $done = db_q(
        "UPDATE gift_cards
        SET
            " . ($write_balance ? "balance = ?," : '') . "
            " . ((function_exists('pg_credit_ready') && pg_credit_ready()) ? pg_credit_expires_at_sql((string) $save['expiration_date']) : '') . "
            expiration_date = ?,
            notes = ?,
            last_modified_user_id = ?,
            last_modified_timestamp = UNIX_TIMESTAMP()
        WHERE id = ?"
        . (($write_balance && $guard_balance) ? " AND balance = ?" : '')
        . ($guard_notes ? " AND notes = ?" : ''),
        $params);

    $affected = $done ? (int) mysqli_affected_rows(db::$con) : -1;
    $stored = db_item("SELECT balance, notes FROM gift_cards WHERE id = '" . $id . "'");

    return pg_gift_card_form_write_result($affected, $stored, $save, $write_balance);
}

/**
 * Whether a gift card's save landed (pg_gift_card_form_write()). A row the
 * UPDATE changed landed. One it left alone either already held these values
 * (saved twice within a second) or failed a guard, which the row read
 * afterwards tells. Pure.
 *
 * @param int        $affected      rows the UPDATE changed, -1 when it failed
 * @param array|null $stored        balance and notes read after it
 * @param array      $save          the values written
 * @param bool       $write_balance whether the balance was part of the write
 * @return array 'ok', 'field', 'balance' as pg_gift_card_form_write() returns them
 */
function pg_gift_card_form_write_result($affected, $stored, array $save, $write_balance)
{
    if (($affected < 0) || !is_array($stored)) {
        return array('ok' => false, 'field' => '', 'balance' => is_array($stored) ? (int) $stored['balance'] : 0);
    }

    $result = array('ok' => true, 'field' => '', 'balance' => (int) $stored['balance']);

    if ($affected > 0) {
        return $result;
    }

    if ($write_balance && ((int) $stored['balance'] !== (int) $save['balance'])) {
        return array('ok' => false, 'field' => 'balance') + $result;
    }

    if (array_key_exists('notes_was', $save) && ((string) $stored['notes'] !== (string) $save['notes'])) {
        return array('ok' => false, 'field' => 'notes') + $result;
    }

    return $result;
}
