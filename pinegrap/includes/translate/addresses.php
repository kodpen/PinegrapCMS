<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Front-end translation - the link addresses inside a translated text.
 *
 * libxml's HTML serializer percent-encodes an href, a src and an action: a
 * space, a letter outside ASCII and, before 2.11, the braces of {path}. A
 * text cut out of a DOM tree then differs from the one the page prints and
 * its translation is not found. Extraction keeps the addresses away from the
 * serializer (pg_tr_addresses_hold()); a text stored encoded before that is
 * found through its twin (pg_tr_address_twins()) and its translations go to
 * the text as it is stored now (pg_tr_addresses_hand_over()).
 *
 * A site that moved to a new Hostname writes the new address into its texts:
 * such a text is found, and handed over, under the address the site had
 * before (pg_tr_moved_spellings()).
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
 * Puts a plain mark in place of every address the serializer would rewrite.
 *
 * @param DOMDocument $document
 * @return array mark => the address, escaped for a double-quoted attribute
 */
function pg_tr_addresses_hold($document)
{
    $held = array();

    foreach ($document->getElementsByTagName('*') as $element) {
        foreach (array('href', 'src', 'action') as $name) {
            if ($element->hasAttribute($name)) {
                $value = $element->getAttribute($name);
                $mark = 'pg-tr-address-' . count($held) . '-' . md5($value);
                $held[$mark] = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
                $element->setAttribute($name, $mark);
            }
        }
    }

    return $held;
}

/**
 * The link addresses of a normalised inline text, entities resolved.
 *
 * @param string $text
 * @return array
 */
function pg_tr_addresses($text)
{
    if (!preg_match_all('~<[a-z][a-z0-9]*\b[^>]*?\shref="([^"]*)"~i', (string) $text, $found)) {
        return array();
    }

    return array_map(function ($value) {
        return html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }, $found[1]);
}

/**
 * A normalised inline text with each link address changed.
 *
 * @param string   $text
 * @param callable $change address => address, entities resolved on both sides
 * @return string
 */
function pg_tr_addresses_map($text, $change)
{
    return preg_replace_callback('~(<[a-z][a-z0-9]*\b[^>]*?\shref=")([^"]*)(")~i', function ($m) use ($change) {
        $address = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return $m[1] . htmlspecialchars((string) call_user_func($change, $address), ENT_QUOTES, 'UTF-8') . $m[3];
    }, (string) $text);
}

/**
 * An address the way libxml's serializer writes it.
 *
 * @param string $address
 * @param bool   $braces whether braces and their like are encoded too (before
 *                       libxml 2.11)
 * @return string
 */
function pg_tr_address_encoded($address, $braces)
{
    $kept = 'A-Za-z0-9_.!\~*\'()@/:=?;#%&,+<>\-' . ($braces ? '' : '"$\[\]\\\\^`{|}');

    return preg_replace_callback('~[^' . $kept . ']~', function ($m) {
        return sprintf('%%%02X', ord($m[0]));
    }, ltrim((string) $address, " \t\r\n"));
}

/**
 * An address on this site with {path} in place of the site's directory.
 *
 * @param string $address
 * @param string $path    the site's directory with its slashes, '' for none
 * @return string
 */
function pg_tr_address_placed($address, $path)
{
    $length = strlen($path);

    if (($length === 0) || (strncmp($address, $path, $length) !== 0) || (substr($address, $length, 1) === '/')) {
        return $address;
    }

    return '{path}' . substr($address, $length);
}

/**
 * The other spellings a text with links may be stored under: its addresses
 * percent-encoded, and - a finished page has the site's directory where the
 * record has {path} - with {path} put back, plain and encoded. Empty for a
 * text none of whose addresses has another spelling.
 *
 * @param string $text normalised inline text
 * @param string $path the site's directory, '' when {path} still stands
 * @return array of normalised texts
 */
function pg_tr_address_twins($text, $path = '')
{
    if (!pg_tr_addresses($text)) {
        return array();
    }

    $spellings = array($text);

    if ($path !== '') {
        $spellings[] = pg_tr_addresses_map($text, function ($address) use ($path) {
            return pg_tr_address_placed($address, $path);
        });
    }

    $twins = array();

    foreach ($spellings as $spelling) {
        $twins[] = $spelling;

        foreach (array(true, false) as $braces) {
            $twins[] = pg_tr_addresses_map($spelling, function ($address) use ($braces) {
                return pg_tr_address_encoded($address, $braces);
            });
        }
    }

    return array_values(array_diff(array_unique($twins), array($text)));
}

/**
 * A translation with the addresses of the text it is drawn for: each link
 * that leads where a link of the text leads gets that link's own spelling.
 * An address the translator chose stays, with a {path} it starts with
 * readable again, or resolved on a finished page.
 *
 * @param string $text       normalised inline text
 * @param string $translated its translation, cleaned tags
 * @param string $path       the site's directory, '' to leave {path} as it is
 * @return string
 */
function pg_tr_addresses_from($text, $translated, $path = '')
{
    if (!pg_tr_addresses($translated)) {
        return $translated;
    }

    $key = function ($address) use ($path) {
        return pg_tr_address_placed(rawurldecode(ltrim($address, " \t\r\n")), $path);
    };
    $own = array();
    $by_key = array();

    foreach (pg_tr_addresses($text) as $address) {
        $own[$address] = true;
        $by_key += array($key($address) => $address);
    }

    return pg_tr_addresses_map($translated, function ($address) use ($key, $own, $by_key, $path) {
        if (isset($own[$address])) {
            return $address;
        }

        if (isset($by_key[$key($address)])) {
            return $by_key[$key($address)];
        }

        return preg_replace_callback('~^(?:\{path\}|%7Bpath%7D)~i', function () use ($path) {
            return ($path === '') ? '{path}' : $path;
        }, $address);
    });
}

/**
 * The translation of an inline text as a page printed it: asked for as it
 * stands and, only when that finds nothing and an address in it has another
 * spelling, under those spellings. The addresses are the page's own.
 *
 * @param string      $text
 * @param array       $formats the formats of the first question
 * @param callable    $lookup  as pg_tr_db_text()
 * @param string|null $path    the site's directory; PATH unless given
 * @return array|null array(translation, format)
 */
function pg_tr_find_inline($text, $formats, $lookup, $path = null)
{
    $found = call_user_func($lookup, $text, $formats);

    if (stripos($text, 'href') === false) {
        return $found;
    }

    if ($path === null) {
        $path = defined('PATH') ? (string) PATH : '';
    }

    $normalized = pg_tr_normalize($text, 'inline');

    if ($found === null) {
        foreach (pg_tr_address_twins($normalized, $path) as $twin) {
            $found = call_user_func($lookup, $twin, array('inline'));

            if ($found !== null) {
                break;
            }
        }
    }

    if (($found !== null) && ($found[1] === 'inline')) {
        $found[0] = pg_tr_addresses_from($normalized, (string) $found[0], $path);
    }

    return $found;
}

/**
 * The site's host name and the one it had before, or null for a site that
 * never moved or came back to its own address. Pure.
 *
 * @param string $host   config.hostname
 * @param string $record pg_address_move_record() of the last move
 * @return array|null array(host, earlier host), lower case
 */
function pg_tr_moved_hosts_of($host, $record)
{
    $host = strtolower((string) $host);
    $before = explode('|', (string) $record)[0];

    return (($host === '') || ($before === '') || ($before === $host)) ? null : array($host, $before);
}

/**
 * pg_tr_moved_hosts_of() of this site.
 *
 * @return array|null
 */
function pg_tr_moved_hosts()
{
    if (!defined('HOSTNAME_SETTING') || !function_exists('pg_config_text')) {
        return null;
    }

    return pg_tr_moved_hosts_of(HOSTNAME_SETTING, pg_config_text('site_address_before'));
}

/**
 * A text with one host name in place of another. Another host that only
 * begins or ends like it, and the same one on another port, stay. Pure.
 *
 * @param string $text
 * @param string $from
 * @param string $to
 * @param bool   $words  outside addresses too ("info@host", a link's words)
 * @param bool   $scheme whether http and https change places in the addresses
 * @return string
 */
function pg_tr_host_changed($text, $from, $to, $words, $scheme)
{
    // The same end of a host as pg_address_move_text() reads.
    $pattern = '~(?:(https?):)?(//)' . preg_quote($from, '~') . '(?![A-Za-z0-9-]|:[0-9]|\.[A-Za-z0-9])'
        . ($words ? '|(?<![A-Za-z0-9./-])' . preg_quote($from, '~') . '(?![A-Za-z0-9-]|:[0-9]|\.[A-Za-z0-9])' : '') . '~i';

    $changed = preg_replace_callback($pattern, function ($m) use ($to, $scheme) {
        $name = isset($m[1]) ? $m[1] : '';

        if ($scheme && ($name !== '')) {
            $name = (strtolower($name) === 'http') ? 'https' : 'http';
        }

        return (($name === '') ? '' : $name . ':') . (isset($m[2]) ? $m[2] : '') . $to;
    }, (string) $text);

    return ($changed === null) ? (string) $text : $changed;
}

/**
 * The spellings a text that names the site's own address may have had before
 * the site moved: the earlier host in its addresses alone or in its words
 * too, with the same scheme or the other one. Empty for every other text.
 *
 * @param string     $text  normalised text
 * @param array|null $hosts pg_tr_moved_hosts()
 * @return array of array(text, from, to, words, scheme)
 */
function pg_tr_moved_spellings($text, $hosts)
{
    if (!$hosts || (stripos((string) $text, $hosts[0]) === false)) {
        return array();
    }

    $spellings = array();

    foreach (array(false, true) as $scheme) {
        foreach (array(false, true) as $words) {
            $spelling = pg_tr_host_changed($text, $hosts[0], $hosts[1], $words, $scheme);

            if ($spelling !== (string) $text) {
                $spellings += array($spelling => array('text' => $spelling, 'from' => $hosts[1], 'to' => $hosts[0], 'words' => $words, 'scheme' => $scheme));
            }
        }
    }

    return array_values($spellings);
}

/**
 * The translation of a text under one of its earlier spellings, with the
 * address changed the way the text's own was.
 *
 * @param string $translated
 * @param array  $spelling one of pg_tr_moved_spellings()
 * @return string
 */
function pg_tr_moved_translation($translated, $spelling)
{
    return pg_tr_host_changed($translated, $spelling['from'], $spelling['to'], $spelling['words'], $spelling['scheme']);
}

/**
 * The translation a text had before the site moved, or null.
 *
 * @param string     $text
 * @param array|null $hosts  pg_tr_moved_hosts()
 * @param callable   $lookup spelling => array(translation, format) or null
 * @return array|null array(translation, format)
 */
function pg_tr_moved_find($text, $hosts, $lookup)
{
    foreach (pg_tr_moved_spellings($text, $hosts) as $spelling) {
        $found = call_user_func($lookup, $spelling['text']);

        if ($found !== null) {
            $found[0] = pg_tr_moved_translation((string) $found[0], $spelling);

            return $found;
        }
    }

    return null;
}

/**
 * Gives the translations of texts stored with encoded addresses to the texts
 * as extraction stores them now, with their engine, state and reviewer, so
 * the next run does not send them out again; those of a text that named the
 * address the site had before it moved go to the text that names the new one.
 * Called once the uses are written; asks nothing when no text has an address
 * with another spelling.
 *
 * @param array $strings hash => array(text, format)
 * @param array $ids     hash => string id
 */
function pg_tr_addresses_hand_over($strings, $ids)
{
    $wanted = array();
    $hosts = $strings ? pg_tr_moved_hosts() : null;

    foreach ($strings as $hash => $row) {
        if (empty($ids[$hash])) {
            continue;
        }

        foreach (pg_tr_moved_spellings($row[0], $hosts) as $spelling) {
            $wanted[pg_tr_hash($spelling['text'], $row[1])][] = array('id' => (int) $ids[$hash], 'text' => $row[0], 'moved' => $spelling);
        }

        if ($row[1] !== 'inline') {
            continue;
        }

        foreach (pg_tr_address_twins($row[0]) as $twin) {
            $wanted[pg_tr_hash($twin, 'inline')][] = array('id' => (int) $ids[$hash], 'text' => $row[0]);
        }
    }

    $pairs = array();
    $new_ids = array();

    foreach (array_chunk(array_keys($wanted), 500) as $chunk) {
        $rows = db_items("SELECT s.hash, t.string_id, t.language, t.text, t.engine, t.status, t.suspicious, t.updated_by, t.created_at, t.updated_at,
                              EXISTS (SELECT 1 FROM translation_uses u WHERE u.string_id = s.id) AS used
                          FROM translation_strings s
                          INNER JOIN translations t ON t.string_id = s.id
                          WHERE s.hash IN ('" . implode("','", array_map('e', $chunk)) . "')");

        foreach (is_array($rows) ? $rows : array() as $row) {
            foreach ($wanted[$row['hash']] as $new) {
                $pairs[] = $new + array('old' => array_diff_key($row, array('hash' => 1)));
                $new_ids[$new['id']] = $new['id'];
            }
        }
    }

    if (!$pairs) {
        return;
    }

    $current = array();

    foreach (array_chunk($new_ids, 500) as $chunk) {
        foreach ((array) db_items("SELECT string_id, language, status FROM translations WHERE string_id IN (" . implode(',', $chunk) . ")") as $row) {
            $current[$row['string_id'] . '|' . $row['language']] = $row['status'];
        }
    }

    $plan = pg_tr_addresses_hand_over_plan($pairs, $current);

    foreach ($plan['write'] as $row) {
        db("INSERT INTO translations (" . implode(', ', array_keys($row)) . ")
            VALUES ('" . implode("', '", array_map('e', $row)) . "')
            ON DUPLICATE KEY UPDATE
                text = VALUES(text), engine = VALUES(engine), status = VALUES(status), suspicious = VALUES(suspicious),
                updated_by = VALUES(updated_by), created_at = VALUES(created_at), updated_at = VALUES(updated_at)");

        pg_tr_invalidate_pages($row['language'], 0, !pg_tr_write_keeps_verdicts($row['status']));
    }

    foreach ($plan['drop'] as $row) {
        db("DELETE FROM translations WHERE string_id = '" . ((int) $row[0]) . "' AND language = '" . e($row[1]) . "'");
    }

    // The same words are no earlier wording to show beside the new one.
    foreach ($pairs as $pair) {
        db("UPDATE translation_uses SET prev_string_id = 0
            WHERE string_id = '" . $pair['id'] . "' AND prev_string_id = '" . ((int) $pair['old']['string_id']) . "'");
    }
}

/**
 * What pg_tr_addresses_hand_over() writes and removes. A text without a
 * translation in the language takes the old one; a reviewed old one also
 * replaces an engine's. The old row goes once nothing uses its text, or a
 * translation cleared later would come back with the next scan; a reviewed
 * one that was not taken over stays.
 *
 * @param array $pairs   of array(id, text, old), old a translations row with
 *                       'used'; 'moved' names the earlier spelling
 *                       (pg_tr_moved_spellings()) a site's move left behind
 * @param array $current "string id|language" => status of the new texts' own
 * @return array write => translations rows, drop => array(string id, language)
 */
function pg_tr_addresses_hand_over_plan($pairs, $current)
{
    $write = array();
    $drop = array();

    foreach ($pairs as $pair) {
        $old = $pair['old'];
        $key = $pair['id'] . '|' . $old['language'];
        $reviewed = ($old['status'] === 'reviewed');
        $taken = !isset($current[$key]) || ($reviewed && ($current[$key] !== 'reviewed'));

        if ($taken) {
            $row = array_diff_key($old, array('used' => 1));
            $row['string_id'] = $pair['id'];
            $translated = isset($pair['moved']) ? pg_tr_moved_translation($old['text'], $pair['moved']) : (string) $old['text'];
            $row['text'] = pg_tr_addresses_from($pair['text'], $translated);
            $write[$key] = $row;
            $current[$key] = $old['status'];
        }

        if (empty($old['used']) && ($taken || !$reviewed)) {
            $drop[$old['string_id'] . '|' . $old['language']] = array((int) $old['string_id'], $old['language']);
        }
    }

    return array('write' => array_values($write), 'drop' => array_values($drop));
}
