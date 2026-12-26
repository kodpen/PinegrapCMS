<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a closed approval request (includes/workspace/approvals.php,
 * assets/js/workspace_approvals.js): its refusal says why it closed, with
 * names only for a reader of its channel, and its card shows nobody as still
 * waited for.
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

function test_workspace_approval_closed_refusal_says_why()
{
	$said = pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
define("WS_MESSAGE_MAX", 4000);
function e($text) { return addslashes((string) $text); }
function lang($text) { if (!is_array($text)) { return $text; } $out = $text["string"]; foreach (array_values((array) $text["vars"]) as $i => $var) { $out = str_replace("{var:" . ($i + 1) . "}", $var, $out); } return $out; }
function ws_people($ids) { $all = array(5 => "Ada", 6 => "Bo"); $out = array(); foreach ($ids as $id) { if (isset($all[$id])) { $out[$id] = array("name" => $all[$id]); } } return $out; }
function ws_person_name($id) { return ws_people(array($id))[(int) $id]["name"] ?? ""; }
function ws_row_ahead($kind, $id) { return array(array("approval_id" => 3, "who" => "user", "user_id" => 6, "name" => "", "decision" => "rejected", "decided_at" => 1)); }
function ws_channel($id) { return array("id" => (int) $id); }
function ws_can_read_channel($viewer, $channel) { return $viewer["id"] !== 9; }
require $pg_dir . "/includes/workspace/approvals.php";
$row = function ($outcome, $closed_at = 1, $closed_by = 0) { return array("id" => 3, "channel_id" => 2, "outcome" => $outcome, "closed_at" => $closed_at, "closed_by" => $closed_by, "created_by" => 5, "closes_at" => 1); };
$reader = array("id" => 5, "role" => 3); $stranger = array("id" => 9, "role" => 3);
echo json_encode(array(
	"rejected" => ws_approval_closed_error($row("rejected"), $reader),
	"rejected, a stranger" => ws_approval_closed_error($row("rejected"), $stranger),
	"rejected, an agent" => ws_approval_closed_error($row("rejected")),
	"withdrawn" => ws_approval_closed_error($row("withdrawn", 1, 6), $reader),
	"withdrawn, a stranger" => ws_approval_closed_error($row("withdrawn", 1, 6), $stranger),
	"past its deadline" => ws_approval_closed_error($row("open", 0), $reader),
	"the check" => ws_approval_decide_check($reader, $row("rejected"), "approve")["error"],
));');

	if ($said === null) {
		return;
	}

	foreach (array(
		'rejected'              => 'The approval request is closed. Bo rejected it.',
		'rejected, a stranger'  => 'The approval request is closed. It was rejected.',
		'rejected, an agent'    => 'The approval request is closed. It was rejected.',
		'withdrawn'             => 'The approval request is closed. Bo closed it.',
		'withdrawn, a stranger' => 'The approval request is closed. It was closed before it was decided.',
		'past its deadline'     => 'The approval request is closed. The deadline passed before it was decided.',
		'the check'             => 'The approval request is closed. Bo rejected it.',
	) as $name => $line) {
		pg_assert_same($line, $said[$name] ?? $said, $name);
	}
}

function test_workspace_approval_closed_card_waits_for_nobody()
{
	exec('node --version 2>&1', $version, $missing);

	if ($missing !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgapvclosed');
	file_put_contents($file, "'use strict';\nvar window = {};\nvar document = {};\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_approvals.js')
		. "\nvar said = function (open, decision) { return window.PGWsApprovals.personState({ open: open }, decision)[1]; };\n"
		. "console.log(JSON.stringify([said(true, 'pending'), said(true, 'approved'), said(false, 'pending'), said(false, 'approved'), said(false, 'rejected')]));\n");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);

	pg_assert_same(array('apv_pending', 'apv_has_approved', 'apv_unanswered', 'apv_has_approved', 'apv_has_rejected'), json_decode(implode("\n", $out), true), implode("\n", $out));
}
