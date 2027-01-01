<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Exchange rates: fetching them from the public feeds and keeping a dated
 * history of them.
 *
 * The store has always held one rate per currency (currencies.exchange_rate,
 * units of the foreign currency per base unit) and overwritten it every day.
 * That is enough to show a price in a visitor's currency; it is not enough to
 * book an invoice, which needs the rate of its own issue date months later,
 * and the receipt that closes it the rate of the day the money came in. The
 * currency_rates table holds one row per (day, base, currency), in the
 * direction the ledger multiplies in - base units per unit of the currency -
 * and never loses a day to the next run.
 *
 * Nothing in here knows about a country. The base is whatever the store marks
 * as base, and the feeds are the two the software has always used.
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
 * The visitor's chosen currency row as init.php uses it, or an empty array
 * when it cannot be used: no row, or an exchange rate that is not above
 * zero. Prices are shown as base amount times this rate and a typed donation
 * is divided by it, so a rate of 0 (a currency kept hidden from the pickers
 * with 0, chosen by a direct post to update_currency.php or before its rate
 * was cleared) showed every price as 0.00 and stopped the donation pages on
 * PHP 8. The caller then falls back to the base currency.
 *
 * @param mixed $row currencies row (id, code, symbol, exchange_rate) or false
 * @return array
 */
function pg_visitor_currency_row($row)
{
    if (!is_array($row) || !isset($row['id']) || ((string) $row['id'] === '')) {
        return array();
    }

    if (!isset($row['exchange_rate']) || !is_numeric($row['exchange_rate']) || ((float) $row['exchange_rate'] <= 0)) {
        return array();
    }

    return $row;
}

/**
 * A currency a visitor picked, as update_currency.php keeps it: the row when
 * the site offers the picker ($choice_shown, pg_currency_choice_shown()) and
 * the currency can be used (pg_visitor_currency_row()); otherwise an empty
 * array and nothing is kept. init.php reads neither the pick with markets
 * on nor a currency without a rate, so writing its code on the cart's order
 * and the visitor named a currency nobody was shown.
 *
 * @param mixed $row          currencies row (id, code, exchange_rate) or false
 * @param bool  $choice_shown
 * @return array
 */
function pg_visitor_currency_choice($row, $choice_shown)
{
    return $choice_shown ? pg_visitor_currency_row($row) : array();
}

/**
 * The Site Log line for one Update Exchange Rates run, as lang() properties
 * for pg_log_lang(): how many of the requested rates were written, or that
 * none could be fetched. Null when no currency besides the base was asked
 * for, since nothing was attempted.
 *
 * @param int $updated   Rates written in this run.
 * @param int $requested Currencies a rate was asked for.
 * @return array|null
 */
function pg_exchange_rates_log_line($updated, $requested)
{
    $updated = (int) $updated;
    $requested = (int) $requested;

    if ($requested <= 0) {
        return null;
    }

    if ($updated <= 0) {
        return array(
            'string' => 'Exchange rates were not updated: no rate could be fetched ({var:1} requested)',
            'vars'   => array($requested),
        );
    }

    return array(
        'string' => '{var:1} of {var:2} exchange rates were updated',
        'vars'   => array($updated, $requested),
    );
}

/**
 * Whether a refresh counts as the scheduled job's finished run: not when no
 * feed answered or a rate was refused, so the health screens and the bell
 * tell of rates that stand still once the job's stale_after has passed. A
 * currency the feeds do not know does not hold it back. Pure.
 *
 * @param array $refresh pg_store_currency_rates_refresh(): wanted, reached, refused
 * @return bool
 */
function pg_exchange_rates_run_done($refresh)
{
    return empty($refresh['wanted']) || (!empty($refresh['reached']) && empty($refresh['refused']));
}

/**
 * The Site Log line for a rate the refresh did not take because it is far
 * from the last one (pg_currency_rate_plausible()), as lang() properties for
 * pg_log_lang() and the Currencies screen.
 *
 * @param string $code
 * @return array
 */
function pg_exchange_rates_refused_line($code)
{
    return array(
        'string' => 'The exchange rate received for {var:1} is more than double or less than half of the last one, so it was not used. If it is right, enter it on the currency by hand.',
        'vars'   => array((string) $code),
    );
}

/**
 * In how many seconds the scheduled refresh is due again: an hour when no
 * feed answered, so a feed closed for a moment does not leave the store with
 * yesterday's rates for the whole day; 0 for its usual interval. Pure.
 *
 * @param array $refresh pg_store_currency_rates_refresh(): wanted, reached
 * @return int
 */
function pg_exchange_rates_retry_seconds($refresh)
{
    return (!empty($refresh['wanted']) && empty($refresh['reached'])) ? 3600 : 0;
}

/**
 * The currencies the Frankfurter feed (ECB reference rates) can answer for.
 * BGN is left out: the ECB stopped publishing it when Bulgaria adopted the
 * euro, so HexaRate answers for it.
 *
 * @return array
 */
function pg_currency_rates_frankfurter_codes()
{
    return array('USD', 'EUR', 'GBP', 'CHF', 'JPY', 'AUD', 'CAD', 'SEK', 'NOK', 'DKK',
        'PLN', 'HUF', 'CZK', 'RON', 'ISK', 'NZD', 'SGD', 'HKD', 'KRW', 'CNY',
        'INR', 'BRL', 'MXN', 'ZAR', 'TRY', 'ILS', 'IDR', 'MYR', 'PHP', 'THB');
}

/**
 * The Frankfurter request for the latest rates of some codes against a base.
 *
 * The feed moved to api.frankfurter.dev/v1; the old api.frankfurter.app host
 * answers with a redirect, which the outbound client does not follow.
 *
 * @param string $base_code
 * @param array  $codes
 * @return string
 */
function pg_currency_rates_frankfurter_url($base_code, array $codes)
{
    return 'https://api.frankfurter.dev/v1/latest?from=' . rawurlencode((string) $base_code)
        . '&to=' . implode(',', array_map('rawurlencode', array_values($codes)));
}

/**
 * How long one fetch goes on asking HexaRate, in seconds: it answers one
 * currency a call, and the button's request waits for all of them.
 */
define('PG_CURRENCY_RATES_SECONDS', 40);

/**
 * Fetch a public HTTPS document.
 *
 * Goes through the outbound HTTP client when it is loaded (verified TLS, no
 * redirects, pinned address); otherwise plain cURL with the same verification
 * the update channel insists on. The certificate check is never turned off
 * here: an exchange rate that an attacker can rewrite is a ledger they can
 * rewrite.
 *
 * @param string $url
 * @param bool   $answered out: whether the server answered at all, a refusal
 *                         included
 * @return string|false  Body, or false
 */
function pg_currency_rates_http_get($url, &$answered = false)
{
    if (!function_exists('api_http_request') && defined('PG_INIT_LOADED')
        && is_file(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');
    }

    if (function_exists('api_http_request')) {
        // The default body cap suits an error message; a rate list is a few
        // kilobytes.
        $result = api_http_request('GET', $url, array('timeout' => 10, 'max_body' => 65536, 'agent' => 'rates'));
        $answered = ((int) $result['status'] > 0);

        return (!empty($result['ok']) && ((int) $result['status'] === 200)) ? (string) $result['body'] : false;
    }

    $answer = pg_curl_run('GET', $url, array('timeout' => 10));
    $answered = ((int) $answer['status'] > 0);

    return ($answer['status'] === 200) ? $answer['body'] : false;
}

/**
 * A rate as a feed gives it, 0 for anything that is not a number above zero:
 * cast to float, an array or true reads as 1 and '1,234.5' as 1. Pure.
 *
 * @param mixed $value
 * @return float
 */
function pg_currency_rate_number($value)
{
    $rate = is_numeric($value) ? (float) $value : 0.0;

    return (is_finite($rate) && ($rate > 0)) ? $rate : 0.0;
}

/** A fetched rate this many times above or below the last one is taken for a feed's mistake. */
define('PG_CURRENCY_RATE_MAX_JUMP', 2);

/** Days after which a feed's last rate says nothing about today's. */
define('PG_CURRENCY_RATE_JUMP_DAYS', 30);

/**
 * Whether a fetched rate can be the currency's: within
 * PG_CURRENCY_RATE_MAX_JUMP times one of the rates the shop knows. One of
 * them is enough, so a slip in a rate typed by hand is put right by the next
 * refresh, and a feed's wrong rate by the one typed by hand. With nothing to
 * compare with every rate passes. Pure.
 *
 * @param float $rate  units of the currency per base unit
 * @param array $known the rates to compare with, counted the same way
 * @return bool
 */
function pg_currency_rate_plausible($rate, array $known)
{
    $compared = false;

    foreach ($known as $other) {
        if (((float) $other <= 0) || ((float) $rate <= 0)) {
            continue;
        }

        $compared = true;
        $times = (float) $rate / (float) $other;

        if (($times <= PG_CURRENCY_RATE_MAX_JUMP) && ($times >= 1 / PG_CURRENCY_RATE_MAX_JUMP)) {
            return true;
        }
    }

    return !$compared;
}

/**
 * The last rate a feed gave for a currency, counted as the feeds and the
 * store count it (units per base unit); 0 when none is recorded within
 * PG_CURRENCY_RATE_JUMP_DAYS before today.
 *
 * @param string $base
 * @param string $code
 * @param string $today Y-m-d
 * @return float
 */
function pg_currency_rate_last_fetched($base, $code, $today)
{
    $rate = (float) db_value("SELECT rate FROM currency_rates
        WHERE base_code = '" . escape($base) . "'
          AND currency_code = '" . escape($code) . "'
          AND rate_date <= '" . escape($today) . "'
          AND rate_date >= '" . escape(date('Y-m-d', strtotime($today . ' -' . PG_CURRENCY_RATE_JUMP_DAYS . ' days'))) . "'
          AND source IN ('frankfurter', 'hexarate')
        ORDER BY rate_date DESC
        LIMIT 1");

    return ($rate > 0) ? 1 / $rate : 0.0;
}

/**
 * Today's rates for a list of currencies against a base.
 *
 * Frankfurter first, in one call, for every code it knows; HexaRate one call
 * per code for the rest and for anything Frankfurter left out. The figures
 * come back the way the feeds give them - units of each currency per one unit
 * of the base - because that is what currencies.exchange_rate stores; the
 * history table takes the reciprocal when it stores them.
 *
 * HexaRate is given up for this fetch once two calls in a row got no answer,
 * or after PG_CURRENCY_RATES_SECONDS: with both feeds closed every currency
 * waited its own ten seconds, and a run the server stopped wrote nothing.
 *
 * @param string        $base_code
 * @param array         $codes
 * @param callable|null $clock     microtime(true) unless a test gives one
 * @return array  code => array('rate' => float, 'source' => 'frankfurter'|'hexarate', 'date' => the
 *                feed's publication day, Y-m-d, or '' when it gives none); codes with no answer are absent
 */
function pg_currency_rates_fetch($base_code, array $codes, $clock = null)
{
    $clock = is_callable($clock) ? $clock : function () {
        return microtime(true);
    };
    $started = call_user_func($clock);
    $base_code = strtoupper(trim((string) $base_code));
    $wanted = array();

    foreach ($codes as $code) {
        $code = strtoupper(trim((string) $code));
        if (($code !== '') && ($code !== $base_code) && preg_match('/^[A-Z]{3}$/', $code)) {
            $wanted[$code] = true;
        }
    }

    $rates = array();

    if (empty($wanted) || ($base_code === '')) {
        return $rates;
    }

    $known = pg_currency_rates_frankfurter_codes();

    if (in_array($base_code, $known, true)) {
        $batch = array_values(array_intersect(array_keys($wanted), $known));

        if (!empty($batch)) {
            $body = pg_currency_rates_http_get(pg_currency_rates_frankfurter_url($base_code, $batch));
            $response = ($body !== false) ? json_decode($body, true) : null;

            if (is_array($response) && isset($response['rates']) && is_array($response['rates'])) {
                // The ECB reference day the rates belong to, not the day of the run.
                $published = is_string($response['date'] ?? null) ? $response['date'] : '';

                foreach ($response['rates'] as $code => $rate) {
                    $code = strtoupper((string) $code);
                    $rate = pg_currency_rate_number($rate);
                    if (isset($wanted[$code]) && ($rate > 0)) {
                        $rates[$code] = array('rate' => $rate, 'source' => 'frankfurter', 'date' => $published);
                    }
                }
            }
        }
    }

    $silent = 0;

    foreach (array_keys($wanted) as $code) {
        if (isset($rates[$code])) {
            continue;
        }

        if (($silent >= 2) || ((call_user_func($clock) - $started) >= PG_CURRENCY_RATES_SECONDS)) {
            break;
        }

        $answered = false;
        $body = pg_currency_rates_http_get('https://hexarate.paikama.co/api/rates/latest/' . $base_code . '?target=' . $code, $answered);
        $silent = $answered ? 0 : $silent + 1;
        $response = ($body !== false) ? json_decode($body, true) : null;
        $rate = (is_array($response) && isset($response['data']['mid'])) ? pg_currency_rate_number($response['data']['mid']) : 0.0;

        if ($rate > 0) {
            $rates[$code] = array('rate' => $rate, 'source' => 'hexarate');
        }
    }

    return $rates;
}

/**
 * The history day a fetched rate is kept under: the day the feed published
 * it, never later than today; today when the feed names no valid day.
 *
 * Frankfurter answers with the ECB's last reference day. Kept under the day
 * of the run, a morning or weekend run wrote the day before's rate as
 * today's, and today's real rate, fetched on the next run, as tomorrow's:
 * every document took the rate of the business day before its own.
 *
 * @param mixed  $published  The feed's day, Y-m-d
 * @param string $today      Y-m-d
 * @return string
 */
function pg_currency_rate_feed_day($published, $today)
{
    $published = is_string($published) ? $published : '';

    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $published, $parts)
        || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
        return (string) $today;
    }

    return (strcmp($published, (string) $today) > 0) ? (string) $today : $published;
}

/**
 * The history day a refreshed rate is kept under when somebody set the rate
 * by hand: the feed's day, but today when the hand's day is the same or
 * later. The refresh came after the hand, so its rate is the one in force
 * from today; the day the other rate was in force keeps it. Pure.
 *
 * @param string $feed_day Y-m-d, pg_currency_rate_feed_day()
 * @param string $hand_day Y-m-d, '' when no rate was set by hand
 * @param string $today    Y-m-d
 * @return string
 */
function pg_currency_rate_refresh_day($feed_day, $hand_day, $today)
{
    return (((string) $hand_day !== '') && (strcmp((string) $hand_day, (string) $feed_day) >= 0)) ? (string) $today : (string) $feed_day;
}

/**
 * The last day a rate was set by hand on the currency, '' when none was.
 *
 * @param string $base
 * @param string $code
 * @return string Y-m-d
 */
function pg_currency_rate_hand_day($base, $code)
{
    return (string) db_value("SELECT MAX(rate_date) FROM currency_rates
        WHERE base_code = '" . escape($base) . "'
          AND currency_code = '" . escape($code) . "'
          AND source = 'store'");
}

/**
 * Whether the history table exists yet.
 *
 * The rate job may run on a site whose files were replaced before its upgrade
 * was, and it must still refresh the store's own rates then.
 *
 * @return bool
 */
function pg_currency_rates_table_exists()
{
    return pg_schema_has('currency_rates');
}

/**
 * Keep one day's rate for one currency.
 *
 * The rate stored is base units per one unit of the currency. Running the job
 * twice on a day corrects the row rather than adding a second one.
 *
 * @param string $date    Y-m-d
 * @param string $base    Base currency code
 * @param string $code    Currency code
 * @param float  $rate    Base units per 1 unit of $code
 * @param string $source  Feed name, or 'store' for a rate set by hand on the
 *                        currency (pg_store_currency_rate_by_hand_keep())
 * @return bool
 */
function pg_currency_rate_store($date, $base, $code, $rate, $source = '')
{
    $rate = (float) $rate;
    $base = strtoupper(trim((string) $base));
    $code = strtoupper(trim((string) $code));

    if (($rate <= 0) || ($base === '') || ($code === '') || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date)) {
        return false;
    }

    $value = number_format($rate, 8, '.', '');

    return (db("INSERT INTO currency_rates
            (rate_date, base_code, currency_code, rate, source, fetched_at)
        VALUES (
            '" . escape($date) . "',
            '" . escape($base) . "',
            '" . escape($code) . "',
            '" . $value . "',
            '" . escape(substr((string) $source, 0, 32)) . "',
            '" . time() . "')
        ON DUPLICATE KEY UPDATE
            rate = '" . $value . "',
            source = '" . escape(substr((string) $source, 0, 32)) . "',
            fetched_at = '" . time() . "'") !== false);
}

/**
 * The rate in force on a date.
 *
 * The row for that day when there is one, otherwise the latest earlier day:
 * feeds publish nothing on a weekend or a holiday, and the rate that applies
 * then is the last one published. Nothing later than the date is ever used,
 * so a document keeps the rate of its own day however often the job runs.
 *
 * A shop that moved to another base (base_move.php) keeps its history under
 * the old one: where that has a later day than the new base's own rows, the
 * rate is worked out from it (pg_currency_rate_of_old_base()).
 *
 * @param string      $code  Currency code
 * @param string      $date  Y-m-d
 * @param string|null $base  Base code; the store's base when omitted
 * @return array|false  array('rate' => float, 'rate_date' => 'Y-m-d', 'source' => string), or false when nothing is recorded
 */
function pg_currency_rate($code, $date, $base = null)
{
    $code = strtoupper(trim((string) $code));
    $base = strtoupper(trim((string) (($base === null) ? (defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '') : $base)));

    if (($code === '') || ($base === '')) {
        return false;
    }

    if ($code === $base) {
        return array('rate' => 1.0, 'rate_date' => (string) $date, 'source' => 'base');
    }

    // A day that is not in the calendar has no rate: MySQL 8 ends a query that
    // compares a DATE column with one.
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $date, $parts)
        || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
        return false;
    }

    $row = db_item("SELECT rate, rate_date, source FROM currency_rates
        WHERE base_code = '" . escape($base) . "'
          AND currency_code = '" . escape($code) . "'
          AND rate_date <= '" . escape($date) . "'
        ORDER BY rate_date DESC
        LIMIT 1");
    $row = (is_array($row) && ((float) $row['rate'] > 0)) ? $row : false;

    if (!$row || ((string) $row['rate_date'] !== (string) $date)) {
        $row = pg_currency_rate_later($row, pg_currency_rate_of_old_base($code, $date, $base));
    }

    if (!$row) {
        return false;
    }

    return array('rate' => (float) $row['rate'], 'rate_date' => (string) $row['rate_date'], 'source' => (string) $row['source']);
}

/**
 * Of two rates the one of the later day; the first for the same day. Pure.
 *
 * @param array|false $row    rate, rate_date, source
 * @param array|false $other
 * @return array|false
 */
function pg_currency_rate_later($row, $other)
{
    if (!$row || !$other) {
        return $row ?: $other;
    }

    return ((string) $other['rate_date'] > (string) $row['rate_date']) ? $other : $row;
}

/**
 * A rate to the base the shop moved to, from the rows kept under its old
 * base: both currencies' rates of one day, divided. No row is written.
 *
 * @param string $code
 * @param string $date  Y-m-d, or later than any row
 * @param string $base
 * @return array|false  rate (units of $base for one of $code), rate_date,
 *                      source; false for a base the shop did not move to or
 *                      when no day has both
 */
function pg_currency_rate_of_old_base($code, $date, $base)
{
    $move = pg_base_move_decode(pg_config_text('base_currency_move'));

    if (($move === null) || ($move['new'] !== $base)) {
        return false;
    }

    // One of the old base is worth one of it on every day. Divided here: the
    // database would cut the quotient to a few decimals.
    $old = ($code === $move['old']);
    $row = db_item("SELECT " . ($old ? "1" : "asked.rate") . " AS rate, base.rate AS base_rate, base.rate_date, base.source
        FROM currency_rates AS base" . ($old ? "" : "
        INNER JOIN currency_rates AS asked ON asked.rate_date = base.rate_date AND asked.base_code = base.base_code
            AND asked.currency_code = '" . escape($code) . "' AND asked.rate > 0") . "
        WHERE base.base_code = '" . escape($move['old']) . "'
          AND base.currency_code = '" . escape($base) . "'
          AND base.rate > 0
          AND base.rate_date <= '" . escape($date) . "'
        ORDER BY base.rate_date DESC
        LIMIT 1");

    return is_array($row) ? array('rate' => (float) $row['rate'] / (float) $row['base_rate']) + $row : false;
}

/**
 * The most recent rate recorded for a currency, whatever its date.
 *
 * @param string      $code
 * @param string|null $base
 * @return array|false  As pg_currency_rate()
 */
function pg_currency_rate_latest($code, $base = null)
{
    return pg_currency_rate($code, '9999-12-31', $base);
}
