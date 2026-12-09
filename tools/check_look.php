<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Counts, in the panel stylesheets, the rules outside look A's recipes: a
 * font size or weight off the type scale, a colour that is not a token
 * (tools/look_rules.php). In the panel's PHP screens and script sources it
 * counts the old Bootstrap buttons (`btn btn-`) and tab strips (nav-tabs,
 * nav-pills, nav-underline) that pg-button and pg-seg replace, and in the
 * Workspace's files the old fields (form-control, form-label, form-text)
 * that the kit's form parts replace. In the panel stylesheets, the
 * Workspace's guest and approval pages and the designer's own screens it
 * counts the coloured bars on a card's or a row's left edge
 * (pg_look_bar_count()). The counts
 * are kept in tools/check_look_baseline.json and may only fall: a count
 * above its baseline fails.
 *
 *   php tools/check_look.php            compare with the baseline
 *   php tools/check_look.php --update   write the lower counts back
 *   php tools/check_look.php --bars assets/css/backend.src.css
 *                                       list one stylesheet's side bars
 *
 * --update never raises a count: a rise is fixed in the stylesheet, by
 * building the rule from the recipes and tokens.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	http_response_code(403);
	exit('Forbidden');
}

require_once(__DIR__ . '/look_rules.php');
require_once(__DIR__ . '/bs6_rules.php');

$root = dirname(__DIR__) . '/pinegrap/';
$baseline_file = __DIR__ . '/check_look_baseline.json';
$update = in_array('--update', $argv, true);

// --bars <file>: list the side bars of one stylesheet by selector.
$bars_at = array_search('--bars', $argv, true);
if ($bars_at !== false) {
	$file = isset($argv[$bars_at + 1]) ? (string) $argv[$bars_at + 1] : '';
	if (!is_file($root . $file)) {
		fwrite(STDERR, "Usage: php tools/check_look.php --bars assets/css/<file>.css\n");
		exit(2);
	}
	foreach (pg_look_bar_selectors((string) file_get_contents($root . $file)) as $selector) {
		echo $selector, "\n";
	}
	exit(0);
}
$baseline = is_file($baseline_file) ? json_decode((string) file_get_contents($baseline_file), true) : null;
$first = !is_array($baseline);
$baseline = $first ? array() : $baseline;
$current = array();
$rose = array();
$fell = array();

$read = array();
foreach (pg_look_stylesheets() as $path) {
	if (is_file($root . $path)) {
		$read[$path] = pg_look_counts((string) file_get_contents($root . $path));
	}
}

// Side bars: in the panel stylesheets and in the bar-only ones (the
// Workspace's guest and approval pages, the designer's own screens).
foreach (pg_look_bar_stylesheets() as $path) {
	if (is_file($root . $path)) {
		$read[$path] = (isset($read[$path]) ? $read[$path] : array()) + array('bar' => pg_look_bar_count((string) file_get_contents($root . $path)));
	}
}

// Panel markup: only files that hold an old class get a baseline entry, so a
// file missing from it has a baseline of 0.
foreach (bs6_scope_files($root) as $path => $kind) {
	if (!pg_look_markup_file($path, $kind)) {
		continue;
	}
	$source = (string) file_get_contents($root . $path);
	$counts = pg_look_markup_counts($source, pathinfo($path, PATHINFO_EXTENSION), bs6_site_output_ranges($source, $path), $path);
	if (array_sum($counts) > 0 || isset($baseline[$path])) {
		$read[$path] = $counts;
	}
}

foreach ($read as $path => $counts) {
	$current[$path] = $counts;

	foreach ($counts as $kind => $count) {
		$was = isset($baseline[$path][$kind]) ? (int) $baseline[$path][$kind] : 0;

		if (!$first && $count > $was) {
			$rose[] = sprintf('%s: %s %d, baseline %d', $path, $kind, $count, $was);
		} elseif ($count < $was) {
			$fell[] = sprintf('%s: %s %d, baseline %d', $path, $kind, $count, $was);
		}
	}
}

$kinds = array(
	'size' => 'font sizes off the scale',
	'weight' => 'font weights off the scale',
	'colour' => 'colours outside the tokens',
	'button' => 'old buttons (btn btn-) in panel markup',
	'tabs' => 'old tab strips (nav-tabs, nav-pills, nav-underline) in panel markup',
	'field' => 'old fields (form-control, form-label, form-text) in Workspace markup',
	'bar' => 'coloured bars on a left edge (docs/memory/ui/no-side-stripe.md)',
);
$totals = array_fill_keys(array_keys($kinds), 0);
foreach ($current as $counts) {
	foreach ($counts as $kind => $count) {
		$totals[$kind] += $count;
	}
}
foreach ($kinds as $kind => $label) {
	printf("%6d  %s\n", $totals[$kind], $label);
}

if ($rose) {
	echo "\nA count rose above its baseline. Build the rule from the recipes and the --pg-* tokens (docs/memory/ui/look-check.md):\n  " . implode("\n  ", $rose) . "\n";
	exit(1);
}

if ($update || $first) {
	// A markup file whose counts all reached 0 leaves the baseline.
	foreach ($current as $path => $counts) {
		if (isset($counts['button']) && array_sum($counts) === 0) {
			unset($current[$path]);
		}
	}
	file_put_contents($baseline_file, json_encode($current, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
	echo "\nBaseline written: tools/check_look_baseline.json\n";
} elseif ($fell) {
	echo "\nA count fell; lower the baseline with php tools/check_look.php --update:\n  " . implode("\n  ", $fell) . "\n";
}
exit(0);
