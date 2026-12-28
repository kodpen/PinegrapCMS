<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The look at the pages an assistant changes (includes/workspace/design_look.php):
 * what it finds of the page's CSS, how the assistant, Claude and the person
 * are told, and that read_page gives a page with the request's changes.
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

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/design_look.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_cards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai_work.php');

function design_look_test_tree()
{
	return array('_id' => 'sd_1', 'type' => 'root', 'props' => array(), 'children' => array(
		array('_id' => 'sd_2', 'type' => 'content', 'props' => array('contentType' => 'heading', 'text' => 'Welcome'), 'children' => array()),
	));
}

function design_look_test_after($ops, $tree = null)
{
	$result = pg_design_ai_apply_ops($tree ?: design_look_test_tree(), $ops);
	pg_assert_same('', $result['error']);

	return $result['tree'];
}

function test_design_look_css_names_what_draws_nothing()
{
	$ops = array(
		array('op' => 'update', 'node' => 'sd_2', 'add_classes' => 'hero-glow'),
		array('op' => 'css', 'css' => '.nobody-has-it { color: red; }'),
	);
	$css = ws_design_look_css(4, design_look_test_tree(), design_look_test_after($ops), $ops, 'bootstrap5');

	pg_assert_same(array(array('bare', 4, 'hero-glow'), array('orphan', 4, 'nobody-has-it')), array_map(function ($fault) {
		return array($fault['kind'], $fault['scene'], $fault['words']);
	}, $css['faults']));
	pg_assert_same(2, count($css['texts']));
	pg_assert_contains('page 4: these classes are neither Bootstrap classes nor defined in the page CSS', $css['texts'][0]);
	pg_assert_contains('the page CSS styles classes no element has, so those rules draw nothing: nobody-has-it.', $css['texts'][1]);
}

function test_design_look_css_leaves_out_what_the_page_had()
{
	$had = design_look_test_after(array(array('op' => 'css', 'css' => '.old-rule { color: red; }')));
	$ops = array(array('op' => 'update', 'node' => 'sd_2', 'text' => 'Hello'));

	pg_assert_same(array('texts' => array(), 'faults' => array()), ws_design_look_css(4, $had, design_look_test_after($ops, $had), $ops, 'bootstrap5'),
		'a rule that drew nothing before is not this change\'s to mend');
}

function test_design_look_problems_are_faults_of_the_rounds()
{
	$faults = ws_design_look_problems(4, array('problems' => array(
		array('kind' => 'links', 'code' => 'no_page', 'value' => '/nowhere', 'node' => 'sd_9'),
		array('kind' => 'links', 'code' => 'no_target', 'value' => '', 'node' => 'sd_8'),
	)));

	pg_assert_same(array('no_page|4|sd_9|/nowhere', 'no_target|4|sd_8|'), array_map('ws_look_key', $faults));

	$looks = ws_look_taken(null, WS_DESIGN_LOOK_THING, 'page', 1, $faults, false);
	pg_assert_same(array(true, false), array($looks['last']['mend'], $looks['last']['over']));

	$row = ws_look_row(ws_look_lines($looks['last'], 100)[0]);
	pg_assert_same('Looked at the result', $row['text']);
	pg_assert_contains('/nowhere', $row['note']);
	pg_assert_contains('A link has no address.', $row['note']);

	// The page is changed twice more and one link stays dead.
	$looks = ws_look_taken($looks, WS_DESIGN_LOOK_THING, 'page', 2, array($faults[0]), false);
	pg_assert_same(array(1, 1, true), array($looks['rounds'], $looks['last']['mended'], $looks['last']['mend']));
	$looks = ws_look_taken($looks, WS_DESIGN_LOOK_THING, 'page', 3, array($faults[0]), false);
	pg_assert_same(array(2, false, true), array($looks['rounds'], $looks['last']['mend'], $looks['last']['over']));
	pg_assert_same('Looked twice; 1 thing left', ws_look_row(ws_look_lines($looks['last'], 100)[0])['text']);
}

function test_design_look_lines_say_the_css_in_a_persons_words()
{
	pg_assert_same(array(
		'The class “hero-glow” has no style.',
		'The CSS of “nobody” styles nothing on the page.',
		'A Bootstrap class wins over the page\'s CSS: sd_2: bg-body wins over background of .neon.',
	), ws_design_look_lines(array(
		array('kind' => 'bare', 'words' => 'hero-glow'),
		array('kind' => 'orphan', 'words' => 'nobody'),
		array('kind' => 'clash', 'words' => 'sd_2: bg-body wins over background of .neon'),
	)));
}

function test_design_look_told_by_what_is_left_of_the_rounds()
{
	$look = function ($check, $new, $last) {
		return ws_design_look_told(array('css' => array(), 'check' => $check, 'new' => $new, 'look' => $last));
	};
	$mend = $look(array('page 4: a link has no address.'), true, array('mend' => true, 'over' => false));
	$over = $look(array('page 4: a link has no address.'), true, array('mend' => false, 'over' => true));
	$same = $look(array('page 4: a link has no address.'), false, array('mend' => false, 'over' => false));
	$clean = $look(array(), true, array('mend' => false, 'over' => false));

	pg_assert_same(array('page 4: a link has no address.'), $mend['faults']);
	pg_assert_same(array(true, 2), array($mend['mend'], $mend['looked']));
	pg_assert_contains('Both rounds', $over['look']);
	pg_assert_false(isset($over['mend']), 'no third round');
	pg_assert_false(isset($same['looked']), 'nothing changed: no new look, no line');
	pg_assert_same(array('look' => 'The check found nothing to mend.', 'looked' => 2), $clean);

	pg_assert_true(ws_ai_holds_answer('check_design', $mend), 'an answer of the same turn waits for the mend');
	pg_assert_false(ws_ai_holds_answer('check_design', $over));
	pg_assert_false(ws_ai_holds_answer('check_design', $clean));
}

function test_design_look_sends_an_answer_back_with_both_checks()
{
	pg_assert_same('', ws_design_look_back(array('css' => array(), 'check' => array())));

	$back = ws_design_look_back(array('css' => array('page 4: css.'), 'check' => array('page 4: link.')));
	pg_assert_contains('The page would not look as you mean yet. page 4: css.', $back);
	pg_assert_contains('The server checked the page as the proposal leaves it and found: page 4: link.', $back);
	pg_assert_contains('call answer again', $back);
}

function test_design_look_tells_claude_its_own_routes_names()
{
	$found = array('css' => array('page 4: x. Define them with page_css.', 'page 4: y. Put them on elements with page_set add_classes, or style.'), 'check' => array('page 4: z.'));
	$mend = ws_design_look_claude_told($found, array('mend' => true), 31);
	$over = ws_design_look_claude_told($found, array('mend' => false), 32);
	$clean = ws_design_look_claude_told(array('css' => array(), 'check' => array()), array('mend' => false), 33);

	pg_assert_contains('"replaces": 31', $mend['look']);
	pg_assert_same(3, count($mend['warnings']));
	pg_assert_same(false, strpos(implode(' ', $mend['warnings']), 'page_'), 'no tool Claude does not have');
	pg_assert_contains('Both rounds', $over['look']);
	pg_assert_same(array('look' => 'The check found nothing to mend.', 'warnings' => array(), 'mend' => false), $clean);
}

function test_design_look_a_clean_look_is_told_only_when_asked()
{
	$looks = ws_look_taken(null, WS_DESIGN_LOOK_THING, 'page', 1, array(), false);

	pg_assert_same(array(), ws_look_lines($looks['last'], 100), 'the look before an answer');
	pg_assert_same(null, ws_talk_work_line('check_design', array(), array('looked' => 2), 100));
	pg_assert_same(null, pg_design_ai_work_line_of('check_design', array(), array('looked' => 2), ''));

	$row = ws_look_row(ws_look_lines(array('shown' => true) + $looks['last'], 100)[0]);
	pg_assert_same(array('Looked at the result', 'Nothing to mend', false), array($row['text'], $row['note'], $row['warn']));
}

function test_read_page_gives_the_page_with_the_requests_changes()
{
	$tree = design_look_test_tree();
	$ops = array(array('op' => 'update', 'node' => 'sd_2', 'text' => 'Hello there'));

	pg_assert_same(array('tree' => $tree, 'changed' => false, 'note' => ''), pg_design_ai_read_now($tree, array(), false));

	$now = pg_design_ai_read_now($tree, $ops, false);
	pg_assert_true($now['changed']);
	pg_assert_contains('Hello there', pg_design_ai_view($now['tree'], '', array())['html']);
	pg_assert_contains('with your 1 change(s)', $now['note']);
	pg_assert_contains('not on the site yet', $now['note']);
	pg_assert_same(false, strpos($now['note'], 'the person applies'), 'a flow\'s job may write it itself');

	$saved = pg_design_ai_read_now($tree, $ops, true);
	pg_assert_same($tree, $saved['tree']);
	pg_assert_contains('without your 1 change(s)', $saved['note']);

	$gone = pg_design_ai_read_now($tree, array(array('op' => 'remove', 'node' => 'sd_77')), false);
	pg_assert_same(array($tree, false), array($gone['tree'], $gone['changed']));
	pg_assert_contains('no longer fit', $gone['note']);
}

function test_read_page_ids_name_the_same_elements_in_the_next_change()
{
	$tree = design_look_test_tree();
	$ops = array(array('op' => 'insert', 'after' => 'sd_2', 'html' => '<p>First</p>'));
	$read = pg_design_ai_view(pg_design_ai_read_now($tree, $ops, false)['tree'], '', array())['html'];

	pg_assert_same(1, preg_match('/<p[^>]*data-pg="([^"]+)"[^>]*>First/', $read, $found));

	$ops[] = array('op' => 'update', 'node' => $found[1], 'text' => 'Second');
	$html = pg_design_ai_view(design_look_test_after($ops, $tree), '', array())['html'];
	pg_assert_contains('Second', $html);
	pg_assert_same(false, strpos($html, 'First'));
}

function test_a_request_has_its_own_number_of_turns()
{
	pg_assert_same(WS_AI_MAX_STEPS, ws_ai_request_turns(array(), array()));
	pg_assert_same(WS_AI_MAX_STEPS + 2, ws_ai_request_turns(array('assist_job_id' => 0), array('look_turns' => 2)));
}

function test_a_proposal_takes_the_place_of_its_own_requests_alone()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/design.php');
	$row = array('request_id' => 5, 'page_id' => 4, 'status' => 'pending');

	pg_assert_true(api_design_proposal_replaceable($row, array('id' => 5), 4));
	pg_assert_false(api_design_proposal_replaceable($row, array('id' => 6), 4), 'another request\'s');
	pg_assert_false(api_design_proposal_replaceable($row, array('id' => 5), 7), 'another page\'s');
	pg_assert_false(api_design_proposal_replaceable(array('status' => 'applied') + $row, array('id' => 5), 4), 'decided');
	pg_assert_false(api_design_proposal_replaceable($row, null, 4), 'no request');
	pg_assert_false(api_design_proposal_replaceable(null, array('id' => 5), 4), 'no proposal');
}

function test_design_look_under_an_answer_is_for_who_sees_the_pages()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_channel_cards.php');
	$looks = ws_look_taken(null, WS_DESIGN_LOOK_THING, 'page', 1, array(array('kind' => 'no_target', 'scene' => 4, 'layer' => 'sd_8', 'words' => '')), false);

	$rows = ws_ai_made_looks($looks, 0, array(), true);
	pg_assert_same(array(1, true), array(count($rows), $rows[0]['warn']));
	pg_assert_contains('A link has no address.', $rows[0]['note']);
	pg_assert_same(array(), ws_ai_made_looks($looks, 0, array(), false), 'on a task, not for a reader who did not ask');
}
