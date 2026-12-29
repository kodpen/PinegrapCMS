<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the contact, the discount rate and the price list of a proposed
 * ERP account (includes/workspace/change_erp_account.php): what its contact's
 * card fills and that no value of it is stored, who is refused, the order and
 * the undoing of the writes, and that only a card's press sets the three.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_account.php');
require_once(__DIR__ . '/helpers/change_erp_account_run.php');

// The answer of $code, or null after a skip where PHP cannot be started.
function workspace_change_erp_account_test_run($code)
{
	$out = pg_test_change_erp_account_run($code);

	if ($out !== null) {
		pg_assert_false(isset($out['error']) && (count($out) === 1), 'the run ended: ' . (string) json_encode($out));
	}

	return $out;
}

// The name and the rest come from the card for a person who may read it; a
// person who may only choose the contact gets its name; the proposal's own
// words stay. The stored list names the filled fields, never a value.
function test_workspace_change_erp_account_fills_from_the_contact()
{
	$out = workspace_change_erp_account_test_run('
		$make = function ($viewer, $list) { return ws_change_ea_fill($viewer, $list); };
		echo json_encode(array(
			"manager" => $make($manager, array(item("contact_id", array(1)))),
			"clerk"   => $make($clerk, array(item("contact_id", array(1)))),
			"reader"  => $make($reader, array(item("contact_id", array(1)))),
			"nobody"  => $make(null, array(item("contact_id", array(1)))),
			"own"     => $make($manager, array(item("title", "Mine"), item("email", "own@example.test"), item("contact_id", array(1)))),
			"taken"   => $make($manager, array(item("contact_id", array(3)))),
			"nameless" => $make($manager, array(item("contact_id", array(5)))),
			"gone"    => $make($manager, array(item("contact_id", array(77)))),
		));');

	if ($out === null) {
		return;
	}

	$values = array_column($out['manager']['list'], 'to', 'name');
	$contact = array_column($out['manager']['list'], null, 'name')['contact_id'];

	pg_assert_same(array('Ada Ltd', false), array($values['title'], $values['is_person']));
	pg_assert_same(array('email'), $contact['card'], 'the filled field is named');
	pg_assert_same(64, strlen($contact['card_mark']));
	pg_assert_false(strpos(json_encode($out['manager']), 'ada@example') !== false, 'no value of the card is stored');

	pg_assert_same('Ada Ltd', array_column($out['clerk']['list'], 'to', 'name')['title'], 'a name is for whoever may choose the contact');
	pg_assert_false(isset(array_column($out['clerk']['list'], null, 'name')['contact_id']['card']), 'its card is not');

	foreach (array('reader', 'nobody', 'gone') as $who) {
		pg_assert_same(lang('The contact could not be found.'), $out[$who]['error'], $who);
	}

	pg_assert_same('Mine', array_column($out['own']['list'], 'to', 'name')['title']);
	pg_assert_false(isset(array_column($out['own']['list'], null, 'name')['contact_id']['card']), 'its own address stays');
	pg_assert_contains('#9 (Holder)', $out['taken']['error'], 'the account it has is named');
	pg_assert_true($out['nameless']['error'] !== '', 'a number is not a name');
}

// The press writes what the card showed: a contact edited since, or a person
// who may not read the card any more, is refused.
function test_workspace_change_erp_account_press_reads_the_card_again()
{
	$out = workspace_change_erp_account_test_run('
		$list = ws_change_ea_fill($manager, array(item("contact_id", array(1))))["list"];
		$values = array_column($list, "to", "name");
		$same = ws_change_ea_press($manager, $list, $values);
		$rights = ws_change_ea_press($clerk, $list, $values);
		$contacts[1][1] = "new@example.test";
		$edited = ws_change_ea_press($manager, $list, $values);
		echo json_encode(array("same" => $same, "split" => ws_change_ea_split($same["values"]), "rights" => $rights, "edited" => $edited, "asked" => $asked,
			"keyless" => ws_change_ea_mark(1, array("email" => "a"), "")));');

	if ($out === null) {
		return;
	}

	pg_assert_same('', $out['same']['error']);
	pg_assert_same('ada@example.test', $out['split']['own']['email']);
	pg_assert_same(array('contact_id' => array(1)), $out['split']['links']);
	pg_assert_true($out['rights']['error'] !== '', 'the card is closed to them');
	pg_assert_true($out['edited']['error'] !== '', 'the card says something else');
	pg_assert_false(isset($out['edited']['values']['contact_card']));
	pg_assert_same('', $out['keyless'], 'no key, nothing to compare');
}

// The Workspace's names of the rights are handed over by the ERP's.
function test_workspace_change_erp_account_scope_reads_the_viewers_rights()
{
	$out = workspace_change_erp_account_test_run('
		echo json_encode(array(ws_change_ea_scope($manager, 1), ws_change_ea_scope($clerk, 1), ws_change_ea_scope(array("contacts" => true) + $clerk, 1),
			ws_change_ea_scope($reader, 1), ws_change_ea_scope(array("erp" => false) + $clerk, 1), ws_change_ea_scope(null, 1), ws_change_ea_scope(array("id" => 3), 1)));');

	if ($out !== null) {
		pg_assert_same(array('all', 'names', 'all', 'none', 'none', 'none', 'none'), $out);
	}
}

// Everything is refused before the first write.
function test_workspace_change_erp_account_refusals()
{
	$out = workspace_change_erp_account_test_run('
		$no = function ($action, $record, $values, $viewer = null) use ($manager) { return ws_change_ea_refusal($viewer ?: $manager, $action, $record, $values); };
		$there = array("id" => 7, "country_code" => "TR");
		echo json_encode(array(
			"fine"     => $no("create", null, array("title" => "A", "contact_id" => array(1), "discount_rate" => 100, "price_account_id" => array(4))),
			"zero"     => $no("update", $there, array("discount_rate" => 0)),
			"other"    => $no("update", $there, array("notes" => "hi", "tax_number" => "1")),
			"clear"    => $no("update", $there, array("contact_id" => array(), "price_account_id" => array())),
			"two"      => $no("update", $there, array("contact_id" => array(1, 3))),
			"two_acc"  => $no("update", $there, array("price_account_id" => array(1, 3))),
			"taken"    => $no("update", $there, array("contact_id" => array(3))),
			"held"     => $no("update", array("id" => 9), array("contact_id" => array(3))),
			"reader"   => $no("update", $there, array("contact_id" => array(1)), $reader),
			"over"     => $no("update", $there, array("discount_rate" => 101)),
			"below"    => $no("update", $there, array("discount_rate" => -1)),
			"pointer"  => $no("update", $there, array("price_account_id" => array(8))),
			"address"  => $no("create", null, array("address" => str_repeat("a", 256))),
			"tax"      => $no("create", null, array("tax_number" => "12")),
			"tax_has"  => $no("create", null, array("tax_number" => "1111111114")),
			"tax_card" => $no("create", null, array("contact_id" => array(1), "contact_card" => array("tax_number" => "1111111114"))),
			"land"     => $no("create", null, array("country_code" => "UK")),
			"land_up"  => $no("update", $there, array("country_code" => "UK")),
			"land_has" => $no("update", array("country_code" => "UK") + $there, array("country_code" => "UK", "notes" => "hi")),
			"tax_own"  => $no("update", $there, array("tax_number" => "1111111114", "discount_rate" => 1)),
		));');

	if ($out === null) {
		return;
	}

	foreach (array('fine', 'zero', 'other', 'clear', 'held', 'tax_own', 'land_has') as $name) {
		pg_assert_same('', $out[$name], $name);
	}

	foreach (array('two', 'two_acc', 'taken', 'reader', 'over', 'below', 'pointer', 'address', 'tax', 'tax_has', 'tax_card', 'land', 'land_up') as $name) {
		pg_assert_true($out[$name] !== '', $name . ' is refused');
	}
}

// The order of the two account screens, in one transaction; whichever write
// refuses, the rollback is the last word.
function test_workspace_change_erp_account_writes_all_or_nothing()
{
	$out = workspace_change_erp_account_test_run('
		$run = function ($data, $links, $fail = "", $points = true) { global $log, $fails, $mirror; $log = array(); $fails = $fail; $mirror = $points;
			$done = ws_change_ea_save($data, $links); return array("done" => $done, "log" => array_map(function ($line) { return strtok($line, " "); }, $log)); };
		$links = array("contact_id" => array(1), "discount_rate" => 12.5, "price_account_id" => array(4));
		$all = array("plain" => $run(array("id" => 0), array()), "new" => $run(array("id" => 0), $links), "old" => $run(array("id" => 40), $links),
			"half" => $run(array("id" => 0), $links, "", false), "race" => $run(array("id" => 0), array("contact_id" => array(3))));
		foreach (array("begin", "save", "link", "pointer", "discount", "commit") as $name) { $all["no_" . $name] = $run(array("id" => 0), $links, $name); }
		echo json_encode($all);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('save'), $out['plain']['log'], 'an account alone is saved as before');
	pg_assert_same(array('begin', 'save', 'link', 'pointer', 'discount', 'commit'), $out['new']['log']);
	pg_assert_same(array(true, 40), array($out['new']['done']['success'], $out['new']['done']['id']));
	pg_assert_same(array('begin', 'link', 'save', 'pointer', 'discount', 'commit'), $out['old']['log']);

	foreach (array('no_save', 'no_link', 'no_pointer', 'no_discount', 'no_commit', 'half', 'race') as $name) {
		pg_assert_false($out[$name]['done']['success'], $name);
		pg_assert_true($out[$name]['done']['error'] !== '', $name . ' says why');
		pg_assert_same('rollback', end($out[$name]['log']), $name . ' leaves nothing');
	}

	pg_assert_same(array('begin'), $out['no_begin']['log'], 'no transaction, no write');
	pg_assert_same(array('begin', 'rollback'), $out['race']['log'], 'the other proposal was first');
}

function test_workspace_change_erp_account_rate_is_shown_as_a_rate()
{
	foreach (array(array(0, 0), array(12.5, 1), array(100, 0), array(7.125, 3), array(10, 0)) as $case) {
		pg_assert_same(lang(array('string' => '{var:1}%', 'vars' => array(pg_format_number($case[0], $case[1])))), ws_change_ea_show('erp_account', 'discount_rate', $case[0]));
	}

	pg_assert_same(null, ws_change_ea_show('erp_account', 'payment_days', 5));
	pg_assert_same(null, ws_change_ea_show('erp_quote', 'discount_rate', 5));
}

// Only the card of the one change sets the three: no change in bulk, no flow
// or scheduled change, no drawer.
function test_workspace_change_erp_account_only_a_card_sets_them()
{
	$kind = array('fields' => array('title' => array(), 'contact_id' => array(), 'discount_rate' => array(), 'price_account_id' => array()),
		'card' => array('contact_id', 'discount_rate', 'price_account_id'));

	pg_assert_same(array('title'), array_keys(ws_change_fields_off_card($kind, 'update')));
	pg_assert_same(ws_change_ea_fields(), array_values(array_intersect(ws_change_ea_fields(), $kind['card'])));

	foreach (array('bulk.php' => 2, 'quick_edit.php' => 2, 'scheduled.php' => 1) as $file => $times) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
		pg_assert_same($times, substr_count($source, 'ws_change_fields_off_card('), $file);
	}

	$types = ws_change_types();

	if (isset($types['erp_account'])) {
		pg_assert_same(array(), array_diff(ws_change_ea_fields(), $types['erp_account']['card']));
		pg_assert_true(ws_change_card_only('erp_account', array('notes', 'discount_rate')));
		pg_assert_false(ws_change_card_only('erp_account', array('notes')));

		$done = ws_change_write(array('id' => 1, 'role' => 0), 'erp_account', 'update', array('id' => 1), array('discount_rate' => 5), true);
		pg_assert_same(lang('Only a person applies this change, with the button on its card.'), $done['error']);
	}

	pg_assert_same(3, ws_change_tier('erp_account', 'update', array('contact_id')));
}
