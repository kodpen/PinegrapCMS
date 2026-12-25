<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Nightly SEO score recalculation. It should be run by a cron job, like
// job.php.
//
// Everything is invalidated first, then recomputed. The full pass is not
// redundant work: the uniqueness checks (duplicated titles and descriptions)
// depend on every other row, so a row whose own fields never changed can
// still be stale because a different row started or stopped sharing its
// title. Editing screens only mark the row they save; this pass is what
// keeps everyone else honest.
//
// The stale flag itself is the cursor. A run that hits the time budget leaves
// the remaining rows marked stale, and the next run - or the list screens,
// or the refresh button - continues from exactly there. No bookkeeping
// column, nothing to reset after a crash.

require('init.php');
require_once(dirname(__FILE__) . '/seo.php');

// The scheduler (CLI or the job.php dispatcher) has no session. A web request
// must come from a signed-in manager, the same gate the scheduled jobs
// settings sit behind; without it anybody could start the job from a browser.
if (!pg_cron_is_background_run()) {
    $user = validate_user();
    validate_area_access($user, 'manager');

    // The pass reads no session. Closed so the manager's other panel
    // requests do not wait on the session lock for the whole run.
    session_write_close();
}

// Nothing to do before the upgrade that added the columns. Without this the
// three invalidating UPDATEs below would run every night for a pass that
// pg_seo_recalculate() then declines to perform.
if (!pg_seo_schema_ready()) {
    pg_cron_ran('seo_score_job');
    exit;
}

$total_processed = 0;
$total_remaining = 0;

// Days after which a record is rescored even if nothing edited it. Shares the
// structure job's setting: both exist for the same reason, that a record can
// stop being correct because something else changed.
$full_refresh_days = defined('SEO_ANALYZE_FULL_REFRESH_DAYS') ? (int) SEO_ANALYZE_FULL_REFRESH_DAYS : 7;

// Products before pages on purpose: a catalog page's score is derived from
// the scores of the products it lists, so the sources have to be fresh
// before the pages that read them are computed.
$types = array();

// Product and group scores only matter when the store is on. The columns
// exist either way, but scoring records the operator cannot see would only
// produce numbers nobody acts on.
if (defined('ECOMMERCE') && (ECOMMERCE == true)) {
    $types[] = 'product';
    $types[] = 'product_group';
}

$types[] = 'page';

foreach ($types as $type) {
    if ($type == 'page') {
        $table = 'page';
    } elseif ($type == 'product') {
        $table = 'products';
    } else {
        $table = 'product_groups';
    }

    // Only start a fresh full pass when the previous one finished; otherwise
    // continue the leftover stale rows so repeated runs converge instead of
    // starting over every night on a site too large for one budget.
    //
    // The refresh is driven off seo_checked_at rather than by blanking the
    // whole column: the pass exists because uniqueness is a cross-row
    // property and a record can go stale without being touched, but marking
    // every row stale at once used to be indistinguishable from "never
    // scored" on screen, so the morning after a big site showed dashes
    // instead of the perfectly good scores it already had.
    if (!db_value("SELECT COUNT(*) FROM `" . $table . "` WHERE seo_analysis_current = 0")) {

        $refresh_before = time() - ($full_refresh_days * 86400);

        db(
            "UPDATE `" . $table . "`
            SET seo_analysis_current = 0
            WHERE seo_checked_at < '" . (int) $refresh_before . "'");
    }

    // Queue records whose measured speed moved, before the pass that reads it.
    // Speed changes without anyone editing anything, so nothing else would
    // mark these stale until the periodic full refresh came round.
    pg_seo_refresh_speed($type);

    // And products whose picture's file was deleted or put back since.
    pg_seo_refresh_pictures($type);

    // Each type's minute is capped by what is left of the process's time
    // limit (pg_cron_time_left()): under the general job the passes before
    // this one have spent part of it, and three uncapped minutes outlasted a
    // runner's limit, ending the run before the pages were reached and
    // before the run was recorded.
    $run = pg_seo_recalculate($type, null, pg_cron_time_left(60));

    $total_processed += $run['processed'];
    $total_remaining += $run['remaining'];
}

// Public records (blog posts, collection records) are scored when the
// structure job audits them, since their title and description come from the
// rendered record page. Here only the speed half can move without a render:
// their record page's measured speed.
if (pg_schema_has('seo_record')) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo_record.php');
    $total_processed += pg_seo_record_recompose();
}

// If at least one record was processed, then log activity.
if ($total_processed) {

    $plural_suffix = '';

    if ($total_processed > 1) {
        $plural_suffix = 's';
    }

    log_activity(lang(array(
        'string' => 'nightly job recalculated the SEO score of {var:1} record{suffix:1}',
        'vars' => $total_processed,
        'suffix' => $plural_suffix)), '');
}

// Recorded as run only when the queue is empty; with records left (a pass
// stops at 500 rows a type, or at its budget) the job is due again in a
// minute instead of tomorrow, as the structure job does. Before, a large
// catalogue after its weekly refresh took a night per 500 records.
if ($total_remaining > 0) {
    pg_cron_due_again('seo_score_job', 60);
} else {
    pg_cron_ran('seo_score_job');
}
