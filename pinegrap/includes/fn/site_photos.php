<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Free photos for the pages a "Describe it" run builds (designer/site_photos).
 * Each picture band the run draws carries the English words of its photo
 * (pg_sketch_ai_box_asks()); once a page is built, the run asks here for one
 * photo per sample picture of each band. The free photos are searched
 * through the Kodpen API (photo_route.php), those that need their credit
 * shown are left out, and the rest are kept as the site's files in the
 * public folder "Photos" under the top folder, so the page shows them from
 * the site itself. A band whose words find too few photos is
 * searched again by fewer of them; one with no photo found keeps its sample.
 *
 * Memory: docs/memory/designer/site-photos.md, site-photos-search.md
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/photo_route.php');

// Photos one request (one page) may keep.
define('PG_SITE_PHOTOS_PAGE', 6);
// Bands one request may ask for.
define('PG_SITE_PHOTOS_BANDS', 4);
// Photos one band may ask for (a carousel's three slides).
define('PG_SITE_PHOTOS_BAND', 3);
// The longest side a photo is kept at, in pixels: a page shows it no larger,
// and the original of a stock photo may be a camera's own size.
define('PG_SITE_PHOTOS_EDGE', 2560);
// Further photos one request may try in place of lost ones: one a band.
define('PG_SITE_PHOTOS_SPARE', 4);
// Requests a person may make in a minute: one a page of the run.
define('PG_SITE_PHOTOS_PER_MINUTE', 12);

/**
 * What a request may ask, checked and cut. Pure.
 *
 * @param array $request asks: [{q, n}], skip: photo ids already used
 *                       on the run's other pages
 * @return array asks [{q, n}] (n up to PG_SITE_PHOTOS_BAND, PG_SITE_PHOTOS_PAGE
 *               in all, shared so that no band that asked gets none), skip (ids)
 */
function pg_site_photos_input($request)
{
    $asks = array();

    foreach ((isset($request['asks']) && is_array($request['asks'])) ? $request['asks'] : array() as $ask) {
        if (count($asks) >= PG_SITE_PHOTOS_BANDS) {
            break;
        }

        $q = is_array($ask) ? pg_site_photos_words($ask['q'] ?? '') : '';
        $n = (is_array($ask) && isset($ask['n']) && is_numeric($ask['n'])) ? max(0, min(PG_SITE_PHOTOS_BAND, (int) $ask['n'])) : 0;
        $asks[] = array('q' => $q, 'n' => ($q === '') ? 0 : $n);
    }

    // Past the page's most, the last bands give up photos first, but each
    // keeps one: a band with none would show sample pictures.
    $over = array_sum(array_column($asks, 'n')) - PG_SITE_PHOTOS_PAGE;

    for ($i = count($asks) - 1; ($i >= 0) && ($over > 0); $i--) {
        $give = min($over, max(0, $asks[$i]['n'] - 1));
        $asks[$i]['n'] -= $give;
        $over -= $give;
    }

    $skip = array();

    foreach ((isset($request['skip']) && is_array($request['skip'])) ? $request['skip'] : array() as $id) {
        if ((pg_photo_route_id($id) !== '') && (count($skip) < 60)) {
            $skip[] = pg_photo_route_same($id);
        }
    }

    return array('asks' => $asks, 'skip' => $skip);
}

/**
 * A search's answer without the photos that have to stand beside their
 * credit: a page has no place for one. Pure.
 *
 * @param array $found ws_canvas_photo_search()'s
 * @return array the same
 */
function pg_site_photos_shown($found)
{
    $found['photos'] = array_values(array_filter($found['photos'], function ($record) {
        return empty($record['creditRequired']);
    }));

    return $found;
}

/**
 * A photo's search words: plain letters, digits and spaces, at most 60
 * characters. Pure.
 *
 * @param mixed $text
 * @return string
 */
function pg_site_photos_words($text)
{
    $text = is_scalar($text) ? strip_tags((string) $text) : '';
    $text = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[^\p{L}\p{N}\s-]+/u', ' ', $text)));

    return trim(mb_substr($text, 0, 60));
}

/**
 * A photo's alternative text: its title without a file's extension, or the
 * words it was found by when the title says nothing of what it shows (none,
 * a number, the name a camera or a phone gave the file, a list of tags).
 * Pure.
 *
 * @param mixed  $title
 * @param string $words the band's search words
 * @return string at most 120 characters
 */
function pg_site_photos_alt($title, $words)
{
    $title = is_scalar($title) ? trim((string) preg_replace('/\s+/u', ' ', (string) $title)) : '';
    $title = (string) preg_replace('/\.(?:jpe?g|png|gif|webp|tiff?)$/i', '', $title);
    // A stock archive's wrapping: "Free closeup aircraft engine image".
    $title = (string) preg_replace('/^free (.+) (?:image|photo|picture)$/iu', '$1', $title);
    $letters = trim((string) preg_replace('/[^\p{L}]+/u', ' ', $title));

    if (($letters === '') || preg_match('/^(?:img|dsc[nf]?|p|pict?|pxl|dji|mvi|gopr|cimg|sam|scan|image|photo|picture|untitled)$/i', $letters)) {
        $title = $words;
    }

    // Tags: many short parts between commas, or three all in small letters
    // ("Rome, Lazio, Italy" is a title).
    $parts = preg_split('/\s*[,;]\s*/u', $title, -1, PREG_SPLIT_NO_EMPTY);
    $long = $parts ? preg_grep('/^\S+(?: \S+)?$/u', $parts, PREG_GREP_INVERT) : array();

    if (!$long && is_array($parts) && (count($parts) >= ((mb_strtolower($title) === $title) ? 3 : 4))) {
        $title = $words;
    }

    return trim(mb_substr($title, 0, 120));
}

/**
 * The first $n records not yet used, by id. Pure.
 *
 * @param array    $records ws_canvas_photo_search()'s photos
 * @param int      $n
 * @param string[] $used    ids taken already (the run's other pages, this
 *                          request's earlier bands)
 * @return array
 */
function pg_site_photos_pick($records, $n, $used)
{
    $out = array();

    foreach (is_array($records) ? $records : array() as $record) {
        if (count($out) >= $n) {
            break;
        }

        $id = is_array($record) ? pg_photo_route_same($record['id'] ?? '') : '';

        if ($id !== '' && !in_array($id, $used, true)) {
            $out[] = $record;
            $used[] = $id;
        }
    }

    return $out;
}

/**
 * The first $n photos that can be kept: one that is lost on the way (its
 * download, its bytes) gives its place to the next record, while $spare
 * lasts. Pure apart from $keep.
 *
 * @param array    $records ws_canvas_photo_search()'s photos
 * @param int      $n
 * @param string[] $used    ids tried already, added to
 * @param int      $spare   further photos the request may try, taken from
 * @param callable $keep    function (array $record): array|string|null, the
 *                          kept photo, or why its source could not be asked
 *                          for it again
 * @param string   $refused set to the last such reason, left as it is without one
 * @return array the kept photos
 */
function pg_site_photos_gather($records, $n, &$used, &$spare, $keep, &$refused = '')
{
    $kept = array();

    foreach (pg_site_photos_pick($records, $n + $spare, $used) as $i => $record) {
        if (count($kept) >= $n) {
            break;
        }

        if ($i >= $n) {
            $spare--;
        }

        $used[] = pg_photo_route_same($record['id']);
        $photo = call_user_func($keep, $record);

        if (is_array($photo)) {
            $kept[] = $photo;
        } elseif (is_string($photo) && ($photo !== '')) {
            $refused = $photo;
        }
    }

    return $kept;
}

/**
 * The photos of each band, kept. A band whose words find fewer unused photos
 * than it asks for, or whose found photos are lost on the way past what
 * $spare makes up for, is searched again by the shorter forms of its words
 * (ws_canvas_photo_queries()) until it has enough. Words searched for an
 * earlier band are not searched again. Once a search fails (the Kodpen API is
 * held back or down, Openverse itself is busy) nothing more is searched, for this band or the next
 * ones; the photos found before it are kept.
 *
 * @param array    $asks   pg_site_photos_input()'s
 * @param string[] $used   ids taken already on the run's other pages
 * @param int      $spare  further photos the request may try in place of lost
 *                         ones (pg_site_photos_gather())
 * @param callable $search words => ws_canvas_photo_search()'s answer
 * @param callable $keep   function (array $record, string $words):
 *                         array|string|null, pg_site_photos_gather()'s; $words
 *                         are those that found the photo
 * @return array photos: for each band its kept photos; stopped: the error
 *               ('busy', 'down') of the search that ended the searching, or
 *               of the downloads that left a band without any photo of those
 *               found; '' for none
 */
function pg_site_photos_find($asks, $used, $spare, $search, $keep)
{
    $out = array();
    $answers = array();
    $stopped = '';
    $lost = '';

    foreach ($asks as $ask) {
        $kept = array();
        $refused = '';

        foreach (($ask['n'] > 0) ? ws_canvas_photo_queries($ask['q']) : array() as $words) {
            if (!isset($answers[$words])) {
                if ($stopped !== '') {
                    continue;
                }

                $answers[$words] = call_user_func($search, $words);
                $stopped = (string) $answers[$words]['error'];
            }

            $kept = array_merge($kept, pg_site_photos_gather($answers[$words]['photos'], $ask['n'] - count($kept), $used, $spare, function ($record) use ($keep, $words) {
                return call_user_func($keep, $record, $words);
            }, $refused));

            if (count($kept) >= $ask['n']) {
                break;
            }
        }

        $lost = (!$kept && ($refused !== '')) ? $refused : $lost;
        $out[] = $kept;
    }

    return array('photos' => $out, 'stopped' => ($stopped !== '') ? $stopped : $lost);
}

/**
 * A picture file brought down to PG_SITE_PHOTOS_EDGE in place; one that
 * fits is left as it is.
 *
 * @param string $path
 * @param int    $quality pg_image_settings() resize_quality
 * @return array|null width and height as the file is shown (its Exif
 *                    orientation applied); null for no picture
 */
function pg_site_photos_fit($path, $quality)
{
    pg_image_upload_cap_apply($path, PG_SITE_PHOTOS_EDGE, $quality);
    clearstatcache(true, $path);
    $size = @getimagesize($path);

    if (!$size) {
        return null;
    }

    // Orientations 5 to 8 are the quarter turns.
    $turned = ($size[2] === IMAGETYPE_JPEG) && (pg_image_jpeg_orientation($path) >= 5);

    return array('width' => (int) $size[$turned ? 1 : 0], 'height' => (int) $size[$turned ? 0 : 1]);
}

/**
 * A found photo kept as a site file at the size a page shows
 * (pg_site_photos_fit()), its row with it.
 *
 * @param array $record ws_canvas_photo_search()'s
 * @param int   $folder
 * @param array $user
 * @param string $error ws_canvas_photo_bytes()'s
 * @return array|null id, url, width, height; null when it could not be kept
 */
function pg_site_photos_file($record, $folder, $user, &$error = '')
{
    $file = ws_canvas_photo_keep($record, $folder, $user, $error);

    if ($file === null) {
        return null;
    }

    $path = FILE_DIRECTORY_PATH . '/' . (string) db_value("SELECT name FROM files WHERE id = '" . (int) $file['id'] . "'");
    $before = is_file($path) ? (int) filesize($path) : 0;
    $fit = ($before > 0) ? pg_site_photos_fit($path, pg_image_settings()['resize_quality']) : null;

    if ($fit === null) {
        return $file;
    }

    if ((int) filesize($path) !== $before) {
        db_q("UPDATE files SET size = ?" . (pg_schema_has('files', 'image_width') ? ", image_width = " . $fit['width'] . ", image_height = " . $fit['height'] : '') . " WHERE id = ?",
            array((int) filesize($path), (int) $file['id']));
    }

    return $fit + $file;
}

/**
 * The editor's request (designer/site_photos): for each band, the photos
 * found and kept as the site's files, in its order: {id, url, alt, width,
 * height} (the kept file's size in pixels, 0 when unknown). A band
 * whose search or download failed gets fewer or none; the run keeps its
 * samples there. `stopped` says why the searching ended early, '' when it
 * did not (pg_site_photos_find()).
 *
 * @param array $request pg_site_photos_input()'s
 * @param array $user    validate_user()
 * @return array the JSON answer
 */
function pg_site_photos_request($request, $user)
{
    $fail = function ($message) {
        return array('status' => 'error', 'message' => $message);
    };
    $in = pg_site_photos_input($request);

    if (!array_sum(array_column($in['asks'], 'n'))) {
        return array('status' => 'success', 'photos' => array_fill(0, count($in['asks']), array()), 'stopped' => '');
    }

    if (!function_exists('ws_canvas_photo_search')) {
        if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
            return $fail(lang('Free photos cannot be searched here.'));
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_photos.php');
    }

    if (function_exists('waf_rate_exceeded') && waf_rate_exceeded('site_photos|' . (int) $user['id'], 'site_photos', PG_SITE_PHOTOS_PER_MINUTE, 60)) {
        return $fail(lang('You are asking for drafts too quickly. Please wait a moment.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_attach.php');
    $folder = pg_design_ai_attach_top_folder(lang('Photos'), $user);

    if (!$folder['ok']) {
        return $fail(lang('The folder for the pictures could not be made.'));
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $found = pg_site_photos_find($in['asks'], $in['skip'], PG_SITE_PHOTOS_SPARE, function ($words) {
        return pg_site_photos_shown(ws_canvas_photo_search('openverse', $words, 1, ''));
    }, function ($record, $words) use ($folder, $user) {
        $file = pg_site_photos_file($record, (int) $folder['folder'], $user, $error);

        return ($file === null) ? (string) $error : array('id' => (string) $record['id'], 'url' => (string) $file['url'], 'alt' => pg_site_photos_alt($record['title'], $words),
            'width' => (int) $file['width'], 'height' => (int) $file['height']);
    });

    return array('status' => 'success') + $found;
}

/**
 * One free photo kept as a site file in the public folder "Photos", read
 * again from its source by its id.
 *
 * @param string $id   pg_photo_route_id()'s
 * @param array  $user
 * @return array error (the refusal in the person's language, '' for none), url, alt, width, height
 */
function pg_site_photos_keep($id, $user)
{
    if (!function_exists('ws_canvas_photo_find')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_photos.php');
    }

    if (function_exists('waf_rate_exceeded') && waf_rate_exceeded('site_photos|' . (int) $user['id'], 'site_photos', PG_SITE_PHOTOS_PER_MINUTE, 60)) {
        return array('error' => lang('You are asking for drafts too quickly. Please wait a moment.'));
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $found = ws_canvas_photo_find('openverse', $id, '');

    if ($found['error'] !== '') {
        return array('error' => ($found['error'] === 'missing') ? lang('The photo is no longer offered by its source; ask for another one.') : lang('The photo source did not answer. Try again later.'));
    }

    if (!empty($found['record']['creditRequired'])) {
        return array('error' => lang('This photo may be shown only with its credit beside it, which a page has no place for. Choose another one.'));
    }

    $title = (string) $found['record']['title'];

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_attach.php');
    $folder = pg_design_ai_attach_top_folder(lang('Photos'), $user);
    $file = $folder['ok'] ? pg_site_photos_file($found['record'], (int) $folder['folder'], $user) : null;

    if ($file === null) {
        return array('error' => lang('The photo could not be kept.'));
    }

    return array('error' => '', 'url' => (string) $file['url'], 'alt' => pg_site_photos_alt($title, $title),
        'width' => (int) $file['width'], 'height' => (int) $file['height']);
}
