<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A save refused from a settings drawer, in the settings dialog and on a
 * settings page: the drawer stays with what was chosen and says why inside
 * it. Which sentences the drawer still has to say is decided by
 * pgSettingsUnsaid() (backend.src.js), run under Node and skipped where Node
 * cannot run; the page's own save goes to settings_pane.php, which returns
 * only to a page of the saved category (pg_settings_page_of()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_SETTINGS_ENTRY')) {
	define('PG_SETTINGS_ENTRY', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/drawer.php');

function settings_drawer_refused_save_test_js($file = 'backend.src.js')
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $file);
}

// The part of the panel script between two marks.
function settings_drawer_refused_save_test_part($from, $to)
{
	$js = settings_drawer_refused_save_test_js();
	$at = strpos($js, $from);

	pg_assert_true($at !== false, $from . ' found');

	$end = strpos($js, $to, (int) $at);

	pg_assert_true($end !== false, $to . ' found');

	return substr($js, (int) $at, (int) $end - (int) $at);
}

function test_settings_drawer_refused_save_unsaid_sentences()
{
	if (!preg_match('/^window\.pgSettingsUnsaid = function \(errors, fields, seen\) \{.*?^\};$/ms', settings_drawer_refused_save_test_js(), $m)) {
		pg_assert_true(false, 'pgSettingsUnsaid() found');
		return;
	}

	$out = array();
	$code = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $code);
	}

	if ($code !== 0) {
		return;
	}

	$both = array('The host is empty.', 'Nothing was saved.');
	$cases = array(
		array($both, array('host' => 'The host is empty.'), array('host')),
		array($both, array('host' => 'The host is empty.'), array()),
		array(array('The host is empty.'), array('host' => 'The host is empty.'), array('host')),
		array(array('Twice.', 'Twice.', ''), new stdClass(), array()),
		array(null, null, null),
	);
	$file = tempnam(sys_get_temp_dir(), 'pgsaid');

	file_put_contents($file, 'var window = {};' . "\n" . $m[0] . "\n"
		. 'console.log(JSON.stringify(' . json_encode($cases) . '.map(function (c) { return window.pgSettingsUnsaid(c[0], c[1], c[2]); })));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
	pg_assert_same(array(
		array('Nothing was saved.'),
		$both,
		array(),
		array('Twice.'),
		array(),
	), json_decode(implode("\n", $out), true), 'what a field in view says is not said twice');
}

function test_settings_drawer_refused_save_page_goes_back_to_its_own()
{
	pg_assert_same(pg_settings_url('security'), pg_settings_page_of('security', 'security'), 'the category\'s page');
	pg_assert_same('', pg_settings_page_of('security', 'email'), 'another category\'s page is not gone to');
	pg_assert_same('', pg_settings_page_of('https://example.com', 'security'), 'an address is not gone to');
	pg_assert_same('', pg_settings_page_of(array('security'), 'security'), 'a list is not a key');
	pg_assert_same('', pg_settings_page_of(null, 'security'), 'the dialog\'s own save names none');

	foreach (pg_settings_moved_categories() as $key => $home) {
		pg_assert_same(pg_settings_url($key), pg_settings_page_of($key, $home[0]), $key . ' keeps its page');
	}
}

function test_settings_drawer_refused_save_in_the_dialog()
{
	$send = settings_drawer_refused_save_test_part('    function send(button) {', '    function spot(button) {');

	pg_assert_same(3, substr_count($send, '                sayInside(') + substr_count($send, '            sayInside(complaint(xhr));'), 'a refusal, an error answer and no answer are said in the drawer');
	pg_assert_contains("sayInside('');", settings_drawer_refused_save_test_part('    function save(button) {', '    function sendSignedIn(button) {'), 'the next try clears it');
	pg_assert_contains('save(button); }, sayInside)', settings_drawer_refused_save_test_part('    function sendSignedIn(button) {', '    function drawnFields(answer) {'), 'a send held back says why in the drawer');
}

function test_settings_drawer_refused_save_box_is_announced()
{
	pg_assert_contains('role="alert"', settings_drawer_refused_save_test_part('window.pgSettingsAlert = function', "\n};"), 'read out');

	$says = settings_drawer_refused_save_test_part('window.pgSettingsDrawerSays = function', "\n};");

	pg_assert_contains("'.pg-sm-drawer-body, .drawer-body'", $says, 'the dialog\'s drawer and the page\'s');
	pg_assert_contains('body.scrollTop = 0;', $says, 'brought into view');
	pg_assert_contains("children('[data-pg-drawer-refusal]').remove();", $says, 'the last one goes');
}

function test_settings_drawer_refused_save_on_the_page()
{
	$page = settings_drawer_refused_save_test_part(" * A settings page's save from an open drawer.", '}());');

	pg_assert_contains('if (!drawer) {', $page, 'without an open drawer the browser posts the form');
	pg_assert_contains("hasAttribute('formaction')", $page, 'a button with an address of its own is left alone');
	pg_assert_contains('values: null,', $page, 'what was typed is not written over');
	pg_assert_contains('keeper.refused(form);', $page, 'a refused form is still unsaved work');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/screen.php');

	pg_assert_contains('data-pgsave="settings_pane.php?', $screen);
	pg_assert_contains("'errors' => \$pg_settings_sentences,", $screen);

	$keeper = settings_drawer_refused_save_test_js('pg_form_keeper.js');

	pg_assert_contains('refused: function (form) {', $keeper);
	pg_assert_contains('leaving: function (form) {', $keeper);

	// A page's save answers where to go before the dialog's own answers.
	$pane = (string) file_get_contents(PG_FUNCTIONS_DIR . '/settings_pane.php');
	$go = strpos($pane, "'go'     =>");

	pg_assert_true($go !== false && $go < strpos($pane, "'relocalize' => true"), 'the page is answered first');
	pg_assert_true($go > strpos($pane, "'status' => 'invalid'"), 'and only for a save that was stored');
}
