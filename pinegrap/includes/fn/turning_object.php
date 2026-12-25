<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The visual editor's "Turning object": a picture that holds a thing drawn
 * from all sides, its views side by side in rows, shown one at a time and
 * turned by the visitor. The file's name says how many views it holds:
 * "-turn" and the number at its end (lamp-turn36.webp). The rule stands
 * here once: for what names such a file, the picker's kind, the picture
 * sizes that leave it out and the page that gets the script. Its twin in the
 * editor is _sdTurnSet() (assets/js/style_designer.src.js).
 *
 * Beside it stands the rule of the other drawing file a name tells: "-loop",
 * a picture that moves (includes/fn/picture_loop.php shows it on a page).
 *
 * Not in the list of functions.php: its callers load it.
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
 * The file types a set of views is kept in.
 *
 * @return array
 */
function pg_turning_object_types()
{
    return array('webp', 'png', 'jpg', 'jpeg');
}

/**
 * The end of a set's file name, in lower case: "-turn", 8 to 72 views, the
 * "[1]" Files gives a second file of the same name, and the type. Written so
 * that PCRE and the REGEXP of MySQL and MariaDB read it alike.
 *
 * @return string without delimiters
 */
function pg_turning_object_ending()
{
    return '-turn([89]|[1-6][0-9]|7[0-2])(\[[0-9]+\])?\.(' . implode('|', pg_turning_object_types()) . ')$';
}

/**
 * The views of a set and how they lie: as many columns as the square root of
 * the views, rounded up, filled row by row.
 *
 * @param int $views
 * @return array views, columns, rows
 */
function pg_turning_object_grid($views)
{
    $views = max(1, (int) $views);
    $columns = (int) ceil(sqrt($views));

    return array('views' => $views, 'columns' => $columns, 'rows' => (int) ceil($views / $columns));
}

/**
 * What a file name says of a set of views.
 *
 * @param string $name file name
 * @return array|null pg_turning_object_grid(), null for any other file
 */
function pg_turning_object_set($name)
{
    if (!preg_match('/' . pg_turning_object_ending() . '/D', strtolower((string) $name), $match)) {
        return null;
    }

    return pg_turning_object_grid($match[1]);
}

/**
 * The name a set of views is kept under.
 *
 * Cut so that the ending also stays whole behind the "[12]" Files may add
 * (a name holds 100 characters).
 *
 * @param string $stem      the thing's name, without a type
 * @param int    $views     8 to 72
 * @param string $extension
 * @return string '' for a number or type that makes no set
 */
function pg_turning_object_file_name($stem, $views, $extension = 'webp')
{
    $ending = '-turn' . (int) $views . '.' . strtolower((string) $extension);

    if (pg_turning_object_set($ending) === null) {
        return '';
    }

    // The name of a set drawn again already ends so.
    $stem = preg_replace('/-turn[0-9]+(\[[0-9]+\])?$/i', '', trim((string) $stem));

    return mb_substr(($stem === '') ? 'object' : $stem, 0, 94 - strlen($ending), 'UTF-8') . $ending;
}

/**
 * The name a loop is kept under. Cut so that the ending stays whole behind
 * the "[12]" Files may add (a name holds 100 characters).
 *
 * @param string $stem      the canvas's or the thing's name, without a type
 * @param string $extension webp or mp4
 * @return string
 */
function pg_picture_loop_file_name($stem, $extension = 'webp')
{
    // The name of a loop made again already ends so.
    $stem = trim((string) preg_replace('/-loop(\[[0-9]+\])?$/i', '', trim((string) $stem)));

    return mb_substr(($stem === '') ? 'drawing' : $stem, 0, 80, 'UTF-8') . '-loop.' . $extension;
}

/**
 * The name of the still that lies beside a loop. Pure.
 *
 * @param string $name a file name
 * @return string '' for a file that is no moving picture by its name
 */
function pg_picture_loop_still($name)
{
    return (preg_match('/\A(.+-loop(?:\[[0-9]+\])?)\.webp\z/is', (string) $name, $match) === 1) ? $match[1] . '-still.webp' : '';
}

/**
 * The condition of a files query that keeps the sets of views.
 *
 * @return string
 */
function pg_turning_object_where()
{
    return "(LOWER(name) REGEXP '" . str_replace('\\', '\\\\', pg_turning_object_ending()) . "')";
}

/**
 * The marker of a "Turning object" (data-pg-turn): the attribute itself, not
 * a longer name that starts with it. The editor's Preview tests the markup
 * with the same expression (_SD_PAGE_SCRIPTS).
 *
 * @return string PCRE pattern
 */
function pg_turning_object_pattern()
{
    return '/\sdata-pg-turn(?=[\s=>\/])/i';
}

/**
 * The script that turns the objects, for a page whose HTML holds one; any
 * other page gets nothing.
 *
 * @param string      $content page HTML
 * @param string|null $src     the script's address; null builds it from the
 *                             software directory and the file's time
 * @return string
 */
function pg_turning_object_inject($content, $src = null)
{
    if (!preg_match(pg_turning_object_pattern(), $content) || (strpos($content, '/assets/js/pg_turning_object.js') !== false)) {
        return $content;
    }

    if ($src === null) {
        $src = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_turning_object.js?v='
             . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_turning_object.js');
    }

    $file = '<script src="' . h($src) . '" defer></script>' . "\n";

    // The last </body>: an earlier one can belong to markup the page shows
    // as text or carries in an attribute.
    $body = strripos($content, '</body>');

    return ($body !== false) ? substr_replace($content, $file, $body, 0) : $content . $file;
}
