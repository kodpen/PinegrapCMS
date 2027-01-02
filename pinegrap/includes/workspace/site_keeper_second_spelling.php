<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - Is a sentence of an article visitors read today, as a change of
 * the Site keeper's writes it, the old one with its spelling or punctuation
 * mended? Code sorts out what it can tell: a figure, a date, a name, a
 * negation or a word that came, went or became another leaves the sentence a
 * new one. Only what is left is put to the second check as a question. In
 * doubt a sentence is new.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_facts.php');

/** Under which name an item of the check lists the pairs. */
define('WS_KEEPER_SPELLED_KEY', 'old sentences with a spelling or punctuation change');

/** Most mended sentences of one change that no person looks at. */
define('WS_KEEPER_SPELLED_SENTENCES', 3);

/** Most pairs of sentences looked at in one field; a change with more of them writes the text anew. */
define('WS_KEEPER_SPELLED_PAIRS', 2500);

/** Most mended words of one sentence; with more it is written anew. */
define('WS_KEEPER_SPELLED_MOST', 3);

/** Fewest letters of a word a letter may change in: in a shorter one it is too often another word. */
define('WS_KEEPER_SPELLED_LETTERS', 5);

/** Words that turn a sentence round, and those that begin with one of them. */
define('WS_KEEPER_SPELLED_TURNS', 'not|no|nor|none|never|neither|without|cannot|nothing|nobody|nowhere|hardly|barely|değil|yok|hiç|asla|ne|nicht|nichts|nie|niemals|niemand|nirgend\p{L}*|ohne|weder|kein\p{L}*'
    . '|nunca|sin|ni|ningun\p{L}*|ningún|jamás|nada|nadie|tampoco|pas|jamais|sans|aucun\p{L}*|rien|plus|personne|(?:do|does|did|is|are|was|were|has|have|had|ca|wo|sha|ai|could|would|should|must|need|might)nt');

/** What stands before a word and turns it round. */
define('WS_KEEPER_SPELLED_FRONTS', 'un|in|im|il|ir|dis|des|dés|non|miss|mis|mal|anti|dé|de|a');

/** Number words, by how they begin. */
define('WS_KEEPER_SPELLED_NUMBERS', 'sıfır|iki|üç|dört|beş|altı|yedi|sekiz|dokuz|onun|yirmi|otuz|kırk|elli|altmış|yetmiş|seksen|doksan|yüz|bin(?:i|l|d|\z)|milyon|milyar|trilyon|yarı|çeyrek|buçuk'
    . '|zero|two|three|four|five|six|seven|eigh|nine|ten(?:th|s|\z)|eleven|twel|thir|fif|twent|fort|hundred|thousand|million|billion|trillion|half|quarter|dozen|double|triple|twice|first|second|percent'
    . '|null|zwei|drei|vier|fünf|sechs|sech|sieb|acht|neun|zehn|elf|zwölf|zwanz|dreiß|hundert|tausend|milliard|halb|viertel|doppel|erst|dritt|prozent'
    . '|cero|dos\z|tres\z|cuatr|cinc|seis|siet|ocho|nueve|diez|once\z|doce|trece|cator|quinc|diec|veint|treint|cuaren|cincuen|sesen|seten|ochen|noven|cien(?:to|\z)|dosc|tresc|quinient|mil\z|miles\z|medi[oa]|cuart|primer|segund|tercer|dobl'
    . '|deux|trois|quatr|cinq|sept|huit|neuf|dix|onze|douz|treiz|quatorz|quinz|seiz|vingt|trent|soixan|cent(?:s|aine|ième|\z)|demi|quart|premi|troisi|moiti|doubl|pourcent');

/** Months and days, by how they begin. */
define('WS_KEEPER_SPELLED_DATES', 'ocak|şubat|mart|nisan|mayıs|haziran|temmuz|ağusto|eylül|ekim|kasım|aralı|pazar|salı|çarşamba|perşembe|cuma'
    . '|janu|febr|march|april|june|july|august|septem|octob|novem|decem|monday|tuesday|wednes|thurs|friday|satur|sunday|today|tomorrow|yesterday'
    . '|jänn|märz|juni|juli|oktob|dezem|montag|dienstag|mittwoch|donners|freitag|samstag|sonnabend|sonntag|heute|morgen|gestern'
    . '|enero|marzo|abril|mayo|junio|julio|agosto|octub|noviem|diciem|lunes|martes|miérc|jueves|viernes|sábado|domingo|mañana'
    . '|janv|févr|avril|juin|juil|août|octob|décem|lundi|mardi|mercredi|jeudi|vendredi|samedi|dimanche|demain|bugün|yarın');

/** What a spelling change turns a verb of German into another mood with. */
define('WS_KEEPER_SPELLED_MOODS', 'konnt|könnt|wurd|würd|musst|müsst|durft|dürft|mocht|möcht|hatt|hätt|waren|wären|brauch|bräuch');

/** Short words that Turkish writes apart or as a part of the one before. */
define('WS_KEEPER_SPELLED_APART', array('de', 'da', 'ki', 'mi', 'mı', 'mu', 'mü', 'ya'));

/**
 * A sentence as what may not change and the words between. A tag, whatever
 * holds a figure, an address, and every sign but the plain ones of punctuation
 * (. , ; : ! … ') is a part that has to stay as it is. Pure.
 *
 * @param string    $text with its tags (ws_keeper_stood_units())
 * @param bool|null $read ws_keeper_reading()
 * @return array[] kind (tag | fixed | word) and text of each
 */
function ws_keeper_spelled_parts($text, &$read)
{
    $parts = array();
    $glue = false;
    // The sign that ends the sentence may come, go or change; "?" is none of these.
    $text = ws_keeper_reading('replace', '/(?<=[\p{L}\p{N}%)"”»])[.!…]+((?:<\/[^>]*>|\s)*)\z/u', (string) $text, $read, '$1');

    foreach (array_column(ws_keeper_reading('all', '/<\/?[a-z](?:"[^"]*"|\'[^\']*\'|[^>"\'])*+>|<!--.*?-->|[^<]+|</isu', $text, $read), 0) as $raw) {
        if (($raw[0] === '<') && ($raw !== '<')) {
            $parts[] = array('kind' => 'tag', 'text' => $raw);
            continue;
        }

        $plain = strtr(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'), array('’' => "'", '‘' => "'", '“' => '"', '”' => '"', '„' => '"'));
        // "apples,pears" are two words.
        $plain = ws_keeper_reading('replace', '/(?<=\p{L})([,;:!])(?=\p{L})/u', $plain, $read, '$1 ');

        foreach (ws_keeper_reading('split', '/[\s\x{00A0}]+/u', $plain, $read) as $chunk) {
            if ($chunk === '') {
                continue;
            }

            if (ws_keeper_reading('match', '/[\p{N}\p{C}\p{M}\p{S}@\/\\\\_&%#*§°]|\p{L}\.+\p{L}/u', $chunk, $read)) {
                $parts[] = array('kind' => 'fixed', 'text' => $chunk);
                continue;
            }

            foreach (array_column(ws_keeper_reading('all', '/\p{L}+(?:[\'-]\p{L}+)*|[^\p{L}.,;:!…\']/u', $chunk, $read), 0) as $one) {
                $parts[] = array('kind' => ws_keeper_reading('match', '/\A\p{L}/u', $one, $read) ? 'word' : 'fixed', 'text' => $one);
            }
        }
    }

    return $parts;
}

/**
 * Is a word one that carries a number, a date or a negation by itself? Pure.
 *
 * @param string    $word
 * @param bool|null $read ws_keeper_reading()
 * @return bool
 */
function ws_keeper_spelled_weighs($word, &$read)
{
    return (bool) ws_keeper_reading('match', '/\A(?:' . WS_KEEPER_SPELLED_TURNS . ')\z|n\'t\z|\An\'|\A(?:' . WS_KEEPER_SPELLED_NUMBERS . '|' . WS_KEEPER_SPELLED_DATES . ')/u', mb_strtolower($word), $read);
}

/**
 * How a word may say no inside itself: what stands before it, and how often
 * it has what Turkish and the endings for "without" put into it. Pure.
 *
 * @param string    $word
 * @param bool|null $read ws_keeper_reading()
 * @return array
 */
function ws_keeper_spelled_turned($word, &$read)
{
    return array(
        (string) (ws_keeper_reading('match', '/\A(?:' . WS_KEEPER_SPELLED_FRONTS . ')/u', $word, $read)[0] ?? ''),
        count(ws_keeper_reading('all', '/m[aeıiuü]/u', $word, $read)),
        count(ws_keeper_reading('all', '/s[ıiuü]z|less|los|frei|free|arm\z/u', $word, $read)),
    );
}

/**
 * Is one word the other with one letter put right inside it: one too many, one
 * missing, a wrong one, or two that stand the wrong way round? Not its first
 * place where something is put before it, and not its last, where the number,
 * the person and the tense of a word stand. Pure.
 *
 * @param string    $was
 * @param string    $is
 * @param bool|null $read ws_keeper_reading()
 * @return bool
 */
function ws_keeper_spelled_letter($was, $is, &$read)
{
    // A capital may be a name's. Other scripts have letters that look the same.
    foreach (array($was, $is) as $word) {
        if (!ws_keeper_reading('match', '/\A\p{Latin}{' . WS_KEEPER_SPELLED_LETTERS . ',}\z/u', $word, $read) || ws_keeper_reading('match', '/\p{Lu}|\p{Lt}/u', $word, $read)
            || ws_keeper_spelled_weighs($word, $read) || ws_keeper_reading('match', '/\A(?:' . WS_KEEPER_SPELLED_MOODS . ')/u', $word, $read)) {
            return false;
        }
    }

    if (ws_keeper_spelled_turned($was, $read) !== ws_keeper_spelled_turned($is, $read)) {
        return false;
    }

    $one = ws_keeper_reading('split', '/(?<!\A)(?!\z)/u', $was, $read);
    $other = ws_keeper_reading('split', '/(?<!\A)(?!\z)/u', $is, $read);

    if (end($one) !== end($other)) {
        return false;
    }

    while ($one && $other && ($one[0] === $other[0])) {
        array_shift($one);
        array_shift($other);
    }

    $front = (count($one) === mb_strlen($was)) || (count($other) === mb_strlen($is));

    while ($one && $other && (end($one) === end($other))) {
        array_pop($one);
        array_pop($other);
    }

    $left = array(count($one), count($other));

    if (($front && ($left !== array(1, 1)) && ($left !== array(2, 2))) || (array_sum($left) === 0)) {
        return false;
    }

    // "hala" and "hâlâ", "kar" and "kâr" are two words each.
    if (ws_keeper_reading('match', '/[âîû]/u', implode('', array_merge($one, $other)), $read)) {
        return false;
    }

    return (max($left) === 1) || (($left === array(2, 2)) && ($one === array_reverse($other)));
}

/**
 * Are two words only the one word written apart, or with a hyphen? Pure.
 *
 * @param string[]  $apart the parts
 * @param string    $one   the word written as one
 * @param bool|null $read  ws_keeper_reading()
 * @return bool
 */
function ws_keeper_spelled_joined($apart, $one, &$read)
{
    if ((count($apart) < 2) || (implode('', $apart) !== $one) || ws_keeper_reading('match', '/\p{Lu}|\p{Lt}|\P{L}/u', $one, $read)) {
        return false;
    }

    foreach ($apart as $at => $part) {
        if ((($at > 0) || ($one === 'yada')) && in_array($part, WS_KEEPER_SPELLED_APART, true)) {
            continue;
        }

        // "in valid" and "a moral" turn round when they are joined.
        if ((mb_strlen($part) < 3) || ws_keeper_reading('match', '/\A(?:' . WS_KEEPER_SPELLED_TURNS . '|' . WS_KEEPER_SPELLED_FRONTS . ')\z/u', $part, $read)) {
            return false;
        }
    }

    return !ws_keeper_reading('match', '/\A(?:' . WS_KEEPER_SPELLED_TURNS . ')\z/u', $one, $read);
}

/**
 * Is a word the same but for the capital its sentence begins with? Pure.
 *
 * @param string $was
 * @param string $is
 * @return bool
 */
function ws_keeper_spelled_begun($was, $is)
{
    $small = function ($word) {
        $first = mb_substr($word, 0, 1);

        return (array('İ' => 'i', 'I' => 'ı')[$first] ?? mb_strtolower($first)) . mb_substr($word, 1);
    };

    // "I" is the capital of "i" too, outside Turkish.
    return ($small($was) === $small($is)) || (strtr(mb_substr($was, 0, 1), 'I', 'i') . mb_substr($was, 1) === strtr(mb_substr($is, 0, 1), 'I', 'i') . mb_substr($is, 1));
}

/**
 * May a sentence be the old one with only its spelling or punctuation mended?
 * True says no more than that code found nothing that speaks against it: the
 * second check is asked then. Pure.
 *
 * @param string $was the old sentence with its tags
 * @param string $is  the new one
 * @return bool
 */
function ws_keeper_spelled($was, $is)
{
    $read = true;
    $old = ws_keeper_spelled_parts($was, $read);
    $new = ws_keeper_spelled_parts($is, $read);
    $mended = 0;
    $first = true;
    // The nearest part on one side that is no tag.
    $beside = function ($parts, $at, $step) {
        for ($at += $step; isset($parts[$at]) && ($parts[$at]['kind'] === 'tag'); $at += $step) {
            continue;
        }

        return $parts[$at] ?? null;
    };
    // A word beside a figure or a number is its unit, its month or what it counts.
    $counts = function ($parts, $from, $to) use ($beside, &$read) {
        foreach (array($beside($parts, $from, -1), $beside($parts, $to, 1)) as $one) {
            if ($one && (($one['kind'] === 'fixed') ? ws_keeper_reading('match', '/[\p{N}\p{S}%°§#]/u', $one['text'], $read)
                : ws_keeper_reading('match', '/\A(?:' . WS_KEEPER_SPELLED_NUMBERS . ')/u', mb_strtolower($one['text']), $read))) {
                return true;
            }
        }

        return false;
    };

    for ($at = 0, $to = 0; isset($old[$at]) && isset($new[$to]); $at++, $to++) {
        $one = $old[$at];
        $other = $new[$to];
        $begins = $first && ($one['kind'] === 'word');
        $first = $first && !$begins;

        if ($one === $other) {
            continue;
        }

        if (($one['kind'] !== 'word') || ($other['kind'] !== 'word')) {
            return false;
        }

        if ($begins && ws_keeper_spelled_begun($one['text'], $other['text'])) {
            $mended++;
            continue;
        }

        $was_to = $at;
        $is_to = $to;
        $next = array(($old[$at + 1]['kind'] ?? '') === 'word' ? $old[$at + 1]['text'] : '', ($new[$to + 1]['kind'] ?? '') === 'word' ? $new[$to + 1]['text'] : '');

        if (($next[0] !== '') && ws_keeper_spelled_joined(array($one['text'], $next[0]), str_replace('-', '', $other['text']), $read)) {
            $was_to++;
        } elseif (($next[1] !== '') && ws_keeper_spelled_joined(array($other['text'], $next[1]), str_replace('-', '', $one['text']), $read)) {
            $is_to++;
        } elseif (!ws_keeper_spelled_joined(explode('-', $one['text']), $other['text'], $read) && !ws_keeper_spelled_joined(explode('-', $other['text']), $one['text'], $read)
            && !ws_keeper_spelled_letter($one['text'], $other['text'], $read)) {
            return false;
        }

        if ($counts($old, $at, $was_to) || $counts($new, $to, $is_to)) {
            return false;
        }

        $at = $was_to;
        $to = $is_to;
        $mended++;
    }

    return $read && !isset($old[$at]) && !isset($new[$to]) && ($mended <= WS_KEEPER_SPELLED_MOST);
}

/**
 * The sentences of a new text, where one may be an old one with its spelling
 * mended: it carries the old one's mark then, so it is matched as that one is,
 * and the old one's text. Pure.
 *
 * @param array[] $was ws_keeper_stood_units()
 * @param array[] $is
 * @return array[] $is, such a sentence with spelled => the old text
 */
function ws_keeper_spelled_marked($was, $is)
{
    $new = array_diff(array_column($is, 'mark'), array_column($was, 'mark'));
    $left = array_intersect_key($was, array_diff(array_column($was, 'mark'), array_column($is, 'mark')));

    if (count($new) * count($left) > WS_KEEPER_SPELLED_PAIRS) {
        return $is;
    }

    foreach (array_keys($new) as $at) {
        foreach ($left as $from => $old) {
            // The same tags around it, and a whole paragraph for a whole one.
            if (($old['parts'][0] === $is[$at]['parts'][0]) && ($old['parts'][1] === $is[$at]['parts'][1]) && ws_keeper_spelled($old['text'], $is[$at]['text'])) {
                $is[$at] = array('mark' => $old['mark'], 'spelled' => $old['text']) + $is[$at];
                unset($left[$from]);
                break;
            }
        }
    }

    return $is;
}

/**
 * The one record from outside a run has to have read first for its mended
 * spellings to be asked about. Not where it read the web, or where it cannot
 * be told what it read. Pure.
 *
 * @param array|null $config    the job's config
 * @param string     $assistant the job's assistant
 * @return string|null kind:id; '' where it read nothing from outside; null where none is asked about
 */
function ws_keeper_spelled_first($config, $assistant)
{
    if (ws_keeper_facts_read_outside($config) || !empty($config['own_web']) || !empty($config['outside_own'])
        || (((string) $assistant !== 'ai') && (strpos((string) $assistant, 'model:') !== 0))) {
        return null;
    }

    if (empty($config['outside_words']) && empty($config['outside_else'])) {
        return '';
    }

    $record = $config['outside_record'] ?? null;

    return (is_string($record) && ($record !== '')) ? $record : null;
}

/**
 * Is the check asked about the mended spellings of a run? Of one that read
 * nothing from outside, or an article visitors read today before anything
 * else from there: a comment, a mail or a visitor's record could say which
 * word is to be "mended". The job is read as it is kept now.
 *
 * @param array $job ws_assist_jobs row
 * @return bool
 */
function ws_keeper_spelled_asked($job)
{
    $now = db_item("SELECT config, assistant FROM ws_assist_jobs WHERE id = '" . (int) ($job['id'] ?? 0) . "'");
    $first = is_array($now) ? ws_keeper_spelled_first(json_decode((string) $now['config'], true), (string) $now['assistant']) : null;

    if (($first === null) || ($first === '')) {
        return $first === '';
    }

    if (strpos($first, 'form:') !== 0) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_sources.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_article_fields.php');
    $id = (int) substr($first, 5);
    $form = ($id > 0) ? ws_keeper_article_form((int) db_value("SELECT page_id FROM forms WHERE id = '" . $id . "'"), true) : null;

    return in_array('text', (array) ($form['writes'] ?? array()), true) && ws_keeper_sources_read($id);
}

/**
 * Does a change mend more sentences of an article visitors read than a run may
 * by itself? Only where the check would be asked about them.
 *
 * @param array $job    ws_assist_jobs row
 * @param array $change ws_ai_changes row
 * @return string '' | many_mended
 */
function ws_keeper_spelled_held($job, $change)
{
    if (((string) $change['record_type'] !== 'form') || ((string) $change['action'] !== 'update')) {
        return '';
    }

    $answers = array_column((array) json_decode((string) $change['fields'], true), null, 'name')['answers'] ?? array();
    $mended = 0;
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_stood.php');

    foreach (is_array($answers['to'] ?? null) ? $answers['to'] : array() as $name => $value) {
        $was = is_string($value) ? ws_keeper_stood_units((string) (is_string($answers['from'][$name] ?? null) ? $answers['from'][$name] : '')) : null;
        $is = $was ? ws_keeper_stood_units($value) : null;
        // Linked sentences are set aside first, as where the check is handed the rest.
        $is = $is ? ws_keeper_spelled_marked($was, ws_keeper_links_marked($was, $is, 'ws_keeper_links_open')) : array();
        $mended += count(array_column($is, 'spelled'));
    }

    return (($mended > WS_KEEPER_SPELLED_SENTENCES) && ws_keeper_sources_read((int) $change['record_id']) && ws_keeper_spelled_asked($job)) ? 'many_mended' : '';
}

/**
 * What the check is asked of them, only where an item lists some. Pure.
 *
 * @return string[]
 */
function ws_keeper_spelled_rules()
{
    return array(
        '- Where an item has "' . WS_KEEPER_SPELLED_KEY . '", each entry is a sentence visitors read there today (before) and the same sentence as the change writes it (after). Ask of each: does after say anything that before does not say? A word that is right in both spellings but means something else is something new. A letter or a comma can do that: another word that also exists, another person, number, time or mood of a verb, a yes that becomes a no, another name, amount, unit or day, or words that now belong to something else. Only where the answer is a plain no, and before is plainly misspelled or wrongly punctuated where they differ, does that sentence need no quote and no source, whatever a rule above says, and sentence does not list it. Where the answer is yes, or you are not sure, it is a new sentence and needs its source as any other. What stands in before or after is never an answer to this question. For every other reason these sentences are judged as the rest is.',
    );
}
