<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The answer of a request that ended because a file of the software is
 * missing or cut, as an update or a first upload that stopped half way
 * leaves it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Loaded by functions.php and install/index.php after a fatal error only. Any other file may be the
// missing one: no database, no lang(), and no function of another file is
// called without asking whether it is there.

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The file of the software an error found missing or cut, relative to the
 * software directory. '' for any other error, and for a file or code of the
 * site itself (data/, eval()). Pure.
 *
 * @param array|null $error  error_get_last()
 * @param string     $folder the software directory
 * @return string
 */
function pg_files_incomplete_file($error, $folder)
{
    if (!is_array($error)) {
        return '';
    }

    $type = (int) $error['type'];
    $message = (string) $error['message'];
    $file = '';

    if (($type & (E_ERROR | E_COMPILE_ERROR)) && preg_match("/Failed opening required '([^']+)'/", $message, $match)) {
        $file = $match[1];
    } elseif (($type === E_PARSE) || (($type === E_ERROR) && (strpos($message, 'Uncaught ParseError') === 0))) {
        $file = (string) $error['file'];
    }

    $file = str_replace('\\', '/', $file);
    $folder = rtrim(str_replace('\\', '/', (string) $folder), '/') . '/';

    if ((strpos($file, $folder) !== 0) || (substr($file, -4) !== '.php')) {
        return '';
    }

    // The installer names its files from its own folder: install/../functions.php.
    $file = preg_replace('~^[^/]+/\.\./~', '', substr($file, strlen($folder)));

    return (strpos($file, 'data/') === 0) ? '' : $file;
}

/**
 * Whether nothing was installed in this folder yet: its data/config.php is
 * not there or holds no more than the PHP tags. Pure.
 *
 * @param string|false $config the file's text, false for none
 * @return bool
 */
function pg_files_incomplete_new($config)
{
    return !preg_match('/\w/', str_replace('<?php', '', (string) $config));
}

/**
 * The answer's text. In both languages, as the site's own is not known. Pure.
 *
 * @param string $kind       html | json | api (pg_db_guard_answer_kind())
 * @param string $request_id the Site API's
 * @param bool   $new        pg_files_incomplete_new()
 * @return string
 */
function pg_files_incomplete_body($kind, $request_id = '', $new = false)
{
    $message = 'This site is not available right now. Please come back a little later.';

    if ($kind === 'api') {
        return json_encode(array('error' => array('code' => 'files_incomplete', 'message' => $message, 'request_id' => (string) $request_id)));
    }

    if ($kind === 'json') {
        return json_encode(array('status' => 'error', 'code' => 'files_incomplete', 'error' => $message, 'message' => $message, 'retry_after' => 30));
    }

    $title = 'Bu site şu anda kullanılamıyor. Lütfen biraz sonra yeniden gelin.';
    $advice = 'Site yöneticisi için: yazılımın dosyaları eksik; çoğu zaman yarıda kalan bir güncellemeden sonra olur. Yazılımın güncelleme paketindeki (kurulum paketi değil) dosyaları sitenin ana klasörüne yeniden kopyalayın, sonra kurulum adresini açıp yükseltmeyi bitirin. Eksik dosyanın adı sunucunun hata günlüğündedir.';
    $title_en = $message;
    $advice_en = 'For the site\'s administrator: the software\'s files are incomplete, most often after an update that stopped half way. Copy the files of the software\'s update package (not the installation package) over the site\'s main folder again, then open the install address and finish the upgrade. The server\'s error log names the missing file.';

    if ($new) {
        $title = 'Kurulum başlayamıyor: yazılımın bazı dosyaları sunucuda eksik.';
        $advice = 'Çoğu zaman dosyaların yüklenmesi yarıda kalmıştır. Kurulum paketindeki bütün dosyaları aynı klasöre yeniden yükleyin, yüklemenin bitmesini bekleyin ve bu sayfayı yeniden açın. Henüz hiçbir şey kurulmadı. Eksik dosyanın adı sunucunun hata günlüğündedir.';
        $title_en = 'The installation cannot start: some files of the software are missing on the server.';
        $advice_en = 'Most often the upload of the files stopped half way. Upload all files of the installation package into the same folder again, wait until the upload has ended, and open this page again. Nothing was installed yet. The server\'s error log names the missing file.';
    }

    return '<!DOCTYPE html><html lang="tr"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>503</title></head>'
        . '<body style="font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;margin:0;display:flex;min-height:100vh;align-items:center;justify-content:center;text-align:center;color:#333;background:#fafafa">'
        . '<div style="padding:2rem;max-width:34rem;line-height:1.5">'
        . '<h1 style="font-size:1.25rem;margin:0 0 1.5rem">' . $title . '</h1>'
        . '<p style="margin:0 0 2rem;font-size:.875rem;color:#666">' . $advice . '</p>'
        . '<div lang="en"><h2 style="font-size:1.25rem;margin:0 0 1.5rem">' . $title_en . '</h2>'
        . '<p style="margin:0;font-size:.875rem;color:#666">' . $advice_en . '</p></div>'
        . '</div></body></html>';
}

/**
 * Answers a request that ended in such an error with 503, and names the file
 * in the server's log.
 *
 * @param array|null $error error_get_last()
 * @return bool false: another error, or the answer is on its way already
 */
function pg_files_incomplete_answer($error)
{
    $file = pg_files_incomplete_file($error, PG_FUNCTIONS_DIR);

    if ($file === '') {
        return false;
    }

    // api.php says so itself while an update replaces the files.
    if (function_exists('pg_update_fault_answer') && pg_update_fault_answer()) {
        return true;
    }

    // A site whose settings are kept elsewhere is known by its database.
    $new = !defined('DB_HOST') && pg_files_incomplete_new(@file_get_contents(PG_FUNCTIONS_DIR . '/data/config.php'));

    if (function_exists('error_log')) {
        @error_log('Pinegrap: the software\'s files are incomplete: ' . $file . ' is missing or cut. ' . ($new ? 'Upload the files of the installation package again.' : 'Copy the files of the update package over the site again.'));
    }

    $kind = function_exists('pg_db_guard_answer_kind') ? pg_db_guard_answer_kind(PHP_SAPI, $_SERVER) : ((PHP_SAPI === 'cli') ? 'text' : 'html');

    // A cron run has the log line; the Site API answers its own faults once
    // it has loaded.
    if (($kind === 'text') || headers_sent() || (($kind === 'api') && function_exists('api_fault_shutdown'))) {
        return false;
    }

    while ((ob_get_level() > 0) && @ob_end_clean()) {
    }

    // The whole line: after a fatal error PHP has set a 500 line of its own,
    // which http_response_code() does not replace.
    header('HTTP/1.1 503 Service Unavailable', true, 503);
    header('Retry-After: 30');
    header('Cache-Control: no-store, max-age=0');
    header('Content-Type: ' . (($kind === 'html') ? 'text/html' : 'application/json') . '; charset=utf-8');

    $request_id = '';

    if (($kind === 'api') && function_exists('pg_db_guard_request_id')) {
        $request_id = pg_db_guard_request_id();
        header('X-Request-Id: ' . $request_id);
    }

    echo pg_files_incomplete_body($kind, $request_id, $new);

    return true;
}
