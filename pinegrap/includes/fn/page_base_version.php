<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The version of a page's layout tree an editor tab started from.
 *
 * The Page Design Studio's lock lapses when a tab stops beating (a laptop
 * asleep, a frozen background tab). Somebody else may then open the page,
 * save it and leave; the first tab claims the free lock again on its next
 * heartbeat, and the lock alone cannot tell that its tree is now older than
 * the stored one. So each tab is given the base hash of the tree it loaded,
 * sends it back with Save, and the save path refuses a page whose stored
 * tree no longer has that hash (includes/designer_screen.php).
 *
 * page_timestamp cannot be the base: the scheduled-publish job, the designs
 * list and the API move it without touching the layout. Node notes are left
 * out of the hash: designer/note_save writes them into the stored tree while
 * the lock holder keeps editing, and the editor merges them in on its own.
 *
 * The page's settings change on other screens too (the Pages list, Bulk
 * Edit, the scheduled-publish job), which take no lock. The base carries a
 * digest of each, so a save writes only the ones its tab changed.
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
 * The props a node note writes (pg_collab_note_save()): never part of the
 * base hash.
 */
function pg_page_base_note_props()
{
    return array('_notes', '_notes_by', '_notes_at');
}

/**
 * Base hash of a stored layout tree (pure).
 *
 * Decoded and encoded again, so the same tree stored as `[]` or `{}`, or
 * written with other escaping, hashes the same; note props are removed from
 * every node first. A tree that is not JSON is hashed as it is stored.
 *
 * @param string $tree_json the tree as stored ('' for a page with none)
 * @return string 40 hex characters
 */
function pg_page_base_hash($tree_json)
{
    $tree_json = (string)$tree_json;
    if (trim($tree_json) === '') return sha1('');

    return pg_page_base_hash_decoded($tree_json, json_decode($tree_json, true));
}

/**
 * pg_page_base_hash() of a tree the caller has already decoded (pure): the
 * same value, without a second json_decode() of a tree that can be hundreds
 * of kilobytes. The editor's open decodes every page's tree once and hashes
 * that (pg_designer_screen_page_tree()).
 *
 * @param string $tree_json the tree as stored
 * @param mixed  $tree      json_decode($tree_json, true), before any change
 * @return string 40 hex characters
 */
function pg_page_base_hash_decoded($tree_json, $tree)
{
    $tree_json = (string)$tree_json;
    if (trim($tree_json) === '') return sha1('');
    if (!is_array($tree)) return sha1($tree_json);

    // The walk copies every node; a tree with no note prop has nothing to
    // remove. A key is read from the JSON text, so a note prop is there as
    // `_notes` unless its underscore was written as a \u escape.
    if (pg_page_base_may_hold_notes($tree_json)) {
        $tree = pg_page_base_strip_notes($tree);
    }
    $flat = json_encode($tree, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    if (!is_string($flat)) return sha1($tree_json);
    return sha1($flat);
}

/**
 * Whether a stored tree's JSON text can hold a note prop (pure): false only
 * when no `_notes` key can be in it.
 *
 * @param string $tree_json
 * @return bool
 */
function pg_page_base_may_hold_notes($tree_json)
{
    $tree_json = (string)$tree_json;
    return strpos($tree_json, '_notes') !== false
        || stripos($tree_json, '\\u005f') !== false;
}

/**
 * The tree with the note props removed from every `props` map at any depth
 * (pure). Widget and shared-component slots nest nodes outside `children`,
 * so every array is walked.
 *
 * @param array $tree
 * @return array
 */
function pg_page_base_strip_notes(array $tree)
{
    if (isset($tree['props']) && is_array($tree['props'])) {
        foreach (pg_page_base_note_props() as $k) unset($tree['props'][$k]);
    }
    foreach ($tree as $k => $v) {
        if (is_array($v)) $tree[$k] = pg_page_base_strip_notes($v);
    }
    return $tree;
}

/**
 * Was the page's layout written since the tab loaded the version with
 * $base_hash (pure)?
 *
 * A save that sends no base (an editor loaded before this check, the API) is
 * not compared; neither is a page that does not exist yet.
 *
 * @param int         $page_id
 * @param string|null $base_hash the hash the tab sent, null when none
 * @param string      $stored_tree_json the page's tree as stored now
 * @return bool
 */
function pg_page_base_is_stale($page_id, $base_hash, $stored_tree_json)
{
    if ((int)$page_id <= 0 || $base_hash === null) return false;
    // The settings' digests follow a dot (pg_page_base_with_settings()).
    $base_hash = strtolower(trim((string)$base_hash));
    $base_hash = (string)strtok($base_hash, '.');
    if (!preg_match('/^[0-9a-f]{40}$/', $base_hash)) return false;
    return !hash_equals(pg_page_base_hash($stored_tree_json), $base_hash);
}

/**
 * Why the editor's save leaves a page it was sent alone (pure).
 *
 * 'gone' when the page row was deleted since the tab opened it, 'binned'
 * when it was sent to the Recycle Bin (writing it would move it back to the
 * tab's folder, out of the bin), 'stale' when its layout was written since
 * (pg_page_base_is_stale()), '' when it may be written. A page the save
 * creates (no id) is never refused here.
 *
 * @param int         $page_id
 * @param bool        $exists the page row is there
 * @param bool        $binned the page is in the Recycle Bin
 * @param string|null $base_hash the hash the tab sent, null when none
 * @param string      $stored_tree_json the page's tree as stored now
 * @return string
 */
function pg_page_base_refusal($page_id, $exists, $binned, $base_hash, $stored_tree_json)
{
    if ((int)$page_id <= 0) return '';
    if (!$exists) return 'gone';
    if ($binned) return 'binned';
    return pg_page_base_is_stale($page_id, $base_hash, $stored_tree_json) ? 'stale' : '';
}

/**
 * The page settings a tab posts with every page it saves, and how each is
 * compared: flag, text, list (comma-separated) or meta (the meta tags'
 * JSON). ai_fields is left out: it follows the texts it marks.
 *
 * @return array key => kind
 */
function pg_page_base_settings_keys()
{
    return array(
        'page_name' => 'text', 'page_folder' => 'text', 'page_draft' => 'flag',
        'page_publish_at' => 'text', 'page_unpublish_at' => 'text',
        'page_title' => 'text', 'page_meta_description' => 'text',
        'page_search' => 'flag', 'page_search_keywords' => 'list',
        'page_sitemap' => 'flag', 'page_home' => 'flag',
        'page_noindex' => 'flag', 'page_nofollow' => 'flag', 'page_noarchive' => 'flag',
        'page_max_snippet' => 'text', 'page_canonical_url' => 'text',
        'page_meta_tags' => 'meta', 'page_custom_jsonld' => 'text',
        'pg_comments' => 'flag', 'pg_comments_label' => 'text', 'pg_comments_allow_new' => 'flag',
        'pg_comments_rating' => 'flag', 'pg_comments_auto_publish' => 'flag',
        'pg_comments_show_date' => 'flag', 'pg_comments_login' => 'flag',
        'pg_comments_email_page' => 'text', 'pg_comments_email_subject' => 'text',
        'pg_comments_notify_email' => 'text', 'pg_comments_attachments' => 'flag',
        'pg_comments_select_name' => 'flag', 'pg_comments_message' => 'text',
        'pg_comments_closed_message' => 'text', 'pg_comments_watchers_managed' => 'flag',
    );
}

/**
 * Short digest of one setting's value (pure): the same for the value as
 * stored and as a form field sends it back.
 *
 * @param string $kind  a value of pg_page_base_settings_keys()
 * @param mixed  $value
 * @return string 10 hex characters
 */
function pg_page_base_setting_digest($kind, $value)
{
    if ($kind === 'flag') {
        $text = ($value === 1 || $value === '1' || $value === true) ? '1' : '0';
    } elseif ($kind === 'meta') {
        $text = pg_meta_tags_encode(pg_meta_tags_normalize(is_array($value) ? $value : (string)$value));
    } else {
        $text = is_scalar($value) ? trim(str_replace(array("\r\n", "\r"), "\n", (string)$value)) : '';
        if ($kind === 'list') {
            $text = implode(',', array_filter(array_map('trim', explode(',', $text)), 'strlen'));
        }
    }
    return substr(sha1($text), 0, 10);
}

/**
 * The base a tab gets: the tree's hash and, behind a dot, a digest of every
 * setting (pure). The editor sends the whole text back as it is.
 *
 * After a save the tab goes on holding the values it posted, which may
 * differ from the stored ones (a colleague's value was kept, a name was
 * cleaned); both digests are then given, `tab:stored`. The draft state and
 * the times are the exception: the tab takes those from the save's reply.
 *
 * @param string     $hash   pg_page_base_hash()
 * @param array      $tab    the settings as the tab holds them
 * @param array|null $stored the settings as stored; null when the tab holds those
 * @return string
 */
function pg_page_base_with_settings($hash, $tab, $stored = null)
{
    if ($stored === null) $stored = $tab;
    $parts = array();
    foreach (pg_page_base_settings_keys() as $key => $kind) {
        if (!array_key_exists($key, $stored)) continue;
        $is     = pg_page_base_setting_digest($kind, $stored[$key]);
        $holds  = (array_key_exists($key, $tab) && !in_array($key, pg_page_base_live_keys(), true))
            ? pg_page_base_setting_digest($kind, $tab[$key]) : $is;
        $parts[] = $key . '=' . $holds . ($holds === $is ? '' : ':' . $is);
    }
    return $hash . ($parts ? '.' . implode(',', $parts) : '');
}

/**
 * The settings that say whether and when the page is on the site.
 */
function pg_page_base_live_keys()
{
    return array('page_draft', 'page_publish_at', 'page_unpublish_at');
}

/**
 * The settings' digests in a base (pure): key => array(tab, stored); empty
 * for a base without them.
 *
 * @param string|null $base
 * @return array
 */
function pg_page_base_settings_read($base)
{
    $base = (string)$base;
    $dot  = strpos($base, '.');
    $out  = array();
    if ($dot === false) return $out;

    $keys = pg_page_base_settings_keys();
    foreach (explode(',', substr($base, $dot + 1)) as $part) {
        if (preg_match('/^([a-z_]+)=([0-9a-f]{10})(?::([0-9a-f]{10}))?$/', $part, $m) && isset($keys[$m[1]])) {
            $out[$m[1]] = array($m[2], isset($m[3]) ? $m[3] : $m[2]);
        }
    }
    return $out;
}

/**
 * A posted page with the settings somebody else changed since the tab
 * loaded it (pure).
 *
 * The editor posts every setting with every page, also those its person
 * never touched. One the tab did not change takes the stored value; one
 * changed on both sides keeps the tab's.
 *
 * live: 'published' when the page was put on the site meanwhile and the tab
 * still saves it as a draft (writing it would put unfinished work on the
 * site, so the caller leaves the page alone); 'off' when it was taken off
 * the site meanwhile and stays off; '' otherwise.
 *
 * @param array       $page   the page as posted
 * @param string|null $base   the base the tab sent
 * @param array       $stored the page as pg_designer_load_pages() gives it now
 * @return array page, kept (keys), replaced (keys), live
 */
function pg_page_base_settings_merge($page, $base, $stored)
{
    $out  = array('page' => $page, 'kept' => array(), 'replaced' => array(), 'live' => '');
    $keys = pg_page_base_settings_keys();

    foreach (pg_page_base_settings_read($base) as $key => $digests) {
        if (!array_key_exists($key, $page) || !array_key_exists($key, $stored)) continue;
        $posted_is = pg_page_base_setting_digest($keys[$key], $page[$key]);
        $stored_is = pg_page_base_setting_digest($keys[$key], $stored[$key]);
        if ($posted_is === $stored_is) continue;

        $moved = ($stored_is !== $digests[1]);
        if ($posted_is !== $digests[0]) {
            if ($moved) $out['replaced'][] = $key;
            continue;
        }
        $out['page'][$key] = $stored[$key];
        if ($key === 'page_draft') {
            $out['live'] = !empty($stored[$key]) ? 'off' : 'published';
        } elseif ($moved) {
            $out['kept'][] = $key;
        }
        // The AI mark belongs to the text: the stored text brings its own.
        if (isset($page['ai_fields']) && is_array($page['ai_fields']) && in_array($key, array('page_title', 'page_meta_description'), true)) {
            $marks = array_values(array_diff($out['page']['ai_fields'], array($key)));
            if (isset($stored['ai_fields']) && is_array($stored['ai_fields']) && in_array($key, $stored['ai_fields'], true)) $marks[] = $key;
            $out['page']['ai_fields'] = $marks;
        }
    }
    // The times that went with a move are part of its message.
    if ($out['live'] !== '') {
        $out['kept'] = array_values(array_diff($out['kept'], pg_page_base_live_keys()));
    }
    return $out;
}

/**
 * The settings of a merge by the labels the screens give them, comma
 * separated.
 *
 * @param array $keys
 * @return string
 */
function pg_page_base_settings_labels($keys)
{
    $labels = array(
        'page_name' => lang('Page Name'), 'page_folder' => lang('Page Folder'), 'page_draft' => lang('Draft - not on the site'),
        'page_publish_at' => lang('Publish at'), 'page_unpublish_at' => lang('Take off the site at'),
        'page_title' => lang('Page Title'), 'page_meta_description' => lang('Meta Description'),
        'page_search' => lang('Include in site search'), 'page_search_keywords' => lang('Search Keywords'),
        'page_sitemap' => lang('Include in the site map'), 'page_home' => lang('Set As Homepage'),
        'page_canonical_url' => lang('Canonical Address'), 'page_meta_tags' => lang('Meta tags'),
        'page_custom_jsonld' => lang('JSON-LD for this page'),
        'page_noindex' => lang('Search engines'), 'page_nofollow' => lang('Search engines'),
        'page_noarchive' => lang('Search engines'), 'page_max_snippet' => lang('Search engines'),
    );
    $out = array();
    foreach ((array)$keys as $key) {
        $out[] = isset($labels[$key]) ? $labels[$key] : lang('Comments');
    }
    return implode(', ', array_unique($out));
}

/**
 * What the save says about a merged page.
 *
 * @param array  $merge pg_page_base_settings_merge()
 * @param string $name  the page's name
 * @param bool   $full  the person decides whether the page is on the site
 * @return array messages
 */
function pg_page_base_settings_messages($merge, $name, $full)
{
    $vars = array($name);
    if ($merge['live'] === 'published') {
        return array($full
            ? lang(array('string' => 'The page "{var:1}" was put on the site after you opened it, so your draft of it was not saved. Press Publish to put your changes on the site.', 'vars' => $vars))
            : lang(array('string' => 'The page "{var:1}" was put on the site after you opened it, so your changes to it were not saved. Reload the editor to see the latest version.', 'vars' => $vars)));
    }
    $out = array();
    if ($merge['live'] === 'off') {
        $out[] = $full
            ? lang(array('string' => 'The page "{var:1}" was taken off the site after you opened it, so your changes were saved as a draft. Press Publish again to put it back on the site.', 'vars' => $vars))
            : lang(array('string' => 'The page "{var:1}" was taken off the site after you opened it, so your changes were saved as a draft.', 'vars' => $vars));
    }
    if ($merge['kept']) {
        $out[] = lang(array(
            'string' => 'Settings of the page "{var:1}" were changed elsewhere after you opened it and stay as they are now: {var:2}. Reload the editor to see them.',
            'vars'   => array($name, pg_page_base_settings_labels($merge['kept']))));
    }
    if ($merge['replaced']) {
        $out[] = lang(array(
            'string' => 'Settings of the page "{var:1}" were changed elsewhere after you opened it, and your values replaced them: {var:2}.',
            'vars'   => array($name, pg_page_base_settings_labels($merge['replaced']))));
    }
    return $out;
}
