<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks the file rule about files of every kind, one by one or together, over
 * an in-memory SQLite copy of the tables it reads (file_open_tables.php), and
 * prints the answers as JSON after @@RESULT@@.
 *
 *   php file_refusals_run.php <road> <who> [<fail>]
 *     road  one   pg_file_open() for each file
 *           many  pg_files_open() for all of them
 *           by    pg_files_open_by() for every account
 *           bulk  pg_files_refusals() for 1,200 uploads and 1,200 files sent
 *                 with messages
 *     who   a name of $people for another person's request, or session:<name>
 *           for the request's own visitor
 *     fail  a pattern: every query it matches fails
 *
 * Not a test file: tests/file_refusals_together_test.php runs it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
date_default_timezone_set('Australia/Sydney');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
require(__DIR__ . '/file_open_tables.php');

$road = $argv[1] ?? 'one';
$session = strpos($argv[2] ?? '', 'session:') === 0;
$who = $session ? substr($argv[2], 8) : ($argv[2] ?? 'nobody');
$people = array('nobody' => 0, 'administrator' => 1, 'manager' => 2, 'folder_right' => 20, 'form_editor' => 21, 'sender' => 22, 'stranger' => 23,
	'watcher' => 24, 'erp_right' => 25, 'orders_right' => 26, 'channel_member' => 27, 'proven' => 28, 'contact_side' => 29);

$folder = function ($id, $access, $parent = 0) { return array('folder_id' => $id, 'folder_parent' => $parent, 'folder_access_control_type' => $access); };
$page = function ($id, $folder, $type = '', $tree = '') { return array('page_id' => $id, 'page_name' => 'page-' . $id, 'page_folder' => $folder, 'page_type' => $type, 'page_style' => 1, 'page_home' => 'no', 'comments' => 1, 'page_tree_json' => $tree); };
$tables = array(
	'config' => array(array('recycle_folder_id' => 9, 'ws_folder_id' => 10, 'ws_notes_folder_id' => 13, 'date_format' => 'day_month')),
	'folder' => array($folder(1, 'public'), $folder(2, 'public'), $folder(3, 'private'), $folder(4, 'registration'), $folder(5, 'membership'), $folder(6, 'guest'),
		$folder(9, 'private'), $folder(10, 'private'), $folder(11, 'private', 10), $folder(12, 'private', 10), $folder(17, '', 12),
		$folder(13, 'private', 10), $folder(14, 'private', 13), $folder(15, 'private', 13), $folder(16, 'private', 13), $folder(18, 'public', 9)),
	'aclfolder' => array(array('aclfolder_user' => 20, 'aclfolder_folder' => 2, 'aclfolder_rights' => 2, 'expiration_date' => '0000-00-00'),
		array('aclfolder_user' => 20, 'aclfolder_folder' => 3, 'aclfolder_rights' => 1, 'expiration_date' => '0000-00-00'),
		array('aclfolder_user' => 23, 'aclfolder_folder' => 3, 'aclfolder_rights' => 1, 'expiration_date' => '2020-01-01'),
		array('aclfolder_user' => 27, 'aclfolder_folder' => 12, 'aclfolder_rights' => 1, 'expiration_date' => '0000-00-00'),
		array('aclfolder_user' => 27, 'aclfolder_folder' => 15, 'aclfolder_rights' => 1, 'expiration_date' => '0000-00-00'),
		array('aclfolder_user' => 27, 'aclfolder_folder' => 16, 'aclfolder_rights' => 1, 'expiration_date' => '9999-12-31'),
		array('aclfolder_user' => 22, 'aclfolder_folder' => 14, 'aclfolder_rights' => 1, 'expiration_date' => '0000-00-00')),
	'recycle_bin' => array(array('id' => 1, 'item_type' => 'file', 'item_id' => 0, 'original_parent_id' => 0), array('id' => 2, 'item_type' => 'folder', 'item_id' => 18, 'original_parent_id' => 2)),
	'user' => array(), 'contacts' => array(array('id' => 90, 'first_name' => 'Ada', 'last_name' => 'Lind', 'nickname' => '', 'member_id' => 'M1', 'expiration_date' => null)),
	'files' => array(), 'file_translation' => array(), 'comments' => array(), 'forms' => array(), 'form_data' => array(),
	'style' => array(array('style_id' => 1, 'style_tree_json' => '')), 'shared_components' => array(),
	'form_old_address' => array(array('id' => 1, 'form_id' => 0, 'page_id' => 0, 'address_name' => '')),
	'submitted_form_info' => array(array('submitted_form_id' => 0, 'page_id' => 0, 'number_of_views' => 0, 'number_of_comments' => 0, 'newest_comment_id' => 0)),
	'form_list_view_filters' => array(array('page_id' => 301, 'form_field_id' => 0, 'standard_field' => 'complete', 'operator' => 'is equal to', 'value' => 'Complete', 'dynamic_value' => '', 'dynamic_value_attribute' => '')),
	'form_item_view_pages' => array(), 'form_list_view_pages' => array(), 'watchers' => array(),
	'ws_profiles' => array(array('user_id' => 0, 'excluded' => 0)),
	'ws_channels' => array(array('id' => 61, 'folder_id' => 11, 'kind' => 'public'), array('id' => 62, 'folder_id' => 12, 'kind' => 'private')),
	'ws_channel_members' => array(array('channel_id' => 62, 'user_id' => 27)),
	'ws_notes' => array(array('id' => 71, 'folder_id' => 14, 'user_id' => 22, 'owner_channel_id' => 0), array('id' => 72, 'folder_id' => 15, 'user_id' => 22, 'owner_channel_id' => 0)),
	'ws_note_shares' => array(array('note_id' => 72, 'user_id' => 27, 'channel_id' => 0)),
	'ws_messages' => array(array('id' => 1, 'file_id' => 0, 'channel_id' => 0, 'deleted_at' => 0)),
	'chat_messages' => array(), 'chat_conversations' => array(array('id' => 81, 'channel' => 'user', 'initiator_user_id' => 22, 'target_user_id' => 26)),
	'orders' => array(array('id' => 91, 'user_id' => 22, 'contact_id' => 0, 'type' => '', 'status' => 'complete', 'reference_code' => 'ORDER1', 'billing_email_address' => 'ada@example.com', 'billing_first_name' => 'Ada')),
	'order_item_proofs' => array(),
	'volunteers' => array(array('id' => 95, 'contact_id' => 90, 'link_issued_at' => 0, 'link_hash' => '', 'state' => 'active', 'programme_id' => 96)),
	'volunteer_programmes' => array(array('id' => 96, 'coordinators' => '["24"]')), 'volunteer_documents' => array(),
);

foreach ($people as $name => $id) {
	if ($id) {
		$tables['user'][] = array('user_id' => $id, 'user_username' => $name, 'user_role' => ($id === 1) ? 0 : (($id === 2) ? 2 : 3), 'user_contact' => ($id === 29) ? 90 : 0, 'user_home' => 0,
			'user_email' => $name . '@example.com', 'user_email_verified_at' => 1, 'timezone' => '', 'manage_ecommerce_reports' => 0, 'manage_erp' => ($id === 25) ? 1 : 0, 'manage_erp_cash' => 0, 'manage_erp_settings' => 0,
			'manage_workspace' => ($id === 27) ? 1 : 0, 'manage_workspace_assign' => 0, 'manage_workspace_board' => 0, 'manage_workspace_settings' => 0,
			'user_manage_ecommerce' => ($id === 26) ? 'yes' : 'no', 'user_manage_forms' => ($id === 21) ? 'yes' : 'no', 'user_manage_contacts' => 'no', 'user_manage_calendars' => 'no', 'user_manage_emails' => 'no');
	}
}

$file = function ($file_name, $folder, $attachment = 0, $erp = '') use (&$tables) {
	$id = count($tables['files']) + 1000;
	$tables['files'][] = array('id' => $id, 'name' => $file_name, 'folder' => $folder, 'attachment' => $attachment, 'erp_doc_type' => $erp);

	return $id;
};

// The custom forms: 100 no page shows, 101 a classic list and item views,
// 102 a page of the visual editor. Each has an upload field, one for office
// use only, the address of its person and a status.
foreach (array(100, 101, 102) as $form) {
	$tables['page'][] = $page($form, 2, 'custom form');

	foreach (array('upload' => array('file upload', '', 0), 'secret' => array('file upload', '', 1), 'email' => array('email address', 'email_address', 0), 'status' => array('text box', '', 0)) as $field => $as) {
		$tables['form_fields'][] = array('id' => $form * 10 + count($tables['form_fields'] ?? array()), 'page_id' => $form, 'name' => $field, 'label' => ucfirst($field), 'type' => $as[0], 'rss_field' => '', 'multiple' => 0,
			'office_use_only' => $as[2], 'contact_field' => $as[1], 'collection_kind' => '', 'reference_page_id' => 0);
	}
}

$field = function ($form, $name) use (&$tables) {
	foreach ($tables['form_fields'] as $row) {
		if (($row['page_id'] === $form) && ($row['name'] === $name)) {
			return $row['id'];
		}
	}
};
$record = function ($form, $more = array()) use (&$tables, $field) {
	$id = count($tables['forms']) + 500;
	$tables['forms'][] = array('id' => $id, 'page_id' => $form, 'reference_code' => 'SENT' . $id, 'complete' => $more['complete'] ?? 1, 'address_name' => '', 'user_id' => $more['user'] ?? 0,
		'form_editor_user_id' => $more['editor'] ?? 0, 'last_modified_user_id' => 0, 'contact_id' => 0, 'submitted_timestamp' => 1764900000, 'last_modified_timestamp' => 0, 'tracking_code' => '', 'affiliate_code' => '', 'http_referer' => '');

	foreach (array('email' => $more['email'] ?? 'somebody@example.com', 'status' => $more['status'] ?? 'Open') as $name => $value) {
		$tables['form_data'][] = array('id' => count($tables['form_data']) + 1, 'form_id' => $id, 'form_field_id' => $field($form, $name), 'data' => $value, 'file_id' => 0, 'order_id' => 0, 'order_item_id' => 0);
	}

	if (!empty($more['watched'])) {
		foreach (array(302, 303, 304) as $at) {
			$tables['watchers'][] = array('user_id' => 24, 'email_address' => '', 'page_id' => $at, 'item_id' => $id, 'item_type' => 'submitted_form');
		}
	}

	return $id;
};
$sent = function ($form, $id, $file_id, $name = 'upload') use (&$tables, $field) {
	$tables['form_data'][] = array('id' => count($tables['form_data']) + 1, 'form_id' => $id, 'form_field_id' => $field($form, $name), 'data' => '', 'file_id' => $file_id, 'order_id' => 0, 'order_item_id' => 0);
};
$comment = function ($at, $file_id, $item_id, $more = array()) use (&$tables) {
	$tables['comments'][] = array('id' => count($tables['comments']) + 1, 'page_id' => $at, 'item_id' => $item_id, 'item_type' => $more['type'] ?? 'submitted_form', 'published' => $more['published'] ?? 1,
		'file_id' => $file_id, 'name' => '', 'message' => 'Hello', 'created_timestamp' => 1764900000);
};

// The pages: 301 a list everybody reads, 305 one for the records' own
// people; 302 and 304 the item views they name, 303 one for everybody.
// 310 to 314 are pages of the visual editor with a record view each.
foreach (array(array(301, 302, 0, '^^upload^^'), array(305, 304, 1, '^^upload^^'), array(306, 303, 0, '')) as $list) {
	$tables['page'][] = $page($list[0], 1, 'form list view');
	$tables['form_list_view_pages'][] = array('id' => $list[0], 'page_id' => $list[0], 'custom_form_page_id' => 101, 'form_item_view_page_id' => $list[1], 'layout' => $list[3], 'viewer_filter' => $list[2],
		'viewer_filter_submitter' => 1, 'viewer_filter_watcher' => 1, 'viewer_filter_editor' => 1, 'collection' => 'a');
}

foreach (array(302 => array('^^upload^^', 1), 303 => array('', 0), 304 => array('^^upload^^ ^^secret^^', 1)) as $id => $view) {
	$tables['page'][] = $page($id, 1, 'form item view');
	$tables['form_item_view_pages'][] = array('id' => $id, 'page_id' => $id, 'custom_form_page_id' => 101, 'layout' => $view[0], 'submitter_security' => $view[1], 'submitted_form_editable_by_registered_user' => 0, 'collection' => 'a');
}

$filter = array('filters' => array(array('field' => 'status', 'operator' => 'is equal to', 'value' => 'Open', 'dynamic_value' => '', 'dynamic_value_attribute' => '')));

foreach (array(
	310 => array('access_control' => 'public', 'custom_form_page_id' => 102) + $filter,
	311 => array('access_control' => 'submitter_only', 'custom_form_page_id' => 102),
	312 => array('access_control' => 'public', 'custom_form_page_id' => 100) + $filter,
	313 => array('access_control' => 'logged_in', 'custom_form_page_id' => 100)) as $id => $view) {
	$binds = ($id < 312) ? array(array('type' => 'image', 'props' => array('_bindings' => array('src' => 'upload')))) : array();
	$tables['shared_components'][] = array('id' => $id, 'tree_json' => json_encode(array('type' => 'root', 'children' => $binds)), 'system_region_config' => json_encode($view + array('regionType' => 'form_item_view')));
	$tables['page'][] = $page($id, 1, '', json_encode(array('type' => 'root', 'children' => array(array('type' => 'shared_ref', 'props' => array('sharedId' => $id))))));
}

// The records: whose, watched or not, finished or not, filtered out or not.
$records = array(
	'plain' => array(), 'draft' => array('complete' => 0), 'closed' => array('status' => 'Closed'), 'mine' => array('user' => 22), 'mine_draft' => array('user' => 22, 'complete' => 0, 'status' => 'Closed'),
	'watched' => array('watched' => 1, 'complete' => 0), 'address' => array('email' => 'proven@example.com', 'complete' => 0), 'edited' => array('editor' => 23, 'complete' => 0));

foreach (array(100 => 'form', 101 => 'classic', 102 => 'designed') as $form => $kind) {
	foreach ($records as $of => $more) {
		$id = $record($form, $more);
		$sent($form, $id, $file($kind . '_' . $of, 2, 1));

		// Its messages: on classic pages with and without submitter security,
		// and on designed ones; 312's filter keeps the closed out.
		foreach (($form === 101) ? array(302, 303) : (($form === 100) ? array(312, 313) : array(311)) as $at) {
			$comment($at, $file('message_' . $at . '_' . $of, 1, 1), $id);
		}
	}

	$sent($form, $record($form), $file($kind . '_secret', 2, 1), 'secret');
	$sent($form, $record($form, array('user' => 22)), $file($kind . '_secret_mine', 2, 1), 'secret');
	$sent($form, $record($form), $file($kind . '_private', 3, 1));
	$sent($form, $record($form, array('user' => 22)), $file($kind . '_private_mine', 3, 1));
	$sent($form, $record($form), $file($kind . '_registration', 4, 1));
}

// What nothing answers for: an upload of a deleted record, one no table
// knows, messages of a deleted record.
$sent(100, 9999, $file('form_gone', 2, 1));
$file('upload_unknown', 2, 1);
$comment(302, $file('message_gone_302', 1, 1), 9999);
$comment(303, $file('message_gone_303', 1, 1), 9999);
$comment(312, $file('message_gone_312', 1, 1), 9999);
$comment(998, $file('message_page_gone', 1, 1), 500);
$comment(312, $file('message_hidden', 1, 1), 500, array('published' => 0));
$comment(312, $file('message_post', 1, 1), 0, array('type' => ''));

// A file two comments hold: one of a record nobody sees, one everybody reads.
$twice = $file('message_twice', 1, 1);
$comment(302, $twice, 9999);
$comment(312, $twice, 0, array('type' => ''));

foreach (array('public' => 1, 'private' => 3, 'registration_folder' => 4, 'membership' => 5, 'guest' => 6, 'no_folder' => 0, 'folder_gone' => 999, 'channel_public' => 11, 'channel_private' => 12, 'channel_below' => 17,
	'note' => 14, 'note_shared' => 15, 'note_left' => 16, 'bin_folder' => 18) as $what => $in) {
	$file($what, $in);
}

foreach (array('bin_public' => 1, 'bin_private' => 3, 'bin_note' => 14, 'bin_place_gone' => 998) as $what => $in) {
	$tables['recycle_bin'][] = array('id' => count($tables['recycle_bin']) + 1, 'item_type' => 'file', 'item_id' => $file($what, 9), 'original_parent_id' => $in);
}

$file('bin_no_record', 9);
$upload = $file('bin_upload', 9, 1);
$sent(101, 500 + count($records) + 5, $upload);
$tables['recycle_bin'][] = array('id' => 90, 'item_type' => 'file', 'item_id' => $upload, 'original_parent_id' => 2);
$file('DKIM.key', 1);
$file('erp-1.pdf', 0, 0, 'invoice');
$file('erp-not-one.pdf', 1);

foreach (array(61 => 0, 62 => 0, 63 => 1) as $channel => $deleted) {
	$tables['ws_messages'][] = array('id' => $channel, 'file_id' => $file('ws-' . $channel . '-1764900000-0a1b.pdf', 0), 'channel_id' => ($channel === 63) ? 61 : $channel, 'deleted_at' => $deleted);
}

$tables['chat_messages'][] = array('id' => 1, 'attachment_file_id' => $file('chat', 1), 'conversation_id' => 81);
$tables['form_data'][] = array('id' => 9001, 'form_id' => 0, 'form_field_id' => 0, 'data' => '', 'file_id' => $file('product_form', 1, 1), 'order_id' => 91, 'order_item_id' => 92);
$tables['order_item_proofs'][] = array('id' => 1, 'file_id' => $file('order_proof', 1, 1), 'order_item_id' => 92, 'order_id' => 91);
$tables['volunteer_documents'][] = array('id' => 1, 'file_id' => $file('volunteer-doc-1.pdf', 1, 1), 'volunteer_id' => 95);

// A picture's copy in a language: of a private file, of an upload everybody
// sees, of one nobody does, of a file that is gone.
$ids = array_column($tables['files'], 'id', 'name');

foreach (array('private' => $ids['private'], 'designed_plain' => $ids['designed_plain'], 'form_plain' => $ids['form_plain'], 'gone' => 9998) as $of => $source) {
	$tables['file_translation'][] = array('file_id' => $source, 'picture_file_id' => $file('copy_of_' . $of, 1));
}


if ($road === 'bulk') {
	$tables['files'] = array_slice($tables['files'], 0, 1);
	$tables['comments'] = array_slice($tables['comments'], 0, 1);

	for ($i = 0; $i < 1200; $i++) {
		$form = 100 + $i % 3;
		$id = $record($form, array_values($records)[$i % count($records)]);
		$sent($form, $id, $file('bulk-upload-' . $i, 2, 1));
		$comment(array(312, 302, 311)[$i % 3], $file('bulk-message-' . $i, 1, 1), $id);
	}
}

run_tables($tables);

if (!empty($argv[3])) {
	S::$fail = $argv[3];
}

$id = $people[$who];
$_SESSION = array();
define('USER_LOGGED_IN', $session ? ($id > 0) : true);
// Another's request is made by an account that is none of them.
define('USER_ID', $session ? ($id ?: '') : 30);
define('USER_ROLE', $session ? (($id === 1) ? 0 : (($id === 2) ? 2 : 3)) : 3);
$person = $session ? null : array('id' => $id);
$fail = S::$fail;
S::$fail = '';
$files = db_items("SELECT id, name, folder AS folder_id, attachment FROM files ORDER BY id");
S::$fail = $fail;
S::$queries = 0;
S::$log = array();
$names = array_column($files, 'name', 'id');
$told = function ($answers) use ($names) {
	$out = array();

	foreach ($answers as $file_id => $answer) {
		unset($answer['signed_in']);
		$out[$names[$file_id]] = $answer;
	}

	return $out;
};
$out = array('answers' => array());

if ($road === 'one') {
	$answers = array();

	foreach ($files as $row) {
		$answers[$row['id']] = pg_file_open($row, $person);
	}

	$out['answers'] = $told($answers);
} elseif ($road === 'many') {
	$out['answers'] = $told(pg_files_open($files, $person));
} elseif ($road === 'by') {
	foreach (pg_files_open_by($files, array_values($people)) as $user_id => $answers) {
		$out['answers'][array_search($user_id, $people, true)] = $told($answers);
	}
} else {
	$out['refused'] = count(pg_files_refusals(array_column($files, 'id'), $person));
}

$out['queries'] = S::$queries;
$out['failed'] = 0;
$out['longest'] = 0;

foreach (S::$log as $sql) {
	$out['failed'] += ((S::$fail !== '') && preg_match(S::$fail, $sql)) ? 1 : 0;

	foreach (preg_match_all('/\bIN \(([0-9,\s]+)\)/', $sql, $m) ? $m[1] : array() as $list) {
		$out['longest'] = max($out['longest'], substr_count($list, ',') + 1);
	}
}

echo '@@RESULT@@' . json_encode($out);
