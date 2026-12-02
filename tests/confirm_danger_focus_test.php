<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The button the panel's confirm (pgConfirm(), assets/js/backend.src.js)
 * focuses when shown: Cancel for the danger variant, so Return held on a
 * list's Delete closes the question and deletes nothing; the confirm
 * button for primary, warning and success. The two callers whose step can
 * be undone ask in the warning variant.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function confirm_danger_focus_js($file = 'backend.src.js')
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/' . $file);
}

function confirm_danger_focus_part($js, $start, $end)
{
	$at = strpos($js, $start);
	pg_assert_true($at !== false, $start . ' is there');

	return (string) substr($js, (int) $at, (int) strpos($js, $end, (int) $at) - (int) $at) . $end;
}

// The pure choice, run in node when it is there.
function test_confirm_danger_focus_choice_by_variant()
{
	$fn = confirm_danger_focus_part(confirm_danger_focus_js(), 'function pgConfirmFocusAction(', "\n}");
	$node = trim((string) @shell_exec('command -v node 2>/dev/null'));

	if ($node === '') {
		pg_assert_contains("'danger'", $fn);
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgconfirm');
	file_put_contents($file, $fn . "\nconsole.log(JSON.stringify(['danger', 'primary', 'warning', 'success', '', undefined, 'other'].map(pgConfirmFocusAction)));");
	$out = trim((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file)));
	unlink($file);

	pg_assert_same('["cancel","confirm","confirm","confirm","cancel","cancel","cancel"]', $out);
}

// pgConfirm() focuses the button the choice names, not always the confirm one.
function test_confirm_danger_focus_used_on_shown()
{
	$confirm = confirm_danger_focus_part(confirm_danger_focus_js(), '    window.pgConfirm = function', "\n    };");

	pg_assert_contains("'[data-pg-action=\"' + pgConfirmFocusAction(variant) + '\"]'", $confirm);
	pg_assert_false(strpos($confirm, "var btn = modalEl.querySelector('[data-pg-action=\"confirm\"]');") !== false, 'the confirm button is not focused whatever the variant');
}

// Steps that can be undone ask in the warning variant: a file quarantined by
// the security scan (Restore puts it back), a designer revision loaded onto
// the canvas (Ctrl+Z brings the previous tree back).
function test_confirm_danger_focus_undoable_callers_warn()
{
	$scan = confirm_danger_focus_part(confirm_danger_focus_js(), "var sentence = button.getAttribute('data-pg-scan-confirm')", '.then(');
	pg_assert_contains("variant: 'warning'", $scan);

	$revision = confirm_danger_focus_part(confirm_danger_focus_js('style_designer.src.js'), "title: _sdT('Load revision #{var}?', no)", '.then(');
	pg_assert_contains("variant: 'warning'", $revision);
}
