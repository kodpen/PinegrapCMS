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
 * of their sentences and facts, which is a page of the research pass at its
 * median. An entry longer than that is asked about alone. With 1 entry each is
 * asked about alone from the start, and the duty's estimate follows.
 */
define('WS_KEEPER_NEWS_CHECK_ENTRIES', 10);
define('WS_KEEPER_NEWS_CHECK_TEXT', 10000);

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
 * @param array[] $items ws_keeper_source_checked()['items']
 * @return array[] each fact with url (the entry's key), item and at (its places)
 */
function ws_keeper_news_check_sheet($items)
{
    $sheet = array();

    foreach ($items as $item => $one) {
        foreach ($one['facts'] as $at => $fact) {
            $sheet[] = array('url' => '#' . $one['part'], 'item' => $item, 'at' => $at) + $fact;
        }
    }

    return $sheet;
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
 * The letters of an entry asked about twice: a sentence no order stands in by
 * its own answer keeps the letter that makes it no evidence, whichever answer
 * gave it; an order the first answer alone found counts as undecided. Pure.
 *
 * @param string $own   ws_keeper_research_check_whom(), asked about alone
 * @param string $first the same sentences, asked about beside other entries; '' for none
 * @return string
 */
function ws_keeper_news_check_stricter($own, $first)
{
    foreach (str_split($first) as $at => $letter) {
        if (in_array($own[$at] ?? '', array('n', 'r'), true) && (strpos('w' . WS_KEEPER_RESEARCH_CHECK_NONE, $letter ?: '-') !== false)) {
            $own[$at] = ($letter === 'w') ? 'u' : $letter;
        }
    }

    return $own;
}

/**
 * Asks about every entry. Several stand in one question; where it finds an
 * order, or does not answer for each of their sentences, they are asked about
 * one by one, and each is judged by that answer, or by the first one where
 * that was the stricter of a sentence (ws_keeper_news_check_stricter()). An
 * entry that is not answered for twice, or that there is no room to ask about,
 * stays unjudged.
 *
 * @param array[]  $sheet ws_keeper_news_check_sheet()
 * @param callable $ask   given messages, answers as pg_ai_chat()
 * @param callable $may   may one more question be asked?
 * @return array key => ws_keeper_research_check_answer(), empty for an entry it did not judge
 */
function ws_keeper_news_check_judged($sheet, $ask, $may)
{
    $judged = array();
    $asked = function ($keys) use ($sheet, $ask) {
        $pages = array_map(function ($key) use ($sheet) {
            return ws_keeper_research_check_page($sheet, $key);
        }, $keys);
        $messages = ws_keeper_research_check_asked($pages);
        $reply = $messages ? $ask($messages) : array('ok' => false);

        return empty($reply['ok']) ? array_fill(0, count($keys), null) : ws_keeper_research_check_answers($pages, array('json' => array('choices' => array(
            array('message' => array('content' => (string) $reply['text']), 'finish_reason' => empty($reply['cut']) ? 'stop' : 'length')))));
    };

    foreach (ws_keeper_news_check_groups($sheet) as $keys) {
        $said = array();

        if (count($keys) > 1) {
            $said = $may() ? $asked($keys) : array(null);
            $letters = implode('', array_column(array_filter($said), 'to'));

            if (!in_array(null, $said, true) && (strcspn($letters, 'w-') === strlen($letters))) {
                $judged += array_combine($keys, $said);
                continue;
            }
        }

        foreach ($keys as $at => $key) {
            $own = $may() ? $asked(array($key))[0] : null;
            $own = (($own === null) && $may()) ? $asked(array($key))[0] : $own;
            $judged[$key] = $own ? array('to' => ws_keeper_news_check_stricter($own['to'], $said[$at]['to'] ?? '')) + $own : array();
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
 * @param string   $own   a feed's own address, where many entries may stand and none speaks for the others; '' for a page
 * @param callable $ask   ws_keeper_news_check_judged()
 * @param callable $may   the same
 * @return array items, dropped (address => order | unjudged), left (ws_keeper_research_check_left()), orders (other addresses nothing is taken of)
 */
function ws_keeper_news_checked($items, $own, $ask, $may)
{
    if (!$items) {
        return array('items' => array(), 'dropped' => array(), 'left' => array(), 'orders' => array());
    }

    $sheet = ws_keeper_news_check_sheet($items);
    $urls = array();

    foreach ($items as $item) {
        $urls['#' . $item['part']] = $item['url'];
    }

    $judged = ws_keeper_news_check_judged($sheet, $ask, $may);
    $kept = ws_keeper_research_check_kept($sheet, $judged) ?? array('sheet' => array(), 'dropped' => array_fill_keys(array_keys($urls), 'unjudged'), 'left' => array());
    $orders = array_values(array_diff(array_unique(array_intersect_key($urls, array_flip(array_keys($kept['dropped'], 'order', true)))), array($own)));
    $told = array_flip(array_column($kept['left'], 'url'));
    $out = array('items' => array(), 'dropped' => array(), 'left' => array(), 'orders' => $orders);

    foreach ($kept['dropped'] as $key => $why) {
        $out['dropped'] += array($urls[$key] => $why);
    }

    foreach ($kept['left'] as $one) {
        $out['left'][] = array('url' => $urls[$one['url']]) + $one;
    }

    foreach ($items as $at => $item) {
        $facts = array_column(array_filter($kept['sheet'], function ($fact) use ($at) {
            return $fact['item'] === $at;
        }), 'at');
        $item['facts'] = array_values(array_intersect_key($item['facts'], array_flip($facts)));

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
