<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the site looks at by code before an article of the Site
 * keeper goes on the site: nothing in it runs, asks a visitor for something or
 * brings another site's page in; its links lead to what a visitor finds; and
 * no other article on its subject came meanwhile. What a run may claim and
 * link to is judged as it writes (site_keeper_proof.php).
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
 * What in a text runs, asks a visitor for something or brings another page in:
 * a script, a form or a field of one, an embedded page or player, a style, a
 * handler on any tag, an address that is a script. A drawing (svg) and a button
 * do nothing without one of these, so they are free, and so is HTML shown in
 * escaped form. Pure.
 *
 * @param string $text
 * @param bool   $read false where a pattern gave up: one may be missing
 * @return string[] each as it stands: the whole tag, a script or style with
 *                  what is in it; those that overlap are one
 */
function ws_keeper_embeds_in($text, &$read = true)
{
    $text = (string) $text;
    $read = true;
    $spans = array_merge(ws_keeper_embed_tags($text, $read), ws_keeper_embed_bodies($text));

    // The addresses of Markdown: a link, a named address, one between brackets.
    if (preg_match_all('~(?:\]\(\s*+<?|^ {0,3}\[[^\]\r\n]++\]:\s*+<?|<)' . ws_keeper_script_address() . '\S*+~im', $text, $found, PREG_OFFSET_CAPTURE) === false) {
        $read = false;
    }

    foreach ($found[0] ?? array() as list($one, $at)) {
        $spans[] = array($at, $at + strlen($one));
    }

    sort($spans);
    $joined = array();

    foreach ($spans as list($from, $to)) {
        $last = count($joined) - 1;

        if (($last >= 0) && ($from < $joined[$last][1])) {
            $joined[$last][1] = max($joined[$last][1], $to);
        } else {
            $joined[] = array($from, $to);
        }
    }

    return array_values(array_unique(array_map(function ($span) use ($text) {
        return substr($text, $span[0], $span[1] - $span[0]);
    }, $joined)));
}

/**
 * The beginning of an address that is a script, as a pattern: a browser reads
 * it with its entities, and without its spaces and control characters. It gives
 * nothing back. Pure.
 *
 * @return string for a pattern with the delimiter ~ and the modifier i
 */
function ws_keeper_script_address()
{
    static $pattern = null;

    if ($pattern === null) {
        $blank = '(?:[\x00-\x20]++|&#0*+(?:[12]\d|3[0-2]|[1-9])(?!\d);?|&#x0*+(?:1[0-9a-f]|20|[1-9a-f])(?![0-9a-f]);?|&(?:Tab|NewLine);)*+';
        $word = function ($letters) use ($blank) {
            $out = '';

            foreach (str_split($letters) as $letter) {
                $codes = array_unique(array(ord($letter), ord(strtoupper($letter))));
                $out .= $blank . '(?:' . $letter . '|&#0*+(?:' . implode('|', $codes) . ')(?!\d);?|&#x0*+(?:' . implode('|', array_map('dechex', $codes)) . ')(?![0-9a-f]);?' . (($letter === ':') ? '|\\\\:|&colon;' : '') . ')';
            }

            return $out;
        };
        $pattern = '(?:' . $word('javascript:') . '|' . $word('vbscript:') . '|' . $word('data:') . '(?!' . $blank . 'image/(?:png|jpe?g|gif|webp)[;,]))';
    }

    return $pattern;
}

/**
 * Where the tags of a text stand that run something, ask for something or
 * bring a page in. The text is read once from its beginning to its end, as a
 * browser reads a tag: a quote opens a value only after a "=", and a ">" in a
 * quoted value ends nothing. Every "<" before a letter may begin a tag,
 * whatever stands before it, so several readings may be open at a time; two
 * that come to the same state go on as one. Pure.
 *
 * @param string $text
 * @param bool   $read set to false where a pattern gave up
 * @return array[] from, to; a tag with no end goes to the end of the text
 */
function ws_keeper_embed_tags($text, &$read)
{
    // T a tag's name, B before an attribute, N in its name, n at its first
    // letter, A after its name, V before its value, D and S in a value in double
    // and single quotes, U in one without; - the tag ends. A letter for each
    // of: a space, "/", ">", "=", a double quote, a single quote, anything else.
    $steps = array('T' => 'BB-TTTT', 'B' => 'BB-nnnn', 'N' => 'AB-VNNN', 'A' => 'AB-Vnnn', 'V' => 'VU-UDSU', 'D' => 'DDDDBDD', 'S' => 'SSSSSBS', 'U' => 'BU-UUUU');
    $signs = array(' ' => 0, "\t" => 0, "\n" => 0, "\f" => 0, "\r" => 0, '/' => 1, '>' => 2, '=' => 3, '"' => 4, "'" => 5);
    $names = '~\G<(?:script|style|iframe|frame|frameset|object|embed|applet|portal|form|input|select|textarea|base|meta|link|animate|animatemotion|animatetransform|set|foreignobject)(?=[\s/>]|\z)~i';
    $is = function ($pattern, $subject, $at = 0) use (&$read) {
        $found = preg_match($pattern, $subject, $match, 0, $at);
        $read = $read && ($found !== false);

        return $found === 1;
    };

    // Does the attribute that begins here run something?
    $runs = function ($at) use ($text, $is) {
        $end = $at + 1 + strcspn($text, " \t\n\f\r/>=", $at + 1);
        $value = $end + strspn($text, " \t\n\f\r", $end);

        if (($text[$value] ?? '') !== '=') {
            return false;
        }

        $name = substr($text, $at, $end - $at);

        if ($is('~^(?:on[a-z]++|srcdoc|formaction)$~i', $name)) {
            return true;
        }

        if (!$is('~(?<![a-z0-9_])(?:href|src|action|data|poster)$~i', $name)) {
            return false;
        }

        $value += 1 + strspn($text, " \t\n\f\r", $value + 1);
        $value += strspn($text, '"\'', $value, 1);

        return $is('~\G' . ws_keeper_script_address() . '~i', $text, $value);
    };

    $length = strlen($text);
    $spans = array();
    $open = array();
    $at = 0;

    while ($at < $length) {
        if (!$open) {
            $at = strpos($text, '<', $at);

            if ($at === false) {
                break;
            }
        }

        $sign = $signs[$text[$at]] ?? 6;
        $next = array();

        // A state holds where its tag began and whether something in it runs.
        foreach ($open as $state => list($from, $hit)) {
            $to = $steps[$state][$sign];

            if ($to === '-') {
                if ($hit) {
                    $spans[] = array($from, $at + 1);
                }

                continue;
            }

            if ($to === 'n') {
                $to = 'N';
                $hit = $runs($at) || $hit;
            }

            $next[$to] = isset($next[$to]) ? array(min($from, $next[$to][0]), $hit || $next[$to][1]) : array($from, $hit);
        }

        if (($text[$at] === '<') && ctype_alpha($text[$at + 1] ?? '')) {
            $hit = $is($names, $text, $at);
            $next['T'] = isset($next['T']) ? array($next['T'][0], $hit || $next['T'][1]) : array($at, $hit);
        }

        $open = $next;
        $at++;

        if ($sign === 0) {
            $at += strspn($text, " \t\n\f\r", $at);
        } elseif ($sign === 6) {
            $at += strcspn($text, " \t\n\f\r/>=\"'<", $at);
        }
    }

    foreach ($open as list($from, $hit)) {
        if ($hit) {
            $spans[] = array($from, $length);
        }
    }

    return $spans;
}

/**
 * Where the scripts and styles of a text stand with what is in them. Pure.
 *
 * @param string $text
 * @return array[] from, to: the closing tag, or the end of the text
 */
function ws_keeper_embed_bodies($text)
{
    $spans = array();
    $text = strtolower($text);

    foreach (array('script', 'style') as $name) {
        $at = 0;

        while (($at = strpos($text, '<' . $name, $at)) !== false) {
            $after = $at + strlen($name) + 1;

            if (strpos(" \t\n\f\r/>", $text[$after] ?? '>') !== false) {
                $end = strpos($text, '</' . $name, $after);
                $spans[] = array($at, ($end === false) ? strlen($text) : $end);
                $after = ($end === false) ? strlen($text) : $end;
            }

            $at = $after;
        }
    }

    return $spans;
}

/** The embeds of a text as keys, to know them again. Pure. */
function ws_keeper_embed_keys($text)
{
    return array_fill_keys(array_map('md5', ws_keeper_embeds_in($text)), 1);
}

/**
 * The first embed of a text that did not stand in the record before, '' for
 * none. Of a text that could not be read, its beginning, whatever stood in the
 * record. Pure.
 *
 * @param string $text
 * @param array  $own ws_keeper_embed_keys() of the record's text as it was read
 * @return string
 */
function ws_keeper_embed_new($text, $own)
{
    foreach (ws_keeper_embeds_in($text, $read) as $one) {
        if (!isset($own[md5($one)])) {
            return $one;
        }
    }

    return $read ? '' : mb_substr(trim((string) $text), 0, 60) . '…';
}

/**
 * Why an article of the keeper's does not go on the site now, as it stands
 * stored. '' for a change that publishes none, and for a record the keeper
 * did not make: what people wrote is theirs.
 *
 * @param array $change ws_ai_changes row
 * @return string '' | embed | links | twin
 */
function ws_keeper_before_held($change)
{
    $id = (int) $change['record_id'];

    if (((string) $change['record_type'] !== 'form') || !in_array('complete', ws_assist_change_fields($change), true)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_own_draft.php');

    if (!ws_keeper_own_mark(ws_keeper_own_entries($id))) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_proof.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_content_look.php');
    $text = implode("\n", (array) db_values("SELECT data FROM form_data WHERE form_id = '" . $id . "'"));

    if (ws_keeper_embeds_in($text, $read) || !$read) {
        return 'embed';
    }

    if (ws_keeper_article_links_wrong($text, array())) {
        return 'links';
    }

    $record = ws_change_record('record_new', $id);

    return ws_content_look_home((int) ($record['page_id'] ?? 0), (array) ($record['__rn_answers'] ?? array())) ? 'twin' : '';
}
