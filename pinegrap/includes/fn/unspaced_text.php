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
 * Bytes in an encoding of pg_csv_country_encoding() as UTF-8, a byte with no
 * letter there as the replacement mark, as pg_text_page_utf8() writes it.
 *
 * @param string $bytes
 * @param string $encoding
 * @return string
 */
function pg_csv_country_utf8($bytes, $encoding)
{
    if (strcasecmp($encoding, 'CP874') === 0) {
        return pg_text_page_utf8($bytes, 'CP874');
    }

    $before = mb_substitute_character();
    mb_substitute_character(0xFFFD);

    // The byte FF is no part of a character in any of these sets, but an older
    // mbstring gives a letter for it in GB18030 and CP950.
    $parts = explode("\xFF", (string) $bytes);

    foreach ($parts as $i => $part) {
        $parts[$i] = (string) mb_convert_encoding($part, 'UTF-8', $encoding);
    }

    mb_substitute_character($before);

    return implode("\xEF\xBF\xBD", $parts);
}

/**
 * The one-byte Windows code page a program writes "ANSI" text and "CSV" in
 * on a computer set to a language. Windows-1254 for Turkish and for every
 * language not named: it holds the letters, curly quotes and euro sign of
 * Western Europe as Windows-1252 does. Pure.
 *
 * @param string $language 'pl', 'sr-Latn', 'pt-BR'
 * @return string
 */
function pg_text_code_page($language)
{
    $language = strtolower(str_replace('_', '-', (string) $language));

    // Written in two alphabets: the subtag names the one that is not usual.
    if (preg_match('/^(?:sr|bs|az|uz)-(?:.*-)?(latn|cyrl)\b/', $language, $script)) {
        if ($script[1] === 'cyrl') {
            return 'Windows-1251';
        }

        return in_array(substr($language, 0, 2), array('sr', 'bs'), true) ? 'Windows-1250' : 'Windows-1254';
    }

    $pages = array(
        'Windows-1250' => array('pl', 'cs', 'sk', 'hu', 'sl', 'hr', 'bs', 'sq', 'ro'),
        'Windows-1251' => array('ru', 'uk', 'be', 'bg', 'mk', 'sr', 'kk', 'ky', 'mn', 'tg', 'tt'),
        'Windows-1252' => array('is', 'fo'),
        'Windows-1253' => array('el'),
        'Windows-1255' => array('he', 'iw', 'yi'),
        'Windows-1256' => array('ar', 'fa', 'ur', 'ps', 'ckb', 'ug', 'sd'),
        'Windows-1257' => array('et', 'lv', 'lt'),
        'Windows-1258' => array('vi'),
    );
    $base = explode('-', $language)[0];

    foreach ($pages as $page => $languages) {
        if (in_array($base, $languages, true)) {
            return $page;
        }
    }

    return 'Windows-1254';
}

/**
 * The letters of a one-byte code page above ASCII, byte => UTF-8, a byte
 * with no letter in it left out. mbstring knows only some of the pages and
 * iconv may be missing: empty when neither reads the page, except
 * Windows-1254, read as its older twin ISO-8859-9 then.
 *
 * @param string $page 'Windows-1250' to 'Windows-1258', 'CP874'
 * @return string[]
 */
function pg_text_page_letters($page)
{
    static $pages = array();

    $page = strtolower((string) $page);

    if (isset($pages[$page])) {
        return $pages[$page];
    }

    $pages[$page] = array();
    $known = array_map('strtolower', mb_list_encodings());
    $from = in_array($page, $known, true) ? $page : '';

    if (($from === '') && !function_exists('iconv')) {
        if ($page !== 'windows-1254') {
            return array();
        }

        $from = 'iso-8859-9';
    }

    for ($byte = 0x80; $byte <= 0xFF; $byte++) {
        $letter = ($from !== '')
            ? mb_convert_encoding(chr($byte), 'UTF-8', $from)
            : @iconv(str_replace('windows-', 'CP', $page), 'UTF-8', chr($byte));

        // A byte with no letter comes out as nothing, as "?", as the control
        // character of its number, or as U+FFFD or U+FFFE (PHP 7.1).
        if (is_string($letter) && ($letter !== '') && ($letter !== '?') && !preg_match('/^[\x{80}-\x{9F}\x{FFFD}\x{FFFE}]/u', $letter)) {
            $pages[$page][chr($byte)] = $letter;
        }
    }

    return $pages[$page];
}

/**
 * The one-byte code page of text in a site's language, by the bytes above
 * ASCII it holds: the language's own page, or, when one of the bytes has no
 * letter there and the text so cannot be in it, Windows-1254 and then
 * Windows-1252. The language's own again when none of them fits.
 *
 * @param string $bytes
 * @param string $language
 * @return string
 */
function pg_text_code_page_fitting($bytes, $language)
{
    $high = (string) preg_replace('/[\x00-\x7F]+/', '', count_chars((string) $bytes, 3));
    $own = 'Windows-1254';

    foreach (array(pg_text_code_page($language), 'Windows-1254', 'Windows-1252') as $index => $page) {
        $letters = pg_text_page_letters($page);

        if ($letters === array()) {
            continue;
        }

        if (strtr($high, array_fill_keys(array_keys($letters), '')) === '') {
            return $page;
        }

        $own = ($index === 0) ? $page : $own;
    }

    return $own;
}

/**
 * The character set of a name a file or a server says it by (iso-8859-9,
 * latin1, shift_jis, windows-1254), in either case of letters. A set this
 * software reads by its wider Windows twin answers the twin. The one map of
 * these names. Pure.
 *
 * @param string $name
 * @return string 'UTF-8' or as pg_text_file_encoding(), '' for a name whose
 *                set is not read here
 */
function pg_text_set_by_name($name)
{
    $name = strtolower(trim((string) $name, " \t\"'"));
    $names = array(
        'utf-8' => 'UTF-8', 'utf8' => 'UTF-8',
        'iso-8859-1' => 'Windows-1252', 'latin1' => 'Windows-1252',
        'iso-8859-9' => 'Windows-1254', 'latin5' => 'Windows-1254',
        'shift_jis' => 'SJIS-win', 'shift-jis' => 'SJIS-win', 'sjis' => 'SJIS-win', 'x-sjis' => 'SJIS-win', 'windows-31j' => 'SJIS-win', 'cp932' => 'SJIS-win', 'sjis-win' => 'SJIS-win',
        'euc-kr' => 'UHC', 'ks_c_5601-1987' => 'UHC', 'cp949' => 'UHC', 'uhc' => 'UHC',
        'gb2312' => 'GB18030', 'gbk' => 'GB18030', 'cp936' => 'GB18030', 'gb18030' => 'GB18030',
        'big5' => 'CP950', 'cp950' => 'CP950',
        'windows-874' => 'CP874', 'tis-620' => 'CP874', 'cp874' => 'CP874',
    );

    if (preg_match('/^(?:windows-|cp)(125[0-8])$/D', $name, $page)) {
        return 'Windows-' . $page[1];
    }

    return isset($names[$name]) ? $names[$name] : '';
}

/**
 * The encoding an XML or HTML file that is not UTF-8 says it is in, by its
 * XML declaration or meta tag, when its bytes agree. Pure.
 *
 * @param string $bytes
 * @return string as pg_text_file_encoding(), '' when it says none that is read here
 */
function pg_text_declared_encoding($bytes)
{
    $start = ltrim(substr((string) $bytes, 0, 2048));

    if ((strncmp($start, '<', 1) !== 0)
        || (!preg_match('/^<\?xml\s[^>]*\bencoding\s*=\s*["\']\s*([\w.:-]+)/i', $start, $said)
            && !preg_match('/<meta\s[^>]*\bcharset\s*=\s*["\']?\s*([\w.:-]+)/i', $start, $said))) {
        return '';
    }

    $encoding = pg_text_set_by_name($said[1]);

    if (($encoding === '') || ($encoding === 'UTF-8')) {
        return '';
    }

    if (($encoding === 'CP874') || (strpos($encoding, 'Windows-') === 0)) {
        $letters = pg_text_page_letters($encoding);
        $high = (string) preg_replace('/[\x00-\x7F]+/', '', count_chars((string) $bytes, 3));

        return (strtr($high, array_fill_keys(array_keys($letters), '')) === '') ? $encoding : '';
    }

    return mb_check_encoding((string) $bytes, $encoding) ? $encoding : '';
}

/**
 * The encoding a text or CSV file with no byte order mark is read in: UTF-8
 * when all of it is, the one an XML or HTML file says
 * (pg_text_declared_encoding()), else the code page of its country
 * (pg_csv_country_encoding(), pg_text_code_page_fitting()). A line that is
 * UTF-8 by itself has no say in the one-byte page: it was added by another
 * program. No language is guessed from how often a letter comes.
 *
 * @param string      $bytes
 * @param string|null $language the site's own when null
 * @return string 'UTF-8', 'Windows-125x', or one of pg_csv_country_encoding()
 */
function pg_text_file_encoding($bytes, $language = null)
{
    $bytes = (string) $bytes;

    if (mb_check_encoding($bytes, 'UTF-8')) {
        return 'UTF-8';
    }

    $declared = pg_text_declared_encoding($bytes);

    if ($declared !== '') {
        return $declared;
    }

    $language = ($language === null) ? pg_text_site_language() : (string) $language;
    $country = pg_csv_country_encoding($bytes, $language);

    if ($country !== '') {
        return $country;
    }

    $seen = '';

    foreach (explode("\n", $bytes) as $line) {
        if (!mb_check_encoding($line, 'UTF-8')) {
            $seen = count_chars($seen . $line, 3);
        }
    }

    return pg_text_code_page_fitting($seen, $language);
}

/**
 * pg_text_file_encoding() of an open file, read a line at a time; the file
 * is left at its start. A country's two-byte letters are told from its first
 * lines.
 *
 * @param resource $handle
 * @return string
 */
function pg_text_handle_encoding($handle)
{
    rewind($handle);
    $seen = '';

    while (($line = fgets($handle)) !== false) {
        if (!mb_check_encoding($line, 'UTF-8')) {
            $seen = count_chars($seen . $line, 3);
        }
    }

    rewind($handle);

    if ($seen === '') {
        return 'UTF-8';
    }

    $sample = (string) fread($handle, 131072);

    // Never a part of a line: its last letter may be cut in two.
    if (!feof($handle) && (($end = strrpos($sample, "\n")) !== false)) {
        $sample = substr($sample, 0, $end + 1);
    }

    rewind($handle);
    $language = pg_text_site_language();
    $country = mb_check_encoding($sample, 'UTF-8') ? '' : pg_csv_country_encoding($sample, $language);

    return ($country !== '') ? $country : pg_text_code_page_fitting($seen, $language);
}

/**
 * An encoding of pg_text_file_encoding() by the name people know it by, not
 * mbstring's. Pure.
 *
 * @param string $encoding in either case
 * @return string
 */
function pg_text_encoding_label($encoding)
{
    $names = array('utf-8' => 'UTF-8', 'sjis-win' => 'Shift_JIS', 'uhc' => 'EUC-KR', 'gb18030' => 'GB18030', 'cp950' => 'Big5', 'cp874' => 'Windows-874');
    $encoding = strtolower((string) $encoding);

    return isset($names[$encoding]) ? $names[$encoding] : ucfirst($encoding);
}

/**
 * The language of the computers the site's files come from: the one the site
 * is written in, not the panel language of the reader; on an English site
 * the one of the store's country.
 *
 * @return string
 */
function pg_text_site_language()
{
    return pg_text_files_language(function_exists('pg_tr_source_language') ? pg_tr_source_language() : '', function () {
        // db_value() ends the request without a connection.
        return (class_exists('db', false) && !empty(db::$con)) ? pg_address_default_country() : '';
    });
}

/**
 * The language a site's files are read by. English is also the value of a
 * site nobody set a language for, so there the store's country answers, with
 * its first language of pg_lang_country_languages(); any other language wins
 * over the country.
 *
 * @param string          $language the site's own
 * @param string|callable $country  two letters, or a function that returns
 *                                  them (asked only on an English site)
 * @return string
 */
function pg_text_files_language($language, $country)
{
    $language = (string) $language;

    if (!preg_match('/^(?:en(?:[-_].*)?)?$/i', $language)) {
        return $language;
    }

    $country = strtoupper((string) (is_callable($country) ? call_user_func($country) : $country));

    // Serbian is written in the Latin alphabet there.
    if ($country === 'ME') {
        return 'sr-Latn';
    }

    $languages = pg_lang_country_languages($country);

    return $languages ? $languages[0] : $language;
}

/**
 * Bytes in a one-byte code page as UTF-8, a byte with no letter there as the
 * replacement mark.
 *
 * @param string $bytes
 * @param string $page
 * @return string
 */
function pg_text_page_utf8($bytes, $page)
{
    static $tables = array();

    $page = strtolower((string) $page);

    // Vietnamese writes a tone as a byte of its own after the letter; iconv
    // joins the two.
    if (($page === 'windows-1258') && function_exists('iconv')) {
        $text = @iconv('CP1258', 'UTF-8', (string) $bytes);

        if (is_string($text)) {
            return $text;
        }
    }

    if (!isset($tables[$page])) {
        $tables[$page] = pg_text_page_letters($page);

        for ($byte = 0x80; $byte <= 0xFF; $byte++) {
            $tables[$page] += array(chr($byte) => "\xEF\xBF\xBD");
        }
    }

    return strtr((string) $bytes, $tables[$page]);
}

/**
 * Bytes read in one character set from the first to the last, a part that
 * would be UTF-8 by itself too; a byte with no letter in the set as the
 * replacement mark.
 *
 * @param string $bytes
 * @param string $encoding a set of pg_office_csv_sets()
 * @return string
 */
function pg_text_set_utf8($bytes, $encoding)
{
    return (stripos($encoding, 'windows-') === 0) ? pg_text_page_utf8($bytes, $encoding) : pg_csv_country_utf8($bytes, $encoding);
}

/**
 * pg_text_set_utf8() for bytes that have to be in the set: null when one has
 * no letter there or a letter of several bytes is cut short. The bytes of
 * the two-byte sets are looked at here, as an older mbstring drops half a
 * letter without a word. Pure.
 *
 * @param string $bytes    whole lines
 * @param string $encoding 'utf-8' or a set of pg_office_csv_sets()
 * @return string|null
 */
function pg_text_set_strict($bytes, $encoding)
{
    $bytes = (string) $bytes;
    $encoding = strtolower((string) $encoding);

    if ($encoding === 'utf-8') {
        return mb_check_encoding($bytes, 'UTF-8') ? $bytes : null;
    }

    if (preg_match('/[\x80-\xFF]/', $bytes) !== 1) {
        return $bytes;
    }

    $letters = array(
        'sjis-win' => '[\xA1-\xDF]|[\x81-\x9F\xE0-\xFC][\x40-\x7E\x80-\xFC]',
        'uhc'      => '[\x81-\xFE][\x41-\x5A\x61-\x7A\x81-\xFE]',
        'gb18030'  => '[\x81-\xFE][\x40-\x7E\x80-\xFE]|[\x81-\xFE][0-9][\x81-\xFE][0-9]',
        'cp950'    => '[\x81-\xFE][\x40-\x7E\xA1-\xFE]',
    );

    if (isset($letters[$encoding])) {
        // What is no letter is all that stays.
        if (preg_replace('/[\x00-\x7F]+|' . $letters[$encoding] . '/', '', $bytes) !== '') {
            return null;
        }

        // A pair of bytes that is no letter comes out as the mark.
        $text = pg_text_set_utf8($bytes, $encoding);

        return (strpos($text, "\xEF\xBF\xBD") === false) ? $text : null;
    }

    $high = (string) preg_replace('/[\x00-\x7F]+/', '', count_chars($bytes, 3));

    return (strtr($high, array_fill_keys(array_keys(pg_text_page_letters($encoding)), '')) === '') ? pg_text_set_utf8($bytes, $encoding) : null;
}

/**
 * A file's bytes, or whole lines of them, as UTF-8 from an encoding of
 * pg_text_file_encoding(). In a one-byte page a line that is UTF-8 by itself
 * keeps its letters.
 *
 * @param string $bytes
 * @param string $encoding
 * @return string
 */
function pg_text_file_utf8($bytes, $encoding)
{
    $bytes = (string) $bytes;

    if (strcasecmp($encoding, 'UTF-8') === 0) {
        return $bytes;
    }

    if (stripos($encoding, 'windows-') !== 0) {
        return pg_csv_country_utf8($bytes, $encoding);
    }

    $lines = explode("\n", $bytes);

    foreach ($lines as $index => $line) {
        if (!mb_check_encoding($line, 'UTF-8')) {
            $lines[$index] = pg_text_page_utf8($line, $encoding);
        }
    }

    return implode("\n", $lines);
}

/**
 * UTF-8 text as the bytes of an encoding of pg_text_file_encoding().
 *
 * @param string $text
 * @param string $encoding
 * @return string|null null when one of its characters cannot be written there
 */
function pg_text_file_bytes($text, $encoding)
{
    $text = (string) $text;

    if (!mb_check_encoding($text, 'UTF-8')) {
        return null;
    }

    if (strcasecmp($encoding, 'UTF-8') === 0) {
        return $text;
    }

    $page = strtolower($encoding);

    if (($page === 'windows-1258') && function_exists('iconv')) {
        $bytes = @iconv('UTF-8', 'CP1258', $text);
        $back = is_string($bytes) ? pg_text_page_utf8($bytes, $page) : '';
    } elseif ((strpos($page, 'windows-') === 0) || ($page === 'cp874')) {
        $bytes = strtr($text, array_flip(pg_text_page_letters($page)));
        // What has no byte is left as it was, and so are its bytes.
        $back = pg_text_page_utf8($bytes, $page);
    } else {
        $bytes = mb_convert_encoding($text, $encoding, 'UTF-8');
        $back = is_string($bytes) ? pg_csv_country_utf8($bytes, $encoding) : '';
    }

    return (is_string($bytes) && ($back === $text)) ? $bytes : null;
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
