<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the one wake the site itself sets for an article a run of the
 * Site keeper wrote and may publish by itself. An article is stored as a
 * draft after the run's last word and only a later run can publish it, so
 * without this wake one of a weekly duty would lie for a week.
 *
 * The site sets it and never the assistant: a row of ws_site_keeper_wakes
 * whose note is the draft's number and whose matter no name of the
 * assistant's can make. Once for an article, whatever became of it.
 *
 * A caller loads this file itself, after bootstrap.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_single_wakes.php');

/** How long after an article is stored its duty is woken for it, in seconds. */
define('WS_KEEPER_ARTICLE_WAKE', 300);

/**
 * The key of an article's wake. The assistant's own matters are the duty's
 * key, a line break and a name without one, so none of them meets it. Pure.
 *
 * @param string $duty the duty's key
 * @param int    $id   forms.id
 * @return string md5
 */
function ws_keeper_article_matter($duty, $id)
{
    return md5("article\n" . $duty . "\n" . (int) $id);
}

/**
 * The article a wake was set for, 0 for a wake of the assistant's. Pure.
 *
 * @param array $wake ws_site_keeper_wakes row: duty, matter, note
 * @return int forms.id
 */
function ws_keeper_article_of($wake)
{
    $id = (strncmp((string) $wake['note'], 'form:', 5) === 0) ? (string) substr((string) $wake['note'], 5) : '';

    return (ctype_digit($id) && ($id[0] !== '0') && ((string) $wake['matter'] === ws_keeper_article_matter((string) $wake['duty'], (int) $id))) ? (int) $id : 0;
}

/**
 * Does an article wait for the second check and nothing else: a draft of the
 * duty's own as its run left it, whose publication the permission lets it
 * write by itself and nobody asked for yet?
 *
 * @param array|null $job ws_assist_jobs row of the run that wrote it
 * @param int        $id  forms.id
 * @param int        $now
 * @return bool
 */
function ws_keeper_article_waits($job, $id, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_publish.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_own_draft.php');
    $duty = ($job && empty($job['trial']) && ws_keeper_job_is($job)) ? ws_keeper_job_duty($job) : null;

    return $duty && ws_keeper_duty_publishes($duty) && (ws_keeper_permission(ws_site_keeper())['trial_until'] <= (int) $now)
        && ws_keeper_own_draft((int) $id, (string) $job['node_id'])
        && (ws_assist_gate($job, 'form', 'update', (int) $id, array('complete')) === 'apply')
        && ((int) db_value("SELECT COUNT(*) FROM ws_ai_changes WHERE record_type = 'form' AND record_id = '" . (int) $id . "' AND requested_by = '" . PG_SITE_KEEPER_ID . "' AND fields LIKE '%\"name\":\"complete\"%'") === 0);
}

/**
 * Sets the wake of an article a run has just stored (from ws_keeper_apply()).
 *
 * @param array $job    ws_assist_jobs row
 * @param array $change ws_ai_changes row, written
 * @param int   $now
 * @return bool whether one was set
 */
function ws_keeper_article_wake_set($job, $change, $now)
{
    if (((string) $change['record_type'] !== 'record_new') || ((string) $change['action'] !== 'create') || !ws_site_keeper_wakes_ready()) {
        return false;
    }

    $keeper = ws_site_keeper();
    $id = (int) db_value("SELECT record_id FROM ws_ai_changes WHERE id = '" . (int) $change['id'] . "'");
    $box = (string) $job['node_id'];
    $duty = (strncmp($box, 'd_', 2) === 0) ? (string) substr($box, 2) : $box;

    if (($id <= 0) || !ws_site_keeper_acts($keeper) || !ws_keeper_article_waits($job, $id, $now)) {
        return false;
    }

    // Once for an article: a wake that ran, or that a person removed, counts.
    // Where as many wait as may, the duty's own next run publishes it.
    $matter = ws_keeper_article_matter($duty, $id);
    $most = ws_site_keeper_wake_limits(pg_config_text(WS_SITE_KEEPER_WAKES_ROW))['waiting'];

    return db_q("INSERT INTO ws_site_keeper_wakes (keeper_id, duty, matter, living, note, outside, chain, due_at, status, job_id, created_at)
        SELECT ?, ?, ?, 1, ?, 0, 0, ?, 'waiting', ?, ? FROM (SELECT COUNT(CASE WHEN status = 'waiting' THEN 1 END) AS many, COUNT(CASE WHEN matter = ? THEN 1 END) AS had
            FROM ws_site_keeper_wakes WHERE keeper_id = ?) w WHERE w.had = 0 AND w.many < " . (int) $most,
        array((int) $keeper['id'], $duty, $matter, 'form:' . $id, (int) $now + WS_KEEPER_ARTICLE_WAKE, (int) $job['id'], (int) $now, $matter, (int) $keeper['id'])) && ((int) mysqli_affected_rows(db::$con) === 1);
}

/**
 * When a wake of an article may be taken, everything read anew: one whose
 * duty has published as many as it may waits for the next day, and none
 * begins in the hours the site publishes nothing.
 *
 * @param array $wake ws_site_keeper_wakes row: duty, matter, note, job_id
 * @param int   $now
 * @return int 0 now, a later unix time, or -1 where the article waits for it no more
 */
function ws_keeper_article_until($wake, $now)
{
    $id = ws_keeper_article_of($wake);

    if ($id === 0) {
        return 0;
    }

    $job = ws_assist_job((int) $wake['job_id']);

    if (!ws_keeper_article_waits($job, $id, $now)) {
        return -1;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');
    $why = ws_keeper_publish_held((string) $job['node_id'], ws_keeper_job_duty($job), $now);

    if ($why === 'day') {
        return (new DateTime('@' . (int) $now))->setTimezone(new DateTimeZone(ws_keeper_zone()))->setTime(0, 0)->modify('+1 day')->getTimestamp();
    }

    return ($why === 'quiet') ? ws_keeper_held_until('publish', $now) : 0;
}

/**
 * The article a run was woken for, 0 for every other run.
 *
 * @param array $job ws_assist_jobs row
 * @return int forms.id
 */
function ws_keeper_article_run($job)
{
    $woke = ((int) ($job['run_id'] ?? 0) > 0) ? ws_site_keeper_wake_of((int) $job['run_id']) : null;
    $wake = ($woke && (strncmp($woke['note'], 'form:', 5) === 0)) ? db_item("SELECT duty, matter, note FROM ws_site_keeper_wakes WHERE id = '" . (int) $woke['id'] . "'") : null;

    return is_array($wake) ? ws_keeper_article_of($wake) : 0;
}

/**
 * What such a run is told in place of what a wake brings. Pure.
 *
 * @param int $id forms.id
 * @return string
 */
function ws_keeper_article_brief($id)
{
    return "\n\nThis run is for one thing: the site woke you to publish <#form:" . (int) $id . ">, a draft you wrote in an earlier run. Do not go on with the duty above; its next run does. "
        . 'Open the draft with read_record. When it is ready, propose its publication (type form, action update, complete true) and nothing else; a second check reads it before it goes on the site. '
        . 'When it is not ready, propose nothing. Then call answer with one sentence on what you did or why you did not.';
}

/**
 * Why a call is refused while the run publishes its one article: it reads
 * what it likes and writes that record alone. Pure.
 *
 * @param int    $id   ws_keeper_article_run()
 * @param string $name the tool
 * @param array  $args
 * @return string
 */
function ws_keeper_article_refused($id, $name, $args)
{
    if (((int) $id <= 0) || preg_match('/^(?:read_|find_|search_|check_|view_|load_tools$|answer$|fail$|keeper_note$)/', (string) $name)) {
        return '';
    }

    $said = function ($key, $none) use ($args) {
        return strtolower(trim(is_scalar($args[$key] ?? null) ? (string) $args[$key] : $none));
    };

    if (((string) $name === 'propose_change') && empty($args['chain']) && ($said('type', '') === 'form') && ($said('action', 'update') === 'update') && ((int) $said('id', '0') === (int) $id)) {
        return '';
    }

    return 'This run only publishes <#form:' . (int) $id . '>. Nothing else is written; leave it and go on.';
}
