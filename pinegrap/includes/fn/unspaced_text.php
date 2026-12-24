<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Texts of the scripts that put no blanks between words (Chinese, Japanese,
 * Thai, Lao, Khmer, Burmese) and of Korean, whose words carry their endings:
 * how many words such a text holds, which parts of a typed text are looked
 * for in it, how long a typed text is as a search, and in which code page a
 * spreadsheet program of one of these countries saved a CSV file.
 *
 * A text without such letters gets the answer it had before these functions.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The letters written without blanks between words, inside a /u character class.
define('PG_UNSPACED_LETTERS', '\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}');

/**
 * Whether a word of the text can stand inside a longer run of letters: it
 * holds a letter of a script without blanks, or a Korean one. A full-text
 * index files the run, not the word, and leaves out words of two letters,
 * the usual length there. Pure.
 *
 * @param mixed $text
 * @return bool
 */
function pg_text_unspaced($text)
{
    return is_scalar($text) && preg_match('/[' . PG_UNSPACED_LETTERS . '\p{Hangul}]/u', (string) $text) === 1;
}

/**
 * How many words a plain text holds: the pieces between blanks; a run of
 * letters written without blanks counts by its length, two Chinese or
 * Japanese letters or five Thai, Lao, Khmer or Burmese ones a word, close to
 * what a dictionary finds. Twin of words() in
 * assets/js/pg_document_reader.js. Pure.
 *
 * @param mixed $text
 * @return int
 */
function pg_text_word_count($text)
{
    $text = is_scalar($text) ? (string) $text : '';
    $spaced = preg_replace('/\s+/u', ' ', $text);

    // One stray byte of an imported text makes the pattern refuse all of it:
    // its blanks are then read byte by byte.
    if (!is_string($spaced)) {
        $spaced = preg_replace('/\s+/', ' ', $text);
        $text = '';
    }

    $spaced = trim((string) $spaced);
    $words = 0;

    if (($text !== '') && preg_match('/[' . PG_UNSPACED_LETTERS . ']/u', $text)) {
        foreach (array('\p{Han}\p{Hiragana}\p{Katakana}\x{30FC}' => 2, '\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}' => 5) as $letters => $a_word) {
            $spaced = (string) preg_replace_callback('/[' . $letters . ']+/u', function ($run) use (&$words, $a_word) {
                // Vowel and tone marks stand on a letter.
                $words += (int) ceil(mb_strlen((string) preg_replace('/\p{Mn}+/u', '', $run[0]), 'UTF-8') / $a_word);

                return ' ';
            }, $spaced);
        }

        // What is left between the runs are words when they hold a letter or a digit.
        return $words + (int) preg_match_all('/(?=\S*[\p{L}\p{N}])\S+/u', $spaced);
    }

    return ($spaced === '') ? 0 : count(explode(' ', $spaced));
}

/**
 * The length of a typed text where a search asks for a few letters first: a
 * letter of a script without blanks and a Korean syllable say as much as two
 * Latin letters ("茶" is a word). Pure.
 *
 * @param mixed $text
 * @return int
 */
function pg_search_text_length($text)
{
    $text = is_scalar($text) ? (string) $text : '';

    return mb_strlen($text, 'UTF-8') + (int) preg_match_all('/[' . PG_UNSPACED_LETTERS . '\p{Hangul}]/u', $text);
}

/**
 * The words inside a piece written without blanks: Chinese letters in pairs,
 * the usual length of a word, a run of katakana, a run of hiragana of two
 * letters or more (one alone joins words, as "of" does) and anything else as
 * it stands. Thai and its neighbours need a dictionary, so their run stays
 * whole. The piece itself when nothing is left. Pure.
 *
 * @param string $piece without blanks and punctuation
 * @return string[]
 */
function pg_unspaced_word_parts($piece)
{
    $piece = (string) $piece;

    if (!preg_match('/\p{Han}|\p{Hiragana}|\p{Katakana}/u', $piece)) {
        return array($piece);
    }

    preg_match_all('/(\p{Han}+)|(\p{Hiragana}[\p{Hiragana}\x{30FC}]*)|\p{Katakana}[\p{Katakana}\x{30FC}]*|[^\p{Han}\p{Hiragana}\p{Katakana}]+/u', $piece, $runs, PREG_SET_ORDER);
    $parts = array();

    foreach ($runs as $run) {
        if (isset($run[1]) && ($run[1] !== '')) {
            preg_match_all('/..?/u', $run[1], $pairs);
            $parts = array_merge($parts, $pairs[0]);
        } elseif (!isset($run[2]) || (mb_strlen($run[2], 'UTF-8') > 1)) {
            $parts[] = $run[0];
        }
    }

    return $parts ? array_values(array_unique($parts)) : array($piece);
}

/**
 * The condition and the score of a search_items search for a text written
 * without blanks: every word of it stands somewhere in the item's text. The
 * words of a run are looked for each (pg_unspaced_word_parts()), so a typed
 * "京都旅行" finds "京都を旅行する"; an item that holds the run as typed comes
 * first. A quoted text is one phrase, a word after a "-" must not be there.
 * The column's collation reads full-width and half-width, hiragana and
 * katakana, and a letter written as one or two signs alike. A featured item
 * is one whose keywords name the text itself. Pure.
 *
 * @param string $query
 * @return array|null as pg_search_index_match() gives it
 */
function pg_search_unspaced_match($query)
{
    $query = (string) $query;

    if (class_exists('Normalizer', false)) {
        $composed = Normalizer::normalize($query, Normalizer::FORM_C);
        $query = is_string($composed) ? $composed : $query;
    }

    $where = array();
    $where_params = array();
    $needles = array();
    $not = array();
    $whole = array();

    preg_match_all('/([+\-]?)(?:"([^"]*)"|“([^“”]*)”|「([^「」]*)」|『([^『』]*)』)|(\S+)/u', $query, $matches, PREG_SET_ORDER);

    foreach (array_slice((array) $matches, 0, 12) as $match) {
        if (isset($match[6])) {
            $out = (strpos($match[6], '-') === 0);
            $pieces = (array) preg_split('/[^\p{L}\p{N}\p{M}]+/u', $match[6], -1, PREG_SPLIT_NO_EMPTY);
        } else {
            $out = ($match[1] === '-');
            $pieces = array(trim((string) end($match)));
        }

        foreach ($pieces as $piece) {
            if (!preg_match('/[\p{L}\p{N}]/u', (string) $piece)) {
                continue;
            }

            if ($out) {
                $not[] = $piece;
                continue;
            }

            $whole[] = $piece;
            // Four times what one word inside the run counts.
            $needles[$piece] = 4;

            foreach (isset($match[6]) ? pg_unspaced_word_parts($piece) : array($piece) as $part) {
                $needles += array($part => 1);
                $where[] = 'content LIKE ?';
                $where_params[] = pg_list_like_pattern($part);
            }
        }
    }

    if (!$where) {
        return null;
    }

    foreach ($not as $piece) {
        $where[] = 'content NOT LIKE ?';
        $where_params[] = pg_list_like_pattern($piece);
    }

    $score = array();
    $score_params = array();

    foreach ($needles as $needle => $weight) {
        $score[] = '(' . $weight . ' * ((3 * (title LIKE ?)) + (2 * (description LIKE ?)) + (content LIKE ?)))';
        $pattern = pg_list_like_pattern((string) $needle);
        array_push($score_params, $pattern, $pattern, $pattern);
    }

    $keyword = pg_list_like_pattern(',' . implode(' ', $whole) . ',');

    return array(
        'featured_score' => '1',
        'featured_where' => "CONCAT(',', REPLACE(keywords, ', ', ','), ',') LIKE ?",
        'featured_params' => array($keyword),
        'score' => '(' . implode(' + ', $score) . ')',
        'where' => implode(' AND ', $where),
        'params' => array_merge($score_params, $where_params),
    );
}

/**
 * The code page of a CSV file that is not UTF-8, when its bytes are those of
 * two-byte or Thai letters: a spreadsheet program saves "CSV" in the code
 * page of its computer's country. '' for any other file, which stays read as
 * before.
 *
 * Japanese is told by its bytes: nearly every letter of it opens with 81-9F,
 * where the one-byte code pages hold a few signs and no run of letters.
 * Chinese, Korean and Thai bytes are also letters of other code pages, so
 * those are read only on a site whose own language says so. In each case the
 * whole sample has to be valid and its letters have to stand in runs, as the
 * marked letters of a Latin text do not. Pure.
 *
 * @param string $bytes    the start of the file, whole lines
 * @param string $language the language the site is written in ('ja', 'ko', 'zh-TW')
 * @return string an encoding of mb_convert_encoding(), 'CP874' (iconv) or ''
 */
function pg_csv_country_encoding($bytes, $language)
{
    $bytes = (string) $bytes;
    $language = strtolower((string) $language);
    $tries = array('SJIS-win' => '\p{Han}\p{Hiragana}\p{Katakana}');

    if ($language === 'ko') {
        $tries = array('UHC' => '\p{Hangul}\p{Han}') + $tries;
    } elseif ($language === 'th') {
        $tries = array('CP874' => '\p{Thai}') + $tries;
    } elseif (strpos($language, 'zh') === 0) {
        $tries = ((preg_match('/^zh-(?:tw|hk|mo|hant)/', $language) === 1) ? array('CP950' => '\p{Han}') : array('GB18030' => '\p{Han}')) + $tries;
    }

    foreach ($tries as $encoding => $letters) {
        if ($encoding === 'CP874') {
            $text = function_exists('iconv') ? @iconv($encoding, 'UTF-8', $bytes) : false;
        } elseif (in_array($encoding, mb_list_encodings(), true) && mb_check_encoding($bytes, $encoding)) {
            $text = mb_convert_encoding($bytes, 'UTF-8', $encoding);
        } else {
            $text = false;
        }

        if (!is_string($text) || ($text === '')) {
            continue;
        }

        $foreign = (int) preg_match_all('/[^\x00-\x7F]/u', $text);
        $in_runs = 0;

        preg_match_all('/[' . $letters . '\x{30FC}]{2,}/u', $text, $runs);

        foreach ($runs[0] as $run) {
            $in_runs += mb_strlen($run, 'UTF-8');
        }

        if (($in_runs === 0) || ($in_runs * 2 < $foreign)) {
            continue;
        }

        if ($encoding === 'SJIS-win') {
            // The first bytes of the two-byte letters.
            preg_match_all('/([\x81-\x9F])[\x40-\xFC]|([\xE0-\xFC])[\x40-\xFC]|[\x00-\xFF]/', $bytes, $leads);

            if (count(array_filter($leads[1], 'strlen')) <= count(array_filter($leads[2], 'strlen'))) {
                continue;
            }
        }

        return $encoding;
    }

    return '';
}

/**
 * pg_csv_country_encoding() of an open file, read from its first lines in
 * the site's own language; the file is left at its start.
 *
 * @param resource $handle
 * @return string
 */
function pg_csv_handle_country_encoding($handle)
{
    rewind($handle);
    $sample = (string) fread($handle, 131072);

    // Never a part of a line: its last letter may be cut in two.
    if (!feof($handle) && (($end = strrpos($sample, "\n")) !== false)) {
        $sample = substr($sample, 0, $end + 1);
    }

    rewind($handle);

    if (mb_check_encoding($sample, 'UTF-8')) {
        return '';
    }

    return pg_csv_country_encoding($sample, function_exists('pg_tr_source_language') ? pg_tr_source_language() : '');
}

/**
 * Bytes in an encoding of pg_csv_country_encoding() as UTF-8.
 *
 * @param string $bytes
 * @param string $encoding
 * @return string
 */
function pg_csv_country_utf8($bytes, $encoding)
{
    if ($encoding === 'CP874') {
        $text = @iconv($encoding, 'UTF-8//IGNORE', (string) $bytes);

        return is_string($text) ? $text : '';
    }

    return (string) mb_convert_encoding((string) $bytes, 'UTF-8', $encoding);
}

/**
 * Full-width letters, digits and signs, which a Japanese or Chinese input
 * method types while it is on, as the plain ones ("０９０" is "090", "＠" is
 * "@"); a full-width blank as a plain one. Everything else stays. Pure.
 *
 * @param string $text
 * @return string
 */
function pg_full_width_plain($text)
{
    $text = (string) $text;

    // Each of them is written EF BC xx or EF BD xx, the blank E3 80 80.
    if (!preg_match('/\xEF[\xBC\xBD]|\xE3\x80\x80/', $text)) {
        return $text;
    }

    $plain = array("\u{3000}" => ' ');

    for ($code = 0x21; $code < 0x7F; $code++) {
        $plain["\xEF" . chr(($code < 0x60) ? 0xBC : 0xBD) . chr(($code < 0x60) ? $code + 0x60 : $code + 0x20)] = chr($code);
    }

    return strtr($text, $plain);
}
