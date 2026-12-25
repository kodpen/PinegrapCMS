<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A firm that lets flats: the online booking knows the home it was opened
 * from (assets/js/pg_booking.js, the Real Estate template's listing page),
 * and the page of a home that is let or sold asks nobody to a viewing.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_messages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_move.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/expense_recurring.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_recurring.php');

// What pg_booking.js writes into the notes box for an address, asked of
// Node; null when Node is not there.
function landlord_flats_notes($search, $written = '')
{
	$out = array();
	$code = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $code);
	}

	if ($code !== 0) {
		return null;
	}

	$page = <<<'JS'
var box = { value: WRITTEN, defaultValue: '' };
var parts = { form: { elements: { namedItem: function (n) { return n === 'notes' ? box : null; } } } };
var root = { getAttribute: function () { return JSON.stringify({ url: '/slots', staff: {}, words: {} }); }, setAttribute: function () {}, hasAttribute: function () { return false; },
    addEventListener: function () {}, contains: function () { return true; }, querySelectorAll: function () { return []; },
    querySelector: function (s) { var m = /part="(\w+)"/.exec(s); return m ? (parts[m[1]] || null) : null; } };
var document = { readyState: 'complete', documentElement: { lang: 'en' }, querySelector: function () { return null; }, querySelectorAll: function () { return [root]; }, addEventListener: function () {}, activeElement: null };
var window = { location: { pathname: '/book', search: SEARCH, hash: '' }, URLSearchParams: URLSearchParams, fetch: function () { return new Promise(function () {}); } };
JS;
	$page = str_replace(array('WRITTEN', 'SEARCH'), array(json_encode($written), json_encode($search)), $page);
	$file = tempnam(sys_get_temp_dir(), 'pgbookabout');
	file_put_contents($file, $page . "\n" . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_booking.js') . "\nconsole.log(JSON.stringify([box.value, box.defaultValue]));\n");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// The listing page's price card, as the template ships it.
function landlord_flats_price_card()
{
	$tpl = include PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-realestate.php';
	$found = array();
	$walk = function ($node) use (&$walk, &$found) {
		if (($node['props']['_label'] ?? '') === lang('Price Card')) $found[] = $node;
		foreach ($node['children'] ?? array() as $child) $walk($child);
	};
	$walk($tpl['widgets']['listing_detail']['tree']);
	pg_assert_same(1, count($found), 'one price card');

	return $found[0];
}

function test_landlord_flats_booking_notes_name_the_home()
{
	$got = landlord_flats_notes('?about=Flat%20in%20K%C3%B6ln%20%26%20garden');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('Flat in Köln & garden', 'Flat in Köln & garden'), $got, 'the home the page was opened from stands in the notes, also after a reset');
	pg_assert_same('My own words', landlord_flats_notes('?about=Flat', 'My own words')[0], 'words already there stay');
	pg_assert_same('', landlord_flats_notes('')[0], 'nothing without the address value');
	pg_assert_same(200, strlen(landlord_flats_notes('?about=' . str_repeat('a', 900))[0]), 'a long value is cut');
}

function test_landlord_flats_listing_sends_its_title_to_the_booking_page()
{
	$found = array();
	$walk = function ($node) use (&$walk, &$found) {
		$href = $node['props']['_bindParams']['href'] ?? null;
		if (($href['page_id'] ?? '') === '{{tab:book_online}}') $found[] = $href['params'];
		foreach ($node['children'] ?? array() as $child) $walk($child);
	};
	$walk(landlord_flats_price_card());
	pg_assert_same(array(array(array('name' => 'about', 'token' => 'title'))), $found, 'the booking button names the home');
}

function test_landlord_flats_let_home_asks_nobody_to_a_viewing()
{
	$card = landlord_flats_price_card();
	$statuses = array(lang('Sale completed'), lang('Rented'));
	$shown = function ($status) use ($card) {
		$links = array();
		$walk = function ($node) use (&$walk, &$links, $status) {
			$spec = pg_sw_cond_specs($node['props']);
			pg_assert_true($spec !== false, 'the condition reads');
			if ($spec) {
				$tests = array();
				foreach ($spec['conds'] as $cond) $tests[] = array($cond['op'], $status, $cond['operand']);
				if (!pg_sw_cond_eval_all($spec['join'], $tests)) return;
			}
			$page = $node['props']['_bindParams']['href']['page_id'] ?? ($node['props']['href'] ?? '');
			if (preg_match('/^\{\{(?:tab|page):(\w+)\}\}$/', $page, $m)) $links[] = $m[1];
			foreach ($node['children'] ?? array() as $child) $walk($child);
		};
		$walk($card);
		return $links;
	};
	pg_assert_same(array('viewing', 'book_online'), $shown(lang('On the market')), 'a free home is viewed');
	pg_assert_same(array('viewing', 'book_online'), $shown(lang('Under offer')), 'one under offer too');
	foreach ($statuses as $status) {
		pg_assert_same(array('listings'), $shown($status), $status . ': the way to the homes still free');
	}
}

// ── A viewing moved or called off by the firm ───────────────────────────

function test_landlord_flats_who_hears_of_a_changed_booking()
{
	$row = array('email' => 'jonas@example.test', 'phone' => '+49 171 2345678');
	$ways = 'pg_booking_message_ways';
	pg_assert_same(array(), $ways('cancelled', $row, array('booking_confirmed'), array()), 'the confirmation alone tells nobody of a cancel');
	pg_assert_same(array('mail'), $ways('cancelled', $row, array('booking_confirmed', 'booking_cancelled'), array()));
	pg_assert_same(array('mail', 'text'), $ways('rescheduled', $row, array('booking_rescheduled'), array('booking_rescheduled')));
	pg_assert_same(array(), $ways('cancelled', array('email' => '', 'phone' => '1'), array('booking_cancelled'), array()), 'a mail needs an address');
	pg_assert_same(array(), $ways('cancelled', array('email' => 'a@example.test', 'phone' => ''), array(), array('booking_cancelled')), 'a text needs a number');
	pg_assert_same(array(), $ways('completed', $row, pg_booking_mail_actions(), pg_booking_mail_actions()), 'done has no message');
}

function test_landlord_flats_the_screens_say_ahead_that_nobody_is_told()
{
	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_booking.php');
	pg_assert_same(2, substr_count($screen, 'pg_booking_untold_ahead_text('), 'the cancel\'s help and the move step\'s');

	$view = array('id' => 7, 'updated_at' => 1, 'token' => '', 'service' => 'Viewing', 'customer' => 'Jonas', 'time' => '', 'staff' => 'A', 'targets' => array(5 => array('id' => 5, 'name' => 'A')), 'target' => 5, 'present' => 5,
		'scoped' => false, 'day' => '2027-01-15', 'starts' => array(1800003600), 'minutes' => 30, 'start' => 0, 'tell' => true);
	pg_assert_contains(lang('Sends the moved-booking e-mail and text.'), pg_booking_move_step_html($view + array('untold' => '')));
	$quiet = pg_booking_move_step_html($view + array('untold' => pg_booking_untold_ahead_text(array())));
	pg_assert_contains(h(pg_booking_untold_ahead_text(array())), $quiet, 'the step says that nothing goes out');
	pg_assert_false(strpos($quiet, lang('Sends the moved-booking e-mail and text.')), 'and promises none');
	pg_assert_same('', pg_booking_untold_ahead_text(array('text')), 'one way is enough');
}

// ── The rent goes up ────────────────────────────────────────────────────

function test_landlord_flats_a_second_repeat_of_a_tenant_is_named()
{
	$row = function ($id, $source, $status = 'issued') {
		return array('id' => $id, 'source_invoice_id' => $source, 'source_number' => 'INV' . $source, 'source_status' => $status,
			'every_months' => 1, 'next_date' => '2027-01-01', 'mode' => 'issue', 'total_text' => '1.030,00');
	};
	pg_assert_same('', erp_invoice_recurring_beside_html(array(), 'u?id='), 'nothing beside it, nothing said');
	$one = erp_invoice_recurring_beside_html(array($row(1, 11)), 'u?id=');
	pg_assert_contains('href="u?id=11#erp-recurring"', $one, 'the way to the repeat to stop');
	pg_assert_contains('INV11', $one);
	pg_assert_contains('1.030,00', $one);
	pg_assert_contains(h(erp_invoice_recurrence_text($row(1, 11))), $one, 'how often and when next');
	pg_assert_same(2, substr_count(erp_invoice_recurring_beside_html(array($row(1, 11), $row(2, 12)), 'u?id='), '<li'));
	pg_assert_same('', erp_invoice_recurring_beside_html(array($row(1, 11, 'cancelled')), 'u?id='), 'one whose invoice is cancelled writes no more');
	pg_assert_contains('erp_invoice_recurring_beside_html(', pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_erp_invoice.php'));
}
