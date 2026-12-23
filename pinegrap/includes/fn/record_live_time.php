<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Records whose planned moment has come. A list or a record page can hold
 * its records to a date field compared with now ("publish date is at most
 * the current date and time", an end date the other way round). Such a
 * record goes on the site, or comes off it, without anybody saving
 * anything, while the page cache keeps the pages drawn before that moment
 * for its lifetime and sitemap.xml its copy for an hour. The general job
 * (job.php) looks on every tick whether a value of such a field was passed
 * since its last look, and makes every kept page old when one was.
 *
 * Loaded on demand (job.php, the tests).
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
 * The fields a list of filters compares by size with now, by the lower-case
 * name the filters compare: 'now' against the current date and time, 'day'
 * against the current date. A filter with a fixed value reads no clock. Pure.
 *
 * @param array $filters the widget's `filters` (pg_sw_form_list_filter_sql())
 * @return array array('now' => name => true, 'day' => name => true)
 */
function pg_record_live_fields($filters)
{
    $out = array('now' => array(), 'day' => array());
    $kinds = array('current date and time' => 'now', 'current date' => 'day');
    $sizes = array('is less than', 'is less than or equal to', 'is greater than', 'is greater than or equal to');

    foreach ((array) $filters as $filter) {
        if (!is_array($filter)) {
            continue;
        }

        $field = is_scalar($filter['field'] ?? null) ? mb_strtolower(trim((string) $filter['field']), 'UTF-8') : '';
        $value = is_scalar($filter['value'] ?? null) ? (string) $filter['value'] : '';
        $dynamic = is_scalar($filter['dynamic_value'] ?? null) ? (string) $filter['dynamic_value'] : '';

        if (($field !== '') && ($value === '') && isset($kinds[$dynamic]) && in_array((string) ($filter['operator'] ?? ''), $sizes, true)) {
            $out[$kinds[$dynamic]][$field] = true;
        }
    }

    return $out;
}

/**
 * The ids of the form fields the site's lists and record pages compare with
 * now: those of the designer's widgets and of the classic list pages.
 *
 * @return array array('now' => field id => true, 'day' => field id => true)
 */
function pg_record_live_field_ids()
{
    $out = array('now' => array(), 'day' => array());

    foreach ((array) db_items(
        "SELECT system_region_config FROM shared_components
         WHERE system_region_config LIKE '%\"current date%'") as $row) {
        $cfg = json_decode((string) $row['system_region_config'], true);
        $fields = pg_record_live_fields(is_array($cfg) ? ($cfg['filters'] ?? array()) : array());

        if (!$fields['now'] && !$fields['day']) {
            continue;
        }

        $form_fields = pg_sw_filter_form_fields(pg_sw_form_widget_form_page_id($cfg));

        foreach ($fields as $kind => $names) {
            foreach (array_keys($names) as $name) {
                if (isset($form_fields[$name]) && in_array((string) $form_fields[$name]['type'], array('date', 'date and time'), true)) {
                    $out[$kind][(int) $form_fields[$name]['id']] = true;
                }
            }
        }
    }

    foreach ((array) db_items(
        "SELECT DISTINCT form_field_id, dynamic_value FROM form_list_view_filters
         WHERE form_field_id > 0 AND value = '' AND dynamic_value IN ('current date', 'current date and time')") as $row) {
        $out[((string) $row['dynamic_value'] === 'current date') ? 'day' : 'now'][(int) $row['form_field_id']] = true;
    }

    return $out;
}

/**
 * The stretches of stored values passed between two looks, as the filters
 * compare them (get_dynamic_value(), stored text against 'Y-m-d H:i:s' or
 * 'Y-m-d'): a value after `after` and up to `to`. None for the day while
 * both looks fall on one. Pure.
 *
 * @param int $from the last look
 * @param int $now
 * @return array kind => array(after, to)
 */
function pg_record_live_spans($from, $now)
{
    $from = (int) $from;
    $now = (int) $now;
    $out = array();

    if ($from >= $now) {
        return $out;
    }

    $out['now'] = array(date('Y-m-d H:i:s', $from), date('Y-m-d H:i:s', $now));

    if (date('Y-m-d', $from) !== date('Y-m-d', $now)) {
        $out['day'] = array(date('Y-m-d', $from), date('Y-m-d', $now));
    }

    return $out;
}

/**
 * The general job's look: whether a complete record's planned moment has
 * passed since the last one. The first look, and one after the clock was
 * set back, only remembers the time.
 *
 * @param int|null $now
 * @return bool a record went on the site or came off it
 */
function pg_record_live_run($now = null)
{
    $now = ($now === null) ? time() : (int) $now;
    $from = (int) pg_config_text('record_live_looked');
    $fields = pg_record_live_field_ids();

    if (!$fields['now'] && !$fields['day']) {
        return false;
    }

    $passed = false;

    foreach (($from > 0) ? pg_record_live_spans($from, $now) : array() as $kind => $span) {
        if ($passed || !$fields[$kind]) {
            continue;
        }

        $passed = (bool) db_value(
            "SELECT forms.id FROM form_data
             INNER JOIN forms ON forms.id = form_data.form_id
             WHERE form_data.form_field_id IN (" . implode(',', array_map('intval', array_keys($fields[$kind]))) . ")
               AND form_data.data > '" . e($span[0]) . "' AND form_data.data <= '" . e($span[1]) . "'
               AND forms.complete = 1
             LIMIT 1");
    }

    // Kept pages first: a run cut off in between looks at the same stretch
    // again rather than missing it.
    if ($passed) {
        pg_page_cache_bump();
    }

    pg_config_text_save('record_live_looked', (string) $now);

    return $passed;
}
