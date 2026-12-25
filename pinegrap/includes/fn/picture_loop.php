<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A picture that moves on a page and stands still for a visitor who asked
 * for less motion. Its file's name ends in "-loop" (lamp-loop.webp); its
 * first picture lies beside it as "-loop-still" (lamp-loop-still.webp). The
 * rule stands here once, for what names such a file
 * (includes/fn/drawing_3d_loop.php) and for the page that shows it.
 *
 * Not in the list of functions.php: its callers load it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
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
 * A finished page whose moving pictures name their still. The still takes
 * the picture's place while the visitor's system asks for less motion. It is
 * an attribute and one script, not a <picture>: these pictures stand in
 * every widget and in markup written by hand, whose CSS may expect the
 * <img> where it is.
 *
 * @param string        $html
 * @param callable|null $known file names => name => row or false
 *                             (pg_img_file_rows())
 * @return string
 */
function pg_picture_loop_page($html, $known = null)
{
    $pattern = '~<script\b.*?</script\s*>|<style\b.*?</style\s*>|<textarea\b.*?</textarea\s*>|<!--.*?-->|<img\b[^>]*>~is';

    if (!is_string($html) || (stripos($html, '-loop') === false) || !preg_match_all($pattern, $html, $tags)) {
        return $html;
    }

    $stills = array();

    foreach ($tags[0] as $tag) {
        $name = (strncasecmp($tag, '<img', 4) === 0) ? pg_img_file_name(html_entity_decode(pg_img_tag_attr($tag, 'src'), ENT_QUOTES, 'UTF-8')) : '';
        $still = pg_picture_loop_still($name);

        if ($still !== '') {
            $stills[$name] = $still;
        }
    }

    if (!$stills) {
        return $html;
    }

    $rows = call_user_func($known ?? 'pg_img_file_rows', array_values(array_unique($stills)));
    $found = 0;
    $out = preg_replace_callback($pattern, function ($match) use ($stills, $rows, &$found) {
        $tag = $match[0];

        if ((strncasecmp($tag, '<img', 4) !== 0) || !pg_img_tag_quotes_closed($tag) || (stripos($tag, 'data-pg-still') !== false)) {
            return $tag;
        }

        $still = $stills[pg_img_file_name(html_entity_decode(pg_img_tag_attr($tag, 'src'), ENT_QUOTES, 'UTF-8'))] ?? '';

        if (($still === '') || empty($rows[$still])) {
            return $tag;
        }

        $found++;

        return substr($tag, 0, 4) . ' data-pg-still="' . h((defined('PATH') ? PATH : '/') . encode_url_path($still)) . '"' . substr($tag, 4);
    }, $html);

    // A page past the regular expression limits is served as written.
    if (!is_string($out) || ($found === 0)) {
        return $html;
    }

    $script = '<script data-pg-loop>(function(d,m){'
        . 'function set(){for(var a=d.querySelectorAll("img[data-pg-still]"),n=a.length,i,s;n--;){i=a[n];s=i.getAttribute("data-pg-moves");'
        . 'if(m.matches&&s===null){i.setAttribute("data-pg-moves",i.getAttribute("src"));i.setAttribute("src",i.getAttribute("data-pg-still"));}'
        . 'else if(!m.matches&&s!==null){i.setAttribute("src",s);i.removeAttribute("data-pg-moves");}}}'
        . 'set();if(m.addEventListener)m.addEventListener("change",set);'
        . '})(document,window.matchMedia("(prefers-reduced-motion: reduce)"));</script>' . "\n";

    // The last </body>: an earlier one can belong to markup the page shows
    // as text.
    $body = strripos($out, '</body>');

    return ($body !== false) ? substr_replace($out, $script, $body, 0) : $out . $script;
}
