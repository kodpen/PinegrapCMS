<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the visitor journey as staff read it
 * (includes/fn/lead_journey_view.php): which journey rows stand for an act,
 * a visit's pages, the merge by time, the day groups, the first touch, the
 * sentences, a row's markup; and the pins: the contact screen's card, the
 * Workspace card's row, the general job's trim, the erase and export.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/lead_journey_view.php');

function test_lead_journey_view_row_kinds()
{
	pg_assert_same('newsletter', pg_lead_journey_row_kind(array('kind' => PG_LEAD_JOURNEY_TIE, 'detail' => 'newsletter')));
	pg_assert_same('campaign_click', pg_lead_journey_row_kind(array('kind' => PG_LEAD_JOURNEY_TIE, 'detail' => 'campaign_click')));
	pg_assert_same('download', pg_lead_journey_row_kind(array('kind' => PG_LEAD_JOURNEY_DOWNLOAD, 'detail' => 'price-list.pdf')));
	pg_assert_same(null, pg_lead_journey_row_kind(array('kind' => PG_LEAD_JOURNEY_TIE, 'detail' => 'form')), 'a form has its own row');
	pg_assert_same(null, pg_lead_journey_row_kind(array('kind' => PG_LEAD_JOURNEY_TIE, 'detail' => 'order')), 'so has an order');
	pg_assert_same(null, pg_lead_journey_row_kind(array('kind' => PG_LEAD_JOURNEY_TIE, 'detail' => 'sign_in')), 'a sign-in is no row');
	pg_assert_same(null, pg_lead_journey_row_kind(array('kind' => 9)), 'an unknown kind');

	foreach (pg_lead_journey_kinds() as $kind => $spec) {
		pg_assert_true(in_array($spec[2], array('', 'visits', 'forms', 'orders'), true), $kind . ' falls under a filter');
	}
}

function test_lead_journey_view_visit_pages()
{
	$pages = pg_lead_journey_visit_pages(json_encode(array(array('/', 40, 100), array('/pricing', 150, 140), array('', 5, 290), array('/contact', 0, 290))));

	pg_assert_same(3, $pages['count'], 'an empty page is left out');
	pg_assert_same(3, $pages['minutes'], '190 seconds round to 3 minutes');
	pg_assert_same(array('/pricing', 150), $pages['pages'][1]);
	pg_assert_same(array('detail', 30, 'product', 12), pg_lead_journey_visit_pages(array(array('detail', 30, 100, 'product', 12)))['pages'][0], 'the catalogue item stays on the page');
	pg_assert_same(0, pg_lead_journey_visit_pages(null)['count'], 'no pages');
	pg_assert_same(0, pg_lead_journey_visit_pages('broken')['count'], 'broken JSON');
}

function test_lead_journey_view_merge_newest_first()
{
	$rows = pg_lead_journey_merge(array(
		array('kind' => 'visit', 'id' => 1, 'at' => 100),
		array('kind' => 'order', 'id' => 7, 'at' => 300),
		array('kind' => 'form', 'id' => 3, 'at' => 300),
		array('kind' => 'visit', 'id' => 2, 'at' => 300),
		array('kind' => 'unknown', 'id' => 4, 'at' => 500),
		array('kind' => 'form', 'id' => 5, 'at' => 0),
	));

	pg_assert_same(array('visit:2', 'form:3', 'order:7', 'visit:1'), array_map(function ($row) {
		return $row['kind'] . ':' . $row['id'];
	}, $rows), 'by time, then the kinds\' order; unknown kinds and rows without a time left out');
}

function test_lead_journey_view_days_and_first_touch()
{
	$day = mktime(12, 0, 0, 11, 20, 2026);
	$days = pg_lead_journey_days(array(
		array('kind' => 'visit', 'at' => $day + 3600),
		array('kind' => 'form', 'at' => $day),
		array('kind' => 'visit', 'at' => $day - 86400),
	));

	pg_assert_same(2, count($days), 'a day a group');
	pg_assert_same('2026-11-20', $days[0]['day']);
	pg_assert_same(2, count($days[0]['rows']));
	pg_assert_same('2026-11-19', $days[1]['day']);

	$first = pg_lead_journey_first_touch(array(
		array('started_at' => 500, 'channel' => 'direct', 'campaign' => '', 'landing_page' => '/'),
		array('started_at' => 200, 'channel' => 'paid', 'campaign' => 'spring', 'landing_page' => '/offer'),
		array('started_at' => 0, 'channel' => 'email'),
	));

	pg_assert_same(array('channel' => 'paid', 'campaign' => 'spring', 'landing_page' => '/offer', 'at' => 200), $first, 'the earliest visit');
	pg_assert_same(null, pg_lead_journey_first_touch(array()), 'no visit');
}

function test_lead_journey_view_sentences()
{
	pg_assert_same('Visited 6 pages, 4 minutes', pg_lead_journey_sentence(array('kind' => 'visit', 'count' => 6, 'minutes' => 4)));
	pg_assert_same('Visited 1 page', pg_lead_journey_sentence(array('kind' => 'visit', 'count' => 1, 'minutes' => 0)));
	pg_assert_same('Sent the form Contact us', pg_lead_journey_sentence(array('kind' => 'form', 'name' => 'Contact us')));
	pg_assert_same('Subscribed to the newsletter', pg_lead_journey_sentence(array('kind' => 'newsletter')));
	pg_assert_same('Opened a campaign e-mail', pg_lead_journey_sentence(array('kind' => 'campaign_click', 'name' => '')));
	pg_assert_same('Placed order 1044', pg_lead_journey_sentence(array('kind' => 'order', 'name' => '1044')));
	pg_assert_same('Completed the course Pottery', pg_lead_journey_sentence(array('kind' => 'course', 'name' => 'Pottery', 'complete' => true)));
}

function test_lead_journey_view_row_markup()
{
	$row = array('kind' => 'visit', 'icon' => 'bi-globe2', 'tone' => 'blue', 'filter' => 'visits', 'text' => 'Visited 2 pages', 'time_text' => '10:00',
		'day' => '2026-11-20', 'day_text' => '20 Nov', 'url' => '', 'amount_text' => '', 'pages' => array(array('page' => '/<b>', 'time_text' => '40 s')));
	$html = pg_lead_journey_row_html($row, true);

	pg_assert_contains('pg-icon-tile pg-tone-blue', $html, 'an icon tile by kind');
	pg_assert_contains('data-lead-filter="visits"', $html, 'the filter it falls under');
	pg_assert_contains(' hidden>', $html, 'hidden until "Show earlier"');
	pg_assert_contains('/&lt;b&gt;', $html, 'a page is escaped');
	pg_assert_contains('data-lead-toggle', $html, 'a visit opens to its pages');
	pg_assert_false(strpos(pg_lead_journey_row_html(array('pages' => array()) + $row), 'data-lead-toggle') !== false, 'no pages, no toggle');
}

function test_lead_journey_view_pins()
{
	$contact = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_contact.php');
	$view = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/lead_journey_view.php');
	$card = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/customer.php');
	$job = (string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php');

	pg_assert_contains('pg_lead_journey_contact_card($id, $user, $contact_accounts)', $contact, 'the card on the contact screen');
	pg_assert_contains('pg_lead_journey_contact_is_staff($contact_id)', $view, 'a contact with panel work shows no journey');
	pg_assert_contains("lang('All')", $view, 'the filter segments');
	pg_assert_contains("lang('Show earlier')", $view);
	pg_assert_contains('No visits are tied to this contact', $view, 'one grey line without visits');
	pg_assert_false(strpos($view, 'pg-button-fill') !== false, 'no filled button: the screen\'s Save stays the one');
	pg_assert_contains("\$card['journey'] = ", $card, 'the folded row on the Workspace card');
	pg_assert_contains('ws_customer_contacts_open($viewer', $card, 'only for a contact the reader may open');
	pg_assert_contains('pg_lead_trim_run(time())', $job, 'the general job trims the keep period');

	$holders = pg_contact_holders();
	$erase = pg_privacy_erase_tables();

	foreach (array('lead_browsers', 'lead_visits', 'contact_journey', 'contact_scores') as $table) {
		pg_assert_same('find', $holders[$table]['erase'], $table . ' is erased with the person');
		pg_assert_same('delete', $erase[$table]['action'], $table . ' rows are deleted');
		pg_assert_true(isset(pg_privacy_inventory()[$table]), $table . ' is in the inventory');
	}

	foreach (array('journey_visits', 'journey', 'interest_score') as $section) {
		pg_assert_true(array_key_exists($section, pg_privacy_export_sections()), $section . ' is exported');
	}
}

// The channel's name outside the Visitors screen: the contact screen, the
// Workspace card, the Lead sources report and its API route draw it. Run in
// a fresh PHP, as other tests define the Visitors screen's gate; null when
// PHP cannot be started again.
function lead_journey_view_channel_label_run()
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgleadch');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, "<?php\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. "define('SOFTWARE_LANGUAGE', 'en');\n"
		. "require \$pg_dir . '/functions.php';\n"
		. "require_once \$pg_dir . '/includes/fn/lead_journey_view.php';\n"
		. "echo json_encode(array('label' => pg_lead_journey_channel_label('organic'), 'unknown' => pg_lead_journey_channel_label('fax')));\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	return array('code' => $code, 'out' => implode("\n", $lines));
}

function test_lead_journey_view_channel_label_outside_the_visitors_screen()
{
	$run = lead_journey_view_channel_label_run();

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again');
		return;
	}

	pg_assert_same('{"label":"Organic search","unknown":"fax"}', $run['out'], 'the label is drawn and the page goes on (exit ' . $run['code'] . ')');
}

// The Journey card's filter has four labels, wider than a phone: it wraps
// inside its frame instead of pushing the contact screen sideways.
function test_lead_journey_view_filter_wraps_on_a_phone()
{
	$html = pg_lead_journey_filters_html();

	pg_assert_contains('<span class="pg-seg pg-seg-wrap mb-3" role="group"', $html, 'the long labels wrap');
	pg_assert_contains('aria-pressed="true" data-lead-filter-button=""', $html, 'All is chosen first');
	pg_assert_contains('data-lead-filter-button="orders"', $html, 'Orders is offered');
}

// pg_lead_journey_read() of a contact with $visits tied visits, a minute
// apart, the first from a campaign and the later ones direct, and two courses
// finished after a lesson of each. Run in a fresh PHP with the database
// answered from arrays; null when PHP cannot be started again.
function lead_journey_view_read_run($visits)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgleadrd');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require_once(PG_FUNCTIONS_DIR . '/../tests/helpers/contact_since_none.php');
define('PG_COURSE_KIND_DONE', 1);
define('PG_COURSE_KIND_COMPLETE', 3);

$GLOBALS['asked'] = 0;

function pg_course_ready() { return true; }
function db_values($sql) { return array('5'); }

function visit_row($n)
{
	return array('id' => (string) $n, 'started_at' => (string) (1000000 + $n * 60), 'channel' => ($n === 1) ? 'paid' : 'direct',
		'campaign' => ($n === 1) ? 'spring' : '', 'landing_page' => ($n === 1) ? '/offer' : '/', 'pages' => '[]');
}

function db_item($sql)
{
	if ((strpos($sql, 'FROM lead_visits') === false) || (strpos($sql, "contact_id = '8'") === false) || (strpos($sql, 'ORDER BY started_at, id LIMIT 1') === false)) {
		throw new Exception('unexpected db_item: ' . $sql);
	}

	$GLOBALS['asked']++;

	return visit_row(1);
}

function db_items($sql)
{
	if (strpos($sql, 'FROM lead_visits') !== false) {
		$rows = array();

		for ($n = $GLOBALS['visits']; ($n > 0) && (count($rows) < 200); $n--) {
			$rows[] = visit_row($n);
		}

		return $rows;
	}

	if (strpos($sql, 'FROM course_progress') !== false) {
		return array(
			array('course_id' => '12', 'lesson_id' => '0', 'kind' => '3', 'created_at' => '2000400', 'name' => 'Glazing'),
			array('course_id' => '12', 'lesson_id' => '41', 'kind' => '1', 'created_at' => '2000300', 'name' => 'Glazing'),
			array('course_id' => '11', 'lesson_id' => '0', 'kind' => '3', 'created_at' => '2000200', 'name' => 'Pottery'),
			array('course_id' => '11', 'lesson_id' => '40', 'kind' => '1', 'created_at' => '2000100', 'name' => 'Pottery'),
		);
	}

	return array();
}

require $pg_dir . '/includes/fn/lead_journey_view.php';

$journey = pg_lead_journey_read(8, array('orders' => false, 'forms' => false));
$courses = array();
$count = 0;

foreach ($journey['rows'] as $row) {
	if ($row['kind'] === 'course') {
		$courses[] = array($row['course_id'] ?? null, $row['id'], $row['name'], $row['complete']);
	} else {
		$count++;
	}
}

echo json_encode(array('first' => $journey['first'], 'visits' => $count, 'courses' => $courses, 'asked' => $GLOBALS['asked']));
PHP;

	file_put_contents($file, "<?php\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$GLOBALS[\'visits\'] = ' . (int) $visits . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	return (($code === 0) && is_array($result)) ? $result : array('error' => implode("\n", $lines));
}

// The visits are read newest first, 200 at most: the first one is asked for
// by itself when it may be past them.
function test_lead_journey_view_first_touch_past_the_read_limit()
{
	$first = array('channel' => 'paid', 'campaign' => 'spring', 'landing_page' => '/offer', 'at' => 1000060);

	foreach (array(3 => 0, 200 => 1, 260 => 1) as $visits => $asked) {
		$run = lead_journey_view_read_run($visits);

		if ($run === null) {
			pg_assert_true(true, 'PHP cannot be started again');
			return;
		}

		pg_assert_false(isset($run['error']), $run['error'] ?? '');
		pg_assert_same($first, $run['first'] ?? null, $visits . ' visits: the campaign visit is the first');
		pg_assert_same(min(200, $visits), $run['visits'] ?? null, $visits . ' visits: the rows are still the newest 200');
		pg_assert_same($asked, $run['asked'] ?? null, $visits . ' visits: a second query only when the read is full');
	}
}

// Of two visits at the same second the lower id is the first, as the Lead
// sources report picks it (pg_lead_touch_pick()).
function test_lead_journey_view_first_touch_same_second()
{
	$first = pg_lead_journey_first_touch(array(
		array('id' => 9, 'started_at' => 200, 'channel' => 'direct'),
		array('id' => 4, 'started_at' => 200, 'channel' => 'paid'),
	));

	pg_assert_same('paid', $first['channel']);
}

// A completion row holds no lesson, so the course's own id tells two
// finished courses apart.
function test_lead_journey_view_course_rows_name_their_course()
{
	$run = lead_journey_view_read_run(1);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again');
		return;
	}

	pg_assert_same(array(
		array(12, 0, 'Glazing', true),
		array(12, 41, 'Glazing', false),
		array(11, 0, 'Pottery', true),
		array(11, 40, 'Pottery', false),
	), $run['courses'] ?? $run);
}
