<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - document numbering.
 *
 * A sales invoice series has to run without gaps, and a gap is the one thing
 * the tax authority does ask about. Two things follow from that:
 *
 * The next number is taken under a row lock, so two operators saving at the
 * same moment cannot be handed the same one.
 *
 * The number is spent only once the document is saved. Spending it when a form
 * opens leaves a hole in the series every time somebody opens one and walks
 * away.
 *
 * Only outgoing documents are numbered here. A purchase bill carries the
 * supplier's number, and a proforma is not an invoice, so they have their own
 * series or none at all.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/fiscal_year.php');

/**
 * The longest invoice series the settings take. The other series are built
 * on it with up to two letters more (a purchase return: PGF + A + I), and
 * every series column holds ten characters: a ten-letter invoice series
 * made each purchase invoice, return, delivery note and quote fail with a
 * series that does not fit.
 */
if (!defined('ERP_SERIES_MAX_LENGTH')) {
    define('ERP_SERIES_MAX_LENGTH', 8);
}

/**
 * Whether a typed invoice series can be stored: Latin capitals and digits
 * (the tax authority refuses anything else on an e-document), at most
 * ERP_SERIES_MAX_LENGTH. Empty passes; the caller decides whether empty is
 * allowed.
 *
 * @param string $series  upper-cased and trimmed
 * @return bool
 */
function erp_series_input_valid($series)
{
    return (bool) preg_match('/^[A-Z0-9]{0,' . (int) ERP_SERIES_MAX_LENGTH . '}$/', (string) $series);
}

/**
 * Why an invoice series cannot be taken, '' when it can.
 *
 * Invoices and returns of one direction share a unique key (direction,
 * series, number, issue_year), and each kind counts on its own row. A series
 * that is new to one kind starts at 1, so where the other kind already holds
 * numbers in it every document would be refused as a duplicate: PGF changed
 * to PGFI after returns were written in PGFI, or PGFI changed to PGF after
 * invoices were. Delivery notes, quotes and purchase orders have tables of
 * their own.
 *
 * Only a kind whose series the change moves is judged, so the other settings
 * can be saved while the series stays as it is.
 *
 * @param string        $series   the invoice series asked for
 * @param string        $current  the one that is set
 * @param callable|null $held     (direction, doc_type, series) => bool, whether
 *                                such documents hold numbers there; the
 *                                invoices table when not given
 * @return string
 */
function erp_series_refusal($series, $current, $held = null)
{
    $series = trim((string) $series);

    if ($series === '') {
        return '';
    }

    $held = $held ?? 'erp_series_held';

    foreach (array('sales', 'purchase') as $direction) {
        $invoices = erp_invoice_series($direction, $series);
        $invoices_now = erp_invoice_series($direction, trim((string) $current));
        $returns = erp_return_series($invoices);

        if ((strcasecmp($invoices, $invoices_now) !== 0) && $held($direction, 'return', $invoices)) {
            return ($direction === 'sales')
                ? lang(array('string' => 'Sales returns already hold numbers in the series {var:1}, so invoices cannot be numbered in it. Enter another invoice series.', 'vars' => array($invoices)))
                : lang(array('string' => 'Purchase invoices would be numbered in the series {var:1}, but purchase returns already hold numbers in it. Enter another invoice series.', 'vars' => array($invoices)));
        }

        // Invoices issued in PGF give their returns to PGFI whatever the
        // series is now, so PGFI is taken before the first return is written.
        // A purchase series ends in A and never meets this.
        $returned = substr($invoices, 0, -1);

        if (($direction === 'sales') && (strcasecmp($invoices, $invoices_now) !== 0) && ($returned !== '')
            && (strcasecmp(erp_return_series($returned), $invoices) === 0) && $held('sales', 'invoice', $returned)) {
            return lang(array('string' => 'Sales invoices were issued in the series {var:1}, and their returns are numbered in {var:2}. Enter another invoice series.', 'vars' => array($returned, $invoices)));
        }

        if ((strcasecmp($returns, erp_return_series($invoices_now)) !== 0) && $held($direction, 'invoice', $returns)) {
            return ($direction === 'sales')
                ? lang(array('string' => 'Sales returns would be numbered in the series {var:1}, but sales invoices already hold numbers in it. Enter another invoice series.', 'vars' => array($returns)))
                : lang(array('string' => 'Purchase returns would be numbered in the series {var:1}, but purchase invoices already hold numbers in it. Enter another invoice series.', 'vars' => array($returns)));
        }
    }

    return '';
}

/**
 * Whether invoices or returns of a direction hold numbers in a series. A
 * cancelled document keeps its number and counts.
 *
 * @param string $direction  sales | purchase
 * @param string $doc_type   invoice | return
 * @param string $series
 * @return bool
 */
function erp_series_held($direction, $doc_type, $series)
{
    $result = erp_query("SELECT id FROM erp_invoices
        WHERE direction = '" . escape($direction) . "'
          AND series = '" . escape($series) . "'
          AND doc_type = '" . escape($doc_type) . "'
        LIMIT 1");

    return ($result !== false) && (mysqli_num_rows($result) > 0);
}

/**
 * The shapes a document number can take, keyed by the setting's value, each
 * with an example built on the given series.
 *
 *   gib         PGF2026000000001  series, year, nine digits; restarts yearly.
 *                                 The shape GİB gives e-invoice numbers.
 *   year        PGF-2026-0001     series, year, four digits or more; restarts
 *                                 with the firm's fiscal year and prints the
 *                                 calendar year that one began in.
 *   continuous  PGF-000001        series and six digits or more; never
 *                                 restarts.
 *
 * @param string $series
 * @return array  style => example
 */
function erp_number_styles($series = 'PGF')
{
    $series = (trim((string) $series) !== '') ? trim((string) $series) : 'PGF';

    return array(
        'gib' => $series . erp_number_years('gib')['shown'] . '000000001',
        'year' => $series . '-' . erp_number_years('year')['shown'] . '-0001',
        'continuous' => $series . '-000001',
    );
}

/**
 * The shape document numbers are given (config.erp_number_style), 'gib' when
 * it is not set or the upgrade has not run. Read once per request.
 *
 * @return string  gib | year | continuous
 */
function erp_number_style()
{
    static $style = null;

    if ($style === null) {
        $style = function_exists('waf_table_has_column') && waf_table_has_column('config', 'erp_number_style')
            ? (string) db_value("SELECT erp_number_style FROM config LIMIT 1")
            : 'gib';

        if (!array_key_exists($style, erp_number_styles())) {
            $style = 'gib';
        }
    }

    return $style;
}

/**
 * What a failed statement on the series row tells the person: that the wait
 * for another document's number ran out (1205) or was ended by the database
 * (1213) and the save can be tried again, or the reason as it came.
 *
 * @param int    $errno
 * @param string $error
 * @return string
 */
function erp_number_error_text($errno, $error)
{
    if (in_array((int) $errno, array(1205, 1213), true)) {
        return lang('Another document is still taking its number; try again in a moment. No number has been used.');
    }

    return (string) $error;
}

/**
 * erp_number_error_text() for the statement that has just failed.
 *
 * @return string
 */
function erp_number_error()
{
    return erp_number_error_text(mysqli_errno(db::$con), erp_db_error());
}

/**
 * The year a number is counted in: the one it shows, and the one its counter
 * is filed under.
 *
 * A continuous series is one counter for all years: it is kept on the row of
 * year 0. The yearly shapes share their year's row, so a store that moves
 * between them carries on counting and never repeats a number.
 *
 * The 'year' shape counts by the firm's fiscal year and is known by the
 * calendar year that one began in; the GİB shape carries the calendar year of
 * the date. The year shown is always the row's: whatever start a number was
 * taken under, no other number of its row reads the same, so a start changed
 * in the middle of a year goes on with a row's count and repeats nothing.
 *
 * @param string   $style  erp_number_style()
 * @param string   $date   the document's date, Y-m-d; '' for today
 * @param int|null $start  the start of the fiscal year, month times 100 plus
 *                         day; the firm's when null
 * @return array ['shown' => int, 'row' => int]
 */
function erp_number_years($style, $date = '', $start = null)
{
    $date = ((int) $date > 0) ? (string) $date : date('Y-m-d');
    $shown = (int) substr($date, 0, 4);

    if ($style === 'year') {
        $fiscal = erp_fiscal_year_of($date, ($start === null) ? erp_fiscal_year_start() : $start);
        $shown = ($fiscal !== null) ? $fiscal['year'] : $shown;
    }

    return array('shown' => $shown, 'row' => ($style === 'continuous') ? 0 : $shown);
}

/**
 * Whether a document keeps its number when it is moved to a date: the date is
 * in the year the number was counted in, the fiscal year for a number of the
 * 'year' shape and the calendar year for a GİB one. A continuous number
 * belongs to no year.
 *
 * @param array    $document  series, number, issue_year, full_number
 * @param string   $date      Y-m-d
 * @param int|null $start     erp_number_years()
 * @return bool
 */
function erp_number_year_holds($document, $date, $start = null)
{
    $year = (int) $document['issue_year'];

    if ($year === 0) {
        return true;
    }

    $own = erp_number_text('year', (string) $document['series'], $year, (int) $document['number']);
    $style = ((string) $document['full_number'] === $own) ? 'year' : 'gib';

    return erp_number_years($style, $date, $start)['row'] === $year;
}

/**
 * A document number as it is printed.
 *
 * @param string      $style    gib | year | continuous
 * @param string      $series
 * @param int         $year     the year it shows
 * @param int         $number
 * @param string|null $prefix   the counter row's, for the GİB shape; the
 *                              series when not given
 * @param int         $padding  the counter row's, for the GİB shape
 * @return string
 */
function erp_number_text($style, $series, $year, $number, $prefix = null, $padding = 9)
{
    switch ($style) {
        case 'year':
            return $series . '-' . $year . '-' . str_pad((string) $number, 4, '0', STR_PAD_LEFT);

        case 'continuous':
            return $series . '-' . str_pad((string) $number, 6, '0', STR_PAD_LEFT);

        default:
            return (($prefix === null) ? $series : (string) $prefix) . $year . str_pad((string) $number, max(1, (int) $padding), '0', STR_PAD_LEFT);
    }
}

/**
 * Take the next number in a series.
 *
 * Must be called inside a transaction: the row lock it takes lives only as long
 * as that transaction, and the number is not really taken until the document
 * that carries it is committed alongside it.
 *
 * @param string $series
 * @param string $doc_kind   sales_invoice | proforma | waybill | collection | payment
 * @param string $issue_date The document's date, Y-m-d; '' for today. It says
 *                           which year the number is counted in
 *                           (erp_number_years()); a year alone would not,
 *                           where the fiscal year starts inside it
 * @return array ['success' => bool, 'number' => int, 'full' => string, 'error' => string,
 *               'year' => int]  year: what the document stores as issue_year
 */
function erp_next_number($series, $doc_kind, $issue_date = '')
{
    $series = trim((string) $series);
    $style = erp_number_style();
    $years = erp_number_years($style, $issue_date);
    $number_year = $years['shown'];

    // The document stores the counter's year as its issue_year: a continuous
    // number belongs to no year, and filed under the issue date's year it
    // would meet the yearly number of the same value on the documents'
    // unique key (series, number, issue_year) - the first continuous
    // invoice of a store that had issued PGF2026000000001 would be refused.
    $issue_year = $years['row'];

    if ($series === '') {
        return array('success' => false, 'number' => 0, 'full' => '', 'error' => lang('No invoice series is set.'), 'year' => $issue_year);
    }

    $locked = erp_series_row_lock($series, $doc_kind, $issue_year);

    if ($locked['row'] === null) {
        return array('success' => false, 'number' => 0, 'full' => '', 'error' => $locked['error'], 'year' => $issue_year);
    }

    $row = $locked['row'];
    $number = ((int) $row['last_number']) + 1;

    if (erp_query("UPDATE erp_document_series SET last_number = '" . $number . "' WHERE id = '" . (int) $row['id'] . "'") === false) {
        return array('success' => false, 'number' => 0, 'full' => '', 'error' => erp_number_error(), 'year' => $issue_year);
    }

    // The row's prefix and padding: the GİB shape as it was opened.
    $full = erp_number_text($style, $series, $number_year, $number, (string) $row['prefix'], (int) $row['padding']);

    return array('success' => true, 'number' => $number, 'full' => $full, 'error' => '', 'year' => $issue_year);
}

/**
 * Open a series' counter when it is not there and lock it until the caller's
 * transaction ends. Everything that reads the counter to change it comes
 * through here: the next number (erp_next_number()) and a typed one
 * (erp_next_numbers_write()).
 *
 * @param string $series
 * @param string $doc_kind
 * @param int    $row_year  erp_number_years()['row']
 * @return array ['row' => array|null, 'error' => string]
 */
function erp_series_row_lock($series, $doc_kind, $row_year)
{
    // The row is opened before it is read, whether it is there or not. A
    // locking read of a missing row locks only the gap it would go into, and
    // two documents saved at the same moment can both hold that gap: each
    // insert then waits for the other and the database refuses one of the two
    // saves with a deadlock - the first two documents of a new year. The
    // insert alone makes the second save wait on the unique key (series,
    // doc_kind, issue_year) until the first commits, leaves a row that is
    // there as it is, and still fails on an ENUM value the column does not
    // know.
    if (erp_query("INSERT INTO erp_document_series (series, doc_kind, issue_year, last_number, prefix, padding)
        VALUES ('" . escape($series) . "', '" . escape($doc_kind) . "', '" . (int) $row_year . "', 0, '" . escape($series) . "', 9)
        ON DUPLICATE KEY UPDATE id = id") === false) {
        return array('row' => null, 'error' => erp_number_error());
    }

    // db_item() would end the request when the wait for the row runs out,
    // while the caller has to roll back and say why.
    $result = erp_query("SELECT id, last_number, prefix, padding FROM erp_document_series
        WHERE series = '" . escape($series) . "'
          AND doc_kind = '" . escape($doc_kind) . "'
          AND issue_year = '" . (int) $row_year . "'
        LIMIT 1 FOR UPDATE");

    if ($result === false) {
        return array('row' => null, 'error' => erp_number_error());
    }

    $row = mysqli_fetch_assoc($result);

    if (!is_array($row)) {
        // The insert reported no error but the row is not there. That is
        // what a value the column will not store looks like from here, and
        // an empty error message is the least useful thing to hand back.
        $error = erp_number_error();

        return array('row' => null, 'error' => ($error !== '') ? $error : lang(array(
            'string' => 'The {var:1} number series could not be opened.',
            'vars' => $doc_kind,
        )));
    }

    return array('row' => $row, 'error' => '');
}
