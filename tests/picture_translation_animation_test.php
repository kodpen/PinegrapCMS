<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a language's copy of an animation made in the Artifact Canvas:
 * the switch that leaves animations out of the footer's tag and the
 * server's job, the words an animation's save writes and turns out of
 * date, and the refusals of action picture_language_animation.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/picture_server_draw.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_server_draw.php');
}

// Until the queue's own step an animation's row is made only by the queue
// view and the Languages list: the switch leaves a file whose newest
// version is an animation out of the footer's tag and the server's job.
function test_picture_translation_animation_queue_switch()
{
	$all = pg_picture_tr_queue_sql(array('de'), 200);
	$stills = pg_picture_tr_queue_sql(array('de'), 200, false);

	pg_assert_false(strpos($all, 'file_versions') !== false, 'by default animations are listed (the queue view)');
	pg_assert_contains('NOT EXISTS (SELECT 1 FROM file_versions v', $stills, 'the switch leaves animations out');
	pg_assert_contains("v.source = 'animation'", $stills, 'by the newest version\'s source');
	pg_assert_contains('v.version_no = (SELECT MAX(n.version_no) FROM file_versions n WHERE n.file_id = ft.file_id)', $stills, 'only the newest version counts');
	pg_assert_contains('ft.state IN (0, 2)', $stills, 'the queue\'s own query');

	// The server's job with the switch: a query that finds nothing keeps the
	// mark, as an animation may still wait.
	$mark = tempnam(sys_get_temp_dir(), 'pgpicmark');
	$sqls = array();

	pg_picture_tr_mark_set($mark);
	pg_picture_tr_draw_due_with(array('de'), 20, function ($sql) use (&$sqls) {
		$sqls[] = $sql;

		return array();
	}, function () {
		pg_assert_true(false, 'nothing is drawn');

		return '';
	}, $mark, null, false);

	pg_assert_contains('FROM file_versions v', $sqls[0], 'the job\'s query leaves animations out');
	pg_assert_true(pg_picture_tr_marked($mark), 'an empty answer without animations keeps the mark');
	@unlink($mark);

	$server = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/picture_server_draw.php');
	pg_assert_contains('null, null, !pg_file_versions_ready());', $server, 'the job passes the switch');

	$queue = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');
	pg_assert_contains('if (is_array($rows) && !$rows && $animations) {', $queue, 'the footer\'s query keeps the mark');
}
