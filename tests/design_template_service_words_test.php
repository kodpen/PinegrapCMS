<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Turkish of the shipped design templates calls what a business offers
 * "hizmet". "Servis" is a workshop's, a serving at the table, a shuttle or a
 * hospital ward.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once __DIR__ . '/helpers/language_map.php';

// The texts of every template, file => list of English texts. A text read
// through "(booked)" counts as that text alone: its fallback is what a
// language without the longer key shows.
function _test_service_words_texts()
{
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/';
	$texts = array();
	foreach (array_merge(glob($dir . '*.php'), glob($dir . '*/*.php')) as $file) {
		$src = preg_replace("/ \\?\\? lang\\('Services?'\\)/", '', file_get_contents($file));
		preg_match_all("/(?:\\blang\\(|'string' => )'((?:[^'\\\\]|\\\\.)*)'/", $src, $m);
		$texts[substr($file, strlen($dir))] = array_map('stripslashes', array_unique($m[1]));
	}
	return $texts;
}

function test_design_templates_call_an_offered_service_hizmet()
{
	$map = pg_test_language_map('tr');
	// Texts of the other templates where "servis" is the right word.
	$allowed = array(
		// software
		'Build and run the services behind a payments app used by a million people, in a team of eight developers.',
		'Keep the services fast and secure',
		'Keeps a platform of 4,000 services running and still answers the pager on Fridays.',
		'I have six years of building web services, the last three on a payments platform, and I am looking for a team where I can lead the design of new features.',
		'We are growing our payments team and need two developers who have built web services, can work with our product owners and want to stay with us for years.',
		// where a band's songs and tickets are
		'Each show on the tour page links to the venue or the ticket service that sells it. We do not sell tickets on this site.',
		'Every release is on the listening services; follow the band to hear new songs first.',
		'Every release is on the listening services; the links are on each release\'s page and at the foot of every page.',
		// repair
		'Service Centre',
		'Repairs at our service centre, collected from your door.',
		'repair, broken screen, battery, service',
	);
	// Staff who serve, a serving, a shuttle, a hospital ward, a motorhome's service point.
	$senses = '/\b(serve[ds]?|serving|sittings?|before service|catering|brought in|dinner plate|table mats|finger food|shuttle|bus|transport|lunches|vans|ward|nurses?|emergency|garage|service point)\b/i';
	$read = 0;
	foreach (_test_service_words_texts() as $file => $keys) {
		// A car dealer's and a bike shop's workshop.
		if (preg_match('/^pinegrap-(dealership|bikeshop)\b/', $file)) continue;
		foreach ($keys as $key) {
			$read++;
			if (!isset($map[$key]) || !preg_match('/\bservis/iu', $map[$key])) continue;
			if (in_array($key, $allowed, true) || preg_match($senses, $key)) continue;
			pg_assert_true(false, $file . ": '" . $key . "' reads '" . $map[$key] . "'");
		}
	}
	pg_assert_true($read > 5000, 'the templates\' texts were read: ' . $read);
}

// English shows the plain word: no language file but the ones that need it
// knows the longer key, and each use of it falls back to the plain one.
function test_design_templates_fall_back_to_the_plain_service()
{
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/';
	$uses = 0;
	foreach (array_merge(glob($dir . '*.php'), glob($dir . '*/*.php')) as $file) {
		$src = file_get_contents($file);
		$long = preg_match_all("/'Services? \\(booked\\)'/", $src);
		$uses += $long;
		pg_assert_same($long, preg_match_all("/lang\\(array\\('string' => '(Services?) \\(booked\\)', 'if_known' => true\\)\\) \\?\\? lang\\('\\1'\\)/", $src), basename($file) . ' falls back to the same word');
	}
	pg_assert_true($uses > 0, 'the templates use the longer key');
	$english = json_decode(file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/en.json'), true);
	pg_assert_false(isset($english['Service (booked)']) || isset($english['Services (booked)']), 'English has no text for the longer keys');
}
