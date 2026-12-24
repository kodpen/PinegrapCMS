<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The installer's frame (includes/install/): the top bar's version and
 * language menu, the step line and its phone line, the language tiles in
 * order, the server checks as one green line or the failing ones open, the
 * way to a backup, the fields with their fault lines and the foot.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/install/frame.php';
require_once PG_FUNCTIONS_DIR . '/includes/install/language.php';

function installer_frame_language_args($overrides)
{
	return array_merge(array(
		'languages' => array('en' => 'English', 'tr' => 'Türkçe', 'de' => 'Deutsch'),
		'chosen' => 'tr',
		'checks' => array(array('label' => 'PHP', 'value' => '8.3', 'state' => 'ok')),
		'has_new_site' => true,
		'restore_open' => false,
		'hidden' => '<input type="hidden" id="default_software_language" name="default_software_language" value="tr">',
		'country' => '<div id="pg_country_row"></div>',
		'sources' => '<div class="pg-install-sources"></div>',
	), $overrides);
}

function test_installer_frame_top_bar()
{
	$top = pg_install_ui_top('2026.11.0', array('en' => 'English', 'tr' => 'Türkçe'), 'tr', true);

	pg_assert_contains(h(lang('Version')) . ' 2026.11.0', $top, 'the version on the right');
	pg_assert_contains('<span id="pg_install_language_name">Türkçe</span>', $top, 'the chosen language names the menu');
	pg_assert_contains('data-pg-install-language="tr" aria-current="true"', $top, 'the chosen one is marked in the menu');
	pg_assert_contains('data-pg-install-language="en">', $top, 'every language is in the menu');
	pg_assert_true(strpos(pg_install_ui_top('2026.11.0', array('en' => 'English', 'tr' => 'Türkçe'), 'tr', false), 'data-pg-install-language') === false, 'no menu when the language is not asked');
	pg_assert_true(strpos(pg_install_ui_top('2026.11.0', array('en' => 'English'), 'en', true), 'data-pg-install-language') === false, 'no menu with one language');
}

function test_installer_frame_step_line()
{
	$rail = pg_install_ui_stepper();

	pg_assert_contains('<ol class="stepper pg-steps pg-install-stepper" id="pg_rail">', $rail, 'the Step line pattern');
	pg_assert_contains('<div class="pg-install-phone-line" id="pg_step_line">' . h(pg_install_ui_step_text(1, 5, lang('Language'))) . '</div>', $rail, 'the phone line');
	pg_assert_contains('id="pg_progress_bar"', $rail, 'over a bar');
	pg_assert_same(lang('Step') . ' ' . str_replace(array('{var:1}', '{var:2}'), array('2', '4'), lang('{var:1} of {var:2}')) . ': ' . lang('Database'), pg_install_ui_step_text(2, 4, lang('Database')), 'Step 2 of 4: Database');
}

function test_installer_frame_language_order()
{
	pg_assert_same(array('tr', 'en', 'de'), array_keys(pg_install_ui_language_order(array('en' => 'English', 'tr' => 'Türkçe', 'de' => 'Deutsch'), 'tr')), 'the chosen one first');
	pg_assert_same(array('en', 'tr'), array_keys(pg_install_ui_language_order(array('en' => 'English', 'tr' => 'Türkçe'), 'xx')), 'an unknown one leaves the order');
}

function test_installer_frame_language_tiles()
{
	$step = pg_install_ui_language_step(installer_frame_language_args(array()));

	pg_assert_true(strpos($step, 'value="tr" id="pg_language_tr" checked') < strpos($step, 'value="en" id="pg_language_en"'), 'the chosen tile first and checked');
	pg_assert_contains('<div class="pg-start pg-start-choice">', $step, 'the Choice cards pattern');
	pg_assert_contains('id="default_software_language_error" hidden', $step, 'the language\'s fault line');
	pg_assert_contains('id="default_software_language_error" hidden></div><div id="pg_country_row"></div>', $step, 'the country under the language');
	pg_assert_contains('id="pg_restore_way"', $step, 'the way to a backup');
	pg_assert_contains('class="pg-install-restore d-none"', $step, 'folded on a new site');
	pg_assert_contains('aria-expanded="false"', $step, 'its button says so');
	pg_assert_contains('<span>' . h(lang('Restore a backup instead')) . '</span>', $step, 'and is named for it');

	$open = pg_install_ui_language_step(installer_frame_language_args(array('restore_open' => true)));

	pg_assert_contains('class="pg-install-restore"', $open, 'open when a backup is chosen');
	pg_assert_contains('<span>' . h(lang('Install a new site instead')) . '</span>', $open, 'its button leads back');

	$no_new_site = pg_install_ui_language_step(installer_frame_language_args(array('has_new_site' => false, 'restore_open' => true)));

	pg_assert_true(strpos($no_new_site, 'id="pg_restore_toggle"') === false, 'no button when there is no new site to install');
}

function test_installer_frame_server_checks()
{
	$ready = pg_install_ui_checks(array(array('label' => 'PHP', 'value' => '8.3', 'state' => 'ok'), array('label' => 'mysqli', 'value' => '', 'state' => 'ok')));

	pg_assert_contains('<details class="pg-install-checks pg-install-checks-ready">', $ready, 'all passing: one folded line');
	pg_assert_contains(h(lang('This server is ready')), $ready, 'that says the server is ready');

	$checks = array(
		array('label' => 'PHP', 'value' => '8.3', 'state' => 'ok'),
		array('label' => 'zip', 'value' => '', 'state' => 'error', 'detail' => 'Ask your host to turn on the zip extension.'),
		array('label' => 'Memory', 'value' => '64M', 'state' => 'warning'),
	);

	pg_assert_same(array('zip', 'Memory'), array_map(function ($check) { return $check['label']; }, pg_install_ui_failing_checks($checks)), 'the failing checks in order');

	$failing = pg_install_ui_checks($checks);

	pg_assert_true(strpos($failing, 'pg-install-checks-ready') === false, 'not the green line');
	pg_assert_contains(h(lang(array('string' => 'The server needs attention: {var:1}', 'vars' => 2))), $failing, 'the count of failing checks');
	pg_assert_true(strpos($failing, 'Ask your host to turn on the zip extension.') < strpos($failing, '<details>'), 'what to do stands open before the folded list');
}

function test_installer_frame_field_and_foot()
{
	$field = pg_install_ui_field('Name', '<input id="x" class="pg-input">', 'x', 'A line of help.');

	pg_assert_contains('<label class="pg-field-label" for="x">Name</label>', $field, 'a label for the field');
	pg_assert_contains('<div class="pg-field-help" id="x_help">A line of help.</div>', $field, 'its help');
	pg_assert_contains('<div class="pg-field-help pg-field-error" id="x_error" hidden></div>', $field, 'its fault line');

	$password = pg_install_ui_password('<input type="password" id="p">');

	pg_assert_contains('data-pg-reveal aria-pressed="false"', $password, 'show/hide');

	$foot = pg_install_ui_foot(true, true);

	pg_assert_true(strpos($foot, 'pg-button pg-button-quiet pg-previous') < strpos($foot, 'pg-button pg-button-fill pg-install-next'), 'Back quiet on the left, Continue filled on the right');
	pg_assert_true(strpos(pg_install_ui_foot(false, true), 'pg-previous') === false, 'no Back on the first step');
}
