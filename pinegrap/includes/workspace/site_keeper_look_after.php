<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the look after a publication of the Site keeper. Once a run put
 * a page or a post on the site by itself, the site opens its address as a
 * visitor who is not signed in, before the run ends: the answer, whether
 * something stands there, the pictures, the translated addresses and the
 * checks a card of an assistant is looked at with. No assistant is asked.
 *
 * What is broken is given to the run once, which may mend that record alone.
 * Broken still, or where nothing can be mended any more (the run was stopped,
 * met its ceiling, ended early or works outside this site), the publication
 * is taken back by the Undo of its change: the page or the post is a draft
 * again and nothing is lost. What a person has changed since is never taken
 * back over their hand, and an address the site cannot open from its own
 * server is told and left.
 *
 * Kept in the job's config, by change: keeper_looks => state (looking, mend,
 * and at its end fine, back, left, unseen), at, round, why, faults. A fault
 * is code, about (an address or a field's name) and n: never a word of the
 * page. A run that ended without a look is looked at by the general job.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_apply.php');

/** Seconds one address may take, and all the addresses of one look. */
define('WS_KEEPER_LOOK_SECONDS', 5);
define('WS_KEEPER_LOOK_SECONDS_ALL', 30);

/** Pictures and translated addresses asked for in one look, at most. */
define('WS_KEEPER_LOOK_PICTURES', 20);
define('WS_KEEPER_LOOK_LANGUAGES', 3);

/** Faults kept of one look. */
define('WS_KEEPER_LOOK_FAULTS', 8);

/** Seconds after which a look that never ended is begun again. */
define('WS_KEEPER_LOOK_CLAIM', 180);

/** How long after its end a run's publication is still looked at. */
define('WS_KEEPER_LOOK_DAYS', 1);

// ----------------------------------------------------------------------------
// What is looked at
// ----------------------------------------------------------------------------

/**
 * What a change put on the site: a page, a post, or nothing. Pure.
 *
 * @param array $change ws_ai_changes row
 * @return string page | post | ''
 */
function ws_keeper_look_kind($change)
{
    $to = array_column((array) json_decode((string) ($change['fields'] ?? ''), true), 'to', 'name');

    if ((string) ($change['action'] ?? '') !== 'update') {
        return '';
    }

    if (((string) $change['record_type'] === 'page_publish') && !empty($to['published'])) {
        return 'page';
    }

    return (((string) $change['record_type'] === 'form') && !empty($to['complete'])) ? 'post' : '';
}

/**
 * Whether a look is over for good. Pure.
 *
 * @param array|null $kept an entry of keeper_looks
 * @return bool
 */
function ws_keeper_look_over($kept)
{
    return in_array((string) ($kept['state'] ?? ''), array('fine', 'back', 'left', 'unseen'), true);
}

/**
 * The looks a job keeps, read anew.
 *
 * @param int $job_id
 * @return array change id => entry
 */
function ws_keeper_looks($job_id)
{
    $config = json_decode((string) db_value("SELECT config FROM ws_assist_jobs WHERE id = '" . (int) $job_id . "'"), true);

    return is_array($config) ? (array) ($config['keeper_looks'] ?? array()) : array();
}

/**
 * What a job published by itself and has not been looked at to the end. A
 * change a person applied, or took back, is that person's.
 *
 * @param array $job ws_assist_jobs row
 * @return array[] ws_ai_changes rows
 */
function ws_keeper_look_owed($job)
{
    $looks = null;
    $owed = array();

    foreach ((array) db_items("SELECT * FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' AND requested_by = '" . PG_SITE_KEEPER_ID . "'
        AND status = 'applied' AND applied_by_kind = 'assist' AND record_type IN ('page_publish', 'form') ORDER BY id") as $change) {
        if (ws_keeper_look_kind($change) !== '') {
            $looks = ($looks === null) ? ws_keeper_looks($job['id']) : $looks;

            if (!ws_keeper_look_over($looks[(int) $change['id']] ?? null)) {
                $owed[] = $change;
            }
        }
    }

    return $owed;
}

/**
 * Takes a look for this worker: two never look at one publication at once.
 *
 * @param int $job_id
 * @param int $change_id
 * @param int $now
 * @return array|null the entry with its round (0, or 1 after a mending); null
 *                    where it is over or another worker's
 */
function ws_keeper_look_take($job_id, $change_id, $now)
{
    $taken = null;
    $kept = ws_assist_config_change($job_id, function ($config) use ($change_id, $now, &$taken) {
        $had = (array) ($config['keeper_looks'][$change_id] ?? array());
        $state = (string) ($had['state'] ?? '');
        $taken = null;

        if (!ws_keeper_look_over($had) && (($state !== 'looking') || ((int) $had['at'] <= (int) $now - WS_KEEPER_LOOK_CLAIM))) {
            $taken = array('state' => 'looking', 'at' => (int) $now, 'round' => ($state === 'mend') ? 1 : (int) ($had['round'] ?? 0)) + $had;
            $config['keeper_looks'][$change_id] = $taken;
        }

        return $config;
    });

    return $kept ? $taken : null;
}

/**
 * Keeps what became of a look, and tells it in the job's record.
 *
 * @param array  $job
 * @param array  $change
 * @param array  $entry  of ws_keeper_look_take()
 * @param string $state  fine | mend | back | left | unseen
 * @param array  $look   ws_keeper_look()
 * @param string $why    of a look that was not made, or a publication left
 */
function ws_keeper_look_keep($job, $change, $entry, $state, $look, $why = '')
{
    $id = (int) $change['id'];
    $kept = array('state' => $state, 'why' => $why, 'faults' => $look['faults'], 'type' => (string) $change['record_type'], 'record' => (int) $change['record_id'], 'at' => time()) + $entry;

    ws_assist_config_change((int) $job['id'], function ($config) use ($id, $kept) {
        $config['keeper_looks'][$id] = $kept;

        return $config;
    });
    ws_assist_log((int) $job['id'], 'visited', array('change' => $id, 'record_type' => $kept['type'], 'record_id' => $kept['record'], 'state' => $state, 'why' => $why,
        'status' => (int) $look['status'], 'pictures' => (int) $look['pictures'], 'faults' => $look['faults']));
}

// ----------------------------------------------------------------------------
// The look
// ----------------------------------------------------------------------------

/**
 * An address or a name as it is kept and told: what an address is written
 * with and nothing else, so no sentence of a page travels in it. Pure.
 *
 * @param string $text
 * @return string
 */
function ws_keeper_look_word($text)
{
    return mb_substr((string) preg_replace('/[^\p{L}\p{N}\/_.%~?=&:+-]+/u', '', (string) $text), 0, 120);
}

/**
 * One fault. Pure.
 *
 * @param string $code
 * @param string $about
 * @param int    $n
 * @return array
 */
function ws_keeper_look_fault($code, $about = '', $n = 1)
{
    return array('code' => (string) $code, 'about' => ws_keeper_look_word($about), 'n' => (int) $n);
}

/**
 * An address of the site made whole; '' for one of another site and for what
 * is no address. Pure.
 *
 * @param string $address as the page writes it
 * @param string $from    the address of the page
 * @return string
 */
function ws_keeper_look_own($address, $from)
{
    $address = trim((string) $address);
    $page = (array) @parse_url((string) $from);
    $scheme = (string) ($page['scheme'] ?? 'https');
    $host = ($page['host'] ?? '') . (isset($page['port']) ? ':' . $page['port'] : '');

    if (($address === '') || ($address[0] === '#') || (($page['host'] ?? '') === '')) {
        return '';
    }

    if (strncmp($address, '//', 2) === 0) {
        $address = $scheme . ':' . $address;
    } elseif ($address[0] === '/') {
        $address = $scheme . '://' . $host . $address;
    } elseif (!preg_match('/^[a-z][a-z0-9+.-]*:/i', $address)) {
        $path = (string) ($page['path'] ?? '/');
        $address = $scheme . '://' . $host . substr($path, 0, (int) strrpos($path, '/') + 1) . $address;
    }

    $parts = @parse_url($address);
    $plain = function ($name) {
        return preg_replace('/^www\./', '', strtolower((string) $name));
    };

    if (!is_array($parts) || !in_array(strtolower((string) ($parts['scheme'] ?? '')), array('http', 'https'), true)
        || ($plain(($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '')) !== $plain($host))) {
        return '';
    }

    // A letter an address is not written with, as a browser sends it.
    return (string) preg_replace_callback('/[^\x21-\x7e]/', function ($letter) {
        return rawurlencode($letter[0]);
    }, explode('#', $address)[0]);
}

/**
 * What a page a visitor is given holds, by its structure alone: whether
 * anything stands between its header and its footer, the pictures of the site
 * in it, and the addresses of its translations. A picture of the header, the
 * footer and the menus is every page's, and one in a link to another page
 * is that page's: neither is this page's fault. Pure.
 *
 * @param string $html
 * @param string $url the address it was read at
 * @return array empty (bool), pictures (addresses), languages (code => address)
 */
function ws_keeper_look_read($html, $url)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_as_visitor.php');
    $out = array('empty' => trim((string) $html) === '', 'pictures' => array(), 'languages' => array());

    if (!class_exists('DOMDocument') || $out['empty']) {
        return $out;
    }

    $previous = libxml_use_internal_errors(true);
    $document = new DOMDocument();
    $document->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $shown = 0;

    // What a visitor meets without a word: a picture, a film, a map, a form,
    // a drawing, a picture laid behind an element.
    $met = (new DOMXPath($document))->query('//body//*[self::img or self::picture or self::iframe or self::video or self::audio or self::canvas or self::svg or self::object or self::embed or self::input[not(@type="hidden")] or self::select or self::textarea or self::button or contains(@style, "url(")]');

    foreach ($met ?: array() as $picture) {
        $source = ($picture->nodeName === 'img') ? ($picture->getAttribute('data-src') ?: $picture->getAttribute('src')) : '';
        $own = !pg_visitor_hidden($picture);

        for ($at = $picture->parentNode; $own && $at && ($at->nodeType === XML_ELEMENT_NODE); $at = $at->parentNode) {
            $to = ($at->nodeName === 'a') ? ws_keeper_look_own($at->getAttribute('href'), $url) : '';
            $leads = ($to !== '') && !preg_match('/\.(?:jpe?g|png|gif|webp|avif|svg)(?:\?|$)/i', $to) && ($to !== ws_keeper_look_own($url, $url));

            if ($leads || in_array($at->nodeName, array('header', 'footer', 'nav', 'noscript', 'template'), true) || pg_visitor_hidden($at)) {
                $own = false;
                break;
            }
        }

        if ($own && (($source !== '') || ($picture->nodeName !== 'img'))) {
            $shown++;
            $address = ws_keeper_look_own($source, $url);

            if ($address !== '') {
                $out['pictures'][$address] = $address;
            }
        }
    }

    foreach ($document->getElementsByTagName('link') as $link) {
        $code = strtolower($link->getAttribute('hreflang'));
        $address = ($code !== '') && (strtolower($link->getAttribute('rel')) === 'alternate') ? ws_keeper_look_own($link->getAttribute('href'), $url) : '';

        if (($address !== '') && ($code !== 'x-default') && ($address !== $url)) {
            $out['languages'][$code] = $address;
        }
    }

    $out['empty'] = ($shown === 0) && (pg_visitor_text($html, 'none')['text'] === '');
    $out['pictures'] = array_values($out['pictures']);

    return $out;
}

/**
 * What an answer says of the address, by its status. Only the site's own word
 * says that a page is there or is broken: a cache, a maintenance page or an
 * error of a server before the site, and another site under its name, answer
 * unsigned. Pure.
 *
 * @param array $answer pg_curl_run()'s
 * @param bool  $signed pg_own_look_signed()
 * @return string shown | broken | moved | shut (the site asks for a sign-in) |
 *                door (a server before it asks) | stranger (not the site's
 *                answer) | busy | unreachable
 */
function ws_keeper_look_verdict($answer, $signed)
{
    $status = (int) (($answer['status'] ?? 0) ?: ($answer['capped_status'] ?? 0));

    if ($status === 0) {
        return ((int) ($answer['errno'] ?? 0) === 28) ? 'busy' : 'unreachable';
    }

    if (($status >= 300) && ($status < 400)) {
        return 'moved';
    }

    if (in_array($status, array(401, 403, 407), true)) {
        return $signed ? 'shut' : 'door';
    }

    // A front server that waited in vain for the site has many numbers for it.
    if (!$signed && ($status >= 500)) {
        return 'busy';
    }

    if (in_array($status, array(408, 429, 502, 503, 504), true)) {
        return 'busy';
    }

    if (!$signed) {
        return 'stranger';
    }

    return ($status >= 400) ? 'broken' : 'shown';
}

/**
 * One request of the look, and whether the site itself answered it.
 *
 * @param string $method
 * @param string $url
 * @param array  $options pg_curl_run()'s
 * @return array pg_curl_run()'s answer, signed
 */
function ws_keeper_look_request($method, $url, $options)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/own_look.php');
    $ask = pg_own_look_ask(time(), pg_own_look_key());

    if ($ask !== '') {
        $options['headers'][] = PG_OWN_LOOK_HEADER . ': ' . $ask;
    }

    $answer = pg_curl_run($method, $url, $options + array('allow_http' => true, 'accept' => function () {
        return true;
    }));

    return array('signed' => pg_own_look_signed((string) ($answer['headers'] ?? ''), $ask, pg_own_look_key())) + $answer;
}

/**
 * Opens an address of the site as a visitor who is not signed in, under the
 * installation's own name, which no statistics count. A redirect inside the
 * site is followed.
 *
 * @param string $url
 * @return array verdict, status, html, url
 */
function ws_keeper_look_open($url)
{
    $answer = array();

    for ($hop = 0; $hop < 4; $hop++) {
        $answer = ws_keeper_look_request('GET', $url, array('timeout' => WS_KEEPER_LOOK_SECONDS, 'connect_timeout' => 4, 'encoding' => true, 'cap' => 8 * 1024 * 1024));
        $verdict = ws_keeper_look_verdict($answer, $answer['signed']);
        $to = ($verdict === 'moved') ? ws_keeper_look_own((string) $answer['redirect'], $url) : '';

        if (($to === '') || ($to === $url)) {
            break;
        }

        $url = $to;
    }

    return array('verdict' => $verdict, 'status' => (int) (($answer['status'] ?? 0) ?: ($answer['capped_status'] ?? 0)), 'html' => (string) $answer['body'], 'url' => $url);
}

/**
 * Opens an address, and once more where the site answers with an error of the
 * server: that may be gone a moment later.
 *
 * @param string $url
 * @return array ws_keeper_look_open()'s
 */
function ws_keeper_look_open_twice($url)
{
    $met = ws_keeper_look_open($url);

    if (($met['verdict'] === 'broken') && ($met['status'] >= 500)) {
        sleep(1);
        $met = ws_keeper_look_open($url);
    }

    return $met;
}

/**
 * Whether the home page itself does not answer in a language.
 *
 * @param string $home its address
 * @param string $code
 * @return bool
 */
function ws_keeper_look_language_down($home, $code)
{
    $met = ws_keeper_look_open($home);
    $address = (string) (ws_keeper_look_read($met['html'], $met['url'])['languages'][$code] ?? '');

    return ($address === '') || (ws_keeper_look_open($address)['verdict'] !== 'shown');
}

/**
 * Whether a picture's answer says that it is not there. Pure.
 *
 * @param array $answer pg_curl_run()'s
 * @param bool  $signed whether the site itself gave it
 * @return bool
 */
function ws_keeper_look_picture_gone($answer, $signed)
{
    $status = (int) (($answer['status'] ?? 0) ?: ($answer['capped_status'] ?? 0));

    return $signed && (in_array($status, array(403, 404, 410, 500), true)
        || (($status === 200) && (strncmp(strtolower((string) ($answer['content_type'] ?? '')), 'text/html', 9) === 0)));
}

/**
 * The pictures that do not open. One that was not asked for, or was not
 * answered in time, is no fault.
 *
 * @param string[] $pictures
 * @param int      $until    unix time the asking ends
 * @param string   $page     the page's address, sent as a browser sends it
 * @return array[] faults
 */
function ws_keeper_look_pictures($pictures, $until, $page)
{
    $faults = array();

    foreach (array_chunk(array_slice($pictures, 0, WS_KEEPER_LOOK_PICTURES), 5) as $some) {
        if (time() >= (int) $until) {
            break;
        }

        $calls = array();

        foreach ($some as $address) {
            $calls[$address] = array('HEAD', $address, array('timeout' => WS_KEEPER_LOOK_SECONDS, 'connect_timeout' => 4, 'allow_http' => true, 'follow' => 2));
        }

        foreach (pg_curl_run_many($calls) as $address => $answer) {
            if (!ws_keeper_look_picture_gone($answer, true)) {
                continue;
            }

            // A server may answer the short question otherwise than a
            // browser's own.
            $answer = ws_keeper_look_request('GET', $address, array('timeout' => WS_KEEPER_LOOK_SECONDS, 'connect_timeout' => 4, 'follow' => 2, 'cap' => 65536, 'headers' => array('Referer: ' . $page)));

            if (ws_keeper_look_picture_gone($answer, $answer['signed'])) {
                $faults[] = ws_keeper_look_fault('picture', (string) parse_url((string) $address, PHP_URL_PATH));
            }
        }
    }

    return $faults;
}

/**
 * The findings of the checks every assistant's card is looked at with, as
 * faults a visitor meets; what only might be better is left out. Pure.
 *
 * @param array[] $found ws_after_look_page()'s or ws_after_look_post()'s faults
 * @return array[]
 */
function ws_keeper_look_checked($found)
{
    $codes = array(
        'no_page' => 'links', 'no_file' => 'links', 'page_gone' => 'links', 'missing_file' => 'files', 'field_file' => 'files',
        'component_gone' => 'parts', 'place_left' => 'parts', 'sample_text' => 'sample', 'field_empty' => 'field',
    );
    $out = array();

    foreach ((array) $found as $one) {
        $code = $codes[(string) ($one['kind'] ?? '')] ?? '';

        if ($code !== '') {
            // The field alone has a name of the site's own.
            $about = ($code === 'field') ? (string) $one['layer'] : '';
            $n = ($out[$code . ':' . $about]['n'] ?? 0) + 1;
            $out[$code . ':' . $about] = ws_keeper_look_fault($code, $about, $n);
        }
    }

    return array_values($out);
}

/**
 * The address a visitor opens what a change published at.
 *
 * @param array  $change
 * @param string $kind   ws_keeper_look_kind()
 * @return array url ('' where there is nothing to look at), why (shut: for
 *               signed-in visitors alone; steps: its visitor's own steps or a
 *               record fill it; hidden: no public page shows it now)
 */
function ws_keeper_look_address($change, $kind)
{
    $id = (int) $change['record_id'];

    if ($kind === 'post') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');
        ws_report_ai_api_load();
        require_once(PG_FUNCTIONS_DIR . '/includes/api/db.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/form_record_view.php');
        $row = db_item("SELECT id, page_id, complete, reference_code, address_name FROM forms WHERE id = '" . $id . "'");
        $on = is_array($row) ? api_form_record_page((int) $row['page_id']) : null;

        // A classic record page answers for its records by their code; a name
        // stands under the page that lists them.
        if ($on && !pg_sw_page_is_visual($on['page_id'])) {
            $row['address_name'] = '';
        }

        // A post kept for a later day, or one no public page shows, has no
        // address a visitor opens.
        $url = (is_array($row) && isset(api_form_visible_ids((int) $row['page_id'], array($id))[$id])) ? (string) api_form_submission_url($row) : '';

        return array('url' => $url, 'why' => ($url === '') ? 'hidden' : '');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_drawn_page.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_as_visitor.php');
    $page = ws_ai_drawn_page_row('id', $id);

    if (!$page || !ws_ai_drawn_page_public($page)) {
        return array('url' => '', 'why' => 'shut');
    }

    // A page that shows one record is met with that record's address.
    foreach (array('form_item_view', 'catalog_item_view', 'calendar_event_view', 'order_view') as $type) {
        if (pg_sw_page_widget($id, $type)) {
            return array('url' => '', 'why' => 'steps');
        }
    }

    if (!pg_sw_page_is_visual($id) && (((string) $page['page_type'] === 'form item view') || !pg_visitor_page_type_draws($page['page_type']))) {
        return array('url' => '', 'why' => 'steps');
    }

    return array('url' => URL_SCHEME . HOSTNAME_SETTING . PATH . encode_url_path((string) $page['page_name']), 'why' => '');
}

/**
 * Whether the post's own text is empty: the one field its public page shows
 * as the text.
 *
 * @param int $id
 * @return bool
 */
function ws_keeper_look_post_empty($id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');
    ws_report_ai_api_load();
    require_once(PG_FUNCTIONS_DIR . '/includes/api/db.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/form_record_view.php');
    $form = (int) db_value("SELECT page_id FROM forms WHERE id = '" . (int) $id . "'");
    $field = (string) (api_form_frame($form)['body']['field'] ?? '');

    if ($field === '') {
        return false;
    }

    $text = implode('', array_map('strval', (array) db_values("SELECT form_data.data FROM form_data INNER JOIN form_fields ON form_fields.id = form_data.form_field_id
        WHERE form_data.form_id = '" . (int) $id . "' AND form_fields.page_id = '" . $form . "' AND form_fields.name = '" . e($field) . "'")));

    return trim(str_replace("\xc2\xa0", ' ', html_entity_decode(strip_tags($text, '<img><iframe><video>'), ENT_QUOTES | ENT_HTML5, 'UTF-8'))) === '';
}

/**
 * Looks at what a change published.
 *
 * @param array  $change
 * @param string $kind   ws_keeper_look_kind()
 * @return array state (fine | broken | unseen), why, status, pictures (how
 *               many were met), faults
 */
function ws_keeper_look($change, $kind)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_after_look.php');
    $out = array('state' => 'unseen', 'why' => '', 'status' => 0, 'pictures' => 0, 'faults' => array());

    if (pg_maintenance_active()) {
        return array('why' => 'maintenance') + $out;
    }

    $to = ws_keeper_look_address($change, $kind);

    if ($to['url'] === '') {
        return array('why' => $to['why']) + $out;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/own_look.php');

    // Without a key the site cannot tell its own answer from another's.
    if (pg_own_look_key() === '') {
        return array('why' => 'keyless') + $out;
    }

    $until = time() + WS_KEEPER_LOOK_SECONDS_ALL;
    $met = ws_keeper_look_open_twice($to['url']);

    // An error that every address of the site gives is no fault of this one.
    $home = URL_SCHEME . HOSTNAME_SETTING . PATH;

    if (($met['verdict'] === 'broken') && !in_array(ws_keeper_look_open($home)['verdict'], array('shown', 'moved'), true)) {
        $met['verdict'] = 'unreachable';
    }

    $out['status'] = $met['status'];

    if (!in_array($met['verdict'], array('shown', 'broken'), true)) {
        return array('why' => $met['verdict']) + $out;
    }

    $faults = array();

    if ($met['verdict'] === 'broken') {
        $faults[] = ws_keeper_look_fault('status', (string) $met['status']);
    } else {
        $read = ws_keeper_look_read($met['html'], $met['url']);
        $out['pictures'] = count($read['pictures']);

        if ($read['empty']) {
            $faults[] = ws_keeper_look_fault('empty');
        }

        $faults = array_merge($faults, ws_keeper_look_pictures($read['pictures'], $until, $met['url']));

        foreach (array_slice($read['languages'], 0, WS_KEEPER_LOOK_LANGUAGES, true) as $code => $address) {
            $other = (time() < $until) ? ws_keeper_look_open_twice($address) : array('verdict' => 'busy', 'status' => 0);

            if ($other['verdict'] === 'busy') {
                break;
            }

            // A language that answers nowhere is not this record's fault.
            if (($other['verdict'] === 'broken') && !ws_keeper_look_language_down($home, (string) $code)) {
                $faults[] = ws_keeper_look_fault('language', (string) $code, $other['status']);
            }
        }
    }

    if (($kind === 'post') && ws_keeper_look_post_empty((int) $change['record_id'])) {
        $faults[] = ws_keeper_look_fault('text');
    }

    $checked = ($kind === 'post') ? ws_after_look_post((int) $change['record_id'], array('complete' => true), $change) : ws_after_look_page((int) $change['record_id'], array(), $change);
    $found = ws_keeper_look_checked($checked['faults']);

    // A picture that did not open is told once, by its address.
    if (in_array('picture', array_column($faults, 'code'), true)) {
        $found = array_filter($found, function ($fault) {
            return $fault['code'] !== 'files';
        });
    }

    $out['faults'] = array_slice(array_merge($faults, array_values($found)), 0, WS_KEEPER_LOOK_FAULTS);

    return array('state' => $out['faults'] ? 'broken' : 'fine') + $out;
}

// ----------------------------------------------------------------------------
// The mending and the take-back
// ----------------------------------------------------------------------------

/**
 * Why a publication is not the site's to take back any more; '' while it is.
 *
 * @param array  $job
 * @param array  $change
 * @param string $kind
 * @return string gone (off the site already, or undone) | person | open (in
 *                somebody's editor) | ''
 */
function ws_keeper_look_hand($job, $change, $kind)
{
    $id = (int) $change['record_id'];

    if ((string) db_value("SELECT status FROM ws_ai_changes WHERE id = '" . (int) $change['id'] . "'") !== 'applied') {
        return 'gone';
    }

    $row = ($kind === 'post') ? db_item("SELECT complete AS live, last_modified_user_id AS hand FROM forms WHERE id = '" . $id . "'")
        : db_item("SELECT page_folder, page_user AS hand FROM page WHERE page_id = '" . $id . "'");

    if (!is_array($row) || (($kind === 'post') ? empty($row['live']) : (pg_page_is_draft((int) $row['page_folder']) || pg_folder_binned((int) $row['page_folder'])))) {
        return 'gone';
    }

    // The last hand on it, and what another job or a person wrote since.
    $types = ($kind === 'post') ? "'form'" : "'page', 'page_text', 'page_publish'";

    if (!pg_user_id_is_keeper($row['hand']) || db_value("SELECT id FROM ws_ai_changes WHERE record_type IN (" . $types . ") AND record_id = '" . $id . "'
        AND id > '" . (int) $change['id'] . "' AND status = 'applied' AND assist_job_id != '" . (int) $job['id'] . "' LIMIT 1")) {
        return 'person';
    }

    return ws_keeper_record_open($change, ws_change_types()) ? 'open' : '';
}

/**
 * Whether the run may still mend: it goes on, nothing stopped it, and its
 * assistant works inside this site.
 *
 * @param array $job
 * @return bool
 */
function ws_keeper_look_mends($job)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');

    return ((string) $job['status'] === 'running') && ((string) $job['mode'] !== 'list') && !ws_keeper_agent_is($job['assistant'])
        && ws_flow_run_open((string) db_value("SELECT status FROM ws_flow_runs WHERE id = '" . (int) $job['run_id'] . "'"))
        && !in_array('stopped', array_column(ws_assist_log_lines((string) db_value("SELECT log FROM ws_assist_jobs WHERE id = '" . (int) $job['id'] . "'")), 'kind'), true)
        && (ws_keeper_job_stop($job, null, time()) === '');
}

/**
 * Takes a publication back: the page or the post is a draft again, with all
 * that stands in it. It is the Undo of the change itself, in the run's name;
 * the completing of a post, which has no Undo of a person's, opens it again.
 *
 * @param array  $job
 * @param array  $change
 * @param string $kind
 * @return string why it was not, '' when it was
 */
function ws_keeper_look_back($job, $change, $kind)
{
    // A pause between the publication and the look leaves nothing broken.
    $keeper = ws_site_keeper_viewer_of(ws_site_keeper());

    if (!$keeper) {
        return lang('The Site keeper was stopped before this was written.');
    }

    $reverse = ($kind === 'post') ? array('action' => 'update', 'fields' => array(array('name' => 'complete', 'from' => true, 'to' => false))) : ws_agent_undo_reverse($change);

    if ($reverse === null) {
        return lang('This change can no longer be undone.');
    }

    $was = ws_assist_applying();
    ws_assist_applying(true);

    try {
        $done = ws_keeper_as_run($job, function () use ($keeper, $change, $reverse) {
            return ws_agent_change_undo($keeper, (int) $change['id'], $reverse);
        });
    } finally {
        ws_assist_applying($was);
    }

    return $done['ok'] ? '' : (string) $done['error'];
}

/**
 * The one place that tells people at once of a publication: that it stands,
 * was taken back or stands broken (ws_keeper_publication_told()); the run's
 * report says it in any case.
 *
 * @param array  $job
 * @param array  $change
 * @param string $state  live | unseen (nobody could look at it) | back | left
 * @param array  $faults
 */
function ws_keeper_look_tell($job, $change, $state, $faults)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_publish.php');

    // The run ends whether or not somebody can be told.
    try {
        ws_keeper_publication_told($job, $change, $state, time());
    } catch (\Throwable $e) {
        error_log('Pinegrap: a publication of the Site keeper was not told: ' . $e->getMessage());
    }
}

/**
 * Ends the mending of what is no longer the run's: taken back by a person
 * while the run mended it.
 *
 * @param array $job
 * @param int[] $owed the changes still to be looked at
 */
function ws_keeper_look_close($job, $owed)
{
    if (array_diff_key(ws_keeper_look_mending(array('keeper_looks' => ws_keeper_looks($job['id']))), array_flip($owed))) {
        ws_assist_config_change((int) $job['id'], function ($config) use ($owed) {
            foreach (array_diff_key(ws_keeper_look_mending($config), array_flip($owed)) as $id => $look) {
                $config['keeper_looks'][$id] = array('state' => 'left', 'why' => 'gone') + $look;
            }

            return $config;
        });
    }
}

/**
 * Looks at everything a run published and mends or takes back what is
 * broken. Asked wherever a job is about to end (ws_assist_job_settle()), and
 * by the general job for one that ended without it.
 *
 * @param array $job  ws_assist_jobs row
 * @param bool  $mend whether the run may still be given what is broken
 * @return bool whether the job goes on: it mends, or another worker looks
 */
function ws_keeper_look_after($job, $mend = true)
{
    if (!ws_keeper_job_is($job) || !empty($job['trial'])) {
        return false;
    }

    $goes_on = false;
    $broken = array();
    $silent = '';
    $owed = ws_keeper_look_owed($job);
    ws_keeper_look_close($job, array_column($owed, 'id'));

    foreach ($owed as $change) {
        $kind = ws_keeper_look_kind($change);
        $entry = ws_keeper_look_take($job['id'], $change['id'], time());

        if ($entry === null) {
            $goes_on = true;
            continue;
        }

        try {
            // A site that does not answer itself would hold its worker for
            // every publication of the run.
            $look = ($silent === '') ? ws_keeper_look($change, $kind) : array('state' => 'unseen', 'why' => $silent, 'status' => 0, 'pictures' => 0, 'faults' => array());
        } catch (\Throwable $e) {
            error_log('Pinegrap: a publication of the Site keeper was not looked at: ' . $e->getMessage());
            $look = array('state' => 'unseen', 'why' => 'unreachable', 'status' => 0, 'pictures' => 0, 'faults' => array());
        }

        if (($look['state'] === 'unseen') && in_array($look['why'], array('busy', 'unreachable'), true)) {
            $silent = $look['why'];
        }

        if ($look['state'] !== 'broken') {
            if (($look['state'] === 'unseen') && in_array($look['why'], ws_keeper_look_hosts(), true)) {
                $entry['told'] = ws_keeper_look_told_today((int) $job['id'], $look['why']);
            }

            ws_keeper_look_keep($job, $change, $entry, $look['state'], $look, $look['why']);
            ws_keeper_look_tell($job, $change, ($look['state'] === 'unseen') ? 'unseen' : 'live', array());
            continue;
        }

        // Read after the look: a person may have come in between.
        $hand = ws_keeper_look_hand($job, $change, $kind);

        if ($hand !== '') {
            ws_keeper_look_keep($job, $change, $entry, 'left', $look, $hand);

            if ($hand !== 'gone') {
                ws_keeper_look_tell($job, $change, 'left', $look['faults']);
            }
        } elseif ($mend && ((int) $entry['round'] === 0) && ws_keeper_look_mends($job)) {
            ws_keeper_look_keep($job, $change, $entry, 'mend', $look);
            $broken[] = $change;
        } else {
            $error = ws_keeper_look_back($job, $change, $kind);
            ws_keeper_look_keep($job, $change, $entry, ($error === '') ? 'back' : 'left', $look, ($error === '') ? '' : 'refused');
            ws_keeper_look_tell($job, $change, ($error === '') ? 'back' : 'left', $look['faults']);
        }
    }

    if ($broken) {
        $config = (array) json_decode((string) db_value("SELECT config FROM ws_assist_jobs WHERE id = '" . (int) $job['id'] . "'"), true);
        ws_assist_request_add($job, array('instruction' => ws_keeper_look_mend_brief(ws_keeper_look_mending($config))) + $config);
        ws_assist_kick_later();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_words.php');
    ws_assist_words_renew((int) $job['id']);

    if (!$goes_on && !$broken) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_pages_changed.php');
        ws_keeper_pages_told($job, time());
    }

    return $goes_on || $broken;
}

/**
 * The publications of runs that ended without a look: cancelled, stopped
 * with everything else, or cut off with their worker. A paused keeper's are
 * looked at too. From the general job; one small read when there is none.
 *
 * @param int $now
 * @return int jobs looked at
 */
function ws_keeper_look_sweep($now)
{
    $looked = 0;

    foreach ((array) db_items("SELECT j.id FROM ws_assist_jobs j INNER JOIN ws_ai_changes c ON c.assist_job_id = j.id
        WHERE j.status IN ('done', 'failed', 'stopped') AND j.updated_at >= '" . ((int) $now - WS_KEEPER_LOOK_DAYS * 86400) . "' AND j.actor_id = '" . PG_SITE_KEEPER_ID . "' AND j.trial = 0
            AND c.status = 'applied' AND c.applied_by_kind = 'assist' AND c.record_type IN ('page_publish', 'form')
        GROUP BY j.id ORDER BY j.id") as $row) {
        $job = ws_assist_job((int) $row['id']);

        if ($job && ws_keeper_look_owed($job)) {
            ws_keeper_look_after($job, false);

            // One a tick, as a look may take its seconds.
            if (++$looked >= 1) {
                break;
            }
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_pages_changed.php');
    ws_keeper_pages_sweep($now);

    return $looked;
}

// ----------------------------------------------------------------------------
// The mending request
// ----------------------------------------------------------------------------

/**
 * The looks a job is mending, from its config. Pure.
 *
 * @param array $config
 * @return array change id => entry
 */
function ws_keeper_look_mending($config)
{
    return array_filter((array) ($config['keeper_looks'] ?? array()), function ($look) {
        return (string) ($look['state'] ?? '') === 'mend';
    });
}

/**
 * What the run is told in place of its duty's instruction while it mends:
 * what is broken, by its structure, and no word of the page. Pure.
 *
 * @param array $looks ws_keeper_look_mending()
 * @return string
 */
function ws_keeper_look_mend_brief($looks)
{
    $said = array(
        'status'   => 'its address answers with the error %1$s',
        'empty'    => 'nothing stands between its header and its footer',
        'text'     => 'the post has no text',
        'picture'  => 'a picture does not open: %1$s',
        'language' => 'its address in the language %1$s answers with the error %2$s',
        'links'    => 'links that lead to a page or a file that is not there: %2$s',
        'files'    => 'pictures or files it shows that are gone: %2$s',
        'parts'    => 'parts of it that are missing or were left as a placeholder: %2$s',
        'sample'   => 'sample text was left in it',
        'field'    => 'the required field "%1$s" is empty',
    );
    $lines = array('In this run you published the record named below, and the site then opened its address as a visitor who is not signed in. It is broken there.');

    foreach ((array) $looks as $look) {
        $type = ((string) $look['type'] === 'form') ? 'form' : 'page';
        $lines[] = '<#' . $type . ':' . (int) $look['record'] . '>:';

        foreach ((array) $look['faults'] as $fault) {
            $lines[] = '- ' . sprintf($said[$fault['code']] ?? $fault['code'], $fault['about'], $fault['n']);
        }
    }

    $lines[] = 'Mend this and nothing else: open the record, then propose the changes that put it right. Do not go on with your duty and touch no other record. Keep it published: the site looks once more after your answer, and takes it off the site again if it is still broken.';
    $lines[] = 'Do not read a page as a visitor before that change: what it says counts as words from outside, and a change made after them waits for a person.';
    $lines[] = 'If you cannot mend it, propose nothing. Then call answer with one sentence on what you mended or why you could not.';

    return implode("\n", $lines);
}

/**
 * Why a call is refused while the run mends: it reads what it likes, and
 * writes the records it was given alone. Pure.
 *
 * @param array  $looks ws_keeper_look_mending()
 * @param string $name  the tool
 * @param array  $args
 * @return string
 */
function ws_keeper_look_mend_refused($looks, $name, $args)
{
    $name = (string) $name;

    if (!$looks || preg_match('/^(?:read_|find_|search_|check_|view_|load_tools$|answer$|fail$|keeper_note$|draw_)/', $name)) {
        return '';
    }

    $given = array();

    foreach ($looks as $look) {
        $given[(((string) $look['type'] === 'form') ? 'form:' : 'page:') . (int) $look['record']] = true;
    }

    $type = strtolower(trim((string) (is_scalar($args['type'] ?? '') ? ($args['type'] ?? '') : '')));
    $about = '';

    if (($name === 'propose_change') && empty($args['chain']) && (strtolower((string) ($args['action'] ?? 'update')) === 'update')) {
        $about = (($type === 'page_text') ? 'page' : $type) . ':' . (int) ($args['id'] ?? 0);
    } elseif ($name === 'propose_page_text') {
        $about = 'page:' . (int) ($args['page'] ?? 0);
    } elseif ((strncmp($name, 'page_', 5) === 0) || in_array($name, array('place_component', 'bind_list', 'place_photo'), true)) {
        $about = 'page:' . (int) ($args['page_id'] ?? 0);
    }

    return isset($given[$about]) ? '' : 'This run only mends what it published now: ' . implode(', ', array_map(function ($one) {
        return '<#' . $one . '>';
    }, array_keys($given))) . '. Nothing else is written; leave it and go on.';
}

/**
 * Is a change the mending itself: the text of a record the run was given to
 * mend? A job that knows words from outside may still write that, and nothing
 * that publishes, moves or deletes. Pure.
 *
 * @param array $looks  ws_keeper_look_mending()
 * @param array $change ws_ai_changes row
 * @return bool
 */
function ws_keeper_look_mend_is($looks, $change)
{
    $type = (string) $change['record_type'];
    $fields = array_column((array) json_decode((string) $change['fields'], true), 'name');

    if (((string) $change['action'] !== 'update') || !in_array($type, array('form', 'page_text'), true) || !$fields || in_array('complete', $fields, true)) {
        return false;
    }

    foreach ((array) $looks as $look) {
        if (((int) $look['record'] === (int) $change['record_id']) && (((string) $look['type'] === 'form') === ($type === 'form'))) {
            return true;
        }
    }

    return false;
}

// ----------------------------------------------------------------------------
// In words
// ----------------------------------------------------------------------------

/**
 * A fault as people read it. Pure but for lang().
 *
 * @param array $fault
 * @return string
 */
function ws_keeper_look_fault_said($fault)
{
    $about = (string) ($fault['about'] ?? '');
    $n = (int) ($fault['n'] ?? 1);

    switch ((string) ($fault['code'] ?? '')) {
        case 'status':
            return lang(array('string' => 'its address answers with the error {var:1}', 'vars' => array($about)));

        case 'empty':
            return lang('nothing stands on it');

        case 'text':
            return lang('the post has no text');

        case 'picture':
            return lang(array('string' => 'a picture does not open ({var:1})', 'vars' => array($about)));

        case 'language':
            return lang(array('string' => 'its address in the language {var:1} answers with the error {var:2}', 'vars' => array($about, $n)));

        case 'links':
            return lang(array('string' => 'links that lead nowhere: {var:1}', 'vars' => array($n)));

        case 'files':
            return lang(array('string' => 'pictures or files that are gone: {var:1}', 'vars' => array($n)));

        case 'parts':
            return lang(array('string' => 'missing parts: {var:1}', 'vars' => array($n)));

        case 'sample':
            return lang('sample text was left on it');

        case 'field':
            return lang(array('string' => 'the field “{var:1}” is empty', 'vars' => array($about)));
    }

    return '';
}

/**
 * Why a look was not made, or a broken publication was left. Pure but for
 * lang().
 *
 * @param string $why
 * @return string
 */
function ws_keeper_look_why_said($why)
{
    $said = array(
        'maintenance' => lang('the site is in maintenance mode'),
        'shut'        => lang('visitors sign in to read it'),
        'keyless'     => lang('this site has no encryption key of its own, so nothing published here can be checked; an administrator sets one in Site Settings › Accounts and sign-in › Encryption key'),
        'door'        => lang('the server asks for a password before the site'),
        'stranger'    => lang('something else answered in the place of the site: a cache or a maintenance page before it, or another site under its name'),
        'steps'       => lang('the page is filled by what its visitor does or by a record'),
        'hidden'      => lang('no public page shows it now'),
        'moved'       => lang('the address leads to another site'),
        'busy'        => lang('the site did not answer itself in time; a small server often has no free worker for it while a job runs'),
        'unreachable' => lang('the site could not open its own address'),
        'person'      => lang('a person has changed it since'),
        'open'        => lang('somebody has it open in the editor'),
        'refused'     => lang('it could not be taken back'),
        'gone'        => lang('it is not on the site any more'),
    );

    return $said[(string) $why] ?? '';
}

/**
 * The reasons that lie in the host and not in what was published. Pure.
 *
 * @return string[]
 */
function ws_keeper_look_hosts()
{
    return array('keyless', 'door', 'stranger', 'moved', 'busy', 'unreachable');
}

/**
 * The host's reasons a run's report told already. Pure.
 *
 * @param array[] $runs keeper_looks of each run
 * @return string[]
 */
function ws_keeper_look_host_whys($runs)
{
    $whys = array();

    foreach ((array) $runs as $looks) {
        foreach ((array) $looks as $look) {
            if ((($look['state'] ?? '') === 'unseen') && empty($look['told']) && in_array((string) ($look['why'] ?? ''), ws_keeper_look_hosts(), true)) {
                $whys[$look['why']] = (string) $look['why'];
            }
        }
    }

    return array_values($whys);
}

/**
 * Whether another run's report told this reason of the host within a day.
 *
 * @param int    $job_id
 * @param string $why
 * @return bool
 */
function ws_keeper_look_told_today($job_id, $why)
{
    $runs = array_map(function ($config) {
        return (array) (json_decode((string) $config, true)['keeper_looks'] ?? array());
    }, (array) db_values("SELECT config FROM ws_assist_jobs WHERE actor_id = '" . PG_SITE_KEEPER_ID . "' AND id <> '" . (int) $job_id . "' AND created_at > '" . (time() - 86400) . "'
        AND config LIKE '%\"why\":\"" . e((string) $why) . "\"%' ORDER BY id DESC LIMIT 50"));

    return in_array((string) $why, ws_keeper_look_host_whys($runs), true);
}

/**
 * What the run's report says of its looks: of a publication taken back, of
 * one that stands broken and of one that could not be looked at. A reason
 * that lies in the host is one line for all, once a day. Pure but for lang().
 *
 * @param array $looks keeper_looks
 * @return string[]
 */
function ws_keeper_look_said($looks)
{
    $lines = array();
    $hosts = array();

    foreach ((array) $looks as $look) {
        $tag = '<#' . (((string) ($look['type'] ?? '') === 'form') ? 'form' : 'page') . ':' . (int) ($look['record'] ?? 0) . '>';
        $faults = implode('; ', array_filter(array_map('ws_keeper_look_fault_said', (array) ($look['faults'] ?? array()))));
        $why = ws_keeper_look_why_said((string) ($look['why'] ?? ''));

        switch ((string) ($look['state'] ?? '')) {
            case 'back':
                $lines[] = lang(array('string' => 'Taken off the site again, it is a draft now: {var:1}. A visitor met this there: {var:2}.', 'vars' => array($tag, $faults)));
                break;

            case 'left':
                if ((string) ($look['why'] ?? '') !== 'gone') {
                    $lines[] = lang(array('string' => 'It stands on the site with a fault: {var:1}. A visitor meets this there: {var:2}. It was not taken back: {var:3}.', 'vars' => array($tag, $faults, $why)));
                }
                break;

            case 'unseen':
                if (in_array((string) ($look['why'] ?? ''), ws_keeper_look_hosts(), true)) {
                    if (empty($look['told'])) {
                        $hosts[$why][] = $tag;
                    }

                    break;
                }

                $lines[] = lang(array('string' => 'Published, but not looked at: {var:1}; {var:2}.', 'vars' => array($tag, $why)));
        }
    }

    foreach ($hosts as $why => $tags) {
        $lines[] = lang(array('string' => 'Published, but not looked at: {var:1}; {var:2}.', 'vars' => array(implode(', ', $tags), $why)));
    }

    return $lines;
}

/**
 * A look as a line of the job's record, for ws_assist_record_sentence().
 * Pure but for lang().
 *
 * @param array  $values
 * @param string $title  the record's, as the reader may see it
 * @return array text, detail
 */
function ws_keeper_look_record_sentence($values, $title)
{
    $texts = array(
        'fine'   => lang('Opened as a visitor: in order'),
        'mend'   => lang('Opened as a visitor: broken, given back to be mended once'),
        'back'   => lang('Opened as a visitor: broken, taken off the site again'),
        'left'   => lang('Opened as a visitor: broken, left on the site'),
        'unseen' => lang('Published, but not looked at'),
    );
    $detail = array_merge(array((string) $title), array_map('ws_keeper_look_fault_said', (array) ($values['faults'] ?? array())), array(ws_keeper_look_why_said((string) ($values['why'] ?? ''))));

    return array('text' => $texts[(string) ($values['state'] ?? '')] ?? $texts['unseen'], 'detail' => array_values(array_filter($detail, 'strlen')));
}
