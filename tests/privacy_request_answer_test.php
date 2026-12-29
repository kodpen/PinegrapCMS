<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Prepare the answer", the Answer tab of a privacy request's
 * drawer (includes/fn/privacy_requests.php): the state of its four numbered
 * steps, what the gather step lists for an export and an erase dry run, the
 * kind's answer text and the stepper's markup.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Until staff checks who asks, only the first step is open and nothing is gathered.
function test_privacy_request_answer_steps_before_the_check()
{
	$out = pg_privacy_request_answer_steps(array('status' => 'open', 'verified_at' => 0), null);

	pg_assert_same(array('check' => 'current', 'gather' => 'later', 'write' => 'later', 'send' => 'later'), $out['steps'], 'states');
	pg_assert_same('check', $out['open'], 'the check is open');
	pg_assert_false($out['can_send'], 'nothing to send yet');
}

// Checked and gathered: writing the answer is open and current, the gather
// folded with what it found on its line.
function test_privacy_request_answer_steps_after_the_gather()
{
	$out = pg_privacy_request_answer_steps(array('status' => 'open', 'verified_at' => 5), array('status' => 'ok'));

	pg_assert_same(array('check' => 'done', 'gather' => 'done', 'write' => 'current', 'send' => 'later'), $out['steps'], 'states');
	pg_assert_same('write', $out['open'], 'the answer is open, never folded under an enabled Send');
	pg_assert_true($out['can_send'], 'the answer can go');

	$none = pg_privacy_request_answer_steps(array('status' => 'open', 'verified_at' => 5), array('status' => 'not_found'));
	pg_assert_true($none['can_send'], 'nothing found still gets an answer');
}

// A person the operator may not export or erase stops at the gather step.
function test_privacy_request_answer_steps_refused_gather()
{
	$out = pg_privacy_request_answer_steps(array('status' => 'open', 'verified_at' => 5), array('status' => 'refused'));

	pg_assert_same(array('check' => 'done', 'gather' => 'current', 'write' => 'later', 'send' => 'later'), $out['steps'], 'states');
	pg_assert_same('gather', $out['open'], 'the reason is shown');
	pg_assert_false($out['can_send'], 'no answer from this operator');
}

// An erasure gathers the erase dry run, every other kind the export.
function test_privacy_request_gather_mode()
{
	pg_assert_same('erase', pg_privacy_request_gather_mode('erasure'), 'erasure');

	foreach (array('information', 'correction', 'objection', 'other') as $kind) {
		pg_assert_same('export', pg_privacy_request_gather_mode($kind), $kind);
	}
}

// The export's sections with rows, in the pack's order, by their names.
function test_privacy_request_gather_lists_export()
{
	$sections = pg_privacy_export_sections();
	$lists = pg_privacy_request_gather_lists('export', array('counts' => array('orders' => 3, 'contact' => 1, 'sms' => 0)));

	pg_assert_same(array('found'), array_keys($lists), 'one list');
	pg_assert_same(array($sections['contact'] => 1, $sections['orders'] => 3), $lists['found'], 'empty sections left out, pack order');
}

// The dry run split into what is deleted and what is kept anonymised.
function test_privacy_request_gather_lists_erase()
{
	$labels = pg_privacy_erase_labels();
	$lists = pg_privacy_request_gather_lists('erase', array('tables' => array(
		'orders'   => array('action' => 'anonymise', 'rows' => 2),
		'wishlist_items' => array('action' => 'delete', 'rows' => 4),
		'contacts' => array('action' => 'delete', 'rows' => 1),
	)));

	pg_assert_same(array($labels['wishlist_items'] => 4, $labels['contacts'] => 1), $lists['deleted'], 'what goes');
	pg_assert_same(array($labels['orders'] => 2), $lists['kept'], 'what the law keeps');
}

// A comment stays for its readers and a team row for the team: no law asks
// for them, and the answer does not say one does.
function test_privacy_request_gather_lists_what_other_people_use_apart()
{
	$labels = pg_privacy_erase_labels();
	$lists = pg_privacy_request_gather_lists('erase', array('tables' => array(
		'orders'   => array('action' => 'anonymise', 'rows' => 2),
		'comments' => array('action' => 'anonymise', 'rows' => 3),
	)));

	pg_assert_same(array($labels['orders'] => 2), $lists['kept'], 'what the law keeps');
	pg_assert_same(array($labels['comments'] => 3), $lists['shared'], 'what other people read');

	$text = pg_privacy_request_answer_text('erasure', '', 'Site', array('shared' => $lists['shared']));
	pg_assert_same(false, strpos($text, 'The law obliges us'), 'no law is named');
	pg_assert_contains('stay because other people read or use them', $text);
	pg_assert_contains('- ' . $labels['comments'] . ': 3', $text);

	$tables = pg_privacy_erase_tables();

	foreach (pg_privacy_request_shared_tables() as $key) {
		pg_assert_same('anonymise', $tables[$key]['action'] ?? '', $key . ' is a table an erasure keeps');
	}
}

// The information answer lists the records found and signs with the site.
function test_privacy_request_answer_text_information()
{
	$text = pg_privacy_request_answer_text('information', 'Ayşe Demir', 'Example Shop', array('found' => array('Orders' => 3, 'Contact' => 1)));

	pg_assert_same(0, strpos($text, 'Hello Ayşe Demir,'), 'greets by name');
	pg_assert_contains('- Orders: 3', $text, 'a line a record kind');
	pg_assert_contains('- Contact: 1', $text, 'every kind');
	pg_assert_same('Example Shop', substr($text, -strlen('Example Shop')), 'signed');

	$empty = pg_privacy_request_answer_text('information', '', 'Example Shop', array('found' => array()));
	pg_assert_same(0, strpos($empty, 'Hello,'), 'no name');
	pg_assert_contains('We keep no personal data about you.', $empty, 'nothing found');
}

// The erasure answer says what is kept only when something is.
function test_privacy_request_answer_text_erasure()
{
	$kept = pg_privacy_request_answer_text('erasure', '', 'Example Shop', array('deleted' => array('Contact' => 1), 'kept' => array('Orders' => 2)));
	$none = pg_privacy_request_answer_text('erasure', '', 'Example Shop', array('deleted' => array('Contact' => 1), 'kept' => array()));

	pg_assert_contains('We have erased your personal data.', $kept, 'erased');
	pg_assert_contains('- Orders: 2', $kept, 'what is kept');
	pg_assert_same(false, strpos($none, '- Orders'), 'no kept list when nothing is kept');

	$nothing = pg_privacy_request_answer_text('erasure', '', 'Example Shop', array('deleted' => array(), 'kept' => array()));
	pg_assert_same(false, strpos($nothing, 'We have erased your personal data.'), 'nothing found: nothing claimed erased');
}

// Every kind has its own text; an unknown kind falls back to the general one.
function test_privacy_request_answer_text_kinds()
{
	$texts = array();

	foreach (pg_privacy_request_kinds() as $kind) {
		$texts[$kind] = pg_privacy_request_answer_text($kind, '', 'S', array());
	}

	pg_assert_same(count($texts), count(array_unique($texts)), 'one text a kind');
	pg_assert_same($texts['other'], pg_privacy_request_answer_text('unknown', '', 'S', array()), 'fallback');
}

// The stepper: Bootstrap's ol.stepper.pg-stepper-cards; done steps green, the
// current one active and marked, later ones plain; one step open at a time.
function test_privacy_request_answer_stepper_markup()
{
	$html = pg_privacy_request_answer_stepper(
		array('check' => 'done', 'gather' => 'done', 'write' => 'current', 'send' => 'later'),
		'gather',
		array(
			'check'  => array('title' => 'Check who asks', 'line' => 'L1', 'body' => '<p>B1</p>'),
			'gather' => array('title' => 'Gather', 'line' => 'L2', 'body' => '<p>B2</p>'),
			'write'  => array('title' => 'Write the answer', 'line' => 'L3', 'body' => '<p>B3</p>'),
			'send'   => array('title' => 'Send', 'line' => 'L4', 'body' => '<p>B4</p>'),
		)
	);

	pg_assert_same(0, strpos($html, '<ol class="stepper pg-stepper-cards'), 'Bootstrap stepper with cards');
	pg_assert_same(2, substr_count($html, 'stepper-item active theme-success'), 'two done');
	pg_assert_same(1, substr_count($html, 'aria-current="step"'), 'one current');
	pg_assert_contains('<li class="stepper-item active" aria-current="step">', $html, 'the current one active');
	pg_assert_contains('<li class="stepper-item">', $html, 'later plain');
	pg_assert_same(4, substr_count($html, '<details name="privacy_answer_step"'), 'one open at a time');
	pg_assert_same(1, substr_count($html, ' open>'), 'one open');
	pg_assert_true(strpos($html, 'B2') > strpos($html, ' open>'), 'the open one is the gather step');
	pg_assert_same(false, strpos($html, '>1<'), 'the number is the counter, never written');
	pg_assert_same(4, substr_count($html, '<i class="bi bi-chevron-down pg-sub-fold-chevron" aria-hidden="true"></i></summary>'), 'each summary carries the fold\'s chevron');
}

// History reads the columns audit_log has: user_id and username, never actor_name.
function test_privacy_request_history_query_columns()
{
	$sql = pg_privacy_request_history_query(7);

	pg_assert_contains('SELECT created_at, action, user_id, username, after_json FROM audit_log', $sql, 'the columns');
	pg_assert_same(false, strpos($sql, 'actor_name'), 'no actor_name');
	pg_assert_contains("(entity_id = '7')", $sql, 'one request');
}

// Send holds the screen's rule on the server: a correction, objection or
// other request about a person this role may not see is refused, as the
// erase dry run and the export already refuse theirs; Refuse is not held.
function test_privacy_request_send_checks_the_gather()
{
	pg_assert_true(pg_privacy_request_send_gathers('correction', false), 'a correction');
	pg_assert_true(pg_privacy_request_send_gathers('objection', false), 'an objection');
	pg_assert_true(pg_privacy_request_send_gathers('other', false), 'other');
	pg_assert_false(pg_privacy_request_send_gathers('erasure', false), 'the erase dry run checks it');
	pg_assert_false(pg_privacy_request_send_gathers('information', false), 'the export checks it');
	pg_assert_false(pg_privacy_request_send_gathers('correction', true), 'a refusal sends the reason only');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php');
	$start = strpos($source, 'function pg_privacy_request_send(');
	$send = substr($source, $start, strpos($source, "\n}\n", $start) - $start);
	pg_assert_contains("\$gathered = pg_privacy_request_gather(\$request, \$operator, \$choice);", $send, 'the gather of the people ticked');
	pg_assert_contains("pg_privacy_request_answer_steps(\$request, \$gathered)['can_send']", $send, 'the steps decide');
	pg_assert_true(strpos($send, 'pg_privacy_request_send_gathers(') < strpos($send, 'email('), 'before the e-mail');
}

// The folded gather's line says what it found: nothing, else the records and
// the sections; a gather that stopped keeps the step's own line.
function test_privacy_request_gather_line()
{
	$sections = pg_privacy_export_sections();

	pg_assert_same(lang('No record of this person'), pg_privacy_request_gather_line(array('status' => 'not_found', 'lists' => array('found' => array()))), 'nothing found');
	pg_assert_same(lang('No record of this person'), pg_privacy_request_gather_line(array('status' => 'ok', 'lists' => array('deleted' => array(), 'kept' => array()))), 'an empty dry run');
	pg_assert_same(lang('1 record in 1 section'), pg_privacy_request_gather_line(array('status' => 'ok', 'lists' => array('found' => array($sections['contact'] => 1)))), 'one');
	pg_assert_same(lang(array('string' => '{var:1} records in 1 section', 'vars' => array('3'))), pg_privacy_request_gather_line(array('status' => 'ok', 'lists' => array('found' => array($sections['orders'] => 3)))), 'one section');
	pg_assert_same(lang(array('string' => '{var:1} records in {var:2} sections', 'vars' => array('5', '2'))), pg_privacy_request_gather_line(array('status' => 'ok', 'lists' => array('deleted' => array('A' => 2), 'kept' => array('B' => 3)))), 'erased and kept add up');

	foreach (array('refused', 'self', 'request') as $status) {
		pg_assert_same('', pg_privacy_request_gather_line(array('status' => $status, 'lists' => array())), $status . ': the step\'s own line');
	}

	pg_assert_same('', pg_privacy_request_gather_line(null), 'not run');
}

// Another open request of the person stops an erasure request at Gather:
// nothing can be sent but a refusal.
function test_privacy_request_answer_steps_another_open_request()
{
	$out = pg_privacy_request_answer_steps(array('status' => 'open', 'verified_at' => 5), array('status' => 'request', 'requests' => array(array('id' => 8))));

	pg_assert_same(array('check' => 'done', 'gather' => 'current', 'write' => 'later', 'send' => 'later'), $out['steps'], 'states');
	pg_assert_same('gather', $out['open'], 'the stop stays open');
	pg_assert_false($out['can_send'], 'Erase and send is not offered');
}

// The other open requests as links to their Answer tab, with the kind, the
// day each came and its days.
function test_privacy_request_open_links()
{
	$now = mktime(12, 0, 0, 12, 2, 2026);
	$html = pg_privacy_request_open_links(array(array('id' => 8, 'kind' => 'information', 'status' => 'open', 'received_at' => $now - 86400, 'due_at' => $now + (29 * 86400))), $now);
	$labels = pg_privacy_request_labels();

	pg_assert_contains('href="privacy_centre.php?view=requests&amp;request=8&amp;tab=answer"', $html, 'the request\'s Answer tab');
	pg_assert_contains('>' . h($labels['kinds']['information']) . '</a>', $html, 'the kind is the link');
	pg_assert_contains('pg-pill pg-tone-gray', $html, 'its days');
	pg_assert_same('', pg_privacy_request_open_links(array(), $now), 'none');
}

// Step 1 says its thing once: a staff request has no note under the box.
function test_privacy_request_source_hint()
{
	pg_assert_same('', pg_privacy_request_source_text('staff', 'hint'), 'staff: the step\'s line is enough');
	pg_assert_true(pg_privacy_request_source_text('form', 'hint') !== '', 'a form request keeps its note');
	pg_assert_true(pg_privacy_request_source_text('marketplace', 'hint') !== '', 'a marketplace request keeps its note');
}

// Send names its own request as the one let through, and an erasure held by
// another open request answers 'request', before the e-mail.
function test_privacy_request_send_lets_its_own_request_through()
{
	$send = pg_test_function_source('pg_privacy_request_send');
	$gather = pg_test_function_source('pg_privacy_request_gather');

	pg_assert_same(2, substr_count($send, "\$operator, false, (int) \$request['id'])") + substr_count($send, "\$operator, true, (int) \$request['id'])"), 'the dry run and the erasure let it through');
	pg_assert_contains("return 'request';", $send, 'its own code');
	pg_assert_true(strpos($send, "return 'request';") < strpos($send, 'email('), 'before the e-mail');
	pg_assert_contains("pg_privacy_erase(\$input, \$operator, false, (int) \$request['id'])", $gather, 'the gather lets it through');
}
