<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults of the one date-and-time control on site pages found by
 * a bug hunt (pg_fields.js, pg_datetime_site.css, the booking widget, the
 * first day of the week): Node scenarios on the fakes of
 * tests/pg_fields_test.php, and the server's parts.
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

// The scenarios' JSON; null without Node or the shared harness,
// array('error' => output) when the script fails.
function site_datetime_hunt_test_run()
{
	static $result = false;

	if ($result !== false) {
		return $result;
	}

	if (!function_exists('exec') || !function_exists('pg_fields_test_harness')) {
		return $result = null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return $result = null;
	}

	// The harness without its own run at the end: its fakes and load().
	$harness = pg_fields_test_harness();
	$cut = strrpos($harness, "\ntry {");

	if ($cut === false) {
		return $result = array('error' => 'harness of tests/pg_fields_test.php has no run block');
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgsitedt');

	if ($file === false) {
		return $result = null;
	}

	$script = 'var PG_FIELDS_SOURCE = require("fs").readFileSync(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_fields.js') . ', "utf8");' . "\n"
		. 'var PG_DATETIME_SOURCE = require("fs").readFileSync(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_datetime.js') . ', "utf8");' . "\n"
		. substr($harness, 0, $cut) . "\n"
		. site_datetime_hunt_test_scenarios();
	file_put_contents($file, $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$text = implode("\n", $out);
	$json = json_decode($text, true);

	if ($code !== 0 || !is_array($json)) {
		return $result = array('error' => $text);
	}

	return $result = $json;
}

function site_datetime_hunt_test_scenarios()
{
	return <<<'JS'
function scenarios() {
    var out = {};

    // A required native date on a site page, drawn after the page set up a
    // MutationObserver: the box carries the store's marks and its focus.
    var s = load({ noBootstrap: true, calendar: { site: true }, format: 'd/m/yy' });
    var observers = [];
    s.win.MutationObserver = function (fn) { this.fn = fn; observers.push(this); };
    s.win.MutationObserver.prototype.observe = function (node, o) { this.node = node; this.filter = o.attributeFilter; };
    s.win.MutationObserver.prototype.disconnect = function () { this.node = null; };
    var form = s.doc.create('form', {});
    var el = s.doc.create('input', { id: 'rd', type: 'date', name: 'day', required: '', 'class': 'form-control' });
    el.required = true;
    form.appendChild(el);
    s.win.pgFields.init(el);
    var box = el.nextSibling;
    var marks = function () { return [box.getAttribute('aria-required'), box.getAttribute('aria-invalid'), box.getAttribute('aria-describedby'), box.classList.contains('is-invalid')]; };
    out.required = marks();
    // A form's check refuses it: marks on the store, then its focus.
    el.setAttribute('aria-invalid', 'true');
    el.setAttribute('aria-describedby', 'rd-feedback');
    el.classList.add('is-invalid');
    observers.forEach(function (o) { if (o.node === el) { o.fn([]); } });
    out.refused = marks();
    el.dispatchEvent({ type: 'focus' });
    out.focus = s.doc.activeElement === box;
    // Put right: the marks go.
    el.removeAttribute('aria-invalid');
    el.removeAttribute('aria-describedby');
    el.classList.remove('is-invalid');
    observers.forEach(function (o) { if (o.node === el) { o.fn([]); } });
    out.right = marks();
    // The browser's own refusal fires invalid on the store.
    el.setAttribute('aria-invalid', 'true');
    el.dispatchEvent({ type: 'invalid' });
    out.invalid = box.getAttribute('aria-invalid');
    s.win.pgFields.destroy(el);
    out.destroyed = observers.filter(function (o) { return o.node === el; }).length;
    return out;
}
console.log(JSON.stringify(scenarios()));
JS;
}

function site_datetime_hunt_test_result()
{
	$r = site_datetime_hunt_test_run();

	if (is_array($r) && isset($r['error'])) {
		pg_assert_same('', $r['error'], 'the scenarios run under Node');
	}

	return (is_array($r) && !isset($r['error'])) ? $r : null;
}

// A required date, date-and-time or time field keeps its posted input
// hidden behind the box people type in: the browser's refusal and a
// designed form's check put focus and their marks on the hidden input, so a
// keyboard user typed blind and the box showed Bootstrap's green "valid"
// look over an empty required date.
function test_site_datetime_box_carries_the_stores_marks()
{
	$r = site_datetime_hunt_test_result();
	if (!$r) {
		return;
	}

	pg_assert_same(array('true', null, null, false), $r['required'], 'a required store makes the box aria-required');
	pg_assert_same(array('true', 'true', 'rd-feedback', true), $r['refused'], 'a refusal written on the store is on the box');
	pg_assert_true($r['focus'], 'focus the store gets goes on to the box');
	pg_assert_same(array('true', null, null, false), $r['right'], 'put right, the marks go from the box');
	pg_assert_same('true', $r['invalid'], 'the browser\'s invalid event brings the marks over');
	pg_assert_same(0, $r['destroyed'], 'destroy stops watching the store');
}

// Bootstrap 5 draws a form's checks on the refused control: the box itself
// has no rule, so it is drawn as refused when its store is.
function test_site_datetime_box_drawn_refused_with_its_store()
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/pg_datetime_site.css');

	pg_assert_contains('.was-validated .pg-field-native:invalid + .form-control', $css, 'a refused store in a checked form draws its box refused');
	pg_assert_contains('.was-validated .pg-field-native + .form-control.is-invalid', $css, 'is-invalid on the box beats the checked form\'s valid look');
}

// A designed form's check writes its text after the refused control; for a
// hidden store that is between the store and its box, above the field.
function test_site_datetime_designed_form_text_after_the_box()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');

	pg_assert_contains('if(n&&c.classList.contains("pg-field-native")){c=n;n=c.nextElementSibling;}', $source, 'the text goes after the box of a hidden store');
}

// A site language outside the shipped list (a front-end page in French,
// Spanish, Brazilian Portuguese, Arabic) started every calendar on Sunday.
function test_site_datetime_first_day_of_other_languages()
{
	$cases = array(
		'fr' => 1, 'es' => 1, 'it' => 1, 'nl' => 1, 'ru' => 1, 'en-GB' => 1, 'fr-CA' => 0, 'pt' => 0, 'pt-BR' => 0,
		'pt_PT' => 0, 'ja' => 0, 'he' => 0, 'ar' => 6, 'ar-MA' => 1, 'fa' => 6, 'tr' => 1, 'de' => 1, 'en' => 0, '' => 0,
	);

	foreach ($cases as $code => $day) {
		pg_assert_same($day, pg_software_language_first_day($code), 'first day of ' . $code);
	}

	// The picker options write any day but Sunday, Saturday included.
	$core = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/core.php');
	pg_assert_same(2, substr_count($core, "\$output_first_day = \$first_day ? 'firstDay: ' . (int) \$first_day . ',' : '';"), 'both picker option printers write the day');
}

// The booking widget's month started on Monday in Turkish only: a German
// page (Monday) or an Arabic one (Saturday) showed a Sunday week. It now
// takes the page's picker options (get_date_picker_format()), as the date
// fields do.
function test_site_datetime_booking_week_start()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_booking.js');
	$fn = function_exists('booking_widget_test_js_fn') ? booking_widget_test_js_fn($js, 'firstWeekday') : '';

	if (!pg_assert_true($fn !== '', 'pg_booking.js has firstWeekday()')) {
		return;
	}

	pg_assert_contains('firstWeekday: firstWeekday(self.lang),', $js, 'the month asks for it');

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgbookweek');
	file_put_contents($file, 'var window = {};' . "\n" . $fn . "\n"
		. 'var r = [firstWeekday("en"), firstWeekday("tr")];' . "\n"
		. 'window.datetimepicker_options = { dateFormat: "d/m/yy", firstDay: 1 }; r.push(firstWeekday("de"));' . "\n"
		. 'window.datetimepicker_options = { dateFormat: "d/m/yy", firstDay: 6 }; r.push(firstWeekday("ar"));' . "\n"
		. 'window.datetimepicker_options = { dateFormat: "d/m/yy" }; r.push(firstWeekday("en"));' . "\n"
		. 'console.log(JSON.stringify(r));' . "\n");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	pg_assert_same(array(0, 1, 1, 6, 0), json_decode(implode("\n", $out), true), 'the picker options\' day; without options Turkish alone is Monday');
}

// The posted field keeps the page's .form-control class, whose 100 % width
// comes later in the page and made a phone scroll sideways.
function test_site_datetime_hidden_store_keeps_its_one_pixel()
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/pg_datetime_site.css');

	pg_assert_contains(".pg-field-native.pg-field-native {\n  position: absolute;\n  width: 1px;", $css, 'the rule beats .form-control');
}
