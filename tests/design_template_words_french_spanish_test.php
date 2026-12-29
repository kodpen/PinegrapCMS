<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of words the ready designs show a visitor whose French or Spanish
 * once said another thing: a cake's fillings were a tooth's, a ride's pace
 * was social media, a hotel offered a meeting room.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function design_template_words_of($language)
{
	$words = array();
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/local/' . $language . '/*.json') as $file) {
		$words += (array)json_decode(file_get_contents($file), true);
	}

	return $words;
}

function test_design_template_words_mean_what_the_page_says()
{
	$wanted = array(
		'fr' => array('Bars' => 'Bars', 'Climbing' => 'Dénivelé', 'guests' => 'personnes', 'per guest' => 'par personne',
			'Any room that is free' => 'N’importe quelle chambre libre', 'Choose your room…' => 'Choisissez votre chambre…',
			'Choose a room…' => 'Choisissez une salle…', 'Sociable' => 'Convivial'),
		'es' => array('Fillings' => 'Rellenos', 'Climbing' => 'Desnivel', 'Lifespan' => 'Longevidad', 'guests' => 'personas',
			'per guest' => 'por persona', 'Choose your room…' => 'Elija su habitación…', 'Choose a room…' => 'Elija una sala…',
			'Choose a position…' => 'Elija un puesto…'),
	);

	foreach ($wanted as $language => $pairs) {
		$words = design_template_words_of($language);
		foreach ($pairs as $key => $wording) {
			pg_assert_same($wording, isset($words[$key]) ? $words[$key] : null, $language . ': ' . $key);
		}
	}

	// The French of the room a hotel suggests is quoted by its help line.
	$french = design_template_words_of('fr');
	pg_assert_contains($french['Any room that is free'], $french['Not sure? Choose "Any room that is free" and we suggest one.']);
}

// A word another screen uses in another sense is not the design's to change:
// the design takes a key of its own.
function test_design_template_words_shared_with_another_sense_have_their_own_key()
{
	$shared = array(
		'hotel/rooms.php'              => "lang('View'), 'room_view'",
		'hotel/bookings.php'           => "lang('Choose a room…')",
		'music/parts.php'              => "'live' => lang('Live')",
		'ferry/parts.php'              => "'title' => lang('Check-in')",
		'bikeshop/parts.php'           => "'title' => lang('Social')",
		'events/parts.php'             => "'label' => lang('Social')",
		'architecture/careers.php'     => "lang('Job'), \$select(",
		'construction/careers.php'     => "lang('Job'), \$select(",
		'recruitment/applications.php' => "lang('Job'), \$select(",
		'recruitment/jobs.php'         => "'title'            => lang('Job')",
	);

	foreach ($shared as $file => $words) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-' . $file);
		pg_assert_same(false, strpos($source, $words), $file);
	}
}

// The shop writes "1.100,00 €" for a Spanish visitor (pg_number_separators()),
// so a design's own figure takes the same marks. A version or a product's
// name is no figure.
function test_design_template_spanish_figures_take_the_shops_marks()
{
	$words = design_template_words_of('es');
	pg_assert_same('1.234,56', $words['1,234.56'], 'the software\'s own form');

	$folder = PG_FUNCTIONS_DIR . '/includes/design_templates';
	$seen = 0;
	foreach (array_merge(glob($folder . '/*.php'), glob($folder . '/*/*.php')) as $file) {
		preg_match_all("/lang\('((?:[^'\\\\]|\\\\.)*)'/", file_get_contents($file), $found);
		foreach (array_unique($found[1]) as $key) {
			$key = str_replace("\\'", "'", $key);
			if (!isset($words[$key]) || !preg_match('/\d[.,]\d/', $words[$key])) continue;
			if (preg_match('/WCAG|iOS|USB-C|Wi-Fi|versión|posteriores|\$/u', $words[$key])) continue;
			$seen++;
			pg_assert_same(0, preg_match('/(?<![\d.,])\d{1,3}(?:,\d{3})+(?!\d)|(?<![\d.,\/])\d+\.\d{1,2}(?![\d.])/', $words[$key]), $key . ': ' . $words[$key]);
		}
	}
	pg_assert_true($seen > 80, 'figures were read: ' . $seen);
}
