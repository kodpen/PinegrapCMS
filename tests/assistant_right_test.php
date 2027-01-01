<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the right "May use assistants" (core/assistant-right.md): the
 * one answer ws_user_may_use_assistants() gives every place, its row on Add
 * User, Edit User and Import Users, the import's cell, and what a person
 * with it off meets in the panel's button, a channel, the Studio's
 * Assistant tab, the dashboard's Assistant card and the Site API.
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

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_DASHBOARD_V2')) {
	define('PG_DASHBOARD_V2', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/users.php');

// The body of one function of a file, up to the next top-level function.
function assistant_right_test_body($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $function . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\nfunction ", $start + 10);

	// The last function of a file runs to its end. A null length reads as 0
	// before PHP 8, so the length is always given.
	return substr($source, $start, (($end === false) ? strlen($source) : $end) - $start);
}

function test_assistant_right_answer()
{
	pg_assert_true(ws_assistants_right_verdict(false, null), 'yes before the column exists');
	pg_assert_true(ws_assistants_right_verdict(true, '1'), 'the stored 1');
	pg_assert_true(ws_assistants_right_verdict(true, 1), 'as an integer too');
	pg_assert_false(ws_assistants_right_verdict(true, '0'), 'switched off');
	pg_assert_false(ws_assistants_right_verdict(true, null), 'no such person');

	// No database here: the column probe says no, as before the migration.
	pg_assert_true(ws_user_may_use_assistants(7), 'everybody before the migration step');
	pg_assert_false(ws_user_may_use_assistants(0), 'nobody without an id');

	// A row that carries the column is read without a query, an
	// Administrator's as anybody's.
	pg_assert_false(ws_user_may_use_assistants(array('id' => 1, 'role' => 0, 'use_assistants' => 0)), 'an Administrator switched off');
	pg_assert_true(ws_user_may_use_assistants(array('id' => 2, 'role' => 3, 'use_assistants' => '1')), 'a user switched on');

	// The sign-in query never names the column.
	pg_assert_same(false, strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/authentication.php'), 'use_assistants'), 'not in the sign-in path');
}

function test_assistant_right_places_ask_it()
{
	pg_assert_contains('ws_user_may_use_assistants((int) $rights[\'id\'])', assistant_right_test_body('includes/fn/assistant_panel.php', 'pg_assistant_panel_offered'), 'the top bar\'s button');
	pg_assert_contains('ws_user_may_use_assistants($me)', assistant_right_test_body('includes/workspace/access.php', 'ws_talk_can_read'), 'the talk\'s gates');
	pg_assert_contains('!ws_user_may_use_assistants($viewer)', assistant_right_test_body('includes/workspace/messages.php', 'ws_message_ask_assistants'), 'a channel naming an assistant');
	pg_assert_contains('ws_user_may_use_assistants($user)', assistant_right_test_body('includes/designer_ai.php', 'pg_design_ai_may_use'), 'the Studio');
	pg_assert_contains('!pg_design_ai_may_use($user)', assistant_right_test_body('includes/designer_ai.php', 'pg_design_ai_ask'), 'the Studio asks nothing');
	pg_assert_contains('ws_user_may_use_assistants($user)', assistant_right_test_body('includes/dashboard/v2/cards/ai.php', 'pg_dashboard_v2_card_ai'), 'the dashboard card');

	$panel = assistant_right_test_body('includes/designer_ai.php', 'pg_design_ai_panel');

	foreach (array("case 'ai_state':", "case 'ai_earlier':", "case 'ai_compress':", "case 'ai_new_conversation':") as $case) {
		$at = strpos($panel, $case);
		pg_assert_true(($at !== false) && (strpos(substr($panel, $at, 400), '!pg_design_ai_may_use($user)') !== false), $case . ' refused');
	}

	// A member is still shown the button while nothing says no.
	pg_assert_true(pg_assistant_panel_offered(array('member' => true, 'id' => 7), array('ws_ai_enabled' => 1, 'ws_ai_app_id' => 4), false), 'on before the migration');
}

function test_assistant_right_channel_line()
{
	pg_assert_same('', ws_assistants_off_line(array()), 'nobody named, no line');
	pg_assert_same('Assistants are switched off for your account, so Pinegrap AI was not asked.', ws_assistants_off_line(array('ai' => true)), 'Pinegrap AI named');
	pg_assert_same('Assistants are switched off for your account, so Claude was not asked.', ws_assistants_off_line(array('claude' => true, 'ai' => false)), 'Claude named');
	pg_assert_same('Assistants are switched off for your account, so Claude and Pinegrap AI were not asked.', ws_assistants_off_line(array('claude' => true, 'ai' => true)), 'both named');

	// The send's and the edit's answer carry it for the writer alone.
	pg_assert_same('', ws_message_writer_notice(array(), array('ai' => false)), 'nothing to say');
	pg_assert_same('Off line.', ws_message_writer_notice(array(), array('off' => 'Off line.')), 'the off line');
	pg_assert_contains(' Off line.', ws_message_writer_notice(array('Shop bot'), array('off' => 'Off line.')), 'after the applications\' line');
	pg_assert_same(2, substr_count((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php'), "ws_message_writer_notice(\$result['apps_unread'] ?? array(), \$asked, \$result['apps_untold'] ?? array())"), 'send and edit');

	// No request is queued: both are skipped before anything is asked.
	$body = assistant_right_test_body('includes/workspace/messages.php', 'ws_message_ask_assistants');
	$gate = strpos($body, '!ws_user_may_use_assistants($viewer)');
	pg_assert_contains("\$skip['claude'] = true;\n        \$skip['ai'] = true;", substr($body, (int) $gate, 300), 'Claude and Pinegrap AI skipped');
	pg_assert_true($gate < strpos($body, 'ws_claude_after_send('), 'before Claude is asked');
}

function test_assistant_right_studio_tab()
{
	$state = pg_design_ai_state_off(array('status' => 'success', 'agents' => array(array('agent' => 'ai')), 'usage' => null), ws_assistants_off_note());

	pg_assert_true($state['switched_off'], 'the tab is told');
	pg_assert_same('Assistants are switched off for your account. An administrator can switch them on.', $state['off_note'], 'the note');
	pg_assert_same(array(), $state['requests'], 'earlier lines are not listed');
	pg_assert_same(null, $state['talk'], 'no talk head');
	pg_assert_same(array(), $state['lines'], 'nor its lines');
	pg_assert_false($state['more'], 'nor "Show earlier"');
	pg_assert_same(array(array('agent' => 'ai')), $state['agents'], 'the tab stays');

	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/designer_ai.js');
	pg_assert_contains('el.form.hidden = off;', $script, 'no writing box');
}

function test_assistant_right_dashboard_card()
{
	$data = pg_dashboard_v2_ai_switched_off(array(
		'ready'     => true,
		'digest'    => array('state' => 'today', 'text' => 'Twelve orders', 'ask' => array('key' => 'ai')),
		'job'       => array('channel_id' => 3),
		'no_job'    => '',
		'talk'      => array('key' => 'ai'),
	), 'Off.');

	pg_assert_same('Twelve orders', $data['digest']['text'], 'the digest stays');
	pg_assert_same(null, $data['digest']['ask'], 'no "Ask about it"');
	pg_assert_same(null, $data['job'], 'no job box');
	pg_assert_same('Off.', $data['no_job'], 'the note in its place');
	pg_assert_false(isset($data['talk']), 'no talk field');

	$offline = pg_dashboard_v2_ai_switched_off(array('ready' => false, 'note' => 'They all stand there.'), 'Off.');
	pg_assert_same(array('ready' => false, 'note' => 'They all stand there.'), $offline, 'the card without an assistant keeps its own lines');
}

function test_assistant_right_user_screens()
{
	pg_assert_true(pg_user_permission_assistants_on(null), 'a new person starts on');
	pg_assert_true(pg_user_permission_assistants_on('1'));
	pg_assert_false(pg_user_permission_assistants_on('0'));

	$row = pg_user_permission_assistants_row(true);
	pg_assert_contains('name="use_assistants" value="1"', $row, 'the column posts 1');
	pg_assert_contains('checked="checked"', $row, 'drawn on');
	pg_assert_contains('May use assistants', $row);
	pg_assert_contains('Ask the site&#039;s assistants in the panel, the Studio, the Artifact Canvas and the Workspace.', $row);
	pg_assert_contains('<input type="hidden" name="use_assistants_drawn" value="1" />', $row, 'the marker of a form that drew it');
	pg_assert_same(false, strpos(pg_user_permission_assistants_row(false), 'checked="checked"'), 'drawn off');

	// The exact value; nothing written by a form that did not draw it.
	pg_assert_same(1, pg_user_permission_assistants_posted(array('use_assistants_drawn' => '1', 'use_assistants' => '1')));
	pg_assert_same(0, pg_user_permission_assistants_posted(array('use_assistants_drawn' => '1')), 'unticked');
	pg_assert_same(0, pg_user_permission_assistants_posted(array('use_assistants_drawn' => '1', 'use_assistants' => 'yes')), 'only the exact value');
	pg_assert_same(null, pg_user_permission_assistants_posted(array('use_assistants' => '1')), 'not drawn: left alone');
	pg_assert_same('', pg_user_permission_assistants_sql('set', array('use_assistants' => '0')), 'an API write keeps the value');

	// Drawn for every role: outside the rows a full role hides.
	$cards = pg_user_form_rights_cards('<rows>', '<assistants>');
	pg_assert_true(strpos($cards, '<assistants>') > strrpos($cards, '<rows>'), 'after the rights');
	pg_assert_contains('id="pg_permissions_assistants"', $cards, 'a card of its own');
	pg_assert_same(false, strpos(pg_user_form_rights_cards('<rows>'), 'pg_permissions_assistants'), 'no card without the row');

	foreach (array('add_user.php', 'edit_user.php', 'import_users.php') as $screen) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $screen);
		pg_assert_contains("pg_user_form_rights_cards(\$permission_ui['rows'], \$permission_ui['assistants'])", $source, $screen . ' draws the row');
		pg_assert_contains("'assistants' =>", $source, $screen . ' passes its state');
	}

	pg_assert_contains('$sql_assistants', assistant_right_test_body('includes/fn/user_write.php', 'pg_user_update'), 'Edit User saves it');
	pg_assert_contains('$sql_assistants_value', assistant_right_test_body('includes/fn/user_write.php', 'pg_user_create'), 'Add User saves it');
}

function test_assistant_right_import()
{
	pg_assert_same(1, pg_user_import_use_assistants('', true), 'an empty cell is on');
	pg_assert_same(1, pg_user_import_use_assistants('  ', true), 'a blank one too');
	pg_assert_same(0, pg_user_import_use_assistants('', false), 'an empty cell follows the form switched off');
	pg_assert_same(0, pg_user_import_use_assistants('no', true));
	pg_assert_same(0, pg_user_import_use_assistants('Hayır', true), 'Turkish');
	pg_assert_same(1, pg_user_import_use_assistants('Evet', false));
	pg_assert_same(1, pg_user_import_use_assistants('1', false));
	pg_assert_same(0, pg_user_import_use_assistants('0', true));

	pg_assert_true(pg_user_import_assistants_heading('useassistants'), 'use_assistants folded');
	pg_assert_true(pg_user_import_assistants_heading('mayuseassistants'));
	pg_assert_false(pg_user_import_assistants_heading('email'));

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/import_users.php');
	pg_assert_contains('unset($column_names[$use_assistants_key]);', $source, 'no contact field');
	pg_assert_contains('pg_user_import_use_assistants($import_cell($user_to_be_imported, $use_assistants_key), $form_assistants !== 0)', $source, 'each row its cell');

	$choices = pg_user_import_choices(array('role' => '3', 'use_assistants_drawn' => '1'));
	pg_assert_same('0', $choices['use_assistants'], 'a refused form keeps the switch off');
	pg_assert_same(null, pg_user_import_choices(array())['use_assistants'], 'a fresh form draws it on');
}

function test_assistant_right_site_api()
{
	$schema = api_user_permissions_schema();
	pg_assert_same('boolean', $schema['use_assistants'] ?? null, 'listed among the rights');
	pg_assert_false(in_array('use_assistants', api_user_permissions_offered(array('forms' => true, 'calendars' => true, 'ecommerce' => true, 'offline_payment' => true, 'erp' => true, 'erp_readonly' => true, 'workspace' => true, 'workspace_replies' => true)), true), 'never written');

	pg_assert_false(api_user_permissions_present(array('use_assistants' => '0'))['use_assistants'], 'switched off');
	pg_assert_true(api_user_permissions_present(array('use_assistants' => '1'))['use_assistants'], 'on');
	pg_assert_true(api_user_permissions_present(array())['use_assistants'], 'on before the column exists');

	pg_assert_contains('user.use_assistants', api_users_select_sql(api_user_optional_columns(array('assistants' => true))), 'read once the column is there');
	pg_assert_same(false, strpos(api_users_select_sql(api_user_optional_columns(array())), 'use_assistants'), 'never named before');
}
