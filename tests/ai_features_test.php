<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the groups of AI features and the assistant each runs with
 * (includes/fn/ai_features.php): the stored choice made fit and read, a call
 * held under the chosen model assistant and let go after, a removed
 * assistant that fails rather than falls to Pinegrap AI, a call inside an
 * assistant's own request that stays its, and every pg_ai_chat() call under
 * pinegrap/ naming its group.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/engine_ai.php');

// A function's source, without its line comments.
function ai_features_test_source($function)
{
	$reflection = new ReflectionFunction($function);
	$lines = file($reflection->getFileName());

	return preg_replace('~^\s*//.*$~m', '', implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1)));
}

// A model assistant's row as ws_model_agent_row() reads it.
function ai_features_test_agent($id = 7, $model = 'gemini-2.5-flash')
{
	return array('id' => $id, 'kind' => 'model', 'handle' => 'helper' . $id, 'name' => 'Helper ' . $id, 'provider' => 'gemini', 'model' => $model, 'app_id' => 8, 'status' => 'active');
}

function test_ai_features_group_keys()
{
	$groups = pg_ai_feature_groups();
	pg_assert_same(array('build', 'write', 'translate', 'mail', 'workspace', 'flows'), array_keys($groups));

	foreach ($groups as $key => $group) {
		pg_assert_true(preg_match('/^[a-z]{1,16}$/', $key) === 1, $key . ' is a short key');
		pg_assert_true($key !== 'all', 'no group is called all');
		pg_assert_true(($group['label'] !== '') && ($group['covers'] !== ''), $key . ' has a label and a line');
	}
}

function test_ai_features_choice_clean()
{
	$groups = pg_ai_feature_groups();

	pg_assert_same(array(), pg_ai_feature_choice_clean('nope', $groups, array(7)));
	pg_assert_same(array(), pg_ai_feature_choice_clean(array('all' => 'ai'), $groups, array(7)), 'ai under all is the default');
	pg_assert_same(array('write' => 'ai'), pg_ai_feature_choice_clean(array('write' => 'ai'), $groups, array(7)), 'a group set back to Pinegrap AI under another all');
	pg_assert_same(array('all' => 'model:7', 'build' => 'model:9'), pg_ai_feature_choice_clean(array('build' => 'model:9', 'all' => 'model:7'), $groups, array('7', 9)), 'stored in the list\'s order');
	pg_assert_same(array(), pg_ai_feature_choice_clean(array('build' => 'model:8', 'other' => 'ai', 'mail' => 'claude', 'flows' => 'model:07', 'write' => array('ai')), $groups, array(7)), 'unknown ids, keys and values are dropped');
}

function test_ai_features_choice()
{
	pg_assert_same('ai', pg_ai_feature_choice(array(), 'build'), 'nothing stored: Pinegrap AI');
	pg_assert_same('ai', pg_ai_feature_choice(null, 'build'));
	pg_assert_same('model:7', pg_ai_feature_choice(array('all' => 'model:7'), 'build'), 'a group never touched follows all');
	pg_assert_same('ai', pg_ai_feature_choice(array('all' => 'model:7', 'build' => 'ai'), 'build'), 'its own value');
	pg_assert_same('model:9', pg_ai_feature_choice(array('all' => 'model:7', 'build' => 'model:9'), 'build'));
	pg_assert_same('model:7', pg_ai_feature_choice(array('all' => 'model:7', 'build' => 'nope'), 'build'), 'a bad own value follows all');
	pg_assert_same('ai', pg_ai_feature_choice(array('all' => 'claude'), 'build'));
}

// A group given to a model assistant: the call runs with its row held, so
// ws_ai_http() goes to ws_model_http() with its model; after the call
// Pinegrap AI's config is back.
function test_ai_features_run_under_model_assistant()
{
	$agent = ai_features_test_agent();
	$seen = array();

	$reply = pg_ai_feature_run('write', function () use (&$seen) {
		$running = ws_model_running();
		$config = ws_model_config_over(array('enabled' => false, 'app_id' => 1, 'model' => 'pinegrap', 'error' => '', 'hold_until' => 0), $running);
		$seen = array('id' => $running ? (int) $running['id'] : 0, 'model' => $config['model'], 'app' => $config['app_id']);

		return array('ok' => true, 'text' => 'done', 'error' => '');
	}, array('kind' => 'model', 'id' => 7, 'row' => $agent));

	pg_assert_same(array('ok' => true, 'text' => 'done', 'error' => ''), $reply);
	pg_assert_same(array('id' => 7, 'model' => 'gemini-2.5-flash', 'app' => 8), $seen, 'the assistant\'s model and application');
	pg_assert_same(null, ws_model_running(), 'let go after');
	pg_assert_true(ws_ai_config()['model'] !== 'gemini-2.5-flash', 'Pinegrap AI\'s config again');
	pg_assert_contains('$running ? ws_model_config_over($config, $running) : $config', ai_features_test_source('ws_ai_config'), 'the config is made over from the held row on every read, never cached');

	$source = ai_features_test_source('ws_ai_http');
	pg_assert_true(strpos($source, 'ws_model_http($running') < strpos($source, 'ws_ai_license_key()'), 'a held row sends the call to ws_model_http()');
}

function test_ai_features_run_lets_go_when_it_throws()
{
	$caught = false;

	try {
		pg_ai_feature_run('build', function () {
			throw new RuntimeException('cut');
		}, array('kind' => 'model', 'id' => 7, 'row' => ai_features_test_agent()));
	} catch (RuntimeException $e) {
		$caught = true;
	}

	pg_assert_true($caught, 'the exception goes on');
	pg_assert_same(null, ws_model_running(), 'and the row is let go');
}

function test_ai_features_gone_calls_nothing()
{
	$called = false;

	$reply = pg_ai_feature_run('build', function () use (&$called) {
		$called = true;

		return array('ok' => true, 'text' => '', 'error' => '');
	}, array('kind' => 'gone', 'id' => 7, 'row' => null));

	pg_assert_false($called, 'nothing is called, never Pinegrap AI instead');
	pg_assert_false($reply['ok']);
	pg_assert_same(pg_ai_feature_gone_sentence(), $reply['error']);
	pg_assert_same(null, ws_model_running());
}

function test_ai_features_pinegrap_ai_holds_nothing()
{
	$seen = 'unset';

	pg_ai_feature_run('mail', function () use (&$seen) {
		$seen = ws_model_running();

		return array('ok' => true, 'text' => '', 'error' => '');
	}, array('kind' => 'ai', 'id' => 0, 'row' => null));

	pg_assert_same(null, $seen);
}

// Inside an assistant's own request the call stays that assistant's,
// whatever the group is given to, and the request's row is not let go.
function test_ai_features_inside_running_request_stays()
{
	$own = ai_features_test_agent(3, 'own-model');
	ws_model_running($own);

	try {
		$seen = 0;

		foreach (array(array('kind' => 'model', 'id' => 7, 'row' => ai_features_test_agent()), array('kind' => 'gone', 'id' => 9, 'row' => null), array('kind' => 'ai', 'id' => 0, 'row' => null)) as $assistant) {
			$reply = pg_ai_feature_run('write', function () use (&$seen) {
				$seen = (int) ws_model_running()['id'];

				return array('ok' => true, 'text' => '', 'error' => '');
			}, $assistant);

			pg_assert_true($reply['ok'], $assistant['kind'] . ': runs');
			pg_assert_same(3, $seen, $assistant['kind'] . ': the running assistant answers');
			pg_assert_same(3, (int) ws_model_running()['id'], $assistant['kind'] . ': still held after');
		}
	} finally {
		ws_model_running(null);
	}
}

function test_ai_features_chat_passes_through_the_group()
{
	$source = ai_features_test_source('pg_ai_chat');
	pg_assert_contains("\$options['feature']", $source);
	pg_assert_contains('pg_ai_feature_run($feature', $source);
	pg_assert_contains('pg_ai_chat_call(', $source);

	$bulk = ai_features_test_source('ws_bulk_generate');
	pg_assert_contains("pg_ai_feature_problem('workspace')", $bulk, 'the gate asks the chosen assistant');
	pg_assert_false(strpos($bulk, 'ws_ai_ready(') !== false, 'not the cached readiness of Pinegrap AI');
	pg_assert_contains("pg_ai_feature_enter('workspace')", $bulk);
	pg_assert_contains('pg_ai_feature_leave($token)', $bulk);
	pg_assert_true(strpos($bulk, 'finally') !== false, 'let go also when the call throws');

	$problem = ai_features_test_source('pg_ai_feature_problem');
	pg_assert_false(strpos($problem, 'ws_ai_ready(') !== false, 'no cached readiness');
}

// Every pg_ai_chat() call under pinegrap/ names a group of
// pg_ai_feature_groups(); a call without one runs with Pinegrap AI, so a new
// feature cannot slip past the site's choice.
function test_ai_features_every_chat_call_names_its_group()
{
	$groups = pg_ai_feature_groups();
	// path => reason, for a call left without a group on purpose.
	$exceptions = array(
		'includes/translate/engine_ai.php#pg_ai_chat' => 'the definition',
	);
	$root = PG_FUNCTIONS_DIR;
	$found = 0;
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		if (substr($file->getFilename(), -4) !== '.php') {
			continue;
		}

		$code = file_get_contents($file->getPathname());

		if (strpos($code, 'pg_ai_chat') === false) {
			continue;
		}

		$path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
		$tokens = token_get_all($code);
		$count = count($tokens);

		for ($i = 0; $i < $count; $i++) {
			if (!is_array($tokens[$i]) || ($tokens[$i][0] !== T_STRING) || ($tokens[$i][1] !== 'pg_ai_chat')) {
				continue;
			}

			$before = $i - 1;

			while (($before >= 0) && is_array($tokens[$before]) && ($tokens[$before][0] === T_WHITESPACE)) {
				$before--;
			}

			if (($before >= 0) && is_array($tokens[$before]) && ($tokens[$before][0] === T_FUNCTION)) {
				pg_assert_true(isset($exceptions[$path . '#pg_ai_chat']), $path . ': the definition sits where it is listed');
				continue;
			}

			// The call's arguments, up to its closing parenthesis.
			$depth = 0;
			$args = '';

			for ($j = $i + 1; $j < $count; $j++) {
				$text = is_array($tokens[$j]) ? $tokens[$j][1] : $tokens[$j];

				if (is_array($tokens[$j]) && in_array($tokens[$j][0], array(T_COMMENT, T_DOC_COMMENT), true)) {
					continue;
				}

				if ($text === '(') {
					$depth++;
				} elseif ($text === ')') {
					$depth--;
				}

				$args .= $text;

				if ($depth === 0) {
					break;
				}
			}

			$line = is_array($tokens[$i]) ? $tokens[$i][2] : 0;
			$found++;
			$named = (preg_match("~'feature'\\s*=>\\s*'([a-z]+)'~", $args, $match) === 1);
			pg_assert_true($named, $path . ':' . $line . ' names its group');

			if ($named) {
				pg_assert_true(isset($groups[$match[1]]), $path . ':' . $line . ' names a known group (' . $match[1] . ')');
			}
		}
	}

	pg_assert_same(12, $found, 'the twelve calls of the census');
}
