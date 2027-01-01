<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a picture an assistant's job takes from a page it read. Only
 * from a source a person ticked for it (ws_source_picture_may()). The pictures of a page read with
 * read_outside_source are kept in the job's list under ids of its own (s1),
 * and the assistant names one by its id, never by an address. The picture is
 * fetched past the guards every outside address passes, drawn again without
 * its metadata, kept as a made thing of the job (assist_making.php) and put on
 * a new record only, with its source's name and link written into the record's
 * formatted text by code. A later change of a job keeps that line.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Pictures told of one page, and kept of all the pages of a job. */
define('WS_SOURCE_PICTURES_PAGE', 12);
define('WS_SOURCE_PICTURES_JOB', 48);

/** Pictures one request asks a source for, those that fail counted too. */
define('WS_SOURCE_PICTURES_TAKES', 6);

/** The most bytes of a picture, and the seconds of one answer. */
define('WS_SOURCE_PICTURES_BYTES', 10485760);
define('WS_SOURCE_PICTURES_TIMEOUT', 15);

/** The shortest edge that is a picture and not a sign or a counter. */
define('WS_SOURCE_PICTURES_EDGE', 200);

/** The class of the paragraph that names a picture's source. */
define('WS_SOURCE_PICTURES_CLASS', 'pg-picture-source');

/* ---------------------------------------------------------------------------
   The rule
   --------------------------------------------------------------------------- */

/**
 * Whether the pictures of a source may be used by a job: only where a person
 * ticked it at that source, in the duty's own list. The one place that is
 * asked; no without a duty, a tick or the list itself.
 *
 * @param array  $job
 * @param string $url  the picture's address
 * @param string $page the page it was read on
 * @param string $feed ws_source_picture_feed() as the page was read
 * @return bool
 */
function ws_source_picture_may($job, $url, $page, $feed = '')
{
    $list = PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_news.php';

    if (!is_file($list)) {
        return false;
    }

    require_once($list);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');

    if (!function_exists('ws_keeper_news_pictures_may') || !ws_keeper_job_is($job)) {
        return false;
    }

    $duty = ws_keeper_job_duty($job);

    return ws_source_picture_page_may($duty, $page, $feed) && ws_keeper_news_pictures_may($duty, (string) $url);
}

/**
 * Whether a page was read from a ticked source: it stands under a ticked
 * address, or a ticked feed names it. On a platform many write on, the tick
 * of one author is not the others'. Pure.
 *
 * @param array|null $duty ws_keeper_job_duty()
 * @param string     $page
 * @param string     $feed ws_source_picture_feed() as the page was read
 * @return bool
 */
function ws_source_picture_page_may($duty, $page, $feed = '')
{
    $ticked = (array) ($duty['pictures'] ?? array());

    return (ws_assist_outside_address_match((string) $page, $ticked) !== '') || (($feed !== '') && in_array($feed, $ticked, true));
}

/**
 * The listed feed that names an article, '' for none. Asked once, as the
 * page is read: a feed soon drops an article, and a change may wait days for
 * a person.
 *
 * @param array|null $duty  ws_keeper_job_duty()
 * @param string     $asked the article's address before a redirect
 * @return string as the duty lists it
 */
function ws_source_picture_feed($duty, $asked)
{
    if (!$duty) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_news.php');

    return ws_keeper_news_named_by($duty, (string) $asked);
}

/* ---------------------------------------------------------------------------
   The pictures of a page that was read
   --------------------------------------------------------------------------- */

/**
 * The pictures a page shows, its share picture first: their addresses and
 * their alternative texts. An address that is not on the web, one of a
 * network of its own, an SVG and one the page draws small are left out. Pure.
 *
 * @param string $html
 * @param string $page the page's address
 * @return array[] url, alt
 */
function ws_source_pictures_of_page($html, $page)
{
    $html = (string) preg_replace(array('#<!--.*?-->#s', '#<(script|style|noscript|template|svg|iframe|object)\b.*?</\1\s*>#is'), ' ', (string) $html);
    $found = array();

    if (!preg_match_all('#<(meta|img)\b((?:[^>"\']+|"[^"]*"|\'[^\']*\')*)>#i', $html, $tags, PREG_SET_ORDER)) {
        return array();
    }

    $read = function ($attributes) {
        $out = array();
        preg_match_all('#([a-z][a-z0-9:_-]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))#i', $attributes, $pairs, PREG_SET_ORDER);

        foreach ($pairs as $pair) {
            $out += array(strtolower($pair[1]) => trim(html_entity_decode((string) end($pair), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        }

        return $out;
    };

    foreach ($tags as $tag) {
        $has = $read($tag[2]);

        if (strtolower($tag[1]) === 'meta') {
            if (strtolower($has['property'] ?? ($has['name'] ?? '')) === 'og:image') {
                array_unshift($found, array('url' => $has['content'] ?? '', 'alt' => ''));
            }

            continue;
        }

        foreach (array('width', 'height') as $edge) {
            if (ctype_digit($has[$edge] ?? '') && ((int) $has[$edge] < WS_SOURCE_PICTURES_EDGE)) {
                continue 2;
            }
        }

        // A picture drawn late holds a stand-in in src.
        $found[] = array('url' => $has['data-src'] ?? ($has['src'] ?? ''), 'alt' => $has['alt'] ?? '');
    }

    $out = array();

    foreach ($found as $one) {
        $url = (($one['url'] === '') || preg_match('#^(data|blob|javascript|about):#i', $one['url'])) ? '' : ws_link_preview_redirect_target($one['url'], $page);
        $url = (string) preg_replace('/#.*$/s', '', $url);

        if (($url === '') || (strlen($url) > 1000) || !mb_check_encoding($url, 'UTF-8') || !ws_link_preview_url_allowed($url) || preg_match('/\.svgz?$/i', (string) parse_url($url, PHP_URL_PATH))) {
            continue;
        }

        $alt = mb_substr(trim((string) preg_replace('/\s+/u', ' ', mb_convert_encoding($one['alt'], 'UTF-8', 'UTF-8'))), 0, 200);

        if (isset($out[$url])) {
            $out[$url]['alt'] = ($out[$url]['alt'] !== '') ? $out[$url]['alt'] : $alt;
        } elseif (count($out) < WS_SOURCE_PICTURES_PAGE) {
            $out[$url] = array('url' => $url, 'alt' => $alt);
        }
    }

    return array_values($out);
}

/**
 * A job's list of source pictures with a page's added, each under an id of
 * its own; one it holds keeps its id. A description long enough to be copied
 * is kept too (site_keeper_own_words.php). Pure.
 *
 * @param array   $list id => url, page
 * @param array[] $new  ws_source_pictures_of_page()
 * @param string  $page
 * @param string  $feed ws_source_picture_feed()
 * @return array list, ids (of $new, in its order; '' for one with no room)
 */
function ws_source_pictures_add($list, $new, $page, $feed = '')
{
    $ids = array();

    foreach ($new as $one) {
        $at = '';

        foreach ($list as $id => $had) {
            $at = (($had['url'] === $one['url']) && ($had['page'] === (string) $page)) ? (string) $id : $at;
        }

        if (($at === '') && (count($list) < WS_SOURCE_PICTURES_JOB)) {
            $at = 's' . (count($list) + 1);
            $list[$at] = array('url' => $one['url'], 'page' => (string) $page) + ((mb_strlen($one['alt'] ?? '') >= 25) ? array('alt' => $one['alt']) : array()) + (($feed !== '') ? array('feed' => (string) $feed) : array());
        }

        $ids[] = $at;
    }

    return array('list' => $list, 'ids' => $ids);
}

/**
 * Whether a job may take a source's picture at all: a run that is no trial,
 * its area "Pictures and designs" and a new record it may
 * propose.
 *
 * @param array $job
 * @return bool
 */
function ws_source_pictures_job($job)
{
    $may = function ($type, $action, $area) use ($job) {
        return in_array(ws_assist_gate($job, $type, $action, 0, array(), $area), array('propose', 'apply'), true);
    };

    return empty($job['trial']) && $may('', 'make', 'makes') && $may('record_new', 'create', '');
}

/**
 * What a job is told of the pictures of a page it read, those kept in its
 * list; nothing where it may take none.
 *
 * @param array $job
 * @param array $read ws_assist_outside_fetch()
 * @return array pictures, pictures_note; or empty
 */
function ws_source_pictures_told($job, $read)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
    $shown = !empty($read['pictures']);
    $duty = ($shown && ws_keeper_job_is($job)) ? ws_keeper_job_duty($job) : null;
    $feed = ws_source_picture_feed($duty, $read['asked'] ?? '');
    $read['pictures'] = array_values(array_filter($read['pictures'] ?? array(), function ($one) use ($job, $read, $feed) {
        return ws_source_picture_may($job, $one['url'], $read['url'], $feed);
    }));

    // A ticked page whose pictures all lie elsewhere, for the job's report.
    if ($shown && !$read['pictures'] && ws_source_picture_page_may($duty, $read['url'], $feed)) {
        ws_assist_config_change((int) $job['id'], function ($config) {
            $config['source_pictures_elsewhere'] = true;

            return $config;
        });
    }

    if (!$read['pictures'] || !ws_source_pictures_job($job)) {
        return array();
    }

    $ids = array();
    $kept = ws_assist_config_change((int) $job['id'], function ($config) use ($read, $feed, &$ids) {
        $added = ws_source_pictures_add((array) ($config['source_pictures'] ?? array()), $read['pictures'], $read['url'], $feed);
        $config['source_pictures'] = $added['list'];
        $ids = $added['ids'];

        return $config;
    });
    $lines = array();

    foreach ($kept ? $read['pictures'] : array() as $at => $one) {
        if ($ids[$at] !== '') {
            $lines[] = $ids[$at] . ': ' . (($one['alt'] !== '') ? $one['alt'] : '(no description)');
        }
    }

    return !$lines ? array() : array(
        'pictures'      => pg_ai_data_block('pictures of that page', implode("\n", $lines)),
        'pictures_note' => 'A new record may use one of them: files of propose_record, upload field => {"source": "page", "id": "s1", "alt": "what it shows, in your words"}. The site keeps it and writes its source under it by itself. A picture of your own or a free photo comes first.',
    );
}

/**
 * The line of a job whose ticked source keeps its pictures on another
 * address, so that a tick does not seem to do nothing; '' for none. Pure but
 * for lang().
 *
 * @param array   $config  the job's
 * @param array[] $changes the job's new records: fields
 * @return string
 */
function ws_source_pictures_elsewhere_said($config, $changes)
{
    if (empty($config['source_pictures_elsewhere']) || !$changes || array_filter(array_column((array) ($config['made'] ?? array()), 'from'))) {
        return '';
    }

    foreach ($changes as $change) {
        foreach ((array) json_decode((string) $change['fields'], true) as $field) {
            if ((($field['name'] ?? '') === 'files') && !empty($field['to'])) {
                return lang('The pictures of the source lie on another address, so the new record has one of its own.');
            }
        }
    }

    return lang('The pictures of the source lie on another address and were not used.');
}

/* ---------------------------------------------------------------------------
   Taking one
   --------------------------------------------------------------------------- */

/**
 * A source's picture fetched: every address, redirects among them, past the
 * guards of a page's (ws_assist_outside_walk()), its size held, its type told
 * by its bytes.
 *
 * @param string        $url
 * @param callable|null $request ws_assist_outside_fetch()'s
 * @param callable|null $may     whether an address may be asked, those a
 *                               redirect names among them
 * @return array error, or bytes
 */
function ws_source_picture_fetch($url, $request = null, $may = null)
{
    $walked = ws_assist_outside_walk($url, $may ?? function () {
        return true;
    }, $request ?? ws_assist_outside_request(WS_SOURCE_PICTURES_BYTES + 1, WS_SOURCE_PICTURES_TIMEOUT, 'image/*'));

    if ($walked['refused'] !== '') {
        return array('error' => ($walked['refused'] === 'private') ? 'an address of a local or private network is never read' : 'its source did not give it');
    }

    if (strlen($walked['body']) > WS_SOURCE_PICTURES_BYTES) {
        return array('error' => 'it is larger than ' . (int) (WS_SOURCE_PICTURES_BYTES / 1048576) . ' MB');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_photos.php');
    $picture = ws_canvas_photo_checked($walked['body']);

    if ($picture === null) {
        return array('error' => 'it is not a picture this site takes (JPEG, PNG, GIF or WebP)');
    }

    return (min($picture[2], $picture[3]) < WS_SOURCE_PICTURES_EDGE) ? array('error' => 'it is too small') : array('bytes' => $picture[0]);
}

/**
 * A picture's pixels alone, at the size of an upload at most: turned as its
 * Exif says, then drawn again, so nothing its file carried beside them stays.
 *
 * @param string $bytes a PNG or a JPEG (ws_canvas_photo_checked())
 * @return array|null bytes, extension, width, height
 */
function ws_source_picture_clean($bytes)
{
    pg_picture_load();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_photos.php');
    $type = pg_image_editor_design_picture_type($bytes);
    $path = tempnam(sys_get_temp_dir(), 'pg_source_picture_');

    if (!is_string($path) || (file_put_contents($path, $bytes) !== strlen($bytes))) {
        return null;
    }

    // Read before the shrink, which turns the pixels itself.
    $turn = ($type === 'jpg') ? pg_image_jpeg_orientation($path) : 1;
    pg_site_photos_fit($path, pg_image_settings()['resize_quality']);
    clearstatcache(true, $path);
    $fitted = (string) file_get_contents($path);
    $turn = (($type === 'jpg') && ($turn > 1)) ? pg_image_jpeg_orientation($path) : 1;
    unlink($path);

    $upright = ($turn > 1) ? ws_source_picture_turned($fitted, $turn) : $fitted;
    $drawn = ($upright === '') ? null : pg_image_editor_design_redraw($upright, $type, array());
    $size = $drawn ? @getimagesizefromstring($drawn[0]) : false;

    return $size ? array('bytes' => $drawn[0], 'extension' => $drawn[1], 'width' => (int) $size[0], 'height' => (int) $size[1]) : null;
}

/**
 * A JPEG with its pixels turned as an Exif orientation shows them.
 *
 * @param string $jpeg
 * @param int    $turn 2 to 8
 * @return string '' when GD cannot read it or is not there
 */
function ws_source_picture_turned($jpeg, $turn)
{
    // A server may have Imagick alone, or a GD without JPEG.
    $image = (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) ? @imagecreatefromstring($jpeg) : false;

    if (!$image) {
        return '';
    }

    $angle = array(3 => 180, 4 => 180, 5 => 270, 6 => 270, 7 => 90, 8 => 90)[$turn] ?? 0;
    $image = ($angle > 0) ? imagerotate($image, $angle, 0) : $image;

    if (in_array($turn, array(2, 4, 5, 7), true)) {
        imageflip($image, IMG_FLIP_HORIZONTAL);
    }

    ob_start();
    imagejpeg($image, null, 95);

    return (string) ob_get_clean();
}

/**
 * The picture of a source an assistant names for a new record, taken and kept
 * as a made thing of the job. One taken before in the job is used again.
 *
 * @param array         $row
 * @param array         $state   by reference
 * @param array         $job
 * @param array         $picture id (s1), alt
 * @param callable|null $request ws_assist_outside_fetch()'s
 * @return array error, or id (m1)
 */
function ws_source_picture_take($row, &$state, $job, $picture, $request = null)
{
    // A picture is asked for several times while a record is checked.
    static $failed = array();
    $end = ' Nothing was proposed with it.';
    $id = is_string($picture['id'] ?? null) ? trim($picture['id']) : '';
    $config = json_decode((string) db_value("SELECT config FROM ws_assist_jobs WHERE id = '" . (int) $job['id'] . "'"), true);
    $one = is_array($config) ? ($config['source_pictures'][$id] ?? null) : null;

    if (!$one) {
        return array('error' => 'There is no such picture on a page this job read; read_outside_source gives their ids (s1).' . $end);
    }

    if (!ws_source_pictures_job($job) || !ws_source_picture_may($job, $one['url'], $one['page'], $one['feed'] ?? '')) {
        return array('error' => 'The pictures of this source may not be used. Draw one, use a free photo or go without.' . $end);
    }

    foreach (ws_assist_made_done($config) as $made) {
        if (($made['source_url'] ?? '') === $one['url'] && ($made['from'] ?? '') === $one['page']) {
            return array('id' => (string) $made['id']);
        }
    }

    $key = (int) $job['id'] . ':' . $id;

    if (isset($failed[$key])) {
        return $failed[$key];
    }

    if (count(preg_grep('/^' . (int) $job['id'] . ':/', array_keys($failed))) >= WS_SOURCE_PICTURES_TAKES) {
        return array('error' => 'No more pictures are asked of sources in this turn.' . $end);
    }

    $token = bin2hex(random_bytes(8));
    $place = ws_assist_made_begin($row, $state, $job, 'source_picture', array($one['page'], $one['url']), array(
        'key' => (int) $row['id'] . ':' . $id, 'token' => $token, 'kind' => 'picture'));

    if (isset($place['error'])) {
        return $place;
    }

    if ($place['left'] > 0) {
        ws_assist_made_discard($place['left']);
    }

    $got = ws_source_picture_fetch($one['url'], $request, function ($address) use ($job, $one) {
        return ws_source_picture_may($job, $address, $one['page'], $one['feed'] ?? '');
    });
    $clean = isset($got['bytes']) ? ws_source_picture_clean($got['bytes']) : null;
    $alt = is_string($picture['alt'] ?? null) ? mb_substr(trim($picture['alt']), 0, 250) : '';
    $kept = !$clean ? array('error' => $got['error'] ?? 'it could not be read') : ws_assist_making_keep($job, $token, array(
        'name'   => ws_source_picture_name($one['page'], $one['url'], $clean['extension']),
        'bytes'  => $clean['bytes'],
        'width'  => $clean['width'],
        'height' => $clean['height'],
        'alt'    => $alt,
        'more'   => array('from' => $one['page'], 'source_url' => $one['url'], 'feed' => $one['feed'] ?? ''),
    ));

    if (isset($kept['error'])) {
        ws_assist_made_write((int) $job['id'], $token, null);
        $failed[$key] = array('error' => 'The picture ' . $id . ' could not be taken: ' . rtrim($kept['error'], '.') . '.' . $end);

        return $failed[$key];
    }

    return array('id' => (string) $kept['id']);
}

/**
 * The name a taken picture's file is given: its source's host and a sum of
 * the page, never a word of the source. Pure.
 *
 * @param string $page
 * @param string $url
 * @param string $extension
 * @return string
 */
function ws_source_picture_name($page, $url, $extension)
{
    $host = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(ws_source_picture_host($page))), '-');

    return 'picture-' . substr(($host !== '') ? $host : 'source', 0, 60) . '-' . ws_source_picture_mark($page) . substr(sha1((string) $url), 0, 4) . '.' . $extension;
}

/** What a taken picture's file name holds of its page. Pure. */
function ws_source_picture_mark($page)
{
    return substr(sha1((string) $page), 0, 10);
}

/** A source's name: the host of its page, "www." left out. Pure. */
function ws_source_picture_host($page)
{
    return (string) preg_replace('/^www\./i', '', (string) parse_url((string) $page, PHP_URL_HOST));
}

/* ---------------------------------------------------------------------------
   The line that names the source
   --------------------------------------------------------------------------- */

/**
 * The paragraph that names a picture's source. Pure but for lang().
 *
 * @param string $page
 * @return string HTML
 */
function ws_source_picture_line($page)
{
    return '<p class="' . WS_SOURCE_PICTURES_CLASS . '"><small>' . h(lang('Picture:')) . ' <a href="' . h($page) . '" target="_blank" rel="nofollow noopener">' . h(ws_source_picture_host($page)) . '</a></small></p>';
}

/**
 * The source paragraphs of a text: page address => paragraph. Pure.
 *
 * @param mixed $text
 * @return array
 */
function ws_source_picture_lines($text)
{
    $out = array();
    preg_match_all('#<p\b[^>]*\bclass="[^"]*\b' . WS_SOURCE_PICTURES_CLASS . '\b[^"]*"[^>]*>.*?</p>#is', is_scalar($text) ? (string) $text : '', $found);

    foreach ($found[0] as $line) {
        if (preg_match('#\bhref="([^"]*)"#i', $line, $link)) {
            $out[html_entity_decode($link[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')] = $line;
        }
    }

    return $out;
}

/**
 * A text with exactly these source paragraphs: those it holds where they
 * stand, a missing one at its start, under the picture that stands above the
 * text, and any other taken out. Pure.
 *
 * @param string $text
 * @param array  $lines ws_source_picture_lines()
 * @return string
 */
function ws_source_picture_credited($text, $lines)
{
    $text = (string) $text;
    $had = ws_source_picture_lines($text);

    foreach ($had as $page => $line) {
        $text = str_replace($line, $lines[$page] ?? '', $text);
    }

    return trim(implode('', array_diff_key($lines, $had)) . $text);
}

/**
 * The answer the source is written into: the longest of the formatted texts,
 * which is the post itself and not its summary or a field left empty; '' for
 * a collection with none. Pure.
 *
 * @param array $fields  ws_assist_rn_fields()
 * @param array $answers name => answer
 * @return string
 */
function ws_source_picture_field($fields, $answers)
{
    $at = '';
    $most = -1;

    foreach ($fields as $name => $field) {
        $length = mb_strlen(trim(strip_tags((string) ($answers[$name] ?? ''))));

        if (((string) $field['control'] === 'rich') && ($length > $most)) {
            $at = (string) $name;
            $most = $length;
        }
    }

    return $at;
}

/**
 * A new record with the source under each picture taken from one, as it is
 * made; a source line the assistant wrote itself goes. Null when nothing is
 * to be changed.
 *
 * @param array    $fields the change's fields
 * @param array    $values
 * @param string[] $pages  the pages its pictures were taken from
 * @return array|null error, or fields and values
 */
function ws_source_pictures_named($fields, $values, $pages)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_record_new.php');
    $name = ws_source_picture_field(ws_assist_rn_fields((int) ($values['form'] ?? 0)), (array) ($values['answers'] ?? array()));

    if ($name === '') {
        return $pages ? array('error' => lang('This collection has no formatted text to write the source of the picture in.')) : null;
    }

    $was = (string) ($values['answers'][$name] ?? '');
    $lines = array();

    foreach ($pages as $page) {
        $lines[$page] = ws_source_picture_line($page);
    }

    $to = ws_source_picture_credited($was, $lines);

    if ($to === trim($was)) {
        return null;
    }

    $values['answers'][$name] = $to;

    foreach ($fields as $at => $item) {
        if ((string) ($item['name'] ?? '') === 'answers') {
            $fields[$at]['to'] = $values['answers'];
        }
    }

    return array('fields' => $fields, 'values' => $values);
}

/**
 * The fields a job gives a record that stands, its source lines kept: a text
 * sent without one gets it back, and one whose picture the same change takes
 * away goes.
 *
 * @param int   $record_id forms.id
 * @param array $fields    field => value
 * @return array
 */
function ws_source_pictures_stay($record_id, $fields)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_record_new.php');
    $answers = $fields['answers'] ?? array();
    $answers = is_string($answers) ? json_decode($answers, true) : $answers;
    $files = ws_assist_rn_files_read($fields['files'] ?? array());

    if (((int) $record_id <= 0) || !is_array($answers) || (!$answers && !$files)) {
        return $fields;
    }

    $rows = (array) db_items("SELECT ff.name, d.data, d.file_id, f.name AS file FROM form_data d JOIN form_fields ff ON ff.id = d.form_field_id
        LEFT JOIN files f ON f.id = d.file_id WHERE d.form_id = '" . (int) $record_id . "' ORDER BY d.id");
    $gone = '';

    foreach ($rows as $row) {
        $gone .= (((int) $row['file_id'] > 0) && array_key_exists((string) $row['name'], $files)) ? ' ' . $row['file'] : '';
    }

    $set = $answers;

    foreach ($rows as $row) {
        $name = (string) $row['name'];
        $lines = ws_source_picture_lines($row['data']);
        $stay = array_filter($lines, function ($page) use ($gone) {
            return strpos($gone, ws_source_picture_mark($page)) === false;
        }, ARRAY_FILTER_USE_KEY);

        if ($lines && (array_key_exists($name, $answers) ? is_scalar($answers[$name]) : (count($stay) < count($lines)))) {
            $set[$name] = ws_source_picture_credited($answers[$name] ?? $row['data'], $stay);
        }
    }

    return ($set === $answers) ? $fields : array('answers' => $set) + $fields;
}

/**
 * The translations a job gives a record's texts, each with the source lines
 * of the text it translates.
 *
 * @param mixed $texts translation_strings.id => translation
 * @return mixed
 */
function ws_source_pictures_translated($texts)
{
    foreach (is_array($texts) ? $texts : array() as $id => $text) {
        $lines = is_scalar($text) ? ws_source_picture_lines(db_value("SELECT source_text FROM translation_strings WHERE id = '" . (int) $id . "'")) : array();
        $texts[$id] = ($lines && (trim((string) $text) !== '')) ? ws_source_picture_credited($text, $lines) : $text;
    }

    return $texts;
}
