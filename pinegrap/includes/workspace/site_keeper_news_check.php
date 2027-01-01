<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the check of a source's facts before a run of the Site keeper
 * that follows sources is given them (site_keeper_news_read.php). It is the
 * check of the research pass (site_keeper_research_check.php), an entry of a
 * feed or a page in the place of a page there: the same question, the same
 * letters and the same consequences. site_keeper_news_read.php stands beside it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_research_check.php');

/**
 * What one question holds at most: so many entries, and so many characters
 * of their sentences and facts. With 3,800 a question has about as many input
 * tokens as one of the research pass, some 4,100; 10,000 made about 6,500. An
 * entry longer than that is asked about alone. With 1 entry each is asked about
 * alone from the start. The duty's estimate follows from both.
 */
define('WS_KEEPER_NEWS_CHECK_ENTRIES', 10);
define('WS_KEEPER_NEWS_CHECK_TEXT', 3800);

/** What a question is counted with in the estimate, asked and answered together (site-keeper-check-whole-page.md): one of several entries, which seldom holds more than their facts do. */
define('WS_KEEPER_NEWS_CHECK_COST', 7500);

/**
 * How many questions an address is counted with in the duty's estimate: its
 * entries, or as much text as a run is given of one address. Pure.
 *
 * @param int $entries of one question
 * @param int $text    characters of one question
 * @return int
 */
function ws_keeper_news_check_questions($entries = WS_KEEPER_NEWS_CHECK_ENTRIES, $text = WS_KEEPER_NEWS_CHECK_TEXT)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_answer_shapes.php');

    return (int) max(ceil(WS_KEEPER_SOURCE_ITEMS / $entries), ceil(WS_AI_ANSWER_ROOM / $text));
}

/**
 * The facts of a source's matters as a sheet of the research pass. An entry's
 * number stands in the place of the address, so that no order in one entry
 * reaches another by its host. Pure.
 *
 * @param array[]  $items ws_keeper_source_checked()['items']
 * @param string[] $texts ws_keeper_news_checked()
 * @return array[] each fact with url (the entry's key), item and at (its places), and shown (ws_keeper_check_with())
 */
function ws_keeper_news_check_sheet($items, $texts)
{
    $sheet = array();
    $shown = array();

    foreach ($items as $item => $one) {
        $shown += array('#' . $one['part'] => isset($texts[$one['part']]) ? ws_keeper_check_shown(array($texts[$one['part']])) : null);

        foreach ($one['facts'] as $at => $fact) {
            $sheet[] = array('url' => '#' . $one['part'], 'item' => $item, 'at' => $at) + $fact;
        }
    }

    return ws_keeper_check_with($sheet, $shown);
}

/**
 * The entries each question is about, in their order. Pure.
 *
 * @param array[] $sheet   ws_keeper_news_check_sheet()
 * @param int     $entries of one question
 * @param int     $text    characters of one question
 * @return array[] keys of entries
 */
function ws_keeper_news_check_groups($sheet, $entries = WS_KEEPER_NEWS_CHECK_ENTRIES, $text = WS_KEEPER_NEWS_CHECK_TEXT)
{
    $groups = array();
    $length = 0;

    foreach (array_values(array_unique(array_column($sheet, 'url'))) as $key) {
        $asked = ws_keeper_research_check_messages(ws_keeper_research_check_page($sheet, $key));
        // One that cannot be asked about is no part of another's question.
        $own = $asked ? mb_strlen($asked[1]['content']) : $text + 1;
        $last = count($groups) - 1;

        if (($last < 0) || (count($groups[$last]) >= $entries) || ($length + $own > $text)) {
            $groups[] = array($key);
            $length = $own;
        } else {
            $groups[$last][] = $key;
            $length += $own;
        }
    }

    return $groups;
}

/**
 * The letters of an entry asked about twice: a sentence its own answer finds
 * nothing in keeps the letter that made it no evidence in the first. An entry
 * the first found an order in is not asked about again. Pure.
 *
 * @param string $own   ws_keeper_research_check_whom(), asked about alone
 * @param string $first the same sentences, asked about beside other entries; '' for none
 * @return string[] to: the letters that count; joint: those of them the first answer alone gave, - for the others
 */
function ws_keeper_news_check_stricter($own, $first)
{
    $joint = str_repeat('-', strlen($own));

    for ($at = 0; $at < min(strlen($own), strlen($first)); $at++) {
        if ((strpos(WS_KEEPER_RESEARCH_CHECK_EVIDENCE, $own[$at]) !== false) && (strpos(WS_KEEPER_RESEARCH_CHECK_NONE, $first[$at]) !== false)) {
            $own[$at] = $joint[$at] = $first[$at];
        }
    }

    return array('to' => $own, 'joint' => $joint);
}

/**
 * Asks about every entry. Several stand in one question; where it finds an
 * order, or does not answer for each of their sentences, the entries it found
 * none in are asked about one by one, and the stricter answer counts
 * (ws_keeper_news_check_stricter()). A long entry is asked about in parts. One
 * with a part that is not answered for twice, or that there is no room to ask
 * about, stays unjudged.
 *
 * @param array[]  $sheet ws_keeper_news_check_sheet()
 * @param callable $ask   given messages, answers as pg_ai_chat()
 * @param callable $may   may one more question be asked?
 * @param array    $short out: the keys of the entries there was no room to ask about to their end
 * @return array key => ws_keeper_research_check_answer() with joint, the letters the question of several gave, and together for an entry only that one judged; empty for an entry it did not judge
 */
function ws_keeper_news_check_judged($sheet, $ask, $may, &$short = array())
{
    $judged = array();
    $short = array();
    $asked = function ($pages) use ($ask) {
        $messages = ws_keeper_research_check_asked($pages);
        $reply = $messages ? $ask($messages) : array('ok' => false);

        return empty($reply['ok']) ? array_fill(0, count($pages), null) : ws_keeper_research_check_answers($pages, array('json' => array('choices' => array(
            array('message' => array('content' => (string) $reply['text']), 'finish_reason' => empty($reply['cut']) ? 'stop' : 'length')))));
    };

    foreach (ws_keeper_news_check_groups($sheet) as $keys) {
        $pages = array_map(function ($key) use ($sheet) {
            return ws_keeper_research_check_page($sheet, $key);
        }, $keys);
        $said = ((count($keys) > 1) && $may()) ? $asked($pages) : array_fill(0, count($keys), null);
        $letters = implode('', array_column(array_filter($said), 'to'));
        $done = !in_array(null, $said, true) && (strcspn($letters, 'w-') === strlen($letters));

        foreach ($keys as $at => $key) {
            $first = $said[$at]['to'] ?? '';

            if ($done || (strpos($first, 'w') !== false)) {
                $judged[$key] = array('joint' => $first, 'together' => true) + $said[$at];
                continue;
            }

            $own = ws_keeper_check_alone($pages[$at], function ($part) use ($asked) {
                return $asked(array($part))[0];
            }, $may, $cut);
            $short = $cut ? array_merge($short, array($key)) : $short;
            $judged[$key] = $own ? ws_keeper_news_check_stricter($own['to'], $first) + $own : array();
        }
    }

    return $judged;
}

/**
 * The matters a run may be given of those the reader found. One with an order
 * to the writer gives nothing, nor does another at its address; a fact that
 * rests on a sentence that is no evidence goes alone. A title is the reader's
 * own words over the whole entry, so an entry with such a sentence has none.
 *
 * @param array[]  $items ws_keeper_source_checked()['items']
 * @param string[] $texts what the reader was shown: an entry's number => its text
 * @param string   $own   a feed's own address, where many entries may stand and none speaks for the others; '' for a page
 * @param callable $ask   ws_keeper_news_check_judged()
 * @param callable $may   the same
 * @param array[]  $together out: the entries a question of several alone judged, by their number: url, facts (all it was asked about with), joint (ws_keeper_news_alone_keep())
 * @return array items, dropped (address => order | unjudged | no_room), left (ws_keeper_research_check_left(), each with asked: together | alone, the question that found it), orders (other addresses nothing is taken of)
 */
function ws_keeper_news_checked($items, $texts, $own, $ask, $may, &$together = array())
{
    $together = array();

    if (!$items) {
        return array('items' => array(), 'dropped' => array(), 'left' => array(), 'orders' => array());
    }

    $sheet = ws_keeper_news_check_sheet($items, $texts);
    $urls = array();

    foreach ($items as $item) {
        $urls['#' . $item['part']] = $item['url'];
    }

    $judged = ws_keeper_news_check_judged($sheet, $ask, $may, $short);

    foreach ($items as $item) {
        $key = '#' . $item['part'];

        if (!empty($judged[$key]['together'])) {
            $together[$item['part']] = array('url' => $item['url'], 'facts' => ws_keeper_research_check_page($sheet, $key), 'joint' => $judged[$key]['joint']);
        }
    }

    $kept = ws_keeper_research_check_kept($sheet, $judged) ?? array('sheet' => array(), 'dropped' => array_fill_keys(array_keys($urls), 'unjudged'), 'left' => array());
    $orders = array_values(array_diff(array_unique(array_intersect_key($urls, array_flip(array_keys($kept['dropped'], 'order', true)))), array($own)));
    $told = array_flip(array_column($kept['left'], 'url'));
    $joint = ws_keeper_research_check_said($sheet, array_map(function ($answer) {
        return array('to' => $answer['joint'] ?? '');
    }, $judged), 'w' . WS_KEEPER_RESEARCH_CHECK_NONE);
    $out = array('items' => array(), 'dropped' => array(), 'left' => array(), 'orders' => $orders);

    foreach ($kept['dropped'] as $key => $why) {
        $out['dropped'] += array($urls[$key] => (($why === 'unjudged') && in_array($key, $short, true)) ? 'no_room' : $why);
    }

    foreach ($kept['left'] as $one) {
        $out['left'][] = array('url' => $urls[$one['url']]) + $one + array('asked' => in_array($one['said'], $joint, true) ? 'together' : 'alone');
    }

    foreach ($items as $at => $item) {
        $facts = array();

        // With the titles that passed alone.
        foreach ($kept['sheet'] as $fact) {
            if ($fact['item'] === $at) {
                $facts[] = array_diff_key($item['facts'][$fact['at']], array('title' => 0)) + array_intersect_key($fact, array('title' => 0));
            }
        }

        $item['facts'] = $facts;

        if ($item['facts'] && !in_array($item['url'], $orders, true)) {
            $out['items'][] = (isset($told['#' . $item['part']]) ? array('title' => '') : array()) + $item;
        }
    }

    return $out;
}

/**
 * May a run ask one more question? Only while its turn is young enough for
 * the sources it may still read in it, as a turn that lasts longer than
 * WS_AI_STALE is given up; and while what is left of its tokens, and of the
 * keeper's day, still lets it finish: a run that is cut has read nothing, and
 * the next one would come to the same entries again.
 *
 * @param array $job ws_assist_jobs row
 * @return callable
 */
function ws_keeper_news_check_may($job)
{
    return function () use ($job) {
        $began = (int) db_value("SELECT GREATEST(sent_at, claimed_at) FROM ws_ai_requests WHERE assist_job_id = '" . (int) $job['id'] . "' AND status = 'running' ORDER BY id DESC LIMIT 1");

        return ws_keeper_news_check_room(($began > 0) ? time() - $began : 0, ws_keeper_run_left($job, time()));
    };
}

/**
 * The same by its figures. Pure.
 *
 * @param int $seconds the turn's age
 * @param int $tokens  left to the run
 * @return bool
 */
function ws_keeper_news_check_room($seconds, $tokens)
{
    // The other sources of a run may be read in the same turn, each by a call.
    $others = (int) (WS_KEEPER_SOURCE_RUN / WS_KEEPER_SOURCE_LEAST) - 1;

    return ($seconds + WS_KEEPER_SOURCE_TIME <= WS_AI_STALE - $others * WS_KEEPER_SOURCE_TIME) && ($tokens >= WS_KEEPER_RESEARCH_CHECK_COST + WS_KEEPER_DUTY_TOKENS);
}
