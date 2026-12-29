<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an approval request made in a channel whose link could not be
 * e-mailed: the form names the people no link went to, and the card says
 * "Could not be sent" instead of "link sent" (assets/js/workspace_approvals.js,
 * includes/workspace/approval_guests.php, includes/workspace/actions.php).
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

// Sends the channel's form with $answer as the server's and returns the toasts.
function workspace_approval_unsent_toasts($answer)
{
	exec('node --version 2>&1', $version, $missing);

	if ($missing !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgapvunsent');
	file_put_contents($file, "'use strict';\nvar window = {}, clicks = {}, toasts = [], steps = [];\n" . <<<'JS'
function make(label) {
	var node = {
		label: label || '', value: '', children: [], style: {}, dataset: {},
		classList: { add: function () {}, remove: function () {}, toggle: function () {} },
		appendChild: function (child) { node.children.push(child); return child; },
		setAttribute: function () {}, insertBefore: function (child) { return child; }, focus: function () {},
		addEventListener: function (type, fn) { if (type === 'click') { clicks[node.label] = fn; } },
		querySelector: function () { return make(); }, querySelectorAll: function () { return []; }
	};
	return node;
}
var document = { createTextNode: make, createElement: make };
var ids = 0;
var h = {
	t: function (key, value) { return key + (value ? '(' + value + ')' : ''); },
	el: function (tag, cls, text) { return make(text); }, icon: function () { return make(); },
	button: function (cls, text) { return make(text); }, clear: function (node) { return node; },
	offcanvas: function () { return make(); }, showOffcanvas: function () {}, hideOffcanvas: function () { steps.push('closed'); },
	formRow: function () { return make(); }, dateField: function () {}, nextId: function (start) { return start + (++ids); },
	richField: function () { return null; }, peoplePicker: function () { var node = make(); node.value = function () { return [5]; }; return node; },
	cfg: { today: '2026-12-28', approvals: { guests: 0 } }, touchScreen: function () { return true; }, fail: function (error) { toasts.push(['fail', String(error)]); },
	toast: function (text, tone) { toasts.push([text, tone || '']); },
	api: function () { return Promise.resolve(answer); }
};
JS
		. "\nvar answer = " . json_encode($answer) . ";\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_approvals.js')
		. <<<'JS'

window.PGWsApprovals.form({ channel: { id: 1, members: [] }, sync: function () { steps.push('drawn'); } }, h, null, null);
var send = clicks.apv_send || clicks[Object.keys(clicks).filter(function (key) { return /send/.test(key); })[0]];
send();
setTimeout(function () { console.log(JSON.stringify({ toasts: toasts, steps: steps })); }, 5);
JS
	);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);
	$said = json_decode(implode("\n", $out), true);

	return ($said === null) ? implode("\n", $out) : $said;
}

function test_workspace_approval_unsent_the_channel_form_names_them()
{
	$said = workspace_approval_unsent_toasts(array('message_id' => 2, 'approval_id' => 1, 'unsent' => 'Mira Holt'));

	if ($said === null) {
		return;
	}

	pg_assert_same(array('toasts' => array(array('tap_unsent(Mira Holt)', 'warning')), 'steps' => array('closed', 'drawn')), $said, 'the request stands, and who got no link is said');
	pg_assert_same(array('toasts' => array(), 'steps' => array('closed', 'drawn')), workspace_approval_unsent_toasts(array('message_id' => 2, 'approval_id' => 1, 'unsent' => '')), 'every link went: nothing more is said');
}

function test_workspace_approval_unsent_the_channel_action_answers_them()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$start = (int) strpos($source, "case 'ws_approval_create':");
	$case = substr($source, $start, (int) strpos($source, "case 'ws_task_approval_create':") - $start);

	pg_assert_contains("'unsent' => implode(', ', \$result['unsent'])", $case);
}

// The row said "link sent …, valid until …" for a link that never went.
function test_workspace_approval_unsent_the_card_does_not_say_it_went()
{
	foreach (array(false, true) as $goes) {
		$said = pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
class db { public static $con = null; }
$log = array();
function e($text) { return (string) $text; }
function lang($text) { return is_array($text) ? $text["string"] : $text; }
function db($sql) { $GLOBALS["log"][] = strpos($sql, "INSERT") === 0 ? "insert" : (strpos($sql, "expires_at = 0") !== false ? "failed" : "other"); }
function log_activity($text) { $GLOBALS["log"][] = $text; }
function pg_short_link_new_token() { return "abcdefghij"; }
function pg_privacy_shown_address($address, $as) { return $address; }
' . preg_replace('/mysqli_insert_id\(db::\$con\)/', '9', (string) implode("\n", array_map(function ($name) {
			preg_match('/^function ' . $name . '\(.*?^\}/ms', file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/approval_guests.php'), $code);

			return $code[0] ?? '';
		}, array('ws_approval_guest_add', 'ws_approval_guest_mail_failed')))) . '
function ws_approval_guest_expiry($now, $closes) { return $now + 100; }
function ws_approval_guest_url($token) { return $token; }
function ws_approval_guest_mail() { return ' . var_export($goes, true) . '; }
$added = ws_approval_guest_add(array("id" => 1), array("id" => 3, "closes_at" => 0, "title" => "Plan"), array("name" => "Mira", "email" => "m@example.com"));
echo json_encode(array($added["ok"], $added["sent"], $log));');

		if ($said === null) {
			return;
		}

		pg_assert_same($goes
			? array(true, true, array('insert', 'a workspace approval link was sent to {var:1} ({var:2}): {var:3}'))
			: array(true, false, array('insert', 'failed', 'a workspace approval link could not be sent to {var:1} ({var:2}): {var:3}')), $said, $goes ? 'it went' : 'it did not go');
	}
}
