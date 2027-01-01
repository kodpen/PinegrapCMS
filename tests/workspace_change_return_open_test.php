<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A return an assistant opens for an order, and the return's label
 * (includes/workspace/change_return_open.php), alone and as the steps of one
 * chain: what is refused before the card, what the card says, the tick of a
 * return the customer could not ask for, and that two presses, two people
 * and a chain that broke off make one return and one label. The label's own
 * locks run as they are written, between processes that share a site.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/change_chain_scene.php');

/**
 * A shop: order 7 with two lines in one delivery (11: 3 left, 12: 1 left)
 * and one in another (13), a carrier service, and the return 21, approved.
 *
 * @param string $scene PHP that returns a value
 * @return string for pg_test_change_chain()
 */
function workspace_change_return_open_test_scene($scene)
{
	return '
$GLOBALS["holds"] = array("ecommerce" => true, "erp" => false);
$GLOBALS["shop"] = array("breach" => "", "counter" => false, "mail" => "ada@example.com", "answer" => "", "driver" => true, "dies" => false, "slow" => 0, "suggests" => "ups");
define("PG_RETURN_NOTE_MAX", 2000);
define("PG_RETURN_REPEAT_SECONDS", 60);
$columns = "decision_note TEXT DEFAULT \'\', carrier TEXT DEFAULT \'\', carrier_code TEXT DEFAULT \'\', tracking_number TEXT DEFAULT \'\', ship_to_id INT DEFAULT 4, source TEXT DEFAULT \'\', requested_by INT DEFAULT 0, requested_at INT DEFAULT 0, decided_at INT DEFAULT 0, shipped_at INT DEFAULT 0, received_at INT DEFAULT 0, refunded_at INT DEFAULT 0, closed_at INT DEFAULT 0, goods_waived_at INT DEFAULT 0, order_number TEXT DEFAULT \'1007\', type TEXT DEFAULT \'normal\'";
if (!$GLOBALS["made"]) {
	foreach (explode(", ", $columns) as $column) { db("ALTER TABLE records ADD COLUMN " . $column); }
	db("DROP VIEW orders");
	db("CREATE VIEW orders AS SELECT id, status, order_number, type FROM records WHERE kind = \'order\'");
	db("CREATE VIEW order_returns AS SELECT id, status, order_id, ship_to_id, source, requested_by, requested_at, carrier, carrier_code FROM records WHERE kind = \'return\'");
	db("CREATE TRIGGER coded INSTEAD OF UPDATE ON order_returns BEGIN UPDATE records SET carrier_code = NEW.carrier_code WHERE id = NEW.id; END");
	db("CREATE TABLE order_return_items (return_id INT, order_item_id INT, quantity INT)");
	db("CREATE TABLE shipment_labels (id INTEGER PRIMARY KEY AUTOINCREMENT, order_return_id INT, ship_to_id INT, is_return INT DEFAULT 1, driver TEXT DEFAULT \'test\', state TEXT)");
	db("CREATE TABLE mails (id INTEGER PRIMARY KEY AUTOINCREMENT, what TEXT)");
	db("INSERT INTO records (id, kind, title, status, order_id, carrier) VALUES (21, \'return\', \'Return 21\', \'approved\', 7, \'ups\'), (22, \'return\', \'Return 22\', \'requested\', 7, \'\')");
}
$source = str_replace("\r\n", "\n", file_get_contents(PG_FUNCTIONS_DIR . "/includes/fn/returns.php") . file_get_contents(PG_FUNCTIONS_DIR . "/includes/fn/return_tickets.php") . file_get_contents(PG_FUNCTIONS_DIR . "/includes/fn/shipment_labels.php") . file_get_contents(PG_FUNCTIONS_DIR . "/includes/fn/return_never_left.php"));
foreach (array("pg_return_moves", "pg_return_next_statuses", "pg_return_can_move", "pg_return_can_give_back", "pg_return_can_take_up", "pg_return_not_refundable_text", "pg_return_take_up_text", "pg_return_waive_text",
	"pg_return_stamp_column", "pg_return_can_waive_goods", "pg_return_can_refund", "pg_return_staff_actions", "pg_return_status_label", "pg_return_statuses", "pg_return_status", "pg_return_text", "pg_return_refund_order_open",
	"pg_return_received_at_once", "pg_return_staff_quantities", "pg_return_staff_quantity_errors", "pg_return_staff_asked", "pg_return_staff_breach_text", "pg_return_staff_notice", "pg_return_mail_failure_text",
	"pg_return_approval_needs_note", "pg_return_approval_note_text", "pg_return_staff_refusal", "pg_return_create_label", "pg_shipment_label_create_for_return", "pg_shipment_label_return_lock_name", "pg_shipment_label_return_plan",
	"pg_shipment_label_asked_pick", "pg_shipment_label_asked_refusal", "pg_return_never_left", "pg_return_never_left_approval_refusal") as $name) {
	if (!preg_match("/^function " . $name . "\\(.*?^}$/ms", $source, $code)) { exit("no " . $name); }
	eval(preg_replace("/^\s*require_once\(PG_FUNCTIONS_DIR[^\n]*\n/m", "", $code[0]));
}
function pg_returns_ready() { return true; }
function pg_return_reasons() { return array("damaged" => "Damaged", "other" => "Other"); }
function pg_cart_posted_quantity($posted) { return trim((string) $posted); }
function pg_audit($action, $table, $id) { }
function pg_return_touch_sql() { return ""; }
function pg_return_audit_fields($return) { return array(); }
function pg_return_label_code_change($return, $code, $carrier) { return array("carrier_code" => $code); }
function pg_mail_last_error($set = null) { return ""; }
function pg_return_send_address() { return "Depo Sokak 1"; }
function pg_return_exchange_freed($return) { return false; }
function pg_return_rest_open($return) { return false; }
function pg_return_without_goods($return) { return ($return["status"] === "approved") && ((int) ($return["goods_waived_at"] ?? 0) > 0); }
function pg_return_carrier($carrier) { return strtolower(trim((string) $carrier)); }
function pg_return_carrier_label($carrier) { return strtoupper($carrier); }
function pg_return_carrier_with_code($carrier, $codes) { return array("carrier" => pg_return_carrier($carrier), "carrier_code" => ""); }
function pg_return_suggested_approval($return) { return array("carrier" => $GLOBALS["shop"]["suggests"], "carrier_code" => ""); }
function pg_return_load($id) { return ws_change_record("return", $id); }
function pg_return_staff_mail_to($id) { return $GLOBALS["shop"]["mail"]; }
function pg_return_staff_open($id, $type, $today) {
	$line = function ($id, $name, $left) { return array("id" => $id, "name" => $name, "returnable" => $left); };
	$at = function ($ship, $lines) { return array("ship_to_id" => $ship, "breach" => $GLOBALS["shop"]["breach"], "lines" => $lines, "state" => array("counter" => $GLOBALS["shop"]["counter"])); };

	return array("deliveries" => array(4 => $at(4, array($line(11, "Mug", 3), $line(12, "Cup", 1))), 5 => $at(5, array($line(13, "Jug", 2)))), "unpaid" => false, "empty" => "");
}
function pg_return_create_check($order, $ship, $quantities, $reason, $note, $options) {
	$left = array(11 => 3, 12 => 1, 13 => 2);
	foreach ($quantities as $id => $quantity) { if ($quantity > $left[$id]) { return array("ok" => false, "code" => "quantity_too_high", "error" => "More than is left."); } }
	return array("ok" => true, "code" => "", "error" => "");
}
function pg_return_staff_record($order, $ship, $quantities, $reason, $note, $options) {
	$GLOBALS["did"][] = "open " . $order . "/" . $ship . " " . json_encode($quantities) . " " . $reason . ($options["notify"] ? " mailed" : "") . (!empty($options["never_left"]) ? " never left" : "");
	db_q("INSERT INTO records (kind, title, status, order_id, ship_to_id, source, requested_by, requested_at) VALUES (\'return\', \'New return\', ?, ?, ?, \'panel\', ?, ?)", array($GLOBALS["shop"]["counter"] ? "received" : "requested", $order, $ship, $options["user_id"], time()));
	$id = insert_id();
	foreach (array_filter($quantities) as $item => $quantity) { db_q("INSERT INTO order_return_items VALUES (?, ?, ?)", array($id, $item, $quantity)); }
	if ($GLOBALS["shop"]["dies"] === "open") { throw new Exception("the request died"); }
	return array("ok" => true, "code" => "", "error" => "", "id" => $id) + ($options["notify"] ? array("mailed" => true) : array());
}
function pg_return_send_label_mail($id) { db_q("INSERT INTO mails (what) VALUES (?)", array("label of " . $id)); return true; }
function pg_shipment_labels_ready() { return true; }
function pg_shipment_labels_link_returns() { return true; }
function pg_shipment_label_rows($ship) { return db_items("SELECT * FROM shipment_labels WHERE ship_to_id = " . (int) $ship . " ORDER BY id DESC"); }
function pg_shipment_label_drivers() { return $GLOBALS["shop"]["driver"] ? array("test" => array("ups")) : array(); }
function pg_shipment_label_driver_pick($carrier, $drivers) { foreach ($drivers as $key => $carriers) { if (in_array($carrier, $carriers, true) || ($carrier === "")) { return $key; } } return ""; }
function pg_shipment_label_driver_name($driver) { return "Test Kargo"; }
function pg_label_driver($driver) { return array("label" => "Test Kargo"); }
function pg_label_can($driver, $what) { return true; }
function pg_label_ready($driver) { return true; }
// The service, slow to answer: what the row is asked for first, as the site does.
function pg_shipment_label_return_open($return, $user, $confirm = false) {
	global $shop;
	$no = array("ok" => false, "error" => "", "id" => 0, "code" => "", "carrier" => "");
	$plan = pg_shipment_label_return_plan(pg_return_load($return["id"]), pg_shipment_label_rows($return["ship_to_id"]), pg_shipment_label_drivers(), $confirm);
	if ($plan["driver"] === "") { return array("error" => $plan["error"]) + $no; }
	usleep($shop["slow"] * 1000);
	db_q("INSERT INTO shipment_labels (order_return_id, ship_to_id, state) VALUES (?, ?, ?)", array($return["id"], $return["ship_to_id"], ($shop["answer"] === "unclear") ? "asked" : "active"));
	$id = insert_id();
	$GLOBALS["did"][] = "label of " . $return["id"] . " by " . $user;
	if ($shop["answer"] === "unclear") { return array("error" => "Test Kargo did not say whether the label was created.") + $no; }
	if ($shop["answer"] === "beside") { return array("error" => "A return label is being created for this request.") + $no; }
	if ($shop["dies"] === "label") { throw new Exception("the request died"); }
	return array("ok" => true, "id" => $id, "code" => "R-" . $id) + $no;
}
// Waits until as many processes as there are stand at this line.
function together($folder, $many) {
	touch($folder . "/here-" . getmypid());
	for ($i = 0; ($i < 1000) && (count(glob($folder . "/here-*")) < $many); $i++) { usleep(10000); }
}
take("ai_store_kinds", array("ws_ai_store_return_refusal", "ws_ai_store_return_options", "ws_ai_store_return_moves", "ws_ai_store_cart_quote_lines"), $argv[1]);
take("change_return_open", null, $argv[1]);

$GLOBALS["kinds"] = array("return" => array("label" => "Return", "tag" => "", "actions" => array("create", "update", "label"), "names" => array("title"), "hangs" => array("order" => "order_id"), "follows" => true,
	"fields" => array("status" => array("text", 50, "Status", "status"), "note" => array("text", 2000, "Note", "decision_note"), "carrier" => array("text", 32, "Carrier", "carrier")),
	"create" => array("lines" => array("text", 50, "Items", "")) + ws_return_open_fields(),
	"choices" => array("late" => array("actions" => array("create"), "form" => "tick", "label" => "Open it outside its return period", "shows" => "ws_return_open_late")),
	"check" => function ($record, $values, $action) {
		if ($action === "create") { return ws_return_open_read($values, 1)["why"]; }
		return ($action === "label") ? ws_return_label_refusal($record, $values) : ws_ai_store_return_refusal($record["status"], $values, ws_ai_store_return_moves($record));
	},
	"write" => function ($record, $values, $action) {
		if ($action === "create") { return ws_return_open_write(array("id" => 1), $values); }
		if ($action === "label") { return ws_return_label_write(array("id" => 1), $record); }
		$GLOBALS["did"][] = "return " . $record["status"] . ">" . $values["status"];
		foreach (ws_change_chain_left_return($record, $values) as $column => $value) { alter($record["id"], $column, $value); }
		return array("ok" => true, "error" => "", "id" => (int) $record["id"]);
	}));
$open = function ($lines = "11 x 2", $more = array()) { return array("type" => "return", "action" => "create", "fields" => array("order_id" => 7, "lines" => $lines, "reason" => "damaged") + $more); };
$approve = array("type" => "return", "id" => "step:1", "fields" => array("status" => "approved"));
$label = function ($id) { return array("type" => "return", "action" => "label", "id" => $id); };
$labels = function () { return (int) db_value("SELECT COUNT(*) FROM shipment_labels"); };
' . $scene;
}

function workspace_change_return_open_test_run($scene)
{
	return pg_test_change_chain(workspace_change_return_open_test_scene($scene));
}

function test_workspace_change_return_open_approve_and_label_are_one_chain()
{
	$ran = workspace_change_return_open_test_run('
$ids = propose(array($open("11 x 2", array("notify" => true)), $approve, $label("step:1")));
return array($ids, array_map(function ($row) { return ws_change_chain_meta($row)["after"] ?? null; }, db_items("SELECT * FROM ws_ai_changes ORDER BY chain_position")),
	press(1, "step", 1), press(1, "step", 2), press(1, "step", 3), press(1, "step", 3), $labels(), db_items("SELECT order_return_id FROM shipment_labels"), db_values("SELECT what FROM mails"), $GLOBALS["told"], steps(), db_value("SELECT carrier_code FROM records WHERE id = 23"));');

	if ($ran === null) {
		return;
	}

	pg_assert_true(is_array($ran['out'][0]), 'the chain is taken: ' . json_encode($ran['out'][0]));
	pg_assert_same(array(array(), array(1), array(2, 1)), array_map(function ($after) { rsort($after); return $after; }, array_map('array_values', $ran['out'][1])), 'the label waits for the approval, which waits for the return');
	pg_assert_same(array('ok', 'ok', 'ok'), array_column(array_slice($ran['out'], 2, 3), 0), json_encode($ran['out']));
	pg_assert_same(1, $ran['out'][6], 'pressed twice, made once');
	pg_assert_same(array(23), array_map('intval', array_column($ran['out'][7], 'order_return_id')), 'the label is of the return step 1 opened');
	pg_assert_same(array('label of 23'), $ran['out'][8]);
	pg_assert_same(array('open 7/4 {"11":"2","12":""} damaged mailed', 'return requested>approved', 'label of 23 by 1'), $ran['did']);
	pg_assert_same('R-1', $ran['out'][11]);
	pg_assert_true(strpos(json_encode($ran['out'][9]), 'ada@') === false, 'the decision names no customer');
}

function test_workspace_change_return_open_a_step_the_opened_return_does_not_allow_is_refused()
{
	$ran = workspace_change_return_open_test_run('
$refund = array("type" => "return", "id" => "step:1", "fields" => array("status" => "refunded"));
$out = array(
	propose(array($open(), $label("step:1"))),
	propose(array($open(), $approve, $label("step:1"), $label("step:1"))),
	propose(array($open(), $refund)),
	propose(array($open("11 x 9"), $approve)),
	propose(array($open("11 x 1, 13 x 1"), $approve)),
	propose(array($open("99 x 1"), $approve)),
	propose(array($label(22), $approve)));
$GLOBALS["shop"]["driver"] = false;
$out[] = propose(array($open(), $approve, $label("step:1")));
$GLOBALS["shop"]["driver"] = true; $GLOBALS["shop"]["mail"] = "";
$out[] = propose(array($open("11 x 1", array("notify" => true)), $approve));
return $out;');

	if ($ran === null) {
		return;
	}

	$says = array('only for an approved request', 'Step 3 already makes the label', 'once the return is opened', 'More than is left', '', 'order_item_id', 'only for an approved request', 'No carrier label service', 'no e-mail address');

	foreach ($says as $at => $text) {
		pg_assert_true(is_string($ran['out'][$at]) && (($text === '') || (strpos($ran['out'][$at], $text) !== false)), $at . ' is refused with "' . $text . '": ' . json_encode($ran['out'][$at]));
	}

	pg_assert_same(array(), $ran['did'], 'nothing is written');
}

// "11 x 1" twice was merged into one before the return's own rule saw it: a
// return of one unit was opened, and nobody was told.
function test_workspace_change_return_open_a_line_named_twice_is_refused()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_return_open.php');

	$field = array('lines', array(100, 40), 'Items', '', 'each');
	$sent = array('twice' => array('11 x 1', '11 x 1'), 'twice_in_text' => "11 x 1\n11 x 1", 'glued' => '11 x 1,12 x 1', 'decimal' => '11 x 1,5', 'word' => array('11 x 1', 'mug'),
		'comma' => '11 x 2, 12 x 1', 'lines' => "11 x 2\n12 x 1", 'list' => array('11 x 2', '12 x 1'));
	$read = array_map(function ($value) use ($field) { return ws_change_value($field, $value); }, $sent);

	pg_assert_contains("lang('Items to Return'), '', 'each')", pg_test_function_source('ws_return_open_fields'));

	$ran = workspace_change_return_open_test_run('
$values = function ($lines) { return array("order_id" => array(7), "lines" => $lines, "reason" => "damaged"); };
$out = array();
foreach (' . var_export($read, true) . ' as $name => $lines) {
	$read = ws_return_open_read($values($lines), 1);
	$out[$name] = array($read["why"], array_map("intval", array_filter($read["quantities"])));
}
$out["write"] = ws_return_open_write(array("id" => 1), $values(array("11 x 1", "11 x 1")));
return $out;');

	if ($ran === null) {
		return;
	}

	foreach (array('twice', 'twice_in_text', 'glued', 'decimal', 'word') as $name) {
		pg_assert_contains('Name what comes back in lines', $ran['out'][$name][0], $name);
		pg_assert_contains('11: Mug × 3', $ran['out'][$name][0], $name . ' says what can come back');
	}

	foreach (array('comma', 'lines', 'list') as $name) {
		pg_assert_same(array('', array(11 => 2, 12 => 1)), $ran['out'][$name], $name);
	}

	pg_assert_same(false, $ran['out']['write']['ok'], 'nor is it written');
	pg_assert_same(array(), $ran['did']);
}

// Units that never left the shop: nothing is sent back, so no way of approving
// that asks for them and no e-mail to the customer.
function test_workspace_change_return_open_units_that_never_left()
{
	$ran = workspace_change_return_open_test_run('
$never = array("never_left" => true);
$out = array(
	propose(array($open("11 x 1", $never), $approve)),
	propose(array($open("11 x 1", $never + array("notify" => true)), $approve)),
	ws_return_open_warning(array("order_id" => array(7), "lines" => array("11 x 1"), "reason" => "damaged") + $never, 1));
$out[] = ws_return_open_write(array("id" => 1), array("order_id" => array(7), "lines" => array("11 x 1"), "reason" => "damaged") + $never);
return $out;');

	if ($ran === null) {
		return;
	}

	pg_assert_contains('Approve the return without the goods', json_encode($ran['out'][0]));
	pg_assert_contains('leave notify out', json_encode($ran['out'][1]));
	pg_assert_contains('no longer waits for them', $ran['out'][2]);
	pg_assert_same(true, $ran['out'][3]['ok']);
	pg_assert_same(array('open 7/4 {"11":"1","12":""} damaged never left'), $ran['did']);
}

function test_workspace_change_return_open_late_is_a_tick_of_its_own()
{
	$ran = workspace_change_return_open_test_run('
$in_time = ws_return_open_late("create", 0, array("order_id" => array(7), "lines" => array("11 x 1"), "reason" => "damaged"));
$GLOBALS["shop"]["breach"] = "window_closed";
$said = ws_return_open_warning(array("order_id" => 7, "lines" => array("11 x 1"), "reason" => "damaged"), 1);
propose(array($open(), $approve));
return array($in_time, press(1, "step", 1), steps(), $GLOBALS["did"], press(1, "step", 1, array("late" => true)), steps(), press(1, "step", 1, array("late")), steps(), $said);');

	if ($ran === null) {
		return;
	}

	pg_assert_same(null, $ran['out'][0], 'a return in time asks for nothing');
	pg_assert_true($ran['out'][1][0] !== 'ok', 'a late one is not opened without its tick');
	pg_assert_same(array(1 => 'pending', 2 => 'pending'), $ran['out'][2], 'the step waits');
	pg_assert_same(array(), $ran['out'][3]);
	pg_assert_same('applied', $ran['out'][7][1], 'with the tick it is');
	pg_assert_same(1, count($ran['did']));
	pg_assert_same('The customer is not told by e-mail that the return was opened.', $ran['out'][8], 'the late sentence stands at the tick alone');
}

// The site made it, the process ended before it could say so.
function test_workspace_change_return_open_a_chain_that_broke_off_makes_no_second_return_or_label()
{
	$ran = workspace_change_return_open_test_run('
propose(array($open(), $approve, $label("step:1")));
$die = function ($at, $position) { $GLOBALS["shop"]["dies"] = $at; try { press(1, "step", $position); } catch (Exception $e) { } $GLOBALS["shop"]["dies"] = false; $GLOBALS["locks"] = array(); db("UPDATE ws_ai_changes SET status = \'pending\' WHERE status = \'applying\'"); };
$die("open", 1);
$out = array(steps(), press(1, "step", 1), press(1, "step", 2));
$die("label", 3);
$out[] = press(1, "step", 3);
$out[] = steps();
$out[] = array((int) db_value("SELECT COUNT(*) FROM records WHERE kind = \'return\'"), $labels());
return $out;');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array('ok', 'ok', 'ok'), array_column(array_slice($ran['out'], 1, 3), 0), json_encode($ran));
	pg_assert_same(array(1 => 'applied', 2 => 'applied', 3 => 'applied'), $ran['out'][4]);
	pg_assert_same(array(3, 1), $ran['out'][5], 'one more return than the shop had, one label');
}

function test_workspace_change_return_open_an_unclear_label_is_not_asked_for_again()
{
	$ran = workspace_change_return_open_test_run('
propose(array($open(), $approve, $label("step:1")));
press(1, "step", 1); press(1, "step", 2);
$GLOBALS["shop"]["answer"] = "unclear";
$out = array(press(1, "step", 3));
$GLOBALS["shop"]["answer"] = "";
$out[] = press(1, "step", 3);
$out[] = propose(array($label(23), array("type" => "return", "id" => 22, "fields" => array("status" => "approved"))));
$out[] = $labels();
return $out;');

	if ($ran === null) {
		return;
	}

	pg_assert_contains('did not say', $ran['out'][0][0]);
	pg_assert_true($ran['out'][1][0] !== 'ok', 'not pressed through a second time');
	pg_assert_contains('own screen', is_string($ran['out'][2]) ? $ran['out'][2] : '', 'where a person confirms it');
	pg_assert_same(1, $ran['out'][3]);
}

// Somebody pressed on the return's own screen in the same moment.
function test_workspace_change_return_label_made_beside_the_press_ends_the_step()
{
	$ran = workspace_change_return_open_test_run('
propose(array($open(), $approve, $label("step:1")));
press(1, "step", 1); press(1, "step", 2);
$GLOBALS["shop"]["answer"] = "beside";
return array(press(1, "step", 3), steps(), $labels());');

	if ($ran === null) {
		return;
	}

	pg_assert_same('ok', $ran['out'][0][0]);
	pg_assert_same(array('applied', 1), array($ran['out'][1][3], $ran['out'][2]), 'done: the label is there');
}

function workspace_change_return_open_test_folder()
{
	$folder = sys_get_temp_dir() . '/pg-return-label-' . getmypid() . '-' . bin2hex(random_bytes(4));
	mkdir($folder);

	return $folder;
}

function workspace_change_return_open_test_folder_gone($folder)
{
	array_map('unlink', glob($folder . '/*'));
	rmdir($folder);
}

// Two people have a card each for the same return and press at one time; or
// one card is pressed twice.
function test_workspace_change_return_label_two_processes_make_one_label()
{
	foreach (array('two cards' => array(1, 3), 'one card twice' => array(1, 1)) as $what => $chains) {
		$folder = workspace_change_return_open_test_folder();
		$other = 'array("type" => "return", "id" => 22, "fields" => array("status" => "approved"))';
		$set = pg_test_change_chain_beside($folder, array(workspace_change_return_open_test_scene('return array(propose(array($label(21), ' . $other . ')), propose(array($label(21), ' . $other . '), 2));')));

		if ($set === null) {
			workspace_change_return_open_test_folder_gone($folder);

			return;
		}

		$scenes = array();

		foreach ($chains as $at => $chain) {
			$scenes[] = workspace_change_return_open_test_scene('$GLOBALS["shop"]["slow"] = 400; together(' . var_export($folder, true) . ', 2); $first = press(' . $chain . ', "step", 1, array(), ' . ($at + 1) . '); return array($first, $labels());');
		}

		$ran = pg_test_change_chain_beside($folder, $scenes);
		$after = pg_test_change_chain_beside($folder, array(workspace_change_return_open_test_scene('$again = array(); foreach (array(' . implode(', ', array_unique($chains)) . ') as $chain) { $again[] = press($chain, "step", 1); } return array($labels(), db_values("SELECT what FROM mails"), $again);')))[0];
		workspace_change_return_open_test_folder_gone($folder);

		pg_assert_same(array(1, array('label of 21')), array_slice((array) $after['out'], 0, 2), $what . ': one label, one e-mail; ' . json_encode(array($set, $ran, $after)));
		pg_assert_same(1, count(array_filter(array_merge($ran[0]['did'] ?? array(), $ran[1]['did'] ?? array(), $after['did'] ?? array()))), $what . ': the service was asked once');
	}
}

function test_workspace_change_return_open_says_when_only_kept_parts_are_left()
{
	$ran = workspace_change_return_open_test_run('
$delivery = array(4 => array("ship_to_id" => 4, "lines" => array(array("id" => 11, "name" => "Set", "returnable" => 0, "kept_parts" => array(76 => array("product_id" => 76, "name" => "Mug", "open" => 1))))));
return ws_return_open_delivery($delivery, array(11 => 1));');

	if ($ran === null) {
		return;
	}

	pg_assert_same(null, $ran['out']['delivery']);
	pg_assert_true(strpos($ran['out']['why'], 'parts kept of a returned set') !== false, 'not an empty list of what can be returned: ' . $ran['out']['why']);
}
