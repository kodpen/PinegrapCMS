<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults a bug hunt of the Google Analytics connection and its
 * dashboard cards found: the receipt's purchase event, a Google account no
 * longer there, a failed reading's retry and the tag ID's case
 * (includes/fn/google_analytics.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/consent.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/google_analytics.php');

function google_analytics_hunt_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}
