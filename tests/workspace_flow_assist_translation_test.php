<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the translations area of the assistant box (includes/workspace/
 * assist_translation.php): the change kinds, the texts a change keeps, the
 * filter "Translation missing", the gate with a language outside the
 * narrowing, undo, the tool's arguments, the drawer's language tabs and the
 * card's row.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function workspace_flow_assist_translation_test_languages()
{
	return array('en' => 'English', 'pt-BR' => 'Português');
}

function test_workspace_flow_assist_translation_kinds()
{
	$types = ws_assist_tr_types(workspace_flow_assist_translation_test_languages());

	pg_assert_same(array('translation', 'record_translation'), array_keys($types));
	pg_assert_same(array('en', 'pt-br'), array_keys($types['translation']['fields']), 'a field a target language, its code in lower case');
	pg_assert_same('__tr:pt-BR', $types['translation']['fields']['pt-br'][3], 'read by code under the language\'s own code');
	pg_assert_same('page', $types['translation']['tag']);
	pg_assert_same('form', $types['record_translation']['tag']);
	pg_assert_same(array('update'), $types['record_translation']['actions']);
	pg_assert_same(array(), ws_assist_tr_types(array()), 'no kind on a site that translates into no language');

	pg_assert_same('translation', ws_assist_tr_kind_of('page'));
	pg_assert_same('record_translation', ws_assist_tr_kind_of('form'));
	pg_assert_same('', ws_assist_tr_kind_of('product'));
	pg_assert_same('page', ws_assist_item_type('translation'), 'a translation is an item of its page');
	pg_assert_same('form', ws_assist_item_type('record_translation'));
	pg_assert_same('stock', ws_assist_item_type('stock'), 'any other kind is its own');

	pg_assert_same('translations', ws_assist_area_of('translation', 'update'));
	pg_assert_same('translations', ws_assist_area_of('record_translation', 'read'));
	pg_assert_true(ws_assist_area_rows()['translations']['ready']);
	pg_assert_same('propose', ws_assist_area_defaults()['translations'], 'a box saved before the tab still reads as Content editor');
}

function test_workspace_flow_assist_translation_texts()
{
	$field = array('texts', array(3, 10), 'English', '__tr:en');

	pg_assert_same(array(2 => 'Hi', 7 => 'Bye'), ws_assist_tr_value($field, array('7' => ' Bye ', '2' => 'Hi')), 'ids in order, texts trimmed');
	pg_assert_same(array(4 => 'A'), ws_assist_tr_value($field, '{"4":"A"}'), 'or as JSON');
	pg_assert_same(array(4 => ''), ws_assist_tr_value($field, array(4 => '')), 'an empty text takes a translation away');
	pg_assert_same(null, ws_assist_tr_value($field, array(1 => 'a', 2 => 'b', 3 => 'c', 4 => 'd')), 'more texts than the limit');
	pg_assert_same(null, ws_assist_tr_value($field, array(1 => str_repeat('x', 11))), 'a text longer than the limit');
	pg_assert_same(null, ws_assist_tr_value($field, array('x' => 'a')), 'an id that is no number');
	pg_assert_same(null, ws_assist_tr_value($field, array(1 => array('a'))));
	pg_assert_same(null, ws_assist_tr_value($field, 'Hello'));

	$merged = ws_assist_tr_merge(array(3 => '', 1 => 'One'), array(3 => 'Three', 9 => 'Nine'));
	pg_assert_same(array(1 => 'One', 3 => 'Three'), $merged['to'], 'laid over what the record holds');
	pg_assert_same(array(9), $merged['unknown'], 'an id the record does not use is named');

	pg_assert_same(array(3), ws_assist_tr_changed(array(1 => 'One', 3 => ''), array(1 => 'One', 3 => 'Three')));
	pg_assert_same(array(), ws_assist_tr_changed(array(1 => 'One'), array(1 => 'One')));

	pg_assert_same(array(2 => 'b', 5 => 'a'), ws_assist_tr_map(array(5 => 'a', 2 => 'b', 0 => 'no', -1 => 'no')));
}

function test_workspace_flow_assist_translation_filter()
{
	$filters = ws_assist_filters();
	$filter = $filters['translation_missing'];

	pg_assert_true($filter['languages'], 'it takes languages');
	pg_assert_true($filter['fits'](array('translation' => 'page')));
	pg_assert_false($filter['fits'](array('translation' => '')), 'not on a site that translates nothing');

	$kept = ws_assist_filters_normalize(array(array('kind' => 'translation_missing', 'languages' => array('EN', 'de', 'en', 'x y', 7))));
	pg_assert_same(array(array('kind' => 'translation_missing', 'days' => 0, 'languages' => array('en', 'de'))), $kept, 'codes in lower case, each once, nothing else');
	pg_assert_same(array(), ws_assist_filters_normalize(array(array('kind' => 'review_due'), array('kind' => 'review_due')))[0]['languages'] ?? array(), 'other filters keep no languages');

	pg_assert_same('Translation missing · EN, DE', ws_assist_filter_label($kept[0]));
	pg_assert_same('Translation missing', ws_assist_filter_label(array('kind' => 'translation_missing', 'days' => 0, 'languages' => array())));

	$page = ws_assist_tr_missing_sql(array('translation' => 'page'), array('en', 'de'));
	pg_assert_contains("u.owner_type IN ('page', 'page_seo') AND u.owner_id = page.page_id", $page, 'a page\'s own texts');
	pg_assert_contains("t.language = 'en'", $page);
	pg_assert_contains(") OR NOT EXISTS (", $page, 'any language lacking one');

	$record = ws_assist_tr_missing_sql(array('translation' => 'record'), array('en'));
	pg_assert_contains("u.owner_type = 'form_records' AND u.owner_id = forms.page_id AND u.field LIKE CONCAT('r', forms.id, ':%')", $record, 'a record\'s fields among its form\'s records');

	pg_assert_same('0 = 1', ws_assist_tr_missing_sql(array('translation' => 'page'), array()), 'no language, no record');
	pg_assert_same('0 = 1', ws_assist_tr_missing_sql(array('translation' => ''), array('en')));

	pg_assert_same("u.owner_type = 'form_records' AND u.owner_id = '4' AND u.field LIKE 'r12:%'", ws_assist_tr_owner_where('record_translation', 12, 4));
	pg_assert_same("u.owner_type IN ('page', 'page_seo') AND u.owner_id = '9'", ws_assist_tr_owner_where('translation', 9));
}

function test_workspace_flow_assist_translation_filter_narrowed()
{
	// "Translation missing" looks only at the languages the box may write:
	// a record lacking only another language is no work for the job.
	$languages = array('de' => 'Deutsch', 'fr' => 'Français', 'pt-BR' => 'Português');
	$fr = array('translations' => array('languages' => array('fr')));

	pg_assert_same(array('de', 'fr', 'pt-BR'), ws_assist_tr_filter_codes($languages, array(), array()), 'no narrowing, no choice: every target language');
	pg_assert_same(array('fr'), ws_assist_tr_filter_codes($languages, array(), $fr), 'no choice: the languages the box is narrowed to');
	pg_assert_same(array('pt-BR'), ws_assist_tr_filter_codes($languages, array('pt-br'), array()), 'the chosen ones, by their own code');
	pg_assert_same(array(), ws_assist_tr_filter_codes($languages, array('de'), $fr), 'a chosen language outside the narrowing: none');
}

function test_workspace_flow_assist_translation_gate_language_outside()
{
	$scope = ws_assist_scope_normalize(array('translations' => array('languages' => array('EN', 'de'))));

	pg_assert_same(array('translations' => array('languages' => array('en', 'de'))), $scope);
	pg_assert_true(ws_assist_scope_reaches($scope, 'translation', 'update', 5, array('en')));
	pg_assert_true(ws_assist_scope_reaches($scope, 'record_translation', 'update', 5, array('en', 'de')));
	pg_assert_false(ws_assist_scope_reaches($scope, 'translation', 'update', 5, array('fr')), 'a language outside the narrowing');
	pg_assert_false(ws_assist_scope_reaches($scope, 'translation', 'update', 5, array('en', 'fr')), 'one language outside is enough');
	pg_assert_true(ws_assist_scope_reaches(array(), 'translation', 'update', 5, array('fr')), 'not narrowed: every language');

	$facts = array('may_read' => true, 'may_change' => true, 'never' => false, 'kind_level' => 'propose', 'action_level' => 'propose',
		'inside' => ws_assist_scope_reaches($scope, 'translation', 'update', 5, array('fr')), 'ceiling' => 'apply', 'action' => 'update', 'tier' => WS_TIER_REVERSIBLE);
	pg_assert_same('read', ws_assist_gate_answer($facts), 'outside the narrowing the area reads');
	pg_assert_same('propose', ws_assist_gate_answer(array('inside' => true) + $facts));

	pg_assert_same(array('en'), ws_assist_tr_codes_open(array('en' => 'English', 'de' => 'Deutsch', 'fr' => 'Français'), array('translations' => array('languages' => array('en')))));
	pg_assert_same(array('pt-BR'), ws_assist_tr_codes_open(array('pt-BR' => 'Português'), array('translations' => array('languages' => array('pt-br')))));
	pg_assert_same(array('en', 'de'), ws_assist_tr_codes_open(array('en' => 'English', 'de' => 'Deutsch'), array()));

	pg_assert_true(ws_assist_never_has(array(array('type' => 'page', 'id' => 5)), 'translation', 5), 'a page in "Do not touch" keeps its translations too');
	pg_assert_true(ws_assist_never_has(array(array('type' => 'form', 'id' => 8)), 'record_translation', 8));
}

function test_workspace_flow_assist_translation_undo()
{
	$types = ws_assist_tr_types(workspace_flow_assist_translation_test_languages());
	$row = array(
		'record_type'     => 'translation',
		'action'          => 'update',
		'record_id'       => 12,
		'status'          => 'applied',
		'applied_by_kind' => 'assist',
		'decided_at'      => 1000,
		'fields'          => json_encode(array(array('name' => 'en', 'from' => array(1 => '', 2 => 'Old'), 'to' => array(1 => 'Hello', 2 => 'New')))),
	);

	pg_assert_same(WS_TIER_REVERSIBLE, ws_change_row_tier($row, $types), 'a translation can be undone');

	$back = ws_agent_undo_reverse($row, $types);

	pg_assert_same('update', $back['action']);
	pg_assert_same('en', $back['fields'][0]['name']);
	pg_assert_same(array(1 => 'Hello', 2 => 'New'), ws_assist_tr_map($back['fields'][0]['from']), 'what the record holds now');
	pg_assert_same(array(1 => '', 2 => 'Old'), ws_assist_tr_map($back['fields'][0]['to']), 'what it gets back: no translation where it had none');
	pg_assert_same(array(1, 2), ws_assist_tr_changed($back['fields'][0]['from'], $back['fields'][0]['to']));
	pg_assert_true(ws_agent_undo_open($row, 1000 + 3600), 'open for 7 days');
}

function test_workspace_flow_assist_translation_tool()
{
	$languages = workspace_flow_assist_translation_test_languages();
	$args = ws_assist_tr_tool_args(array('type' => 'page', 'id' => 9, 'language' => 'PT-br', 'texts' => '{"3":"Olá"}', 'reason' => 'Missing'), $languages);

	pg_assert_same('translation', $args['type']);
	pg_assert_same('update', $args['action']);
	pg_assert_same(9, $args['id']);
	pg_assert_same('pt-br', $args['field'], 'the language\'s field');
	pg_assert_same(array(3 => 'Olá'), $args['value']);
	pg_assert_same('record_translation', ws_assist_tr_tool_args(array('type' => 'form', 'id' => 4, 'language' => 'en', 'texts' => array(1 => 'x')), $languages)['type']);

	pg_assert_contains('type is page or form', ws_assist_tr_tool_args(array('type' => 'product', 'language' => 'en', 'texts' => array(1 => 'x')), $languages)['error']);
	pg_assert_contains('language is one of: en, pt-br', ws_assist_tr_tool_args(array('type' => 'page', 'language' => 'fr', 'texts' => array(1 => 'x')), $languages)['error']);
	pg_assert_contains('texts is an object', ws_assist_tr_tool_args(array('type' => 'page', 'language' => 'en', 'texts' => array()), $languages)['error']);

	$record = array('__tr_sources' => array(3 => array('text' => 'Merhaba', 'format' => 'text'), 5 => array('text' => 'Dünya', 'format' => 'text')), '__tr:en' => array(3 => 'Hello', 5 => ''));
	$present = ws_assist_tr_present($record, 'tr', array('en'));

	pg_assert_same('tr', $present['source_language']);
	pg_assert_same(array(array('id' => 3, 'text' => 'Merhaba'), array('id' => 5, 'text' => 'Dünya')), $present['texts']);
	pg_assert_same(array('en' => array(5)), $present['missing'], 'the ids a language lacks');
	pg_assert_same(null, ws_assist_tr_present(array('__tr_sources' => array()), 'tr', array('en')), 'a record with no texts');
	pg_assert_same(null, ws_assist_tr_present($record, 'tr', array()), 'no language the job may write');

	$tools = ws_assist_tools(array('page'), array('translation' => array('update')));
	$names = array_map(function ($tool) {
		return $tool['function']['name'];
	}, $tools);
	pg_assert_false(in_array('propose_change', $names, true), 'a translation is never proposed with propose_change');
}

function test_workspace_flow_assist_translation_texts_kept_as_stored()
{
	// The texts a change keeps are the ones the store will hold, so the
	// applied change reads as written and its Undo finds no change since.
	$sources = array(
		1 => array('text' => 'Tom & Jerry', 'format' => 'text'),
		2 => array('text' => 'Hello world', 'format' => 'text'),
		3 => array('text' => 'Bye', 'format' => 'text'),
		4 => array('text' => 'Hi <b>you</b>', 'format' => 'inline'),
	);
	$merged = ws_assist_tr_merge(array(1 => '', 2 => '', 3 => 'Ciao', 4 => ''), array(1 => 'Tom &amp; Jerry', 2 => "Hallo  Welt \n mit", 3 => '<b></b>', 4 => "Hallo\n<b>du</b>"), $sources);

	pg_assert_same('Tom & Jerry', $merged['to'][1], 'entities resolved as the store resolves them');
	pg_assert_same("Hallo Welt\nmit", $merged['to'][2], 'spaces folded as the store folds them');
	pg_assert_same('<b></b>', $merged['to'][3], 'a text the store would empty is left for the check to refuse, never a removal');
	pg_assert_same('Hallo <b>du</b>', $merged['to'][4], 'inline markup on one line');
	pg_assert_same(array(1 => 'A  b'), ws_assist_tr_merge(array(1 => ''), array(1 => 'A  b'))['to'], 'no sources: kept as given');
}

function test_workspace_flow_assist_translation_tool_empty_texts()
{
	// The tool writes translations; an empty text would take an existing
	// machine translation away on approval.
	$languages = workspace_flow_assist_translation_test_languages();
	$args = ws_assist_tr_tool_args(array('type' => 'page', 'id' => 9, 'language' => 'en', 'texts' => array(3 => 'Hello', 4 => '', 5 => '  ', 6 => null)), $languages);

	pg_assert_same(array(3 => 'Hello'), $args['value'], 'empty texts left out');
	pg_assert_contains('texts is an object', ws_assist_tr_tool_args(array('type' => 'page', 'id' => 9, 'language' => 'en', 'texts' => array(4 => '', 5 => ' ')), $languages)['error'], 'only empty texts');
}

function test_workspace_flow_assist_translation_drawer_and_card()
{
	$types = ws_assist_tr_types(array('en' => 'English'));
	$from = array();
	$to = array();
	$sources = array();

	for ($id = 1; $id <= 14; $id++) {
		$from[$id] = '';
		$to[$id] = 'Text ' . $id;
		$sources[$id] = array('text' => 'Metin ' . $id, 'format' => 'text');
	}

	$tabs = ws_assist_tr_diff_tabs($types, 'translation', array(array('name' => 'en', 'from' => $from, 'to' => $to)), array('__tr_sources' => $sources), 'Türkçe');

	pg_assert_same(1, count($tabs), 'a tab a language');
	pg_assert_same('Translation EN', $tabs[0]['label']);
	pg_assert_same('14 new', $tabs[0]['counted']);
	pg_assert_same(WS_ASSIST_TR_FOLD, count($tabs[0]['texts']), 'the first texts shown');
	pg_assert_same(14 - WS_ASSIST_TR_FOLD, $tabs[0]['more'], 'the rest counted');
	pg_assert_same(array('source' => 'Metin 1', 'text' => 'Text 1', 'new' => true), $tabs[0]['texts'][0]);
	pg_assert_false($tabs[0]['editable']);

	$html = ws_assist_tr_pane_html($tabs[0], 'pane-1', false);
	pg_assert_contains('Source · Türkçe', $html);
	pg_assert_contains('The assistant&#039;s translation · English', $html);
	pg_assert_contains('<ins>Text 1</ins>', $html);
	pg_assert_contains('… 11 more texts', $html);
	pg_assert_contains('… 11 more', $html);

	$changed = ws_assist_tr_diff_tabs($types, 'translation', array(array('name' => 'en', 'from' => array(1 => 'Old'), 'to' => array(1 => 'New'))), array('__tr_sources' => array(1 => array('text' => 'Eski', 'format' => 'text'))), 'Türkçe');
	pg_assert_same('1 changed', $changed[0]['counted']);

	$change = array('fields' => json_encode(array(array('name' => 'en', 'from' => array(), 'to' => array()), array('name' => 'de', 'from' => array(), 'to' => array()))));
	pg_assert_same('Winter care · EN, DE', ws_assist_tr_card_title('Winter care', $change));
	pg_assert_same('Winter care', ws_assist_tr_card_title('Winter care', array('fields' => '')));
}

function test_workspace_flow_assist_translation_propose_change_refused()
{
	// propose_change of a translation kind would skip write_translation's
	// guard, and an empty text in it takes a machine translation away.
	pg_assert_contains('write_translation', ws_assist_tr_propose_refusal('translation', false), 'a page\'s texts');
	pg_assert_contains('write_translation', ws_assist_tr_propose_refusal('record_translation', false), 'a record\'s texts');
	pg_assert_same('', ws_assist_tr_propose_refusal('translation', true), 'the tool\'s own call goes on');
	pg_assert_same('', ws_assist_tr_propose_refusal('page', false), 'any other kind goes on');
}

function test_workspace_flow_assist_translation_refused_in_words()
{
	// The store's check names its reason by a code; the person reads it.
	$placeholders = ws_assist_tr_refused_text('Hello {name}', 'placeholders');

	pg_assert_contains('Hello {name}', $placeholders);
	pg_assert_contains('placeholder of the text', $placeholders);
	pg_assert_false(strpos($placeholders, ': placeholders') !== false, 'no bare code');
	pg_assert_contains('does not keep the tags', ws_assist_tr_refused_text('Hi <b>you</b>', 'markup'));
	pg_assert_contains('is empty', ws_assist_tr_refused_text('Hi', 'empty'));
}
