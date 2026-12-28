<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The e-document of an invoice over the Site API (includes/erp/
 * api_edocument.php): sent, handed over and asked after through the invoice
 * screen's functions, run over the real service and İşbaşı driver with the
 * service itself stood in for (helpers/edoc_api_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/registry.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/isbasi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/parasut.php');

function edocument_api_run($steps, $more = array())
{
	$case = $more + array('autosend' => 1, 'steps' => $steps);
	$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/edoc_api_run.php') . ' ' . escapeshellarg(json_encode($case)) . ' 2>&1');
	$out = json_decode($text, true);
	pg_assert_true(is_array($out), 'the run answers: ' . mb_substr($text, 0, 600));

	return is_array($out) ? $out : array_fill(0, count($steps), array('answer' => array('status' => 0, 'code' => '?', 'message' => '', 'data' => array()), 'asked' => array(), 'logged' => array(), 'held' => 0, 'official' => 0, 'row' => array('edoc_status' => '', 'edoc_external_id' => '')));
}

function edocument_api_said($step)
{
	return array($step['answer']['status'], $step['answer']['code']);
}

function test_edocument_api_sends_once()
{
	$steps = edocument_api_run(array(array('get'), array('send', array(), true), array('send'), array('send'), array('refresh')));

	pg_assert_same(array(true, null, array()), array($steps[0]['answer']['data']['can_send'], $steps[0]['answer']['data']['send_refusal'], $steps[0]['asked']), 'the state asks no provider');
	pg_assert_same(array('sent', true, array(), 'none'), array($steps[1]['answer']['would'], $steps[1]['answer']['detail']['reaches_gib'], $steps[1]['asked'], $steps[1]['row']['edoc_status']), 'a dry run asks nothing and writes nothing');
	pg_assert_same(array(200, 'sent', '1966', 'REE2026000000172'), array($steps[2]['answer']['status'], $steps[2]['answer']['data']['status'], $steps[2]['answer']['data']['external_id'], $steps[2]['answer']['data']['gib_number']));
	pg_assert_same(3, count($steps[2]['logged']), 'the screen\'s two lines in the log, and the application\'s');
	pg_assert_same(array(array(409, 'edocument_already_sent'), array(), 1), array(edocument_api_said($steps[3]), $steps[3]['asked'], $steps[3]['held']));
	pg_assert_same(array(200, 'earchive'), array($steps[4]['answer']['status'], $steps[4]['answer']['data']['kind']));
}

function test_edocument_api_draft_then_hand_over()
{
	$steps = edocument_api_run(array(array('send', array('hand_over' => true)), array('send', array(), true), array('send'), array('send'), array('send', array('hand_over' => true)), array('send', array('hand_over' => true))), array('autosend' => 0));

	pg_assert_same(array(409, 'edocument_not_sendable'), edocument_api_said($steps[0]), 'nothing to hand over yet');
	pg_assert_same(false, $steps[1]['answer']['detail']['reaches_gib'], 'the rehearsal says it stays a draft');
	pg_assert_same(array('created', true, 0), array($steps[2]['answer']['data']['status'], $steps[2]['answer']['data']['can_hand_over'], $steps[2]['official']));
	pg_assert_same(array(array(409, 'edocument_held'), 1), array(edocument_api_said($steps[3]), $steps[3]['held']), 'no second draft');
	pg_assert_same(array('sent', 1), array($steps[4]['answer']['data']['status'], $steps[4]['official']));
	pg_assert_same(array(array(409, 'edocument_already_sent'), array()), array(edocument_api_said($steps[5]), $steps[5]['asked']));
}

// The invoice was written there and the answer never came: not a success,
// not a refusal, and not sent a second time until a person looked.
function test_edocument_api_unanswered_send()
{
	foreach (array('lost', 'down', 'no id') as $fault) {
		$steps = edocument_api_run(array(array('fault', $fault), array('send'), array('fault', ''), array('get'), array('send'), array('send', array(), true), array('send', array('confirm_unclear' => true))));

		pg_assert_same(array(array(409, 'edocument_unclear'), 'error'), array(edocument_api_said($steps[1]), $steps[1]['row']['edoc_status']), $fault);
		pg_assert_same('edocument_unclear', $steps[3]['answer']['data']['send_refusal'], $fault . ': the state says so');
		pg_assert_same(array(array(409, 'edocument_unclear'), array()), array(edocument_api_said($steps[4]), $steps[4]['asked']), $fault . ': not sent again');
		pg_assert_same(array(409, 'edocument_unclear'), edocument_api_said($steps[5]), $fault . ': the rehearsal too');
		pg_assert_same(200, $steps[6]['answer']['status'], $fault . ': sent once a person looked');
	}
}

function test_edocument_api_stopped_send()
{
	$steps = edocument_api_run(array(array('send'), array('sql', 'UPDATE erp_invoices SET updated_at = ' . time()), array('send')), array('invoice' => array('edoc_status' => 'sending', 'updated_at' => time() - 1000)));

	pg_assert_same(array(array(409, 'edocument_unclear'), array()), array(edocument_api_said($steps[0]), $steps[0]['asked']), 'a send that stopped before its answer');
	pg_assert_same(array(409, 'edocument_already_sent'), edocument_api_said($steps[2]), 'a send under way');
}

function test_edocument_api_refusal_is_certain()
{
	foreach (array('refused', 'login') as $fault) {
		$steps = edocument_api_run(array(array('fault', $fault), array('send'), array('fault', ''), array('send')));

		pg_assert_same(array(409, 'edocument_refused'), edocument_api_said($steps[1]), $fault);
		pg_assert_same(array(200, 1), array($steps[3]['answer']['status'], $steps[3]['held']), $fault . ': sent again without a confirmation');
	}
}

function test_edocument_api_hand_over_fails()
{
	$steps = edocument_api_run(array(array('fault', 'submit refused'), array('send'), array('fault', ''), array('send', array('hand_over' => true))));

	pg_assert_same(array(array(409, 'edocument_not_handed_over'), 'created', '1966'), array(edocument_api_said($steps[1]), $steps[1]['row']['edoc_status'], $steps[1]['row']['edoc_external_id']));
	pg_assert_same(array('sent', 1), array($steps[3]['answer']['data']['status'], $steps[3]['held']));

	// GİB took it and neither that nor the question after it was answered.
	$steps = edocument_api_run(array(array('fault', 'submit lost'), array('send'), array('refresh'), array('fault', ''), array('refresh')));

	pg_assert_same(array(array(409, 'edocument_unclear'), 'created', 1), array(edocument_api_said($steps[1]), $steps[1]['row']['edoc_status'], $steps[1]['official']));
	pg_assert_same(array(503, 'service_unavailable'), edocument_api_said($steps[2]));
	pg_assert_same('sent', $steps[4]['answer']['data']['status'], 'asking after it settles it');
}

// A hand-over that ended without an answer, or whose process died in the
// middle: GİB may have the document, so the next press asks first.
function test_edocument_hand_over_without_an_answer()
{
	foreach (array('submit lost', 'submit died') as $fault) {
		$steps = edocument_api_run(array(array('fault', $fault), array('send', array('hand_over' => true)), array('fault', ''), array('get'),
			array('send', array('hand_over' => true)), array('send', array('hand_over' => true), true), array('send', array('hand_over' => true, 'confirm_unclear' => true))),
			array('invoice' => array('edoc_status' => 'created', 'edoc_provider' => 'isbasi', 'edoc_external_id' => '1966')));

		pg_assert_same(array('created', true), array($steps[1]['row']['edoc_status'], strpos($steps[1]['row']['edoc_error'], '[?]') === 0), $fault . ': the row says it was begun');
		pg_assert_same(array(false, false), array($steps[3]['answer']['data']['can_hand_over'], strpos($steps[3]['answer']['data']['message'], '[?]')), $fault . ': the state says so, in words');
		pg_assert_same(array(array(409, 'edocument_unclear'), array()), array(edocument_api_said($steps[4]), $steps[4]['asked']), $fault . ': not handed over again');
		pg_assert_same(array(409, 'edocument_unclear'), edocument_api_said($steps[5]), $fault . ': the rehearsal too');
		pg_assert_same(array(200, 'sent', false), array($steps[6]['answer']['status'], $steps[6]['row']['edoc_status'], strpos($steps[6]['row']['edoc_error'], '[?]')), $fault . ': once a person looked');
	}

	pg_assert_same('[?]', $steps[1]['answer']['message'], 'the mark is on the row before the provider is asked');
}

function test_edocument_hand_over_settled_by_its_status()
{
	$steps = edocument_api_run(array(array('send'), array('sql', "UPDATE erp_invoices SET edoc_error = '[?]'"), array('refresh'), array('send', array('hand_over' => true))), array('autosend' => 0));

	pg_assert_same(array('created', false), array($steps[2]['row']['edoc_status'], strpos($steps[2]['row']['edoc_error'], '[?]')), 'the provider says it is still a draft');
	pg_assert_same(200, $steps[3]['answer']['status'], 'so it is handed over without a question');
}

// The list and the order's steps call the functions and cannot confirm.
function test_edocument_service_asks_by_itself()
{
	$draft = array('invoice' => array('edoc_status' => 'created', 'edoc_provider' => 'isbasi', 'edoc_external_id' => '1966', 'edoc_error' => '[?] timed out'));
	list($asked, $sent) = edocument_api_run(array(array('service', 'submit'), array('service', 'submit', true)), $draft);
	pg_assert_same(array(false, true, array(), '[?] timed out'), array($asked['answer']['success'], $asked['answer']['unclear'], $asked['asked'], $asked['row']['edoc_error']));
	pg_assert_same(true, $sent['answer']['success']);

	list($asked, $sent) = edocument_api_run(array(array('service', 'send'), array('service', 'send', true)), array('invoice' => array('edoc_status' => 'sending', 'updated_at' => time() - 1000)));
	pg_assert_same(array(false, true, array(), 'sending'), array($asked['answer']['success'], $asked['answer']['unclear'], $asked['asked'], $asked['row']['edoc_status']), 'a send whose process died');
	pg_assert_same(array(true, 1), array($sent['answer']['success'], $sent['held']));

	$steps = edocument_api_run(array(array('fault', 'lost'), array('service', 'send'), array('fault', ''), array('service', 'send'), array('service', 'send', true)));
	pg_assert_same(array(false, array(), 1), array($steps[3]['answer']['success'], $steps[3]['asked'], $steps[3]['held']), 'a send that got no answer');
	pg_assert_same(true, $steps[4]['answer']['success']);
}

function test_edocument_api_refuses_before_the_provider()
{
	$cases = array(
		array(array('invoice' => array('status' => 'draft')), 'edocument_not_sendable'),
		array(array('invoice' => array('status' => 'cancelled', 'edoc_status' => 'created', 'edoc_provider' => 'isbasi', 'edoc_external_id' => '5')), 'edocument_not_sendable'),
		array(array('invoice' => array('direction' => 'purchase')), 'edocument_not_sendable'),
		array(array('invoice' => array('doc_type' => 'return')), 'edocument_not_sendable'),
		array(array('invoice' => array('tax2_total' => 5)), 'edocument_not_sendable'),
		array(array('invoice' => array('account_address' => '')), 'edocument_incomplete'),
		array(array('line' => array('tax_rate' => '0.000', 'tax_total' => 0)), 'edocument_incomplete'),
	);

	foreach ($cases as $index => $case) {
		$steps = edocument_api_run(array(array('send', array(), true), array('send'), array('send', array('confirm_unclear' => true)), array('refresh')), $case[0]);

		pg_assert_same(array(array(409, $case[1]), array(409, $case[1]), array(409, $case[1]), array()), array(edocument_api_said($steps[0]), edocument_api_said($steps[1]), edocument_api_said($steps[2]), $steps[2]['asked']), 'case ' . $index);
	}

	pg_assert_same(array(409, 'edocument_not_sent'), edocument_api_said($steps[3]));

	list($cancelled) = edocument_api_run(array(array('send', array('hand_over' => true))), $cases[1][0]);
	pg_assert_same(array(array(409, 'edocument_not_sendable'), array()), array(edocument_api_said($cancelled), $cancelled['asked']), 'the draft of a cancelled invoice is not handed over');
}

// The drivers: which failure settles nothing.
function test_edocument_drivers_unsure_answers()
{
	$body = array('isError' => true, 'message' => 'x');

	foreach (array('erp_edoc_isbasi_answer_unsure', 'erp_edoc_parasut_answer_unsure') as $asks) {
		pg_assert_same(true, $asks(array('http_code' => 0, 'body' => null, 'error' => 'timeout')), $asks . ' no answer');
		pg_assert_same(true, $asks(array('http_code' => 504, 'body' => null, 'error' => '')), $asks . ' 504');
		pg_assert_same(true, $asks(array('http_code' => 200, 'body' => null, 'error' => '')), $asks . ' unreadable');
		pg_assert_same(false, $asks(array('http_code' => 422, 'body' => $body, 'error' => '')), $asks . ' refused');
	}

	pg_assert_same(false, erp_edoc_isbasi_answer_unsure(array('http_code' => 200, 'body' => $body, 'error' => '')), 'an envelope that names an error');
}

// The handlers are read only by the calls that use them.
function test_edocument_api_file_is_loaded_by_its_calls_alone()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
	$found = 0;

	foreach (erp_api_routes() as $route) {
		if (strpos($route['id'], 'erp.invoices.edocument.') === 0) {
			$found++;
			pg_assert_same('erp/api_edocument.php', $route['file'] ?? '', $route['id']);
			pg_assert_same(($route['method'] === 'GET') ? 'erp:read' : 'erp:write', $route['scope'], $route['id']);
			pg_assert_same($route['method'] !== 'GET', !empty($route['dry_run']), $route['id']);
		}
	}

	pg_assert_same(3, $found);
	pg_assert_same(false, strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/api.php'), "api_edocument.php');"), 'no call loads it for another route');
}
