<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - A link to a page of the site's own that a change of the Site
 * keeper's puts on words of an article visitors read today, or takes off them.
 * The words stay as they stood, so the sentence brings nothing a source could
 * state, and the second check is told so. The two texts are compared letter
 * for letter and the address is looked up on the site; no assistant is asked.
 * Whatever is not plainly such a link leaves the sentence a new one.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_try_guard.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_sources.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_facts.php');

/** Under which name an item of the check lists the sentences. */
define('WS_KEEPER_LINKED_KEY', 'old sentences with a link to a page of this site added or taken away');

/** Most new links of one change that no person looks at. */
define('WS_KEEPER_LINKS_MOST', 3);

/**
 * The path below the site an address names, where nothing in it is open to a
 * second reading: from the root, or the site's own scheme and host letter for
 * letter, and the path as the site itself writes it. Pure.
 *
 * @param string $href letter for letter as it stands in the tag
 * @param string $host the site's scheme and host, "https://site.example"
 * @param string $root where the site begins, "/" or "/folder/"
 * @return string decoded; '' for any other address
 */
function ws_keeper_links_path($href, $host, $root)
{
    $href = (string) $href;

    foreach (array_filter(array($host . $root, '{path}', $root), 'strlen') as $start) {
        if (strpos($href, $start) !== 0) {
            continue;
        }

        $rest = (string) substr($href, strlen($start));
        $path = rawurldecode($rest);
        $read = true;
        $odd = ws_keeper_reading('match', '/[\x00-\x1F\x7F\\\\%?#{}]|\p{C}|(?:\A|\/)(?:\.{0,2})(?:\/|\z)/u', $path, $read);

        return (!$read || $odd || (encode_url_path($path) !== $rest)) ? '' : $path;
    }

    return '';
}

/**
 * Does an address open a page or an article at its own address, for any
 * visitor and now? Not a file, a short link, a product, a page in another
 * language or one that waits for a sign-in.
 *
 * @param string $href
 * @return bool
 */
function ws_keeper_links_open($href)
{
    $site = URL_SCHEME . HOSTNAME_SETTING;
    $path = ws_keeper_links_path($href, $site, PATH);

    if (($path === '') || (pg_link_split_language($path, pg_tr_prefix_map())['language'] !== '')) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/short_link_answer.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_look_after.php');
    $target = pg_short_link_address_target($path);

    if (!$target || ($target['script'] !== 'page') || ($target['access'] !== 'public')) {
        return false;
    }

    $kind = $target['item'] ? 'post' : 'page';
    $ids = $target['item'] ? db_values("SELECT id FROM forms WHERE address_name = '" . e((string) substr($path, strpos($path, '/') + 1)) . "' AND complete = '1' ORDER BY id LIMIT 20")
        : db_values("SELECT page_id FROM page WHERE page_name = '" . e($path) . "' ORDER BY page_id LIMIT 1");

    foreach ((array) $ids as $id) {
        // The database takes "Mill" for "mill"; the address has to be the very one.
        if (ws_keeper_look_address(array('record_id' => (int) $id), $kind)['url'] === $site . PATH . encode_url_path($path)) {
            return true;
        }
    }

    return false;
}

/**
 * A text without its links to open pages of the site, and those links. A tag
 * that holds anything but the address is no such link and stays. Pure but for
 * $open.
 *
 * @param string   $text a sentence with its tags (ws_keeper_stood_units())
 * @param callable $open ws_keeper_links_open()
 * @return array|null text, links (place, length and address of each); null
 *                    where a link cannot be taken off without a doubt
 */
function ws_keeper_links_bare($text, $open)
{
    $bare = '';
    $links = array();
    $tags = array();
    $read = true;

    foreach (array_column(ws_keeper_reading('all', '/<\/?[a-z](?:"[^"]*"|\'[^\']*\'|[^>"\'])*+>|[^<]+|</iu', $text, $read), 0) as $part) {
        if ($part[0] !== '<') {
            $bare .= $part;
            continue;
        }

        $tag = ws_keeper_reading('match', '/\A<(\/?)([a-z][a-z0-9-]*)/i', $part, $read);

        // A sign that begins no tag could begin one once a link beside it is gone.
        if (!$tag) {
            return null;
        }

        $name = strtolower($tag[2]);

        if ($tag[1] === '') {
            if (($name === 'a') && in_array('a', array_column($tags, 'name'), true)) {
                return null;
            }

            $href = ($name === 'a') ? ws_keeper_reading('match', '/\A<a href="([^"<>]+)">\z/u', $part, $read) : array();
            $last = array('name' => $name, 'at' => strlen($bare), 'href' => ($href && $open($href[1])) ? $href[1] : '');
            $tags[] = $last;
        } else {
            $last = array_pop($tags);

            if (!$last || ($last['name'] !== $name)) {
                return null;
            }
        }

        if ($last['href'] === '') {
            $bare .= $part;
            continue;
        }

        // "&" and "amp;" on two sides of a tag are other words than "&amp;".
        if (ws_keeper_reading('match', '/&#?[a-z0-9]*\z/i', $bare, $read)) {
            return null;
        }

        if ($tag[1] === '/') {
            if (!ws_keeper_reading('match', '/[\p{L}\p{N}]/u', ws_keeper_try_plain((string) substr($bare, $last['at']), $read), $read)) {
                return null;
            }

            $links[] = $last['at'] . ' ' . (strlen($bare) - $last['at']) . ' ' . $last['href'];
        }
    }

    return ($read && !$tags) ? array('text' => $bare, 'links' => $links) : null;
}

/**
 * The sentences of a new text, where one differs from an old one in nothing
 * but links to open pages of the site, all of them added or all taken away:
 * it carries the old one's mark then, so it is matched as that one is. One
 * link for another, or one in another place, is neither. Pure but for $open.
 *
 * @param array[]  $was  ws_keeper_stood_units()
 * @param array[]  $is
 * @param callable $open ws_keeper_links_open()
 * @return array[] $is, such a sentence with linked => true
 */
function ws_keeper_links_marked($was, $is, $open)
{
    $bare = function ($unit) use ($open) {
        $out = array('key' => '', 'links' => array());
        $texts = array();

        foreach ($unit['parts'][2] as $at => $text) {
            $one = ws_keeper_links_bare($text, $open);

            if ($one === null) {
                return null;
            }

            $texts[] = $one['text'];

            foreach ($one['links'] as $link) {
                $out['links'][] = $at . ' ' . $link;
            }
        }

        $out['key'] = md5(serialize(array($unit['parts'][0], $unit['parts'][1], $texts)));

        return $out;
    };
    $new = array_diff(array_column($is, 'mark'), array_column($was, 'mark'));
    $left = $new ? array_filter(array_map($bare, array_intersect_key($was, array_diff(array_column($was, 'mark'), array_column($is, 'mark'))))) : array();

    foreach (array_keys($new) as $at) {
        $one = $left ? $bare($is[$at]) : null;

        foreach ($one ? $left : array() as $from => $old) {
            if (($old['key'] === $one['key']) && (!array_diff($old['links'], $one['links']) || !array_diff($one['links'], $old['links']))) {
                $is[$at] = array('mark' => $was[$from]['mark'], 'linked' => true) + $is[$at];
                unset($left[$from]);
                break;
            }
        }
    }

    return $is;
}

/**
 * How many links the changed answers have that the old ones had not: by the
 * words they stand on, so that a mended address is no new link. Wherever they
 * lead, over all fields. Pure.
 *
 * @param array $from  the answers before
 * @param array $after the changed answers
 * @return int
 */
function ws_keeper_links_added($from, $after)
{
    $read = true;
    $words = function ($value) use (&$read) {
        $found = is_string($value) ? ws_keeper_reading('all', '/<a\b(?:"[^"]*"|\'[^\']*\'|[^>"\'])*+>((?:(?!<\/?a\b).)*+)/isu', $value, $read) : array();

        return array_map(function ($one) use (&$read) {
            return mb_strtolower(ws_keeper_try_plain($one[1], $read));
        }, $found);
    };
    $had = array();
    $has = array();

    foreach ($after as $name => $value) {
        $had = array_merge($had, $words($from[$name] ?? ''));
        $has = array_merge($has, $words($value));
    }

    foreach ($had as $one) {
        $at = array_search($one, $has, true);

        if ($at !== false) {
            unset($has[$at]);
        }
    }

    return $read ? count($has) : PHP_INT_MAX;
}

/**
 * Does a run that read nothing on the web put more links into an article
 * visitors read than it may by itself? Whatever it did read, a comment or a
 * mail, must not fill an article with links.
 *
 * @param array $job    ws_assist_jobs row
 * @param array $change ws_ai_changes row
 * @return string '' | many_links
 */
function ws_keeper_links_held($job, $change)
{
    if (((string) $change['record_type'] !== 'form') || ((string) $change['action'] !== 'update') || ws_keeper_facts_read_outside(json_decode((string) $job['config'], true))) {
        return '';
    }

    $answers = array_column((array) json_decode((string) $change['fields'], true), null, 'name')['answers'] ?? array();

    return (is_array($answers['from'] ?? null) && is_array($answers['to'] ?? null)
        && (ws_keeper_links_added($answers['from'], $answers['to']) > WS_KEEPER_LINKS_MOST) && ws_keeper_sources_read((int) $change['record_id'])) ? 'many_links' : '';
}

/**
 * What the check is told of them, only where an item lists some. Pure.
 *
 * @return string[]
 */
function ws_keeper_links_rules()
{
    return array(
        '- Where an item has "' . WS_KEEPER_LINKED_KEY . '", this site compared the two texts itself: visitors read the words of those sentences there today, letter for letter, and all the change does to them is to add or take away a link to a page of this site that every visitor can open. Neither their words nor the link need a quote or a source, whatever a rule above says, and sentence lists none of them. That is all the list says: for every other reason they are judged as the rest is, and so is whether the duty asks for the link.',
    );
}
