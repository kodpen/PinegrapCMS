<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that no design template promises a number of return days: a
 * template's texts are copied into the site's pages as plain text and cannot
 * follow the shop's own return period. Every file under
 * includes/design_templates/ is read, so a new template is held to it
 * without being named here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// Whether a text speaks of giving goods back.
function _tpl_return_words_gives_back($text)
{
	return (bool) preg_match('/\b(returns?|returned|returning|exchanges?|exchanged|refunds?|refunded|money[ -](goes )?back|withdraw|(send|sent|bring|give|ship)\b[^.?!]*\bback|chang(e|ed|ing) (it|them|your mind|their mind))\b/i', $text);
}

// Whether a text names a length of time, in figures or in words, or is the
// label under a figure of days ("days to return").
function _tpl_return_words_names_days($text)
{
	$number = '\d+|an?|one|two|three|four|five|six|seven|eight|nine|ten|twelve|fourteen|fifteen|twenty|thirty|forty|sixty|ninety|hundred';

	return (bool) preg_match('/\b(' . $number . ')[ -]((full|whole|working|business|calendar)[ -])?(days?|weeks?|months?|nights?|fortnight)\b|^days (to|for)\b/i', $text);
}

// The texts of a line that name a length of time while the line, a question
// with its answer or a title with its text, speaks of giving goods back.
function _tpl_return_words_promises(array $line)
{
	return _tpl_return_words_gives_back(implode(' | ', $line))
		? array_values(array_filter($line, '_tpl_return_words_names_days')) : array();
}

// The lang() texts of the templates: template id => lines => texts.
function _tpl_return_words_lines()
{
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/';
	$lines = array();
	foreach (array_merge(glob($dir . '*.php'), glob($dir . '*/*.php')) as $file) {
		$id = basename(strtok(substr($file, strlen($dir)), '/'), '.php');
		foreach (explode("\n", (string) pg_test_read_source($file)) as $line) {
			if (preg_match_all("/\\blang\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", $line, $found)) {
				$lines[$id][] = array_map('stripslashes', $found[1]);
			}
		}
	}

	return $lines;
}

// Texts that name a time beside such a word and promise no return period: a
// ticket, a booking or a registration is given up a time before its own day,
// and the rest speak of something else.
function _tpl_return_words_other_times()
{
	return array(
		'Within a day, under My Cake Orders; write back there to change anything.',
		'Yes: write to us on your booking\'s page, at least a day before the tour.',
		'Send the car\'s details and photos with "Value My Car". We inspect it in person and give the offer in writing; it stays valid for seven days.',
		'Open the registration from My Registrations and write to us under it. Until a week before the event, you can also pass your place to a colleague.',
		'Up to 30 days before the conference, in full. After that, pass your ticket to a colleague instead: write under your registration.',
		'The island hopper links Gull Island and Cedar Island without a return to the mainland. It sails twice a day in summer and on weekends in winter, a favourite of walkers and cyclists touring both islands.',
		'Tell us within a day with a photo and we replace them, no questions asked.',
		'Yes, free of charge up to three days before arrival. Write to us on your request and we change it.',
		'Send a support request from your account; we collect the phone, repair it at our centre and bring it back, usually within five working days.',
		'Tell us the model and condition of your old phone on the trade-in page and send two photos. A quote follows within a working day, and the credit comes off your new Orbit.',
		'Tell us the model and the condition of your old phone and send two photos; a quote comes back within a working day.',
		'Put returned books back in order and keep the new arrivals tidy, a morning a week.',
		'Move your date once at no cost. If you cancel more than four weeks before, the deposit is returned; closer to the date it is kept.',
		'Listener, Friend or Patron: each runs for a month and you can change it any time.',
		'Usually one or two months\' rent, written in the contract and returned at the end of the lease once the keys are back.',
		'Candidates send a CV for free and hear back from a consultant. Employers receive a shortlist within five working days.',
		'A group lesson, a week for the children or a time that is not offered: send a request and the ski school writes back.',
		'Yes, for another performance of the same production up to two days before, if seats are left.',
		'More than six weeks before departure only the deposit is kept; closer to the date, part of the price. Travel insurance covers most reasons to cancel.',
		'Your passport should be valid for six months after you return. We tell you which countries ask for a visa when we confirm.',
	);
}

function test_design_template_return_words_reader_knows_a_promise()
{
	$promises = array(
		'Returns within 30 days', '30 days to return', '30 days for them to change it', 'days to change your mind',
		'Send it back within two weeks.', 'The money goes back the way you paid within a week.',
	);
	pg_assert_same($promises, _tpl_return_words_promises($promises));
	pg_assert_same(array(), _tpl_return_words_promises(array(
		'Easy returns', 'If you change your mind', 'the money goes back the way you paid',
	)));
	pg_assert_same(array('Yes, within 14 days of buying.'), _tpl_return_words_promises(array('Can I get my money back?', 'Yes, within 14 days of buying.')));
	pg_assert_same(array(), _tpl_return_words_promises(array('When do you answer?', 'Within two weeks.')));
}

function test_design_templates_promise_no_number_of_return_days()
{
	$templates = _tpl_return_words_lines();
	$found = array();
	pg_assert_true(count($templates) >= 57, 'every template is read');
	foreach ($templates as $id => $lines) {
		pg_assert_true(count($lines) > 20, $id . ' has texts');
		$named = array();
		foreach ($lines as $line) {
			$named = array_merge($named, _tpl_return_words_promises($line));
		}
		pg_assert_same(array(), array_values(array_diff($named, _tpl_return_words_other_times())), $id);
		$found = array_merge($found, $named);
	}
	pg_assert_same(array(), array_values(array_diff(_tpl_return_words_other_times(), $found)), 'every text left out is still there');
}

// A translation brings no number of its own.
function test_design_template_return_words_name_no_number_in_any_language()
{
	$texts = array();
	$templates = _tpl_return_words_lines();
	foreach (array('boutique', 'store', 'market', 'launch', 'courses') as $id) {
		foreach ($templates['pinegrap-' . $id] as $line) {
			foreach (_tpl_return_words_gives_back(implode(' | ', $line)) ? $line : array() as $text) {
				if (!preg_match('/\d/', $text)) {
					$texts[$text] = true;
				}
			}
		}
	}
	$texts = array_diff(array_keys($texts), _tpl_return_words_other_times());
	pg_assert_true(in_array('Easy returns', $texts, true), 'the return texts are found');
	foreach (array('tr', 'de', 'es', 'fr') as $language) {
		pg_tr_hold_language($language, function () use ($texts, $language) {
			foreach ($texts as $text) {
				$shown = lang($text);
				pg_assert_false((bool) preg_match('/\d/', $shown), $language . ': ' . $shown);
			}
		});
	}
}
