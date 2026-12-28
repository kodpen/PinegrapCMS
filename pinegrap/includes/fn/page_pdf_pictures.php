<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The pictures of a page's PDF (?pdf=true, get_page.php). The PDF maker has
 * no session, so a picture of Files is read from the disk instead of its
 * address, and only when the PDF's reader may open that file: the answer
 * get_file.php gives (pg_files_open()). Every other address stays a web
 * address, which the server answers as it answers anybody.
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
 * The page with the pictures its reader may open named on the disk.
 *
 * @param string        $html
 * @param string        $path   the site's path (PATH)
 * @param string        $folder the files folder (FILE_DIRECTORY_PATH)
 * @param callable|null $open   file names => those the reader may open
 * @return string
 */
function pg_page_pdf_pictures($html, $path, $folder, $open = null)
{
    // The src of an <img>, whatever stands in the attributes before it.
    $pattern = '~(<\s*img(?=[\s/])(?:[^>"\']|"[^"]*"|\'[^\']*\')*?[\s/"\']src\s*=\s*)("[^"]*"|\'[^\']*\')~i';

    if (!preg_match_all($pattern, (string) $html, $found)) {
        return $html;
    }

    $names = array();

    foreach ($found[2] as $src) {
        $name = pg_page_pdf_picture_name(substr($src, 1, -1), $path);

        if ($name !== '') {
            $names[$name] = $name;
        }
    }

    if (!$names) {
        return $html;
    }

    $files = array();
    $root = realpath($folder);

    foreach (call_user_func($open ?? 'pg_page_pdf_files_open', array_values($names)) as $name) {
        $real = realpath($folder . '/' . $name);

        // A link in the folder that leads out of it is no file of Files.
        if (($root !== false) && ($real !== false) && is_file($real) && (dirname($real) === $root)) {
            $files[$name] = 'file://' . h($folder . '/') . rawurlencode($name);
        }
    }

    $out = preg_replace_callback($pattern, function ($match) use ($files, $path) {
        $name = pg_page_pdf_picture_name(substr($match[2], 1, -1), $path);
        $quote = $match[2][0];

        return isset($files[$name]) ? $match[1] . $quote . $files[$name] . $quote : $match[0];
    }, $html);

    return is_string($out) ? $out : $html;
}

/**
 * The name of the file of Files a picture's address leads to, '' for any
 * other address. The query (?v=, ?w=) does not count: the PDF takes the
 * picture as it was uploaded. Pure.
 *
 * @param string $src  as the page's markup holds it
 * @param string $path the site's path (PATH)
 * @return string
 */
function pg_page_pdf_picture_name($src, $path)
{
    $address = trim(html_entity_decode((string) $src, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $address = (string) substr($address, 0, strcspn($address, '?#'));
    $path = (string) $path;

    if (($path === '') || (strpos($address, $path) !== 0) || (strpos($address, '//') === 0)) {
        return '';
    }

    $name = preg_replace('~^(?:files/)+~i', '', substr($address, strlen($path)));
    $name = rawurldecode((string) $name);

    if (($name === '') || ($name[0] === '.') || preg_match('~[/\\\\\x00-\x1f\x7f]~', $name)) {
        return '';
    }

    return $name;
}

/**
 * The names among these the request's visitor may open.
 *
 * @param string[] $names
 * @return string[]
 */
function pg_page_pdf_files_open($names)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_open.php');

    $rows = array();

    foreach (array_chunk($names, 200) as $some) {
        $found = db_items("SELECT id, name, folder AS folder_id, attachment FROM files WHERE name IN ('" . implode("', '", array_map('escape', $some)) . "')");
        $rows = array_merge($rows, is_array($found) ? $found : array());
    }

    return pg_page_pdf_names_open($rows, pg_files_open($rows));
}

/**
 * The names whose every row is open. Pure.
 *
 * @param array $rows    files rows with id and name
 * @param array $answers file id => pg_file_open()'s answer
 * @return string[]
 */
function pg_page_pdf_names_open($rows, $answers)
{
    $open = array();

    foreach ($rows as $row) {
        $name = (string) $row['name'];
        $open[$name] = ($open[$name] ?? true) && !empty($answers[(int) $row['id']]['open']);
    }

    return array_map('strval', array_keys(array_filter($open)));
}
