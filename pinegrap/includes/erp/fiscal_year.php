<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the fiscal year: the day and month it starts on, as the firm sets it,
 * and every question about a year: which one a date is in, its first and last
 * day, its name.
 *
 * A start is one number, month times 100 plus day: 101 is 1 January, 401 is
 * 1 April, 406 is 6 April. A fiscal year is known by the calendar year it
 * starts in. Everything but the reader and the save is pure and takes the
 * start as an argument.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

// 1 January: the start of a firm that has set none.
define('ERP_FISCAL_YEAR_DEFAULT', 101);

/**
 * Whether the day can be kept: its table came with an upgrade.
 *
 * @return bool
 */
function erp_fiscal_year_ready()
{
    return pg_schema_has('config_text');
}

/**
 * The most days a month has in every year: 28 for February. Pure.
 *
 * @param int $month 1-12
 * @return int 0 for no month
 */
function erp_fiscal_year_month_days($month)
{
    $days = array(1 => 31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31);

    return isset($days[(int) $month]) ? $days[(int) $month] : 0;
}

/**
 * A start as it is stored, read without trusting it: whatever is not a day
 * every year has reads as 1 January. Pure.
 *
 * @param mixed $stored
 * @return int month times 100 plus day
 */
function erp_fiscal_year_start_read($stored)
{
    $stored = is_scalar($stored) ? (string) $stored : '';

    if (!preg_match('/^[0-9]{3,4}$/D', $stored)) {
        return ERP_FISCAL_YEAR_DEFAULT;
    }

    $start = (int) $stored;
    $day = $start % 100;

    return (($day >= 1) && ($day <= erp_fiscal_year_month_days(intdiv($start, 100)))) ? $start : ERP_FISCAL_YEAR_DEFAULT;
}

/**
 * The day and the month picked in the settings, checked. Pure.
 *
 * @param mixed $day
 * @param mixed $month
 * @return array ['start' => int, 0 when refused, 'field' => string, 'error' => string]
 */
function erp_fiscal_year_start_check($day, $month)
{
    $number = function ($value) {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return preg_match('/^[0-9]{1,2}$/D', $value) ? (int) $value : 0;
    };
    $day = $number($day);
    $month = $number($month);
    $days = erp_fiscal_year_month_days($month);

    if ($days === 0) {
        return array('start' => 0, 'field' => 'erp_fiscal_year_month', 'error' => lang('Pick the day and the month the fiscal year starts on.'));
    }

    if (($day < 1) || ($day > 31)) {
        return array('start' => 0, 'field' => 'erp_fiscal_year_day', 'error' => lang('Pick the day and the month the fiscal year starts on.'));
    }

    if (($month === 2) && ($day === 29)) {
        return array('start' => 0, 'field' => 'erp_fiscal_year_day', 'error' => lang('A fiscal year cannot start on 29 February, which only a leap year has. Pick 28 February or 1 March.'));
    }

    if ($day > $days) {
        return array('start' => 0, 'field' => 'erp_fiscal_year_day', 'error' => lang('The month picked for the start of the fiscal year does not have that day.'));
    }

    return array('start' => ($month * 100) + $day, 'field' => '', 'error' => '');
}

/**
 * The day the firm's fiscal year starts on; 1 January when none is set. Read
 * once a request; the save hands over the one it has just written.
 *
 * @param int|null $set Internal: the start just saved
 * @return int month times 100 plus day
 */
function erp_fiscal_year_start($set = null)
{
    static $start = null;

    if ($set !== null) {
        $start = erp_fiscal_year_start_read($set);
    }

    if ($start === null) {
        $start = erp_fiscal_year_start_read(pg_config_text('erp_fiscal_year_start'));
    }

    return $start;
}

/**
 * A start in words, as the reader's language writes it: "1. April",
 * "1 de abril", "1 Nisan". The month comes first only on a site with that
 * date order and in a language that writes it so ("April 1"): "abril 1" is
 * no date in Spanish.
 *
 * @param int         $start
 * @param string|null $date_format 'day_month' or 'month_day'; DATE_FORMAT when null
 * @param string|null $language    the language whose punctuation is written; the active one when null
 * @return string plain text
 */
function erp_fiscal_year_start_text($start, $date_format = null, $language = null)
{
    $start = erp_fiscal_year_start_read($start);
    $time = gmmktime(0, 0, 0, intdiv($start, 100), $start % 100, 2001);

    if ($language === null) {
        $language = lang(array('info' => true));
    }

    if ((pg_software_language_catalog()[(string) $language]['date_format'] ?? 'month_day') === 'day_month') {
        $date_format = 'day_month';
    }

    $pattern = preg_replace('/^l,? /', '', pg_date_pattern('long', $date_format, false, $language));

    return strtr(gmdate($pattern, $time), array(gmdate('F', $time) => get_month_name_from_number(gmdate('m', $time))));
}

/**
 * Keeps the day the fiscal year starts on. The rest of the request reads the
 * new one; a change is written to the site log with the old and the new day.
 * The day it already is writes nothing.
 *
 * @param mixed $day
 * @param mixed $month
 * @return array ['success' => bool, 'field' => string, 'error' => string]
 */
function erp_fiscal_year_start_save($day, $month)
{
    if (!erp_fiscal_year_ready()) {
        return array('success' => false, 'field' => 'erp_fiscal_year_day', 'error' => lang('The settings could not be saved.'));
    }

    $check = erp_fiscal_year_start_check($day, $month);

    if ($check['error'] !== '') {
        return array('success' => false, 'field' => $check['field'], 'error' => $check['error']);
    }

    $before = erp_fiscal_year_start();

    if ($check['start'] === $before) {
        return array('success' => true, 'field' => '', 'error' => '');
    }

    if (!pg_config_text_save('erp_fiscal_year_start', (string) $check['start'])) {
        return array('success' => false, 'field' => 'erp_fiscal_year_day', 'error' => lang('The settings could not be saved.'));
    }

    erp_fiscal_year_start($check['start']);

    log_activity(pg_log_lang(array(
        'string' => 'ERP fiscal year starts on {var:1} (was {var:2}).',
        'vars' => array(erp_fiscal_year_start_text($check['start']), erp_fiscal_year_start_text($before)),
    )));

    return array('success' => true, 'field' => '', 'error' => '');
}

/**
 * The fiscal year that starts in a calendar year. The one before and the one
 * after are those of $year - 1 and $year + 1. Pure.
 *
 * @param int $year  the calendar year it starts in
 * @param int $start month times 100 plus day
 * @return array ['year' => int, 'first' => Y-m-d, 'last' => Y-m-d, 'name' => string]
 */
function erp_fiscal_year($year, $start)
{
    $year = (int) $year;
    $start = erp_fiscal_year_start_read($start);
    $month = intdiv($start, 100);
    $day = $start % 100;

    return array(
        'year' => $year,
        'first' => sprintf('%04d-%02d-%02d', $year, $month, $day),
        // The day before the next one starts, 29 February of a leap year included.
        'last' => gmdate('Y-m-d', gmmktime(0, 0, 0, $month, $day - 1, $year + 1)),
        'name' => ($start === ERP_FISCAL_YEAR_DEFAULT) ? (string) $year : sprintf('%d-%02d', $year, ($year + 1) % 100),
    );
}

/**
 * The fiscal year a date is in. Pure.
 *
 * @param string $date  Y-m-d
 * @param int    $start month times 100 plus day
 * @return array|null erp_fiscal_year(), null when the date is not one
 */
function erp_fiscal_year_of($date, $start)
{
    if (!is_string($date) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
        || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
        return null;
    }

    $start = erp_fiscal_year_start_read($start);
    $year = (int) $parts[1];

    if ((((int) $parts[2] * 100) + (int) $parts[3]) < $start) {
        $year--;
    }

    return erp_fiscal_year($year, $start);
}

/**
 * A fiscal year as an address and a year list write it: "2026" for one that
 * starts on 1 January, else its first day, "2026-04-06". The value alone says
 * which twelve months it means, so an address kept while the setting changed
 * does not come to mean others. Pure.
 *
 * @param array $year erp_fiscal_year()
 * @return string
 */
function erp_fiscal_year_key($year)
{
    return (substr($year['first'], 5) === '01-01') ? substr($year['first'], 0, 4) : $year['first'];
}

/**
 * The fiscal year a value of erp_fiscal_year_key() means. Pure.
 *
 * @param mixed $key
 * @return array|null erp_fiscal_year() with 'start' (month times 100 plus day), null when it is none
 */
function erp_fiscal_year_of_key($key)
{
    if (!is_string($key) || !preg_match('/^(\d{4})(?:-(\d{2})-(\d{2}))?$/D', $key, $parts)) {
        return null;
    }

    $start = isset($parts[2]) ? ((int) $parts[2] * 100) + (int) $parts[3] : ERP_FISCAL_YEAR_DEFAULT;

    if (erp_fiscal_year_start_read($start) !== $start) {
        return null;
    }

    return erp_fiscal_year((int) $parts[1], $start) + array('start' => $start);
}
