<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A page's content or design asked in the panel's or the Workspace's talk
 * (includes/fn/designer_ai_reach.php): who may ask, the refusals, the card a
 * design proposal draws in the talk from its row, and the card's id.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

// A proposal as pg_design_ai_proposal_present() gives it.
function designer_ai_reach_test_proposal($over = array())
{
	return array_merge(array(
		'id'          => 5,
		'page_id'     => 7,
		'page_name'   => 'Home',
		'summary'     => 'Shortens the hero text.',
		'status'      => 'pending',
		'applied_to'  => '',
		'ops_count'   => 4,
		'whole_page'  => false,
		'details'     => array(),
		'studio_only' => false,
		'check'       => array('tone' => 'ok', 'line' => 'Checked on the page · no problems', 'problems' => array()),
		'browser'     => array('tone' => 'warn', 'line' => 'Not tried in a browser', 'problems' => array(), 'tried' => false),
		'error'       => '',
		'decided_at'  => 0,
		'component_id' => 0,
	), $over);
}

function designer_ai_reach_test_texts($card)
{
	return array_map(function ($row) {
		return $row['to'];
	}, $card['rows']);
}

// Only a full designer is asked; a page must be named and still be there.
function test_designer_ai_reach_refusal()
{
	pg_assert_same('Changing a page\'s content this way needs the Page design permission.', pg_design_ai_reach_refusal(false, 7, true), 'no Page design permission');
	pg_assert_same('Ask which page should change: no page was named.', pg_design_ai_reach_refusal(true, 0, false), 'no page named');
	pg_assert_same('That page is not there any more.', pg_design_ai_reach_refusal(true, 7, false), 'a page that is gone');
	pg_assert_same('', pg_design_ai_reach_refusal(true, 7, true), 'asked');
	pg_assert_same('Changing a page\'s content this way needs the Page design permission.', pg_design_ai_reach_refusal(false, 0, false), 'the permission comes first');
}

// A card's id names a design proposal, apart from a record's change.
function test_designer_ai_reach_card_id()
{
	pg_assert_same('design:5', pg_design_ai_talk_card_id(5));
	pg_assert_same(5, pg_design_ai_talk_proposal_of('design:5'));
	pg_assert_same(0, pg_design_ai_talk_proposal_of('5'), 'a record change');
	pg_assert_same(0, pg_design_ai_talk_proposal_of(5), 'a number');
	pg_assert_same(0, pg_design_ai_talk_proposal_of('design:x'));
	pg_assert_same(0, pg_design_ai_talk_proposal_of('design:0'));
	pg_assert_same(0, pg_design_ai_talk_proposal_of(array('design:5')));
}

// An open proposal: its lines, Apply, Open in the Studio and Dismiss.
function test_designer_ai_reach_card_pending()
{
	$card = pg_design_ai_talk_card(designer_ai_reach_test_proposal(array('whole_page' => true)), false, '', 'https://x/edit_system_style.php?id=3');

	pg_assert_same('design:5', $card['id']);
	pg_assert_same('Design proposal', $card['kind']);
	pg_assert_same('Home', $card['name']);
	pg_assert_same('pending', $card['status']);
	pg_assert_same(array('Shortens the hero text.', '4 changes on Home', 'Rewrites the whole page', 'Checked on the page · no problems', 'Not tried in a browser'), designer_ai_reach_test_texts($card));
	pg_assert_true($card['can_apply'], 'applied in the talk');
	pg_assert_true($card['can_dismiss']);
	pg_assert_false($card['can_undo']);
	pg_assert_same('', $card['elsewhere']);
	pg_assert_same('https://x/edit_system_style.php?id=3', $card['open_url']);
	pg_assert_same(array(), $card['compare']);
}

// One change, and a details operation as its own line.
function test_designer_ai_reach_card_one_change_and_details()
{
	$card = pg_design_ai_talk_card(designer_ai_reach_test_proposal(array(
		'ops_count' => 1,
		'details'   => array(array('kind' => 'page', 'line' => 'Page details: title', 'values' => array())),
		'check'     => null,
		'browser'   => null,
	)), false, '', '');

	pg_assert_same(array('Shortens the hero text.', '1 change on Home', 'Page details: title'), designer_ai_reach_test_texts($card));
	pg_assert_true($card['can_apply'], 'a page\'s details are written by the saved page');
	pg_assert_same('', $card['open_url']);
}

// Design details, or a part only the Studio builds: no Apply, the line says
// where it is applied.
function test_designer_ai_reach_card_studio_only()
{
	$design = pg_design_ai_talk_card(designer_ai_reach_test_proposal(array(
		'details' => array(array('kind' => 'design', 'line' => 'Design details: font', 'values' => array())),
	)), false, '', 'u');

	pg_assert_false($design['can_apply'], 'design details');
	pg_assert_true($design['can_dismiss']);
	pg_assert_same('Open the page in the Page Design Studio to apply it.', $design['elsewhere']);

	$raw = pg_design_ai_talk_card(designer_ai_reach_test_proposal(array('design_details' => true)), false, '', 'u');

	pg_assert_false($raw['can_apply'], 'design details in the operations');

	$block = pg_design_ai_talk_card(designer_ai_reach_test_proposal(array('studio_only' => true)), false, '', 'u');

	pg_assert_false($block['can_apply'], 'a palette block');
	pg_assert_same('Open the page in the Page Design Studio to apply it.', $block['elsewhere']);

	$component = pg_design_ai_talk_card(designer_ai_reach_test_proposal(array('component_id' => 9)), false, '', 'u');

	pg_assert_false($component['can_apply'], 'a shared component');
}

// Decided: one quiet line, Undo while the page is as it was left.
function test_designer_ai_reach_card_decided()
{
	$applied = pg_design_ai_talk_card(designer_ai_reach_test_proposal(array('status' => 'applied', 'applied_to' => 'page')), true, '11:33', 'u');

	pg_assert_same('applied', $applied['status']);
	pg_assert_same('Applied · 11:33', $applied['line']);
	pg_assert_true($applied['can_undo'], 'taken back');
	pg_assert_false($applied['can_apply']);
	pg_assert_false(isset($applied['undo']), 'the word every card has: Undo');
	pg_assert_same('Applied by Ada · 11:33', pg_design_ai_talk_card(designer_ai_reach_test_proposal(array('status' => 'applied', 'applied_to' => 'page')), true, '11:33', 'u', true, 'Ada')['line']);

	$saved = pg_design_ai_talk_card(designer_ai_reach_test_proposal(array('status' => 'applied', 'applied_to' => 'page')), false, '11:33', 'u');

	pg_assert_false($saved['can_undo'], 'saved again since');

	$editor = pg_design_ai_talk_card(designer_ai_reach_test_proposal(array('status' => 'applied', 'applied_to' => 'editor')), true, '', 'u');

	pg_assert_same('Applied', $editor['line']);
	pg_assert_false($editor['can_undo'], 'applied in the Studio');

	$dismissed = pg_design_ai_talk_card(designer_ai_reach_test_proposal(array('status' => 'dismissed')), false, '', 'u');

	pg_assert_same('Dismissed', $dismissed['line']);
	pg_assert_false($dismissed['can_dismiss']);

	$back = pg_design_ai_talk_card(designer_ai_reach_test_proposal(array('status' => 'reverted')), false, '11:40', 'u');

	pg_assert_same('undone', $back['status']);
	pg_assert_same('Undone · 11:40', $back['line']);

	$stale = pg_design_ai_talk_card(designer_ai_reach_test_proposal(array('status' => 'stale', 'error' => 'page changed')), false, '', 'u');

	pg_assert_same('failed', $stale['status']);
	pg_assert_same('No longer fits the page; ask again.', $stale['line']);
	pg_assert_false($stale['can_apply'], 'asked again, not applied');
}

// The right is the reader's at that moment: without it the card is read and
// has no button, and says why.
function test_designer_ai_reach_card_without_the_right()
{
	$card = pg_design_ai_talk_card(designer_ai_reach_test_proposal(), false, '', 'edit_system_style.php?id=1', false);

	pg_assert_same(array(false, false, false, ''), array($card['can_apply'], $card['can_dismiss'], $card['can_undo'], $card['open_url']));
	pg_assert_same(lang('Only designers can apply a page change an assistant proposes.'), $card['no_right']);

	$card = pg_design_ai_talk_card(designer_ai_reach_test_proposal(array('status' => 'applied', 'applied_to' => 'page')), true, '11:33', '', false);
	pg_assert_same(array(false, ''), array($card['can_undo'], $card['no_right']), 'a decided card has its line alone');
}

// A page deleted since: nothing to apply or open, Dismiss stays.
function test_designer_ai_reach_card_page_gone()
{
	$card = pg_design_ai_talk_card(designer_ai_reach_test_proposal(array('gone' => true)), false, '', 'edit_system_style.php?id=1');

	pg_assert_same(array(false, true, ''), array($card['can_apply'], $card['can_dismiss'], $card['open_url']));
	pg_assert_same(lang('The page is not there any more: it was deleted or put in the Recycle Bin.'), $card['elsewhere']);
}

// POST /workspace/claude/requests/{id}/page-design: the rehearsal asks what
// the start asks before it writes.
function test_designer_ai_reach_is_checked_in_a_rehearsal()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/api_claude.php');
	$handler = substr($source, strpos($source, 'function ws_api_claude_page_design('));

	pg_assert_true(strpos($handler, 'pg_design_ai_reach_check(') < strpos($handler, 'api_dry_run_stop('), 'refused before the rehearsal stops');

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_reach.php');
	$start = substr($source, strpos($source, 'function pg_design_ai_reach_start('));

	pg_assert_true(strpos($start, 'pg_design_ai_reach_check(') < strpos($start, 'pg_design_ai_ask('), 'by the same check');
}
