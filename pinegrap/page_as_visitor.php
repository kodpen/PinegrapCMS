<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One page of the site drawn as a visitor who is not signed in meets it and
 * answered as text (JSON), for the site itself: an assistant's read of a page
 * asks for it (includes/workspace/ai_drawn_page.php). The request that reads
 * runs as the person who asked, whose rights and name are constants of that
 * request, so the page is drawn in a request of its own.
 *
 * POST only, admitted by a mark the site signs with its own key for one page
 * and one minute (pg_visitor_page_signed()). No session, no cookie: nothing
 * of a person decides what is drawn. get_page.php is not on the way, so no
 * visit is counted and no copy goes into the page cache or comes from it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

define('PG_NO_SESSION', true);
define('PG_ANONYMOUS_RENDER', true);

$_COOKIE = array();
// Fixed here so initialize_device_type() answers with no cookie.
$_SESSION = array('software' => array('device_type' => 'desktop'));

include('init.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_as_visitor.php');

header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store, private');

$pg_visitor_ask = ((string) ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST')
    ? pg_visitor_page_opened($_POST['ask'] ?? null, $_POST['mark'] ?? null, pg_encryption_key_own(), time())
    : null;

if ($pg_visitor_ask === null) {
    http_response_code(403);
    print '{"state":"refused"}';
    exit;
}

pg_time_limit(PG_VISITOR_PAGE_SECONDS);

$pg_visitor_flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0); // phpcs:ignore PHPCompatibility.Constants.NewConstants.json_invalid_utf8_substituteFound -- guarded by defined()

print json_encode(pg_visitor_page_draw($pg_visitor_ask), $pg_visitor_flags);
