<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the return period an order was sold under
 * (orders.return_period_days, includes/fn/return_period.php): a shorter and a
 * longer setting afterwards, the orders that kept nothing, a database without
 * the column, and that every place completing an order writes it.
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

// An order delivered on 1 October 2026, sold with $sold days and read with
// $now; null leaves the settings unsaved.
function order_return_period_kept_test_run($sold, $now, $over = array())
{
	$rows = function ($days) { return ($days === null) ? array() : array('return_period_days' => (string) $days); };
	$case = array_merge(array('country' => 'DE', 'sold' => $rows($sold), 'now' => $rows($now), 'column' => true, 'told' => true, 'today' => '2026-10-20'), $over);
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_return_period_kept_run.php') . ' ' . escapeshellarg(json_encode($case)) . ' 2>&1');
	$result = json_decode($output, true);

	pg_assert_true(is_array($result), 'the shop answers: ' . substr($output, 0, 400));

	return $result;
}

function test_order_return_period_kept_reader()
{
	$period = pg_return_period_from('14', '', 'DE');

	pg_assert_same(array('days' => 14, 'legal' => '2026-10-15', 'last' => '2026-10-15'), pg_return_period_days_of('2026-10-01', $period), 'nothing kept');
	pg_assert_same(array('days' => 60, 'legal' => '2026-10-15', 'last' => '2026-11-30'), pg_return_period_days_of('2026-10-01', $period, 60), 'the longer kept days; the legal day stays');
	pg_assert_same(14, pg_return_period_days_of('2026-10-01', $period, 5)['days'], 'fewer than now: now');

	$closed = pg_return_period_from('0', '0', 'US');
	pg_assert_same(array('days' => 30, 'legal' => '', 'last' => '2026-10-31'), pg_return_period_days_of('2026-10-01', $closed, 30), 'a shop that takes nothing back now');

	$window = pg_return_window(array('delivered' => '2026-10-01', 'return_period_days' => 400), '2026-12-01');
	pg_assert_same(400, $window['days'], 'the window hands them on');
	pg_assert_true($window['open']);
}

// Announced as delivered or read from its parcel, the order has one answer.
function test_order_return_period_kept_after_the_setting_changes()
{
	foreach (array(true, false) as $told) {
		$over = array('told' => $told);
		$name = $told ? 'announced' : 'by its parcel';

		$shorter = order_return_period_kept_test_run(60, 14, $over);
		pg_assert_same(60, $shorter['kept'], $name);
		pg_assert_same('2026-11-30', $shorter['window']['deadline'], $name . ': 60 days stay');
		pg_assert_same('2026-10-15', $shorter['window']['legal_deadline'], $name . ': the legal day');
		pg_assert_true($shorter['window']['open'], $name);

		pg_assert_same('2026-11-30', order_return_period_kept_test_run(20, 60, $over)['window']['deadline'], $name . ': a longer one helps');
	}

	pg_assert_same(null, order_return_period_kept_test_run(60, 14)['other'], 'an order that was not completed here');
}

// Never saved, empty (stored as -1) and 0: nothing is written.
function test_order_return_period_kept_nothing_to_keep()
{
	foreach (array(null, -1, 0) as $sold) {
		$run = order_return_period_kept_test_run($sold, 30);
		pg_assert_same(array(), $run['writes'], var_export($sold, true));
		pg_assert_same(null, $run['kept']);
		pg_assert_same('2026-10-31', $run['window']['deadline'], 'the setting as it is now');
	}
}

function test_order_return_period_kept_without_the_column()
{
	$without = order_return_period_kept_test_run(60, 14, array('column' => false));

	pg_assert_same(array(), $without['writes']);
	pg_assert_same('2026-10-15', $without['window']['deadline'], 'as before');
	pg_assert_false($without['window']['open']);
	pg_assert_same('A shorter period also applies to orders already placed.', $without['text']);
	pg_assert_same('If you shorten it, orders placed under the longer period keep that one.', order_return_period_kept_test_run(60, 14)['text']);
}

// The product's PHP files, path => source, without the migrations.
function order_return_period_kept_test_files()
{
	$out = array();
	$walk = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS),
		function ($file) {
			return !$file->isDir() || !in_array($file->getFilename(), array('migrations', 'assets', 'data', 'local', 'vendor', 'install', 'layouts'), true);
		}));

	foreach ($walk as $file) {
		if ($file->getExtension() === 'php') {
			$out[str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1))] = str_replace("\r\n", "\n", (string) file_get_contents($file->getPathname()));
		}
	}

	ksort($out);

	return $out;
}

// The three writes that make an order complete, the function around each and
// who calls it. A new one is added here together with its call of the writer.
function test_order_return_period_kept_every_road_writes_it()
{
	$files = order_return_period_kept_test_files();
	$roads = array(
		'includes/api/outbound/orders.php' => 'mp_order_write',
		'includes/fn/local_order.php'      => 'pg_local_order_complete',
		'includes/fn/order_completion.php' => 'pg_order_complete',
	);
	$count = function ($pattern) use ($files) {
		return array_filter(array_map(function ($source) use ($pattern) { return preg_match_all($pattern, $source); }, $files));
	};

	foreach ($roads as $file => $function) {
		pg_assert_true(preg_match('/^function ' . $function . '\(.*?^\}/ms', $files[$file], $found) === 1, $function);
		pg_assert_same(1, substr_count($found[0] ?? '', 'pg_return_period_keep($order_id);'), $function . ' keeps the period');
	}

	pg_assert_same(array_fill_keys(array_keys($roads), 1), $count('/(?<!function )\bpg_return_period_keep\((?=\$)/'), 'the callers of the writer');

	// An order written as complete, or taken from incomplete.
	pg_assert_same(array('includes/api/outbound/orders.php' => 1), $count('/INSERT INTO orders\b[^;]*?\bstatus\s*=\s*\'complete\'/'), 'inserted complete');
	pg_assert_same(array('includes/fn/local_order.php' => 1), $count('/UPDATE orders SET[^;]*?\bstatus = \'complete\'[^;]*?status = \'incomplete\'/'), 'claimed');
	pg_assert_same(array('includes/fn/order_completion.php' => 1), $count('/(?<!function )\bpg_order_complete_query\(/'), 'the checkout\'s query');

	pg_assert_same(array(
		'includes/fn/order_completion.php'     => 1,
		'includes/fn/order_follow.php'         => 1,
		'includes/fn/subscription_renewal.php' => 1,
		'includes/fn/typed_submission_fee.php' => 1,
		'submit_order.php'                     => 1,
	), $count('/(?<!function )(?<!`)\bpg_order_complete\((?=\s*(\$|\(int\)))/'), 'who completes through pg_order_complete()');

	pg_assert_same(array(
		'includes/api/resources/orders_create.php' => 1,
		'includes/local_sale.php'                  => 1,
	), $count('/(?<!function )\bpg_local_order_complete\((?=\$)/'), 'who completes through pg_local_order_complete()');

	// The column is written and read in one file.
	pg_assert_same(array('includes/fn/return_period.php'), array_keys(array_filter($files, function ($source) {
		return preg_match('/(UPDATE|INSERT INTO|SELECT)[^;]*\breturn_period_days\b[^;]*\borders\b|\borders SET return_period_days/', $source) === 1;
	})), 'who names the column in a query');
}
