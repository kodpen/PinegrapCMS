<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Test helper: a card's number and an identity number with other digits
 * beside them, every way of a closed list, for the readings that look for
 * such a number (memory_secrets.php, site_keeper_customers.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/** The numbers, as they are written: made up, with right check digits. */
function pg_test_numbers_written()
{
	return array('card' => '4111111111111111', 'groups' => '4111 1111 1111 1111', 'identity' => '10000000146');
}

/**
 * Each number with digits before it, after it and on both sides, parted by a
 * blank, a dash, a point, a comma and a line's end.
 *
 * @param string[] $kinds of pg_test_numbers_written()
 * @return string[] what it is => the text
 */
function pg_test_numbers_beside($kinds)
{
	$out = array();

	foreach (array_intersect_key(pg_test_numbers_written(), array_flip($kinds)) as $kind => $number) {
		foreach (array('blank' => ' ', 'dash' => '-', 'point' => '.', 'comma' => ',', 'line' => "\n") as $name => $mark) {
			foreach (array('7', '12', '123', '2026', '123456') as $digits) {
				$what = $kind . ' ' . $name . ' ' . strlen($digits) . ' digits ';
				$out[$what . 'before'] = 'No ' . $digits . $mark . $number . ' it is';
				$out[$what . 'after'] = 'No ' . $number . $mark . $digits . ' it is';
				$out[$what . 'on both sides'] = 'No ' . $digits . $mark . $number . $mark . $digits . ' it is';
			}
		}
	}

	return $out;
}
