<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the typed next number of a document series.
 *
 * A firm that moves in during a year goes on with the numbers it issued in
 * its other program. Site Settings › Accounting › Documents takes the next
 * number of each series until the series has issued its first document of the
 * year (ever, with continuous numbers); from then on the number is read only.
 * The year is the one the numbers count in: the firm's fiscal year for the
 * 'year' shape (erp_number_years()).
 *
 * Nothing counts here. A typed number N is written into the series' own
 * counter as last_number = N - 1, under the lock erp_next_number() takes, and
 * erp_next_number() gives it to the first document.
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
 * The most digits a typed number has: what the GİB shape holds and a
 * counter's padding, and well inside the number columns.
 */
if (!defined('ERP_NEXT_NUMBER_DIGITS')) {
    define('ERP_NEXT_NUMBER_DIGITS', 9);
}

/**
 * The series whose next number can be typed, by the key their fields carry.
 *
 * held: the condition that finds the documents holding numbers of the series;
 * invoices and returns share one table, whose unique key begins with the
 * direction. last: the column the last document of a series is found by. A
 * receipt keeps no number column, but its rows are written one after another
 * under the counter's lock, so the one with the highest id holds the highest
 * number. Purchase invoices are not here: the number that counts on them is
 * the supplier's.
 *
 * @return array  key => doc_kind, table, held, label; last where it is not number
 */
function erp_next_number_kinds()
{
    $returns = "direction IN ('sales', 'purchase') AND doc_type = 'return'";

    return array(
        'invoice' => array('doc_kind' => 'sales_invoice', 'table' => 'erp_invoices', 'held' => "direction = 'sales'", 'label' => lang('Next invoice number')),
        'return' => array('doc_kind' => 'sales_return', 'table' => 'erp_invoices', 'held' => $returns, 'label' => lang('Next sales return number')),
        'purchase_return' => array('doc_kind' => 'sales_return', 'table' => 'erp_invoices', 'held' => $returns, 'label' => lang('Next purchase return number')),
        'waybill' => array('doc_kind' => 'waybill', 'table' => 'erp_waybills', 'held' => '', 'label' => lang('Next delivery note number')),
        'quote' => array('doc_kind' => 'proforma', 'table' => 'erp_quotes', 'held' => '', 'label' => lang('Next quote number')),
        'purchase_order' => array('doc_kind' => 'purchase_order', 'table' => 'erp_purchase_orders', 'held' => '', 'label' => lang('Next purchase order number')),
        'receipt' => array('doc_kind' => 'collection', 'table' => 'erp_cash_transactions', 'held' => "doc_type = 'collection'", 'last' => 'id', 'label' => lang('Next receipt number')),
        'payment' => array('doc_kind' => 'payment', 'table' => 'erp_cash_transactions', 'held' => "doc_type = 'payment'", 'last' => 'id', 'label' => lang('Next payment number')),
    );
}

/**
 * The series a kind is numbered in while the invoice series is the one given.
 *
 * @param string $key             of erp_next_number_kinds()
 * @param string $invoice_series
 * @return string  '' without an invoice series
 */
function erp_next_number_series($key, $invoice_series)
{
    $invoice_series = trim((string) $invoice_series);

    if ($invoice_series === '') {
        return '';
    }

    switch ($key) {
        case 'return':
            return erp_return_series($invoice_series);
        case 'purchase_return':
            return erp_return_series(erp_invoice_series('purchase', $invoice_series));
        case 'waybill':
            return erp_waybill_series($invoice_series);
        case 'quote':
            return erp_quote_series($invoice_series);
        case 'purchase_order':
            return erp_purchase_order_series($invoice_series);
        case 'receipt':
            return erp_receipt_series('collection', $invoice_series);
        case 'payment':
            return erp_receipt_series('payment', $invoice_series);
        default:
            return $invoice_series;
    }
}

/**
 * The highest number the documents of a series hold in a counter's year. A
 * cancelled document keeps its number and counts.
 *
 * @param array  $kind    of erp_next_number_kinds()
 * @param string $series
 * @param int    $row     erp_number_years()['row']
 * @return array|null ['number' => int (0 for none; the kind's last column),
 *                    'full' => string]; null when the documents could not be
 *                    read
 */
function erp_next_number_used($kind, $series, $row)
{
    $last = $kind['last'] ?? 'number';
    $result = erp_query("SELECT " . $last . " AS number, full_number FROM " . $kind['table'] . "
        WHERE " . (($kind['held'] !== '') ? $kind['held'] . " AND " : "") . "series = '" . escape($series) . "'
          AND issue_year = '" . (int) $row . "'
        ORDER BY " . $last . " DESC
        LIMIT 1");

    if ($result === false) {
        return null;
    }

    $used = mysqli_fetch_assoc($result);

    return is_array($used)
        ? array('number' => (int) $used['number'], 'full' => (string) $used['full_number'])
        : array('number' => 0, 'full' => '');
}

/**
 * The highest number of a series that stands on an e-document: a provider
 * numbers the document itself, so a document of another series can carry a
 * number of this one. Those numbers have the GİB shape (series, year, nine
 * digits), so a continuous counter never meets them. A supplier's bill
 * carries the supplier's series and is left out.
 *
 * @param string $series
 * @param int    $row     erp_number_years()['row']
 * @return array ['number' => int (0 for none), 'full' => string]
 */
function erp_next_number_official($series, $row)
{
    $none = array('number' => 0, 'full' => '');
    $prefix = $series . (int) $row;

    if ((int) $row === 0) {
        return $none;
    }

    $result = erp_query("SELECT gib_number FROM erp_invoices
        WHERE LEFT(gib_number, " . strlen($prefix) . ") = '" . escape($prefix) . "'
          AND SUBSTRING(gib_number, " . (strlen($prefix) + 1) . ") REGEXP '^[0-9]{9}$'
          AND NOT (direction = 'purchase' AND doc_type = 'invoice')
        ORDER BY gib_number DESC
        LIMIT 1");
    $used = ($result !== false) ? mysqli_fetch_assoc($result) : null;

    return is_array($used)
        ? array('number' => (int) substr((string) $used['gib_number'], strlen($prefix)), 'full' => (string) $used['gib_number'])
        : $none;
}

/**
 * A series' counter in the year the numbering now runs in.
 *
 * The counter is read before the documents: a document saved between the two
 * reads is then seen in the second, and one saved later has moved the counter
 * by the time erp_next_numbers_write() locks it. Not for use inside a
 * transaction, whose plain reads all see its first moment.
 *
 * @param string $key             of erp_next_number_kinds()
 * @param string $invoice_series
 * @param string   $style           gib | year | continuous
 * @param int|null $start           the start of the fiscal year being saved;
 *                                  the firm's when null
 * @return array series, style, year (shown), row (the counter's), start, last,
 *               prefix, padding, used (erp_next_number_used()), error
 */
function erp_next_number_state($key, $invoice_series, $style, $start = null)
{
    $kinds = erp_next_number_kinds();
    $start = ($start === null) ? erp_fiscal_year_start() : (int) $start;
    $years = erp_number_years($style, '', $start);
    $state = array(
        'series' => erp_next_number_series($key, $invoice_series),
        'style' => (string) $style,
        'year' => $years['shown'],
        'row' => $years['row'],
        'start' => $start,
        'last' => 0,
        'prefix' => null,
        'padding' => 9,
        'used' => array('number' => 0, 'full' => ''),
        'error' => '',
    );

    if ($state['series'] === '') {
        return $state;
    }

    $result = erp_query("SELECT last_number, prefix, padding FROM erp_document_series
        WHERE series = '" . escape($state['series']) . "'
          AND doc_kind = '" . escape($kinds[$key]['doc_kind']) . "'
          AND issue_year = '" . (int) $state['row'] . "'
        LIMIT 1");
    $row = ($result !== false) ? mysqli_fetch_assoc($result) : null;

    if (is_array($row)) {
        $state['last'] = (int) $row['last_number'];
        $state['prefix'] = (string) $row['prefix'];
        $state['padding'] = (int) $row['padding'];
    }

    $used = ($result !== false) ? erp_next_number_used($kinds[$key], $state['series'], $state['row']) : null;

    if ($used === null) {
        $state['error'] = lang('The numbers of this series could not be read. Try again in a moment.');
    } else {
        $state['used'] = $used;
    }

    return $state;
}

/**
 * Why the number of a series that has issued a document is read only.
 *
 * @param array $state  erp_next_number_state()
 * @return string
 */
function erp_next_number_locked_text($state)
{
    $year = ($state['style'] === 'year') ? erp_fiscal_year($state['year'], $state['start'])['name'] : (string) $state['year'];

    return ((int) $state['row'] > 0)
        ? lang(array('string' => 'Locked for {var:1}: {var:2} is the last number used in this series, and numbers neither skip nor go back.', 'vars' => array($year, $state['used']['full'])))
        : lang(array('string' => 'Locked: {var:1} is the last number used in this series, and numbers neither skip nor go back.', 'vars' => array($state['used']['full'])));
}

/**
 * What a posted next number changes. Pure but for $official.
 *
 * $was says what the screen drew: "series|counter year|next number". A number
 * nobody changed writes nothing, so a screen left open while the first
 * invoice was issued still saves its other settings. One typed earlier goes
 * along when the series or the shape is changed in the same save and the new
 * counter has not been used, and so does one whose counter moves because the
 * start of the fiscal year is changed in it; a new year begins at 1.
 *
 * @param string        $typed
 * @param string        $was
 * @param array         $state     erp_next_number_state() of the series and
 *                                 the shape being saved; 'now', the counter's
 *                                 year under the settings before the save
 * @param callable|null $official  () => erp_next_number_official()
 * @return array ['number' => int|null, 'error' => string]  null: nothing to
 *               write
 */
function erp_next_number_change($typed, $was, $state, $official = null)
{
    $nothing = array('number' => null, 'error' => '');
    $refuse = function ($error) {
        return array('number' => null, 'error' => $error);
    };
    $typed = trim((string) $typed);
    $digits = preg_match('/^[0-9]+$/D', $typed) ? ltrim($typed, '0') : null;
    $digits = ($typed === '') ? '1' : $digits;

    $drawn = explode('|', (string) $was);
    $known = (count($drawn) === 3);
    $same_series = $known && (strcasecmp($drawn[0], $state['series']) === 0);
    $same_counter = $same_series && ((int) $drawn[1] === (int) $state['row']);
    // The same series in another year, and not because this save moves it: the
    // screen was drawn in a year that has ended since.
    $year_turned = $same_series && !$same_counter && ((int) $drawn[1] > 0) && ((int) $state['row'] > 0)
        && ((int) $drawn[1] !== (int) ($state['now'] ?? 0));
    $used = (int) $state['used']['number'] > 0;

    if ($known && ($digits === (($drawn[2] === '') ? '1' : $drawn[2]))) {
        if ($same_counter || $year_turned || $used || ((int) $drawn[2] <= 1) || ((int) $state['last'] > 0)) {
            return $nothing;
        }
    }

    if ($state['series'] === '') {
        return ($digits === '1') ? $nothing : $refuse(lang('Enter the invoice series first: the number belongs to it.'));
    }

    if ($state['error'] !== '') {
        return $refuse($state['error']);
    }

    if ($used) {
        return $refuse(erp_next_number_locked_text($state));
    }

    if (($digits === null) || ($digits === '')) {
        return $refuse(lang('Enter only the running number, from 1 up and without the series or the year, for example 148.'));
    }

    if (strlen($digits) > ERP_NEXT_NUMBER_DIGITS) {
        return $refuse(lang(array('string' => 'The number is too long for the series {var:1}: at most {var:2} digits.', 'vars' => array($state['series'], ERP_NEXT_NUMBER_DIGITS))));
    }

    if ($year_turned) {
        return $refuse(erp_next_number_moved_text($state));
    }

    $number = (int) $digits;
    $carried = ($official !== null) ? $official() : array('number' => 0, 'full' => '');

    if ($number <= (int) $carried['number']) {
        return $refuse(lang(array('string' => '{var:1} is already used on an e-document. Enter {var:2} or a higher number.', 'vars' => array($carried['full'], (int) $carried['number'] + 1))));
    }

    return ($number === (int) $state['last'] + 1) ? $nothing : array('number' => $number, 'error' => '');
}

/**
 * What a save says when the counter is no longer the one the screen drew.
 *
 * @param array $state
 * @return string
 */
function erp_next_number_moved_text($state)
{
    return lang(array('string' => 'The numbers of the series {var:1} changed while this screen was open. Open it again, look at the next number and save.', 'vars' => array($state['series'])));
}

/**
 * Write the typed numbers into their counters, all of them or none.
 *
 * Each counter is locked as a document locks it, so a first document saved at
 * the same moment has either taken its number before - the counter has moved
 * since it was read, and the typed number is refused - or waits and is given
 * the typed one.
 *
 * @param array $changes  key => ['number' => int, 'state' => array]
 * @return array ['key' => string, 'error' => string]  '' and '' when written
 */
function erp_next_numbers_write($changes)
{
    $kinds = erp_next_number_kinds();

    if (!erp_tx_begin()) {
        return array('key' => (string) key($changes), 'error' => erp_tx_error());
    }

    foreach ($changes as $key => $change) {
        $state = $change['state'];
        $locked = erp_series_row_lock($state['series'], $kinds[$key]['doc_kind'], $state['row']);

        if ($locked['row'] === null) {
            erp_tx_rollback();

            return array('key' => $key, 'error' => $locked['error']);
        }

        if ((int) $locked['row']['last_number'] !== (int) $change['state']['last']) {
            erp_tx_rollback();

            // What moved it is read again, past the transaction.
            $used = erp_next_number_used($kinds[$key], $state['series'], $state['row']);

            if (is_array($used) && ($used['number'] > 0)) {
                return array('key' => $key, 'error' => erp_next_number_locked_text(array('used' => $used) + $state));
            }

            return array('key' => $key, 'error' => erp_next_number_moved_text($state));
        }

        if (erp_query("UPDATE erp_document_series SET last_number = '" . ((int) $change['number'] - 1) . "' WHERE id = '" . (int) $locked['row']['id'] . "'") === false) {
            $error = erp_number_error();
            erp_tx_rollback();

            return array('key' => $key, 'error' => $error);
        }
    }

    if (!erp_tx_commit()) {
        $error = erp_number_error();
        erp_tx_rollback();

        return array('key' => (string) key($changes), 'error' => $error);
    }

    return array('key' => '', 'error' => '');
}

/**
 * Check the posted next numbers and, when nothing on the screen is refused,
 * write them. Called right before the pane looks at its errors, so a refusal
 * here stops the save as any other field's does, with nothing written.
 *
 * @param liveform $liveform
 * @param array    $post
 * @param string   $invoice_series  as it is being saved, upper-cased
 * @param string   $style           as it is being saved
 * @param int|null $start           the start of the fiscal year as it is being
 *                                  saved; the firm's when null
 */
function erp_next_numbers_save($liveform, $post, $invoice_series, $style, $start = null)
{
    // A series that is refused has its own error.
    if (!erp_series_input_valid($invoice_series)) {
        return;
    }

    $style = array_key_exists((string) $style, erp_number_styles()) ? (string) $style : 'gib';
    $now = erp_number_years(erp_number_style())['row'];
    $changes = array();

    foreach (erp_next_number_kinds() as $key => $kind) {
        $name = 'erp_next_number_' . $key;

        if (!isset($post[$name]) || !is_string($post[$name]) || !erp_next_number_ready($kind)) {
            continue;
        }

        $was = $post['erp_next_number_was_' . $key] ?? '';
        $state = erp_next_number_state($key, $invoice_series, $style, $start);
        $state['now'] = $now;
        $change = erp_next_number_change($post[$name], is_string($was) ? $was : '', $state, function () use ($kind, $state) {
            return ($kind['table'] === 'erp_invoices') ? erp_next_number_official($state['series'], $state['row']) : array('number' => 0, 'full' => '');
        });

        if ($change['error'] !== '') {
            $liveform->mark_error($name, h($change['error']));
        } elseif ($change['number'] !== null) {
            $changes[$key] = array('number' => $change['number'], 'state' => $state);
        }
    }

    if (empty($changes) || $liveform->check_form_errors()) {
        return;
    }

    $written = erp_next_numbers_write($changes);

    if ($written['error'] !== '') {
        $liveform->mark_error('erp_next_number_' . $written['key'], h($written['error']));

        return;
    }

    foreach ($changes as $change) {
        log_activity(lang(array('string' => 'erp next number of the series {var:1} was set to {var:2}', 'vars' => array($change['state']['series'], $change['number']))), (string) ($_SESSION['sessionusername'] ?? ''));
    }
}

/**
 * Whether a kind's documents and the counters are there: the upgrade that
 * brings them has run.
 *
 * @param array $kind
 * @return bool
 */
function erp_next_number_ready($kind)
{
    return waf_table_has_column('erp_document_series', 'last_number') && waf_table_has_column($kind['table'], 'issue_year');
}

/**
 * One series' field: open with its next number, or locked with the reason.
 * Disabled rather than readonly: the panel greys only a disabled field, and
 * every open one is readonly until it is clicked (the autofill latch).
 *
 * @param string $key    of erp_next_number_kinds()
 * @param array  $state  erp_next_number_state()
 * @param string $help   plain text under the open field
 * @return string
 */
function erp_next_number_input($key, $state, $help)
{
    $kinds = erp_next_number_kinds();
    $id = 'erp_next_number_' . $key;
    $next = ($state['series'] !== '') ? (string) ((int) $state['last'] + 1) : '';
    $locked = (int) $state['used']['number'] > 0;
    $closed = $locked || ($state['error'] !== '');

    if ($closed) {
        $help = $locked ? erp_next_number_locked_text($state) : $state['error'];
    }

    return '
                    <div class="pg-f-md">
                        <label class="form-label" for="' . $id . '">' . h($kinds[$key]['label']) . '</label>
                        <input type="text" class="form-control" id="' . $id . '"'
        . ($closed ? '' : ' name="' . $id . '"') . ' value="' . h($next) . '"' . ($closed ? ' disabled' : '')
        . ' maxlength="20" inputmode="numeric" autocomplete="off" aria-describedby="' . $id . '_help" />'
        . ($closed ? '' : '
                        <input type="hidden" name="erp_next_number_was_' . $key . '" value="' . h($state['series'] . '|' . $state['row'] . '|' . $next) . '" />') . '
                        <div class="form-text" id="' . $id . '_help">' . h($help) . '</div>
                    </div>';
}

/**
 * The number the next document of a series takes, as it is printed.
 *
 * @param array $state
 * @return string
 */
function erp_next_number_shown($state)
{
    return erp_number_text($state['style'], $state['series'], $state['year'], (int) $state['last'] + 1, $state['prefix'], $state['padding']);
}

/**
 * The Next invoice number field, beside the invoice series.
 *
 * @param string $invoice_series  the one that is set
 * @param string $style           the shape that is set
 * @param array  $guide           the pane's "How does this work?" entries
 * @return string
 */
function erp_next_number_field($invoice_series, $style, &$guide)
{
    $kinds = erp_next_number_kinds();

    if (!erp_next_number_ready($kinds['invoice'])) {
        return '';
    }

    $state = erp_next_number_state('invoice', $invoice_series, $style);
    $line = ($state['series'] === '')
        ? lang('The first invoice of the series takes this number.')
        : lang(array('string' => 'The next invoice will be {var:1}. If you invoiced elsewhere before, enter the number after your last invoice.', 'vars' => array(erp_next_number_shown($state))));

    pg_accounting_help($guide, 'erp', $kinds['invoice']['label'], $line,
        lang('A firm that starts here in the middle of a year goes on with its own numbers: after invoice 147, enter 148. The number can be changed until the series has issued its first invoice (the first of the year, where numbers restart every year). From then on it counts by itself without a gap. To start at another number after that, save a new invoice series; the box opens again for it. An emptied box goes back to 1.'));

    return erp_next_number_input('invoice', $state, $line);
}

/**
 * The next numbers of the other documents, folded under the card's fields.
 *
 * @param string $invoice_series
 * @param string $style
 * @return string
 */
function erp_next_number_other_fields($invoice_series, $style)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/sub_fold.php');

    $fields = '';
    $drawn = array();

    foreach (erp_next_number_kinds() as $key => $kind) {
        if (($key === 'invoice') || !erp_next_number_ready($kind)) {
            continue;
        }

        $state = erp_next_number_state($key, $invoice_series, $style);
        $counter = $kind['doc_kind'] . ' ' . $state['series'];

        // A series config.php names for all returns is one counter.
        if (($state['series'] === '') || isset($drawn[$counter])) {
            continue;
        }

        $drawn[$counter] = true;
        $fields .= erp_next_number_input($key, $state, lang(array('string' => 'The next one will be {var:1}.', 'vars' => array(erp_next_number_shown($state)))));
    }

    return ($fields === '') ? '' : '
                    <div class="col-12">' . pg_sub_fold(
            lang('Next numbers of the other documents'),
            lang('Returns, delivery notes, quotes, purchase orders, receipts, payments'),
            '<div class="row gy-5">' . $fields . '
                    </div>',
            'erp_next_numbers'
        ) . '</div>';
}
