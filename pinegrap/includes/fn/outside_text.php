<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Texts that come from outside and are not UTF-8: a form sent by an old
 * program, a name another service cut in the middle of a letter, a feed
 * saved in the country's code page. On such a text json_decode() and a
 * pattern with the u modifier answer null, an XML reader stops, h() prints
 * nothing and the database loses letters, so it is mended where it comes in.
 *
 * Loaded by its callers, and for a request's fields only when one of them is
 * not UTF-8 (pg_request_fields_utf8()).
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
 * How many letters of a text are whole UTF-8 letters past ASCII and how many
 * bytes belong to none.
 *
 * @param string $text
 * @return int[] whole, broken
 */
function pg_outside_count($text)
{
    $letter = '[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEF][\x80-\xBF]{2}|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2}';

    return array(
        (int) preg_match_all('/' . $letter . '/', $text),
        (int) preg_match_all('/(?:' . $letter . ')(*SKIP)(*FAIL)|[\x80-\xFF]/', $text),
    );
}

/**
 * Whether a text that is not UTF-8 is one in a code page, by its counts, and
 * not a UTF-8 text with a damaged letter. In a code page two letters beside
 * each other look like one of UTF-8 now and then.
 *
 * @param int    $whole
 * @param int    $broken
 * @param string $end the last bytes of the text
 * @return bool
 */
function pg_outside_in_page($whole, $broken, $end)
{
    if ($broken <= 2 * $whole) {
        return false;
    }

    // The only broken letter is the last one and looks like the beginning of
    // a UTF-8 letter: the text was cut there.
    if (($whole === 0) && preg_match('/(?:[\xC3-\xC5]|[\xE0-\xEF][\x80-\xBF]|[\xF0-\xF4][\x80-\xBF]{1,2})$/D', $end, $cut) && ($broken === strlen($cut[0]))) {
        return false;
    }

    return true;
}

/**
 * A text from outside as UTF-8. One that is UTF-8 comes back as it is, one in
 * a code page is read in the page of the site's language but for its lines
 * that are UTF-8, and a damaged letter in a UTF-8 text becomes the replacement
 * mark with the rest kept.
 *
 * @param string      $text
 * @param string|null $language the site's own when null
 * @return string
 */
function pg_outside_text($text, $language = null)
{
    $text = (string) $text;

    if (mb_check_encoding($text, 'UTF-8')) {
        return $text;
    }

    list($whole, $broken) = pg_outside_count($text);

    if (!pg_outside_in_page($whole, $broken, substr($text, -4))) {
        return pg_json_utf8_substitute($text);
    }

    return pg_json_utf8_substitute(pg_text_file_utf8($text, pg_outside_set($text, $language)));
}

/**
 * The character set of bytes that are in a code page.
 *
 * @param string      $bytes
 * @param string|null $language
 * @return string
 */
function pg_outside_set($bytes, $language)
{
    $language = ($language === null) ? pg_text_site_language() : (string) $language;
    $country = pg_csv_country_encoding($bytes, $language);

    return ($country !== '') ? $country : pg_text_code_page_fitting(count_chars($bytes, 3), $language);
}

/**
 * The fields of a request with their texts as pg_outside_text() gives them.
 * A password and a token keep the bytes they were sent with: they are
 * compared with what was stored of the same bytes.
 *
 * @param array       $fields
 * @param string|null $language
 * @return array
 */
function pg_outside_fields(array $fields, $language = null)
{
    foreach ($fields as $key => $value) {
        if (is_array($value)) {
            $fields[$key] = pg_outside_fields($value, $language);
        } elseif (is_string($value) && !preg_match('~pass|token~i', (string) $key)) {
            $fields[$key] = pg_outside_text($value, $language);
        }
    }

    return $fields;
}

/**
 * The JSON text another service sent, mended where json_decode() would refuse
 * all of it for one letter: bytes that are not UTF-8, and half of a letter
 * written as an escape (\ud83d without its second half). Other texts come
 * back as they are.
 *
 * @param string      $json
 * @param string|null $language
 * @return string
 */
function pg_outside_json_text($json, $language = null)
{
    $json = pg_outside_text($json, $language);

    if (stripos($json, '\\ud') === false) {
        return $json;
    }

    $mended = preg_replace('/(?:\\\\u[dD][89abAB][0-9a-fA-F]{2}\\\\u[dD][c-fC-F][0-9a-fA-F]{2}|\\\\(?!u[dD][89a-fA-F]).)(*SKIP)(*FAIL)|\\\\u[dD][89a-fA-F][0-9a-fA-F]{2}/s', '\\ufffd', $json);

    return is_string($mended) ? $mended : $json;
}

/**
 * json_decode() to arrays of a body from outside; null when it is no JSON.
 *
 * @param string      $json
 * @param int         $options  of json_decode()
 * @param string|null $language
 * @return mixed
 */
function pg_outside_json($json, $options = 0, $language = null)
{
    $value = json_decode((string) $json, true, 512, $options);

    if (($value === null) && in_array(json_last_error(), array(JSON_ERROR_UTF8, JSON_ERROR_UTF16), true)) {
        $value = json_decode(pg_outside_json_text($json, $language), true, 512, $options);
    }

    return $value;
}

/**
 * The body of another service's answer or message. A JSON one that
 * json_decode() refuses for a letter comes back mended, so its readers need
 * not know of it; every other body keeps its bytes.
 *
 * @param string      $body
 * @param string|null $language
 * @return string
 */
function pg_outside_answer($body, $language = null)
{
    $body = (string) $body;

    if (preg_match('/^\s*[{\[]/', $body) !== 1) {
        return $body;
    }

    if (mb_check_encoding($body, 'UTF-8') && (stripos($body, '\\ud') === false)) {
        return $body;
    }

    $mended = pg_outside_json_text($body, $language);

    return (($mended !== $body) && (json_decode($mended) !== null)) ? $mended : $body;
}

/**
 * Whether an XML text says in its declaration that it is in another set than
 * UTF-8: an XML reader reads it by that.
 *
 * @param string $head the start of the text
 * @return bool
 */
function pg_outside_xml_says($head)
{
    return (preg_match('/^(?:\xEF\xBB\xBF)?\s*<\?xml\s[^>]*?\bencoding\s*=\s*["\']([^"\']+)/i', (string) $head, $said) === 1)
        && !in_array(strtolower(trim($said[1])), array('utf-8', 'utf8'), true);
}

/**
 * pg_outside_text() of an XML answer, as its bytes when it says its set.
 *
 * @param string      $xml
 * @param string|null $language
 * @return string
 */
function pg_outside_xml($xml, $language = null)
{
    return pg_outside_xml_says(substr((string) $xml, 0, 1024)) ? (string) $xml : pg_outside_text($xml, $language);
}

/**
 * pg_outside_text() of a file, where it is and a part at a time. A file with
 * a NUL byte near its start (a workbook, a zip, UTF-16) and an XML file that
 * says another set keep their bytes.
 *
 * @param string      $file
 * @param bool        $page     whether a file wholly in a code page is read in
 *                              it; without it that file keeps its bytes
 * @param string|null $language
 * @return string '' or 'write', the file untouched then
 */
function pg_outside_file($file, $page = true, $language = null)
{
    $file = (string) $file;
    $head = is_file($file) ? (string) @file_get_contents($file, false, null, 0, 1024) : '';

    if (($head === '') || (strpos($head, "\0") !== false) || pg_outside_xml_says($head)) {
        return '';
    }

    $whole = 0;
    $broken = 0;
    $seen = '';
    $sample = '';
    $end = '';

    foreach (pg_outside_file_parts($file) as $part) {
        $end = substr($end . substr($part, -4), -4);

        if (mb_check_encoding($part, 'UTF-8')) {
            $whole += mb_strlen($part, 'UTF-8') - (int) preg_match_all('/[\x00-\x7F]/', $part);
            continue;
        }

        $counts = pg_outside_count($part);
        $whole += $counts[0];
        $broken += $counts[1];
        $seen = count_chars($seen . $part, 3);
        $sample = ($sample === '') ? $part : $sample;
    }

    if ($broken === 0) {
        return '';
    }

    $set = '';

    if (pg_outside_in_page($whole, $broken, $end)) {
        if (!$page) {
            return '';
        }

        $language = ($language === null) ? pg_text_site_language() : (string) $language;
        $country = pg_csv_country_encoding($sample, $language);
        $set = ($country !== '') ? $country : pg_text_code_page_fitting($seen, $language);
    }

    // Beside the file first: a full disk leaves it whole.
    $copy = $file . '.utf8';
    $to = @fopen($copy, 'wb');
    $written = ($to !== false);
    $bytes = 0;

    foreach ($written ? pg_outside_file_parts($file) : array() as $part) {
        $part = pg_json_utf8_substitute(($set !== '') ? pg_text_file_utf8($part, $set) : $part);
        $bytes += strlen($part);

        if (!($written = pg_stream_write_all($to, $part))) {
            break;
        }
    }

    $written = ($to !== false) && fclose($to) && $written;
    clearstatcache(true, $copy);

    if (!$written || (@filesize($copy) !== $bytes) || !@rename($copy, $file)) {
        @unlink($copy);

        return 'write';
    }

    return '';
}

/**
 * A file in parts of about 64 KB, none of which ends inside a letter: the
 * bytes past ASCII at a part's end go with the next one.
 *
 * @param string $file
 * @return Generator of strings
 */
function pg_outside_file_parts($file)
{
    $handle = @fopen($file, 'rb');
    $rest = '';

    while ($handle && !feof($handle)) {
        $part = $rest . (string) fread($handle, 65536);
        $kept = strlen(rtrim($part, "\x80..\xFF"));

        // A long run without one ASCII byte is given as it is.
        if (($kept === 0) && (strlen($part) < 1048576)) {
            $rest = $part;
            continue;
        }

        $kept = ($kept === 0) ? strlen($part) : $kept;
        $rest = (string) substr($part, $kept);

        yield (string) substr($part, 0, $kept);
    }

    if ($handle) {
        fclose($handle);
    }

    if ($rest !== '') {
        yield $rest;
    }
}
