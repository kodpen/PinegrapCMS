<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the site's settings for the assistant jobs of flows (the
 * "Complete with an assistant" box, flow_assist_box.php). One JSON value in
 * the config_text row ws_assist_settings says whether such jobs run at
 * all, the highest level a box may give an area, whether a change that
 * cannot be undone may be applied at once, who may add the box, the day's
 * change and Pinegrap AI share limits, what a job of an outside assistant
 * may read and the records no job ever changes. Every reader goes through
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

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
        'outside_areas' => array(),
        'never'       => array(),
    );
}

/**
 * The settings as they are kept, whatever was stored: a missing key, a value
 * of the wrong type or an unknown choice takes its default; numbers are held
 * within their range; "Do not touch" keeps each {type, id} once. Pure.
 *
 * @param mixed $settings the decoded value, or anything
 * @return array on, ceiling, tier3, builders, changes_day, ai_share, outside,
 *               outside_areas, never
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

    // The areas an outside assistant may read while outside is "areas":
    // area keys (assist_areas.php), each once.
    $areas = function_exists('ws_assist_area_rows') ? ws_assist_area_rows() : null;

    foreach ((isset($settings['outside_areas']) && is_array($settings['outside_areas'])) ? $settings['outside_areas'] : array() as $area) {
        if (is_string($area) && preg_match('/^[a-z][a-z_]{0,19}$/', $area) && (($areas === null) || isset($areas[$area])) && !in_array($area, $out['outside_areas'], true)) {
            $out['outside_areas'][] = $area;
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
 * The site's "Do not touch" entries with their names as a reader sees them,
 * for the settings row, the assistant box and the Site keeper's step. One
 * read a request, one query a kind of record.
 *
 * @param array $viewer
 * @return array[] type, id, label ("#4" for a record the reader may not see)
 */
function ws_assist_site_never_named($viewer)
{
    static $read = array();

    $entries = ws_assist_site_settings()['never'];
    $key = (int) ($viewer['id'] ?? 0) . ':' . md5(serialize($entries));

    if (!isset($read[$key])) {
        $refs = ($entries && function_exists('ws_refs_resolve')) ? ws_refs_resolve($viewer, $entries) : array();
        $read[$key] = array();

        foreach ($entries as $entry) {
            $ref = $refs[$entry['type'] . ':' . (int) $entry['id']] ?? null;
            $read[$key][] = array('type' => (string) $entry['type'], 'id' => (int) $entry['id'], 'label' => !empty($ref['known']) ? (string) $ref['label'] : '#' . (int) $entry['id']);
        }
    }

    return $read[$key];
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
    // An administrator allowed the Site keeper what its boxes hold.
    if (is_array($viewer) && pg_user_id_is_keeper($viewer['id'] ?? 0)) {
        return true;
    }

    return is_array($viewer) && ws_assist_site_builder_allows(ws_assist_site_settings(), (int) ($viewer['role'] ?? 3));
}

/**
 * "Do not touch" as its drawer posts it, laid over the stored list: a record
 * ticked off goes, the one of the add field ("type:id") joins, and what
 * somebody else added or took off since the drawer was drawn stays as it is
 * stored. The mark "was:type:id,…" among the boxes says what was drawn; a
 * form without it is taken as the whole list. Pure.
 *
 * @param array   $post
 * @param array[] $stored {type, id}
 * @return array[] {type, id}, each once, not yet held to WS_ASSIST_SITE_NEVER_MAX
 */
function ws_assist_site_never_input($post, $stored)
{
    $list = array();

    foreach ((array) $stored as $entry) {
        $list[$entry['type'] . ':' . (int) $entry['id']] = true;
    }

    // Only when the drawer was drawn.
    if (isset($post['ws_assist_never_list'])) {
        $ticked = array();
        $was = null;

        foreach (is_array($post['ws_assist_never'] ?? null) ? $post['ws_assist_never'] : array() as $entry) {
            if (is_string($entry) && (strpos($entry, 'was:') === 0)) {
                $was = explode(',', substr($entry, 4));
            } elseif (is_string($entry)) {
                $ticked[trim($entry)] = true;
            }
        }

        $list = ($was === null) ? $ticked : array_diff_key($list, array_diff_key(array_flip($was), $ticked));
        $add = $post['ws_assist_never_add'] ?? '';
        $list += is_string($add) ? array(trim($add) => true) : array();
    }

    $out = array();

    foreach (array_keys($list) as $entry) {
        if (preg_match('/^([a-z][a-z_]{0,19}):([1-9][0-9]{0,9})$/', (string) $entry, $match)) {
            $out[] = array('type' => $match[1], 'id' => (int) $match[2]);
        }
    }

    return $out;
}

/**
 * Why the posted "Do not touch" cannot be kept: it would hold more records
 * than the list takes. Pure but for lang().
 *
 * @param array $post
 * @param array $stored ws_assist_site_settings()
 * @return string plain text, '' when it can
 */
function ws_assist_site_never_refused($post, $stored)
{
    return (count(ws_assist_site_never_input($post, $stored['never'])) > WS_ASSIST_SITE_NEVER_MAX)
        ? lang(array('string' => '"Do not touch" holds {var:1} records at most. Untick one to add another.', 'vars' => WS_ASSIST_SITE_NEVER_MAX)) : '';
}

/**
 * The settings as the Site Settings card posts them, laid over what is
 * stored: a switch not posted is off; a number that is not digits, a choice
 * not offered or a list not posted keeps the stored value. "Do not touch"
 * is ws_assist_site_never_input(). Pure.
 *
 * @param array $post   $_POST
 * @param array $stored ws_assist_site_settings()
 * @return array ws_assist_site_normalize()
 */
function ws_assist_site_input($post, $stored)
{
    $post = is_array($post) ? $post : array();
    $out = ws_assist_site_normalize($stored);
    $text = function ($key) use ($post) {
        return (isset($post[$key]) && is_scalar($post[$key])) ? trim((string) $post[$key]) : null;
    };

    $out['on'] = !empty($post['ws_assist_on']);
    $out['tier3'] = !empty($post['ws_assist_tier3']);

    foreach (array('ceiling', 'builders', 'outside') as $key) {
        if ($text('ws_assist_' . $key) !== null) {
            $out[$key] = $text('ws_assist_' . $key);
        }
    }

    foreach (array('changes_day', 'ai_share') as $key) {
        $value = $text('ws_assist_' . $key);

        if (($value !== null) && preg_match('/^\d{1,9}$/', $value)) {
            $out[$key] = (int) $value;
        }
    }

    // The area checks are drawn whatever the choice, so an unticked one is
    // simply not posted; the hidden ws_assist_outside_card says they came.
    if (isset($post['ws_assist_outside_card'])) {
        $out['outside_areas'] = is_array($post['ws_assist_outside_areas'] ?? null) ? array_values(array_filter($post['ws_assist_outside_areas'], 'is_string')) : array();
    }

    $out['never'] = ws_assist_site_never_input($post, $out['never']);

    return ws_assist_site_normalize($out);
}

/**
 * May a job of this assistant read a record of this area? Pinegrap AI runs
 * inside the site and reads what the job may; an outside assistant (Claude,
 * a model assistant, an app agent) reads everything, the chosen areas or
 * nothing, as the site's "Content sent to outside assistants" says. A kind
 * in no area is read only while everything is. Pure.
 *
 * @param array  $settings  ws_assist_site_normalize()
 * @param string $assistant the job's: ai, model:<id>...
 * @param string $area      ws_assist_area_of($type, 'read'), '' for none
 * @return bool
 */
function ws_assist_site_outside_allows($settings, $assistant, $area)
{
    if ((string) $assistant === 'ai') {
        return true;
    }

    switch ((string) ($settings['outside'] ?? 'all')) {
        case 'none':
            return false;

        case 'areas':
            return ((string) $area !== '') && in_array((string) $area, (array) ($settings['outside_areas'] ?? array()), true);
    }

    return true;
}

/**
 * The readable kinds less those an outside assistant may not be sent. Pure.
 *
 * @param array  $readable  type => label
 * @param array  $settings  ws_assist_site_normalize()
 * @param string $assistant
 * @return array type => label
 */
function ws_assist_site_outside_readable($readable, $settings, $assistant)
{
    foreach (array_keys((array) $readable) as $type) {
        if (!ws_assist_site_outside_allows($settings, $assistant, ws_assist_area_of((string) $type, 'read'))) {
            unset($readable[$type]);
        }
    }

    return $readable;
}

/**
 * Why the box may not hand its job to this assistant by the site's
 * "Content sent to outside assistants": nothing may be sent, or a list's
 * records lie outside the chosen areas; '' when it may. Pure but for
 * lang().
 *
 * @param array       $settings  ws_assist_site_normalize()
 * @param string      $assistant the box's: ai, model:<id>...
 * @param string      $name      the assistant's name in the sentence
 * @param string|null $type      a list's kind of record, null for one job
 * @return string
 */
function ws_assist_site_outside_refusal($settings, $assistant, $name, $type = null)
{
    if (((string) $assistant === 'ai') || ((string) $assistant === '')) {
        return '';
    }

    if ((string) ($settings['outside'] ?? 'all') === 'none') {
        return lang(array('string' => 'Site Settings send no content to outside assistants, so {var:1} cannot do this job. Choose Pinegrap AI, or change "Content sent to outside assistants".', 'vars' => (string) $name));
    }

    if (($type !== null) && !ws_assist_site_outside_allows($settings, $assistant, ws_assist_area_of((string) $type, 'read'))) {
        return lang(array('string' => 'Site Settings do not let {var:1} read the records this box goes through.', 'vars' => (string) $name));
    }

    return '';
}

/**
 * A job's areas with those an outside assistant may not be sent turned off,
 * so its tools neither offer nor propose them. Pure.
 *
 * @param array  $areas     ws_assist_areas_normalize()
 * @param array  $settings  ws_assist_site_normalize()
 * @param string $assistant
 * @return array key => level
 */
function ws_assist_site_outside_areas($areas, $settings, $assistant)
{
    foreach (array_keys(ws_assist_area_rows()) as $key) {
        if (!ws_assist_site_outside_allows($settings, $assistant, $key)) {
            $areas[$key] = 'off';
        }
    }

    return $areas;
}

/**
 * Have the flows used their share of Pinegrap AI's day? With no daily
 * allowance there is no share to use up. Pure.
 *
 * @param array|null $quota pg_ai_quota(): enabled, limit
 * @param int        $share ai_share, percent
 * @param int        $used  the tokens every Pinegrap AI job used today
 * @return bool
 */
function ws_assist_site_ai_share_spent($quota, $share, $used)
{
    if (!is_array($quota) || empty($quota['enabled']) || ((int) ($quota['limit'] ?? 0) <= 0)) {
        return false;
    }

    return (int) $used >= (int) floor((int) $quota['limit'] * max(0, min(100, (int) $share)) / 100);
}

/**
 * ws_assist_site_ai_share_spent() now: the jobs of Pinegrap AI started
 * since midnight in the site's zone, against the site's share. The Site
 * keeper has a share of its own (site_keeper_allowance.php): its jobs are
 * neither counted here nor asked about it.
 *
 * @return bool
 */
function ws_assist_site_ai_spent()
{
    $quota = function_exists('pg_ai_quota') ? pg_ai_quota() : null;

    if (!is_array($quota) || empty($quota['enabled']) || ((int) $quota['limit'] <= 0)) {
        return false;
    }

    $used = (int) db_value("SELECT COALESCE(SUM(tokens_in + tokens_out), 0) FROM ws_assist_jobs WHERE assistant = 'ai' AND actor_id <> " . PG_SITE_KEEPER_ID . " AND node_id NOT LIKE '~k%' AND started_at >= '" . (int) strtotime('today') . "'");

    return ws_assist_site_ai_share_spent($quota, (int) ws_assist_site_settings()['ai_share'], $used);
}

/**
 * The day so far: the jobs that ran since midnight, the changes they made
 * and their tokens, and the jobs still open.
 *
 * @return array jobs, changes, tokens, open
 */
function ws_assist_site_today()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_single_wakes.php');
    $midnight = (int) strtotime('today');
    $jobs = db_item("SELECT COUNT(*) AS jobs, COALESCE(SUM(tokens_in + tokens_out), 0) AS tokens FROM ws_assist_jobs WHERE started_at >= '" . $midnight . "'");

    return array(
        'jobs'    => is_array($jobs) ? (int) $jobs['jobs'] : 0,
        'changes' => (int) db_value("SELECT COUNT(*) FROM ws_ai_changes WHERE assist_job_id > 0 AND created_at >= '" . $midnight . "'"),
        'tokens'  => is_array($jobs) ? (int) $jobs['tokens'] : 0,
        'open'    => (int) db_value("SELECT COUNT(*) FROM ws_assist_jobs WHERE status IN ('queued', 'running', 'waiting')"),
        'carries' => count(ws_site_keeper_carries_waiting()),
    );
}

/**
 * "3 jobs ran · 11 changes · 41,300 tokens", or that none ran. Pure but
 * for lang().
 *
 * @param array $today ws_assist_site_today()
 * @return string
 */
function ws_assist_site_today_line($today)
{
    $jobs = (int) ($today['jobs'] ?? 0);

    if ($jobs === 0) {
        return lang('No job ran today');
    }

    // Figures with the site language's separators (41.300 in Turkish).
    $figure = function ($value) {
        return function_exists('pg_format_number') ? pg_format_number((int) $value, 0) : number_format((int) $value);
    };

    return lang(array('string' => '{var:1} job{suffix:1} ran · {var:2} change{suffix:2} · {var:3} token{suffix:3}', 'vars' => array($figure($jobs), $figure($today['changes'] ?? 0), $figure($today['tokens'] ?? 0)), 'suffix' => array(((int) $jobs === 1) ? '' : 's', ((int) ($today['changes'] ?? 0) === 1) ? '' : 's', ((int) ($today['tokens'] ?? 0) === 1) ? '' : 's')));
}

/**
 * "Stop all": every queued, running and waiting job stops. A running one
 * stops as the card's Stop stops it (its record in hand finishes); a queued
 * or waiting one, with nothing in hand, ends now and its box leaves by
 * "Left unfinished". What was done stays: changes applied are kept,
 * proposals waiting keep their buttons on the card. A run of the Site keeper
 * that was cut is not gone on with either: its waiting wake goes.
 *
 * @param int $by      the person who pressed it
 * @param int $carries by reference, how many such wakes went
 * @return int the jobs stopped
 */
function ws_assist_site_stop_all($by, &$carries = 0)
{
    $carries = 0;

    if (!function_exists('ws_assist_ready') || !ws_assist_ready()) {
        return 0;
    }

    // Queued jobs first: a running job that ends starts the box's next one.
    $stopped = 0;

    foreach ((array) db_items("SELECT * FROM ws_assist_jobs WHERE status IN ('queued', 'running', 'waiting') ORDER BY FIELD(status, 'queued', 'waiting', 'running'), id") as $job) {
        if ((string) $job['status'] === 'running') {
            ws_assist_job_stop($job, 'person', (int) $by);
            ws_assist_job_advance((int) $job['id']);
        } elseif (ws_assist_job_end_with_run($job, 'person', (int) $by)) {
            ws_assist_step_settle(ws_assist_job((int) $job['id']));
        } else {
            continue;
        }

        if (function_exists('ws_assist_card_touch')) {
            ws_assist_card_touch((int) $job['id']);
        }

        $stopped++;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_single_wakes.php');
    $carries = ws_site_keeper_waiting_remove(ws_site_keeper_carries_waiting(), (int) $by, time());

    return $stopped;
}
