<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Media of a content import: the files an export points at (a WordPress
 * attachment, an <img> in a post or page body) are fetched from the old site
 * into the file library and the body's addresses are rewritten to the stored
 * file.
 *
 * - A fetch goes through pg_curl_run() into a temporary file with a cap of
 *   its own (PG_IMPORT_MEDIA_MAX), the address checked and pinned (no address
 *   inside the network), https only: an http address is asked for over https.
 * - The file is stored by pg_file_store_upload(), so the name rules, the
 *   refused extensions and the picture size cap of an upload apply.
 * - Every fetched file is listed in import_items as kind file with the key
 *   'media:' + sha1 of its address, so an attachment and a body that name
 *   the same address share one file, and undo removes it.
 * - A fetch that fails leaves the address as written; the writer names it in
 *   its answer and the report lists it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_pictures.php');

// The most pictures of one body asked for where the item cannot be taken up
// again (a product), and the most that may fail where it can.
const PG_IMPORT_MEDIA_PER_ITEM = 25;

// Seconds one fetch may take.
const PG_IMPORT_MEDIA_TIMEOUT = 20;

// The largest file fetched, in bytes. PHP's upload limits say nothing here:
// no visitor sends the file, the server fetches it.
const PG_IMPORT_MEDIA_MAX = 67108864;

/**
 * An address as the import fetches and keys it: http(s) or
 * protocol-relative, fragment dropped, asked for over https. '' for
 * anything else (data:, relative, javascript:). Pure.
 *
 * @param string $url
 * @return string
 */
function pg_import_media_normal($url)
{
    $url = trim(html_entity_decode((string) $url, ENT_QUOTES, 'UTF-8'));
    $url = preg_replace('/#.*$/s', '', $url);

    if (strncmp($url, '//', 2) === 0) {
        $url = 'https:' . $url;
    } elseif (preg_match('#^http://#i', $url)) {
        $url = 'https://' . substr($url, 7);
    } elseif (preg_match('#^https://#i', $url)) {
        $url = 'https://' . substr($url, 8);
    } else {
        return '';
    }

    $host = parse_url($url, PHP_URL_HOST);

    if (!is_string($host) || ($host === '') || preg_match('/\s/', $url)) {
        return '';
    }

    return $url;
}

/**
 * The full-size picture behind a WordPress size variant
 * (photo-300x200.jpg → photo.jpg, photo-scaled.jpg → photo.jpg), '' when
 * the address names no variant. Fetched first, so a body and the
 * attachment share one file. Pure.
 *
 * @param string $url a pg_import_media_normal() address
 * @return string
 */
function pg_import_media_original($url)
{
    $url = (string) $url;
    $query = '';

    if (($at = strpos($url, '?')) !== false) {
        $query = substr($url, $at);
        $url = substr($url, 0, $at);
    }

    $original = preg_replace('/-(?:\d+x\d+|scaled)(\.[a-z0-9]{2,5})$/i', '$1', $url);

    return ($original !== $url) ? $original . $query : '';
}

// The import_items key of a fetched address.
function pg_import_media_key($url)
{
    return 'media:' . sha1((string) $url);
}

/**
 * The name a fetched file is offered under, before prepare_file_name(): the
 * last segment of the address, an extension from the answer's type when it
 * has none. Pure.
 *
 * @param string $url
 * @param string $content_type
 * @return string
 */
function pg_import_media_name($url, $content_type = '')
{
    $path = (string) parse_url((string) $url, PHP_URL_PATH);
    $name = pg_basename(rawurldecode($path));
    $name = trim(str_replace(array('/', '\\'), '', $name));

    if ($name === '') {
        $name = 'file';
    }

    $types = array(
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp',
        'image/svg+xml' => 'svg', 'image/avif' => 'avif', 'application/pdf' => 'pdf',
    );
    $type = strtolower(trim(explode(';', (string) $content_type)[0]));

    if ((strpos($name, '.') === false) && isset($types[$type])) {
        $name .= '.' . $types[$type];
    }

    return $name;
}

/**
 * Why no answer came, in the panel's language: the refusals of
 * api_http_check_url() and the commonest curl errors by their number;
 * anything else is curl's own words. Pure.
 *
 * @param string $error
 * @param int    $errno curl's error number, 0 for an address never asked
 * @return string
 */
function pg_import_media_transport_text($error, $errno)
{
    $numbers = array(
        6  => lang('The address does not resolve.'),
        7  => lang('could not be reached'),
        28 => lang('the site did not answer in time'),
        35 => lang('could not be reached'),
        60 => lang('its certificate could not be verified'),
    );
    $refusals = array(
        '' => lang('no answer'),
        'The address is not a valid URL.' => lang('The address is not a valid URL.'),
        'The name in this address cannot be used here as it is written. Write its xn-- form.' => lang('The name in this address cannot be used here as it is written. Write its xn-- form.'),
        'Only http and https addresses are called.' => lang('Only http and https addresses are called.'),
        'Outgoing addresses must be https.' => lang('Outgoing addresses must be https.'),
        'The address does not resolve.' => lang('The address does not resolve.'),
        'That address is inside this network and is not called.' => lang('That address is inside this network and is not called.'),
    );

    return $numbers[$errno] ?? ($refusals[$error] ?? $error);
}

/**
 * Why a fetch's answer is not kept, '' when it is. $images_only refuses an
 * answer that is not a picture (a body's <img> answered with an error page).
 * Pure.
 *
 * @param array $answer pg_curl_run() with 'cap' and 'sink'
 * @param int   $max    the cap, in bytes
 * @param bool  $images_only
 * @return string
 */
function pg_import_media_refusal($answer, $max, $images_only)
{
    if (!empty($answer['capped'])) {
        return lang(array('string' => 'The file is larger than {var:1}, the largest file that is fetched from another site.', 'vars' => array(convert_bytes_to_string((int) $max, 1))));
    }

    if (!empty($answer['write_failed'])) {
        return lang('The server could not write a temporary file.');
    }

    $status = (int) ($answer['status'] ?? 0);

    if (empty($answer['ok'])) {
        $error = trim((string) ($answer['error'] ?? ''));

        return ($status > 0)
            ? lang(array('string' => 'The other site answered {var:1}.', 'vars' => array($status)))
            : lang(array('string' => 'The file could not be fetched: {var:1}', 'vars' => array(pg_import_media_transport_text($error, (int) ($answer['errno'] ?? 0)))));
    }

    if ((int) ($answer['received'] ?? 0) <= 0) {
        return lang('The other site sent an empty file.');
    }

    if ($images_only && (stripos(trim((string) ($answer['content_type'] ?? '')), 'image/') !== 0)) {
        return lang('The address did not answer with a picture.');
    }

    return '';
}

/**
 * The kind of picture some bytes are, by the bytes alone, '' for anything
 * else (an error page, a script). Pure.
 *
 * @param string $head the file's first 4 KB
 * @return string jpg, png, gif, webp, avif, heic, bmp, ico, tif or svg
 */
function pg_import_media_kind($head)
{
    $head = (string) $head;

    foreach (array(
        'jpg' => "\xFF\xD8\xFF", 'png' => "\x89PNG\r\n\x1A\n", 'gif' => 'GIF8', 'bmp' => 'BM', 'ico' => "\0\0\1\0",
    ) as $kind => $start) {
        if (strncmp($head, $start, strlen($start)) === 0) {
            return $kind;
        }
    }

    if ((strncmp($head, "II*\0", 4) === 0) || (strncmp($head, "MM\0*", 4) === 0)) {
        return 'tif';
    }

    if ((substr($head, 0, 4) === 'RIFF') && (substr($head, 8, 4) === 'WEBP')) {
        return 'webp';
    }

    if (substr($head, 4, 4) === 'ftyp') {
        // The major brand, then the compatible ones: an AVIF may lead with
        // the general one of its container.
        $brands = substr($head, 8, 56);

        if (preg_match('/avi[fs]/', $brands)) {
            return 'avif';
        }

        return preg_match('/hei[cxms]|hev[cx]|mif1/', $brands) ? 'heic' : '';
    }

    // A drawing is a text whose first element is <svg>, after a declaration,
    // comments and a doctype.
    $text = preg_replace('/^\xEF\xBB\xBF/', '', $head);

    return preg_match('/^\s*(?:<\?xml[^>]*>\s*)?(?:<!--.*?-->\s*)*(?:<!DOCTYPE\s+svg[^>\[]*(?:\[[^\]]*\])?[^>]*>\s*)?(?:<!--.*?-->\s*)*<svg[\s>]/is', $text) ? 'svg' : '';
}

/**
 * A picture's name with the extension of the kind its bytes are: "photo.jpg"
 * that is a WebP becomes "photo.webp", "image.php" a "image.jpg", "sku-1.5" a
 * "sku-1.5.png". Pure.
 *
 * @param string $name pg_import_media_name()
 * @param string $kind pg_import_media_kind()
 * @return string
 */
function pg_import_media_kind_name($name, $kind)
{
    $same = array('jpg' => array('jpg', 'jpeg'), 'tif' => array('tif', 'tiff'), 'heic' => array('heic', 'heif'));
    $dot = strrpos((string) $name, '.');
    $extension = ($dot === false) ? '' : strtolower(substr($name, $dot + 1));

    if (in_array($extension, $same[$kind] ?? array($kind), true)) {
        return (string) $name;
    }

    // A page or another kind of picture gives its ending up; anything else
    // behind a dot is part of the name.
    if (preg_match('/^(?:jpe?g?|jfif|png|gif|webp|avif|hei[cf]|bmp|ico|tiff?|svg|php\d?|aspx?|ashx|jsp|cgi|do|html?|img|image|bin|tmp)$/', $extension)) {
        $name = substr($name, 0, $dot);
    }

    return (($name === '') ? 'file' : $name) . '.' . $kind;
}

/**
 * The address an answer sends to, '' when it sends nowhere, to something
 * that is no web address, or for the fourth time. Pure.
 *
 * @param array $answer pg_curl_run()
 * @param int   $hop    how many were followed already
 * @return string
 */
function pg_import_media_redirect($answer, $hop)
{
    $status = (int) ($answer['status'] ?? 0);

    if (($hop >= 3) || !in_array($status, array(301, 302, 303, 307, 308), true)) {
        return '';
    }

    return pg_import_media_normal(str_replace('&', '&amp;', (string) ($answer['redirect'] ?? '')));
}

/**
 * Whether an address that failed may answer later: no answer, a busy or a
 * broken server, a disk without room. Pure.
 *
 * @param array $answer pg_curl_run()
 * @return bool
 */
function pg_import_media_again($answer)
{
    if (!empty($answer['write_failed'])) {
        return true;
    }

    if (!empty($answer['capped'])) {
        return false;
    }

    $status = (int) ($answer['status'] ?? 0);

    if (($status === 408) || ($status === 429) || ($status >= 500)) {
        return true;
    }

    // An address refused before it was asked has no cURL error; a name that
    // did not resolve is the one of them that may be found later.
    return ((int) ($answer['errno'] ?? 0) !== 0) || (($answer['error'] ?? '') === 'The address does not resolve.');
}

/**
 * The picture address of each <img> of a body: src, else the address a
 * lazy loader keeps (data-src, data-lazy-src, data-srcset), else the
 * largest srcset entry. Normal addresses, each once, in order. Pure.
 *
 * @param string $html
 * @return string[]
 */
function pg_import_media_img_sources($html)
{
    $out = array();

    foreach (pg_import_media_img_tags((string) $html) as $tag) {
        $url = pg_import_media_img_source($tag['attrs']);

        if (($url !== '') && !in_array($url, $out, true)) {
            $out[] = $url;
        }
    }

    return $out;
}

/**
 * The body with every <img> whose address is in $map pointing at the stored
 * file: src set, srcset, sizes and the lazy loaders' attributes dropped (one
 * stored file is the only source). Other tags stay byte for byte. Pure.
 *
 * @param string $html
 * @param array  $map normal address => new address
 * @return string
 */
function pg_import_media_rewrite($html, $map)
{
    $html = (string) $html;

    if (!$map) {
        return $html;
    }

    $drop = array('src', 'srcset', 'sizes', 'data-src', 'data-lazy-src', 'data-srcset', 'data-lazy-srcset', 'data-orig-file', 'data-large-file', 'data-medium-file');
    $offset = 0;
    $out = '';

    foreach (pg_import_media_img_tags($html) as $tag) {
        $url = pg_import_media_img_source($tag['attrs']);

        if (($url === '') || !isset($map[$url])) {
            continue;
        }

        $kept = '';

        foreach ($tag['attrs'] as $attr) {
            if (!in_array($attr['name'], $drop, true)) {
                $kept .= ' ' . $attr['raw'];
            }
        }

        $out .= substr($html, $offset, $tag['start'] - $offset)
            . '<img src="' . htmlspecialchars((string) $map[$url], ENT_QUOTES, 'UTF-8') . '"' . $kept . ($tag['closed'] ? ' />' : '>');
        $offset = $tag['start'] + $tag['length'];
    }

    return $out . substr($html, $offset);
}

/**
 * The <img> tags of a body with their place and attributes. Pure.
 *
 * @param string $html
 * @return array[] start, length, closed, attrs (name lower case, value decoded, raw)
 */
function pg_import_media_img_tags($html)
{
    $tags = array();

    if (!preg_match_all('/<img\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>/i', (string) $html, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        return $tags;
    }

    foreach ($found as $match) {
        $inner = $match[1][0];
        $closed = (substr(rtrim($inner), -1) === '/');

        if ($closed) {
            $inner = substr(rtrim($inner), 0, -1);
        }

        $attrs = array();
        preg_match_all('/([^\s=\/"\'>]+)(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s"\'>]+))?/', $inner, $pairs, PREG_SET_ORDER);

        foreach ($pairs as $pair) {
            $value = isset($pair[2]) ? $pair[2] : '';

            if (($value !== '') && (($value[0] === '"') || ($value[0] === "'"))) {
                $value = substr($value, 1, -1);
            }

            $attrs[] = array(
                'name'  => strtolower($pair[1]),
                'value' => html_entity_decode($value, ENT_QUOTES, 'UTF-8'),
                'raw'   => $pair[0],
            );
        }

        $tags[] = array('start' => $match[0][1], 'length' => strlen($match[0][0]), 'closed' => $closed, 'attrs' => $attrs);
    }

    return $tags;
}

/**
 * The address one <img> shows, normal, '' when it names none to fetch.
 * Pure.
 *
 * @param array $attrs pg_import_media_img_tags() attributes
 * @return string
 */
function pg_import_media_img_source($attrs)
{
    $by_name = array();

    foreach ((array) $attrs as $attr) {
        if (!isset($by_name[$attr['name']])) {
            $by_name[$attr['name']] = $attr['value'];
        }
    }

    // A lazy loader keeps the real picture aside and a placeholder in src.
    foreach (array('data-src', 'data-lazy-src', 'src') as $name) {
        $url = pg_import_media_normal($by_name[$name] ?? '');

        if ($url !== '') {
            return $url;
        }
    }

    foreach (array('data-srcset', 'data-lazy-srcset', 'srcset') as $name) {
        $url = pg_import_media_normal(pg_import_media_srcset_best($by_name[$name] ?? ''));

        if ($url !== '') {
            return $url;
        }
    }

    return '';
}

/**
 * The widest entry of a srcset (by its w descriptor, else its density), ''
 * when it has none. Pure.
 *
 * @param string $srcset
 * @return string
 */
function pg_import_media_srcset_best($srcset)
{
    $best = '';
    $best_size = -1.0;

    foreach (explode(',', (string) $srcset) as $entry) {
        $parts = preg_split('/\s+/', trim($entry));

        if (!$parts || ($parts[0] === '')) {
            continue;
        }

        $size = 1.0;

        if (isset($parts[1]) && preg_match('/^(\d*\.?\d+)([wx])$/i', $parts[1], $m)) {
            $size = (float) $m[1];
        }

        if ($size > $best_size) {
            $best_size = $size;
            $best = $parts[0];
        }
    }

    return $best;
}

// ---- Fetching ----------------------------------------------------------------

// The folder fetched files go to: the mapped one, else the root folder.
function pg_import_media_folder($import)
{
    $folder = (int) ($import['mapping']['file_folder'] ?? 0);

    if (($folder > 0) && (int) db_value("SELECT COUNT(*) FROM folder WHERE folder_id = '" . $folder . "'") > 0) {
        return $folder;
    }

    return (int) db_value("SELECT folder_id FROM folder WHERE folder_parent = '0' ORDER BY folder_id LIMIT 1");
}

/**
 * The addresses a file is looked for at: the full-size picture of a
 * WordPress size variant first, then its own. Pure.
 *
 * @param string $url   normal
 * @param bool   $exact no full-size picture looked for
 * @return string[]
 */
function pg_import_media_tries($url, $exact = false)
{
    $original = $exact ? '' : pg_import_media_original($url);

    return ($original !== '') ? array($original, $url) : array($url);
}

/**
 * The file one of these addresses was fetched into by these imports, null
 * when none is there.
 *
 * @param int[]    $related pg_import_related_ids()
 * @param string[] $tries   pg_import_media_tries()
 * @return array{id:int,name:string}|null
 */
function pg_import_media_known($related, $tries)
{
    foreach ($tries as $try) {
        $id = pg_import_item_id($related, 'file', pg_import_media_key($try));
        $name = ($id > 0) ? (string) db_value("SELECT name FROM files WHERE id = '" . $id . "'") : '';

        if ($name !== '') {
            return array('id' => $id, 'name' => $name);
        }
    }

    return null;
}

/**
 * The stored file of an address: one these imports fetched already, else
 * fetched now (the full-size picture of a WordPress size variant first),
 * unless the import leaves the files out.
 *
 * @param array  $import pg_import_get()
 * @param int[]  $related pg_import_related_ids()
 * @param string $url    as written in the export
 * @param array  $options images_only (bool), kinds (string[], the
 *                        pg_import_media_kind() ones taken; left out, all),
 *                        exact (bool, no full-size picture looked for),
 *                        description (string)
 * @return array{ok:bool,id:int,name:string,reason:string,again:bool} again:
 *         a failed address may answer later
 */
function pg_import_media_fetch($import, $related, $url, $options = array())
{
    $url = pg_import_media_normal($url);

    if ($url === '') {
        return array('ok' => false, 'id' => 0, 'name' => '', 'reason' => lang('The address is not a web address.'), 'again' => false);
    }

    $tries = pg_import_media_tries($url, !empty($options['exact']));
    $known = pg_import_media_known($related, $tries);

    if ($known !== null) {
        return array('ok' => true, 'id' => $known['id'], 'name' => $known['name'], 'reason' => '', 'again' => false);
    }

    if (pg_import_left_out($import, 'file_folder')) {
        return array('ok' => false, 'id' => 0, 'name' => '', 'reason' => lang('Files are left out of this import.'), 'again' => false);
    }

    $reason = '';
    $again = false;

    foreach ($tries as $try) {
        $stored = pg_import_media_download($import, $try, $options);

        if ($stored['ok']) {
            db("INSERT IGNORE INTO import_items SET
                import_id = '" . (int) $import['id'] . "',
                kind = 'file',
                item_id = '" . (int) $stored['id'] . "',
                source_key = '" . e(pg_import_media_key($try)) . "'");

            return $stored;
        }

        // The size variant's own reason is the one worth naming.
        $reason = $stored['reason'];
        $again = $stored['again'];
    }

    return array('ok' => false, 'id' => 0, 'name' => '', 'reason' => $reason, 'again' => $again);
}

/**
 * The body of an address into a file. Where a site sends to is asked as an
 * address of its own, so it passes the same check as the first one.
 *
 * @param string $url
 * @param string $temp the file written
 * @param int    $max  bytes taken at most
 * @return array|null pg_curl_run() of the last address, null when the file cannot be written
 */
function pg_import_media_get($url, $temp, $max)
{
    for ($hop = 0; ; $hop++) {
        $handle = @fopen($temp, 'wb');

        if ($handle === false) {
            return null;
        }

        $answer = pg_curl_run('GET', $url, array(
            'sink'          => $handle,
            'cap'           => $max,
            'timeout'       => PG_IMPORT_MEDIA_TIMEOUT,
            'check_address' => true,
        ));

        fclose($handle);

        $next = pg_import_media_redirect($answer, $hop);

        if ($next === '') {
            return $answer;
        }

        $url = $next;
    }
}

/**
 * The name a fetched picture is stored by, and why it is refused. What a
 * picture is, its bytes say, not the type the other site names nor the
 * ending of the address.
 *
 * @param string   $temp  the file fetched
 * @param string   $name  its name by the address
 * @param string[] $kinds the kinds taken, none for every picture
 * @return string[] name, refusal ('' when it is taken)
 */
function pg_import_media_picture($temp, $name, $kinds = array())
{
    $kind = pg_import_media_kind((string) @file_get_contents($temp, false, null, 0, 4096));

    if ($kind === '') {
        return array($name, lang('The address did not answer with a picture.'));
    }

    if ($kinds && !in_array($kind, $kinds, true)) {
        return array($name, lang(array('string' => 'A {var:1} picture is not shown by every browser.', 'vars' => array(strtoupper($kind)))));
    }

    $name = pg_import_media_kind_name($name, $kind);

    // A transfer or a source that was cut shows as a broken picture.
    return array($name, pg_picture_file_broken($temp, $name) ? lang('The picture is damaged or was cut off.') : '');
}

/**
 * Whether a fetched picture can be read whole, as the checks and the removal
 * of its location do; memory_limit is raised for it where that is allowed.
 * Running out would end the step at the same picture every time. A file that
 * is no picture is not read.
 *
 * @param string $temp
 * @param int    $size bytes
 * @return bool
 */
function pg_import_media_memory($temp, $size)
{
    if (pg_import_media_kind((string) @file_get_contents($temp, false, null, 0, 4096)) === '') {
        return true;
    }

    pg_photo_location_memory($size);
    $limit = pg_ini_bytes(@ini_get('memory_limit'));

    return ($limit === 0) || ($limit >= 2 * (int) $size + memory_get_usage(true));
}

/**
 * One address into the file library.
 *
 * @param array  $import
 * @param string $url normal
 * @param array  $options
 * @return array{ok:bool,id:int,name:string,reason:string,again:bool}
 */
function pg_import_media_download($import, $url, $options)
{
    // The person who started the import made it, also when the job stored it.
    return pg_import_media_store($url, 'import_' . (int) $import['id'] . '_media.tmp', pg_import_media_folder($import), (int) $import['user_id'], $options);
}

/**
 * Fetches one address and stores it: room, size, memory and the picture's
 * kind asked on the way. Nothing stays of a refused one.
 *
 * @param string $url     normal
 * @param string $temp    the temporary file's name below data/temp
 * @param int    $folder
 * @param int    $user_id whose file it becomes
 * @param array  $options images_only, kinds, description (pg_import_media_fetch())
 * @return array{ok:bool,id:int,name:string,reason:string,again:bool}
 */
function pg_import_media_store($url, $temp, $folder, $user_id, $options)
{
    $fail = function ($reason, $again = false) {
        return array('ok' => false, 'id' => 0, 'name' => '', 'reason' => $reason, 'again' => $again);
    };

    require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');

    $max = PG_IMPORT_MEDIA_MAX;

    // The temporary file and the stored one stand side by side for a moment.
    if (!pg_explorer_disk_has_room($max)) {
        return $fail(lang('There is not enough room on the server for this file.'), true);
    }

    $temp = PG_FUNCTIONS_DIR . '/data/temp/' . $temp;
    $answer = pg_import_media_get($url, $temp, $max);

    if ($answer === null) {
        return $fail(lang('The server could not write a temporary file.'), true);
    }

    $refusal = pg_import_media_refusal($answer, $max, false);
    $again = ($refusal !== '') && pg_import_media_again($answer);
    $name = pg_import_media_name($url, (string) $answer['content_type']);

    if (($refusal === '') && !pg_import_media_memory($temp, (int) $answer['received'])) {
        $refusal = lang('The server has too little memory for a picture of this size.');
    }

    if (($refusal === '') && !empty($options['images_only'])) {
        list($name, $refusal) = pg_import_media_picture($temp, $name, $options['kinds'] ?? array());
    }

    if ($refusal !== '') {
        @unlink($temp);

        return $fail($refusal, $again);
    }

    $stored = pg_file_store_upload($temp, $name, (int) $answer['received'], array(
        'folder'         => (int) $folder,
        'description'    => mb_substr(trim((string) ($options['description'] ?? '')), 0, 255),
        'image_settings' => function_exists('pg_image_settings') ? pg_image_settings() : array(),
        'file_max'       => $max,
    ));

    @unlink($temp);

    if (empty($stored['ok'])) {
        return $fail((string) ($stored['message'] ?? lang('The file could not be stored.')));
    }

    db("UPDATE files SET user = '" . (int) $user_id . "' WHERE id = '" . (int) $stored['file']['id'] . "'");

    return array('ok' => true, 'id' => (int) $stored['file']['id'], 'name' => (string) $stored['file']['name'], 'reason' => '', 'again' => false);
}

/**
 * A body with its pictures in the file library: each <img> address fetched
 * and rewritten to the stored file. A picture that could not be fetched keeps
 * its address and is named in the notes.
 *
 * With $import['stop'] (pg_import_run()) the item can be taken up again: once
 * that time is up and a picture was fetched, PgImportPicturesGoOn ends the
 * step, so every picture gets its turn. Each step fetches one at least, so it
 * comes to an end. Without it PG_IMPORT_MEDIA_PER_ITEM are asked for.
 *
 * @param array  $import
 * @param int[]  $related
 * @param string $html
 * @return array{html:string,notes:array<string,string>} notes: why, by address
 * @throws PgImportPicturesGoOn
 */
function pg_import_media_localize($import, $related, $html)
{
    $map = array();
    $notes = array();
    $ahead = array();
    $behind = array();
    $fetched = 0;

    foreach (pg_import_media_img_sources($html) as $url) {
        $known = pg_import_media_known($related, pg_import_media_tries($url));

        if ($known !== null) {
            $map[$url] = OUTPUT_PATH . $known['name'];
            $behind = array_merge($behind, $ahead);
            $ahead = array();
        } else {
            $ahead[] = $url;
        }
    }

    // One before a picture that is here failed in an earlier step, most
    // likely: it is asked last, not first in every step.
    $waiting = array_merge($ahead, $behind);
    $stop = (float) ($import['stop'] ?? 0);
    $left_out = pg_import_left_out($import, 'file_folder');

    foreach ($waiting as $url) {
        if (($stop > 0) && ($fetched > 0) && (microtime(true) >= $stop)) {
            throw new PgImportPicturesGoOn();
        }

        if (!$left_out && ((($stop > 0) ? count($notes) : count($map) + count($notes)) >= PG_IMPORT_MEDIA_PER_ITEM)) {
            $why = ($stop > 0)
                ? lang(array('string' => 'Not asked for, because {var:1} pictures of this text failed before.', 'vars' => array(PG_IMPORT_MEDIA_PER_ITEM)))
                : lang(array('string' => 'Not asked for, because one text fetches {var:1} pictures at most.', 'vars' => array(PG_IMPORT_MEDIA_PER_ITEM)));
            $notes += array_fill_keys(array_slice($waiting, $fetched + count($notes)), $why);
            break;
        }

        $stored = pg_import_media_fetch($import, $related, $url, array('images_only' => true));

        if ($stored['ok']) {
            $map[$url] = OUTPUT_PATH . $stored['name'];
            $fetched++;
        } else {
            $notes[$url] = $stored['reason'];
        }
    }

    return array('html' => pg_import_media_rewrite($html, $map), 'notes' => $notes);
}

/**
 * The pictures a writer left at their old address as one line for the
 * report: how many, what becomes of them, then each reason with its
 * addresses, as many as a report line holds, each on a row of its own. Pure
 * but for lang().
 *
 * @param array<string,string> $notes pg_import_media_localize()
 * @return string
 */
function pg_import_media_notes_line($notes)
{
    if (!$notes) {
        return '';
    }

    $line = lang(array(
        'string' => 'Pictures that stay at the old address: {var:1}. They will be lost when the old site closes, and importing the file again does not fetch them.',
        'vars'   => array(pg_format_number(count($notes), 0)),
    ));
    $by_reason = array();

    foreach ($notes as $url => $reason) {
        $by_reason[$reason][] = $url;
    }

    $named = 0;

    foreach ($by_reason as $reason => $urls) {
        $part = "\n" . $reason;

        foreach ($urls as $url) {
            $part .= "\n" . $url;

            if (mb_strlen($line . $part) > PG_IMPORT_REASON_LENGTH - 60) {
                return $line . "\n" . lang(array('string' => 'and {var:1} more.', 'vars' => array(pg_format_number(count($notes) - $named, 0))));
            }

            $line .= $part;
            $part = '';
            $named++;
        }
    }

    return $line;
}
