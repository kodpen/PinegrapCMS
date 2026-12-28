<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The documents a chain of changes made: the link of each on the chain's card
 * and the tick that puts them in its channel
 * (includes/workspace/change_chain_files.php over the real engine), and how
 * the card draws and sends them (assets/js/pg_assistant_chain.js).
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
require_once(__DIR__ . '/helpers/chain_card.php');
require_once(__DIR__ . '/assistant_chain_card_test.php');

/**
 * A chain of an order's invoice, delivery note and label, over the real
 * engine; $papers() reads what the steps made, $put() presses to the end.
 */
function assistant_chain_files_test_scene($scene)
{
	return pg_test_change_chain(<<<'SCENE'
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'panel');
$GLOBALS['posted'] = array();
$GLOBALS['full'] = '';
$GLOBALS['holds'] = array('ecommerce' => true, 'erp' => true);
$GLOBALS['known'] = array('invoice:90', 'waybill:60', 'label:30');
db("CREATE TABLE erp_invoices (id INT, full_number TEXT, status TEXT, direction TEXT)");
db("CREATE TABLE erp_waybills (id INT, full_number TEXT, status TEXT)");
db("CREATE TABLE shipment_labels (id INT, number TEXT, driver TEXT, state TEXT, label_file TEXT, label_format TEXT, label_removed_at INT)");
db("INSERT INTO erp_invoices VALUES (90, 'INV/90', 'issued', 'sales')");
db("INSERT INTO erp_waybills VALUES (60, 'DN 60', 'issued')");
db("INSERT INTO shipment_labels VALUES (30, 'TR 30', 'yurt', 'active', 'a.pdf', 'pdf', 0)");
function pg_shipment_label_path($name) { return ''; }
function pg_label_driver($key) { return array(); }
function pg_label_can($key, $what) { return true; }
function pg_label_ready($key) { return true; }
function pg_shipment_label_document($row) { return array('ok' => true, 'error' => '', 'document' => 'L', 'format' => $row['label_format']); }
function pg_shipment_label_svg_pdf($svg) { return 'pdf of ' . $svg; }
function erp_archive_pdf($type, $id, $status, $user) { return $type . $id; }
define('ENABLE_PARASUT', true);
function parasut_order_buttons_on() { return !empty($GLOBALS['parasut']); }
function parasut_order_documents_in_erp() { return false; }
function ws_message_send_file_bytes($viewer, $channel, $body, $name, $bytes, $more) {
	if (($GLOBALS['dies'] ?? '') === $name) { throw new Exception('the request died'); }
	if ($GLOBALS['full'] !== '') { return array('ok' => false, 'error' => $GLOBALS['full'], 'message_id' => 0); }
	$GLOBALS['posted'][] = array($name, $bytes, $body, $more['parent_id'], $more['file_group']);
	return array('ok' => true, 'error' => '', 'message_id' => 70 + count($GLOBALS['posted']));
}
// The orders' own writers have their tests: here a step only makes its document.
$GLOBALS['kinds'] = array('order' => array('check' => function () { return ''; }, 'write' => function ($record, $values, $action) {
	if (isset($GLOBALS['fails'][$action])) { return array('ok' => false, 'error' => $GLOBALS['fails'][$action]); }
	$made = array('invoice' => array('type' => 'invoice', 'id' => 90), 'edocument' => array('type' => 'invoice', 'id' => 90), 'waybill' => array('type' => 'waybill', 'id' => 60), 'label' => array('type' => 'label', 'id' => 30), 'unbill' => array('type' => 'invoice', 'id' => 90));
	return array('ok' => true, 'error' => '', 'id' => 7, 'made' => ws_order_parasut_road($action) ? array('type' => 'order', 'id' => 7) : $made[$action]);
}) + ws_change_types()['order']);
$steps = function ($actions) { return propose(array_map(function ($action) { return array('type' => 'order', 'action' => $action, 'id' => 7); }, $actions)); };
$act = function ($do, $position, $files = null) use ($me) { return ws_change_chain_act($me + $GLOBALS['holds'], 1, $do, $position, array(), $files); };
$papers = function () { return array_map('ws_change_chain_paper_shown', ws_change_chain_papers(ws_change_chain_read(1, 1), ws_refs_resolve(array(), array()), ws_change_types())); };
$offer = function () use ($me) { return ws_change_chain_files_offer($me + $GLOBALS['holds'], ws_change_chain_read(1, 1), ws_channel(3)); };
SCENE
	. "\n" . $scene);
}

function test_assistant_chain_files_links()
{
	$ran = assistant_chain_files_test_scene('
$steps(array("invoice", "edocument", "waybill", "label"));
$none = $papers();
foreach (array(1, 2, 3, 4) as $at) { $act("step", $at); }
$all = $papers();
db("UPDATE erp_invoices SET direction = \'purchase\'");
db("UPDATE shipment_labels SET label_format = \'zpl\'");
$other = $papers();
db("UPDATE erp_invoices SET direction = \'sales\', status = \'draft\'");
db("UPDATE shipment_labels SET state = \'asked\'");
$early = $papers();
$GLOBALS["known"] = array();
return array($none, $all, $other, $early, array_filter($papers()));');

	if ($ran === null) {
		return;
	}

	list($none, $all, $other, $early, $right) = $ran['out'];
	pg_assert_same(array(), $none, 'nothing before a step ran');
	pg_assert_same(array(1, 3, 4), array_keys($all), 'one link a document, at the step that made it');
	pg_assert_same(array('/panel/get_erp_invoice_pdf.php?id=90', '/panel/get_erp_waybill_pdf.php?id=60', '/panel/shipment_label.php?id=30'), array_column($all, 'url'));
	pg_assert_same(array('PDF', 'PDF', 'PDF'), array_column($all, 'word'));
	pg_assert_same(array('', 'No PDF of its own', 'ZPL'), array($other[1]['url'], $other[1]['note'], $other[4]['word']));
	pg_assert_same(array('', 'Still a draft, no PDF yet', '', 'No label to print yet'), array($early[1]['url'], $early[1]['note'], $early[4]['url'], $early[4]['note']));
	pg_assert_same(array(), $right, 'nothing for who may not open them');
}

// A label cancelled since is neither linked nor posted: a parcel sent with it
// is not carried.
function test_assistant_chain_files_a_label_cancelled_since()
{
	$ran = assistant_chain_files_test_scene('
$steps(array("label", "waybill"));
$act("step", 1, true);
db("UPDATE shipment_labels SET state = \'cancelled\'");
$shown = $papers();
$done = $act("step", 2);
return array($shown[1], array_column($GLOBALS["posted"], 0), $done["warnings"]);');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(
		array('url' => '', 'word' => 'PDF', 'note' => 'This label was cancelled'),
		array('DN_60.pdf'),
		array('The document of step 1 was not put in the channel: This label was cancelled'),
	), $ran['out']);
}

// Paraşüt keeps the PDF; a cancelled invoice is not a document it made.
function test_assistant_chain_files_no_file_here()
{
	$ran = assistant_chain_files_test_scene('
$GLOBALS["known"][] = "order:7";
$steps(array("unbill", "waybill"));
$act("step", 1);
$GLOBALS["parasut"] = true;
$done = $act("step", 2, true);
return array($papers(), $GLOBALS["posted"], $done["warnings"]);');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(array(2 => array('note' => 'The PDF is in Paraşüt.', 'url' => '', 'word' => 'PDF')), array(), array()), $ran['out']);
}

// Once each, after the chain's line, under the answer, though it stopped on
// the way and was pressed again.
function test_assistant_chain_files_posted_once()
{
	$ran = assistant_chain_files_test_scene('
$steps(array("invoice", "waybill", "label"));
$act("step", 1, true);
$GLOBALS["fails"]["waybill"] = "No address.";
$act("step", 2);
$stopped = array($GLOBALS["posted"], $offer()["chosen"]);
$GLOBALS["fails"] = array();
$act("again", 2);
$last = $act("step", 3);
$twice = $act("step", 3, true);
ws_change_chain_files_post($me + $GLOBALS["holds"], ws_change_chain_read(1, 1));
return array($stopped, $GLOBALS["posted"], $last["warnings"], $twice["ok"], $last["chain"]["files"]);');

	if ($ran === null) {
		return;
	}

	list($stopped, $posted, $warnings, $twice, $offer) = $ran['out'];
	pg_assert_same(array(array(), true), $stopped, 'a stopped chain posts nothing and keeps the tick');
	pg_assert_same(array(array('INV_90.pdf', 'invoice90', '', 9, 0), array('DN_60.pdf', 'waybill60', '', 9, 71), array('label-TR30.pdf', 'L', '', 9, 71)), $posted, 'no words of the documents, one group');
	pg_assert_same(array(array(), false, null), array($warnings, $twice, $offer));
	pg_assert_same(1, count($ran['told']));
}

function test_assistant_chain_files_leave_the_rest()
{
	$ran = assistant_chain_files_test_scene('
$steps(array("invoice", "waybill"));
$act("step", 1, true);
$act("leave", 2);
return array_column($GLOBALS["posted"], 0);');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array('INV_90.pdf'), $ran['out'], 'only what it made');
}

// Off by default, and off again when the tick is taken away.
function test_assistant_chain_files_not_wanted()
{
	$ran = assistant_chain_files_test_scene('
$steps(array("invoice", "waybill"));
$before = $offer()["chosen"];
$act("step", 1, true);
$act("step", 2, false);
return array($before, $GLOBALS["posted"]);');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(false, array()), $ran['out']);
}

// The rights are asked for again as the files are posted.
function test_assistant_chain_files_rights_at_the_posting()
{
	$scene = '
$steps(array("invoice", "waybill"));
$act("step", 1, true);
%s
$done = $act("step", 2);
return array(array_column($GLOBALS["posted"], 0), $done["warnings"]);';
	$ran = assistant_chain_files_test_scene(sprintf($scene, '$GLOBALS["known"] = array("waybill:60");'));

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(array('DN_60.pdf'), array('The document of step 1 was not put in the channel: You may not open this document.')), $ran['out']);
	$ran = assistant_chain_files_test_scene(sprintf($scene, '$GLOBALS["full"] = "The storage is full.";'));
	pg_assert_same(array('The document of step 1 was not put in the channel: The storage is full.', 'The document of step 2 was not put in the channel: The storage is full.'), $ran['out'][1]);
	$ran = assistant_chain_files_test_scene('
$steps(array("invoice", "unbill"));
$act("step", 1, true);
$act("step", 2);
$first = count($GLOBALS["posted"]);
$meta = ws_change_chain_meta(ws_change_chain_read(1, 1)[0]);
unset($meta["files"]["sent"]);
ws_change_chain_meta_keep(1, $meta);
$GLOBALS["shut"] = true;
$GLOBALS["room"] = array("archived_at" => 5);
$shut = ws_change_chain_files_post($me + $GLOBALS["holds"], ws_change_chain_read(1, 1));
$GLOBALS["room"] = array();
return array($first, $shut, ws_change_chain_files_post($me + $GLOBALS["holds"], ws_change_chain_read(1, 1)), count($GLOBALS["posted"]));');
	pg_assert_same(array(1, array('The PDFs were not put in the channel. This channel is archived. It can be read but not written in.'), array('The PDFs were not put in the channel. You cannot post in that channel.'), 1), $ran['out']);
}

// The carrier's ZPL is no PDF, its SVG is made one; a request that died with
// the file on its way does not post it again.
function test_assistant_chain_files_label_and_break()
{
	$ran = assistant_chain_files_test_scene('
db("UPDATE shipment_labels SET label_format = \'zpl\'");
$steps(array("label", "waybill"));
$act("step", 1, true);
$GLOBALS["dies"] = "DN_60.pdf";
try { $act("step", 2); } catch (Exception $died) { }
$GLOBALS["dies"] = "";
db("UPDATE shipment_labels SET label_format = \'svg\'");
$left = ws_change_chain_files_post($me + $GLOBALS["holds"], ws_change_chain_read(1, 1));
return array($GLOBALS["posted"], $left);');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(array(array('label-TR30.pdf', 'pdf of L', '', 9, 0)), array()), $ran['out']);
}

function test_assistant_chain_files_offer()
{
	$ran = assistant_chain_files_test_scene('
$steps(array("invoice", "label"));
$out = array($offer()["text"]);
$GLOBALS["room"] = array("kind" => "guest");
$out[] = $offer()["text"];
$GLOBALS["room"] = array("kind" => "public");
$out[] = $offer()["text"];
$GLOBALS["room"] = array("kind" => "assistant");
$out[] = $offer();
$GLOBALS["room"] = array();
$GLOBALS["holds"] = array("ecommerce" => true);
$out[] = $offer() !== null;
$GLOBALS["holds"] = array();
$out[] = $offer();
return $out;');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(
		'Every member of the channel will be able to open them.',
		'Every member of the channel will be able to open them. The guests of the channel will be able to open them too.',
		'This channel is open to the whole team: everybody in it will be able to open them.',
		null, true, null,
	), $ran['out']);
}

function test_assistant_chain_files_no_document_no_offer()
{
	$ran = assistant_chain_files_test_scene('
propose(array(array("type" => "order", "action" => "unbill", "id" => 7), array("type" => "order", "id" => 7, "fields" => array("title" => "B"))));
return array(count(ws_change_chain_read(1, 1)), $offer());');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(2, null), $ran['out']);
}

// A return's label and an invoice issued on its own record are documents too:
// what is linked and posted is offered.
function test_assistant_chain_files_offer_of_a_return_and_an_invoice()
{
	$ran = assistant_chain_files_test_scene('
$kind = function ($label, $tag, $actions, $made) { return array("label" => $label, "tag" => $tag, "actions" => $actions, "names" => array("title"), "fields" => array("title" => array("text", 50, "Title", "title")),
	"check" => function () { return ""; }, "write" => function ($record) use ($made) { return array("ok" => true, "error" => "", "id" => (int) $record["id"], "made" => $made); }); };
$GLOBALS["kinds"] += array("return" => $kind("Return", "", array("update", "label"), array("type" => "label", "id" => 30)), "erp_invoice" => $kind("Invoice", "invoice", array("update", "issue", "edocument", "email"), array("type" => "invoice", "id" => 90)));
db("INSERT INTO records (id, kind, title) VALUES (11, \'return\', \'R\'), (90, \'erp_invoice\', \'I\')");
$out = array();
foreach (array(array("return", 11, "label"), array("erp_invoice", 90, "issue"), array("erp_invoice", 90, "edocument"), array("erp_invoice", 90, "email")) as $one) {
	$asked = propose(array(array("type" => $one[0], "id" => $one[1], "fields" => array("title" => "B" . $one[2])), array("type" => $one[0], "id" => $one[1], "action" => $one[2])));
	$first = (int) db_value("SELECT MAX(chain_id) FROM ws_ai_changes");
	$rows = ws_change_chain_read($first, 1);
	$has = function ($holds) use ($me, $rows) { return ws_change_chain_files_offer($me + $holds, $rows, ws_channel(3)) !== null; };
	$out[$one[0] . "." . $one[2]] = array(is_array($asked), $has(array("erp" => true)), $has(array("ecommerce" => true)));
}
return $out;');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(
		'return.label'          => array(true, false, true),
		'erp_invoice.issue'     => array(true, true, false),
		'erp_invoice.edocument' => array(true, true, false),
		'erp_invoice.email'     => array(true, false, false),
	), $ran['out'], json_encode($ran));
}

// The card draws the link, the sentence and the tick, and sends the tick.
function test_assistant_chain_files_on_the_card()
{
	$files = array('label' => 'Put the PDFs in this channel', 'text' => 'Every member.', 'chosen' => false);
	$pdf = array('url' => '/panel/get_erp_invoice_pdf.php?id=90', 'word' => 'PDF', 'note' => '');
	$out = assistant_chain_card_test_page(array(
		pg_test_chain_card(array('files' => $files)),
		pg_test_chain_card(array('state' => 'done', 'applied' => 2, 'next' => 0, 'can_apply' => false, 'can_leave' => false, 'decided' => '15:24'), 'done', array(1 => array('made_html' => 'INV-9', 'file' => $pdf), 2 => array('made_html' => 'DN-1', 'file' => array('url' => '', 'word' => 'PDF', 'note' => 'Still a draft, no PDF yet')))),
		pg_test_chain_card(array('id' => 12, 'files' => array('chosen' => true) + $files)),
	), <<<'JS'
var links = function (node) { return node.all().filter(function (one) { return one.tagName === "a"; }); };
var box = function (node) { return node.all().filter(function (one) { return one.tagName === "label" && one.textContent.indexOf("Put the PDFs") === 0; }).map(function (one) { return one.children[0]; })[0]; };
var bodies = [], plain = window.fetch;
window.fetch = function (url, options) { bodies.push(JSON.parse(options.body).files); return plain(url, options); };
var node = window.pgAssistantChain.card(cards[0], given);
out.first = [box(node).checked, node.textContent.indexOf("Every member.") > 0];
set(box(node), true);
answers = [said(cards[1])];
press(node, "Apply 2 steps");
await settle();
out.sent = bodies;
out.links = links(node).map(function (one) { return [one.href, one.target, one.textContent]; });
out.text = node.textContent;
out.gone = box(node) === undefined;
out.kept = box(window.pgAssistantChain.card(cards[2], given)).checked;
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array(false, true), true, true, true), array($out['first'], $out['sent'][0], $out['gone'], $out['kept']));
	pg_assert_same(array(array($pdf['url'], '_blank', 'PDF')), $out['links']);
	pg_assert_contains('Still a draft, no PDF yet', $out['text']);
}
