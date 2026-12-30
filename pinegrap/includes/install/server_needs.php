<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the installer answers on a server whose PHP is too old or lacks an
 * extension the software needs: a page that names it and says what to do.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Loaded by install/index.php alone, on such a server only. Nothing of the
// software is loaded beside it, so the texts are here and not in lang(), and
// none of the extensions it reports on is used. An old PHP has to read it:
// no "??", no types, no "[]".

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The extensions the request is refused for. A new installation needs them
 * all. A site that is there already may have run without openssl or curl, and
 * its upgrade or restore is not stopped for them. Pure.
 *
 * @param array        $lacking the needed extensions that are not loaded
 * @param string|false $config  the text of data/config.php, false for none
 * @return array
 */
function pg_install_needs_refused($lacking, $config)
{
    // A folder that was never installed holds no more than the PHP tags.
    if (preg_match('/\w/', str_replace('<?php', '', (string) $config))) {
        $lacking = array_diff($lacking, array('openssl', 'curl'));
    }

    return array_values($lacking);
}

/**
 * 'tr' or 'en': the language in the address, else the first of the two the
 * browser names. Pure.
 *
 * @param mixed  $asked  the "local" parameter
 * @param string $header the Accept-Language header
 * @return string
 */
function pg_install_needs_language($asked, $header)
{
    if (is_string($asked) && preg_match('/^[a-z]{2}$/', $asked)) {
        return ($asked === 'tr') ? 'tr' : 'en';
    }

    return preg_match('/^(?:(?!\s*en)[^,]*,)*\s*tr\b/i', (string) $header) ? 'tr' : 'en';
}

/**
 * The texts: 'title', 'items' (what is missing, a line each) and 'steps'
 * (what to do). Plain text. Pure.
 *
 * @param bool   $old        PHP is older than the software supports
 * @param array  $extensions names of the missing extensions
 * @param string $language   'tr' or 'en'
 * @return array
 */
function pg_install_needs_texts($old, $extensions, $language)
{
    $turkish = ($language === 'tr');
    $items = array();
    $steps = array();

    if ($old) {
        $items[] = $turkish ? 'PHP 7.1 veya daha yeni bir sürüm gerekiyor; bu sunucudaki PHP daha eski.' : 'PHP 7.1 or later is needed; the PHP of this server is older.';
        $steps[] = $turkish ? 'Barındırma panelinizde bu site için daha yeni bir PHP sürümü seçin.' : 'Choose a newer PHP version for this site in your hosting panel.';
    }

    foreach ($extensions as $extension) {
        $items[] = $turkish ? 'PHP eklentisi eksik: ' . $extension : 'Missing PHP extension: ' . $extension;
    }

    if (count($extensions) > 0) {
        $steps[] = $turkish ? 'Barındırma panelinizin PHP ayarlarında, PHP eklentileri listesinden eksik olanları açın.' : 'In the PHP settings of your hosting panel, turn on what is missing in the list of PHP extensions.';
    }

    $steps[] = $turkish ? 'Böyle bir ayar bulamazsanız bu sayfadaki listeyi barındırma firmanıza gönderin ve açmalarını isteyin.' : 'If you find no such setting, send the list on this page to your hosting company and ask them to do it.';
    $steps[] = $turkish ? 'Sunucuyu kendiniz yönetiyorsanız eksik olanı kurun ve PHP\'yi yeniden başlatın.' : 'If you run the server yourself, install what is missing and restart PHP.';
    $steps[] = $turkish ? 'Sonra bu sayfayı yeniden açın.' : 'Then open this page again.';

    return array(
        'title' => $turkish ? 'Bu sunucuda gerekli bir şey eksik' : 'This server lacks something that is needed',
        'items' => $items,
        'do' => $turkish ? 'Ne yapmalı?' : 'What to do',
        'steps' => $steps,
        'untouched' => $turkish ? 'Hiçbir şey kurulmadı ve değiştirilmedi.' : 'Nothing was installed or changed.'
    );
}

/**
 * The page. Pure.
 *
 * @param array  $texts    pg_install_needs_texts()
 * @param string $language 'tr' or 'en'
 * @return string HTML
 */
function pg_install_needs_page($texts, $language)
{
    $list = '';

    foreach ($texts['items'] as $item) {
        $list .= '<li>' . htmlspecialchars($item, ENT_QUOTES, 'UTF-8') . '</li>';
    }

    $steps = '';

    foreach ($texts['steps'] as $step) {
        $steps .= '<li>' . htmlspecialchars($step, ENT_QUOTES, 'UTF-8') . '</li>';
    }

    $title = htmlspecialchars($texts['title'], ENT_QUOTES, 'UTF-8');

    return '<!DOCTYPE html><html lang="' . $language . '"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><meta name="color-scheme" content="light dark"><title>' . $title . '</title></head>'
        . '<body style="font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;margin:0;line-height:1.5">'
        . '<main style="max-width:34rem;margin:0 auto;padding:3rem 1.25rem">'
        . '<h1 style="font-size:1.5rem;line-height:1.25;margin:0 0 1rem">' . $title . '</h1>'
        . '<ul style="margin:0 0 2rem;padding-left:1.25rem;font-weight:600">' . $list . '</ul>'
        . '<h2 style="font-size:1.125rem;margin:0 0 .5rem">' . htmlspecialchars($texts['do'], ENT_QUOTES, 'UTF-8') . '</h2>'
        . '<ul style="margin:0 0 2rem;padding-left:1.25rem">' . $steps . '</ul>'
        . '<p style="margin:0">' . htmlspecialchars($texts['untouched'], ENT_QUOTES, 'UTF-8') . '</p>'
        . '</main></body></html>';
}

/**
 * Ends the request when the server lacks something the installer cannot do
 * without: the page, or lines of text and exit status 1 on the command line.
 *
 * @param array $lacking the needed extensions that are not loaded
 */
function pg_install_needs_stop($lacking)
{
    $old = version_compare(PHP_VERSION, '7.1.0', '<');
    $refused = pg_install_needs_refused($lacking, @file_get_contents(PG_FUNCTIONS_DIR . '/data/config.php'));

    if (!$old && (count($refused) === 0)) {
        return;
    }

    if (PHP_SAPI === 'cli') {
        $texts = pg_install_needs_texts($old, $refused, 'en');
        @file_put_contents('php://stderr', $texts['title'] . ":\n- " . implode("\n- ", $texts['items']) . "\n" . $texts['untouched'] . "\n");
        exit(1);
    }

    $language = pg_install_needs_language(isset($_GET['local']) ? $_GET['local'] : '', isset($_SERVER['HTTP_ACCEPT_LANGUAGE']) ? $_SERVER['HTTP_ACCEPT_LANGUAGE'] : '');

    header('HTTP/1.1 503 Service Unavailable', true, 503);
    header('Cache-Control: no-store, max-age=0');
    header('Content-Type: text/html; charset=utf-8');
    echo pg_install_needs_page(pg_install_needs_texts($old, $refused, $language), $language);
    exit;
}
