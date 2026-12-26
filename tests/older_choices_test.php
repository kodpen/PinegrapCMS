<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a reference, product or page answer older than the 500 newest
 * choices, wherever it is written: the API's create and update, the rows of
 * a record on the panel's and the visitor's side, and the names an import
 * brings. What the list leaves out is asked for by itself, all values of a
 * field at once; what is not there stays refused.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/collections.php');
require_once(PG_FUNCTIONS_DIR . '/includes/import/write_record.php');

// The choices of a kind whose list was cut at NEW1; OLD1 and OLD2 are asked
// for by themselves. $asks collects each question put to the records.
function _older_choices_of(&$asks)
{
	return function ($kind, $asked = array()) use (&$asks) {
		return pg_reference_with_asked(array('NEW1' => 'New bike'), $asked, function ($codes) use (&$asks) {
			$asks[] = $codes;
			return array_intersect_key(array('OLD1' => '古い灯', 'OLD2' => 'Лампа'), array_flip($codes));
		});
	};
}

function _older_choices_source($name)
{
	$function = new ReflectionFunction($name);

	return implode('', array_slice(file($function->getFileName()), $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
}

function _older_choices_api_check($items, &$asks)
{
	$fields = array(
		array('id' => 11, 'name' => 'ad', 'label' => 'Ad', 'type' => 'pick list', 'multiple' => 0, 'wysiwyg' => 0),
		array('id' => 12, 'name' => 'ads', 'label' => 'Ads', 'type' => 'check box', 'multiple' => 0, 'wysiwyg' => 0),
		array('id' => 13, 'name' => 'codes', 'label' => 'Codes', 'type' => 'text box', 'multiple' => 0, 'wysiwyg' => 0),
	);
	$kinds = array_fill_keys(array(11, 12, 13), array('kind' => 'reference', 'reference_page_id' => 9));
	$options_of = _older_choices_of($asks);
	$choices = api_form_kind_choices(array(), $fields, $kinds, $options_of, api_form_sent_values($items, $fields));
	$answers = api_form_submission_answers($items, $fields, $choices, array('path' => '/', 'url' => 'https://example.com/'));

	return is_array($answers) ? api_form_kind_answers($answers, $fields, $kinds, $options_of) : $answers;
}

function test_older_choices_the_api_takes_an_older_answer()
{
	$asks = array();
	pg_assert_same(array(11 => 'OLD1'), _older_choices_api_check(array(array('name' => 'ad', 'value' => ' OLD1 ')), $asks), 'a pick list');
	pg_assert_same(array(12 => array('NEW1', 'OLD1', 'OLD2')), _older_choices_api_check(array(
		array('name' => 'ads', 'value' => 'NEW1'), array('name' => 'ads', 'value' => 'OLD1'), array('name' => 'ads', 'value' => 'OLD2'),
	), $asks), 'a check box group');
	pg_assert_same(array(13 => 'NEW1, OLD2'), _older_choices_api_check(array(array('name' => 'codes', 'value' => 'NEW1, OLD2')), $asks), 'a text box of several');

	$asks = array();
	_older_choices_api_check(array(array('name' => 'ads', 'value' => 'OLD1'), array('name' => 'ads', 'value' => 'OLD2')), $asks);
	pg_assert_same(array(array('OLD1', 'OLD2')), array_values(array_unique($asks, SORT_REGULAR)), 'all values of a field at once');

	$asks = array();
	_older_choices_api_check(array(array('name' => 'ad', 'value' => 'NEW1')), $asks);
	pg_assert_same(array(), $asks, 'a listed one asks nothing');
}

function test_older_choices_the_api_still_refuses_what_is_not_there()
{
	$asks = array();
	foreach (array(
		array(array('name' => 'ad', 'value' => 'GONE')),
		array(array('name' => 'ad', 'value' => 'OLD1, OLD2')),
		array(array('name' => 'ads', 'value' => 'OLD1'), array('name' => 'ads', 'value' => 'GONE')),
		array(array('name' => 'codes', 'value' => 'OLD1, GONE')),
	) as $items) {
		pg_assert_true(is_string(_older_choices_api_check($items, $asks)), json_encode($items));
	}
}

function test_older_choices_both_api_writes_hand_over_what_was_sent()
{
	foreach (array('api_form_submission_create', 'api_form_submission_update') as $write) {
		pg_assert_true(preg_match('/api_form_answer_choices\(.*\$params\[\'values\'\]/', _older_choices_source($write)) === 1, $write);
	}
	pg_assert_contains("'pg_coll_choices_asked'", _older_choices_source('api_form_answer_choices'));
	pg_assert_contains("'pg_coll_choices_asked'", _older_choices_source('api_form_submission_update'));
}

function _older_choices_spec()
{
	$field = function ($id, $type, $multiple) {
		return array('id' => $id, 'name' => 'f' . $id, 'label' => 'F' . $id, 'type' => $type, 'multiple' => $multiple, 'required' => 0, 'wysiwyg' => 0,
			'collection_kind' => 'reference', 'reference_page_id' => 9, 'options' => array(), 'choices' => array('NEW1' => 'New bike'));
	};

	return array('ok' => true, 'page_id' => 8, 'others' => array(), 'fields' => array($field(21, 'pick list', 0), $field(22, 'text box', 0), $field(23, 'pick list', 1)));
}

function test_older_choices_a_row_takes_and_draws_an_older_one()
{
	$asks = array();
	$kept = array('R1' => array(21 => 'OLD1'));
	$posted = array(
		array('code' => 'R1', 'values' => array('21' => 'OLD1')),
		array('code' => '', 'values' => array('21' => 'OLD2', '22' => 'NEW1, OLD1', '23' => array('OLD1', 'NEW1'))),
	);
	$spec = pg_coll_rows_spec_asked(_older_choices_spec(), $kept, $posted, _older_choices_of($asks));
	$check = pg_coll_rows_check($spec, 'R1', $posted, true, $kept);

	pg_assert_same(array(), $check['errors']);
	pg_assert_same(3, count($asks), 'one question a field, not one a row');
	pg_assert_same(false, pg_coll_rows_check(_older_choices_spec(), 'R1', $posted, true, $kept)['ok'], 'the cut list alone refuses them');

	$drawn = pg_coll_rows_editor_config(pg_coll_rows_spec_asked(_older_choices_spec(), $kept, null, _older_choices_of($asks)), array(array('id' => 4, 'reference_code' => 'R1', 'values' => array(21 => 'OLD1'))), array());
	pg_assert_same(array('value' => 'OLD1', 'label' => '古い灯'), $drawn['columns'][0]['options'][1], 'the stored one has its name');
	pg_assert_same('OLD1', $drawn['rows'][0]['values']['21']);
}

function test_older_choices_a_row_still_refuses_what_is_not_there()
{
	$asks = array();
	foreach (array(array('21' => 'GONE'), array('22' => 'OLD1, GONE'), array('23' => array('OLD1', 'GONE'))) as $values) {
		$posted = array(array('code' => '', 'values' => $values));
		$check = pg_coll_rows_check(pg_coll_rows_spec_asked(_older_choices_spec(), array(), $posted, _older_choices_of($asks)), '', $posted, true);
		pg_assert_same(1, count($check['errors']), json_encode($values));
	}
}

function test_older_choices_every_door_of_the_rows_asks()
{
	foreach (array('pg_coll_rows_field_markup', 'pg_coll_rows_screen_check', 'pg_coll_rows_screen_write') as $door) {
		pg_assert_contains('pg_coll_rows_spec_asked(', _older_choices_source($door), $door);
	}
	foreach (array('pg_coll_rows_screen_check', 'pg_coll_rows_screen_write', 'pg_coll_rows_site_editor', 'pg_coll_rows_site_check') as $door) {
		pg_assert_contains('pg_reference_visitor_rows_spec(', _older_choices_source($door), $door . ', the visitor\'s side');
	}
	pg_assert_true(preg_match('/pg_coll_rows_screen_write\(.*!\$submitted_forms_manager\)/', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php')) === 1, 'the write knows whose save it is');
}

function test_older_choices_two_of_one_name_read_differently()
{
	$offered = function () {
		return array('OLD1' => 'Lamp', 'OLD2' => 'OLD2');
	};
	pg_assert_same(array('NEW1' => 'Lamp', 'OLD1' => 'Lamp (OLD1)', 'OLD2' => 'OLD2'), pg_reference_with_asked(array('NEW1' => 'Lamp'), 'OLD1,OLD2', $offered));
}

function test_older_choices_an_import_finds_an_older_name()
{
	$asked = array();
	$field = array('options' => array('NEW1' => 'News'), 'named' => function ($names) use (&$asked) {
		$asked[] = $names;
		return array('OLD1' => 'İstanbul', 'OLD2' => 'Новости');
	});
	pg_assert_same(array('values' => array('NEW1', 'OLD2', 'OLD1'), 'missing' => array('Gone')), pg_import_record_terms(array('news', 'новости', 'İstanbul', 'Gone'), $field));
	pg_assert_same(array(array('новости', 'İstanbul', 'Gone')), $asked, 'one question for the names the list leaves out');
	$asked = array();
	pg_import_record_terms(array('News', ''), $field);
	pg_assert_same(array(), $asked);
}
