<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Google translation while the service gives no answer: the first batch that
 * gets none ends the call, so an update does not wait 40 seconds for each
 * batch and its texts stay waiting.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

// Four texts of a batch each; $answers is array(status, body) per request.
function translate_google_down_test_run($answers)
{
	return pg_test_php_run('$answers = ' . var_export($answers, true) . ";\n" . <<<'PHP'
$dir = sys_get_temp_dir() . '/pggoogle' . getmypid();
mkdir($dir . '/includes/api/outbound', 0700, true);
file_put_contents($dir . '/includes/api/outbound/http.php', '<?php function api_http_request($method, $url, $options) {
	$GLOBALS["asked"]++;
	$answer = array_shift($GLOBALS["answers"]);
	return ($answer === null)
		? array("ok" => false, "status" => 0, "body" => "", "error" => "Operation timed out", "errno" => 28)
		: array("ok" => ($answer[0] === 200), "status" => $answer[0], "body" => $answer[1], "error" => "", "errno" => 0);
}');
define('PG_FUNCTIONS_DIR', $dir);
$GLOBALS['asked'] = 0;
$GLOBALS['answers'] = $answers;

function lang($text) { return $text; }
function pg_tr_google_key() { return 'key'; }
function pg_tr_keep_patterns() { return array(); }
function pg_tr_token_patterns() { return array('\^\^[^\^]+\^\^'); }

require $pg_dir . '/includes/translate/engine_google.php';

$texts = array();
foreach (array(1, 2, 3, 4) as $id) {
	$texts[$id] = str_repeat('word ', 4000);
}

$out = pg_tr_google_translate($texts, 'en', 'tr', $error, array(), $lasting);
unlink($dir . '/includes/api/outbound/http.php');
rmdir($dir . '/includes/api/outbound'); rmdir($dir . '/includes/api'); rmdir($dir . '/includes'); rmdir($dir);

echo json_encode(array('asked' => $GLOBALS['asked'], 'done' => count($out), 'error' => $error, 'lasting' => $lasting));
PHP
	);
}

function test_translate_google_down_stops_at_the_first_silence()
{
	$run = translate_google_down_test_run(array());

	if ($run === null) {
		return;
	}

	pg_assert_same(array('asked' => 1, 'done' => 0, 'error' => 'Operation timed out', 'lasting' => false), $run);
}

// A text Google refuses on its own must not keep the others back.
function test_translate_google_down_goes_on_past_a_refused_batch()
{
	$good = array(200, '{"data":{"translations":[{"translatedText":"kelime"}]}}');
	$run = translate_google_down_test_run(array(array(400, '{"error":{"message":"too long"}}'), $good, $good, $good));

	if ($run === null) {
		return;
	}

	pg_assert_same(4, isset($run['asked']) ? $run['asked'] : json_encode($run));
	pg_assert_same(3, $run['done']);
}
