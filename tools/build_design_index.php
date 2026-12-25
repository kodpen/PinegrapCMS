<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Builds pinegrap/includes/design_templates/index.json, the list of the
 * shipped design templates the installer's Design step reads in place of the
 * templates' own files (pinegrap/includes/install/design_index.php). Each
 * entry is read back in English and in Turkish and compared with the template
 * itself; one that differs (a tile text that is not a plain lang() of its
 * English) gets no line, and the installer reads that template's files.
 *
 * Usage:  php tools/build_design_index.php           write the index
 *         php tools/build_design_index.php --check   compare; nothing is written
 * Needs:  PHP only.
 * Exit:   0 when the index was written, or is current; 1 when it is not, or
 *         a template got no line.
 *
 * A landing runs it (tools/merge_train.php), so a pull request that changes a
 * template does not commit the index; its template is read from its own files
 * until then.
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

// Every template file is included twice, which PHP's default does not hold.
ini_set('memory_limit', '-1');

// The installer offers the templates as a site with the shop does.
define('ECOMMERCE', true);

$check = in_array('--check', array_slice($argv, 1), true);
$software = dirname(__DIR__) . '/pinegrap';

// functions.php loads the modules under includes/fn/ without a connection.
require_once($software . '/functions.php');
require_once($software . '/includes/install/design_index.php');

$lines = array();
$failed = 0;

foreach (glob($software . '/includes/design_templates/*.php') as $file) {
	$id = basename($file, '.php');

	$entry = pg_tr_hold_language('en', function () use ($file) {
		$template = _pg_tpl_builtin_load($file);

		return $template ? pg_install_design_index_entry($template, pg_install_design_index_hash($file)) : null;
	});

	// As the installer will get it: through JSON.
	$json = $entry ? json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : false;
	$same = ($json !== false);

	foreach ($same ? array('en', 'tr') : array() as $language) {
		$same = $same && pg_tr_hold_language($language, function () use ($file, $json, $id) {
			return pg_install_design_index_shown(_pg_tpl_builtin_load($file)) === pg_install_design_index_shown(pg_install_design_index_template(json_decode($json, true), $id));
		});
	}

	if (!$same) {
		echo "FAIL  $id: its index entry does not show what the template shows; the installer reads the template's files\n";
		$failed++;
		continue;
	}

	$lines[] = json_encode($id) . ': ' . $json;
}

$built = "{\n" . implode(",\n", $lines) . "\n}\n";
$path = pg_install_design_index_path();

if ($check) {
	$current = is_file($path) ? str_replace("\r", '', (string) file_get_contents($path)) : '';

	echo ($current === $built) ? "ok    index.json\n" : "STALE index.json - run php tools/build_design_index.php\n";
	exit((($current === $built) && !$failed) ? 0 : 1);
}

file_put_contents($path, $built);
echo 'wrote index.json (' . count($lines) . ' templates, ' . number_format(strlen($built)) . " bytes)\n";

exit($failed ? 1 : 0);
