<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the walk through a veterinary clinic: what a visitor answers in
 * the booking form's own fields (the animal, its kind, its weight) reaches
 * the booking, the time of an owner who did not come is free for the next
 * one, and the account page shows the visits booked online.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

function test_veterinary_own_booking_fields_are_kept()
{
	$visitor = array('name' => 'Yuki Tanaka', 'email' => 'yuki@example.com', 'notes' => "Two animals.\nBoth are shy.");
	$notes = function ($answers) use ($visitor) {
		return pg_booking_widget_details_clean($visitor + array('answers' => $answers))['values']['notes'];
	};

	pg_assert_same("Animal's name: Rex\nWeight: <5 kg\n\nTwo animals.\nBoth are shy.",
		$notes(array(array('label' => "Animal's  name", 'value' => " Rex\n"), array('label' => 'Weight', 'value' => '<5 kg'), array('label' => 'Age', 'value' => ' '))),
		'a line an answer before the notes, an empty one left out');
	pg_assert_same("Card: card.jpg (the file was not sent)\n\nTwo animals.\nBoth are shy.", $notes(array(array('label' => 'Card', 'value' => 'card.jpg', 'file' => true))));
	pg_assert_same("Two animals.\nBoth are shy.", $notes(null), 'a form with the five fields alone');
	pg_assert_same("Two animals.\nBoth are shy.", $notes(array('x', array('label' => 'Age', 'value' => array('y')))), 'no answer in it');
	pg_assert_same("Kind: < b>Cat< /b>\n\nTwo animals.\nBoth are shy.", $notes(array(array('label' => 'Kind', 'value' => '<b>Cat</b>'))), 'no markup');

	$many = $notes(array_fill(0, 40, array('label' => str_repeat('ş', 150), 'value' => str_repeat('ğ', 1500))));
	$lines = explode("\n", $many);
	pg_assert_same(30, count(array_filter($lines, function ($line) { return strpos($line, 'ğ') !== false; })), 'at most 30');
	pg_assert_same(100 + 2 + 1000, mb_strlen($lines[0], 'UTF-8'), 'cut by characters');

	$alone = pg_booking_widget_details_clean(array('name' => 'A', 'email' => 'a@b.co', 'answers' => array(array('label' => 'Animal', 'value' => 'Rex'))));
	pg_assert_same('Animal: Rex', $alone['values']['notes'], 'a form without a notes box');
	pg_assert_same(array(), $alone['errors']);
}

// The script's own reading of the form, run by node over fields as a browser
// gives them.
function test_veterinary_own_booking_fields_are_sent()
{
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_booking.js');

	pg_assert_same(1, preg_match('/^    var FIELDS = .*;$/m', $script, $fields));
	pg_assert_same(1, preg_match('/^    function ownAnswers\(form\) \{.*?^    \}$/ms', $script, $function));
	pg_assert_true(strpos($script, 'body.answers = answers;') !== false);

	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$run = $fields[0] . "\n" . $function[0] . "\n" . <<<'JS'
function f(name, type, value, label, more) {
    return Object.assign({ name: name, type: type, value: value, labels: label ? [{ textContent: label }] : [], getAttribute: function () { return null; },
        closest: function () { return null; } }, more || {});
}
function set(legend) { return { closest: function () { return { querySelector: function () { return { textContent: legend }; } }; }, checked: true }; }
var form = { elements: [
    f('name', 'text', 'Yuki', 'Name'), f('consent', 'checkbox', 'on', 'I agree', { checked: true }),
    f('animal', 'text', ' Rex ', " Animal's name\n *"), f('age', 'number', '', 'Age'),
    f('kind', 'select-one', 'c', 'Kind:', { options: [{ text: 'Dog', value: 'd' }, { text: 'Cat', value: 'c', selected: true }] }),
    f('pick', 'select-one', '', 'Pick', { options: [{ text: 'Choose', value: '', selected: true }] }),
    f('needs[]', 'checkbox', 'on', 'Muzzle', set('Needs')), f('needs[]', 'checkbox', 'on', 'Quiet room', set('Needs')),
    f('neutered', 'checkbox', 'on', 'Neutered', { checked: true }), f('chip', 'checkbox', 'on', 'Chipped', { checked: false }),
    f('sex', 'radio', 'Female', 'Female', set('Sex')),
    f('card', 'file', 'C:\\fakepath\\card.jpg', 'Vaccination card', { files: [{ name: 'card.jpg' }] }),
    f('token', 'hidden', 'x'), f('', 'submit', 'Book') ] };
process.stdout.write(JSON.stringify(ownAnswers(form)));
JS;
	$file = tempnam(sys_get_temp_dir(), 'pgvet') . '.js';
	file_put_contents($file, $run);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	pg_assert_same(array(
		array('label' => "Animal's name", 'value' => 'Rex'),
		array('label' => 'Kind', 'value' => 'Cat'),
		array('label' => 'Needs', 'value' => 'Muzzle, Quiet room'),
		array('label' => 'Neutered', 'value' => "\xE2\x9C\x93"),
		array('label' => 'Sex', 'value' => 'Female'),
		array('label' => 'Vaccination card', 'value' => 'card.jpg', 'file' => true),
	), json_decode(implode("\n", $out), true), implode("\n", $out));
}

function test_veterinary_missed_visit_frees_its_time()
{
	foreach (array('Europe/Amsterdam', 'Asia/Tokyo') as $zone) {
		$at = function ($time) use ($zone) {
			return (new DateTime('2026-12-28 ' . $time, new DateTimeZone($zone)))->getTimestamp();
		};
		$staff = array('hours' => array(1 => array(array('08:30', '12:30'))), 'exceptions' => array());
		$row = array('start_at' => $at('08:30'), 'end_at' => $at('10:30'), 'status' => 'confirmed', 'hold_until' => 0, 'buffer_before' => 0, 'buffer_after' => 15);
		$free = function ($status) use ($staff, $row, $at, $zone) {
			$starts = pg_booking_agenda_free_from_rows(array('length_minutes' => 20, 'buffer_before' => 0, 'buffer_after' => 0), $staff, '2026-12-28',
				array(array('status' => $status) + $row), array(), $at('08:50'), $zone);

			return $starts ? $starts[0] - $at('00:00') : null;
		};

		pg_assert_same(10 * 3600 + 50 * 60, $free('confirmed'), $zone . ': kept while the owner may still come');
		pg_assert_same(8 * 3600 + 50 * 60, $free('no_show'), $zone . ': the next owner takes it');
		pg_assert_same(10 * 3600 + 50 * 60, $free('done'), $zone . ': a visit that took place keeps its time');
	}

	pg_assert_same('missed', pg_booking_slot_holder(array('status' => 'no_show', 'hold_until' => 0), 1000));
}

function test_veterinary_account_shows_visits_booked_online()
{
	$tpl = include PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-veterinary.php';
	$tree = json_encode($tpl['widgets']['my_account']['tree']);

	pg_assert_true(strpos($tree, '"section":"bookings"') !== false);
	pg_assert_true(strpos($tree, 'has_bookings') !== false, 'only for an owner who has any');
}
