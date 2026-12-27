<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the place of a refused switch's sentence: a switch its save can
 * refuse, drawn in a flex row beside its label, names the element under the
 * row (data-pg-feedback-in, pgPutFeedback() of backend.src.js). Without it the
 * sentence stands between the switch and its own label.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function pg_refused_switch_test_dir()
{
	return dirname(__DIR__) . '/pinegrap/';
}

/**
 * The switches of a file standing in a bare row: no .switch wrapper and no
 * .form-field in the three lines before, no place of their own for a message.
 *
 * @param string $source
 * @return array each name as the source writes it, '' for none, and line
 */
function pg_refused_switch_test_bare($source)
{
	$lines = explode("\n", $source);
	$bare = array();

	foreach ($lines as $i => $line) {
		if (!preg_match('/<input\b.*?class="pg-switch"/', $line) || (strpos($line, 'data-pg-feedback-in=') !== false)) {
			continue;
		}

		$before = implode("\n", array_slice($lines, max(0, $i - 3), min(3, $i))) . "\n" . substr($line, 0, (int) strpos($line, 'pg-switch'));

		if (preg_match('/class="(?:[^"]*\s)?(?:switch|form-field)[\s"]/', $before)) {
			continue;
		}

		$bare[] = array('name' => preg_match('/ name="(.*?)"(?=[ \'>\/])/', $line, $m) ? $m[1] : '', 'line' => $i + 1);
	}

	return $bare;
}

/**
 * The field names a file refuses by name: mark_error('x', $refuse('x',
 * marks['x'] = and errors['x'] =.
 *
 * @param string $source
 * @return array
 */
function pg_refused_switch_test_marked($source)
{
	preg_match_all('/(?:mark_error|\$refuse)\(\'(\w+)\'|(?:marks\'?\]?|errors)\[\'(\w+)\'\]\s*=[^=]|(?:return array)\(\'(\w+)\' => \$refusal/', $source, $m);

	return array_filter(array_merge($m[1], $m[2], $m[3]));
}

// What the scan finds, on rows written here.
function test_refused_switch_place_scan()
{
	$bare = '<div class="d-flex align-items-center gap-3">' . "\n" . '<input type="checkbox" class="pg-switch" name="x_on" id="x_on">' . "\n" . '<label for="x_on">X</label></div>';

	pg_assert_same(array(array('name' => 'x_on', 'line' => 2)), pg_refused_switch_test_bare($bare), 'a bare row');
	pg_assert_same(array(), pg_refused_switch_test_bare(str_replace(' id="x_on"', ' id="x_on" data-pg-feedback-in="x_on_cell"', $bare)), 'it names a place');
	pg_assert_same(array(), pg_refused_switch_test_bare(str_replace('d-flex', 'form-field d-flex', $bare)), 'a .form-field has one');
	pg_assert_same(array('a', 'b', 'c', 'd', 'e'), array_values(pg_refused_switch_test_marked(
		'$liveform->mark_error(\'a\', $t); $refuse(\'b\', $t); $decision[\'marks\'][\'c\'] = $t; $errors[\'d\'] = $t; return array(\'e\' => $refusal(1));'
	)), 'the ways a field is refused by name');
}

// A field refused by its name somewhere, drawn as a switch in a bare row.
function test_refused_switch_place_named()
{
	$sources = array();
	$marked = array();

	foreach (array('*.php', 'includes/fn/*.php', 'includes/settings/*.php', 'includes/iys/*.php', 'includes/forms/*.php', 'includes/workspace/*.php', 'includes/erp/*.php') as $glob) {
		foreach (glob(pg_refused_switch_test_dir() . $glob) as $file) {
			$source = (string) file_get_contents($file);

			if (strpos($source, 'pg-switch') !== false) {
				$sources[substr($file, strlen(pg_refused_switch_test_dir()))] = $source;
			}

			$marked += array_flip(pg_refused_switch_test_marked($source));
		}
	}

	foreach (array('withdrawal_online', 'sms_enabled', 'whatsapp_enabled', 'iys_enabled', 'addr_enabled', 'object_storage_enabled', 'mailchimp_automation', 'ws_calls_background') as $name) {
		pg_assert_true(isset($marked[$name]), $name . ' is known as refused');
	}

	// Not a sentence of pgPutFeedback(): "status" is another form's field, and
	// the attribute's form never draws one beside its switch (its page prints
	// the refusal itself, under the help).
	$apart = array(
		'marketplace_settings.php status',
		'includes/forms/product_attribute_form.php several',
		'includes/forms/product_attribute_kind_cards.php several',
	);
	$found = array();

	foreach ($sources as $file => $source) {
		foreach (pg_refused_switch_test_bare($source) as $switch) {
			if (isset($marked[$switch['name']]) && !in_array($file . ' ' . $switch['name'], $apart, true)) {
				$found[] = $file . ':' . $switch['line'] . ' ' . $switch['name'];
			}
		}
	}

	pg_assert_same(array(), $found, 'a refusable switch names the element its sentence goes to (data-pg-feedback-in)');
}

// A helper draws switches of names it is given, so whether one of them can be
// refused is not seen in it. Those here are never refused; a new one names a
// place, or joins the list when no save refuses what it draws.
function test_refused_switch_place_helpers()
{
	$never = array(
		'includes/settings/appearance.php'          => 1,
		'includes/settings/contact.php'             => 1,
		'includes/settings/features.php'            => 1,
		'includes/settings/firewall.php'            => 1,
		'includes/settings/languages.php'           => 1,
		'includes/settings/security.php'            => 2,
		'includes/fn/ad_conversions.php'            => 1,
		'includes/fn/carrier_labels.php'            => 1,
		'includes/fn/customer_rhythm_report.php'    => 1,
		'includes/fn/delivery_problems.php'         => 1,
		'includes/fn/features_modules.php'          => 1,
		'includes/fn/maintenance_cron_list.php'     => 1,
		'includes/fn/payments.php'                  => 1,
		'includes/fn/privacy_centre.php'            => 1,
		'includes/fn/record_import_screen.php'      => 1,
		'includes/fn/seo_settings_open.php'         => 1,
	);
	$found = array();

	foreach (array('includes/settings/*.php', 'includes/fn/*.php', 'includes/iys/*.php') as $glob) {
		foreach (glob(pg_refused_switch_test_dir() . $glob) as $path) {
			$file = substr($path, strlen(pg_refused_switch_test_dir()));

			foreach (pg_refused_switch_test_bare((string) file_get_contents($path)) as $switch) {
				if (strpos($switch['name'], '$') !== false) {
					$found[$file] = ($found[$file] ?? 0) + 1;
				}
			}
		}
	}

	ksort($found);
	ksort($never);
	pg_assert_same($never, $found, 'a helper\'s switch in a bare row names the element its sentence goes to');
}

// The names of these are put together, so the scan does not know them; each is
// refused by its save.
function test_refused_switch_place_put_together()
{
	foreach (array(
		'includes/workspace/voice.php'       => 'id="ws_voice_enabled" data-pg-feedback-in="ws_voice_enabled_text"',
		'includes/fn/payments.php'           => 'data-pg-feedback-in="\' . h($switch) . \'_cell"',
		'includes/fn/carrier_labels.php'     => 'data-pg-feedback-in="\' . h($enabled_id) . \'_cell"',
		'includes/fn/sms_messages.php'       => 'data-pg-feedback-in="\' . h($name) . \'on_cell"',
		'includes/fn/whatsapp_messages.php'  => 'data-pg-feedback-in="\' . h($name) . \'on_cell"',
	) as $file => $attribute) {
		pg_assert_contains($attribute, (string) file_get_contents(pg_refused_switch_test_dir() . $file), $file);
	}
}

// The named element holds the whole row, so the sentence stands under it.
function test_refused_switch_place_holds_the_row()
{
	require_once(pg_refused_switch_test_dir() . 'includes/fn/commerce_settings_fold.php');
	require_once(pg_refused_switch_test_dir() . 'includes/fn/accounting_settings_fold.php');
	require_once(pg_refused_switch_test_dir() . 'includes/fn/maintenance_settings_open.php');

	$source = (string) file_get_contents(pg_refused_switch_test_dir() . 'includes/settings/bookings.php');
	pg_assert_same(1, preg_match('/^\$booking_switch = (function .*?^\});/ms', $source, $m), 'the bookings helper is found');
	$booking = eval('return ' . $m[1] . ';');

	$drawn = array(
		'bookings'       => $booking('x[1][alone]', 'x', 'Label', true, 'Help', 'form'),
		'bookings, bare' => $booking('x', 'x', 'Label', true),
		'commerce'       => pg_commerce_settings_switch('x', true, 'Label', 'Help'),
		'commerce group' => pg_commerce_settings_group_switch('x', true, 'Label'),
		'accounting'     => pg_accounting_settings_switch('x', true, 'Label', 'Help'),
		'maintenance'    => pg_maintenance_settings_switch('x', true, 'Label', 'Help'),
	);

	foreach ($drawn as $name => $html) {
		$doc = new DOMDocument();
		$doc->loadHTML('<body>' . $html . '</body>', LIBXML_NOERROR);
		$switch = $doc->getElementById('x');
		$cell = $doc->getElementById($switch->getAttribute('data-pg-feedback-in'));

		pg_assert_true($cell !== null, $name . ': the named element is there');

		if ($cell !== null) {
			pg_assert_true($cell->isSameNode($switch->parentNode->parentNode), $name . ': it holds the row of the switch and its label');
			pg_assert_same('label', $switch->nextSibling->nextSibling->nodeName, $name . ': the label stays beside the switch');
			pg_assert_same('div', $cell->nodeName, $name);
			pg_assert_false(strpos($cell->getAttribute('class'), 'd-flex') !== false, $name . ': and is no flex row itself');
		}
	}
}
