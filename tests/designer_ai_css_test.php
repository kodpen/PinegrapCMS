<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how an assistant changes a page's own CSS
 * (includes/fn/designer_ai_css.php, includes/designer_ai.php): rules are
 * added and what stood there stays, a whole replacement is refused unless
 * the request read the CSS as it stands, the card names the rules that go,
 * and Apply holds the CSS to the one the change was written against.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_css.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_answer_shapes.php');

// CSS a person wrote: a comment, a child selector, a rule in @media and a
// data: address with braces and semicolons in it.
function _designer_ai_css_old()
{
	return "/* The hero */\n.hero > h1 {\n    color: #111;\n    background: url(\"data:image/svg+xml;utf8,<svg>{}</svg>\");\n}\n\n.price{color:red;font-weight:700}\n@media (max-width: 767px) {\n    .price { font-size: 14px; }\n}\n@keyframes glow { from { opacity: 0 } to { opacity: 1 } }";
}

function _designer_ai_css_tree($css)
{
	$children = array(
		array('type' => 'semantic', '_id' => 'sd_2', 'props' => array('tag' => 'section'), 'children' => array(
			array('type' => 'semantic', '_id' => 'sd_3', 'props' => array('tag' => 'h2', 'text' => 'Prices'), 'children' => array()),
		)),
	);

	if ($css !== '') {
		array_unshift($children, array('type' => 'content', '_id' => 'sd_9', 'props' => array(
			'contentType' => 'custom_html', 'html' => "<style data-pg-ai>\n" . $css . "\n</style>", 'customName' => 'AI styles', '_aiCss' => 1,
		), 'children' => array()));
	}

	return pg_design_ai_tree(array('type' => 'root', '_id' => 'sd_1', 'props' => array(), 'children' => $children));
}

function _designer_ai_css_of($tree)
{
	$node = pg_design_ai_css_node_find($tree);

	return $node ? pg_design_ai_css_of_node($node) : '';
}

function _designer_ai_css_run($css, $ops)
{
	return pg_design_ai_apply_ops(_designer_ai_css_tree($css), $ops);
}

/* ---------------------------------------------------------------------------
   Adding
   ------------------------------------------------------------------------ */

function test_designer_ai_css_added_rules_leave_the_old_css_byte_for_byte()
{
	$old = _designer_ai_css_old();
	$result = _designer_ai_css_run($old, array(array('op' => 'css_add', 'css' => '.badge-new{color:#0ff}')));

	pg_assert_true($result['ok'], $result['error']);
	pg_assert_same($old . "\n.badge-new{color:#0ff}", _designer_ai_css_of($result['tree']));

	$html = pg_design_ai_css_node_find($result['tree'])['props']['html'];
	pg_assert_same("<style data-pg-ai>\n" . $old . "\n.badge-new{color:#0ff}\n</style>", $html, 'the block around it too');
}

function test_designer_ai_css_added_to_a_page_without_css()
{
	$result = _designer_ai_css_run('', array(array('op' => 'css_add', 'css' => '.a{color:red}')));

	pg_assert_true($result['ok'], $result['error']);
	pg_assert_same('.a{color:red}', _designer_ai_css_of($result['tree']));
}

function test_designer_ai_css_same_selector_and_media_changes_that_rule()
{
	$old = _designer_ai_css_old();

	pg_assert_same(str_replace('.price{color:red;font-weight:700}', '.price{font-weight:700;color:blue}', $old),
		pg_design_ai_css_add($old, '.price { color: blue }')['css'], 'only the value named');
	pg_assert_same(str_replace('.price { font-size: 14px; }', '.price { font-size: 12px; }', $old),
		pg_design_ai_css_add($old, '@media (max-width:767px){.price{font-size:12px}}')['css'], 'the rule of that @media');
	pg_assert_same($old . "\n@media (max-width:575px){.price{font-size:12px}}",
		pg_design_ai_css_add($old, '@media (max-width:575px){.price{font-size:12px}}')['css'], 'another @media is another rule');
	pg_assert_same(str_replace('@keyframes glow { from { opacity: 0 } to { opacity: 1 } }', '@keyframes glow{to{opacity:.5}}', $old),
		pg_design_ai_css_add($old, '@keyframes glow{to{opacity:.5}}')['css'], 'an animation of the same name');
	pg_assert_same($old, pg_design_ai_css_add($old, '.price{color:red}')['css'], 'what already stands is not written again');
}

// A later rule that sets the same property would win over the changed one,
// so the change goes to the end and the value it replaces goes.
function test_designer_ai_css_a_change_wins_over_later_rules()
{
	pg_assert_same(".a{margin:0;}\n.b{color:blue}\n.a{color:green}", pg_design_ai_css_add(".a{margin:0;color:red}\n.b{color:blue}", '.a{color:green}')['css']);
	pg_assert_same(".b{background-color:blue}\n.a{background:green}", pg_design_ai_css_add(".a{background:red}\n.b{background-color:blue}", '.a{background:green}')['css'], 'a shorthand of the same family');
}

function test_designer_ai_css_stays_readable_after_ten_proposals()
{
	$css = _designer_ai_css_old();

	for ($i = 1; $i <= 10; $i++) {
		$css = pg_design_ai_css_add($css, '.price{color:#00' . $i . '} .hero > h1{color:#11' . $i . '} @media (max-width: 767px){.price{color:#22' . $i . '}}')['css'];
	}

	pg_assert_true(strlen($css) < strlen(_designer_ai_css_old()) + 200, strlen($css) . " bytes:\n" . $css);
	pg_assert_contains('#0010', $css);
	pg_assert_contains('#1110', $css);
	pg_assert_contains('#2210', $css);
	pg_assert_false(strpos($css, '#009') !== false, 'the ninth value is gone');
}

function test_designer_ai_css_add_refusals()
{
	pg_assert_contains('braces', _designer_ai_css_run('.a{color:red}', array(array('op' => 'css_add', 'css' => '.b{color:red')))['error']);
	pg_assert_contains('css', _designer_ai_css_run('.a{color:red}', array(array('op' => 'css_add', 'css' => ' ')))['error'], 'nothing to add');
	pg_assert_contains('not closed', _designer_ai_css_run('.a{color:red', array(array('op' => 'css_add', 'css' => '.b{color:red}')))['error'], 'an open rule would swallow it');
	pg_assert_contains('at most', _designer_ai_css_run('.a{color:red}' . str_repeat("\n/* long */", 6000), array(array('op' => 'css_add', 'css' => '.b{color:red}')))['error']);
}

/* ---------------------------------------------------------------------------
   A whole replacement
   ------------------------------------------------------------------------ */

function test_designer_ai_css_replacement_needs_the_hash_of_what_stands()
{
	$old = _designer_ai_css_old();
	$hash = pg_design_ai_css_hash($old);

	foreach (array('.new{color:red}', '') as $css) {
		$unread = _designer_ai_css_run($old, array(array('op' => 'css', 'css' => $css)));
		pg_assert_false($unread['ok'], 'unread: "' . $css . '"');
		pg_assert_same('design_op_invalid', $unread['code']);
		pg_assert_contains('css_hash', $unread['error']);
		pg_assert_contains('css_add', $unread['error']);

		$changed = _designer_ai_css_run($old . "\n.later{color:red}", array(array('op' => 'css', 'css' => $css, 'css_hash' => $hash)));
		pg_assert_false($changed['ok'], 'changed since: "' . $css . '"');
		pg_assert_same('design_page_changed', $changed['code']);

		$read = _designer_ai_css_run($old, array(array('op' => 'css', 'css' => $css, 'css_hash' => $hash)));
		pg_assert_true($read['ok'], $read['error']);
		pg_assert_same($css, _designer_ai_css_of($read['tree']));
	}
}

function test_designer_ai_css_empty_css_is_set_without_a_reading()
{
	pg_assert_true(_designer_ai_css_run('', array(array('op' => 'css', 'css' => '.a{color:red}')))['ok']);
	pg_assert_same(pg_design_ai_css_hash(''), pg_design_ai_view(_designer_ai_css_tree(''))['css_hash']);
}

function test_designer_ai_css_two_operations_in_one_proposal()
{
	$old = _designer_ai_css_old();
	$hash = pg_design_ai_css_hash($old);

	$both = _designer_ai_css_run($old, array(array('op' => 'css_add', 'css' => '.x{color:red}'), array('op' => 'css', 'css' => '.y{color:red}', 'css_hash' => $hash)));
	pg_assert_true($both['ok'], 'the hash is of the CSS the page has, not of the proposal\'s own: ' . $both['error']);

	$twice = _designer_ai_css_run($old, array(array('op' => 'css', 'css' => '.x{color:red}', 'css_hash' => $hash), array('op' => 'css', 'css' => '.y{color:red}')));
	pg_assert_true($twice['ok'], 'the second replaces what the first wrote: ' . $twice['error']);

	pg_assert_false(_designer_ai_css_run($old, array(array('op' => 'css_add', 'css' => '.x{color:red}'), array('op' => 'css', 'css' => '.y{color:red}')))['ok'], 'an added rule is no reading');
	pg_assert_true(_designer_ai_css_run('', array(array('op' => 'css_add', 'css' => '.x{color:red}'), array('op' => 'css', 'css' => '')))['ok'], 'only its own rules stood there');
}

// A mend sends the page's whole list again: the page did not change, so the
// hash the first list carried still is the one that stands.
function test_designer_ai_css_a_mend_round_carries_the_same_hash()
{
	$hash = pg_design_ai_css_hash('.a{color:red}');

	foreach (array('.b{color:red}', '.b{color:red} .c{color:blue}') as $css) {
		pg_assert_true(_designer_ai_css_run('.a{color:red}', array(array('op' => 'css', 'css' => $css, 'css_hash' => $hash)))['ok']);
	}
}

// The block is an element of the tree: no other operation takes it away.
function test_designer_ai_css_block_is_no_element()
{
	foreach (array(
		array('op' => 'remove', 'node' => 'sd_9'),
		array('op' => 'replace', 'node' => 'sd_9', 'html' => '<p>x</p>'),
		array('op' => 'update', 'node' => 'sd_9', 'name' => 'x'),
		array('op' => 'move', 'node' => 'sd_9', 'parent' => 'sd_2'),
	) as $op) {
		$result = _designer_ai_css_run('.a{color:red}', array($op));
		pg_assert_false($result['ok'], $op['op']);
		pg_assert_contains('css_add', $result['error'], $op['op']);
	}
}

/* ---------------------------------------------------------------------------
   What a request read
   ------------------------------------------------------------------------ */

function test_designer_ai_css_a_whole_reading_counts_and_a_cut_one_does_not()
{
	$old = _designer_ai_css_old();
	$hash = pg_design_ai_css_hash($old);
	$state = array();

	pg_design_ai_css_read_note($state, 4, $old, $old, array('css' => mb_substr($old, 0, 40)));
	pg_assert_same('', pg_design_ai_css_read_hash($state, 4), 'its start');

	pg_design_ai_css_read_note($state, 4, $old, $old, array('left_out' => array('css: 300 characters.')));
	pg_assert_same('', pg_design_ai_css_read_hash($state, 4), 'its size alone');

	pg_design_ai_css_read_note($state, 4, $old, $old, array('css' => $old));
	pg_assert_same($hash, pg_design_ai_css_read_hash($state, 4), 'whole');
	pg_assert_same('', pg_design_ai_css_read_hash($state, 5), 'another page');
}

function test_designer_ai_css_read_part_after_part_is_read_whole()
{
	$css = str_repeat(".row-of-the-page{color:red}\n", 1000) . '.end{color:red}';
	$state = array();
	$rest = 'css';

	for ($i = 0; ($rest !== '') && ($i < 20); $i++) {
		pg_assert_same('', pg_design_ai_css_read_hash($state, 4), 'part ' . $i . ' is not the whole');
		$shown = ws_ai_answer_shaped('read_page', array('rest' => $rest), array('page_id' => 4, 'html' => '<p>x</p>', 'css' => $css));
		pg_design_ai_css_read_note($state, 4, $css, $css, $shown);
		$rest = (string) ($shown['part']['next_rest'] ?? '');
	}

	pg_assert_true($i > 2, 'it took several parts');
	pg_assert_same(pg_design_ai_css_hash($css), pg_design_ai_css_read_hash($state, 4));

	// The last part alone, or parts of two versions, are no whole reading.
	$late = array();
	pg_design_ai_css_read_note($late, 4, $css, $css, array('part' => array('name' => 'css', 'from' => 500, 'to' => mb_strlen($css), 'of' => mb_strlen($css), 'text' => 'x')));
	pg_assert_same('', pg_design_ai_css_read_hash($late, 4));
}

function test_designer_ai_css_tool_replaces_only_what_was_read()
{
	$old = _designer_ai_css_old();
	$tree = _designer_ai_css_tree($old);
	$state = array();

	pg_assert_same(array('op' => 'css_add', 'css' => '.a{color:red}'), pg_design_ai_css_tool_op($state, 4, $tree, array('css' => '.a{color:red}')), 'adding is the ordinary way');

	foreach (array('.a{color:red}', '') as $css) {
		$refused = pg_design_ai_css_tool_op($state, 4, $tree, array('css' => $css, 'replace' => true));
		pg_assert_contains('read_page', $refused['error'] ?? '', 'unread');
		pg_assert_contains('Nothing was changed', $refused['error'] ?? '');
	}

	pg_assert_contains('replace', pg_design_ai_css_tool_op($state, 4, $tree, array('css' => ''))['error'] ?? '', 'an empty text adds nothing');

	pg_design_ai_css_read_note($state, 4, $old, $old, array('css' => $old));
	pg_assert_same(array('op' => 'css', 'css' => '', 'css_hash' => pg_design_ai_css_hash($old)), pg_design_ai_css_tool_op($state, 4, $tree, array('css' => '', 'replace' => true)));

	$changed = pg_design_ai_css_tool_op($state, 4, _designer_ai_css_tree('.other{color:red}'), array('css' => '.a{color:red}', 'replace' => 'true'));
	pg_assert_contains('changed', $changed['error'] ?? '', 'read, then changed');

	pg_assert_same(array('op' => 'css', 'css' => '.a{color:red}'), pg_design_ai_css_tool_op($state, 7, _designer_ai_css_tree(''), array('css' => '.a{color:red}', 'replace' => true)), 'nothing stands there');
}

function test_designer_ai_css_channel_extract_says_it_is_cut()
{
	$source = implode('', pg_test_read_source_lines(PG_FUNCTIONS_DIR . '/includes/designer_ai.php'));
	$start = strpos($source, 'function pg_design_ai_channel_brief(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_contains('pg_design_ai_css_extract(', $body);

	$long = str_repeat('.a{color:red}', 300);
	pg_assert_same('.a{color:red}', pg_design_ai_css_extract('.a{color:red}', 1500));
	pg_assert_contains('1500 of ' . strlen($long), pg_design_ai_css_extract($long, 1500));
	pg_assert_same('(none yet)', pg_design_ai_css_extract('', 1500));
}

/* ---------------------------------------------------------------------------
   The card
   ------------------------------------------------------------------------ */

function test_designer_ai_css_diff_names_what_goes()
{
	$old = _designer_ai_css_old();
	$diff = pg_design_ai_css_diff($old, '.price{color:blue;font-weight:700} .new{color:red}');

	pg_assert_same(array('.hero > h1', '.price (@media (max-width: 767px))', '@keyframes glow'), $diff['lost']);
	pg_assert_same(array('.price'), $diff['changed']);
	pg_assert_same(array('.new'), $diff['added']);
	pg_assert_same(array('lost' => array(), 'changed' => array(), 'added' => array()), pg_design_ai_css_diff($old, "\n" . $old . "\n"), 'white space is no change');
	pg_assert_same(array('.c'), pg_design_ai_css_diff('.a,.b{color:red}', '.a{color:red}.b{color:red}.c{color:red}')['added'], 'a list written apart loses nothing');
	pg_assert_same(array(), pg_design_ai_css_diff('.a,.b{color:red}', '.a{color:red}.b{color:red}')['lost']);
}

function test_designer_ai_css_card_lines()
{
	$lines = pg_design_ai_css_present(pg_design_ai_css_steps('.a{color:red} .b{color:red} .c{color:red}', '.c{color:blue} .d{color:red}'));

	pg_assert_same(array('lost', 'changed', 'added'), array_column($lines, 'kind'));
	pg_assert_same(array('.a', '.b'), $lines[0]['rules']);
	pg_assert_contains('2', $lines[0]['line']);

	$kept = pg_design_ai_css_present(pg_design_ai_css_steps('.a{color:red}', '.a{color:red} .b{color:red}'));
	pg_assert_same(array('added'), array_column($kept, 'kind'), 'every old rule kept: only what is added');
	pg_assert_same(array(), pg_design_ai_css_present(null), 'a proposal made before it was kept');
	pg_assert_same(array(), pg_design_ai_css_present(pg_design_ai_css_steps('.a{color:red}', '.a{color:red}')));

	$many = '';
	for ($i = 0; $i < 300; $i++) { $many .= '.r' . $i . '{color:red}'; }
	$cut = pg_design_ai_css_present(pg_design_ai_css_steps($many, ''));
	pg_assert_contains('300', $cut[0]['line'], 'the count is of them all');
	pg_assert_true(count($cut[0]['rules']) <= 101, 'the names kept are cut');
}

function test_designer_ai_css_talk_card_folds_a_long_list()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_reach.php');
	$proposal = array('id' => 5, 'status' => 'pending', 'page_name' => 'home', 'ops_count' => 1, 'summary' => 'New look');
	$old = '';
	for ($i = 0; $i < 12; $i++) { $old .= '.r' . $i . '{color:red}'; }

	$card = pg_design_ai_talk_card($proposal + array('css' => pg_design_ai_css_present(pg_design_ai_css_steps($old, '.n{color:red}'))), false, '', '');
	$texts = implode("\n", array_column($card['rows'], 'to'));

	pg_assert_contains('12', $texts, 'how many go');
	pg_assert_contains('.r0', $texts);
	pg_assert_contains('.r11', $texts, 'every rule is on the card');
	pg_assert_same(PG_DESIGN_AI_TAB_CARD_ROWS, $card['fold'], 'and the long list is folded');
	pg_assert_same(0, $card['more']);
	pg_assert_same(4 + 12, count($card['rows']), 'the lines and the rules that go');
}

/* ---------------------------------------------------------------------------
   Apply
   ------------------------------------------------------------------------ */

function _designer_ai_css_row($ops, $base)
{
	return array('id' => 7, 'page_id' => 12, 'node_id' => '', 'status' => 'pending', 'applied_to' => '', 'requested_by' => 3,
		'base_hash' => pg_design_ai_hash(_designer_ai_css_tree($base)), 'ops' => json_encode($ops), 'steps' => '');
}

function _designer_ai_css_plans($ops, $base, $now)
{
	$tree = pg_designer_tree_encode(_designer_ai_css_tree($now));
	$page = array('to' => 'page', 'page' => array('page_id' => 12, 'style_id' => 2, 'tree_json' => $tree), 'missing' => '', 'fields' => null, 'free' => true);
	$row = _designer_ai_css_row($ops, $base);

	return array(
		'page'   => pg_design_ai_apply_plan(array('id' => 3, 'role' => 1), $row, $page),
		'editor' => pg_design_ai_apply_plan(array('id' => 3, 'role' => 1), $row, pg_design_ai_apply_target_editor($tree, '')),
	);
}

function test_designer_ai_css_apply_does_not_throw_newer_css_away()
{
	$replace = array(array('op' => 'css', 'css' => '.new{color:red}', 'css_hash' => pg_design_ai_css_hash('.a{color:red}')));

	foreach (_designer_ai_css_plans($replace, '.a{color:red}', '.a{color:red} .person{color:red}') as $door => $plan) {
		pg_assert_false($plan['ok'], $door);
		pg_assert_same('stale', $plan['code'], $door);
		pg_assert_contains('CSS', $plan['error'], $door . ' says what changed');
	}

	foreach (_designer_ai_css_plans($replace, '.a{color:red}', '.a{color:red}') as $door => $plan) {
		pg_assert_true($plan['ok'], $door . ': ' . $plan['error']);
	}

	$add = array(array('op' => 'css_add', 'css' => '.new{color:red}'));

	foreach (_designer_ai_css_plans($add, '.a{color:red}', '.a{color:red} .person{color:red}') as $door => $plan) {
		pg_assert_true($plan['ok'], $door . ': ' . $plan['error']);
		pg_assert_same(".a{color:red} .person{color:red}\n.new{color:red}", _designer_ai_css_of($plan['tree']), $door . ': the newer rule stays');
	}
}

// A proposal that waited before the hash was kept: applied to the page it
// was made against, refused on any other.
function test_designer_ai_css_apply_of_an_older_proposal()
{
	$ops = array(array('op' => 'css', 'css' => '.new{color:red}'));

	foreach (_designer_ai_css_plans($ops, '.a{color:red}', '.a{color:red}') as $door => $plan) {
		pg_assert_true($plan['ok'], $door . ': ' . $plan['error']);
	}

	foreach (_designer_ai_css_plans($ops, '.a{color:red}', '.b{color:red}') as $door => $plan) {
		pg_assert_same('stale', $plan['code'], $door);
	}
}

// Applied to a tab once and applied again: what it wrote stands already.
function test_designer_ai_css_apply_again()
{
	$ops = array(array('op' => 'css', 'css' => '.new{color:red}', 'css_hash' => pg_design_ai_css_hash('.a{color:red}')));

	pg_assert_true(_designer_ai_css_plans($ops, '.a{color:red}', '.new{color:red}')['editor']['ok']);
}

/* ---------------------------------------------------------------------------
   Applications
   ------------------------------------------------------------------------ */

function test_designer_ai_css_an_application_that_sent_the_page_hash_read_it()
{
	$tree = _designer_ai_css_tree('.a{color:red}');
	$ops = array(array('op' => 'update', 'node' => 'sd_3', 'text' => 'x'), array('op' => 'css', 'css' => ''));

	pg_assert_same(pg_design_ai_css_hash('.a{color:red}'), pg_design_ai_css_ops_read($ops, $tree)[1]['css_hash']);
	pg_assert_same($ops[0], pg_design_ai_css_ops_read($ops, $tree)[0]);

	$own = array(array('op' => 'css', 'css' => '', 'css_hash' => 'other'));
	pg_assert_same($own, pg_design_ai_css_ops_read($own, $tree), 'a hash that was sent stays');

	$source = implode('', pg_test_read_source_lines(PG_FUNCTIONS_DIR . '/includes/api/resources/design.php'));
	$start = strpos($source, 'function api_design_proposals_create(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);
	pg_assert_true(strpos($body, 'pg_design_ai_css_ops_read(') > strpos($body, 'hash_equals('), 'only after the page\'s hash was found to be the one of now');
	pg_assert_contains("'css_hash'", substr($source, strpos($source, 'function api_design_view_present('), 1500));
}

function test_designer_ai_css_claude_reads_the_hash_in_its_brief()
{
	$view = pg_design_ai_view(_designer_ai_css_tree('.a{color:red}'));

	pg_assert_contains('css_hash: ' . pg_design_ai_css_hash('.a{color:red}'), pg_design_ai_brief($view, '', 'Bigger.', 'English'));
	pg_assert_false(strpos(pg_design_ai_brief($view, '', 'Bigger.', 'English', 'Ayşe asks you to change the page.'), 'css_hash') !== false, 'the page tools keep it themselves');
}

// A request for one screen size writes that size's rules only.
function test_designer_ai_css_one_size()
{
	$media = pg_design_ai_fix_sizes();
	$size = array_keys($media)[0];
	$inside = '@media ' . $media[$size][1] . '{.a{color:red}}';

	pg_assert_same('', pg_design_ai_fix_size_refusal(array(array('op' => 'css_add', 'css' => $inside)), $size, '.old{color:red}'));
	pg_assert_true(pg_design_ai_fix_size_refusal(array(array('op' => 'css_add', 'css' => '.a{color:red}')), $size, '.old{color:red}') !== '');
}
