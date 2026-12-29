<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The move of a shop to another base currency: the job that carries the
 * amounts recorded in the old base over to the new one, a batch at a time.
 *
 * The job's record is one settings text (config_text, base_currency_move):
 * the old and the new code, the rate, the moment of the move, the finished
 * parts with their counts and the place the part under way stands at. It is
 * opened with pg_base_move_start() before the new base is written, is worked
 * on by the general job (pg_base_move_run()) until every part of
 * pg_base_move_parts() is through, and stays afterwards as the note of what
 * was done. While it is open the base currency is not changed again
 * (pg_base_move_refusal()).
 *
 * A part <name> is a module of its own, base_move_<name>.php, with
 *   pg_base_move_<name>_start($move)         its first place, read when the
 *                                            move is opened; a text refuses it
 *   pg_base_move_<name>_plan($move, $place, $again, $limit)
 *                                            the next batch: writes, place,
 *                                            done, counts; null when a read
 *                                            failed. Writes nothing itself
 *   pg_base_move_<name>_log($move, $counts)  its line of the Site Log
 *   pg_base_move_<name>_extra($move, $write) only for a write that names the
 *                                            part in 'extra': the line added
 *                                            to a text column, and the lock
 *                                            its rows are written under
 *
 * Every row is written once, whatever stops the job: a batch's writes are
 * kept in the record before the first of them is made, each with the values
 * the row had and the values it gets, and a write is made only to a row that
 * still has the old ones. A run that finds a batch in the record makes the
 * writes that are missing and goes on. This holds on a table left on MyISAM
 * too, where a transaction would not undo half a batch. The record is
 * replaced only while it still holds what the run read, so of two runs at
 * once one goes on and the other ends.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Seconds of a general job tick the move may use.
define('PG_BASE_MOVE_SECONDS', 10);

// Rows a batch reads. A batch in which every row has a write of its own must
// fit config_text (65,535 bytes) beside the rest of the record.
define('PG_BASE_MOVE_BATCH', 300);

// Seconds after which a move whose base was never written is given up.
define('PG_BASE_MOVE_UNWRITTEN', 600);

// Seconds a request that needs a balance waits for its conversion.
define('PG_BASE_MOVE_SETTLE_SECONDS', 10);

/**
 * The parts of the move, in the order they run. A part joins the move by its
 * name here and its module base_move_<name>.php. The balances are first: a
 * request that needs one waits for it (pg_base_move_settle()). The catalogue
 * follows: until it is through the shop has the old figures. The settings
 * are third, before what is worked out from them: a marketplace's price
 * floor, which waits for 'erp', reads the cost rates. The visit figures are
 * last, as they hold nothing back.
 *
 * @return array  names
 */
function pg_base_move_parts()
{
    return array('balances', 'catalogue', 'settings', 'orders', 'erp', 'sums');
}

/**
 * Loads a part's module and names one of its functions.
 *
 * @param string $part
 * @param string $what  start, plan, log, extra
 * @return string
 */
function pg_base_move_part_function($part, $what)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_' . $part . '.php');

    return 'pg_base_move_' . $part . '_' . $what;
}

/**
 * An amount of the old base in the new one, for every part that writes an
 * amount: rounded half away from zero to the new currency's smallest unit;
 * an amount that is not zero never becomes zero but that smallest unit, as 0
 * often means "none" or "free". A total is not converted but added up from
 * its converted rows. Pure.
 *
 * @param int|string   $minor  minor units of the old base
 * @param float|string $rate   units of the new base for one of the old
 * @param string       $code   the new base's code
 * @return int
 */
function pg_base_move_amount($minor, $rate, $code)
{
    $minor = (int) $minor;
    $step = pg_currency_minor_step($code);
    $moved = (int) pg_round_to_step((int) round($minor * (float) $rate), $step);

    if (($moved === 0) && ($minor !== 0)) {
        return ($minor < 0) ? -$step : $step;
    }

    return $moved;
}

/**
 * The record read from its stored text, null when there is none or it does
 * not name a move. Pure.
 *
 * @param string $text
 * @return array|null
 */
function pg_base_move_decode($text)
{
    $move = json_decode((string) $text, true);

    if (!is_array($move) || empty($move['old']) || empty($move['new']) || empty($move['rate']) || empty($move['at'])) {
        return null;
    }

    return $move + array('turn' => 0, 'done' => array(), 'places' => array(), 'counts' => array(), 'again' => array(), 'finished' => 0);
}

/**
 * The record as it is stored. Pure.
 *
 * @param array $move
 * @return string
 */
function pg_base_move_encode(array $move)
{
    return (string) json_encode($move);
}

/**
 * Whether a move is still under way. Pure.
 *
 * @param array|null $move  pg_base_move_decode()
 * @return bool
 */
function pg_base_move_is_open($move)
{
    return is_array($move) && empty($move['finished']);
}

/**
 * The record's stored text as it is now, not as the request first read it
 * (pg_config_text() keeps one reading a request).
 *
 * @return string|null  '' when there is none, null when the read failed
 */
function pg_base_move_read()
{
    if (!pg_schema_has('config_text')) {
        return '';
    }

    $result = db_q("SELECT value FROM config_text WHERE name = 'base_currency_move'");

    if (!($result instanceof mysqli_result)) {
        return null;
    }

    $row = mysqli_fetch_row($result);

    return is_array($row) ? (string) $row[0] : '';
}

/**
 * Why a move cannot be opened, '' when it can. Pure but for lang().
 *
 * @param string     $old   the base's code now
 * @param string     $new   the code of the currency to become the base
 * @param mixed      $rate  units of the new base for one of the old: the new
 *                          base's currencies.exchange_rate before the save
 * @param array|null $open  the record stored now
 * @return string
 */
function pg_base_move_start_error($old, $new, $rate, $open)
{
    if (pg_base_move_is_open($open)) {
        return pg_base_move_open_text($open);
    }

    $old = pg_order_currency_code($old);
    $new = pg_order_currency_code($new);

    if (($old === '') || ($new === '') || ($old === $new)) {
        return lang('The shop can only move from one currency to another.');
    }

    if (pg_store_currency_rate_storable($rate) === '') {
        return lang(array(
            'string' => 'The shop cannot move to {var:1}: its exchange rate is missing. Enter the rate, save the currency, then make it the base.',
            'vars' => array($new),
        ));
    }

    return '';
}

/**
 * What the refusal of a second change of the base says. Pure but for lang().
 *
 * @param array $move
 * @return string
 */
function pg_base_move_open_text(array $move)
{
    return lang(array(
        'string' => 'The base currency cannot be changed now: the shop is still moving from {var:1} to {var:2}. The scheduled job carries the records over; try again when the Site Log says that the move is complete.',
        'vars' => array($move['old'], $move['new']),
    ));
}

/**
 * Why the base currency cannot be changed now: a move is under way. '' when
 * none is.
 *
 * @return string  plain text
 */
function pg_base_move_refusal()
{
    $move = pg_base_move_decode((string) pg_base_move_read());

    return pg_base_move_is_open($move) ? pg_base_move_open_text($move) : '';
}

/**
 * Whether a save changes the base currency against a move under way. The
 * save the move was opened for, from its old base to its new one, does not.
 * Pure.
 *
 * @param array|null $move
 * @param string     $now    the base's code before the save
 * @param string     $after  the base's code after it
 * @return bool
 */
function pg_base_move_save_refused($move, $now, $after)
{
    $now = pg_order_currency_code($now);
    $after = pg_order_currency_code($after);

    if (!pg_base_move_is_open($move) || ($now === $after)) {
        return false;
    }

    return ($now !== $move['old']) || ($after !== $move['new']);
}

/**
 * Why a currency cannot be saved while the shop moves to another base: the
 * save would make another currency the base, or give one of the move's two
 * currencies another code or rate. '' when it may be saved.
 *
 * @param int   $currency_id  0 for a new one
 * @param array $values       code, base (0/1)
 * @param array $kept         columns the save does not write
 * @return string  plain text
 */
function pg_base_move_save_refusal($currency_id, array $values, array $kept = array())
{
    $move = pg_base_move_decode((string) pg_base_move_read());

    if (!pg_base_move_is_open($move)) {
        return '';
    }

    $base = db_item("SELECT id, code FROM currencies WHERE base = 1 ORDER BY id LIMIT 1");
    $now = is_array($base) ? (string) $base['code'] : '';
    $is_base = is_array($base) && ((int) $base['id'] === (int) $currency_id);
    $becomes = ((int) ($values['base'] ?? 0) === 1) && !in_array('base', $kept, true);

    if (pg_base_move_save_refused($move, $now, ($is_base || $becomes) ? (string) ($values['code'] ?? '') : $now)) {
        return pg_base_move_open_text($move);
    }

    $row = ((int) $currency_id > 0) ? db_item("SELECT code, exchange_rate FROM currencies WHERE id = '" . (int) $currency_id . "'") : null;

    return (is_array($row) && pg_base_move_touches($move, $row, $values, $kept)) ? pg_base_move_touched_text($move) : '';
}

/**
 * Whether a save or a delete touches what an open move goes by: neither of
 * its currencies gets another code or is deleted, the old one keeps its rate.
 * Pure.
 *
 * @param array|null $move
 * @param array      $row     the currency as it is stored: code, exchange_rate
 * @param array|null $values  code, exchange_rate; null for a delete
 * @param array      $kept    columns the save does not write
 * @return bool
 */
function pg_base_move_touches($move, array $row, $values, array $kept)
{
    $code = pg_order_currency_code($row['code']);

    if (!pg_base_move_is_open($move) || !in_array($code, array($move['old'], $move['new']), true)) {
        return false;
    }

    if (($values === null) || (pg_order_currency_code($values['code'] ?? '') !== $code)) {
        return true;
    }

    return ($code === $move['old']) && !in_array('exchange_rate', $kept, true) && isset($values['exchange_rate'])
        && (pg_store_currency_rate_text($values['exchange_rate']) !== pg_store_currency_rate_text($row['exchange_rate']));
}

/**
 * What the refusal of such a save or delete says. Pure but for lang().
 *
 * @param array $move
 * @return string
 */
function pg_base_move_touched_text(array $move)
{
    return lang(array(
        'string' => '{var:1} and {var:2} cannot be deleted or given another code or rate now: the shop is still moving from {var:1} to {var:2}. Try again when the move is complete.',
        'vars' => array($move['old'], $move['new']),
    ));
}

/**
 * Why a currency cannot be deleted now, '' when it can.
 *
 * @param int $currency_id
 * @return string  plain text
 */
function pg_base_move_delete_refusal($currency_id)
{
    pg_base_move_orphan_drop();
    $move = pg_base_move_decode((string) pg_base_move_read());

    if (!pg_base_move_is_open($move)) {
        return '';
    }

    $row = db_item("SELECT code, exchange_rate FROM currencies WHERE id = '" . (int) $currency_id . "'");

    return (is_array($row) && pg_base_move_touches($move, $row, null, array())) ? pg_base_move_touched_text($move) : '';
}

/**
 * The lock a change of the currencies is saved under, from before a move is
 * opened until its base is written. Ends with the connection when the process
 * dies. Taken twice by one request it is given back twice.
 *
 * @param bool $take     false gives it back
 * @param int  $seconds  how long to wait for another request
 * @return bool
 */
function pg_base_move_lock($take = true, $seconds = 5)
{
    static $depth = 0;

    if (!$take) {
        $depth = max(0, $depth - 1);

        if ($depth === 0) {
            db_q("SELECT RELEASE_LOCK(CONCAT('pg_base_move_save_', MD5(DATABASE())))");
        }

        return true;
    }

    if (($depth === 0) && ((int) db_value("SELECT GET_LOCK(CONCAT('pg_base_move_save_', MD5(DATABASE())), " . (int) $seconds . ")") !== 1)) {
        return false;
    }

    $depth++;

    return true;
}

/**
 * Removes a move whose save ended without writing the base: nobody holds the
 * save's lock and the base is still the old one. Nothing was converted.
 *
 * @return bool  whether one was removed
 */
function pg_base_move_orphan_drop()
{
    $unwritten = function () {
        $text = (string) pg_base_move_read();
        $move = pg_base_move_decode($text);

        return (pg_base_move_is_open($move) && in_array(pg_base_move_ready($move, (string) db_value("SELECT code FROM currencies WHERE base = 1 ORDER BY id LIMIT 1"), time()), array('wait', 'drop'), true))
            ? array($text, $move) : null;
    };

    if (($unwritten() === null) || !pg_base_move_lock(true, 0)) {
        return false;
    }

    // Read again: the save may have ended between the two.
    $found = $unwritten();
    $dropped = ($found !== null) && pg_base_move_give_up($found[0], $found[1]);
    pg_base_move_lock(false);

    return $dropped;
}

/**
 * Gives up a move that converted nothing: the record is again the one of the
 * move before it, when there was one.
 *
 * @param string $text  the record's stored text
 * @param array  $move
 * @return bool
 */
function pg_base_move_give_up($text, array $move)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_past.php');
    $before = pg_base_move_past_before($move);

    if ($before !== null) {
        if (!pg_config_text_claim('base_currency_move', $text, pg_base_move_encode($before))) {
            return false;
        }
    } elseif (!db_q("DELETE FROM config_text WHERE name = 'base_currency_move' AND value = ?", array($text)) || (mysqli_affected_rows(db::$con) !== 1)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_copy.php');
    pg_base_move_copy_drop();
    log_activity(pg_log_lang(array(
        'string' => 'The move from {var:1} to {var:2} was given up: the base currency was not changed. No record was written.',
        'vars' => array($move['old'], $move['new']),
    )), 'SYSTEM');

    return true;
}

/**
 * Whether a move is open and a part of it not through. The measure for what
 * must wait: 'catalogue' while prices may still be the old base's figures.
 * Pure.
 *
 * @param array|null $move  the move's record
 * @param string     $part
 * @return bool
 */
function pg_base_move_part_open($move, $part)
{
    return pg_base_move_is_open($move) && !array_key_exists($part, $move['done']);
}

/**
 * Whether work with prices has to wait: pg_base_move_part_open(), or the
 * request began before the change of the base and still counts in the old
 * one. Pure.
 *
 * @param array|null $move
 * @param string     $part
 * @param string     $base  the base this request counts in
 * @param string     $now   the base's code in the database
 * @return bool
 */
function pg_base_move_waits_for($move, $part, $base, $now)
{
    return is_array($move) && (pg_base_move_part_open($move, $part)
        || ((pg_order_currency_code($base) === $move['old']) && (pg_order_currency_code($now) === $move['new'])));
}

/**
 * pg_base_move_waits_for() now. Asked with 'catalogue' by what sends, builds
 * or works out prices, and with 'erp' where costs are read too.
 *
 * @param string $part
 * @return bool
 */
function pg_base_move_waits($part = 'catalogue')
{
    $move = pg_base_move_decode((string) pg_base_move_read());

    return ($move !== null) && pg_base_move_waits_for($move, $part, defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '',
        (string) db_value("SELECT code FROM currencies WHERE base = 1 ORDER BY id LIMIT 1"));
}

/**
 * A new record. Pure.
 *
 * @param string $old
 * @param string $new
 * @param mixed  $rate
 * @param int    $now
 * @param array  $places  part => its first place
 * @return array
 */
function pg_base_move_record($old, $new, $rate, $now, array $places)
{
    return array(
        'old' => pg_order_currency_code($old),
        'new' => pg_order_currency_code($new),
        'rate' => pg_store_currency_rate_storable($rate),
        'at' => (int) $now,
        'turn' => 0,
        'done' => array(),
        'places' => $places,
        'counts' => array(),
        'again' => array(),
        'finished' => 0,
    );
}

/**
 * Opens a move. Called before the new base is written, so every order placed
 * up to this second is one of the old base; the job waits until the base is
 * the new one, and gives the move up when it never becomes it. Called by
 * pg_base_move_save() alone, under pg_base_move_lock().
 *
 * @param string $old   the base's code now
 * @param string $new   the code of the currency to become the base
 * @param mixed  $rate  the new base's currencies.exchange_rate before the
 *                      save, which the save rebases the rates by
 * @return string  '' when it was opened, else why not (plain text)
 */
function pg_base_move_start($old, $new, $rate)
{
    $text = pg_base_move_read();
    $error = pg_base_move_start_error($old, $new, $rate, pg_base_move_decode((string) $text));

    if ($error !== '') {
        return $error;
    }

    if (($text === null) || !pg_schema_has('config_text') || !pg_order_charged_ready()) {
        return lang('The database is not ready for the move. Run the software upgrade, then try again.');
    }

    // A copy left by an earlier move.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_copy.php');

    if (!pg_base_move_copy_drop()) {
        return lang('Query failed.');
    }

    $places = array();
    $opened = pg_base_move_record($old, $new, $rate, time(), array());

    foreach (pg_base_move_parts() as $part) {
        $place = call_user_func(pg_base_move_part_function($part, 'start'), $opened);

        if (!is_array($place)) {
            pg_base_move_copy_drop();

            return is_string($place) ? $place : lang('Query failed.');
        }

        $places[$part] = $place;
    }

    // The record is replaced: the moves before this one go along in it.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_past.php');
    $earlier = pg_base_move_past_kept(pg_base_move_decode($text), $old);
    $move = array('places' => $places) + $opened + (($earlier === array()) ? array() : array('earlier' => $earlier));

    if (!pg_config_text_claim('base_currency_move', $text, pg_base_move_encode($move))) {
        // Another request opened one first, or the write failed.
        $refusal = pg_base_move_refusal();

        if ($refusal !== '') {
            return $refusal;
        }

        pg_base_move_copy_drop();

        return lang('Query failed.');
    }

    log_activity(pg_log_lang(array(
        'string' => 'The shop moves from {var:1} to {var:2} at the rate 1 {var:1} = {var:3} {var:2}. The scheduled job carries the past records over.',
        'vars' => array($move['old'], $move['new'], $move['rate']),
    )));

    return '';
}

/**
 * The part to work on: the first one not finished, '' when all are. Pure.
 *
 * @param array $move
 * @param array $parts  pg_base_move_parts()
 * @return string
 */
function pg_base_move_next_part(array $move, array $parts)
{
    foreach ($parts as $part) {
        if (!array_key_exists($part, $move['done'])) {
            return (string) $part;
        }
    }

    return '';
}

/**
 * The record after a batch: the place moved on, the counts added, the rows
 * another request changed meanwhile kept for the part's next plan. A part
 * that is through moves its counts to done; it is through only when it left
 * no such row. The turn makes every record differ from the one before. Pure.
 *
 * @param array  $move
 * @param string $part
 * @param array  $batch   place, done, counts
 * @param array  $missed  ids not written
 * @return array
 */
function pg_base_move_after(array $move, $part, array $batch, array $missed)
{
    unset($move['batch']);
    $move['turn'] = (int) $move['turn'] + 1;
    $move['places'][$part] = $batch['place'];
    $move['again'] = array_values($missed);

    foreach ($batch['counts'] as $name => $count) {
        $move['counts'][$name] = (int) ($move['counts'][$name] ?? 0) + (int) $count;
    }

    if (!empty($batch['done']) && ($missed === array())) {
        $move['done'][$part] = $move['counts'];
        $move['counts'] = array();
        unset($move['places'][$part]);
    }

    return $move;
}

/**
 * One turn of the move: makes the writes of the batch the record holds, or
 * plans the next one, keeps it in the record and makes its writes. The
 * database is reached through $ops, so the turns can be stopped anywhere in
 * a test.
 *
 * @param string $text   the record's stored text
 * @param array  $parts
 * @param array  $ops    plan(part, move, place, again): batch or null;
 *                       claim(expected text, new text): bool;
 *                       apply(writes, expected text, new move from missed
 *                       ids): bool, false when a write failed or the record
 *                       had changed;
 *                       now(): int
 * @return array  state: 'on' (another turn follows), 'done', 'stopped' (the
 *                next run goes on), text (the record now), part (the one that
 *                ended in this turn, '' none)
 */
function pg_base_move_turn($text, array $parts, array $ops)
{
    $move = pg_base_move_decode($text);

    if (!pg_base_move_is_open($move)) {
        return array('state' => 'done', 'text' => $text, 'part' => '');
    }

    $stopped = array('state' => 'stopped', 'text' => $text, 'part' => '');
    $part = pg_base_move_next_part($move, $parts);

    if ($part === '') {
        $move['turn'] = (int) $move['turn'] + 1;
        $move['finished'] = max(1, (int) call_user_func($ops['now']));
        $next = pg_base_move_encode($move);

        return call_user_func($ops['claim'], $text, $next) ? array('state' => 'done', 'text' => $next, 'part' => '') : $stopped;
    }

    if (!isset($move['batch'])) {
        $batch = call_user_func($ops['plan'], $part, $move, (array) ($move['places'][$part] ?? array()), (array) $move['again']);

        if (!is_array($batch)) {
            return $stopped;
        }

        if ($batch['writes'] === array()) {
            $after = pg_base_move_after($move, $part, $batch, array());
            $next = pg_base_move_encode($after);

            return call_user_func($ops['claim'], $text, $next)
                ? array('state' => 'on', 'text' => $next, 'part' => array_key_exists($part, $after['done']) ? $part : '')
                : $stopped;
        }

        $move['turn'] = (int) $move['turn'] + 1;
        $move['batch'] = $batch;
        $planned = pg_base_move_encode($move);

        if (!call_user_func($ops['claim'], $text, $planned)) {
            return $stopped;
        }

        $text = $planned;
        $stopped['text'] = $text;
    }

    $next = '';
    $ended = false;
    $follow = function (array $missed) use ($move, $part, &$next, &$ended) {
        $after = pg_base_move_after($move, $part, $move['batch'], $missed);
        $ended = array_key_exists($part, $after['done']);
        $next = pg_base_move_encode($after);

        return $next;
    };

    if (!call_user_func($ops['apply'], $move['batch']['writes'], $text, $follow)) {
        return $stopped;
    }

    return array('state' => 'on', 'text' => $next, 'part' => $ended ? $part : '');
}

/**
 * The statement of one write: the new values to the rows that still have the
 * old ones. With an extra, a line is added to a text column in the same
 * statement, and a row whose text carries the line's token is left alone.
 * Pure.
 *
 * @param array      $write  table, ids, was (column => value), set (column =>
 *                           value), key (the key column, 'id' without it; ''
 *                           for a row found by where alone, or the only one
 *                           of its table: ids is array(0) then),
 *                           where (column => value the rows are found by
 *                           beside the key; not written)
 * @param array|null $extra  column, token, text
 * @return array|null  array(sql, params); null for a name that is not one
 */
function pg_base_move_write_query(array $write, $extra = null)
{
    $key = $write['key'] ?? 'id';
    $names = array_merge(array($write['table']), ($key === '') ? array() : array($key), array_keys($write['where'] ?? array()), array_keys($write['set']), array_keys($write['was']), ($extra === null) ? array() : array($extra['column']));

    foreach ($names as $name) {
        if (preg_match('/^[a-z][a-z0-9_]*$/', (string) $name) !== 1) {
            return null;
        }
    }

    if (($write['ids'] === array()) || ($write['set'] === array()) || ($write['was'] === array())) {
        return null;
    }

    $sets = array();
    $where = ($key === '') ? array() : array($key . " IN (" . implode(', ', array_map('intval', $write['ids'])) . ")");
    $params = array();

    foreach ($write['set'] as $column => $value) {
        $sets[] = '`' . $column . '` = ?';
        $params[] = (string) $value;
    }

    if ($extra !== null) {
        $sets[] = '`' . $extra['column'] . '` = CONCAT(`' . $extra['column'] . '`, IF(`' . $extra['column'] . "` = '', '', '\n'), ?)";
        $params[] = (string) $extra['text'];
    }

    foreach (array($write['where'] ?? array(), $write['was']) as $columns) {
        foreach ($columns as $column => $value) {
            $where[] = '`' . $column . '` = ?';
            $params[] = (string) $value;
        }
    }

    if ($extra !== null) {
        $where[] = 'INSTR(`' . $extra['column'] . '`, ?) = 0';
        $params[] = (string) $extra['token'];
    }

    return array("UPDATE `" . $write['table'] . "` SET " . implode(', ', $sets)
        . " WHERE " . implode(' AND ', $where), $params);
}

/**
 * The query for the rows of a write that do not have its new values: the ones
 * another request changed between the plan and the write. A row an earlier
 * run wrote has them and is not among these; with an extra its token tells,
 * as the row may have been changed again since. Pure.
 *
 * @param array      $write  pg_base_move_write_query()
 * @param array|null $extra
 * @return array  array(sql, params)
 */
function pg_base_move_missed_query(array $write, $extra = null)
{
    $same = array();
    $where = '';
    $params = array();

    if ($extra !== null) {
        return array("SELECT id FROM `" . $write['table'] . "`
        WHERE id IN (" . implode(', ', array_map('intval', $write['ids'])) . ") AND INSTR(`" . $extra['column'] . "`, ?) = 0", array((string) $extra['token']));
    }

    foreach ($write['where'] ?? array() as $column => $value) {
        $where .= '`' . $column . '` = ? AND ';
        $params[] = (string) $value;
    }

    foreach ($write['set'] as $column => $value) {
        $same[] = '`' . $column . '` = ?';
        $params[] = (string) $value;
    }

    $key = $write['key'] ?? 'id';

    return array("SELECT " . (($key === '') ? '0' : $key) . " FROM `" . $write['table'] . "`
        WHERE " . (($key === '') ? '' : $key . " IN (" . implode(', ', array_map('intval', $write['ids'])) . ") AND ") . $where . "NOT (" . implode(' AND ', $same) . ")", $params);
}

/**
 * Takes the named locks of rows, without waiting, or gives them back.
 *
 * @param string $lock  the names' beginning, before the id
 * @param array  $ids
 * @param bool   $take  false gives them back
 * @return array  the ids whose lock was got (or given back)
 */
function pg_base_move_hold($lock, array $ids, $take = true)
{
    $held = array();

    foreach (array_chunk($ids, 100) as $chunk) {
        $asked = array();

        foreach ($chunk as $id) {
            $name = "'" . e($lock . (int) $id) . "'";
            $asked[] = $take ? "GET_LOCK(" . $name . ", 0)" : "RELEASE_LOCK(" . $name . ")";
        }

        $result = db_q("SELECT " . implode(', ', $asked));
        $answers = ($result instanceof mysqli_result) ? mysqli_fetch_row($result) : array();

        foreach ($chunk as $key => $id) {
            if ((int) ($answers[$key] ?? 0) === 1) {
                $held[] = (int) $id;
            }
        }
    }

    return $held;
}

/**
 * Makes a batch's writes and moves the record on, in one transaction where
 * the tables have them. Rows whose lock another request holds are not
 * written and count as missed.
 *
 * @param array    $writes
 * @param string   $expected  the record's text the writes belong to
 * @param callable $follow    the record's next text from the missed ids
 * @return bool  false when a query failed or another run moved the record on
 */
function pg_base_move_apply(array $writes, $expected, $follow)
{
    $move = pg_base_move_decode($expected);
    $extras = array();
    $held = array();
    $missed = array();

    foreach ($writes as $key => $write) {
        $extras[$key] = isset($write['extra']) ? call_user_func(pg_base_move_part_function($write['extra'], 'extra'), $move, $write) : null;

        if (isset($extras[$key]['lock'])) {
            $lock = $extras[$key]['lock'];
            $held[$lock] = array_merge($held[$lock] ?? array(), $write['ids']);
        }
    }

    foreach ($held as $lock => $ids) {
        $held[$lock] = pg_base_move_hold($lock, $ids);
    }

    foreach ($writes as $key => $write) {
        if (isset($extras[$key]['lock'])) {
            $writes[$key]['ids'] = array_values(array_intersect($write['ids'], $held[$extras[$key]['lock']]));
            $missed = array_merge($missed, array_values(array_diff($write['ids'], $writes[$key]['ids'])));
        }
    }

    $done = pg_base_move_apply_writes($writes, $extras, $missed, $expected, $follow);

    foreach ($held as $lock => $ids) {
        pg_base_move_hold($lock, $ids, false);
    }

    return $done;
}

/**
 * The writes of pg_base_move_apply(), once the locks are held.
 *
 * @param array    $writes
 * @param array    $extras    per write: null, or column, token, text
 * @param array    $missed    ids not to be written now
 * @param string   $expected
 * @param callable $follow
 * @return bool
 */
function pg_base_move_apply_writes(array $writes, array $extras, array $missed, $expected, $follow)
{
    if (!db_q("START TRANSACTION")) {
        pg_base_move_failure(true);

        return false;
    }

    foreach ($writes as $key => $write) {
        if ($write['ids'] === array()) {
            continue;
        }

        $query = pg_base_move_write_query($write, $extras[$key]);

        if (($query === null) || !db_q($query[0], $query[1])) {
            pg_base_move_failure(true);
            db_q("ROLLBACK");

            return false;
        }

        if (mysqli_affected_rows(db::$con) === count($write['ids'])) {
            continue;
        }

        $query = pg_base_move_missed_query($write, $extras[$key]);
        $result = db_q($query[0], $query[1]);

        if (!($result instanceof mysqli_result)) {
            pg_base_move_failure(true);
            db_q("ROLLBACK");

            return false;
        }

        while ($row = mysqli_fetch_row($result)) {
            $missed[] = (int) $row[0];
        }
    }

    if (!pg_config_text_claim('base_currency_move', $expected, call_user_func($follow, $missed))) {
        pg_base_move_failure(true);
        db_q("ROLLBACK");

        return false;
    }

    if (!db_q("COMMIT")) {
        pg_base_move_failure(true);

        return false;
    }

    return true;
}

/**
 * The database error that stopped the run, '' for none. A deadlock (1213) or
 * a wait for a lock that ran out (1205) is none: the next run goes on.
 *
 * @param bool|null $note  true keeps the connection's error of now, false
 *                         clears it, null only reads
 * @return string
 */
function pg_base_move_failure($note = null)
{
    static $failure = '';

    if ($note === false) {
        $failure = '';
    } elseif ($note === true) {
        $number = mysqli_errno(db::$con);
        $failure = (($number === 0) || in_array($number, array(1205, 1213), true)) ? '' : $number . ' ' . mysqli_error(db::$con);
    }

    return $failure;
}

/**
 * What a run does before its first turn. Pure.
 *
 * @param array  $move
 * @param string $base  the base currency's code in the database now
 * @param int    $now
 * @return string  'work'; 'wait' while the save that opened the move has not
 *                 written the new base; 'drop' when it never did; 'other'
 *                 when the base is neither, or went back during the work
 */
function pg_base_move_ready(array $move, $base, $now)
{
    $base = pg_order_currency_code($base);

    if ($base === $move['new']) {
        return 'work';
    }

    if (($base !== $move['old']) || ((int) $move['turn'] > 0)) {
        return 'other';
    }

    return (((int) $now - (int) $move['at']) > PG_BASE_MOVE_UNWRITTEN) ? 'drop' : 'wait';
}

/**
 * Works on the open move for at most $seconds, from the general job. Nothing
 * when none is open: one small read.
 *
 * @param float  $seconds
 * @param string $only     a part's name: the run ends when that part is
 *                         through; '' for the whole move
 * @return string  'none' (no move is open), 'open' (the next run goes on),
 *                 'done' (this run finished it)
 * @throws RuntimeException when the move cannot go on by itself
 */
function pg_base_move_run($seconds = PG_BASE_MOVE_SECONDS, $only = '')
{
    $started = microtime(true);
    $text = (string) pg_base_move_read();
    $move = pg_base_move_decode($text);

    if (!pg_base_move_is_open($move)) {
        return 'none';
    }

    $base = (string) db_value("SELECT code FROM currencies WHERE base = 1 ORDER BY id LIMIT 1");
    $ready = pg_base_move_ready($move, $base, time());

    if ($ready === 'other') {
        throw new RuntimeException('Base currency move ' . $move['old'] . ' to ' . $move['new'] . ': the base currency is ' . (($base === '') ? 'not set' : $base) . '.');
    }

    if ($ready === 'drop') {
        pg_base_move_give_up($text, $move);

        return 'none';
    }

    // The save that opened it is still at work, or was killed.
    if ($ready === 'wait') {
        return pg_base_move_orphan_drop() ? 'none' : 'open';
    }

    // One run at a time: two would take the rows' locks from each other. Ends
    // with the connection when the process dies. Lock names belong to the
    // whole server, so the database is part of it.
    if ((int) db_value("SELECT GET_LOCK(CONCAT('pg_base_move_run_', MD5(DATABASE())), 1)") !== 1) {
        return 'open';
    }

    try {
        $state = pg_base_move_work((string) pg_base_move_read(), $started + (float) $seconds, $only);
    } finally {
        db_value("SELECT RELEASE_LOCK(CONCAT('pg_base_move_run_', MD5(DATABASE())))");
    }

    if (pg_base_move_failure() !== '') {
        throw new RuntimeException('Base currency move: ' . pg_base_move_failure());
    }

    if ($state !== 'done') {
        return 'open';
    }

    log_activity(pg_log_lang(array(
        'string' => 'The move from {var:1} to {var:2} is complete, at the rate 1 {var:1} = {var:3} {var:2}.',
        'vars' => array($move['old'], $move['new'], $move['rate']),
    )), 'SYSTEM');

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_told.php');
    pg_base_move_tell(pg_base_move_decode((string) pg_base_move_read()));

    return 'done';
}

/**
 * The turns of one run (pg_base_move_run()), under its lock.
 *
 * @param string $text   the record's stored text
 * @param float  $until  microtime(true) after which no turn is started
 * @param string $only   a part's name: ends when that part is through
 * @return string  'done' when this run finished the move, else 'on' or 'stopped'
 */
function pg_base_move_work($text, $until, $only)
{
    pg_base_move_failure(false);

    // Another run may have finished it while the lock was waited for.
    if (!pg_base_move_is_open(pg_base_move_decode($text))) {
        return 'on';
    }

    $ops = array(
        'plan' => function ($part, $move, $place, $again) {
            $batch = call_user_func(pg_base_move_part_function($part, 'plan'), $move, $place, $again, PG_BASE_MOVE_BATCH);

            if (!is_array($batch)) {
                pg_base_move_failure(true);
            }

            return $batch;
        },
        'claim' => function ($expected, $next) {
            if (pg_config_text_claim('base_currency_move', $expected, $next)) {
                return true;
            }

            pg_base_move_failure(true);

            return false;
        },
        'apply' => 'pg_base_move_apply',
        'now' => 'time',
    );

    $places = array();

    do {
        $turn = pg_base_move_turn($text, pg_base_move_parts(), $ops);
        $text = $turn['text'];
        $move = pg_base_move_decode($text);

        if ($turn['part'] !== '') {
            log_activity((string) call_user_func(pg_base_move_part_function($turn['part'], 'log'), $move, (array) $move['done'][$turn['part']]), 'SYSTEM');
        }

        if (($turn['state'] !== 'on') || (($only !== '') && ($turn['part'] === $only))) {
            break;
        }

        // Only rows another request holds are left of this stage: not asked
        // again without a breath.
        if (($move['again'] !== array()) && ($move['places'] === $places)) {
            usleep(20000);
        }

        $places = $move['places'];
    } while (microtime(true) < $until);

    return $turn['state'];
}

/**
 * Makes sure that balances are in the new base before they are read to be
 * spent, given back, paid out or shown. Cards asked for by id are converted
 * here and now, however many the shop has (pg_base_move_cards_settle());
 * for the rest the request works on the balances' part of the move, or waits
 * for the run that does. One read of a text the request already holds when
 * no move is open.
 *
 * @param string     $table  gift_cards, commissions, recurring_commission_profiles
 * @param array|null $ids    the rows needed; null for the whole table
 * @param bool       $fresh  asks the database whether a move is open, not the
 *                           request's first reading: for a request that takes
 *                           money and may have begun before the move
 * @return bool  false when they could not be converted in time: the caller
 *               must not use them
 */
function pg_base_move_settle($table, $ids = null, $fresh = false)
{
    if ((!$fresh && (pg_order_open_move() === null)) || ($ids === array())) {
        return true;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_balances.php');
    $until = microtime(true) + PG_BASE_MOVE_SETTLE_SECONDS;

    do {
        $text = pg_base_move_read();

        if ($text === null) {
            return false;
        }

        $move = pg_base_move_decode($text);

        if (($move === null) || pg_base_move_balances_settled($move, $table, $ids)) {
            return true;
        }

        $ready = pg_base_move_ready($move, (string) db_value("SELECT code FROM currencies WHERE base = 1 ORDER BY id LIMIT 1"), time());

        // Opened, but the new base is not written yet: nothing is converted
        // before it is.
        if ($ready !== 'work') {
            return ($ready !== 'other');
        }

        if (($table === 'gift_cards') && ($ids !== null)) {
            return pg_base_move_cards_settle($move, $ids, $until);
        }

        $turn = (int) $move['turn'];

        try {
            pg_base_move_run(0.5, 'balances');
        } catch (RuntimeException $exception) {
            // The general job meets the same error and reports it.
            return false;
        }

        $move = pg_base_move_decode((string) pg_base_move_read());

        if (($move !== null) && ((int) $move['turn'] === $turn)) {
            usleep(50000);
        }
    } while (microtime(true) < $until);

    return false;
}

/**
 * The move whose old base this request still counts in: it began before the
 * change and read the base then, and the database says the new one since.
 *
 * @param bool $fresh  asks the database; false answers what an earlier call
 *                     of this request found
 * @return array|null  the move's record, null for any other request
 */
function pg_base_move_old_request($fresh = true)
{
    static $found = null;

    if (($found !== null) || !$fresh || !defined('BASE_CURRENCY_CODE')) {
        return $found;
    }

    $move = pg_base_move_decode((string) pg_base_move_read());

    if (($move !== null) && (pg_order_currency_code(BASE_CURRENCY_CODE) === $move['old'])
        && (pg_order_currency_code(db_value("SELECT code FROM currencies WHERE base = 1 ORDER BY id LIMIT 1")) === $move['new'])) {
        $found = $move;
    }

    return $found;
}

/**
 * The base currency a price counts in that is worked out from the stored
 * prices, a set's sum: the one this request began with, but the new one once
 * the catalogue is converted, also in the request that converted it.
 *
 * @param bool $converted  notes that this request has converted the catalogue
 * @return string
 */
function pg_base_move_catalogue_base($converted = false)
{
    static $through = false;

    $through = $through || $converted;

    if (pg_base_move_old_request() !== null) {
        $move = pg_base_move_decode((string) pg_base_move_read());

        if (is_array($move) && ($through || array_key_exists('catalogue', $move['done']))) {
            return $move['new'];
        }
    }

    return defined('BASE_CURRENCY_CODE') ? pg_order_currency_code(BASE_CURRENCY_CODE) : '';
}

/**
 * Notes that such a request was handed a rate to the new base, so an amount
 * of credit worked out with it is in the new base already.
 *
 * @param float|null $rate  null only asks
 * @return float|bool  $rate, or whether one was handed out
 */
function pg_base_move_handed($rate = null)
{
    static $handed = false;

    if ($rate === null) {
        return $handed;
    }

    $handed = true;

    return $rate;
}

/**
 * An amount for a card in the base the card is kept in: as it is, but
 * converted when the request that worked it out still counts in the old one.
 *
 * @param int  $amount  minor units of the request's base
 * @param bool $refund  worked out with an order's rate (pg_order_card_rate())
 * @return int
 */
function pg_base_move_request_amount($amount, $refund = false)
{
    $move = pg_base_move_old_request();

    if (($move === null) || ($refund && pg_base_move_handed())) {
        return (int) $amount;
    }

    return pg_base_move_amount($amount, $move['rate'], $move['new']);
}

/**
 * A settings text (config_text) with amounts as the move found it, for a
 * reader that needs them in the new base before the settings' part has
 * written them. An amount still equal to the copy's is in the old base; one
 * that differs was converted or saved since. The copy is asked before the
 * setting itself, so a request that meets the end of the part between the two
 * reads the converted setting.
 *
 * @param string $name  the setting's name
 * @return array|null  rate, code (the new base's), text (the copy); null when
 *                     the setting is read as it is
 */
function pg_base_move_settings_copy($name)
{
    $move = pg_order_open_move();

    if (!pg_base_move_part_open($move, 'settings') || !defined('BASE_CURRENCY_CODE') || (pg_order_currency_code(BASE_CURRENCY_CODE) !== $move['new'])) {
        return null;
    }

    $copy = pg_config_text('base_currency_move_settings_' . $name);

    return ($copy === '') ? null : array('rate' => (string) $move['rate'], 'code' => (string) $move['new'], 'text' => $copy);
}

/**
 * The rate by which one amount kept in a setting is still in the old base, ''
 * when it is read as it is (pg_base_move_settings_copy()).
 *
 * @param string $name  a config_text name that holds nothing but the amount
 * @return string
 */
function pg_base_move_settings_rate($name)
{
    $copy = pg_base_move_settings_copy($name);

    return (($copy !== null) && ($copy['text'] === pg_config_text($name))) ? $copy['rate'] : '';
}
