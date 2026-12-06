<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Cloudflare Tools DNS records: Edit Record keeps what the dialog does not
 * show (comment, tags, settings), since Cloudflare's PUT overwrites the whole
 * record.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/cloudflare_tools.php');

function cloudflare_dns_records_source()
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/cloudflare.php');
}

function test_cloudflare_record_edit_keeps_comment_tags_and_settings()
{
	$payload = array('type' => 'CNAME', 'name' => 'www', 'ttl' => 1, 'content' => 'example.com', 'proxied' => true);
	$existing = array('id' => str_repeat('a', 32), 'type' => 'CNAME', 'name' => 'www.example.com', 'comment' => 'Main site', 'tags' => array('team:web'), 'settings' => array('flatten_cname' => true));
	$kept = pg_cloudflare_record_kept_fields($payload, $existing);

	pg_assert_true(($kept['comment'] ?? null) === 'Main site', 'the comment is sent back');
	pg_assert_true(($kept['tags'] ?? null) === array('team:web'), 'the tags are sent back');
	pg_assert_true(($kept['settings'] ?? null) === array('flatten_cname' => true), 'the settings of the same type are sent back');
	pg_assert_true($kept['content'] === 'example.com' && $kept['proxied'] === true, 'the posted fields stay');
}

function test_cloudflare_record_edit_drops_settings_of_another_type()
{
	$payload = array('type' => 'A', 'name' => 'www', 'ttl' => 1, 'content' => '192.0.2.1', 'proxied' => false);
	$existing = array('type' => 'CNAME', 'comment' => '', 'tags' => array(), 'settings' => array('flatten_cname' => true));
	$kept = pg_cloudflare_record_kept_fields($payload, $existing);

	pg_assert_true(!isset($kept['settings']), 'a CNAME setting is not sent with an A record');
	pg_assert_true(!isset($kept['comment']) && !isset($kept['tags']), 'an empty comment and no tags add nothing');
	pg_assert_true(pg_cloudflare_record_kept_fields($payload, null) === $payload, 'no record read leaves the payload as posted');
	pg_assert_true(pg_cloudflare_record_kept_fields($payload, array('comment' => array('x'), 'tags' => 'x')) === $payload, 'values of the wrong shape are left out');
}

function test_cloudflare_record_edit_reads_the_record_first()
{
	$source = cloudflare_dns_records_source();
	$start = strpos($source, "if (\$action === 'edit_record') {");
	pg_assert_true($start !== false, 'the edit_record handler');
	$handler = substr($source, $start, strpos($source, "if (\$action === 'delete_record')", $start) - $start);

	pg_assert_true(strpos($handler, "cf_request('GET', \"zones/{\$CF_ZONE_ID}/dns_records/\" . \$record_id") !== false, 'the record is read before it is overwritten');
	pg_assert_true(strpos($handler, 'pg_cloudflare_record_kept_fields(') !== false, 'its comment, tags and settings go into the PUT');
}

function test_cloudflare_dns_reads_every_page()
{
	$page = function ($page, $total_pages) {
		return array('status' => 200, 'json' => array('success' => true, 'result' => array(), 'result_info' => array('page' => $page, 'per_page' => 100, 'total_pages' => $total_pages)));
	};

	pg_assert_true(pg_cloudflare_dns_next_page($page(1, 3)) === 2, 'page 1 of 3 asks page 2');
	pg_assert_true(pg_cloudflare_dns_next_page($page(3, 3)) === 0, 'the last page ends the read');
	pg_assert_true(pg_cloudflare_dns_next_page($page(1, 1)) === 0, 'one page ends the read');
	pg_assert_true(pg_cloudflare_dns_next_page(array('status' => 200, 'json' => array('success' => true, 'result' => array()))) === 0, 'no result_info ends the read');
	pg_assert_true(pg_cloudflare_dns_next_page(array('status' => 403, 'json' => array('success' => false))) === 0, 'a failed page ends the read');
	pg_assert_true(pg_cloudflare_dns_next_page($page(50, 400)) === 0, 'the read stops at 50 pages (5,000 records)');

	$source = cloudflare_dns_records_source();
	pg_assert_true(strpos($source, 'pg_cloudflare_dns_next_page($resp_dns_page)') !== false, 'the DNS read follows the pages');
}

function test_cloudflare_dns_forms_keep_a_custom_period()
{
	// The redirect after a record change keeps start_date and end_date only
	// when the form posted them, as the switches and Clear Cache do.
	$source = cloudflare_dns_records_source();

	pg_assert_contains('<form method="post" id="pg-cf-delete-form" class="d-none">\' . $period_fields . \'', $source, 'Delete posts the period');
	pg_assert_contains('<input type="hidden" name="action" value="add_record">\'.$period_fields.\'', $source, 'Add Record posts the period');
	pg_assert_contains('<input type="hidden" name="action" value="edit_record">\'.$period_fields.\'', $source, 'Edit Record posts the period');
}
