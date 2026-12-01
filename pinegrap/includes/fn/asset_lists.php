<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: the lists of the scripts and stylesheets served
// minified, each read from its own file under includes/asset_lists/.
//
// Loaded by functions.php through require_once, never on its own.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The sources one list file names, in its order: one path under the software
 * directory a line. A blank line and a line starting with '#' are left out,
 * and spaces around a path are not part of it.
 *
 * @param string $text the list file's text
 * @return array paths under the software directory
 */
function pg_asset_list_parse($text)
{
    $out = array();

    foreach (preg_split('/\r\n|\r|\n/', (string) $text) as $line) {
        $line = trim($line);

        if (($line === '') || ($line[0] === '#')) {
            continue;
        }

        $out[] = $line;
    }

    return $out;
}

/**
 * The list files of one kind, read once per request: includes/asset_lists/js/
 * for the scripts, includes/asset_lists/css/ for the stylesheets. A bundle is
 * added by adding its file, <name>.txt, whose name is the bundle's without
 * '.min.js' or '.min.css'; the files are taken in name order.
 *
 * @param string $kind 'js' or 'css'
 * @return array name => sources, in their file's order
 */
function pg_asset_lists($kind)
{
    static $lists = array();

    if (isset($lists[$kind])) {
        return $lists[$kind];
    }

    $out = array();
    $files = in_array($kind, array('js', 'css'), true) ? glob(PG_FUNCTIONS_DIR . '/includes/asset_lists/' . $kind . '/*.txt') : array();

    foreach (is_array($files) ? $files : array() as $path) {
        $name = basename($path, '.txt');

        if (!preg_match('/^[a-z0-9_]+$/', $name)) {
            continue;
        }

        $text = @file_get_contents($path);
        $out[$name] = pg_asset_list_parse(($text === false) ? '' : $text);
    }

    ksort($out, SORT_STRING);
    $lists[$kind] = $out;
    return $out;
}

/**
 * The stylesheets served minified: each .min.css under assets/css/ and the
 * source it is built from by tools/build_css.php (comments and spare
 * whitespace taken out, see tools/css_minify.php), from the lists under
 * includes/asset_lists/css/. After editing a source, run the tool; CI fails
 * a .min.css that no longer matches.
 *
 * @return array .min.css path => source path, both under the software directory
 */
function pg_css_bundles()
{
    $bundles = array();

    foreach (pg_asset_lists('css') as $name => $sources) {
        // One source a stylesheet: the first line of its list.
        if (isset($sources[0])) {
            $bundles['assets/css/' . $name . '.min.css'] = $sources[0];
        }
    }

    return $bundles;
}

/**
 * The panel scripts that are served minified, and what each is built from.
 *
 * Every key is a .min.js under the software directory; its value lists the
 * sources it is made of, in the order they run. tools/build_js.php writes
 * the .min.js files from this list (terser, flags fixed there) and its
 * --check mode, run by CI, fails while a .min.js no longer matches its
 * sources. A screen asks for a key through pg_js_bundle_urls(), never for a
 * source by name, so the two cannot drift apart on the page either.
 *
 * Each bundle is the file of its name under includes/asset_lists/js/, one
 * source a line, the reason for its order in the file's comment. The visual
 * designer's are worked out here: its core and block family files
 * (pg_designer_js_sources()) and its parts (pg_designer_part_files()).
 *
 * @return array '<bundle>.min.js' => array('<source>.js', ...)
 */
function pg_js_bundles()
{
    $bundles = array();

    foreach (pg_asset_lists('js') as $name => $sources) {
        $bundles['assets/js/' . $name . '.min.js'] = $sources;
    }

    // The visual designer. Loaded without defer, before the inline script
    // that starts it and the scripts that extend it. Its block family files
    // come after the core, whose registration call they use.
    $bundles['assets/js/style_designer.min.js'] = array_merge(array('assets/js/pg_google_fonts.js'), pg_designer_js_sources());

    // The designer's parts not needed to open a page, each built from the
    // sources its file under includes/designer_parts/ lists.
    foreach (pg_designer_part_files() as $name => $part) {
        $bundles['assets/js/style_designer_' . $name . '.min.js'] = $part['sources'];
    }

    return $bundles;
}
