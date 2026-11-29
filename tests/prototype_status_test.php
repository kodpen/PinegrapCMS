<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Prototype view's Status lens, its server side
 * (includes/fn/prototype_status.php): the links that count (asking
 * approval, neither revoked nor expired) and the fold of their verdicts to
 * one review mark a page: the newest verdict wins, one given to an older
 * draft waits again, a page no verdict reached waits.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype_links.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype_status.php');

function prototype_status_test_verdict($id, $link, $page, $verdict, $fingerprint, $at)
{
	return array('id' => $id, 'link_id' => $link, 'page_id' => $page, 'verdict' => $verdict, 'fingerprint' => $fingerprint, 'created_at' => $at);
}

// The fold a page: the newest verdict of any link showing the page wins,
// an older draft's verdict waits, no verdict waits, a page no link shows
// has no mark, a verdict of a link not counted or on a page the link does
// not show counts for nothing.
function test_prototype_status_fold_a_page()
{
	$fp = array(1 => 'a1', 2 => 'b2', 3 => 'c3', 4 => 'd4', 5 => 'e5', 6 => 'f6');
	$shown = array(10 => array(1, 2, 3, 4), 11 => array(1, 2, 5));
	$rows = array(
		// Page 1: approved on link 10, changes requested later on link 11.
		prototype_status_test_verdict(1, 10, 1, 'approved', 'a1', 100),
		prototype_status_test_verdict(2, 11, 1, 'changes_requested', 'a1', 200),
		// Page 2: changes requested, then approved on the same link.
		prototype_status_test_verdict(3, 10, 2, 'changes_requested', 'b2', 100),
		prototype_status_test_verdict(4, 10, 2, 'approved', 'b2', 150),
		// Page 3: approved, but the draft has moved since.
		prototype_status_test_verdict(5, 10, 3, 'approved', 'old', 100),
		// Page 5: a verdict of a link not counted (revoked), and on page 6
		// through link 10, which does not show it.
		prototype_status_test_verdict(6, 12, 5, 'approved', 'e5', 300),
		prototype_status_test_verdict(7, 10, 6, 'approved', 'f6', 300),
		// Same second: the higher id is newer.
		prototype_status_test_verdict(9, 11, 2, 'changes_requested', 'b2', 150),
	);

	pg_assert_same(array(
		1 => 'changes_requested',
		2 => 'changes_requested',
		3 => 'waiting',
		4 => 'waiting',
		5 => 'waiting',
	), pg_proto_status_fold($shown, $rows, $fp), 'one mark a page the links show');

	pg_assert_same(array(), pg_proto_status_fold(array(), $rows, $fp), 'no link asking approval: no marks');
	pg_assert_same(array(7 => 'waiting'), pg_proto_status_fold(array(10 => array(7)), $rows, $fp), 'a page without a fingerprint waits');
	pg_assert_same(array(1 => 'waiting'), pg_proto_status_fold(array(10 => array(1, 0, -3)), array('x', null), array(1 => 'a1')), 'bad rows and ids are skipped');
}

// The links that count: asking approval, not revoked, not expired.
function test_prototype_status_links_that_count()
{
	$now = 1000;
	$links = array(
		array('id' => 1, 'approval' => 1, 'revoked_at' => 0, 'expires_at' => 0),
		array('id' => 2, 'approval' => 0, 'revoked_at' => 0, 'expires_at' => 0),
		array('id' => 3, 'approval' => 1, 'revoked_at' => 900, 'expires_at' => 0),
		array('id' => 4, 'approval' => 1, 'revoked_at' => 0, 'expires_at' => 999),
		array('id' => 5, 'approval' => 1, 'revoked_at' => 0, 'expires_at' => 2000),
		'not a row',
	);

	pg_assert_same(array(1, 5), pg_proto_status_links($links, $now), 'asking approval and open now');
}
