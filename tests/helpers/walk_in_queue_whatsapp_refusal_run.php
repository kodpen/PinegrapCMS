<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Why a walk-in queue sends no WhatsApp message (pg_waiting_whatsapp_refusal())
 * on sites set up in different ways: the queue's and the messages' modules
 * are the site's own, the account and its templates are stood in for. A
 * process of its own, because the test runner has the real functions. Prints
 * one JSON object tests/walk_in_queue_notice_roads_test.php reads.
 * Usage: php walk_in_queue_whatsapp_refusal_run.php
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

// A notice of a newer PHP must not stand before the JSON.
error_reporting(E_ALL & ~E_DEPRECATED);
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

$site = array();

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_demo() { return $GLOBALS['site']['demo']; }
function pg_connect_schema_ready() { return true; }
function pg_connect_app($key) { return array('options' => array('events' => $GLOBALS['site']['events'])); }
function pg_whatsapp_queue_ready() { return true; }
function pg_whatsapp_ready() { return $GLOBALS['site']['ready']; }
function pg_whatsapp_template_find($name, $language)
{
	$template = $GLOBALS['site']['templates'][$name] ?? null;

	return is_array($template) ? $template + array('parameter_format' => '', 'components' => array(array('type' => 'BODY', 'text' => 'Your number is up.')), 'offer' => '') : null;
}

foreach (array('whatsapp_messages', 'walk_in_queue_tickets') as $module) {
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
	eval('?>' . preg_replace('~require_once\(PG_FUNCTIONS_DIR \. \'/includes/fn/whatsapp(?:_messages)?\.php\'\);~', '', $source));
}

/**
 * The answer on one site.
 *
 * @param array      $on_site demo, ready, events (event => template name)
 * @param array|null $kinds   the notices asked about, null for the standard
 * @return string
 */
function test_refusal($on_site, $kinds = null)
{
	global $site;

	$events = array();

	foreach ($on_site['events'] ?? array() as $event => $template) {
		$events[$event] = array('on' => 1, 'template' => $template . '|en', 'vars' => array());
	}

	$site = array('events' => $events) + $on_site + array('demo' => false, 'ready' => true, 'templates' => array(
		'utility'   => array('status' => 'APPROVED', 'category' => 'UTILITY'),
		'marketing' => array('status' => 'APPROVED', 'category' => 'marketing'),
		'paused'    => array('status' => 'PAUSED', 'category' => 'UTILITY'),
	));

	return ($kinds === null) ? pg_waiting_whatsapp_refusal() : pg_waiting_whatsapp_refusal($kinds);
}

echo json_encode(array(
	'demo'         => test_refusal(array('demo' => true, 'events' => array('queue_called' => 'utility'))),
	'not_set_up'   => test_refusal(array('ready' => false, 'events' => array('queue_called' => 'utility'))),
	'no_template'  => test_refusal(array()),
	'other_event'  => test_refusal(array('events' => array('order_received' => 'utility'))),
	'marketing'    => test_refusal(array('events' => array('queue_taken' => 'marketing', 'queue_ahead' => 'marketing', 'queue_called' => 'marketing'))),
	'paused'       => test_refusal(array('events' => array('queue_called' => 'paused'))),
	'gone'         => test_refusal(array('events' => array('queue_called' => 'deleted'))),
	'one_can_go'   => test_refusal(array('events' => array('queue_taken' => 'marketing', 'queue_called' => 'utility'))),
	'not_that_one' => test_refusal(array('events' => array('queue_taken' => 'utility')), array('called')),
));
