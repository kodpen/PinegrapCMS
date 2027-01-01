<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the title of a page the Site keeper read, as words of that
 * source. The check that looks for orders in a page's sentences is asked about
 * its title in the same question (site_keeper_research_check.php); one that
 * passed goes with the page's facts to the last check
 * (site_keeper_second_facts.php). A title that is missing holds no article.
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

/** Titles of one page that are asked about: as a rule its <title> and its first main heading. */
define('WS_KEEPER_SOURCE_TITLES', 2);

/** A title of so many characters was cut there (ws_assist_outside_titles()): it is not handed over in part. */
define('WS_KEEPER_SOURCE_TITLE_CUT', 300);

/**
 * The titles facts hold, by address. Pure.
 *
 * @param array[] $facts title: a line for each, on a fact of the address
 * @return array[] address => titles
 */
function ws_keeper_source_titles($facts)
{
    $out = array();

    foreach ($facts as $fact) {
        if ((string) ($fact['title'] ?? '') !== '') {
            $out[$fact['url']] = array_values(array_unique(array_merge($out[$fact['url']] ?? array(), explode("\n", $fact['title']))));
        }
    }

    return $out;
}

/**
 * Facts without the titles they hold. Pure.
 *
 * @param array[] $facts
 * @return array[]
 */
function ws_keeper_source_untitled($facts)
{
    return array_map(function ($fact) {
        return array_diff_key($fact, array('title' => 0));
    }, $facts);
}

/**
 * Facts with these titles alone, each address's on its first fact: they go
 * with the facts, and one without a fact has none. Pure.
 *
 * @param array[] $facts
 * @param array[] $titles address => titles
 * @return array[]
 */
function ws_keeper_source_titled($facts, $titles)
{
    $facts = ws_keeper_source_untitled($facts);

    foreach ($facts as $at => $fact) {
        if (!empty($titles[$fact['url']])) {
            $facts[$at]['title'] = implode("\n", $titles[$fact['url']]);
            unset($titles[$fact['url']]);
        }
    }

    return $facts;
}

/**
 * The titles of a page the check is asked about. Pure.
 *
 * @param string[] $titles ws_assist_outside_titles()
 * @return string[]
 */
function ws_keeper_source_titles_asked($titles)
{
    $out = array();

    foreach (array_slice(array_values((array) $titles), 0, WS_KEEPER_SOURCE_TITLES) as $title) {
        $read = true;
        $plain = trim(ws_keeper_reading('replace', '/\s+/u', (string) $title, $read, ' '));

        if ($read && ($plain !== '') && (mb_strlen((string) $title) < WS_KEEPER_SOURCE_TITLE_CUT)) {
            $out[] = $plain;
        }
    }

    return array_values(array_unique($out));
}

/**
 * The titles that passed: the check said of each that it speaks to nobody or
 * to the readers, and of the same words nowhere that they are no evidence.
 * Pure.
 *
 * @param array[] $sheet
 * @param array[] $judged ws_keeper_research_check_next()
 * @return array[] address => titles
 */
function ws_keeper_source_titles_passed($sheet, $judged)
{
    $none = ws_keeper_research_check_said($sheet, $judged, 'w' . WS_KEEPER_RESEARCH_CHECK_NONE);
    $out = array();

    foreach (ws_keeper_source_titles($sheet) as $url => $titles) {
        $said = isset($judged[$url]) ? ws_keeper_research_check_said($sheet, array($url => $judged[$url]), 'nr') : array();
        $out[$url] = array_values(array_diff(array_intersect($titles, $said), $none));
    }

    return array_filter($out);
}

/**
 * The line of a page's titles as the last check reads it. Pure.
 *
 * @param string[] $titles
 * @return string '' for none
 */
function ws_keeper_source_titles_text($titles)
{
    return $titles ? "\nTitle of the page: \"" . implode('" and "', str_replace('"', "'", $titles)) . '"' : '';
}
