<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The options every PDF drawn by dompdf is made with, and the fonts a
 * document template brings of its own (@font-face). dompdf copies such a font
 * into its font folder and names it in installed-fonts.json; left alone, that
 * folder is its own lib/fonts, inside the software. Here it is
 * data/cache/dompdf, beside the font measures and the temporary files, and
 * the whole folder may be emptied at any time.
 *
 * Loaded by the places that make a PDF.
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
 * dompdf's options for a document: remote fetching and embedded PHP off,
 * rooted at the software directory, everything it writes under
 * data/cache/dompdf. The library's autoloader is loaded before.
 *
 * Two PDFs that bring a font take turns, since dompdf writes the font files in
 * place and another PDF may be reading them: $hold keeps the turn until the
 * caller's variable goes away. Where the folder cannot be written, the
 * template's fonts are refused and the text is drawn with DejaVu Sans;
 * without that, the library ends in a fatal error.
 *
 * @param string        $html      the document, as loadHtml() is given it
 * @param resource|null $hold      set to the lock of a document with a font
 * @param string        $directory another folder than data/cache/dompdf
 * @return \Dompdf\Options
 */
function pg_pdf_options($html, &$hold = null, $directory = '')
{
    if ($directory === '') {
        $directory = PG_FUNCTIONS_DIR . '/data/cache/dompdf';
    }

    if (!is_dir($directory)) {
        @mkdir($directory, 0755, true);
    }

    $options = new \Dompdf\Options();
    $options->setIsRemoteEnabled(false);
    $options->setIsPhpEnabled(false);
    $options->setDefaultFont('DejaVu Sans');
    $options->setChroot(PG_FUNCTIONS_DIR);
    $options->setFontDir($directory);
    $options->setFontCache($directory);
    $options->setTempDir($directory);
    $options->setLogOutputFile('');

    if (!pg_dir_writable($directory)) {
        $refuse = function ($uri) {
            return pg_pdf_is_font($uri) ? array(false, 'The font folder is not writable.') : array(true, null);
        };

        $options->addAllowedProtocol('data://', $refuse);
        $options->addAllowedProtocol('file://', array($options, 'validateLocalUri'), $refuse);

        return $options;
    }

    if (stripos((string) $html, '@font-face') !== false) {
        $hold = pg_pdf_fonts_hold($directory);
    }

    pg_pdf_fonts_check($directory, $options->getRootDir() . '/lib/fonts');

    return $options;
}

/**
 * Wait for the turn of a PDF that brings a font, at most 15 seconds: a PDF
 * made beside another is better than none.
 *
 * @param string $directory
 * @return resource|null  the lock, given back when the variable goes away
 */
function pg_pdf_fonts_hold($directory)
{
    $handle = @fopen($directory . '/fonts.lock', 'c');

    if (!$handle) {
        return null;
    }

    $until = microtime(true) + 15;

    while (!flock($handle, LOCK_EX | LOCK_NB, $busy)) {
        // Not busy: the disk knows no locks.
        if (!$busy || (microtime(true) > $until)) {
            fclose($handle);
            return null;
        }

        usleep(50000);
    }

    return $handle;
}

/**
 * Put the list of the templates' fonts right before dompdf reads it.
 *
 * dompdf takes a font named in the list for present and never copies it
 * again, so a font whose files are gone is taken off the list, with the
 * measures kept of it, and the next template that brings it adds it anew. A
 * font under the name of one of the library's own (DejaVu Sans, serif) is
 * taken off too: it would be drawn in every other document as well. The fonts
 * an earlier version kept in the library's folder are still found there by
 * their name.
 *
 * @param string $directory
 * @param string $library   the library's own font folder
 */
function pg_pdf_fonts_check($directory, $library)
{
    $file = $directory . '/' . \Dompdf\FontMetrics::USER_FONTS_FILE;
    $earlier = $library . '/' . \Dompdf\FontMetrics::USER_FONTS_FILE;

    if (!is_file($file) && !is_file($earlier)) {
        return;
    }

    $listed = is_file($file) ? json_decode((string) @file_get_contents($file), true) : array();
    $fonts = is_array($listed) ? $listed : array();

    if (is_file($earlier)) {
        foreach ((array) json_decode((string) @file_get_contents($earlier), true) as $family => $variants) {
            foreach ((array) $variants as $variant => $name) {
                if (!isset($fonts[$family][$variant])) {
                    $fonts[$family][$variant] = (basename((string) $name) === (string) $name) ? $library . '/' . $name : (string) $name;
                }
            }
        }
    }

    $bundled = (array) json_decode((string) @file_get_contents($library . '/installed-fonts.dist.json'), true);
    $kept = array();

    foreach ($fonts as $family => $variants) {
        if (isset($bundled[$family])) {
            continue;
        }

        foreach ((array) $variants as $variant => $name) {
            $path = (basename((string) $name) === (string) $name) ? $directory . '/' . $name : (string) $name;

            if (is_file($path . '.ttf') && is_file($path . '.ufm')) {
                $kept[$family][$variant] = (string) $name;
            } else {
                @unlink($directory . '/' . basename($path) . '.ufm.json');
            }
        }
    }

    if ($kept === $listed) {
        return;
    }

    // Written beside and moved over, so no PDF reads half a list.
    $temporary = @tempnam($directory, 'fonts-');

    if ($temporary && (@file_put_contents($temporary, json_encode($kept, JSON_PRETTY_PRINT)) !== false) && @rename($temporary, $file)) {
        if (function_exists('chmod')) {
            @chmod($file, 0644);
        }
    } elseif ($temporary) {
        @unlink($temporary);
    }
}

/**
 * Whether an address dompdf is about to read holds a font, by its first
 * bytes: a template may name any type for it.
 *
 * @param string $uri a data: address or a file
 * @return bool
 */
function pg_pdf_is_font($uri)
{
    $uri = (string) $uri;

    if (stripos($uri, 'data:') === 0) {
        $comma = strpos($uri, ',');
        $head = ($comma === false) ? '' : ltrim(substr($uri, $comma + 1, 64));
        $start = (stripos(substr($uri, 0, (int) $comma), ';base64') !== false)
            ? (string) base64_decode(substr($head, 0, 8))
            : rawurldecode($head);
    } else {
        $start = (string) @file_get_contents(preg_replace('~^file://~i', '', $uri), false, null, 0, 4);
    }

    return in_array(substr($start, 0, 4), array("\0\1\0\0", 'true', 'OTTO', 'ttcf', 'wOFF', 'wOF2'), true);
}
