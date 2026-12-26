<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings › Visitors and privacy › How long we keep data: the list of
 * every keep period set outside the row's own fields, and the Recycle Bin's
 * days, which have their field there.
 *
 * Loaded by the settings pane and its save alone, not with every request.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The Recycle Bin's days as the field takes them. The bins read
// config.recycle_retention_days and take 30 for a 0, so 0 is no "never".
if (!defined('PG_RECYCLE_DAYS_DEFAULT')) {
    define('PG_RECYCLE_DAYS_DEFAULT', 30);
    define('PG_RECYCLE_DAYS_MIN', 1);
    define('PG_RECYCLE_DAYS_MAX', 365);
}

// The days a memory record stays after its expiry date (ws_memory_sweep(),
// which the Workspace loads).
define('PG_PRIVACY_MEMORY_DAYS', 30);

/**
 * The Recycle Bin's days as the bins apply them: the stored figure, 30 when
 * none is set. Pure.
 *
 * @param mixed $stored config.recycle_retention_days
 * @return int
 */
function pg_recycle_days_applied($stored)
{
    return ((int) $stored > 0) ? (int) $stored : PG_RECYCLE_DAYS_DEFAULT;
}

/**
 * The Recycle Bin's days as posted: a whole number within the limits. The
 * figure the bins already apply is taken as it is, so one written past the
 * limits by hand does not stop the pane's other fields from being saved.
 * Pure.
 *
 * @param mixed $posted
 * @param mixed $stored config.recycle_retention_days
 * @return int|null null when it is refused
 */
function pg_recycle_days_input($posted, $stored)
{
    $applied = pg_recycle_days_applied($stored);

    if (is_scalar($posted) && (trim((string) $posted) === (string) $applied)) {
        return $applied;
    }

    return pg_whole_number_in_range($posted, PG_RECYCLE_DAYS_MIN, PG_RECYCLE_DAYS_MAX);
}

/**
 * The months the visitors' journeys are kept, null while the site holds none
 * and records none: recording needs visitor tracking and the cookie notice.
 *
 * @param bool $recording both are on
 * @return int|null
 */
function pg_privacy_overview_journey_months($recording)
{
    if (!pg_schema_has('contact_scores', 'interest') || !pg_schema_has('config_text') || !pg_schema_has('lead_visits', 'browser_id')) {
        return null;
    }

    if (!$recording && !db_value("SELECT 1 FROM lead_visits LIMIT 1")) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/lead_score.php');

    return pg_lead_keep_months();
}

/**
 * Each queue place's keep days; empty without a place.
 *
 * @return array place id => days
 */
function pg_privacy_overview_queue_days()
{
    $days = array();

    if (!pg_waiting_ready()) {
        return $days;
    }

    foreach ((array) db_items("SELECT id, settings FROM waiting_places ORDER BY id") as $place) {
        $days[(int) $place['id']] = pg_waiting_keep_days($place['settings']);
    }

    return $days;
}

/**
 * The periods Site Settings › Visitors and privacy › How long we keep data
 * shows under its own fields, in the screen's order: each its name, its
 * value today and the way to where it is changed: category and card of the
 * settings, a panel screen's address, or the id of a field in the same pane;
 * a fixed period has none. Pure but for lang().
 *
 * @param array $facts audit_years (int, null: no column yet), consent_years,
 *                     waf_days, waf_rows, api_days, booking_days (int, null:
 *                     no bookings), whatsapp_years (int, null: no WhatsApp
 *                     inbox), memory_days (int, null: no assistant
 *                     memory), rules (pg_privacy_rules_normalise()),
 *                     present (pg_privacy_rules_present()), journey_months
 *                     (int, null: no journeys), queue_days (place id =>
 *                     days), bin_days (int, null: the reader has the field)
 * @return array list of key, name, line, icon, tone, category, card, url, goto
 */
function pg_privacy_retention_overview(array $facts)
{
    $kept = function ($number, $unit) {
        $number = (int) $number;
        $strings = array('years' => 'Kept {var:1} year{suffix:1}', 'months' => 'Kept {var:1} month{suffix:1}');

        return lang(array('string' => isset($strings[$unit]) ? $strings[$unit] : 'Kept {var:1} day{suffix:1}', 'vars' => $number, 'suffix' => array(($number === 1) ? '' : 's')));
    };
    $row = function ($key, $name, $line, $icon, $tone, $category = '', $card = '', $url = '', $goto = '') {
        return array('key' => $key, 'name' => $name, 'line' => $line, 'icon' => $icon, 'tone' => $tone, 'category' => $category, 'card' => $card, 'url' => $url, 'goto' => $goto);
    };
    $rows = array();

    if (isset($facts['bin_days'])) {
        $days = (int) $facts['bin_days'];
        $rows[] = $row('bin', lang('Recycle Bin'), lang(array('string' => 'Kept {var:1} day{suffix:1}, then deleted for good; an administrator changes it', 'vars' => $days, 'suffix' => array(($days === 1) ? '' : 's'))), 'bi-trash3', 'pg-tone-gray');
    }

    if (isset($facts['audit_years'])) {
        $years = (int) $facts['audit_years'];
        $rows[] = $row('audit', lang('Audit trail lines'), ($years > 0) ? $kept($years, 'years') : lang('Kept until deleted'), 'bi-journal-text', 'pg-tone-blue', 'security', 'pgset-audit');
    }

    // A fixed period has no Change: its line says why.
    $consent = (int) ($facts['consent_years'] ?? 0);
    $rows[] = $row('consent', lang('Consent history'), lang(array('string' => 'Kept {var:1} year{suffix:1}, the answer in force always: a fixed period, as proof of consent', 'vars' => $consent, 'suffix' => array(($consent === 1) ? '' : 's'))), 'bi-check2-square', 'pg-tone-teal');

    $waf = (int) ($facts['waf_days'] ?? 0);
    $rows[] = $row('waf', lang('Firewall log'), lang(array('string' => 'Kept {var:1} day{suffix:1}, at most {var:2} rows', 'vars' => array($waf, pg_format_number((int) ($facts['waf_rows'] ?? 0), 0)), 'suffix' => array(($waf === 1) ? '' : 's'))), 'bi-shield-check', 'pg-tone-rose', 'firewall', 'pgset-waf-logs');
    $rows[] = $row('api', lang('API log'), $kept($facts['api_days'] ?? 0, 'days'), 'bi-plug', 'pg-tone-violet', 'api', 'pgset-api-storage');

    // Its field is folded under Advanced in the same pane's Interest score.
    if (isset($facts['journey_months'])) {
        $rows[] = $row('journey', lang('Visitor journeys'), $kept($facts['journey_months'], 'months'), 'bi-signpost-split', 'pg-tone-teal', '', '', '', 'lead_score_keep');
    }

    if (isset($facts['booking_days'])) {
        $days = (int) $facts['booking_days'];
        $rows[] = $row('bookings', lang('Cancelled bookings'), lang(array('string' => 'Kept {var:1} day{suffix:1} after their last change: a fixed period, the agenda keeps the rest', 'vars' => $days, 'suffix' => array(($days === 1) ? '' : 's'))), 'bi-calendar-x', 'pg-tone-amber');
    }

    // Every queue place has its own days; one place opens at its row, more
    // open their list.
    $queue = isset($facts['queue_days']) ? (array) $facts['queue_days'] : array();

    if ($queue) {
        $rows[] = $row('queue', lang('Names and phones in the queue'), (min($queue) === max($queue)) ? $kept(min($queue), 'days') : lang(array('string' => 'Kept {var:1} to {var:2} days, set at each place', 'vars' => array(min($queue), max($queue)))), 'bi-people', 'pg-tone-amber', '', '', (count($queue) === 1) ? 'edit_queue_place.php?id=' . (int) key($queue) . '#pg-fold-keep' : 'view_queue_places.php');
    }

    if (isset($facts['whatsapp_years'])) {
        $years = (int) $facts['whatsapp_years'];
        $rows[] = $row('whatsapp', lang('WhatsApp messages received'), lang(array('string' => 'Kept {var:1} year{suffix:1} after they arrived: a fixed period', 'vars' => $years, 'suffix' => array(($years === 1) ? '' : 's'))), 'bi-whatsapp', 'pg-tone-teal');
    }

    // Each record has its own expiry date or none, set where it is written.
    if (isset($facts['memory_days'])) {
        $days = (int) $facts['memory_days'];
        $rows[] = $row('memory', lang('Assistant memory'), lang(array('string' => 'Kept until deleted; a record with an expiry date goes {var:1} day{suffix:1} after it. A person\'s own goes with their account', 'vars' => $days, 'suffix' => array(($days === 1) ? '' : 's'))), 'bi-journal-bookmark', 'pg-tone-violet');
    }

    // The Privacy centre's rules: a rule runs only while on, with a period
    // and the yes after its dry run.
    $catalogue = pg_privacy_rules_catalogue();
    $rules = (isset($facts['rules']) && is_array($facts['rules'])) ? $facts['rules'] : pg_privacy_rules_normalise(array());
    $names = array(
        'chats'    => array(lang('Site chats'), 'bi-chat-dots'),
        'conversations' => array(lang('Customer conversations'), 'bi-chat-left-text'),
        'contacts' => array(lang('Passive contacts'), 'bi-person-dash'),
        'forms'    => array(lang('Form submissions'), 'bi-ui-checks'),
        'carts'    => array(lang('Incomplete carts'), 'bi-cart-x'),
        'orders'   => array(lang('Orders'), 'bi-bag'),
        'requests' => array(lang('Closed requests'), 'bi-envelope-check'),
        'volunteers' => array(lang('Volunteers who left'), 'bi-person-heart'),
        'amazon_orders' => array(lang('Amazon orders'), 'bi-box-seam'),
        'tiktok_shop_orders' => array(lang('TikTok Shop orders'), 'bi-box-seam'),
    );
    $present = (isset($facts['present']) && is_array($facts['present'])) ? $facts['present'] : array();

    foreach ($names as $key => $face) {
        $rule = isset($rules[$key]) ? $rules[$key] : array();

        // As the Privacy centre's own card: a rule nothing on the site needs
        // has no row.
        if (!pg_privacy_rule_shown($key, $rule, $present)) {
            continue;
        }

        if (empty($rule['on']) || !isset($rule['period'])) {
            $line = lang('Off: kept until deleted');
        } elseif (empty($rule['approved_at'])) {
            $line = lang('On, waiting for a dry run and your yes: kept until deleted');
        } else {
            $line = $kept($rule['period'], $catalogue[$key]['unit']);

            // A kind that is not ticked is kept.
            if ($key === 'conversations') {
                $line = lang(array('string' => '{var:1}: {var:2}', 'vars' => array($line, implode(', ', array_intersect_key(pg_privacy_rules_labels()['kinds'], array_flip($rule['kinds']))))));
            }
        }

        $rows[] = $row($key, $face[0], $line, $face[1], 'pg-tone-gray', '', '', 'privacy_centre.php?view=rules#privacy-rules');
    }

    return $rows;
}
