<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The problem report's question at the installation
 * (includes/fn/install_problem_report.php): what the Summary step draws, what
 * a posted form answers, how a stopped installation keeps the answer, and the
 * last step that writes it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_problem_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_owed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/software_languages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/install/frame.php');
require_once(PG_FUNCTIONS_DIR . '/includes/install/summary.php');

function test_install_problem_report_opens_ticked_and_anonymous()
{
	$first = pg_install_problem_report_open('', '', '', null);
	pg_assert_same(1, $first, 'nobody answered yet: ticked, Anonymous');

	$html = pg_install_problem_report_html($first, true);
	pg_assert_contains('checked="checked" id="problem_report_on"', $html, 'the switch is ticked');
	pg_assert_contains('id="problem_report_identity_1" name="problem_report_identity" checked="checked"', $html, 'on Anonymous');
	pg_assert_contains('id="pg_problem_report_row"', $html, 'the screen hides it for a backup');
	pg_assert_contains('90 days', $html, 'the consent words');
	pg_assert_false(strpos($html, 'Off until you switch it on') !== false, 'nothing says it is off');

	pg_assert_same('', pg_install_problem_report_html(1, false), 'hosted and demo mode: not drawn');

	$summary = pg_install_ui_summary_step('<i id="reinstall"></i>', '', $html);
	pg_assert_true(strpos($summary, 'problem_report_on') < strpos($summary, 'id="reinstall"'), 'inside the Summary step');
	pg_assert_true(strpos(pg_install_ui_summary_step('', ''), 'problem_report') === false, 'and nothing without it');
}

function test_install_problem_report_keeps_what_the_person_chose()
{
	pg_assert_same(0, pg_install_problem_report_open('1', '', '1', null), 'a refused step comes back unticked');
	pg_assert_same(2, pg_install_problem_report_open('1', '1', '2', null), 'With domain');
	pg_assert_same(0, pg_install_problem_report_open('1', '', '2', array('problem_report' => 1)), 'the form comes before what the stopped run kept');
	pg_assert_same(0, pg_install_problem_report_open('', '', '', array('problem_report' => 0)), 'a stopped installation opened again: unticked');
	pg_assert_same(2, pg_install_problem_report_open('', '', '', array('problem_report' => 2)), 'With domain');
	pg_assert_same(1, pg_install_problem_report_open('', '', '', array('id' => 'x')), 'a state that was not asked: as at the start');
}

function test_install_problem_report_answer_of_a_form()
{
	pg_assert_same(array('problem_report' => 1), pg_install_problem_report_answer('1', '1', '1', true));
	pg_assert_same(array('problem_report' => 2), pg_install_problem_report_answer('1', '1', '2', true));
	pg_assert_same(array('problem_report' => 0), pg_install_problem_report_answer('1', '', '2', true), 'unticked');
	pg_assert_same(array(), pg_install_problem_report_answer('', '1', '2', true), 'a form that did not ask answers nothing');
	pg_assert_same(array(), pg_install_problem_report_answer('1', '1', '1', false), 'hosted and demo mode');
	pg_assert_same(array(), pg_install_problem_report_answer(array('1'), '1', '1', true), 'an array is no answer');
}

function test_install_problem_report_is_owed_only_when_ticked()
{
	$owed = pg_install_owed_new('en', array(), 1, true, null, 1000);
	pg_assert_false(in_array('problem_report', pg_install_owed_pending($owed), true), 'nobody was asked');

	foreach (array(0 => false, 1 => true, 2 => true) as $mode => $pending) {
		$owed['answers'] = array('purpose' => '', 'design_later' => false, 'problem_report' => $mode);
		pg_assert_same($pending, in_array('problem_report', pg_install_owed_pending($owed), true), 'mode ' . $mode);
	}

	$owed['done'] = array('problem_report');
	pg_assert_false(in_array('problem_report', pg_install_owed_pending($owed), true), 'once');

	$backup = pg_install_owed_new('', array(), 1, true, null, 1000);
	$backup['answers'] = array('problem_report' => 1);
	pg_assert_false(in_array('problem_report', pg_install_owed_pending($backup), true), 'a restored backup keeps its own setting');
}

// The step as another door runs it: the settings text and the installation id.
function test_install_problem_report_step_writes_the_choice()
{
	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$hosted = !empty($hosted);
$written = array();
function lang($text) { return is_array($text) ? str_replace('{var:1}', $text['vars'][0], $text['string']) : $text; }
function pg_hosted() { global $hosted; return $hosted; }
function pg_schema_has($table) { return true; }
function pg_config_text_save($name, $value) { global $written; $written[$name] = $value; return true; }
require $pg_dir . '/includes/fn/problem_report_send.php';
require $pg_dir . '/includes/fn/install_owed.php';
$owed = pg_install_owed_new('en', array(), 1, true, null);
$owed['answers'] = array('problem_report' => $mode);
$saved = array();
require $pg_dir . '/includes/fn/install_problem_report.php';
$line = pg_install_problem_report_write($owed['answers']['problem_report'], function ($mode) use (&$saved) { $saved[] = $mode; });
echo json_encode(array('written' => $written, 'saved' => $saved, 'line' => $line));
PHP;

	foreach (array(1 => 'Anonymous', 2 => 'With domain') as $mode => $name) {
		$result = pg_test_php_run('$mode = ' . $mode . ";\n" . $script);

		if ($result === null) {
			return;
		}

		pg_assert_same(array('problem_report' => (string) $mode), $result['written'], $name);
		pg_assert_same(array($mode), $result['saved'], 'and the installation id is made for it');
		pg_assert_contains($name, implode(' ', $result['line']));
	}

	$result = pg_test_php_run("\$mode = 1; \$hosted = true;\n" . $script);
	pg_assert_same(array(array(), array(), array()), array($result['written'], $result['saved'], $result['line']), 'hosted and demo mode: nothing');
}

// The installer's own calls: the question of the Summary step, the answer in the owed
// steps, and the answer beside the run while it has not come that far.
function test_install_problem_report_is_wired_into_the_installer()
{
	$installer = (string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_contains('pg_install_ui_run(), $output_problem_report)', $installer);
	pg_assert_contains('$install_restore = array_merge($install_restore, $install_problem_report);', $installer);
	pg_assert_contains('$("#pg_problem_report_row").toggleClass("d-none", !starter);', $installer);
}
