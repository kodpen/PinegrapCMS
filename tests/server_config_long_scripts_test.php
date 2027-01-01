<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The rule for long jobs under LiteSpeed (#24268): the scripts it names are
 * compared with the calls of pg_ignore_user_abort() in the code, and the two
 * LiteSpeed rules are missing only on a site LiteSpeed serves.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Each included file that calls it => the addresses that bring it, or '' for
// work that starts once the answer has gone (pg_finish_request()) or belongs
// to a visitor's page (router.php, get_file.php), which the rule leaves out.
function server_config_long_scripts_test_doors()
{
	return array(
		'includes/fn/base_move_door.php'                     => 'edit_currency job',
		'includes/fn/comment_announce.php'                   => 'job integration',
		'includes/fn/ecommerce.php'                          => '',
		'includes/fn/form_account_mails.php'                 => '',
		'includes/fn/link_request.php'                       => '',
		'includes/fn/list_import_run.php'                    => 'import_contacts import_users import_submitted_forms import_products import_key_codes',
		'includes/fn/order_auto_receipt.php'                 => '',
		'includes/fn/order_export.php'                       => 'view_orders',
		'includes/fn/order_payments_file.php'                => 'import_payments',
		'includes/fn/privacy_erase_state.php'                => 'privacy_erase job',
		'includes/fn/record_import.php'                      => 'import_submitted_forms job',
		'includes/fn/reseal.php'                             => 'settings_security api_settings',
		'includes/fn/server_rules_ask.php'                   => 'api install',
		'includes/fn/sms_codes.php'                          => '',
		'includes/fn/submitted_form_list_edit.php'           => 'view_submitted_forms',
		'includes/fn/update.php'                             => 'api',
		'includes/fn/video_frame.php'                        => '',
		'includes/fn/visitor_retention.php'                  => 'database_engine job api',
		'includes/image_engine.php'                          => '',
		'includes/migrations/runner.php'                     => 'install',
		'includes/panel/software.php'                        => 'api',
		'includes/workspace/ai.php'                          => 'api integration job',
		'includes/workspace/ai_later.php'                    => '',
		'includes/workspace/assist_jobs.php'                 => '',
		'includes/workspace/assist_notes.php'                => '',
		'includes/workspace/assistant_conversation_delete.php' => 'api workspace_recurring_job',
		'includes/workspace/assistant_talk_pieces.php'       => 'api',
		'includes/workspace/assistant_talk_short.php'        => 'api',
		'includes/workspace/flow_ai_box.php'                 => '',
		'includes/workspace/mail_triage.php'                 => '',
		'includes/workspace/mcp_agent.php'                   => 'api integration mcp',
		'includes/workspace/model_agents.php'                => 'api integration mcp',
		'includes/workspace/model_test_run.php'              => 'api',
		'includes/workspace/voice.php'                       => 'api job',
	);
}

// The product's own files that call it, by path.
function server_config_long_scripts_test_callers()
{
	$callers = array();
	$files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS),
		function ($item) {
			return !$item->isDir() || !in_array($item->getFilename(), array('data', 'assets', 'vendor', 'lib', 'local'), true);
		}
	));

	foreach ($files as $file) {
		if ($file->getExtension() !== 'php') {
			continue;
		}

		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if (($path !== 'includes/fn/ini_set.php') && preg_match('/^(?!\s*(\/\/|\*|#)).*(?<!function )\bpg_ignore_user_abort\(/m', (string) file_get_contents($file->getPathname()))) {
			$callers[] = $path;
		}
	}

	sort($callers);

	return $callers;
}

function test_server_config_long_scripts_list_follows_the_code()
{
	$named = pg_server_config_long_scripts();
	$doors = server_config_long_scripts_test_doors();
	$wanted = array();
	$included = array();

	foreach (server_config_long_scripts_test_callers() as $path) {
		if (strpos($path, '/') === false) {
			$wanted[] = basename($path, '.php');
			continue;
		}

		$included[] = $path;
		pg_assert_true(isset($doors[$path]), $path . ' calls pg_ignore_user_abort(): name the scripts that bring it');
	}

	pg_assert_same(array(), array_values(array_diff(array_keys($doors), $included)), 'files that no longer call it');

	foreach ($doors as $scripts) {
		$wanted = array_merge($wanted, ($scripts === '') ? array() : explode(' ', $scripts));
	}

	$wanted = array_values(array_diff(array_unique($wanted), array('install')));
	sort($wanted);

	$sorted = $named;
	sort($sorted);
	pg_assert_same($wanted, $sorted);

	foreach ($named as $script) {
		pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/' . $script . '.php'), $script . '.php exists');
	}
}

function test_server_config_long_scripts_rule_matches_its_scripts_alone()
{
	$default = pg_server_config_default('apache');
	pg_assert_same(1, preg_match('/<IfModule LiteSpeed>\nRewriteRule (\S+) - \[E=noabort:1,E=noconntimeout:1\]\n<\/IfModule>/', $default, $found));
	$rule = '#' . $found[1] . '#';

	foreach (array('pinegrap/job.php', 'shop/api.php', 'pinegrap/integration.php/products', 'pinegrap/install/', 'pinegrap/install/index.php') as $address) {
		pg_assert_same(1, preg_match($rule, $address), $address);
	}

	foreach (array('pinegrap/router.php', 'pinegrap/get_file.php', 'about', 'pinegrap/rest_api.php', 'pinegrap/api_docs.php', 'install-guide') as $address) {
		pg_assert_same(0, preg_match($rule, $address), $address);
	}

	pg_assert_true(strpos($default, '# pg-long-scripts') < strpos($default, 'RewriteCond %{REQUEST_FILENAME} !-f'), 'above the router rule');
}

function test_server_config_leftovers_rule_is_the_same_list()
{
	$default = pg_server_config_default('apache');
	pg_assert_contains('RewriteRule \\.(' . implode('|', pg_server_config_refused_extensions('apache')) . ')$ - [F,L]', $default);
	pg_assert_same(1, preg_match('/^RewriteRule (\S*well-known\S*) - \[F,L\]$/m', $default, $found));
	pg_assert_same(1, preg_match('#' . $found[1] . '#', 'folder/.hidden'));
	pg_assert_same(0, preg_match('#' . $found[1] . '#', '.well-known'));
	pg_assert_same(0, preg_match('#' . $found[1] . '#', '.well-known/oauth-authorization-server'));
	pg_assert_same(0, preg_match('#' . $found[1] . '#', 'photo.jpg'));
}

// An Apache site is not told that a rule for LiteSpeed is missing.
function test_server_config_litespeed_rules_are_missing_under_litespeed_alone()
{
	$server = $_SERVER;
	$only = function () {
		$keys = array();
		foreach (pg_server_config_blocks('apache') as $block) {
			if (isset($block['only'])) {
				$keys[$block['key']] = $block['level'];
			}
		}
		return $keys;
	};

	try {
		$_SERVER['SERVER_SOFTWARE'] = 'Apache/2.4.58';
		unset($_SERVER['LSWS_EDITION']);
		pg_assert_false(pg_server_config_litespeed());
		pg_assert_same(array('leftovers' => 'recommended', 'long-scripts' => 'recommended'), $only());

		$_SERVER['SERVER_SOFTWARE'] = 'LiteSpeed';
		pg_assert_true(pg_server_config_litespeed());
		pg_assert_false(pg_server_config_openlitespeed());

		$_SERVER['LSWS_EDITION'] = 'Openlitespeed 1.9.6';
		pg_assert_true(pg_server_config_openlitespeed());
		pg_assert_same(array('leftovers' => 'required', 'long-scripts' => 'recommended'), $only());
	} finally {
		$_SERVER = $server;
	}
}
