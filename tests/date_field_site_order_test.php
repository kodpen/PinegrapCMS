<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a date field reads and writes in the site's own order on every
 * screen: the tag of assets/js/pg_datetime.js carries the order, so a screen
 * that prints no get_date_picker_format() has it too. Node draws the fields
 * with the settings PHP prints, on a page without the picker's options.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/pg_fields_test.php');

// The settings on the tag of pg_datetime.js in $html, decoded; null without
// that tag or its settings.
function date_field_site_order_test_tag($html)
{
	if (!preg_match('#<script src="[^"]*/assets/js/pg_datetime\.js[^"]*"[^>]*\bdata-pg-calendar="([^"]*)"#', $html, $m)) {
		return null;
	}

	return json_decode(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'), true);
}

function test_date_field_site_order_settings_name_the_order()
{
	$month = pg_calendar_settings('twelve_hours', 'month_day');
	$day = pg_calendar_settings('twelve_hours', 'day_month');

	pg_assert_same('month_day', $month['dateOrder'] ?? null, 'month first');
	pg_assert_same('day_month', $day['dateOrder'] ?? null, 'day first');
	pg_assert_same(true, is_int($month['firstDay'] ?? null), 'the day the week starts on');
}

function test_date_field_site_order_is_on_every_tag_of_the_control()
{
	$site = (defined('DATE_FORMAT') && DATE_FORMAT != 'month_day') ? 'day_month' : 'month_day';

	foreach (array('the panel and the Workspace' => pg_fields_script_tags(), 'a site page' => pg_site_datetime_scripts(false)) as $where => $html) {
		$settings = date_field_site_order_test_tag($html);

		pg_assert_same(false, strpos($html, 'datetimepicker_options') !== false, $where . ': the tags alone');
		pg_assert_same($site, $settings['dateOrder'] ?? null, $where . ': the tag names the order the server reads');
	}

	// No screen loads the control with a tag of its own, which could forget
	// the order: these two functions are the only places that print it.
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		if ($file->getExtension() !== 'php') {
			continue;
		}

		$count = preg_match_all('#<script[^>\n]*assets/js/pg_datetime\.#', (string) file_get_contents($file->getPathname()));

		if ($count) {
			$found[str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1))] = $count;
		}
	}

	ksort($found);
	pg_assert_same(array('includes/fn/core.php' => 1, 'includes/fn/site_datetime.php' => 1), $found, 'the control is printed by pg_fields_script_tags() and pg_site_datetime_scripts() alone');
}

// Each field typed, picked, pasted and cleared on a page whose only word on
// the order is the tag: 'month' and 'day' => results; null without Node,
// array('error' => output) when the script fails.
function date_field_site_order_test_run()
{
	static $result = false;

	if ($result !== false) {
		return $result;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	$harness = pg_fields_test_harness();
	$cut = strrpos($harness, "\ntry {");

	if ($code !== 0) {
		return $result = null;
	}

	if ($cut === false) {
		return $result = array('error' => 'harness of tests/pg_fields_test.php has no run block');
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgorder');

	if ($file === false) {
		return $result = null;
	}

	file_put_contents($file, 'var PG_FIELDS_SOURCE = require("fs").readFileSync(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_fields.js') . ', "utf8");' . "\n"
		. 'var PG_DATETIME_SOURCE = require("fs").readFileSync(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_datetime.js') . ', "utf8");' . "\n"
		. 'var MONTH = ' . json_encode(pg_calendar_settings('twelve_hours', 'month_day')) . ";\n"
		. 'var DAY = ' . json_encode(pg_calendar_settings('twelve_hours', 'day_month')) . ";\n"
		. substr($harness, 0, $cut) . "\n"
		. date_field_site_order_test_scenarios());

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$text = implode("\n", $out);
	$json = json_decode($text, true);

	return $result = ($code === 0 && is_array($json)) ? $json : array('error' => $text);
}

function date_field_site_order_test_scenarios()
{
	return <<<'JS'
// A site-text field ('text') and a native one ('iso') on one page.
function page(settings, extra) {
    var o = { label: 'Kaldır', calendar: settings, fields: [
        ['input', { id: 'text', 'data-pg-date': '', value: '' }],
        ['input', { id: 'iso', type: 'date', 'data-pg-date': '', value: '' }],
        ['input', { id: 'start', 'data-pg-datetime': '', value: '' }],
        ['input', { id: 'held', type: 'date', 'data-pg-date': '', value: '2026-12-01' }]
    ] };
    for (var k in (extra || {})) { o[k] = extra[k]; }
    var p = load(o);
    p.win.pgFields.init();
    p.q = function (id) { return p.doc.querySelector('#' + id); };
    return p;
}
// What a person puts in a box: typed, or pasted over what stood there; both
// reach the control as the box's text and one change.
function put(box, text) { box.value = text; box.dispatchEvent({ type: 'change', bubbles: true }); }
function walk(settings, extra) {
    var p = page(settings, extra), out = { order: p.win.pgDatePicker.order(), typed: {}, posted: {} };
    var text = p.q('text'), iso = p.q('iso'), box = iso.nextSibling, start = p.q('start');
    ['12/01/2026', '3/4/2027', '31/12/2026', '12/31/2026', ' 12.01.2026 '].forEach(function (t) {
        put(text, t);
        out.typed[t] = [text.value, p.win.pgDatePicker.get(text)];
        put(box, t);
        out.posted[t] = iso.value;
    });
    put(box, '3/4/2027');
    put(box, '');
    put(text, '');
    out.cleared = [iso.value, text.value, p.win.pgDatePicker.get(text)];
    ['2026-12-01', '2027-03-04', '2026-12-31'].forEach(function (d) {
        text.instance.pick(d);
        box.instance.pick(d);
        out['pick_' + d] = [text.value, box.value, iso.value];
    });
    put(start.nextSibling, '12/01/2026 5:00 PM');
    out.datetime = [start.value, p.win.pgDateTimeField.get(start)];
    out.held = p.q('held').nextSibling.value;
    out.week = text.instance.opts.firstWeekday;
    // A field a script adds later, in a drawer.
    var drawer = p.doc.create('div', { 'class': 'drawer' });
    var late = drawer.appendChild(p.doc.create('input', { id: 'late', type: 'date', 'data-pg-date': '', value: '2026-12-01' }));
    p.win.pgFields.init(late);
    out.late = [late.nextSibling.value];
    put(late.nextSibling, '3/4/2027');
    out.late.push(late.value);
    return out;
}
try {
    var saturday = JSON.parse(JSON.stringify(DAY)); saturday.firstDay = 6;
    var head = load({ label: 'Kaldır' });
    head.win.pgSiteDates = { dateFormat: 'm/d/yy' };
    console.log(JSON.stringify({
        month: walk(MONTH),
        day: walk(DAY),
        // The page's own options of another order do not turn the date the
        // server reads in the site's order.
        month_over: walk(MONTH, { format: 'd/m/yy' }).order,
        saturday: walk(saturday).week,
        head: head.win.pgDatePicker.order()
    }));
} catch (e) { console.log(String(e && e.stack || e)); process.exit(1); }
JS;
}

function date_field_site_order_test_result()
{
	$r = date_field_site_order_test_run();

	if (is_array($r) && isset($r['error'])) {
		pg_assert_same('', $r['error'], 'the date fields under Node');
	}

	return (is_array($r) && !isset($r['error'])) ? $r : null;
}

function test_date_field_site_order_month_first_without_the_picker_options()
{
	$r = date_field_site_order_test_result();

	if (!$r) {
		return;
	}

	$m = $r['month'];
	pg_assert_same('month_day', $m['order'], 'the tag alone gives the order');
	pg_assert_same('2026-12-01', $m['posted']['12/01/2026'], '12/01 is 1 December');
	pg_assert_same('2027-03-04', $m['posted']['3/4/2027'], '3/4 is 4 March');
	pg_assert_same('', $m['posted']['31/12/2026'], '31/12 is no date: nothing is posted, never a turned one');
	pg_assert_same('2026-12-31', $m['posted']['12/31/2026'], '12/31 is 31 December');
	pg_assert_same('2026-12-01', $m['posted'][' 12.01.2026 '], 'pasted with spaces and dots');
	pg_assert_same(array('12/01/2026', '2026-12-01'), $m['typed']['12/01/2026'], 'a text field keeps what was typed, read as the server reads it');
	pg_assert_same(array('31/12/2026', ''), $m['typed']['31/12/2026'], 'a text field leaves it for the server to refuse');
	pg_assert_same(array('', '', ''), $m['cleared'], 'cleared');
	pg_assert_same(array('12/1/2026', '12/1/2026', '2026-12-01'), $m['pick_2026-12-01'], '1 December picked');
	pg_assert_same(array('3/4/2027', '3/4/2027', '2027-03-04'), $m['pick_2027-03-04'], '4 March picked');
	pg_assert_same(array('12/31/2026', '12/31/2026', '2026-12-31'), $m['pick_2026-12-31'], '31 December picked');
	pg_assert_same(array('12/1/2026 5:00 PM', '2026-12-01 17:00'), $m['datetime'], 'a date and time');
	pg_assert_same('12/1/2026', $m['held'], 'a stored date is shown month first');
	pg_assert_same(array('12/1/2026', '2027-03-04'), $m['late'], 'a field drawn later in a drawer');
	pg_assert_same('month_day', $r['month_over'], 'the site\'s order wins over the page\'s options');
	pg_assert_same('month_day', $r['head'], 'without a tag, the order of the panel\'s head');
}

function test_date_field_site_order_day_first_without_the_picker_options()
{
	$r = date_field_site_order_test_result();

	if (!$r) {
		return;
	}

	$d = $r['day'];
	pg_assert_same('day_month', $d['order'], 'the tag alone gives the order');
	pg_assert_same('2026-01-12', $d['posted']['12/01/2026'], '12/01 is 12 January');
	pg_assert_same('2027-04-03', $d['posted']['3/4/2027'], '3/4 is 3 April');
	pg_assert_same('2026-12-31', $d['posted']['31/12/2026'], '31/12 is 31 December');
	pg_assert_same('', $d['posted']['12/31/2026'], '12/31 is no date');
	pg_assert_same(array('', '', ''), $d['cleared'], 'cleared');
	pg_assert_same(array('1/12/2026', '1/12/2026', '2026-12-01'), $d['pick_2026-12-01'], '1 December picked');
	pg_assert_same(array('31/12/2026', '31/12/2026', '2026-12-31'), $d['pick_2026-12-31'], '31 December picked');
	pg_assert_same(array('12/1/2026 5:00 PM', '2026-01-12 17:00'), $d['datetime'], 'a date and time');
	pg_assert_same('1/12/2026', $d['held'], 'a stored date is shown day first');
	pg_assert_same(array('1/12/2026', '2027-04-03'), $d['late'], 'a field drawn later in a drawer');
	pg_assert_same(6, $r['saturday'], 'the week starts on the day the tag names');
}
