<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: the error page system widget - the designed page
// a visitor sees for "page not found" and every other site error.
//
// Loaded by functions.php through require_once, never on its own.
//
// output_error() records what went wrong (pg_sw_error_context()) and hands
// over to get_error_screen(). When a designed page carries this widget, that
// page is rendered instead of the legacy "error" page type: an operator who
// built the error page in the editor did so to replace the old one, and the
// starter sites all ship a legacy error page that would otherwise win.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The error being shown in this request: its message (as output_error()
// received it, HTML allowed) and its response code. Called with arguments by
// output_error(), without by the renderer. null until an error happened.
function pg_sw_error_context($message = null, $code = null)
{
    static $stored = null;
    if ($message !== null || $code !== null) {
        $stored = array(
            'message' => is_scalar($message) ? (string)$message : '',
            'code'    => (int)$code,
        );
    }
    return $stored;
}

// The software's message as HTML for the ^^__error_message^^ token: its words
// alone, and of its links only those marked `pg-error-link`, which lead on
// from this very message (an ended membership's to the account page and to
// the order) and which no link of the widget stands in for. Pure.
function pg_sw_error_message_html($message)
{
    $text = function ($html) {
        return h(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string)$html), ENT_QUOTES, 'UTF-8')));
    };
    // The line for a browser without scripts (pg_error_no_script_back_html())
    // stays one: read as plain words it would show to everybody.
    $no_script = '';
    if (preg_match('~\s*<noscript>(.*?)</noscript>\s*$~s', (string)$message, $m)) {
        $no_script = ' <noscript>' . trim($text($m[1])) . '</noscript>';
        $message = substr((string)$message, 0, -strlen($m[0]));
    }
    // Text, a link's address and its words by turns.
    $parts = preg_split('~<a class="pg-error-link" href="([^"<>]*)">(.*?)</a>~s', (string)$message, -1, PREG_SPLIT_DELIM_CAPTURE);
    $html = '';
    foreach ($parts as $i => $part) {
        if ($i % 3 === 1) {
            $html .= '<a class="pg-error-link" href="' . h(html_entity_decode($part, ENT_QUOTES, 'UTF-8')) . '">' . trim($text($parts[$i + 1])) . '</a>';
        } elseif ($i % 3 === 0) {
            $html .= $text($part);
        }
    }
    return trim($html) . $no_script;
}

// The designed page carrying an error page widget that draws the site's
// error screens, or 0. get_error_screen() draws it without an access check,
// for every visitor, so only a page in a public folder counts: a design
// tried out as a draft (a private folder) took over every error screen of
// the site when its page's title sorted first (#4477). A page of the
// published design (the home page's) comes first, then the lowest page id.
// Pages in the recycle bin do not count (pg_sw_widget_pages() leaves them
// out).
function pg_sw_error_page_id()
{
    static $page_id = null;
    if ($page_id !== null) return $page_id;
    $page_id = 0;
    // page_tree_json arrived with the multi-page editor; before that upgrade
    // no designed page can carry a widget.
    if (function_exists('pg_multi_page_design_ready') && !pg_multi_page_design_ready()) return $page_id;
    $public = function ($folder_id) {
        return get_access_control_type($folder_id) === 'public';
    };
    $page_id = pg_sw_error_page_pick(pg_sw_widget_pages('error_page'), $public, pg_sw_home_style_id());
    return $page_id;
}

// Of $pages (rows with 'page_id', 'page_folder', 'page_style'), the id of
// the one $is_public accepts, of design $home_style first, else the lowest
// id; 0 when none. Pure.
function pg_sw_error_page_pick(array $pages, $is_public, $home_style)
{
    usort($pages, function ($a, $b) {
        return (int)$a['page_id'] - (int)$b['page_id'];
    });
    $page = pg_sw_first_viewable_page($pages, $is_public, array((int)$home_style));
    return ($page === null) ? 0 : (int)$page['page_id'];
}

// Which blocks of an error page show for an error with this response code
// (0 when it has none): the visibility flags the widget hands to
// _eo_apply_visibility_bindings().
//
// A 503 is maintenance mode (pg_maintenance_gate()) or an update whose
// database steps have not run yet (pg_upgrade_member_gate()). A
// page with a block for it ($maintenance_block) shows maintenance there and
// not in its "other error" block as well; a page designed before that block
// existed keeps showing maintenance in its "other error" block, its only
// place for it.
function pg_sw_error_flags($code, $maintenance_block)
{
    $code = (int)$code;
    $flags = array(
        'is_not_found'   => ($code === 404),
        'is_maintenance' => ($code === 503),
        'is_other_error' => ($code !== 404) && !(($code === 503) && $maintenance_block),
        'has_error_code' => ($code >= 400),
    );
    return $flags;
}

// Whether $node, or any element under it, is shown only for $flag.
function pg_sw_error_tree_shows($node, $flag)
{
    if (!is_array($node)) return false;
    if (isset($node['props']['_bindings']['eo_visible_if']) && $node['props']['_bindings']['eo_visible_if'] === $flag) return true;
    foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
        if (pg_sw_error_tree_shows($child, $flag)) return true;
    }
    return false;
}

// The <title> of the page that shows an error with this response code: the
// page's own, except for maintenance, a page the visitor may not open, too
// many requests and a fault of the site. The starter sites and the templates
// title their error page for a missing page, which none of these is. The title of a refusal is the same for
// every page: it says nothing about the one that refused.
function pg_sw_error_title($code, $page_title)
{
    if ((int)$code === 503) return lang('Down for Maintenance');
    if ((int)$code === 403) return lang('You do not have access');
    if ((int)$code === 429) return lang('Too Many Requests');
    if ((int)$code === 500) return lang('Something Went Wrong');
    return (string)$page_title;
}

// A same-site address the visitor came from, as a path, or ''. Another site's
// address, or the address that failed, is not somewhere to send them back to.
function _pg_err_back_url()
{
    return pg_sw_error_back_url(
        isset($_SERVER['HTTP_REFERER']) ? (string)$_SERVER['HTTP_REFERER'] : '',
        isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : '',
        defined('REQUEST_URL') ? (string)REQUEST_URL : '');
}

// The path of $referrer when it names a page of $host (the Host header, a
// port aside) other than $here (the address that failed), or ''. The two
// addresses are compared encoded: IIS hands the failing address over decoded
// (/ürün) while the browser's referrer names it encoded (/%C3%BCr%C3%BCn),
// and the back link then led to the page that had just failed. Pure.
function pg_sw_error_back_url($referrer, $host, $here)
{
    $referrer = (string)$referrer;
    if ($referrer === '') return '';
    $parts = parse_url($referrer);
    if (!is_array($parts) || empty($parts['host'])) return '';
    $host = strtolower((string)preg_replace('/:\d+$/', '', (string)$host));
    if ($host === '' || strtolower($parts['host']) !== $host) return '';
    $path = (isset($parts['path']) ? $parts['path'] : '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
    $path = pg_safe_redirect_path($path, '/__none__');
    if ($path === '/__none__') return '';
    return ($path === pg_uri_ascii((string)$here)) ? '' : $path;
}

// Let every link bound to ^^__back_url^^ go back in the browser's history. The
// address opens the page afresh: a form refused for an ended session came back
// empty, while the browser's own way back still holds what was typed. The
// address stays for a page opened in a window of its own and for a browser
// without scripts. A link with an onclick of its own keeps it. Pure.
function pg_sw_error_back_links(&$node)
{
    if (!is_array($node)) return;
    if (isset($node['props']['_bindings']['href']) && $node['props']['_bindings']['href'] === '__back_url') {
        $own = array_filter(isset($node['props']['_attrs']) && is_array($node['props']['_attrs']) ? $node['props']['_attrs'] : array(), function ($attr) {
            return is_array($attr) && isset($attr['name']) && strtolower((string)$attr['name']) === 'onclick';
        });
        if (!$own) {
            $node['props']['_attrs'][] = array('name' => 'onclick', 'value' => 'if(window.history.length>1){window.history.back();return false}');
        }
    }
    if (isset($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$child) pg_sw_error_back_links($child);
        unset($child);
    }
}

// Let every element that prints the requested address break it anywhere
// (Bootstrap's text-break): the address is one long word - a query string of
// campaign parameters, a pasted link - that pushed the page wider than a
// phone's screen. The element's own classes stay. Pure.
function pg_sw_error_break_urls(&$node)
{
    if (!is_array($node)) return;
    if (isset($node['props']['_bindings']['text']) && $node['props']['_bindings']['text'] === '__requested_url') {
        $class = isset($node['props']['cssClass']) ? trim((string)$node['props']['cssClass']) : '';
        if (!in_array('text-break', preg_split('/\s+/', $class), true)) {
            $node['props']['cssClass'] = trim($class . ' text-break');
        }
    }
    if (isset($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$child) pg_sw_error_break_urls($child);
        unset($child);
    }
}

// The address the error page names as the one asked for. A background
// render (the editor's Preview, the search index pass) runs inside another
// request - an api.php call, the editor's save - whose address is not the
// page's: there the page's own address stands in, the address a visitor who
// opens the page directly sees.
function pg_sw_error_requested_url($background, $page_name, $request_url, $path = '/')
{
    if (!$background) return (string)$request_url;
    $page_name = trim((string)$page_name, '/');
    return (string)$path . ($page_name === '' ? '' : encode_url_path($page_name));
}

// ============================================================================
// error_page
// ============================================================================

// Render an 'error_page' system widget.
//
// Shown by get_error_screen() for every site error while this page is the
// site's error page; the error's message and code come from
// pg_sw_error_context(). Opened directly - by a link, or a crawler that
// found the address - there is no error to report, so the widget reads as
// "page not found" and the page answers 404: a page that says "not found"
// and answers 200 is the soft 404 search engines flag.
//
// Visibility flags (pg_sw_error_flags()): is_not_found (code 404),
// is_maintenance (maintenance mode, 503), is_other_error (any other error,
// maintenance too when the page has no block for it), has_error_code (the
// error carries an HTTP code).
// Tokens: ^^__error_code^^, ^^__error_message^^ (the software's own words,
// as text), ^^__requested_url^^, ^^__site_name^^, ^^__home_url^^,
// ^^__back_url^^ (a same-site referrer; a link bound to it drops when there
// is none).
function _render_system_widget_error_page($tree_json, $widget_id, $cfg = array(), $mode = 'preview')
{
    if ($tree_json === '' || $tree_json === null) return '';
    if (!is_array($cfg)) $cfg = array();
    $tree = json_decode($tree_json, true);
    if (!is_array($tree)) return '';
    // The error screen reports its error through its own tokens; the
    // visitor's pending messages belong to the page they see next, so the
    // node is named for no form and prints none of them.
    _pg_inject_messages_node($tree, 'error_page');

    $error = pg_sw_error_context();
    if ($error === null) {
        $code    = 404;
        $message = '';
        // The SEO pass renders pages inside another request (the editor's
        // save among them); the status code there belongs to that request.
        if (!(function_exists('pg_seo_rendering') && pg_seo_rendering()) && !headers_sent()) {
            set_response_code(404);
        }
    } else {
        $code    = (int)$error['code'];
        $message = $error['message'];
    }

    // The message is built by the software (output_error() callers), often
    // with a "go back" link around it. The widget has its own links, so the
    // words are kept and the markup is not, but for the message's own link.
    $message = pg_sw_error_message_html($message);

    $home_url = defined('PATH') ? PATH : '/';
    $back_url = _pg_err_back_url();

    $flags = pg_sw_error_flags($code, pg_sw_error_tree_shows($tree, 'is_maintenance'));
    _eo_apply_visibility_bindings($tree, $flags);
    _pg_member_drop_empty_links($tree, array('__home_url' => $home_url, '__back_url' => $back_url));
    pg_sw_error_back_links($tree);
    pg_sw_error_break_urls($tree);
    pg_cf_link_labels($tree);

    $split    = _split_widget_tree($tree);
    $rendered = str_replace('<!--pg-loop-slot-->', '', trim(_render_tree_node($split['static_tree'], 0, 0)));

    return _pg_member_apply_tokens($rendered, array(
        '__error_code'    => ($code >= 400) ? (string)$code : '',
        '__error_message' => $message,
        '__requested_url' => h(pg_sw_error_requested_url(
            function_exists('pg_seo_rendering') && pg_seo_rendering(),
            (isset($_GET['page']) && is_string($_GET['page'])) ? $_GET['page'] : '',
            defined('REQUEST_URL') ? (string)REQUEST_URL : '',
            defined('PATH') ? PATH : '/')),
        '__site_name'     => h(_pg_member_site_name()),
        '__home_url'      => h($home_url),
        '__back_url'      => h($back_url),
    ));
}
