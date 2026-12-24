<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the badges of a task's fields marked "On the card" (cardLine(),
 * assets/js/workspace_task_fields.js; placed by taskCard(),
 * workspace_board_channel.js, by the list rows, and drawn on the server for
 * the task card message by ws_task_field_badges_html()): one badge a part,
 * how each type reads, the name a screen reader hears, the rules that never
 * cut a field's name, and one shape for both drawings.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function workspace_task_field_badges_test_part($name, $text, $more = array())
{
	return $more + array('name' => $name, 'text' => $text, 'tone' => '', 'status' => false, 'tick' => false, 'type' => 'text', 'user_id' => 0, 'person' => null);
}

// The row cardLine() draws of $parts: a node as tag, class, text, attrs,
// title and kids; null without Node.
function workspace_task_field_badges_test_row($parts)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$script = <<<'JS'
function el(tag, className, text) {
	return { tag: tag, class: className || '', text: (text === undefined) ? '' : String(text), attrs: {}, tone: '', kids: [],
		style: { setProperty: function (name, value) { this.tone = value; } },
		appendChild: function (kid) { this.kids.push(kid); return kid; },
		setAttribute: function (name, value) { this.attrs[name] = value; },
		querySelector: function (tag) { return this.kids.filter(function (kid) { return kid.tag === tag; })[0] || null; } };
}
var document = { addEventListener: function () {} };
var window = { addEventListener: function () {}, PGWsKit: {
	el: el,
	icon: function (name, className) { return el('i', name + ' ' + (className || '')); },
	avatar: function (person, size) { var face = el('span', 'avatar'); face.person = person; face.size = size; if (person.avatar) { face.appendChild(el('img')); } return face; },
	t: function (key, one, two) { return (key === 'tf_named') ? one + ': ' + two : key; }
} };
JS
		. "\n" . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_fields.js')
		. "\nconsole.log(JSON.stringify(window.PGWsTaskFields.cardLine(" . json_encode($parts) . ")));\n";
	$file = tempnam(sys_get_temp_dir(), 'pgwsbadge');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);
	$row = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($row), 'Node printed the row: ' . implode("\n", $out));

	return is_array($row) ? $row : array('kids' => array());
}

// The texts of a badge's children, in order.
function workspace_task_field_badges_test_texts($badge)
{
	return array_column($badge['kids'], 'text');
}

function test_workspace_task_field_badges_every_part_is_a_badge()
{
	$parts = array();

	for ($i = 1; $i <= 12; $i++) {
		$parts[] = workspace_task_field_badges_test_part('Field ' . $i, 'Value ' . $i);
	}

	$row = workspace_task_field_badges_test_row($parts);

	if ($row === null) {
		return;
	}

	pg_assert_same(12, count($row['kids']), 'none is hidden, no "+n"');
	pg_assert_same(array('Field 12', 'Value 12'), workspace_task_field_badges_test_texts($row['kids'][11]), 'the name, then the value; no dot between badges');

	foreach ($row['kids'] as $badge) {
		pg_assert_same('span', $badge['tag'], 'no button');
		pg_assert_same(array('role', 'aria-label'), array_keys($badge['attrs']), 'and no focus stop');
	}
}

function test_workspace_task_field_badges_say_name_and_value()
{
	$long = str_repeat('Ünïcode 😀 ', 20);
	$row = workspace_task_field_badges_test_row(array(
		workspace_task_field_badges_test_part('Budget', '12.000 TRY', array('type' => 'money')),
		workspace_task_field_badges_test_part('Note', $long),
		workspace_task_field_badges_test_part('Stage', str_repeat('S', 60), array('type' => 'status', 'status' => true, 'tone' => '#123456')),
		workspace_task_field_badges_test_part('Signed', '', array('type' => 'checkbox', 'tick' => true)),
	));

	if ($row === null) {
		return;
	}

	list($money, $note, $stage, $signed) = $row['kids'];

	pg_assert_same('Budget: 12.000 TRY', $money['title']);
	pg_assert_same('Budget: 12.000 TRY', $money['attrs']['aria-label']);
	pg_assert_same('img', $money['attrs']['role'], 'one thing to a screen reader, not two loose texts');

	$shown = workspace_task_field_badges_test_texts($note)[1];
	pg_assert_same(33, mb_strlen($shown, 'UTF-8'), 'a text shows 32 characters and the ellipsis');
	pg_assert_same(mb_substr($long, 0, 32, 'UTF-8') . '…', $shown, 'counted in characters, not in halves of one');
	pg_assert_same('Note: ' . $long, $note['title'], 'the title holds all of it');

	pg_assert_contains('ws-tf-dot', $stage['kids'][1]['class'], 'the choice\'s dot before its name');
	pg_assert_same('#123456', $stage['kids'][1]['style']['tone']);
	pg_assert_same(60, strlen($stage['kids'][2]['text']), 'a choice is cut by the card\'s width alone');

	pg_assert_contains('bi-check2', $signed['kids'][0]['class'], 'the check comes first');
	pg_assert_same('Signed', $signed['kids'][1]['text']);
	pg_assert_same(2, count($signed['kids']), 'then the name alone');
	pg_assert_same('Signed: tf_ticked', $signed['title'], 'the check is said in words');
}

function test_workspace_task_field_badges_person()
{
	$person = function ($name, $more = array()) {
		return workspace_task_field_badges_test_part('Owner', $name, array('type' => 'person', 'user_id' => 12,
			'person' => $more + array('id' => 12, 'name' => $name, 'avatar' => '', 'avatar_kind' => 'contact', 'initials' => 'AK', 'tone' => 3, 'gone' => false)));
	};
	$row = workspace_task_field_badges_test_row(array(
		$person('Ayşe Kaya', array('avatar' => '/a.png')),
		$person("山田\u{3000}太郎"),
		$person('Former member', array('gone' => true, 'avatar_kind' => 'user', 'initials' => '?')),
		workspace_task_field_badges_test_part('Owner', '#99', array('type' => 'person', 'user_id' => 99)),
	));

	if ($row === null) {
		return;
	}

	list($ayse, $yamada, $former, $unknown) = $row['kids'];

	pg_assert_same('16px', $ayse['kids'][1]['size'], 'the 16 px face');
	pg_assert_same(3, $ayse['kids'][1]['person']['tone'], 'in the person\'s own tone');
	pg_assert_same(false, $ayse['kids'][1]['kids'][0]['draggable'] ?? null, 'the photo is not what a drag takes');
	pg_assert_same('Ayşe', $ayse['kids'][2]['text'], 'the first name');
	pg_assert_same('Owner: Ayşe Kaya', $ayse['title'], 'the whole name is said');
	pg_assert_same('山田', $yamada['kids'][2]['text'], 'a full width space parts a name too');
	pg_assert_same('Former member', $former['kids'][2]['text'], 'who left is not cut to a first name');
	pg_assert_same(array('Owner', '#99'), workspace_task_field_badges_test_texts($unknown), 'no person known: no face');
}

// A name or a value is written in its own direction, and a value of a few
// characters keeps its width beside a long name.
function test_workspace_task_field_badges_direction_and_width()
{
	$row = workspace_task_field_badges_test_row(array(
		workspace_task_field_badges_test_part('الميزانية', '5'),
		workspace_task_field_badges_test_part('Kunde', 'Donaudampfschifffahrt'),
	));

	if ($row === null) {
		return;
	}

	pg_assert_same('auto', $row['kids'][0]['kids'][0]['dir'] ?? '');
	pg_assert_same('auto', $row['kids'][0]['kids'][1]['dir'] ?? '');
	pg_assert_contains('is-short', $row['kids'][0]['kids'][1]['class']);
	pg_assert_true(strpos($row['kids'][1]['kids'][1]['class'], 'is-short') === false);
}

function test_workspace_task_field_badges_rules()
{
	$css = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	$rule = function ($selector) use ($css) {
		return preg_match('/(?:^|\n)' . preg_quote($selector, '/') . ' \{([^}]*)\}/', $css, $m) ? $m[1] : '';
	};

	pg_assert_contains('flex-wrap: wrap', $rule('.ws-tf-badges'));
	pg_assert_true(strpos($rule('.ws-tf-badges'), 'max-height') === false, 'no line of badges is hidden');
	pg_assert_contains('max-width: 100%', $rule('.ws-tf-badge'), 'a badge never runs past the card');
	pg_assert_true(strpos($rule('.ws-tf-badge'), 'background') === false, 'an outline with no fill');
	pg_assert_contains('overflow-wrap: anywhere', $rule('.ws-tf-badge-name'), 'a name wider than the card wraps');
	pg_assert_true(strpos($rule('.ws-tf-badge-name'), 'ellipsis') === false, 'and is never cut');
	pg_assert_contains('text-overflow: ellipsis', $rule('.ws-tf-badge-value'), 'the value gives way');

	foreach (array('.ws-tf-line', '.ws-tf-part', '.ws-tf-sep') as $old) {
		pg_assert_true(preg_match('/' . preg_quote($old, '/') . '(?![a-z])/', $css) === 0, $old . ' is gone');
	}
}

// Between the labels and the card's last line.
function test_workspace_task_field_badges_place_on_the_card()
{
	$js = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');
	$card = substr($js, (int) strpos($js, 'function taskCard(card, item)'));
	$labels = strpos($card, 'card.appendChild(labels)');
	$badges = strpos($card, 'PGWsTaskFields.cardLine(item.field_line)');
	$meta = strpos($card, "k.el('div', 'ws-cb-meta')");

	pg_assert_true(($labels !== false) && ($badges > $labels) && ($meta > $badges));
}

// A drawn node as tag, class, attributes, tone, own text and children; a face
// is its photo's address or its letters, since each side has its own maker.
function workspace_task_field_badges_test_script_shape($node)
{
	$class = trim($node['class']);

	if ($class === 'avatar') {
		$person = $node['person'];

		return array('face', ($person['avatar'] !== '') ? $person['avatar'] : $person['initials']);
	}

	// The kit's icon() adds the icon font's own class to the name.
	if ($node['tag'] === 'i') {
		$class = 'bi ' . $class;
	}

	$attrs = $node['attrs'];

	foreach (array('title', 'dir') as $name) {
		if (isset($node[$name])) {
			$attrs[$name] = $node[$name];
		}
	}

	ksort($attrs);

	return array($node['tag'], $class, $attrs, $node['tone'] ?: ($node['style']['tone'] ?? ''), $node['text'], array_map('workspace_task_field_badges_test_script_shape', $node['kids']));
}

function workspace_task_field_badges_test_server_shape($node)
{
	$attrs = array();
	$text = '';
	$kids = array();
	$tone = '';

	foreach ($node->attributes as $attribute) {
		$attrs[$attribute->name] = $attribute->value;
	}

	$class = $attrs['class'] ?? '';

	if (strpos($class . ' ', 'avatar ') === 0) {
		$photo = $node->getElementsByTagName('img')->item(0);

		return array('face', $photo ? $photo->getAttribute('src') : $node->textContent);
	}

	if (preg_match('/^--ws-tf-tone: (.+)$/', $attrs['style'] ?? '', $match)) {
		$tone = $match[1];
	}

	// The icons of the kit are hidden from a screen reader by the icon font's
	// own attribute; it is not a part of the shape.
	unset($attrs['class'], $attrs['style'], $attrs['aria-hidden']);
	ksort($attrs);

	foreach ($node->childNodes as $child) {
		if ($child->nodeType === XML_ELEMENT_NODE) {
			$kids[] = workspace_task_field_badges_test_server_shape($child);
		} else {
			$text .= $child->nodeValue;
		}
	}

	return array($node->nodeName, $class, $attrs, $tone, $text, $kids);
}

// One part a type, with what each has to survive: a long text, an emoji, a
// quotation mark and a tag, Arabic, a full width space, who left, no face.
function workspace_task_field_badges_test_every_type()
{
	$person = array('id' => 12, 'name' => 'Ayşe Kaya', 'avatar' => '', 'avatar_kind' => 'contact', 'initials' => 'AK', 'tone' => 3, 'gone' => false);

	return array(
		'text'           => workspace_task_field_badges_test_part('Note', str_repeat('Ünïcode 😀 ', 20)),
		'text of 32'     => workspace_task_field_badges_test_part('Note', str_repeat('ğ', 32)),
		'text, escaped'  => workspace_task_field_badges_test_part('A "b" <i>', '<script>x</script> & \'y\''),
		'text, Arabic'   => workspace_task_field_badges_test_part('الميزانية', 'مرحبا بالعالم'),
		'text, short'    => workspace_task_field_badges_test_part('Note', 'ğüşi'),
		'number'         => workspace_task_field_badges_test_part('Pages', '12,5', array('type' => 'number')),
		'money'          => workspace_task_field_badges_test_part('Budget', '1.234.567.890.123.456.789,00 TRY', array('type' => 'money')),
		'date'           => workspace_task_field_badges_test_part('Ends', '24.12.2026 14:30', array('type' => 'date')),
		'status'         => workspace_task_field_badges_test_part('Stage', str_repeat('S', 60), array('type' => 'status', 'status' => true, 'tone' => '#12ab56')),
		'status, plain'  => workspace_task_field_badges_test_part('Stage', 'Review', array('type' => 'status', 'status' => true)),
		'checkbox'       => workspace_task_field_badges_test_part('Signed', '', array('type' => 'checkbox', 'tick' => true)),
		'person'         => workspace_task_field_badges_test_part('Owner', 'Ayşe Kaya', array('type' => 'person', 'user_id' => 12, 'person' => $person)),
		'person, photo'  => workspace_task_field_badges_test_part('Owner', ' Ayşe Kaya', array('type' => 'person', 'user_id' => 12, 'person' => array('avatar' => '/a.png', 'avatar_kind' => 'photo') + $person)),
		'person, wide'   => workspace_task_field_badges_test_part('Owner', "山田\u{3000}太郎", array('type' => 'person', 'user_id' => 12, 'person' => $person)),
		'person, gone'   => workspace_task_field_badges_test_part('Owner', 'Former member', array('type' => 'person', 'user_id' => 12, 'person' => array('gone' => true, 'avatar_kind' => 'user', 'initials' => '?') + $person)),
		'person, no one' => workspace_task_field_badges_test_part('Owner', '#99', array('type' => 'person', 'user_id' => 99)),
	);
}

// The task card message is drawn on the server, the rows and the Board in the
// browser: one shape, type by type.
function test_workspace_task_field_badges_server_draws_the_same_shape()
{
	$parts = workspace_task_field_badges_test_every_type();
	$row = workspace_task_field_badges_test_row(array_values($parts));
	$html = ws_task_field_badges_html(array_values($parts));

	pg_assert_true(strpos($html, '<script>') === false, 'a value is escaped');

	if ($row === null) {
		return;
	}

	$page = new DOMDocument();
	pg_assert_true($page->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>', LIBXML_NOERROR), 'the markup is read');
	$server = workspace_task_field_badges_test_server_shape($page->getElementsByTagName('div')->item(0));
	$script = workspace_task_field_badges_test_script_shape($row);

	// "Ticked" is a key in the stub of the kit and a sentence on the server.
	$script = json_decode(str_replace('tf_ticked', lang('Ticked'), json_encode($script)), true);

	pg_assert_same(array_slice($script, 0, 5), array_slice($server, 0, 5), 'the row');

	foreach (array_keys($parts) as $index => $name) {
		pg_assert_same($script[5][$index], $server[5][$index] ?? null, $name);
	}

	pg_assert_same('', ws_task_field_badges_html(array()), 'a task without one has no row');
}

// Only a colour is written into the style, whatever a part holds.
function test_workspace_task_field_badges_server_tone_is_a_colour()
{
	$html = ws_task_field_badges_html(array(workspace_task_field_badges_test_part('Stage', 'Review', array('type' => 'status', 'status' => true, 'tone' => 'red;background:url(//x)'))));

	pg_assert_true(strpos($html, 'style') === false);
	pg_assert_contains('<span class="ws-tf-dot"></span>', $html, 'the gray dot');
}

// The card's labels, then its fields; a reader who may not see the task gets
// its number before anything of it is read.
function test_workspace_task_field_badges_place_on_the_message()
{
	$card = pg_test_function_source('ws_task_card_html');
	$labels = strpos($card, 'ws_task_label_chips_html($brief[\'labels\'])');
	$badges = strpos($card, 'ws_task_field_badges_html($brief[\'field_line\'])');
	$hidden = strpos($card, 'ws-task-card-hidden');

	pg_assert_true(($labels !== false) && ($badges > $labels) && ($badges < strpos($card, '$progress . \'')), 'after the labels, over the progress');
	pg_assert_true(($hidden !== false) && ($hidden < strpos($card, 'ws_task_brief(')), 'the refusal comes first');
	pg_assert_contains('ws_tasks_with_field_lines(', pg_test_function_source('ws_message_payloads'), 'a page of messages reads them for all its cards at once');
}

// The printed conversation has none of the panel's stylesheets: the badge
// parts are told apart by its own.
function test_workspace_task_field_badges_on_the_printed_page()
{
	$page = pg_test_read_source(PG_FUNCTIONS_DIR . '/workspace_channel_export.php');

	pg_assert_contains('.ws-tf-badge', $page);
	pg_assert_contains('.ws-tf-badge-name:not(:last-child)::after { content: ": "; }', $page, 'the name and the value do not run into one word');
}

// A list's rows are read whole at once: the record's window too.
function test_workspace_task_field_badges_lists_read_once()
{
	foreach (array('ws_tasks_list', 'ws_record_refs') as $function) {
		pg_assert_contains('ws_tasks_with_parts($', pg_test_function_source($function), $function);
	}

	$parts = pg_test_function_source('ws_tasks_with_parts');
	$brief = pg_test_function_source('ws_task_brief');
	preg_match_all("/\\\$task\\['(_ws_[a-z_]+)'\\]/", $brief, $asked);

	// The day is the reader's, handed in by the list that knows it.
	foreach (array_diff(array_unique($asked[1]), array('_ws_today', '_ws_field_line')) as $key) {
		pg_assert_contains("['" . $key . "']", $parts, 'the brief finds ' . $key . ' handed in, so it makes no query a task');
	}

	pg_assert_contains('ws_tasks_with_field_lines(', $parts);
}

function test_workspace_task_field_badges_rules_on_rows()
{
	$css = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_same(1, preg_match('/\n\.ws-row-labels > \.ws-lb-chips,\n\.ws-row-labels > \.ws-tf-badges \{\n  display: contents;/', $css), 'on a list line the badges follow the chips on one line that wraps');
	pg_assert_contains('.ws-task-card .ws-tf-badges {', $css);
	pg_assert_contains('.ws-mt-row .ws-tf-badges {', $css);
}
