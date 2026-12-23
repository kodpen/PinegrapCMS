<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The photos route of the Kodpen API (/photos/search, /photos/use): the free
 * photo searches of a "Describe it" run, the assistants' find_photos, the
 * canvas photo routes and the Artifact Canvas's Photos mode. No key ships in
 * the software, and a photo source gives a caller without one few searches a
 * day; this address answers with the photos instead.
 *
 * A call carries the words (or the photo's id), the software's version and
 * an installation id made for photo searches alone, kept in
 * data/problem_report.json apart from the problem report's and Send
 * feedback's. It names no site, no person and no licence key.
 *
 * What the caller does by the answer (pg_photo_route_answer()): "away" is
 * the one that lets it ask the photo source itself; "busy" does not, as the
 * wait asked for would be passed by. Both are remembered for a while, so
 * the searches after it lose no time on the address.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/vendor_api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/problem_report_send.php');

/** The most seconds the address is left alone, however long a wait it names. */
define('PG_PHOTO_ROUTE_HOLD', 3600);

/** The seconds it is left alone when it did not answer or is not there. */
define('PG_PHOTO_ROUTE_PAUSE', 300);

/** The longest wait, in seconds, that is waited out at once. */
define('PG_PHOTO_ROUTE_SOON', 5);

/** The last page a search takes. */
define('PG_PHOTO_ROUTE_PAGES', 25);

/** The most letters the words may have. */
define('PG_PHOTO_ROUTE_WORDS', 200);

/** The most letters of a photo's id with its source (pg_photo_route_id()). */
define('PG_PHOTO_ROUTE_ID', 97);

/**
 * A free photo's id as the site hands it on: "source:id" for a photo of this
 * address, whose sources may give the same id, and an Openverse id alone (a
 * UUID) for one Openverse itself gave; so the id tells where the photo is
 * read again. '' for anything else. Pure.
 *
 * @param mixed $id
 * @return string at most PG_PHOTO_ROUTE_ID letters; an Openverse id in lower case
 */
function pg_photo_route_id($id)
{
    $id = is_string($id) ? trim($id) : '';

    if (preg_match('~^(?:openverse:)?[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$~iD', $id)) {
        return strtolower($id);
    }

    return (preg_match('~^(?!openverse:)[a-z0-9_-]{1,32}:[\x21-\x7e]{1,64}$~D', $id) && !preg_match('~["\'<>\\\\]~', $id)) ? $id : '';
}

/**
 * What tells two ids name one photo: an Openverse photo is the same through
 * this address and from Openverse itself. Pure.
 *
 * @param mixed $id
 * @return string
 */
function pg_photo_route_same($id)
{
    $known = pg_photo_route_id($id);

    if ($known === '') {
        return is_scalar($id) ? (string) $id : '';
    }

    return (strncmp($known, 'openverse:', 10) === 0) ? substr($known, 10) : $known;
}

/**
 * Whether an address lies on a host the photos the site keeps come from:
 * https, without a port, a user or a password. Pure.
 *
 * @param mixed    $url
 * @param string[] $more further hosts
 * @return bool
 */
function pg_photo_route_host_allowed($url, array $more = array())
{
    if (!is_string($url) || (strncmp($url, 'https://', 8) !== 0) || preg_match('~[\s"\'<>\\\\]~', $url)) {
        return false;
    }

    $parts = parse_url($url);

    if (!is_array($parts) || isset($parts['port']) || isset($parts['user']) || isset($parts['pass'])) {
        return false;
    }

    return in_array(strtolower((string) ($parts['host'] ?? '')), array_merge(array('api.openverse.org', 'pixabay.com', 'cdn.pixabay.com'), $more), true);
}

/**
 * pg_curl_run()'s options of a call. Not pg_vendor_api_options(): that one
 * names the site in every call, stops at 8 seconds and takes 64 KB. Pure.
 *
 * @param string $id      the installation id of photo searches, 32 hex
 * @param string $body    JSON
 * @param string $version pg_vendor_api_version()
 * @return array
 */
function pg_photo_route_options($id, $body, $version)
{
    return array(
        'body'             => (string) $body,
        'headers'          => array(
            'Accept: application/json, application/problem+json',
            'Content-Type: application/json',
            'X-Pinegrap-Install: ' . $id,
        ),
        'user_agent'       => ((string) $version !== '') ? 'Pinegrap/' . $version : 'Pinegrap',
        'timeout'          => 12,
        'connect_timeout'  => 4,
        'follow'           => 0,
        'max_size'         => 1048576,
        'response_headers' => true,
    );
}

/**
 * What an answer means. Pure.
 *
 * ok      200 with a JSON object: its body.
 * missing 404 photo_not_found: it does not know the photo.
 * busy    429: nothing is asked before the wait ends, the source neither.
 * away    503, a 404 of an address that is not there, or no answer at all:
 *         the photo source may be asked itself meanwhile.
 * down    anything else (a refusal, a broken answer); fault names a 400, 413
 *         or 422, which say the software built the call wrong.
 *
 * @param array $answer pg_curl_run()'s: status (0 for none), headers, body,
 *                      content_type
 * @param int   $now
 * @return array result, wait (seconds, 0 for none), body, fault ('' for none)
 */
function pg_photo_route_answer(array $answer, $now)
{
    $status = (int) ($answer['status'] ?? 0);
    $problem = pg_vendor_api_problem($answer);
    $code = is_array($problem) ? $problem['code'] : '';
    $read = function ($result, $wait = 0, $body = array(), $fault = '') {
        return array('result' => $result, 'wait' => $wait, 'body' => $body, 'fault' => $fault);
    };

    if ($status === 200) {
        $body = json_decode((string) ($answer['body'] ?? ''), true);

        return is_array($body) ? $read('ok', 0, $body) : $read('down');
    }

    if (($status === 429) || ($status === 503)) {
        return $read(($status === 429) ? 'busy' : 'away', min(PG_PHOTO_ROUTE_HOLD, pg_problem_report_retry_after($answer['headers'] ?? '', $now)));
    }

    if ($status === 404) {
        return ($code === 'photo_not_found') ? $read('missing') : $read('away', PG_PHOTO_ROUTE_PAUSE);
    }

    if (in_array($status, array(400, 413, 422), true)) {
        return $read('down', 0, array(), trim($status . ' ' . $code));
    }

    return ($status === 0) ? $read('away', PG_PHOTO_ROUTE_PAUSE) : $read('down');
}

/**
 * One call. A wait of a few seconds is waited out once and asked again; a
 * longer one is kept in the state file and answers the next calls without
 * asking. Tests hand in what a request would ask for itself.
 *
 * @param string $path    '/photos/search' or '/photos/use'
 * @param array  $body
 * @param array  $context (all optional) now; path (the state file); url;
 *                        version; transport (function ($method, $url,
 *                        $options), pg_curl_run()'s answer); sleep (function
 *                        (seconds)); log (function (text))
 * @return array pg_photo_route_answer()'s
 */
function pg_photo_route_call($path, array $body, array $context = array())
{
    $now = (int) ($context['now'] ?? time());
    $file = (string) ($context['path'] ?? pg_problem_report_state_path());
    $state = pg_problem_report_state_read($file);

    foreach (array('busy' => 'photos_busy_until', 'away' => 'photos_away_until') as $result => $key) {
        if ($state[$key] > $now) {
            return array('result' => $result, 'wait' => $state[$key] - $now, 'body' => array(), 'fault' => '');
        }
    }

    $url = (string) ($context['url'] ?? pg_vendor_api_url($path));
    $json = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    if (($url === '') || !is_string($json)) {
        return array('result' => ($url === '') ? 'away' : 'down', 'wait' => 0, 'body' => array(), 'fault' => '');
    }

    if ($state['photos_id'] === '') {
        $state['photos_id'] = bin2hex(random_bytes(16));
        pg_problem_report_state_write($state, $file);
    }

    $options = pg_photo_route_options($state['photos_id'], $json, (string) ($context['version'] ?? pg_vendor_api_version()));
    $ask = function () use ($context, $url, $options, $now) {
        $answer = isset($context['transport']) ? call_user_func($context['transport'], 'POST', $url, $options) : pg_curl_run('POST', $url, $options);

        return pg_photo_route_answer(is_array($answer) ? $answer : array(), $now);
    };
    $read = $ask();

    if (($read['result'] === 'busy') && ($read['wait'] <= PG_PHOTO_ROUTE_SOON)) {
        call_user_func($context['sleep'] ?? 'sleep', $read['wait']);
        $read = $ask();
    }

    if ($read['fault'] !== '') {
        call_user_func($context['log'] ?? 'pg_photo_route_log', $read['fault']);
    }

    if ($read['wait'] > 0) {
        // Read again: the report or a feedback may have written meanwhile.
        $state = pg_problem_report_state_read($file);
        $state[($read['result'] === 'busy') ? 'photos_busy_until' : 'photos_away_until'] = $now + $read['wait'];
        pg_problem_report_state_write($state, $file);
    }

    if (($read['result'] === 'ok') && is_array($read['body']['sources'] ?? null)) {
        $state = pg_problem_report_state_read($file);
        $kept = pg_problem_report_state_normalize(array('photos_sources' => $read['body']['sources']) + $state);

        if ($kept['photos_sources'] !== $state['photos_sources']) {
            pg_problem_report_state_write($kept, $file);
        }
    }

    return $read;
}

/**
 * The names of the sources free photos come from, for the assistants' tools:
 * those the last answer listed. One the site keeps no photo of
 * (pg_photo_route_host_allowed()) is left out; before the first answer every
 * other one is named.
 *
 * @param string|null $path the state file
 * @return string "Openverse and Pixabay"
 */
function pg_photo_route_source_names($path = null)
{
    $names = array('openverse' => 'Openverse', 'pixabay' => 'Pixabay');
    $listed = array_intersect_key($names, array_flip(pg_problem_report_state_read($path)['photos_sources']));

    return implode(' and ', $listed ?: $names);
}

/**
 * A call the route refused for its form, in the Site Log: once a request,
 * as the next words would be refused the same way.
 *
 * @param string $fault the status and the answer's code
 * @return void
 */
function pg_photo_route_log($fault)
{
    static $logged = false;

    if (!$logged) {
        $logged = true;
        log_activity(lang(array('string' => 'The Kodpen API refused a free photo search: {var:1}', 'vars' => array($fault))), 'SYSTEM');
    }
}

/**
 * A page of free photos.
 *
 * @param string $q
 * @param int    $page 1 to PG_PHOTO_ROUTE_PAGES
 * @param array  $context pg_photo_route_call()'s
 * @param string $chooser 'assistant' where the software picks one, 'person'
 *                        where a person picks from the results
 * @return array pg_photo_route_answer()'s; the body has photos and more
 */
function pg_photo_route_search($q, $page, array $context = array(), $chooser = 'assistant')
{
    return pg_photo_route_call('/photos/search', array('q' => mb_substr((string) $q, 0, PG_PHOTO_ROUTE_WORDS), 'chooser' => (string) $chooser, 'page' => (int) $page), $context);
}

/**
 * One photo by its source and id, read again when it is placed.
 *
 * @param string $source
 * @param string $id
 * @param array  $context pg_photo_route_call()'s
 * @return array pg_photo_route_answer()'s; the body has photo
 */
function pg_photo_route_use($source, $id, array $context = array())
{
    return pg_photo_route_call('/photos/use', array('source' => (string) $source, 'id' => (string) $id), $context);
}

/**
 * The searches as a transfer of the Privacy centre (pg_privacy_transfers()
 * shape). The words are English source text it translates. Pure.
 *
 * @return array
 */
function pg_photo_route_transfer()
{
    return array(
        'name'     => 'Pinegrap photo search',
        'group'    => 'other',
        'uses'     => 'Free photos searched for in the Artifact Canvas, by the assistants and by "Describe it"',
        'country'  => 'TR',
        'data'     => array(),
        'personal' => false,
        'abroad'   => false,
        'unknown'  => false,
        'listed'   => true,
        'note'     => 'Sent to Kodpen when a free photo is searched for or placed: the words searched for or the photo\'s id, with a random installation id and the software version. The site and the person are not named.',
    );
}
