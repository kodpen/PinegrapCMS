<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A free photo in a run of the Site keeper, which nobody is there to look at.
 * Whoever put a photo on the web wrote its title, its author's name and its
 * tags, and may have written into the picture itself, so the run is told of a
 * photo only its number, its size and its licence out of a closed list, and
 * neither the run, the second check nor the look after a publication is shown
 * the picture. The number stands for the photo in the job's config
 * (photo_finds); its credit is written by code, as plain text, and read by
 * people alone. Where the site's Content rules ask for drawn pictures none is
 * taken, and the mail of a publication shows the photo.
 *
 * A caller loads this file itself, after bootstrap.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_reading.php');

/** Photos a job keeps the numbers of; the oldest give way. */
define('WS_KEEPER_PHOTO_FINDS', 200);

/** Letters of an author's name in a credit. */
define('WS_KEEPER_PHOTO_AUTHOR', 80);

/**
 * The licences a photo may have here, by the source's own code: each asks for
 * no credit beside the photo. Pure.
 *
 * @return array code => what the run is told
 */
function ws_keeper_photo_licences()
{
    return array('cc0' => 'CC0', 'pdm' => 'Public domain', 'pixabay' => 'Pixabay');
}

/**
 * The licence of a photo out of the closed list, '' for any other. Pure.
 *
 * @param array $record ws_canvas_photo_api_record() or ws_canvas_photo_openverse_record()
 * @return string
 */
function ws_keeper_photo_licence($record)
{
    if (!empty($record['creditRequired'])) {
        return '';
    }

    $code = ((string) ($record['source'] ?? 'openverse') === 'pixabay') ? 'pixabay' : strtolower((string) ($record['license'] ?? ''));

    return ws_keeper_photo_licences()[$code] ?? '';
}

/**
 * What a run is told of a photo it could choose. Nothing of it was written by
 * a person outside. Pure.
 *
 * @param int   $number
 * @param array $record
 * @return array photo, width, height, license
 */
function ws_keeper_photo_told($number, $record)
{
    return array('photo' => (int) $number, 'width' => max(0, (int) ($record['width'] ?? 0)), 'height' => max(0, (int) ($record['height'] ?? 0)), 'license' => ws_keeper_photo_licence($record));
}

/**
 * A job's numbered photos with those of a search added; one it holds keeps
 * its number. Pure.
 *
 * @param array   $finds number => id, q
 * @param array[] $records
 * @param string  $q     the job's own words the photos were found for
 * @return array finds, numbers (of $records, in their order)
 */
function ws_keeper_photo_numbered($finds, $records, $q)
{
    $finds = (array) $finds;
    $numbers = array();

    foreach ($records as $record) {
        $number = array_search((string) $record['id'], array_map(function ($one) {
            return (string) ($one['id'] ?? '');
        }, $finds), true);

        if ($number === false) {
            $number = $finds ? max(array_map('intval', array_keys($finds))) + 1 : 1;
            $finds[$number] = array('id' => (string) $record['id'], 'q' => mb_substr((string) $q, 0, 120));
        }

        $numbers[] = (int) $number;
    }

    return array('finds' => array_slice($finds, -WS_KEEPER_PHOTO_FINDS, null, true), 'numbers' => $numbers);
}

/**
 * Whether the site's Content rules ask that its pictures are drawn, or that
 * no photo is used: a line that names a drawing beside a cover or a picture,
 * or a photo with a no. A line that asks for photos and against drawings does
 * not. Rules that could not be read to their end leave no photo either. Pure.
 *
 * @param string $rules ws_content_rules()
 * @param bool   $read  ws_keeper_reading()
 * @return bool
 */
function ws_keeper_photo_ruled_out($rules, &$read = null)
{
    $draw = '(?:draw|illustrat|vector|cizim|cizil|cizgi|ciz(?:in|er|sin|ilsin)|illustr|illustra|ilustr|zeichn|gezeichn|dessin|dibuj)';
    $picture = '(?:cover|picture|image|visual|kapak|kapag|gorsel|resim|resm|bild|couverture|visuel|portada|imagen)';
    $photo = '(?:photo|foto)';
    // A no stands before what it is about in most languages, after it in Turkish.
    $before = '\b(?:no|not|never|avoid|don\'?t|kein\w*|nie\w*|ohne|pas|jamais|sans|aucune?|sin|nunca|ningun\w*)\W+(?:\w+\W+){0,2}?\w*';
    $after = '\w*\W+(?:\w+\W+){0,1}?(?:yasak|kullanma|kullanilma|olmasin|olmaz|degil|koyma|istemi|haric)';
    $against = function ($word, $line) use ($before, $after, &$read) {
        return (bool) ws_keeper_reading('match', '/' . $before . $word . '|' . $word . $after . '/', $line, $read);
    };

    foreach (ws_keeper_reading('split', '/[\r\n]+|(?<=[.!?;])\s+/u', $rules, $read, PREG_SPLIT_NO_EMPTY) as $line) {
        // Letters without their marks, so that each language is met in one form.
        $line = strtr(mb_strtolower(strtr($line, array('İ' => 'i', 'I' => 'i')), 'UTF-8'), array('ı' => 'i', 'ç' => 'c', 'ğ' => 'g', 'ö' => 'o', 'ş' => 's', 'ü' => 'u', 'é' => 'e', 'è' => 'e', 'á' => 'a', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', '’' => "'"));
        $named = (bool) ws_keeper_reading('match', '/' . $photo . '/', $line, $read);
        $drawn = ws_keeper_reading('match', '/' . $draw . '/', $line, $read) && ($named || ws_keeper_reading('match', '/' . $picture . '/', $line, $read)) && !$against($draw, $line);

        if ($drawn || ($named && $against($photo, $line))) {
            return true;
        }
    }

    return !$read;
}

/**
 * Why a run may take no photo, '' when it may.
 *
 * @param array $job ws_assist_jobs row of the keeper
 * @return string
 */
function ws_keeper_photo_closed($job)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_outside.php');

    // An agent outside opens an address by itself; nothing here keeps the
    // picture from it.
    if (ws_keeper_outside_is($job)) {
        return 'This job takes no free photo. Go on without a picture.';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');

    if (!ws_keeper_photo_ruled_out(ws_content_rules(), $read)) {
        return '';
    }

    return $read ? 'The site\'s Content rules ask for drawn pictures, so this job takes no photo. Go on without a picture where none can be drawn.'
        : 'The site\'s Content rules could not be read to their end, so this job takes no photo. Go on without a picture.';
}

/**
 * find_photos as a keeper's job is offered it. Pure.
 *
 * @param array $tool ws_canvas_ai_photo_tool()
 * @return array
 */
function ws_keeper_photo_tool($tool)
{
    $tool['function']['description'] = 'Search free photos for the picture of a new article or page. You are given of each its number, its size and its licence and nothing else: nobody described them to you and you do not see them, so search by one or two plain English words of the subject and take one that is large and wide enough. '
        . 'Use one as the value of a picture field: {"source": "openverse", "id": "its number"}. The site fetches it as the change is written, writes its credit and shows it to a person in the mail of the publication. Say nothing in the text of what the photo shows. Where you can draw a picture, draw it instead.';
    $properties = (array) ($tool['function']['parameters']['properties'] ?? array());
    unset($properties['source']);
    $tool['function']['parameters']['properties'] = (object) $properties;

    return $tool;
}

/**
 * find_photos of a keeper's job: the photos by number, size and licence, the
 * numbers kept in the job.
 *
 * @param array $job
 * @param array $args q, page
 * @return array q, page, more, photos; or error
 */
function ws_keeper_photo_search($job, $args)
{
    $closed = ws_keeper_photo_closed($job);

    if ($closed !== '') {
        return array('error' => $closed);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/photo_route.php');
    $records = array();
    $found = ws_canvas_ai_photo_search(array('source' => 'openverse') + (array) $args, function ($record) use (&$records) {
        // One that no mail can show, or under another licence, is not offered.
        if ((ws_keeper_photo_licence($record) !== '') && pg_photo_route_host_allowed((string) $record['thumb'])) {
            $records[] = $record;
        }

        return array();
    });

    if (isset($found['error'])) {
        unset($found['code']);

        return $found;
    }

    $numbers = array();
    $kept = !$records || ws_assist_config_change((int) $job['id'], function ($config) use ($records, $found, &$numbers) {
        $added = ws_keeper_photo_numbered($config['photo_finds'] ?? array(), $records, $found['q']);
        $config['photo_finds'] = $added['finds'];
        $numbers = $added['numbers'];

        return $config;
    });

    return !$kept ? array('error' => 'The job is busy. Call find_photos again.')
        : array('q' => $found['q'], 'page' => $found['page'], 'more' => $found['more'], 'photos' => array_map('ws_keeper_photo_told', $numbers, $records));
}

/**
 * The photo behind a number of the job, null for one it was not given.
 *
 * @param int   $job_id
 * @param mixed $number
 * @return array|null id, q
 */
function ws_keeper_photo_found($job_id, $number)
{
    $config = json_decode((string) db_value("SELECT config FROM ws_assist_jobs WHERE id = '" . (int) $job_id . "'"), true);
    $number = is_scalar($number) ? trim((string) $number) : '';

    return ctype_digit($number) ? ($config['photo_finds'][(int) $number] ?? null) : null;
}

/**
 * A photo's credit with its author's name as one line of plain text: no
 * address, no unseen character, cut short; a name nothing is left of is an
 * unknown author's. Pure.
 *
 * @param array $credit ws_canvas_photo_layer_credit()
 * @return array
 */
function ws_keeper_photo_credit($credit)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report_made.php');

    return array('creator' => mb_substr(ws_keeper_made_title_clean($credit['creator'] ?? ''), 0, WS_KEEPER_PHOTO_AUTHOR)) + (array) $credit;
}

/**
 * Why a tool may not take or show a photo in a keeper's job: a photo laid on
 * a canvas or a page would bring its title and its picture back to the run.
 * '' for any other call.
 *
 * @param array  $job
 * @param string $name
 * @param array  $args
 * @return string
 */
function ws_keeper_photo_call_refused($job, $name, $args)
{
    $on_board = false;

    foreach (is_array($args['operations'] ?? null) ? $args['operations'] : array() as $one) {
        $on_board = $on_board || (is_array($one) && is_scalar($one['type'] ?? null) && (strtolower(trim((string) $one['type'])) === 'photo'));
    }

    if (($name === 'place_photo') || $on_board) {
        return 'In this job a free photo goes only into a picture field of a new record or page, by its number. Nothing was changed.';
    }

    $file = (($name === 'view_image') && is_scalar($args['file'] ?? null)) ? rawurldecode(basename(trim((string) $args['file']))) : '';

    return (($file !== '') && ws_keeper_photo_is((int) $job['id'], (int) db_value("SELECT id FROM files WHERE name = '" . e($file) . "'")))
        ? 'That is a free photo this job took. No assistant is shown it: a person sees it in the mail of the publication.' : '';
}

/**
 * Is a file a photo the job took?
 *
 * @param int $job_id
 * @param int $file_id
 * @return bool
 */
function ws_keeper_photo_is($job_id, $file_id)
{
    $config = json_decode((string) db_value("SELECT config FROM ws_assist_jobs WHERE id = '" . (int) $job_id . "'"), true);

    foreach (($file_id > 0) ? (array) ($config['photos'] ?? array()) : array() as $one) {
        if ((int) ($one['put']['id'] ?? 0) === (int) $file_id) {
            return true;
        }
    }

    return false;
}

/**
 * What a keeper's job reads of files, without their descriptions: a free
 * photo's holds its author's name. Pure.
 *
 * @param mixed $part
 * @return mixed
 */
function ws_keeper_photo_unnamed($part)
{
    if (!is_array($part)) {
        return $part;
    }

    unset($part['description']);

    return array_map('ws_keeper_photo_unnamed', $part);
}

/**
 * Does a tool's call read files? Pure.
 *
 * @param string $name
 * @param array  $args
 * @return bool
 */
function ws_keeper_photo_reads_files($name, $args)
{
    $word = function ($key) use ($args) {
        return is_scalar($args[$key] ?? null) ? strtolower(trim((string) $args[$key])) : '';
    };

    return (($name === 'read_site') && in_array($word('kind'), array('files', 'artifacts'), true))
        || (in_array($name, array('read_record', 'search_records'), true) && in_array($word('type'), array('file', 'all', ''), true));
}

/**
 * The free photos that stand on what the keeper published by itself, for the
 * mail that tells it.
 *
 * @param string $type form | page
 * @param int    $id
 * @return array[] url, alt, credit
 */
function ws_keeper_photos_of($type, $id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');
    $out = array();
    $on = ($type === 'form') ? array_map('intval', (array) db_values("SELECT DISTINCT file_id FROM form_data WHERE form_id = '" . (int) $id . "' AND file_id > 0")) : null;
    $kinds = ($type === 'form') ? "'record_new', 'form'" : "'page_new', 'page', 'page_publish'";

    foreach ((array) db_values("SELECT DISTINCT j.config FROM ws_ai_changes c INNER JOIN ws_assist_jobs j ON j.id = c.assist_job_id
        WHERE j.actor_id = '" . PG_SITE_KEEPER_ID . "' AND c.record_type IN (" . $kinds . ") AND c.record_id = '" . (int) $id . "' AND c.status = 'applied' LIMIT 20") as $config) {
        foreach ((array) (json_decode((string) $config, true)['photos'] ?? array()) as $one) {
            $file = (int) ($one['put']['id'] ?? 0);
            $name = (($file > 0) && (($on === null) || in_array($file, $on, true))) ? (string) db_value("SELECT files.name FROM files WHERE files.id = '" . $file . "' AND " . pg_files_public_sql()) : '';

            if ($name !== '') {
                $out[$file] = array('url' => URL_SCHEME . HOSTNAME_SETTING . PATH . encode_url_path($name), 'alt' => (string) ($one['alt'] ?? ''), 'credit' => ws_assist_picture_credit($one));
            }
        }
    }

    return array_values($out);
}
