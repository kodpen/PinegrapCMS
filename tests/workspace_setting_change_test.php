<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the site settings a Workspace change may name (kind setting in
 * includes/workspace/changes.php) and the field module both it and the Site
 * Settings cards use (includes/fn/settings_fields.php): the named list and
 * the catalogue's lines held together, each field's rule as its card's save
 * applies it, the refusal of a field off the list or of two cards, who may
 * apply one, that no application, bulk change, scheduled action or agent
 * reaches one, that the cards' saves pass their fields through the shared
 * rule, and that nothing of the settings row but the list is read.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/proposals.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_tiers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The source of one function of a file under pinegrap/.
function workspace_setting_change_test_source($name, $file)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $name . '(');

	pg_assert_true($start !== false, $name . ' is in ' . $file);

	$end = strpos($source, "\nfunction ", $start + 1);

	return substr($source, $start, (($end === false) ? strlen($source) : $end) - $start);
}

// The architect's list (2026-12-16) and the organization's phone (2026-12-25): eighteen fields, nothing else.
function test_settings_field_list_is_the_approved_one()
{
	pg_assert_same(array(
		'organization_name', 'organization_address_1', 'organization_address_2', 'organization_city',
		'organization_state', 'organization_zip_code', 'organization_country', 'organization_phone', 'date_format', 'time_format',
		'title', 'meta_description', 'max_image_preview_large', 'share_card', 'strutured_data', 'llms_txt',
		'chat_widget_title', 'chat_welcome_message',
	), array_keys(pg_settings_field_catalogue()));

	$cards = pg_settings_field_cards();

	foreach (pg_settings_field_catalogue() as $name => $field) {
		pg_assert_true(isset($cards[$field['card']]), $name . ': its card has a name');
		pg_assert_true(in_array($field['pane'], array('general', 'seo', 'contact'), true), $name . ': a pane of the list');
		pg_assert_true(in_array($field['kind'], array('text', 'long', 'enum', 'bool'), true), $name . ': a kind the change takes');
	}
}

// What is never on the list: keys, passwords, the mail server, the
// firewall, sign-in, roles, payments, the site's address and language.
function test_settings_field_list_has_nothing_of_the_never_list()
{
	$keys = array();

	foreach (pg_settings_field_catalogue() as $field) {
		$keys[] = $field['key'];
	}

	foreach ($keys as $key) {
		pg_assert_false((bool) preg_match('/key|secret|password|token|smtp|waf_|security_|login_|mfa|oauth|ecommerce|currency|tax|vkn|hostname|language|subscription|proxy|email|backup|robots|jsonld|merchant|cookie|kvkk/i', $key), $key . ' is of the never list');
	}
}

// The change catalogue's setting kind lists the same fields, each with the
// list's kind, limit and label, under its column (a config_text switch read
// by ws_change_record()).
function test_setting_kind_matches_the_field_list()
{
	$types = pg_test_ws_change_types();

	pg_assert_true(isset($types['setting']), 'the catalogue has the setting kind');

	$kind = $types['setting'];

	pg_assert_same(array('update'), $kind['actions'], 'a setting is only changed');
	pg_assert_same('', $kind['right'], 'the role decides (ws_change_setting_allowed())');
	pg_assert_same('', $kind['tag'], 'no tag: the settings are no record');
	pg_assert_same(array_keys(pg_settings_field_catalogue()), array_keys($kind['fields']), 'the same fields, in the same order');

	foreach (pg_settings_field_catalogue() as $name => $field) {
		$line = $kind['fields'][$name];

		pg_assert_same($field['kind'], $line[0], $name . ': kind');
		pg_assert_same($field['limit'], $line[1], $name . ': limit');
		// The label is read as code (a lang() call): run it, as the catalogue would.
		$label = is_object($line[2]) ? eval('return ' . $line[2]->code . ';') : $line[2];

		pg_assert_same($field['label'], $label, $name . ': label');
		pg_assert_same(($field['store'] === 'config_text') ? '__' . $field['key'] : $field['key'], $line[3], $name . ': column');
	}
}

// Each field's rule is its card's: the Organization lines and the default
// title as typed, a format only of its values, a switch on only for 1, the
// share card's switch as config_text keeps it, the chat texts cut where the
// chat card cuts them.
function test_settings_field_value_is_the_cards_rule()
{
	pg_assert_same('Kodpen  ', pg_settings_field_value('organization_name', 'Kodpen  '), 'typed, as the card writes it');
	pg_assert_same('', pg_settings_field_value('organization_city', null), 'not posted: empty');
	pg_assert_same('', pg_settings_field_value('title', array('x')), 'a list is no text');
	pg_assert_same('day_month', pg_settings_field_value('date_format', 'day_month'));
	pg_assert_same('', pg_settings_field_value('date_format', 'year_first'), 'a value the ENUM does not list');
	pg_assert_same('twenty_four_hours', pg_settings_field_value('time_format', 'twenty_four_hours'));
	pg_assert_same(1, pg_settings_field_value('strutured_data', '1'));
	pg_assert_same(0, pg_settings_field_value('strutured_data', null));
	pg_assert_same(0, pg_settings_field_value('llms_txt', 'on'), 'only 1 ticks a box');
	pg_assert_same(1, pg_settings_field_value('max_image_preview_large', 1));
	pg_assert_same('1', pg_settings_field_value('share_card', '1'));
	pg_assert_same('', pg_settings_field_value('share_card', '0'), 'off is no row');
	pg_assert_same(str_repeat('a', 100), pg_settings_field_value('chat_widget_title', '  ' . str_repeat('a', 120)), 'trimmed, then 100');
	pg_assert_same(500, mb_strlen(pg_settings_field_value('chat_welcome_message', str_repeat('ş', 600))), '500 characters');
	pg_assert_same('', pg_settings_field_value('subscription_key', 'ABC'), 'a field off the list has no value');
}

// A change names fields of the list, all of one card.
function test_settings_fields_refusal()
{
	$fields = pg_settings_field_catalogue();

	pg_assert_same('', pg_settings_fields_refusal(array('organization_name', 'organization_city'), $fields));
	pg_assert_same('', pg_settings_fields_refusal(array('title', 'meta_description', 'max_image_preview_large'), $fields));
	pg_assert_true(pg_settings_fields_refusal(array(), $fields) !== '', 'no field');
	pg_assert_true(pg_settings_fields_refusal(array('subscription_key'), $fields) !== '', 'a field off the list');
	pg_assert_true(pg_settings_fields_refusal(array('hostname'), $fields) !== '', 'the site address');
	pg_assert_true(pg_settings_fields_refusal(array('title', 'organization_name'), $fields) !== '', 'two cards');

	unset($fields['llms_txt']);

	pg_assert_true(pg_settings_fields_refusal(array('llms_txt'), $fields) !== '', 'a field this site does not keep');

	pg_assert_contains('pg_settings_fields_refusal(', workspace_setting_change_test_source('ws_change_check', 'includes/workspace/changes.php'), 'proposal and apply ask it');
	pg_assert_contains('pg_settings_fields_refusal(', workspace_setting_change_test_source('pg_settings_fields_write', 'includes/fn/settings_fields.php'), 'the write asks it again');
}

// Whoever may open Site Settings: roles 0 to 2.
function test_setting_allowed_by_role()
{
	pg_assert_true(ws_change_setting_allowed(0));
	pg_assert_true(ws_change_setting_allowed(1));
	pg_assert_true(ws_change_setting_allowed('2'));
	pg_assert_false(ws_change_setting_allowed(3), 'a user may not');
	pg_assert_false(ws_change_setting_allowed(9));
	pg_assert_false(ws_change_setting_allowed(-1));
	pg_assert_false(ws_change_setting_allowed(null));
	pg_assert_contains('ws_change_setting_allowed(', workspace_setting_change_test_source('ws_change_allowed', 'includes/workspace/changes.php'));
}

// No application proposes one; it is tier 3, so no agent applies it at
// once and no Undo is offered; no scheduled action, rule or bulk change
// makes one.
function test_setting_reached_by_no_application_job_or_bulk()
{
	$catalogue = pg_test_ws_change_types();

	pg_assert_same(0, ws_proposal_closed_change(array(array('type' => 'setting', 'fields' => array('title' => 'x'))), $catalogue), 'no application proposes one');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('setting', 'update', array('title'), $catalogue), 'tier 3: it always asks');
	pg_assert_false(ws_agent_applies_at_once(array(array('record_type' => 'setting', 'action' => 'update', 'fields' => json_encode(array(array('name' => 'title', 'from' => 'a', 'to' => 'b'))))), 2, $catalogue), 'no agent of tier 2 applies it');
	pg_assert_true(in_array('setting', ws_scheduled_change_skipped(), true), 'no scheduled action');
	pg_assert_false(in_array('setting', ws_bulk_types(), true), 'no bulk change');
	pg_assert_contains("'setting'", workspace_setting_change_test_source('ws_scheduled_record_types', 'includes/workspace/scheduled.php'), 'no rule waits on one');
	pg_assert_contains("'setting'", workspace_setting_change_test_source('ws_api_proposal_scopes', 'includes/workspace/api_proposals.php'), 'its own refusal');
}

// The record of a settings change holds the list's fields and nothing else
// of the settings row: a key or a password is never read.
function test_setting_record_reads_only_the_list()
{
	$record = workspace_setting_change_test_source('ws_change_setting_record', 'includes/workspace/changes.php');
	$read = workspace_setting_change_test_source('pg_settings_fields_read', 'includes/fn/settings_fields.php');

	pg_assert_contains('pg_settings_fields_read(', $record);
	pg_assert_false(strpos($record, 'SELECT') !== false, 'no query of its own');
	pg_assert_false(strpos($read, 'SELECT *') !== false, 'never the whole row');
	pg_assert_contains("implode(', ', array_unique(\$columns))", $read, 'the named columns only');
	pg_assert_contains('ws_change_setting_record(', workspace_setting_change_test_source('ws_change_record', 'includes/workspace/changes.php'));
}

// The cards' saves pass each field of their pane through the shared rule,
// so a proposal and the screen write the same value.
function test_card_saves_use_the_shared_rule()
{
	$saves = array();

	foreach (pg_settings_field_catalogue() as $name => $field) {
		$pane = $field['pane'];

		if (!isset($saves[$pane])) {
			$saves[$pane] = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/' . $pane . '.save.php');
			pg_assert_contains("includes/fn/settings_fields.php", $saves[$pane], $pane . '.save.php loads the module');
		}

		pg_assert_contains("pg_settings_field_value('" . $name . "', post_value('" . $name . "'))", $saves[$pane], $name . ' passes the shared rule in ' . $pane . '.save.php');
	}
}

// Written as the screen's save is followed: the audit trail's line, the
// System Status tiles, the stored pages; the Site Log's line names the
// fields and the proposal.
function test_setting_write_does_what_the_save_does_after()
{
	$write = workspace_setting_change_test_source('pg_settings_fields_write', 'includes/fn/settings_fields.php');

	pg_assert_true(pg_page_cache_ws_change_dirties('setting', array('ok' => true, 'id' => 1)), 'every stored page is made old');

	foreach (array('pg_system_status_forget()', 'pg_config_text_save(', 'last_modified_user_id', 'pg_settings_field_value(') as $part) {
		pg_assert_contains($part, $write, 'the write: ' . $part);
	}

	$writer = workspace_setting_change_test_source('ws_change_write_setting', 'includes/workspace/changes.php');

	// The audit trail's line on config, id 0 as the screen writes it, named
	// by the card and the proposal (ws_change_write() records it).
	$target = ws_change_audit_target('setting', 'update', array('ok' => true), array('title' => 'x'));

	pg_assert_same('config', $target['table']);
	pg_assert_same(0, $target['id']);
	pg_assert_contains(lang('Search engines'), $target['label']);
	pg_assert_contains("isset(\$target['label'])", workspace_setting_change_test_source('ws_change_write', 'includes/workspace/changes.php'));

	pg_assert_contains('pg_settings_fields_write(', $writer);
	pg_assert_contains('ws_change_log(', $writer, 'the Site Log\'s line');
	pg_assert_contains("on Claude\\'s proposal", $writer, 'it says it was the assistant\'s proposal');
}

// The card: headed "Site Settings · <card>", the gear, a quiet line, applied
// on its own.
function test_setting_card_heading()
{
	pg_assert_same(lang('Site Settings') . ' · ' . lang('Organization'), ws_change_setting_heading(array('organization_name', 'organization_city')));
	pg_assert_same(lang('Site Settings') . ' · ' . lang('Search engines'), ws_change_setting_heading(array('title')));
	pg_assert_same(lang('Site Settings') . ' · ' . lang('Chat on the site'), ws_change_setting_heading(array('chat_welcome_message')));
	pg_assert_same(lang('Site Settings'), ws_change_setting_heading(array('nothing')));

	$map = workspace_setting_change_test_source('ws_changes_map', 'includes/workspace/changes.php');

	pg_assert_contains("'bi-gear'", $map);
	pg_assert_contains("lang('Changes the whole site.')", $map);
	pg_assert_contains("'alone'", $map);
}
