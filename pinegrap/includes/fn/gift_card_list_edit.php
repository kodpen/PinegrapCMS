<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The All Gift Cards list (view_gift_cards.php) and its quick edit: the
 * balance, the expiration date and the notes are fields, checked by the
 * gift card screen's (edit_gift_card.php) own check and written by its own
 * save (includes/forms/gift_card_form.php); the balance only over the one
 * its cell opened with, the notes keep their lines. Store credit changes
 * only on the screen.
 *
 * Loaded where it is needed (require_once), not by functions.php; it needs
 * includes/forms/gift_card_form.php.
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
 * The quick edit fields, keyed by the list's column. The balance is typed
 * as on the screen and written only over the balance its cell opened with
 * (pg_gift_card_quick_balance_was()), so a redemption made after the list
 * was drawn is not put back. The expiration date is typed in the site's
 * date order, blank for none. Pure but for lang().
 *
 * @return array field => definition
 */
function pg_gift_card_edit_columns()
{
    return array(
        'balance' => array('type' => 'money', 'label' => lang('Balance')),
        'expiration_date' => array('type' => 'text', 'label' => lang('Expiration Date'), 'max' => 20),
        'notes' => array('type' => 'textarea', 'label' => lang('Notes')),
    );
}

/**
 * Whether a gift card's cell changes on the list. Store credit (a card bound
 * to a customer, credit_user_id > 0) changes only on the gift card's screen,
 * which records a balance change in the audit trail. Pure.
 *
 * @param array  $gift_card a row of pg_gift_card_list_sql()
 * @param string $field
 * @return bool
 */
function pg_gift_card_quick_cell_editable($gift_card, $field)
{
    return array_key_exists($field, pg_gift_card_edit_columns()) && ((int) ($gift_card['credit_user_id'] ?? 0) <= 0);
}

/**
 * The value a field (or the screen form's balance) opens with, as the gift
 * card screen shows it: the balance in the panel language's separators, the
 * expiration date in the site's date order (blank when it never expires).
 *
 * @param array  $gift_card a gift_cards row
 * @param string $field
 * @return string
 */
function pg_gift_card_quick_value($gift_card, $field)
{
    $stored = $gift_card[$field] ?? '';

    switch ($field) {
        case 'balance':
            return pg_format_input_amount(((int) $stored) / 100);

        case 'expiration_date':
            return (((string) $stored === '') || ((string) $stored === '0000-00-00')) ? '' : (string) prepare_form_data_for_output((string) $stored, 'date', false);
    }

    return (string) $stored;
}

/**
 * The fields of the gift card screen's form for one quick edit: the stored
 * card as the screen opens it, with the one change laid over it.
 *
 * @param array  $gift_card a gift_cards row
 * @param string $field     a key of pg_gift_card_edit_columns()
 * @param mixed  $value     as pg_list_edit_parse() read it
 * @return array form field => value
 */
function pg_gift_card_quick_form_values($gift_card, $field, $value)
{
    // The screen's check requires the balance whichever field changes.
    $values = array('balance' => pg_gift_card_quick_value($gift_card, 'balance'));

    foreach (array_keys(pg_gift_card_edit_columns()) as $key) {
        $values[$key] = pg_gift_card_quick_value($gift_card, $key);
    }

    if (array_key_exists($field, pg_gift_card_edit_columns())) {
        $values[$field] = (string) $value;
    }

    return $values;
}

/**
 * The balance a quick edit may be written over, in minor units (the
 * screen's balance_was): for the balance, the one its cell opened with, so
 * a card spent since the list was drawn refuses the write; for another
 * field, the stored one, which leaves the balance alone. Null when a
 * balance edit does not carry a readable one: it is refused, never written
 * blind. Pure.
 *
 * @param string      $field  the edited field
 * @param string|null $was    the value the cell opened with (pg_list_edit_was())
 * @param int         $stored the balance read now, in minor units
 * @return int|null
 */
function pg_gift_card_quick_balance_was($field, $was, $stored)
{
    if ($field !== 'balance') {
        return (int) $stored;
    }

    $amount = ($was === null) ? '' : pg_normalize_amount($was);

    return (($amount !== '') && is_numeric($amount) && ($amount >= 0)) ? (int) round($amount * 100) : null;
}

/**
 * The notes a quick edit may be written over (the screen's notes_was): for
 * the notes, the stored ones only while they are the ones the cell opened
 * with, so a line a cancelled order added since the list was drawn is not
 * overwritten; for another field, or a page that did not send them, the
 * stored ones. Line ends are compared as "\n": the page reads a stored
 * "\r\n" as "\n". Null when the notes changed meanwhile. Pure.
 *
 * @param string      $field  the edited field
 * @param string|null $was    the value the cell opened with (pg_list_edit_was())
 * @param string      $stored the notes read now
 * @return string|null
 */
function pg_gift_card_quick_notes_was($field, $was, $stored)
{
    $stored = (string) $stored;

    if (($field !== 'notes') || ($was === null)) {
        return $stored;
    }

    $lines = function ($text) {
        return trim(preg_replace('/\r\n?/', "\n", (string) $text));
    };

    return ($lines($was) === $lines($stored)) ? $stored : null;
}

/**
 * The list's query, without its ORDER BY.
 *
 * @param int $id one gift card only, 0 for all
 * @return string
 */
function pg_gift_card_list_sql($id = 0)
{
    return "SELECT
            gift_cards.id,
            gift_cards.code,
            gift_cards.amount,
            gift_cards.expiration_date,
            gift_cards.balance,
            gift_cards.notes,
            gift_cards.from_name,
            gift_cards.recipient_email_address,
            gift_cards.delivery_date,
            created_user.user_username AS created_username,
            gift_cards.created_timestamp,
            last_modified_user.user_username AS last_modified_username,
            gift_cards.last_modified_timestamp,
            " . (pg_credit_ready() ? 'gift_cards.user_id' : '0') . " AS credit_user_id
        FROM gift_cards
        LEFT JOIN user AS created_user ON gift_cards.created_user_id = created_user.user_id
        LEFT JOIN user AS last_modified_user ON gift_cards.last_modified_user_id = last_modified_user.user_id"
        . (((int) $id > 0) ? "
        WHERE gift_cards.id = '" . (int) $id . "'
        LIMIT 1" : '');
}

/**
 * The notes and Last Modified cells, drawn the one way the list and the
 * answer to an edit both use.
 *
 * @param array $gift_card a gift_cards row with notes,
 *                         last_modified_timestamp and last_modified_username
 *                         (empty when nobody is recorded)
 * @return array 'notes' and 'last_modified' => array('html', 'class')
 */
function pg_gift_card_list_cells($gift_card)
{
    $username = (string) ($gift_card['last_modified_username'] ?? '');

    return array(
        // Wrapped in a box of its own width: the list's cells do not wrap,
        // so a long note pushed the other columns off the screen.
        'notes'         => array('html' => '<div class="text-wrap text-break" style="max-width:20rem;">' . nl2br(h((string) $gift_card['notes'])) . '</div>', 'class' => 'align-middle text-wrap'),
        'last_modified' => array(
            'html'  => get_relative_time(array('timestamp' => $gift_card['last_modified_timestamp']))
                . (($username !== '') ? ' ' . lang(array('string' => 'by {var:1}', 'vars' => array(h($username)))) : ''),
            'class' => 'align-middle',
        ),
    );
}

/**
 * A gift card's cells on the list, with their quick edit attributes: the
 * code, green while the card has a balance and has not expired, red with the
 * reason under it otherwise, is the link to the gift card.
 *
 * @param array  $gift_card  a row of pg_gift_card_list_sql()
 * @param string $today      Y-m-d
 * @param array  $quick_edit pg_gift_card_edit_columns(), empty without quick edit
 * @return array key => pg_list_cell()
 */
function pg_gift_card_list_row_cells($gift_card, $today, array $quick_edit)
{
    $id = (int) $gift_card['id'];
    $no_expiry = ((string) $gift_card['expiration_date'] === '0000-00-00') || ((string) $gift_card['expiration_date'] === '');
    $expired = !$no_expiry && ((string) $gift_card['expiration_date'] < $today);

    if ($gift_card['balance'] && !$expired) {
        $status_class = 'status_enabled fg-success';
        $state = '';
    } else {
        $status_class = 'status_disabled fg-danger';
        $state = $expired ? pg_list_status_word(lang('Expired')) : pg_list_status_word(lang('No balance'));
    }

    // A card bound to a customer is store credit, not a sold gift card.
    if ((int) ($gift_card['credit_user_id'] ?? 0) > 0) {
        $state .= pg_list_status_word(lang('Store credit'));
    }

    // The code as stored (no dashes), unseen but read by the list's search:
    // the API returns it so, and a customer reads it out so.
    $raw_code = '<span hidden>' . h($gift_card['code']) . '</span>';

    $expires = $no_expiry ? 0 : strtotime((string) $gift_card['expiration_date']);
    $from_name = '';
    $delivery_date = '';
    $delivery = 0;

    // A card with a recipient says who sent it and when it goes out.
    if ((string) $gift_card['recipient_email_address'] !== '') {
        $from_name = ((string) $gift_card['from_name'] !== '') ? h($gift_card['from_name']) : h(lang('Anonymous'));

        if ((string) $gift_card['delivery_date'] === '0000-00-00') {
            $delivery_date = h(lang('Immediate'));
        } else {
            $delivery = strtotime((string) $gift_card['delivery_date']);
            $delivery_date = get_absolute_time(array('timestamp' => $delivery, 'type' => 'date'));
        }
    }

    $attributes = function ($field, array $more = array()) use ($gift_card, $quick_edit, $id) {
        if (!$quick_edit || !pg_gift_card_quick_cell_editable($gift_card, $field)) {
            return $more;
        }

        return $more + pg_list_edit_cell_attributes($quick_edit, $field, $id, pg_gift_card_quick_value($gift_card, $field));
    };

    $cells = pg_gift_card_list_cells($gift_card);

    $row = array(
        'code' => pg_list_cell(pg_commerce_list_open_link('edit_gift_card.php?id=' . $id, '<span class="badge fw-lighter ' . $status_class . '">' . output_gift_card_code($gift_card['code']) . '</span>') . $raw_code . $state, 'align-middle', array('data-pg-sort-value' => (string) $gift_card['code'])),
        'balance' => pg_list_cell('<span class="badge theme-secondary fw-lighter">' . pg_format_money($gift_card['balance'] / 100, BASE_CURRENCY_SYMBOL) . '</span>', 'align-middle', $attributes('balance', array('data-pg-sort-value' => (string) (int) $gift_card['balance']))),
        'original_amount' => pg_list_cell('<span class="badge theme-primary fw-lighter">' . pg_format_money($gift_card['amount'] / 100, BASE_CURRENCY_SYMBOL) . '</span>', 'align-middle', array('data-pg-sort-value' => (string) (int) $gift_card['amount'])),
        'expiration_date' => pg_list_cell($expires ? get_absolute_time(array('timestamp' => $expires, 'type' => 'date')) : '', 'align-middle', $attributes('expiration_date', array('data-pg-sort-value' => (string) (int) $expires))),
        'notes' => pg_list_cell($cells['notes']['html'], $cells['notes']['class'], $attributes('notes')),
        'from' => pg_list_cell($from_name),
        'recipient' => pg_list_cell(h($gift_card['recipient_email_address'])),
        'delivery_date' => pg_list_cell($delivery_date, 'align-middle', array('data-pg-sort-value' => (string) (int) $delivery)),
        'created' => pg_list_cell(pg_list_when($gift_card['created_timestamp'], (string) $gift_card['created_username']), 'align-middle', array('data-pg-sort-value' => (string) (int) $gift_card['created_timestamp'])),
        'last_modified' => pg_list_cell($cells['last_modified']['html'], $cells['last_modified']['class'], array('data-pg-sort-value' => (string) (int) $gift_card['last_modified_timestamp'])),
    );

    // What "Export this view to Excel" writes: the amounts in the site's
    // currency, the days as dates and the moments. An immediate delivery
    // keeps its word.
    $row['balance'] = pg_list_cell_export($row['balance'], 'money', (int) $gift_card['balance']);
    $row['original_amount'] = pg_list_cell_export($row['original_amount'], 'money', (int) $gift_card['amount']);
    $row['expiration_date'] = pg_list_cell_export($row['expiration_date'], 'date', $no_expiry ? null : (string) $gift_card['expiration_date']);

    if ($delivery || ((string) $gift_card['recipient_email_address'] === '')) {
        $row['delivery_date'] = pg_list_cell_export($row['delivery_date'], 'date', $delivery ? (string) $gift_card['delivery_date'] : null);
    }

    $row['created'] = pg_list_cell_export($row['created'], 'datetime', (int) $gift_card['created_timestamp'] ?: null);
    $row['last_modified'] = pg_list_cell_export($row['last_modified'], 'datetime', (int) $gift_card['last_modified_timestamp'] ?: null);

    return $row;
}

/**
 * The quick edit answer from a gift card read again: the edited cell and
 * every other cell of the row (the code's colour follows the expiration
 * date; Last Modified follows every change), each with the
 * value its field opens with and the value it sorts by.
 *
 * @param array  $cells pg_gift_card_list_row_cells()
 * @param string $field the edited cell's column
 * @return array
 */
function pg_gift_card_quick_saved(array $cells, $field)
{
    $view = function ($cell) {
        $out = array('html' => $cell['html'], 'class' => $cell['class']);

        if (isset($cell['attributes']['data-pg-edit-value'])) {
            $out['value'] = (string) $cell['attributes']['data-pg-edit-value'];
        }

        // The browser sorts the printed rows by data-pg-sort-value: without
        // the new one a changed amount or date keeps its old place.
        if (isset($cell['attributes']['data-pg-sort-value'])) {
            $out['sort'] = (string) $cell['attributes']['data-pg-sort-value'];
        }

        return $out;
    };

    $answer = array('ok' => true) + $view($cells[$field]);
    $answer['value'] = $answer['value'] ?? '';
    $answer['cells'] = array();

    foreach ($cells as $key => $cell) {
        if ($key !== $field) {
            $answer['cells'][$key] = $view($cell);
        }
    }

    return $answer;
}

/**
 * The Site Log line of a quick edit. The card is named by its last four
 * characters (pg_gift_card_log_code()): the code is the card's money, and
 * the log is read by the site_log:read API scope, the dashboard feed and
 * the user screen. Pure but for lang().
 *
 * @param string $code  the stored code
 * @param string $label the changed column's label
 * @param string $from  the value before, as its field shows it
 * @param string $to    the value after
 * @return string
 */
function pg_gift_card_quick_log_line($code, $label, $from, $to)
{
    return lang(array(
        'string' => 'gift card ({var:1}) was changed on the gift card list: {var:2} from "{var:3}" to "{var:4}"',
        'vars'   => array(pg_gift_card_log_code($code), (string) $label, (string) $from, (string) $to),
    ));
}

/**
 * Whether a quick edit changes anything. The balance is compared with
 * balance_was, the one the operator saw: typing again the amount a cell
 * showed after an order spent part of the card is no change, and logging
 * it, with Last Modified stamped, told of a balance change that was never
 * written. Pure.
 *
 * @param array $save      'balance', 'balance_was' (minor units),
 *                         'expiration_date', 'notes'
 * @param array $gift_card the row read (expiration_date, notes)
 * @return bool
 */
function pg_gift_card_quick_changes(array $save, array $gift_card)
{
    $stored_expiration = ((string) $gift_card['expiration_date'] === '') ? '0000-00-00' : (string) $gift_card['expiration_date'];

    return ((int) $save['balance'] !== (int) $save['balance_was'])
        || ((string) $save['expiration_date'] !== $stored_expiration)
        || ((string) $save['notes'] !== (string) $gift_card['notes']);
}

/**
 * Writes one value changed on the list through the gift card screen's own
 * check (pg_gift_card_form_check(): a balance of 0 or above, a real
 * expiration date or blank) and save (pg_gift_card_form_write(): a typed
 * balance only over the one its cell opened with, else the balance is left
 * alone; the notes only over the ones their cell opened with,
 * pg_gift_card_quick_notes_was()). The same values again write
 * nothing.
 *
 * @param int    $id
 * @param string $field      a key of pg_gift_card_edit_columns()
 * @param mixed  $value      as pg_list_edit_parse() read it
 * @param int    $user_id
 * @param array  $quick_edit pg_gift_card_edit_columns()
 * @param string|null $was   the value the cell opened with (pg_list_edit_was())
 * @return array the answer for pg_list_edit_reply()
 */
function pg_gift_card_quick_update($id, $field, $value, $user_id, array $quick_edit, $was = null)
{
    $id = (int) $id;

    $refuse = function ($message, $code = 'invalid') {
        return array('ok' => false, 'code' => $code, 'message' => (string) $message);
    };

    $gift_card = db_item(pg_gift_card_list_sql($id));

    if (!$gift_card) {
        return $refuse(lang('Record not found.'), 'not_found');
    }

    if ((int) $gift_card['credit_user_id'] > 0) {
        return $refuse(lang('Store credit changes on the gift card\'s screen, which records it in the audit trail.'), 'locked');
    }

    if (!pg_gift_card_quick_cell_editable($gift_card, $field)) {
        return $refuse(lang('This column cannot be changed here.'));
    }

    $balance_was = pg_gift_card_quick_balance_was($field, $was, (int) $gift_card['balance']);

    $notes_was = pg_gift_card_quick_notes_was($field, $was, (string) $gift_card['notes']);

    if (($balance_was === null) || ($notes_was === null)) {
        return $refuse(lang('The gift card changed in the meantime. Reload the list and try again.'), 'changed');
    }

    $form = new liveform('gift_card_quick_edit');
    $form->remove_form();

    foreach (pg_gift_card_quick_form_values($gift_card, $field, $value) as $form_field => $form_value) {
        $form->assign_field_value($form_field, $form_value);
    }

    $amount = pg_gift_card_form_check($form, 'edit');

    if ($form->check_form_errors()) {
        $messages = array_values(array_filter($form->field_error_texts(), 'strlen'));
        $form->remove_form();

        return $refuse($messages ? html_entity_decode(strip_tags($messages[0]), ENT_QUOTES, 'UTF-8') : lang('The value could not be saved.'));
    }

    $save = array(
        'balance' => (int) round($amount * 100),
        'balance_was' => $balance_was,
        'expiration_date' => pg_gift_card_form_expiration($form->get_field_value('expiration_date')),
        'notes' => (string) $form->get_field_value('notes'),
        'notes_was' => $notes_was,
    );
    $form->remove_form();

    if (pg_gift_card_quick_changes($save, $gift_card)) {
        $written = pg_gift_card_form_write($id, $save, $user_id);

        if (!$written['ok']) {
            return ($written['field'] === '')
                ? $refuse(lang('The value could not be saved.'))
                : $refuse(lang('The gift card changed in the meantime. Reload the list and try again.'), 'changed');
        }

        log_activity(
            pg_gift_card_quick_log_line($gift_card['code'], (string) ($quick_edit[$field]['label'] ?? $field), pg_gift_card_quick_value($gift_card, $field), ($field === 'balance') ? pg_gift_card_quick_value(array('balance' => $save['balance']), 'balance') : (string) $value),
            $_SESSION['sessionusername'] ?? '');

        $gift_card = db_item(pg_gift_card_list_sql($id));

        if (!$gift_card) {
            return $refuse(lang('Record not found.'), 'not_found');
        }
    }

    return pg_gift_card_quick_saved(pg_gift_card_list_row_cells($gift_card, date('Y-m-d'), $quick_edit), $field);
}
