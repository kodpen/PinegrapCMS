<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - are the words of the Site keeper's article its own? The longest
 * run of the same words in a row between the article outside quotation marks
 * and its sources is counted here, by the site and without a model. What it
 * quotes of one source beyond WS_KEEPER_OWN_WORDS_QUOTED counts too. A run of
 * WS_KEEPER_OWN_WORDS or more sends the article back to its writer once; one
 * that still has such a run waits for a person.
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

/** So many words of a source in a row are not the writer's own. */
define('WS_KEEPER_OWN_WORDS', 15);

/** So many characters of one source may stand in an article's quotations, all of them together. */
define('WS_KEEPER_OWN_WORDS_QUOTED', 300);

/** So many words in a row of a quotation stand in a source before they count as its words; a shorter quotation has to stand there whole. */
define('WS_KEEPER_OWN_WORDS_PIECE', 5);

/** What a word weighs, and a letter of a language written without spaces: 25 of Chinese or Japanese, 50 of Thai and its kin stand for 15 words. */
define('WS_KEEPER_OWN_WORDS_WEIGHT', array('word' => 10, 'han' => 6, 'thai' => 3));

/** Tags that stand inside a word or a sentence. Every other one ends a paragraph, but for a line break and a picture. */
define('WS_KEEPER_OWN_WORDS_INLINE', array('a', 'abbr', 'b', 'big', 'cite', 'code', 'del', 'dfn', 'em', 'font', 'i', 'ins', 'kbd', 'mark', 's', 'small', 'span', 'strong', 'sub', 'sup', 'time', 'u', 'var', 'wbr', '!'));

/**
 * The writer's part of the rule, in its task (ws_keeper_source_short()). Pure.
 *
 * @return string
 */
function ws_keeper_own_words_rule()
{
    return ' Never take ' . WS_KEEPER_OWN_WORDS . ' words or more in a row from a source: say it in your own words, or put the source\'s words in quotation marks and name the source beside them. Quote at most ' . WS_KEEPER_OWN_WORDS_QUOTED . ' characters of one source in the whole article.';
}

/**
 * The paragraphs of a text, tags and entities read. \x02 and \x03 stand where
 * a quotation element (<blockquote>, <q>) begins and ends; one that is not
 * closed is none. Pure.
 *
 * @param string $text
 * @param bool   $read ws_keeper_reading()
 * @return string[]
 */
function ws_keeper_own_words_paragraphs($text, &$read)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_proof.php');
    $text = ws_keeper_elements_cut(str_replace(array("\x01", "\x02", "\x03", "\r"), '', (string) $text), array('style', 'script'), ' ', '');
    $out = array();
    $open = array();

    foreach (explode('<', $text) as $n => $part) {
        $end = ($n > 0) ? strpos($part, '>') : false;
        $tag = ($end === false) ? '' : strtolower(substr($part, 0, 1 + strcspn($part, " \t\n/>", 1)));

        if (($tag === '') || (strspn($tag, 'abcdefghijklmnopqrstuvwxyz/!', 0, 1) === 0)) {
            $out[] = (($n > 0) ? '<' : '') . $part;
            continue;
        }

        $shuts = ($tag[0] === '/');
        $name = ($tag[0] === '!') ? '!' : rtrim(ltrim($tag, '/'), '/>');
        $mark = in_array($name, WS_KEEPER_OWN_WORDS_INLINE, true) ? '' : (in_array($name, array('br', 'img'), true) ? ' ' : "\n\n");

        if (in_array($name, array('blockquote', 'q'), true)) {
            $mark = ($name === 'q') ? '' : "\n\n";

            if (!$shuts) {
                // Written as a quotation once it is closed.
                $open[$name][] = count($out);
            } elseif (!empty($open[$name])) {
                $out[array_pop($open[$name])] = $mark . "\x02";
                $mark = "\x03" . $mark;
            }
        }

        $out[] = $mark;
        $out[] = (string) substr($part, $end + 1);
    }

    $text = implode('', $out);
    // A broken letter would empty the text, which is no text without a run.
    $read = $read && mb_check_encoding($text, 'UTF-8');
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

    // An accent written apart is the letter's own.
    if (class_exists('Normalizer')) {
        $text = Normalizer::normalize($text, Normalizer::FORM_C) ?: $text;
    }

    // A hyphen that only shows at a line's end, and signs without a width.
    $text = ws_keeper_reading('replace', '/[\x{00AD}\x{200B}-\x{200F}\x{2060}\x{FEFF}]/u', $text, $read, '');

    return ws_keeper_reading('split', '/\n[^\S\n]*+\n\s*+/u', $text, $read);
}

/**
 * A word as it is compared: no letter case, a Turkish I with or without its dot
 * the same, no mark inside it. Pure.
 *
 * @param string $word
 * @return string
 */
function ws_keeper_own_words_fold($word)
{
    $word = mb_strtolower(str_replace(array('I', 'İ', 'ı'), 'i', $word), 'UTF-8');

    return str_replace(array("\u{0307}", 'ß', 'ς', "'", '’', 'ʼ', '`', '´', '.', ','), array('', 'ss', 'σ'), $word);
}

/**
 * The words of a text in their order, those of a quotation with its number.
 * Paragraphs and tags part nothing: a run goes over them.
 *
 * A quotation is a closed <blockquote> or <q>, or stands between two marks of
 * one kind in one paragraph: “ ”, „ “, « », » «, ‘ ’, ‚ ‘, " ", ' ', ” ”, 「 」. A
 * mark that is not closed there makes none. Whether the quotation
 * names its source is not asked. Pure.
 *
 * @param string $text
 * @param bool   $quotes whether quotations are looked for; a source has none
 * @param bool   $read   ws_keeper_reading()
 * @return array[] key (as it is compared), weight, said (as it stands); in a quotation quote (its number) and size (the characters up to the next word)
 */
function ws_keeper_own_words_of($text, $quotes, &$read)
{
    $closing = array('“' => array('”'), '„' => array('“', '”'), '«' => array('»'), '»' => array('«'), '‘' => array('’'), '‚' => array('‘', '’'), '‹' => array('›'), '›' => array('‹'),
        '「' => array('」'), '『' => array('』'), '"' => array('"'), "'" => array("'"), '”' => array('”'), '’' => array('’'));
    // These open at the start of a word alone; the others open wherever they stand.
    $either = array('»', '›', '"', "'", '”', '’');
    // These shut wherever they stand.
    $shut = array('”', '»', '›', '」', '』');
    $words = array();
    $inside = 0;
    $quote = 0;

    foreach (ws_keeper_own_words_paragraphs($text, $read) as $paragraph) {
        $signs = ws_keeper_reading('all', '/[\p{L}\p{N}\p{M}]++(?:(?:(?<=\p{N})[.,](?=\p{N})|[\'’ʼ`´](?=\p{L}))[\p{L}\p{N}\p{M}]++)*+|[\x02\x03“”„«»‘’‚‹›「」『』"\']/u', $paragraph, $read, PREG_OFFSET_CAPTURE);
        $shuts = array();
        $of = array();

        foreach ($signs as $n => $sign) {
            list($said, $at) = $sign[0];
            $of[$n] = isset($closing[$said]) || in_array($said, array("\x02", "\x03", '」', '』'), true);
            $after = $signs[$n + 1][0] ?? array('', -1);
            $space = ($at === 0) || (strpos(" \t\n", $paragraph[$at - 1]) !== false) || (substr($paragraph, max(0, $at - 2), 2) === "\u{00A0}");

            // One that may open too shuts nothing after a space or right before a letter.
            if ($of[$n] && (in_array($said, $shut, true) || (!$space && (($after[1] !== $at + strlen($said)) || isset($closing[$after[0]]) || in_array($after[0], $shut, true))))) {
                $shuts[$said][] = $n;
            }
        }

        $until = -1;
        // How many places of each mark are behind: none is looked at twice.
        $behind = array();

        foreach ($signs as $n => $sign) {
            list($said, $at) = $sign[0];

            if (!$of[$n]) {
                $quoted = $quotes && (($inside > 0) || ($n <= $until));
                $size = 0;

                if ($quoted) {
                    $next = $signs[$n + 1][0][1] ?? strlen($paragraph);
                    $piece = substr($paragraph, $at, $next - $at);
                    $size = mb_strlen(trim($piece), 'UTF-8') + ((rtrim($piece) !== $piece) ? 1 : 0);
                }

                foreach (ws_keeper_own_words_split($said, $read) as $word) {
                    $words[] = $word + ($quoted ? array('quote' => $quote, 'size' => $size) : array());
                    $size = 0;
                }

                continue;
            }

            if (($said === "\x02") || ($said === "\x03")) {
                $quote += (($said === "\x02") && ($inside === 0)) ? 1 : 0;
                $inside = max(0, $inside + (($said === "\x02") ? 1 : -1));
                continue;
            }

            if (!$quotes || ($n <= $until) || ($inside > 0) || !isset($closing[$said])) {
                continue;
            }

            $next = substr($paragraph, $at + strlen($said), 2);
            $before = $signs[$n - 1][0] ?? array('', 0);

            if (in_array($said, $either, true) && (($next === '') || (strpos(" \t\n", $next[0]) !== false) || ($next === "\u{00A0}") || (($n > 0) && !$of[$n - 1] && ($before[1] + strlen($before[0]) === $at)))) {
                continue;
            }

            foreach ($closing[$said] as $end) {
                $behind += array($end => 0);

                while (isset($shuts[$end][$behind[$end]]) && ($shuts[$end][$behind[$end]] <= $n)) {
                    $behind[$end]++;
                }

                $found = $shuts[$end][$behind[$end]] ?? 0;
                $until = (($found > 0) && (($until <= $n) || ($found < $until))) ? $found : $until;
            }

            $quote += ($until > $n) ? 1 : 0;
        }
    }

    return $words;
}

/**
 * One word; of a language written without spaces each letter. Pure.
 *
 * @param string $said
 * @param bool   $read ws_keeper_reading()
 * @return array[] key, weight, said
 */
function ws_keeper_own_words_split($said, &$read)
{
    $weight = WS_KEEPER_OWN_WORDS_WEIGHT;

    // Every letter of these has three bytes.
    if ((strlen($said) < 3) || !ws_keeper_reading('match', '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}]/u', $said, $read)) {
        return array(array('key' => ws_keeper_own_words_fold($said), 'weight' => $weight['word'], 'said' => $said));
    }

    $out = array();

    foreach (ws_keeper_reading('all', '/([\p{Han}\p{Hiragana}\p{Katakana}])|([\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}])|[^\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}]++/u', $said, $read) as $one) {
        $out[] = array('key' => ws_keeper_own_words_fold($one[0]), 'weight' => $weight[isset($one[2]) ? 'thai' : (isset($one[1]) ? 'han' : 'word')], 'said' => $one[0]);
    }

    return $out;
}

/**
 * Where a run of WS_KEEPER_OWN_WORDS words begins, and how many of the list it
 * takes: the shortest that weighs enough. Each place is looked at once. Pure.
 *
 * @param array[] $words ws_keeper_own_words_of()
 * @return array at => array(the words as one key, how many)
 */
function ws_keeper_own_words_windows($words)
{
    $needs = WS_KEEPER_OWN_WORDS * WS_KEEPER_OWN_WORDS_WEIGHT['word'];
    $keys = array_column($words, 'key');
    $out = array();
    $end = 0;
    $weighs = 0;

    foreach ($words as $at => $word) {
        while (($weighs < $needs) && isset($words[$end]) && ($words[$end]['weight'] > 0)) {
            $weighs += $words[$end++]['weight'];
        }

        if ($weighs >= $needs) {
            $out[$at] = array(implode("\n", array_slice($keys, $at, $end - $at)), $end - $at);
        }

        if ($end <= $at) {
            // A gap: the next run begins after it.
            $end = $at + 1;
            $weighs = 0;
        } else {
            $weighs -= $word['weight'];
        }
    }

    return $out;
}

/**
 * The quotations of a text. Pure.
 *
 * @param array[] $words ws_keeper_own_words_of()
 * @return array[] number => keys, sizes
 */
function ws_keeper_own_words_quotations($words)
{
    $out = array();

    foreach ($words as $word) {
        if (isset($word['quote'])) {
            $out[$word['quote']]['keys'][] = $word['key'];
            $out[$word['quote']]['sizes'][] = $word['size'];
        }
    }

    return $out;
}

/**
 * How many characters of each quotation stand in each source. Somebody's words
 * that no source holds are not counted. Pure.
 *
 * @param array[]   $quotations ws_keeper_own_words_quotations()
 * @param array[][] $sources    of each source its texts, as ws_keeper_own_words_of() gives them
 * @return array[] source => number of the quotation => characters
 */
function ws_keeper_own_words_quoted($quotations, $sources)
{
    $lengths = array();

    foreach ($quotations as $quotation) {
        $lengths[min(WS_KEEPER_OWN_WORDS_PIECE, count($quotation['keys']))] = true;
    }

    $stands = array();

    foreach ($sources as $source => $texts) {
        foreach ($texts as $words) {
            $keys = array_column($words, 'key');

            foreach ($lengths as $length => $on) {
                for ($at = count($keys) - $length; $at >= 0; $at--) {
                    $stands[$length][implode("\n", array_slice($keys, $at, $length))][$source] = true;
                }
            }
        }
    }

    $out = array();

    foreach ($quotations as $number => $quotation) {
        $length = min(WS_KEEPER_OWN_WORDS_PIECE, count($quotation['keys']));
        // Up to where a source's words are counted already.
        $until = array();

        for ($at = 0; $at <= count($quotation['keys']) - $length; $at++) {
            foreach ($stands[$length][implode("\n", array_slice($quotation['keys'], $at, $length))] ?? array() as $source => $on) {
                $from = max($at, $until[$source] ?? 0);
                $until[$source] = $at + $length;
                $out[$source][$number] = ($out[$source][$number] ?? 0) + array_sum(array_slice($quotation['sizes'], $from, $until[$source] - $from));
            }
        }
    }

    return $out;
}

/**
 * The runs of WS_KEEPER_OWN_WORDS words or more that an article has in common
 * with its sources, the longest first. Of each source its quotations are left
 * out, in reading order, up to WS_KEEPER_OWN_WORDS_QUOTED characters together;
 * from the one that passes them on they count like any other words. What stood
 * there before counts for nothing, but its quotations take of that room. Pure.
 *
 * @param string[] $texts   the article's, one after the other: a run goes over them
 * @param array    $sources each by itself: a text, or a list of them
 * @param string[] $before  what stood there before this was written
 * @param bool     $read    set to false where a text could not be read to its end
 * @return array[] words (how many), text (as it stands in the article), quoted (0, or of a run with quoted words how many characters the article quotes of that source)
 */
function ws_keeper_own_words_runs($texts, $sources, $before = array(), &$read = true)
{
    $known = array();
    $lists = array();

    foreach ($sources as $source => $of) {
        foreach (array_unique((array) $of) as $text) {
            // A source is read as plain text: it was told so.
            $list = ws_keeper_own_words_of(str_replace('<', ' ', $text), false, $read);
            $lists[$source][] = $list;

            foreach (ws_keeper_own_words_windows($list) as $window) {
                $known[$source][$window[0]] = true;
            }
        }
    }

    if (!$known) {
        return array();
    }

    $words = ws_keeper_own_words_of(implode("\n\n", $texts), true, $read);
    $had = $before ? ws_keeper_own_words_of(implode("\n\n", $before), true, $read) : array();
    $old = array_column(ws_keeper_own_words_windows(ws_keeper_own_words_parted($had, array())), 0, 0);
    $quotations = ws_keeper_own_words_quotations($words);
    $stood = array();

    foreach (ws_keeper_own_words_quotations($had) as $quotation) {
        $stood[implode("\n", $quotation['keys'])] = true;
    }

    $stood = array_filter($quotations, function ($quotation) use ($stood) {
        return isset($stood[implode("\n", $quotation['keys'])]);
    });
    $rest = array();
    $runs = array();

    foreach ($quotations ? ws_keeper_own_words_quoted($quotations, array_intersect_key($lists, $known)) : array() as $source => $sizes) {
        $sum = array_sum(array_intersect_key($sizes, $stood));
        $over = array();

        foreach (array_diff_key($sizes, $stood) as $number => $size) {
            $sum += $size;
            $over += ($sum > WS_KEEPER_OWN_WORDS_QUOTED) ? array($number => true) : array();
        }

        if ($over) {
            $runs = array_merge($runs, ws_keeper_own_words_common(ws_keeper_own_words_parted($words, $over), array_diff_key($known[$source], $old), $sum));
            unset($known[$source]);
        }
    }

    foreach ($known as $windows) {
        $rest += $windows;
    }

    $runs = array_merge($runs, ws_keeper_own_words_common(ws_keeper_own_words_parted($words, array()), array_diff_key($rest, $old), 0));
    usort($runs, function ($one, $other) {
        return ($other['words'] - $one['words']) ?: ($other['quoted'] - $one['quoted']);
    });

    // Two sources may hold one passage.
    return array_values(array_intersect_key($runs, array_unique(array_map(function ($run) {
        return (($run['quoted'] > 0) ? '1' : '0') . $run['text'];
    }, $runs))));
}

/**
 * The words of a text with a gap ('' and no weight) in place of each quotation
 * that is left out. Pure.
 *
 * @param array[] $words ws_keeper_own_words_of()
 * @param array   $over  numbers of the quotations that count like other words => true
 * @return array[]
 */
function ws_keeper_own_words_parted($words, $over)
{
    $out = array();
    $last = 0;

    foreach ($words as $word) {
        $quote = $word['quote'] ?? 0;

        if (($quote === 0) || isset($over[$quote])) {
            $out[] = $word;
        } elseif ($quote !== $last) {
            $out[] = array('key' => '', 'weight' => 0, 'said' => '');
        }

        $last = $quote;
    }

    return $out;
}

/**
 * The runs of a text that stand in a source. Pure.
 *
 * @param array[] $words  ws_keeper_own_words_parted()
 * @param array   $known  the source's windows, as keys
 * @param int     $quoted how many characters the text quotes of it
 * @return array[] ws_keeper_own_words_runs()
 */
function ws_keeper_own_words_common($words, $known, $quoted)
{
    $runs = array();
    $from = null;
    $last = $to = 0;

    foreach (ws_keeper_own_words_windows($words) + array(count($words) => null) as $at => $window) {
        $holds = $window && isset($known[$window[0]]);

        if (($from !== null) && (!$holds || ($at !== $last + 1))) {
            $run = array_slice($words, $from, $to - $from);
            $count = (int) floor(array_sum(array_column($run, 'weight')) / WS_KEEPER_OWN_WORDS_WEIGHT['word']);
            $text = '';

            foreach ($run as $n => $word) {
                $text .= ((($n > 0) && ($word['weight'] + $run[$n - 1]['weight'] === 2 * WS_KEEPER_OWN_WORDS_WEIGHT['word'])) ? ' ' : '') . $word['said'];
            }

            $runs[] = array('words' => $count, 'text' => $text, 'quoted' => array_column($run, 'quote') ? (int) $quoted : 0);
            $from = null;
        }

        if ($holds) {
            $from = ($from === null) ? $at : $from;
            $to = $at + $window[1];
            $last = $at;
        }
    }

    return $runs;
}

/**
 * What a job's log keeps of the runs: the words of the longest, and how many
 * characters were quoted of one source where a run has quoted words. Pure.
 *
 * @param array[] $runs ws_keeper_own_words_runs()
 * @return array words, quoted
 */
function ws_keeper_own_words_counted($runs)
{
    return array('words' => (int) ($runs[0]['words'] ?? 0), 'quoted' => $runs ? max(array_column($runs, 'quoted')) : 0);
}

/**
 * What of its sources a writer may have copied: the quotes of each address, the
 * whole sentences they stand in, and the descriptions of its pictures. The
 * reader splits a long sentence into several quotes, so those of one address
 * are one text, in the order of the list; its sentences are another, as quotes
 * that overlap would hide a run. Pure.
 *
 * @param array[] $configs of the jobs that wrote it
 * @return array[] address => its texts
 */
function ws_keeper_own_words_sources($configs)
{
    $quotes = array();
    $sentences = array();
    $pictures = array();

    foreach ($configs as $config) {
        foreach ((array) ($config['read_facts'] ?? array()) as $fact) {
            $url = (string) ($fact['url'] ?? '');
            $quote = (string) ($fact['quote'] ?? '');
            $quotes[$url][$quote] = $quote;

            // A line for each place it stands at; none where the quote is the whole sentence.
            foreach (explode("\n", (string) ($fact['sentence'] ?? '') ?: $quote) as $sentence) {
                $sentences[$url][$sentence] = $sentence;
            }
        }

        foreach ((array) ($config['source_pictures'] ?? array()) as $picture) {
            $pictures[(string) ($picture['page'] ?? '')][] = (string) ($picture['alt'] ?? '');
        }
    }

    $out = array();

    foreach ($quotes + $pictures as $url => $texts) {
        $out[$url] = array_values(array_unique(array_filter(array_merge(array(trim(implode(' ', $quotes[$url] ?? array())), trim(implode(' ', $sentences[$url] ?? array()))), $pictures[$url] ?? array()), 'strlen')));
    }

    return array_filter($out);
}

/**
 * Keeps the titles of what a run read: a page's own
 * (ws_assist_outside_titles()), or the first line of a feed's entry. They are compared with an article's alone (ws_keeper_own_words_title_same())
 * and go to no assistant and on no card. Pure.
 *
 * @param array    $config the job's config
 * @param string[] $texts  each title, or a text that begins with it
 * @return array the config
 */
function ws_keeper_own_words_titles_kept($config, $texts)
{
    $titles = (array) ($config['read_titles'] ?? array());

    foreach ($texts as $text) {
        $titles[] = mb_substr(trim(explode("\n", trim((string) $text), 2)[0]), 0, 300);
    }

    return array('read_titles' => array_values(array_unique(array_filter($titles, 'strlen')))) + $config;
}

/**
 * Is one of an article's texts the title of a source? Letter case, spaces at
 * the ends or in a row and punctuation at the end do not count. Pure.
 *
 * @param string[] $texts
 * @param string[] $titles
 * @return bool
 */
function ws_keeper_own_words_title_same($texts, $titles)
{
    $read = true;
    $plain = function ($text) use (&$read) {
        // A whole article is no title.
        $text = (strlen($text) > 2000) ? '' : html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = ws_keeper_reading('replace', '/[\s\x{00A0}]++/u', $text, $read, ' ');

        return str_replace("\u{0307}", '', mb_strtolower(str_replace(array('I', 'İ', 'ı'), 'i', trim(ws_keeper_reading('replace', '/[\p{P}\s]++\z/u', $text, $read, ''))), 'UTF-8'));
    };

    return (bool) array_filter(array_intersect(array_map($plain, $texts), array_map($plain, $titles)), 'strlen');
}

/**
 * The texts of a change's values, each by itself. Pure.
 *
 * @param mixed $values
 * @param bool  $read   ws_keeper_change_texts()
 * @return string[]
 */
function ws_keeper_own_words_texts($values, &$read)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_proof.php');
    $out = array();

    foreach ((array) $values as $name => $value) {
        $list = is_string($value) && (strpos('[{', substr(ltrim($value), 0, 1) ?: ' ') !== false) ? json_decode($value, true) : $value;
        $out = array_merge($out, is_array($list) ? ws_keeper_own_words_texts($list, $read) : array(ws_keeper_change_texts(array($name => $value), $read)));
    }

    return array_values(array_filter($out, 'strlen'));
}

/**
 * Does a kind of change write the words of an article or a page? Pure.
 *
 * @param string $type
 * @return string form | page | '' for none
 */
function ws_keeper_own_words_kind($type)
{
    $kinds = array('record_new' => 'form', 'form' => 'form', 'submission' => 'form', 'page_new' => 'page', 'page' => 'page', 'page_text' => 'page', 'page_publish' => 'page');

    return $kinds[(string) $type] ?? '';
}

/**
 * The texts of an article or a page as they stand on the site.
 *
 * @param string $kind form | page
 * @param int    $id
 * @return array|null null where there is none to read
 */
function ws_keeper_own_words_stored($kind, $id)
{
    if ($kind === 'form') {
        return array_column((array) db_items("SELECT data FROM form_data WHERE form_id = '" . (int) $id . "' ORDER BY id"), 'data') ?: null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_page_text.php');
    ws_assist_pt_load();
    $row = db_item("SELECT page_title, page_meta_description FROM page WHERE page_id = '" . (int) $id . "'");
    $page = $row ? pg_design_ai_page((int) $id) : null;

    return $page ? array_merge(array_values($row), array_values(ws_assist_pt_words(pg_design_ai_tree($page['tree_json'])))) : null;
}

/**
 * Lays a change of a run that read sources beside them: a publication with all
 * that goes on the site by it and the sources of every job that wrote it, any
 * other with what it writes and the run's own.
 *
 * @param array $job
 * @param array $change ws_ai_changes row
 * @return array[]|null ws_keeper_own_words_runs(); null where it could not be measured
 */
function ws_keeper_own_words_found($job, $change)
{
    $kind = ws_keeper_own_words_kind($change['record_type']);

    if ($kind === '') {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_held.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_facts.php');
    $puts = (ws_keeper_held_act($change) === 'publish');
    $configs = $puts ? array_column(ws_keeper_facts_jobs($job, array($change)), 'config') : array(json_decode((string) $job['config'], true));
    $sources = ws_keeper_own_words_sources($configs);

    foreach ($configs as $config) {
        // Facts that were too many to be kept are not there to compare with.
        if (!is_array($config) || !empty($config['read_facts_long'])) {
            return null;
        }
    }

    if (!$sources) {
        return array();
    }

    $read = true;
    $fields = json_decode((string) $change['fields'], true);
    $before = ws_keeper_own_words_texts(array_column((array) $fields, 'from', 'name'), $read);
    $texts = is_array($fields) ? ws_keeper_own_words_texts(array_column($fields, 'to', 'name'), $read) : null;

    if ($puts) {
        // What stays of the text that is there, and what comes with this change.
        $stored = ws_keeper_own_words_stored($kind, (int) $change['record_id']);
        $texts = (($stored === null) || ($texts === null)) ? null : array_merge(array_diff($stored, $before), $texts);
        $before = array();
    }

    $runs = ($texts === null) ? null : ws_keeper_own_words_runs($texts, $sources, $before, $read);

    return $read ? $runs : null;
}

/**
 * Why a change waits for a person by its words (from ws_keeper_held_why()). A
 * new record or page is a draft, so it is written and says so on its card
 * (ws_keeper_own_words_told()).
 *
 * @param array $job
 * @param array $change ws_ai_changes row
 * @return string '' | own_words | own_words_quoted (too much of a source is quoted, and that alone) | own_words_unread (they could not be measured)
 */
function ws_keeper_own_words_why($job, $change)
{
    $runs = ((string) $change['action'] === 'create') ? array() : ws_keeper_own_words_found($job, $change);

    return ws_keeper_own_words_code($runs);
}

/**
 * The reason runs give a change to wait. Pure.
 *
 * @param array[]|null $runs ws_keeper_own_words_found()
 * @return string ws_keeper_own_words_why()
 */
function ws_keeper_own_words_code($runs)
{
    if (!$runs) {
        return ($runs === null) ? 'own_words_unread' : '';
    }

    return in_array(0, array_column($runs, 'quoted'), true) ? 'own_words' : 'own_words_quoted';
}

/**
 * The longest run as a card names it. Pure but for lang().
 *
 * @param array[] $runs ws_keeper_own_words_runs()
 * @return string
 */
function ws_keeper_own_words_named($runs)
{
    $text = $runs ? $runs[0]['text'] : '';

    return ($text === '') ? '' : ' “' . mb_substr($text, 0, 60) . ((mb_strlen($text) > 60) ? '…' : '') . '”';
}

/**
 * Says on the card of a change that was not held by its words, a draft or one
 * that waits for another reason, that they stand in a source.
 *
 * @param array  $job
 * @param array  $change ws_ai_changes row
 * @param string $why    ws_keeper_apply_why()
 * @param int    $item
 */
function ws_keeper_own_words_told($job, $change, $why, $item)
{
    // Asked again once the check it waits for has answered; a publication has a reason of its own.
    if (in_array($why, array('own_words', 'own_words_quoted', 'own_words_unread', 'second_waits', 'alone_waits'), true) || (ws_keeper_own_words_kind($change['record_type']) === '')) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_held.php');
    $puts = (ws_keeper_held_act($change) === 'publish');
    $runs = $puts ? array() : ws_keeper_own_words_found($job, $change);
    $titles = (array) (json_decode((string) $job['config'], true)['read_titles'] ?? array());
    $read = true;

    // Counted only: a title alone is no reason to wait.
    if (!$puts && $titles && ws_keeper_own_words_title_same(ws_keeper_own_words_texts(array_column((array) json_decode((string) $change['fields'], true), 'to', 'name'), $read), $titles)) {
        ws_assist_config_change((int) $job['id'], function ($config) use ($change) {
            return array('own_words_titles' => array_values(array_unique(array_merge((array) ($config['own_words_titles'] ?? array()), array((int) $change['id']))))) + $config;
        });
    }

    if ($runs === array()) {
        return;
    }

    $code = ws_keeper_own_words_code($runs);
    $counted = ws_keeper_own_words_counted((array) $runs);
    $said = ws_keeper_why_said($code) . ws_keeper_own_words_named((array) $runs);
    $row = db_item("SELECT status, error FROM ws_ai_changes WHERE id = '" . (int) $change['id'] . "'");
    $had = (string) ($row['error'] ?? '');

    if (!$row || !in_array($row['status'], array('pending', 'applied'), true) || (strpos($had, ws_keeper_why_said($code)) !== false)) {
        return;
    }

    // Both reasons are told; the card has room for 250 letters.
    db_q("UPDATE ws_ai_changes SET error = ? WHERE id = ? AND status = ?", array(mb_substr($said . (($had === '') ? '' : ' ' . $had), 0, 250), (int) $change['id'], (string) $row['status']));
    ws_message_touch((int) $change['message_id']);
    ws_assist_log((int) $job['id'], 'not_applied', array('change' => (int) $change['id'], 'record_type' => (string) $change['record_type'], 'record_id' => (int) $change['record_id'],
        'error' => mb_substr($said, 0, 255), 'why' => ($row['status'] === 'applied') ? 'draft' : 'keeper_' . $code, 'own_words' => $counted['words'], 'quoted' => $counted['quoted']), $item);
}

/**
 * Has a run room to write an article once more: three turns, the last of which
 * has no tools, and the tokens of two?
 *
 * @param array $job
 * @param array $state
 * @return bool
 */
function ws_keeper_own_words_room($job, $state)
{
    $row = db_item("SELECT * FROM ws_ai_requests WHERE assist_job_id = '" . (int) $job['id'] . "' ORDER BY id DESC LIMIT 1");

    if (!$row) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
    $steps = (int) $row['ai_steps'];
    $spent = (int) ($row['tokens_in'] ?? 0) + (int) ($row['tokens_out'] ?? 0);

    return (ws_ai_request_turns($row, $state) - $steps >= 3) && (ws_keeper_run_left($job, time()) > 2 * $spent / max(1, $steps));
}

/**
 * Sends an article back to its writer where it has a run of its source's words
 * or a source's title (from ws_keeper_call_refused(), once nothing else refused
 * it): with all of it named, as it goes back for this only once in a job
 * for its new article, and once for each record. Without room to write it
 * again the call goes on, and a run of words waits for a person; a title does not.
 *
 * @param array  $job
 * @param array  $state
 * @param string $name the tool
 * @param array  $args
 * @return string what the writer is told, '' where the call goes on
 */
function ws_keeper_own_words_refused($job, $state, $name, $args)
{
    $type = strtolower(trim(is_scalar($args['type'] ?? null) ? (string) $args['type'] : ''));

    if (($name !== 'propose_change') || (empty($args['chain']) && (ws_keeper_own_words_kind($type) === ''))) {
        return '';
    }

    // Read anew: what it read since the turn began is a source too.
    $job = ws_assist_job((int) ($job['id'] ?? 0));
    $config = $job ? (json_decode((string) $job['config'], true) ?: array()) : array();
    $sources = ws_keeper_own_words_sources(array($config));
    $titles = (array) ($config['read_titles'] ?? array());

    if (!$sources && !$titles) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_change_fields.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_chain.php');
    $changes = !empty($args['chain']) ? ws_ai_chain_steps($args['chain']) : array(array('type' => $type, 'id' => $args['id'] ?? 0, 'fields' => (array) ws_ai_fields_sent($args)));

    foreach ($changes as $change) {
        $kind = ws_keeper_own_words_kind($change['type']);
        $id = (int) (is_scalar($change['id'] ?? 0) ? ($change['id'] ?? 0) : 0);
        $key = ($id > 0) ? $kind . ':' . $id : 'new';
        $read = true;

        if (($kind === '') || in_array($key, (array) ($config['own_words_back'] ?? array()), true)) {
            continue;
        }

        $texts = ws_keeper_own_words_texts($change['fields'], $read);
        $runs = ws_keeper_own_words_runs($texts, $sources, array(), $read);

        $title = ws_keeper_own_words_title_same($texts, $titles);

        // What the record holds already is read only where it may matter.
        if (($runs || $title) && ($id > 0)) {
            $stored = ws_keeper_own_words_texts(ws_keeper_own_words_stored($kind, $id), $read);
            $runs = ws_keeper_own_words_runs($texts, $sources, $stored, $read);
            $title = $title && !ws_keeper_own_words_title_same($stored, $titles);
        }

        if ((!$runs && !$title) || !ws_keeper_own_words_room($job, $state)) {
            continue;
        }

        // Kept before it is told: a mark that was not written would send it back again.
        $kept = ws_assist_config_change((int) $job['id'], function ($config) use ($key) {
            $config['own_words_back'][] = $key;

            return $config;
        });

        if (!$kept) {
            continue;
        }

        ws_assist_log((int) $job['id'], 'refused', array('why' => 'own_words', 'record_type' => (string) $change['type'], 'record_id' => $id, 'title' => (int) $title) + ws_keeper_own_words_counted((array) $runs));

        // Every passage, a long one by its beginning and its end: there is no second time.
        $list = function ($quoted) use ($runs) {
            return implode("\n", array_map(function ($run) {
                $text = str_replace('"', '', $run['text']);

                return '- "' . ((mb_strlen($text) > 400) ? mb_substr($text, 0, 200) . ' … ' . mb_substr($text, -150) : $text) . '"';
            }, array_filter((array) $runs, function ($run) use ($quoted) {
                return ($run['quoted'] > 0) === $quoted;
            })));
        };
        $plain = $list(false);
        $long = $list(true);

        return 'Refused, nothing was proposed.' . (($plain !== '') ? " These words stand in a source just so, one after the other, outside quotation marks:\n" . $plain
                . "\nWrite each of these passages in your own words, or put the source's words in quotation marks and name the source beside them, at most " . WS_KEEPER_OWN_WORDS_QUOTED . ' characters of one source in the whole article.' : '')
            . (($long !== '') ? "\nThe article quotes too much of one source. At most " . WS_KEEPER_OWN_WORDS_QUOTED . " characters of one source may stand in quotation marks, all its quotations together, and these passages are beyond that:\n" . $long
                . "\nKeep a short quotation of that source if you need one, and say the rest in your own words." : '')
            . ($title ? "\nThe title is the same as the title of a source: write one of your own." : '')
            . "\nChange nothing else, and propose it again whole. It is sent back for this once" . ($runs ? '; after that such an article waits for a person.' : '.');
    }

    return '';
}
