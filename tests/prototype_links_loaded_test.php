<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the share-link module (includes/fn/prototype_links.php), which
 * functions.php does not load, is loaded by every function of a module
 * functions.php loads that calls into it: the approval hold read by every
 * publish path and the scheduled job, the job's "Answer by" reminders and
 * the approver's answer mail sent when the editor answers a comment. The
 * test runner loads every module at once, so a missing load shows only as
 * "Call to undefined function" on a site; the source is read instead.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Functions that call into the link module but are reached only from a
// caller that has loaded it, with that caller.
function prototype_links_loaded_test_reached_loaded()
{
	return array(
		// prototype_comment.php loads the link module.
		'pg_proto_comment_session_opens' => true,
		// prototype.php; pg_proto_link_review_states() and prototype_status.php.
		'pg_proto_link_review_states' => true,
		'pg_proto_review_pages_shown' => true,
		// pg_proto_verdict_take(), from prototype.php and prototype_comment.php.
		'pg_proto_verdict_receipt' => true,
		// Pure; from pg_proto_approval_holds(), which loads the module.
		'pg_proto_approval_hold_pick' => true,
		// From pg_proto_answer_mail() and pg_proto_answer_by_reminders_run().
		'pg_proto_review_mail_url' => true,
		'pg_proto_link_undecided_pages' => true,
	);
}

// module path => function name => names of link functions it calls.
function prototype_links_loaded_test_callers()
{
	$links = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/prototype_links.php');
	preg_match_all('/^function\s+([A-Za-z0-9_]+)\s*\(/m', $links, $m);
	$names = $m[1];

	preg_match_all("~require_once\(PG_FUNCTIONS_DIR \. '/(includes/[^']+\.php)'\)~",
		(string) file_get_contents(PG_FUNCTIONS_DIR . '/functions.php'), $r);

	$out = array();

	foreach ($r[1] as $path) {
		if ($path === 'includes/fn/prototype_links.php' || !is_file(PG_FUNCTIONS_DIR . '/' . $path)) {
			continue;
		}

		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);

		if (!preg_match_all('/^function\s+([A-Za-z0-9_]+)\s*\(/m', $source, $f, PREG_OFFSET_CAPTURE)) {
			continue;
		}

		$count = count($f[0]);

		for ($i = 0; $i < $count; $i++) {
			$start = $f[0][$i][1];
			$end = ($i + 1 < $count) ? $f[0][$i + 1][1] : strlen($source);
			$body = substr($source, $start, $end - $start);
			$body = (string) substr($body, (int) strpos($body, '{'));
			// Comments name link functions without calling them.
			$code = preg_replace('~^\s*(//|\*|/\*).*$~m', '', $body);

			foreach ($names as $name) {
				if (preg_match('/(?<![A-Za-z0-9_>$])' . $name . '\s*\(/', $code)) {
					$out[$path][$f[1][$i][0]]['calls'][] = $name;
					$out[$path][$f[1][$i][0]]['loads'] = strpos($body, "require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype_links.php');") !== false;
				}
			}
		}
	}

	return $out;
}

function test_prototype_links_loaded_by_every_caller_outside_it()
{
	$reached = prototype_links_loaded_test_reached_loaded();

	foreach (prototype_links_loaded_test_callers() as $path => $functions) {
		foreach ($functions as $function => $facts) {
			if (isset($reached[$function])) {
				continue;
			}

			pg_assert_true($facts['loads'], $function . ' (' . $path . ') loads prototype_links.php before calling '
				. implode(', ', array_unique($facts['calls'])));
		}
	}
}

// The entry points the scheduled job, the publish paths and the editor's
// comment answer reach; the scan must keep finding them.
function test_prototype_links_loaded_entry_points_are_found()
{
	$callers = prototype_links_loaded_test_callers();

	foreach (array(
		array('includes/fn/prototype_verdicts.php', 'pg_proto_approval_holds'),
		array('includes/fn/prototype_review_mails.php', 'pg_proto_answer_by_reminders_run'),
		array('includes/fn/prototype_review_mails.php', 'pg_proto_answer_mail'),
	) as $entry) {
		pg_assert_true(isset($callers[$entry[0]][$entry[1]]), $entry[1] . ' calls into the link module');
	}

	pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/functions.php'), "/includes/fn/prototype_links.php'") === false,
		'functions.php leaves the link module to its callers');
}
