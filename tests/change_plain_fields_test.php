<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for HTML in the plain text fields of an assistant's proposals
 * (includes/workspace/change_plain_fields.php): what counts as a tag, the
 * refusal by field, and what a record that is read says of its fields.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_plain_fields.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function change_plain_fields_test_record()
{
	return array(
		'__answers'      => array('body' => 'Old', 'story' => ''),
		'__answer_kinds' => array('body' => array('rich' => false), 'story' => array('rich' => true)),
	);
}

function change_plain_fields_test_answers($from, $to)
{
	return array(array('name' => 'answers', 'from' => $from, 'to' => $to));
}

function test_change_plain_fields_tags()
{
	foreach (array('<a href="/x">First</a>', '<b>x</b>', 'one<br>two', 'one<br />two', '<img src=/a.jpg>', '<P class="x">open') as $text) {
		pg_assert_same(1, count(ws_plain_field_tags($text)), 'code: ' . $text);
	}

	foreach (array('a < b', '&lt;b&gt;x&lt;/b&gt;', 'Size <M>', 'Size <S> or <b>', '<Şişli>', 'a <b and c> d', '1 < 2 > 0', '', null, array('<br>')) as $text) {
		pg_assert_same(array(), ws_plain_field_tags($text), 'text: ' . var_export($text, true));
	}
}

function test_change_plain_fields_answers()
{
	$record = change_plain_fields_test_record();
	$from = array('body' => 'Old', 'story' => '');
	$link = 'Old <a href="/no-such-page-here">İlk bağlantı</a>';

	$refusal = ws_plain_fields_refusal('form', $record, change_plain_fields_test_answers($from, array('body' => $link) + $from));
	pg_assert_contains('body', $refusal, 'the field is named');
	pg_assert_contains('<a href="/no-such-page-here">', $refusal, 'with the tag');
	pg_assert_same('', ws_plain_fields_refusal('form', $record, change_plain_fields_test_answers($from, array('story' => $link) + $from)), 'a rich text takes it');
	pg_assert_same('', ws_plain_fields_refusal('form', $record, change_plain_fields_test_answers($from, array('body' => 'a < b, &lt;') + $from)), 'a lone sign is text');
	pg_assert_same('', ws_plain_fields_refusal('form', $record, change_plain_fields_test_answers($from, array('else' => $link))), 'a field that is not known is another check\'s');

	$held = array('body' => $link, 'story' => '');
	pg_assert_same('', ws_plain_fields_refusal('form', $record, change_plain_fields_test_answers($held, array('body' => $link . ' more') + $held)), 'a tag that was there does not stop another change');
	pg_assert_same('', ws_plain_fields_refusal('form', $record, change_plain_fields_test_answers($held, array('body' => 'clean') + $held)), 'and may be taken out');
	pg_assert_true(ws_plain_fields_refusal('form', $record, change_plain_fields_test_answers($held, array('body' => $link . $link) + $held)) !== '', 'one more is refused');
}

function test_change_plain_fields_kinds()
{
	$one = function ($name, $to) {
		return array(array('name' => $name, 'from' => '', 'to' => $to));
	};

	foreach (array('product' => 'short_description', 'product_new' => 'title', 'product_group' => 'short_description', 'variant_set' => 'name', 'calendar_event' => 'location', 'page' => 'meta_description') as $type => $name) {
		pg_assert_true(ws_plain_fields_refusal($type, null, $one($name, '<b>x</b>')) !== '', $type . ' ' . $name);
	}

	foreach (array('product', 'product_new', 'product_group', 'variant_set') as $type) {
		pg_assert_same('', ws_plain_fields_refusal($type, null, $one('full_description', '<b>x</b>')), $type . ' takes HTML in its description');
	}

	pg_assert_same('', ws_plain_fields_refusal('note', null, $one('title', '<b>x</b>')), 'a kind not listed is left alone');

	// Every field named is one the kind has.
	$types = ws_change_types();

	foreach (ws_plain_fields_of() as $type => $kinds) {
		if (!isset($types[$type]) || in_array($type, array('product_group', 'variant_set'), true)) {
			continue;
		}

		foreach (array_merge($kinds['plain'], $kinds['rich']) as $name) {
			pg_assert_true(ws_change_field($types[$type], $name) !== null, $type . ' has ' . $name);
		}
	}
}

function test_change_plain_fields_told()
{
	$told = ws_plain_fields_told('form', change_plain_fields_test_record());
	pg_assert_same(array('body' => 'plain text, no HTML tags', 'story' => 'simple HTML'), $told['text_fields'], 'each answer says what it takes');
	pg_assert_same('simple HTML', ws_plain_fields_told('product', array())['text_fields']['details'] ?? '', 'a product too');
	pg_assert_same(array(), ws_plain_fields_told('note', array()), 'nothing where there is one sort');
	pg_assert_true(ws_plain_field_answer_rich(array('type' => 'text box', 'wysiwyg' => 1)) === false, 'an editor switch left on a text box');
	pg_assert_true(ws_plain_field_answer_rich(array('type' => 'text area', 'wysiwyg' => 0), 'html'), 'an answer stored as HTML');
}

function test_change_plain_fields_rich_kept()
{
	pg_assert_same('a < b', ws_plain_field_rich_kept('a < b'), 'a text stays as written');

	$kept = ws_plain_field_rich_kept('<p onclick="x()">Hi <a href="/a">b</a></p><script>x()</script>');
	pg_assert_contains('{path}a.jpg', ws_plain_field_rich_kept('<p><img src="{path}a.jpg"></p>'), 'the site\'s own address stays');
	pg_assert_contains('<a href="/a"', $kept, 'the link stays');
	pg_assert_true((strpos($kept, 'script') === false) && (strpos($kept, 'onclick') === false), 'nothing that runs does');
}

/**
 * ws_plain_field_untagged() and the walk over a change's fields, over three
 * contacts: 1 the asker sees, 2 they do not, 3 is gone.
 */
function change_plain_fields_test_load()
{
	static $loaded = false;

	if (!$loaded) {
		$loaded = true;
		eval('namespace pg_test_plain_fields;
			function ws_tokens_normalise($text) { return $text; }
			function ws_tokens($text) { return \\ws_tokens($text); }
			function ws_refs_resolve($viewer, $tokens) { $out = array(); foreach ($tokens as $token) { $id = (int) $token["id"];
				$out[$token["type"] . ":" . $id] = array("label" => ($id === 1) ? "Ali <Veli>" : "Secret", "known" => $id === 1) + (($id === 3) ? array("gone" => true) : array()); } return $out; }
			function ws_plain_text($viewer, $text, $refs) { return $refs[trim(substr($text, 2), "<>")]["label"]; }
			function ws_plain_field_reader($asker) { return $asker; }
			' . pg_test_function_source('ws_plain_field_untagged') . pg_test_function_source('ws_plain_field_worded') . pg_test_function_source('ws_plain_fields_worded'));
	}
}

function test_change_plain_fields_untagged()
{
	change_plain_fields_test_load();
	$text = function ($text, $html = false) {
		return \pg_test_plain_fields\ws_plain_field_untagged(array('id' => 9), $text, $html);
	};

	pg_assert_same('For Ali <Veli>', $text('For <#contact:1>'), 'a record by its name');
	pg_assert_same('For #2', $text('For <#contact:2>'), 'one the asker may not see by its number, never its name');
	pg_assert_same('For #3', $text('For <#contact:3>'), 'one that is gone too');
	pg_assert_same('Ali <Veli> (record #1)', $text('Ali <Veli> (record <#contact:1>)'), 'a name that is there already is not said twice');
	pg_assert_same('Ali &lt;Veli&gt;', $text('<#contact:1>', true), 'escaped inside HTML');
	pg_assert_same('5 < 7, size <M>', $text('5 < 7, size <M>'), 'nothing else is touched');

	$fields = array('name' => array('text', 100, 'Name', 'name'), 'notes' => array('long', 1000, 'Notes', 'notes'), 'amount' => array('money', 0, 'Amount', ''),
		'answers' => array('answers', 0, 'Answers', ''), 'lines' => array('erp_lines', 0, 'Lines', ''));
	$worded = function ($type, $sent) use ($fields) {
		return \pg_test_plain_fields\ws_plain_fields_worded(array('id' => 9), $type, change_plain_fields_test_record(), $sent, $fields);
	};
	$tag = '<#contact:1>';

	pg_assert_same(array('notes' => 'Ali <Veli>', 'amount' => 300), $worded('gift_card', array('notes' => $tag, 'amount' => 300)), 'a gift card\'s notes');
	pg_assert_same(array('answers' => array('body' => 'Ali <Veli>', 'story' => 'Ali &lt;Veli&gt;')), $worded('form', array('answers' => array('body' => $tag, 'story' => $tag))), 'each answer by its sort');
	pg_assert_same('Ali <Veli>', $worded('erp_invoice', array('lines' => array(array('description' => $tag))))['lines'][0]['description'], 'a document\'s line');

	foreach (array('task', 'note', 'channel_message', 'plan_item') as $type) {
		pg_assert_same(array('notes' => $tag), $worded($type, array('notes' => $tag)), $type . ' draws its tags');
	}
}

function test_change_plain_fields_sorts()
{
	foreach (array('gift_card.notes', 'order.staff_note', 'product.meta_description', 'offer.description', 'form.answers', 'contact.description') as $field) {
		list($type, $name) = explode('.', $field);
		pg_assert_same('plain', ws_plain_field_sort($type, $name), $field);
	}

	foreach (array('product.full_description', 'campaign.body', 'ad.content', 'page_text.words') as $field) {
		list($type, $name) = explode('.', $field);
		pg_assert_same('html', ws_plain_field_sort($type, $name), $field);
	}

	pg_assert_same('tags', ws_plain_field_sort('task', 'description'));
	pg_assert_same('tags', ws_plain_field_sort('form', 'message'), 'a reply is refused with a tag by its own check');

	// A kind that is gone from the catalogue is taken off the list.
	$kinds = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_kinds_all.php') . ' 2>/dev/null'), true);
	pg_assert_same(array(), array_values(array_diff(ws_plain_field_tag_kinds(), array_keys((array) $kinds))), 'every kind named is there');
}

// The card, "Compare" and what the model is told of its card.
function test_change_plain_fields_shown_as_stored()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_difference.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_diff.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_steps.php');
	$text = "Fits 5 < 7 & size <M>.\n<script>alert(1)</script>";
	$field = array('text', 255, 'Meta', 'meta_description');
	$shown = ws_change_pair_show('product', $field, array('name' => 'meta_description', 'from' => 'Fits', 'to' => $text));

	pg_assert_same('Fits 5 < 7 & size <M>. <script>alert(1)</script>', $shown['to'], 'the card');
	pg_assert_same($text, ws_change_pair_show('product', $field, array('name' => 'meta_description', 'from' => 'Fits', 'to' => $text), 0)['to'], 'Compare, line by line');
	pg_assert_same($text, ws_assist_diff_text('product', 'meta_description', $field, $text), 'the drawer');
	pg_assert_same('a &amp; b', ws_change_show('product', 'meta_description', 'a &amp; b'), 'what is stored is not decoded');
	pg_assert_same('Fits , size', ws_change_show('product', 'full_description', '<p>Fits <M>, size</p>'), 'an HTML text by its words');
	pg_assert_same('Hi', ws_change_pair_said('product', $field, array('name' => 'meta_description', 'from' => 'x', 'to' => 'Hi <@user:5>'), 120)[1], 'a sentence that is posted mentions nobody');
	pg_assert_same('body: 5 < 7, <M> · story: Rich', ws_change_show('form', 'answers', array('body' => '5 < 7, <M>', 'story' => '<p>Rich</p>')), 'answers without their form');
}

function test_change_plain_fields_wired()
{
	pg_assert_contains('ws_plain_fields_worded($asker, $type, $record, $fields, $allowed)', pg_test_function_source('ws_changes_input'), 'tags become names before a card is kept');
	pg_assert_contains('ws_plain_fields_worded(', pg_test_function_source('ws_change_chain_input'), 'in a step on a record its chain makes too');
	pg_assert_contains("['rich'] ?? null) === false) ? ws_change_text_stored(", pg_test_function_source('ws_change_answer_rows'), 'a plain answer is shown as it is stored');
	$input = pg_test_function_source('ws_changes_input');
	pg_assert_contains('ws_plain_fields_refusal($type, $record, $list)', $input, 'asked for each change proposed');
	pg_assert_contains("? 'html' : 'standard'", pg_test_function_source('ws_change_write_form'), 'HTML of a rich text is stored as HTML');
	pg_assert_contains('ws_plain_fields_told(', pg_test_function_source('ws_ai_record_present'), 'and told where a record is read');
}

// A step on what its chain makes is refused with the proposal: at its own
// press the steps before it are written already.
function test_change_plain_fields_in_a_chain()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_steps.php');
	eval('namespace pg_test_plain_chain;
		function pg_schema_has($table, $column) { return true; }
		function ws_change_allowed($asker, $type, $id) { return true; }
		function ws_booking_chain_cancelled($asker, $chain) { return array(); }
		function ws_change_currency_apply($type, $action, $record, $fields, $currency) { return array("error" => "", "named" => array(), "fields" => $fields); }
		function ws_plain_fields_worded($asker, $type, $record, $fields, $allowed) { return $fields; }
		function ws_change_chain_followed() { return array("error" => "", "after" => 0); }
		function ws_change_chain_about($types, $row, $record, $position, $on) { return array("own" => "step:" . $position, "hangs" => array()); }
		function ws_change_chain_related($abouts) { return "step:1"; }
		function ws_changes_input($changes) { return array("ok" => true, "error" => "", "rows" => array(array("type" => $changes[0]["type"], "action" => $changes[0]["action"], "record_id" => 0, "fields" => array(), "reason" => "", "snapshot" => null))); }
		' . pg_test_function_source('ws_change_chain_later') . pg_test_function_source('ws_change_chain_input'));

	$chain = function ($title) {
		return \pg_test_plain_chain\ws_change_chain_input(array(
			array('type' => 'product', 'action' => 'create', 'fields' => array('name' => 'A')),
			array('type' => 'product', 'action' => 'update', 'id' => 'step:1', 'fields' => array('title' => $title)),
		), array('id' => 9), 0, 0, false);
	};

	$refused = $chain('<b>B</b>');
	pg_assert_same(false, $refused['ok'], 'HTML in a plain field');
	pg_assert_contains('chain[1]: ', $refused['error'], 'the step is named');
	pg_assert_contains('<b>', $refused['error'], 'and the tag');
	pg_assert_same('', $chain('a < b')['error'], 'a lone sign is text');
}
