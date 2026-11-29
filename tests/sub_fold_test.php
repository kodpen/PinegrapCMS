<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The folded sub-row: a part inside an opened row, folded under its name
 * with its state and a chevron, edged; a native details element, so it opens
 * without a script and a search hit inside it opens it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/sub_fold.php');

function test_sub_fold_markup()
{
	$fold = pg_sub_fold('Additional robots.txt Content', '2 lines', '<textarea id="x"></textarea>', 'x_fold');

	pg_assert_contains('<details class="pg-sub-fold" id="x_fold">', $fold, 'a details element with its id');
	pg_assert_contains('<summary class="pg-sub-fold-head"><span class="pg-sub-fold-name">Additional robots.txt Content</span><span class="pg-sub-fold-state">2 lines</span><i class="bi bi-chevron-down pg-sub-fold-chevron" aria-hidden="true"></i></summary>', $fold, 'the head: name, state, chevron');
	pg_assert_contains('<div class="pg-sub-fold-body"><textarea id="x"></textarea></div>', $fold, 'the body as given');
	pg_assert_false(strpos($fold, ' open') !== false, 'folded by default');
}

function test_sub_fold_open_no_id_escaped()
{
	$fold = pg_sub_fold('A & B', '<i>', '', '', true);

	pg_assert_contains('<details class="pg-sub-fold" open>', $fold, 'open, no id');
	pg_assert_contains('<span class="pg-sub-fold-name">A &amp; B</span>', $fold, 'the name escaped');
	pg_assert_contains('<span class="pg-sub-fold-state">&lt;i&gt;</span>', $fold, 'the state escaped');

	$bare = pg_sub_fold('Name', '', 'body');
	pg_assert_false(strpos($bare, 'pg-sub-fold-state') !== false, 'no state, no state span');
}
