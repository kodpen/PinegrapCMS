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
        'class' => 'form-ghost text-end', 'maxlength' => '15',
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
                <div class="col-12 md:col-6 my-3">
                    <label for="iban" class="form-label">' . lang('IBAN') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'iban', 'name' => 'iban',
                        'class' => 'form-control', 'maxlength' => '42', 'autocomplete' => 'off',
                        'spellcheck' => 'false', 'autocapitalize' => 'characters')) . '
                </div>
                <div class="col-12 md:col-3 my-3">
                    <label for="opening_balance" class="form-label">' . lang('Opening Balance') . '</label>
                    <label class="form-control form-adorn form-adorn-end">
                        <span class="form-adorn-text" aria-hidden="true">' . (erp_fx_enabled() ? lang('in the till currency') : BASE_CURRENCY_SYMBOL) . '</span>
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
 * An IBAN as it is stored: upper case, without the spaces it is written in.
 *
 * @param string $iban
 * @return string
 */
function erp_till_iban_normalise($iban)
{
    $clean = preg_replace('/\s+/u', '', (string) $iban);

    // Not valid UTF-8: kept as typed, so the check refuses it rather than
    // reading it as empty.
    return strtoupper(($clean === null) ? (string) $iban : $clean);
}

/**
 * Why an IBAN is refused, or ''. Empty is allowed (a drawer has none).
 *
 * The ISO 13616 shape (two letters, two check digits, 11 to 30 letters and
 * digits) and the mod-97 check: the four leading characters go to the end,
 * each letter becomes two digits (A = 10 … Z = 35), and the number left
 * must give 1 when divided by 97. It is reduced in chunks, so no big
 * number library is needed.
 *
 * @param string $iban  As typed; normalised here.
 * @return string
 */
function erp_till_iban_refusal($iban)
{
    $iban = erp_till_iban_normalise($iban);

    if ($iban === '') {
        return '';
    }

    $refused = lang('This IBAN is not valid. Check it for a typing mistake.');

    if (!preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/', $iban)) {
        return $refused;
    }

    $digits = '';
    foreach (str_split(substr($iban, 4) . substr($iban, 0, 4)) as $char) {
        $digits .= ctype_digit($char) ? $char : (string) (ord($char) - 55);
    }

    $remainder = 0;
    foreach (str_split($digits, 7) as $chunk) {
        $remainder = (int) (((string) $remainder . $chunk)) % 97;
    }

    return ($remainder === 1) ? '' : $refused;
}

/**
 * Why an opening balance is refused, or ''. Empty is allowed and saves 0.
 *
 * erp_kurus() reads anything without digits as 0, so a typo ("abc",
 * "1O0,00") would silently replace the figure; only a number, with an
 * optional leading minus and its thousands and decimal marks, passes.
 *
 * @param string $value
 * @return string
 */
function erp_till_opening_refusal($value)
{
    $value = trim((string) $value);

    if (($value === '') || preg_match('/^-?\s*[0-9][0-9., ]*$/', $value)) {
        return '';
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
