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
 * Also when a record went on the site by such a field: the date its share
 * card, structured data and sitemap line name.
 *
 * Loaded on demand (job.php, get_page_content.php, get_sitemap_info.php, the
 * tests).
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
 * both looks fall on one. The day of the last look is among the days passed:
 * a record whose last day it was ("is greater than or equal to") comes off
 * only when that day has ended. Pure.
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
        $out['day'] = array(date('Y-m-d', mktime(12, 0, 0, (int) date('n', $from), (int) date('j', $from) - 1, (int) date('Y', $from))), date('Y-m-d', $now));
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

/**
 * When a record went on the site: the Fediverse posts' own rule
 * (pg_ap_record_published(): when it was sent, or the later moment its
 * record page first shows it), its module loaded for a record that is held
 * back by a date only.
 *
 * @param int    $submitted forms.submitted_timestamp
 * @param string $value     the date field's value, '' for none
 * @param array  $filters   the record page's filters
 * @return int
 */
function pg_record_published($submitted, $value, $filters)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');

    return pg_ap_record_published($submitted, $value, $filters);
}

/**
 * The id of the date field pg_record_published() reads for a form's records,
 * 0 when the filters hold them back by none or by several.
 *
 * @param int   $form_page_id
 * @param array $filters the record page's filters
 * @return int
 */
function pg_record_published_field_id($form_page_id, $filters)
{
    if (!$filters) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_records.php');

    return ws_flow_records_live_field_id((int) $form_page_id, ws_flow_records_live_field($filters));
}

/**
 * When a record went on the site (pg_record_published()), its date field read.
 *
 * @param int   $form_id      the record (forms.id)
 * @param int   $form_page_id its form (forms.page_id)
 * @param int   $submitted    forms.submitted_timestamp
 * @param array $filters      the record page's filters
 * @return int
 */
function pg_record_published_at($form_id, $form_page_id, $submitted, $filters)
{
    $field_id = pg_record_published_field_id($form_page_id, $filters);

    if ($field_id <= 0) {
        return (int) $submitted;
    }

    return pg_record_published(
        $submitted,
        (string) db_value("SELECT data FROM form_data WHERE form_id = '" . (int) $form_id . "' AND form_field_id = '" . $field_id . "' LIMIT 1"),
        $filters);
}

/**
 * The change date told beside a publication date: never before it. A post
 * written ahead was last saved before it went live. A date not known (0)
 * stays unknown. Pure.
 *
 * @param int $modified
 * @param int $published
 * @return int
 */
function pg_record_modified_after($modified, $published)
{
    return ((int) $modified > 0) ? max((int) $modified, (int) $published) : (int) $modified;
}
