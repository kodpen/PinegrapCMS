<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the site's settings for the assistant jobs of flows (the
 * "Complete with an assistant" box, flow_assist_box.php). One JSON value in
 * the config_text row ws_assist_settings says whether such jobs run at
 * all, the highest level a box may give an area, whether a change that
 * cannot be undone may be applied at once, who may add the box, the day's
 * change and Pinegrap AI share limits, which outside sources a job may read
 * and the records no job ever changes. Every reader goes through
 * ws_assist_site_normalize(); a site that never saved the value gets the
 * defaults.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The changes all jobs of the site may make in a day: by default, and at most. */
define('WS_ASSIST_SITE_CHANGES_DAY', 200);
define('WS_ASSIST_SITE_CHANGES_DAY_MAX', 10000);

/** The share of the day's Pinegrap AI tokens the jobs may use, in percent. */
define('WS_ASSIST_SITE_AI_SHARE', 50);

/** The site's "Do not touch" records at most. */
define('WS_ASSIST_SITE_NEVER_MAX', 200);

/**
 * The settings a site that saved nothing has. Pure.
 *
 * @return array
 */
function ws_assist_site_defaults()
{
    return array(
        'on'          => true,
        'ceiling'     => 'apply',
        'tier3'       => false,
        'builders'    => 'managers',
        'changes_day' => WS_ASSIST_SITE_CHANGES_DAY,
        'ai_share'    => WS_ASSIST_SITE_AI_SHARE,
        'outside'     => 'all',
        'never'       => array(),
    );
}

/**
 * The settings as they are kept, whatever was stored: a missing key, a value
 * of the wrong type or an unknown choice takes its default; numbers are held
 * within their range; "Do not touch" keeps each {type, id} once. Pure.
 *
 * @param mixed $settings the decoded value, or anything
 * @return array on, ceiling, tier3, builders, changes_day, ai_share, outside, never
 */
function ws_assist_site_normalize($settings)
{
    $settings = is_array($settings) ? $settings : array();
    $out = ws_assist_site_defaults();

    foreach (array('on', 'tier3') as $key) {
        if (isset($settings[$key]) && is_bool($settings[$key])) {
            $out[$key] = $settings[$key];
        }
    }

    $choices = array(
        'ceiling'  => array('read', 'propose', 'apply'),
        'builders' => array('managers', 'designers'),
        'outside'  => array('all', 'areas', 'none'),
    );

    foreach ($choices as $key => $allowed) {
        if (isset($settings[$key]) && is_string($settings[$key]) && in_array($settings[$key], $allowed, true)) {
            $out[$key] = $settings[$key];
        }
    }

    $ranges = array(
        'changes_day' => array(0, WS_ASSIST_SITE_CHANGES_DAY_MAX),
        'ai_share'    => array(0, 100),
    );

    foreach ($ranges as $key => $range) {
        $value = $settings[$key] ?? null;

        if (is_int($value) || (is_string($value) && preg_match('/^\d+$/', $value))) {
            $out[$key] = max($range[0], min($range[1], (int) $value));
        }
    }

    $seen = array();

    foreach ((isset($settings['never']) && is_array($settings['never'])) ? $settings['never'] : array() as $entry) {
        if (!is_array($entry) || !isset($entry['type'], $entry['id']) || !is_string($entry['type']) || !preg_match('/^[a-z][a-z_]{0,19}$/', $entry['type'])) {
            continue;
        }

        $id = (is_int($entry['id']) || (is_string($entry['id']) && preg_match('/^\d+$/', $entry['id']))) ? (int) $entry['id'] : 0;
        $key = $entry['type'] . ':' . $id;

        if (($id <= 0) || isset($seen[$key])) {
            continue;
        }

        $seen[$key] = true;
        $out['never'][] = array('type' => $entry['type'], 'id' => $id);

        if (count($out['never']) >= WS_ASSIST_SITE_NEVER_MAX) {
            break;
        }
    }

    return $out;
}

/**
 * May a person of this role add the box to a flow? Designers always,
 * managers while the site leaves the box to managers and designers, a
 * role-3 member never. Pure.
 *
 * @param array $settings ws_assist_site_normalize()
 * @param int   $role     user.role: 0 administrator, 1 designer, 2 manager, 3 member
 * @return bool
 */
function ws_assist_site_builder_allows($settings, $role)
{
    $role = (int) $role;

    if ($role <= 1) {
        return true;
    }

    return ($role === 2) && ((string) ($settings['builders'] ?? 'managers') === 'managers');
}

/** The config_text row that keeps the settings (config takes no new column). */
define('WS_ASSIST_SITE_ROW', 'ws_assist_settings');

/**
 * The site's settings for assistant jobs, read once a request; a save
 * replaces what this request holds.
 *
 * @param array|null $saved settings just written (ws_assist_site_save())
 * @return array ws_assist_site_normalize()
 */
function ws_assist_site_settings($saved = null)
{
    static $settings = null;

    if (is_array($saved)) {
        $settings = ws_assist_site_normalize($saved);
    } elseif ($settings === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');
        $settings = ws_assist_site_normalize(json_decode(pg_config_text(WS_ASSIST_SITE_ROW), true));
    }

    return $settings;
}

/**
 * Writes the site's settings, normalized first.
 *
 * @param array $settings
 * @return bool false while config_text is missing or the write failed
 */
function ws_assist_site_save($settings)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');

    $settings = ws_assist_site_normalize($settings);
    $json = json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if (!is_string($json) || !pg_config_text_save(WS_ASSIST_SITE_ROW, $json)) {
        return false;
    }

    ws_assist_site_settings($settings);

    return true;
}

/**
 * May this person add the box, by the site's "builders" setting?
 *
 * @param array|null $viewer
 * @return bool
 */
function ws_assist_site_builder($viewer)
{
    return is_array($viewer) && ws_assist_site_builder_allows(ws_assist_site_settings(), (int) ($viewer['role'] ?? 3));
}
