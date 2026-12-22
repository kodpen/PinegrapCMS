<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Free photos for the pages a "Describe it" run builds (designer/site_photos).
 * Each picture band the run draws carries the English words of its photo
 * (pg_sketch_ai_box_asks()); once a page is built, the run asks here for one
 * photo per sample picture of each band. The photos are searched on
 * Openverse under its free licences only (CC0 and public domain, no credit
 * needed: ws_canvas_photo_openverse_licences()) and kept as the site's files
 * in the public folder "Photos" under the top folder, so the page shows
 * them from the site itself. A band whose words find too few photos is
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

// Photos one request (one page) may keep.
define('PG_SITE_PHOTOS_PAGE', 6);
// Bands one request may ask for.
define('PG_SITE_PHOTOS_BANDS', 4);
// Photos one band may ask for (a carousel's three slides).
define('PG_SITE_PHOTOS_BAND', 3);
// Requests a person may make in a minute: one a page of the run.
define('PG_SITE_PHOTOS_PER_MINUTE', 12);

/**
 * What a request may ask, checked and cut. Pure.
 *
 * @param array $request asks: [{q, n}], skip: Openverse ids already used
 *                       on the run's other pages
 * @return array asks [{q, n}] (n 1 to PG_SITE_PHOTOS_BAND, PG_SITE_PHOTOS_PAGE
 *               in all; a band past them asks for none), skip (ids)
 */
function pg_site_photos_input($request)
{
    $asks = array();
    $room = PG_SITE_PHOTOS_PAGE;

    foreach ((isset($request['asks']) && is_array($request['asks'])) ? $request['asks'] : array() as $ask) {
        if (count($asks) >= PG_SITE_PHOTOS_BANDS) {
            break;
        }

        $q = is_array($ask) ? pg_site_photos_words($ask['q'] ?? '') : '';
        $n = (is_array($ask) && isset($ask['n']) && is_numeric($ask['n'])) ? max(0, min(PG_SITE_PHOTOS_BAND, (int) $ask['n'])) : 0;
        $n = min($n, $room);
        $asks[] = array('q' => $q, 'n' => ($q === '') ? 0 : $n);
        $room -= ($q === '') ? 0 : $n;
    }

    $skip = array();

    foreach ((isset($request['skip']) && is_array($request['skip'])) ? $request['skip'] : array() as $id) {
        if (is_string($id) && preg_match('/^[0-9a-f-]{8,64}$/i', $id) && count($skip) < 60) {
            $skip[] = strtolower($id);
        }
    }

    return array('asks' => $asks, 'skip' => $skip);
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

        $id = is_array($record) ? strtolower((string) ($record['id'] ?? '')) : '';

        if ($id !== '' && !in_array($id, $used, true)) {
            $out[] = $record;
            $used[] = $id;
        }
    }

    return $out;
}

/**
 * The photos of each band. A band whose words find fewer unused photos than
 * it asks for is searched again by the shorter forms of its words
 * (ws_canvas_photo_queries()) until it has enough. Words searched for an
 * earlier band are not searched again. Once a search fails (Openverse is busy
 * or does not answer) nothing more is searched, for this band or the next
 * ones; the photos found before it are kept.
 *
 * @param array    $asks   pg_site_photos_input()'s
 * @param string[] $used   ids taken already on the run's other pages
 * @param callable $search words => ws_canvas_photo_search()'s answer
 * @return array for each band its records
 */
function pg_site_photos_find($asks, $used, $search)
{
    $out = array();
    $answers = array();
    $failed = false;

    foreach ($asks as $ask) {
        $records = array();

        foreach (($ask['n'] > 0) ? ws_canvas_photo_queries($ask['q']) : array() as $words) {
            if (!isset($answers[$words])) {
                if ($failed) {
                    continue;
                }

                $answers[$words] = $search($words);
                $failed = ($answers[$words]['error'] !== '');
            }

            foreach (pg_site_photos_pick($answers[$words]['photos'], $ask['n'] - count($records), $used) as $record) {
                $records[] = $record;
                $used[] = strtolower((string) $record['id']);
            }

            if (count($records) >= $ask['n']) {
                break;
            }
        }

        $out[] = $records;
    }

    return $out;
}

/**
 * The editor's request (designer/site_photos): for each band, the photos
 * found and kept as the site's files, in its order: {id, url, alt, width,
 * height} (the kept file's size in pixels, 0 when unknown). A band
 * whose search or download failed gets fewer or none; the run keeps its
 * samples there.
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
        return array('status' => 'success', 'photos' => array_fill(0, count($in['asks']), array()));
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

    $found = pg_site_photos_find($in['asks'], $in['skip'], function ($words) {
        return ws_canvas_photo_search('openverse', $words, 1, '');
    });
    $out = array();

    foreach ($found as $records) {
        $kept = array();

        foreach ($records as $record) {
            $file = ws_canvas_photo_keep($record, (int) $folder['folder'], $user);

            if ($file !== null) {
                $kept[] = array('id' => (string) $record['id'], 'url' => (string) $file['url'], 'alt' => mb_substr(trim((string) $record['title']), 0, 120),
                    'width' => isset($file['width']) ? (int) $file['width'] : 0, 'height' => isset($file['height']) ? (int) $file['height'] : 0);
            }
        }

        $out[] = $kept;
    }

    return array('status' => 'success', 'photos' => $out);
}

/**
 * One free photo kept as a site file in the public folder "Photos", read
 * again from its source by its id.
 *
 * @param string $id   an Openverse id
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
        return array('error' => ($found['error'] === 'missing') ? lang('The photo is no longer offered by Openverse; ask for another one.') : lang('Openverse did not answer; try again later.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_attach.php');
    $folder = pg_design_ai_attach_top_folder(lang('Photos'), $user);
    $file = $folder['ok'] ? ws_canvas_photo_keep($found['record'], (int) $folder['folder'], $user) : null;

    if ($file === null) {
        return array('error' => lang('The photo could not be kept.'));
    }

    return array('error' => '', 'url' => (string) $file['url'], 'alt' => mb_substr((string) $found['record']['title'], 0, 120),
        'width' => (int) $file['width'], 'height' => (int) $file['height']);
}
