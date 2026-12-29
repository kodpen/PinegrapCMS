<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a feed (RSS, RDF or Atom) as the Site keeper follows it: each
 * entry's title, address, time and short text. The text of a feed comes from
 * ws_assist_outside_fetch() and may be cut at its limit, so it is no whole
 * XML document: entries are taken one by one and the last, half one is left
 * out. No XML parser reads it, so an entity a feed defines opens nothing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Entries read of a feed, and the most characters of an entry's title and text. */
define('WS_KEEPER_FEED_ENTRIES', 100);
define('WS_KEEPER_FEED_TITLE', 300);
define('WS_KEEPER_FEED_TEXT', 1000);

/**
 * The entries of a feed in the order it gives them. Pure.
 *
 * @param string $text the body, as ws_assist_outside_fetch() gives it
 * @param int    $from how many of them are passed over
 * @param int    $most how many are read
 * @return array[]|null id, title, url ('' for none), at (unix, 0 for none), text; null for no feed
 */
function ws_keeper_feed_entries($text, $from = 0, $most = WS_KEEPER_FEED_ENTRIES)
{
    $text = (string) $text;

    if (!preg_match('/^\s*(?:<\?xml\b[^>]*>\s*|<!--.*?-->\s*|<\?[^>]*>\s*|<!DOCTYPE\b[^\[>]*(?:\[.*?\]\s*)?>\s*)*<(?:rss|feed|rdf:RDF)[\s>]/is', $text)) {
        return null;
    }

    $found = array();
    preg_match_all('#<(item|entry)(?:\s[^>]*)?>(.*?)</\1\s*>#is', $text, $found, PREG_SET_ORDER);
    $out = array();

    foreach (array_slice((array) $found, $from, $most) as $one) {
        // An entry taken over from another feed names that feed inside.
        $entry = (string) preg_replace('#<source(?:\s[^>]*)?>.*?</source\s*>#is', '', $one[2]);
        $first = function ($names) use ($entry) {
            foreach ($names as $name) {
                $value = ws_keeper_feed_text(preg_match('#<' . $name . '(?:\s[^>]*)?(?<!/)>(.*?)</' . $name . '\s*>#is', $entry, $match) ? $match[1] : '');

                if ($value !== '') {
                    return $value;
                }
            }

            return '';
        };
        $title = $first(array('title'));
        $url = ws_keeper_feed_link($entry, $first(array('link')));
        $id = mb_substr($first(array('guid', 'id')), 0, 500) ?: (($url !== '') ? $url : $title);

        if ($id !== '') {
            $out[] = array(
                'id'    => $id,
                'title' => mb_substr($title, 0, WS_KEEPER_FEED_TITLE),
                'url'   => $url,
                'at'    => ws_keeper_feed_time($first(array('pubDate', 'published', 'dc:date', 'updated'))),
                'text'  => rtrim(mb_substr($first(array('description', 'summary', 'content:encoded', 'content')), 0, WS_KEEPER_FEED_TEXT)),
            );
        }
    }

    return $out;
}

/**
 * What an element holds, as plain text on one line: its CDATA as it stands,
 * else its characters read, then the HTML in it as a page's text. Pure.
 *
 * @param string $inner
 * @return string
 */
function ws_keeper_feed_text($inner)
{
    $html = '';

    foreach ((array) preg_split('/(<!\[CDATA\[.*?\]\]>)/s', (string) $inner, -1, PREG_SPLIT_DELIM_CAPTURE) as $part) {
        $html .= (strncmp($part, '<![CDATA[', 9) === 0) ? substr($part, 9, -3) : html_entity_decode($part, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    return trim((string) preg_replace('/\s+/u', ' ', ws_assist_outside_page_text($html, 'text/html; charset=utf-8')));
}

/**
 * An entry's address: Atom's link of the page itself, else what RSS writes
 * in its link. Only a web address is one. Pure.
 *
 * @param string $entry
 * @param string $written the text of the entry's link element
 * @return string
 */
function ws_keeper_feed_link($entry, $written)
{
    preg_match_all('/<link\s([^>]*)>/i', $entry, $links);

    foreach ((array) $links[1] as $attributes) {
        $rel = preg_match('/\brel\s*=\s*["\']([^"\']*)["\']/i', $attributes, $match) ? strtolower($match[1]) : 'alternate';

        if (($rel === 'alternate') && preg_match('/\bhref\s*=\s*(["\'])(.*?)\1/is', $attributes, $match)) {
            $written = html_entity_decode(trim($match[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            break;
        }
    }

    return preg_match('#^https?://#i', (string) $written) ? ws_assist_outside_address($written) : '';
}

/**
 * A feed's time, 0 for one that names no year: "tomorrow" would be counted
 * from the reader's clock. Pure.
 *
 * @param string $written
 * @return int unix time
 */
function ws_keeper_feed_time($written)
{
    $written = (string) $written;

    if ((strlen($written) > 60) || !preg_match('/^(?:[a-z]{3,9},?\s+)?(?:\d{4}-\d{2}-\d{2}|\d{1,2}\s+[a-z]{3,9}\s+\d{4})(?!\d)/i', $written)) {
        return 0;
    }

    return max(0, (int) strtotime($written));
}
