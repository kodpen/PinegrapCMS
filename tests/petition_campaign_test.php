<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One petition from its first signature to the hand-over: the answer of a
 * lone check box ("Send me news") on its way to the contact, who gets the
 * mail that asks to confirm a subscription, the bar to the goal, signatures
 * collected on paper, the late signer and the end of the entries.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_finish.php');

function _petition_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

// A designed check box posts a list even when it is the field's only one.
function test_petition_a_lone_box_is_one_answer()
{
	pg_assert_same('1', pg_cf_lone_box_value(array('1'), 1), 'the ticked box');
	pg_assert_same('on', pg_cf_lone_box_value(array('on'), 0), 'a box without a value has no stored option');
	pg_assert_same('1', pg_cf_lone_box_value('1', 1), 'the classic form posts it plain');
	pg_assert_same('', pg_cf_lone_box_value('', 1), 'unticked');
	pg_assert_same(array('Red'), pg_cf_lone_box_value(array('Red'), 3), 'one ticked of a group stays a list');
	pg_assert_same(array('1', '1'), pg_cf_lone_box_value(array('1', '1'), 1), 'two values are no lone box');
	pg_assert_same(array(array('1')), pg_cf_lone_box_value(array(array('1')), 1), 'a nested list is left to the checks');
}

function test_petition_a_ticked_box_is_a_yes_whatever_its_value()
{
	$box = array('type' => 'check box', 'contact_field' => 'opt_in');

	pg_assert_same('1', pg_cf_opt_in_answer($box, 'Yes'), 'a box whose value is a word');
	pg_assert_same('1', pg_cf_opt_in_answer(array('contact_field' => 'opt_in_sms') + $box, 'on'), 'the SMS question');
	pg_assert_same('0', pg_cf_opt_in_answer($box, '0'), 'a box that says no when it is ticked');
	pg_assert_same('', pg_cf_opt_in_answer($box, ''), 'unticked');
	pg_assert_same('Yes', pg_cf_opt_in_answer(array('type' => 'check box', 'contact_field' => 'title'), 'Yes'), 'another column takes the value');
	pg_assert_same('2', pg_cf_opt_in_answer(array('type' => 'pick list', 'contact_field' => 'opt_in'), '2'), 'a list answers by its value');
}

function test_petition_the_box_reaches_the_contact()
{
	$source = _petition_test_source('custom_form.php');
	$lone = strpos($source, 'pg_cf_lone_box_value(');
	$stored = strpos($source, '// if this field has multiple values (i.e. check box group or pick list)');

	pg_assert_true(($lone !== false) && ($stored !== false) && ($lone < $stored), 'read as one answer before the answers are stored');
	pg_assert_contains("\$sql_update_contact .= \$field['contact_field'] . \" = '\" . escape(\$contact_answer) . \"', \";", $source, 'the contact takes the answer');
	pg_assert_contains('$contact_sms_opt_in = $contact_answer;', $source, 'and so does the SMS question');

	$answers = pg_form_finish_answers(
		array(array('id' => '4', 'type' => 'check box', 'multiple' => '1', 'contact_field' => 'opt_in', 'office_use_only' => '0')),
		array(array('form_field_id' => '4', 'data' => 'Yes', 'file_id' => '0')), array(), array(4 => 1), false, true);
	pg_assert_same('1', $answers['columns']['opt_in'], 'a form finished later reads the box the same way');
	pg_assert_same('0', $answers['columns']['opt_in_unasked'] ?? null, 'and it was asked');
}

function test_petition_who_said_no_to_news_is_not_asked_by_mail()
{
	pg_assert_true(pg_fs_ask_by_mail(true, false, false), 'the form asked nothing: the link is the question');
	pg_assert_true(pg_fs_ask_by_mail(true, true, true), 'asked, and said yes');
	pg_assert_false(pg_fs_ask_by_mail(true, true, false), 'asked, and said no');
	pg_assert_false(pg_fs_ask_by_mail(false, true, true), 'no group is held');

	$source = _petition_test_source('includes/fn/form_gives.php');
	$ask = strpos($source, 'if (pg_fs_ask_by_mail($form_contact_group_asks, $contact_opt_in_asked,');
	$send = strpos($source, 'pg_fs_hold_submission($form_id, $contact_id, $form_contact_group_id);');
	pg_assert_true(($ask !== false) && ($send !== false) && ($ask < $send), 'asked before the mail is made');
}

// The count prints with the page language's thousands separator; a bar reads
// "6.317" as six.
function test_petition_the_bar_reads_the_count_as_a_number()
{
	$draw = function ($shown, $attrs, $tag = 'progress') {
		$scope = pg_sw_finish_open(array('sid' => 41, 'kind' => 'form_list_view', 'email' => false));

		try {
			$list = array();
			foreach ($attrs as $name => $value) {
				$list[] = array('name' => $name, 'value' => $value);
			}

			$html = trim(_render_tree_node(array('type' => 'semantic', 'props' => array('tag' => $tag, 'cssClass' => 'el', '_attrs' => $list), 'children' => array()), 0, 0));

			return pg_sw_finish_widget_html(_pg_sw_fill_tokens($html, array('__result_count' => $shown, 'amount' => $shown)), $scope);
		} finally {
			pg_sw_finish_close();
		}
	};

	foreach (array('6.317', '6,317', "6\u{00A0}317", "6\u{202F}317", "6'317", '6’317', '6317') as $shown) {
		pg_assert_contains('value="6317"', $draw($shown, array('max' => '5000', 'value' => '{{__result_count}}')), 'shown as ' . $shown);
	}

	pg_assert_contains('value="1234567"', $draw('1.234.567', array('value' => '{{__result_count}}')), 'over a million');
	pg_assert_contains('value="0"', $draw('0', array('value' => '{{__result_count}}')), 'nobody yet');
	pg_assert_contains('aria-valuenow="6317"', $draw('6.317', array('aria-valuenow' => '{{__result_count}}'), 'div'), 'a bar drawn by hand');
	pg_assert_contains('aria-label="6.317 signatures"', $draw('6.317', array('aria-label' => '{{__result_count}} signatures')), 'words keep the page\'s figure');
	pg_assert_contains('value="6.317"', $draw('6.317', array('value' => '{{amount}}')), 'a record\'s own value stays as stored: it may be a fraction');
}

// A sheet typed from paper holds what the form shows, not what it stores.
function test_petition_paper_signatures_name_the_options_as_shown()
{
	$read = function ($cell, $field) {
		return pg_submitted_form_import_values($cell, $field + array('multiple' => 0, 'kind' => ''))['values'];
	};
	$news = array('type' => 'check box', 'options' => array('1'), 'labels' => array('1' => 'Send me news, please'));

	pg_assert_same(array('1'), $read('Send me news, please', $news), 'the label, its comma too');
	pg_assert_same(array('1'), $read(' send me NEWS, please ', $news), 'in another case');
	pg_assert_same(array('1'), $read('1', $news), 'the stored value');
	pg_assert_same(array('1'), $read('yes', $news), 'a yes to the only box');
	pg_assert_same(array('1'), $read('Evet', $news), 'in any language of the panel');
	pg_assert_same(array('1'), $read('x', $news), 'a cross in the column');
	pg_assert_same(array(''), $read('no', $news), 'a no leaves the box empty');
	pg_assert_same(array(''), $read('Nein', $news), 'in German too');
	pg_assert_same(array(''), $read('', $news), 'an empty cell');
	pg_assert_same(array('maybe later'), $read('maybe later', $news), 'words that are no answer stay as written');

	$town = array('type' => 'pick list', 'options' => array('ist', 'izm'), 'labels' => array('ist' => 'İstanbul', 'izm' => 'İzmir'));
	pg_assert_same(array('ist'), $read('Istanbul', $town), 'without the accents');
	pg_assert_same(array('izm'), $read('IZM', $town), 'the value in another case');
	pg_assert_same(array('yes'), $read('yes', $town), 'yes is no town');

	$group = array('type' => 'check box', 'options' => array('a', 'b', 'c'), 'labels' => array('a' => 'By post', 'b' => 'By e-mail', 'c' => 'by post'));
	pg_assert_same(array('a', 'b'), $read('By post, By e-mail', $group), 'just so comes before another case');
	pg_assert_same(array('BY POST'), $read('BY POST', $group), 'a label two options have names neither');
	pg_assert_same(array('no'), $read('no', $group), 'a no to a group is no option');

	pg_assert_same(array('2'), $read('B', array('type' => 'radio button', 'labels' => array('1' => 'A', '2' => 'B'))), 'a radio button');
	pg_assert_same(array('yes'), $read('yes', array('type' => 'text box')), 'a text box keeps its text');
}

function test_petition_an_option_the_form_does_not_have_is_named()
{
	$news = array('type' => 'check box', 'kind' => '', 'options' => array('1', 'old'), 'labels' => array('1' => 'News'));

	pg_assert_same('maybe', pg_submitted_form_import_unlisted(array('maybe'), $news), 'named');
	pg_assert_same('', pg_submitted_form_import_unlisted(array('1', 'old', ''), $news), 'an option, one it had before, nothing');
	pg_assert_same('', pg_submitted_form_import_unlisted(array('on'), array('type' => 'check box', 'kind' => '', 'options' => array(), 'labels' => array())), 'a box that stores no option');
	pg_assert_same('', pg_submitted_form_import_unlisted(array('AB12'), array('kind' => 'reference') + $news), 'a code was looked up');

	$other = array('type' => 'radio button', 'kind' => '', 'options' => array(), 'labels' => array('a' => 'A', 'Other' => 'Other'), 'rules' => json_encode(array('other' => array('label' => 'Other', 'value' => 'Other'))));
	if (pg_cf_other_text($other, 'Other: a tree') !== null) {
		pg_assert_same('', pg_submitted_form_import_unlisted(array('Other: a tree'), $other), 'an answer of "Other"');
	}

	$source = _petition_test_source('import_submitted_forms.php');
	pg_assert_contains("'labels' => \$field['labels']", $source, 'the import hands the labels on');
	pg_assert_contains('pg_submitted_form_import_unlisted($read[\'values\'], $field)', $source, 'and names the line');
	pg_assert_same(3, substr_count(_petition_test_source('includes/fn/record_import.php'), "\$fields[\$id]['labels'] = "), 'a correction reads the same words, in its preview (a field and the one that names the record) and its write');
}

function test_petition_a_late_signer_reads_why_and_goes_back_to_the_page()
{
	$late = pg_cf_late_refusal_html('/de/petition?a=1&b="2"');
	pg_assert_contains(h(lang('This form was closed before your answers arrived, so they were not saved.')), $late, 'nothing was kept');
	pg_assert_contains('<a class="pg-error-link" href="/de/petition?a=1&amp;b=&quot;2&quot;">', $late, 'the page tells the result');

	$programme = pg_cf_late_refusal_html('/petition', 'We closed on <Friday>.');
	pg_assert_contains('We closed on &lt;Friday&gt;.', $programme, 'an application programme says it in its own words');
	pg_assert_contains('<a class="pg-error-link" href="/petition">', $programme, 'with the same way back');

	$source = _petition_test_source('custom_form.php');
	$drawn = strpos($source, '$drawn_on = pg_safe_redirect_path(');
	$closed = strpos($source, 'output_error(pg_cf_late_refusal_html($drawn_on));');
	pg_assert_true(($drawn !== false) && ($closed !== false) && ($drawn < $closed), 'the page is known by then');
	pg_assert_contains('output_error(pg_cf_late_refusal_html($drawn_on, $application_refusal));', $source, 'the programme\'s refusal');
}

// Six thousand entries take over half a minute, the time limit of many hosts.
function test_petition_deleting_every_entry_is_not_cut_off()
{
	$source = _petition_test_source('view_submitted_forms.php');
	$from = strpos($source, "== 'Delete Forms')");
	$limit = strpos($source, 'pg_time_limit(0);', (int) $from);
	$loop = strpos($source, 'pg_submitted_form_delete(', (int) $from);
	pg_assert_true(($from !== false) && ($limit !== false) && ($loop !== false) && ($limit < $loop), 'the limit is lifted before the first one goes');
}
