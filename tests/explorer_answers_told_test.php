<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the File Manager (view_folders.php) says about a request that was
 * refused or never answered, run in Node with the screen's own functions:
 * Undo of a drag out of the Recycle Bin bins the items again and a refused
 * step is told with its reason; a request refused for a stale form token
 * renews it and is sent once more, the backup steps too; an upload without
 * an answer is said to have perhaps arrived and the folder is read again.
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

// Runs $code after the functions of the screen named in $names; $code calls
// told(value) once. Null when Node cannot run.
function explorer_answers_told_node($names, $code)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');
	$script = "function told(value) { console.log(JSON.stringify(value)); }\n"
		. "function fmt(text, values) { values.forEach(function (value, index) { text = text.split('{var:' + (index + 1) + '}').join(value); }); return text; }\n";

	foreach ($names as $name) {
		$start = strpos($source, "\n    function " . $name . '(');
		pg_assert_true($start !== false, $name . '() found');

		if ($start === false) {
			return null;
		}

		$end = strpos($source, "\n    }\n", $start);
		$line = strpos($source, "\n", $start + 1);

		// A function written on one line ends on it.
		$one_line = (substr($source, $line - 1, 1) === '}');
		$script .= $one_line ? substr($source, $start, $line - $start) : substr($source, $start, $end - $start + 7);
	}

	$tmp = @tempnam(sys_get_temp_dir(), 'pgtold');

	if ($tmp === false) {
		return null;
	}

	file_put_contents($tmp, $script . "\n" . $code);
	$out = array();
	@exec('node ' . escapeshellarg($tmp) . ' 2>&1', $out, $status);
	@unlink($tmp);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// The screen around Undo and Redo: answers holds what the server says to
// each request in turn (null: no answer came), success when it runs out.
function explorer_answers_told_undo($code)
{
	return explorer_answers_told_node(
		array('moveUndoGroups', 'itemsMoved', 'pushUndo', 'undoEntry', 'operationRequests', 'operationToast', 'restoreToast', 'failedText', 'liveThemeAction', 'runOperation', 'undoLast', 'redoLast', 'transferItemsTo', 'undoToast'),
		"var undoStack = [], redoStack = [], sent = [], toasts = [], reloads = 0, answers = [];
		var L = { undone: 'undone', redone: 'redone', undone_part: 'part undone', redone_part: 'part redone', request_failed: 'failed', server_busy: 'busy', make_home_again: 'home', open_name_holder: 'open', moved: 'moved', nothing_to_undo: 'nothing', nothing_to_redo: 'nothing', all_themes: 'themes' };
		function toast(text, ok, action, options) { toasts.push([text, ok !== false, (options && options.tone) || '']); }
		function reload() { reloads++; }
		function insideCatalog() { return false; }
		var state = { folderId: 3, recycle: { available: true } };
		function api(payload, done, fail) {
			sent.push(payload);
			var answer = answers.length ? answers.shift() : { status: 'success' };
			if ((answer === null) || (typeof answer === 'number')) { fail({ status: answer || 0 }); return; }
			done(answer);
		}
		function seen() { var now = { sent: sent, toasts: toasts, reloads: reloads, undo: undoStack.length, redo: redoStack.length }; sent = []; toasts = []; reloads = 0; undoStack = []; redoStack = []; return now; }
		" . $code
	);
}

function test_explorer_undo_of_a_drag_out_of_the_bin_bins_again()
{
	$res = explorer_answers_told_undo("
		var groups = moveUndoGroups([
			{ kind: 'page', id: 5, source_folder_id: 90, from_bin: true },
			{ kind: 'file', id: 6, source_folder_id: 91, from_bin: true },
			{ kind: 'file', id: 7, source_folder_id: 3, from_bin: false },
			{ kind: 'style', id: 8, source_folder_id: 90, from_bin: true }
		]);
		pushUndo({ undo: { type: 'move-groups', groups: groups }, redo: { type: 'move-groups', groups: [{ target: 4, items: [{ kind: 'page', id: 5 }] }] } });
		undoLast();
		var undone = { sent: sent, toasts: toasts }; sent = []; toasts = [];
		redoLast();
		told([undone, seen()]);");

	if ($res === null) {
		return;
	}

	pg_assert_same(array(
		array('type' => 'explorer_move', 'target_folder_id' => 3, 'items' => array(array('kind' => 'file', 'id' => 7))),
		array('type' => 'explorer_recycle_delete', 'items' => array(array('kind' => 'page', 'id' => 5), array('kind' => 'file', 'id' => 6))),
	), $res[0]['sent'], 'what lay in a folder goes back to it, what lay in the bin is binned again');
	pg_assert_same(array(array('undone', true, '')), $res[0]['toasts'], 'and it is said once');
	pg_assert_same(array(array('type' => 'explorer_move', 'target_folder_id' => 4, 'items' => array(array('kind' => 'page', 'id' => 5)))), $res[1]['sent'], 'Redo drags it out again');
	pg_assert_same(array(array('redone', true, '')), $res[1]['toasts'], 'Redo is said');
}

// The two ways items leave a folder say whether it is the bin.
function test_explorer_moved_items_carry_the_bin()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');

	pg_assert_true(strpos($source, 'dragState = items.map(function (dragItem) { return { kind: dragItem.kind, id: dragItem.id, source_folder_id: sourceFolderOf(dragItem), from_bin: insideBin() }; });') !== false, 'the drag');
	pg_assert_true(strpos($source, 'return { kind: item.kind, id: item.id, name: item.name, source_folder_id: sourceFolderOf(item), from_bin: insideBin() };') !== false, 'Move to');
}

function test_explorer_refused_undo_says_why()
{
	$res = explorer_answers_told_undo("
		var back = { undo: { type: 'bin', items: [{ kind: 'page', id: 5 }] }, redo: { type: 'restore', items: [{ kind: 'page', id: 5 }] } };
		var all = [];
		answers = [{ status: 'error', message: 'Access denied for a.' }]; pushUndo(back); undoLast(); all.push(seen());
		answers = [{ status: 'partial', message: 'Access denied for b.' }]; pushUndo(back); undoLast(); all.push(seen());
		answers = [{ status: 'success', count: 1, skipped: 1, message: '1 binned. c stays.' }];
		pushUndo({ undo: { type: 'catalog_recycle', items: [] }, redo: null }); undoLast(); all.push(seen());
		answers = [{ status: 'success' }, { status: 'error', message: 'Name taken.' }, { status: 'error', message: 'Name taken.' }];
		pushUndo({ undo: { type: 'rename-many', endpoint: 'explorer_rename', items: [{ kind: 'file', id: 1, name: 'a' }, { kind: 'file', id: 2, name: 'b' }, { kind: 'file', id: 3, name: 'c' }] }, redo: null });
		undoLast(); all.push(seen());
		answers = [null]; pushUndo(back); undoLast(); all.push(seen());
		answers = [{ status: 'error', message: 'No.' }]; redoStack = [back]; redoLast(); all.push(seen());
		answers = [null]; redoStack = [back]; redoLast(); all.push(seen());
		undoLast(); all.push(seen());
		told(all);");

	if ($res === null) {
		return;
	}

	list($refused, $partial, $skipped, $many, $lost, $redo, $redo_lost, $empty) = $res;

	pg_assert_same(array(array('Access denied for a.', false, '')), $refused['toasts'], 'the reason, not "undone"');
	pg_assert_same(array(1, 0, 0), array($refused['reloads'], $refused['undo'], $refused['redo']), 'nothing was undone, so nothing can be redone');
	pg_assert_same(array(array('part undone Access denied for b.', false, 'warning')), $partial['toasts'], 'a part undone');
	pg_assert_same(1, $partial['redo'], 'the part can be redone');
	pg_assert_same(array(array('part undone 1 binned. c stays.', false, 'warning')), $skipped['toasts'], 'the Catalog Manager says a part with skipped');
	pg_assert_same(array(array('part undone Name taken.', false, 'warning')), $many['toasts'], 'one reason is said once');
	pg_assert_same(3, count($many['sent']), 'a refused name does not stop the next');
	pg_assert_same(array(array('failed', false, '')), $lost['toasts'], 'no answer is not "undone"');
	pg_assert_same(array(1, 1, 0), array($lost['reloads'], $lost['undo'], $lost['redo']), 'the step can be tried again');
	pg_assert_same(array(array('No.', false, '')), $redo['toasts'], 'a refused Redo');
	pg_assert_same(array(0, 0), array($redo['undo'], $redo['redo']), 'has nothing to undo');
	pg_assert_same(array(0, 1), array($redo_lost['undo'], $redo_lost['redo']), 'a Redo without an answer can be tried again');
	pg_assert_same(array(array('nothing', false, '')), $empty['toasts'], 'an empty stack');
}

// Every operation still becomes the requests it did.
function test_explorer_operation_requests()
{
	$res = explorer_answers_told_undo("
		var i = [{ kind: 'product', id: 1 }];
		told([
			{ type: 'catalog_steps', steps: [{ type: 'paste', target_group_id: 2, source_group_id: 3, mode: 'cut', items: i }, { type: 'recycle', items: i }, { type: 'membership_remove', product_id: 1, group_id: 2 }, { type: 'other' }] },
			{ type: 'catalog_rename', kind: 'group', id: 4, name: 'x' },
			{ type: 'catalog_enable', items: i, enabled: true },
			{ type: 'catalog_field', id: 1, field: 'price', value: '5' },
			{ type: 'catalog_enable_restore', states: [{ kind: 'product', id: 1, enabled: true }, { kind: 'group', id: 2, enabled: false }] },
			{ type: 'catalog_enable_restore', states: [{ kind: 'group', id: 2, enabled: false }] },
			{ type: 'catalog_restore', items: i }, { type: 'catalog_recycle', items: i },
			{ type: 'restore', items: i }, { type: 'bin', items: i },
			{ type: 'rename', kind: 'file', id: 9, name: 'y' }, { type: 'rename', kind: 'file', id: 9, name: 'z', redirect: true }, { type: 'unknown' }, null
		].map(operationRequests));");

	if ($res === null) {
		return;
	}

	$i = array(array('kind' => 'product', 'id' => 1));

	pg_assert_same(array(
		array(
			array('type' => 'explorer_catalog_paste', 'target_group_id' => 2, 'source_group_id' => 3, 'mode' => 'cut', 'items' => $i),
			array('type' => 'explorer_catalog_recycle', 'items' => $i),
			array('type' => 'explorer_catalog_membership_remove', 'product_id' => 1, 'group_id' => 2),
		),
		array(array('type' => 'explorer_catalog_rename', 'item_kind' => 'group', 'item_id' => 4, 'name' => 'x')),
		array(array('type' => 'explorer_catalog_enable', 'items' => $i, 'enabled' => true)),
		array(array('type' => 'explorer_catalog_quick_edit', 'item_id' => 1, 'field' => 'price', 'value' => '5')),
		array(
			array('type' => 'explorer_catalog_enable', 'items' => $i, 'enabled' => true),
			array('type' => 'explorer_catalog_enable', 'items' => array(array('kind' => 'group', 'id' => 2)), 'enabled' => false),
		),
		array(array('type' => 'explorer_catalog_enable', 'items' => array(array('kind' => 'group', 'id' => 2)), 'enabled' => false)),
		array(array('type' => 'explorer_catalog_restore', 'items' => $i)),
		array(array('type' => 'explorer_catalog_recycle', 'items' => $i)),
		array(array('type' => 'explorer_recycle_restore', 'items' => $i)),
		array(array('type' => 'explorer_recycle_delete', 'items' => $i)),
		array(array('type' => 'explorer_rename', 'item_kind' => 'file', 'item_id' => 9, 'name' => 'y')),
		array(array('type' => 'explorer_rename', 'item_kind' => 'file', 'item_id' => 9, 'name' => 'z', 'name_redirect' => '1')),
		array(),
		array(),
	), $res);
}

// The page's token holder and a server that knows only the new token.
function explorer_answers_told_token_js()
{
	return 'var R = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_token_retry.js') . ");
		var software_token = 'old', session = 'new', renewals = 0, sent = [], toasts = [], window = {}, answerWith = null;
		window.pgPanelToken = R.keeper(function () { renewals++; return Promise.resolve({ status: 'success', data: { token: session } }); });
		window.pgPanelToken.hold(function (token) { software_token = token; });
		var L = { request_failed: 'failed', backing_up: '', backup_created: 'made' };
		var state = { caps: {}, backupPath: '' };
		function toast(text, ok) { toasts.push([text, ok !== false]); }
		var \$ = { ajax: function (o) {
			var body = JSON.parse(o.data), calls = { ok: o.success, no: o.error };
			sent.push(body);
			var promise = { done: function (f) { calls.ok = f; return promise; }, fail: function (f) { calls.no = f; return promise; } };
			setTimeout(function () {
				if (body.token !== session) { calls.ok({ status: 'error', code: 'token', message: 'reload' }); return; }
				if (answerWith && answerWith.xhr) { calls.no(answerWith.xhr); return; }
				calls.ok(answerWith || { status: 'success', backup_name: 'b1' });
			}, 0);
			return promise;
		} };
		";
}

function test_explorer_request_renews_a_stale_token()
{
	$res = explorer_answers_told_node(array('sendPanelRequest', 'api', 'failedText'), explorer_answers_told_token_js() . "
		api({ type: 'explorer_file_save', content: 'typed' }, function (first) {
			answerWith = { xhr: { status: 502 } };
			api({ type: 'explorer_rename' }, null, function (xhr) {
				api({ type: 'explorer_rename' });
				setTimeout(function () {
					answerWith = '<html>';
					api({ type: 'explorer_list' }, function (html) {
						answerWith = { status: 'error', upload_limit_bytes: 2097152 };
						api({ type: 'explorer_upload' }, function () {
							told({ first: first.status, sent: sent.slice(0, 2), renewals: renewals, status: xhr.status, toasts: toasts, html: html, limit: state.caps.upload_max_label });
						});
					});
				}, 20);
			});
		});");

	if ($res === null) {
		return;
	}

	pg_assert_same('success', $res['first'], 'the save goes through');
	pg_assert_same(array(
		array('action' => 'file_explorer', 'type' => 'explorer_file_save', 'content' => 'typed', 'token' => 'old'),
		array('action' => 'file_explorer', 'type' => 'explorer_file_save', 'content' => 'typed', 'token' => 'new'),
	), $res['sent'], 'the same request, with the new token');
	pg_assert_same(1, $res['renewals'], 'renewed once');
	pg_assert_same(502, $res['status'], 'a failed request reaches its caller');
	pg_assert_same(array(array('failed', false)), $res['toasts'], 'and is said where none listens');
	pg_assert_same('<html>', $res['html'], 'an answer that is not JSON is handed on as it came');
	pg_assert_same('2 MB', $res['limit'], 'the size limit of a refusal is kept');
}

function test_explorer_backup_steps_renew_a_stale_token()
{
	$res = explorer_answers_told_node(array('sendPanelRequest', 'createBackup'), explorer_answers_told_token_js() . "
		var backupRunning = false, BACKUP_STEPS = [{ step: 'one', share: 50 }, { step: 'two', share: 100 }];
		function insideBackups() { return true; }
		function setProgress() {} function clearProgress() {} function beginRenameByName() {}
		function reload() { told({ sent: sent, toasts: toasts, running: backupRunning }); }
		createBackup();");

	if ($res === null) {
		return;
	}

	pg_assert_same(array(
		array('action' => 'software_backup', 'step' => 'one', 'backup_name' => '', 'token' => 'old'),
		array('action' => 'software_backup', 'step' => 'one', 'backup_name' => '', 'token' => 'new'),
		array('action' => 'software_backup', 'step' => 'two', 'backup_name' => 'b1', 'token' => 'new'),
	), $res['sent']);
	pg_assert_same(array(array('made', true)), $res['toasts']);
	pg_assert_false($res['running']);
}

// No request of the screen carries a token of its own past the renewal.
function test_explorer_requests_go_through_the_renewal()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');

	pg_assert_same(0, preg_match_all('/^\s+token: software_token,$/m', $source), 'no token line in a request body');
	pg_assert_same(1, substr_count($source, 'token: software_token }'), 'sendPanelRequest() alone adds it');
}

// The upload queue: answers by name, null for a lost answer.
function explorer_answers_told_upload($code)
{
	return explorer_answers_told_node(array('uploadAnswerLost', 'uploadAnswerUnder503', 'sendUpload', 'lostUploadsToast', 'uploadShrunkText', 'uploadEntries'), 'var window = { PGWsSendKey: require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/workspace_send_key.js') . ") }, uploadKeys = null, keys = {};
		var real = window.PGWsSendKey.keeper; window.PGWsSendKey = { keeper: function () { return real({ again: 1 }); } };
		
		var toasts = [], reloads = 0, opened = 0, undo = [], answers = {};
		var state = { folderId: 1, caps: {}, recycle: { available: true } };
		var L = { upload_done: '{var:1} done', uploading: '', request_failed: 'failed', upload_unanswered: 'perhaps: {var:1}', refresh: 'Refresh' };
		function canWriteCurrent() { return true; }
		function uploadNameBlocked() { return false; }
		function uploadReadUsable() { return true; }
		function setProgress() {} function clearProgress() {}
		function exitAllFiles(id) { opened = id; }
		function toast(text, ok, action, options) { toasts.push([text, (options && options.tone) || (ok === false ? 'danger' : 'success'), !!(options && options.sticky), action ? action.label : '']); }
		function pushUndo(entry) { undo.push(entry.undo.items); }
		function reload() { reloads++; }
		function FileReader() { this.readAsDataURL = function () { this.result = 'data:'; this.onload(); }; }
		function api(payload, done, fail) {
			var answer = answers[payload.name];
			if (payload.type === 'explorer_upload') { (keys[payload.name] = keys[payload.name] || []).push(payload.send_key); }
			if (Array.isArray(answer)) { answer = answer.length ? answer.shift() : undefined; }
			if (typeof answer === 'number') { fail({ status: answer }); return; }
			if (answer && answer.under503) { fail({ status: 503, responseText: JSON.stringify(answer.under503) }); return; }
			done((answer !== undefined) ? answer : { status: 'success', file: { id: 7, name: payload.name } });
		}
		function files() { return Array.prototype.slice.call(arguments).map(function (path) { return { relative: path, file: { name: path.split('/').pop(), size: 1 } }; }); }
		function seen() { var now = { toasts: toasts, reloads: reloads, undo: undo, opened: opened }; toasts = []; reloads = 0; undo = []; opened = 0; return now; }
		// The queue ends after its waits; each step runs once the one before it has.
		function steps(list) { var all = []; (function next() { var step = list.shift(); if (!step) { told(all); return; } answers = step[0]; uploadEntries(step[1], step[2]); setTimeout(function () { all.push(seen()); next(); }, 120); })(); }
		" . $code);
}

function test_explorer_upload_without_an_answer()
{
	$res = explorer_answers_told_upload("
		steps([
			[{ 'a.txt': 0 }, files('a.txt')],
			[{ 'a.txt': 504, 'b.txt': '<html>', 'c.txt': 0, 'd.txt': 0 }, files('a.txt', 'b.txt', 'ok.txt', 'c.txt', 'd.txt')],
			[{ 'a.txt': 413 }, files('a.txt')],
			[{ album: 0 }, files('album/a.txt', 'album/b.txt')],
			[{ 'a.txt': 0 }, files('a.txt'), { folderId: 6 }]
		]);");

	if ($res === null) {
		return;
	}

	list($one, $mixed, $refused, $folder, $elsewhere) = $res;

	pg_assert_same(array(array('perhaps: a.txt', 'warning', true, 'Refresh')), $one['toasts'], 'it may have arrived; no word that it failed');
	pg_assert_same(1, $one['reloads'], 'the folder is read again');
	pg_assert_same(array(), $one['undo'], 'nothing known to take back');
	pg_assert_same(array(array('1 done', 'success', false, ''), array('perhaps: a.txt, b.txt, c.txt +1', 'warning', true, 'Refresh')), $mixed['toasts'], 'one notice for all of them');
	pg_assert_same(array(array('a.txt: failed', 'danger', false, '')), $refused['toasts'], 'a request the web server refused did not arrive');
	pg_assert_same(0, $refused['reloads']);
	pg_assert_same(array(array('perhaps: album', 'warning', true, 'Refresh')), $folder['toasts'], 'a folder without an answer');
	pg_assert_same(1, $folder['reloads']);
	pg_assert_same(6, $elsewhere['opened'], 'the folder the file was sent to is opened');
}

function test_explorer_stock_dot_has_a_role_and_a_name()
{
	$res = explorer_answers_told_node(array('stockDotHtml'), "
		var L = { out_of_stock: 'Out of stock', out_of_stock_in_group: '{var:1} product(s) are out of stock' };
		function outOfStock(item) { return !item.fine; }
		function esc(text) { return String(text); }
		told([stockDotHtml({ kind: 'group', out_of_stock: 2 }), stockDotHtml({ kind: 'product' }), stockDotHtml({ fine: true })]);");

	if ($res === null) {
		return;
	}

	pg_assert_same('<span class="stock-dot" role="img" aria-label="2 product(s) are out of stock" title="2 product(s) are out of stock"></span>', $res[0]);
	pg_assert_same('<span class="stock-dot" role="img" aria-label="Out of stock" title="Out of stock"></span>', $res[1]);
	pg_assert_same('', $res[2]);
}

// A file whose answer was lost goes again under its own key, by itself and
// when the person sends it, so the server stores one file.
function test_explorer_upload_sent_again_is_the_same_upload()
{
	$res = explorer_answers_told_upload("
		var first;
		answers = { 'a.txt': [0, 0], 'b.txt': [502], 'c.txt': [{ status: 'error', code: 'still_running', message: 'wait' }, 0] };
		uploadEntries(files('a.txt', 'b.txt', 'c.txt'));
		setTimeout(function () {
			first = seen();
			uploadEntries(files('a.txt'));
			setTimeout(function () {
				uploadEntries(files('a.txt'));
				setTimeout(function () { told({ first: first, second: seen(), keys: keys }); }, 60);
			}, 60);
		}, 120);");

	if ($res === null) {
		return;
	}

	$a = $res['keys']['a.txt'];

	pg_assert_same(4, count($a), 'sent, again by itself, by hand, and once more after an answer');
	pg_assert_same(1, preg_match('/^[0-9a-f]{32}$/', (string) $a[0]), 'under a key');
	pg_assert_same(array($a[0], $a[0]), array($a[1], $a[2]), 'the same one until an answer comes');
	pg_assert_true($a[3] !== $a[0], 'a file sent on purpose after an answer is a new one');
	pg_assert_same(2, count(array_unique(array($res['keys']['b.txt'][0], $a[0]))), 'each file has its own');
	pg_assert_same(array(array('1 done', 'success', false, ''), array('perhaps: a.txt, c.txt', 'warning', true, 'Refresh')), $res['first']['toasts'], 'the second sending of b.txt was answered');
}

// A 503 with the upload's own answer says whether the file was stored.
function test_explorer_upload_answer_under_a_503()
{
	$res = explorer_answers_told_upload("
		steps([
			[{ 'a.txt': { under503: { status: 'error', message: 'a.txt was not saved.' } } }, files('a.txt')],
			[{ 'a.txt': { under503: { status: 'success', file: { id: 5, name: 'a.txt' } } } }, files('a.txt')],
			[{ 'a.txt': { under503: { status: 'error', code: 'database_unavailable', error: 'busy', message: 'busy' } } }, files('a.txt')]
		]);");

	if ($res === null) {
		return;
	}

	pg_assert_same(array(array('a.txt was not saved.', 'danger', false, '')), $res[0]['toasts'], 'refused, in its own words');
	pg_assert_same(array(array('1 done', 'success', false, '')), $res[1]['toasts'], 'stored');
	pg_assert_same(array(array('perhaps: a.txt', 'warning', true, 'Refresh')), $res[2]['toasts'], 'the busy answer knows nothing of the file');
}

function test_explorer_busy_server_is_told_as_busy()
{
	$res = explorer_answers_told_undo("
		var back = { undo: { type: 'bin', items: [] }, redo: null };
		answers = [503]; pushUndo(back); undoLast(); var busy = seen();
		told([busy, failedText({ status: 502 }), failedText(null)]);");

	if ($res === null) {
		return;
	}

	pg_assert_same(array(array('busy', false, '')), $res[0]['toasts'], 'a 503');
	pg_assert_same(1, $res[0]['undo'], 'the step waits');
	pg_assert_same(array('failed', 'failed'), array_slice($res, 1), 'any other failure');
}

// Undo of a delete is a restore, and says what the restore says.
function test_explorer_undo_of_a_delete_shows_the_restores_answer()
{
	$res = explorer_answers_told_undo("
		var bin = { undo: { type: 'restore', items: [{ kind: 'file', id: 5 }] }, redo: null };
		var group = { undo: { type: 'catalog_restore', items: [{ kind: 'group', id: 6 }] }, redo: null };
		answers = [{ status: 'success', message: '1 restored. It was put under Root.' }]; pushUndo(bin); undoLast(); var one = seen();
		answers = [{ status: 'success', count: 1, message: 'Shoes was put under Root.' }]; pushUndo(group); undoLast(); var two = seen();
		answers = [{ status: 'partial', message: 'b stays.' }]; pushUndo(bin); undoLast(); var three = seen();
		told([one.toasts, two.toasts, three.toasts]);");

	if ($res === null) {
		return;
	}

	pg_assert_same(array(array('1 restored. It was put under Root.', true, '')), $res[0]);
	pg_assert_same(array(array('Shoes was put under Root.', true, '')), $res[1], 'the Catalog Manager too');
	pg_assert_same(array(array('part undone b stays.', false, 'warning')), $res[2], 'a part is told as a part');
}

// Undo and Redo of a move name only what moved.
function test_explorer_undo_of_a_move_names_what_moved()
{
	$res = explorer_answers_told_undo("
		var items = [{ kind: 'file', id: 5, source_folder_id: 3 }, { kind: 'page', id: 5, source_folder_id: 3 }, { kind: 'file', id: 7, source_folder_id: 90, from_bin: true }];
		var all = [];
		answers = [{ status: 'partial', message: 'no', moved: 1, moved_items: [{ kind: 'page', id: 5 }] }];
		transferItemsTo(8, items, false);
		all.push([undoStack[0].undo.groups, undoStack[0].redo.groups, toasts]); seen();
		answers = [{ status: 'success', moved: 0, moved_items: [] }]; transferItemsTo(8, items, false); all.push(seen().undo);
		answers = [{ status: 'success', moved: 3 }]; transferItemsTo(8, items, false); all.push(undoStack[0].undo.groups.length);
		told(all);");

	if ($res === null) {
		return;
	}

	$page = array(array('kind' => 'page', 'id' => 5));

	pg_assert_same(array(array('target' => 3, 'items' => $page)), $res[0][0], 'the refused file and the one left in the bin are not named');
	pg_assert_same(array(array('target' => 8, 'items' => $page)), $res[0][1], 'nor by Redo');
	pg_assert_same(array(array('no', true, 'warning')), $res[0][2], 'a part moved is a warning');
	pg_assert_same(0, $res[1], 'nothing moved, nothing to undo');
	pg_assert_same(2, $res[2], 'an answer without the list names all');
}

// The catalogue's details panel says where a binned group's restore puts it.
function test_explorer_catalog_details_say_where_a_restore_goes()
{
	$res = explorer_answers_told_node(array('renderCatalogPreview', 'itemKey'), "
		var bin = true, state = { binEntries: { 'group:5': { origin_name: 'Shop <gone>' }, 'product:5': { origin_name: '' } } };
		var L = { bin_restores_to: 'Restores to' }, path = '/';
		var document = { getElementById: function () { return null; } };
		function esc(text) { return String(text).replace(/</g, '&lt;'); }
		function insideCatalogBin() { return bin; }
		function isVariantSet() { return false; } function itemTypeLabel() { return 't'; } function priceRangeLabel() { return ''; }
		function outOfStock() { return false; } function moneyLabel() { return '1'; } function currentSendTo() { return ''; } function loadCatalogPages() {}
		function html(kind) { var pane = { querySelectorAll: function () { return []; } }; renderCatalogPreview({ kind: kind, id: 5, name: 'n', counts: {}, edit_url: 'x' }, pane); return pane.innerHTML; }
		var all = [html('group'), html('product')]; bin = false; all.push(html('group')); told(all);");

	if ($res === null) {
		return;
	}

	pg_assert_contains('<span>Restores to</span><span>Shop &lt;gone></span>', $res[0]);
	pg_assert_false(strpos($res[1], 'Restores to'), 'a product keeps its groups');
	pg_assert_false(strpos($res[2], 'Restores to'), 'not outside the bin');
}

// The closing notice of an upload says once how many pictures the upload cap
// made smaller, to which edge and where the limit is; nothing when none was.
function test_explorer_upload_says_smaller_pictures()
{
	$told = explorer_answers_told_node(array('uploadShrunkText'), "
var L = { uploaded_shrunk: '{var:1} smaller, {var:2} px' };
told([
	uploadShrunkText([{ shrunk: true, shrunk_to: 2560 }, { shrunk: false, shrunk_to: 0 }, null, { shrunk: true, shrunk_to: 2560 }]),
	uploadShrunkText([{ shrunk: false, shrunk_to: 0 }, {}]),
	uploadShrunkText([])
]);");

	if ($told !== null) {
		pg_assert_same(array(' 2 smaller, 2560 px', '', ''), $told);
	}

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');

	pg_assert_same(2, substr_count($screen, 'var shrunkText = uploadShrunkText('), 'the queue and a file picked in the cloud');
	pg_assert_contains('Site Settings, Features, Image Optimization', $screen, 'where the limit is');
}
