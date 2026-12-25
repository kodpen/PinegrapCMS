<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for My Account's support requests while the account's e-mail address
 * is not proven: the row stays without its link, in the section, in the list
 * account.requests and in a page opened into elements, with one sentence for
 * the whole list; the subject is the one the request was opened with.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_sent_folder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_support_requests.php');

function requests_not_proven_view($proven)
{
	$row = array('created_at' => 1700000000, 'last_in_at' => 1700000000);

	return pg_support_request_account_view(array(
		array('id' => 9, 'subject' => 'Broken <b>mug</b>', 'status' => 'waiting', 'last_out_at' => 1700049600) + $row,
		array('id' => 8, 'subject' => 'My address', 'status' => 'open', 'last_out_at' => 0) + $row,
	), str_repeat('k', 64), '/support_request.php', 'd.m.Y', $proven);
}

function test_a_request_keeps_its_row_without_the_link()
{
	$open = requests_not_proven_view(true);
	$closed = requests_not_proven_view(false);

	pg_assert_same(array('', ''), array_column($closed, 'url'));

	foreach ($open as $key => $row) {
		pg_assert_contains('/support_request.php?c=', $row['url'], 'proven: the link');
		pg_assert_same(array('url' => '') + $row, array('url' => '') + $closed[$key], 'the rest of the row is the same');
	}

	$html = pg_support_request_account_html($closed, 'The sentence & more');

	foreach (array('support_request.php', 'href', '<a ', 'list-group-item-action') as $absent) {
		pg_assert_false(strpos($html, $absent) !== false, 'not in the section: ' . $absent);
	}

	foreach (array('Broken &lt;b&gt;mug&lt;/b&gt;', '#T9', '#T8', '15.11.2023') as $shown) {
		pg_assert_contains($shown, $html);
	}

	pg_assert_same(1, substr_count($html, 'The sentence &amp; more'), 'the sentence once for the list');
	pg_assert_same(1, substr_count($html, lang('Answered by e-mail')), 'the answered one says where to look');
	pg_assert_false(strpos(pg_support_request_account_html($open), lang('Answered by e-mail')) !== false, 'proven: the link says enough');
	pg_assert_same('', pg_support_request_account_html(array(), 'x'), 'no request, no sentence');

	$rows = pg_sw_list_account_request_rows(7, $closed)['account.requests'][7];
	pg_assert_same(array('', ''), array_column($rows, '__request_url'), 'the list has no link either');
}

// A page opened into elements earlier has its own link elements.
function test_an_opened_list_loses_the_links_of_its_rows()
{
	$link = array('type' => 'semantic', 'props' => array('tag' => 'a', 'href' => '#', 'target' => '_blank', 'cssClass' => 'list-group-item list-group-item-action mine',
		'_bindings' => array('href' => '__request_url')), 'children' => array(array('type' => 'semantic', 'props' => array('tag' => 'span'), 'children' => array())));
	$button = array('type' => 'button', 'props' => array('text' => 'Open', '_bindings' => array('href' => '__request_url')));
	$other = array('type' => 'semantic', 'props' => array('tag' => 'a', '_bindings' => array('href' => '__logout_url')), 'children' => array());
	$loop = array('type' => 'loop_area', 'props' => array('source' => 'account.requests'), 'children' => array($link, $button));
	$tree = array('type' => 'root', 'props' => array(), 'children' => array($other,
		array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => 'list-group pg-sw-requests'), 'children' => array($loop)),
		array('type' => 'semantic', 'props' => array('tag' => 'ul', 'cssClass' => 'list-unstyled'), 'children' => array($loop))));

	pg_support_request_account_unlink($tree, 'The sentence');

	pg_assert_same($other, $tree['children'][0], 'another link stays');
	list($note, $drawn) = $tree['children'][1]['children'];
	pg_assert_same('The sentence', $note['props']['text'], 'the sentence before the rows');
	pg_assert_same(1, count($drawn['children']), 'a button that only opens the request goes');
	$row = $drawn['children'][0];
	pg_assert_same('div', $row['props']['tag']);
	pg_assert_same('list-group-item mine', $row['props']['cssClass'], 'no hover of a link');
	pg_assert_false(isset($row['props']['href']) || isset($row['props']['target']) || isset($row['props']['_bindings']['href']), 'no address');
	pg_assert_same($link['children'], $row['children'], 'what stands in the row stays');
	pg_assert_same(array('loop_area'), array_column($tree['children'][2]['children'], 'type'), 'the designer\'s own box takes no list row');
}

function test_the_sentence_names_the_address_masked()
{
	$note = pg_support_request_account_note('ana@example.com', array(array('customer_email' => 'Ana@Example.com')));
	pg_assert_contains('a***@example.com', $note);
	pg_assert_false(strpos($note, 'ana@') !== false);

	$moved = pg_support_request_account_note('new@example.com', array(array('customer_email' => 'new@example.com'), array('customer_email' => 'ana@example.com')));
	pg_assert_false(strpos($moved, '@') !== false, 'made with another address: none is named');
}

// Who keeps the links, by what user.user_email_verified_at holds.
function test_who_keeps_the_links()
{
	if (!function_exists('PgRequestsProof\\pg_support_request_account')) {
		eval('namespace PgRequestsProof;
			function pg_support_request_key() { return str_repeat("k", 64); }
			function pg_support_request_base($absolute) { return "/support_request.php"; }
			function pg_sw_default_date_format($kind) { return "Y-m-d"; }
			function db_item($sql) { return $GLOBALS["_requests_proof"]["account"] ? array("user_email" => "ana@example.com") : null; }
			function db_value($sql) { return "ana@example.com"; }
			function pg_proven_email_address($user_id, $email) {
				return \pg_email_verified_at_counts($GLOBALS["_requests_proof"]["verified_at"]) ? $email : "";
			}
			function pg_support_request_account_rows($user_id) {
				// Sent from the site\'s own form; no mail came in since.
				return array(array("id" => 9, "subject" => "Mug", "customer_email" => "ana@example.com", "status" => "open",
					"created_at" => 1700000000, "last_in_at" => 1700000000, "last_out_at" => 0));
			}
			' . pg_test_function_source('pg_support_request_account_proven') . pg_test_function_source('pg_support_request_account'));
	}

	$read = function ($verified_at, $account = true) {
		$GLOBALS['_requests_proof'] = array('verified_at' => $verified_at, 'account' => $account);

		return \PgRequestsProof\pg_support_request_account(7);
	};

	foreach (array('from before step 11.0.324' => 1, 'a site without the column' => null, 'proven at a time' => 1790000000) as $label => $verified_at) {
		$shown = $read($verified_at);
		pg_assert_contains('support_request.php?c=9', $shown['section'], $label);
		pg_assert_same('', $shown['note'], $label);
	}

	foreach (array('not proven' => $read(0), 'the account is gone' => $read(1, false)) as $label => $shown) {
		pg_assert_true($shown['has'], $label . ': the row stays');
		pg_assert_false(strpos($shown['section'], 'support_request.php') !== false, $label);
		pg_assert_contains('a***@example.com', $shown['note'], $label);
	}

	// What writes the time: a provider, a membership's mailed link, a new
	// password saved from the forgotten password mail.
	foreach (array('pg_signin_create_member', 'pg_signin_address_tie_apply', 'pg_signin_connect_finish', 'pg_member_activate_write') as $writer) {
		pg_assert_contains('pg_user_email_verified_stamp(', pg_test_function_source($writer), $writer);
	}

	pg_assert_true(pg_set_password_link_proves_email('abcdefghijklmnop', 7, 1700000000, 'key'), 'the forgotten password mail');
}

function test_an_opened_page_is_changed_before_it_is_drawn()
{
	$widget = pg_test_function_source('_render_system_widget_my_account');
	$unlink = strpos($widget, 'pg_support_request_account_unlink($tree_decoded, ');
	pg_assert_true($unlink !== false, 'the opened list too');
	pg_assert_true($unlink < strpos($widget, '_split_widget_tree($tree_decoded)'), 'before the tree is drawn');
}

// The subject is written when the conversation opens, from the mail the form
// or the chat made of what was typed; My Account shows it as it stands.
function test_a_requests_subject_is_never_rewritten()
{
	$found = 0;

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes', FilesystemIterator::SKIP_DOTS)) as $file) {
		if ($file->getExtension() !== 'php') {
			continue;
		}

		preg_match_all('/UPDATE ws_mail_conversations\b.*?;/s', (string) file_get_contents($file->getPathname()), $statements);

		foreach ($statements[0] as $statement) {
			$found++;
			pg_assert_same(0, preg_match('/\bsubject\s*=/', $statement), $file->getFilename() . ': ' . $statement);
		}
	}

	pg_assert_true($found > 10, 'the statements are found');

	// The columns these two hand to an UPDATE.
	foreach (array('ws_mail_conversation_check', 'ws_mail_sent_conversation_changes') as $name) {
		pg_assert_false(strpos(pg_test_function_source($name), "'subject'") !== false, $name);
	}
}
