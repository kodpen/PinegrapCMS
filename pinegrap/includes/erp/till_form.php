<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the till form, shared by the create and the edit screen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/bank_number.php');

/**
 * The fields a till or bank account is described by.
 *
 * @param liveform $liveform
 * @param bool     $currency_locked  The till already has movements, so its
 *                                   currency is shown but cannot be changed.
 * @param bool     $with_status      false leaves the Status field out: the
 *                                   create screen draws it in its status
 *                                   column (erp_till_form_status_card()).
 * @param string   $opening_lock_note  erp_till_opening_lock_note(): when set,
 *                                   the period lock holds the opening figure,
 *                                   so the field is read only with this
 *                                   sentence under it.
 * @return string  HTML
 */
function erp_till_form_cards($liveform, $currency_locked = false, $with_status = true, $opening_lock_note = '')
{
    $opening_attributes = array(
        'type' => 'text', 'id' => 'opening_balance', 'name' => 'opening_balance',
        'class' => 'form-ghost text-end', 'maxlength' => (string) erp_amount_box_width(),
        'inputmode' => 'decimal', 'autocomplete' => 'off');
    if ($opening_lock_note !== '') {
        $opening_attributes['readonly'] = 'readonly';
        $opening_attributes['aria-describedby'] = 'opening_balance_lock_note';
    }

    $kind_options = array();
    $kind_options[lang('Cash')] = 'cash';
    $kind_options[lang('Bank')] = 'bank';
    $kind_options[lang('Card terminal')] = 'pos';
    $kind_options[lang('Credit card')] = 'credit_card';

    $number_options = array();
    $number_options[lang('IBAN')] = 'iban';
    $number_options[lang('Account number')] = 'account';

    return '
    <div class="card my-7">
        <h2 class="card-header bg-reset border-0 pg-title-section">
            ' . lang('Till or Bank Account') . '
        </h2>
        <div class="card-body">
            <div class="row">
                <div class="col-12 my-3">
                    <label for="name" class="form-label">' . lang('Name') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'name', 'name' => 'name',
                        'class' => 'form-control', 'maxlength' => '100',
                        'autocomplete' => 'off', 'required' => 'required')) . '
                </div>
                <div class="col-12 ' . ($with_status ? 'md:col-6' : 'pg-field-span-6') . ' my-3">
                    <label for="kind" class="form-label">' . lang('Type') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'select', 'id' => 'kind', 'name' => 'kind',
                        'class' => 'form-control', 'options' => $kind_options)) . '
                </div>' . ($with_status ? '
                <div class="col-12 md:col-6 my-3">
                    <label for="is_active" class="form-label">' . lang('Status') . '</label>
                    ' . erp_till_form_status_field($liveform) . '
                </div>' : '') . '
            </div>
            <div class="row">
                <div class="col-12 my-3">
                    <label for="bank_name" class="form-label">' . lang('Bank') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'bank_name', 'name' => 'bank_name',
                        'class' => 'form-control', 'maxlength' => '100', 'autocomplete' => 'off')) . '
                </div>
                <div class="col-12 md:col-4 my-3">
                    <label for="number_kind" class="form-label">' . lang('The account has') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'select', 'id' => 'number_kind', 'name' => 'number_kind',
                        'class' => 'form-control', 'options' => $number_options)) . '
                </div>
                <div class="col-12 md:col-8 my-3">
                    <label for="iban" class="form-label">' . lang('IBAN or account number') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'iban', 'name' => 'iban',
                        'class' => 'form-control', 'maxlength' => '42', 'autocomplete' => 'off',
                        'spellcheck' => 'false', 'autocapitalize' => 'characters')) . '
                </div>' . (erp_till_codes_ready() ? '
                <div class="col-12 md:col-6 my-3">
                    <label for="routing_code" class="form-label">' . h(pg_bank_country_rules(erp_default_country_code())['code']) . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'routing_code', 'name' => 'routing_code',
                        'class' => 'form-control', 'maxlength' => '34', 'autocomplete' => 'off',
                        'spellcheck' => 'false', 'autocapitalize' => 'characters')) . '
                </div>
                <div class="col-12 md:col-6 my-3">
                    <label for="swift_code" class="form-label">' . lang('SWIFT code') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'swift_code', 'name' => 'swift_code',
                        'class' => 'form-control', 'maxlength' => '14', 'autocomplete' => 'off',
                        'spellcheck' => 'false', 'autocapitalize' => 'characters')) . '
                </div>' : '') . '
                <div class="col-12 md:col-4 my-3">
                    <label for="opening_balance" class="form-label">' . lang('Opening Balance') . '</label>
                    <label class="form-control form-adorn form-adorn-end">
                        <span class="form-adorn-text text-truncate" aria-hidden="true">' . (erp_fx_enabled() ? lang('in the till currency') : BASE_CURRENCY_SYMBOL) . '</span>
                        ' . $liveform->output_field($opening_attributes) . '
                    </label>
                    <div class="form-text">' . lang('What was in it before the first movement was recorded here.') . '</div>
                </div>' . (($opening_lock_note !== '') ? '
                <!-- The lock sentence is long, so it takes the full width under the field. -->
                <div class="col-12 mb-3">
                    <div class="form-text mt-0" id="opening_balance_lock_note"><i class="bi bi-lock me-2" aria-hidden="true"></i>' . h($opening_lock_note) . '</div>
                </div>' : '') . '
            </div>
            ' . erp_currency_form_row($liveform, $currency_locked, lang('The currency the till or bank account holds. Every movement through it is in this currency.')) . '
        </div>
    </div>';
}

/**
 * The Active / Passive select of a till.
 *
 * @param liveform $liveform
 * @return string  HTML
 */
function erp_till_form_status_field($liveform)
{
    $active_options = array();
    $active_options[lang('Active')] = '1';
    $active_options[lang('Passive')] = '0';

    return $liveform->output_field(array(
        'type' => 'select', 'id' => 'is_active', 'name' => 'is_active',
        'class' => 'form-control', 'options' => $active_options));
}

/**
 * The Status card of the create screen's status column: the one field that
 * says whether the new till takes movements, with what passive means.
 *
 * @param liveform $liveform
 * @return string  HTML
 */
function erp_till_form_status_card($liveform)
{
    return '
    <div class="card my-7">
        <h2 class="card-header bg-reset border-0 pg-title-section">
            ' . lang('Status') . '
        </h2>
        <div class="card-body pt-0">
            <label for="is_active" class="form-label">' . lang('Status') . '</label>
            ' . erp_till_form_status_field($liveform) . '
            <div class="form-text">' . lang('A passive till keeps its history but takes no new receipt, payment or transfer.') . '</div>
        </div>
    </div>';
}

/**
 * Whether the tills have their two codes: a site whose files are newer than
 * its database has neither the fields nor the columns until its upgrade ran.
 *
 * @return bool
 */
function erp_till_codes_ready()
{
    return pg_schema_has('erp_cash_accounts', 'swift_code') && pg_schema_has('erp_cash_accounts', 'routing_code');
}

/**
 * What the form's number select stands on: what the till holds, or where it
 * holds nothing, what the banks of the store's country use.
 *
 * @param string $number  erp_cash_accounts.iban, '' for a new till
 * @param string $country the store's, two letters or ''
 * @return string iban | account
 */
function erp_till_number_choice($number, $country)
{
    $kind = pg_bank_number_kind($number);

    // Words without a digit are no IBAN either.
    if (trim((string) $number) !== '') {
        return ($kind === 'iban') ? 'iban' : 'account';
    }

    return pg_bank_country_rules($country)['iban'] ? 'iban' : 'account';
}

/**
 * Marks what is wrong with the bank details of the posted form, each on its
 * own field.
 *
 * @param liveform $liveform
 * @return void
 */
function erp_till_bank_check($liveform)
{
    $refusals = array(
        'iban' => pg_bank_number_refusal($liveform->get_field_value('iban'), (string) $liveform->get_field_value('number_kind')),
    );

    if (erp_till_codes_ready()) {
        $refusals['routing_code'] = pg_bank_text_refusal($liveform->get_field_value('routing_code'), pg_bank_country_rules(erp_default_country_code())['code']);
        $refusals['swift_code'] = pg_bank_swift_refusal($liveform->get_field_value('swift_code'));
    }

    foreach ($refusals as $field => $refusal) {
        if ($refusal !== '') {
            $liveform->mark_error($field, h($refusal));
        }
    }
}

/**
 * The bank details of the posted form as assignments of an INSERT or UPDATE
 * of erp_cash_accounts, once erp_till_bank_check() found nothing.
 *
 * @param liveform $liveform
 * @return string SQL
 */
function erp_till_bank_sql($liveform)
{
    $values = array(
        'iban' => pg_bank_number_stored($liveform->get_field_value('iban')),
        'bank_name' => trim((string) $liveform->get_field_value('bank_name')),
    );

    if (erp_till_codes_ready()) {
        $values['swift_code'] = pg_bank_swift_stored($liveform->get_field_value('swift_code'));
        $values['routing_code'] = trim((string) $liveform->get_field_value('routing_code'));
    }

    $sql = array();

    foreach ($values as $column => $value) {
        $sql[] = $column . " = '" . escape($value) . "'";
    }

    return implode(', ', $sql);
}

/**
 * Why an opening balance is refused, or ''. Empty is allowed and saves 0.
 *
 * erp_kurus() reads anything without digits as 0, so a typo ("abc",
 * "1O0,00") would silently replace the figure; only a number, with an
 * optional leading minus and its thousands and decimal marks, passes, and
 * none larger than the ERP books (erp_amount_too_large_refusal()).
 *
 * @param string $value
 * @return string
 */
function erp_till_opening_refusal($value)
{
    $value = trim((string) $value);

    if (($value === '') || preg_match('/^-?\s*[0-9][0-9., ]*$/', $value)) {
        return erp_amount_too_large_refusal(erp_kurus($value));
    }

    return lang('Enter the opening balance as a number.');
}

/**
 * Why a till's opening figure is held by the period lock, or ''.
 *
 * Every balance of the till's book rests on the opening figure, so once a
 * movement of the till lies on or before the lock date the figure is part
 * of what was filed and must not change. A till whose first movement is
 * after the lock, or that has none, keeps a free opening figure.
 *
 * @param string $lock_date            Y-m-d, or '' / 0000-00-00 for no lock.
 * @param string $first_movement_date  Y-m-d of the till's earliest movement, or ''.
 * @return string
 */
function erp_till_opening_lock_note($lock_date, $first_movement_date)
{
    $lock_date = (string) $lock_date;
    $first_movement_date = (string) $first_movement_date;

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $lock_date) || ($lock_date <= '0000-00-00')
        || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $first_movement_date)
        || ($first_movement_date > $lock_date)) {
        return '';
    }

    return lang(array(
        'string' => 'The books are locked up to {var:1} and this till has movements in the locked period, so its opening balance cannot change. Enter the difference as a receipt or a payment dated after the lock, or ask whoever keeps the books to move the lock.',
        'vars' => array(prepare_form_data_for_output($lock_date, 'date', false)),
    ));
}

/**
 * Why a new opening figure is refused under the period lock, or ''.
 *
 * The same figure saved again passes, so the name, type, IBAN and status of
 * a held till can still be saved. No correction movement is written.
 *
 * @param string $lock_date
 * @param string $first_movement_date
 * @param int    $stored_opening  Minor units, as stored.
 * @param int    $sent_opening    Minor units, as posted (erp_kurus()).
 * @return string
 */
function erp_till_opening_lock_refusal($lock_date, $first_movement_date, $stored_opening, $sent_opening)
{
    if ((int) $stored_opening === (int) $sent_opening) {
        return '';
    }

    return erp_till_opening_lock_note($lock_date, $first_movement_date);
}

/**
 * The two days a till's Cash Book is read between, from what the screen
 * sent. Each day is read by the reports' own reader, erp_profit_period(), one
 * at a time: it cuts a pair at two years, for reports that read every line,
 * and a book has no such limit.
 *
 * Both empty is the whole book. An empty first day is the first movement's
 * day; an empty last day is today, or the last movement's day when that is
 * later. Two days the wrong way round are swapped.
 *
 * @param string      $from            Y-m-d, or ''
 * @param string      $to              Y-m-d, or ''
 * @param string      $first_movement  Y-m-d of the till's earliest movement, or ''
 * @param string      $last_movement   Y-m-d of its latest movement, or ''
 * @param string|null $today           Y-m-d, today when null
 * @return array ['from', 'to', 'error']; from and to are '' for the whole book
 */
function erp_till_book_period($from, $to, $first_movement, $last_movement, $today = null)
{
    $today = ($today === null) ? date('Y-m-d') : (string) $today;
    $days = array();

    foreach (array((string) $from, (string) $to) as $day) {
        if ($day === '') {
            continue;
        }

        $read = erp_profit_period(array('range' => 'dates', 'from' => $day, 'to' => $day), $today);

        if ($read['error'] !== '') {
            return array('from' => '', 'to' => '', 'error' => $read['error']);
        }

        $days[] = $read['from'];
    }

    if (empty($days)) {
        return array('from' => '', 'to' => '', 'error' => '');
    }

    if ((string) $to === '') {
        $days[] = max($days[0], $today, (string) $last_movement);
    } elseif ((string) $from === '') {
        $first_movement = (string) $first_movement;
        $days[] = ($first_movement > '0000-00-00') ? min($days[0], $first_movement) : $days[0];
    }

    return array('from' => min($days), 'to' => max($days), 'error' => '');
}

/**
 * The movements of a Cash Book, each with the till's balance after it.
 *
 * @param int   $start      Minor units before the first of them: the opening
 *                          figure, or the balance brought forward to a period.
 * @param array $movements  direction and amount, in the book's order
 * @return array ['rows' => the movements with 'running', 'closing' => int]
 */
function erp_till_book_rows($start, $movements)
{
    $running = (int) $start;
    $rows = array();

    foreach ($movements as $movement) {
        $running += ((string) $movement['direction'] === 'in') ? (int) $movement['amount'] : -(int) $movement['amount'];
        $movement['running'] = $running;
        $rows[] = $movement;
    }

    return array('rows' => $rows, 'closing' => $running);
}
