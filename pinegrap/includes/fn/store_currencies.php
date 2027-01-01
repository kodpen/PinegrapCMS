<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Currencies: the one write path the currency screens (add_currency.php,
 * edit_currency.php), the rate refresh (update_exchange_rates.php, the
 * button and the scheduled job) and the external API (POST
 * /store/currencies, POST /store/currencies/rates) share, so a currency
 * written from any of them gets the same single base and the same
 * currency.* events.
 *
 * The values are the ones the form helpers check (includes/forms/
 * currency_form.php): the caller checks them first; nothing here checks who
 * is asking either: the screens gate on validate_ecommerce_access(), the API
 * on the store:write scope.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The scale of currencies.exchange_rate (DECIMAL(18,8)), the scale of
// currency_rates.rate and orders.charged_rate too: a strong currency on a
// store whose base is a weak one (EUR on a VND store, 0.0000363) keeps its
// figures instead of being rounded to 0.00004.
if (!defined('PG_STORE_CURRENCY_RATE_DECIMALS')) {
    define('PG_STORE_CURRENCY_RATE_DECIMALS', 8);
}

// The largest rate a currency is saved with. The column holds ten whole
// digits; its very top (9999999999.99999999) is not a float, it reads as
// 1e10 and would overflow the column, so the limit is the largest whole one.
if (!defined('PG_STORE_CURRENCY_RATE_MAX')) {
    define('PG_STORE_CURRENCY_RATE_MAX', 9999999999);
}

/**
 * A rate as currencies.exchange_rate keeps it: eight decimals, a dot, no
 * grouping and never the exponent form a float cast gives (6.0E-5). Not
 * checked: see pg_store_currency_rate_storable(). Pure.
 *
 * @param mixed $rate
 * @return string
 */
function pg_store_currency_rate_text($rate)
{
    return number_format(round((float) $rate, PG_STORE_CURRENCY_RATE_DECIMALS), PG_STORE_CURRENCY_RATE_DECIMALS, '.', '');
}

/**
 * The decimals a stored rate is written with on screen (the currency list,
 * the dashboard card): five as ever, or up to the column's eight when the
 * figures past the fifth are not zeros, so 0.92 reads 0,92000 and EUR on a
 * VND store 0,0000363. Pure.
 *
 * @param mixed $rate
 * @return int
 */
function pg_store_currency_rate_shown_decimals($rate)
{
    $text = rtrim(pg_store_currency_rate_text($rate), '0');
    $dot = strpos($text, '.');
    $decimals = ($dot === false) ? 0 : strlen($text) - $dot - 1;

    return max(5, min(PG_STORE_CURRENCY_RATE_DECIMALS, $decimals));
}

/**
 * Whether the switch "Keep my rate" has its column yet: the files of an
 * update may be on a site before its database is.
 *
 * @return bool
 */
function pg_store_currency_keep_rate_ready()
{
    return pg_schema_has('currencies', 'keep_rate');
}

/**
 * Whether the rate update leaves a currency's rate alone. Never the base's,
 * which is always 1. Pure.
 *
 * @param array $currency a currencies row (base, keep_rate when there is one)
 * @return bool
 */
function pg_store_currency_rate_kept($currency)
{
    return ((int) ($currency['base'] ?? 0) !== 1) && ((int) ($currency['keep_rate'] ?? 0) === 1);
}

/**
 * The currencies whose rate the update leaves alone, as they stand now.
 *
 * @return array code => rate; empty before the column is there
 */
function pg_store_currency_rates_kept()
{
    if (!pg_store_currency_keep_rate_ready()) {
        return array();
    }

    $kept = array();

    foreach ((array) db_items("SELECT code, base, exchange_rate, keep_rate FROM currencies WHERE keep_rate = 1") as $row) {
        if (pg_store_currency_rate_kept($row)) {
            $kept[strtoupper(trim((string) $row['code']))] = (string) $row['exchange_rate'];
        }
    }

    return $kept;
}

/**
 * The values of a save with keep_rate as it is written: left out when the
 * caller did not send it (the switch stays) or the column is not there yet;
 * 0 for the base, whose rate is always 1. Pure.
 *
 * @param array $values as pg_store_currency_save() takes them
 * @param bool  $ready  pg_store_currency_keep_rate_ready()
 * @return array
 */
function pg_store_currency_keep_values($values, $ready)
{
    if (!$ready) {
        unset($values['keep_rate']);
    } elseif ((int) $values['base'] === 1) {
        $values['keep_rate'] = 0;
    } elseif (array_key_exists('keep_rate', $values)) {
        $values['keep_rate'] = ((int) $values['keep_rate'] === 1) ? 1 : 0;
    }

    return $values;
}

/**
 * Makes sure the dated history holds a kept rate as one set by hand, for the
 * documents and prices that read it: a rate kept as the feed gave it, or
 * rebased on another base, is not there under today's base yet. The day of
 * that row is the day the rate is of.
 *
 * @param string $code
 * @param string $rate  units of the currency per base unit
 * @param bool   $today whether the rate was said to be today's: a row of an
 *                      earlier day does not do then
 * @return bool whether the rate the history gives moved
 */
function pg_store_currency_kept_rate_dated($code, $rate, $today = false)
{
    // The history keeps eight decimals; a rate it would keep as 0 is none.
    $dated = ((float) $rate > 0) ? number_format(1 / (float) $rate, 8, '.', '') : '0';

    if (((float) $dated <= 0) || !pg_currency_rates_table_exists()) {
        return false;
    }

    $now = pg_currency_rate($code, date('Y-m-d'), (string) BASE_CURRENCY_CODE);
    $same = $now && (number_format((float) $now['rate'], 8, '.', '') === $dated);

    if (!$same || ((string) $now['source'] !== 'store') || ($today && ((string) $now['rate_date'] !== date('Y-m-d')))) {
        pg_currency_rate_store(date('Y-m-d'), (string) BASE_CURRENCY_CODE, $code, $dated, 'store');
    }

    return !$same;
}

/**
 * The day the rate of a currency is of, as the documents read it: that of
 * the newest rate in the dated history.
 *
 * @param string $code
 * @return string Y-m-d, '' when none is recorded
 */
function pg_store_currency_rate_day($code)
{
    $dated = pg_currency_rates_table_exists() ? pg_currency_rate((string) $code, date('Y-m-d')) : false;

    return $dated ? (string) $dated['rate_date'] : '';
}

/**
 * What a save that made the rate today's says. Pure but for lang().
 *
 * @param string $code
 * @param string $day Y-m-d
 * @return string plain text
 */
function pg_store_currency_rate_day_note($code, $day)
{
    return lang(array(
        'string' => 'The rate of {var:1} now counts as the rate of {var:2}.',
        'vars' => array(strtoupper(trim((string) $code)), prepare_form_data_for_output((string) $day, 'date', false)),
    ));
}

/**
 * Creates (id 0) or updates a currency. A currency made the base takes the
 * switch off every other one: prices are kept in one base currency.
 * Announces currency.created or currency.updated.
 *
 * An update leaves out the columns named in $kept (exchange_rate, base):
 * a caller that did not change them keeps a rate refresh, or another
 * currency made the base, that landed after it read the row.
 *
 * @param int   $currency_id 0 to create
 * @param array $values      name, code, symbol (as stored: HTML the pages
 *                           print), exchange_rate (eight decimals, 1 for the
 *                           base), base (0/1), checked by the caller;
 *                           keep_rate (0/1) when the switch changes, the
 *                           stored one stays without it; rate_today (1)
 *                           when the caller was told the rate itself, so
 *                           that an unmoved one counts as today's too
 * @param int   $user_id
 * @param array $kept        update only: columns not written
 * @param string $answer     what a change of the base was answered with
 *                           (pg_base_move_save(), which calls this)
 * @return int the currency's id, 0 when a query failed, a move to another
 *             base currency is under way (pg_base_move_save_refusal()) or a
 *             change of the base that is asked about has no answer
 */
function pg_store_currency_save($currency_id, $values, $user_id, $kept = array(), $answer = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_door.php');

    $currency_id = (int) $currency_id;
    $base = ((int) $values['base'] === 1) ? 1 : 0;
    $keep_ready = pg_store_currency_keep_rate_ready();
    $values = pg_store_currency_keep_values($values, $keep_ready);
    $kept = ($currency_id > 0) ? (array) $kept : array();
    $makes_base = ($base === 1) && !in_array('base', $kept, true);

    // Asked by pg_base_move_save() first, for the message; again here, as
    // nothing writes the base past them.
    if ((pg_base_move_save_refusal($currency_id, $values, $kept) !== '') || pg_base_move_unanswered($currency_id, $values, $kept, $answer)) {
        return 0;
    }

    // The base and the rates change together or not at all.
    if ($makes_base && !db_q("START TRANSACTION")) {
        return 0;
    }

    $fail = function () use ($makes_base) {
        if ($makes_base) {
            db_q("ROLLBACK");
        }

        return 0;
    };

    $before = ($currency_id > 0) ? db_item("SELECT code, exchange_rate, base" . ($keep_ready ? ", keep_rate" : "") . " FROM currencies WHERE id = '" . $currency_id . "'") : null;

    // The rates before the write: a currency made the base rebases them
    // from its old rate.
    $old_rates = array();

    if (($currency_id > 0) && $makes_base) {
        $result = db_q("SELECT id, exchange_rate, base FROM currencies FOR UPDATE");

        if (!($result instanceof mysqli_result)) {
            return $fail();
        }

        while ($old = mysqli_fetch_assoc($result)) {
            $old_rates[(int) $old['id']] = (string) $old['exchange_rate'];

            if (((int) $old['id'] === $currency_id) && ((int) $old['base'] === 1)) {
                $old_rates = array();
                break;
            }
        }

        // A move converts at the rate it was opened with.
        if (($answer === 'move') && ($old_rates !== array()) && (pg_store_currency_rate_text($old_rates[$currency_id] ?? 0) !== (string) (pg_base_move_decode((string) pg_base_move_read())['rate'] ?? ''))) {
            return $fail();
        }
    }

    if ($currency_id > 0) {
        list($sets, $row) = pg_store_currency_update_sets($values, $kept);
        $row[] = (int) $user_id;
        $row[] = $currency_id;

        $result = db_q("UPDATE currencies SET
                " . implode(",\n                ", $sets) . ",
                last_modified_user_id = ?,
                last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE id = ?", $row);
        $created = false;
    } else {
        $row = array(
            (string) $values['name'],
            $base,
            (string) $values['code'],
            (string) $values['symbol'],
            (string) $values['exchange_rate'],
            (int) $user_id,
            (int) $user_id,
        );

        $keeps = array_key_exists('keep_rate', $values);

        if ($keeps) {
            $row[] = $values['keep_rate'];
        }

        $result = db_q("INSERT INTO currencies (name, base, code, symbol, exchange_rate, created_user_id, created_timestamp, last_modified_user_id, last_modified_timestamp" . ($keeps ? ", keep_rate" : "") . ")
            VALUES (?, ?, ?, ?, ?, ?, UNIX_TIMESTAMP(), ?, UNIX_TIMESTAMP()" . ($keeps ? ", ?" : "") . ")", $row);

        $currency_id = $result ? (int) mysqli_insert_id(db::$con) : 0;
        $created = true;
    }

    if (!$result || ($currency_id <= 0)) {
        return $fail();
    }

    if ($makes_base && !db_q("UPDATE currencies SET base = 0 WHERE (base = 1) AND (id != ?)", array($currency_id))) {
        return $fail();
    }

    $rebased = ($old_rates !== array()) ? pg_store_currency_rebase($currency_id, $old_rates, $user_id) : array();

    if (($rebased === null) || ($makes_base && !db_q("COMMIT"))) {
        return $fail();
    }

    pg_store_currency_rebase_announce($rebased);

    $rate = (string) $values['exchange_rate'];

    // A kept column is announced as it stands now, not as it was read.
    if ($kept) {
        $stored = db_item("SELECT exchange_rate, base FROM currencies WHERE id = '" . $currency_id . "'");

        if ($stored) {
            $rate = (string) $stored['exchange_rate'];
            $base = ((int) $stored['base'] === 1) ? 1 : 0;
        }
    }

    pg_announce($created ? 'currency.created' : 'currency.updated', pg_store_currency_event((string) $values['code'], $currency_id, $rate, $base));

    if (!in_array('exchange_rate', $kept, true) && pg_store_currency_rate_by_hand($before, (string) $values['code'], $rate, $base)) {
        pg_store_currency_rate_by_hand_keep((string) $values['code'], $before ? (string) $before['exchange_rate'] : '', $rate);
    }

    // Said to be today's: recorded for today though it did not move.
    // Switched on: the rate stands from today, also one a feed gave.
    $today = !empty($values['rate_today']) && ($base !== 1) && !in_array('exchange_rate', $kept, true);
    $switched = pg_store_currency_rate_kept(array('base' => $base) + $values) && !pg_store_currency_rate_kept((array) $before);

    if (($today || $switched) && pg_store_currency_kept_rate_dated(strtoupper(trim((string) $values['code'])), $rate, $today)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketplace_pricing_settings.php');
        mp_pricing_requeue_rates(array(strtoupper(trim((string) $values['code']))));
    }

    return $currency_id;
}

/**
 * Whether a saved currency has a rate it did not have before: a new one, one
 * whose rate was changed, or one whose code was. The base has none. Pure.
 *
 * @param array|null $before the row before the save (code, exchange_rate); null for a new currency
 * @param string     $code
 * @param string     $rate
 * @param int        $base
 * @return bool
 */
function pg_store_currency_rate_by_hand($before, $code, $rate, $base)
{
    if (((int) $base === 1) || ((float) $rate <= 0)) {
        return false;
    }

    return !$before
        || (strtoupper(trim((string) $before['code'])) !== strtoupper(trim((string) $code)))
        || (pg_store_currency_rate_text($before['exchange_rate']) !== pg_store_currency_rate_text($rate));
}

/**
 * Lets a rate set by hand count where the shop's own rate is not read: the
 * dated history (documents, orders and prices of a marketplace) gets it as
 * today's, and the supplier feeds priced in the currency are worked out
 * again, as after a refresh.
 *
 * @param string $code
 * @param string $old_rate '' for a new currency
 * @param string $rate     units of the currency per base unit
 * @return void
 */
function pg_store_currency_rate_by_hand_keep($code, $old_rate, $rate)
{
    $code = strtoupper(trim((string) $code));

    if (pg_currency_rates_table_exists()) {
        pg_currency_rate_store(date('Y-m-d'), (string) BASE_CURRENCY_CODE, $code, 1 / (float) $rate, 'store');

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketplace_pricing_settings.php');
        mp_pricing_requeue_rates(array($code));
    }

    if ((float) $old_rate > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/supplier_feed_choice.php');
        pg_supplier_feed_rates_note(array($code => array((float) $old_rate, (float) $rate)));
    }
}

/**
 * Every rate rebased on a new base: each rate divided by the new base's old
 * rate, eight decimals rounded (pg_store_currency_rate_storable()), the new
 * base 1; '' for a rate the column cannot keep. Empty when the new
 * base had no rate above zero to divide by. Pure.
 *
 * @param array $rates       id => stored rate, units per old base unit
 * @param int   $new_base_id
 * @return array id => rate
 */
function pg_store_currency_rebased_rates(array $rates, $new_base_id)
{
    $new_base_id = (int) $new_base_id;
    $divisor = isset($rates[$new_base_id]) ? (float) $rates[$new_base_id] : 0.0;

    if ($divisor <= 0) {
        return array();
    }

    $rebased = array();

    foreach ($rates as $id => $rate) {
        $rebased[(int) $id] = ((int) $id === $new_base_id) ? pg_store_currency_rate_text(1) : pg_store_currency_rate_storable((float) $rate / $divisor);
    }

    return $rebased;
}

/**
 * Writes the rates rebased on a new base (pg_store_currency_rebased_rates()).
 * A rate the column cannot keep is left as it was for the next refresh; its
 * code is kept for pg_store_currency_rebase_unwritten(), and it loses the
 * switch "Keep my rate", which would keep the old base's figure for good.
 *
 * @param int   $new_base_id
 * @param array $old_rates id => rate read before the base moved
 * @param int   $user_id
 * @return array|null  the rates that moved, for
 *                     pg_store_currency_rebase_announce(): id => code, old,
 *                     new; null when a query failed
 */
function pg_store_currency_rebase($new_base_id, array $old_rates, $user_id)
{
    $unwritten = array();
    $changed = array();
    $codes = array();
    $result = db_q("SELECT id, code FROM currencies");

    if (!($result instanceof mysqli_result)) {
        return null;
    }

    while ($row = mysqli_fetch_assoc($result)) {
        $codes[(int) $row['id']] = strtoupper((string) $row['code']);
    }

    foreach (pg_store_currency_rebased_rates($old_rates, $new_base_id) as $id => $rate) {
        if (($id === (int) $new_base_id) || !isset($codes[$id])) {
            continue;
        }

        if ($rate === '') {
            $unwritten[] = $codes[$id];

            if (pg_store_currency_keep_rate_ready() && !db_q("UPDATE currencies SET keep_rate = 0 WHERE id = ?", array($id))) {
                return null;
            }

            continue;
        }

        if ($rate === pg_store_currency_rate_text($old_rates[$id])) {
            continue;
        }

        if (!db_q("UPDATE currencies SET
                exchange_rate = ?,
                last_modified_user_id = ?,
                last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE id = ?", array($rate, (int) $user_id, $id))) {
            return null;
        }

        $changed[$id] = array('code' => $codes[$id], 'old' => $old_rates[$id], 'new' => $rate);
    }

    pg_store_currency_rebase_unwritten($unwritten);

    return $changed;
}

/**
 * Announces currency.updated for each rebased rate once the save is final.
 * Supplier feeds priced in a moved currency are worked out again, as after a
 * refresh.
 *
 * @param array $changed  pg_store_currency_rebase()
 * @return void
 */
function pg_store_currency_rebase_announce(array $changed)
{
    $noted = array();

    foreach ($changed as $id => $rate) {
        pg_announce('currency.updated', pg_store_currency_event($rate['code'], $id, $rate['new'], 0));
        $noted[$rate['code']] = array((float) $rate['old'], (float) $rate['new']);
    }

    if ($noted !== array()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/supplier_feed_choice.php');
        pg_supplier_feed_rates_note($noted);
    }
}

/**
 * The codes the last rebase could not write (a rate above
 * PG_STORE_CURRENCY_RATE_MAX or under 0.00000001 on the new base); they keep their rate until the next
 * refresh. Called with a list it stores it.
 *
 * @param array|null $codes
 * @return array
 */
function pg_store_currency_rebase_unwritten($codes = null)
{
    static $unwritten = array();

    if ($codes !== null) {
        $unwritten = array_values((array) $codes);
    }

    return $unwritten;
}

/**
 * What making another currency the base does not do, for the person who does
 * it: the rates are rebased, but no stored amount is converted, so prices,
 * balances and the orders already placed read their old figures in the new
 * currency. '' when the base does not move (the first one of a store, or the
 * base saved again). Pure but for lang().
 *
 * @param string $old_code the base's code before
 * @param string $new_code the code of the currency made the base
 * @return string plain text
 */
function pg_store_currency_base_move_note($old_code, $new_code)
{
    $old_code = strtoupper(trim((string) $old_code));
    $new_code = strtoupper(trim((string) $new_code));

    if (($old_code === '') || ($new_code === '') || ($old_code === $new_code)) {
        return '';
    }

    return lang(array(
        'string' => 'A new base currency converts no amount: product prices, shipping rates, offers, gift card balances and the orders already placed keep their figures and are read in {var:1} instead of {var:2}. Enter the new prices yourself.',
        'vars' => array($new_code, $old_code),
    ));
}

/**
 * The names of the markets priced in a currency, enabled or not: a disabled
 * market keeps its currency and sells in it again once switched on. Pure.
 *
 * @param array  $markets rows with name and currency_code
 * @param string $code
 * @return array
 */
function pg_store_currency_markets_naming(array $markets, $code)
{
    $code = strtoupper(trim((string) $code));
    $names = array();

    foreach ($markets as $market) {
        if (($code !== '') && (strtoupper(trim((string) ($market['currency_code'] ?? ''))) === $code)) {
            $names[] = (string) $market['name'];
        }
    }

    return $names;
}

/**
 * The refusal of deleting ($new_code null) a currency, or changing its code,
 * while markets are priced in it: the market would be left in a currency
 * nobody chose. '' when no market names it or the code stays (case aside).
 * Pure but for lang().
 *
 * @param string      $stored_code
 * @param string|null $new_code null for a delete
 * @param array       $market_names
 * @return string
 */
function pg_store_currency_market_error($stored_code, $new_code, array $market_names)
{
    $stored_code = strtoupper(trim((string) $stored_code));

    if (($market_names === array()) || (($new_code !== null) && (strtoupper(trim((string) $new_code)) === $stored_code))) {
        return '';
    }

    $vars = array(implode(', ', $market_names), $stored_code);

    return ($new_code === null)
        ? lang(array('string' => 'This currency cannot be deleted: the markets {var:1} are priced in {var:2}. On the Markets screen give them another currency, or delete them, first.', 'vars' => $vars))
        : lang(array('string' => 'The code cannot be changed: the markets {var:1} are priced in {var:2}. On the Markets screen give them another currency, or delete them, first.', 'vars' => $vars));
}

/**
 * pg_store_currency_market_error() for a stored currency, the markets read
 * from the database ('' on a site without markets).
 *
 * @param int         $currency_id
 * @param string|null $new_code null for a delete
 * @return string
 */
function pg_store_currency_market_refusal($currency_id, $new_code)
{
    if (!function_exists('pg_markets_ready') || !pg_markets_ready()) {
        return '';
    }

    $stored_code = (string) db_value("SELECT code FROM currencies WHERE id = '" . (int) $currency_id . "'");

    if ($stored_code === '') {
        return '';
    }

    $markets = (array) db_items("SELECT name, currency_code FROM markets ORDER BY sort_order, name, id");

    return pg_store_currency_market_error($stored_code, $new_code, pg_store_currency_markets_naming($markets, $stored_code));
}

/**
 * The SET clauses and their values of a currency update, without the
 * columns in $kept. Pure.
 *
 * @param array $values as pg_store_currency_save() takes them
 * @param array $kept   columns not written (exchange_rate, base)
 * @return array array(clauses, values)
 */
function pg_store_currency_update_sets($values, $kept)
{
    $columns = array(
        'name' => (string) $values['name'],
        'base' => ((int) $values['base'] === 1) ? 1 : 0,
        'code' => (string) $values['code'],
        'symbol' => (string) $values['symbol'],
        'exchange_rate' => (string) $values['exchange_rate'],
    );

    if (array_key_exists('keep_rate', $values)) {
        $columns['keep_rate'] = (int) $values['keep_rate'];
    }

    $sets = array();
    $row = array();

    foreach ($columns as $column => $value) {
        if (!in_array($column, (array) $kept, true)) {
            $sets[] = $column . ' = ?';
            $row[] = $value;
        }
    }

    return array($sets, $row);
}

/**
 * Deletes a currency. The caller refuses the base currency first
 * (pg_currency_form_delete_error()). Orders keep the code they were written
 * with. Announces currency.deleted.
 *
 * @param int $currency_id
 * @return bool false when a query failed, or the shop is moving from or to
 *              the currency (pg_base_move_delete_refusal(), asked by the
 *              callers for the message)
 */
function pg_store_currency_delete($currency_id)
{
    $currency_id = (int) $currency_id;

    if (pg_base_move_delete_refusal($currency_id) !== '') {
        return false;
    }

    $code = (string) db_value("SELECT code FROM currencies WHERE id = '" . $currency_id . "'");

    if (!db_q("DELETE FROM currencies WHERE id = ?", array($currency_id))) {
        return false;
    }

    pg_announce('currency.deleted', array('id' => $currency_id, 'code' => $code));

    return true;
}

/**
 * What a currency.* event carries. Pure.
 *
 * @param string $code
 * @param int    $currency_id
 * @param string $exchange_rate
 * @param int    $base
 * @return array
 */
function pg_store_currency_event($code, $currency_id, $exchange_rate, $base)
{
    return array(
        'id' => (int) $currency_id,
        'code' => (string) $code,
        'exchange_rate' => (float) $exchange_rate,
        'base' => ((int) $base === 1),
    );
}

/**
 * The codes a rate refresh asks the feeds for: the store's currencies and
 * the ERP's document currencies, without the base, the ones whose rate is
 * kept and repeats. Pure.
 *
 * @param array  $store_codes the store's codes, any case
 * @param string $erp_codes   ERP_FX_CURRENCIES, comma separated
 * @param string $base_code
 * @param array  $kept_codes  in capitals
 * @return array
 */
function pg_store_currency_rates_wanted($store_codes, $erp_codes, $base_code, array $kept_codes = array())
{
    $wanted = array();
    $base_code = strtoupper(trim((string) $base_code));

    foreach (array_merge((array) $store_codes, explode(',', (string) $erp_codes)) as $code) {
        $code = strtoupper(trim((string) $code));

        if (($code !== '') && ($code !== $base_code) && !in_array($code, $kept_codes, true)) {
            $wanted[] = $code;
        }
    }

    return array_values(array_unique($wanted));
}

/**
 * A fetched rate as currencies.exchange_rate (DECIMAL(18,8)) keeps it: eight
 * decimals, or '' when the column cannot keep it (not above zero once
 * rounded, or above PG_STORE_CURRENCY_RATE_MAX), the rates the currency
 * screens refuse.
 * Pure.
 *
 * @param mixed $rate units of the currency per base unit
 * @return string
 */
function pg_store_currency_rate_storable($rate)
{
    if (!is_numeric($rate)) {
        return '';
    }

    $stored = pg_store_currency_rate_text($rate);

    if (((float) $stored <= 0) || ((float) $stored > PG_STORE_CURRENCY_RATE_MAX)) {
        return '';
    }

    return $stored;
}

/**
 * Refreshes the exchange rates from the feeds (pg_currency_rates_fetch()):
 * the store's currencies get the new rate, the dated history
 * (currency_rates) gets the reciprocal for the ERP. The base is 1 to itself
 * in both. A store currency whose stored rate moved announces
 * currency.updated. A currency whose rate is kept (keep_rate) is neither
 * asked for nor written.
 *
 * @param int $user_id 0 for the scheduled job
 * @return array wanted (codes asked for), reached (whether a feed answered),
 *               failed (codes no feed answered, a store currency whose
 *               rate the column cannot keep, or a refused one), refused
 *               (codes whose rate is too far from the last one to be right,
 *               pg_currency_rate_plausible()), updated (how many rates
 *               were written), kept (codes left alone)
 */
function pg_store_currency_rates_refresh($user_id)
{
    $base_code = strtoupper((string) BASE_CURRENCY_CODE);
    $today = date('Y-m-d');

    // The store's own list, keyed by code.
    $store_currencies = array();

    foreach ((array) db_items("SELECT id, code, exchange_rate FROM currencies") as $row) {
        $store_currencies[strtoupper(trim((string) $row['code']))] = $row;
    }

    $wanted = pg_store_currency_rates_wanted(array_keys($store_currencies), defined('ERP_FX_CURRENCIES') ? (string) ERP_FX_CURRENCIES : '', $base_code, array_map('strval', array_keys(pg_store_currency_rates_kept())));

    $fetched = pg_currency_rates_fetch($base_code, $wanted);

    // The rates count from the base this request began with: none is written
    // when another currency was made the base meanwhile, or is being made it.
    if (!pg_base_move_lock()) {
        return array('wanted' => $wanted, 'reached' => !empty($fetched), 'failed' => $wanted, 'refused' => array(), 'updated' => 0, 'kept' => array_keys(pg_store_currency_rates_kept()));
    }

    $base_now = strtoupper(trim((string) db_value("SELECT code FROM currencies WHERE base = 1 ORDER BY id LIMIT 1")));

    if (($base_now !== '') && ($base_now !== $base_code)) {
        pg_base_move_lock(false);

        return array('wanted' => $wanted, 'reached' => !empty($fetched), 'failed' => $wanted, 'refused' => array(), 'updated' => 0, 'kept' => array_keys(pg_store_currency_rates_kept()));
    }

    // Read again: another refresh may have written its rates while the feeds
    // answered, and a rate that already stands is not announced once more.
    foreach ((array) db_items("SELECT id, code, exchange_rate FROM currencies") as $row) {
        $code = strtoupper(trim((string) $row['code']));

        if (isset($store_currencies[$code])) {
            $store_currencies[$code] = $row;
        }
    }

    // Read again: a switch may have gone on while the feeds answered.
    $kept = pg_store_currency_rates_kept();
    $wanted = array_values(array_diff($wanted, array_keys($kept)));

    if (isset($store_currencies[$base_code])) {
        db_q("UPDATE currencies SET
                exchange_rate = '1.00000000',
                last_modified_user_id = ?,
                last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE id = ?", array((int) $user_id, (int) $store_currencies[$base_code]['id']));
    }

    $history = pg_currency_rates_table_exists();

    if ($history) {
        pg_currency_rate_store($today, $base_code, $base_code, 1, 'base');
    }

    $failed = array();
    $refused = array();
    $updated = 0;
    $changed = array();
    $dated = array();

    foreach ($kept as $code => $rate) {
        if (pg_store_currency_kept_rate_dated($code, $rate)) {
            $dated[] = $code;
        }
    }

    foreach ($wanted as $code) {
        if (!isset($fetched[$code])) {
            $failed[] = $code;
            continue;
        }

        // Units of the currency per base unit, as the feeds and the store both count.
        $store_rate = pg_store_currency_rate_storable($fetched[$code]['rate']);

        // A rate the store's column cannot keep (it rounds to 0, which drops
        // the currency from the pickers and prices it at 0.00, or it is
        // above the column's top, which would be cut) is not written: the
        // currency keeps its rate and is reported as failed.
        if (isset($store_currencies[$code]) && ($store_rate === '')) {
            $failed[] = $code;
            continue;
        }

        // A decimal point moved or a rate turned upside down would sell the
        // whole shop at a hundredth of its price until somebody saw it: the
        // currency keeps its rate. A currency no feed answered for before
        // has nothing to compare with, whatever rate it was added with.
        $last_fetched = $history ? pg_currency_rate_last_fetched($base_code, $code, $today) : 0.0;

        if (($last_fetched > 0) && !pg_currency_rate_plausible($fetched[$code]['rate'], array($last_fetched, (float) ($store_currencies[$code]['exchange_rate'] ?? 0)))) {
            $failed[] = $code;
            $refused[] = $code;
            continue;
        }

        if (isset($store_currencies[$code])) {
            $currency = $store_currencies[$code];

            db_q("UPDATE currencies SET
                    exchange_rate = ?,
                    last_modified_user_id = ?,
                    last_modified_timestamp = UNIX_TIMESTAMP()
                WHERE id = ?", array($store_rate, (int) $user_id, (int) $currency['id']));

            if ($store_rate !== pg_store_currency_rate_text($currency['exchange_rate'])) {
                pg_announce('currency.updated', pg_store_currency_event($code, (int) $currency['id'], $store_rate, 0));
                $changed[$code] = array((float) $currency['exchange_rate'], (float) $store_rate);
            }
        }

        // The history keeps the reciprocal: base units per unit of the currency,
        // which is what an amount on a document is multiplied by, under the
        // day the feed published it.
        if ($history) {
            $rate_before = pg_currency_rate($code, $today, $base_code);
            $day = pg_currency_rate_refresh_day(pg_currency_rate_feed_day($fetched[$code]['date'] ?? '', $today), pg_currency_rate_hand_day($base_code, $code), $today);

            pg_currency_rate_store($day, $base_code, $code, 1 / (float) $fetched[$code]['rate'], (string) $fetched[$code]['source']);

            if (($rate_before['rate'] ?? 0) !== (pg_currency_rate($code, $today, $base_code)['rate'] ?? 0)) {
                $dated[] = $code;
            }
        }

        $updated++;
    }

    pg_base_move_lock(false);

    // Supplier feeds priced in a changed currency are worked out again by the
    // general job from the buy prices they keep.
    if ($changed !== array()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/supplier_feed_choice.php');
        pg_supplier_feed_rates_note($changed);

        // A kept page holds a market's prices as they were converted when it
        // was made. Neither the scheduled job nor the button (a GET) counts
        // as a request that changes pages.
        pg_page_cache_mark_dirty();
    }

    // The marketplaces convert with the dated rate, of a currency the store
    // itself does not have too.
    if ($dated !== array()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketplace_pricing_settings.php');
        mp_pricing_requeue_rates($dated);
    }

    return array(
        'wanted' => $wanted,
        'reached' => !empty($fetched),
        'failed' => $failed,
        'refused' => $refused,
        'updated' => $updated,
        'kept' => array_keys($kept),
    );
}

/**
 * The Update Exchange Rates run outside its own screen (the API, a change
 * applied in the Workspace): the refresh, its one Site Log line and the
 * scheduled job's mark when rates came, as the button's run leaves them.
 *
 * @param int    $user_id
 * @param string $username whom the log line names
 * @return array as pg_store_currency_rates_refresh() answers
 */
function pg_store_currency_rates_run($user_id, $username)
{
    $refresh = pg_store_currency_rates_refresh((int) $user_id);
    $log_line = pg_exchange_rates_log_line($refresh['updated'], count($refresh['wanted']));

    if ($log_line) {
        log_activity(pg_log_lang($log_line), $username);
    }

    foreach ($refresh['refused'] as $code) {
        log_activity(pg_log_lang(pg_exchange_rates_refused_line($code)), $username);
    }

    if (pg_exchange_rates_run_done($refresh)) {
        pg_cron_ran('update_exchange_rates');
    }

    return $refresh;
}
