<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Page revisions: one row in page_revisions (2026.11.0, 11.0.15) for every
 * publish of a visual-designer page.
 *
 * A live page publishes directly, there is no working copy; a revision is the
 * record of what was published, not a draft. pg_designer_save_page() writes
 * one after each save that changed the page (a save carried unchanged because
 * only a shared component moved writes none), the importer and the AI editor
 * name their source, and a restore is a new publish with source 'restore'.
 * Nothing is written on the editor's autosave, which is browser-local. A page
 * that has no revision when its first changing save comes (published before
 * the table arrived, or copied from another page) is first recorded as it is
 * stored (pg_page_revision_seed()), so there is no migration backfill and
 * the state before the first change can still be brought back.
 *
 * A row keeps the tree (page_tree_json, what the editor opens again), the
 * SHA-1 of the HTML drawn from it (the body is drawn again on restore, so
 * the hash is a record of what went out, not a copy of it) and the page's
 * settings as JSON (title, description, folder, flags, meta tags, structured
 * data), with who published and when. Two revisions are told apart by the
 * tree and the settings alone: the body is derived from the tree, and the
 * renderer is not deterministic (a navbar or carousel gets a fresh element
 * id on every draw), so the drawn hash differs between two draws of one tree.
 *
 * Retention is the larger of two rules, both settings on the config row: the
 * last PAGE_REVISIONS_KEEP revisions of a page are kept, and so is every
 * revision younger than PAGE_REVISIONS_DAYS days. pg_page_revisions_trim()
 * applies them to one page after its write; the general job (job.php) runs
 * the same trim over every page once a day and removes the rows of pages
 * that no longer exist, since a page is deleted on several paths and none of
 * them needs to know about this table.
 *
 * Recording never stops the save that caused it: the page is already written
 * when it runs, and a failed statement is noted in the error log.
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
 * The source labels a revision can carry: how the published tree came about.
 *
 * publish: a save from the editor or the external API; restore: a revision
 * loaded back into the editor and published again; import: the HTML, ZIP
 * or site importer, or a design template; ai: the AI editor's change;
 * bundle: a release bundle; replace: Find and Replace, over many pages.
 */
define('PG_PAGE_REVISION_SOURCES', 'publish,restore,import,ai,bundle,replace');

/**
 * The retention settings' bounds: a count between 1 and 500 revisions, a
 * period between 1 and 3650 days.
 */
define('PG_PAGE_REVISIONS_KEEP_MAX', 500);
define('PG_PAGE_REVISIONS_DAYS_MAX', 3650);

/**
 * The daily sweep's state file (job.php).
 */
define('PG_PAGE_REVISIONS_SWEEP_STATE', 'page_revisions_sweep.json');

/**
 * True when the table is in the database (2026.11.0, 11.0.15).
 *
 * @return bool
 */
function pg_page_revisions_ready()
{
    return pg_schema_has('page_revisions', 'source');
}

/**
 * Drop every revision of a page id; called right after a page row is
 * inserted. The rows of a deleted page wait for the daily sweep (no delete
 * path knows this table), and MySQL 5.7 sets AUTO_INCREMENT to MAX(id)+1 at
 * server start, so a new page can be given the id of a page deleted at the
 * top of the table: without this its History would list the old page's
 * revisions and the sweep would never see them as orphans.
 *
 * @param int $page_id
 * @return int Rows removed.
 */
function pg_page_revisions_forget($page_id)
{
    $page_id = (int) $page_id;

    if ($page_id <= 0 || !pg_page_revisions_ready()) {
        return 0;
    }

    if (!db_q("DELETE FROM page_revisions WHERE page_id = ?", array($page_id))) {
        return 0;
    }

    return max(0, (int) mysqli_affected_rows(db::$con));
}

/**
 * The source labels, as a list.
 *
 * @return array<int,string>
 */
function pg_page_revision_sources()
{
    return explode(',', PG_PAGE_REVISION_SOURCES);
}

/**
 * A source label as the table takes it: a known label, 'publish' otherwise.
 *
 * @param string $source
 * @return string
 */
function pg_page_revision_source($source)
{
    $source = strtolower(trim((string) $source));

    return in_array($source, pg_page_revision_sources(), true) ? $source : 'publish';
}

/**
 * The retention rules, clamped: how many revisions of a page are kept
 * whatever their age, and for how many days a revision is kept whatever its
 * place in the list. Read from the constants init.php defines from the
 * config row; the defaults stand where the columns are not there yet.
 *
 * @param int|null $keep override, for the pure tests
 * @param int|null $days override
 * @return array keep, days
 */
function pg_page_revisions_retention($keep = null, $days = null)
{
    if ($keep === null) {
        $keep = defined('PAGE_REVISIONS_KEEP') ? (int) PAGE_REVISIONS_KEEP : 30;
    }

    if ($days === null) {
        $days = defined('PAGE_REVISIONS_DAYS') ? (int) PAGE_REVISIONS_DAYS : 90;
    }

    return array(
        'keep' => max(1, min(PG_PAGE_REVISIONS_KEEP_MAX, (int) $keep)),
        'days' => max(1, min(PG_PAGE_REVISIONS_DAYS_MAX, (int) $days)),
    );
}

/**
 * The page settings a revision records, read from a page row: everything a
 * save writes besides the tree, so a revision says what the page was called,
 * where it lived and how it was flagged when that tree went live. Columns a
 * database does not have yet are left out, so the snapshot never asks for
 * more than the row carries.
 *
 * @param array $row a page row, as SELECT * returns it
 * @return array
 */
function pg_page_revision_settings_from_row($row)
{
    $columns = array(
        'page_name', 'page_folder', 'page_title', 'page_meta_description',
        'page_search', 'page_search_keywords', 'sitemap', 'noindex', 'nofollow', 'page_home',
        'comments', 'comments_label', 'comments_allow_new_comments', 'comments_rating',
        'comments_automatic_publish', 'comments_show_submitted_date_and_time',
        'comments_require_login_to_comment', 'comments_submitter_email_page_id',
        'comments_submitter_email_subject', 'comments_administrator_email_to_email_address',
        'comments_watcher_email_page_id', 'comments_watcher_email_subject',
        'comments_allow_file_attachments', 'comments_allow_user_to_select_name', 'comments_message',
        'comments_disallow_new_comment_message', 'comments_watchers_managed_by_submitter',
        'page_meta_tags', 'custom_jsonld', 'canonical_url', 'noarchive', 'max_snippet',
    );

    $out = array();

    if (!is_array($row)) {
        return $out;
    }

    foreach ($columns as $column) {
        if (array_key_exists($column, $row)) {
            $out[$column] = ($row[$column] === null) ? '' : (string) $row[$column];
        }
    }

    return $out;
}

/**
 * The settings of a page now, for the revision being written.
 *
 * @param int $page_id
 * @return array
 */
function pg_page_revision_settings($page_id)
{
    $row = db_item("SELECT * FROM page WHERE page_id = '" . (int) $page_id . "' LIMIT 1");

    return pg_page_revision_settings_from_row($row);
}

/**
 * The settings of a page's kept revisions, as stored, newest first.
 *
 * @param int $page_id
 * @return string[] JSON texts
 */
function pg_page_revision_settings_kept($page_id)
{
    if (((int) $page_id <= 0) || !pg_page_revisions_ready()) {
        return array();
    }

    return array_column((array) db_items(
        "SELECT settings_json FROM page_revisions WHERE page_id = '" . (int) $page_id . "' ORDER BY revision_no DESC"), 'settings_json');
}

/**
 * Whether one of a page's revisions was saved on the site, outside the
 * Drafts folder, under a name. Pure.
 *
 * @param string[] $settings pg_page_revision_settings_kept()
 * @param string   $name
 * @param int      $drafts   the Drafts folder
 * @return bool
 */
function pg_page_was_on_site_as($settings, $name, $drafts)
{
    foreach (((int) $drafts > 0) ? (array) $settings : array() as $json) {
        $row = json_decode((string) $json, true);

        if (is_array($row) && isset($row['page_name'], $row['page_folder'])
            && (trim((string) $row['page_name']) === trim((string) $name)) && ((int) $row['page_folder'] !== (int) $drafts)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether the newest revision already records this state: the same tree and
 * the same settings. Such a save (a schedule-only save, or a settings save
 * that changed nothing the revision records) writes no row.
 *
 * The drawn HTML is not compared: it is derived from the tree, and the
 * renderer gives a navbar or carousel a fresh element id on every draw, so
 * two draws of one tree hash differently and would pass for two states.
 *
 * @param array|null $latest the newest row (tree_hash, settings_json)
 * @param string     $tree_hash
 * @param string     $settings_json
 * @return bool
 */
function pg_page_revision_identical($latest, $tree_hash, $settings_json)
{
    if (!is_array($latest)) {
        return false;
    }

    return (string) $latest['tree_hash'] === (string) $tree_hash
        && (string) $latest['settings_json'] === (string) $settings_json;
}

/**
 * The values an initial revision takes from a stored page row: the tree and
 * the body the page has now, its settings, and who last saved it and when.
 * Null when the row has no tree (a classic page, or one the designer never
 * saved): there is nothing a restore could bring back.
 *
 * @param array|null $row a page row, as SELECT * returns it
 * @param int        $now the time to date the row when the page has none
 * @return array|null style_id, tree_json, tree_hash, code_hash, settings_json, user_id, created_at
 */
function pg_page_revision_seed_values($row, $now)
{
    if (!is_array($row) || !isset($row['page_tree_json'])) {
        return null;
    }

    $tree_json = (string) $row['page_tree_json'];

    if (trim($tree_json) === '') {
        return null;
    }

    $settings   = pg_page_revision_settings_from_row($row);
    $created_at = isset($row['page_timestamp']) ? (int) $row['page_timestamp'] : 0;

    return array(
        'style_id'      => isset($row['page_style']) ? (int) $row['page_style'] : 0,
        'tree_json'     => $tree_json,
        'tree_hash'     => sha1($tree_json),
        'code_hash'     => sha1(isset($row['page_tree_code']) ? (string) $row['page_tree_code'] : ''),
        'settings_json' => (string) json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'user_id'       => isset($row['page_user']) ? (int) $row['page_user'] : 0,
        'created_at'    => ($created_at > 0) ? $created_at : (int) $now,
    );
}

/**
 * A stored page row with the tree it is opened with: a page saved before
 * the per-page tree has no page_tree_json, and the editor shows it with its
 * style's tree (pg_page_tree_sql_expr()). The 2026.4.4 copy filled only the
 * page named like its style; a page renamed since, or an orphan the editor's
 * legacy bridge linked to its style later, still keeps its tree there. The
 * style's tree, and its body when the page has none, take the empty places;
 * a tree the page holds itself is left as it is.
 *
 * @param array|null $row        a page row, as SELECT * returns it
 * @param string     $style_tree the style's tree (pg_page_tree_json())
 * @param string     $style_code the HTML drawn from it (style.style_code)
 * @return array|null the row, or null when none was given
 */
function pg_page_revision_seed_row($row, $style_tree, $style_code)
{
    if (!is_array($row)) {
        return null;
    }

    if (trim(isset($row['page_tree_json']) ? (string) $row['page_tree_json'] : '') !== '') {
        return $row;
    }

    $row['page_tree_json'] = (string) $style_tree;

    if (trim(isset($row['page_tree_code']) ? (string) $row['page_tree_code'] : '') === '') {
        $row['page_tree_code'] = (string) $style_code;
    }

    return $row;
}

/**
 * Records a page that has no revision yet as it is stored, before a save
 * writes over it: a page published before the table arrived (2026.11.0,
 * 11.0.15), or one that duplicate_page_f.php / duplicate_style.php copied
 * row by row, would otherwise have its first revision be the state after
 * the first change, with no way back to the state before it. The row is
 * revision 1 with source 'publish', dated and signed by the page's last
 * save, so the publish that follows becomes revision 2.
 *
 * Returns 1 when the row was written, 0 otherwise (table not there, the
 * page has revisions, no tree to record, or a failed statement). Two saves
 * of one page at the same moment both find no row; the unique key refuses
 * the second's revision 1, which is not an error. A write that fails on the
 * other's locks is tried again (pg_page_revision_retry_delay()).
 *
 * @param int $page_id
 * @return int
 */
function pg_page_revision_seed($page_id)
{
    $page_id = (int) $page_id;

    if ($page_id <= 0 || !pg_page_revisions_ready()) {
        return 0;
    }

    if ((int) db_value("SELECT revision_id FROM page_revisions WHERE page_id = '$page_id' LIMIT 1") > 0) {
        return 0;
    }

    $row = db_item("SELECT * FROM page WHERE page_id = '$page_id' LIMIT 1");

    // A page whose tree still lives on its style is recorded with that tree,
    // the one the editor opened and the visitor was shown.
    if (is_array($row) && trim(isset($row['page_tree_json']) ? (string) $row['page_tree_json'] : '') === ''
        && function_exists('pg_page_tree_json')) {
        $style_id = isset($row['page_style']) ? (int) $row['page_style'] : 0;
        $row = pg_page_revision_seed_row($row, pg_page_tree_json($page_id),
            (string) db_value("SELECT style_code FROM style WHERE style_id = '$style_id' LIMIT 1"));
    }

    $values = pg_page_revision_seed_values($row, time());

    if ($values === null) {
        return 0;
    }

    $errno = 0;

    for ($attempt = 1; ; $attempt++) {
        $ok = db_q(
            "INSERT INTO page_revisions
                (page_id, style_id, revision_no, page_tree_json, tree_hash, tree_code_hash, settings_json, user_id, source, created_at)
             VALUES (
                ?,
                ?,
                1,
                ?,
                ?,
                ?,
                ?,
                ?,
                'publish',
                ?)",
            array(
                (string) $page_id,
                (string) (int) $values['style_id'],
                (string) $values['tree_json'],
                (string) $values['tree_hash'],
                (string) $values['code_hash'],
                (string) $values['settings_json'],
                (string) (int) $values['user_id'],
                (string) (int) $values['created_at'],
            ));

        if ($ok) {
            return 1;
        }

        $errno = mysqli_errno(db::$con);
        $delay = pg_page_revision_retry_delay($errno, $attempt, true);

        if ($delay < 0) {
            break;
        }

        usleep($delay + mt_rand(0, $delay));
    }

    if ($errno !== 1062) {
        pg_page_revisions_log_failure('writing the initial revision of page ' . $page_id);
    }

    return 0;
}

/**
 * The revision number this request's last save of a page wrote, for a
 * caller that saves through pg_designer_save_page() without reading its
 * answer (the apply of a waiting content change). Called with a number it
 * keeps it; called without, it returns it once and forgets it (0 for none).
 *
 * @param int      $page_id
 * @param int|null $revision_no to keep; null to take
 * @return int
 */
function pg_page_revision_written($page_id, $revision_no = null)
{
    static $written = array();

    $page_id = (int) $page_id;

    if ($revision_no !== null) {
        $written[$page_id] = (int) $revision_no;

        return (int) $revision_no;
    }

    $taken = isset($written[$page_id]) ? $written[$page_id] : 0;
    unset($written[$page_id]);

    return $taken;
}

/**
 * Writes a revision of a page as it was just published. Returns the revision
 * number, or 0 when nothing was written (table not there, identical to the
 * newest revision, or a failed statement).
 *
 * @param int    $page_id
 * @param int    $style_id
 * @param string $tree_json the tree as saved (pg_designer_tree_encode())
 * @param string $tree_code the HTML drawn from it
 * @param int    $user_id
 * @param string $source    pg_page_revision_sources()
 * @return int
 */
function pg_page_revision_record($page_id, $style_id, $tree_json, $tree_code, $user_id, $source = 'publish')
{
    $page_id = (int) $page_id;

    if ($page_id <= 0 || !pg_page_revisions_ready()) {
        return 0;
    }

    $tree_json     = (string) $tree_json;
    $tree_hash     = sha1($tree_json);
    $code_hash     = sha1((string) $tree_code);
    $settings      = pg_page_revision_settings($page_id);
    $settings_json = (string) json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $source        = pg_page_revision_source($source);

    $latest = db_item(
        "SELECT revision_no, tree_hash, settings_json
         FROM page_revisions
         WHERE page_id = '$page_id'
         ORDER BY revision_no DESC
         LIMIT 1");

    // Cleared first: a save that writes no revision leaves no number behind.
    pg_page_revision_written($page_id, 0);

    if (pg_page_revision_identical($latest, $tree_hash, $settings_json)) {
        return 0;
    }

    // The number is taken in the INSERT itself, so two saves of one page at
    // the same moment cannot both read the same MAX(). The second then fails
    // on the unique key or on the first one's locks and is tried again
    // (pg_page_revision_retry_delay()); the next try reads the next number.
    for ($attempt = 1; ; $attempt++) {
        $ok = db_q(
            "INSERT INTO page_revisions
                (page_id, style_id, revision_no, page_tree_json, tree_hash, tree_code_hash, settings_json, user_id, source, created_at)
             SELECT
                ?,
                ?,
                COALESCE(MAX(revision_no), 0) + 1,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?
             FROM page_revisions
             WHERE page_id = ?",
            array(
                (string) $page_id,
                (string) (int) $style_id,
                (string) $tree_json,
                (string) $tree_hash,
                (string) $code_hash,
                (string) $settings_json,
                (string) (int) $user_id,
                (string) $source,
                (string) time(),
                (string) $page_id,
            ));

        if ($ok) {
            // The row this INSERT wrote, by its own id: MAX() could already be
            // the number of another save of the same page.
            $revision_id = (int) mysqli_insert_id(db::$con);
            $revision_no = ($revision_id > 0)
                ? (int) db_value("SELECT revision_no FROM page_revisions WHERE revision_id = '$revision_id' LIMIT 1")
                : (int) db_value("SELECT MAX(revision_no) FROM page_revisions WHERE page_id = '$page_id'");

            pg_page_revisions_trim($page_id);
            pg_page_revision_written($page_id, $revision_no);

            return $revision_no;
        }

        $delay = pg_page_revision_retry_delay(mysqli_errno(db::$con), $attempt);

        if ($delay < 0) {
            break;
        }

        // A random share on top keeps two writers that collided from
        // meeting again on the next try.
        usleep($delay + mt_rand(0, $delay));
    }

    pg_page_revisions_log_failure('writing the revision of page ' . $page_id);

    return 0;
}

/**
 * Whether a revision INSERT that failed with $errno is tried again, and how
 * long to wait first: microseconds, or -1 for no further try. Two writes of
 * one page at the same moment meet on the unique key (1062) but more often
 * on each other's locks, since the number is read from the same table:
 * InnoDB answers with a deadlock (1213) or a lock wait timeout (1205),
 * MariaDB with an auto-increment value it could not read (1467). A lock
 * error is tried again after a short wait that grows with each try; a
 * duplicate number at once, as the next try reads the next number, except
 * for the first revision ($duplicate_ends), which the other write has then
 * recorded. Four statements at most; a lock wait timeout only once more,
 * as it has already waited innodb_lock_wait_timeout (50 seconds by default).
 * Any other error is not tried again.
 *
 * @param int  $errno          mysqli_errno() of the failed statement
 * @param int  $attempt        statements run so far, the failed one included
 * @param bool $duplicate_ends true when a duplicate means the row is there
 * @return int
 */
function pg_page_revision_retry_delay($errno, $attempt, $duplicate_ends = false)
{
    $errno = (int) $errno;
    $attempt = (int) $attempt;

    if ($attempt < 1 || $attempt >= 4) {
        return -1;
    }

    if ($errno === 1062) {
        return $duplicate_ends ? -1 : 0;
    }

    if ($errno === 1205) {
        return ($attempt === 1) ? 20000 : -1;
    }

    if (in_array($errno, array(1213, 1467), true)) {
        return 20000 * $attempt;
    }

    return -1;
}

/**
 * Put a failed statement in the error log without ending the request.
 *
 * @param string $step
 * @return void
 */
function pg_page_revisions_log_failure($step)
{
    if (!function_exists('pg_error_write') || !function_exists('pg_error_entry')) {
        return;
    }

    pg_error_write(pg_error_entry(
        'warning',
        'E_USER_WARNING',
        'Page revisions: ' . $step . ' failed: ' . mysqli_error(db::$con),
        __FILE__,
        __LINE__,
        array()));
}

/**
 * Which revisions of a page have expired: the ids among `$rows` that are
 * beyond the last `$keep` revisions AND older than `$days` days. A revision
 * that either rule keeps stays; so the newest `$keep` rows never go, nor does
 * any row younger than the period, whatever their count. `$keep` 0 means the
 * rows handed in are all past the count rule already.
 *
 * @param array $rows  the page's revisions newest first: revision_id, created_at
 * @param int   $keep
 * @param int   $days
 * @param int   $now
 * @return array<int,int> revision ids to delete
 */
function pg_page_revisions_expired($rows, $keep, $days, $now)
{
    $keep   = max(0, (int) $keep);
    $cutoff = (int) $now - max(1, (int) $days) * 86400;
    $out    = array();
    $index  = 0;

    foreach ((array) $rows as $row) {
        $index++;

        if ($index <= $keep) {
            continue;
        }

        if ((int) $row['created_at'] >= $cutoff) {
            continue;
        }

        $out[] = (int) $row['revision_id'];
    }

    return $out;
}

/**
 * Removes the expired revisions of one page (pg_page_revisions_expired()).
 *
 * @param int $page_id
 * @return int rows removed
 */
function pg_page_revisions_trim($page_id)
{
    $page_id = (int) $page_id;

    if ($page_id <= 0 || !pg_page_revisions_ready()) {
        return 0;
    }

    $retention = pg_page_revisions_retention();

    // Only the rows the count rule does not protect are read: the first
    // `keep` rows of a page can never expire.
    $rows = db_items(
        "SELECT revision_id, created_at
         FROM page_revisions
         WHERE page_id = '$page_id'
         ORDER BY revision_no DESC
         LIMIT " . (int) $retention['keep'] . ", 1000");

    if (!$rows) {
        return 0;
    }

    // The rows read start after the kept ones, so the count rule has been
    // applied by the OFFSET; what is left is judged by age alone.
    $expired = pg_page_revisions_expired($rows, 0, $retention['days'], time());

    if (!$expired) {
        return 0;
    }

    db("DELETE FROM page_revisions WHERE revision_id IN (" . implode(',', $expired) . ")");

    return count($expired);
}

/**
 * The content editor whose applied change wrote this revision, or ''. Pure.
 * A change keeps the number of the revision its apply wrote
 * (`steps.revision_no`) and names that revision only: a save that changes
 * only the page settings keeps the tree, so the tree's fingerprint alone
 * would name revisions before and after it too. A change applied before the
 * number was kept is matched on its tree (`after_hash`) and on being
 * decided in the revision's second or the one after (`decided_at` is taken
 * just after the save).
 *
 * @param array $revision revision_no, tree_hash, created_at
 * @param array $changes  applied editor changes: steps (JSON), after_hash, decided_at, user_username
 * @return string
 */
function pg_page_revisions_editor($revision, $changes)
{
    $no = (int) ($revision['revision_no'] ?? 0);
    $created = (int) ($revision['created_at'] ?? 0);

    foreach ((array) $changes as $change) {
        $steps = json_decode((string) ($change['steps'] ?? ''), true);
        $written = is_array($steps) ? (int) ($steps['revision_no'] ?? 0) : 0;

        if (is_array($steps) && array_key_exists('revision_no', $steps)) {
            if ($written > 0 && $written === $no) {
                return (string) ($change['user_username'] ?? '');
            }

            continue;
        }

        $decided = (int) ($change['decided_at'] ?? 0);

        if ($decided > 0 && $created > 0 && ((string) ($change['after_hash'] ?? '') === (string) ($revision['tree_hash'] ?? ''))
            && $decided >= $created && $decided <= $created + 1) {
            return (string) ($change['user_username'] ?? '');
        }
    }

    return '';
}

/**
 * The revisions of a page, newest first, without their trees: for the
 * History panel and the API. `$before_no` pages backwards.
 *
 * @param int $page_id
 * @param int $limit
 * @param int $before_no only revisions below this number
 * @return array rows: revision_no, source, created_at, user_id, user_username, tree_code_hash, settings (decoded), size
 */
function pg_page_revisions_list($page_id, $limit = 50, $before_no = 0)
{
    $page_id = (int) $page_id;

    if ($page_id <= 0 || !pg_page_revisions_ready()) {
        return array();
    }

    $limit     = max(1, min(200, (int) $limit));
    $before_no = (int) $before_no;

    $rows = db_items(
        "SELECT
            r.revision_no, r.source, r.created_at, r.user_id, r.tree_hash, r.tree_code_hash,
            r.settings_json, LENGTH(r.page_tree_json) AS size,
            user.user_username
         FROM page_revisions AS r
         LEFT JOIN user ON user.user_id = r.user_id
         WHERE r.page_id = '$page_id'"
         . ($before_no > 0 ? " AND r.revision_no < '$before_no'" : '') . "
         ORDER BY r.revision_no DESC
         LIMIT $limit");

    $out = array();

    // A content editor's change a designer applied (includes/fn/content_proposals.php):
    // the revision is the designer's, and History names the editor beside them.
    // Only the revision that apply wrote is named (pg_page_revisions_editor()).
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/content_proposals.php');
    $editors = pg_content_proposals_ready() ? (array) db_items(
        "SELECT p.after_hash, p.steps, p.decided_at, user.user_username
         FROM design_proposals AS p
         LEFT JOIN user ON user.user_id = p.requested_by
         WHERE p.page_id = '$page_id' AND p.agent = 'editor' AND p.applied_to = 'page' AND p.after_hash <> ''") : array();

    foreach ((array) $rows as $row) {
        $settings = json_decode((string) $row['settings_json'], true);
        $by = (string) ($row['user_username'] ?? '');
        $editor = pg_page_revisions_editor($row, $editors);

        if ($editor !== '') {
            $by = pg_content_proposals_revision_by($by, $editor);
        }

        $out[] = array(
            'revision_no'    => (int) $row['revision_no'],
            'source'         => (string) $row['source'],
            'created_at'     => (int) $row['created_at'],
            'user_id'        => (int) $row['user_id'],
            'user_username'  => $by,
            'tree_code_hash' => (string) $row['tree_code_hash'],
            'settings'       => is_array($settings) ? $settings : array(),
            'size'           => (int) $row['size'],
        );
    }

    return $out;
}

/**
 * Cuts a list read with one row over the page size back to the page size
 * and tells whether older rows remain. Read `$limit + 1` rows: a list of
 * exactly `$limit` rows alone cannot tell a full last page from a page
 * with more behind it.
 *
 * @param array $rows  rows read with a limit of `$limit + 1`
 * @param int   $limit page size
 * @return array array(rows cut to `$limit`, bool more)
 */
function pg_page_revisions_page($rows, $limit)
{
    $rows  = array_values((array) $rows);
    $limit = max(1, (int) $limit);
    $more  = count($rows) > $limit;

    return array($more ? array_slice($rows, 0, $limit) : $rows, $more);
}

/**
 * One revision of a page, tree included; null when there is none.
 *
 * @param int $page_id
 * @param int $revision_no
 * @return array|null
 */
function pg_page_revision_get($page_id, $revision_no)
{
    $page_id     = (int) $page_id;
    $revision_no = (int) $revision_no;

    if ($page_id <= 0 || $revision_no <= 0 || !pg_page_revisions_ready()) {
        return null;
    }

    $row = db_item(
        "SELECT
            r.revision_id, r.page_id, r.style_id, r.revision_no, r.page_tree_json, r.tree_hash,
            r.tree_code_hash, r.settings_json, r.user_id, r.source, r.created_at,
            user.user_username
         FROM page_revisions AS r
         LEFT JOIN user ON user.user_id = r.user_id
         WHERE r.page_id = '$page_id' AND r.revision_no = '$revision_no'
         LIMIT 1");

    if (!$row) {
        return null;
    }

    $settings = json_decode((string) $row['settings_json'], true);

    return array(
        'revision_id'    => (int) $row['revision_id'],
        'page_id'        => (int) $row['page_id'],
        'style_id'       => (int) $row['style_id'],
        'revision_no'    => (int) $row['revision_no'],
        'tree_json'      => (string) $row['page_tree_json'],
        'tree_hash'      => (string) $row['tree_hash'],
        'tree_code_hash' => (string) $row['tree_code_hash'],
        'settings'       => is_array($settings) ? $settings : array(),
        'user_id'        => (int) $row['user_id'],
        'user_username'  => (string) ($row['user_username'] ?? ''),
        'source'         => (string) $row['source'],
        'created_at'     => (int) $row['created_at'],
        // What the revision needs that is no longer there, for the question
        // before it is loaded.
        'gone'           => pg_page_revision_gone($row['page_tree_json']),
    );
}

/**
 * What a tree names of the site: its shared components, id => the name they
 * were placed by, and the files of the site its pictures and videos show
 * (the src of a node), each once. Pure.
 *
 * @param mixed  $tree  decoded as arrays
 * @param string $base  the site's path (PATH)
 * @param array  $hosts pg_picture_tr_hosts()
 * @return array components, files
 */
function pg_page_revision_uses($tree, $base, $hosts)
{
    $components = array();
    $files = array();
    $stack = array($tree);

    while ($stack) {
        $node = array_pop($stack);

        if (!is_array($node)) {
            continue;
        }

        $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();

        if (($node['type'] ?? '') === 'shared_ref') {
            $id = is_scalar($props['sharedId'] ?? null) ? (int) $props['sharedId'] : 0;
            $name = is_scalar($props['sharedName'] ?? null) ? trim((string) $props['sharedName']) : '';

            if ($id > 0) {
                $components[$id] = ($name !== '') ? $name : '#' . $id;
            }

            continue;
        }

        $file = is_string($props['src'] ?? null) ? pg_picture_tr_url_name($props['src'], $base, $hosts, 'any') : '';

        if ($file !== '') {
            $files[$file] = $file;
        }

        if (!empty($node['children']) && is_array($node['children'])) {
            // Backwards, so the stack gives them in reading order.
            foreach (array_reverse($node['children']) as $child) {
                $stack[] = $child;
            }
        }
    }

    return array('components' => $components, 'files' => array_values($files));
}

/**
 * The shared components and files a revision's tree needs that the site no
 * longer has, by name: a restore cannot bring them back.
 *
 * @param string $tree_json
 * @return string[]
 */
function pg_page_revision_gone($tree_json)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    $uses = pg_page_revision_uses(json_decode((string) $tree_json, true), PATH, pg_picture_tr_hosts());
    $gone = array();

    if ($uses['components']) {
        $there = array_map('intval', (array) db_values("SELECT id FROM shared_components WHERE id IN (" . implode(',', array_keys($uses['components'])) . ")"));
        $gone = array_values(array_diff_key($uses['components'], array_flip($there)));
    }

    if ($uses['files']) {
        $there = array_map('mb_strtolower', (array) db_values("SELECT name FROM files WHERE name IN ('" . implode("','", array_map('e', $uses['files'])) . "')"));

        foreach ($uses['files'] as $file) {
            // A file that never had a row but lies in the files folder shows.
            if (!in_array(mb_strtolower($file), $there, true) && !is_file(FILE_DIRECTORY_PATH . '/' . $file)) {
                $gone[] = $file;
            }
        }
    }

    return $gone;
}

/**
 * Where the daily sweep keeps when it last finished.
 *
 * @return string
 */
function pg_page_revisions_sweep_file()
{
    return PG_FUNCTIONS_DIR . '/data/temp/' . PG_PAGE_REVISIONS_SWEEP_STATE;
}

/**
 * Whether the daily sweep is owed: it has not run in the last day.
 *
 * @return bool
 */
function pg_page_revisions_sweep_due()
{
    if (!pg_page_revisions_ready()) {
        return false;
    }

    $state = @json_decode((string) @file_get_contents(pg_page_revisions_sweep_file()), true);
    $done  = (is_array($state) && isset($state['done_at'])) ? (int) $state['done_at'] : 0;

    return $done < (time() - 86400);
}

/**
 * The pages the daily sweep trims: more revisions than the count rule keeps
 * and one older than the age rule's cutoff. Revision numbers follow time,
 * so the oldest row is past the kept ones; a page whose rows past them are
 * all young has nothing to remove and is not picked, which would keep it
 * among the first 1,000 every day and leave the pages after it untrimmed.
 *
 * @param int $keep   pg_page_revisions_retention()['keep']
 * @param int $cutoff rows created before this go
 * @return string SQL
 */
function pg_page_revisions_sweep_pages_sql($keep, $cutoff)
{
    return "SELECT page_id
         FROM page_revisions
         GROUP BY page_id
         HAVING COUNT(*) > " . (int) $keep . " AND MIN(created_at) < " . (int) $cutoff . "
         LIMIT 1000";
}

/**
 * The daily pass (job.php): the rows of pages that no longer exist go, then
 * up to 1,000 pages that have more revisions than the count rule keeps and
 * one past the age rule's cutoff are trimmed by the age rule. Writes the state file when through.
 *
 * @return array orphans, trimmed (rows removed), pages (trimmed)
 */
function pg_page_revisions_sweep()
{
    $out = array('orphans' => 0, 'trimmed' => 0, 'pages' => 0);

    if (!pg_page_revisions_ready()) {
        return $out;
    }

    // A page's rows outlive it on every delete path (the bin's purge, the
    // page screens, a design's delete); this is where they are collected.
    db("DELETE FROM page_revisions
        WHERE NOT EXISTS (SELECT 1 FROM page WHERE page.page_id = page_revisions.page_id)
        LIMIT 5000");

    $out['orphans'] = max(0, (int) mysqli_affected_rows(db::$con));

    $retention = pg_page_revisions_retention();

    $pages = db_items(pg_page_revisions_sweep_pages_sql($retention['keep'], time() - $retention['days'] * 86400));

    foreach ((array) $pages as $row) {
        $removed = pg_page_revisions_trim((int) $row['page_id']);

        if ($removed > 0) {
            $out['trimmed'] += $removed;
            $out['pages']++;
        }
    }

    @file_put_contents(pg_page_revisions_sweep_file(), json_encode(array('done_at' => time())), LOCK_EX);

    return $out;
}

/**
 * Saves a visual-designer page as it is stored but for what $changes names
 * (tree_json, page_publish_at and the rest of pg_designer_save_page()'s
 * keys), in $user's name. The one writer behind the Site API's restore and
 * publish times and behind the cards an assistant proposes them with: the
 * page's times are left out unless they are named, a page open in the
 * editor waits, since that tab's next save would put its copy back, and the
 * save's own refusals (a prototype's approval, an experiment) come back in
 * its words.
 *
 * @param array $page    pg_design_ai_page()
 * @param array $changes fields of the save
 * @param array $user    id, role, username
 * @param bool  $dry_run every check and no write
 * @return array ok, code ('' | open | unread | refused), error, saved (the save's answer)
 */
function pg_page_rewrite($page, $changes, $user, $dry_run)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_collab.php');

    $fail = function ($code, $error) {
        return array('ok' => false, 'code' => $code, 'error' => $error, 'saved' => null);
    };

    if (!pg_collab_may_edit_page('', $page['page_id'])) {
        return $fail('open', lang('Somebody has this page open in the Page Design Studio. Try again when they are done, or make the change there.'));
    }

    $fields = pg_design_ai_page_fields($page);

    if (!$fields) {
        return $fail('unread', lang('The page could not be read.'));
    }

    // The editor's copy of a stored time is rounded to the minute: a time
    // not named keeps the stored one to the second.
    unset($fields['page_publish_at'], $fields['page_unpublish_at']);
    $fields = array_merge($fields, $changes);

    // The save writes its log lines in the name of the signed-in person.
    $saved = pg_page_bundle_as_person($user, function () use ($page, $fields, $user, $dry_run) {
        return pg_designer_save_page($page['style_id'], $fields, $user, $dry_run);
    });

    // A layout put back shows its form as the form is today.
    if (!$dry_run && !empty($saved['ok']) && isset($changes['tree_json'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_widget_settle.php');
        pg_form_page_settle($page['page_id'], (int) $user['id']);
    }

    return empty($saved['ok'])
        ? array('saved' => $saved) + $fail('refused', implode(' ', (array) $saved['errors']))
        : array('ok' => true, 'code' => '', 'error' => '', 'saved' => $saved);
}

/**
 * Puts a revision's layout back on its page: a new publish with the source
 * restore, live at once unless the page is a draft. The page's settings,
 * its draft state and its times stay. What the page shows until then is the
 * newest revision once this returns, so History can put it back. A page that
 * has this layout already is not written.
 *
 * @param array $page     pg_design_ai_page()
 * @param array $revision pg_page_revision_get() of that page
 * @param array $user     id, role, username
 * @param bool  $dry_run  every check and no write
 * @return array pg_page_rewrite()'s answer with changed
 */
function pg_page_revision_restore($page, $revision, $user, $dry_run)
{
    $changed = ((string) $page['tree_json'] !== (string) $revision['tree_json']);
    $fields = array('tree_json' => (string) $revision['tree_json'], 'revision_source' => 'restore');
    $done = pg_page_rewrite($page, $fields, $user, true);

    if ($done['ok'] && $changed && !$dry_run) {
        pg_page_revision_keep_stored($page['page_id']);
        $done = pg_page_rewrite($page, $fields, $user, false);
    }

    return $done + array('changed' => $changed);
}

/**
 * Records a page's stored layout when its newest revision holds another
 * one: a designer's note is written on the page without a revision.
 *
 * @param int $page_id
 */
function pg_page_revision_keep_stored($page_id)
{
    $page_id = (int) $page_id;

    if (!pg_page_revisions_ready()) {
        return;
    }

    pg_page_revision_seed($page_id);
    $row = db_item("SELECT page_style, page_tree_json, page_tree_code, page_user FROM page WHERE page_id = '$page_id' LIMIT 1");
    $newest = (string) db_value("SELECT tree_hash FROM page_revisions WHERE page_id = '$page_id' ORDER BY revision_no DESC LIMIT 1");

    if (is_array($row) && ((string) $row['page_tree_json'] !== '') && ($newest !== sha1((string) $row['page_tree_json']))) {
        pg_page_revision_record($page_id, (int) $row['page_style'], (string) $row['page_tree_json'], (string) $row['page_tree_code'], (int) $row['page_user']);
    }
}
