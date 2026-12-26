<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs changes of the store's settings through ws_ai_setting_prepare() and
 * ws_ai_setting_check() and prints what each gives as JSON.
 *
 * Not a test file: tests/workspace_ai_store_setting_kinds_test.php runs it
 * as a process of its own, because the check needs the real files of
 * includes/api/ and other test files declare stand-ins for some of their
 * functions. The cases come as JSON in the first
 * argument: kind, action, record, values.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_TEST_RUNNER', true);
// The API's files beside the OAuth server load only in a started site.
define('PG_INIT_LOADED', true);

require_once(dirname(dirname(__DIR__)) . '/pinegrap/functions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

$out = array();

foreach ((array) json_decode((string) $argv[1], true) as $case) {
	list($kind, $action, $record, $values) = $case;

	// The rate and named taxes of a tax zone as the route reads them over what
	// the zone has: record is [rate, taxes].
	if ($kind === 'tax_zone_taxes') {
		$out[] = ws_ai_setting_call(function () use ($record, $values) {
			return api_store_tax_zone_taxes($values, $record[0], $record[1]);
		});

		continue;
	}

	$out[] = ($action === 'create')
		? ws_ai_setting_prepare($kind, null, $values, 7)
		: array('value' => null, 'error' => ws_ai_setting_check(array('id' => 7), $kind, $action, $record, $values));
}

echo '@@RESULT@@' . json_encode(array('cases' => $out, 'capturing' => api_send_capture()));
