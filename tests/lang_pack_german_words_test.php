<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The German panel's wordings (includes/local/de) that once said something
 * else on their screen, bent a joined name wrongly or put "ago" last.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function lang_pack_german_words_all()
{
	static $wording = null;

	if ($wording === null) {
		$wording = array();

		foreach (glob(PG_FUNCTIONS_DIR . '/includes/local/de/*.json') as $file) {
			$wording += (array) json_decode((string) file_get_contents($file), true);
		}
	}

	return $wording;
}

function test_lang_pack_german_labels_say_what_their_screen_means()
{
	$wording = lang_pack_german_words_all();

	foreach (array(
		'All Offers' => 'Alle Aktionen',
		'Sales line' => 'Verkaufsweg',
		'No box' => 'Kein Postfach',
		'Quarter' => 'Quartal',
		'Petrol' => 'Petrol',
		'Break before' => 'Pause davor',
		'Add a country code' => 'Ländercode hinzufügen',
		'Jobs' => 'Jobs',
		'Theme' => 'Theme',
	) as $key => $german) {
		pg_assert_same($german, $wording[$key] ?? null, $key);
	}
}

function test_lang_pack_german_has_one_word_for_a_return_invoice()
{
	foreach (lang_pack_german_words_all() as $key => $german) {
		if (stripos($key, 'return invoice') !== false) {
			pg_assert_same(0, preg_match('/Rückrechnung|Rücksendungsrechnung|Rücksenderechnung/u', $german), $key);
		}
	}
}

function test_lang_pack_german_has_one_word_for_a_packing_slip()
{
	$slips = 0;

	foreach (lang_pack_german_words_all() as $key => $german) {
		if (stripos($key, 'packing slip') !== false) {
			$slips++;
			pg_assert_contains('Packzettel', $german, $key);
			pg_assert_same(false, strpos($german, 'Lieferschein'), $key);
		}
	}

	pg_assert_true($slips > 0, 'the texts about a packing slip were read');
}

function test_lang_pack_german_care_plan_of_a_house_is_no_nursing_care()
{
	$wording = lang_pack_german_words_all();

	pg_assert_same('Wartungsplan fürs Haus', $wording['Home Care Plan'] ?? null);

	foreach ($wording as $key => $german) {
		// A school nurse's care plans are a child's; "Adult Care Plan" is a clinic's.
		if (preg_match('/\bcare plans?\b/i', $key) && !preg_match('/health|Adult/', $key)) {
			pg_assert_same(0, preg_match('/Pflegepl|Vorsorgepl|Betreuungspl/u', $german), $key . ' => ' . $german);
		}
	}
}

function test_lang_pack_german_leaves_a_joined_name_in_its_own_form()
{
	$wording = lang_pack_german_words_all();

	// "Automatischer Dialog erstellen" and "Mehr zu Geplante Aufgaben" bend
	// the name wrongly: it stands after a colon or in quotation marks.
	pg_assert_same('Neu: {var:1}', $wording['Create {var:1}'] ?? null);
	pg_assert_same('Mehr zu „{var:1}“', $wording['More for {var:1}'] ?? null);
	pg_assert_same('{var:1}-Anwendung einrichten', $wording['Set up the {var:1} application'] ?? null);
}

function test_lang_pack_german_relative_time_starts_with_vor_or_in()
{
	$wording = lang_pack_german_words_all();
	$say = function ($key, $count, $when) use ($wording) {
		return strtr($wording[$key] ?? '', array('{var:1}' => $count, '{var:2}' => $wording[$when] ?? ''));
	};

	pg_assert_same('vor 13 Min.', $say('{var:1} minute{suffix:1} {var:2}', '13', 'ago'));
	pg_assert_same('in 3 Std.', $say('{var:1} hour{suffix:1} {var:2}', '3', 'from now'));
	pg_assert_same('vor 6 Tag(en)', $say('{var:1} day{suffix:1} {var:2}', '6', 'ago'));
	pg_assert_same('{var:1} einem Moment', $wording['a moment {var:1}'] ?? null);
}

function test_lang_pack_german_has_one_word_for_a_flow_box_and_one_for_the_canvas()
{
	$wording = lang_pack_german_words_all();

	foreach (array(
		'Add a box' => 'Baustein hinzufügen',
		'Search boxes' => 'Bausteine durchsuchen',
		'Drag to the box that comes after it' => 'Auf den Baustein ziehen, der danach kommt',
		'Box deleted' => 'Baustein gelöscht',
		'Canvases' => 'Leinwände',
		'New canvas' => 'Neue Leinwand',
		'Untitled canvas' => 'Unbenannte Leinwand',
	) as $key => $german) {
		pg_assert_same($german, $wording[$key] ?? null, $key);
	}

	foreach ($wording as $key => $german) {
		// The box of a flow by what only a flow says of it.
		if (preg_match('/\b(the|this) box \{var:1\}|\b(flow|arrow|loop)\b.*\bbox(es)?\b|\bbox(es)?\b.*\b(flow|arrow|loop)\b/i', $key) && (stripos($key, 'mail') === false)) {
			pg_assert_same(0, preg_match('/\bKastens?\b|\bKästen\b|\bBox(en)?\b/u', $german), $key . ' => ' . $german);
		}

		// The canvas has no second name; "Artifact Canvas" is a product's.
		if (stripos($key, 'canvas') !== false) {
			pg_assert_same(0, preg_match('/Arbeitsfläche|\b(der|den|dem|das|des|ein|einem|einen|eines) Canvas\b(?!-)/u', $german), $key . ' => ' . $german);
		}
	}
}

// A receipt and an order page print both numbers, one under the other.
function test_lang_pack_german_tells_the_buyers_own_number_from_the_orders()
{
	$wording = lang_pack_german_words_all();

	pg_assert_same('Bestellnummer', $wording['Order Number'] ?? null);
	pg_assert_same('Bestellnummer (PO)', $wording['PO Number'] ?? null, 'the buyer\'s own, as "Enable PO Number" calls it');
}
