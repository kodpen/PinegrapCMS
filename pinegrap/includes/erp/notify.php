<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP: overdue receivable reminders. One digest per period, over the panel
 * bell, e-mail and device notifications, of the sales invoices that have
 * newly passed the reminder threshold - and, a month later, of the ones still
 * open. Optionally the same reminder goes to the customer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Loaded from includes/erp/bootstrap.php after aging.php, never on its own.
//
// Nothing here delivers anything itself. The bell row goes through
// create_notification(), the device banner through the push queue that row
// feeds, the mail through email(): the three channels the panel already has,
// fed the same summary. What this file owns is the decision - which documents
// count, whether this period has been announced already - and the wording.
//
// A document is announced twice at most. erp_invoices.overdue_notified_at is
// stamped when it first appears in a digest; overdue_second_notified_at when
// it is still open a month past the threshold and is listed a second and last
// time. Between and after those two it is only counted in the "still open"
// total. A reminder that repeated the same list every morning would be read
// once and ignored from then on; the dashboard card already shows the
// standing total for anyone who wants it.
//
// A snoozed document (overdue_snoozed_until in the future) is left out of the
// digests altogether until the date passes: the operator has spoken to the
// customer and does not need to be told again this week.
if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(__DIR__ . '/own_debt.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');

// pg_order_is_counter_sale().
require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_sale.php');

// true in config.php: an overdue sales invoice announced for the first time
// also opens a Workspace collection follow-up (erp_overdue_followups()).
if (!defined('ERP_OVERDUE_FOLLOWUP')) {
    define('ERP_OVERDUE_FOLLOWUP', false);
}

// A user id in config.php: every collection follow-up is opened as, and for,
// this person; 0 opens each one as the person who made the invoice.
if (!defined('ERP_OVERDUE_FOLLOWUP_USER')) {
    define('ERP_OVERDUE_FOLLOWUP_USER', 0);
}

/**
 * Whether a table has a column, asked once per request.
 *
 * The WAF's cached probe when it is loaded; the same question put directly
 * otherwise. A page that does not load the firewall still has to know
 * whether the upgrade has run.
 *
 * @param string $table
 * @param string $column
 * @return bool
 */
function erp_overdue_column_exists($table, $column)
{
    static $cache = array();

    $key = $table . '.' . $column;

    if (!isset($cache[$key])) {
        if (function_exists('waf_table_has_column')) {
            $cache[$key] = (bool) waf_table_has_column($table, $column);
        } else {
            $cache[$key] = (bool) db_item("SHOW COLUMNS FROM `" . str_replace('`', '', $table) . "` WHERE Field = '" . escape($column) . "'");
        }
    }

    return $cache[$key];
}

/**
 * Whether reminders are switched on at all: a threshold, and at least one
 * channel to send through.
 *
 * @return bool
 */
function erp_overdue_notify_enabled()
{
    if (!defined('ERP_ENABLED') || !ERP_ENABLED) {
        return false;
    }

    if (!defined('ERP_OVERDUE_NOTIFY_DAYS') || ((int) ERP_OVERDUE_NOTIFY_DAYS <= 0)) {
        return false;
    }

    return ((defined('ERP_OVERDUE_NOTIFY_PANEL') && ERP_OVERDUE_NOTIFY_PANEL)
        || (defined('ERP_OVERDUE_NOTIFY_EMAIL') && ERP_OVERDUE_NOTIFY_EMAIL)
        || (defined('ERP_OVERDUE_NOTIFY_PUSH') && ERP_OVERDUE_NOTIFY_PUSH)
        || (defined('ERP_OVERDUE_NOTIFY_CUSTOMER') && ERP_OVERDUE_NOTIFY_CUSTOMER));
}

/**
 * Whether the columns this feature writes have arrived. Files land before the
 * schema does; until the upgrade runs, the check quietly does nothing.
 *
 * @return bool
 */
function erp_overdue_notify_schema_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = (erp_overdue_column_exists('erp_invoices', 'overdue_notified_at'))
            && (erp_overdue_column_exists('config', 'erp_overdue_notify_sent_at'));
    }

    return $ready;
}

/**
 * Whether the reminders read the open lines of opening balances: their stamps
 * stand on the ledger's rows. Until the columns have arrived the invoices go
 * on alone, or a line would be announced at every run.
 *
 * @return bool
 */
function erp_overdue_lines_ready()
{
    static $ready = null;

    if ($ready === null) {
        // The first and the last column of the step that adds them.
        $ready = erp_overdue_notify_schema_ready() && erp_overdue_notify_followups_ready()
            && pg_schema_has('erp_account_transactions', 'overdue_notified_at')
            && pg_schema_has('erp_account_transactions', 'customer_notified_at');

        if ($ready) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_lines.php');
            $ready = erp_opening_lines_ready();
        }
    }

    return $ready;
}

/**
 * The day the run first read the lines, noted by that run. Its customers are
 * written to only about lines due from that day on
 * (erp_overdue_lines_passed()): a site may have carried lines overdue for
 * years, and all of those customers would be written to in one night.
 *
 * @param int  $now
 * @param bool $note  write it when it is not there yet; the run does
 * @return string  Y-m-d; today while nothing is noted
 */
function erp_overdue_lines_since($now, $note = false)
{
    $since = pg_config_text('erp_overdue_lines_since');

    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $since) === 1) {
        return $since;
    }

    $today = date('Y-m-d', (int) $now);

    if ($note) {
        pg_config_text_claim('erp_overdue_lines_since', $since, $today);
    }

    return $today;
}

/**
 * These documents, each line the run does not write to its customer about
 * marked 'customer_passed': one due before the run first read the lines, or
 * already late on the day it was entered. The digest lists it all the same,
 * and a reminder sent by hand names it. Pure.
 *
 * @param array  $rows   erp_overdue_notify_candidates() rows
 * @param string $since  erp_overdue_lines_since()
 * @return array  the rows, in their order
 */
function erp_overdue_lines_passed($rows, $since)
{
    foreach ($rows as $index => $row) {
        if (erp_overdue_row_key($row) < 0) {
            $from = max((string) $since, date('Y-m-d', (int) ($row['entered_at'] ?? 0)));
            $rows[$index]['customer_passed'] = ((string) $row['effective_due'] < $from);
        }
    }

    return $rows;
}

/**
 * Whether the follow-up columns (second notice, snooze, customer mail) have
 * arrived. Without them the digest behaves as it did before they existed:
 * one announcement per document, nobody outside the panel is written to.
 *
 * @return bool
 */
function erp_overdue_notify_followups_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = (erp_overdue_column_exists('erp_invoices', 'overdue_snoozed_until'))
            && (erp_overdue_column_exists('erp_accounts', 'overdue_notify_customer'));
    }

    return $ready;
}

/**
 * How many days past the threshold the second and last announcement comes.
 *
 * A fixed month rather than a setting: the threshold is the store's own
 * measure of "late", and one more nudge a month after it is the follow-up
 * every collections routine has. A document still open after that is on the
 * dashboard and in the aging report, where it belongs.
 *
 * @return int
 */
function erp_overdue_second_notice_days()
{
    return 30;
}

/**
 * The longest a reminder may be put off, in days.
 *
 * @return int
 */
function erp_overdue_snooze_max_days()
{
    return 365;
}

/**
 * The addresses the digest goes to.
 *
 * The configured list first; empty, the store's order e-mail address, and
 * failing that the site's own address, so a store that sets a threshold and
 * nothing else still gets the mail somewhere somebody reads.
 *
 * @return array  Valid, unique addresses; may be empty.
 */
function erp_overdue_notify_recipients()
{
    $configured = defined('ERP_OVERDUE_NOTIFY_RECIPIENTS') ? (string) ERP_OVERDUE_NOTIFY_RECIPIENTS : '';
    $candidates = array_map('trim', explode(',', $configured));

    if (trim($configured) === '') {
        $candidates = array(
            defined('ECOMMERCE_EMAIL_ADDRESS') ? (string) ECOMMERCE_EMAIL_ADDRESS : '',
            defined('EMAIL_ADDRESS') ? (string) EMAIL_ADDRESS : '',
        );
    }

    $recipients = array();

    foreach ($candidates as $address) {
        if (($address !== '') && filter_var($address, FILTER_VALIDATE_EMAIL) && !in_array($address, $recipients, true)) {
            $recipients[] = $address;
        }
    }

    // With no explicit list the fallbacks are alternatives, not a pair.
    if ((trim($configured) === '') && (count($recipients) > 1)) {
        $recipients = array($recipients[0]);
    }

    return $recipients;
}

/**
 * The address the store writes to customers from, and that their replies
 * come back to: the order address when there is one, the site's otherwise.
 *
 * @return string  '' when neither is a valid address
 */
function erp_overdue_notify_sender()
{
    foreach (array(
        defined('ECOMMERCE_EMAIL_ADDRESS') ? (string) ECOMMERCE_EMAIL_ADDRESS : '',
        defined('EMAIL_ADDRESS') ? (string) EMAIL_ADDRESS : '',
    ) as $address) {
        if (($address !== '') && filter_var($address, FILTER_VALIDATE_EMAIL)) {
            return $address;
        }
    }

    return '';
}

/**
 * The most recent scheduled instant at or before $now.
 *
 * Daily, that is today's reminder hour if it has passed and yesterday's if
 * not; weekly, the same on Mondays. A digest sent at or after that instant
 * means this period is done. Working from the instant rather than from "was
 * one sent today" lets a check that comes late - the first panel visit on a
 * Tuesday, a job that runs at night - still send the period's digest instead
 * of skipping the week.
 *
 * @param int  $now
 * @param bool $with_hour  False for the scheduled job, which runs when the
 *                         server's schedule says and should not wait for the
 *                         hour meant for the panel.
 * @return int
 */
function erp_overdue_notify_slot($now, $with_hour = true)
{
    $hour = ($with_hour && defined('ERP_OVERDUE_NOTIFY_HOUR')) ? min(23, max(0, (int) ERP_OVERDUE_NOTIFY_HOUR)) : 0;
    $weekly = (defined('ERP_OVERDUE_NOTIFY_FREQUENCY') && (ERP_OVERDUE_NOTIFY_FREQUENCY === 'weekly'));

    return erp_overdue_calendar_slot((int) $now, $hour, $weekly);
}

/**
 * The start of the period holding $now, at $hour local time: today's (or,
 * weekly, this ISO week's Monday's) $hour, or the one before it when that has
 * not come yet. Stepped back by calendar days through mktime(), never by
 * 86400 seconds: across a clock change a day lasts 23 or 25 hours, and a
 * slot an hour late made a digest sent at the hour count as unsent, so a
 * second one went out on the autumn change.
 *
 * @param int  $now
 * @param int  $hour    0 to 23
 * @param bool $weekly
 * @return int
 */
function erp_overdue_calendar_slot($now, $hour, $weekly)
{
    $year = (int) date('Y', $now);
    $month = (int) date('n', $now);
    // This week's Monday, ISO numbering, for the weekly period.
    $day = (int) date('j', $now) - ($weekly ? ((int) date('N', $now) - 1) : 0);

    $slot = mktime((int) $hour, 0, 0, $month, $day, $year);

    if ($slot > $now) {
        $slot = mktime((int) $hour, 0, 0, $month, $day - ($weekly ? 7 : 1), $year);
    }

    return $slot;
}

/**
 * Whether the digest of the period a slot opens has gone out (pure).
 *
 * Counted from the midnight of the slot's day, not from its hour: the
 * scheduled job sends from midnight on, so its digest came before the hour
 * the dashboard's attempt waits for, read as the period before, and a weekly
 * store got a second digest on the first visit that found a newly late
 * invoice.
 *
 * @param int $sent_at  config.erp_overdue_notify_sent_at, 0 for never
 * @param int $slot     erp_overdue_notify_slot()
 * @return bool
 */
function erp_overdue_period_sent($sent_at, $slot)
{
    $slot = (int) $slot;

    return (int) $sent_at >= mktime(0, 0, 0, (int) date('n', $slot), (int) date('j', $slot), (int) date('Y', $slot));
}

/**
 * The reminder threshold in days for one account: its own when it has one,
 * the store's otherwise - a customer who always pays at sixty days is not
 * late at thirty.
 *
 * @param int $account_days  erp_accounts.overdue_notify_days
 * @return int
 */
function erp_overdue_notify_threshold($account_days)
{
    $account_days = (int) $account_days;

    return ($account_days > 0) ? $account_days : (defined('ERP_OVERDUE_NOTIFY_DAYS') ? (int) ERP_OVERDUE_NOTIFY_DAYS : 0);
}

/**
 * The open sales invoices that have passed their reminder threshold, as of
 * today, sorted by what the next digest should do with them.
 *
 * 'new'     never announced: listed, and stamped when the digest goes out
 * 'second'  announced once and still open a month past the threshold:
 *           listed a second and last time
 * 'known'   announced already, nothing more to say: counted in the total
 * 'snoozed' put off by the operator until a date not yet reached: left out
 * 'covered' the money on the account covers them (erp_overdue_notify_sort()):
 *           no reminder and no stamp, so they are new again if it goes away
 *
 * The open lines of opening balances are among them once their stamps have
 * columns (erp_overdue_lines_ready()); a line has no id, erp_overdue_row_key()
 * tells one row from another.
 *
 * Each row is what erp_aging_invoices() returns, plus 'threshold', the
 * stamps, of a line 'entered_at' (when it was entered), the account's
 * customer-mail choice, address, phone and its contact's mobile number,
 * held_deposits (erp_held_deposit_amounts(): they cover no document),
 * order_cancelled (nobody asks the customer for it,
 * erp_overdue_asked_of_customer()), and what erp_overdue_notify_sort() adds.
 *
 * @param int $now
 * @param int $account_id  one account's documents only; 0 = every account
 * @param bool $every  every document past its due date as 'new', under the
 *                     threshold and announced ones too, but those put off:
 *                     what a mail sent by hand is about
 * @return array  ['new' => rows, 'second' => rows, 'known' => rows, 'snoozed' => rows, 'covered' => rows]
 */
function erp_overdue_notify_candidates($now = 0, $account_id = 0, $every = false)
{
    $now = ($now > 0) ? (int) $now : time();
    $followups = erp_overdue_notify_followups_ready();
    $today = date('Y-m-d', $now);
    $documents = array();

    // Every open document, not only the overdue sales: what an account's
    // money is free for depends on all of them (erp_aging_unallocated()).
    $open_rows = erp_aging_invoices('', $today, array('account_id' => (int) $account_id));
    $with_lines = erp_overdue_lines_ready();

    if ($with_lines) {
        $open_rows = erp_opening_lines_joined($open_rows, $today, ($account_id > 0) ? array((int) $account_id) : null);
    }

    $rows = array();

    foreach ($open_rows as $row) {
        if (((string) $row['direction'] === 'sales') && ((int) $row['days'] > 0)) {
            $rows[] = $row;
        }
    }

    $orders = erp_overdue_orders($rows);
    $cancelled = erp_overdue_cancelled_documents($rows, $orders);
    $cancelled_orders = erp_overdue_cancelled_orders($orders);
    $rows = erp_overdue_without_counter_paid($rows, $orders);

    if (!$rows) {
        return erp_overdue_notify_sort(array(), array());
    }

    $account_ids = array();

    foreach ($rows as $row) {
        if ((int) $row['account_id'] > 0) {
            $account_ids[] = (int) $row['account_id'];
        }
    }

    $accounts = array();

    if ($account_ids && erp_overdue_column_exists('erp_accounts', 'overdue_notify_days')) {
        $account_columns = "a.id, a.email, a.phone, a.country_code, c.mobile_phone AS contact_mobile, c.home_country, c.business_country, a.overdue_notify_days" . ($followups ? ", a.overdue_notify_customer" : "");

        foreach ((array) db_items("SELECT " . $account_columns . "
            FROM erp_accounts AS a
            LEFT JOIN contacts AS c ON (c.id = a.contact_id) AND a.id IN (" . implode(',', pg_contact_accounts_theirs($account_ids) ?: array(0)) . ")
            WHERE a.id IN (" . implode(',', array_unique($account_ids)) . ")") as $account) {
            $accounts[(int) $account['id']] = $account;
        }
    }

    $stamps = array();
    $stamp_columns = "id, overdue_notified_at" . ($followups ? ", overdue_second_notified_at, overdue_snoozed_until, customer_notified_at" : "");

    $ids = erp_overdue_ids($rows);

    if ($ids['invoices']) {
        foreach ((array) db_items("SELECT " . $stamp_columns . " FROM erp_invoices WHERE id IN (" . implode(',', $ids['invoices']) . ")") as $invoice) {
            $stamps[(int) $invoice['id']] = $invoice;
        }
    }

    if ($ids['lines']) {
        foreach ((array) db_items("SELECT " . $stamp_columns . ", created_at AS entered_at FROM erp_account_transactions WHERE id IN (" . implode(',', $ids['lines']) . ")") as $line) {
            $stamps[-(int) $line['id']] = $line;
        }
    }

    $second_after = erp_overdue_second_notice_days();
    $deposits = erp_held_deposit_sums(erp_held_deposit_rows($account_ids, 'sales', $today));

    foreach ($rows as $row) {
        $row['order_cancelled'] = isset($cancelled[erp_overdue_row_key($row)]);
        $row['cancelled_open'] = $cancelled_orders ? erp_overdue_cancelled_open($row, $orders) : 0;
        $row['held_deposits'] = array_map(function ($sum) {
            return $sum['amount'];
        }, $deposits[(int) $row['account_id']] ?? array());
        $account = isset($accounts[(int) $row['account_id']]) ? $accounts[(int) $row['account_id']] : array();
        $key = erp_overdue_row_key($row);
        $stamp = isset($stamps[$key]) ? $stamps[$key] : array();

        // Without its stamps nobody knows whether a line was announced.
        if (($key < 0) && !$stamp) {
            continue;
        }

        if ($key < 0) {
            $row['entered_at'] = (int) $stamp['entered_at'];
        }

        $threshold = erp_overdue_notify_threshold(isset($account['overdue_notify_days']) ? $account['overdue_notify_days'] : 0);

        if (!$every && ((int) $row['days'] < $threshold)) {
            continue;
        }

        $row['threshold'] = $threshold;
        $row['notified_at'] = (int) (isset($stamp['overdue_notified_at']) ? $stamp['overdue_notified_at'] : 0);
        $row['second_notified_at'] = (int) (isset($stamp['overdue_second_notified_at']) ? $stamp['overdue_second_notified_at'] : 0);
        $row['snoozed_until'] = (int) (isset($stamp['overdue_snoozed_until']) ? $stamp['overdue_snoozed_until'] : 0);
        $row['customer_notified_at'] = (int) (isset($stamp['customer_notified_at']) ? $stamp['customer_notified_at'] : 0);
        $row['account_email'] = trim((string) (isset($account['email']) ? $account['email'] : ''));
        $row['account_phone'] = trim((string) (isset($account['phone']) ? $account['phone'] : ''));
        $row['contact_mobile'] = trim((string) (isset($account['contact_mobile']) ? $account['contact_mobile'] : ''));
        $row['phone_countries'] = array(
            'account_phone'  => (string) ($account['country_code'] ?? ''),
            'contact_mobile' => pg_sms_contact_countries($account),
        );
        $row['customer_wanted'] = !isset($account['overdue_notify_customer']) || ((int) $account['overdue_notify_customer'] === 1);

        if ($row['snoozed_until'] > $now) {
            $row['phase'] = 'snoozed';
        } elseif ($every || ($row['notified_at'] === 0)) {
            $row['phase'] = 'new';
        } elseif ($followups && ($row['second_notified_at'] === 0) && ((int) $row['days'] >= ($threshold + $second_after))) {
            $row['phase'] = 'second';
        } else {
            $row['phase'] = 'known';
        }

        $documents[] = $row;
    }

    return erp_overdue_notify_sort($documents, erp_aging_unallocated($open_rows, 'sales', $today), erp_own_debt($open_rows, $today));
}

/**
 * The documents past their threshold, by what the digest does with them,
 * once the money standing on their accounts is weighed, and after it what the
 * firm owes them on due invoices of theirs (own_debt.php). Pure.
 *
 * The money is set against the oldest document first, one put off or
 * announced before included; those under the threshold fell due later. The
 * document of a cancelled order comes after all the others: the customer is
 * not asked for it, so it may not take what pays the ones they are asked for.
 * So does what the cancelled ones of an invoice's orders come to
 * (cancelled_open). When
 * nothing is left of the documents the digest would list, the customer is
 * not asked for them; otherwise all of them are listed and the mail says
 * what is held and what is left. Each currency is weighed alone: a receipt
 * closes only a document in its own.
 *
 * Added to each row: 'money_left' (what is left of it after both),
 * 'cancelled_left' (the part of that on its cancelled orders),
 * 'money_held' (all the account holds in its currency), 'money_on_account'
 * (currency => kurus, all the account holds), 'own_debt' (all the firm owes in
 * its currency), 'own_debts' (erp_own_debt() of the account), 'money_used' and
 * 'covered_by' (what of the money and which purchase invoices cover it).
 *
 * @param array $documents    rows with a 'phase' (new, second, known or
 *                            snoozed), the oldest due first
 * @param array $unallocated  erp_aging_unallocated()
 * @param array $own          erp_own_debt()
 * @return array  erp_overdue_notify_candidates()
 */
function erp_overdue_notify_sort($documents, $unallocated, $own = array())
{
    $result = array('new' => array(), 'second' => array(), 'known' => array(), 'snoozed' => array(), 'covered' => array());
    $rest = array();
    $asked = array();

    // Both parts keep their order, and the lists below keep the caller's.
    $weighed = array_filter($documents, function ($row) {
        return empty($row['order_cancelled']);
    });
    $weighed += $documents;

    // An invoice of several orders with cancelled ones is weighed twice: what
    // the others come to in its place, the cancelled part after all documents.
    $parts = array();

    foreach ($weighed as $index => $row) {
        $parts[] = array($index, (int) $row['open'] - (int) ($row['cancelled_open'] ?? 0), false);
    }

    foreach ($weighed as $index => $row) {
        if ((int) ($row['cancelled_open'] ?? 0) > 0) {
            $parts[] = array($index, (int) $row['cancelled_open'], true);
        }
    }

    $covers = array();

    foreach ($parts as $part) {
        list($index, $open, $is_cancelled) = $part;
        $row = $weighed[$index];
        $account_id = (int) $row['account_id'];
        $code = erp_fx_money_currency($row);
        $money = array_map(function ($held) {
            return (int) $held['amount'];
        }, $unallocated[$account_id] ?? array());

        if (!isset($rest[$account_id][$code])) {
            $rest[$account_id][$code] = array('money' => $money[$code] ?? 0, 'invoices' => $own[$account_id][$code]['invoices'] ?? array());
        }

        $taken = erp_own_debt_take($open, $rest[$account_id][$code]);
        $first = $covers[$index] ?? array('left' => 0, 'money' => 0, 'invoices' => array());
        $covers[$index] = array('left' => $first['left'] + $taken['left'], 'money' => $first['money'] + $taken['money'],
            'invoices' => array_values(array_column(array_merge($first['invoices'], $taken['invoices']), null, 'id')));

        $row['money_left'] = $covers[$index]['left'];
        $row['cancelled_left'] = $is_cancelled ? $taken['left'] : 0;
        $row['money_used'] = $covers[$index]['money'];
        $row['covered_by'] = $covers[$index]['invoices'];
        $row['money_held'] = $money[$code] ?? 0;
        $row['money_on_account'] = $money;
        $row['own_debt'] = (int) ($own[$account_id][$code]['amount'] ?? 0);
        $row['own_debts'] = $own[$account_id] ?? array();
        $documents[$index] = $row;
    }

    foreach (array_keys($covers) as $index) {
        if (in_array($documents[$index]['phase'], array('new', 'second'), true)) {
            $asked[] = $documents[$index];
        }
    }

    $owed = array_flip(array_map('erp_overdue_row_key', erp_overdue_money_owed($asked)));

    foreach ($documents as $row) {
        $covered = in_array($row['phase'], array('new', 'second'), true)
            ? !isset($owed[erp_overdue_row_key($row)])
            : (($row['phase'] === 'known') && ($row['money_left'] <= 0));

        $result[$covered ? 'covered' : $row['phase']][] = $row;
    }

    return $result;
}

/**
 * What tells one open document from another: the invoice's id, or the line's
 * below zero, as a line of an opening balance has no invoice. Pure.
 *
 * @param array $row  erp_aging_invoices() or erp_opening_lines_joined()
 * @return int
 */
function erp_overdue_row_key($row)
{
    return ((int) ($row['opening_txn_id'] ?? 0) > 0) ? -(int) $row['opening_txn_id'] : (int) $row['id'];
}

/**
 * The ids behind these documents, by the table their stamps stand in. Pure.
 *
 * @param array $rows  erp_aging_invoices() or erp_opening_lines_joined()
 * @return array  ['invoices' => int[], 'lines' => int[]]
 */
function erp_overdue_ids($rows)
{
    $ids = array('invoices' => array(), 'lines' => array());

    foreach ($rows as $row) {
        $key = erp_overdue_row_key($row);
        $ids[($key < 0) ? 'lines' : 'invoices'][] = abs($key);
    }

    return $ids;
}

/**
 * Writes one of the four stamps on these documents, each in its own table.
 *
 * @param string $column
 * @param array  $rows
 * @param int    $now
 * @return void
 */
function erp_overdue_stamp($column, $rows, $now)
{
    $ids = erp_overdue_ids($rows);

    if ($ids['invoices']) {
        db("UPDATE erp_invoices SET " . $column . " = '" . (int) $now . "' WHERE id IN (" . implode(',', $ids['invoices']) . ")");
    }

    if ($ids['lines']) {
        db("UPDATE erp_account_transactions SET " . $column . " = '" . (int) $now . "' WHERE id IN (" . implode(',', $ids['lines']) . ")");
    }
}

/**
 * These documents without the ones the money on the account pays: an
 * account's documents in one currency stay together while anything is left of
 * them, and go together when nothing is. Asked again whenever a list gets
 * shorter, or a customer would be written to about a sum of 0. Pure.
 *
 * @param array $rows  from erp_overdue_notify_sort()
 * @return array  the rows, in their order
 */
function erp_overdue_money_owed($rows)
{
    $left = array();

    foreach ($rows as $row) {
        $key = (int) $row['account_id'] . ' ' . erp_fx_money_currency($row);
        $left[$key] = ($left[$key] ?? 0) + (int) $row['money_left'];
    }

    return array_values(array_filter($rows, function ($row) use ($left) {
        return $left[(int) $row['account_id'] . ' ' . erp_fx_money_currency($row)] > 0;
    }));
}

/**
 * What a customer's mail says of the money their account holds and of what the
 * firm owes them: one line per currency of the documents it lists, with what
 * is left of those. Pure.
 *
 * @param array $rows  one account's documents, from erp_overdue_notify_sort()
 * @return array  [['currency' => string, 'held' => kurus, 'own' => kurus, 'left' => kurus]]
 */
function erp_overdue_money_lines($rows)
{
    $lines = array();

    foreach ($rows as $row) {
        if (((int) ($row['money_held'] ?? 0) > 0) || ((int) ($row['own_debt'] ?? 0) > 0)) {
            $code = erp_fx_money_currency($row);
            $lines[$code] = array(
                'currency' => $code,
                'held' => (int) $row['money_held'],
                'own' => (int) ($row['own_debt'] ?? 0),
                'left' => ($lines[$code]['left'] ?? 0) + (int) $row['money_left'],
            );
        }
    }

    return array_values($lines);
}

/**
 * One of those lines in words, as the customer reads it. Pure.
 *
 * @param array $line  from erp_overdue_money_lines()
 * @return string  plain text
 */
function erp_overdue_money_line_text($line)
{
    $held = erp_money_out_currency($line['held'], $line['currency'], false);
    $own = erp_money_out_currency($line['own'], $line['currency'], false);
    $left = erp_money_out_currency($line['left'], $line['currency'], false);

    if ($line['own'] <= 0) {
        return lang(array('string' => 'Your account holds {var:1} that is not yet matched to a document. Set against the oldest document first, it leaves {var:2} to pay on the documents above.', 'vars' => array($held, $left)));
    }

    return ($line['held'] > 0)
        ? lang(array('string' => 'Your account holds {var:1} that is not yet matched to a document, and we owe you {var:2} on your invoices that are due. Set against the oldest document first, the two leave {var:3} to pay on the documents above.', 'vars' => array($held, $own, $left)))
        : lang(array('string' => 'We owe you {var:1} on your invoices that are due. Set against the oldest document first, that leaves {var:2} to pay on the documents above.', 'vars' => array($own, $left)));
}

/**
 * The accounts among these documents that hold money, each once. Pure.
 *
 * @param array $rows  from erp_overdue_notify_sort()
 * @return array  account id => ['title' => string, 'money' => currency => kurus]
 */
function erp_overdue_money_accounts($rows)
{
    $accounts = array();

    foreach ($rows as $row) {
        if (!empty($row['money_on_account'])) {
            $accounts[(int) $row['account_id']] = array('title' => (string) $row['title'], 'money' => $row['money_on_account']);
        }
    }

    return $accounts;
}

/**
 * Sum of the open amounts in the base currency.
 *
 * @param array $rows
 * @return int  kurus
 */
function erp_overdue_notify_total($rows)
{
    $total = 0;

    foreach ($rows as $row) {
        $total += (int) $row['open_base'];
    }

    return $total;
}

/**
 * The sales documents these accounts are late to pay today, by account: past
 * their due date whatever the reminder's threshold, less what the reminder
 * leaves out too (erp_overdue_accounts_of()). The open lines of an opening
 * balance are among them.
 *
 * @param int[] $account_ids
 * @return array  account id => erp_overdue_notify_sort() rows
 */
function erp_overdue_accounts(array $account_ids)
{
    $account_ids = array_values(array_unique(array_filter(array_map('intval', $account_ids))));

    if (!$account_ids) {
        return array();
    }

    $today = date('Y-m-d');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_lines.php');
    $open_rows = erp_opening_lines_joined(erp_aging_invoices('', $today, array('account_ids' => $account_ids)), $today, $account_ids);

    return erp_overdue_accounts_of($open_rows, erp_overdue_orders($open_rows), erp_aging_unallocated($open_rows, 'sales', $today), erp_own_debt($open_rows, $today));
}

/**
 * erp_overdue_accounts() without the database: a document whose order was
 * paid is no debt of the customer (erp_overdue_unpaid_documents()), nor are
 * documents the money on the account covers (erp_overdue_notify_sort()).
 * Pure.
 *
 * @param array $open_rows    erp_aging_invoices(), both directions
 * @param array $orders       erp_overdue_orders()
 * @param array $unallocated  erp_aging_unallocated()
 * @param array $own          erp_own_debt()
 * @return array  account id => rows
 */
function erp_overdue_accounts_of($open_rows, $orders, $unallocated, $own = array())
{
    $late = array();

    foreach (erp_overdue_unpaid_documents($open_rows, $orders) as $row) {
        if (((string) $row['direction'] === 'sales') && ((int) $row['days'] > 0)) {
            $late[] = array('phase' => 'new') + $row;
        }
    }

    $accounts = array();

    foreach (erp_overdue_notify_sort($late, $unallocated, $own)['new'] as $row) {
        $accounts[(int) $row['account_id']][] = $row;
    }

    return $accounts;
}

/**
 * The absolute address of the panel screen that shows every overdue sale, for
 * the mail and the device banner. The bell uses the relative form.
 *
 * @return string
 */
function erp_overdue_notify_url()
{
    return URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/' . pg_erp_overdue_list_url();
}

/**
 * The sentence a digest opens with.
 *
 * It is the bell row's own description, asked of the display function that
 * renders the bell, so the mail, the banner and the bell say the same thing
 * and the wording lives in one place.
 *
 * @param int    $new     Documents announced for the first time
 * @param int    $second  Documents announced a second time
 * @param string $total   The formatted total of both
 * @return string
 */
function erp_overdue_notify_headline($new, $second, $total)
{
    include_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

    $display = pg_notification_display(array(
        'action'      => 'erp_overdue',
        'title'       => (string) (int) $new,
        'form_id'     => (string) (int) $second,
        'order_total' => (string) $total,
    ));

    // The description is HTML-escaped for the bell; the mail escapes on output.
    return html_entity_decode((string) $display['description'], ENT_QUOTES, 'UTF-8');
}

/**
 * The panel screen of one overdue document. Pure.
 *
 * @param array $row
 * @return string  relative to the software's folder, not escaped
 */
function erp_overdue_row_url($row)
{
    return (erp_overdue_row_key($row) < 0)
        ? 'edit_erp_account.php?id=' . (int) $row['account_id']
        : 'edit_erp_invoice.php?id=' . (int) $row['id'];
}

/**
 * One table of documents for a mail body: the document with its dates under
 * it, and its open amount beside it. Two columns, because six in a row were
 * wider than a phone and the amount, the last one, was out of sight; the same
 * markup on every width, since Outlook and others know no media query. Inline
 * styles only: mail clients drop stylesheets. Every value from a row is
 * escaped here.
 *
 * @param array $rows
 * @param bool  $with_account  Show the account's name (the panel's digest);
 *                             the customer's own mail leaves it out.
 * @param bool  $with_link     Link the number to the panel screen: the
 *                             invoice's, or the account of a line of its
 *                             opening balance
 * @return string
 */
function erp_overdue_notify_table_html($rows, $with_account, $with_link)
{
    $cell = 'padding: 8px 6px; border-bottom: 1px solid #dddddd; font-size: 14px; line-height: 20px; vertical-align: top;';
    $head = $cell . ' background: #f3f3f3; font-weight: bold;';
    // A long name or number without a space breaks instead of widening the table.
    $break = ' text-align: left; word-wrap: break-word; word-break: break-word;';
    $right = ' text-align: right; white-space: nowrap;';

    $body = '';

    foreach ($rows as $row) {
        $number = h($row['full_number']);

        if ($with_link) {
            $number = '<a href="' . h(URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/' . erp_overdue_row_url($row)) . '">' . $number . '</a>';
        }

        $lines = array();

        foreach (array(
            array(lang('Date'), erp_document_date($row['issue_date'])),
            array(lang('Due Date'), erp_document_date($row['effective_due'])),
            array(lang('Days overdue'), (int) $row['days']),
        ) as $line) {
            $lines[] = h($line[0]) . ': ' . h($line[1]);
        }

        if ($with_account && !empty($row['order_cancelled'])) {
            $lines[] = h(lang('Its order was cancelled: the customer is not reminded of it. Cancel or return the invoice.'));
        }

        if ($with_account && !empty($row['customer_passed'])) {
            $lines[] = h(lang('From the opening balance and late before the reminders read it: the site does not write to the customer about it by itself.'));
        }

        $body .= '
            <tr>
                <td align="left" valign="top" style="' . $cell . $break . '">' . ($with_account ? h($row['title']) . '<br>' : '') . $number . '<br><span style="font-size: 13px; color: #555555;">' . implode('<br>', $lines) . '</span></td>
                <td align="right" valign="top" style="' . $cell . $right . '">' . h(erp_money_out_currency((int) $row['open'], $row['currency'], false)) . '</td>
            </tr>';
    }

    return '
        <table width="100%" cellspacing="0" cellpadding="0" style="border-collapse: collapse; width: 100%;">
            <thead>
                <tr>
                    <th align="left" style="' . $head . $break . '">' . h($with_account ? lang('Account') . ' / ' . lang('Document') : lang('Document')) . '</th>
                    <th align="right" style="' . $head . $right . '">' . h(lang('Open amount')) . '</th>
                </tr>
            </thead>
            <tbody>' . $body . '
            </tbody>
        </table>';
}

/**
 * The HTML body of the panel's digest.
 *
 * email() adds the <base> tag and the text alternative itself.
 *
 * @param array $new        Rows announced for the first time
 * @param array $second     Rows announced for the second and last time
 * @param array $known      Rows already announced, still open
 * @param int   $customers  How many customers were written to by this digest
 * @param int   $texted     How many customers' text messages were queued
 * @param array $covered    Rows the money on their account covers
 * @param string $addresses pg_erp_account_addresses_digest_html()
 * @return string
 */
function erp_overdue_notify_digest_html($new, $second, $known, $customers = 0, $texted = 0, $covered = array(), $addresses = '')
{
    $paragraph = 'font-size: 14px;';
    $heading = 'font-size: 15px; margin: 22px 0 8px 0;';

    $total = erp_money_out(erp_overdue_notify_total($new) + erp_overdue_notify_total($second), false);

    $output_new = '';

    if ($new) {
        $output_new = '
        <h3 style="' . $heading . '">' . h(lang(array('string' => 'Passed the reminder threshold: {var:1} document(s)', 'vars' => count($new)))) . '</h3>'
            . erp_overdue_notify_table_html($new, true, true);
    }

    $output_second = '';

    if ($second) {
        $output_second = '
        <h3 style="' . $heading . '">' . h(lang(array('string' => 'Still open a month past the threshold: {var:1} document(s)', 'vars' => count($second)))) . '</h3>
        <p style="' . $paragraph . ' color: #555555; margin: 0 0 8px 0;">' . h(lang('These were announced in an earlier reminder. This is their second and last appearance; from now on they count only in the total below.')) . '</p>'
            . erp_overdue_notify_table_html($second, true, true);
    }

    $output_known = '';

    if ($known) {
        $output_known = '
        <p style="' . $paragraph . ' color: #555555;">' . h(lang(array(
            'string' => 'Still open from earlier reminders: {var:1} document(s), {var:2}.',
            'vars'   => array(count($known), erp_money_out(erp_overdue_notify_total($known), false))))) . '</p>';
    }

    $output_money = '';

    if ($covered) {
        $output_money = '
        <p style="' . $paragraph . ' color: #555555;">' . h(lang(array('string' => array_filter(array_column($covered, 'covered_by'))
            ? 'No reminder for {var:1} overdue document(s): the unallocated money on the account or what you owe it yourself covers them.'
            : 'No reminder for {var:1} overdue document(s): the unallocated money on the account covers them.', 'vars' => count($covered)))) . '</p>';
    }

    foreach (erp_overdue_money_accounts(array_merge($new, $second, $covered)) as $account) {
        $amounts = array();

        foreach ($account['money'] as $code => $amount) {
            $amounts[] = erp_money_out_currency($amount, $code, false);
        }

        $output_money .= '
        <p style="' . $paragraph . ' margin: 0 0 4px 0;">' . h(lang(array('string' => '{var:1}: {var:2} on the account is matched to no document.', 'vars' => array($account['title'], implode(', ', $amounts))))) . '</p>';
    }

    $told = array();

    foreach (array_merge($new, $second, $covered) as $row) {
        if (!empty($row['own_debts']) && !isset($told[(int) $row['account_id']])) {
            $told[(int) $row['account_id']] = true;
            $output_money .= '
        <p style="' . $paragraph . ' margin: 0 0 4px 0;">' . h($row['title'] . ': ' . implode(' ', erp_own_debt_staff_texts($row['own_debts']))) . '</p>';
        }
    }

    // A deposit is no reason to leave a reminder out; it is named beside it.
    $told = array();

    foreach (array_merge($new, $second, $covered) as $row) {
        if (!empty($row['held_deposits']) && !isset($told[(int) $row['account_id']])) {
            $told[(int) $row['account_id']] = true;
            $output_money .= '
        <p style="' . $paragraph . ' margin: 0 0 4px 0;">' . h($row['title'] . ': ' . implode(' ', erp_held_deposit_staff_texts($row['held_deposits']))) . '</p>';
        }
    }

    $output_customers = '';

    if ((int) $customers > 0) {
        $output_customers = '
        <p style="' . $paragraph . ' color: #555555;">' . h(lang(array('string' => 'A reminder e-mail went to {var:1} customer(s).', 'vars' => (int) $customers))) . '</p>';
    }

    if ((int) $texted > 0) {
        $output_customers .= '
        <p style="' . $paragraph . ' color: #555555;">' . h(lang(array('string' => 'A reminder text message was queued for {var:1} customer(s).', 'vars' => (int) $texted))) . '</p>';
    }

    return '<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>' . h(lang('Overdue receivables')) . '</title>
</head>
<body style="font-family: Arial, Helvetica, sans-serif; color: #222222; background: #ffffff; margin: 0; padding: 20px;">
    <div style="max-width: 760px; margin: 0 auto;">
        <h2 style="font-size: 18px; margin: 0 0 12px 0;">' . h(ORGANIZATION_NAME) . ' &middot; ' . h(lang('Overdue receivables')) . '</h2>
        <p style="' . $paragraph . '">' . h(erp_overdue_notify_headline(count($new), count($second), $total)) . '</p>'
        . $output_new . $output_second . $output_known . $output_money . $output_customers . $addresses . '
        <p style="' . $paragraph . ' margin-top: 18px;"><a href="' . h(erp_overdue_notify_url()) . '">' . h(lang('Open the overdue list')) . '</a></p>
        <p style="font-size: 12px; color: #888888;">' . h(lang('This reminder is sent by the ERP module. The threshold and the recipients are set in Site Settings › Accounting › Reminders and notices.')) . '</p>
    </div>
</body>
</html>';
}

/**
 * The HTML body of the reminder a customer receives.
 *
 * Plain and short: who is writing, which documents, what is open, how to
 * reach the store. No link into the panel, which is not theirs to open. The
 * documents are listed in their own currency; a total is given only when they
 * share one, because a sum across currencies is not a figure anybody can pay.
 *
 * @param string $account_title
 * @param array  $rows          The account's documents in this digest
 * @param bool   $has_second    Any of them announced before
 * @param string $phone         The organization's phone number, '' for none
 * @return string
 */
function erp_overdue_customer_mail_html($account_title, $rows, $has_second, $phone = '')
{
    $paragraph = 'font-size: 14px; margin: 0 0 12px 0;';

    $currencies = array();
    $open = 0;

    foreach ($rows as $row) {
        $currencies[strtoupper((string) $row['currency'])] = true;
        $open += (int) $row['open'];
    }

    $output_total = '';

    if (count($currencies) === 1) {
        $output_total = '
        <p style="' . $paragraph . ' margin-top: 12px; font-weight: bold;">' . h(lang(array('string' => 'Total outstanding: {var:1}', 'vars' => erp_money_out_currency($open, key($currencies), false)))) . '</p>';
    }

    $output_money = '';

    foreach (erp_overdue_money_lines($rows) as $line) {
        $output_money .= '
        <p style="' . $paragraph . '">' . h(erp_overdue_money_line_text($line)) . '</p>';
    }

    $first = reset($rows);

    foreach (erp_held_deposit_texts(is_array($first) ? (array) ($first['held_deposits'] ?? array()) : array()) as $text) {
        $output_money .= '
        <p style="' . $paragraph . '">' . h($text) . '</p>';
    }

    $output_second = '';

    if ($has_second) {
        $output_second = '
        <p style="' . $paragraph . '">' . h(lang('This is our second reminder for one or more of these documents.')) . '</p>';
    }

    // The plain-text part would write a link's address after the number, so
    // the number stands as text, as the e-mail address does.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/organization_address.php');
    $sender = erp_overdue_notify_sender();

    return '<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>' . h(lang('Payment reminder')) . '</title>
</head>
<body style="font-family: Arial, Helvetica, sans-serif; color: #222222; background: #ffffff; margin: 0; padding: 20px;">
    <div style="max-width: 760px; margin: 0 auto;">
        <h2 style="font-size: 18px; margin: 0 0 16px 0;">' . h(ORGANIZATION_NAME) . ' &middot; ' . h(lang('Payment reminder')) . '</h2>
        <p style="' . $paragraph . '">' . h(lang(array('string' => 'Dear {var:1},', 'vars' => $account_title))) . '</p>
        <p style="' . $paragraph . '">' . h(lang('According to our records the following document(s) have passed their due date and are still open. If you have already paid, please disregard this message; the payment may not have reached our records yet.')) . '</p>'
        . erp_overdue_notify_table_html($rows, false, false)
        . $output_total
        . $output_money
        . $output_second . '
        <p style="' . $paragraph . ' margin-top: 12px;">' . h(lang('If you have a question about any of these documents, simply reply to this e-mail.')) . '</p>
        <p style="' . $paragraph . '">' . h(ORGANIZATION_NAME) . (($sender !== '') ? '<br>' . h($sender) : '') . (($phone !== '') ? '<br>' . pg_organization_phone_html($phone, false) : '') . '</p>
    </div>
</body>
</html>';
}

/**
 * The address an account's payment reminder goes to (pure).
 *
 * @param array $document  one of its documents, with account_email and
 *                         customer_wanted
 * @return string  '' when the account asked not to be written to or has no
 *                 usable address
 */
function erp_overdue_customer_address($document)
{
    $address = (string) $document['account_email'];

    return ($document['customer_wanted'] && ($address !== '') && filter_var($address, FILTER_VALIDATE_EMAIL)) ? $address : '';
}

/**
 * Writes one account's payment reminder and stamps the documents it names
 * with customer_notified_at. Which documents are named is the caller's.
 *
 * @param int   $account_id
 * @param array $documents  at least one, from 0, as erp_overdue_money_owed()
 *                          returns them
 * @param int   $now
 * @param bool  $by_hand    a person sent it: it is no notice of the run's, so
 *                          it does not call itself the second one
 * @return string  'sent', 'skipped' (no address to write to) or 'failed'
 */
function erp_overdue_notify_customer($account_id, $documents, $now, $by_hand = false)
{
    $first = $documents[0];
    $address = erp_overdue_customer_address($first);

    if ($address === '') {
        return 'skipped';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/organization_address.php');

    $sender = erp_overdue_notify_sender();
    $phone = pg_organization_phone();
    $has_second = !$by_hand && (erp_overdue_sms_stage($documents) === 'second');

    $mail = erp_outsider_lang(erp_account_language($account_id), function () use ($first, $documents, $has_second, $phone) {
        return array(
            'subject' => lang(array('string' => '{var:1} - payment reminder', 'vars' => ORGANIZATION_NAME)),
            'body'    => erp_overdue_customer_mail_html((string) $first['title'], $documents, $has_second, $phone),
        );
    });

    $sent = email(array(
        'to'                 => $address,
        'from_name'          => ORGANIZATION_NAME,
        'from_email_address' => $sender,
        'reply_to'           => $sender,
        'subject'            => $mail['subject'],
        'format'             => 'html',
        'body'               => $mail['body'],
        'type'               => 'system',
        'queue'              => true,
        // Stamped as mailed: the next digest would mail the customer again
        // beside the kept message.
        'keep_refused'       => 'handed',
    ));

    // A database restarted while the mail server answered would leave the
    // documents unstamped, and the next run would mail the customer again.
    if (function_exists('pg_db_guard_wait_back')) {
        pg_db_guard_wait_back((PHP_SAPI === 'cli') ? 120 : 20);
    }

    if (!$sent) {
        return 'failed';
    }

    erp_overdue_stamp('customer_notified_at', $documents, $now);

    return 'sent';
}

/**
 * Writes to the customers whose documents are in this digest.
 *
 * One mail per account, listing that account's documents from both lists,
 * in the account's language (erp_account_language()).
 * An account without a usable address, or one that asked not to be written
 * to, is passed over without complaint: the panel's own digest says how many
 * customers were reached. A mail that went out stamps its documents with
 * customer_notified_at so the invoice screen can say so. The invoice of an
 * order that is paid is left out (erp_overdue_unpaid_documents()): the digest
 * lists it, as its receipt is still to be recorded, but that is no debt of
 * the customer's. So is the invoice of a cancelled order, which the digest
 * lists with those words, and a line of an opening balance the run passes over
 * (erp_overdue_lines_passed()).
 *
 * Beside the mail, and whatever the mail switch says, one text message per
 * account is queued while the SMS Messages card's overdue reminder is on
 * (erp_overdue_sms_queue()).
 *
 * @param array $rows  New and second rows together
 * @param int   $now
 * @return array  ['sent' => accounts written to, 'skipped' => accounts passed over, 'failed' => mails refused,
 *                 'texted' => accounts whose text message was queued]
 */
function erp_overdue_notify_customers($rows, $now)
{
    $result = array('sent' => 0, 'skipped' => 0, 'failed' => 0, 'texted' => 0);

    if (!erp_overdue_notify_followups_ready()) {
        return $result;
    }

    $by_account = array();

    $rows = array_filter($rows, function ($row) {
        return empty($row['customer_passed']);
    });

    foreach (erp_overdue_asked_of_customer($rows, erp_overdue_orders($rows)) as $row) {
        $by_account[(int) $row['account_id']][] = $row;
    }

    $result['texted'] = erp_overdue_sms_queue($by_account, $now);

    if (!defined('ERP_OVERDUE_NOTIFY_CUSTOMER') || !ERP_OVERDUE_NOTIFY_CUSTOMER) {
        return $result;
    }

    if (erp_overdue_notify_sender() === '') {
        return $result;
    }

    foreach ($by_account as $account_id => $documents) {
        $documents = erp_overdue_money_owed(array_filter($documents, 'erp_overdue_customer_mail_owed'));

        // Every document already mailed at this notice by a run that stopped
        // before its stamps, or paid by the money on the account: nothing
        // left to write about.
        if (!$documents) {
            continue;
        }

        $result[erp_overdue_notify_customer($account_id, $documents, $now)]++;
    }

    return $result;
}

/**
 * The orders behind these documents, as erp_overdue_unpaid_documents() asks
 * them. None on a site without orders.paid_at.
 *
 * @param array $rows  documents with id and order_id
 * @return array  orders rows: id, status, paid_at, type, gift_card_short and
 *                follows_kind when they exist; an order that shares its
 *                invoice also has invoices (the ids of those documents that
 *                name it on their lines), total, returned, cancelled_at, returns
 *                (erp_overdue_shared_returns()) and receipts, those of all
 *                these invoices (erp_auto_receipt_shared_moves())
 */
function erp_overdue_orders($rows)
{
    if (!pg_schema_has('orders', 'paid_at')) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_orders.php');
    $ids = array_unique(array_filter(array_map('intval', array_column((array) $rows, 'order_id'))));
    $unnamed = array();

    foreach ((array) $rows as $row) {
        if (((int) ($row['order_id'] ?? 0) <= 0) && isset($row['id'])) {
            $unnamed[] = array('id' => erp_overdue_row_key($row), 'order_id' => 0);
        }
    }

    $shared = array();

    foreach (erp_invoices_orders($unnamed) as $invoice_id => $order_ids) {
        foreach ($order_ids as $order_id) {
            $shared[$order_id][] = $invoice_id;
        }
    }

    $orders = $ids ? erp_overdue_orders_read($ids) : array();

    if ($shared) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/cash_on_delivery.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/auto_receipt_writer.php');

        $invoice_ids = array_unique(array_merge(...array_values($shared)));
        $returns = erp_overdue_shared_returns($invoice_ids);
        $receipts = erp_auto_receipt_shared_moves($invoice_ids);

        foreach (erp_overdue_orders_read(array_keys($shared), ", total, " . pg_order_erp_returned_amount_sql() . " AS returned" . (pg_schema_has('orders', 'cancelled_at') ? ", cancelled_at" : "")) as $order) {
            $orders[] = array('invoices' => $shared[(int) $order['id']], 'returns' => $returns[(int) $order['id']] ?? array(), 'receipts' => $receipts) + $order;
        }
    }

    return $orders;
}

/**
 * What went back of each order of these invoices, by the day of the return
 * invoice, cancelled ones left out.
 *
 * @param int[] $invoice_ids  invoices of several orders
 * @return array  order id => [[date, amount], ...] by day
 */
function erp_overdue_shared_returns($invoice_ids)
{
    $returns = array();

    foreach ((array) db_items("SELECT l.order_id, d.issue_date, SUM(" . erp_invoice_line_payable_sql('l') . ") AS amount
        FROM erp_invoices d
        INNER JOIN erp_invoice_items l ON l.invoice_id = d.id
        WHERE d.parent_invoice_id IN (" . implode(',', array_map('intval', $invoice_ids)) . ") AND d.doc_type = 'return' AND d.status <> 'cancelled' AND l.order_id > 0
        GROUP BY l.order_id, d.issue_date
        ORDER BY d.issue_date ASC") as $row) {
        $returns[(int) $row['order_id']][] = array('date' => (string) $row['issue_date'], 'amount' => (int) $row['amount']);
    }

    return $returns;
}

/**
 * erp_overdue_orders() of given orders.
 *
 * @param int[]  $ids
 * @param string $more  further columns, each after a comma
 * @return array
 */
function erp_overdue_orders_read($ids, $more = '')
{
    return (array) db_items("SELECT id, status, paid_at" . (pg_schema_has('orders', 'type') ? ", type" : "") . (pg_schema_has('orders', 'gift_card_short') ? ", gift_card_short" : "") . (pg_schema_has('orders', 'follows_kind') ? ", follows_kind" : "") . $more . "
        FROM orders WHERE id IN (" . implode(',', array_map('intval', $ids)) . ")");
}

/**
 * The orders behind the documents that stand for several, by document. Pure.
 *
 * @param array $orders  erp_overdue_orders()
 * @return array  invoice id => orders rows, receipts those of that invoice
 */
function erp_overdue_shared_orders($orders)
{
    $shared = array();

    foreach ((array) $orders as $order) {
        foreach ($order['invoices'] ?? array() as $invoice_id) {
            $shared[(int) $invoice_id][] = array('receipts' => $order['receipts'][(int) $invoice_id] ?? array()) + $order;
        }
    }

    return $shared;
}

/**
 * What an order that shares its invoice still owes: its total less what went
 * back of it, of a paid one the part it still asks for. The money on the
 * invoice is not split between the orders. Pure.
 *
 * @param array $order  a row of erp_overdue_shared_orders()
 * @return int minor units
 */
function erp_overdue_shared_order_owes($order)
{
    return ((int) $order['paid_at'] > 0) ? pg_order_short_asked($order) : max(0, (int) $order['total'] - (int) $order['returned']);
}

/**
 * The documents the customer still has to pay: those without an order whose
 * payment came in.
 *
 * A card payment and Payment Received write orders.paid_at and leave the
 * invoice open until staff record the receipt, so the customer was reminded
 * of money they had sent. A part the gift cards left unpaid is still owed
 * while the order asks for it (pg_order_short_asked()). Of an exchange order
 * only that is owed: the invoice is open by the return's part too until the
 * return invoice is issued. An invoice of several orders is owed by what its
 * unpaid ones still ask for (erp_overdue_shared_asked()).
 *
 * @param array $rows    documents with id and order_id (0 for none)
 * @param array $orders  erp_overdue_orders()
 * @return array  the rows, in their order
 */
function erp_overdue_unpaid_documents($rows, $orders)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
    $paid = array();
    $rest = array();

    foreach ((array) $orders as $order) {
        if ((int) $order['paid_at'] <= 0) {
            continue;
        }

        $asked = pg_order_short_asked($order);

        if ($asked <= 0) {
            $paid[(int) $order['id']] = true;
        } elseif (pg_order_short_reason($order) === 'exchange') {
            $rest[(int) $order['id']] = $asked;
        }
    }

    $unpaid = array();
    $shared = erp_overdue_shared_orders($orders);

    foreach ((array) $rows as $row) {
        $order_id = (int) ($row['order_id'] ?? 0);
        $of = ($shared && ($order_id <= 0)) ? ($shared[erp_overdue_row_key($row)] ?? array()) : array();

        if ($of && max(array_map('intval', array_column($of, 'paid_at'))) > 0) {
            $owes = erp_overdue_shared_asked($row, $of);

            if ($owes > 0) {
                $unpaid[] = erp_overdue_document_at_most($row, $owes);
            }
        } elseif (!isset($paid[$order_id])) {
            $unpaid[] = isset($rest[$order_id]) ? erp_overdue_document_at_most($row, $rest[$order_id]) : $row;
        }
    }

    return $unpaid;
}

/**
 * What an invoice of several orders still asks its customer for: the unpaid
 * orders, never more than is open without the payments that wait for their
 * receipt (erp_auto_receipt_shared_waiting()). Pure.
 *
 * @param array $row     a document, with open when it is known
 * @param array $orders  its rows of erp_overdue_shared_orders()
 * @return int minor units
 */
function erp_overdue_shared_asked($row, $orders)
{
    $owes = (int) array_sum(array_map('erp_overdue_shared_order_owes', $orders));

    if (!isset($row['open'])) {
        return $owes;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/auto_receipt_writer.php');
    $waiting = erp_auto_receipt_shared_waiting($orders, erp_auto_receipt_shared_receipts($orders[0]['receipts'] ?? array()));
    $open = (int) $row['open'];

    foreach ($orders as $order) {
        if (isset($waiting[(int) $order['id']])) {
            $open -= max(0, (int) $order['total'] - (int) $order['returned'] - pg_order_short_asked($order));
        }
    }

    return max(0, min($owes, $open));
}

/**
 * What comes off an invoice of several orders, beside what is booked on it,
 * for the orders that are paid: each its own total from the day its payment
 * came until the invoice holds the receipt of it
 * (erp_auto_receipt_shared_waiting(), asked of every day as it stood). A
 * cancelled order nobody paid is off whole from the day of its cancel, as the
 * reminder asks for the others alone (erp_overdue_asked_of_customer()); before
 * that day, or when it is not known, only what the other money on the invoice
 * does not cover is off. Goods that went back are off by their return invoice from
 * its day on, and by the order until then. Pure.
 *
 * @param array  $orders  the invoice's rows of erp_overdue_shared_orders()
 * @param array  $booked  date, amount and, for a return invoice, returned
 * @param string $cancelled_on  Y-m-d the cancelled orders are off from, ''
 *                              for a reader that keeps them
 * @return array  [[date, amount], ...] by day
 */
function erp_overdue_shared_reductions($orders, $booked, $cancelled_on = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/auto_receipt_writer.php');
    $days = array();
    $off = array();

    foreach ($orders as $order) {
        $paid_on = ((int) $order['paid_at'] > 0) ? date('Y-m-d', (int) $order['paid_at']) : '';
        $gone_on = ((string) $order['status'] === 'cancelled') ? $cancelled_on : '';
        $day = ($gone_on !== '') ? $gone_on : $paid_on;
        $whole_on = (($gone_on !== '') && ((int) ($order['cancelled_at'] ?? 0) > 0)) ? max($gone_on, date('Y-m-d', (int) $order['cancelled_at'])) : '';

        if ($day === '') {
            continue;
        }

        $returns = $order['returns'] ?? array(array('date' => $day, 'amount' => (int) $order['returned']));
        $off[] = array('order' => $order, 'paid_on' => $paid_on, 'gone_on' => $gone_on, 'whole_on' => $whole_on, 'returns' => $returns,
            'total' => (int) $order['total'] - (($paid_on !== '') ? pg_order_short_asked($order) : 0));
        $days = array_merge($days, array_filter(array($paid_on, $gone_on, $whole_on)), array_column($returns, 'date'));
    }

    if (!$off) {
        return array();
    }

    $days = array_unique(array_merge($days, array_column($booked, 'date')));
    sort($days);
    $upto = function ($rows, $day) {
        return (int) array_sum(array_column(array_filter($rows, function ($row) use ($day) {
            return (string) $row['date'] <= $day;
        }), 'amount'));
    };
    $returned = array_filter($booked, function ($row) {
        return !empty($row['returned']);
    });
    $money = array_diff_key($booked, $returned);
    $all = (int) array_sum(array_column($orders, 'total'));
    $given = 0;
    $rows = array();

    foreach ($days as $day) {
        $paid = array_filter($off, function ($part) use ($day) {
            return ($part['paid_on'] !== '') && ($part['paid_on'] <= $day);
        });
        $waiting = erp_auto_receipt_shared_waiting(array_column($paid, 'order'), erp_auto_receipt_shared_receipts($orders[0]['receipts'] ?? array(), $day));
        $waits = 0;
        $whole = 0;
        $cancelled = 0;
        $other = $upto($money, $day);

        foreach ($off as $key => $part) {
            $left = max(0, $part['total'] - $upto($part['returns'], $day));

            if (!isset($paid[$key]) && ($part['whole_on'] !== '') && ($part['whole_on'] <= $day)) {
                $whole += $left;
            } elseif (!isset($paid[$key])) {
                $cancelled += (($part['gone_on'] !== '') && ($part['gone_on'] <= $day)) ? $left : 0;
            } elseif (isset($waiting[(int) $part['order']['id']])) {
                $waits += $left;
            } else {
                $other -= $left;
            }
        }

        // Never more than the invoice is still open by.
        $open = max(0, $all - $upto($returned, $day) - $upto($money, $day));
        $more = min($open, $waits + $whole + max(0, $cancelled - max(0, $other))) - $given;

        if ($more !== 0) {
            $rows[] = array('date' => (string) $day, 'amount' => $more);
            $given += $more;
        }
    }

    return $rows;
}

/**
 * The cancelled ones of these orders. Pure.
 *
 * @param array $orders  erp_overdue_orders()
 * @return array  order id => true
 */
function erp_overdue_cancelled_orders($orders)
{
    $cancelled = array();

    foreach ((array) $orders as $order) {
        if ((string) ($order['status'] ?? '') === 'cancelled') {
            $cancelled[(int) $order['id']] = true;
        }
    }

    return $cancelled;
}

/**
 * The documents whose order is cancelled; of several orders, every one. Pure.
 *
 * @param array $rows    documents with id and order_id
 * @param array $orders  erp_overdue_orders()
 * @return array  erp_overdue_row_key() => true
 */
function erp_overdue_cancelled_documents($rows, $orders)
{
    $cancelled = erp_overdue_cancelled_orders($orders);
    $shared = $cancelled ? erp_overdue_shared_orders($orders) : array();
    $documents = array();

    foreach ($cancelled ? (array) $rows : array() as $row) {
        $order_id = (int) ($row['order_id'] ?? 0);
        $of = array_map('intval', array_column(($order_id > 0) ? array(array('id' => $order_id)) : ($shared[erp_overdue_row_key($row)] ?? array()), 'id'));

        if ($of && !array_diff_key(array_flip($of), $cancelled)) {
            $documents[erp_overdue_row_key($row)] = true;
        }
    }

    return $documents;
}

/**
 * What the cancelled orders of an invoice that others stand on too still ask
 * for, at most what is open. 0 for an invoice of one order and for one whose
 * orders are all cancelled (erp_overdue_cancelled_documents()). Pure.
 *
 * @param array $row     a document with id, order_id and open
 * @param array $orders  erp_overdue_orders()
 * @return int minor units of the document's currency
 */
function erp_overdue_cancelled_open($row, $orders)
{
    $of = ((int) ($row['order_id'] ?? 0) > 0) ? array() : (erp_overdue_shared_orders($orders)[erp_overdue_row_key($row)] ?? array());
    $cancelled = array_filter($of, function ($order) {
        return (string) $order['status'] === 'cancelled';
    });

    if (!$cancelled || (count($cancelled) === count($of))) {
        return 0;
    }

    return min((int) $row['open'], (int) array_sum(array_map('erp_overdue_shared_order_owes', $cancelled)));
}

/**
 * The documents a letter or a text message may ask the customer to pay: what
 * they still have to pay (erp_overdue_unpaid_documents()) without the invoice
 * of a cancelled order, which the shop has to cancel or return, and without
 * what the money on the account pays. An invoice of several orders is asked
 * without its cancelled ones. Pure.
 *
 * My Invoices and the credit limit keep the cancelled order's invoice: it
 * stands in the books until the shop takes it out.
 *
 * @param array $rows    from erp_overdue_notify_sort()
 * @param array $orders  erp_overdue_orders()
 * @return array  the rows, in their order
 */
function erp_overdue_asked_of_customer($rows, $orders)
{
    $cancelled = erp_overdue_cancelled_documents($rows, $orders);
    $shared = erp_overdue_shared_orders($orders);
    $asked = array();

    foreach (erp_overdue_unpaid_documents($rows, $orders) as $row) {
        if (isset($cancelled[erp_overdue_row_key($row)])) {
            continue;
        }

        $of = (((int) ($row['order_id'] ?? 0) <= 0) && $shared) ? ($shared[erp_overdue_row_key($row)] ?? array()) : array();
        $kept = array_filter($of, function ($order) {
            return (string) $order['status'] !== 'cancelled';
        });

        if (count($kept) < count($of)) {
            // What is left of the cancelled part is asked of nobody.
            if (isset($row['money_left'])) {
                $row['money_left'] = max(0, (int) $row['money_left'] - (int) ($row['cancelled_left'] ?? 0));
            }

            $row = erp_overdue_document_at_most($row, array_sum(array_map('erp_overdue_shared_order_owes', $kept)));
        }

        if (!$of || ((int) ($row['open'] ?? 1) > 0)) {
            $asked[] = $row;
        }
    }

    return erp_overdue_money_owed($asked);
}

/**
 * A document whose open amounts are at most what its customer owes of it.
 * Pure.
 *
 * @param array $row  open, open_base and money_left, each when it is there
 * @param int   $most minor units of the document's currency
 * @return array
 */
function erp_overdue_document_at_most($row, $most)
{
    $open = (int) ($row['open'] ?? 0);

    if (isset($row['money_left'])) {
        $row['money_left'] = min((int) $row['money_left'], (int) $most);
    }

    if ($open > $most) {
        $row['open'] = (int) $most;

        if (isset($row['open_base'])) {
            $row['open_base'] = (int) round((int) $row['open_base'] * ($most / $open));
        }
    }

    return $row;
}

/**
 * The documents without those of counter sales paid at the till
 * (erp_overdue_unpaid_documents() asked of the counter sales alone): nobody
 * has anything to collect there, only to record. The invoice of a web order
 * that is paid stays, as its receipt is announced to the store like any
 * other. Pure.
 *
 * @param array $rows    documents with order_id
 * @param array $orders  erp_overdue_orders()
 * @return array  the rows, in their order
 */
function erp_overdue_without_counter_paid($rows, $orders)
{
    return erp_overdue_unpaid_documents($rows, array_filter((array) $orders, 'pg_order_is_counter_sale'));
}

/**
 * The open sales invoices of counter sales paid at the till whose money is
 * not recorded yet: "Counter payments to record". Pure.
 *
 * @param array $rows    erp_aging_invoices() rows
 * @param array $orders  erp_overdue_orders()
 * @return array  the rows, in their order
 */
function erp_counter_payments_to_record($rows, $orders)
{
    $rest = array_column(erp_overdue_without_counter_paid($rows, $orders), 'id', 'id');

    return array_values(array_filter((array) $rows, function ($row) use ($rest) {
        return ((string) ($row['direction'] ?? '') === 'sales') && !isset($rest[$row['id']]);
    }));
}

/**
 * Whether a document of this run still owes its customer the mail of its
 * notice (pure).
 *
 * A run mails the customers before it stamps the documents announced, so a
 * run stopped in between (a slow mail server past the request's time limit)
 * left them unstamped and the next run mailed the same customers again,
 * every hour from the dashboard. The mail's own stamp tells: a document
 * never announced that already carries one, or an announced one stamped
 * after its announcement (the first notice writes both stamps with the same
 * time), was mailed at this notice already.
 *
 * A mail a person sent by hand carries the same stamp. It stands for the
 * notice only when that one was due by its day; one sent earlier leaves the
 * notice owed.
 *
 * @param array $row  notified_at, customer_notified_at; effective_due and
 *                    threshold, without which every mail counts
 * @return bool
 */
function erp_overdue_customer_mail_owed($row)
{
    $notified_at = (int) (isset($row['notified_at']) ? $row['notified_at'] : 0);
    $mailed_at = (int) (isset($row['customer_notified_at']) ? $row['customer_notified_at'] : 0);

    if ($mailed_at <= 0) {
        return true;
    }

    if (($notified_at > 0) && ($mailed_at <= $notified_at)) {
        return true;
    }

    if (empty($row['effective_due']) || !isset($row['threshold'])) {
        return false;
    }

    $days = (int) $row['threshold'] + (($notified_at > 0) ? erp_overdue_second_notice_days() : 0);

    return date('Y-m-d', $mailed_at) < date('Y-m-d', strtotime($row['effective_due'] . ' +' . $days . ' days'));
}

/**
 * When each account was last sent a payment reminder by e-mail, by the run or
 * by hand.
 *
 * @param array $account_ids
 * @return array  account id => timestamp, of those that were
 */
function erp_overdue_customers_mailed_at($account_ids)
{
    $ids = array_unique(array_filter(array_map('intval', (array) $account_ids)));

    if (!$ids || !erp_overdue_notify_followups_ready()) {
        return array();
    }

    $rows = (array) db_items("SELECT account_id, MAX(customer_notified_at) AS mailed_at FROM erp_invoices
        WHERE account_id IN (" . implode(',', $ids) . ") AND customer_notified_at > 0
        GROUP BY account_id");

    if (erp_overdue_lines_ready()) {
        $rows = array_merge($rows, (array) db_items("SELECT account_id, MAX(customer_notified_at) AS mailed_at FROM erp_account_transactions
            WHERE doc_type = '' AND doc_id = 0 AND account_id IN (" . implode(',', $ids) . ") AND customer_notified_at > 0
            GROUP BY account_id"));
    }

    $mailed = array();

    foreach ($rows as $row) {
        $mailed[(int) $row['account_id']] = max($mailed[(int) $row['account_id']] ?? 0, (int) $row['mailed_at']);
    }

    return $mailed;
}

/**
 * These documents without the ones a second mail of the day would name: an
 * account gets one reminder mail a day, whichever sent it. What is left out
 * is neither announced nor stamped, so a run of a later day takes it. A line
 * nobody is written to about waits for no mail. Pure.
 *
 * @param array $rows    new and second rows
 * @param array $mailed  erp_overdue_customers_mailed_at()
 * @param int   $now
 * @return array  the rows, in their order
 */
function erp_overdue_without_mailed_today($rows, $mailed, $now)
{
    return array_values(array_filter($rows, function ($row) use ($mailed, $now) {
        $at = (int) ($mailed[(int) $row['account_id']] ?? 0);

        return ($at <= 0) || !empty($row['customer_passed']) || (date('Y-m-d', $at) !== date('Y-m-d', (int) $now)) || (erp_overdue_customer_address($row) === '') || !erp_overdue_customer_mail_owed($row);
    }));
}

/**
 * The number an account's overdue reminder is texted to, or why there is
 * none (pure). The account's own phone when it is a mobile number, else the
 * mobile number of the contact it is linked to. The e-mail address plays no
 * part: an account without one is still texted.
 *
 * @param array $account  account_phone, contact_mobile, customer_wanted (the
 *                        account's overdue_notify_customer switch),
 *                        phone_countries (account_phone, contact_mobile =>
 *                        the country each is read by)
 * @param bool  $erp_on   ERP_ENABLED
 * @param bool  $event_on the SMS Messages card's erp_overdue switch
 * @return array  ['number' => E.164 digits or '', 'reason' => '' or one of
 *                 module_off, event_off, account_off, no_phone, not_mobile]
 */
function erp_overdue_sms_decide($account, $erp_on, $event_on)
{
    $refuse = function ($reason) {
        return array('number' => '', 'reason' => $reason);
    };

    if (!$erp_on) {
        return $refuse('module_off');
    }

    if (!$event_on) {
        return $refuse('event_off');
    }

    if (isset($account['customer_wanted']) && !$account['customer_wanted']) {
        return $refuse('account_off');
    }

    $typed = false;

    foreach (array('account_phone', 'contact_mobile') as $key) {
        $phone = trim((string) (isset($account[$key]) ? $account[$key] : ''));

        if ($phone === '') {
            continue;
        }

        $typed = true;
        $number = pg_sms_number($phone, $account['phone_countries'][$key] ?? '');

        if ($number !== '') {
            return array('number' => $number, 'reason' => '');
        }
    }

    return $refuse($typed ? 'not_mobile' : 'no_phone');
}

/**
 * Which notice an account's documents in this run make (pure): 'second' when
 * any of them was announced before, else 'first'.
 *
 * @param array $documents rows with notified_at
 * @return string
 */
function erp_overdue_sms_stage($documents)
{
    foreach ($documents as $row) {
        if ((int) $row['notified_at'] > 0) {
            return 'second';
        }
    }

    return 'first';
}

/**
 * The SMS queue reference of an account's reminder (pure): one per account,
 * notice and day, so a run repeated the same day queues nothing new.
 *
 * @param int    $account_id
 * @param string $stage 'first' or 'second'
 * @param int    $now   the run's time, which the documents are stamped with
 * @return string
 */
function erp_overdue_sms_reference($account_id, $stage, $now)
{
    return 'erp_overdue:' . (int) $account_id . ':' . $stage . ':' . date('Ymd', (int) $now);
}

/**
 * The references one invoice's text message may have been queued under, from
 * its two stamps (pure). A document announced for the first time can ride a
 * run that is another document's second notice, so both stages are asked.
 *
 * @param int $account_id
 * @param int $notified_at
 * @param int $second_notified_at
 * @return string[]
 */
function erp_overdue_sms_references($account_id, $notified_at, $second_notified_at)
{
    $references = array();

    if ((int) $account_id <= 0) {
        return $references;
    }

    foreach (array_unique(array_filter(array((int) $notified_at, (int) $second_notified_at))) as $stamp) {
        foreach (array('first', 'second') as $stage) {
            $references[] = erp_overdue_sms_reference($account_id, $stage, $stamp);
        }
    }

    return array_values(array_unique($references));
}

/**
 * Queues the overdue reminder's text message, one per account, in the
 * account's language.
 *
 * @param array $by_account account id => that account's rows in this run
 * @param int   $now
 * @return int  accounts whose message is queued (or already was)
 */
function erp_overdue_sms_queue($by_account, $now)
{
    if (!function_exists('pg_sms_message_queue') || !pg_sms_queue_ready()) {
        return 0;
    }

    $erp_on = defined('ERP_ENABLED') && ERP_ENABLED;
    $event_on = pg_sms_message_settings()['erp_overdue']['on'];
    $texted = 0;

    foreach ($by_account as $account_id => $documents) {
        if ((int) $account_id <= 0) {
            continue;
        }

        $first = $documents[0];
        $decision = erp_overdue_sms_decide($first, $erp_on, $event_on);

        if ($decision['number'] === '') {
            continue;
        }

        $reference = erp_overdue_sms_reference($account_id, erp_overdue_sms_stage($documents), $now);
        $queued = erp_outsider_lang(erp_account_language($account_id), function () use ($first, $documents, $decision, $reference) {
            return pg_sms_message_queue('erp_overdue', pg_sms_dial($decision['number']), array(
                'account' => (string) $first['title'],
                'count'   => (string) count($documents),
                'total'   => erp_money_out(erp_overdue_notify_total($documents), false),
            ), $reference);
        });

        if ($queued) {
            $texted++;
        }
    }

    return $texted;
}

/**
 * The time an invoice's reminder text message was queued, 0 when none was or
 * its queue row has been swept (sent rows are kept 7 days). A failed message
 * does not count.
 *
 * @param int $account_id
 * @param int $notified_at
 * @param int $second_notified_at
 * @return int
 */
function erp_overdue_sms_queued_at($account_id, $notified_at, $second_notified_at)
{
    $references = erp_overdue_sms_references($account_id, $notified_at, $second_notified_at);

    if (!$references || !function_exists('pg_sms_queue_ready') || !pg_sms_queue_ready()) {
        return 0;
    }

    $quoted = array();

    foreach ($references as $reference) {
        $quoted[] = "'" . e($reference) . "'";
    }

    return (int) db_value("SELECT MAX(created_at) FROM sms_outbox WHERE reference IN (" . implode(',', $quoted) . ") AND status <> 'failed'");
}

/**
 * Whether the reminders treat an invoice as a claim that can be late: an
 * issued sales invoice with something still owed on it today. The stored
 * status counts every settlement and return whatever its date, so an invoice
 * paid only by a cheque dated after today reads paid while the digest
 * (erp_aging_invoices() as of today) still lists it; the amount open today
 * decides, as it does there. An invoice returned in full stays issued yet
 * owes nothing. Pure.
 *
 * @param array $invoice     direction, doc_type, status
 * @param int   $open_today  What is owed today (erp_overdue_open_today())
 * @return bool
 */
function erp_overdue_is_claim($invoice, $open_today)
{
    return ((string) ($invoice['direction'] ?? '') === 'sales')
        && ((string) ($invoice['doc_type'] ?? '') === 'invoice')
        && in_array((string) ($invoice['status'] ?? ''), array('issued', 'partially_paid', 'paid'), true)
        && ((int) $open_today > 0);
}

/**
 * What an invoice still owes today in its own currency: its total less the
 * settlements and the live returns dated by today, as the aging report reads
 * it (erp_aging_invoices()). Never below 0.
 *
 * @param int    $invoice_id
 * @param string $today  Y-m-d
 * @return int
 */
function erp_overdue_open_today($invoice_id, $today)
{
    $invoice_id = (int) $invoice_id;
    $today = escape((string) $today);

    $open = (int) db_value("SELECT i.grand_total
            - " . pg_erp_settled_sql('e.invoice_id = i.id', $today) . "
            - (SELECT COALESCE(SUM(r.grand_total), 0) FROM erp_invoices r
                WHERE r.parent_invoice_id = i.id AND r.doc_type = 'return' AND r.status <> 'cancelled'
                  AND r.issue_date <= '" . $today . "')
        FROM erp_invoices i
        WHERE i.id = '" . $invoice_id . "' LIMIT 1");

    return max(0, $open);
}

/**
 * The phase of a document the next digest would list, or 'covered' when the
 * money on its account keeps it out. Pure.
 *
 * @param string $phase       erp_overdue_invoice_state()'s phase without the money
 * @param int    $key         erp_overdue_row_key() of it
 * @param array  $candidates  erp_overdue_notify_candidates() of its account
 * @return string
 */
function erp_overdue_phase_with_money($phase, $key, $candidates)
{
    return (in_array($phase, array('pending', 'pending_second'), true)
        && in_array((int) $key, array_map('erp_overdue_row_key', $candidates['covered']), true)) ? 'covered' : $phase;
}

/**
 * Where one invoice stands with the reminders, for its screen.
 *
 * @param array $invoice  The erp_invoices row (SELECT *), with or without the
 *                        follow-up columns, or erp_overdue_line()
 * @param int   $now
 * @return array  phase: 'off' (reminders off, or not a claim that can be late),
 *                'not_due', 'below' (late, under the threshold), 'snoozed',
 *                'pending' (in the next digest), 'pending_second', 'covered'
 *                (would be, but the money on the account or the firm's own due debt
 *                covers it: money_used and covered_by say which), 'on_road'
 *                (its order is paid at the door and still on its way),
 *                'counter_paid' (paid at the till, its money to be recorded),
 *                'announced' (nothing more will be said); plus threshold, days, the four
 *                stamps, the account's customer-mail choice and order_cancelled
 *                (the digest lists it, the customer is not asked for it)
 */
function erp_overdue_invoice_state($invoice, $now = 0)
{
    $now = ($now > 0) ? (int) $now : time();

    $state = array(
        'phase'                => 'off',
        'threshold'            => 0,
        'days'                 => 0,
        'notified_at'          => (int) (isset($invoice['overdue_notified_at']) ? $invoice['overdue_notified_at'] : 0),
        'second_notified_at'   => (int) (isset($invoice['overdue_second_notified_at']) ? $invoice['overdue_second_notified_at'] : 0),
        'snoozed_until'        => (int) (isset($invoice['overdue_snoozed_until']) ? $invoice['overdue_snoozed_until'] : 0),
        'customer_notified_at' => (int) (isset($invoice['customer_notified_at']) ? $invoice['customer_notified_at'] : 0),
        'customer_wanted'      => true,
        'customer_address'     => '',
        'money_used'           => 0,
        'covered_by'           => array(),
        'order_cancelled'      => false,
    );

    // Only what the digest would list: open today. A full return leaves the
    // invoice issued but owing nothing; a cheque dated after today leaves it
    // paid but still owing today.
    $key = erp_overdue_row_key($invoice + array('id' => 0));
    $open = ($key < 0) ? (int) $invoice['open'] : erp_overdue_open_today($key, date('Y-m-d', $now));

    if (!erp_overdue_is_claim($invoice, $open)) {
        return $state;
    }

    $orders = erp_overdue_orders(array($invoice));
    $state['order_cancelled'] = (bool) erp_overdue_cancelled_documents(array($invoice), $orders);

    // Said with the reminders off too: the payment is to be recorded.
    if (!erp_overdue_without_counter_paid(array($invoice), $orders)) {
        $state['phase'] = 'counter_paid';

        return $state;
    }

    $account = ((int) $invoice['account_id'] > 0)
        ? db_item("SELECT email" . (erp_overdue_column_exists('erp_accounts', 'overdue_notify_days') ? ", overdue_notify_days" : "")
            . (erp_overdue_notify_followups_ready() ? ", overdue_notify_customer" : "")
            . " FROM erp_accounts WHERE id = '" . (int) $invoice['account_id'] . "' LIMIT 1")
        : null;

    if (is_array($account)) {
        $state['customer_address'] = trim(pg_privacy_shown_address($account['email']));
        $state['customer_wanted'] = !isset($account['overdue_notify_customer']) || ((int) $account['overdue_notify_customer'] === 1);
    }

    $state['threshold'] = erp_overdue_notify_threshold(is_array($account) && isset($account['overdue_notify_days']) ? $account['overdue_notify_days'] : 0);

    $due = ((string) $invoice['due_date'] !== '0000-00-00') ? (string) $invoice['due_date'] : (string) $invoice['issue_date'];
    $state['days'] = erp_aging_days($due, date('Y-m-d', $now));

    if (!erp_overdue_notify_enabled() || ($state['threshold'] <= 0)) {
        return $state;
    }

    if ($state['days'] <= 0) {
        $state['phase'] = 'not_due';
    } elseif (($key > 0) && erp_invoices_on_road(array($key), date('Y-m-d', $now))) {
        $state['phase'] = 'on_road';
    } elseif ($state['snoozed_until'] > $now) {
        $state['phase'] = 'snoozed';
    } elseif ($state['days'] < $state['threshold']) {
        $state['phase'] = 'below';
    } elseif ($state['notified_at'] === 0) {
        $state['phase'] = 'pending';
    } elseif (erp_overdue_notify_followups_ready() && ($state['second_notified_at'] === 0)
        && ($state['days'] >= $state['threshold'] + erp_overdue_second_notice_days())) {
        $state['phase'] = 'pending_second';
    } else {
        $state['phase'] = 'announced';
    }

    if (in_array($state['phase'], array('pending', 'pending_second'), true) && ((int) $invoice['account_id'] > 0)) {
        $candidates = erp_overdue_notify_candidates($now, (int) $invoice['account_id']);
        $state['phase'] = erp_overdue_phase_with_money($state['phase'], $key, $candidates);

        foreach (($state['phase'] === 'covered') ? $candidates['covered'] : array() as $row) {
            if (erp_overdue_row_key($row) === $key) {
                $state['money_used'] = (int) $row['money_used'];
                $state['covered_by'] = $row['covered_by'];
            }
        }
    }

    return $state;
}

/**
 * The day reminders are put off to, read and checked. Pure but for the clock.
 *
 * @param string $until  Y-m-d
 * @return array  ['error' => string, 'until' => int, 0 with an error]
 */
function erp_overdue_snooze_day($until)
{
    $until = trim((string) $until);
    $parts = explode('-', $until);

    if ((count($parts) !== 3) || (preg_match('/^\d{4}-\d{2}-\d{2}$/', $until) !== 1) || !checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0])) {
        return array('error' => lang('Please enter a valid date.'), 'until' => 0);
    }

    $stamp = mktime(0, 0, 0, (int) $parts[1], (int) $parts[2], (int) $parts[0]);
    $today = mktime(0, 0, 0);

    if ($stamp <= $today) {
        return array('error' => lang('The date has to be after today.'), 'until' => 0);
    }

    if ($stamp > $today + erp_overdue_snooze_max_days() * 86400) {
        return array('error' => lang(array('string' => 'Reminders can be put off for a year at most ({var:1} days).', 'vars' => erp_overdue_snooze_max_days())), 'until' => 0);
    }

    return array('error' => '', 'until' => $stamp);
}

/**
 * One line of an opening balance that a customer owes, with what is open on
 * it now, as erp_overdue_invoice_state() reads a document. A line the shop
 * owes and one that is paid come back too: they are no claim.
 *
 * @param int $account_id
 * @param int $line_id
 * @return array|null  null before the columns and for a line of another account
 */
function erp_overdue_line($account_id, $line_id)
{
    if (!erp_overdue_lines_ready()) {
        return null;
    }

    $where = " AND t.id = '" . (int) $line_id . "' AND t.account_id = '" . (int) $account_id . "'";
    $line = erp_opening_lines_rows($where, date('Y-m-d'))[0] ?? null;
    $stamps = is_array($line) ? db_item("SELECT overdue_notified_at, overdue_second_notified_at, overdue_snoozed_until, customer_notified_at, created_at AS entered_at
        FROM erp_account_transactions WHERE id = '" . (int) $line_id . "' LIMIT 1") : null;

    if (!is_array($stamps)) {
        return null;
    }

    return $stamps + array(
        'id' => 0,
        'opening_txn_id' => (int) $line['id'],
        'account_id' => (int) $line['account_id'],
        'full_number' => (string) $line['opening_number'],
        'direction' => ((string) $line['direction'] === 'credit') ? 'purchase' : 'sales',
        'doc_type' => 'invoice',
        'status' => 'issued',
        'order_id' => 0,
        'issue_date' => (string) $line['opening_date'],
        'due_date' => (string) $line['opening_due_date'],
        'effective_due' => (string) $line['opening_due_date'],
        'open' => (int) $line['amount'] - (int) $line['paid'],
    );
}

/**
 * Puts the reminders for one line of an opening balance off until a date, or
 * lets them resume. The same dates are taken as for an invoice.
 *
 * @param int    $account_id
 * @param int    $line_id
 * @param string $until  Y-m-d, '' to let them resume
 * @return array  ['success' => bool, 'error' => string, 'until' => int]
 */
function erp_overdue_line_snooze($account_id, $line_id, $until)
{
    $refuse = function ($error) {
        return array('success' => false, 'error' => $error, 'until' => 0);
    };

    if (!erp_overdue_lines_ready()) {
        return $refuse(lang('The database has not been upgraded for this yet.'));
    }

    $line = erp_overdue_line($account_id, $line_id);

    if (!$line) {
        return $refuse(lang('That line does not belong to this account.'));
    }

    $stamp = 0;

    if ((string) $until !== '') {
        if (!erp_overdue_is_claim($line, $line['open'])) {
            return $refuse(lang('Only an open line the customer owes can have its reminders put off.'));
        }

        $day = erp_overdue_snooze_day($until);

        if ($day['error'] !== '') {
            return $refuse($day['error']);
        }

        $stamp = $day['until'];
    }

    if (db("UPDATE erp_account_transactions SET overdue_snoozed_until = '" . $stamp . "' WHERE id = '" . (int) $line_id . "'") === false) {
        return $refuse(lang('The change could not be saved.'));
    }

    return array('success' => true, 'error' => '', 'until' => $stamp);
}

/**
 * Puts the reminders for one invoice off until a date.
 *
 * Only a claim that can be late takes a snooze: a sales invoice open today
 * (erp_overdue_is_claim()). The date has to be ahead of today and within a
 * year; a snooze is a pause, not a way of dropping a document from the
 * reminders for good.
 *
 * @param int    $invoice_id
 * @param string $until  Y-m-d
 * @return array  ['success' => bool, 'error' => string, 'until' => int]
 */
function erp_overdue_snooze($invoice_id, $until)
{
    $invoice_id = (int) $invoice_id;

    if (!erp_overdue_notify_followups_ready()) {
        return array('success' => false, 'error' => lang('The database has not been upgraded for this yet.'), 'until' => 0);
    }

    $invoice = db_item("SELECT id, direction, doc_type, status FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1");

    if (!is_array($invoice) || !erp_overdue_is_claim($invoice, erp_overdue_open_today($invoice_id, date('Y-m-d')))) {
        return array('success' => false, 'error' => lang('Only an open sales invoice can have its reminders put off.'), 'until' => 0);
    }

    $day = erp_overdue_snooze_day($until);

    if ($day['error'] !== '') {
        return array('success' => false, 'error' => $day['error'], 'until' => 0);
    }

    $stamp = $day['until'];

    if (db("UPDATE erp_invoices SET overdue_snoozed_until = '" . $stamp . "', updated_at = '" . time() . "' WHERE id = '" . $invoice_id . "'") === false) {
        return array('success' => false, 'error' => lang('The change could not be saved.'), 'until' => 0);
    }

    return array('success' => true, 'error' => '', 'until' => $stamp);
}

/**
 * The part of an UPDATE that starts an invoice's reminders again, after its
 * due date has moved ahead (pure). A document is announced once and once
 * more a month later; with the stamps of its old date it would pass its new
 * one without a word to the store or the customer.
 *
 * @param bool $announced  erp_overdue_notify_schema_ready()
 * @param bool $followups  erp_overdue_notify_followups_ready()
 * @return string  starts with a comma; '' before the columns
 */
function erp_overdue_restart_sql($announced, $followups)
{
    return ($announced ? ', overdue_notified_at = 0' : '')
        . ($followups ? ', overdue_second_notified_at = 0, customer_notified_at = 0' : '');
}

/**
 * Lets the reminders for one invoice resume.
 *
 * @param int $invoice_id
 * @return bool
 */
function erp_overdue_unsnooze($invoice_id)
{
    if (!erp_overdue_notify_followups_ready()) {
        return false;
    }

    return (db("UPDATE erp_invoices SET overdue_snoozed_until = 0, updated_at = '" . time() . "' WHERE id = '" . (int) $invoice_id . "'") !== false);
}

/**
 * Runs the reminder if this period's digest is still owed, and sends it when
 * there is something new to say.
 *
 * Called from the scheduled job (daily, whenever the dispatcher gets to it)
 * and from the ERP dashboard on every load, throttled to one attempt an hour
 * so a site without a cron entry still gets its digest on the first visit
 * after the reminder hour. The attempt is recorded before the work, the way
 * the other panel piggybacks do, so a digest whose e-mail could not leave is
 * tried again hourly rather than on every page view. The e-mails go through
 * the mail queue, which tries again on its own, while the general job runs.
 *
 * @param bool $force     Skip the period and throttle checks (the CLI test
 *                        and a manual run); the once-per-document rule holds.
 * @param bool $from_job  The scheduled job: the period counts from midnight,
 *                        not from the reminder hour meant for the panel.
 * @return array  ['ran' => bool, 'reason' => string, 'new' => rows, 'second' => rows,
 *                 'known' => rows, 'snoozed' => rows, 'covered' => rows, 'notification_id' => int,
 *                 'email' => bool|null, 'push' => bool, 'recipients' => array,
 *                 'customers' => ['sent' => int, 'skipped' => int, 'failed' => int, 'texted' => int],
 *                 'followups' => int]
 */
function erp_overdue_check($force = false, $from_job = false)
{
    $result = array(
        'ran'             => false,
        'reason'          => '',
        'new'             => array(),
        'second'          => array(),
        'known'           => array(),
        'snoozed'         => array(),
        'covered'         => array(),
        'notification_id' => 0,
        'email'           => null,
        'push'            => false,
        'recipients'      => array(),
        'customers'       => array('sent' => 0, 'skipped' => 0, 'failed' => 0, 'texted' => 0),
        'followups'       => 0,
    );

    if (!erp_overdue_notify_enabled()) {
        $result['reason'] = 'off';
        return $result;
    }

    if (!erp_overdue_notify_schema_ready()) {
        $result['reason'] = 'schema';
        return $result;
    }

    // While maintenance mode holds the reminders wait, the dashboard's
    // attempt too (pg_cron_waits()): nothing is stamped, so the first run
    // after it sends them.
    if (!$force && pg_cron_waits('erp_overdue_job')) {
        $result['reason'] = 'maintenance';
        return $result;
    }

    $now = time();

    if (!$force) {
        $config = db_item("SELECT erp_overdue_notify_checked, erp_overdue_notify_sent_at FROM config");
        $checked = $config ? (int) $config['erp_overdue_notify_checked'] : 0;
        $sent_at = $config ? (int) $config['erp_overdue_notify_sent_at'] : 0;

        if (erp_overdue_period_sent($sent_at, erp_overdue_notify_slot($now, !$from_job))) {
            $result['reason'] = 'sent';
            return $result;
        }

        if (!$from_job && ($checked > ($now - 3600))) {
            $result['reason'] = 'throttled';
            return $result;
        }
    }

    // One run at a time. The scheduled job holds the job's lock already (its
    // script or the dispatcher took it); the dashboard's attempt takes the
    // same lock, or two runs side by side (two staff on the dashboard, or one
    // beside the job) both found the same documents unannounced, because
    // they are stamped only at the end, and every customer was mailed and
    // texted twice.
    $claimed = false;

    if (!$from_job) {
        if (!pg_cron_claim('erp_overdue_job')) {
            $result['reason'] = 'busy';
            return $result;
        }

        $claimed = true;
    }

    try {
        return erp_overdue_send($result, $now);
    } finally {
        if ($claimed) {
            pg_cron_release('erp_overdue_job');
        }
    }
}

/**
 * Whether a digest reached nobody because its e-mail was refused and it had
 * no other channel (pure). Stamping its documents then would drop them for
 * good: a document is listed once.
 *
 * @param bool      $panel       The bell carries it
 * @param bool      $push        The devices carry it
 * @param bool|null $email       What email() answered, null when none was sent
 * @param array     $recipients  The addresses it went to; with none, trying
 *                               again changes nothing
 * @return bool
 */
function erp_overdue_digest_undelivered($panel, $push, $email, $recipients)
{
    return !$panel && !$push && ($email === false) && !empty($recipients);
}

/**
 * The reminder's run itself, once erp_overdue_check() has found this
 * period's digest owed and holds the job's lock.
 *
 * @param array $result  erp_overdue_check()'s empty result
 * @param int   $now
 * @return array  The same keys, filled in
 */
function erp_overdue_send($result, $now)
{
    db("UPDATE config SET erp_overdue_notify_checked = '" . $now . "'");

    $candidates = erp_overdue_notify_candidates($now);

    if (erp_overdue_lines_ready()) {
        $since = erp_overdue_lines_since($now, true);
        $candidates['new'] = erp_overdue_lines_passed($candidates['new'], $since);
        $candidates['second'] = erp_overdue_lines_passed($candidates['second'], $since);
    }

    if (defined('ERP_OVERDUE_NOTIFY_CUSTOMER') && ERP_OVERDUE_NOTIFY_CUSTOMER && (erp_overdue_notify_sender() !== '')) {
        $mailed = erp_overdue_customers_mailed_at(array_column(array_merge($candidates['new'], $candidates['second']), 'account_id'));
        $candidates['new'] = erp_overdue_without_mailed_today($candidates['new'], $mailed, $now);
        $candidates['second'] = erp_overdue_without_mailed_today($candidates['second'], $mailed, $now);
    }

    $result['new'] = $candidates['new'];
    $result['second'] = $candidates['second'];
    $result['known'] = $candidates['known'];
    $result['snoozed'] = $candidates['snoozed'];
    $result['covered'] = $candidates['covered'];

    if (!$candidates['new'] && !$candidates['second']) {
        $result['reason'] = 'nothing_new';
        return $result;
    }

    $result['ran'] = true;
    $count = count($candidates['new']);
    $count_second = count($candidates['second']);
    $total = erp_overdue_notify_total($candidates['new']) + erp_overdue_notify_total($candidates['second']);

    // The customers first, so the panel's own digest can say how many were
    // reached.
    $result['customers'] = erp_overdue_notify_customers(array_merge($candidates['new'], $candidates['second']), $now);

    if (ERP_OVERDUE_NOTIFY_PANEL || ERP_OVERDUE_NOTIFY_PUSH) {

        include_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

        // One digest in the bell at a time. A previous one nobody has opened
        // yet is replaced rather than stacked; one that was read stays as
        // history.
        if (pg_notification_reads_available()) {
            $stale = db_values("SELECT n.id FROM notifications n
                LEFT JOIN notification_reads r ON r.notification_id = n.id
                WHERE n.action = 'erp_overdue' AND r.notification_id IS NULL");
        } else {
            $stale = db_values("SELECT id FROM notifications WHERE action = 'erp_overdue' AND readed = 0");
        }

        foreach ((array) $stale as $stale_id) {
            pg_notification_delete($stale_id);
        }

        // The row has no counter of its own: title carries the number of
        // documents announced for the first time and form_id - unused by this
        // action - the number announced for the second time; order_total the
        // formatted total of both, the way an order row carries its total.
        $notification_id = create_notification(array(
            'action'      => 'erp_overdue',
            'type'        => 'warning',
            'title'       => (string) $count,
            'form_id'     => $count_second,
            'order_total' => erp_money_out($total, false),
            'user'        => 'system',
        ));

        $result['notification_id'] = (int) $notification_id;

        // The device banner is the same row, queued for everybody the bell
        // would show it to; with no subscribed devices this writes nothing.
        if (ERP_OVERDUE_NOTIFY_PUSH && ($notification_id > 0)) {

            include_once(PG_FUNCTIONS_DIR . '/includes/push.php');

            pg_push_enqueue_notification(array(
                'id'     => (int) $notification_id,
                'action' => 'erp_overdue',
            ));

            $result['push'] = true;
        }

        // The panel switch off and the push switch on: the row exists only to
        // carry the banner, so the bell should not count it. It is read for
        // everybody from the start, by a mark with no time: the push queue
        // drops a row its person has read, but not one read only by such a
        // mark (pg_notification_banner_only()).
        if (!ERP_OVERDUE_NOTIFY_PANEL && ($notification_id > 0) && pg_notification_reads_available()) {
            db("INSERT IGNORE INTO notification_reads (notification_id, user_id, timestamp)
                SELECT '" . (int) $notification_id . "', user_id, 0 FROM user");
        }
    }

    if (ERP_OVERDUE_NOTIFY_EMAIL) {

        $recipients = erp_overdue_notify_recipients();
        $result['recipients'] = $recipients;

        if ($recipients) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_account_address.php');
            $addresses = pg_erp_account_addresses_untold(array_merge($candidates['new'], $candidates['second']));
            $result['email'] = (bool) email(array(
                'to'                 => $recipients,
                'from_name'          => ORGANIZATION_NAME,
                'from_email_address' => EMAIL_ADDRESS,
                'subject'            => lang(array('string' => '{var:1}: {var:2} overdue receivable(s)', 'vars' => array(ORGANIZATION_NAME, $count + $count_second))),
                'format'             => 'html',
                'body'               => erp_overdue_notify_digest_html($candidates['new'], $candidates['second'], $candidates['known'], $result['customers']['sent'], $result['customers']['texted'], $candidates['covered'], pg_erp_account_addresses_digest_html($addresses)),
                'type'               => 'system',
                'queue'              => true,
                // The next attempt lists the documents again when the mail
                // was all that would have told of them.
                'keep_refused'       => !erp_overdue_digest_undelivered((bool) ERP_OVERDUE_NOTIFY_PANEL, (bool) ERP_OVERDUE_NOTIFY_PUSH, false, $recipients),
            ));

            // As for the customers' mails: the stamps below have to find a
            // database, or the next run sends the digest again.
            if (function_exists('pg_db_guard_wait_back')) {
                pg_db_guard_wait_back((PHP_SAPI === 'cli') ? 120 : 20);
            }

            if ($result['email']) {
                pg_erp_account_addresses_told($addresses);
            }
        } else {
            $result['email'] = false;
        }
    }

    // Nobody was told: the documents stay unannounced and the period unsent,
    // so the next attempt lists them again. The customers mailed above carry
    // their own stamp and are not mailed twice.
    if (erp_overdue_digest_undelivered((bool) ERP_OVERDUE_NOTIFY_PANEL, (bool) ERP_OVERDUE_NOTIFY_PUSH, $result['email'], $result['recipients'])) {
        $result['ran'] = false;
        $result['reason'] = 'mail_failed';

        return $result;
    }

    $second_after = erp_overdue_second_notice_days();

    // Already a month past the threshold when first announced: this one
    // appearance is all it gets, or the next digest would list it again.
    $last = array_merge(array_filter($candidates['new'], function ($row) use ($second_after) {
        return (int) $row['days'] >= ((int) $row['threshold'] + $second_after);
    }), $candidates['second']);

    erp_overdue_stamp('overdue_notified_at', $candidates['new'], $now);

    if (erp_overdue_notify_followups_ready()) {
        erp_overdue_stamp('overdue_second_notified_at', $last, $now);
    }

    // A flow starts on an invoice and a follow-up is tagged with one: a line
    // of an opening balance has none.
    $invoices = array_values(array_filter($candidates['new'], function ($row) {
        return erp_overdue_row_key($row) > 0;
    }));

    // Each document listed for the first time, once, after its stamp: a
    // flow may start on it (erp.invoice.overdue).
    foreach ((function_exists('erp_event_invoice') ? $invoices : array()) as $row) {
        erp_event_invoice((int) $row['id'], 'erp.invoice.overdue', array('days_overdue' => (int) $row['days']));
    }

    // After the stamp: a document is announced for the first time once, so
    // it opens its follow-up once even if the task is closed in the meantime.
    if (ERP_OVERDUE_FOLLOWUP && $invoices) {
        $result['followups'] = erp_overdue_followups($invoices);
    }

    db("UPDATE config SET erp_overdue_notify_sent_at = '" . $now . "'");

    return $result;
}

/**
 * Who an overdue invoice's collection follow-up is opened as: the person
 * chosen in config.php (ERP_OVERDUE_FOLLOWUP_USER), else the person who made
 * the invoice. An order's automatic invoice has no maker: nobody, unless a
 * person is chosen.
 *
 * @param int $chosen     ERP_OVERDUE_FOLLOWUP_USER
 * @param int $created_by erp_invoices.created_by
 * @return int user id, 0 for nobody
 */
function erp_overdue_followup_owner($chosen, $created_by)
{
    return ((int) $chosen > 0) ? (int) $chosen : max(0, (int) $created_by);
}

/**
 * The Workspace follow-up an overdue sales invoice becomes, as
 * ws_followup_task_open() takes it: tagged with the invoice, for the person
 * it is opened as, due on the day it is announced until 23:59 and reminded
 * that day at the Workspace's reminder time (at once when that has passed).
 * The title names the invoice by its number, never its account: whoever sees
 * the task without the ERP right reads the tag only by kind and number.
 *
 * @param array  $row        id, full_number (an erp_overdue_notify_candidates() row)
 * @param int    $user_id    the person it is opened as and for
 * @param int    $channel_id the customer's channel, 0 for none
 * @param string $today      Y-m-d
 * @param string $day_time   H:MM, the day's reminder time
 * @return array|null null when there is nobody to open it as, no invoice or no day
 */
function erp_overdue_followup_input($row, $user_id, $channel_id, $today, $day_time)
{
    $id = (int) ($row['id'] ?? 0);
    $user_id = (int) $user_id;

    if (($id <= 0) || ($user_id <= 0) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $today)) {
        return null;
    }

    $number = trim((string) ($row['full_number'] ?? ''));
    $parts = array_map('intval', explode(':', (string) $day_time) + array(0, 0));

    return array(
        'title'          => lang(array('string' => 'Collect overdue invoice {var:1}', 'vars' => array(($number !== '') ? $number : '#' . $id))),
        'refs'           => array(array('type' => 'invoice', 'id' => $id)),
        'channel_id'     => max(0, (int) $channel_id),
        'assignees'      => array($user_id),
        'due_date'       => (string) $today,
        'due_time'       => '23:59',
        'remind_minutes' => max(0, (23 * 60 + 59) - ($parts[0] * 60 + $parts[1])),
    );
}

/**
 * A Workspace collection follow-up for each overdue sales invoice the digest
 * has just announced for the first time (ERP_OVERDUE_FOLLOWUP): opened as the
 * person erp_overdue_followup_owner() names, on the most recently active
 * channel about its account (or the account's contact) that person may post
 * in, else theirs alone. An open follow-up of the invoice is handed back, not
 * opened twice. Nobody to open it as - no maker and nobody chosen, or the
 * person gone or no longer a Workspace member - and the digest is all that
 * is left.
 *
 * @param array[] $rows erp_overdue_notify_candidates() rows: id, full_number, account_id
 * @return int how many were opened
 */
function erp_overdue_followups($rows)
{
    if (!$rows || !defined('WORKSPACE_ENABLED') || !WORKSPACE_ENABLED || !function_exists('pg_load_user_row')) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    $ids = array();

    foreach ($rows as $row) {
        $ids[] = (int) $row['id'];
    }

    $makers = array();

    foreach ((array) db_items("SELECT id, created_by FROM erp_invoices WHERE id IN (" . implode(',', $ids) . ")") as $invoice) {
        $makers[(int) $invoice['id']] = (int) $invoice['created_by'];
    }

    $today = date('Y-m-d');
    $opened = 0;
    $viewers = array();

    foreach ($rows as $row) {
        $user_id = erp_overdue_followup_owner(ERP_OVERDUE_FOLLOWUP_USER, $makers[(int) $row['id']] ?? 0);

        if (!array_key_exists($user_id, $viewers)) {
            $user = ($user_id > 0) ? pg_load_user_row($user_id) : null;
            $viewer = (is_array($user) && ((int) ($user['id'] ?? 0) > 0)) ? ws_viewer($user) : null;
            $viewers[$user_id] = (is_array($viewer) && !empty($viewer['member'])) ? $viewer : null;
        }

        $viewer = $viewers[$user_id];

        if ($viewer === null) {
            continue;
        }

        $channel_id = 0;

        if ((int) $row['account_id'] > 0) {
            foreach (ws_customer_channels('erp_account', (int) $row['account_id']) as $channel) {
                if (ws_can_post_channel($viewer, $channel)) {
                    $channel_id = (int) $channel['id'];
                    break;
                }
            }
        }

        $input = erp_overdue_followup_input($row, $user_id, $channel_id, $today, WS_TASK_REMIND_DAY_TIME);

        if ($input === null) {
            continue;
        }

        $made = ws_followup_task_open($viewer, $input, true, false, true);

        if ($made['ok'] && !$made['existing']) {
            $opened++;
        }
    }

    return $opened;
}
