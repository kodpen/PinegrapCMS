<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The values an Order Report's saved filters hold, as the person who opens
 * the report may see them, and what a save keeps of them: of a card number
 * the last four digits, which are also what the report compares. The form
 * names the saved filter a shown value stands for in its hidden field
 * filter_<n>_kept.
 *
 * Loaded by view_order_report.php (require_once), not by functions.php.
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
 * The last four digits of a card number filter's value. One with four digits
 * or fewer stays as typed, unless $digits_only asks for its digits; one
 * without a digit always does. A digit of any script counts, as the database
 * reads them alike. Pure.
 *
 * @param mixed $value
 * @param bool  $digits_only
 * @return string
 */
function pg_order_report_card_number_last_four($value, $digits_only = false): string
{
    $value = is_scalar($value) ? (string) $value : '';

    // Text that is not UTF-8 keeps its plain characters alone.
    if (preg_match('//u', $value) !== 1) {
        $value = (string) preg_replace('/[^\x00-\x7F]/', '', $value);
    }

    $count = (int) preg_match_all('/\p{Nd}/u', $value, $digits);

    return (($count > 4) || ($digits_only && ($count > 0))) ? implode('', array_slice($digits[0], -4)) : $value;
}

/**
 * Whether an operator compares by size. Pure.
 *
 * @param mixed $operator
 * @return bool
 */
function pg_order_report_size_operator($operator): bool
{
    return is_string($operator) && (preg_match('/^is (less|greater) than( or equal to)?$/iD', trim($operator)) === 1);
}

/**
 * Both sides of a card number filter's comparison: the last four digits, for
 * everybody. An encrypted number has none that SQL can read. A size
 * comparison, which only an older report has, keeps what it is given.
 *
 * @param string $column   the filter's column
 * @param mixed  $operator the filter's operator
 * @param mixed  $value    the value it is compared with
 * @return array the column and the value
 */
function pg_order_report_card_number_operands($column, $operator, $value): array
{
    if (pg_order_report_size_operator($operator)) {
        return array($column, $value);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_card_data.php');

    return array('RIGHT(' . pg_order_card_number_sql(null) . ', 4)', pg_order_report_card_number_last_four($value, true));
}

/**
 * A filter's value as the person may see it: a card number by
 * pg_card_number_for_user(), any other field's as it is, and so is a value
 * of four digits or fewer. That function takes a leading asterisk for a
 * masked number, so what follows the asterisks is asked about on its own.
 * Pure.
 *
 * @param mixed      $field the filter's field
 * @param mixed      $value its value
 * @param array|null $user  Row with 'role' and 'view_card_data'; null reads
 *                          as somebody who may not see card data
 * @return string
 */
function pg_order_report_filter_value_shown($field, $value, $user): string
{
    $value = (string) $value;

    if (($field !== 'card_number') || (pg_order_report_card_number_last_four($value) === $value)) {
        return $value;
    }

    $number = ltrim($value, '* ');

    return substr($value, 0, strlen($value) - strlen($number))
        . pg_card_number_for_user($number, is_array($user) ? $user : array('role' => 3));
}

/**
 * A saved filter as the report's form and its query take it: its value as
 * the person may see it, and 'kept', the saved filter that value stands for,
 * 0 when it is the saved value itself. Pure.
 *
 * @param array      $filter field, value and the filter's other keys
 * @param int|string $id     order_report_filters.id
 * @param array|null $user
 * @return array
 */
function pg_order_report_filter_shown(array $filter, $id, $user): array
{
    $shown = pg_order_report_filter_value_shown($filter['field'], $filter['value'], $user);
    $filter['kept'] = ($shown === (string) $filter['value']) ? 0 : (int) $id;
    $filter['value'] = $shown;

    return $filter;
}

/**
 * The hidden fields of the rows whose value stands for a saved one. The
 * form's script numbers the rows from 1 in the order of the filters. Pure.
 *
 * @param array $filters the filters drawn, first row first
 * @return string HTML
 */
function pg_order_report_filters_kept_html(array $filters): string
{
    $html = '';

    foreach (array_values($filters) as $index => $filter) {
        if (!empty($filter['kept'])) {
            $html .= '<input type="hidden" name="filter_' . ($index + 1) . '_kept" value="' . (int) $filter['kept'] . '">';
        }
    }

    return $html;
}

/**
 * The value a save stores for a posted filter: the saved one while the row
 * still holds what was shown for it, what was typed otherwise. A report saved
 * by somebody else meanwhile has new ids: its filter shown the same stands in.
 * Of a card number no more than its last four digits. Pure.
 *
 * @param array $saved  the report's own filters before the save: id, field, value
 * @param mixed $kept   the posted filter_<n>_kept
 * @param mixed $field  the posted field
 * @param mixed $posted the posted value
 * @return string
 */
function pg_order_report_filter_value_kept(array $saved, $kept, $field, $posted): string
{
    $posted = is_scalar($posted) ? (string) $posted : '';
    $value = $posted;

    if ($field !== 'card_number') {
        return $posted;
    }

    foreach ((is_scalar($kept) && ((int) $kept > 0)) ? $saved : array() as $filter) {
        if (($filter['field'] !== 'card_number') || (trim(pg_order_report_filter_value_shown('card_number', $filter['value'], null)) !== trim($posted))) {
            continue;
        }

        if ((int) $filter['id'] === (int) $kept) {
            $value = (string) $filter['value'];
            break;
        }

        if ($value === $posted) {
            $value = (string) $filter['value'];
        }
    }

    return pg_order_report_card_number_last_four($value);
}
