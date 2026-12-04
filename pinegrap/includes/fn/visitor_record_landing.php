<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The page name a visit is counted on when the request showed a public
 * record (a blog post, a collection record): the record's own address, the
 * one its canonical link prints, instead of the page that draws every
 * record of its form. get_page.php hands this name to
 * update_visitor_page_data(), so the visit's landing page, the visitor
 * journey's copy and the page view in the content rollup carry one name,
 * and pg_visitor_page_key() keeps each record apart on it. A record that
 * was not found, that this visitor may not see or that is not public keeps
 * the drawing page's name. Loaded by get_page.php, not by functions.php.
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
 * The longest name visitors.landing_page_name (varchar 100) and
 * visitor_content_hourly.page_name keep; both are cut alike, so a long
 * record address still names the same key on both sides.
 */
const PG_VISITOR_RECORD_LANDING_MAX = 100;

/**
 * The name a visit is counted on: the record's canonical address under the
 * site root, decoded (blog/my-post, or blog-post?r=AB12 without pretty
 * URLs), or $page_name when no public record was shown. At the site root
 * the address is the page's own name, as landing pages store the home page
 * (home?r=AB12). Of the query only the reference code is kept. Pure.
 *
 * @param string     $page_name the page that drew the request
 * @param array|null $record    the record's canonical address: path (from
 *                              the site root, encoded) and query ('' or
 *                              '?r=…'); null when no public record was shown
 * @param string     $root      PATH, the site's root path
 * @return string
 */
function pg_visitor_record_landing_name($page_name, $record, $root)
{
    $page_name = (string) $page_name;

    if (!is_array($record) || !isset($record['path'])) {
        return $page_name;
    }

    $path = (string) $record['path'];
    $root = (string) $root;

    if (($root !== '') && (strpos($path, $root) === 0)) {
        $path = substr($path, strlen($root));
    }

    $name = trim(rawurldecode($path), '/');

    if ($name === '') {
        $name = $page_name;
    }

    $query = ltrim((string) ($record['query'] ?? ''), '?');
    $values = array();
    parse_str($query, $values);
    $code = (isset($values['r']) && is_scalar($values['r'])) ? trim((string) $values['r']) : '';

    if ($code !== '') {
        $name .= '?r=' . $code;
    }

    return function_exists('mb_substr')
        ? mb_substr($name, 0, PG_VISITOR_RECORD_LANDING_MAX, 'UTF-8')
        : substr($name, 0, PG_VISITOR_RECORD_LANDING_MAX);
}

/**
 * The canonical address of the public record this request showed, as
 * get_page_content.php prints it in the canonical link; null when it showed
 * none. Public is the sitemap's rule (visitors/sitemap-listed-pages): the
 * page's folder is public and the page is not noindex, and the record view
 * shows the same record to every visitor (a designed record view with its
 * access public and no filter comparing a field with the viewer, a classic
 * form item view without submitter security). A designed page resolves the
 * record with pg_sw_page_item(), which answers null for a record not found
 * or not visible; a classic form item view with the record it registered
 * (pg_track_content()), drawn only when found.
 *
 * @param int    $page_id
 * @param string $page_name the page that drew the request
 * @param string $page_type
 * @param bool   $public    the page's folder is public
 * @return array|null path (from the site root, encoded), query
 */
function pg_visitor_record_landing($page_id, $page_name, $page_type, $public)
{
    $page_id = (int) $page_id;

    if (!$public || ($page_id <= 0) || !in_array($page_type, array('standard', 'form item view'), true)) {
        return null;
    }

    $sql_noindex = (function_exists('pg_page_noindex_ready') && pg_page_noindex_ready()) ? 'noindex' : "'0'";
    $result = db_q("SELECT page_home, $sql_noindex AS noindex FROM page WHERE page_id = ?", array((string) $page_id));
    $page = $result ? mysqli_fetch_assoc($result) : null;

    if (!is_array($page) || ((int) $page['noindex'] === 1)) {
        return null;
    }

    $home = ((string) $page['page_home'] === 'yes');

    if ($page_type === 'standard') {
        if (!function_exists('pg_sw_page_item') || !function_exists('pg_sw_page_widget')) {
            return null;
        }

        $item = pg_sw_page_item($page_id, $page_name, $home);

        if (!is_array($item) || ($item['type'] !== 'record')) {
            return null;
        }

        $widget = pg_sw_page_widget($page_id, 'form_item_view');
        $cfg = is_array($widget) ? $widget['cfg'] : null;

        if (!pg_sw_form_widget_public($cfg) || pg_sw_filters_compare_viewer(pg_sw_record_view_filters($cfg))) {
            return null;
        }

        return array('path' => (string) $item['path'], 'query' => (string) $item['query']);
    }

    // A classic form item view: get_form_item_view.php registers the record
    // it found and answers 404 for one it did not.
    $item = pg_track_content();

    if (($item['type'] !== 'form') || ((int) $item['id'] <= 0)) {
        return null;
    }

    $properties = get_page_type_properties($page_id, 'form item view');

    if ((int) ($properties['submitter_security'] ?? 0) === 1) {
        return null;
    }

    // The canonical link's own shape (get_page_content.php): the pretty
    // address asked for, else the page with the reference code.
    if (defined('PRETTY_URL_PATH')) {
        return array('path' => PATH . PRETTY_URL_PATH, 'query' => '');
    }

    $code = (isset($_GET['r']) && is_string($_GET['r'])) ? $_GET['r'] : '';

    return array(
        'path'  => $home ? PATH : PATH . encode_url_path($page_name),
        'query' => ($code !== '') ? '?r=' . urlencode($code) : '',
    );
}
