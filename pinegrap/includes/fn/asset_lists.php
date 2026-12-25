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
 * sources it is built from by tools/build_css.php, joined in their order
 * (pg_css_bundle_join()) and then minified (comments and spare whitespace
 * taken out, see tools/css_minify.php), from the lists under
 * includes/asset_lists/css/, and the stylesheet of each designer part whose
 * file names 'styles' (pg_designer_part_files()). After editing a source,
 * run the tool; CI fails a .min.css that no longer matches.
 *
 * @return array '<name>.min.css' => array('<source>.css', ...), under the software directory
 */
function pg_css_bundles()
{
    $bundles = array();

    foreach (pg_asset_lists('css') as $name => $sources) {
        $bundles['assets/css/' . $name . '.min.css'] = $sources;
    }

    foreach (pg_designer_part_files() as $name => $part) {
        if ($part['styles']) {
            $bundles['assets/css/style_designer_' . $name . '.min.css'] = $part['styles'];
        }
    }

    return $bundles;
}

/**
 * The text of a stylesheet's sources as one: each in its list's order, a
 * line break added after one that does not end with it, so the last rule of
 * a source never runs into the first of the next. tools/build_css.php
 * minifies this text; with one source it is that file as it is.
 *
 * @param array $texts the sources' texts, in order
 * @return string
 */
function pg_css_bundle_join($texts)
{
    $out = '';

    foreach ($texts as $text) {
        $text = (string) $text;

        if (($out !== '') && (substr($out, -1) !== "\n")) {
            $out .= "\n";
        }

        $out .= $text;
    }

    return $out;
}

/**
 * The joined text of one stylesheet's sources (pg_css_bundle_join()): what
 * tools/build_css.php minifies, and what a test or a tool reads to find a
 * rule wherever its source file is. A missing source reads as empty.
 *
 * @param string $bundle a key of pg_css_bundles(), e.g. 'assets/css/backend.min.css'
 * @return string '' for an unknown stylesheet
 */
function pg_css_bundle_text($bundle)
{
    $bundles = pg_css_bundles();
    $texts = array();

    foreach (isset($bundles[$bundle]) ? $bundles[$bundle] : array() as $source) {
        $text = @file_get_contents(PG_FUNCTIONS_DIR . '/' . $source);
        $texts[] = ($text === false) ? '' : $text;
    }

    return pg_css_bundle_join($texts);
}

/**
 * The files a page loads for one stylesheet: the .min.css when the site runs
 * minified (ENVIRONMENT_SUFFIX 'min', the default) and the copy is there,
 * else its sources one by one, in order, as pg_js_bundle_files() does for
 * scripts.
 *
 * @param string    $bundle   a key of pg_css_bundles()
 * @param bool|null $minified null to follow ENVIRONMENT_SUFFIX
 * @return array paths under the software directory
 */
function pg_css_bundle_files($bundle, $minified = null)
{
    $bundles = pg_css_bundles();

    if (!isset($bundles[$bundle])) {
        return array();
    }

    if ($minified === null) {
        $minified = !defined('ENVIRONMENT_SUFFIX') || (ENVIRONMENT_SUFFIX === 'min');
    }

    if ($minified && is_file(PG_FUNCTIONS_DIR . '/' . $bundle)) {
        return array($bundle);
    }

    return $bundles[$bundle];
}

/**
 * The addresses of pg_css_bundle_files(), each versioned by its own
 * modification time.
 *
 * @param string    $bundle   a key of pg_css_bundles()
 * @param bool|null $minified null to follow ENVIRONMENT_SUFFIX
 * @return array URLs, in load order
 */
function pg_css_bundle_urls($bundle, $minified = null)
{
    $urls = array();

    foreach (pg_css_bundle_files($bundle, $minified) as $file) {
        $urls[] = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . $file . '?v=' . (int) @filemtime(PG_FUNCTIONS_DIR . '/' . $file);
    }

    return $urls;
}

/**
 * <link> tags for one of pg_css_bundles(), one a file of
 * pg_css_bundle_files().
 *
 * @param string $bundle a key of pg_css_bundles()
 * @return string
 */
function pg_css_bundle_tags($bundle)
{
    $tags = '';

    foreach (pg_css_bundle_urls($bundle) as $url) {
        $tags .= '<link rel="stylesheet" href="' . h($url) . '">';
    }

    return $tags;
}

/**
 * The addresses of the panel's own stylesheet, backend.min.css or in src
 * mode its sources (pg_css_bundle_files()), as PATH writes them: the first
 * is pg_default_control_panel_stylesheet_url(), which init.php gives
 * CONTROL_PANEL_STYLESHEET_URL when config.php names none.
 *
 * @param bool|null $minified null to follow ENVIRONMENT_SUFFIX, false for the sources
 * @return array URLs, in load order, not escaped for HTML
 */
function pg_default_control_panel_stylesheet_urls($minified = null)
{
    $urls = array();

    foreach (pg_css_bundle_files('assets/css/backend.min.css', $minified) as $file) {
        $urls[] = PATH . SOFTWARE_DIRECTORY . '/' . $file . '?v=' . @filemtime(PG_FUNCTIONS_DIR . '/' . $file);
    }

    return $urls;
}

/**
 * The addresses the control panel loads its stylesheet from. A private-label
 * stylesheet (CONTROL_PANEL_STYLESHEET_URL in config.php) is one address and
 * replaces the panel's own; when the configured address is the default
 * (the first of $default_urls), every default address is loaded, in src
 * mode one a source of backend.min.css.
 *
 * A configured address whose path is the panel's own first source
 * (backend.src.css: the example data/config(default).php gives, or a src-mode
 * default saved with an older ?v=) is followed by the other sources, as the
 * first alone lacks every rule kept in a source of its own.
 *
 * @param string $configured   CONTROL_PANEL_STYLESHEET_URL
 * @param array  $default_urls pg_default_control_panel_stylesheet_urls()
 * @param array  $source_urls  pg_default_control_panel_stylesheet_urls(false)
 * @return array URLs, in load order
 */
function pg_control_panel_stylesheet_urls($configured, $default_urls, $source_urls = array())
{
    $configured = (string) $configured;
    $default_urls = array_values((array) $default_urls);
    $source_urls = array_values((array) $source_urls);

    if (isset($default_urls[0]) && ($configured === $default_urls[0])) {
        return $default_urls;
    }

    if (isset($source_urls[0]) && ($configured !== '')) {
        $path = (string) parse_url($configured, PHP_URL_PATH);

        if (($path !== '') && ($path === (string) parse_url($source_urls[0], PHP_URL_PATH))) {
            return array_merge(array($configured), array_slice($source_urls, 1));
        }
    }

    return array($configured);
}

/**
 * The control panel's stylesheet <link> tags (output_control_panel_header_includes()):
 * pg_control_panel_stylesheet_urls() for CONTROL_PANEL_STYLESHEET_URL.
 *
 * @return string
 */
function pg_control_panel_stylesheet_tags()
{
    $configured = defined('CONTROL_PANEL_STYLESHEET_URL') ? CONTROL_PANEL_STYLESHEET_URL : pg_default_control_panel_stylesheet_url();
    $tags = array();

    foreach (pg_control_panel_stylesheet_urls($configured, pg_default_control_panel_stylesheet_urls(), pg_default_control_panel_stylesheet_urls(false)) as $url) {
        $tags[] = '<link rel="stylesheet" type="text/css" href="' . h($url) . '" />';
    }

    return implode("\n    ", $tags);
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
    $bundles['assets/js/style_designer.min.js'] = array_merge(array('assets/js/pg_google_fonts.js', 'assets/js/pg_widget_switch.js', 'assets/js/pg_choice_mail.js', 'assets/js/pg_duration_kind.js'), pg_designer_js_sources());

    // The designer's parts not needed to open a page, each built from the
    // sources its file under includes/designer_parts/ lists.
    foreach (pg_designer_part_files() as $name => $part) {
        $bundles['assets/js/style_designer_' . $name . '.min.js'] = $part['sources'];
    }

    return $bundles;
}
