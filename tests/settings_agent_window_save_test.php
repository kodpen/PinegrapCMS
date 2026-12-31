<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings › Assistants and agents: an agent changed in its drawer is
 * written by the settings window's Save too. The mark of what each agent was
 * drawn with says which were changed; what somebody else changed meanwhile is
 * kept, and a field changed by both is refused. The mark is compared with the
 * form as it is drawn, so an agent nobody touched is never written.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agents_settings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_add.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_setup.php');

if (is_file(PG_FUNCTIONS_DIR . '/includes/workspace/agent_window_save.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_window_save.php');
}

function settings_agent_window_save_test_agent($over = array())
{
	return ws_agent_shape($over + array('id' => 5, 'kind' => 'app', 'handle' => 'helper', 'name' => 'Helper', 'role' => '', 'duty' => "Keep the board.\nAnswer briefly.", 'app_id' => 3,
		'status' => 'active', 'door_kind' => 'push', 'door_url' => 'https://hooks.example/a', 'wake_every' => 30, 'wake_note' => 'Look', 'hourly_max' => 20, 'context_size' => 200000));
}

// What a browser posts of an agent's form as it is drawn: field => value.
function settings_agent_window_save_test_posted($html, $id)
{
	$page = new DOMDocument();
	@$page->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>');
	$posted = array();

	foreach ((new DOMXPath($page))->query('//input|//select|//textarea') as $control) {
		if (!preg_match('/^ws_agent\[' . $id . '\]\[([a-z_]+)\]$/', $control->getAttribute('name'), $name)) {
			continue;
		}

		if ($control->nodeName === 'select') {
			$value = null;

			foreach ($control->getElementsByTagName('option') as $option) {
				$value = (($value === null) || $option->hasAttribute('selected')) ? $option->getAttribute('value') : $value;
			}

			$posted[$name[1]] = (string) $value;
		} elseif ($control->nodeName === 'textarea') {
			// A browser posts a line's end as CR LF.
			$posted[$name[1]] = str_replace("\n", "\r\n", $control->textContent);
		} elseif (!in_array($control->getAttribute('type'), array('radio', 'checkbox'), true) || $control->hasAttribute('checked')) {
			$posted[$name[1]] = $control->getAttribute('value');
		}
	}

	return $posted;
}

function settings_agent_window_save_test_merge($now, $change, $was = null)
{
	$was = ($was === null) ? $now : $was;

	return ws_agent_window_merge($change + $was, json_decode(ws_agent_window_mark($was), true), $now);
}

function test_settings_agent_window_save_untouched_form_is_unchanged()
{
	$agents = array(
		'an application\'s with a push door' => settings_agent_window_save_test_agent(),
		'one that waits on its queue, its old address kept' => settings_agent_window_save_test_agent(array('door_kind' => 'poll')),
		'one with nothing written' => settings_agent_window_save_test_agent(array('duty' => '', 'wake_note' => '', 'wake_every' => 0, 'context_size' => 0, 'hourly_max' => 0, 'app_id' => 0, 'door_url' => '', 'door_kind' => 'poll')),
		'a model\'s' => settings_agent_window_save_test_agent(array('kind' => 'model', 'provider' => 'openai', 'model' => 'gpt-x', 'door_kind' => 'poll', 'door_url' => '')),
		'a model at an address of its own' => settings_agent_window_save_test_agent(array('kind' => 'model', 'provider' => 'azure', 'model' => 'gpt-x', 'door_kind' => 'poll', 'door_url' => 'https://x.openai.azure.com/openai/v1')),
		'a model whose service is no longer offered' => settings_agent_window_save_test_agent(array('kind' => 'model', 'provider' => 'gone', 'model' => 'm')),
		'Claude\'s' => settings_agent_window_save_test_agent(array('kind' => 'claude', 'handle' => 'claude', 'app_id' => 0)),
		'a new one' => null,
	);

	foreach ($agents as $which => $agent) {
		$posted = settings_agent_window_save_test_posted(ws_agents_settings_form($agent, array(array('id' => 3, 'name' => 'Board', 'status' => 'active')), true, 'f'), $agent ? 5 : 0);
		$drawn = ws_agent_window_drawn($agent);

		pg_assert_true(isset($posted['handle'], $posted['name'], $posted['wake_every']), $which . ': the form is read');
		pg_assert_same(array(), array_diff(array_keys($posted), array_keys($drawn), array('key', 'door_secret')), $which . ': every field of the form is in the mark');
		pg_assert_same(array(), ws_agent_window_merge($posted, json_decode(ws_agent_window_mark($drawn), true), $drawn)['own'], $which . ' form, posted as drawn, holds no change');
	}
}

function test_settings_agent_window_save_mark_holds_no_value()
{
	$mark = ws_agent_window_mark(ws_agent_window_drawn(settings_agent_window_save_test_agent()) + array('door_secret' => 'cipher:iv'));

	foreach (array('helper', 'hooks.example', 'cipher', 'Keep') as $value) {
		pg_assert_false(strpos($mark, $value) !== false, 'the mark says nothing of ' . $value);
	}
}

function test_settings_agent_window_save_keeps_what_another_changed()
{
	$was = ws_agent_window_drawn(settings_agent_window_save_test_agent());
	$now = array('wake_note' => 'Theirs') + $was;

	$merged = settings_agent_window_save_test_merge($now, array('name' => 'Mine'), $was);
	pg_assert_same(array('name'), $merged['own']);
	pg_assert_same('', $merged['clash']);
	pg_assert_same('Mine', $merged['source']['name'], 'what was typed here');
	pg_assert_same('Theirs', $merged['source']['wake_note'], 'and what the other wrote');

	$merged = settings_agent_window_save_test_merge($now, array('wake_note' => 'Mine'), $was);
	pg_assert_same('wake_note', $merged['clash'], 'both changed it');

	$merged = settings_agent_window_save_test_merge($now, array('wake_note' => 'Theirs'), $was);
	pg_assert_same(array(), $merged['own'], 'both changed it alike: nothing is left to write');
	pg_assert_same('', $merged['clash']);
}

function test_settings_agent_window_save_door_and_model_go_whole()
{
	$was = ws_agent_window_drawn(settings_agent_window_save_test_agent()) + array('door_secret' => 'a:1');
	$poll = array('door_kind' => 'poll', 'door_url' => '') + $was;

	pg_assert_same('door_url', settings_agent_window_save_test_merge($poll, array('door_url' => 'https://hooks.example/b', 'door_secret' => ''), $was)['clash'], 'an address typed for a door the other turned to Poll');
	pg_assert_same('door_secret', settings_agent_window_save_test_merge(array('door_url' => 'https://hooks.example/c') + $was, array('door_secret' => 'new'), $was)['clash'], 'a token typed for the address that was there');
	pg_assert_same('door_secret', settings_agent_window_save_test_merge(array('door_secret' => 'b:2') + $was, array('door_secret' => 'new'), $was)['clash'], 'a token both typed');

	$merged = settings_agent_window_save_test_merge($was, array('door_secret' => 'new'), $was);
	pg_assert_same(array('door_secret'), $merged['own'], 'a typed token is a change');
	pg_assert_same('new', $merged['source']['door_secret']);
	pg_assert_same(array('door_secret'), settings_agent_window_save_test_merge($was, array('door_secret' => '', 'door_secret_clear' => '1'), $was)['own'], 'so is taking it away');
	pg_assert_same('', settings_agent_window_save_test_merge(array('door_secret' => 'b:2') + $was, array('door_secret' => '', 'name' => 'Mine'), $was)['clash'], 'one the other replaced stays');

	$was = ws_agent_window_drawn(settings_agent_window_save_test_agent(array('kind' => 'model', 'provider' => 'openai', 'model' => 'a'))) + array('key' => '');
	pg_assert_same('model', settings_agent_window_save_test_merge(array('provider' => 'azure') + $was, array('model' => 'b', 'key' => ''), $was)['clash'], 'a model typed for the service that was there');
}

function test_settings_agent_window_save_which_were_touched()
{
	$drawn = ws_agent_window_drawn(settings_agent_window_save_test_agent());
	$fresh = ws_agent_window_drawn(null);
	$post = array(
		'ws_agent' => array(5 => $drawn, 6 => array('name' => 'New') + $drawn, 7 => array('name' => 'New') + $drawn, 8 => array('name' => 'New') + $drawn, 0 => array('kind' => 'model') + $fresh),
		'ws_agent_was' => array(5 => ws_agent_window_mark($drawn), 6 => ws_agent_window_mark($drawn), 7 => ws_agent_window_mark($drawn), 0 => ws_agent_window_mark($fresh)),
	);

	pg_assert_same(array(6), ws_agent_window_sent($post, null, 7), 'the changed one; not one untouched, about to be deleted, without a mark, or an Add window only looked at');
	pg_assert_same(array(5, 6, 7), ws_agent_window_sent($post, 5, null), 'the pressed one first, changed or not');
	pg_assert_same(array(8, 6, 7), ws_agent_window_sent($post, 8, null), 'a form without a mark saves by its own button');

	$post['ws_agent'][0]['name'] = 'Started';
	pg_assert_true(in_array(0, ws_agent_window_sent($post, null, null), true), 'a new one something was written in');

	pg_assert_same(array(), ws_agent_window_sent(array(), null, null));
	pg_assert_same(array(), ws_agent_window_sent(array('ws_agent' => 'x', 'ws_agent_was' => array(5 => array('x'))), null, null), 'a made-up post');
	pg_assert_same(array(), ws_agent_window_sent(array('ws_agent' => array(5 => $drawn), 'ws_agent_was' => array(5 => 'x')), null, null), 'a mark that cannot be read');
}

function test_settings_agent_window_save_two_in_one_save()
{
	$checked = function ($id, $handle, $kind, $app) {
		return array('ok' => true, 'values' => array('handle' => $handle, 'kind' => $kind, 'app_id' => $app));
	};

	pg_assert_same(null, ws_agent_window_double(array(5 => $checked(5, 'a', 'app', 1), 6 => $checked(6, 'b', 'app', 2))));
	pg_assert_same(array('id' => 6, 'field' => 'handle'), array_slice(ws_agent_window_double(array(5 => $checked(5, 'a', 'app', 1), 6 => $checked(6, 'a', 'model', 2))), 0, 2), 'one handle given to both');
	pg_assert_same(array('id' => 6, 'field' => 'app_id'), array_slice(ws_agent_window_double(array(5 => $checked(5, 'a', 'app', 1), 6 => $checked(6, 'b', 'app', 1))), 0, 2), 'one application given to both');
	pg_assert_same(null, ws_agent_window_double(array(5 => $checked(5, 'a', 'app', 0), 6 => $checked(6, 'b', 'app', 0))), 'two whose application is made by the save');
}

function test_settings_agent_window_save_module()
{
	$save = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/workspace_assistants.save.php');
	$check = strpos($save, 'ws_agent_window_check(');

	pg_assert_true(($check !== false) && ($check < strpos($save, 'ws_claude_settings_save($ws_claude')), 'every agent is checked before anything is written');
	pg_assert_contains("pg_settings_drawer_refused('pgset-ws-agent-' .", $save, 'a refused one\'s drawer opens');
	pg_assert_contains("'ws_agent_was' => 1,", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/registry.php'), 'the marks come through');

	$form = ws_agents_settings_form(settings_agent_window_save_test_agent(), array(array('id' => 3, 'name' => 'Board', 'status' => 'active')), false, 'f');
	pg_assert_false(strpos($form, 'ws_agent_was') !== false, 'no mark for a person who may not change it');

	pg_assert_contains('data-ws-add-cancel', ws_assistants_add_foot_html('start', 'start', '', true), 'Cancel of the Add window empties its form');
	pg_assert_contains("closest('#pgset-ws-agent-0 [data-ws-add-cancel]')", ws_model_setup_script());
}
