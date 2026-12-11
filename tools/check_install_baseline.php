<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads the install baseline, pinegrap/includes/install/baseline.sql, without
 * a database: every statement parses and is a CREATE TABLE or an INSERT INTO,
 * the header names a released version of includes/migrations/versions.php
 * that the config row carries, and no table the baseline leaves empty (the
 * classic site's pages, sample data, the installer's own rows, region rows)
 * holds a row (pg_install_baseline_problems()). CI runs it; the file is built
 * by tools/build_install_baseline.php on a sandbox.
 *
 * Usage:  php tools/check_install_baseline.php [file]
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

$web_root = dirname(__DIR__) . '/pinegrap';
require_once $web_root . '/functions.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/install_baseline.php';

define('INSTALL_OR_UPDATE', true);
$versions = include PG_FUNCTIONS_DIR . '/includes/migrations/versions.php';

$file = isset($argv[1]) ? $argv[1] : pg_install_baseline_path();
if (!is_file($file)) {
    fwrite(STDERR, "error: $file is missing.\n");
    exit(1);
}

$problems = pg_install_baseline_problems((string) file_get_contents($file), $versions);
foreach ($problems as $problem) {
    fwrite(STDERR, 'problem: ' . $problem . "\n");
}
if ($problems) {
    fwrite(STDERR, "error: the install baseline is wrong; rebuild it with tools/build_install_baseline.php on a sandbox.\n");
    exit(1);
}
print 'ok: ' . $file . ' (version ' . pg_install_baseline_version((string) file_get_contents($file)) . ")\n";
