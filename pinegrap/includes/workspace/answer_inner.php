<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: what an assistant works with and a person never asked for, taken
 * out of an answer before it is kept: a card's handle (c33), a record's
 * number behind its name, a sentence begun and taken back, a time in UTC.
 * A code block, a link's address and what the person wrote themselves stay
 * as they are, and so does every other sentence: a refusal or a warning is
 * never taken out.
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
 * The parts of a text that are never read as prose: code, addresses, tags
 * and a table's formulas. Pure.
 *
 * @return string a regular expression
 */
function ws_answer_inner_kept_pattern()
{
    return '/```.*?(?:```|\z)|~~~.*?(?:~~~|\z)|(`+)(?!`).+?(?<!`)\1(?!`)|(?<=\])\((?:[^()\n]|\([^()\n]*\))*\)'
        . '|<[@#][a-z][a-z_]*:[0-9]+>|\b[a-z][a-z0-9+.\-]{1,15}:\/\/[^\s<>"\')\]]+|\bwww\.[^\s<>"\')\]]+|[\w.+\-]+@[\w\-]+(?:\.[\w\-]+)+'
        . '|(?<=\|)[ \t]*=[^|\n]*(?=\|)/isu';
}

/**
 * An answer without what only the assistant works with. Pure but for the
 * callables. A second pass changes nothing.
 *
 * @param string $text
 * @param array  $given asked (string, the person's own words), card (handle =>
 *                      its title, '' for one without, null when it is no card),
 *                      kinds (kind => label), zone (DateTimeZone), now (int),
 *                      clock (string, the site's Time Format as date() writes it),
 *                      untitled (string, what a card without a title is called)
 * @return string
 */
function ws_answer_inner_out($text, $given)
{
    $text = (string) $text;

    // The marks that hold a kept part's place are not in the text itself.
    if (($text === '') || (strpos($text, "\x02") !== false) || !preg_match('//u', $text)) {
        return $text;
    }

    $kept = array();
    $out = preg_replace_callback(ws_answer_inner_kept_pattern(), function ($match) use (&$kept) {
        $kept[] = $match[0];

        return "\x02" . (count($kept) - 1) . "\x03";
    }, $text);

    if (!is_string($out)) {
        return $text;
    }

    $asked = (string) ($given['asked'] ?? '');

    foreach (array('ws_answer_inner_taken_back', 'ws_answer_inner_handles', 'ws_answer_inner_ids', 'ws_answer_inner_times') as $step) {
        $next = $step($out, $asked, $given);
        $out = is_string($next) ? $next : $out;
    }

    $out = preg_replace_callback("/\x02([0-9]+)\x03/", function ($match) use ($kept) {
        return $kept[(int) $match[1]] ?? '';
    }, $out);

    return (is_string($out) && (trim($out) !== '')) ? $out : $text;
}

/**
 * A sentence begun, broken off with a dash or dots and taken back in so many
 * words: the piece and those words go, what follows on the line stays. Pure.
 *
 * @param string $text
 * @param string $asked
 * @param array  $given
 * @return string
 */
function ws_answer_inner_taken_back($text, $asked, $given)
{
    $words = 'let me (?:rephrase|start over|correct) ?(?:that|this|it)?|scratch that|düzeltiyorum|baştan alayım|baştan alıyorum|yeniden yazayım|yeniden yazıyorum|yanlış yazdım';

    return preg_replace('/(^|\n|[.!?…][ \t]+)(?![ \t]*(?:[-*#>|]|[0-9]+[.)]))[^\n.!?…]{1,200}?[ \t]*(?:—|–|…|\.{3})[ \t]*(?:' . $words . ')[ \t]*[:.,;…—–\-]+[ \t]*(?=[^\s])/iu', '$1', $text);
}

/**
 * Handles of cards said by the card's title; one that stands alone in
 * brackets behind other words goes with its brackets. Pure but for the
 * callable.
 *
 * @param string $text
 * @param string $asked
 * @param array  $given ws_answer_inner_out()
 * @return string
 */
function ws_answer_inner_handles($text, $asked, $given)
{
    $handle = '(?:[cts][1-9][0-9]{0,9}|[dpvg][1-9][0-9]{0,9}\.[1-9][0-9]?)';
    $card = $given['card'] ?? null;
    $title = function ($name) use ($asked, $card) {
        return (!$card || preg_match('/(?<![\w.])' . preg_quote($name, '/') . '(?!\w)/iu', $asked)) ? null : $card($name);
    };

    $text = preg_replace_callback('/(?<=\S)[ \t]*[(\[](?:(?:card|kart)[ \t]+)?(' . $handle . ')[)\]](?!\()/iu', function ($match) use ($title) {
        return ($title($match[1]) === null) ? $match[0] : '';
    }, $text);

    return preg_replace_callback('/(?<![\w.#@\/=:\-])(\[)?(?:card[ \t]+)?(' . $handle . ')(?![\w\/]|[.\-]\w)(?(1)\])/u', function ($match) use ($title, $given) {
        $name = $title($match[2]);

        if ($name === null) {
            return $match[0];
        }

        return (trim((string) $name) !== '') ? '“' . trim((string) $name) . '”' : (string) ($given['untitled'] ?? '');
    }, $text);
}

/**
 * A record's number behind its name goes; "product:57" becomes the record's
 * tag, which is drawn by its name for whoever may open it. A number stays
 * when the person wrote it or asked for one, and when it tells apart two
 * records of one name. Pure.
 *
 * @param string $text
 * @param string $asked
 * @param array  $given ws_answer_inner_out()
 * @return string
 */
function ws_answer_inner_ids($text, $asked, $given)
{
    $kinds = (array) ($given['kinds'] ?? array());
    $said = function ($id) use ($asked) {
        return (bool) preg_match('/(?<![0-9])' . (int) $id . '(?![0-9])/', $asked);
    };

    if (preg_match('/(?<![\p{L}\p{N}_])ids?(?![\p{L}\p{N}_])|kimlik|numara/iu', $asked)) {
        return $text;
    }

    $text = preg_replace_callback('/(?<![\w<#@\/:.\-])([a-z][a-z_]{2,40}):([1-9][0-9]{0,9})(?![\w:%\/]|[.,][0-9])/u', function ($match) use ($kinds, $said) {
        return (isset($kinds[$match[1]]) && !$said($match[2])) ? '<#' . $match[1] . ':' . $match[2] . '>' : $match[0];
    }, $text);

    $bracket = '/([^\s(]+)([ \t]*\((?:record[ \t]+|kayıt[ \t]+)?ID[ \t]*[:=#]?[ \t]*([1-9][0-9]{0,9})\))/iu';

    if (!is_string($text) || !preg_match_all($bracket, $text, $matches, PREG_SET_ORDER)) {
        return $text;
    }

    $after = array();

    foreach ($matches as $match) {
        $after[mb_strtolower(trim($match[1], '*_"“”\''))][$match[3]] = true;
    }

    $labels = array();

    foreach ($kinds as $label) {
        foreach (preg_split('/\s+/u', mb_strtolower((string) $label)) as $word) {
            $labels[$word] = true;
        }
    }

    return preg_replace_callback($bracket, function ($match) use ($after, $labels, $said) {
        $word = trim($match[1], '*_"“”\'');
        $low = mb_strtolower($word);
        // A quoted name, a link, a tag or a word written as a name.
        $name = ($word !== $match[1]) || preg_match("/[\x03>\\]]$/", $word) || (preg_match('/^[\p{Lu}\p{Lt}\p{Lo}\p{N}]/u', $word) && !isset($labels[$low]));

        return ($name && (count($after[$low]) === 1) && !$said($match[3])) ? $match[1] : $match[0];
    }, $text);
}

/**
 * Times in UTC, or with their distance from it, said in the site's time.
 * Pure.
 *
 * @param string $text
 * @param string $asked
 * @param array  $given ws_answer_inner_out()
 * @return string
 */
function ws_answer_inner_times($text, $asked, $given)
{
    $zone = $given['zone'] ?? null;

    if (!($zone instanceof DateTimeZone) || preg_match('/(?<!\w)(?:UTC|GMT)(?!\w)/i', $asked)) {
        return $text;
    }

    $utc = new DateTimeZone('UTC');
    $mark = '(?:UTC|GMT)(?![\w]|[ \t]*[+\-−][ \t]*[0-9])';
    $whole = '/(?<![\w:.\-\/])([0-9]{4}-[0-9]{2}-[0-9]{2}|[0-9]{2}\.[0-9]{2}\.[0-9]{4})(?:T([0-9]{2}:[0-9]{2})(?::[0-9]{2})?(?:\.[0-9]+)?(?:Z(?!\w)|[+]00:?00(?![0-9]))|[ \t]+([0-9]{2}:[0-9]{2})(?::[0-9]{2})?[ \t]*(?:Z(?!\w)|' . $mark . '|\(' . $mark . '\)))/u';
    $bare = '/(?<![\w:.\-\/])(?<![0-9]{4}-[0-9]{2}-[0-9]{2}[ \t])(?<![0-9]{2}\.[0-9]{2}\.[0-9]{4}[ \t])(?:([0-9]{2}:[0-9]{2})([ \t]*[–—\-][ \t]*))?([0-9]{2}:[0-9]{2})[ \t]*(?:' . $mark . '|\(' . $mark . '\))/u';
    $now = (int) ($given['now'] ?? time());
    // Near a change of the clocks an hour without its day says neither side.
    $steady = (count((array) $zone->getTransitions($now - 1209600, $now + 1209600)) <= 1);
    $clocks = (count((array) $zone->getTransitions($now - 31622400, $now + 31622400)) > 1);

    $clock = (string) ($given['clock'] ?? pg_time_format_code());

    $local = function ($time, $day = '') use ($zone, $utc, $now, $clock) {
        $day = ($day !== '') ? $day : gmdate('Y-m-d', $now);
        $format = (strpos($day, '.') !== false) ? 'd.m.Y' : 'Y-m-d';
        $moment = implode('-', ($format === 'Y-m-d') ? array($day) : array_reverse(explode('.', $day))) . 'T' . $time;
        $read = DateTime::createFromFormat('!Y-m-d\TH:i', $moment, $utc);

        // 31 February or 25:00 is no time to turn.
        if (!$read || ($read->format('Y-m-d\TH:i') !== $moment)) {
            return null;
        }

        $read->setTimezone($zone);

        // The day as the answer writes days, the time as the site writes times.
        return array($read->format($format), $read->format($clock), $read->format($format) === $day, substr($read->format('Y-m-d\TH:i'), 11));
    };

    // A time with its distance from UTC, as the reading tools give it
    // (ws_ai_time_in_zone()): said without that distance.
    $text = preg_replace_callback('/(?<![\w:.\-\/])([0-9]{4}-[0-9]{2}-[0-9]{2})T([0-9]{2}:[0-9]{2})(?::[0-9]{2})?(?:\.[0-9]+)?([+\-][0-9]{2}:?[0-9]{2})(?![0-9])/', function ($match) use ($zone, $clock) {
        $read = DateTime::createFromFormat('!Y-m-d\TH:iP', $match[1] . 'T' . $match[2] . $match[3]);

        if (!$read || ($read->format('Y-m-d\TH:i') !== $match[1] . 'T' . $match[2])) {
            return $match[0];
        }

        return $read->setTimezone($zone)->format('Y-m-d ' . $clock);
    }, $text);

    // The site's time with the same time in UTC behind it.
    if ($steady) {
        $text = preg_replace_callback('/([0-9]{2}:[0-9]{2})([ \t]*\(([0-9]{2}:[0-9]{2})[ \t]*' . $mark . '\))/u', function ($match) use ($local) {
            $turned = $local($match[3]);

            return ($turned && ($turned[3] === $match[1])) ? $turned[1] : $match[0];
        }, $text);
        $lines = explode("\n", (string) $text);

        foreach ($lines as $i => $line) {
            $rest = preg_replace(array($whole, $bare), '', $line);

            // Another time on the line has no zone: only one of the two
            // would be turned. Where clocks change, a day in words (5 July)
            // may have another offset than today.
            if (($rest === $line) || !is_string($rest) || ($clocks && preg_match('/[0-9]/', $rest)) || preg_match('/(?<![0-9:])[0-9]{1,2}:[0-9]{2}(?![0-9])/', $rest)) {
                continue;
            }

            // A whole time holds a bare one, so it is turned first.
            $line = preg_replace_callback($whole, function ($match) use ($local) {
                $turned = $local(((string) ($match[3] ?? '') !== '') ? $match[3] : $match[2], $match[1]);

                return $turned ? $turned[0] . ' ' . $turned[1] : $match[0];
            }, $line);
            $lines[$i] = preg_replace_callback($bare, function ($match) use ($local) {
                $from = ($match[1] !== '') ? $local($match[1]) : null;
                $to = $local($match[3]);

                if (!$to || !$to[2] || (($match[1] !== '') && (!$from || !$from[2]))) {
                    return $match[0];
                }

                return ($from ? $from[1] . $match[2] : '') . $to[1];
            }, $line);
        }

        $text = implode("\n", $lines);
    }

    return preg_replace_callback($whole, function ($match) use ($local) {
        $turned = $local(((string) ($match[3] ?? '') !== '') ? $match[3] : $match[2], $match[1]);

        return $turned ? $turned[0] . ' ' . $turned[1] : $match[0];
    }, $text);
}

/**
 * Has an answer anything ws_answer_inner_out() would look at? Pure.
 *
 * @param string $text
 * @return bool
 */
function ws_answer_inner_found($text)
{
    return (bool) preg_match('/(?<!\w)(?:[ctsdpvg][1-9][0-9]*|UTC|GMT)(?!\w)|\(\s*(?:record\s+|kayıt\s+)?ID\W*[0-9]|(?<!\w)[a-z][a-z_]{2,40}:[1-9]|[0-9]:[0-9]{2}(?:\.[0-9]+)?(?:Z|\+00)|[0-9]T[0-9]{2}:[0-9]{2}[0-9:.]*[+\-][0-9]{2}|(?:—|–|…|\.{3})\s*(?:let me|scratch that|düzeltiyorum|baştan|yeniden|yanlış)/iu', (string) $text);
}

/**
 * What a card of the person's own talk is called to them: a change by its
 * kind and record, anything else by its title. '' for a card without one,
 * null when the handle is no card of theirs.
 *
 * @param array  $asker   ws_ai_viewer()
 * @param array  $channel their talk
 * @param string $handle
 * @return string|null
 */
function ws_answer_inner_card($asker, $channel, $handle)
{
    $card = ws_ai_card_read($asker, $channel, $handle);

    if (!$card) {
        return null;
    }

    $parsed = ws_ai_card_handle_parse($handle);

    if ($parsed['letter'] !== 'c') {
        return in_array($card['kind'], array('document', 'task', 'page change'), true) ? (string) $card['title'] : (string) ($card['file']['name'] ?? '');
    }

    $change = db_item("SELECT record_type, record_id, fields FROM ws_ai_changes WHERE id = '" . (int) $parsed['id'] . "'");
    $type = (string) ($change['record_type'] ?? '');
    $label = (string) (ws_change_types()[$type]['label'] ?? '');
    $id = (int) ($change['record_id'] ?? 0);

    if ($id > 0) {
        $name = ws_answer_record_name($asker, $type, $id);

        return ($name !== '') ? $name : $label;
    }

    $fields = json_decode((string) ($change['fields'] ?? ''), true);
    $values = array();

    foreach (is_array($fields) ? $fields : array() as $field => $value) {
        // A change is kept as a list of name, from and to.
        if (is_array($value) && array_key_exists('to', $value)) {
            $field = $value['name'] ?? $field;
            $value = $value['to'];
        }

        $values[(string) $field] = $value;
    }

    $kind = ws_change_types()[$type] ?? array();
    $names = array();

    foreach ($values as $field => $value) {
        $column = $kind ? (ws_change_field($kind, (string) $field)[3] ?? '') : '';

        if (is_scalar($value) && ($column !== '') && in_array($column, $kind['names'] ?? array(), true)) {
            $names[$column] = $value;
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');
    $name = ws_change_card_name($type, ws_change_is_submission($type) ? $names + $values : $names);

    return ($name !== '') ? mb_substr($name, 0, 80) : $label;
}

/**
 * An assistant's answer as its person reads it, without what only the
 * assistant works with.
 *
 * @param string $text
 * @param int    $asker_id   the person who asked, 0 for nobody
 * @param int    $channel_id where the answer is written, 0 for none
 * @return string
 */
function ws_answer_inner_said($text, $asker_id, $channel_id)
{
    $asker_id = (int) $asker_id;
    $channel_id = (int) $channel_id;

    if (($asker_id <= 0) || !ws_answer_inner_found($text)) {
        return (string) $text;
    }

    ws_ai_cards_load();
    $channel = ($channel_id > 0) ? ws_channel($channel_id) : null;
    $own = is_array($channel) && ws_channel_is_assistant_talk($channel) && ((int) $channel['created_by'] === $asker_id);
    $asker = ws_ai_viewer($asker_id);
    // With the parts it goes on from: a card of theirs is called by its name too.
    $whole = function ($talk) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_continue.php');

        return ((int) ($talk['era_continues'] ?? 0) > 0) ? array('parts' => ws_talk_parts_all((int) $talk['id'])) + $talk : $talk;
    };
    $talks = $own ? array($whole($channel)) : null;

    // What the person wrote is theirs to read back: their last lines here,
    // and what is asked from a note.
    $asked = array_merge(
        (array) db_values("SELECT body FROM ws_messages WHERE channel_id = '" . $channel_id . "' AND sender_kind = 'user' AND sender_id = '" . $asker_id . "' ORDER BY id DESC LIMIT 6"),
        (array) db_values("SELECT note_text FROM ws_ai_requests WHERE channel_id = '" . $channel_id . "' AND requested_by = '" . $asker_id . "' AND status IN ('queued', 'sent', 'running') ORDER BY id DESC LIMIT 6")
    );
    $kinds = array();

    foreach (ws_change_types() as $type => $kind) {
        $kinds[$type] = (string) ($kind['label'] ?? '');
    }

    return ws_answer_inner_out($text, array(
        'asked'    => implode("\n", array_map('strval', $asked)),
        'kinds'    => $kinds,
        'zone'     => new DateTimeZone(date_default_timezone_get()),
        'now'      => time(),
        'untitled' => lang('the card'),
        'card'     => function ($handle) use ($asker, $asker_id, $own, $whole, &$talks) {
            if (!$asker) {
                return null;
            }

            if ($talks === null) {
                $talks = array();

                // The person's own talks, those they last asked in first.
                $asked_in = db_values("SELECT channel_id FROM ws_ai_requests WHERE requested_by = '" . $asker_id . "' AND channel_id > 0 ORDER BY id DESC LIMIT 200");

                foreach (array_slice(array_unique((array) $asked_in), 0, 30) as $id) {
                    $talk = ws_channel((int) $id);

                    if (is_array($talk) && ws_channel_is_assistant_talk($talk) && ((int) $talk['created_by'] === $asker_id)) {
                        $talks[] = $whole($talk);
                    }
                }

                $talks = array_slice($talks, 0, 10);
            }

            foreach ($talks as $talk) {
                $title = ws_answer_inner_card($asker, $talk, $handle);

                if ($title !== null) {
                    // Others read a channel: a card of the person's own talk
                    // is not named there.
                    return $own ? $title : '';
                }
            }

            return null;
        },
    ));
}
