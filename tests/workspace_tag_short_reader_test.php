<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a record tag is drawn for a reader whose list of rights is short
 * (ws_rights_for_id() names the Workspace's own rights alone): a right that
 * is missing is one the reader does not have, with no PHP warning. The bell
 * draws the message of a mention for such a reader (ws_bell_add()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * ws_refs_resolve() as it stands, every query answered with one record whose
 * texts all read SECRET, for each reader and each kind of tag.
 *
 * @param array    $readers name => viewer
 * @param string[] $kinds
 * @return array|null reader => kind => the tag, the PHP messages it caused
 */
function workspace_tag_short_reader_run($readers, $kinds)
{
	$sources = '';

	foreach (array('ws_refs_resolve', 'ws_refs_task_day', 'ws_order_ref_label', 'ws_order_ref_kept_sql', 'ws_viewer_filled', 'ws_form_title_from_sql') as $name) {
		$sources .= preg_replace('/^\s*require_once\(.*$/m', '', pg_test_function_source($name)) . "\n";
	}

	$world = <<<'PHP'
foreach (array('ECOMMERCE', 'ERP_ENABLED') as $name) { define($name, true); }
foreach (array('PATH', 'OUTPUT_PATH') as $name) { define($name, '/'); }
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
define('WS_FORM_CARD_FIELDS', 6);
$said = array();
set_error_handler(function ($level, $text) { $GLOBALS['said'][] = $text; return true; });
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function db_items($sql) {
	$row = array('id' => 7, 'user_id' => 7, 'page_id' => 7, 'event_id' => 7, 'user_role' => 0, 'folder' => 3, 'page_folder' => 3, 'staff_id' => 2, 'enabled' => 1, 'published' => 1, 'complete' => 1, 'all_day' => 0,
		'total' => 0, 'price' => 0, 'balance' => 0, 'amount' => 0, 'grand_total' => 0, 'line_count' => 1, 'start_at' => 1, 'starts_at' => 1, 'ends_at' => 1, 'submitted_timestamp' => 1, 'start_time' => '2026-01-01', 'order_number' => 7, 'kind' => 'x', 'status' => 'new', 'doc_type' => 'collection');
	foreach (array('name', 'short_description', 'billing_first_name', 'billing_last_name', 'billing_company', 'first_name', 'last_name', 'company', 'full_number', 'account_title', 'page_name', 'code', 'description', 'user_username', 'user_email',
		'title', 'tax_number', 'gib_number', 'supplier_title', 'reference_code', 'form_name', 'location', 'service_name', 'topic') as $column) { $row[$column] = 'SECRET'; }
	return array($row);
}
function db_values($sql) { return array(); }
function pg_contact_since_sql($table, $contacts, $alias = '', $keep = '') { return ''; }
function pg_order_charged_ready() { return false; }
function pg_cart_quotes_ready() { return true; }
function pg_order_cart_lines_sql() { return '1'; }
function pg_order_view_head_title($number, $id) { return 'Cart ' . $id; }
function pg_booking_ready() { return true; }
function pg_booking_row_took_sql($alias) { return ''; }
function pg_booking_rows_took($rows) { return $rows; }
function pg_booking_agenda_user_scope($user) { return ($user['role'] < 3) ? true : false; }
function pg_booking_agenda_scope_allows($scope, $staff_id) { return $scope === true; }
function pg_booking_agenda_status_badges() { return array(); }
function pg_order_made_states($ids) { return array(); }
function pg_order_made_state_text($state) { return ''; }
function pg_short_time_text($time, $type) { return 'time'; }
function ws_day_label($date, $with_year) { return 'day'; }
function erp_quote_statuses() { return array(); }
function ws_erp_quotes_readable() { return true; }
function ws_erp_account_copy_select($table, $a, $b) { return ''; }
function ws_erp_receipt_number_sql() { return ''; }
function ws_contacts_stayed($ids) { return array(); }
function ws_refs_pages_waiting($viewer, $in) { return array(); }
function pg_page_draft_judged_folders() { return array(); }
function ws_viewer_folder_rights($viewer) { return array(); }
function ws_viewer_folder_open($viewer, $folder_id) { return !empty($GLOBALS['folders_open']); }
function ws_files_opened($viewer, $rows) { return !empty($GLOBALS['folders_open']) ? array(7 => true) : array(); }
function ws_form_ref_name($name, $code, $title) { return array($name, $code); }
function ws_record_address($kind, $id, $base) { return $base . $kind; }
function ws_rows_ahead_all($kind, $ids) { return null; }
function pg_row_own_name($name, $id) { return $name; }
function pg_trim_letters($text, $letters) { return trim($text, $letters); }
function encode_url_path($path) { return $path; }
function ws_refs_page_status() { return ''; }
function pg_booking_agenda_time() { return ''; }
function ws_ref_status_tone() { return ''; }
function ws_task_due_label() { return ''; }
function ws_task_status_label() { return ''; }
function ws_channel_ref_icon($channel) { return array('icon' => 'bi-hash', 'badge' => ''); }
function ws_task_live_sql() { return ''; }
function ws_task_assignees_map($ids) { return array(); }
function ws_can_see_task($viewer, $task, $people) { return ($viewer['role'] < 3) || $viewer['member'] && $viewer['board']; }
function ws_task_number($id) { return '#' . $id; }
function ws_event_kinds() { return array(); }
function ws_channels_by_ids($ids) { return db_items(''); }
function ws_channels_can_read_ahead($viewer, $rows) {}
function ws_can_read_channel($viewer, $channel) { return ($viewer['role'] < 3) || $viewer['member']; }
PHP;

	return pg_test_php_run($world . "\n" . $sources . '$out = array();
foreach (' . var_export($readers, true) . ' as $name => $viewer) {
	$folders_open = !empty($viewer["folders"]);
	foreach (' . var_export($kinds, true) . ' as $kind) {
		$said = array();
		$refs = ws_refs_resolve($viewer, array(array("sigil" => "#", "type" => $kind, "id" => 7)));
		$out[$name][$kind] = array("tag" => $refs[$kind . ":7"], "said" => $said);
	}
}
echo json_encode($out);');
}

function test_workspace_tag_short_reader_sees_no_name_and_makes_no_warning()
{
	$kinds = array('order', 'product', 'product_group', 'offer', 'cart_quote', 'contact', 'user_account', 'erp_account', 'invoice', 'waybill', 'receipt', 'edoc', 'erp_quote',
		'file', 'page', 'form', 'calendar_event', 'booking', 'plan', 'task', 'channel');
	$run = workspace_tag_short_reader_run(array(
		// What ws_rights_for_id() gives for an account that is not there.
		'rights'  => array('id' => 4, 'role' => 3, 'member' => false, 'assign' => false, 'board' => false, 'settings' => false, 'replies' => false),
		// The same with every folder open: a submission asks the right first.
		'folders' => array('id' => 4, 'role' => 3, 'member' => false, 'board' => false, 'folders' => true),
		'nothing' => array(),
	), $kinds);

	if ($run === null) {
		return;
	}

	pg_assert_same('', $run['error'] ?? '', 'the run');

	foreach (array('rights', 'folders', 'nothing') as $reader) {
		foreach ($kinds as $kind) {
			if (($reader === 'folders') && in_array($kind, array('file', 'page'), true)) {
				continue;
			}

			$got = $run[$reader][$kind];
			pg_assert_same(array(), $got['said'], $kind . ' for ' . $reader . ': no PHP message');
			pg_assert_same(false, $got['tag']['known'], $kind . ' for ' . $reader . ' is not known');
			pg_assert_same('', $got['tag']['url'], $kind . ' for ' . $reader . ' has no link');
			pg_assert_same(false, strpos(json_encode($got['tag']), 'SECRET'), $kind . ' for ' . $reader . ' shows no name');
		}
	}
}

// A right that is named still opens what it opened.
function test_workspace_tag_short_reader_keeps_the_rights_it_names()
{
	$run = workspace_tag_short_reader_run(array('forms' => array('id' => 4, 'role' => 3, 'member' => true, 'forms' => true, 'folders' => true), 'manager' => array('id' => 4, 'role' => 2, 'calendars' => true)),
		array('form', 'calendar_event'));

	if ($run === null) {
		return;
	}

	pg_assert_same('SECRET', $run['forms']['form']['tag']['label'], 'the submission');
	pg_assert_same(false, $run['forms']['calendar_event']['tag']['known'], 'not the event');
	pg_assert_same('SECRET', $run['manager']['calendar_event']['tag']['label'], 'the role is kept');
	pg_assert_same(false, $run['manager']['form']['tag']['known'], 'a role alone names no right');
}

// Every right ws_viewer_rights() gives has its "no".
function test_workspace_tag_short_reader_names_every_right()
{
	preg_match_all('/^    \$viewer\[\'([a-z_]+)\'\] =/m', pg_test_function_source('ws_viewer_rights'), $given);
	preg_match_all('/\'([a-z_]+)\'\s*=> false/', pg_test_function_source('ws_viewer_filled'), $filled);

	pg_assert_true(count($given[1]) > 8, 'the rights are read');
	pg_assert_same(array(), array_values(array_diff($given[1], $filled[1])), 'a right without its "no"');
}
