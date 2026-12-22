<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The address filters of the log screens (Performance Log, Firewall Log,
 * Sends): the rolling periods, the check of each filter against its choices,
 * and the screen's address without the default values. A screen gives its own
 * filter names, choices and defaults, so its address keeps its names. The
 * selects themselves are pg_filter_select()'s. Every function here is pure.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * The rolling periods a log screen offers, counted back from now.
 *
 * @param array $days the periods offered, of 1, 7, 30 and 90 days
 * @return array days => label
 */
function pg_log_periods(array $days = array(1, 7, 30))
{
    $labels = array(
        1  => lang('Last 24 hours'),
        7  => lang('Last 7 days'),
        30 => lang('Last 30 days'),
        90 => lang('Last 90 days'),
    );

    return array_intersect_key($labels, array_flip($days));
}

/**
 * The filters, each checked against its choices: a value that is not one of
 * them, or not one value (?range[]=x), counts as not given.
 *
 * @param array $input    the address's values or a list's parameters
 * @param array $choices  filter => array(value => label)
 * @param array $defaults filter => the value of one not given ('' when absent)
 * @return array filter => value, a string, in the order of $choices
 */
function pg_log_filters_checked(array $input, array $choices, array $defaults)
{
    $filters = array();

    foreach ($choices as $key => $options) {
        $value = (isset($input[$key]) && is_scalar($input[$key])) ? (string) $input[$key] : '';
        $default = isset($defaults[$key]) ? (string) $defaults[$key] : '';

        $filters[$key] = isset($options[$value]) ? $value : $default;
    }

    return $filters;
}

/**
 * The filters that differ from their defaults, in the order of $defaults. A
 * missing or empty value counts as the default; a key $defaults does not name
 * is left out.
 *
 * @param array $filters  filter => value
 * @param array $defaults filter => default value
 * @return array filter => value, a string
 */
function pg_log_filters_set(array $filters, array $defaults)
{
    $set = array();

    foreach ($defaults as $key => $default) {
        $value = (isset($filters[$key]) && is_scalar($filters[$key])) ? (string) $filters[$key] : '';

        if (($value !== '') && ($value !== (string) $default)) {
            $set[$key] = $value;
        }
    }

    return $set;
}

/**
 * The screen's address with the filters that differ from their defaults, so
 * a form that posts to it and a redirect after the post land on the same view.
 *
 * @param string $file     the screen's file, relative to the software directory
 * @param array  $filters  filter => value
 * @param array  $defaults filter => default value
 * @return string
 */
function pg_log_filters_url($file, array $filters, array $defaults)
{
    $set = pg_log_filters_set($filters, $defaults);

    return $file . ($set ? '?' . http_build_query($set, '', '&', PHP_QUERY_RFC3986) : '');
}

/**
 * The filters a GET form carries along as hidden fields, without the one its
 * own field sets.
 *
 * @param array  $filters  filter => value
 * @param array  $defaults filter => default value
 * @param string $own      the filter the form sets itself
 * @return string HTML
 */
function pg_log_filters_hidden(array $filters, array $defaults, $own)
{
    $html = '';

    foreach (pg_log_filters_set($filters, $defaults) as $key => $value) {
        if ($key !== $own) {
            $html .= '<input type="hidden" name="' . h($key) . '" value="' . h($value) . '">';
        }
    }

    return $html;
}
