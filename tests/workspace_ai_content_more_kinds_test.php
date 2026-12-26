<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the glossary terms, translation updates and contact group
 * members an assistant proposes
 * (includes/workspace/ai_content_more_kinds.php): the permission Pinegrap
 * AI's application needs, who may ask, what each kind refuses, what a leave
 * and a channel agent meet, what an Undo gives back, and the one function
 * each write shares with its Site API route.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/contact_groups.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/glossary.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/jobs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The catalogue with this file's kinds, whichever tables a test run lacks.
function ws_ai_cm_test_types()
{
	return ws_ai_cm_kinds(true) + ws_change_types();
}

function test_ws_ai_cm_scope_refusal_names_the_permission()
{
	pg_assert_same('', ws_ai_store_scope_refusal('glossary_term', array('translations:read', 'translations:write')), 'a term with both');
	pg_assert_contains('translations:write', ws_ai_store_scope_refusal('glossary_term', array('translations:read')), 'a term without the write');
	pg_assert_contains('translations:write', ws_ai_store_scope_refusal('translation_update', array('translations:read')), 'an update');
	pg_assert_contains('contact_groups:write', ws_ai_store_scope_refusal('group_members', array('contact_groups:read')), 'members');
	pg_assert_same(array('translations:read', 'contact_groups:read'),
		ws_proposal_scopes(array(array('type' => 'glossary_term'), array('type' => 'group_members')), ws_ai_cm_test_types()), 'an application asks the read scope');
}

// The rights their screens and the applications' owner ceiling ask.
function test_ws_ai_cm_allowed()
{
	foreach (array('glossary_term', 'translation_update') as $kind) {
		pg_assert_same(true, ws_ai_cm_allowed(array('id' => 4, 'role' => 2), $kind), $kind . ': a manager');
		pg_assert_same(false, ws_ai_cm_allowed(array('id' => 4, 'role' => 3), $kind), $kind . ': a user');
		pg_assert_same(lang('Access denied.'), ws_ai_cm_check(array('id' => 4, 'role' => 3), $kind, 'create', null, array()), $kind . ': refused at the check too');
	}

	pg_assert_same(true, ws_ai_cm_allowed(array('id' => 4, 'role' => 2), 'group_members', 7));
	pg_assert_same(false, ws_ai_cm_allowed(array('id' => 4, 'role' => 3), 'group_members', 0), 'a user names a group given to them');
	pg_assert_same(null, ws_ai_cm_allowed(array('id' => 4, 'role' => 0), 'folder'));
	pg_assert_same('contacts', ws_ai_cm_kinds(true)['group_members']['right']);
}

// The glossary form's rules, one function for the screen, the route and the change.
function test_pg_tr_glossary_row()
{
	$row = function ($input) {
		return pg_tr_glossary_row($input + array('language' => 'de'));
	};

	pg_assert_same(array('language' => 'de', 'term' => 'Blue shirt', 'translation' => 'Blaues Hemd', 'keep' => 0, 'case_sensitive' => 1, 'note' => 'n'),
		$row(array('term' => "  Blue \n shirt", 'translation' => 'Blaues  Hemd', 'case_sensitive' => true, 'note' => ' n '))['row'], 'cleaned');
	pg_assert_same('term', $row(array('term' => ' '))['field'], 'no term');
	pg_assert_same('translation', $row(array('term' => 'A'))['field'], 'no translation');

	$kept = $row(array('term' => 'Pinegrap', 'keep' => true, 'translation' => 'x', 'all_languages' => true))['row'];
	pg_assert_same('', $kept['translation'], 'a kept term has none');
	pg_assert_same('', $kept['language'], 'and may hold for every language');
	pg_assert_same('de', $row(array('term' => 'A', 'translation' => 'B', 'all_languages' => true))['row']['language'], 'a translated term is for one language');
}

// A change is laid over the stored term, and what the form would drop in
// silence is said instead, so the card shows all that is written.
function test_ws_ai_cm_glossary_refusal()
{
	$stored = array('id' => 3, 'term' => 'Shirt', 'translation' => 'Hemd', 'keep' => 0, 'case_sensitive' => 0, 'note' => '', '__language' => 'de');

	pg_assert_same('', ws_ai_cm_glossary_refusal('update', $stored, array('note' => 'x')), 'a note alone');
	pg_assert_same('', ws_ai_cm_glossary_refusal('delete', $stored, array()), 'a delete');
	pg_assert_true(ws_ai_cm_glossary_refusal('update', $stored, array('keep' => true)) !== '', 'its translation would go unsaid');
	pg_assert_same('', ws_ai_cm_glossary_refusal('update', $stored, array('keep' => true, 'translation' => '')), 'both named');
	pg_assert_true(ws_ai_cm_glossary_refusal('update', $stored, array('language' => 'all')) !== '', 'every language is for a kept term');
	pg_assert_same('', ws_ai_cm_glossary_refusal('update', $stored, array('language' => 'all', 'keep' => true, 'translation' => '')), 'a kept one');
	pg_assert_true(ws_ai_cm_glossary_refusal('create', null, array('term' => 'A', 'translation' => 'B')) !== '', 'a new one names its language');
	pg_assert_same(array('translation'), ws_change_waits_for('glossary_term', array('keep')), 'keep is given with the translation');
}

// Who moves, and the choice written, are the route's.
function test_ws_ai_cm_members()
{
	pg_assert_same(array('add', 'remove'), array_values(array_intersect(array('add', 'remove'), ws_change_moves()['group_members'])), 'each changes the group on its own');
	pg_assert_true(!in_array('opt_in', ws_change_moves()['group_members'], true), 'the choice goes with add');
	pg_assert_same(array('add'), ws_change_waits_for('group_members', array('opt_in')));

	$changes = array('add' => array(), 'remove' => array());
	pg_assert_true(ws_ai_cm_members_refusal($changes, null, 1, array(5)) !== '', 'all as asked already');
	pg_assert_same('', ws_ai_cm_members_refusal(array('add' => array(5), 'remove' => array()), null, 1, array(5)));
	pg_assert_same('', ws_ai_cm_members_refusal($changes, false, 1, array(5)), 'an unsubscribe of a member');
	pg_assert_true(ws_ai_cm_members_refusal(array('add' => array(5), 'remove' => array()), true, 0, array(5)) !== '', 'a group without subscriptions keeps no choice');
	pg_assert_true(ws_ai_cm_members_refusal(array('add' => array(), 'remove' => array(5)), true, 1, array()) !== '', 'a choice without add');
}

// A term goes back as it came; an update sent, members moved and every
// delete are asked each time and offer no Undo.
function test_ws_ai_cm_tiers_leave_and_undo()
{
	$types = ws_ai_cm_test_types();
	$leave = ws_talk_leave_kinds();
	$row = function ($type, $action, $fields) {
		return array('record_type' => $type, 'action' => $action, 'record_id' => 6, 'fields' => json_encode($fields));
	};

	pg_assert_same('may', $leave['glossary_term']);
	pg_assert_same('asks', $leave['translation_update']);
	pg_assert_same('asks', $leave['group_members']);

	pg_assert_true(ws_talk_leave_may('glossary_term', 'update', array('note'), $types));
	pg_assert_false(ws_talk_leave_may('glossary_term', 'delete', array(), $types), 'a delete is asked');

	foreach (array('translation_update', 'group_members') as $kind) {
		pg_assert_true(!empty($types[$kind]['ask_always']), $kind . ' waits for a person whatever the tier');
	}

	$made = ws_agent_undo_reverse($row('glossary_term', 'create', array(array('name' => 'term', 'from' => null, 'to' => 'A'), array('name' => 'language', 'from' => null, 'to' => 'de'))), $types);
	pg_assert_same('delete', $made['action'], 'a new term is taken back');
	$changed = ws_agent_undo_reverse($row('glossary_term', 'update', array(array('name' => 'note', 'from' => 'a', 'to' => 'b'))), $types);
	pg_assert_same(array(array('name' => 'note', 'from' => 'b', 'to' => 'a')), $changed['fields'], 'a change is written back');
	pg_assert_same(null, ws_agent_undo_reverse($row('group_members', 'update', array(array('name' => 'add', 'from' => null, 'to' => array(4)))), $types), 'flows have started');
}

// A stored language of '' is every language, so a card, an Undo and the
// comparison with the record read it the same way.
function test_ws_ai_cm_record_of()
{
	$field = ws_ai_cm_kinds(true)['glossary_term']['fields']['language'];

	pg_assert_same('all', ws_change_current_value($field, ws_ai_content_record_of('glossary_term', array('language' => ''))));
	pg_assert_same('de', ws_change_current_value($field, ws_ai_content_record_of('glossary_term', array('language' => 'de'))));
	pg_assert_same(lang('Every language'), ws_ai_cm_show('glossary_term', 'language', 'all'));
	pg_assert_same(lang('Forms'), ws_ai_cm_show('translation_update', 'group', 'forms'));
	pg_assert_same(null, ws_ai_cm_show('glossary_term', 'term', 'A'));
}

// ws_ai_changes keeps the kind in 20 characters: a longer name is cut in
// silence and its card never shows again.
function test_ws_change_kinds_fit_their_column()
{
	pg_assert_true((bool) preg_match('/CREATE TABLE ws_ai_changes .*?record_type\s+VARCHAR\((\d+)\)/s', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.4.4.php'), $m));

	foreach (array_keys(ws_talk_leave_kinds()) as $kind) {
		pg_assert_true(strlen($kind) <= (int) $m[1], $kind . ' fits');
	}
}

// No width past the column: a longer value would be cut in silence.
function test_ws_ai_cm_limits_fit_their_columns()
{
	$fields = ws_ai_cm_kinds(true)['glossary_term']['fields'];
	$setup = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.4.6.php');

	foreach (array('language', 'term', 'translation', 'note') as $name) {
		pg_assert_true((bool) preg_match('/translation_glossary \(.*?\n\s*`?' . $name . '`?\s+varchar\((\d+)\)/is', $setup, $m), $name . ' is a column');
		pg_assert_same((int) $m[1], $fields[$name][1], $name);
	}
}

// Each write is one function its route and its change both call.
function test_ws_ai_cm_writes_are_shared()
{
	$api = PG_FUNCTIONS_DIR . '/includes/api/resources/';
	$read = function ($file, $name) {
		$text = (string) file_get_contents($file);
		$start = strpos($text, 'function ' . $name . '(');

		return substr($text, $start, strpos($text, "\n}\n", $start) - $start);
	};
	$pairs = array(
		'pg_tr_glossary_save('            => array(PG_FUNCTIONS_DIR . '/includes/translate/api.php', 'translate_api_glossary_save', 'ws_change_write_glossary_term'),
		'pg_tr_glossary_delete('          => array(PG_FUNCTIONS_DIR . '/includes/translate/api.php', 'translate_api_glossary_delete', 'ws_change_write_glossary_term'),
		'pg_tr_update('                   => array(PG_FUNCTIONS_DIR . '/includes/translate/api.php', 'translate_api_updates_start', 'ws_change_write_translation_update'),
		'pg_contact_group_members_write(' => array($api . 'contact_groups.php', 'api_contact_groups_members_update', 'ws_change_write_group_members'),
	);

	foreach ($pairs as $shared => $callers) {
		pg_assert_contains($shared, $read($callers[0], $callers[1]), $callers[1]);
		pg_assert_contains($shared, pg_test_function_source($callers[2]), $callers[2]);
	}

	foreach (array('glossary_term', 'translation_update', 'group_members') as $kind) {
		pg_assert_contains('ws_ai_cm_check(', pg_test_function_source('ws_change_write_' . $kind), $kind . ' is checked again at the write');
		pg_assert_contains("case '" . $kind . "':", pg_test_function_source('ws_change_check'), $kind . ' is checked when proposed');
	}

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/translations_action.php');
	pg_assert_contains('pg_tr_glossary_save(', $screen, 'the Glossary tab saves through it too');
	pg_assert_same(0, substr_count($screen, 'INTO translation_glossary'), 'no insert of its own');
}

// The register names each of these routes as done.
function test_ws_ai_cm_register()
{
	$families = ws_ai_parity();

	foreach (array('translations.glossary.save' => 'glossary_term', 'translations.glossary.delete' => 'glossary_term', 'translations.updates.start' => 'translation_update') as $route => $kind) {
		pg_assert_same('propose_change:' . $kind, $families['translations']['writes'][$route], $route);
	}

	pg_assert_same('propose_change:group_members', $families['campaigns']['writes']['contact_groups.members_update']);
}
