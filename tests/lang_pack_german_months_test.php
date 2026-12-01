<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The German panel's short month names (includes/local/de): one way of
 * writing them, as German dates abbreviate them, so a heading such as
 * "31 Okt. – 1 Dez. 2026" never mixes a dotted and an undotted name.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_lang_pack_german_short_months_are_written_one_way()
{
	$wording = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/local/de/*.json') as $file) {
		$wording += (array) json_decode((string) file_get_contents($file), true);
	}

	$expected = array(
		'Jan' => 'Jan.', 'Feb' => 'Feb.', 'Mar' => 'März', 'Apr' => 'Apr.', 'May' => 'Mai', 'Jun' => 'Juni',
		'Jul' => 'Juli', 'Aug' => 'Aug.', 'Sep' => 'Sept.', 'Oct' => 'Okt.', 'Nov' => 'Nov.', 'Dec' => 'Dez.',
	);

	foreach ($expected as $key => $german) {
		pg_assert_same($german, $wording[$key] ?? null, $key);
	}
}
