<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in readers' highlights on a message
 * (includes/workspace/highlights.php, assets/js/workspace_highlights.js):
 * a read-only "For everyone" highlight, the note button on the card, the
 * counts of My highlights and a selection that ends in the "edited" mark.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/highlights.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A "For everyone" highlight where its maker may no longer react (an
// archived channel, an earlier version of the conversation) is read-only:
// making it "For me" again would take it away from everyone.
function test_workspace_highlights_hunt_read_only_all_keeps_its_scope()
{
	$base = array(
		'message'    => array('id' => 50, 'channel_id' => 2, 'kind' => 'message', 'deleted_at' => 0),
		'can_read'   => true,
		'can_react'  => false,
		'plain'      => 'the cat saw the dog',
		'quote'      => 'cat',
		'occurrence' => 0,
		'scope'      => 'me',
		'counts'     => array('mine_here' => 1, 'here' => 1, 'mine' => 1),
	);

	$everyone = array('id' => 7, 'quote' => 'cat', 'occurrence' => 0, 'scope' => 'all');
	$refused = ws_highlight_make_check(array('same' => $everyone) + $base);
	pg_assert_same(array(false, 'scope'), array($refused['ok'], $refused['field']), 'his "all" one stays for everyone');

	$own = array('id' => 8, 'quote' => 'cat', 'occurrence' => 0, 'scope' => 'me');
	pg_assert_true(ws_highlight_make_check(array('same' => $own) + $base)['ok'], 'his "me" one may be set again');
	pg_assert_true(ws_highlight_make_check(array('same' => null) + $base)['ok'], 'a new "me" one');
	pg_assert_true(ws_highlight_make_check(array('same' => $everyone, 'can_react' => true) + $base)['ok'], 'where he may react, "all" becomes "me"');
}
