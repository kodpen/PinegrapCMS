<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the addresses cleared from Cloudflare's cache when a file stops
 * being public (includes/fn/cloudflare_files.php): which files count, their
 * addresses, the limit, the sentence shown, and the list of every place that
 * can take a file out of the public.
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

// A site of folders 1 (top, public), 2 (public), 3 (private), 4 (under 2,
// inherits) and 9 (the Recycle Bin). $change runs between the note and the
// answer; the call to Cloudflare is a stand-in that answers $answer.
function cloudflare_files_test_run($change, $setup = '', $answer = array(200, '{"success":true}'))
{
	return pg_test_php_run('$answer = ' . var_export($answer, true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('HOSTNAME_SETTING', 'www.example.com');
define('PATH', '/');
define('TRANSLATION_PREFIXES', '');

$GLOBALS['folders'] = array(
	1 => array('folder_id' => 1, 'folder_parent' => 0, 'folder_access_control_type' => 'public'),
	2 => array('folder_id' => 2, 'folder_parent' => 1, 'folder_access_control_type' => ''),
	3 => array('folder_id' => 3, 'folder_parent' => 1, 'folder_access_control_type' => 'private'),
	4 => array('folder_id' => 4, 'folder_parent' => 2, 'folder_access_control_type' => ''),
	9 => array('folder_id' => 9, 'folder_parent' => 1, 'folder_access_control_type' => 'private'),
);
$GLOBALS['files'] = array(
	10 => array('id' => 10, 'name' => 'photo.jpg', 'folder' => 2, 'attachment' => 0),
	11 => array('id' => 11, 'name' => 'deep.pdf', 'folder' => 4, 'attachment' => 0),
	12 => array('id' => 12, 'name' => 'secret.pdf', 'folder' => 3, 'attachment' => 0),
	13 => array('id' => 13, 'name' => 'sent.pdf', 'folder' => 2, 'attachment' => 1),
	14 => array('id' => 14, 'name' => 'erp-1.pdf', 'folder' => 0, 'attachment' => 0),
);
$GLOBALS['links'] = array();
$GLOBALS['sent'] = array();
$GLOBALS['log'] = array();
$GLOBALS['connected'] = true;

function lang($text) { return is_array($text) ? str_replace('{var:1}', implode('', (array) $text['vars']), $text['string']) : $text; }
function pg_log_lang($text) { return lang($text); }
function pg_staff_lang($build) { return $build(); }
function log_activity($text, $user = '') { $GLOBALS['log'][] = $text; }
function pg_recycle_bin_folder_id($recheck = false) { return 9; }
function pg_curl_run($method, $url, $options)
{
	$GLOBALS['sent'][] = json_decode($options['body'], true) + array('timeout' => $options['timeout'], 'url' => $url);
	return array('status' => $GLOBALS['answer'][0], 'body' => $GLOBALS['answer'][1]);
}
function db_items($sql)
{
	$ids = preg_match('/ (id|folder|file_id) IN \(([0-9,\']+)\)/', $sql, $in) ? explode(',', str_replace("'", '', $in[2])) : array();

	if (strpos($sql, 'FROM short_links') !== false) {
		return array_values(array_filter($GLOBALS['links'], function ($row) use ($ids) { return in_array($row['file_id'], $ids); }));
	}

	if (strpos($sql, 'FROM folder') !== false) {
		return array_values($GLOBALS['folders']);
	}

	return array_values(array_filter($GLOBALS['files'], function ($row) use ($ids, $in) { return in_array($row[$in[1]], $ids); }));
}

function pg_connect_schema_ready() { return true; }
// The switch "Clear it together with Pinegrap's cache" is off all along.
function pg_connect_app($provider)
{
	return $GLOBALS['connected'] ? array(
		'enabled' => true,
		'client_secret' => str_repeat('t', 40),
		'options' => array('zone_id' => str_repeat('a', 32), 'zone_name' => 'example.com', 'purge_together' => 0),
	) : null;
}

$GLOBALS['answer'] = $answer;
require $pg_dir . '/includes/authentication.php';
require $pg_dir . '/includes/fn/cloudflare_connection.php';
require $pg_dir . '/includes/fn/cloudflare_files.php';

PHP
	. $setup . "\n" . $change . "\n" . <<<'PHP'
$answered = pg_cloudflare_files_answer(array('status' => 'success', 'message' => 'Done'));
$again = pg_cloudflare_files_answer(array('status' => 'success', 'message' => 'Done'));
echo json_encode(array('sent' => $GLOBALS['sent'], 'answer' => $answered, 'again' => $again, 'log' => $GLOBALS['log']));
PHP
	);
}

// The addresses one run asked Cloudflare to clear.
function cloudflare_files_test_prefixes($run)
{
	if ($run === null) {
		return null;
	}

	return isset($run['sent']) ? (isset($run['sent'][0]['prefixes']) ? $run['sent'][0]['prefixes'] : $run['sent']) : json_encode($run);
}

function test_cloudflare_files_moved_to_a_private_folder()
{
	$run = cloudflare_files_test_run('pg_cloudflare_note_files(array(10)); $GLOBALS["files"][10]["folder"] = 3; $GLOBALS["files"][10]["name"] = "parked.jpg";');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('www.example.com/photo.jpg', 'example.com/photo.jpg'), cloudflare_files_test_prefixes($run), 'the name it had, on both hosts, whatever the query string');
	pg_assert_same(array('status' => 'success', 'message' => 'Done', 'cdn_message' => 'The copies at Cloudflare were cleared.', 'cdn_cleared' => true), $run['answer'] ?? null);
	pg_assert_true(isset($run['again']) && !isset($run['again']['cdn_message']), 'said and sent once');
	pg_assert_same(1, count($run['sent']));
	pg_assert_same(8, $run['sent'][0]['timeout'] ?? 0, 'the screen does not wait longer');
	pg_assert_same('https://api.cloudflare.com/client/v4/zones/' . str_repeat('a', 32) . '/purge_cache', $run['sent'][0]['url'] ?? '');
}

function test_cloudflare_files_folder_changes()
{
	$cases = array(
		'the folder turned private, what inherits included' => array('pg_cloudflare_note_files(array(), array(2)); $GLOBALS["folders"][2]["folder_access_control_type"] = "private";', array('photo.jpg', 'deep.pdf')),
		'a membership folder is not public' => array('pg_cloudflare_note_files(array(), array(4)); $GLOBALS["folders"][4]["folder_access_control_type"] = "membership";', array('deep.pdf')),
		'a folder moved under a private one' => array('pg_cloudflare_note_files(array(), array(4)); $GLOBALS["folders"][4]["folder_parent"] = 3;', array('deep.pdf')),
		'a public folder in the Recycle Bin' => array('$GLOBALS["folders"][4]["folder_access_control_type"] = "public"; pg_cloudflare_note_files(array(), array(4)); $GLOBALS["folders"][4]["folder_parent"] = 9;', array('deep.pdf')),
		'a deleted file' => array('pg_cloudflare_note_files(array(10)); unset($GLOBALS["files"][10]);', array('photo.jpg')),
		'two writes of one request' => array('pg_cloudflare_note_files(array(10)); $GLOBALS["files"][10]["folder"] = 3; pg_cloudflare_note_files(array(11)); $GLOBALS["files"][11]["folder"] = 3;', array('photo.jpg', 'deep.pdf')),
	);

	foreach ($cases as $what => $case) {
		$run = cloudflare_files_test_run($case[0]);

		if ($run === null) {
			return;
		}

		$expected = array();

		foreach ($case[1] as $name) {
			$expected[] = 'www.example.com/' . $name;
			$expected[] = 'example.com/' . $name;
		}

		pg_assert_same($expected, cloudflare_files_test_prefixes($run), $what);
	}
}

function test_cloudflare_files_nothing_is_sent()
{
	$cases = array(
		'still public' => 'pg_cloudflare_note_files(array(10)); $GLOBALS["files"][10]["folder"] = 4;',
		'from private to public' => 'pg_cloudflare_note_files(array(12)); $GLOBALS["files"][12]["folder"] = 2;',
		'private before and after' => 'pg_cloudflare_note_files(array(12)); unset($GLOBALS["files"][12]);',
		'an attachment is never kept by a shared cache' => 'pg_cloudflare_note_files(array(13)); unset($GLOBALS["files"][13]);',
		'nor is an ERP document' => 'pg_cloudflare_note_files(array(14)); unset($GLOBALS["files"][14]);',
		'a write that was refused' => 'pg_cloudflare_note_files(array(10), array(2));',
	);

	foreach ($cases as $what => $change) {
		$run = cloudflare_files_test_run($change);

		if ($run === null) {
			return;
		}

		pg_assert_same(array(), $run['sent'] ?? json_encode($run), $what);
		pg_assert_true(!isset($run['answer']['cdn_message']), $what . ': nothing is said');
	}
}

function test_cloudflare_files_short_links()
{
	$run = cloudflare_files_test_run(
		'pg_cloudflare_note_files(array(10)); $GLOBALS["files"][10]["folder"] = 3;',
		'$GLOBALS["links"][] = array("file_id" => 10, "name" => "menu.jpg"); $GLOBALS["links"][] = array("file_id" => 11, "name" => "other");');

	if ($run === null) {
		return;
	}

	pg_assert_same(
		array('www.example.com/photo.jpg', 'example.com/photo.jpg', 'www.example.com/menu.jpg', 'example.com/menu.jpg'),
		cloudflare_files_test_prefixes($run));
}

// Past the addresses one request takes, everything is cleared once.
function test_cloudflare_files_past_the_limit()
{
	$setup = 'for ($i = 100; $i < %d; $i++) { $GLOBALS["files"][$i] = array("id" => $i, "name" => "f$i.jpg", "folder" => 4, "attachment" => 0); }';
	$change = 'unset($GLOBALS["files"][11]); pg_cloudflare_note_files(array(), array(4)); $GLOBALS["folders"][4]["folder_access_control_type"] = "private";';

	$run = cloudflare_files_test_run($change, sprintf($setup, 150));

	if ($run === null) {
		return;
	}

	pg_assert_same(100, count(cloudflare_files_test_prefixes($run)), 'one hundred still go one by one');

	$run = cloudflare_files_test_run($change, sprintf($setup, 151));

	pg_assert_same(true, $run['sent'][0]['purge_everything'] ?? json_encode($run));
	pg_assert_same(1, count($run['sent'] ?? array()), 'in one request');
	pg_assert_contains('Everything', $run['answer']['cdn_message'] ?? '');
}

function test_cloudflare_files_refused()
{
	$run = cloudflare_files_test_run('pg_cloudflare_note_files(array(10)); $GLOBALS["files"][10]["folder"] = 3;', '', array(403, '{"success":false,"errors":[{"code":77,"message":"No way."}]}'));

	if ($run === null) {
		return;
	}

	pg_assert_contains('No way.', $run['answer']['cdn_message'] ?? json_encode($run));
	pg_assert_contains('for up to a week', $run['answer']['cdn_message'] ?? '');
	pg_assert_same(false, $run['answer']['cdn_cleared'] ?? null);
	pg_assert_same(1, count($run['log'] ?? array()), 'and the Site Log keeps it');
	pg_assert_contains('(photo.jpg)', $run['log'][0] ?? '', 'with the file');
}

function test_cloudflare_files_without_a_connection()
{
	$change = 'pg_cloudflare_note_files(array(10)); $GLOBALS["files"][10]["folder"] = 3;';
	$run = cloudflare_files_test_run($change, '$GLOBALS["connected"] = false;');

	if ($run === null) {
		return;
	}

	pg_assert_true(isset($run['answer']) && !isset($run['answer']['cdn_message']), 'no CDN in sight: nothing to say');

	$run = cloudflare_files_test_run($change, '$GLOBALS["connected"] = false; $_SERVER["HTTP_CF_RAY"] = "8a";');
	pg_assert_same(array(), $run['sent'] ?? null);
	pg_assert_contains('for up to a week', $run['answer']['cdn_message'] ?? json_encode($run), 'the request came through a CDN');
}

// Only hosts of the connected zone are sent: a prefix of another zone
// makes Cloudflare refuse the whole request.
function test_cloudflare_files_hosts()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/cloudflare_files.php');

	pg_assert_same(array('www.example.com', 'example.com'), pg_cloudflare_file_hosts('WWW.example.com:8080', 'example.com'));
	pg_assert_same(array('example.com', 'www.example.com'), pg_cloudflare_file_hosts('example.com', 'example.com'));
	pg_assert_same(array('shop.example.com', 'www.shop.example.com'), pg_cloudflare_file_hosts('shop.example.com', 'example.com'));
	pg_assert_same(array('www.example.com'), pg_cloudflare_file_hosts('www.example.com', 'www.example.com'), 'its plain name is outside the zone');
	pg_assert_same(array('example.com'), pg_cloudflare_file_hosts('example.com', ''), 'the zone is not known');
}

function test_cloudflare_files_addresses()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/cloudflare_files.php');

	pg_assert_same(
		array('a.com/s/photo%5B1%5D.jpg', 'a.com/s/photo[1].jpg'),
		pg_cloudflare_file_addresses(array('photo[1].jpg'), array(), array('a.com'), '/s/', array('en')),
		'a browser sends the brackets as they are, a link has them encoded');
	pg_assert_same(
		array('a.com/%C3%A7ay%20evi.pdf', 'a.com/menu', 'a.com/en/menu'),
		pg_cloudflare_file_addresses(array('çay evi.pdf'), array('menu'), array('a.com'), '/', array('en')),
		'a short link answers under a language too');
}

// Every statement that deletes a file or a folder, or writes the folder of a
// file, the parent or the access of a folder.
function cloudflare_files_test_writers()
{
	$writers = array();
	$walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($walk as $file) {

		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) !== '.php') || preg_match('~^(data|install|includes/migrations|vendor)/~', $path)) {
			continue;
		}

		$code = (string) file_get_contents($file->getPathname());

		if (!preg_match_all('~DELETE\s+FROM\s+`?(?:files|folder)`?\b|UPDATE\s+`?(files|folder)`?\s(?:(?!\bWHERE\b).)*~s', $code, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
			continue;
		}

		foreach ($found as $match) {

			$text = $match[0][0];

			if (isset($match[1])) {
				$column = ($match[1][0] === 'files') ? '(?<![a-z_])folder\s*=|attachment\s*=\s*\'1|\$assignments|\$parts|\$sql_folder' : 'folder_parent\s*=|folder_access_control_type\s*=|\$set\b';

				if (!preg_match('~' . $column . '~', $text)) {
					continue;
				}
			}

			// The function around it, or the whole script.
			$before = substr($code, 0, $match[0][1]);
			$name = preg_match_all('~^function\s+&?(\w+)~m', $before, $names, PREG_OFFSET_CAPTURE) ? end($names[1]) : null;
			$body = $code;

			if ($name !== null) {
				$end = preg_match('~^}~m', $code, $close, PREG_OFFSET_CAPTURE, $name[1]) ? $close[0][1] : strlen($code);

				if ($end > $match[0][1]) {
					$body = substr($code, $name[1], $end - $name[1]);
				} else {
					$name = null;
				}
			}

			$key = $path . (($name !== null) ? '::' . $name[0] : '');
			$writers[$key] = (strpos($body, 'pg_cloudflare_note_files(') !== false);
		}
	}

	ksort($writers);

	return $writers;
}

function test_cloudflare_files_every_writer_calls_it()
{
	// Writers that take nothing public away, each with its reason.
	$attachment = 'an attachment: get_file.php sends it as private';
	$new = 'takes back a file or a folder made a moment before';
	$empty = 'the folder is deleted only while it holds no file';
	$erp = 'an ERP document: get_file.php sends it as private';
	$workspace = 'a Workspace file: get_file.php sends it as private';

	$spared = array(
		'add_theme_file.php' => $new,
		'custom_form.php' => $attachment,
		'edit_comment.php' => $attachment,
		'edit_page.php' => $attachment,
		'edit_pages.php' => $attachment,
		'includes/api/resources/comments.php::api_comments_delete' => $attachment,
		'includes/api/resources/folders.php::api_folders_delete' => $empty,
		'includes/designer_import.php::pg_designer_import_undo' => $new,
		'includes/erp/archive.php::erp_archive_replace_invoice' => $erp,
		'includes/erp/archive.php::erp_archive_replace_waybill' => $erp,
		'includes/erp/quote_links.php::erp_quote_signature_undo' => $erp,
		'includes/erp/signatures.php::erp_signature_store' => $erp,
		'includes/explorer/handle_file_window.php::pg_explorer_handle_file_save' => 'pg_explorer_handle() calls it for the window',
		'includes/explorer/handle_zip.php::pg_explorer_handle_zip_extract' => $new,
		'includes/explorer/recycle_bin.php::pg_delete_folder_recursive' => 'pg_delete_file_record() calls it for each file; ' . $empty,
		'includes/explorer/recycle_bin.php::pg_delete_page_record' => $attachment,
		'includes/explorer/recycle_bin.php::pg_recycle_take_out_folder' => 'out of the Recycle Bin, where nothing is public',
		'includes/fn/comment_delete.php::pg_comment_delete' => $attachment,
		'includes/fn/comment_own.php::pg_comment_own_delete' => $attachment,
		'includes/fn/comments.php::pg_comment_delete_record_thread' => $attachment,
		'includes/fn/custom_form.php::pg_cf_remove_placed_uploads' => $attachment,
		'includes/fn/design_leftovers.php::pg_design_leftovers_bin_folders' => $empty,
		'includes/fn/designer.php::pg_design_template_install' => $empty,
		'includes/fn/feature_pages.php::pg_feature_pages_write' => $empty,
		'includes/fn/figma_start.php::pg_figma_import_discard' => $empty,
		'includes/fn/mail_settings.php::pg_mail_settings_dkim_generate' => 'the DKIM pair, written again in the same call',
		'includes/fn/order_proofs.php::pg_order_proofs_delete_for_order' => 'a proof\'s own file, in a folder no visitor reaches',
		'includes/fn/picture_drawing.php::pg_picture_drawing_forget' => $new,
		'includes/fn/product_form_uploads.php::pg_pfu_copy_to_submission' => $attachment,
		'includes/fn/product_form_uploads.php::pg_pfu_remove_files_where' => $attachment,
		'includes/fn/product_form_uploads.php::pg_pfu_take_back' => $attachment,
		'includes/fn/signature.php::pg_signature_store' => $attachment,
		'includes/fn/submitted_form_writes.php::pg_submitted_form_files_follow_option' => $attachment,
		'includes/fn/site_migration.php::pg_migration_mark_design_files' => 'a file just written, put in the top folder',
		'includes/install_starter_removal.php::pg_idt_remove_starter_leftovers' => $empty,
		'includes/workspace/ai_content_kinds.php::ws_change_write_folder' => $empty,
		'includes/workspace/assist_upkeep.php::ws_assist_up_comment_delete' => $attachment,
		'includes/workspace/direct_move.php::ws_direct_move_conversation' => 'a chat attachment: get_file.php sends it as private',
		'includes/workspace/files.php::ws_channel_folder_id' => $workspace,
		'includes/workspace/files.php::ws_upload_discard' => $workspace,
		'theme_designer.php' => $new,
	);
	$writers = cloudflare_files_test_writers();

	foreach ($writers as $writer => $calls) {
		pg_assert_true($calls || isset($spared[$writer]), $writer . ' can take a file out of the public: call pg_cloudflare_note_files() before the write, or name it here with the reason');
		pg_assert_true(!($calls && isset($spared[$writer])), $writer . ' calls it: take it off the list');
	}

	foreach (array_keys($spared) as $writer) {
		pg_assert_true(isset($writers[$writer]), $writer . ' writes no file or folder any more: take it off the list');
	}

	$dispatcher = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
	pg_assert_contains("if (\$type === 'explorer_file_save') {\n        pg_cloudflare_note_files(", $dispatcher, 'the file window: noted before the save');
	pg_assert_contains('$response = pg_cloudflare_files_answer($response);', (string) file_get_contents(PG_FUNCTIONS_DIR . '/api.php'), 'every panel answer says it');
}
