<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The door of the move to another base currency (base_move.php): every way to
 * save a currency goes through pg_base_move_save(). A change of the base in a
 * shop that has orders, gift cards, store credit, ERP documents or till
 * movements is not written before it is answered: 'move' (from today the shop
 * trades in the new currency) opens the move, writes the base and runs the
 * job's first turn; 'correction' (the currency was wrong all along) writes
 * the base and converts nothing.
 *
 * The save runs under one named lock, so of two at once one starts the move.
 * A write that fails after the move was opened takes the move back; a save
 * that was killed leaves a record without a lock, which whoever meets it
 * removes (pg_base_move_orphan_drop()).
 *
 * The screens' parts are in includes/forms/base_move_form.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_sale.php');

// Seconds the save, or a press of Go On Now, works on the records itself.
define('PG_BASE_MOVE_SAVE_SECONDS', 15);

// Seconds without a run after which the scheduled job counts as not running.
define('PG_BASE_MOVE_JOB_QUIET', 900);

/* ---------------------------------------------------------------------------
   The question
   --------------------------------------------------------------------------- */

/**
 * The change of the base a save makes. Pure.
 *
 * @param array $rows         currencies: id, code, base, exchange_rate
 * @param int   $currency_id  0 for a new one
 * @param array $values       code, base (0/1)
 * @param array $kept         columns the save does not write
 * @return array|null  old, new, rate (units of the new base for one of the
 *                     old), stored (the new code is a saved currency with
 *                     that rate); null when the base stays, or is the first
 */
function pg_base_move_change_of(array $rows, $currency_id, array $values, array $kept = array())
{
    $base = null;
    $row = null;

    foreach ($rows as $currency) {
        $base = (($base === null) && ((int) $currency['base'] === 1)) ? $currency : $base;
        $row = ((int) $currency['id'] === (int) $currency_id) ? $currency : $row;
    }

    if ($base === null) {
        return null;
    }

    $is_base = ($row !== null) && ((int) $row['id'] === (int) $base['id']);
    $becomes = ((int) ($values['base'] ?? 0) === 1) && !in_array('base', $kept, true);
    $old = pg_order_currency_code($base['code']);
    $new = pg_order_currency_code($values['code'] ?? '');

    if ((!$is_base && !$becomes) || ($old === '') || ($old === $new)) {
        return null;
    }

    $stored = !$is_base && ($row !== null) && (pg_order_currency_code($row['code']) === $new);

    return array('old' => $old, 'new' => $new, 'rate' => $stored ? (string) $row['exchange_rate'] : '', 'stored' => $stored);
}

/**
 * pg_base_move_change_of() with the currencies as they are now.
 *
 * @param int   $currency_id
 * @param array $values
 * @param array $kept
 * @return array|null
 */
function pg_base_move_change($currency_id, array $values, array $kept = array())
{
    return pg_base_move_change_of((array) db_items("SELECT id, code, base, exchange_rate FROM currencies ORDER BY id"), $currency_id, $values, $kept);
}

/**
 * Whether the shop has records a change of the base is asked about: an order
 * that is not a cart, a gift card or store credit, an ERP document or a
 * movement. A read that failed counts as one.
 *
 * @return bool
 */
function pg_base_move_has_records()
{
    $tables = array('orders' => " WHERE status <> 'incomplete'", 'gift_cards' => '', 'erp_invoices' => '', 'erp_cash_transactions' => '',
        'erp_account_transactions' => '', 'erp_expenses' => '', 'erp_cheques' => '', 'erp_quotes' => '', 'erp_purchase_orders' => '');

    foreach ($tables as $table => $where) {
        if (!pg_schema_has($table)) {
            continue;
        }

        $result = db_q("SELECT 1 FROM " . $table . $where . " LIMIT 1");

        if (!($result instanceof mysqli_result) || (mysqli_num_rows($result) > 0)) {
            return true;
        }
    }

    return false;
}

/**
 * What an answer leads to. Pure.
 *
 * @param bool   $changes  the save changes the base
 * @param bool   $records  pg_base_move_has_records()
 * @param string $answer   move, correction, '' for none
 * @return string  'save', 'move' or 'question'
 */
function pg_base_move_answer_state($changes, $records, $answer)
{
    if (!$changes || ($answer === 'correction')) {
        return 'save';
    }

    if ($answer === 'move') {
        return 'move';
    }

    return $records ? 'question' : 'save';
}

/**
 * Whether a save has to be asked about and is not, for the write path itself
 * (pg_store_currency_save()); a move counts as answered only once it is open.
 *
 * @param int    $currency_id
 * @param array  $values
 * @param array  $kept
 * @param string $answer
 * @return bool
 */
function pg_base_move_unanswered($currency_id, array $values, array $kept, $answer)
{
    $changes = pg_base_move_change($currency_id, $values, $kept) !== null;
    $state = pg_base_move_answer_state($changes, $changes && ($answer === '') && pg_base_move_has_records(), $answer);

    return ($state === 'question') || (($state === 'move') && !pg_base_move_is_open(pg_base_move_decode((string) pg_base_move_read())));
}

/* ---------------------------------------------------------------------------
   What refuses a move
   --------------------------------------------------------------------------- */

/**
 * The tables among those the job and the save rely on that are not InnoDB. A
 * run killed in the middle of a batch is undone by config_text, a save that
 * fails by currencies. Pure.
 *
 * @param array $status  pg_innodb_table_status()
 * @return array  names; one that was not read is among them
 */
function pg_base_move_engines_wrong(array $status)
{
    return array_values(array_filter(array('config_text', 'currencies'), function ($table) use ($status) {
        return ($status[$table]['engine'] ?? '') !== 'innodb';
    }));
}

/**
 * Why the shop cannot move, '' when it can. Pure but for lang().
 *
 * @param array $change  pg_base_move_change_of()
 * @param array $tables  pg_base_move_engines_wrong()
 * @param bool  $ready   the database has what the job writes
 * @return string  plain text
 */
function pg_base_move_refused_reason(array $change, array $tables, $ready)
{
    if (!$change['stored']) {
        return lang(array(
            'string' => 'The shop cannot move to {var:1}: it is not among the saved currencies, so its rate is not known. Save it with its exchange rate first, then make it the base.',
            'vars' => array($change['new']),
        ));
    }

    $error = pg_base_move_start_error($change['old'], $change['new'], $change['rate'], null);

    if ($error !== '') {
        return $error;
    }

    if (!$ready) {
        return lang('The database is not ready for the move. Run the software upgrade, then try again.');
    }

    if ($tables !== array()) {
        return lang(array(
            'string' => 'The shop cannot move yet: the database keeps {var:1} in an old format, and a conversion that is interrupted could leave records unconverted. Convert the table to InnoDB in Site Settings › Maintenance › Database Engine, then try again.',
            'vars' => array(implode(', ', $tables)),
        ));
    }

    return '';
}

/**
 * pg_base_move_refused_reason() for the database as it is.
 *
 * @param array $change
 * @return string
 */
function pg_base_move_refused(array $change)
{
    return pg_base_move_refused_reason($change, pg_base_move_engines_wrong(pg_innodb_table_status(array('config_text', 'currencies'))), pg_schema_has('config_text') && pg_order_charged_ready());
}

/* ---------------------------------------------------------------------------
   The save
   --------------------------------------------------------------------------- */

/**
 * Whether a currency may be saved, before anything is written.
 *
 * @param int    $currency_id  0 for a new one
 * @param array  $values       pg_store_currency_save()
 * @param array  $kept
 * @param string $answer       move, correction, '' for none
 * @param string $rate         the rate the person was shown, '' when none was
 * @return array  code: '' (it may), 'open' (a move is under way), 'question'
 *                (asked about, no answer), 'refused' (the shop cannot move),
 *                'rate' (it changed since it was shown); message (plain text);
 *                change; move (bool: the save starts one)
 */
function pg_base_move_check($currency_id, array $values, array $kept = array(), $answer = '', $rate = '')
{
    $told = function ($code, $message, $change = null, $move = false) {
        return array('code' => $code, 'message' => $message, 'change' => $change, 'move' => $move);
    };

    pg_base_move_orphan_drop();

    if (($message = pg_base_move_save_refusal($currency_id, $values, $kept)) !== '') {
        return $told('open', $message);
    }

    $change = pg_base_move_change($currency_id, $values, $kept);
    $state = pg_base_move_answer_state($change !== null, ($change !== null) && pg_base_move_has_records(), (string) $answer);

    if ($state === 'question') {
        return $told('question', lang('This shop has orders or balances, so a change of the base currency is asked about first. In Commerce › Currencies open the currency, switch Base on and save it there.'), $change);
    }

    if ($state !== 'move') {
        return $told('', '', $change);
    }

    if (($message = pg_base_move_refused($change)) !== '') {
        return $told('refused', $message, $change);
    }

    if (((string) $rate !== '') && (pg_store_currency_rate_text($rate) !== pg_store_currency_rate_text($change['rate']))) {
        return $told('rate', lang('The exchange rate has changed since the screen was opened. Look at the new one and answer again.'), $change);
    }

    return $told('', '', $change, true);
}

/**
 * Saves a currency: the one function of Create and Edit Currency, the list's
 * quick edit, the API and the assistant's card. With the answer 'move' it
 * opens the move, writes the new base and works on the records for up to
 * PG_BASE_MOVE_SAVE_SECONDS, the prices first.
 *
 * @param int    $currency_id  0 to create
 * @param array  $values       pg_store_currency_save()
 * @param int    $user_id
 * @param array  $kept
 * @param string $answer       move, correction, '' for none
 * @param string $rate         pg_base_move_check()
 * @return array  id (0 when nothing was saved), code (pg_base_move_check(),
 *                or 'busy', 'failed'), message, change, move, stopped (what
 *                stopped the conversion after the save, plain text)
 */
function pg_base_move_save($currency_id, array $values, $user_id, array $kept = array(), $answer = '', $rate = '')
{
    if (!pg_base_move_lock()) {
        return array('id' => 0, 'code' => 'busy', 'message' => lang('Another change of the currencies is being saved. Try again in a moment.'), 'change' => null, 'move' => false, 'stopped' => '');
    }

    $id = 0;

    try {
        $check = pg_base_move_check($currency_id, $values, $kept, $answer, $rate);

        if (($check['code'] === '') && $check['move']) {
            $refusal = pg_base_move_start($check['change']['old'], $check['change']['new'], $check['change']['rate']);

            if ($refusal !== '') {
                $check = array('code' => 'refused', 'message' => $refusal) + $check;
            }
        }

        if ($check['code'] === '') {
            $id = (int) pg_store_currency_save($currency_id, $values, $user_id, $kept, $answer);

            if ($id <= 0) {
                $check = array('code' => 'failed', 'message' => lang('The currency could not be saved. Nothing was changed.')) + $check;
            }
        }
    } finally {
        // The base was not written: a move opened for it is taken back.
        if ($id <= 0) {
            pg_base_move_orphan_drop();
        }

        pg_base_move_lock(false);
    }

    $stopped = (($id > 0) && $check['move']) ? pg_base_move_go_on() : '';

    return array('id' => $id, 'stopped' => $stopped) + $check;
}

/**
 * Works on the open move in this request, for at most
 * PG_BASE_MOVE_SAVE_SECONDS: first up to the end of the part a sale waits
 * for, then on. What stops the job is written to the Site Log and answered.
 *
 * @return string  '' or what stopped it (plain text)
 */
function pg_base_move_go_on()
{
    // A browser that goes away does not stop the work; the time PHP allows
    // must outlast it.
    pg_ignore_user_abort(true);

    if (function_exists('set_time_limit')) {
        pg_time_limit(PG_BASE_MOVE_SAVE_SECONDS + 60);
    }

    $until = microtime(true) + PG_BASE_MOVE_SAVE_SECONDS;

    try {
        if (pg_base_move_part_open(pg_base_move_decode((string) pg_base_move_read()), pg_base_move_sale_part())) {
            pg_base_move_run(PG_BASE_MOVE_SAVE_SECONDS, pg_base_move_sale_part());
        }

        if (microtime(true) < $until) {
            pg_base_move_run($until - microtime(true));
        }
    } catch (RuntimeException $exception) {
        log_activity($exception->getMessage(), 'SYSTEM');

        return $exception->getMessage();
    }

    pg_system_status_forget();

    return '';
}

/* ---------------------------------------------------------------------------
   What the screens show
   --------------------------------------------------------------------------- */

/**
 * An amount of the old base and what the move makes of it. Pure.
 *
 * @param array $change  old, new, rate
 * @param int   $minor
 * @return array  two texts, each a figure and its code
 */
function pg_base_move_example(array $change, $minor)
{
    $text = function ($minor, $code) {
        return pg_format_number($minor / 100, (pg_currency_minor_step($code) === 100) ? 0 : 2) . ' ' . $code;
    };

    return array($text($minor, $change['old']), $text(pg_base_move_amount($minor, $change['rate'], $change['new']), $change['new']));
}

/**
 * Whether the scheduled job that carries a move over is running. Pure.
 *
 * @param array|null $runs  pg_cron_health_last_runs()
 * @param int        $now
 * @return bool
 */
function pg_base_move_job_runs($runs, $now)
{
    return is_array($runs) && !empty($runs['job']) && (((int) $now - (int) $runs['job']) <= PG_BASE_MOVE_JOB_QUIET);
}

/**
 * What the screen says of a job that does not run, '' while it runs.
 *
 * @return string  plain text
 */
function pg_base_move_job_text()
{
    $runs = pg_cron_health_last_runs();
    $now = time();

    if (pg_base_move_job_runs($runs, $now)) {
        return '';
    }

    return empty($runs['job'])
        ? lang('The scheduled job of this site has never run.')
        : lang(array('string' => 'The scheduled job of this site has not run for {var:1}.', 'vars' => array(pg_cron_stopped_for($runs['job'], $now))));
}

/**
 * What the question's screen is drawn from. Reads only.
 *
 * @param array $change       pg_base_move_change()
 * @param int   $currency_id  the currency to become the base
 * @return array  change, refused (why the shop cannot move), example, outlook
 *                (pg_base_move_outlook()), stopped (pg_base_move_job_text()),
 *                rate_day (when the rate was last changed, 0 not known)
 */
function pg_base_move_ask(array $change, $currency_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_told.php');

    $refused = pg_base_move_refused($change);
    $minor = (int) db_value("SELECT price FROM products WHERE price > 0 ORDER BY enabled DESC, id DESC LIMIT 1");

    if ($minor <= 0) {
        $minor = (int) db_value("SELECT total FROM orders WHERE status <> 'incomplete' AND total > 0 ORDER BY id DESC LIMIT 1");
    }

    return array(
        'change' => $change,
        'refused' => $refused,
        'example' => ($refused === '') ? pg_base_move_example($change, ($minor > 0) ? $minor : 10000) : array(),
        'outlook' => pg_base_move_outlook(),
        'stopped' => pg_base_move_job_text(),
        'rate_day' => (int) db_value("SELECT last_modified_timestamp FROM currencies WHERE id = '" . (int) $currency_id . "'"),
    );
}

/**
 * The answer a screen posted: the move counts only with its confirmation.
 * Pure but for lang().
 *
 * @param array $post
 * @return array  answer (move, correction, ''), rate (the one shown), error
 *                (what is missing, plain text)
 */
function pg_base_move_posted_answer(array $post)
{
    $answer = $post['base_change'] ?? '';
    $answer = in_array($answer, array('move', 'correction'), true) ? $answer : '';
    $rate = is_numeric($post['base_change_rate'] ?? null) ? (string) $post['base_change_rate'] : '';
    $error = '';

    if (isset($post['base_change_asked']) && ($answer === '')) {
        $error = lang('Choose which of the two is the case. Nothing was saved.');
    } elseif (($answer === 'move') && empty($post['base_change_sure'])) {
        $answer = '';
        $error = lang('Confirm that the move cannot be taken back. Nothing was saved.');
    }

    return array('answer' => $answer, 'rate' => $rate, 'error' => $error);
}

/**
 * How far each part of a move is. Pure.
 *
 * @param array $move
 * @return array  part => 'done', 'now' or 'waits'
 */
function pg_base_move_part_states(array $move)
{
    $now = pg_base_move_next_part($move, pg_base_move_parts());
    $states = array();

    foreach (pg_base_move_parts() as $part) {
        $states[$part] = array_key_exists($part, $move['done']) ? 'done' : (($part === $now) ? 'now' : 'waits');
    }

    return $states;
}

/**
 * What the parts are called on the screen.
 *
 * @return array  part => name
 */
function pg_base_move_part_names()
{
    return array(
        'balances' => lang('Gift cards, store credit and commissions'),
        'catalogue' => lang('Products, prices and shipping'),
        'settings' => lang('Amounts in settings'),
        'orders' => lang('Past orders'),
        'erp' => lang('Accounting'),
        'sums' => lang('Visitor statistics'),
    );
}
