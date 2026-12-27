<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The values an Order Report's saved filters hold, as the person who opens
 * the report may see them, and what a save keeps of them. The form names the
 * saved filter a shown value stands for in its hidden field filter_<n>_kept.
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
 * A filter's value as the person may see it: a card number by
 * pg_card_number_for_user(), any other field's as it is. That function takes
 * a leading asterisk for a masked number, so what follows the asterisks is
 * asked about on its own. Pure.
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

    if ($field !== 'card_number') {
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
 * Pure.
 *
 * @param array $saved  the report's own filters before the save: id, field, value
 * @param mixed $kept   the posted filter_<n>_kept
 * @param mixed $field  the posted field
 * @param mixed $posted the posted value
 * @return string
 */
function pg_order_report_filter_value_kept(array $saved, $kept, $field, $posted): string
{
    $posted = (string) $posted;
    $value = $posted;

    if (((int) $kept < 1) || ($field !== 'card_number')) {
        return $posted;
    }

    foreach ($saved as $filter) {
        if (($filter['field'] !== 'card_number') || (trim(pg_order_report_filter_value_shown('card_number', $filter['value'], null)) !== trim($posted))) {
            continue;
        }

        if ((int) $filter['id'] === (int) $kept) {
            return (string) $filter['value'];
        }

        if ($value === $posted) {
            $value = (string) $filter['value'];
        }
    }

    return $value;
}
