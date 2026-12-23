<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - free photos for the assistants' canvases. Pinegrap AI
 * searches them with find_photos and Claude with its request's
 * canvas-photos route, both over ws_canvas_photo_search(); either adds one
 * with an add operation of type photo, by source and id. The photo is read
 * again from its source (ws_canvas_photo_find()) before the operation is
 * kept: on the open canvas it becomes a picture step the canvas places as
 * a pick from its Photos panel does (assistant_talk_canvas.php,
 * pg_image_editor_assistant.js); on a talk's design it is placed as
 * POST /workspace/messages/{id}/canvas/photo places one (canvas_ai.php).
 * An answer adds at most WS_CANVAS_AI_PHOTOS photos. The credit and the alt
 * text go with the layer.
 *
 * The pure parts are tested in tests/assistant_canvas_photos_test.php.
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
 * Loads the photo sources (canvas_photos.php) when a photo is searched or
 * added. Never at load time: that file ends any run outside a request, and
 * the installer loads this one (through canvas_ai.php) outside a request.
 *
 * @return bool whether the sources are there
 */
function ws_canvas_ai_photo_load()
{
    if (!function_exists('ws_canvas_photo_find') && (defined('PG_API_ENTRY') || defined('PG_API_PANEL') || defined('PG_INIT_LOADED'))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_photos.php');
    }

    return function_exists('ws_canvas_photo_find');
}

/**
 * The last page a search takes, as the search route's. Pure.
 *
 * @return int
 */
function ws_canvas_ai_photo_page_max()
{
    return ws_canvas_ai_photo_load() ? ws_canvas_photo_page_max() : 50;
}

/**
 * The photo sources an add or a search names. Pure.
 *
 * @return string[]
 */
function ws_canvas_ai_photo_sources()
{
    return array('openverse', 'unsplash');
}

// The most photos one answer adds, on the open canvas and on designs together.
if (!defined('WS_CANVAS_AI_PHOTOS')) {
    define('WS_CANVAS_AI_PHOTOS', 6);
}

/**
 * Whether an operation adds a photo. Pure.
 *
 * @param mixed $op
 * @return bool
 */
function ws_canvas_ai_photo_is($op)
{
    return is_array($op) && (($op['op'] ?? '') === 'add') && (($op['type'] ?? '') === 'photo');
}

/**
 * How many photos the operations add. Pure.
 *
 * @param array $ops
 * @return int
 */
function ws_canvas_ai_photo_count($ops)
{
    return count(array_filter((array) $ops, 'ws_canvas_ai_photo_is'));
}

/**
 * What is wrong with a photo's source and id, '' for nothing. Pure.
 *
 * @param array $op an add operation of type photo
 * @return string
 */
function ws_canvas_ai_photo_fault($op)
{
    $source = $op['source'] ?? null;
    $id = $op['id'] ?? null;

    if (!is_string($source) || !in_array($source, ws_canvas_ai_photo_sources(), true)) {
        return 'type photo takes source ' . implode(' or ', ws_canvas_ai_photo_sources()) . ', as the photo search gave it.';
    }

    if (!is_string($id) || (trim($id) === '') || (strlen($id) > PG_PHOTO_ROUTE_ID)) {
        return 'type photo takes id, the photo\'s id from the photo search.';
    }

    return '';
}

/**
 * Why $add more photos do not fit an answer that has added $have, '' when
 * they fit. Pure.
 *
 * @param int $have
 * @param int $add
 * @return string
 */
function ws_canvas_ai_photo_room($have, $add)
{
    if (((int) $add <= 0) || ((int) $have + (int) $add <= WS_CANVAS_AI_PHOTOS)) {
        return '';
    }

    $left = max(0, WS_CANVAS_AI_PHOTOS - (int) $have);

    return 'An answer adds at most ' . WS_CANVAS_AI_PHOTOS . ' photos and this one has added ' . (int) $have . ': '
        . (($left > 0) ? 'add at most ' . $left . ' more.' : 'add no more.') . ' Nothing was changed.';
}

/**
 * The refusal of a photo its source did not give, as the assistant is told
 * it. Pure.
 *
 * @param string $error ws_canvas_photo_find()'s, or 'nokey' for Unsplash not set up
 * @param int    $n     the operation's place in the call
 * @param array  $op
 * @return string
 */
function ws_canvas_ai_photo_refusal($error, $n, $op)
{
    $at = 'Operation ' . (int) $n . ': ';

    if ($error === 'nokey') {
        return $at . 'Unsplash is not set up on this site; use a photo of openverse. Nothing was changed.';
    }

    if ($error === 'missing') {
        return $at . 'the photo "' . (string) ($op['id'] ?? '') . '" is not a photo of ' . (string) ($op['source'] ?? '') . ' the canvas takes; take an id from the photo search. Nothing was changed.';
    }

    if ($error === 'busy') {
        return $at . 'the photo source is busy; try again later. Nothing was changed.';
    }

    return $at . 'the photo source did not answer; try again later. Nothing was changed.';
}

/**
 * The Unsplash access key a source needs: '' for Openverse, null for
 * Unsplash not set up on the site.
 *
 * @param string $source
 * @return string|null
 */
function ws_canvas_ai_photo_key($source)
{
    if ($source !== 'unsplash') {
        return '';
    }

    $key = function_exists('pg_unsplash_key') ? pg_unsplash_key() : '';

    return ($key !== '') ? $key : null;
}

/**
 * Each photo the operations add, read again from its source: the first
 * refusal, or the records by the operation's place.
 *
 * @param array $ops
 * @return array error ('' or the text), found (n => source, record, key)
 */
function ws_canvas_ai_photo_find_all($ops)
{
    if (!ws_canvas_ai_photo_load()) {
        return array('error' => 'Free photos cannot be read here. Nothing was changed.', 'found' => array());
    }

    $found = array();

    foreach ((array) $ops as $n => $op) {
        if (!ws_canvas_ai_photo_is($op)) {
            continue;
        }

        $key = ws_canvas_ai_photo_key($op['source']);

        if ($key === null) {
            return array('error' => ws_canvas_ai_photo_refusal('nokey', $n, $op), 'found' => array());
        }

        $got = ws_canvas_photo_find($op['source'], (string) $op['id'], $key);

        if ($got['error'] !== '') {
            return array('error' => ws_canvas_ai_photo_refusal($got['error'], $n, $op), 'found' => array());
        }

        $found[$n] = array('source' => $op['source'], 'record' => $got['record'], 'key' => $key);
    }

    return array('error' => '', 'found' => $found);
}

/**
 * Why an open canvas cannot take one of the photos found, '' when it takes
 * them: it reads a free photo's pixels in the browser, which may ask only
 * Openverse for them (the panel's connect-src). Pure.
 *
 * @param array $found ws_canvas_ai_photo_find_all()'s
 * @return string
 */
function ws_canvas_ai_photo_unread($found)
{
    foreach ($found as $n => $photo) {
        if (($photo['source'] === 'openverse') && (strncmp((string) $photo['record']['full'], 'https://api.openverse.org/', 26) !== 0)) {
            return 'Operation ' . $n . ': an open canvas cannot read the photo "' . $photo['record']['id'] . '" from its source; take one whose id begins with openverse:. Nothing was changed.';
        }
    }

    return '';
}

/**
 * The open canvas's step a photo becomes: a picture added as the Photos
 * panel's pick makes it, with its size, credit and alt text. An Unsplash
 * photo keeps the address the API returned; an Openverse photo carries the
 * addresses the canvas reads its pixels from (photo.full, else photo.thumb)
 * and becomes a picture of the canvas, kept as a file on Save. Pure.
 *
 * @param array  $op     the add operation of type photo, its fields checked
 * @param string $source
 * @param array  $record ws_canvas_photo_find()'s
 * @return array
 */
function ws_canvas_ai_photo_step($op, $source, $record)
{
    ws_canvas_ai_photo_load();
    $picture = ws_canvas_photo_picture($source, $record, array());
    $step = array('op' => 'add', 'type' => 'image');

    foreach (array('x', 'y', 'w', 'h', 'name') as $key) {
        if (isset($op[$key])) {
            $step[$key] = $op[$key];
        }
    }

    // An unknown size is left out for the canvas to measure (#16579).
    if (((int) $record['width'] > 0) && ((int) $record['height'] > 0)) {
        $step['natural'] = array((int) $record['width'], (int) $record['height']);
    }

    $step['credit'] = $picture['credit'];
    $step['photo'] = array('source' => $source, 'id' => (string) $record['id']);

    if ($source === 'unsplash') {
        $step['src'] = (string) $record['src'];
    } else {
        $step['photo']['full'] = (string) $record['full'];
        $step['photo']['thumb'] = (string) $record['thumb'];
        $step['fileName'] = $picture['fileName'];
    }

    if (isset($picture['alt'])) {
        $step['alt'] = $picture['alt'];
    }

    return $step;
}

/**
 * The photos a request's answer has added so far: the count its work file
 * keeps (a talk's answer, across its calls) or the conversation's state.
 *
 * @param array $row
 * @param array $state
 * @return int
 */
function ws_canvas_ai_photo_had($row, $state)
{
    $file = function_exists('ws_talk_work_file') ? ws_talk_work_file((int) ($row['id'] ?? 0)) : array();

    return max((int) ($state['photos'] ?? 0), (int) ($file['photos'] ?? 0));
}

/**
 * Counts $n photos added to the request's answer: in the conversation's
 * state, and in a talk's work file, which outlives one call of Claude's
 * routes.
 *
 * @param array $row
 * @param array $state by reference
 * @param int   $n
 * @return void
 */
function ws_canvas_ai_photo_added($row, &$state, $n)
{
    $state['photos'] = ws_canvas_ai_photo_had($row, $state) + (int) $n;
    $talk = ((int) ($row['channel_id'] ?? 0) > 0) && function_exists('ws_channel_is_assistant_talk') && ws_channel_is_assistant_talk(ws_channel((int) $row['channel_id']));

    if ($talk && function_exists('ws_talk_work_file_change')) {
        $count = $state['photos'];

        ws_talk_work_file_change((int) $row['id'], function ($file) use ($count) {
            $file['photos'] = max((int) ($file['photos'] ?? 0), $count);

            return $file;
        });
    }
}

/**
 * A design edit's photos made ready: each add of type photo checked for its
 * source and id and the answer's room, read again from its source, and
 * turned into an add of type picture whose file names it ("photo:n"), as
 * POST /workspace/messages/{id}/canvas/photo adds one.
 *
 * @param array $ops   the edit's operations
 * @param int   $have  photos the answer has added
 * @return array error, operations, found (n => source, record, key)
 */
function ws_canvas_ai_photo_edit_ops($ops, $have)
{
    // "photo:n" is the file this function gives a photo's operation: named
    // by another operation, it copied a found photo past the answer's limit.
    foreach ((array) $ops as $n => $op) {
        if (is_array($op) && isset($op['file']) && is_string($op['file']) && (strncmp($op['file'], 'photo:', 6) === 0)) {
            return array('error' => 'Operation ' . $n . ': file "' . $op['file'] . '" is not a file; add a free photo with type photo, source and id. Nothing was changed.', 'operations' => array(), 'found' => array());
        }
    }

    $count = ws_canvas_ai_photo_count($ops);

    if ($count === 0) {
        return array('error' => '', 'operations' => $ops, 'found' => array());
    }

    foreach ($ops as $n => $op) {
        $why = ws_canvas_ai_photo_is($op) ? ws_canvas_ai_photo_fault($op) : '';

        if ($why !== '') {
            return array('error' => 'Operation ' . $n . ': ' . $why . ' Nothing was changed.', 'operations' => array(), 'found' => array());
        }
    }

    $room = ws_canvas_ai_photo_room($have, $count);

    if ($room !== '') {
        return array('error' => $room, 'operations' => array(), 'found' => array());
    }

    $found = ws_canvas_ai_photo_find_all($ops);

    if ($found['error'] !== '') {
        return array('error' => $found['error'], 'operations' => array(), 'found' => array());
    }

    foreach ($ops as $n => $op) {
        if (ws_canvas_ai_photo_is($op)) {
            unset($op['source'], $op['id']);
            $op['type'] = 'picture';
            $op['file'] = 'photo:' . $n;
            $ops[$n] = $op;
        }
    }

    return array('error' => '', 'operations' => $ops, 'found' => $found['found']);
}

/**
 * The pictures a design edit's photos become: without a file to check the
 * edit before anything is downloaded, or kept (an Openverse photo saved as
 * a file of $folder by $user, an Unsplash photo counted as a download).
 *
 * @param array      $found ws_canvas_ai_photo_edit_ops()'s
 * @param bool       $keep
 * @param int        $folder the canvas file's folder
 * @param array|null $user
 * @return array|null n => ws_canvas_photo_picture(); null when a photo could not be kept
 */
function ws_canvas_ai_photo_pictures($found, $keep, $folder = 0, $user = null)
{
    ws_canvas_ai_photo_load();
    $pictures = array();

    foreach ($found as $n => $photo) {
        $file = array();

        if ($keep && ($photo['source'] === 'openverse')) {
            $file = ws_canvas_ai_photo_as($user, function () use ($photo, $folder, $user) {
                return ws_canvas_photo_keep($photo['record'], (int) $folder, $user);
            });

            if ($file === null) {
                return null;
            }
        } elseif ($keep) {
            ws_canvas_photo_unsplash_track($photo['record'], $photo['key']);
        }

        $pictures[$n] = ws_canvas_photo_picture($photo['source'], $photo['record'], $file);
    }

    return $pictures;
}

/**
 * Runs $call with the Site Log naming $user: a kept file's log line reads
 * the session's user name, which a background run of the assistant has not.
 *
 * @param array|null $user
 * @param callable   $call
 * @return mixed what $call returns
 */
function ws_canvas_ai_photo_as($user, $call)
{
    if (!isset($_SESSION) || !is_array($_SESSION)) {
        $_SESSION = array();
    }

    $had = array_key_exists('sessionusername', $_SESSION);
    $old = $had ? $_SESSION['sessionusername'] : null;
    $name = ((int) ($user['id'] ?? 0) > 0) ? (string) db_value("SELECT user_username FROM user WHERE user_id = '" . (int) $user['id'] . "' LIMIT 1") : '';
    $_SESSION['sessionusername'] = ($name !== '') ? $name : ($had ? $old : '');

    try {
        return call_user_func($call);
    } finally {
        if ($had) {
            $_SESSION['sessionusername'] = $old;
        } else {
            unset($_SESSION['sessionusername']);
        }
    }
}

/**
 * A file resolver that answers a photo's "photo:n" with its picture and
 * hands every other file to $resolver.
 *
 * @param array         $pictures n => picture
 * @param callable|null $resolver
 * @return callable
 */
function ws_canvas_ai_photo_resolver($pictures, $resolver)
{
    return function ($op) use ($pictures, $resolver) {
        if (isset($op['file']) && is_string($op['file']) && preg_match('/^photo:(\d+)$/', $op['file'], $m)) {
            return $pictures[(int) $m[1]] ?? null;
        }

        return is_callable($resolver) ? call_user_func($resolver, $op) : null;
    };
}

/**
 * The photo search's arguments checked: source (openverse when left out),
 * q, page. Pure.
 *
 * @param array $args
 * @return array error, source, q, page
 */
function ws_canvas_ai_photo_search_args($args)
{
    // A value that is not text (a list the model sent) is none: cast, it
    // read as the word "Array" with a PHP warning.
    $text = function ($value) {
        return (is_string($value) || is_int($value) || is_float($value)) ? (string) $value : (($value === null) ? '' : null);
    };
    $source = $text($args['source'] ?? null);
    $source = ($source === '') ? 'openverse' : (string) $source;
    $q = trim(mb_substr((string) $text($args['q'] ?? null), 0, 200));
    $page = (int) ($args['page'] ?? 1);
    $error = '';

    if (!in_array($source, ws_canvas_ai_photo_sources(), true)) {
        $error = 'source is ' . implode(' or ', ws_canvas_ai_photo_sources()) . '.';
    } elseif (($source === 'openverse') && ($q === '')) {
        $error = 'q is the words to search the free photos for.';
    } elseif (($page < 1) || ($page > ws_canvas_ai_photo_page_max())) {
        $error = 'page is 1 to ' . ws_canvas_ai_photo_page_max() . '.';
    }

    return array('error' => $error, 'source' => $source, 'q' => $q, 'page' => $page);
}

/**
 * find_photos, offered to Pinegrap AI with the canvas tools.
 *
 * @param callable $tool ws_ai_tools()'s maker
 * @return array
 */
function ws_canvas_ai_photo_tool($tool)
{
    $sources = (ws_canvas_ai_photo_key('unsplash') === null) ? array('openverse') : ws_canvas_ai_photo_sources();

    return $tool('find_photos', 'Search free photos for a canvas: openverse (free photos of ' . pg_photo_route_source_names() . ', needs q)' . ((count($sources) > 1) ? ' or unsplash (its popular photos without q)' : '') . '. Each photo has an id, a preview address, its size, author, licence and credit line. Add one with an add operation of type photo, source and id (x, y, w, name optional): on the open canvas with change_canvas, on a design with edit_canvas. Its credit and alt text stay on the layer. At most ' . WS_CANVAS_AI_PHOTOS . ' photos an answer.', array(
        'source' => array('type' => 'string', 'enum' => $sources, 'description' => 'Where to search: openverse for the free photos, whichever of their sources they come from; openverse when left out.'),
        'q'      => array('type' => 'string', 'description' => 'The words to search for, in English for the best results: on openverse one or two common words, as a photo has to match every word.'),
        'page'   => array('type' => 'integer', 'description' => 'The page, 1 to ' . ws_canvas_ai_photo_page_max() . '. Ask the next page with the q of the answer: the words that found the photos.'),
    ), array());
}

/**
 * The answer of the first search that finds a photo, else the last one's; a
 * search that fails ends it. Pure but for $search.
 *
 * @param string[] $queries at least one
 * @param callable $search  words => ws_canvas_photo_search()'s answer
 * @return array ws_canvas_photo_search()'s answer, and q: the words that
 *               found the photos, the first ones when none did
 */
function ws_canvas_ai_photo_first($queries, $search)
{
    $found = array('error' => '', 'photos' => array(), 'more' => false);

    foreach ($queries as $q) {
        $found = $search($q);

        if (($found['error'] !== '') || $found['photos']) {
            return $found + array('q' => $q);
        }
    }

    return $found + array('q' => (string) reset($queries));
}

/**
 * The refusal of a search that could not be made, as the assistant is told
 * it: apart from a search that found nothing. Pure.
 *
 * @param string $error ws_canvas_photo_search()'s
 * @return string
 */
function ws_canvas_ai_photo_search_refusal($error)
{
    return 'Photos cannot be searched for now: ' . (($error === 'busy') ? 'the photo source is busy' : 'the photo source did not answer')
        . '. Tell the person so, not that none was found; try again later.';
}

/**
 * A page of free photos as the search route answers it, or the refusal:
 * find_photos and Claude's canvas-photos route. The first page of a phrase
 * no free photo is found for is searched by fewer of its words
 * (ws_canvas_photo_queries()); q tells which words found the photos, for the
 * next page.
 *
 * @param array $args source, q, page
 * @return array source, q, page, more, photos; or error (and code: invalid, busy, down)
 */
function ws_canvas_ai_photo_search($args)
{
    if (!ws_canvas_ai_photo_load()) {
        return array('error' => 'Free photos cannot be searched here.', 'code' => 'down');
    }

    $checked = ws_canvas_ai_photo_search_args($args);

    if ($checked['error'] !== '') {
        return array('error' => $checked['error'], 'code' => 'invalid');
    }

    $key = ws_canvas_ai_photo_key($checked['source']);

    if ($key === null) {
        return array('error' => 'Unsplash is not set up on this site; search openverse.', 'code' => 'invalid');
    }

    $queries = (($checked['source'] === 'openverse') && ($checked['page'] === 1)) ? ws_canvas_photo_queries($checked['q']) : array($checked['q']);
    $found = ws_canvas_ai_photo_first($queries, function ($q) use ($checked, $key) {
        return ws_canvas_photo_search($checked['source'], $q, $checked['page'], $key);
    });

    if ($found['error'] !== '') {
        return array('error' => ws_canvas_ai_photo_search_refusal($found['error']), 'code' => $found['error']);
    }

    $photos = array();

    foreach ($found['photos'] as $record) {
        $photos[] = ws_canvas_photo_answer($checked['source'], $record);
    }

    return array('source' => $checked['source'], 'q' => $found['q'], 'page' => $checked['page'], 'more' => (bool) $found['more'], 'photos' => $photos);
}
