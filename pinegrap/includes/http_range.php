<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Byte ranges (RFC 9110 14): which part of a file a request asks for, and
 * sending that part; whether a Cache-Control keeps a shared cache from
 * storing an answer (RFC 9111 5.2.2); and the Content-Disposition a file is
 * sent with (RFC 6266).
 *
 * A media player asks for a sound or a video in parts: Safari plays nothing
 * that is not answered 206 Partial Content, and every player winds forward by
 * asking for the part it is about to play. The external API's file downloads
 * and get_file.php answer the same way from this one copy. It lives here,
 * outside functions.php, because get_file.php never loads functions.php
 * (router.php dispatches it that way on purpose). One copy, two includers:
 *
 *   functions.php   require_once at the top - everything ordinary
 *   get_file.php    require_once before it sends a file
 *
 * CONTRACT - the functions in this file may only call each other and PHP
 * itself.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR') && !defined('PG_GET_FILE')) {
    exit;
}

/**
 * The part of a file a Range header asks for (RFC 9110 14.2).
 *
 * A video player opens a file by asking for its first bytes and then for the
 * part it is about to play, so a clip starts and can be wound forward without
 * the whole file being fetched first. One range is served; a header asking
 * for several, a unit other than bytes, or anything that does not parse is
 * ignored and the whole file is sent, which the RFC allows and every client
 * copes with.
 *
 * @param string $header the Range header as sent
 * @param int    $size   the file's size in bytes
 * @return array|null|false array(first, last) byte positions, both included;
 *                          null to send the whole file; false when the range
 *                          lies past the end of the file (416)
 */
function pg_http_byte_range($header, $size)
{
    $size = max(0, (int) $size);

    if (!preg_match('/^\s*bytes\s*=\s*([^,]*?)\s*$/i', (string) $header, $match)) {
        return null;
    }

    if (!preg_match('/^(\d*)\s*-\s*(\d*)$/', $match[1], $bounds) || (($bounds[1] === '') && ($bounds[2] === ''))) {
        return null;
    }

    // A position longer than any file this software stores is past the end
    // as a first byte and the end itself as a last one; reading it as an int
    // would wrap.
    $huge = 18;

    if ($bounds[1] === '') {

        // bytes=-500 is the last 500 bytes.
        $suffix = (strlen(ltrim($bounds[2], '0')) > $huge) ? $size : (int) $bounds[2];

        if (($suffix <= 0) || ($size === 0)) {
            return false;
        }

        return array(max(0, $size - $suffix), $size - 1);
    }

    if ((strlen(ltrim($bounds[1], '0')) > $huge) || ((int) $bounds[1] >= $size)) {
        return false;
    }

    $first = (int) $bounds[1];
    $last = (($bounds[2] === '') || (strlen(ltrim($bounds[2], '0')) > $huge)) ? ($size - 1) : (int) $bounds[2];

    if ($last < $first) {
        return null;
    }

    return array($first, min($last, $size - 1));
}

/**
 * The part of a file to send, with the request's If-Range taken into account.
 *
 * If-Range asks for the part only while the file is still the one the client
 * holds a piece of; otherwise the whole file goes out, never a 416. It names
 * an ETag or a Last-Modified date, and must equal one of the validators this
 * response carries exactly: a weak ETag (W/...) never does.
 *
 * @param string $range      the Range header as sent ('' when there is none)
 * @param string $if_range   the If-Range header as sent ('' when there is none)
 * @param array  $validators the ETag and/or Last-Modified this response sends
 * @param int    $size       the file's size in bytes
 * @return array|null|false as pg_http_byte_range()
 */
function pg_http_range_answer($range, $if_range, $validators, $size)
{
    if (trim((string) $range) === '') {
        return null;
    }

    $if_range = trim((string) $if_range);

    if (($if_range !== '') && !in_array($if_range, array_map('strval', (array) $validators), true)) {
        return null;
    }

    return pg_http_byte_range($range, $size);
}

/**
 * The Content-Range header's value: the part sent (206), or the file's size
 * alone for a range that cannot be served (416).
 *
 * @param array|false $range array(first, last) as pg_http_byte_range() gives
 * @param int         $size  the file's size in bytes
 * @return string
 */
function pg_http_content_range($range, $size)
{
    if (!is_array($range)) {
        return 'bytes */' . max(0, (int) $size);
    }

    return 'bytes ' . (int) $range[0] . '-' . (int) $range[1] . '/' . max(0, (int) $size);
}

/**
 * How a file is answered to a request that may ask for a part of it: the
 * status, the headers that say which part, and the bytes to send with
 * pg_http_send_file_part(). Pure.
 *
 * @param string $range      the Range header as sent ('' when there is none)
 * @param string $if_range   the If-Range header as sent ('' when there is none)
 * @param array  $validators the ETag and/or Last-Modified this response sends
 * @param int    $size       the file's size in bytes
 * @return array status (200, 206 or 416), headers, first, length
 */
function pg_http_file_answer($range, $if_range, $validators, $size)
{
    $size = max(0, (int) $size);
    $part = pg_http_range_answer($range, $if_range, $validators, $size);
    $first = is_array($part) ? $part[0] : 0;
    $length = is_array($part) ? ($part[1] - $part[0] + 1) : (($part === false) ? 0 : $size);
    $headers = array('Accept-Ranges: bytes');

    if ($part !== null) {
        $headers[] = 'Content-Range: ' . pg_http_content_range($part, $size);
    }

    $headers[] = 'Content-Length: ' . $length;

    return array('status' => is_array($part) ? 206 : (($part === false) ? 416 : 200), 'headers' => $headers, 'first' => $first, 'length' => $length);
}

/**
 * Streams $length bytes of a file from $first in pieces, so a part of a large
 * video is never read into memory whole.
 *
 * @param string $path   the file on disk
 * @param int    $first  the first byte to send
 * @param int    $length how many bytes to send
 * @return void
 */
function pg_http_send_file_part($path, $first, $length)
{
    $handle = @fopen($path, 'rb');

    if (!$handle) {
        return;
    }

    if (($first > 0) && (@fseek($handle, $first) !== 0)) {
        fclose($handle);
        return;
    }

    while (($length > 0) && !feof($handle)) {
        $chunk = fread($handle, (int) min(1048576, $length));

        if (($chunk === false) || ($chunk === '')) {
            break;
        }

        echo $chunk;
        $length -= strlen($chunk);
        flush();
    }

    fclose($handle);
}

/**
 * Whether a Cache-Control value keeps every shared cache (a CDN, a proxy)
 * from storing the answer: it carries no-store, or a bare private. no-cache
 * or max-age=0 alone still let a shared cache store the body, and private
 * with field names ("private=\"Set-Cookie\"") leaves the body shareable. An
 * answer drawn for the signed-in person or the visitor needs this to be true.
 *
 * @param string $value the header's value, without "Cache-Control:"
 * @return bool
 */
function pg_cache_control_shared_safe($value)
{
    foreach (explode(',', strtolower((string) $value)) as $directive) {
        $directive = trim($directive);

        if (($directive === 'no-store') || ($directive === 'private')) {
            return true;
        }
    }

    return false;
}

/**
 * The files a page draws or plays by their address and stamps with their
 * change time on its way out (pg_version_assets()): pictures, fonts, video
 * and sound, lower case, without the dot.
 *
 * @return array
 */
function pg_file_stamped_extensions()
{
    return array(
        'png', 'jpg', 'jpeg', 'gif', 'svg', 'webp', 'avif', 'ico', 'bmp',
        'woff', 'woff2', 'ttf', 'otf', 'eot',
        'mp4', 'm4v', 'mov', 'webm', 'ogv', 'mp3', 'm4a', 'ogg', 'wav');
}

/**
 * How long a browser or a CDN may keep a stored file without asking again:
 * the Cache-Control directive that follows public or private.
 *
 * A picture, a font, a video or a sound keeps a week: a page prints its
 * address with a change stamp (pg_file_stamped_extensions()). Every other
 * file is reached by its bare address and changed under it: a .css or .js
 * saved again (Edit JS, Edit CSS, "{path}site.js" in a style), a price list
 * PDF deleted and uploaded again, linked in a page, an e-mail or a QR code.
 * Kept for a week, returning visitors would get the old one until the week
 * is over. Such an address is answered no-cache, so the browser and a CDN
 * ask each time and get 304 Not Modified while the file's Last-Modified is
 * the same. An address with a change stamp (?v= as pg_file_stamped_address()
 * and the designer print it, ?_t= on the designer canvas) changes on every
 * save and keeps the week.
 *
 * @param string $extension the file's extension, lower case, without the dot
 * @param array  $query     the request's query parameters ($_GET)
 * @return string "no-cache" or "max-age=604800"
 */
function pg_file_cache_lifetime($extension, $query)
{
    if (in_array((string) $extension, pg_file_stamped_extensions(), true)) {
        return 'max-age=604800';
    }

    foreach (array('v', '_t') as $stamp) {
        if (isset($query[$stamp]) && is_string($query[$stamp]) && ($query[$stamp] !== '')) {
            return 'max-age=604800';
        }
    }

    return 'no-cache';
}

/**
 * The Content-Disposition of a file answer (RFC 6266): inline or attachment,
 * the name in quotes, and the name in UTF-8 (RFC 8187) beside it when it is
 * not plain ASCII.
 *
 * The quotes keep a comma in the name: a header value may be a
 * comma-separated list, and Chrome reads "filename=a,b.jpg" as two
 * Content-Disposition values and refuses the answer
 * (ERR_RESPONSE_HEADERS_MULTIPLE_CONTENT_DISPOSITION), so the picture stays
 * empty and its address opens an error page. Names have been stored without
 * a comma since 2026.4.1 (pg_ascii_file_name()); a file stored before keeps
 * it. A quote, a backslash or a line break is removed, so the name can end
 * neither the quoted string nor the header.
 *
 * @param string $name   the name the browser saves the file under
 * @param bool   $inline shown in the browser, else downloaded
 * @return string the header's value, without "Content-Disposition:"
 */
function pg_http_content_disposition($name, $inline)
{
    $name = preg_replace('/["\\\\\r\n]/', '', (string) $name);

    // One underscore a letter, a hyphen for a dash; a name that is not UTF-8
    // is cut byte by byte.
    $ascii = preg_replace('/[^\x20-\x7e]/u', '_', str_replace(array('–', '—'), '-', $name));

    if (!is_string($ascii)) {
        $ascii = preg_replace('/[^\x20-\x7e]/', '_', $name);
    }

    return ($inline ? 'inline' : 'attachment') . '; filename="' . $ascii . '"'
        . (($ascii !== $name) ? "; filename*=UTF-8''" . rawurlencode($name) : '');
}

/**
 * Whether a stored file is always downloaded, never opened in the browser,
 * though its content type is known: an office file or a table, whose bytes
 * the browser may not take for another type either. Pure.
 *
 * @param string $extension the file name's extension, lower case
 * @return bool
 */
function pg_http_always_downloaded($extension)
{
    return in_array($extension, array('docx', 'xlsx', 'pptx', 'csv'), true);
}

/**
 * The Content-Encoding a stored file is sent with: gzip for a .svgz whose
 * bytes are gzip-compressed (a browser draws such a file only when told so,
 * as a web server's own AddEncoding does), else '' (sent as stored). A .gz
 * archive is a file to download, never an encoding.
 *
 * @param string $extension the file name's extension, lower case
 * @param string $head      the file's first bytes
 * @return string the header's value, without "Content-Encoding:", or ''
 */
function pg_http_content_encoding($extension, $head)
{
    return (($extension === 'svgz') && (strncmp((string) $head, "\x1f\x8b", 2) === 0)) ? 'gzip' : '';
}
