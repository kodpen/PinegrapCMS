<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - What a second try of the Site keeper may change in an article the
 * second check refused for a sentence without a source: the sentences it named
 * go or grow shorter, and everything else stays as it stood. The texts are
 * compared as they are stored, tag by tag and sentence by sentence, with the
 * attributes of every tag; nothing is taken from what the writer says it did.
 * A text that was not read to its end is held as one something was added to.
 * Pure throughout.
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

/** Tags that stand inside a sentence; every other one ends it. */
define('WS_KEEPER_TRY_INLINE', array('a', 'b', 'strong', 'em', 'i', 'u', 's', 'span', 'sup', 'sub', 'mark', 'small', 'abbr', 'code', 'cite', 'q', 'time'));

/** Words that turn a sentence round: none is taken out of one that stays. */
define('WS_KEEPER_TRY_TURNS', array('not', 'no', 'never', 'none', 'nor', 'neither', 'without', 'cannot', 'değil', 'yok', 'hiç', 'asla', 'ne', 'olmadan',
    'nicht', 'nichts', 'nie', 'niemals', 'ohne', 'weder', 'kein', 'keine', 'keinen', 'keinem', 'keiner', 'keines', 'nunca', 'sin', 'ni', 'ningún', 'ninguna', 'ninguno',
    'jamás', 'nada', 'pas', 'jamais', 'sans', 'aucun', 'aucune', 'rien', 'plus'));

/** Percent of what should be left of the body that has to be left. */
define('WS_KEEPER_TRY_LEFT', 90);

/** Percent of the first body that has to be left, whatever was named. */
define('WS_KEEPER_TRY_HALF', 50);

/** Most replacements of one answer. */
define('WS_KEEPER_TRY_EDITS', 20);

/** The parts of an article a sentence can be taken out of. */
define('WS_KEEPER_TRY_ROLES', array('title', 'summary', 'text'));

/**
 * A value as its pieces in their order: each sentence with the tags inside it,
 * and each other tag, picture and comment by itself. Only the space between
 * and inside them is evened out.
 *
 * @param string $value
 * @return array[]|null kind (text, open, close, mark), raw, name; null where it cannot be read
 */
function ws_keeper_try_pieces($value)
{
    $value = (string) $value;
    $tags = (strpos($value, '<') !== false);
    $found = ws_keeper_reading('all', '/<!--.*?-->|<\/?[a-z](?:"[^"]*"|\'[^\']*\'|[^>"\'])*+>|[^<]+|</isu', $value, $read);
    $pieces = array();
    $text = '';
    $flush = function () use (&$pieces, &$text, &$read, $tags) {
        $inline = '<\/?(?:' . implode('|', WS_KEEPER_TRY_INLINE) . ')\b[^>]*>';
        // A line of a value without tags ends a sentence too.
        $lines = $tags ? array($text) : ws_keeper_reading('split', '/\R+/u', $text, $read);

        foreach ($lines as $line) {
            $line = trim(ws_keeper_reading('replace', '/(?:[\s\x{00A0}]++|&nbsp;)++/u', $line, $read, ' '));
            $line = ws_keeper_reading('replace', '/([.!?…](?:["\'”’»)\]]|' . $inline . ')*) (?=\S)/iu', $line, $read, "$1\n");

            foreach (explode("\n", $line) as $sentence) {
                if (trim($sentence) !== '') {
                    $pieces[] = array('kind' => 'text', 'raw' => trim($sentence), 'name' => '');
                }
            }
        }

        $text = '';
    };

    foreach (array_column($found, 0) as $part) {
        $tag = ws_keeper_reading('match', '/\A<(\/?)([a-z][a-z0-9-]*)/i', $part, $read);

        if (ws_keeper_reading('match', '/\A<br\s*\/?>\z/i', $part, $read)) {
            // A plain line break is the space between two sentences.
            $flush();
        } elseif ($tag && !in_array(strtolower($tag[2]), WS_KEEPER_TRY_INLINE, true)) {
            $flush();
            $alone = in_array(strtolower($tag[2]), array('img', 'hr', 'br', 'input', 'source', 'wbr', 'embed'), true) || (substr($part, -2) === '/>');
            $pieces[] = array('kind' => $alone ? 'mark' : (($tag[1] === '/') ? 'close' : 'open'), 'raw' => trim(ws_keeper_reading('replace', '/\s+/u', $part, $read, ' ')), 'name' => strtolower($tag[2]));
        } elseif (strpos($part, '<!--') === 0) {
            $flush();
            $pieces[] = array('kind' => 'mark', 'raw' => $part, 'name' => '');
        } else {
            $text .= $part;
        }
    }

    $flush();

    return $read ? $pieces : null;
}

/**
 * A sentence's words, to find the one that was named: no tags, no signs and
 * quotation marks around it.
 *
 * @param string    $text
 * @param bool|null $read ws_keeper_reading()
 * @return string
 */
function ws_keeper_try_plain($text, &$read = null)
{
    $text = html_entity_decode(ws_keeper_reading('replace', '/<\/?[a-z](?:"[^"]*"|\'[^\']*\'|[^>"\'])*+>|<!--.*?-->/isu', $text, $read, ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = strtr($text, array('’' => "'", '‘' => "'", '“' => '"', '”' => '"', '„' => '"'));

    $text = trim(ws_keeper_reading('replace', '/[\s\x{00A0}]++/u', $text, $read, ' '));

    return ws_keeper_reading('replace', '/\A[\s.,;:!?…"\'«»()]+|[\s.,;:!?…"\'«»()]+\z/u', $text, $read, '');
}

/**
 * Where the named sentences stand in a value: each place, as whole sentences.
 *
 * @param array[]   $pieces    ws_keeper_try_pieces()
 * @param string[]  $sentences
 * @param bool|null $read      ws_keeper_reading()
 * @return array[] the number of the sentence => the places of its pieces
 */
function ws_keeper_try_places($pieces, $sentences, &$read = null)
{
    $places = array();

    foreach (array_values((array) $sentences) as $number => $sentence) {
        $words = ws_keeper_try_plain($sentence, $read);

        foreach ($pieces as $at => $piece) {
            $text = '';

            for ($to = $at; ($words !== '') && isset($pieces[$to]) && ($pieces[$to]['kind'] === 'text') && ($to < $at + 20); $to++) {
                $text .= ' ' . $pieces[$to]['raw'];
                $plain = ws_keeper_try_plain($text, $read);

                if ($plain === $words) {
                    $places[$number] = array_merge($places[$number] ?? array(), range($at, $to));
                    break;
                }

                if (mb_strlen($plain) > mb_strlen($words)) {
                    break;
                }
            }
        }
    }

    return $places;
}

/**
 * Whether every named sentence stands in the article, word for word.
 *
 * @param array    $values    field => value
 * @param array    $roles     field => role (ws_keeper_article_form()['writes'])
 * @param string[] $sentences
 * @return string[] the sentences as the article has them; none where one is not found
 */
function ws_keeper_try_found($values, $roles, $sentences)
{
    $found = array();
    $read = true;

    foreach (ws_keeper_try_texts($values, $roles) as $value) {
        $pieces = ws_keeper_try_pieces($value);

        if ($pieces === null) {
            return array();
        }

        foreach (ws_keeper_try_places($pieces, $sentences, $read) as $number => $places) {
            // The article's own words are handed on, not the ones that named them.
            $found += array($number => trim(html_entity_decode(strip_tags(implode(' ', array_map(function ($at) use ($pieces) {
                return $pieces[$at]['raw'];
            }, array_slice($places, 0, 20)))), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        }
    }

    ksort($found);

    return ($read && $sentences && (count($found) === count($sentences))) ? array_values($found) : array();
}

/**
 * The parts of an article a sentence can be taken out of.
 *
 * @param array $values field => value
 * @param array $roles  field => role
 * @return string[] field => value
 */
function ws_keeper_try_texts($values, $roles)
{
    return array_filter((array) $values, function ($value, $field) use ($roles) {
        return is_string($value) && (trim($value) !== '') && in_array($roles[$field] ?? '', WS_KEEPER_TRY_ROLES, true);
    }, ARRAY_FILTER_USE_BOTH);
}

/**
 * A sentence as its words, signs and tags.
 *
 * @param string    $raw
 * @param bool|null $read ws_keeper_reading()
 * @return string[]
 */
function ws_keeper_try_tokens($raw, &$read = null)
{
    return array_column(ws_keeper_reading('all', '/<[^>]*>|&#?[a-z0-9]+;|[\p{L}\p{M}\p{N}]++(?:[.,:\'’\/-][\p{L}\p{M}\p{N}]++)*+|\S/iu', $raw, $read), 0);
}

/**
 * Is any of these words such a one?
 *
 * @param string    $pattern
 * @param string[]  $tokens
 * @param bool|null $read    ws_keeper_reading()
 * @return bool
 */
function ws_keeper_try_any($pattern, $tokens, &$read)
{
    foreach ($tokens as $token) {
        if (ws_keeper_reading('match', $pattern, $token, $read)) {
            return true;
        }
    }

    return false;
}

/**
 * Are two sentences the same but for whether the first letter is a capital?
 *
 * @param string[]  $one   ws_keeper_try_tokens()
 * @param string[]  $other
 * @param bool|null $read  ws_keeper_reading()
 * @return bool
 */
function ws_keeper_try_same($one, $other, &$read = null)
{
    if ($one === $other) {
        return true;
    }

    $small = function ($tokens) use (&$read) {
        foreach ($tokens as $at => $token) {
            if (ws_keeper_reading('match', '/\A\p{L}/u', $token, $read)) {
                // Letters whose small one another language writes otherwise stay two.
                $tokens[$at] = mb_strtolower(mb_substr($token, 0, 1)) . mb_substr($token, 1);
                break;
            }

            if ($token[0] !== '<') {
                break;
            }
        }

        return $tokens;
    };

    return (count($one) === count($other)) && ($small($one) === $small($other));
}

/**
 * Is a sentence the named one with one part of it taken out, and nothing else?
 * What went is a run of whole words that opens and closes its own tags,
 * leaves no number cut in two and turns nothing round.
 *
 * @param string $was
 * @param string $is
 * @return bool
 */
function ws_keeper_try_shorter($was, $is)
{
    $was = ws_keeper_try_tokens($was, $read);
    $is = ws_keeper_try_tokens($is, $read);
    $gone = count($was) - count($is);

    if (($gone < 1) || !ws_keeper_try_any('/\A[\p{L}\p{N}]/u', $is, $read)) {
        return false;
    }

    $figure = function ($token) use (&$read) {
        return (bool) ws_keeper_reading('match', '/\A\p{N}/u', $token, $read);
    };

    for ($at = 0; $at <= count($is); $at++) {
        $run = array_slice($was, $at, $gone);
        $before = ($at > 0) ? $was[$at - 1] : '';
        $after = $was[$at + $gone] ?? '';

        if (($figure($before) && $figure($run[0])) || ($figure(end($run)) && $figure($after)) || !ws_keeper_try_balanced($run, $read)
            || ws_keeper_try_any('/n[\'’]t\z/iu', $run, $read) || array_intersect(array_map('mb_strtolower', $run), WS_KEEPER_TRY_TURNS)) {
            continue;
        }

        if (ws_keeper_try_same(array_merge(array_slice($was, 0, $at), array_slice($was, $at + $gone)), $is, $read)) {
            return $read;
        }
    }

    return false;
}

/**
 * Does a run of words close every tag it opens, and open every one it closes?
 *
 * @param string[]  $tokens
 * @param bool|null $read   ws_keeper_reading()
 * @return bool
 */
function ws_keeper_try_balanced($tokens, &$read = null)
{
    $open = array();

    foreach ($tokens as $token) {
        $tag = ws_keeper_reading('match', '/\A<(\/?)([a-z][a-z0-9-]*)/i', $token, $read);

        if ($tag) {
            if ($tag[1] === '') {
                $open[] = strtolower($tag[2]);
            } elseif (array_pop($open) !== strtolower($tag[2])) {
                return false;
            }
        }
    }

    return !$open;
}

/**
 * Where a group of tags ends that holds nothing but named sentences: a
 * paragraph goes with its only sentence.
 *
 * @param array[] $pieces
 * @param bool[]  $named place => true
 * @param int     $at    an opening tag
 * @return int the place after it, 0 where it stays
 */
function ws_keeper_try_group($pieces, $named, $at)
{
    $open = array();

    for ($to = $at; isset($pieces[$to]); $to++) {
        $piece = $pieces[$to];

        if (($piece['kind'] === 'mark') || (($piece['kind'] === 'text') && empty($named[$to]))) {
            return 0;
        }

        if ($piece['kind'] === 'open') {
            $open[] = $piece['name'];
        } elseif ($piece['kind'] === 'close') {
            if (array_pop($open) !== $piece['name']) {
                return 0;
            }

            if (!$open) {
                return $to + 1;
            }
        }
    }

    return 0;
}

/**
 * Is a value the one it was with nothing but its named sentences gone or grown
 * shorter? A named sentence that still stands whole is a no.
 *
 * @param string   $was
 * @param string   $is
 * @param string[] $sentences
 * @return bool
 */
function ws_keeper_try_only_out($was, $is, $sentences)
{
    $first = ws_keeper_try_pieces($was);
    $second = ws_keeper_try_pieces($is);

    if (($first === null) || ($second === null)) {
        return false;
    }

    $places = ws_keeper_try_places($first, $sentences, $read);
    $named = $places ? array_fill_keys(array_merge(...array_values($places)), true) : array();
    $ends = array(count($first), count($second));
    $next = array(array(0, 0));
    $seen = array();

    while ($next) {
        list($at, $to) = array_pop($next);

        if (isset($seen[$at . ':' . $to])) {
            continue;
        }

        $seen[$at . ':' . $to] = true;

        if (($at === $ends[0]) && ($to === $ends[1])) {
            return $read !== false;
        }

        if ($at === $ends[0]) {
            continue;
        }

        $piece = $first[$at];
        $other = $second[$to] ?? null;

        if (!empty($named[$at])) {
            $next[] = array($at + 1, $to);

            if ($other && ($other['kind'] === 'text') && ws_keeper_try_shorter($piece['raw'], $other['raw'])) {
                $next[] = array($at + 1, $to + 1);
            }

            continue;
        }

        $group = ($piece['kind'] === 'open') ? ws_keeper_try_group($first, $named, $at) : 0;

        if ($group > 0) {
            $next[] = array($group, $to);
        }

        if (!$other || ($other['kind'] !== $piece['kind'])) {
            continue;
        }

        if ($other['raw'] === $piece['raw']) {
            $next[] = array($at + 1, $to + 1);
        }
    }

    return false;
}

/**
 * The characters of a body a visitor reads, without the line at its end that
 * says who wrote it.
 *
 * @param string    $value
 * @param bool|null $read  ws_keeper_reading()
 * @return int
 */
function ws_keeper_try_length($value, &$read = null)
{
    return mb_strlen(ws_keeper_try_plain(ws_keeper_reading('replace', '/<p[^>]*>\s*<em>[^<]*<\/em>\s*<\/p>\s*\z/iu', $value, $read, ''), $read));
}

/**
 * What a second body is too short by. It is measured against what should be
 * left, not against the whole: the named sentences may be a third of a short
 * article. The two figures are chosen, not measured.
 *
 * @param int $first  characters of the first body
 * @param int $named  characters of the sentences named in it
 * @param int $second characters of the second body
 * @return string '' where enough is left, or empty, more (more went than was named), half
 */
function ws_keeper_try_short($first, $named, $second)
{
    if ((int) $second <= 0) {
        return 'empty';
    }

    if ((int) $second * 100 < max(0, (int) $first - (int) $named) * WS_KEEPER_TRY_LEFT) {
        return 'more';
    }

    return ((int) $second * 100 < (int) $first * WS_KEEPER_TRY_HALF) ? 'half' : '';
}

/**
 * Which rule a second text breaks. Both are given as they are stored.
 *
 * @param array    $was       name => value of the stored change: form, answers, files, ...
 * @param array    $is        the same of the second
 * @param array    $roles     field => role
 * @param string[] $sentences
 * @return string '' for none, or other (something beside the texts changed), added, empty, more, half
 */
function ws_keeper_try_broken($was, $is, $roles, $sentences)
{
    $one = (array) ($was['answers'] ?? array());
    $two = (array) ($is['answers'] ?? array());
    $texts = ws_keeper_try_texts($one, $roles);
    $rest = function ($change, $values) use ($texts) {
        unset($change['answers']);
        $values = array_diff_key($values, $texts);
        ksort($change);
        ksort($values);

        return serialize(array($change, $values));
    };

    if (!$texts || array_diff_key($texts, $two) || ($rest($was, $one) !== $rest($is, $two))) {
        return 'other';
    }

    $first = $named = $second = 0;
    $read = true;

    foreach ($texts as $field => $value) {
        if (!is_string($two[$field])) {
            return 'other';
        }

        if (ws_keeper_try_plain($two[$field], $read) === '') {
            return $read ? 'empty' : 'added';
        }

        if (!ws_keeper_try_only_out($value, $two[$field], $sentences)) {
            return 'added';
        }

        if ($roles[$field] !== 'text') {
            continue;
        }

        $pieces = (array) ws_keeper_try_pieces($value);
        $places = ws_keeper_try_places($pieces, $sentences, $read);
        $first += ws_keeper_try_length($value, $read);
        $second += ws_keeper_try_length($two[$field], $read);

        foreach ($places ? array_unique(array_merge(...array_values($places))) : array() as $at) {
            // The space after a sentence goes with it.
            $named += mb_strlen(ws_keeper_try_plain($pieces[$at]['raw'], $read)) + 2;
        }
    }

    return $read ? ws_keeper_try_short($first, $named, $second) : 'added';
}

/**
 * The replacements of the writer's answer as the text the request hands on. A
 * list that does not fit whole is no answer: a replacement is never cut.
 *
 * @param mixed $edits the answer tool's
 * @return string
 */
function ws_keeper_try_said($edits)
{
    $said = array();

    foreach (is_array($edits) ? array_values($edits) : array() as $edit) {
        if (!is_array($edit) || !is_string($edit['field'] ?? null) || !is_string($edit['from'] ?? null) || !is_string($edit['to'] ?? null) || ($edit['from'] === '')) {
            $said = array();
            break;
        }

        $said[] = array('field' => $edit['field'], 'from' => $edit['from'], 'to' => $edit['to']);
    }

    $text = ws_keeper_second_escaped((string) json_encode(array('edits' => $said), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

    return ((count($said) > WS_KEEPER_TRY_EDITS) || (mb_strlen($text) > WS_KEEPER_SECOND_SAID_CHARS)) ? '{"edits":[]}' : $text;
}

/**
 * The article's texts under the codes the writer is given them by.
 *
 * @param array $values field => value
 * @param array $roles  field => role
 * @return string[] code => field
 */
function ws_keeper_try_codes($values, $roles)
{
    $codes = array();

    foreach (array_keys(ws_keeper_try_texts($values, $roles)) as $field) {
        $codes['f' . (count($codes) + 1)] = (string) $field;
    }

    return $codes;
}

/**
 * The article with the writer's replacements in it. What each takes out has to
 * stand there once, or nobody knows which place was meant.
 *
 * @param array  $values field => value
 * @param array  $roles  field => role
 * @param string $text   ws_keeper_try_said(), as it was delivered
 * @return array|null field => value, null where they cannot be made or change nothing
 */
function ws_keeper_try_edited($values, $roles, $text)
{
    $edits = json_decode((string) $text, true)['edits'] ?? null;
    $codes = ws_keeper_try_codes($values, $roles);
    $out = $values;

    if (!is_array($edits) || !$edits || (count($edits) > WS_KEEPER_TRY_EDITS)) {
        return null;
    }

    foreach ($edits as $edit) {
        $field = $codes[is_string($edit['field'] ?? null) ? $edit['field'] : ''] ?? null;

        if (($field === null) || !is_string($edit['from'] ?? null) || !is_string($edit['to'] ?? null) || ($edit['from'] === '') || (substr_count($out[$field], $edit['from']) !== 1)) {
            return null;
        }

        $out[$field] = str_replace($edit['from'], $edit['to'], $out[$field]);
    }

    foreach ($codes as $field) {
        $out[$field] = ($out[$field] === $values[$field]) ? $values[$field] : ws_keeper_try_tidy($out[$field]);
    }

    return ($out === $values) ? null : $out;
}

/**
 * A value without what taking a sentence out leaves behind: an empty paragraph
 * or list, two spaces, a space before the end. One that was not read to its
 * end stays as it is.
 *
 * @param string $value
 * @return string
 */
function ws_keeper_try_tidy($value)
{
    $given = (string) $value;

    do {
        $was = $value;
        $value = ws_keeper_reading('replace', '/<(p|li|ul|ol|blockquote|h[1-6])>(?:\s|&nbsp;|<br\s*\/?>)*<\/\1>\s*/iu', $was, $read, '');
    } while ($value !== $was);

    $value = ws_keeper_reading('replace', '/(\S) {2,}(?=\S)/u', $value, $read, '$1 ');
    $value = ws_keeper_reading('replace', '/ +(?=<\/(?:p|li|h[1-6])>)|(<(?:p|li|h[1-6])(?: [^>]*)?>) +/i', $value, $read, '$1');

    return $read ? trim($value) : $given;
}
