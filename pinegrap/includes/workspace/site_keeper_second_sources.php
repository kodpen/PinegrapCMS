<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - The source addresses that stand in an article visitors read
 * today, where a change of the Site keeper's writes its text: which of them
 * the new text keeps, so that the second check asks for no reading of them,
 * and which it takes away, so that the change waits for a person. Two lists
 * are compared letter for letter; no assistant is asked.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_proof.php');

/** Under which name an item of the check lists them. */
define('WS_KEEPER_SOURCES_KEY', 'source addresses that stood on the site before');

/** Most of them in one field of a change; the ones past it count as new. */
define('WS_KEEPER_SOURCES_MOST', 50);

/**
 * The part of a text its sources stand in: from the first line that begins
 * with the heading word and ends there or goes on with a colon. Where there is
 * none, ws_keeper_sources_part(). Pure.
 *
 * @param string $text
 * @param bool   $read   ws_keeper_reading()
 * @param bool   $headed is set: is there such a line?
 * @return string
 */
function ws_keeper_sources_end($text, &$read, &$headed = false)
{
    $head = ws_keeper_reading('match', '/(?:\A|[\r\n>])(?:[^\S\r\n]|&nbsp;)*+(' . WS_KEEPER_SOURCES_WORDS . ')(?:[^\S\r\n]|&nbsp;|<\/?(?:strong|b|em|i|u|span)\b[^>]*+>)*+(?:[:：<\r\n]|\z)/iu', $text, $read, PREG_OFFSET_CAPTURE);
    $headed = (bool) $head;

    return $headed ? substr($text, (int) $head[1][1]) : ws_keeper_sources_part($text, $read);
}

/**
 * The addresses a reader of a text gets to: of a link where it leads, not what
 * it is called, and those written out. None of a comment or of another
 * attribute. Pure.
 *
 * @param string $text
 * @param bool   $read ws_keeper_reading()
 * @return string[] letter for letter, entities read
 */
function ws_keeper_sources_links($text, &$read)
{
    $out = array();
    $inside = false;

    foreach (array_column(ws_keeper_reading('all', '/<!--.*?-->|<\/?[a-z](?:"[^"]*"|\'[^\']*\'|[^>"\'])*+>|[^<]+|</isu', $text, $read), 0) as $part) {
        if ($part[0] !== '<') {
            $out = array_merge($out, $inside ? array() : ws_keeper_links_in($part, $whole));
            $read = $read && ($inside || $whole);
        } elseif (ws_keeper_reading('match', '/\A<\/a\b/i', $part, $read)) {
            $inside = false;
        } elseif (ws_keeper_reading('match', '/\A<a\s/i', $part, $read)) {
            $href = ws_keeper_reading('match', '/\shref\s*+=\s*+(?:"([^"]*+)"|\'([^\']*+)\'|([^\s"\'>]++))/iu', $part, $read);
            $href = $href ? trim(html_entity_decode((string) end($href), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
            $inside = ($href !== '');
            $out = $inside ? array_merge($out, array($href)) : $out;
        }
    }

    return array_values(array_unique($out));
}

/**
 * The source addresses of a text, those outside the site. Pure.
 *
 * @param mixed $text
 * @param bool  $all    anywhere in it, not in the part of its sources alone
 * @param bool  $headed ws_keeper_sources_end()
 * @return string[]|null null where they cannot be read
 */
function ws_keeper_sources_list($text, $all = false, &$headed = false)
{
    $read = is_string($text);
    $part = $read ? ws_keeper_sources_end($text, $read, $headed) : '';
    $links = $read ? ws_keeper_sources_links($all ? $text : $part, $read) : array();

    return $read ? array_values(array_filter($links, 'ws_keeper_sources_outside')) : null;
}

/** Does an address lead out of the site? Pure but for the site's own host. */
function ws_keeper_sources_outside($link)
{
    return ws_keeper_link_read($link)[1]['result'] !== null;
}

/**
 * What became of the source addresses of a text in the one that takes its
 * place. Letter for letter the same is the same address, nothing else. Pure.
 *
 * @param string $was
 * @param mixed  $is
 * @return array kept, gone (string[]; an empty one where a list cannot be read)
 */
function ws_keeper_sources_compared($was, $is)
{
    $old = ws_keeper_sources_list($was, false, $headed);

    if ($old === array()) {
        return array('kept' => array(), 'gone' => array());
    }

    // Without a heading nothing says where they would have to stand.
    $new = ($old === null) ? null : ws_keeper_sources_list($is, !$headed);

    return ($new === null) ? array('kept' => array(), 'gone' => array('')) : array('kept' => array_values(array_intersect($old, $new)), 'gone' => array_values(array_diff($old, $new)));
}

/**
 * The source addresses a change of an article's answers keeps, or those it
 * takes away. Pure.
 *
 * @param mixed  $from  the answers before
 * @param mixed  $after the changed answers
 * @param string $which kept | gone
 * @return array field => addresses
 */
function ws_keeper_sources_of($from, $after, $which)
{
    $out = array();

    foreach ((is_array($from) && is_array($after)) ? array_intersect_key($from, $after) : array() as $name => $was) {
        // What a list or a file holds is no text.
        if (is_string($was)) {
            $out[$name] = array_slice(ws_keeper_sources_compared($was, $after[$name])[$which], 0, WS_KEEPER_SOURCES_MOST);
        }
    }

    return array_filter($out);
}

/**
 * Is a sentence of an article nothing but its heading word of the sources, or
 * nothing but addresses and links outside the site, or both? Any other word or
 * number makes it a sentence like the rest. Pure.
 *
 * @param string $text a sentence with its tags (ws_keeper_stood_units())
 * @return string '' | head (it has the heading word) | links
 */
function ws_keeper_sources_line($text)
{
    $read = true;
    $links = ws_keeper_sources_links($text, $read);
    $bare = ws_keeper_reading('replace', '/<a\s(?:"[^"]*"|\'[^\']*\'|[^>"\'])*+>.*?<\/a>/isu', $text, $read, ' ');
    $bare = html_entity_decode(ws_keeper_reading('replace', '/<[^>]*+>/u', $bare, $read, ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $bare = ws_keeper_reading('replace', '~(?<![\w/])(?:https?:)?//[^\s<>"\'()\[\]]++~iu', $bare, $read, ' ');
    $head = (bool) ws_keeper_reading('match', '/\A[^\p{L}\p{N}]*+(?:' . WS_KEEPER_SOURCES_WORDS . ')(?![\p{L}\p{N}])/iu', $bare, $read);
    $bare = $head ? ws_keeper_reading('replace', '/\A[^\p{L}\p{N}]*+(?:' . WS_KEEPER_SOURCES_WORDS . ')/iu', $bare, $read, '') : $bare;

    if (ws_keeper_reading('match', '/[\p{L}\p{N}]/u', $bare, $read) || !$read || (!$head && !$links) || (count(array_filter($links, 'ws_keeper_sources_outside')) !== count($links))) {
        return '';
    }

    return $head ? 'head' : 'links';
}

/**
 * Where the end of an article stands in its new text: its line of sources and
 * the site's own note about AI. Only what stood there before the run letter
 * for letter; a word added to one of them leaves it out. Pure.
 *
 * @param array[] $units ws_keeper_stood_units() of the new text
 * @param int[]   $pairs ws_keeper_stood_matched()
 * @param string  $note  ws_keeper_mark_said(), '' for none
 * @return array place => true
 */
function ws_keeper_sources_places($units, $pairs, $note)
{
    $out = array();
    $under = false;

    foreach ($units as $at => $unit) {
        $line = ws_keeper_sources_line($unit['text']);
        // Any other sentence ends the line of sources.
        $under = ($line === 'head') ? isset($pairs[$at]) : ($under && ($line === 'links'));

        $mark = ($note !== '') && in_array($unit['text'], array(h($note), '<em>' . h($note) . '</em>'), true);

        if (isset($pairs[$at]) && ($mark || $under)) {
            $out[$at] = true;
        }
    }

    return $out;
}

/**
 * What the check is told of the addresses an item lists. Pure.
 *
 * @return string[]
 */
function ws_keeper_sources_rules()
{
    return array(
        '- Where an item has "' . WS_KEEPER_SOURCES_KEY . '", this site compared the two texts itself: those addresses stood in that article on the site before this run, letter for letter. The change does not bring them, so that this run did not read them, or that no quote is of them, is no reason against it, whatever a rule above says. That is all the list says. Such an address is no source of a new sentence, wherever it stands: a new sentence needs a quote of an address this run read, as before. An address that is not on the list is new.',
    );
}

/**
 * Does a change take a source address away from an article visitors read? It
 * waits for a person then, where a list could not be read too.
 *
 * @param array $change ws_ai_changes row
 * @return string '' | source_gone
 */
function ws_keeper_sources_held($change)
{
    if (((string) $change['record_type'] !== 'form') || ((string) $change['action'] !== 'update')) {
        return '';
    }

    $answers = array_column((array) json_decode((string) $change['fields'], true), null, 'name')['answers'] ?? array();

    return (ws_keeper_sources_of($answers['from'] ?? null, $answers['to'] ?? null, 'gone') && ws_keeper_sources_read((int) $change['record_id'])) ? 'source_gone' : '';
}

/** Do visitors read a record on the site now? */
function ws_keeper_sources_read($id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_look_after.php');

    return ws_keeper_look_address(array('record_id' => (int) $id), 'post')['url'] !== '';
}

/**
 * The refusal of a change that would take a source address away from an article
 * visitors read, once for an article in a run and only where the run may write
 * it by itself; the next such proposal waits for a person
 * (ws_keeper_sources_held()). '' for any other call.
 *
 * @param array  $job
 * @param string $name the tool
 * @param array  $args
 * @return string what the assistant is told
 */
function ws_keeper_sources_refused($job, $name, $args)
{
    if ((string) $name !== 'propose_change') {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_change_fields.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_chain.php');
    $changes = !empty($args['chain']) ? ws_ai_chain_steps($args['chain'])
        : array(array('type' => strtolower(trim((string) ($args['type'] ?? ''))), 'action' => strtolower(trim((string) ($args['action'] ?? 'update'))), 'id' => $args['id'] ?? 0, 'fields' => (array) ws_ai_fields_sent($args)));

    foreach ($changes as $change) {
        $id = (int) ($change['id'] ?? 0);
        $after = $change['fields']['answers'] ?? null;
        $after = is_string($after) ? json_decode($after, true) : $after;

        if (($change['type'] !== 'form') || ($change['action'] !== 'update') || ($id <= 0) || !is_array($after) || (ws_assist_gate($job, 'form', 'update', $id, array('answers')) !== 'apply')) {
            continue;
        }

        $record = ws_change_record('form', $id);
        $gone = ws_keeper_sources_of(is_array($record) ? ($record['__answers'] ?? null) : null, $after, 'gone');

        if (!$gone || !ws_keeper_sources_read($id)) {
            continue;
        }

        $first = false;
        ws_assist_config_change((int) $job['id'], function ($config) use ($id, &$first) {
            $first = empty($config['keeper_sources'][$id]);
            $config['keeper_sources'][$id] = 1;

            return $config;
        });

        if (!$first) {
            continue;
        }

        $gone = array_filter(array_unique(array_merge(array(), ...array_values($gone))), 'strlen');
        ws_assist_log((int) $job['id'], 'refused', array('why' => 'source_gone', 'what' => mb_substr((string) reset($gone), 0, 120)));

        return 'Refused: ' . ($gone ? 'your text takes away ' . implode(' , ', array_map(function ($link) {
            return mb_substr($link, 0, 200);
        }, array_slice($gone, 0, 5))) . ', which stands under the sources of this article on the site.' : 'the addresses under the sources of this article could not be read in its text or in yours.')
            . ' The sources that stand in an article stay where they are, letter for letter; a new one is added beside them. Propose the change again with them. If one is missing again, the change waits for a person.';
    }

    return '';
}
