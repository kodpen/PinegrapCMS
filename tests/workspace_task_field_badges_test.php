<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the badges a Board card draws of a task's fields marked "On the
 * card" (cardLine(), assets/js/workspace_task_fields.js; placed by
 * taskCard(), workspace_board_channel.js): one badge a part, how each type
 * reads, the name a screen reader hears, and the rules that never cut a
 * field's name.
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
var window = { PGWsKit: {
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
