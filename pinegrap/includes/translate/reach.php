<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Front-end translation - whose texts a reader of the translation store is
 * told: a text form records use is read by whoever may read those records.
 * Every function takes the condition of pg_tr_reach_where(); '' stands for a
 * reader who may read every record and leaves the answer as it is.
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
 * The condition on translation_uses u that keeps a query to the uses whose
 * owner can be told: a use can outlive the page or the record it names.
 *
 * @return string SQL
 */
function pg_tr_reach_known()
{
    return "((u.owner_type NOT IN ('page', 'page_seo') OR EXISTS (SELECT 1 FROM page WHERE page.page_id = u.owner_id))"
        . " AND (u.owner_type <> 'form_records' OR EXISTS (SELECT 1 FROM forms"
        // A record's field reads "r<record>:<field>".
        . " WHERE forms.id = CAST(SUBSTRING_INDEX(SUBSTRING(u.field, 2), ':', 1) AS UNSIGNED) AND forms.page_id = u.owner_id)))";
}

/**
 * Whether a reach leaves out no form's records, so that counts and updates
 * need no narrowing; the texts themselves still ask for a use.
 *
 * @param string $reach
 * @return bool
 */
function pg_tr_reach_every($reach)
{
    return ($reach === '') || ($reach === pg_tr_reach_known());
}

/**
 * The condition on translation_uses u that keeps a query to the uses a
 * reader may be told of. A text no such use holds is not given out. Which forms' records an account opens is
 * api_form_owner_filter()'s answer, the one the submissions are read by.
 *
 * @param bool       $may_read_forms whether submissions are open to the reader at all
 * @param array|null $owner          id and role of the account read for
 * @return string SQL
 */
function pg_tr_reach_where($may_read_forms, $owner)
{
    if (!$may_read_forms || !is_array($owner) || !isset($owner['id'], $owner['role'])) {
        return "(u.owner_type <> 'form_records' AND " . pg_tr_reach_known() . ')';
    }

    if (!function_exists('api_form_owner_filter')) {
        pg_api_panel_require('scopes');
        require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');
    }

    $forms = api_form_owner_filter($owner, 'u.owner_id');

    return ($forms === '') ? pg_tr_reach_known() : "((u.owner_type <> 'form_records' OR (" . $forms . ')) AND ' . pg_tr_reach_known() . ')';
}

/**
 * pg_tr_owner_where() of some owners, the uses out of reach left out.
 *
 * @param array  $owners empty for the whole site
 * @param string $reach
 * @return string SQL on translation_uses u, in brackets
 */
function pg_tr_reach_owner_where($owners, $reach)
{
    $where = pg_tr_owner_where($owners);

    return '((' . (($where !== '') ? $where : '0 = 1') . ')' . (($reach !== '') ? ' AND ' . $reach : '') . ')';
}

/**
 * The texts among the given ones that have a use in reach, of the given
 * owners when there are any named.
 *
 * @param array      $string_ids
 * @param string     $reach
 * @param array|null $owners     null for a use anywhere, array() for the whole site
 * @return int[]
 */
function pg_tr_reach_ids($string_ids, $reach, $owners = null)
{
    $string_ids = array_values(array_unique(array_map('intval', (array) $string_ids)));

    if ($reach === '') {
        return $string_ids;
    }

    $where = ($owners === null) ? $reach : pg_tr_reach_owner_where($owners, $reach);
    $told = array();

    foreach (array_chunk($string_ids, 500) as $chunk) {
        foreach ((array) db_values("SELECT DISTINCT u.string_id FROM translation_uses u
            WHERE u.string_id IN (" . implode(',', $chunk) . ") AND " . $where) as $id) {
            $told[(int) $id] = true;
        }
    }

    return array_values(array_filter($string_ids, function ($id) use ($told) {
        return isset($told[$id]);
    }));
}

/**
 * The rows of pg_tr_strings_by_hash() that have a use in reach.
 *
 * @param array  $strings hash => row
 * @param string $reach
 * @return array hash => row
 */
function pg_tr_reach_strings($strings, $reach)
{
    if (($reach === '') || !$strings) {
        return $strings;
    }

    $told = array_flip(pg_tr_reach_ids(array_column($strings, 'id'), $reach));

    return array_filter($strings, function ($string) use ($told) {
        return isset($told[(int) $string['id']]);
    });
}

/**
 * Whether a text is known by records out of reach alone. A text nothing uses
 * any more is not.
 *
 * @param int    $string_id
 * @param string $reach
 * @return bool
 */
function pg_tr_reach_withheld($string_id, $reach)
{
    return !pg_tr_reach_every($reach) && !pg_tr_reach_ids(array($string_id), $reach)
        && ((int) db_value("SELECT COUNT(*) FROM translation_uses u WHERE u.owner_type = 'form_records' AND u.string_id = '" . (int) $string_id . "'") > 0);
}

/**
 * Marks the machine translations of a scope reviewed, as pg_tr_review_all()
 * does, for the texts in reach.
 *
 * @param string $language
 * @param string $scope
 * @param int    $user_id
 * @param string $reach
 * @param bool   $count_only change nothing, only say how many
 * @return int how many
 */
function pg_tr_reach_review_all($language, $scope, $user_id, $reach, $count_only = false)
{
    if (pg_tr_reach_every($reach)) {
        return $count_only ? pg_tr_review_all_count($language, $scope) : pg_tr_review_all($language, $scope, $user_id);
    }

    $where = pg_tr_review_all_where($language, $scope);
    $ids = pg_tr_reach_ids((array) db_values('SELECT t.string_id FROM translations t WHERE ' . $where), $reach, pg_tr_scope_owners($scope));

    if ($count_only) {
        return count($ids);
    }

    $changed = 0;

    foreach (array_chunk($ids, 500) as $chunk) {
        db("UPDATE translations t SET t.status = 'reviewed', t.updated_by = '" . ((int) $user_id) . "', t.updated_at = '" . time() . "'
            WHERE t.string_id IN (" . implode(',', $chunk) . ') AND ' . $where);

        $changed += max(0, (int) mysqli_affected_rows(db::$con));
    }

    if ($changed > 0) {
        pg_tr_invalidate_pages($language, 0, false);
    }

    return $changed;
}

/**
 * The condition on translation_job_items i for an update's texts in reach.
 *
 * @param string $reach
 * @return string SQL
 */
function pg_tr_reach_item_where($reach)
{
    return ($reach === '') ? '1 = 1' : 'EXISTS (SELECT 1 FROM translation_uses u WHERE u.string_id = i.string_id AND ' . $reach . ')';
}

/**
 * The condition on translation_jobs for the updates a reader is told of: the
 * ones that hold a text in reach and were not opened for records.
 *
 * @param string $reach
 * @param string $status of an item the update has to have in reach, '' for any
 * @return string SQL
 */
function pg_tr_reach_job_where($reach, $status = '')
{
    if (pg_tr_reach_every($reach)) {
        return '1 = 1';
    }

    return "(translation_jobs.scope NOT LIKE 'record:%' AND translation_jobs.scope NOT LIKE 'records:%'
        AND EXISTS (SELECT 1 FROM translation_job_items i WHERE i.job_id = translation_jobs.id"
        . (($status !== '') ? " AND i.status = '" . e($status) . "'" : '') . ' AND ' . pg_tr_reach_item_where($reach) . '))';
}

/**
 * Updates as a reader is told them: their texts counted as far as they are in
 * reach, and an update pg_tr_reach_job_where() leaves out not among them.
 *
 * @param array[] $jobs  translation_jobs rows
 * @param string  $reach
 * @return array[] the rows, with 'waiting' and 'skipped' where they were counted
 */
function pg_tr_reach_jobs($jobs, $reach)
{
    $jobs = array_values((array) $jobs);

    if (pg_tr_reach_every($reach) || !$jobs) {
        return $jobs;
    }

    $counts = array();

    foreach ((array) db_items("SELECT i.job_id, COUNT(*) AS total,
            SUM(CASE WHEN i.status IN ('done', 'skipped') THEN 1 ELSE 0 END) AS done_count,
            SUM(CASE WHEN i.status = 'failed' THEN 1 ELSE 0 END) AS failed_count,
            SUM(CASE WHEN i.status = 'waiting' THEN 1 ELSE 0 END) AS waiting,
            SUM(CASE WHEN i.status = 'skipped' THEN 1 ELSE 0 END) AS skipped
        FROM translation_job_items i
        WHERE i.job_id IN (" . implode(',', array_map('intval', array_column($jobs, 'id'))) . ') AND ' . pg_tr_reach_item_where($reach) . '
        GROUP BY i.job_id') as $row) {
        $counts[(int) $row['job_id']] = array_map('intval', array_diff_key($row, array('job_id' => 1)));
    }

    $told = array();

    foreach ($jobs as $job) {
        if (isset($counts[(int) $job['id']]) && !preg_match('/^records?:/', (string) $job['scope'])) {
            $told[] = $counts[(int) $job['id']] + $job;
        }
    }

    return $told;
}

/**
 * Closes as skipped what an open update of an engine holds out of the reach
 * of the application that works it, so the update ends without them; of one
 * opened for records, all of it. Skipped items count as done, as in
 * pg_tr_job_skip_translated().
 *
 * @param string $engine
 * @param string $reach
 */
function pg_tr_reach_skip_waiting($engine, $reach)
{
    if ($reach === '') {
        return;
    }

    $where = "i.status = 'waiting' AND (" . (pg_tr_reach_every($reach) ? '' : "j.scope LIKE 'record:%' OR j.scope LIKE 'records:%' OR ")
        . 'NOT ' . pg_tr_reach_item_where($reach) . ')';

    foreach ((array) db_values("SELECT DISTINCT j.id FROM translation_jobs j
        INNER JOIN translation_job_items i ON i.job_id = j.id
        WHERE j.engine = '" . e($engine) . "' AND j.status IN ('queued', 'sent', 'running') AND " . $where) as $job_id) {
        $job_id = (int) $job_id;

        db("UPDATE translation_job_items i
            INNER JOIN translation_jobs j ON j.id = i.job_id
            SET i.status = 'skipped'
            WHERE i.job_id = '$job_id' AND " . $where);

        $skipped = max(0, (int) mysqli_affected_rows(db::$con));

        if ($skipped > 0) {
            db("UPDATE translation_jobs SET done_count = done_count + $skipped WHERE id = '$job_id'");
            pg_tr_job_close_if_complete($job_id);
        }
    }
}
