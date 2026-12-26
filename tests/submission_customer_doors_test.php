<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the customer of a submission named through the external API
 * (contact_id of POST /forms/{id}/submissions) and by a proposed record
 * change: both are held to what the box "For the customer" of Add a
 * submission does (tests/submission_customer_test.php), by one list of
 * expectations, and refuse what the box would not offer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/** One submission through a door; null where SQLite is missing. */
function _test_submission_doors_run($door, array $over = array())
{
	$input = $over + array('door' => $door, 'contact_id' => 30, 'address' => 'c@example.com', 'user' => array('id' => 1, 'role' => 2, 'manage_contacts' => false));
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/submission_customer_doors_run.php') . ' ' . escapeshellarg(json_encode($input)));
	$got = json_decode($output, true);
	pg_assert_true(is_array($got), $door . ': ' . $output);

	return (!is_array($got) || !empty($got['skipped'])) ? null : $got;
}

/** What a submission made for a customer is, whichever door it came through. */
function _test_submission_doors_expect($door, array $got)
{
	pg_assert_same('', (string) ($got['error'] ?? ''), $door . ': not refused');
	pg_assert_same(array(array('user_id' => 1, 'contact_id' => 30, 'last' => 1, 'complete' => 1)), $got['forms'], $door . ': tied, and it still names who typed it');
	pg_assert_same(array(3, 2), array($got['contacts'], $got['groups']), $door . ': no contact is made and none joins a group');
	pg_assert_same(1, $got['customer'], $door . ': in the My Account of the proven address');
	pg_assert_same(0, $got['unproven'], $door . ': not before the address is proven');
	pg_assert_same(0, $got['manager'], $door . ': not among the submissions of who typed it');
	pg_assert_same(array('form.submitted'), array_column($got['events'], 0), $door . ': announced once, and it is no lead act');
	pg_assert_same(30, $got['events'][0][1]['contact_id'], $door . ': flows and webhooks get the contact');
	pg_assert_same(false, $got['events'][0][2], $door . ': the customer is not asked how it went');

	foreach ($got['mails'] as $mail) {
		pg_assert_same(array('contact_id' => 30, 'address' => 'c@example.com'), $mail, $door . ': the sender\'s copy and the campaigns are the customer\'s');
	}
}

function test_submission_customer_doors_do_what_the_box_does()
{
	foreach (array('panel' => 1, 'api' => 1, 'workspace' => 0) as $door => $mails) {
		$got = _test_submission_doors_run($door);

		if ($got === null) {
			return;
		}

		_test_submission_doors_expect($door, $got);
		pg_assert_same($mails, count($got['mails']), $door . ': a proposed record sends no e-mail, as before');
	}
}

// Whoever the box offers is taken, whoever it does not is refused.
function test_submission_customer_doors_offer_the_same_contacts()
{
	$grouped = array('id' => 5, 'role' => 3, 'manage_contacts' => true);
	$email = array('name' => 'email', 'type' => 'email address');
	$connected = $email + array('contact_field' => 'email_address');
	$gone = 'That customer could not be found.';
	$other = 'The e-mail address of that customer is not the one in email.';
	$cases = array(
		'letter case and blanks'                  => array(array('address' => ' C@Example.com '), ''),
		'the second contact of the address'       => array(array('contact_id' => 31), ''),
		'another address'                         => array(array('contact_id' => 32), $other),
		'no address sent'                         => array(array('address' => ''), 'A submission names a customer by their e-mail address: answer email too.'),
		'a contact that is not there'             => array(array('contact_id' => 99), $gone),
		'one in a group of the person'            => array(array('user' => $grouped), ''),
		'one outside the groups of the person'    => array(array('user' => $grouped, 'contact_id' => 31), $gone),
		'not there, for the same person'          => array(array('user' => $grouped, 'contact_id' => 99), $gone),
		'outside the groups and another address'  => array(array('user' => $grouped, 'contact_id' => 31, 'address' => 'x@example.com'), $gone),
		'no e-mail field'                         => array(array('fields' => array(array('name' => 'topic'))), 'A submission of this form cannot name a customer: no e-mail address field of the form says whose it is.'),
		'one e-mail field, not connected'         => array(array('fields' => array(array('name' => 'topic'), $email)), ''),
		'two, none connected'                     => array(array('fields' => array(array('name' => 'topic'), $email, array('name' => 'second') + $email)), 'A submission of this form cannot name a customer: no e-mail address field of the form says whose it is.'),
		'two, one connected'                      => array(array('fields' => array(array('name' => 'topic'), array('name' => 'second') + $email, $connected)), ''),
		'no contacts right'                       => array(array('user' => array('id' => 6, 'role' => 3, 'manage_contacts' => false)), $gone),
	);

	foreach ($cases as $case => $run) {
		foreach (array('api', 'workspace') as $door) {
			$got = _test_submission_doors_run($door, $run[0]);

			if ($got === null) {
				return;
			}

			pg_assert_same($run[1], (string) ($got['error'] ?? ''), $door . ', ' . $case);
			pg_assert_same(($run[1] === '') ? 1 : 0, count($got['forms']), $door . ', ' . $case . ': a refusal writes nothing');

			if ($run[1] !== '') {
				pg_assert_same(array(array(), array()), array($got['events'], $got['mails']), $door . ', ' . $case);
				pg_assert_same(($door === 'api') ? 'contact_id' : $run[1], ($door === 'api') ? $got['field'] : $got['again'], $door . ', ' . $case);
			}
		}

		// The box itself: a contact it does not offer cannot be saved by it.
		if (strpos($case, 'field') === false) {
			$box = _test_submission_doors_run('panel', $run[0]);
			$tied = isset($box['forms'][0]) && ($box['forms'][0]['contact_id'] > 0);
			pg_assert_same($run[1] === '', $tied, 'the box, ' . $case);
		}
	}
}

// Without contact_id: the row, the answer, the event and the lists as before.
function test_submission_customer_doors_without_a_customer()
{
	foreach (array('api', 'workspace') as $door) {
		$got = _test_submission_doors_run($door, array('contact_id' => null, 'scopes' => array('forms:write')));

		if ($got === null) {
			return;
		}

		pg_assert_same(array(array('user_id' => 1, 'contact_id' => 0, 'last' => 1, 'complete' => 1)), $got['forms'], $door);
		pg_assert_same(array(array('form.submitted', array('id' => 1, 'form_id' => 7, 'form_name' => 'Repair request', 'reference_code' => 'ABC123', 'contact_id' => null, 'source' => $door), true)), $got['events'], $door);
		pg_assert_same(array(1, 0), array($got['manager'], $got['customer']), $door . ': whoever typed it finds it');
	}

	$dry = _test_submission_doors_run('api', array('contact_id' => null, 'dry' => true));
	pg_assert_same(array('form_id' => 7, 'values' => 2, 'complete' => true, 'removed' => array()), $dry['would']);
}

function test_submission_customer_api_door()
{
	$dry = _test_submission_doors_run('api', array('dry' => true));

	if ($dry === null) {
		return;
	}

	pg_assert_same(30, $dry['would']['contact_id'], 'a rehearsal names the customer');
	pg_assert_same(array(), $dry['forms'], 'and writes nothing');
	pg_assert_same('contact_id', _test_submission_doors_run('api', array('dry' => true, 'contact_id' => 32))['field'], 'the refusal is the real one');

	pg_assert_same(30, _test_submission_doors_run('api')['answer']['contact_id'], 'the answer names it');

	$scope = _test_submission_doors_run('api', array('scopes' => array('forms:write'), 'contact_id' => 32));
	pg_assert_same(array(403, 'customers:read', array()), array($scope['status'], $scope['error'], $scope['forms']), 'a key that may not read customers learns nothing about one');
	$right = _test_submission_doors_run('api', array('scopes' => array('forms:write'), 'user' => array('id' => 6, 'role' => 3, 'manage_contacts' => false)));
	pg_assert_same(array(422, 'That customer could not be found.'), array($right['status'], $right['error']), 'an owner without the right: as one that is not there');

	// The author named, the customer beside.
	$author = _test_submission_doors_run('api', array('author' => 2));
	pg_assert_same(array(array('user_id' => 2, 'contact_id' => 30, 'last' => 1, 'complete' => 1)), $author['forms'], 'both are kept: who wrote it and whose it is');
	pg_assert_same(array(1, 0, 0), array($author['customer'], $author['manager'], $author['colleague']), 'My Account shows it to the customer, not to the author nor the owner');

	$later = _test_submission_doors_run('api', array('complete' => false));
	pg_assert_same(array(30, array(), array()), array($later['forms'][0]['contact_id'], $later['events'], $later['mails']), 'saved for later: tied, nothing sent');
}

// Between the proposal and the yes: the contact that stayed, which the card
// shows, or none.
function test_submission_customer_merged_or_deleted_since()
{
	$merged = _test_submission_doors_run('workspace', array('merged' => array(30 => 31)));

	if ($merged === null) {
		return;
	}

	pg_assert_same(31, $merged['forms'][0]['contact_id'] ?? null, 'the contact that stayed');
	pg_assert_contains('is not the one in email', _test_submission_doors_run('workspace', array('merged' => array(30 => 32)))['error'], 'one with another address is not tied');
	pg_assert_same('That customer could not be found.', _test_submission_doors_run('api', array('merged' => array(30 => 31)))['error'], 'the API names a contact that is there');
}

function test_submission_customer_api_parameter()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');

	$routes = array_column(api_schema(), null, 'id');
	$create = array_column($routes['forms.submission_create']['params'], null, 'name');

	pg_assert_same(array('int', 1, false), array($create['contact_id']['type'], $create['contact_id']['min'], !empty($create['contact_id']['required'])));
	pg_assert_contains('Ties the submission to that contact, never creates one', $create['contact_id']['description']);
	pg_assert_false(isset(array_column($routes['forms.submission_update']['params'], null, 'name')['contact_id']), 'the panel does not change it afterwards, so the update takes none');

	foreach (array(0, -5, 'Ada', '30x', '', 1.5) as $odd) {
		$checked = api_validate_collect($routes['forms.submission_create'], array('id' => 7, 'values' => array(), 'contact_id' => $odd), array('values', 'contact_id'));
		pg_assert_same(array('contact_id'), array_values(array_diff(array_column($checked['errors'], 'field'), array('id'))), 'refused: ' . json_encode($odd));
	}
}

// The card: named to whoever may open the contact, "A customer" to others.
function test_submission_customer_card()
{
	pg_assert_same(lang('A customer'), ws_change_show('form', 'contact_id', 30), 'no number on the card');
	pg_assert_same('<#contact:30>', ws_change_point_tag('form', 'contact_id', 30));
	pg_assert_same(null, ws_change_point_show(array('id' => 3), 'contact', 30, array('contact:30' => array('known' => false, 'label' => ''))));

	$name = '<b>Ada</b> ' . str_repeat('Lovelace ', 20);
	$ref = array('known' => true, 'label' => $name, 'url' => '', 'type' => 'contact', 'id' => 30, 'icon' => 'bi-person', 'meta' => '', 'status' => '');
	$html = ws_change_point_show(array('id' => 3), 'contact', 30, array('contact:30' => $ref))['html'];
	pg_assert_contains('&lt;b&gt;Ada&lt;/b&gt;', $html);
	pg_assert_false(strpos($html, '<b>'), 'a name is text');

	pg_assert_contains('ws_ai_agenda_form_name((int) $value)', pg_test_function_source('ws_change_show'), 'the form by its name, not its number');
	pg_assert_same('', ws_change_decision_says('form', 'contact_id', 'create'), 'the channel is not told whose submission it is');

	$types = ws_change_types();
	pg_assert_same(array('int', array(1, 2147483647)), array_slice(ws_change_fields_for($types['form'], 'create')['contact_id'], 0, 2));
	pg_assert_false(isset(ws_change_fields_for($types['form'], 'update')['contact_id']), 'an update does not move it');

	$scopes = function ($fields) use ($types) {
		return ws_proposal_scopes(array(array('type' => 'form', 'action' => 'create', 'fields' => $fields)), $types);
	};
	pg_assert_same(array('forms:read', 'customers:read'), $scopes(array('form_id' => 7, 'contact_id' => 30)), 'the answer names the customer to the application');
	pg_assert_same(array('forms:read'), $scopes(array('form_id' => 7)));
}
