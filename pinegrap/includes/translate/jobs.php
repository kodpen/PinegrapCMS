<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Front-end translation - "update translations": the jobs, the texts they
 * carry, and the CSV round trip.
 *
 * An update extracts the texts of its scope (one page or the whole site),
 * finds the ones the language has no translation for, and opens a job for
 * the language's engine with exactly those. A server engine works the job
 * here, within a time budget, and the scheduled job finishes what is left; a
 * browser engine is handed the texts by the panel and returns the answers; a
 * queue engine (Claude) is told there is work and fetches the job through the
 * external API. Only texts without a translation are ever sent: pressing the
 * button twice sends nothing the second time.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** A job nobody has touched for this long is closed as failed. */
define('PG_TR_JOB_STALE', 86400);

/**
 * The owners a scope names: 'all' is every owner; 'page:12' is the page, its
 * SEO fields and what it references; 'records:14' the records of one custom
 * form (a record save, pg_tr_records_saved()), 'record:8' reads one of them
 * again (ws_keeper_texts_collect()); 'file:9' the texts of one
 * Design Canvas picture (pg_picture_tr_texts_jobs()); 'product:5',
 * 'product_group:3', 'offer:2', 'form:14', 'booking_service:4',
 * 'shipping_method:6', 'contact_group:8', 'campaign_profile:9',
 * 'calendar_event:7', 'gallery_album:5' and 'gallery_photo:8' one item,
 * 'menu:12' the names of one menu, opened by its save
 * (pg_tr_owner_auto_saved()).
 *
 * @return array of array(owner_type, owner_id); empty for all
 */
function pg_tr_scope_owners($scope)
{
    if (preg_match('/^page:(\d+)$/', (string) $scope, $m)) {
        return pg_tr_page_owners((int) $m[1]);
    }

    if (preg_match('/^records:(\d+)$/', (string) $scope, $m)) {
        return array(array('form_records', (int) $m[1]));
    }

    if (preg_match('/^record:(\d+)$/', (string) $scope, $m)) {
        return array(array('form_records', (int) db_value("SELECT page_id FROM forms WHERE id = '" . (int) $m[1] . "'")));
    }

    if (preg_match('/^file:(\d+)$/', (string) $scope, $m)) {
        return array(array('file', (int) $m[1]));
    }

    // One item, opened by its save (pg_tr_owner_auto_saved()).
    if (preg_match('/^(' . implode('|', pg_tr_saved_owner_types()) . '):(\d+)$/', (string) $scope, $m)) {
        return array_merge(array(array($m[1], (int) $m[2])),
            // The alt texts of its pictures and its form are read with it.
            ($m[1] === 'product') ? array(array('product_picture', (int) $m[2]), array('product_form', (int) $m[2])) : array());
    }

    // A group of the Translations screen: every owner of its types.
    if (preg_match('/^group:([a-z]+)$/', (string) $scope, $m)) {
        $groups = pg_tr_owner_groups();
        $owners = array();

        foreach (isset($groups[$m[1]]) ? $groups[$m[1]]['types'] : array('-') as $type) {
            $owners[] = array($type, '*');
        }

        return $owners;
    }

    return array();
}

/**
 * Extracts the scope, so what is pending reflects the pages as they are now.
 * The whole site can be extracted in turns (pg_tr_extract_all()); a page or
 * a group always is in one.
 *
 * @param string $scope
 * @param float  $deadline microtime(true) to stop after; 0 = no limit
 * @param int    $from     the step of the whole site to start at
 */
function pg_tr_scope_extract($scope, $deadline = 0, $from = 0)
{
    if (preg_match('/^page:(\d+)$/', (string) $scope, $m)) {
        $result = pg_tr_extract_page((int) $m[1]);

        return array('pages' => $result['ok'] ? 1 : 0, 'segments' => $result['segments']);
    }

    if (preg_match('/^group:([a-z]+)$/', (string) $scope, $m)) {
        $result = pg_tr_extract_group($m[1]);

        return array('pages' => 0, 'segments' => $result['segments']);
    }

    // A form's records, read only while a widget still includes them.
    if (preg_match('/^records:(\d+)$/', (string) $scope, $m)) {
        $form_page_id = (int) $m[1];
        $segments = in_array($form_page_id, pg_tr_record_forms(), true) ? pg_tr_extract_form_records($form_page_id, true) : 0;

        return array('pages' => 0, 'segments' => $segments);
    }

    // One record of a form, the others left as they are.
    if (preg_match('/^record:(\d+)$/', (string) $scope, $m)) {
        return array('pages' => 0, 'segments' => pg_tr_extract_form_record((int) db_value("SELECT page_id FROM forms WHERE id = '" . (int) $m[1] . "'"), (int) $m[1]));
    }

    // One item of a group, read again on its own.
    if (preg_match('/^(' . implode('|', pg_tr_saved_owner_types()) . '):(\d+)$/', (string) $scope, $m)) {
        return array('pages' => 0, 'segments' => pg_tr_extract_owner($m[1], (int) $m[2]));
    }

    // A picture's texts are written by each save of the picture
    // (pg_picture_tr_saved()): there is nothing to read again.
    if (preg_match('/^file:\d+$/', (string) $scope)) {
        return array('pages' => 0, 'segments' => 0);
    }

    return pg_tr_extract_all($deadline, $from);
}

/**
 * Opens a job with the given strings as waiting items.
 *
 * @return int job id, 0 when there was nothing to send
 */
function pg_tr_job_create($language, $engine, $scope, $string_ids, $user_id = 0)
{
    $string_ids = array_values(array_unique(array_map('intval', (array) $string_ids)));

    if (!$string_ids) {
        return 0;
    }

    db("INSERT INTO translation_jobs (language, engine, scope, status, total, created_by, created_at)
        VALUES ('" . e($language) . "', '" . e($engine) . "', '" . e($scope) . "', 'queued', '" . count($string_ids) . "', '" . (int) $user_id . "', '" . time() . "')");

    $job_id = (int) mysqli_insert_id(db::$con);

    foreach (array_chunk($string_ids, 500) as $chunk) {
        $values = array();

        foreach ($chunk as $id) {
            $values[] = "('$job_id', '$id')";
        }

        db("INSERT INTO translation_job_items (job_id, string_id) VALUES " . implode(',', $values));
    }

    return $job_id;
}

/**
 * One job's row, or null.
 */
function pg_tr_job_get($job_id)
{
    $row = db_item("SELECT * FROM translation_jobs WHERE id = '" . (int) $job_id . "' LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * The waiting items of a job with their strings, oldest first. An item whose
 * string was translated in the meantime is closed first
 * (pg_tr_job_skip_translated()), so no engine is asked for it again. With
 * $reach (pg_tr_reach_where()) only the items the caller is told of.
 *
 * @return array rows of translation_strings
 */
function pg_tr_job_waiting($job_id, $limit = 100, $reach = '')
{
    pg_tr_job_skip_translated($job_id);

    $rows = db_items("SELECT s.*
                      FROM translation_job_items i
                      INNER JOIN translation_strings s ON s.id = i.string_id
                      WHERE i.job_id = '" . (int) $job_id . "' AND i.status = 'waiting'" . (($reach !== '') ? ' AND ' . pg_tr_reach_item_where($reach) : '') . "
                      ORDER BY s.id
                      LIMIT " . max(1, (int) $limit));

    return is_array($rows) ? $rows : array();
}

/**
 * Closes as skipped the waiting items of a job whose string has a
 * translation in the job's language by now: written by another job of the
 * same texts, by hand, by the API or by an import since the job was opened.
 * A job is opened only with texts that had none, so anything found here
 * would otherwise go to a paid engine a second time. An item whose string
 * has left the store (a deleted record's, record_texts.php) is closed too:
 * nobody is asked for it, so it would keep the job open. Skipped items count as
 * done, as pg_tr_job_item_done() counts them. A job left with nothing
 * waiting is closed here: a consumer that finds no items stops without
 * closing it (Claude's items endpoint), and a job left running is queued
 * again every half hour.
 *
 * @param int $job_id
 * @return int items skipped
 */
function pg_tr_job_skip_translated($job_id)
{
    $job_id = (int) $job_id;

    $skipped = 0;

    foreach (array(
        "UPDATE translation_job_items i
         INNER JOIN translation_jobs j ON j.id = i.job_id
         INNER JOIN translations t ON t.string_id = i.string_id AND t.language = j.language
         SET i.status = 'skipped'
         WHERE i.job_id = '$job_id' AND i.status = 'waiting'",
        "UPDATE translation_job_items SET status = 'skipped'
         WHERE job_id = '$job_id' AND status = 'waiting'
           AND NOT EXISTS (SELECT 1 FROM translation_strings WHERE translation_strings.id = translation_job_items.string_id)",
    ) as $sql) {
        if (db($sql)) {
            $skipped += max(0, (int) mysqli_affected_rows(db::$con));
        }
    }

    if ($skipped > 0) {
        db("UPDATE translation_jobs SET done_count = done_count + $skipped WHERE id = '$job_id'");
        pg_tr_job_close_if_complete($job_id);
    }

    return $skipped;
}

/**
 * Records the outcome of one item and keeps the job's counters in step.
 */
function pg_tr_job_item_done($job_id, $string_id, $status, $error = '')
{
    $job_id = (int) $job_id;
    $string_id = (int) $string_id;
    $status = in_array($status, array('done', 'failed', 'skipped'), true) ? $status : 'failed';

    db("UPDATE translation_job_items SET status = '$status', error = '" . e(mb_substr((string) $error, 0, 255)) . "'
        WHERE job_id = '$job_id' AND string_id = '$string_id' AND status = 'waiting'");

    if (mysqli_affected_rows(db::$con) < 1) {
        return;
    }

    if ($status === 'failed') {
        db("UPDATE translation_jobs SET failed_count = failed_count + 1 WHERE id = '$job_id'");
    } else {
        db("UPDATE translation_jobs SET done_count = done_count + 1 WHERE id = '$job_id'");
    }
}

/**
 * Closes a job whose items are all answered. Returns the status it ended in,
 * or '' while items are still waiting.
 */
function pg_tr_job_close_if_complete($job_id)
{
    $job_id = (int) $job_id;
    $waiting = (int) db_value("SELECT COUNT(*) FROM translation_job_items WHERE job_id = '$job_id' AND status = 'waiting'");

    if ($waiting > 0) {
        return '';
    }

    $job = pg_tr_job_get($job_id);

    if (!$job) {
        return '';
    }

    $status = (((int) $job['done_count'] === 0) && ((int) $job['failed_count'] > 0)) ? 'failed' : 'done';

    db("UPDATE translation_jobs SET status = '$status', finished_at = '" . time() . "' WHERE id = '$job_id' AND status IN ('queued', 'sent', 'running')");

    // Only the call that closed the job hands its failed texts on and
    // announces the end, so two runs finishing together open one fallback
    // update, not two, and announce once.
    if (mysqli_affected_rows(db::$con) > 0) {
        $fallback_id = ((int) $job['failed_count'] > 0) ? pg_tr_job_fallback($job_id) : 0;
        pg_tr_job_announce_finished($job_id, $fallback_id);
    }

    return $status;
}

/**
 * The engine an update's failed texts go to: the language's fallback engine
 * when one is set, is not the engine the update ran on, and works without
 * the Translations screen (a server engine or Claude's queue) and is ready.
 * A browser engine needs an open screen and "By hand" sends nothing, so
 * their failed texts wait for "Try again with the failed ones". Pure.
 *
 * @param string     $job_engine the engine the update ran on
 * @param string     $fallback   site_languages.fallback_engine
 * @param array|null $spec       pg_tr_engine($fallback)
 * @return string the engine key, '' for none
 */
function pg_tr_fallback_engine_for($job_engine, $fallback, $spec)
{
    $fallback = (string) $fallback;

    if (($fallback === '') || ($fallback === (string) $job_engine) || !is_array($spec)) {
        return '';
    }

    if (empty($spec['ready']) || !in_array((string) ($spec['kind'] ?? ''), array('server', 'queue'), true)) {
        return '';
    }

    return $fallback;
}

/**
 * Hands the texts an ended update could not translate to the language's
 * fallback engine (pg_tr_fallback_engine_for()): its failed texts, and for
 * an update that failed as a whole the ones it never reached, as far as
 * they are still without a translation, go to a new update of the same
 * scope and starter. An update on the fallback engine itself has none, so
 * a fallback never falls back again.
 *
 * @param int $job_id
 * @return int the new update's id, 0 when none was opened
 */
function pg_tr_job_fallback($job_id)
{
    $job = pg_tr_job_get($job_id);

    if (!$job) {
        return 0;
    }

    $row = pg_tr_language_row((string) $job['language']);
    $fallback = $row ? (string) $row['fallback_engine'] : '';
    $spec = ($fallback !== '') ? pg_tr_engine($fallback) : null;
    $engine = pg_tr_fallback_engine_for((string) $job['engine'], $fallback, $spec);

    if ($engine === '') {
        return 0;
    }

    $statuses = "'" . implode("', '", pg_tr_activity_retry_statuses($job['status'])) . "'";
    $ids = db_values("SELECT string_id FROM translation_job_items WHERE job_id = '" . (int) $job['id'] . "' AND status IN ($statuses)");
    $ids = pg_tr_activity_retry_ids((array) $ids, pg_tr_screen_statuses((string) $job['language'], (array) $ids));

    if (!$ids) {
        return 0;
    }

    $opened = pg_tr_job_open((string) $job['language'], $engine, $spec, (string) $job['scope'], $ids, (int) $job['created_by']);

    return (int) $opened['job_id'];
}

/**
 * Marks an open job failed with a reason; its waiting items are skipped and
 * go to the fallback engine (pg_tr_job_fallback()).
 */
function pg_tr_job_fail($job_id, $error)
{
    $job_id = (int) $job_id;

    db("UPDATE translation_job_items SET status = 'skipped' WHERE job_id = '$job_id' AND status = 'waiting'");
    db("UPDATE translation_jobs SET status = 'failed', error = '" . e(mb_substr((string) $error, 0, 2000)) . "', finished_at = '" . time() . "' WHERE id = '$job_id' AND status IN ('queued', 'sent', 'running')");

    // The texts the engine never reached go to the fallback engine.
    if (mysqli_affected_rows(db::$con) > 0) {
        pg_tr_job_announce_finished($job_id, pg_tr_job_fallback($job_id));
    }
}

/**
 * Cancels a job the operator no longer wants.
 */
function pg_tr_job_cancel($job_id)
{
    $job_id = (int) $job_id;

    db("UPDATE translation_job_items SET status = 'skipped' WHERE job_id = '$job_id' AND status = 'waiting'");
    db("UPDATE translation_jobs SET status = 'cancelled', finished_at = '" . time() . "' WHERE id = '$job_id' AND status IN ('queued', 'sent', 'running')");

    if (mysqli_affected_rows(db::$con) > 0) {
        pg_tr_job_announce_finished($job_id, 0);
    }
}

/**
 * Announces an update that has just ended - done, failed or cancelled - as
 * translation.update_finished, read back after the move so the counts are
 * the final ones. Called once, by the move that closed it.
 *
 * @param int $job_id
 * @param int $fallback_id the update opened for its failed texts, 0 for none
 */
function pg_tr_job_announce_finished($job_id, $fallback_id)
{
    $job = pg_tr_job_get($job_id);

    if (!$job || !function_exists('pg_announce')) {
        return;
    }

    pg_announce('translation.update_finished', array(
        'id'                 => (int) $job['id'],
        'language'           => (string) $job['language'],
        'scope'              => (string) $job['scope'],
        'engine'             => (string) $job['engine'],
        'status'             => (string) $job['status'],
        'total'              => (int) $job['total'],
        'translated'         => (int) $job['done_count'],
        'failed'             => (int) $job['failed_count'],
        'error'              => (string) $job['error'],
        'fallback_update_id' => ((int) $fallback_id > 0) ? (int) $fallback_id : null,
    ));
}

/**
 * The name of a job's run lock, as SQL. GET_LOCK names belong to the whole
 * database server, so the database is part of the name; hashed, so a long
 * database name never pushes it past the 64 characters a name may have.
 *
 * @param int $job_id
 * @return string  An SQL expression
 */
function pg_tr_job_lock_sql($job_id)
{
    $job_id = is_numeric($job_id) ? (int) $job_id : 0;

    return "CONCAT('pg_tr_job_', MD5(CONCAT(DATABASE(), ':', " . $job_id . ")))";
}

/**
 * Works a server engine's job for up to $budget seconds. Returns how many
 * items were answered in this call and whether the job is finished.
 *
 * One run at a time: the screen's run calls, a second open screen and the
 * scheduled job all work the same open job, and two runs at once would read
 * the same waiting texts and send each to the engine twice. A run that finds
 * the job taken works nothing and answers 'busy'.
 *
 * @return array('done' => int, 'failed' => int, 'finished' => bool, 'busy' => bool, 'error' => string)
 */
function pg_tr_job_run_server($job_id, $budget = 20)
{
    $job = pg_tr_job_get($job_id);
    $result = array('done' => 0, 'failed' => 0, 'finished' => false, 'busy' => false, 'error' => '');

    if (!$job || !in_array($job['status'], array('queued', 'running'), true)) {
        $result['finished'] = true;
        return $result;
    }

    $engine = pg_tr_engine($job['engine']);

    if (!$engine || ($engine['kind'] !== 'server')) {
        return $result;
    }

    if (!$engine['ready']) {
        $result['error'] = $engine['reason'];

        if (!empty($engine['retry'])) {
            // A hold after a failed call: the job keeps its place and the
            // next run tries again.
            db("UPDATE translation_jobs SET error = '" . e(mb_substr($engine['reason'], 0, 2000)) . "' WHERE id = '" . (int) $job_id . "'");
            return $result;
        }

        pg_tr_job_fail($job_id, $engine['reason']);
        $result['finished'] = true;
        return $result;
    }

    // Pinegrap AI is waited for in one of the site's places: with none left
    // the texts stay waiting, for the screen's next call or the next round.
    $placed = ($job['engine'] === 'ai');

    if ($placed && !pg_ai_place_take()) {
        $result['busy'] = true;
        return $result;
    }

    // Only a plain 0 means another run holds the job; a server that cannot
    // answer (null) still works it, without the protection the lock adds.
    $lock = pg_tr_job_lock_sql($job_id);
    $got = db_value("SELECT GET_LOCK(" . $lock . ", 0)");

    if (($got !== null) && ((string) $got === '0')) {
        if ($placed) {
            pg_ai_place_leave();
        }

        $result['busy'] = true;
        return $result;
    }

    // A job cancelled or closed by another run since it was read above stays
    // so.
    db("UPDATE translation_jobs SET status = 'running', claimed_at = '" . time() . "' WHERE id = '" . (int) $job_id . "' AND status IN ('queued', 'running')");

    // A model call may take most of a minute on its own; the budget is
    // checked between batches, not inside one.
    if (function_exists('set_time_limit')) {
        pg_time_limit(max(60, (int) $budget) + 90);
    }

    $started = microtime(true);
    $source = pg_tr_source_language();
    $language = $job['language'];
    $keep_terms = pg_tr_keep_terms($language);
    // One model call per turn of the loop for the AI engine: a slow model
    // then costs one call per request, a fast one goes round again within
    // the budget.
    $per_batch = ($job['engine'] === 'ai') ? PG_TR_AI_BATCH_ITEMS : 60;
    // The slowest batch so far: a batch that would not end within the
    // budget is left to the next run, so a request stays close to its budget
    // instead of running into the server's or the proxy's time limit.
    $slowest = 0.0;

    while ((microtime(true) - $started + $slowest) < $budget) {
        $batch_started = microtime(true);
        $strings = pg_tr_job_waiting($job_id, $per_batch);

        if (!$strings) {
            break;
        }

        $texts = array();
        $by_id = array();

        foreach ($strings as $string) {
            $texts[(int) $string['id']] = $string['source_text'];
            $by_id[(int) $string['id']] = $string;
        }

        $error = '';
        $lasting = false;
        $answers = array();
        $doubtful = array();

        if ($job['engine'] === 'google') {
            $answers = pg_tr_google_translate($texts, $source, $language, $error, $keep_terms, $lasting);
        } elseif ($job['engine'] === 'ai') {
            $answers = pg_tr_ai_translate($strings, $source, $language, $error, $doubtful);
        }

        if (!$answers && ($error !== '') && $lasting && ($result['done'] === 0)
            && !db_value("SELECT 1 FROM translation_job_items WHERE job_id = '" . (int) $job_id . "' AND status = 'done' LIMIT 1")) {
            // Refused for good (a bad key, a refused language pair) before
            // any text went through: trying again every few minutes cannot
            // mend it, so the update fails now and the fallback engine takes
            // its texts.
            pg_tr_job_fail($job_id, $error);
            $result['error'] = $error;
            break;
        }

        // The quota or the network, before any answer came or midway: what
        // came is written below, the texts not reached stay waiting.
        $passing = ($error !== '') && !$lasting;

        if ($passing) {
            db("UPDATE translation_jobs SET error = '" . e(mb_substr($error, 0, 2000)) . "' WHERE id = '" . (int) $job_id . "'");
            $result['error'] = $error;
        }

        // A lasting error after other texts went through (a text Google
        // refuses on its own) fails only this batch's texts, below.

        foreach ($by_id as $id => $string) {
            if (!isset($answers[$id])) {
                if ($passing) {
                    continue;
                }

                pg_tr_job_item_done($job_id, $id, 'failed', ($error !== '') ? $error : 'no answer');
                $result['failed']++;
                continue;
            }

            $accepted = pg_tr_accept_result($string, $language, $answers[$id], $job['engine'], (int) $job['created_by'], isset($doubtful[$id]));

            if ($accepted['ok']) {
                pg_tr_job_item_done($job_id, $id, 'done');
                $result['done']++;
            } else {
                pg_tr_job_item_done($job_id, $id, 'failed', $accepted['error']);
                $result['failed']++;
            }
        }

        if ($passing) {
            // The job stops here rather than burning through every batch
            // with the same error; the next run picks it up again.
            break;
        }

        $slowest = max($slowest, microtime(true) - $batch_started);
    }

    if ($placed) {
        pg_ai_place_leave();
    }

    $result['finished'] = (pg_tr_job_close_if_complete($job_id) !== '');

    if ((string) $got === '1') {
        db_value("SELECT RELEASE_LOCK(" . $lock . ")");
    }

    return $result;
}

/**
 * The scheduled job's turn: works the open server jobs within the budget,
 * tells Claude about the jobs waiting for it, and closes the ones nobody has
 * touched for a day.
 *
 * @return array('jobs' => int, 'done' => int, 'failed' => int, 'queue' => string)
 */
function pg_tr_jobs_run_due($budget = 40)
{
    $summary = array('jobs' => 0, 'done' => 0, 'failed' => 0, 'queue' => '');
    $started = microtime(true);
    $stale = time() - PG_TR_JOB_STALE;

    $old = db_items("SELECT id FROM translation_jobs WHERE status IN ('queued', 'sent', 'running') AND GREATEST(created_at, claimed_at) < '$stale'");

    if (is_array($old)) {
        foreach ($old as $row) {
            pg_tr_job_fail($row['id'], 'stale');
        }
    }

    // A Claude run that was told about a job and never claimed it, or claimed
    // it and went quiet, is not waited for: the job is queued again and the
    // next run is told.
    db("UPDATE translation_jobs SET status = 'queued'
        WHERE engine = 'claude' AND status IN ('sent', 'running') AND claimed_at < '" . (time() - PG_TR_CLAUDE_STALE) . "'");

    $dispatch = pg_tr_claude_dispatch();
    $summary['queue'] = $dispatch['status'];

    $jobs = db_items("SELECT id, engine FROM translation_jobs WHERE status IN ('queued', 'running') AND engine IN ('google', 'ai') ORDER BY id");

    if (!is_array($jobs)) {
        return $summary;
    }

    // Engines that met an error in this run: the same error would meet their
    // next job too. The other engine's jobs go on.
    $failed_engines = array();

    foreach ($jobs as $row) {
        if (isset($failed_engines[$row['engine']])) {
            continue;
        }

        $left = $budget - (microtime(true) - $started);

        if ($left < 2) {
            break;
        }

        $result = pg_tr_job_run_server($row['id'], $left);
        $summary['jobs']++;
        $summary['done'] += $result['done'];
        $summary['failed'] += $result['failed'];

        if ($result['error'] !== '') {
            $failed_engines[$row['engine']] = true;
        }
    }

    // The job runs outside a signed-in request: the translated pages the
    // file cache keeps would show the old text for the TTL.
    if (($summary['done'] > 0) && function_exists('pg_page_cache_mark_dirty')) {
        pg_page_cache_mark_dirty();
    }

    return $summary;
}

/**
 * Why an update cannot be started away from the Translations screen
 * (the Site API, a change in the Workspace) with a language's engine, or
 * null when it can. "By hand" and the CSV import send nothing; a browser
 * engine translates only while the Translations screen is open. Pure.
 *
 * @param string     $engine site_languages.engine
 * @param array|null $spec   pg_tr_engine($engine)
 * @return array|null array(code, message)
 */
function pg_tr_update_refusal($engine, $spec)
{
    if (!is_array($spec)) {
        return array('engine_not_ready', lang('The engine is not known.'));
    }

    $kind = (string) ($spec['kind'] ?? '');

    if ($kind === 'panel') {
        return array('translated_by_hand', lang('This language is translated by hand: no engine takes its texts. Write them with POST /translations.'));
    }

    if ($kind === 'browser') {
        return array('engine_in_browser', lang('This language\'s engine runs in the browser and translates only while the Translations screen is open.'));
    }

    if (empty($spec['ready'])) {
        $reason = trim((string) ($spec['reason'] ?? ''));

        return array('engine_not_ready', ($reason !== '') ? $reason : lang('The engine is not ready.'));
    }

    return null;
}

/**
 * The update of a scope still open for a language, 0 for none.
 *
 * @param string $language
 * @param string $scope
 * @return int
 */
function pg_tr_update_open($language, $scope)
{
    return (int) db_value("SELECT id FROM translation_jobs
        WHERE language = '" . e($language) . "' AND scope = '" . e($scope) . "' AND status IN ('queued', 'sent', 'running')
        ORDER BY id DESC LIMIT 1");
}

/**
 * "Update translations": extract the scope, open a job for what is pending,
 * and hand it on: a server engine's job is worked by the screen's run calls
 * (and the scheduled job), a browser engine's job is handed to the panel,
 * Claude is told there is work.
 *
 * Nothing is translated in this request. Extracting a large site takes a
 * request of its own; translating on top of it ran that request into the
 * server's time limit, and the screen's loop never started.
 *
 * @param string $language
 * @param string $scope    all | page:ID
 * @param int    $user_id
 * With $from (0 and up) the scan is done in turns of about 20 seconds: a
 * turn that has not reached the end answers 'extracting' with the step the
 * next one starts at ('next' of 'total'), and opens no job yet. Without it
 * (-1) the scope is extracted in one go, as before.
 *
 * @param string $engine   '' = the language's engine
 * @param int    $from     -1, or the step of the scan to go on from
 * @param string $reach    pg_tr_reach_where(): the texts that may be sent
 * @return array
 */
function pg_tr_update($language, $scope, $user_id = 0, $engine = '', $from = -1, $reach = '')
{
    $row = pg_tr_language_row($language);

    if (!$row || ($language === pg_tr_source_language())) {
        return array('ok' => false, 'error' => lang('The language is not one of the site\'s target languages.'));
    }

    $engine = ($engine !== '') ? $engine : (string) $row['engine'];
    $spec = pg_tr_engine($engine);

    if (!$spec || ($engine === 'import')) {
        return array('ok' => false, 'error' => lang('The engine is not known.'));
    }

    if (function_exists('set_time_limit')) {
        pg_time_limit(120);
    }

    $extracted = ($from >= 0) ? pg_tr_scope_extract($scope, microtime(true) + 20, $from) : pg_tr_scope_extract($scope);

    if (isset($extracted['next'], $extracted['total']) && ($extracted['next'] < $extracted['total'])) {
        return array(
            'ok'         => true,
            'engine'     => $engine,
            'extracting' => true,
            'next'       => (int) $extracted['next'],
            'total'      => (int) $extracted['total'],
            'pending'    => 0,
            'job_id'     => 0,
            'job'        => null,
            'finished'   => false,
            'error'      => '',
        );
    }

    // The cookie window of a language with a language file comes from that
    // file (pg_tr_ui_text()): nothing to send.
    $pending = (($scope === 'group:ui') && pg_tr_ui_has_file($language)) ? array() : pg_tr_pending_string_ids($language, pg_tr_scope_owners($scope));

    if ($reach !== '') {
        $pending = pg_tr_reach_ids($pending, $reach, pg_tr_scope_owners($scope));
    }

    $result = array(
        'ok'        => true,
        'engine'    => $engine,
        'extracted' => $extracted,
        'pending'   => count($pending),
        'job_id'    => 0,
        'job'       => null,
        'finished'  => true,
        'error'     => '',
    );

    if (!$pending) {
        return $result;
    }

    if ($spec['kind'] === 'panel') {
        // By hand: nothing to send; the pending texts wait in the editor.
        return $result;
    }

    if (!$spec['ready']) {
        $result['ok'] = false;
        $result['error'] = $spec['reason'];
        return $result;
    }

    return pg_tr_job_open($language, $engine, $spec, $scope, $pending, $user_id) + $result;
}

/**
 * Opens a job of the given texts for an engine that is ready and hands it
 * over as its kind wants: Claude's routine is told of it, a browser job is
 * marked sent, a server job waits for its run calls.
 *
 * @param string $language
 * @param string $engine
 * @param array  $spec     pg_tr_engine($engine)
 * @param string $scope
 * @param array  $string_ids
 * @param int    $user_id
 * @return array job_id, job, finished, error, and queue for Claude
 */
function pg_tr_job_open($language, $engine, $spec, $scope, $string_ids, $user_id = 0)
{
    $job_id = pg_tr_job_create($language, $engine, $scope, $string_ids, $user_id);
    $result = array('job_id' => $job_id, 'finished' => ($job_id === 0), 'error' => '');

    if (!$job_id) {
        $result['job'] = null;
        return $result;
    }

    if ($spec['kind'] === 'queue') {
        // The job waits for the routine; busy or held, the scheduled job
        // tells it again later.
        $dispatch = pg_tr_claude_dispatch();
        $result['queue'] = $dispatch['status'];
        $result['error'] = $dispatch['ok'] ? '' : $dispatch['error'];
    } elseif ($spec['kind'] !== 'server') {
        db("UPDATE translation_jobs SET status = 'sent', claimed_at = '" . time() . "' WHERE id = '$job_id'");
    }

    $result['job'] = pg_tr_job_get($job_id);

    return $result;
}

/**
 * Translate on save: extracts the scope once and opens a job for each
 * language's engine with what is pending, without working it here. A job of
 * the same language and scope still open - waiting, handed over or being
 * worked - is not opened twice: a second job would carry the same texts to
 * the engine again. What the later save added is picked up by the next save
 * or update once that job is finished.
 *
 * A menu's items, and a form's records, are saved one after the other under
 * the menu's or the form's one scope, so there a later save opens a job of its
 * own, with only the texts no open job of the scope carries.
 *
 * @param array  $languages code => site_languages row
 * @param string $scope
 * @param int    $user_id
 * @return int jobs opened
 */
function pg_tr_auto_update($languages, $scope, $user_id = 0)
{
    $opened = 0;
    $claude = false;

    pg_tr_scope_extract($scope);
    $owners = pg_tr_scope_owners($scope);

    foreach ($languages as $code => $row) {
        $engine = (string) $row['engine'];
        $spec = pg_tr_engine($engine);

        if (!$spec || !$spec['ready']) {
            continue;
        }

        // Two saves at the same moment would both find no open job and open
        // one each: the check and the insert run under a lock of the
        // language and scope. A lock held longer than a few seconds is
        // another save opening that job, so this one leaves it.
        $lock = 'pg_tr_auto_' . md5($code . '|' . $scope);

        if ((int) db_value("SELECT GET_LOCK('$lock', 5)") !== 1) {
            continue;
        }

        $waiting = (int) db_value("SELECT COUNT(*) FROM translation_jobs
            WHERE language = '" . e($code) . "' AND scope = '" . e($scope) . "' AND status IN ('queued', 'sent', 'running')");

        $several = (preg_match('/^(menu|records):/', (string) $scope) === 1);
        $pending = (($waiting > 0) && !$several) ? array() : pg_tr_pending_string_ids($code, $owners);

        if ($pending && ($waiting > 0)) {
            $pending = array_diff($pending, array_map('intval', (array) db_values("SELECT i.string_id
                FROM translation_job_items i
                INNER JOIN translation_jobs j ON j.id = i.job_id
                WHERE j.language = '" . e($code) . "' AND j.scope = '" . e($scope) . "' AND j.status IN ('queued', 'sent', 'running')")));
        }

        if ($pending) {
            pg_tr_job_create($code, $engine, $scope, $pending, $user_id);
            $opened++;

            if ($engine === 'claude') {
                $claude = true;
            }
        }

        db_value("SELECT RELEASE_LOCK('$lock')");
    }

    if ($claude) {
        pg_tr_claude_dispatch();
    }

    return $opened;
}

/**
 * The next batch of a browser engine's job, with the source language it
 * translates from. For the Translator API (chrome) the waiting texts are
 * split into the runs it translates; the browser's language model
 * (chrome_ai) takes each text whole, with where it stands and the glossary
 * lines that touch it (pg_tr_ai_entry()), a few at a time because it
 * answers in seconds rather than milliseconds.
 *
 * @return array('job' => row, 'items' => array of array(string_id, format, runs)
 *               or, for chrome_ai, array(string_id, request))
 */
function pg_tr_job_package($job_id, $limit = 40)
{
    $job = pg_tr_job_get($job_id);
    $items = array();

    if (!$job) {
        return array('job' => null, 'items' => $items, 'source' => pg_tr_source_language());
    }

    if ($job['engine'] === 'chrome_ai') {
        $waiting = pg_tr_job_waiting($job_id, min((int) $limit, 8));

        foreach ($waiting ? pg_tr_package_items($waiting, $job['language']) : array() as $item) {
            $request = pg_tr_ai_entry($item);
            unset($request['id']);

            $items[] = array('string_id' => $item['string_id'], 'request' => $request);
        }

        return array('job' => $job, 'items' => $items, 'source' => pg_tr_source_language());
    }

    $keep_terms = pg_tr_keep_terms($job['language']);

    foreach (pg_tr_job_waiting($job_id, $limit) as $string) {
        $pieces = pg_tr_runs_split($string['source_text'], $string['format'], $keep_terms);

        $items[] = array(
            'string_id' => (int) $string['id'],
            'format'    => $string['format'],
            'runs'      => pg_tr_runs_only($pieces),
        );
    }

    return array('job' => $job, 'items' => $items, 'source' => pg_tr_source_language());
}

/**
 * Answers from a browser engine: the translated runs of each item are joined
 * back around the fixed pieces, checked and written.
 *
 * @param int    $job_id
 * @param array  $results array of array(string_id, runs => array, error => string)
 * @param int    $user_id
 * @return array('done' => int, 'failed' => int, 'finished' => bool)
 */
function pg_tr_job_results($job_id, $results, $user_id = 0)
{
    $job = pg_tr_job_get($job_id);
    $summary = array('done' => 0, 'failed' => 0, 'finished' => false);

    if (!$job || !in_array($job['status'], array('queued', 'sent', 'running'), true)) {
        $summary['finished'] = true;
        return $summary;
    }

    $keep_terms = pg_tr_keep_terms($job['language']);

    foreach ((array) $results as $item) {
        if (!is_array($item) || empty($item['string_id'])) {
            continue;
        }

        $string_id = (int) $item['string_id'];
        $string = db_item("SELECT * FROM translation_strings WHERE id = '$string_id' LIMIT 1");

        if (!is_array($string)) {
            continue;
        }

        // The browser's language model answers with the whole text; the
        // checks of pg_tr_accept_result() stand in for the joining.
        $whole = ($job['engine'] === 'chrome_ai');

        if (!empty($item['error']) || ($whole ? (!isset($item['text']) || !is_string($item['text'])) : (!isset($item['runs']) || !is_array($item['runs'])))) {
            pg_tr_job_item_done($job_id, $string_id, 'failed', !empty($item['error']) ? (string) $item['error'] : 'no answer');
            $summary['failed']++;
            continue;
        }

        if ($whole) {
            // The neighbour's translation in place of the text's own: the
            // browser is not asked again, the answer is marked for a look.
            $package = pg_tr_package_items(array($string), $job['language']);
            $accepted = pg_tr_accept_result($string, $job['language'], $item['text'], $job['engine'], $user_id, pg_tr_answer_is_beside($package[0], $item['text']));

            if ($accepted['ok']) {
                pg_tr_job_item_done($job_id, $string_id, 'done');
                $summary['done']++;
            } else {
                pg_tr_job_item_done($job_id, $string_id, 'failed', $accepted['error']);
                $summary['failed']++;
            }

            continue;
        }

        $pieces = pg_tr_runs_split($string['source_text'], $string['format'], $keep_terms);
        $joined = pg_tr_runs_join($pieces, $item['runs'], $string['format']);

        if ($joined === false) {
            pg_tr_job_item_done($job_id, $string_id, 'failed', 'runs');
            $summary['failed']++;
            continue;
        }

        $accepted = pg_tr_accept_result($string, $job['language'], $joined, $job['engine'], $user_id);

        if ($accepted['ok']) {
            pg_tr_job_item_done($job_id, $string_id, 'done');
            $summary['done']++;
        } else {
            pg_tr_job_item_done($job_id, $string_id, 'failed', $accepted['error']);
            $summary['failed']++;
        }
    }

    $summary['finished'] = (pg_tr_job_close_if_complete($job_id) !== '');

    return $summary;
}

/* ---------------------------------------------------------------------------
   CSV
   --------------------------------------------------------------------------- */

/**
 * The texts of a scope as CSV: hash, status, source, translation. The hash
 * is the key an import is matched on, so a text that changed in the meantime
 * is not overwritten by an old row.
 *
 * @return string
 */
function pg_tr_csv_export($language, $scope = 'all', $only_pending = false)
{
    $owners = pg_tr_scope_owners($scope);
    $where = pg_tr_owner_where($owners);

    $rows = db_items("SELECT DISTINCT s.id, s.hash, s.source_text, s.format, t.text, t.status
                      FROM translation_uses u
                      INNER JOIN translation_strings s ON s.id = u.string_id
                      LEFT JOIN translations t ON t.string_id = s.id AND t.language = '" . e($language) . "'
                      WHERE u.string_id > 0" . ($where !== '' ? " AND ($where)" : '') . ($only_pending ? ' AND t.id IS NULL' : '') . "
                      ORDER BY s.id");

    return pg_tr_csv_build(is_array($rows) ? $rows : array(), $language);
}

/**
 * The export file of a set of rows (hash, format, source_text, text,
 * status; text null for a text not translated yet): a byte order mark, then
 * semicolon lines (pg_csv_export_line()), which a spreadsheet, Export to
 * Excel and the import (pg_csv_row_read()) all read alike.
 *
 * The last column marks the translation as it was exported (pg_tr_csv_mark()).
 *
 * @param array  $rows
 * @param string $language
 * @return string
 */
function pg_tr_csv_build($rows, $language = '')
{
    $csv = "\xEF\xBB\xBF" . pg_csv_export_line(array('hash', 'format', 'status', 'source', 'translation', 'exported'), array(), ';');

    foreach ((array) $rows as $row) {
        $csv .= pg_csv_export_line(array(
            $row['hash'],
            $row['format'],
            ($row['text'] === null) ? 'pending' : $row['status'],
            $row['source_text'],
            (string) $row['text'],
            ($row['text'] === null) ? '' : pg_tr_csv_mark($language, $row['text']),
        ), array(3, 4), ';');
    }

    return $csv;
}

/**
 * The mark of an exported translation: what a row says of the wording it
 * left with. Line breaks and spaces at the ends are left out of it, as a
 * spreadsheet may rewrite them; the language is part of it, so a file read
 * into another language is written there as any other.
 *
 * @param string $language
 * @param string $text
 * @return string 40 hexadecimal characters
 */
function pg_tr_csv_mark($language, $text)
{
    return sha1($language . '|' . trim(str_replace(array("\r\n", "\r"), "\n", (string) $text)));
}

/**
 * Whether a row still carries the wording it was exported with. False for a
 * file without the mark, and for a mark that belongs to another row.
 *
 * @param string $mark        the row's "exported" cell
 * @param string $language
 * @param string $translation the row's translation, its formula guard taken off
 * @return bool
 */
function pg_tr_csv_row_untouched($mark, $language, $translation)
{
    return strtolower(trim((string) $mark)) === pg_tr_csv_mark($language, $translation);
}

/**
 * Reads a CSV written by pg_tr_csv_export() (or one shaped like it) and
 * writes the translations it carries. Rows are matched by hash; a row whose
 * hash no text of the site has any more is counted as stale; an empty translation and a row
 * with no cell filled in are skipped. A refused row is counted as rejected
 * and named in 'problems' with its file line and reason. A file without the
 * hash or translation column writes nothing and says so in 'error', as does
 * one whose copy does not fit the temporary folder and one that cannot be in
 * the character set $encoding, picked on the form ('' for none); 'read' says
 * what the file was read as (pg_csv_read_state()).
 * Imported texts are written as reviewed unless $as_machine says otherwise.
 * A row whose translation is the one already stored is counted as unchanged
 * and not written: the export lists every text, so a file sent back after a
 * few fixes carries every other row untouched, and writing those would mark
 * unread machine translations reviewed (or reviewed ones machine) and
 * relabel them as imported. So is a row that still carries the wording it
 * was exported with, when the stored translation was changed since: the later
 * correction stays.
 *
 * @return array('written' => int, 'unchanged' => int, 'skipped' => int, 'stale' => int,
 *               'rejected' => int, 'problems' => array of string, 'error' => string, 'read' => array)
 */
function pg_tr_csv_import($language, $csv, $user_id = 0, $as_machine = false, $encoding = '')
{
    $summary = array('written' => 0, 'unchanged' => 0, 'skipped' => 0, 'stale' => 0, 'rejected' => 0, 'problems' => array(), 'error' => '', 'read' => null);
    $missing_columns = lang('The file has no hash and translation columns. Import a file the Export CSV button wrote.');
    $delimiter = ';';
    $handle = pg_tr_csv_import_open($csv, $delimiter, $encoding, $summary['read']);

    if (!$handle) {
        $summary['error'] = pg_csv_open_message($summary['read']['error'], $summary['read']);
        return $summary;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/csv_row_read.php');
    $header = pg_csv_row_read($handle, $delimiter);

    if (!is_array($header)) {
        fclose($handle);
        $summary['error'] = $missing_columns;
        return $summary;
    }

    $columns = array_flip(array_map('strtolower', array_map('trim', array_map('strval', $header))));

    if (!isset($columns['hash']) || !isset($columns['translation'])) {
        fclose($handle);
        $summary['error'] = $missing_columns;
        return $summary;
    }

    // The file line a row starts on: a quoted cell can hold line breaks, so a
    // row can take more than one line.
    $next_line = 2 + preg_match_all('/\r\n?|\n/', implode('', $header));

    while (($row = pg_csv_row_read($handle, $delimiter, count($header))) !== false) {
        $line = $next_line;
        $next_line += 1 + preg_match_all('/\r\n?|\n/', implode('', (array) $row));

        // A blank line, or a row of empty cells a spreadsheet writes.
        if (trim(implode('', (array) $row)) === '') {
            $summary['skipped']++;
            continue;
        }

        $hash = isset($row[$columns['hash']]) ? trim((string) $row[$columns['hash']]) : '';
        $translation = isset($row[$columns['translation']]) ? pg_csv_formula_unguard($row[$columns['translation']]) : '';

        if (!preg_match('/^[0-9a-f]{40}$/', $hash)) {
            $summary['rejected']++;
            $summary['problems'][] = pg_tr_csv_import_problem($line, lang('the hash is not one an export wrote (40 characters, 0-9 and a-f)'));
            continue;
        }

        if (trim($translation) === '') {
            $summary['skipped']++;
            continue;
        }

        $strings = pg_tr_strings_by_hash(array($hash), true);

        if (!isset($strings[$hash])) {
            $summary['stale']++;
            continue;
        }

        $string = $strings[$hash];
        $clean = pg_tr_sanitize_incoming($translation, $string['format']);
        $check = pg_tr_result_check($string['source_text'], $clean, $string['format'], pg_tr_keep_terms($language));

        if (!$check['ok']) {
            $summary['rejected']++;
            $summary['problems'][] = pg_tr_csv_import_problem($line, pg_tr_csv_import_reason($check['error']));
            continue;
        }

        $stored = db_value("SELECT text FROM translations WHERE string_id = '" . (int) $string['id'] . "' AND language = '" . e($language) . "' LIMIT 1");

        if (pg_tr_csv_import_unchanged($stored, $clean) || (($stored !== null) && pg_tr_csv_row_untouched(isset($columns['exported']) && isset($row[$columns['exported']]) ? $row[$columns['exported']] : '', $language, $translation))) {
            $summary['unchanged']++;
            continue;
        }

        pg_tr_save_translation((int) $string['id'], $language, $clean, 'import', $as_machine ? 'machine' : 'reviewed', $user_id, $check['suspicious'] ? 1 : 0, true);
        $summary['written']++;
    }

    fclose($handle);

    return $summary;
}

/**
 * A read handle on an imported translations file, at its header line, and
 * the separator that line uses ($delimiter: the semicolon, the comma or the
 * tab, pg_csv_separator()). A UTF-16 file with a byte order mark (Excel's
 * "Unicode Text") is converted to UTF-8 first. The byte order mark is
 * stepped over, a file whose first line break is a lone CR has its CRs read
 * as line breaks, and
 * a file that is not UTF-8 in its country's code page (pg_csv_utf8_handle()),
 * as the other importers read a file Excel saved. Before, such a file wrote
 * each Turkish translation cut at its first letter outside ASCII, and a tab
 * or CR file was refused as having no hash column.
 *
 * The text is in memory already and is read from there, so only a file with
 * a line that is not UTF-8, which is copied, needs the temporary folder.
 *
 * @param string $csv
 * @param string $delimiter set to the separator
 * @param string $encoding the character set a person picked, '' for none; a
 *                         byte order mark wins over it
 * @param array|null $read set to what was read (pg_csv_read_state())
 * @return resource|false false when the copy does not fit or the pick is
 *                        refused, with the reason in $read
 */
function pg_tr_csv_import_open($csv, &$delimiter, $encoding = '', &$read = null)
{
    $csv = (string) $csv;

    if (pg_csv_picked_set($encoding) === null) {
        $read = pg_csv_read_state('', 'pick', 'set');
        return false;
    }

    // Excel's "Unicode Text" is UTF-16 with a byte order mark: it becomes
    // UTF-8 first, since the CR fix below would split its code units.
    $utf16 = pg_csv_utf16_mark_encoding($csv);

    if ($utf16 !== '') {
        $csv = (string) mb_convert_encoding(substr($csv, 2), 'UTF-8', $utf16);
        $encoding = '';
    }

    if (substr($csv, 0, 3) === "\xEF\xBB\xBF") {
        $csv = substr($csv, 3);
        $encoding = '';
    }

    $cr = strpos($csv, "\r");
    $lf = strpos($csv, "\n");

    if (($cr !== false) && (($lf === false) || ($lf > $cr + 1))) {
        $csv = (string) preg_replace('/\r(?!\n)/', "\n", $csv);
    }

    $handle = fopen('php://memory', 'w+');

    if (!pg_stream_write_all($handle, $csv)) {
        fclose($handle);
        $read = pg_csv_read_state('', '', 'write');
        return false;
    }

    rewind($handle);

    $handle = pg_csv_utf8_handle($handle, $encoding, $read);

    if (!$handle) {
        return false;
    }

    $delimiter = pg_csv_read_separator($handle);

    return $handle;
}

/**
 * Whether a CSV row's cleaned translation is the text already stored for
 * its language ($stored null: none stored yet).
 *
 * @param string|null $stored
 * @param string      $clean
 * @return bool
 */
function pg_tr_csv_import_unchanged($stored, $clean)
{
    return ($stored !== null) && ((string) $stored === (string) $clean);
}

/**
 * One rejected CSV row as the import screen lists it: "Line n: reason".
 */
function pg_tr_csv_import_problem($line, $reason)
{
    return lang(array('string' => 'Line {var:1}: {var:2}', 'vars' => array((int) $line, $reason)));
}

/**
 * The reason pg_tr_result_check() refused a translation, in words.
 */
function pg_tr_csv_import_reason($error)
{
    switch ((string) $error) {
        case 'placeholders':
            return lang('the translation drops or changes a placeholder of the text (a {var:N} or ^^field^^ token)');

        case 'markup':
            return lang('the translation does not keep the tags of the text');

        case 'empty':
            return lang('the translation shows nothing: it is empty, or has only spaces or invisible characters, once unsafe markup is removed');
    }

    return lang('the translation was refused');
}
