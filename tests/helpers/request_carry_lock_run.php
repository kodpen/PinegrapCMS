<?php
/**
 * One caller of an assistant's requests, in a process of its own for
 * tests/workspace_assist_carry_test.php: takes the lock as the general job, a
 * scheduled job and an open screen do (includes/workspace/run_lock.php),
 * prints "in" and keeps it for the seconds given, or prints "busy".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// The lock's file is written below this folder, the test's own.
define('PG_FUNCTIONS_DIR', $argv[1]);

require $argv[2];

if (!ws_run_lock_file_take(ws_run_lock_name('ai', 'test'))) {
	print 'busy';
	exit;
}

print 'in';
flush();
usleep((int) ((float) $argv[3] * 1000000));
