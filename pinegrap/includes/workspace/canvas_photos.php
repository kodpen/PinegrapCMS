<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - stock photos an agent places on a canvas, from the two
 * sources the Artifact Canvas's Import offers: Free photos (Openverse,
 * keyless, CC0 and public domain only) and From Unsplash (where the site's
 * Unsplash access key is set up on Connections, pg_unsplash_key()). The
 * server searches the free photos, for the editor's Photos mode too
 * (pg_image_editor_action_free_photos()), through the Kodpen API
 * (photo_route.php), and Openverse itself only while that address is away;
 * Unsplash is asked itself (its own dialog asks it from the browser). The
 * sources are asked only on their fixed hosts and with a timeout. The
 * Unsplash key travels in the Authorization header, never in an address, an
 * answer or a log line.
 *
 * The records are read as the editor's model reads them (M.openverseRecord(),
 * pgUnsplash.pure.photo()) and a placed photo becomes the layer the editor
 * makes: an Openverse photo is downloaded, checked as a picture and kept as
 * a file beside the canvas's file (pg_image_editor_keep_picture()); an
 * Unsplash photo keeps the address the API returned and is counted as a
 * download once, as the panel's dialog does. Both keep their credit, read
 * back as one line (ws_canvas_photo_credit_line()).
 *
 * The pure parts are tested in tests/workspace_canvas_photos_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
    exit;
}

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/photo_route.php');

/**
 * The photo sources. Pure.
 *
 * @return string[]
 */
function ws_canvas_photo_sources()
{
    return array('openverse', 'unsplash');
}

/**
 * The last page the search route takes (its page parameter's max): a page
 * past it is never offered as a next one. Pure.
 *
 * @return int
 */
function ws_canvas_photo_page_max()
{
    return 50;
}

/**
 * Whether an address may be asked: https on one of the photo sources'
 * fixed hosts, without a port, a user or a password. Pure.
 *
 * @param mixed $url
 * @return bool
 */
function ws_canvas_photo_host_allowed($url)
{
    return pg_photo_route_host_allowed($url, array('api.unsplash.com', 'images.unsplash.com'));
}

// The Openverse API and the licences asked for, which the editor's model has
// words for (OPENVERSE_LICENCES).
function ws_canvas_photo_openverse_api()
{
    return 'https://api.openverse.org/v1/images/';
}

function ws_canvas_photo_openverse_licences()
{
    return array('cc0', 'pdm');
}

/**
 * An Openverse search address: CC0 and public domain photographs, twenty a
 * page; '' for an empty search. Pure.
 *
 * @param mixed $q
 * @param mixed $page
 * @return string
 */
function ws_canvas_photo_openverse_search_url($q, $page)
{
    $q = trim(is_string($q) ? $q : '');

    if ($q === '') {
        return '';
    }

    return ws_canvas_photo_openverse_api() . '?q=' . rawurlencode($q) . '&license=' . implode(',', ws_canvas_photo_openverse_licences()) . '&category=photograph&page_size=20&page=' . max(1, (int) $page);
}

/**
 * The searches a phrase may take on Openverse, in order. Openverse finds
 * only the photos that match every word, so a phrase that finds too few is
 * searched again by its last two words (what an English phrase names:
 * "control room" of "scada control room"), its first two, and the first of
 * the last two, which mostly names the subject ("bakery" of "bakery
 * interior"); joining words are left out of these. Two words or more before a word like
 * "at" or "with" stand for the whole phrase in them, since what follows is
 * only the setting ("olive grove" of "olive grove at sunset", not "grove
 * sunset"). A phrase with search signs (quotes, a
 * minus before a word) is searched only as it is. At most four, each once:
 * Openverse gives a keyless caller few searches a day. Pure.
 *
 * @param mixed $q
 * @return string[] none for an empty phrase
 */
function ws_canvas_photo_queries($q)
{
    $q = is_string($q) ? $q : '';
    $q = trim(preg_replace('/\s+/u', ' ', $q) ?? $q);

    if ($q === '') {
        return array();
    }

    // false (text that is not UTF-8) is left as it is too.
    if (preg_match('/[^\p{L}\p{M}\p{N}\'’ -]|(?:^| )-[^ ]/u', $q) !== 0) {
        return array($q);
    }

    $setting = array('at', 'by', 'for', 'from', 'in', 'on', 'to', 'with');
    $joining = array_merge($setting, array('-', 'a', 'an', 'and', 'of', 'or', 'the'));
    $words = array();

    foreach (explode(' ', $q) as $word) {
        $small = mb_strtolower($word);

        if (in_array($small, $setting, true) && (count($words) >= 2)) {
            break;
        }

        if (!in_array($small, $joining, true)) {
            $words[] = $word;
        }
    }

    if (!$words) {
        return array($q);
    }

    return array_values(array_unique(array(
        $q,
        implode(' ', array_slice($words, -2)),
        implode(' ', array_slice($words, 0, 2)),
        $words[max(0, count($words) - 2)],
    )));
}

/**
 * An Openverse id as the API knows it (a UUID, lower case), else ''. Pure.
 *
 * @param mixed $id
 * @return string
 */
function ws_canvas_photo_openverse_id($id)
{
    $id = is_string($id) ? strtolower(trim($id)) : '';

    return preg_match('~^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$~D', $id) ? $id : '';
}

// A link kept only over https, else '' (the model's openverseLink()).
function ws_canvas_photo_link($href)
{
    return (is_string($href) && preg_match('~^https://[^\s"\'<>]+$~D', $href)) ? $href : '';
}

/**
 * One Openverse record, twin of M.openverseRecord(): null under another
 * licence or without a proper id; the picture addresses are built from the
 * id on Openverse's own thumbnail proxy, never taken from the record. Pure.
 *
 * @param mixed $r decoded as arrays
 * @return array|null id, title, creator, creatorUrl, license, licenseUrl, page, thumb, full, width, height
 */
function ws_canvas_photo_openverse_record($r)
{
    $id = is_array($r) ? ws_canvas_photo_openverse_id($r['id'] ?? null) : '';
    $licence = is_array($r) ? strtolower((string) ($r['license'] ?? '')) : '';

    if (($id === '') || !in_array($licence, ws_canvas_photo_openverse_licences(), true)) {
        return null;
    }

    $thumb = ws_canvas_photo_openverse_api() . $id . '/thumb/';

    return array(
        'id'         => $id,
        'title'      => trim((string) ($r['title'] ?? '')),
        'creator'    => trim((string) ($r['creator'] ?? '')),
        'creatorUrl' => ws_canvas_photo_link($r['creator_url'] ?? null),
        'license'    => $licence,
        'licenseUrl' => ws_canvas_photo_link($r['license_url'] ?? null),
        'page'       => ws_canvas_photo_link($r['foreign_landing_url'] ?? null),
        'thumb'      => $thumb,
        'full'       => $thumb . '?full_size=true',
        'width'      => (int) ($r['width'] ?? 0),
        'height'     => (int) ($r['height'] ?? 0),
    );
}

/**
 * A photo of the Kodpen API as a record, whatever its source: its id with
 * the source (pg_photo_route_id()), its addresses as they came, and the
 * names its source and licence are shown by. Null for one the site may not
 * keep a copy of, unless $link takes those shown from their own address, and
 * for a picture on a host the site does not ask. Pure.
 *
 * @param mixed $p    decoded as arrays
 * @param bool  $link whether a photo shown from its own address is taken: on
 *                    images.unsplash.com, the one host an open canvas reads
 *                    a picture from (corsPicture() of the editor's model)
 * @return array|null ws_canvas_photo_openverse_record()'s, and source,
 *                    sourceName, licenseName, keep ('copy' or 'link'),
 *                    creditRequired (the credit has to stand beside the photo)
 */
function ws_canvas_photo_api_record($p, $link = false)
{
    $keep = is_array($p) ? ($p['keep'] ?? '') : '';

    if (($keep !== 'copy') && (!$link || ($keep !== 'link'))) {
        return null;
    }

    $text = function ($key) use ($p) {
        return is_scalar($p[$key] ?? null) ? trim((string) $p[$key]) : '';
    };
    $source = $text('source');
    $id = pg_photo_route_id($source . ':' . $text('id'));
    $full = $text('full');

    if (($id === '') || !ws_canvas_photo_host_allowed($full)) {
        return null;
    }

    // Shown from its own address, a photo stands only with its creator's name.
    if (($keep === 'link') && ((strncmp($full, 'https://images.unsplash.com/', 28) !== 0) || ($text('creator') === ''))) {
        return null;
    }

    return array(
        'id'             => $id,
        'title'          => $text('title'),
        'creator'        => $text('creator'),
        'creatorUrl'     => ws_canvas_photo_link($p['creator_url'] ?? null),
        'license'        => ($source === 'openverse') ? strtolower($text('license')) : $text('license'),
        'licenseUrl'     => ws_canvas_photo_link($p['license_url'] ?? null),
        'page'           => ws_canvas_photo_link($p['page'] ?? null),
        'thumb'          => ws_canvas_photo_link($p['thumb'] ?? null) ?: $full,
        'full'           => $full,
        'width'          => (int) ($p['width'] ?? 0),
        'height'         => (int) ($p['height'] ?? 0),
        'source'         => $source,
        'sourceName'     => $text('source_name') ?: $source,
        'licenseName'    => $text('license_name') ?: $text('license'),
        'keep'           => $keep,
        'creditRequired' => !empty($p['credit_required']),
    );
}

/**
 * An Openverse search's answer, twin of M.openverseList(): its usable
 * records and whether a next page is there. Pure.
 *
 * @param mixed $answer decoded as arrays
 * @return array photos, more
 */
function ws_canvas_photo_openverse_list($answer)
{
    $list = (is_array($answer) && isset($answer['results']) && is_array($answer['results'])) ? $answer['results'] : array();

    return array(
        'photos' => array_values(array_filter(array_map('ws_canvas_photo_openverse_record', $list))),
        'more'   => is_array($answer) && (max(1, (int) ($answer['page'] ?? 1)) < (int) ($answer['page_count'] ?? 0)),
    );
}

// The Unsplash API and the referral its links carry (pg_unsplash.js).
function ws_canvas_photo_unsplash_api()
{
    return 'https://api.unsplash.com';
}

function ws_canvas_photo_unsplash_referral($href)
{
    return ((is_string($href) && ($href !== '')) ? $href : 'https://unsplash.com') . '?utm_source=pinegrap&utm_medium=referral';
}

/**
 * An Unsplash list address, twin of pgUnsplash.pure.listUrl() without the
 * key (sent in a header): popular photos without words, a search with them.
 * Pure.
 *
 * @param mixed $q
 * @param mixed $page
 * @return string
 */
function ws_canvas_photo_unsplash_search_url($q, $page)
{
    $q = trim(is_string($q) ? $q : '');
    $page = max(1, (int) $page);

    if ($q === '') {
        return ws_canvas_photo_unsplash_api() . '/photos?order_by=popular&per_page=20&page=' . $page;
    }

    return ws_canvas_photo_unsplash_api() . '/search/photos?query=' . rawurlencode($q) . '&per_page=20&page=' . $page;
}

/**
 * An Unsplash photo id as the API writes one, else ''. Pure.
 *
 * @param mixed $id
 * @return string
 */
function ws_canvas_photo_unsplash_id($id)
{
    $id = is_string($id) ? trim($id) : '';

    return preg_match('~^[A-Za-z0-9_-]{1,64}$~D', $id) ? $id : '';
}

/**
 * One Unsplash photo, twin of pgUnsplash.pure.photo() with its id, the
 * preview and the download address: null without an id or an https address
 * on Unsplash's picture host. Pure.
 *
 * @param mixed $p decoded as arrays
 * @return array|null id, src, thumb, width, height, alt, name, profile, page, download
 */
function ws_canvas_photo_unsplash_record($p)
{
    $id = is_array($p) ? ws_canvas_photo_unsplash_id($p['id'] ?? null) : '';
    $src = ($id !== '') ? (string) ($p['urls']['regular'] ?? '') : '';

    if (strpos($src, 'https://images.unsplash.com/') !== 0) {
        return null;
    }

    $thumb = (string) ($p['urls']['small'] ?? '');
    $download = (string) ($p['links']['download_location'] ?? '');

    return array(
        'id'       => $id,
        'src'      => $src,
        'thumb'    => (strpos($thumb, 'https://images.unsplash.com/') === 0) ? $thumb : $src,
        'width'    => (int) ($p['width'] ?? 0),
        'height'   => (int) ($p['height'] ?? 0),
        'alt'      => (string) ($p['alt_description'] ?? ''),
        'name'     => (string) ($p['user']['name'] ?? ''),
        'profile'  => ws_canvas_photo_unsplash_referral($p['user']['links']['html'] ?? ''),
        'page'     => ws_canvas_photo_unsplash_referral($p['links']['html'] ?? ''),
        'download' => (strpos($download, ws_canvas_photo_unsplash_api() . '/') === 0) ? $download : '',
    );
}

/**
 * An Unsplash list's answer, twin of pgUnsplash.pure.readAnswer(): a search
 * answers {results, total_pages}, the popular list an array. Pure.
 *
 * @param mixed $body decoded as arrays
 * @param int   $page
 * @return array photos, more
 */
function ws_canvas_photo_unsplash_list($body, $page)
{
    if (is_array($body) && (array_values($body) === $body)) {
        $list = $body;
        $more = (count($body) === 20);
    } else {
        $list = (is_array($body) && isset($body['results']) && is_array($body['results'])) ? $body['results'] : array();
        $more = is_array($body) && ((int) $page < (int) ($body['total_pages'] ?? 0));
    }

    return array('photos' => array_values(array_filter(array_map('ws_canvas_photo_unsplash_record', $list))), 'more' => $more);
}

/**
 * The credit a picture layer keeps, as the editor writes it (M.openverseLayer(),
 * M.unsplashLayer()); a free photo of another source, or under a licence the
 * panel has no words for, keeps the names it is shown by too. Pure.
 *
 * @param string $source
 * @param array  $record ws_canvas_photo_openverse_record(), _api_record() or _unsplash_record()
 * @return array
 */
function ws_canvas_photo_layer_credit($source, $record)
{
    if ($source === 'unsplash') {
        return array('source' => 'unsplash', 'name' => (string) $record['name'], 'profile' => (string) $record['profile'], 'page' => (string) $record['page']);
    }

    $from = (string) ($record['source'] ?? 'openverse');
    $credit = array(
        'source' => $from, 'title' => (string) $record['title'], 'creator' => (string) $record['creator'], 'creatorUrl' => (string) $record['creatorUrl'],
        'license' => (string) $record['license'], 'licenseUrl' => (string) $record['licenseUrl'], 'page' => (string) $record['page'],
    );

    if (($from !== 'openverse') || !in_array($credit['license'], ws_canvas_photo_openverse_licences(), true)) {
        $credit['sourceName'] = (string) ($record['sourceName'] ?? '');
        $credit['licenseName'] = (string) ($record['licenseName'] ?? '');
    }

    return $credit;
}

/**
 * A layer's credit as one line, the words the picture's panel shows:
 * "Photo by {name} on Unsplash", "Photo by {creator} via Openverse ·
 * {licence}", or for another source "Photo by {creator} on {source} ·
 * {licence}" by the names the photo came with; '' for no credit the editor would show (M.pictureCredit(),
 * M.openverseCredit()). Pure but for lang().
 *
 * @param mixed $credit decoded as arrays
 * @return string
 */
function ws_canvas_photo_credit_line($credit)
{
    if (!is_array($credit)) {
        return '';
    }

    $source = (string) ($credit['source'] ?? '');

    if ($source === 'unsplash') {
        $on = function ($href) {
            return is_string($href) && preg_match('~^https://unsplash\.com(/|\?|$)~', $href);
        };
        $name = trim((string) ($credit['name'] ?? ''));

        return (($name !== '') && $on($credit['profile'] ?? null) && $on($credit['page'] ?? null)) ? lang(array('string' => 'Photo by {var:1} on Unsplash', 'vars' => $name)) : '';
    }

    $text = function ($key) use ($credit) {
        return is_scalar($credit[$key] ?? null) ? trim((string) $credit[$key]) : '';
    };
    $licence = $text('license');
    $creator = ($text('creator') !== '') ? $text('creator') : lang('an unknown author');

    if (($source !== 'openverse') || !in_array($licence, ws_canvas_photo_openverse_licences(), true)) {
        return (($text('sourceName') !== '') && ($text('licenseName') !== ''))
            ? lang(array('string' => 'Photo by {var:1} on {var:2}', 'vars' => array($creator, $text('sourceName')))) . ' · ' . $text('licenseName') : '';
    }

    return lang(array('string' => 'Photo by {var:1} via Openverse', 'vars' => $creator))
        . ' · ' . (($licence === 'cc0') ? lang('CC0 (no rights reserved)') : lang('Public domain'));
}

/**
 * A photo as the search route answers it: only what a caller needs to
 * choose one. Pure but for lang().
 *
 * @param string $source
 * @param array  $record
 * @return array id, preview, width, height, author, license, credit
 */
function ws_canvas_photo_answer($source, $record)
{
    $credit = ws_canvas_photo_layer_credit($source, $record);

    return array(
        'id'      => (string) $record['id'],
        'preview' => (string) $record['thumb'],
        'width'   => (int) $record['width'],
        'height'  => (int) $record['height'],
        'author'  => (string) (($source === 'unsplash') ? $record['name'] : $record['creator']),
        'license' => ($source === 'unsplash') ? 'unsplash' : (string) $record['license'],
        'credit'  => ws_canvas_photo_credit_line($credit),
    );
}

/**
 * The picture layer a placed photo becomes: the address it is drawn from,
 * its file (0 for an Unsplash address), its size, its credit, its text.
 * Handed to ws_canvas_write_layer() as the picture an add operation names.
 * Pure.
 *
 * @param string $source
 * @param array  $record
 * @param array  $file   id, url, width, height of the kept file (a free photo)
 * @return array id, url, width, height, credit, alt, fileName
 */
function ws_canvas_photo_picture($source, $record, $file)
{
    $picture = array(
        'id'     => (int) ($file['id'] ?? 0),
        'url'    => (string) (($source === 'unsplash') ? $record['src'] : ($file['url'] ?? '')),
        'width'  => (int) (($file['width'] ?? 0) ?: $record['width']),
        'height' => (int) (($file['height'] ?? 0) ?: $record['height']),
        'credit' => ws_canvas_photo_layer_credit($source, $record),
    );
    $text = trim((string) (($source === 'unsplash') ? $record['alt'] : $record['title']));

    if ($text !== '') {
        $picture['alt'] = $text;
    }

    if ($source === 'openverse') {
        $picture['fileName'] = ($record['title'] !== '') ? $record['title'] : (string) ($record['sourceName'] ?? 'Openverse');
    }

    return $picture;
}

/**
 * A GET to one of the sources' hosts, with a timeout and a cap on the
 * answer; the Unsplash key goes in the Authorization header.
 *
 * @param string $url
 * @param string $key Unsplash's access key, '' for none
 * @param int    $cap bytes the answer may have
 * @return array|null status, body, type; null when nothing came back
 */
function ws_canvas_photo_get($url, $key = '', $cap = 2097152)
{
    if (!ws_canvas_photo_host_allowed($url)) {
        return null;
    }

    $headers = array('Accept: application/json, image/*');

    if ($key !== '') {
        $headers[] = 'Authorization: Client-ID ' . $key;
        $headers[] = 'Accept-Version: v1';
    }

    $got = pg_curl_run('GET', $url, array('headers' => $headers, 'timeout' => 15, 'connect_timeout' => 5, 'cap' => (int) $cap));

    if ((int) $got['status'] === 0) {
        return null;
    }

    return array('status' => (int) $got['status'], 'body' => (string) $got['body'], 'type' => (string) $got['content_type'], 'capped' => !empty($got['capped']));
}

/**
 * The refusal of a source's answer, '' when it is usable: 'busy' for its
 * rate limit, 'missing' for a photo it does not know, 'down' otherwise.
 * Pure.
 *
 * @param array|null $got ws_canvas_photo_get()
 * @return string
 */
function ws_canvas_stock_refusal($got)
{
    if (!is_array($got)) {
        return 'down';
    }

    if ($got['status'] === 429) {
        return 'busy';
    }

    if (($got['status'] === 404) || ($got['status'] === 400)) {
        return 'missing';
    }

    return (($got['status'] === 200) && empty($got['capped'])) ? '' : 'down';
}

/**
 * A source's answer to a search page read as the route answers it. A page
 * the source refuses as unknown (Openverse's 400 past its last page or past
 * what a keyless caller may page through) is an empty last page; a next page
 * is offered only within the route's pages. Pure.
 *
 * @param string     $source
 * @param array|null $got  ws_canvas_photo_get()
 * @param int        $page
 * @return array error ('' or 'busy', 'down'), photos, more
 */
function ws_canvas_photo_search_read($source, $got, $page)
{
    $error = ws_canvas_stock_refusal($got);

    if ($error !== '') {
        return array('error' => ($error === 'missing') ? '' : $error, 'photos' => array(), 'more' => false);
    }

    $body = json_decode($got['body'], true);
    $list = ($source === 'unsplash') ? ws_canvas_photo_unsplash_list($body, $page) : ws_canvas_photo_openverse_list($body);

    return array('error' => '', 'photos' => $list['photos'], 'more' => $list['more'] && ((int) $page < ws_canvas_photo_page_max()));
}

/**
 * The refusal of the Kodpen API's answer in ws_canvas_stock_refusal()'s
 * words, '' when it is usable. Pure.
 *
 * @param array $asked pg_photo_route_answer()'s
 * @return string
 */
function ws_canvas_photo_api_refusal($asked)
{
    return ($asked['result'] === 'ok') ? '' : (in_array($asked['result'], array('busy', 'missing'), true) ? $asked['result'] : 'down');
}

/**
 * A page of the free photos: from the Kodpen API, and from Openverse itself
 * while that address is away. An answer without photos has no next page: it
 * is searched by fewer words instead (ws_canvas_photo_queries()).
 *
 * @param string        $q
 * @param int           $page
 * @param callable|null $ask pg_photo_route_search() in a test
 * @param callable|null $get ws_canvas_photo_get() in a test
 * @param string        $chooser 'person' where a person picks: photos shown
 *                               from their own address are among them
 * @return array error, photos, more
 */
function ws_canvas_photo_openverse_search($q, $page, $ask = null, $get = null, $chooser = 'assistant')
{
    if (((int) $page > PG_PHOTO_ROUTE_PAGES) || (trim((string) $q) === '')) {
        return array('error' => '', 'photos' => array(), 'more' => false);
    }

    $asked = call_user_func($ask ?? 'pg_photo_route_search', trim((string) $q), (int) $page, array(), $chooser);

    if ($asked['result'] === 'away') {
        return ws_canvas_photo_search_read('openverse', call_user_func($get ?? 'ws_canvas_photo_get', ws_canvas_photo_openverse_search_url($q, $page)), $page);
    }

    $error = ws_canvas_photo_api_refusal($asked);
    $list = (($error === '') && is_array($asked['body']['photos'] ?? null)) ? $asked['body']['photos'] : array();
    $photos = array_values(array_filter(array_map(function ($p) use ($chooser) {
        return ws_canvas_photo_api_record($p, $chooser === 'person');
    }, $list)));

    return array('error' => $error, 'photos' => $photos, 'more' => $photos && !empty($asked['body']['more']) && ((int) $page < PG_PHOTO_ROUTE_PAGES));
}

/**
 * A page of a source's search.
 *
 * @param string $source
 * @param string $q
 * @param int    $page
 * @param string $key Unsplash's access key
 * @return array error ('' or ws_canvas_stock_refusal()'s), photos, more
 */
function ws_canvas_photo_search($source, $q, $page, $key)
{
    if ($source !== 'unsplash') {
        return ws_canvas_photo_openverse_search($q, $page);
    }

    return ws_canvas_photo_search_read($source, ws_canvas_photo_get(ws_canvas_photo_unsplash_search_url($q, $page), $key), $page);
}

/**
 * One free photo by its id, read again the way it was found: "source:id"
 * from the Kodpen API, an Openverse id alone from Openverse itself, which
 * gave it while that address was away.
 *
 * @param string        $id  pg_photo_route_id()'s
 * @param callable|null $ask pg_photo_route_use() in a test
 * @param callable|null $get ws_canvas_photo_get() in a test
 * @param bool          $link ws_canvas_photo_api_record()'s
 * @return array error, record; a record of the API with again, true: its
 *               addresses are fresh
 */
function ws_canvas_photo_openverse_find($id, $ask = null, $get = null, $link = false)
{
    if (strpos($id, ':') === false) {
        $got = call_user_func($get ?? 'ws_canvas_photo_get', ws_canvas_photo_openverse_api() . $id . '/');
        $error = ws_canvas_stock_refusal($got);
        $record = ($error === '') ? ws_canvas_photo_openverse_record(json_decode($got['body'], true)) : null;
    } else {
        list($source, $own) = explode(':', $id, 2);
        $asked = call_user_func($ask ?? 'pg_photo_route_use', $source, $own);
        $error = ws_canvas_photo_api_refusal($asked);
        $record = ($error === '') ? ws_canvas_photo_api_record($asked['body']['photo'] ?? null, $link) : null;

        if ($record) {
            $record['again'] = true;
        }
    }

    if ($error !== '') {
        return array('error' => $error, 'record' => null);
    }

    // One the site may not keep, or Openverse's under another licence, is none it takes.
    return ($record && ($record['id'] === $id)) ? array('error' => '', 'record' => $record) : array('error' => 'missing', 'record' => null);
}

/**
 * One photo of a source by its id, read again from the source so its
 * licence and credit are the source's own.
 *
 * @param string $source
 * @param string $id
 * @param string $key Unsplash's access key
 * @return array error ('' or 'missing', 'busy', 'down'), record
 */
function ws_canvas_photo_find($source, $id, $key)
{
    $unsplash = ($source === 'unsplash');
    $id = $unsplash ? ws_canvas_photo_unsplash_id($id) : pg_photo_route_id($id);

    if ($id === '') {
        return array('error' => 'missing', 'record' => null);
    }

    if (!$unsplash) {
        return ws_canvas_photo_openverse_find($id);
    }

    $got = ws_canvas_photo_get(ws_canvas_photo_unsplash_api() . '/photos/' . $id, $key);
    $error = ws_canvas_stock_refusal($got);

    if ($error !== '') {
        return array('error' => $error, 'record' => null);
    }

    $record = ws_canvas_photo_unsplash_record(json_decode($got['body'], true));

    return ($record && ($record['id'] === $id)) ? array('error' => '', 'record' => $record) : array('error' => 'missing', 'record' => null);
}

/**
 * Tells Unsplash a photo was used, once, as the API guidelines ask and the
 * panel's dialog does on a pick. A failure changes nothing.
 *
 * @param array  $record
 * @param string $key
 * @return void
 */
function ws_canvas_photo_unsplash_track($record, $key)
{
    if ($record['download'] !== '') {
        ws_canvas_photo_get($record['download'], $key, 65536);
    }
}

/**
 * The picture bytes of a download: a PNG, JPEG, GIF or WebP by its bytes
 * that reads as a picture; a type other than PNG or JPEG drawn again as a
 * PNG, as a picture from this computer becomes one.
 *
 * @param string $bytes
 * @return array|null array(bytes, 'png'|'jpg', width, height), the size it
 *                    is shown at: a JPEG's Exif orientation applied
 */
function ws_canvas_photo_checked($bytes)
{
    pg_picture_load();

    $type = pg_image_editor_design_picture_type($bytes);
    $size = ($type === '') ? false : @getimagesizefromstring($bytes);

    if (!$size || ((int) $size[0] < 1) || ((int) $size[1] < 1) || ((int) $size[0] * (int) $size[1] > PG_IMAGE_EDITOR_DESIGN_MAX_PIXELS)) {
        return null;
    }

    if (($type !== 'png') && ($type !== 'jpg')) {
        $drawn = pg_image_editor_design_redraw($bytes, $type, array());

        if ($drawn === null) {
            return null;
        }

        list($bytes, $type) = $drawn;
    }

    // Orientations 5 to 8 are the quarter turns; the first Exif block counts.
    $exif = ($type === 'jpg') ? pg_image_editor_design_jpeg_exif($bytes) : array();
    $turned = $exif && ($exif[0]['orientation'] >= 5);

    return array($bytes, $type, (int) $size[$turned ? 1 : 0], (int) $size[$turned ? 0 : 1]);
}

/**
 * The name a kept free photo's file starts with: its title without
 * dots, since every part after a dot counts as an extension and one the
 * upload rules refuse ("flickr.com.png") would stop the file from being
 * kept; its source's name for no title. Pure.
 *
 * @param string $title
 * @param string $source
 * @return string
 */
function ws_canvas_photo_file_stem($title, $source = 'Openverse')
{
    foreach (array($title, $source) as $name) {
        $stem = trim(preg_replace('~[.\s]+~u', ' ', (string) $name) ?? '');

        if ($stem !== '') {
            return $stem;
        }
    }

    return 'Openverse';
}

/**
 * A free photo's picture, checked: its full size, else its small one. An
 * address of the search just made is used as it came; when it gives nothing,
 * the photo is read again once for fresh ones, which some sources let pass
 * after a time.
 *
 * @param array         $record
 * @param int           $cap    the most bytes
 * @param callable|null $ask    pg_photo_route_use() in a test
 * @param callable|null $get    ws_canvas_photo_get() in a test
 * @param string        $error  set to why the photo could not be read again
 *                              ('busy', 'down') when no picture came, else ''
 * @return array|null ws_canvas_photo_checked()'s
 */
function ws_canvas_photo_bytes($record, $cap, $ask = null, $get = null, &$error = '')
{
    $error = '';
    $tried = array();
    $picture = function ($url) use (&$tried, $cap, $get) {
        if (isset($tried[$url])) {
            return null;
        }

        $tried[$url] = true;
        $got = call_user_func($get ?? 'ws_canvas_photo_get', $url, '', $cap);

        return (ws_canvas_stock_refusal($got) === '') ? ws_canvas_photo_checked($got['body']) : null;
    };
    $made = $picture($record['full']);

    if (($made === null) && isset($record['source']) && empty($record['again'])) {
        $found = ws_canvas_photo_openverse_find($record['id'], $ask);
        $error = ($found['error'] === 'missing') ? '' : $found['error'];
        $record = $found['record'] ?? $record;
        $made = $picture($record['full']);
    }

    $made = $made ?? $picture($record['thumb']);

    if ($made !== null) {
        $error = '';
    }

    return $made;
}

/**
 * The most bytes a photo's download may have: the channel's upload size.
 *
 * @return int
 */
function ws_canvas_photo_cap()
{
    return function_exists('ws_upload_max_bytes') ? ws_upload_max_bytes() : 20 * 1024 * 1024;
}

/**
 * A free photo downloaded (ws_canvas_photo_bytes()) and kept as a file of
 * $folder, within the channel's upload size.
 *
 * @param array $record
 * @param int   $folder the canvas file's folder
 * @param array $user
 * @param string $error ws_canvas_photo_bytes()'s
 * @return array|null id, url, width, height
 */
function ws_canvas_photo_keep($record, $folder, $user, &$error = '')
{
    $picture = ws_canvas_photo_bytes($record, ws_canvas_photo_cap(), null, null, $error);

    if (($picture === null) || ((int) $folder <= 0)) {
        return null;
    }

    pg_picture_load();

    $file = pg_image_editor_keep_picture($picture[0], $picture[1], (int) $folder, $user, ws_canvas_photo_file_stem($record['title'], $record['sourceName'] ?? 'Openverse'));

    return ($file === null) ? null : $file + array('width' => $picture[2], 'height' => $picture[3]);
}
