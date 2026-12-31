<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - an assistant is asked for a Site keeper: what it is told of
 * how the keeper stands on this site, and the site's own words above its
 * answer, so that a flow is never all a person who asked for a keeper gets.
 * Told only to a request that names it: any other costs nothing.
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

/**
 * Whether a person's words name the Site keeper, in a language of the panel.
 * Pure.
 *
 * @param string $words
 * @return bool
 */
function ws_keeper_asked($words)
{
    // Both letters i as one, as the rules of a request read it.
    $words = str_replace(array('ı', "i\u{0307}"), 'i', mb_strtolower((string) $words, 'UTF-8'));

    return (bool) preg_match('/(?<!\p{L})(?:site[\s-]?keeper|site\p{L}{0,8}\s+bek[çc]i|website[\s-]?betreuer|gardien\s+d[ue]\s+(?:ce\s+|votre\s+|mon\s+)?site|cuidador\s+del?\s+(?:este\s+|mi\s+)?sitio)/u', $words);
}

/**
 * How the keeper stands: closed (this version has none), licence (not
 * offered here), offered (none is set up), has, lapsed (one is set up and
 * not offered any more). Pure.
 *
 * @param bool $open    WS_SITE_KEEPER_OPEN
 * @param bool $living  one is set up
 * @param bool $offered ws_site_keeper_offered()
 * @return string
 */
function ws_keeper_asked_state_of($open, $living, $offered)
{
    if (!$open) {
        return 'closed';
    }

    if ($living) {
        return $offered ? 'has' : 'lapsed';
    }

    return $offered ? 'offered' : 'licence';
}

/**
 * Whether the site has a keeper in this state. Pure.
 *
 * @param string $state
 * @return bool
 */
function ws_keeper_asked_has($state)
{
    return in_array($state, array('has', 'lapsed'), true);
}

/**
 * ws_keeper_asked_state_of() of this site now.
 *
 * @return string
 */
function ws_keeper_asked_state()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');
    $open = WS_SITE_KEEPER_OPEN && ws_site_keeper_ready();
    $keeper = $open ? ws_site_keeper() : null;

    return ws_keeper_asked_state_of($open, $keeper && $keeper['living'], $open && ws_site_keeper_offered());
}

/**
 * The site's words for a person who asks for a keeper: what it does, how it
 * stands here and the way on; where the site has one, that alone.
 *
 * @param string $state ws_keeper_asked_state()
 * @param bool   $may   whether this person can set one up (ws_site_keeper_may())
 * @return string Markdown
 */
function ws_keeper_asked_text($state, $may)
{
    $contact = '[www.kodpen.com/iletisim](https://www.kodpen.com/iletisim)';

    if ($state === 'closed') {
        $stands = lang(array('string' => 'It is not open in this version yet. To hear more about it, write to us at {var:1}.', 'vars' => $contact));
    } elseif ($state === 'licence') {
        $stands = lang(array('string' => 'It is not open on this site yet, as it comes with Pinegrap Premium. To have it, write to us at {var:1}.', 'vars' => $contact));
    } elseif ($state === 'offered') {
        $stands = $may
            ? lang(array('string' => 'This site has none yet. You set it up here: {var:1}.', 'vars' => ws_keeper_asked_link()))
            : lang('This site has none yet. An administrator of the site can set it up.');
    } elseif ($state === 'lapsed') {
        return lang(array('string' => 'This site has a Site keeper, which starts nothing now: it comes with Pinegrap Premium. To go on with it, write to us at {var:1}.', 'vars' => $contact));
    } else {
        return $may
            ? lang(array('string' => 'This site has a Site keeper. You give it its duties here: {var:1}.', 'vars' => ws_keeper_asked_link()))
            : lang('This site has a Site keeper. An administrator of the site gives it its duties.');
    }

    return lang('The Site keeper does the daily work you give it and writes to you about what it did.') . ' ' . $stands;
}

/**
 * The keeper's screen as a link in an answer.
 *
 * @return string Markdown
 */
function ws_keeper_asked_link()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');

    return '[' . lang('Site keeper') . '](' . ws_talk_screens_base() . 'site_keeper.php)';
}

/**
 * What the assistant is told beside the request. Where the site has a
 * keeper it answers what was asked of it in its own words. Pure.
 *
 * @param string $state
 * @param string $text   ws_keeper_asked_text()
 * @param bool   $placed whether the site writes the text above the answer
 * @return string[]
 */
function ws_keeper_asked_lines($state, $text, $placed)
{
    if (ws_keeper_asked_has($state)) {
        return array('The request names the Site keeper, the assistant that does a site\'s daily work by itself. ' . $text
            . ' You cannot give it a duty yourself, and no flow stands in for it: say where that is done.');
    }

    return array(
        'The request names the Site keeper. The site\'s own words on it, for the person who asked:',
        pg_ai_data_block('site keeper', $text),
        ($placed ? 'The site writes them above your answer by itself: do not say them again, only go on from them.' : 'Begin your answer with them as they stand, in the language of the request.')
            . ' Say nothing else of what the Site keeper can do or costs, and do not give the request up for it.',
        ($state === 'offered')
            ? 'What it should do each day is told to it when it is set up: propose no flow in its place unless the person asks for a flow.'
            : 'Then, in a sentence or two, what the site can do of it today. Propose a flow only when the request says what is to be done, and say that it is a flow and not the Site keeper.',
    );
}

/**
 * The lines beside a request, none when it does not name the keeper.
 *
 * @param string     $words  the request
 * @param array|null $asker  ws_viewer() of who asked
 * @param bool       $placed as ws_keeper_asked_lines()
 * @return string[]
 */
function ws_keeper_asked_told($words, $asker, $placed)
{
    if (!ws_keeper_asked($words)) {
        return array();
    }

    $state = ws_keeper_asked_state();

    return array_merge(array(''), ws_keeper_asked_lines($state, ws_keeper_asked_said($state, $words, $asker), $placed), array(''));
}

/**
 * ws_keeper_asked_text() in the language of the request where its words tell
 * it, else in the panel's.
 *
 * @param string     $state
 * @param string     $words
 * @param array|null $asker
 * @return string
 */
function ws_keeper_asked_said($state, $words, $asker)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_request_language.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/translate.php');
    $codes = array('Turkish' => 'tr', 'English' => 'en');

    return pg_tr_hold_language($codes[ws_request_language_sure(ws_request_language_words($words))] ?? '', function () use ($state, $asker) {
        return ws_keeper_asked_text($state, ws_site_keeper_may($asker));
    });
}

/**
 * The site's words above an answer, unless it holds them already. Pure.
 *
 * @param string $said
 * @param string $text the answer
 * @return string
 */
function ws_keeper_asked_above($said, $text)
{
    $read = true;
    $plain = function ($words) use (&$read) {
        return ws_keeper_reading('replace', '/\s+/u', trim((string) $words), $read, ' ');
    };

    if (trim((string) $said) === '') {
        return $text;
    }

    $whole = $plain($text);
    $part = $plain($said);

    if ($read && ($part !== '') && (strpos($whole, $part) !== false)) {
        return $text;
    }

    return rtrim($said . "\n\n" . $text);
}

/**
 * An answer to a person who asked for a keeper, with the site's words above
 * it. A job, the digest, a page of the Studio and an MCP server's alias
 * answer something else.
 *
 * @param array  $row  ws_ai_requests
 * @param string $text
 * @return string
 */
function ws_keeper_asked_answer($row, $text)
{
    foreach (array('assist_job_id', 'page_id', 'mcp_server_id') as $other) {
        if ((int) ($row[$other] ?? 0) > 0) {
            return $text;
        }
    }

    $words = (string) ($row['note_text'] ?? '');

    if (((int) ($row['note_id'] ?? 0) <= 0) && ((int) ($row['task_id'] ?? 0) <= 0)) {
        $message = ((int) ($row['message_id'] ?? 0) > 0) ? ws_message((int) $row['message_id']) : null;
        // A recording's words are its transcript.
        $words = $message ? ws_ai_heard_text(ws_ai_viewer((int) $row['requested_by']), $message, 4000) : '';
    }

    $words = ws_talk_person_words($words);

    if (!ws_keeper_asked($words)) {
        return $text;
    }

    $state = ws_keeper_asked_state();

    // Where the site has one, only an answer that passes it over is put right.
    if (ws_keeper_asked_has($state) && ws_keeper_asked($text)) {
        return $text;
    }

    return ws_keeper_asked_above(ws_keeper_asked_said($state, $words, ws_ai_viewer((int) $row['requested_by'])), $text);
}
