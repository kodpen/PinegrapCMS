<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the check of a source's sentences is asked about
 * (site_keeper_research_check.php): every sentence of the text its reader was
 * shown, not only those beside the facts that were taken. A text that is too
 * long for one question is asked about in parts. The sentences and the facts
 * are numbered through the whole page, so that the answer for one part cannot
 * be read as another's, and a part without an answer leaves its page unjudged.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_sentences.php');

/**
 * What one part of a page holds at most: characters of its sentences, and
 * sentences. A page whose facts are used mostly fits in one. A sentence longer
 * than that stands in a part of its own and is not shortened. The answer says
 * two things of every sentence, so their number is what fills it.
 */
define('WS_KEEPER_CHECK_PART_TEXT', 8000);
define('WS_KEEPER_CHECK_PART_SENTENCES', 80);

/**
 * The sentences of a text as the check is asked about them, in their order:
 * the line that opens a list stands apart from the row a source's text joins
 * to it. Pure.
 *
 * @param string    $text
 * @param bool|null $read ws_keeper_reading()
 * @return string[]
 */
function ws_keeper_check_split($text, &$read = null)
{
    $out = array();

    foreach ((array) ws_keeper_sentences($text, $read) as $sentence) {
        $text = $sentence['text'];
        $opens = ws_keeper_reading('match', '/:\s+(?=[\p{Lu}\p{N}*+\x{2022}\x{2013}\x{2014}-])/u', $text, $read, PREG_OFFSET_CAPTURE);
        $at = $opens ? $opens[0][1] + 1 : strlen($text);
        array_push($out, trim(substr($text, 0, $at)), trim((string) substr($text, $at)));
    }

    return array_values(array_filter($out, 'strlen'));
}

/**
 * Every sentence of the texts a reader was shown, each once. Pure.
 *
 * @param string[] $texts
 * @return string[]|null null where one was not read to its end
 */
function ws_keeper_check_shown($texts)
{
    $read = true;
    $out = array();

    foreach ($texts as $text) {
        $out = array_merge($out, ws_keeper_check_split($text, $read));
    }

    return $read ? array_values(array_unique($out)) : null;
}

/**
 * A sheet whose facts know what their page's reader was shown. A page without
 * it, of a run that began before it was kept, is judged by the sentences beside
 * its facts. Pure.
 *
 * @param array[] $sheet
 * @param array   $shown address => ws_keeper_check_shown()
 * @return array[] each fact with shown
 */
function ws_keeper_check_with($sheet, $shown)
{
    return array_map(function ($fact) use ($shown) {
        return array_key_exists($fact['url'], $shown) ? array('shown' => $shown[$fact['url']]) + $fact : $fact;
    }, $sheet);
}

/**
 * A page as one part, whatever its length. Pure.
 *
 * @param array     $page facts of one page, or a part already
 * @param bool|null $read ws_keeper_reading()
 * @return array sentences and facts, each by its number in the page, from 1; of: how many parts the page has; before: the last sentence of the part before, where there is one
 */
function ws_keeper_check_part($page, &$read = null)
{
    if (isset($page['sentences'])) {
        return $page;
    }

    $sentences = ws_keeper_research_check_sentences($page, $read);

    return array(
        'sentences' => $sentences ? array_combine(range(1, count($sentences)), $sentences) : array(),
        'facts'     => $page ? array_combine(range(1, count($page)), array_values($page)) : array(),
        'of'        => 1,
    );
}

/**
 * The parts a page is asked about in. A fact is asked about beside the first
 * sentence it is judged by; its line tells its own context, also where that
 * stands in the part before. Pure.
 *
 * @param array[] $facts     ws_keeper_research_check_page()
 * @param int     $text      characters of one part
 * @param int     $sentences of one part
 * @return array[] ws_keeper_check_part() each, one at least
 */
function ws_keeper_check_parts($facts, $text = WS_KEEPER_CHECK_PART_TEXT, $sentences = WS_KEEPER_CHECK_PART_SENTENCES)
{
    $whole = ws_keeper_check_part($facts);
    $parts = array(array('sentences' => array(), 'facts' => array()));
    $length = 0;
    $in = array();

    foreach ($whole['sentences'] as $number => $sentence) {
        $last = count($parts) - 1;
        $own = mb_strlen($sentence);

        if ($parts[$last]['sentences'] && (($length + $own > $text) || (count($parts[$last]['sentences']) >= $sentences))) {
            $parts[] = array('sentences' => array(), 'facts' => array(), 'before' => end($parts[$last]['sentences']));
            $last++;
            $length = 0;
        }

        $parts[$last]['sentences'][$number] = $sentence;
        $length += $own;
        $in[$sentence] = $last;
    }

    foreach ($whole['facts'] as $number => $fact) {
        $parts[$in[ws_keeper_research_check_beside($fact)[0] ?? ''] ?? 0]['facts'][$number] = $fact;
    }

    return array_map(function ($part) use ($parts) {
        return $part + array('of' => count($parts));
    }, $parts);
}

/**
 * The answers for the parts of a page as one answer for it. Pure.
 *
 * @param array[] $parts ws_keeper_check_parts()
 * @param array   $said  ws_keeper_research_check_answer() of each in their order; null, or nothing, for one without an answer
 * @return array|null to, with - for each sentence of a part without an answer, and facts; null where no part has one
 */
function ws_keeper_check_joined($parts, $said)
{
    $to = '';
    $facts = array();

    foreach ($parts as $at => $part) {
        $to .= $said[$at]['to'] ?? str_repeat('-', count($part['sentences']));
        $facts = array_merge($facts, $said[$at]['facts'] ?? array());
    }

    sort($facts);

    return array_filter($said) ? array('to' => $to, 'facts' => $facts) : null;
}

/**
 * Asks about one page alone, part by part, a part without a readable answer
 * once more. An order ends it: nothing of the page is used then.
 *
 * @param array[]  $facts ws_keeper_research_check_page()
 * @param callable $ask   given a part, answers as ws_keeper_research_check_answer()
 * @param callable $may   may one more question be asked?
 * @param bool     $short out: true where a question was due and there was no room for it
 * @return array|null ws_keeper_check_joined()
 */
function ws_keeper_check_alone($facts, $ask, $may, &$short = false)
{
    $short = false;
    $parts = ws_keeper_check_parts($facts);
    $said = array();

    foreach ($parts as $at => $part) {
        $said[$at] = null;

        for ($try = 0; ($try < 2) && ($said[$at] === null) && !$short; $try++) {
            $short = !$may();
            $said[$at] = $short ? null : $ask($part);
        }

        if (strpos($said[$at]['to'] ?? '', 'w') !== false) {
            break;
        }
    }

    return ws_keeper_check_joined($parts, $said);
}
