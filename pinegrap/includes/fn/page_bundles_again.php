<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Release bundles after the first answer (includes/fn/page_bundles.php):
 *
 * Try again. A bundle taken back gets its used drafts out of the Recycle
 * Bin, and one press makes a new bundle with the same pages: a replacement
 * stands for the same live page again, a new page keeps the address it had.
 *
 * Changes carried over. A page changed on the site since its copy holds the
 * bundle. The person sees who changed what, carries it into the draft and
 * says so; the answer is for the page as it was shown to them, so a later
 * change holds the bundle again. A bundle's history is read from the audit
 * trail (type release_bundle).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// ── What changed on the site since the copy ────────────────────────────

/**
 * A page's whole state: the tree, title and description of
 * pg_page_bundle_state_hash() and the settings a replacement carries. Kept
 * as an item's live_state once a person answered for the page as it was;
 * the two kinds never give the same hash. An empty or switched-off setting
 * is left out, so a setting column added by an update changes no hash. Pure.
 *
 * @param string $tree_json
 * @param string $title
 * @param string $description
 * @param array  $settings by column (pg_page_revision_settings())
 * @return string
 */
function pg_page_bundle_seen_hash($tree_json, $title, $description, $settings)
{
    $kinds = pg_page_base_settings_keys();
    $kept = array();

    foreach (pg_page_bundle_settings_columns() as $key => $column) {
        $value = isset($settings[$column]) ? $settings[$column] : '';

        if (((string) $value !== '') && ((string) $value !== '0')) {
            $kept[$column] = pg_page_base_setting_digest($kinds[$key], $value);
        }
    }

    ksort($kept);

    return sha1(json_encode(array('seen', (string) $tree_json, (string) $title, (string) $description, $kept)));
}

/**
 * A live page as a bundle compares it: its state by tree, title and
 * description, its whole state, and the row.
 *
 * @param int $page_id
 * @return array|null state, seen, row, settings; null when it is not a page
 *                    on the site any more
 */
function pg_page_bundle_live_facts($page_id)
{
    $page_id = (int) $page_id;
    $row = ($page_id > 0)
        ? db_item("SELECT * FROM page WHERE page_id = '$page_id'" . pg_designer_not_binned_sql() . " LIMIT 1")
        : null;

    if (!is_array($row) || pg_page_is_draft($row['page_folder'])) {
        return null;
    }

    $settings = pg_page_revision_settings_from_row($row);

    return array(
        'state' => pg_page_bundle_state_hash($row['page_tree_json'], $row['page_title'], $row['page_meta_description']),
        'seen' => pg_page_bundle_seen_hash($row['page_tree_json'], $row['page_title'], $row['page_meta_description'], $settings),
        'row' => $row,
        'settings' => $settings,
    );
}

/**
 * Whether an item's kept state is the page's: as it was copied, or as a
 * person answered for it. Pure.
 *
 * @param array      $item  live_state
 * @param array|null $facts pg_page_bundle_live_facts()
 * @return bool
 */
function pg_page_bundle_state_kept($item, $facts)
{
    return is_array($facts) && in_array((string) $item['live_state'], array((string) $facts['state'], (string) $facts['seen']), true);
}

/**
 * Whether a replacement finds its live page changed: gone, another tree,
 * title or description, or a setting changed on both sides. An answer for
 * the page as it is now covers all of it. Pure: the conflict is given.
 *
 * @param array         $item     live_state
 * @param array|null    $facts    pg_page_bundle_live_facts()
 * @param callable      $conflict function (): bool, a setting changed on both sides
 * @return bool
 */
function pg_page_bundle_facts_changed($item, $facts, $conflict)
{
    if (!pg_page_bundle_state_kept($item, $facts)) {
        return true;
    }

    return ((string) $item['live_state'] !== (string) $facts['seen']) && (bool) $conflict();
}

/**
 * The page settings by the page save's keys, from the ones by column. Pure.
 *
 * @param array $settings by column
 * @return array
 */
function pg_page_bundle_settings_by_key($settings)
{
    $out = array();

    foreach (pg_page_bundle_settings_columns() as $key => $column) {
        if (array_key_exists($column, (array) $settings)) {
            $out[$key] = $settings[$column];
        }
    }

    return $out;
}

/**
 * What differs between two states of a page, by the page save's keys:
 * 'layout', page_title, page_meta_description and the settings a
 * replacement carries. Pure.
 *
 * @param array $was tree_hash, settings (by column)
 * @param array $is  tree_hash, settings
 * @return string[]
 */
function pg_page_bundle_change_parts($was, $is)
{
    $kinds = pg_page_base_settings_keys();
    $columns = array('page_title' => 'page_title', 'page_meta_description' => 'page_meta_description') + pg_page_bundle_settings_columns();
    $out = ((string) $was['tree_hash'] !== (string) $is['tree_hash']) ? array('layout') : array();

    foreach ($columns as $key => $column) {
        if (!array_key_exists($column, (array) $was['settings']) || !array_key_exists($column, (array) $is['settings'])) {
            continue;
        }

        if (pg_page_base_setting_digest($kinds[$key], $was['settings'][$column]) !== pg_page_base_setting_digest($kinds[$key], $is['settings'][$column])) {
            $out[] = $key;
        }
    }

    return $out;
}

/**
 * The parts of a change in words, in the reader's language.
 *
 * @param string[] $parts pg_page_bundle_change_parts()
 * @return string
 */
function pg_page_bundle_change_words($parts)
{
    $words = array();

    if (in_array('layout', (array) $parts, true)) {
        $words[] = lang('Layout');
    }

    $settings = array_values(array_diff((array) $parts, array('layout')));

    if ($settings) {
        $words[] = pg_page_base_settings_labels($settings);
    }

    return implode(', ', $words);
}

/**
 * The changes of a page since a bundle's copy, newest first, from its
 * revisions and the page as it stands: one entry a revision that changed
 * something a replacement writes, and one with no number for a change the
 * Pages list or Bulk Edit made without a revision. Pure.
 *
 * @param array $revisions newest first: revision_no, created_at, user, tree_hash, settings
 * @param array $now       the page: tree_hash, settings, created_at, user
 * @param int   $base_no   the revision the copy was made from, 0 when not known
 * @return array revision_no (0 for none), at, user, parts
 */
function pg_page_bundle_changes_list($revisions, $now, $base_no)
{
    $steps = array_merge(array(array('revision_no' => 0) + (array) $now), array_values((array) $revisions));
    $out = array();

    foreach ($steps as $i => $step) {
        if ((($base_no > 0) && ((int) $step['revision_no'] === (int) $base_no)) || !isset($steps[$i + 1])) {
            break;
        }

        $parts = pg_page_bundle_change_parts($steps[$i + 1], $step);

        if ($parts) {
            $out[] = array('revision_no' => (int) $step['revision_no'], 'at' => (int) $step['created_at'],
                'user' => (string) $step['user'], 'parts' => $parts);
        }
    }

    return $out;
}

/**
 * Who changed what on a replacement's live page since its copy was made, or
 * since a person last answered for it.
 *
 * The revision the copy was made from is the one whose state is the kept
 * one; when it is no longer there, the last one from before the copy was
 * added. A few revisions are read with their trees, only for a page that is
 * changed.
 *
 * @param array $item  page_bundle_item row
 * @param int   $since when a person last answered for the page, 0 for never
 * @return array seen (the page's whole state now, '' when it is not on the
 *               site), base_no (the revision to compare with, 0 for none),
 *               changes (pg_page_bundle_changes_list())
 */
function pg_page_bundle_changes($item, $since = 0)
{
    $live_id = (int) $item['live_page_id'];
    $facts = pg_page_bundle_live_facts($live_id);
    $out = array('seen' => $facts ? $facts['seen'] : '', 'base_no' => 0, 'changes' => array());

    if (!$facts || !pg_page_revisions_ready()) {
        return $out;
    }

    $since = max((int) $since, (int) $item['added_at']);
    $list = pg_page_revisions_list($live_id, 30);
    $hashes = $list ? array_column((array) db_items("SELECT revision_no, tree_hash FROM page_revisions WHERE page_id = '$live_id' ORDER BY revision_no DESC LIMIT 30"), 'tree_hash', 'revision_no') : array();
    $revisions = array();
    $before = 0;

    foreach ($list as $row) {
        $no = (int) $row['revision_no'];
        $revisions[] = array('revision_no' => $no, 'created_at' => (int) $row['created_at'], 'user' => (string) $row['user_username'],
            'tree_hash' => isset($hashes[$no]) ? (string) $hashes[$no] : '', 'settings' => $row['settings']);

        if (($before === 0) && ((int) $row['created_at'] <= $since)) {
            $before = $no;
        }

        if ($out['base_no'] === 0) {
            $tree = (string) db_value("SELECT page_tree_json FROM page_revisions WHERE page_id = '$live_id' AND revision_no = '$no'");
            $title = isset($row['settings']['page_title']) ? $row['settings']['page_title'] : '';
            $description = isset($row['settings']['page_meta_description']) ? $row['settings']['page_meta_description'] : '';
            $kept = pg_page_bundle_state_kept($item, array('state' => pg_page_bundle_state_hash($tree, $title, $description),
                'seen' => pg_page_bundle_seen_hash($tree, $title, $description, $row['settings'])));
            $out['base_no'] = $kept ? $no : 0;
        }

        if ($out['base_no'] > 0) {
            break;
        }
    }

    $out['base_no'] = ($out['base_no'] > 0) ? $out['base_no'] : $before;
    $now = array('tree_hash' => sha1((string) $facts['row']['page_tree_json']), 'settings' => $facts['settings'],
        'created_at' => (int) $facts['row']['page_timestamp'],
        'user' => (string) db_value("SELECT user_username FROM user WHERE user_id = '" . (int) $facts['row']['page_user'] . "' LIMIT 1"));
    $out['changes'] = pg_page_bundle_changes_list($revisions, $now, $out['base_no']);

    // Found by its time alone, the revision may be the change itself, made in
    // the same second: one step further back then.
    if (!$out['changes'] && ($out['base_no'] === $before) && (count($revisions) > 1)) {
        $numbers = array_column($revisions, 'revision_no');
        $at = array_search($before, $numbers, true);
        $out['base_no'] = (($at !== false) && isset($numbers[$at + 1])) ? $numbers[$at + 1] : $out['base_no'];
        $out['changes'] = pg_page_bundle_changes_list($revisions, $now, $out['base_no']);
    }

    return $out;
}

// ── The answer ─────────────────────────────────────────────────────────

/**
 * What an answer "I have carried the changes over" meets: 'changed' when the
 * page is not as the person saw it, 'gone' when it is not on the site,
 * 'same' when nothing is left to answer, 'write' otherwise. Pure.
 *
 * @param string     $seen    the state the person's screen showed
 * @param array|null $facts   pg_page_bundle_live_facts(), read now
 * @param bool       $changed pg_page_bundle_item_changed()
 * @return string
 */
function pg_page_bundle_carried_step($seen, $facts, $changed)
{
    if (!is_array($facts)) {
        return 'gone';
    }

    if ((string) $seen !== (string) $facts['seen']) {
        return 'changed';
    }

    return $changed ? 'write' : 'same';
}

/**
 * Whether an open bundle was held back at its publish time by its checks:
 * the job clears the time and names the reason, with no page of a failed
 * write. Pure.
 *
 * @param array $bundle
 * @return bool
 */
function pg_page_bundle_time_was_held($bundle)
{
    return ((string) $bundle['status'] === 'open') && ((int) $bundle['publish_at'] === 0)
        && ((int) $bundle['failed_page_id'] === 0) && ((string) $bundle['failed_reason'] !== '');
}

/**
 * The checks of an answer, before anything is written. Shared by the answer
 * and the API's dry run.
 *
 * @param array  $bundle  pg_page_bundle_get()
 * @param int    $item_id
 * @param string $seen
 * @param array  $user
 * @return array code ('' when it may be written, else forbidden, state, page,
 *               gone, changed), error, item, facts, write (bool)
 */
function pg_page_bundle_carried_check($bundle, $item_id, $seen, $user)
{
    $answer = function ($code, $error, $item = null, $facts = null, $write = false) {
        return array('code' => $code, 'error' => $error, 'item' => $item, 'facts' => $facts, 'write' => $write);
    };

    if (!pg_page_bundle_user_may($user)) {
        return $answer('forbidden', lang('Only administrators and designers can change a release bundle.'));
    }

    if (!pg_page_bundle_holds($bundle['status'])) {
        return $answer('state', lang('The bundle cannot make that change now.'));
    }

    foreach (pg_page_bundle_items($bundle['id']) as $item) {
        if (((int) $item['id'] !== (int) $item_id) || ((string) $item['status'] !== 'waiting') || ((int) $item['live_page_id'] <= 0)) {
            continue;
        }

        $facts = pg_page_bundle_live_facts($item['live_page_id']);
        $step = pg_page_bundle_carried_step($seen, $facts, pg_page_bundle_item_changed($item));

        if ($step === 'gone') {
            return $answer('gone', lang(array('string' => 'The page "{var:1}" is no longer on the site.', 'vars' => array((string) $item['live_name']))), $item);
        }

        if ($step === 'changed') {
            return $answer('changed', lang(array('string' => '"{var:1}" changed on the site again after you opened this screen, so your answer was not saved. The new change is in the list now: carry it over too, then press again.', 'vars' => array((string) $item['live_name']))), $item, $facts);
        }

        return $answer('', '', $item, $facts, $step === 'write');
    }

    return $answer('page', lang('The page is not in this bundle.'));
}

/**
 * "I have carried the changes over": the page as the person saw it becomes
 * the one the bundle compares with. A page changed again meanwhile is
 * refused. When that was the last page in the way, the reason of a publish
 * time that was held back is cleared; the time itself is not given back.
 *
 * @param array  $bundle  pg_page_bundle_get()
 * @param int    $item_id
 * @param string $seen    pg_page_bundle_changes()'s seen, as the screen showed it
 * @param array  $user
 * @return array ok, error, code, name, left (pages still changed), held (a
 *               publish time was held back before)
 */
function pg_page_bundle_carried_over($bundle, $item_id, $seen, $user)
{
    $none = array('code' => '', 'name' => '', 'left' => 0, 'held' => false);

    return pg_page_bundle_with_lock($bundle, $user, pg_page_bundle_busy_answer() + $none, function ($bundle) use ($item_id, $seen, $user, $none) {
        $check = pg_page_bundle_carried_check($bundle, $item_id, $seen, $user);

        if ($check['code'] !== '') {
            return array('ok' => false, 'error' => $check['error'], 'code' => $check['code']) + $none;
        }

        $item = $check['item'];

        if ($check['write']) {
            db_q("UPDATE page_bundle_item SET live_state = ? WHERE id = ? AND status = 'waiting' AND live_state = ?",
                array($check['facts']['seen'], (int) $item['id'], (string) $item['live_state']));

            if (mysqli_affected_rows(db::$con) < 1) {
                return array('ok' => false, 'error' => lang('The bundle was changed meanwhile; look again.'), 'code' => 'state') + $none;
            }

            db_q("UPDATE page_bundle SET updated_at = ? WHERE id = ?", array(time(), (int) $bundle['id']));
            pg_audit('carried_over', 'release_bundle', (int) $bundle['id'], array(),
                array('page' => (string) $item['live_name'], 'item' => (int) $item['id']), (string) $bundle['name']);
            pg_page_bundle_log('the changes of page ({var:1}) were carried over into the release bundle ({var:2})', $item['live_name'], $bundle, $user);
        }

        $left = 0;

        foreach (pg_page_bundle_items($bundle['id']) as $other) {
            $left += (((string) $other['status'] === 'waiting') && pg_page_bundle_item_changed($other)) ? 1 : 0;
        }

        $held = pg_page_bundle_time_was_held($bundle);

        if ($held && ($left === 0)) {
            pg_page_bundle_clear_failure($bundle);
        }

        return array('ok' => true, 'error' => '', 'code' => '', 'name' => (string) $item['live_name'], 'left' => $left, 'held' => $held);
    });
}

/**
 * What the screen says after the answer: what is still in the way, else when
 * the bundle goes out.
 *
 * @param array  $done   pg_page_bundle_carried_over()
 * @param array  $bundle pg_page_bundle_get()
 * @param string $time   the publish time as shown, '' for none
 * @return string
 */
function pg_page_bundle_carried_text($done, $bundle, $time)
{
    $text = lang(array('string' => 'Noted: the changes of "{var:1}" are in its draft. If the page changes on the site again, the bundle asks again.', 'vars' => array((string) $done['name'])));

    if ((int) $done['left'] > 0) {
        return $text . ' ' . lang('Another page of the bundle still waits for this answer.');
    }

    if (((string) $bundle['status'] === 'scheduled') && ($time !== '')) {
        return $text . ' ' . lang(array('string' => 'The bundle goes out at its time, {var:1}.', 'vars' => array($time)));
    }

    return !empty($done['held'])
        ? $text . ' ' . lang('Its publish time has passed: set a new one in Bundle settings, or publish it by hand.')
        : $text;
}

/**
 * A bundle's history from the audit trail, newest first: changes carried
 * over and trying again. Lines from before the bundle was made belong to a
 * deleted one that had its id.
 *
 * @param array $bundle
 * @return array at, user, action, page, item, bundle_id
 */
function pg_page_bundle_history($bundle)
{
    if (!pg_audit_ready()) {
        return array();
    }

    $out = array();

    foreach ((array) db_items(
        "SELECT created_at, username, action, after_json FROM audit_log
        WHERE entity_type = 'release_bundle' AND entity_id = '" . (int) $bundle['id'] . "' AND created_at >= '" . (int) $bundle['created_at'] . "'
        ORDER BY id DESC LIMIT 50") as $row) {
        $after = json_decode((string) $row['after_json'], true);
        $after = is_array($after) ? $after : array();
        $out[] = array(
            'at' => (int) $row['created_at'],
            'user' => (string) $row['username'],
            'action' => (string) $row['action'],
            'page' => isset($after['page']) ? (string) $after['page'] : '',
            'item' => isset($after['item']) ? (int) $after['item'] : 0,
            'bundle' => isset($after['bundle']) ? (string) $after['bundle'] : '',
        );
    }

    return $out;
}

/**
 * When a person last answered for each page, from the history. Pure.
 *
 * @param array $history pg_page_bundle_history()
 * @return array item id => unix time
 */
function pg_page_bundle_carried_times($history)
{
    $out = array();

    foreach ((array) $history as $line) {
        if (($line['action'] === 'carried_over') && ($line['item'] > 0)) {
            $out[$line['item']] = max(isset($out[$line['item']]) ? $out[$line['item']] : 0, (int) $line['at']);
        }
    }

    return $out;
}

/**
 * One line of the history in words, in the reader's language.
 *
 * @param array $line pg_page_bundle_history()
 * @return string
 */
function pg_page_bundle_history_text($line)
{
    if ($line['action'] === 'carried_over') {
        return lang(array('string' => 'Carried the changes of "{var:1}" over into its draft', 'vars' => array($line['page'])));
    }

    if ($line['action'] === 'try_again') {
        return lang(array('string' => 'Tried again in the bundle "{var:1}"', 'vars' => array($line['bundle'])));
    }

    return '';
}

// ── Trying a bundle taken back again ───────────────────────────────────

/**
 * The pages of a bundle taken back that can be tried again: those that came
 * back, and those a partly published bundle never wrote. Pure.
 *
 * @param array $items page_bundle_item rows
 * @return array
 */
function pg_page_bundle_again_items($items)
{
    return array_values(array_filter((array) $items, function ($item) {
        return in_array((string) $item['status'], array('reverted', 'waiting'), true);
    }));
}

/**
 * The later bundle that already tries these pages again, 0 for none. Only
 * trying again gives a draft the live page it stood for before; a new page
 * may also be added to a bundle by hand, so a bundle of new pages alone is
 * found only by all of them. Pure.
 *
 * @param array $items pg_page_bundle_again_items()
 * @param array $later items of later bundles: bundle_id, draft_page_id, live_page_id
 * @return int
 */
function pg_page_bundle_again_found($items, $later)
{
    $replacements = array();
    $new = array();

    foreach ((array) $items as $item) {
        if ((int) $item['live_page_id'] > 0) {
            $replacements[(int) $item['draft_page_id']] = (int) $item['live_page_id'];
        } else {
            $new[(int) $item['draft_page_id']] = true;
        }
    }

    $found = array();
    $count = array();

    foreach ((array) $later as $row) {
        $bundle = (int) $row['bundle_id'];
        $draft = (int) $row['draft_page_id'];

        if ($replacements) {
            if (isset($replacements[$draft]) && ($replacements[$draft] === (int) $row['live_page_id'])) {
                $found[] = $bundle;
            }
        } elseif (isset($new[$draft]) && ((int) $row['live_page_id'] === 0)) {
            $count[$bundle] = (isset($count[$bundle]) ? $count[$bundle] : 0) + 1;

            if ($count[$bundle] === count($new)) {
                $found[] = $bundle;
            }
        }
    }

    return $found ? min($found) : 0;
}

/**
 * The bundle a bundle taken back was tried again in.
 *
 * @param array $bundle
 * @param array $items  the bundle's items
 * @return array|null page_bundle row
 */
function pg_page_bundle_tried_again_in($bundle, $items)
{
    $items = pg_page_bundle_again_items($items);

    if (((string) $bundle['status'] !== 'reverted') || !$items) {
        return null;
    }

    $drafts = implode(',', array_map('intval', array_column($items, 'draft_page_id')));
    $later = db_items("SELECT bundle_id, draft_page_id, live_page_id FROM page_bundle_item
        WHERE bundle_id > '" . (int) $bundle['id'] . "' AND draft_page_id IN ($drafts) ORDER BY id");

    return pg_page_bundle_get(pg_page_bundle_again_found($items, (array) $later));
}

/**
 * The name of the bundle that tries another one again: its number counted
 * on, cut to the 100 characters a name may have. Pure.
 *
 * @param string $name
 * @return string
 */
function pg_page_bundle_again_name($name)
{
    $name = trim((string) $name);
    $no = 2;

    if (preg_match('/^(.*\S)\s*\((\d{1,4})\)$/u', $name, $match) && ((int) $match[2] >= 2)) {
        $name = $match[1];
        $no = (int) $match[2] + 1;
    }

    $end = ' (' . $no . ')';

    return trim(mb_substr($name, 0, 100 - strlen($end), 'UTF-8')) . $end;
}

/**
 * The name a deleted page had, from the audit trail; its number when the
 * trail does not know it.
 *
 * @param int $page_id
 * @return string
 */
function pg_page_bundle_gone_name($page_id)
{
    $page_id = (int) $page_id;
    $label = pg_audit_ready()
        ? (string) db_value("SELECT label FROM audit_log WHERE entity_type = 'page' AND entity_id = '$page_id' AND label <> '' ORDER BY id DESC LIMIT 1")
        : '';

    return pg_page_bundle_page_label($label, $page_id);
}

/**
 * Where a bundle's draft is now: 'drafts', 'bin', 'site' (published by
 * itself, or moved to a folder), 'gone' (deleted for good).
 *
 * @param int $page_id
 * @return string
 */
function pg_page_bundle_draft_place($page_id)
{
    $folder = db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) $page_id . "'");

    if (($folder === null) || ($folder === false) || ($folder === '')) {
        return 'gone';
    }

    if (pg_page_is_draft($folder)) {
        return 'drafts';
    }

    // The bin is read again: it may have been made by this request.
    return (((int) $folder === (int) pg_recycle_bin_folder_id(true)) || in_array((int) $folder, pg_recycle_bin_folder_ids(), true)) ? 'bin' : 'site';
}

/**
 * Brings a bundle's draft back from the Recycle Bin into Drafts, as Restore
 * does: its own name, or the next free form of it when somebody took the
 * name meanwhile. Its regions, form and the files the design keeps to it
 * never left it.
 *
 * @param int   $page_id
 * @param array $user
 * @return array place (pg_page_bundle_draft_place() after it), from, to (the
 *               two names when its own was taken, else '')
 */
function pg_page_bundle_restore_draft($page_id, $user)
{
    $page_id = (int) $page_id;
    $out = array('place' => pg_page_bundle_draft_place($page_id), 'from' => '', 'to' => '');

    if ($out['place'] !== 'bin') {
        return $out;
    }

    $folder = pg_page_draft_ready() ? (int) pg_page_draft_folder_id(true) : 0;

    if ($folder <= 0) {
        return $out;
    }

    pg_page_bundle_load_recycle();
    $audit_before = pg_audit_fetch('page', $page_id);

    db_q("UPDATE page SET page_folder = ?, page_timestamp = UNIX_TIMESTAMP(), page_user = ? WHERE page_id = ?",
        array($folder, (int) $user['id'], $page_id));

    $released = pg_recycle_release_name('page', $page_id, $user);

    db("DELETE FROM recycle_bin WHERE item_type = 'page' AND item_id = '$page_id'");
    pg_audit_record('restore', 'page', $page_id, $audit_before);

    if ($released && ($released['from'] !== $released['to'])) {
        $out['from'] = (string) $released['from'];
        $out['to'] = (string) $released['to'];
    }

    $out['place'] = 'drafts';

    return $out;
}

/**
 * Brings the drafts of a bundle taken back into Drafts again.
 *
 * @param array $bundle
 * @param array $user
 * @return string[] what a person has to know, a sentence each
 */
function pg_page_bundle_restore_drafts($bundle, $user)
{
    $notes = array();

    foreach (pg_page_bundle_again_items(pg_page_bundle_items($bundle['id'])) as $item) {
        $came = pg_page_bundle_restore_draft($item['draft_page_id'], $user);

        if ($came['place'] === 'gone') {
            $notes[] = pg_page_bundle_again_text($item, 'gone');
        } elseif ($came['to'] !== '') {
            $notes[] = pg_page_bundle_renamed_text($came);
        }
    }

    return $notes;
}

/**
 * The sentence for a draft that came back under another name.
 *
 * @param array $came pg_page_bundle_restore_draft()
 * @return string
 */
function pg_page_bundle_renamed_text($came)
{
    return lang(array('string' => 'The draft "{var:1}" came back as "{var:2}", because another page took its name meanwhile.', 'vars' => array($came['from'], $came['to'])));
}

/**
 * Why a page is not tried again, by its name.
 *
 * @param array  $item   page_bundle_item row with draft_name, live_name
 * @param string $reason gone, bin, site, live, experiment, variant or a sentence
 * @return string
 */
function pg_page_bundle_again_text($item, $reason)
{
    $replacement = (int) $item['live_page_id'] > 0;
    $name = $replacement ? (string) $item['live_name'] : (string) $item['draft_name'];

    if (!$replacement && ($reason === 'gone')) {
        $name = pg_page_bundle_gone_name($item['draft_page_id']);
    }

    switch ($reason) {
        case 'gone':
            return $replacement
                ? lang(array('string' => 'The new design of "{var:1}" cannot be tried again: its draft was deleted from the Recycle Bin.', 'vars' => array($name)))
                : lang(array('string' => 'The page "{var:1}" cannot be tried again: its draft was deleted.', 'vars' => array($name)));
        case 'bin':
            return lang(array('string' => 'The draft of "{var:1}" could not be brought back from the Recycle Bin.', 'vars' => array($name)));
        case 'site':
            return lang(array('string' => 'The draft "{var:1}" is no longer in Drafts.', 'vars' => array((string) $item['draft_name'])));
        case 'live':
            return lang(array('string' => 'The page "{var:1}" is no longer on the site, so its new design stays in Drafts.', 'vars' => array($name)));
        case 'experiment':
            return lang(array('string' => 'The page "{var:1}" has an open experiment; end it before trying its new design again.', 'vars' => array($name)));
        case 'variant':
            return lang(array('string' => 'The draft "{var:1}" is a variant in an open experiment, so it is left out.', 'vars' => array((string) $item['draft_name'])));
    }

    return $name . ': ' . $reason;
}

/**
 * Which pages of a bundle taken back are tried again and which are left
 * behind with the reason; nothing is written. A draft in the Recycle Bin
 * counts as one that comes back.
 *
 * @param array $items pg_page_bundle_again_items()
 * @return array take (rows), skip (item_id, reason, text)
 */
function pg_page_bundle_again_plan($items)
{
    $plan = array('take' => array(), 'skip' => array());
    $experiments = function_exists('pg_experiment_sheet_ready') && pg_experiment_sheet_ready();

    foreach ((array) $items as $item) {
        $draft_id = (int) $item['draft_page_id'];
        $live_id = (int) $item['live_page_id'];
        $place = pg_page_bundle_draft_place($draft_id);
        $reason = '';

        if (($place === 'gone') || ($place === 'site')) {
            $reason = $place;
        } elseif (($live_id > 0) && (pg_page_bundle_live_facts($live_id) === null)) {
            $reason = 'live';
        } elseif (($live_id > 0) && $experiments && db_value("SELECT id FROM experiments WHERE page_id = '$live_id' AND status <> 'ended' LIMIT 1")) {
            $reason = 'experiment';
        } elseif (pg_experiment_variant_hold($draft_id)) {
            $reason = 'variant';
        } else {
            $reason = pg_page_bundle_add_refusal($draft_id, $live_id);
        }

        if ($reason === '') {
            $plan['take'][] = $item;
        } else {
            $plan['skip'][] = array('item_id' => (int) $item['id'], 'reason' => in_array($reason, array('gone', 'site', 'live', 'experiment', 'variant'), true) ? $reason : 'taken',
                'text' => pg_page_bundle_again_text($item, $reason));
        }
    }

    return $plan;
}

/**
 * The checks of "Try again", before anything is written. Shared by the
 * action and the API's dry run.
 *
 * @param array $bundle pg_page_bundle_get()
 * @param array $user
 * @return array code ('' when it may run; forbidden, state, empty), error,
 *               plan, existing (the bundle it was tried again in already)
 */
function pg_page_bundle_again_check($bundle, $user)
{
    $out = array('code' => '', 'error' => '', 'plan' => array('take' => array(), 'skip' => array()), 'existing' => null);

    if (!pg_page_bundle_user_may($user)) {
        return array('code' => 'forbidden', 'error' => lang('Only administrators and designers can publish a release bundle.')) + $out;
    }

    if ((string) $bundle['status'] !== 'reverted') {
        return array('code' => 'state', 'error' => lang('Only a bundle that was taken back can be tried again.')) + $out;
    }

    $items = pg_page_bundle_items($bundle['id']);
    $out['existing'] = pg_page_bundle_tried_again_in($bundle, $items);

    if ($out['existing']) {
        return $out;
    }

    $out['plan'] = pg_page_bundle_again_plan(pg_page_bundle_again_items($items));

    if (!$out['plan']['take']) {
        $out['code'] = 'empty';
        $out['error'] = trim(lang('No page of this bundle can be tried again.') . ' ' . implode(' ', array_column($out['plan']['skip'], 'text')));
    }

    return $out;
}

/**
 * "Try again": a new open bundle with the pages of one taken back. Each
 * replacement keeps the state its live page had after the take-back, so a
 * change made on the site since is "changed since". A second press answers
 * with the bundle the first one made: a person pressing at the same moment
 * waits for the lock a few seconds.
 *
 * @param array $bundle pg_page_bundle_get()
 * @param array $user
 * @return array ok, error, code, id (the bundle), existing (it was there
 *               already), notes (sentences)
 */
function pg_page_bundle_try_again($bundle, $user)
{
    $none = array('code' => '', 'id' => 0, 'existing' => false, 'notes' => array());

    for ($try = 0; $try < 15; $try++) {
        $done = pg_page_bundle_with_lock($bundle, $user, pg_page_bundle_busy_answer() + $none, function ($bundle) use ($user, $none) {
            return pg_page_bundle_try_again_locked($bundle, $user, $none);
        });

        if (empty($done['busy'])) {
            break;
        }

        usleep(200000);
    }

    return $done;
}

/**
 * Tries a bundle again under its lock (pg_page_bundle_try_again()).
 *
 * @param array $bundle pg_page_bundle_get(), read under the lock
 * @param array $user
 * @param array $none   the answer's empty shape
 * @return array as pg_page_bundle_try_again()
 */
function pg_page_bundle_try_again_locked($bundle, $user, $none)
{
    $check = pg_page_bundle_again_check($bundle, $user);

    if ($check['code'] !== '') {
        return array('ok' => false, 'error' => $check['error'], 'code' => $check['code']) + $none;
    }

    if ($check['existing']) {
        return array('ok' => true, 'error' => '', 'id' => (int) $check['existing']['id'], 'existing' => true) + $none;
    }

    $made = pg_page_bundle_create(pg_page_bundle_again_name($bundle['name']), $user);

    if (!$made['ok']) {
        return array('ok' => false, 'error' => $made['error'], 'code' => 'failed') + $none;
    }

    $again = pg_page_bundle_get($made['id']);
    $notes = array_column($check['plan']['skip'], 'text');
    $added = 0;

    foreach ($check['plan']['take'] as $item) {
        $draft_id = (int) $item['draft_page_id'];
        $live_id = (int) $item['live_page_id'];
        $came = pg_page_bundle_restore_draft($draft_id, $user);

        if ($came['place'] !== 'drafts') {
            $notes[] = pg_page_bundle_again_text($item, $came['place']);
            continue;
        }

        $written = pg_page_bundle_insert_item($again, $draft_id, $live_id, ($live_id > 0) ? (string) $item['live_state'] : '', $user);

        if ($written['id'] <= 0) {
            $notes[] = pg_page_bundle_again_text($item, ($written['error'] !== '') ? $written['error'] : lang('The draft could not be added to the bundle.'));
            continue;
        }

        $added++;

        if ($came['to'] !== '') {
            $notes[] = pg_page_bundle_renamed_text($came);
        }

        // The bundle publishes it, not a time of its own.
        if (function_exists('pg_page_schedule_ready') && pg_page_schedule_ready()) {
            db("UPDATE page SET publish_at = 0 WHERE page_id = '$draft_id' AND publish_at > 0");
        }
    }

    if ($added === 0) {
        pg_page_bundle_delete($again, $user);

        return array('ok' => false, 'error' => trim(lang('No page of this bundle can be tried again.') . ' ' . implode(' ', $notes)), 'code' => 'empty') + $none;
    }

    pg_audit('try_again', 'release_bundle', (int) $bundle['id'], array(),
        array('bundle' => (string) $again['name'], 'bundle_id' => (int) $again['id']), (string) $bundle['name']);
    log_activity(lang(array('string' => 'release bundle ({var:1}) is tried again in ({var:2})', 'vars' => array((string) $bundle['name'], (string) $again['name']))),
        isset($user['username']) ? (string) $user['username'] : '');

    return array('ok' => true, 'error' => '', 'id' => (int) $again['id'], 'notes' => $notes) + $none;
}
