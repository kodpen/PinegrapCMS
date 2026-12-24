<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * When a file stops being public, its addresses are cleared from the
 * connected Cloudflare cache (docs/memory/platform/cloudflare-file-not-public.md).
 *
 * Every place that moves or deletes a file, or moves a folder or changes its
 * access, calls pg_cloudflare_note_files() before it writes. Once the writes
 * are done pg_cloudflare_files_settle() compares: a noted file that is not
 * public any more has its addresses cleared in one request. A screen that
 * tells its person settles itself (respond() of api.php,
 * pg_cloudflare_files_notice(), pg_cloudflare_files_quick_answer()); for every other request it runs at the end.
 *
 * tests/cloudflare_files_test.php lists the writers, so a new one is not
 * missed.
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
 * How many addresses are cleared one by one; past it everything is cleared
 * once. Cloudflare takes 100 prefixes in one request on every plan, and a
 * free plan five requests a minute.
 *
 * @return int
 */
function pg_cloudflare_files_limit()
{
    return 100;
}

/**
 * What this request noted: files (id => name, the public ones) and the
 * folder tree as it was before the first write.
 *
 * @return array files, tree, registered
 */
function &pg_cloudflare_files_noted()
{
    static $noted = array('files' => array(), 'tree' => null, 'registered' => false);

    return $noted;
}

/**
 * The folder rows and the Recycle Bin's id as they are now.
 * pg_folder_access_tree() keeps its first answer for the whole request, and
 * here the tree is asked for before and after a write.
 *
 * @return array rows, bin
 */
function pg_cloudflare_files_tree()
{
    $rows = array();

    foreach (db_items("SELECT folder_id, folder_parent, folder_access_control_type FROM folder") as $row) {
        $rows[$row['folder_id']] = $row;
    }

    return array('rows' => $rows, 'bin' => (int) pg_recycle_bin_folder_id(true));
}

/**
 * A folder and every folder below it. Pure.
 *
 * @param array $rows       folder_id => row with folder_parent
 * @param int[] $folder_ids
 * @return int[]
 */
function pg_cloudflare_files_below($rows, $folder_ids)
{
    $children = array();

    foreach ($rows as $id => $row) {
        $children[(int) $row['folder_parent']][] = (int) $id;
    }

    $stack = array_map('intval', (array) $folder_ids);
    $below = array();

    while ($stack) {
        $id = array_pop($stack);

        if (($id <= 0) || isset($below[$id])) {
            continue;
        }

        $below[$id] = $id;

        foreach (isset($children[$id]) ? $children[$id] : array() as $child) {
            $stack[] = $child;
        }
    }

    return array_values($below);
}

/**
 * Whether a shared cache may keep a file: its folder is public, and it is
 * none of the files get_file.php always sends as private (an attachment, an
 * ERP document or a Workspace file kept outside any folder). Pure.
 *
 * @param array $file name, folder, attachment
 * @param array $tree pg_cloudflare_files_tree()
 * @return bool
 */
function pg_cloudflare_file_public($file, $tree)
{
    if (!empty($file['attachment'])) {
        return false;
    }

    if (((int) $file['folder'] <= 0) && preg_match('/^(erp|ws)-/i', (string) $file['name'])) {
        return false;
    }

    return pg_folder_access_resolve($tree['rows'], $file['folder'], $tree['bin']) === 'public';
}

/**
 * The files rows with the given ids, or in the given folders.
 *
 * @param string $column id or folder
 * @param int[]  $ids
 * @return array
 */
function pg_cloudflare_files_rows($column, $ids)
{
    $rows = array();
    $ids = array_unique(array_filter(array_map('intval', (array) $ids)));

    foreach (array_chunk($ids, 1000) as $chunk) {
        $found = db_items("SELECT id, name, folder, attachment FROM files WHERE " . (($column === 'folder') ? 'folder' : 'id') . " IN (" . implode(',', $chunk) . ")");
        $rows = array_merge($rows, $found);
    }

    return $rows;
}

/**
 * Whether anything can be done or said about a copy: a Cloudflare connection,
 * or a request that came through a CDN.
 *
 * @return bool
 */
function pg_cloudflare_files_matter()
{
    if (pg_cloudflare_connection()) {
        return true;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/image_negotiation.php');

    return pg_image_behind_proxy($_SERVER);
}

/**
 * Called before a write that can take files out of the public: files moved or
 * deleted, folders moved, deleted or given another access (every file below
 * them is noted). Only the files that are public now are kept; what the write
 * made of them is looked at by pg_cloudflare_files_settle(), so a write that
 * was refused or changed nothing clears nothing.
 *
 * @param int[] $file_ids
 * @param int[] $folder_ids
 * @return void
 */
function pg_cloudflare_note_files($file_ids, $folder_ids = array())
{
    if (!pg_cloudflare_files_matter()) {
        return;
    }

    $noted = &pg_cloudflare_files_noted();

    if ($noted['tree'] === null) {
        $noted['tree'] = pg_cloudflare_files_tree();
    }

    $rows = array_merge(
        pg_cloudflare_files_rows('id', $file_ids),
        pg_cloudflare_files_rows('folder', $folder_ids ? pg_cloudflare_files_below($noted['tree']['rows'], $folder_ids) : array()));

    foreach ($rows as $file) {
        // The first name noted is the address the file was given out at.
        if (!isset($noted['files'][(int) $file['id']]) && pg_cloudflare_file_public($file, $noted['tree'])) {
            $noted['files'][(int) $file['id']] = (string) $file['name'];
        }
    }

    if ($noted['files'] && !$noted['registered']) {
        $noted['registered'] = true;
        register_shutdown_function('pg_cloudflare_files_shutdown');
    }
}

/**
 * The noted files that are not public any more: gone, or in a folder that is
 * not. Pure.
 *
 * @param array $noted id => name
 * @param array $rows  their files rows as they are now
 * @param array $tree  pg_cloudflare_files_tree()
 * @return array id => name
 */
function pg_cloudflare_files_left($noted, $rows, $tree)
{
    foreach ($rows as $file) {
        if (pg_cloudflare_file_public($file, $tree)) {
            unset($noted[(int) $file['id']]);
        }
    }

    return $noted;
}

/**
 * The hosts a file is given out at: the site's own and its twin with or
 * without "www.", as long as the zone holds it. Cloudflare refuses a whole
 * request for one address of another zone. Pure.
 *
 * @param string $host HOSTNAME_SETTING, a port allowed
 * @param string $zone the zone's name, '' when it is not known
 * @return string[]
 */
function pg_cloudflare_file_hosts($host, $zone)
{
    $host = strtolower(preg_replace('~:\d+$~', '', trim((string) $host)));
    $twin = (strpos($host, 'www.') === 0) ? substr($host, 4) : 'www.' . $host;
    $hosts = array($host);

    if (((string) $zone !== '') && (pg_cloudflare_zone_for_host(array(array('id' => 'zone', 'name' => $zone)), $twin) !== '')) {
        $hosts[] = $twin;
    }

    return $hosts;
}

/**
 * The addresses to clear, as Cloudflare's purge by prefix takes them: host
 * and path, no scheme and no query string. A prefix clears its address with
 * every query string, so the small versions (?w=, ?f=) and the stamped
 * addresses (?v=) go with it; a purge by full address would need each query
 * string spelled out. Pure.
 *
 * @param string[] $names    file names
 * @param string[] $links    short link names that show one of the files
 * @param string[] $hosts    pg_cloudflare_file_hosts()
 * @param string   $path     PATH
 * @param string[] $prefixes the language prefixes a short link answers under
 * @return string[]
 */
function pg_cloudflare_file_addresses($names, $links, $hosts, $path, $prefixes)
{
    $paths = array();

    foreach ($names as $name) {
        $paths[] = (string) $name;
    }

    foreach ($links as $link) {
        $paths[] = (string) $link;

        foreach ($prefixes as $prefix) {
            $paths[] = $prefix . '/' . $link;
        }
    }

    // What a browser sends as it is typed though a link has it encoded: the
    // "[1]" of a second file of one name, a parenthesis.
    $plain = array('%21' => '!', '%24' => '$', '%26' => '&', '%27' => "'", '%28' => '(', '%29' => ')', '%2A' => '*', '%2B' => '+', '%2C' => ',', '%3A' => ':', '%3B' => ';', '%3D' => '=', '%40' => '@', '%5B' => '[', '%5D' => ']');
    $addresses = array();

    foreach ($paths as $name) {
        $encoded = str_replace('%2F', '/', rawurlencode($name));

        foreach (array_unique(array($encoded, strtr($encoded, $plain))) as $form) {
            foreach ($hosts as $host) {
                $addresses[$host . $path . $form] = true;
            }
        }
    }

    return array_map('strval', array_keys($addresses));
}

/**
 * The language prefixes of config.translation_prefixes ("en=en,de=de"), read
 * as router.php reads them. Pure.
 *
 * @param string $stored
 * @return string[]
 */
function pg_cloudflare_file_languages($stored)
{
    $prefixes = array();

    foreach (explode(',', (string) $stored) as $pair) {
        $prefix = strtolower(trim(explode('=', $pair, 2)[0]));

        if ($prefix !== '') {
            $prefixes[] = $prefix;
        }
    }

    return $prefixes;
}

/**
 * Clears the addresses of the noted files that are not public any more. The
 * switch "Clear it together with Pinegrap's cache" is not asked: it is about
 * Purge Cache and the upgrade, and a private file is private whatever it says.
 *
 * @return array|null null when no file left the public; else state
 *                    ('cleared', 'everything', 'refused' or 'no_connection')
 *                    and reason (Cloudflare's, for 'refused')
 */
function pg_cloudflare_files_settle()
{
    $noted = &pg_cloudflare_files_noted();

    if (!$noted['files']) {
        return null;
    }

    $files = $noted['files'];
    $noted['files'] = array();
    $noted['tree'] = null;

    $left = pg_cloudflare_files_left($files, pg_cloudflare_files_rows('id', array_keys($files)), pg_cloudflare_files_tree());

    if (!$left) {
        return null;
    }

    $connection = pg_cloudflare_connection();
    $result = array('state' => 'no_connection', 'reason' => '');

    if ($connection) {

        $addresses = array();

        if (count($left) <= pg_cloudflare_files_limit()) {

            $links = array();

            foreach (db_items("SELECT name FROM short_links WHERE destination_type = 'file' AND file_id IN ('" . implode("','", array_keys($left)) . "')") as $link) {
                $links[] = $link['name'];
            }

            $addresses = pg_cloudflare_file_addresses(
                $left,
                $links,
                pg_cloudflare_file_hosts(HOSTNAME_SETTING, $connection['zone_name']),
                PATH,
                pg_cloudflare_file_languages(defined('TRANSLATION_PREFIXES') ? TRANSLATION_PREFIXES : ''));

        }

        $everything = !$addresses || (count($addresses) > pg_cloudflare_files_limit());
        $sent = pg_staff_lang(function () use ($connection, $everything, $addresses) {
            return pg_cloudflare_purge_send($connection, $everything ? array('purge_everything' => true) : array('prefixes' => $addresses));
        });
        $result = array('state' => !$sent['ok'] ? 'refused' : ($everything ? 'everything' : 'cleared'), 'reason' => $sent['reason']);

    }

    // Kept for whoever does not see a screen: an application, the Workspace.
    if (!pg_cloudflare_files_cleared($result)) {
        $sentence = pg_staff_lang(function () use ($result) {
            return pg_cloudflare_files_sentence($result);
        });
        log_activity($sentence . ' (' . implode(', ', array_slice($left, 0, 5)) . ((count($left) > 5) ? ', …' : '') . ')', 'SYSTEM');
    }

    return $result;
}

/**
 * What the screen says, plain text.
 *
 * @param array $result pg_cloudflare_files_settle()
 * @return string
 */
function pg_cloudflare_files_sentence($result)
{
    if ($result['state'] === 'cleared') {
        return lang('The copies at Cloudflare were cleared.');
    }

    if ($result['state'] === 'everything') {
        return lang('Everything Cloudflare kept of the site was cleared, because many files stopped being public.');
    }

    if ($result['state'] === 'refused') {
        return lang(array('string' => 'The copies at Cloudflare could not be cleared, and it may go on giving them out for up to a week: {var:1}', 'vars' => array($result['reason'])));
    }

    return lang('No Cloudflare connection is set up here, so a CDN in front of the site may go on giving out the old copy for up to a week.');
}

/**
 * Whether the copies were cleared.
 *
 * @param array $result pg_cloudflare_files_settle()
 * @return bool
 */
function pg_cloudflare_files_cleared($result)
{
    return ($result['state'] === 'cleared') || ($result['state'] === 'everything');
}

/**
 * A panel answer with the sentence (cdn_message) and whether the copies were
 * cleared (cdn_cleared); the File Manager shows it as a toast of its own.
 *
 * @param mixed $response
 * @return mixed
 */
function pg_cloudflare_files_answer($response)
{
    $result = pg_cloudflare_files_settle();

    if (($result !== null) && is_array($response)) {
        $response['cdn_message'] = pg_cloudflare_files_sentence($result);
        $response['cdn_cleared'] = pg_cloudflare_files_cleared($result);
    }

    return $response;
}

/**
 * The answer of a value changed in a list, with the sentence as its notice.
 *
 * @param array $answer
 * @return array
 */
function pg_cloudflare_files_quick_answer($answer)
{
    $result = pg_cloudflare_files_settle();

    if ($result !== null) {
        $answer['notice'] = pg_cloudflare_files_sentence($result);
    }

    return $answer;
}

/**
 * The same sentence on the next screen of a form: a notice when the copies
 * were cleared, else a warning.
 *
 * @param object $liveform
 * @return void
 */
function pg_cloudflare_files_notice($liveform)
{
    $result = pg_cloudflare_files_settle();

    if ($result === null) {
        return;
    }

    if (pg_cloudflare_files_cleared($result)) {
        $liveform->add_notice(h(pg_cloudflare_files_sentence($result)));
    } else {
        $liveform->add_warning(h(pg_cloudflare_files_sentence($result)));
    }
}

/**
 * The end of a request that told nobody. Registered again so it runs after
 * the request's other shutdown work, once the answer has gone out: nobody
 * waits on Cloudflare then.
 *
 * @param bool $last
 * @return void
 */
function pg_cloudflare_files_shutdown($last = false)
{
    $noted = &pg_cloudflare_files_noted();

    if (!$noted['files']) {
        return;
    }

    if (!$last) {
        register_shutdown_function('pg_cloudflare_files_shutdown', true);
        return;
    }

    if ((PHP_SAPI !== 'cli') && function_exists('fastcgi_finish_request')) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        @fastcgi_finish_request();
    }

    pg_cloudflare_files_settle();
}
