<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the satisfaction survey results' pure parts
 * (includes/fn/feedback_report.php): the months and their bounds, the
 * survey choice, the grouping's SQL, the fold of counted cells into rows,
 * the staff rule under 5 answers, the frequent words, the band filter and
 * the workbook rows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/feedback_report.php';

function test_feedback_report_months_and_bounds()
{
	$now = mktime(12, 0, 0, 3, 15, 2026);

	pg_assert_same('2026-03', pg_feedback_report_month('', $now), 'no month is this month');
	pg_assert_same('2025-11', pg_feedback_report_month('2025-11', $now), 'a month is kept');
	pg_assert_same('2026-03', pg_feedback_report_month('2025-13', $now), 'month 13 is refused');
	pg_assert_same('2026-03', pg_feedback_report_month('2026-04', $now), 'a month ahead is refused');
	pg_assert_same('2026-03', pg_feedback_report_month(array('x'), $now), 'an array is refused');

	pg_assert_same('2025-12', pg_feedback_report_month_step('2026-01', -1), 'back over the year');
	pg_assert_same('2027-01', pg_feedback_report_month_step('2026-12', 1), 'on over the year');

	pg_assert_same(array('2026-03'), pg_feedback_report_months('2026-03', false), 'one month');
	$year = pg_feedback_report_months('2026-03', true);
	pg_assert_same(12, count($year), 'twelve months');
	pg_assert_same('2025-04', $year[0], 'the oldest first');
	pg_assert_same('2026-03', $year[11], 'the chosen one last');

	pg_assert_same(array(mktime(0, 0, 0, 3, 1, 2026), mktime(0, 0, 0, 4, 1, 2026)), pg_feedback_report_bounds(array('2026-03')), 'a month runs to the next one');
	pg_assert_same(array(mktime(0, 0, 0, 4, 1, 2025), mktime(0, 0, 0, 4, 1, 2026)), pg_feedback_report_bounds($year), 'a year from its first month');
}

function test_feedback_report_scope()
{
	$surveys = array(4 => PG_FEEDBACK_CSAT, 7 => PG_FEEDBACK_NPS);

	pg_assert_same(array('kind' => PG_FEEDBACK_CSAT, 'survey' => 4, 'value' => '4'), pg_feedback_report_scope('4', $surveys, PG_FEEDBACK_NPS), 'a survey brings its kind');
	pg_assert_same(array('kind' => PG_FEEDBACK_EFFORT, 'survey' => 0, 'value' => 'k3'), pg_feedback_report_scope('k3', $surveys, PG_FEEDBACK_NPS), 'all surveys of a kind');
	pg_assert_same(array('kind' => PG_FEEDBACK_NPS, 'survey' => 0, 'value' => 'k1'), pg_feedback_report_scope('9', $surveys, PG_FEEDBACK_NPS), 'an unknown survey is the default kind');
	pg_assert_same(array('kind' => PG_FEEDBACK_CSAT, 'survey' => 0, 'value' => 'k2'), pg_feedback_report_scope('k9', $surveys, PG_FEEDBACK_CSAT), 'an unknown kind is the default kind');
}

function test_feedback_report_groupings()
{
	pg_assert_true(isset(pg_feedback_report_groupings(true)['staff']), 'a manager groups by staff member');
	pg_assert_false(isset(pg_feedback_report_groupings(false)['staff']), 'below manager there is no staff grouping');
	pg_assert_same(array('touchpoint', 'service', 'staff', 'course', 'event', 'form', 'month'), array_keys(pg_feedback_report_groupings(true)), 'the order of the choice');
}

function test_feedback_report_group_sql()
{
	$service = pg_feedback_report_group_sql('service', array('2026-03'));
	pg_assert_same('r.subject_id', $service['key'], 'a service is the subject');
	pg_assert_same(" AND r.record_type = 'booking'", $service['where'], 'of bookings only');

	$staff = pg_feedback_report_group_sql('staff', array('2026-03'));
	pg_assert_same(' AND r.staff_user_id <> 0', $staff['where'], 'answers with a staff member only');

	$touchpoint = pg_feedback_report_group_sql('touchpoint', array('2026-03'));
	pg_assert_same('s.touchpoint', $touchpoint['key'], 'what it follows is the survey\'s');

	$month = pg_feedback_report_group_sql('month', array('2026-02', '2026-03'));
	pg_assert_same("CASE WHEN r.sent_at < " . mktime(0, 0, 0, 3, 1, 2026) . " THEN '2026-02' ELSE '2026-03' END", $month['key'], 'months by the send time');
	pg_assert_same('', $month['where'], 'every answer has a month');
}

function test_feedback_report_fold()
{
	// key, score, answered, count
	$cells = array(
		array('k' => '1', 's' => '10', 'a' => '1', 'n' => '3'),
		array('k' => '1', 's' => '3', 'a' => '1', 'n' => '1'),
		array('k' => '1', 's' => '0', 'a' => '0', 'n' => '4'),
		array('k' => '2', 's' => '8', 'a' => '1', 'n' => '2'),
	);
	$fold = pg_feedback_report_fold(PG_FEEDBACK_NPS, $cells);

	pg_assert_same(8, $fold['rows']['1']['sent'], 'answered and not answered are sent');
	pg_assert_same(4, $fold['rows']['1']['answered'], 'four answers');
	pg_assert_same(50, $fold['rows']['1']['rate'], 'half answered');
	pg_assert_same(50, $fold['rows']['1']['sum']['score'], 'three promoters and a detractor of four');
	pg_assert_same(0, $fold['rows']['2']['sum']['score'], 'two passives');
	pg_assert_same(10, $fold['total']['sent'], 'the total sends');
	pg_assert_same(6, $fold['total']['answered'], 'the total answers');
	pg_assert_same(1, $fold['total']['low'], 'one low answer');
	pg_assert_same(33, $fold['total']['sum']['score'], 'the total NPS');

	$empty = pg_feedback_report_fold(PG_FEEDBACK_CSAT, array());
	pg_assert_same(array(), $empty['rows'], 'no cells, no rows');
	pg_assert_same(null, $empty['total']['rate'], 'nothing sent has no rate');
	pg_assert_same('', pg_feedback_report_score_text(PG_FEEDBACK_CSAT, $empty['total']['sum']), 'no answers, no score');
}

function test_feedback_report_score_is_a_number_in_the_workbook()
{
	$nps = pg_feedback_report_score_number(PG_FEEDBACK_NPS, pg_feedback_sum(PG_FEEDBACK_NPS, array(10, 10, 10, 3)));
	$csat = pg_feedback_report_score_number(PG_FEEDBACK_CSAT, pg_feedback_sum(PG_FEEDBACK_CSAT, array(4, 5, 5, 3)));
	pg_assert_same(50, $nps);
	pg_assert_same(4.3, $csat, 'as on the screen, one decimal');
	pg_assert_same(null, pg_feedback_report_score_number(PG_FEEDBACK_NPS, pg_feedback_sum(PG_FEEDBACK_NPS, array())), 'no answers, no cell');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/messages_survey_results.php');
	$export = substr($source, (int) strpos($source, "=== 'xlsx'"), 1800);
	pg_assert_same(2, substr_count($export, 'pg_feedback_report_score_number('), 'the rows and the Total');
	pg_assert_false(strpos($export, 'pg_feedback_report_score_text('), 'a text is no number in a sheet');
}

function test_feedback_report_score_text()
{
	pg_assert_same('+50', pg_feedback_report_score_text(PG_FEEDBACK_NPS, pg_feedback_sum(PG_FEEDBACK_NPS, array(10, 10, 10, 3))), 'an NPS is signed');
	pg_assert_same('-100', pg_feedback_report_score_text(PG_FEEDBACK_NPS, pg_feedback_sum(PG_FEEDBACK_NPS, array(1))), 'a negative NPS');
	pg_assert_same('0', pg_feedback_report_score_text(PG_FEEDBACK_NPS, pg_feedback_sum(PG_FEEDBACK_NPS, array(7))), 'zero has no sign');
	pg_assert_same(pg_format_number(4.5, 1), pg_feedback_report_score_text(PG_FEEDBACK_CSAT, pg_feedback_sum(PG_FEEDBACK_CSAT, array(4, 5))), 'a CSAT is its mean');
	pg_assert_same(pg_format_number(2.0, 1), pg_feedback_report_score_text(PG_FEEDBACK_EFFORT, pg_feedback_sum(PG_FEEDBACK_EFFORT, array(1, 3))), 'effort is its mean');
}

function test_feedback_report_staff_under_five()
{
	pg_assert_true(pg_feedback_report_few('staff', array('answered' => 4)), 'a staff member with 4 answers is held back');
	pg_assert_false(pg_feedback_report_few('staff', array('answered' => 5)), 'from 5 answers on it shows');
	pg_assert_false(pg_feedback_report_few('service', array('answered' => 1)), 'a service always shows');
}

// The totals tell nobody's score with fewer than five answers: each case is
// the answers by staff member (0: of no staff member), who is held back,
// and whether the staff's Total row and the report's totals are.
function test_feedback_report_total_least_answers()
{
	$cases = array(
		array(array(7 => 40, 8 => 3), array(8, 7), false, false, 'two people, one under five: both are held back'),
		array(array(7 => 40, 8 => 3, 9 => 6), array(8, 9), false, false, 'the next smallest is held back, not the largest'),
		array(array(7 => 40, 8 => 6, 9 => 6, 6 => 3), array(6, 8), false, false, 'one further person is enough, a tie by the id'),
		array(array(7 => 40, 8 => 2, 9 => 1), array(9, 8, 7), false, false, 'two people with three answers together need a further one'),
		array(array(7 => 40, 8 => 3, 9 => 2), array(9, 8), false, false, 'two people with five answers together need nobody'),
		array(array(7 => 5, 8 => 40), array(), false, false, 'everybody has five'),
		array(array(7 => 5), array(), false, false, 'one person with five shows'),
		array(array(7 => 40, 8 => 0), array(), false, false, 'a person with no answer has no score to tell'),
		array(array(7 => 4), array(7), true, true, 'one person alone'),
		array(array(7 => 1, 8 => 2), array(7, 8), true, true, 'two people with three answers and nobody else'),
		array(array(7 => 3, 8 => 3), array(7, 8), false, false, 'two people with six answers and nobody else'),
		array(array(7 => 3, 0 => 40), array(7), true, false, 'answers of no staff member stand in the report\'s totals only'),
		array(array(7 => 3, 0 => 1), array(7), true, false, 'one of them is enough'),
		array(array(0 => 3), array(), false, false, 'no staff member answered for'),
		array(array(), array(), false, false, 'nothing sent'),
	);

	foreach ($cases as $case) {
		$cells = array();

		foreach ($case[0] as $id => $answers) {
			if ($id > 0) {
				$cells[] = array('k' => (string) $id, 's' => '0', 'a' => '0', 'n' => '6');
				$cells[] = array('k' => (string) $id, 's' => '9', 'a' => '1', 'n' => (string) $answers);
			}
		}

		pg_assert_same(
			array('rows' => array_map('strval', $case[1]), 'table' => $case[2], 'total' => $case[3]),
			pg_feedback_report_hold(PG_FEEDBACK_NPS, $cells, array_sum($case[0])),
			$case[4]
		);
	}
}

// The rows of another grouping, by the staff members their answers belong
// to: 7 and 8 are held back, 9 is shown, 0 is no staff member.
function test_feedback_report_rows_least_answers()
{
	$cases = array(
		array(array('5' => array(9 => 1), '6' => array(0 => 1)), false, array(), array(), false, 'nobody held back in them: a row shows from one answer on'),
		array(array('5' => array(7 => 3), '6' => array(9 => 8), '4' => array(9 => 20)), false, array('5'), array('6'), false, 'one person held back: the next smallest row goes with it'),
		array(array('5' => array(7 => 3, 8 => 3), '6' => array(9 => 8)), false, array(), array(), false, 'two people held back in one row show, as in the Total'),
		array(array('5' => array(7 => 3), '6' => array(8 => 6), '4' => array(9 => 8)), false, array('5'), array('6'), false, 'two rows of two people hide each other'),
		array(array('5' => array(7 => 1, 8 => 2), '6' => array(9 => 8)), false, array('5'), array('6'), false, 'two people with three answers do not'),
		array(array('5' => array(7 => 3, 9 => 1), '6' => array(9 => 8)), false, array(), array(), false, 'one answer of a person shown'),
		array(array('5' => array(7 => 3, 0 => 1), '6' => array(0 => 8)), false, array(), array(), false, 'one answer of no staff member'),
		array(array('5' => array(7 => 3)), false, array('5'), array(), true, 'no other row: the Total row goes with it'),
		array(array('2026-02' => array(7 => 2), '2026-03' => array(7 => 1)), true, array('2026-02', '2026-03'), array(), true, 'one person alone in the report'),
		array(array('5' => array(7 => 3), '6' => array(7 => 2, 8 => 4), '4' => array(9 => 8)), false, array('5'), array('6'), false, 'the next smallest row may be of two people held back'),
		array(array('5' => array(), '6' => array(9 => 8)), false, array(), array(), false, 'a row with no answer'),
	);

	foreach ($cases as $case) {
		pg_assert_same(
			array('rows' => array_merge($case[2], $case[3]), 'few' => $case[2], 'table' => $case[4], 'total' => $case[1]),
			pg_feedback_report_hold_rows(array_map('array_sum', $case[0]), array_map(function ($people) {
				unset($people[0]);

				return $people;
			}, $case[0]), array('rows' => array('7', '8'), 'table' => true, 'total' => $case[1])),
			$case[5]
		);
	}
}

function test_feedback_report_row_held()
{
	$hold = array('rows' => array('8', '7'), 'table' => false, 'total' => false);
	$row = array('answered' => 40);

	pg_assert_same('further', pg_feedback_report_row_held($hold, 'staff', '7', $row), 'the further person');
	pg_assert_same('', pg_feedback_report_row_held($hold, 'staff', '9', $row), 'another one shows');
	pg_assert_same('few', pg_feedback_report_row_held($hold, 'staff', '8', array('answered' => 3)), 'a person with few answers');
	pg_assert_same('few', pg_feedback_report_row_held($hold, 'staff', '9', array('answered' => 0)), 'one with no answer reads as few');
	pg_assert_same('', pg_feedback_report_row_held($hold, 'service', '9', array('answered' => 1)), 'a service shows from one answer on');
	pg_assert_same('few', pg_feedback_report_row_held(array('few' => array('8')) + $hold, 'service', '8', $row), 'a row of one person held back with few answers');
	pg_assert_same('further', pg_feedback_report_row_held(array('few' => array('8')) + $hold, 'service', '7', $row), 'a further row');
	pg_assert_same('further', pg_feedback_report_row_held(array('rows' => null) + $hold, 'service', '9', $row), 'a read that failed holds every row back');
}

function test_feedback_report_band_key()
{
	pg_assert_same(PG_FEEDBACK_BAND_LOW, pg_feedback_band_key('low'), 'low');
	pg_assert_same(PG_FEEDBACK_BAND_MIDDLE, pg_feedback_band_key('middle'), 'middle');
	pg_assert_same(PG_FEEDBACK_BAND_HIGH, pg_feedback_band_key('high'), 'high');
	pg_assert_same(0, pg_feedback_band_key('worst'), 'anything else is every band');
	pg_assert_same(0, pg_feedback_band_key(array()), 'an array is every band');
}

function test_feedback_report_words()
{
	$comments = array(
		'The staff was friendly and the room was clean.',
		'Friendly staff, but the waiting was long. Waiting, waiting!',
		'Clean room; friendly people. 2026',
	);
	$words = pg_feedback_words($comments, 'en', 3);

	pg_assert_same(array('friendly' => 3, 'clean' => 2, 'room' => 2), $words, 'counted once a comment, most first, then by word');
	pg_assert_false(isset(pg_feedback_words($comments, 'en', 20)['the']), 'stop words are left out');
	pg_assert_false(isset(pg_feedback_words($comments, 'en', 20)['2026']), 'numbers are left out');
	pg_assert_same(1, pg_feedback_words($comments, 'en', 20)['waiting'], 'a word said three times in one comment counts once');

	$turkish = pg_feedback_words(array('İLGİLİ ve güler yüzlü', 'çok ilgili bir ekip', 'Işık güzeldi, ama çok geç geldi'), 'tr', 20);
	pg_assert_same(2, $turkish['ilgili'], 'a Turkish capital İ folds to i');
	pg_assert_true(isset($turkish['ışık']), 'a Turkish capital I folds to ı');
	pg_assert_false(isset($turkish['çok']) || isset($turkish['ama']) || isset($turkish['bir']), 'Turkish stop words are left out');

	pg_assert_same(array(), pg_feedback_words(array('', null, 'ok'), 'en', 20), 'short words and empty comments give nothing');
}

function test_feedback_report_sheet_rows()
{
	$rows = pg_feedback_report_sheet(array('Name', 'Score'), array(array('Kadıköy', 42), array('=1+1', null), array('Late', 4.5)));

	pg_assert_same(array('t' => 's', 'v' => 'Name'), $rows[1][0], 'the heading is the first row');
	pg_assert_same(array('t' => 'n', 'v' => '42'), $rows[2][1], 'a number is a number');
	pg_assert_same(array('t' => 's', 'v' => '=1+1'), $rows[3][0], 'a formula stays text');
	pg_assert_same(null, $rows[3][1], 'no value is a gap');
	pg_assert_same(array('t' => 'n', 'v' => '4.5'), $rows[4][1], 'a fraction is a number');
}

function test_feedback_report_record_url()
{
	pg_assert_same('edit_booking.php?id=5', pg_feedback_report_record_url('booking', 5), 'a booking opens its booking');
	pg_assert_same('view_order.php?id=8', pg_feedback_report_record_url('order', 8), 'a delivery opens its order');
	pg_assert_same('edit_submitted_form.php?id=3', pg_feedback_report_record_url('form', 3), 'a form opens its submission');
	pg_assert_same('', pg_feedback_report_record_url('periodic', 3), 'a periodic survey has no record');
	pg_assert_same('', pg_feedback_report_record_url('booking', 0), 'no id, no link');
}

// Runs pg_feedback_contact_scores() in a PHP process of its own, with the
// database helpers replaced by recorders, and answers the calls made (name,
// SQL, second argument), or null when PHP cannot be started.
function feedback_report_contact_scores_calls($contact_id, $email, $phone)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgfbcs');

	if ($file === false) {
		return null;
	}

	$script = '<?php' . "\n"
		. 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');' . "\n"
		. '$args = ' . var_export(array($contact_id, $email, $phone), true) . ';' . "\n"
		. <<<'PHP'
$GLOBALS['calls'] = array();
function db_q($sql, array $params = array()) { $GLOBALS['calls'][] = array('db_q', $sql, $params); return false; }
function db_items($sql, $key_column = '') { $GLOBALS['calls'][] = array('db_items', $sql, $key_column); return array(); }
function db_item($sql) { $GLOBALS['calls'][] = array('db_item', $sql, null); return array(); }
require_once(PG_FUNCTIONS_DIR . '/../tests/helpers/contact_since_none.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/feedback.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/feedback_sends.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/feedback_report.php');
$scores = pg_feedback_contact_scores($args[0], $args[1], $args[2]);
echo json_encode(array('scores' => $scores, 'calls' => $GLOBALS['calls']));
PHP;

	file_put_contents($file, $script);
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out);
	@unlink($file);

	$decoded = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($decoded), 'the recorded run answered: ' . implode("\n", $out));

	return is_array($decoded) ? $decoded : null;
}

function test_feedback_report_contact_scores_fill_placeholders()
{
	$cases = array(
		'e-mail and mobile' => array(5, 'ayse@example.com', '0532 111 22 33', 3),
		'no address' => array(6, '', '', 1),
	);

	foreach ($cases as $label => $case) {
		$run = feedback_report_contact_scores_calls($case[0], $case[1], $case[2]);

		if ($run === null) {
			continue;
		}

		pg_assert_same(array(), $run['scores'], $label . ': no rows, no scores');
		pg_assert_same(1, count($run['calls']), $label . ': one query');
		$call = $run['calls'][0];
		pg_assert_same('db_q', $call[0], $label . ': the query goes through the helper that takes values');
		pg_assert_same($case[3], substr_count($call[1], '?'), $label . ': placeholders');
		pg_assert_same($case[3], count((array) $call[2]), $label . ': one value per placeholder');
		pg_assert_same($case[0], $call[2][0], $label . ': the contact id comes first');
	}
}

// Runs pg_feedback_report_read() in a PHP process of its own with db_q()
// recording the SQL; answers the queries made, or null when PHP cannot be
// started.
function feedback_report_read_calls($grouping)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgfbrr');

	if ($file === false) {
		return null;
	}

	$script = '<?php' . "\n"
		. 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');' . "\n"
		. '$grouping = ' . var_export($grouping, true) . ';' . "\n"
		. <<<'PHP'
$GLOBALS['calls'] = array();
function db_q($sql, array $params = array()) { $GLOBALS['calls'][] = $sql; return false; }
function db_items($sql, $key_column = '') { return array(); }
function db_item($sql) { return array(); }
require_once(PG_FUNCTIONS_DIR . '/../tests/helpers/contact_since_none.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/feedback.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/feedback_sends.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/feedback_report.php');
$report = pg_feedback_report_read(array('kind' => 1, 'survey' => 0), '', $grouping, array('2026-02'));
echo json_encode(array('report' => $report, 'calls' => $GLOBALS['calls']));
PHP;

	file_put_contents($file, $script);
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out);
	@unlink($file);

	$decoded = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($decoded), 'the recorded run answered: ' . implode("\n", $out));

	return is_array($decoded) ? $decoded : null;
}

function test_feedback_report_figures_count_every_send()
{
	// Grouped by service, the table holds the booking surveys only; the
	// figures above it are of every survey of the report.
	$report = array(
		'cells' => array(array('k' => '4', 's' => '10', 'a' => '1', 'n' => '1')),
		'whole' => array(
			array('k' => '', 's' => '10', 'a' => '1', 'n' => '1'),
			array('k' => '', 's' => '2', 'a' => '1', 'n' => '3'),
			array('k' => '', 's' => '0', 'a' => '0', 'n' => '2'),
		),
	);
	$total = pg_feedback_report_total(PG_FEEDBACK_NPS, $report);
	pg_assert_same(6, $total['sent'], 'every send of the report');
	pg_assert_same(4, $total['answered'], 'every answer of the report');
	pg_assert_same(3, $total['low'], 'every low answer of the report');
	pg_assert_same(-50, $total['sum']['score'], 'the NPS of every answer');

	$plain = pg_feedback_report_total(PG_FEEDBACK_NPS, array('cells' => $report['cells'], 'whole' => null));
	pg_assert_same(1, $plain['sent'], 'a grouping that leaves nothing out folds its own cells');

	foreach (array('service' => true, 'staff' => true, 'touchpoint' => false, 'month' => false) as $grouping => $second) {
		$run = feedback_report_read_calls($grouping);

		if ($run === null) {
			continue;
		}

		$whole = array_values(array_filter($run['calls'], function ($sql) {
			return (strpos($sql, 'GROUP BY') !== false) && (strpos($sql, 'record_type') === false) && (strpos($sql, 'staff_user_id <>') === false);
		}));
		pg_assert_same(1, count($whole), $grouping . ': one count reads every send');
		pg_assert_same($second ? array() : null, $run['report']['whole'], $grouping . ': the whole cells');
		pg_assert_same(array('rows' => null, 'table' => true, 'total' => true), $run['report']['hold'], $grouping . ': figures that were not read are held back');
	}
}

function test_feedback_report_extra_answers_counted()
{
	$fold = pg_feedback_report_fold(PG_FEEDBACK_NPS, array(
		array('k' => '1', 's' => '10', 'a' => '1', 'n' => '3', 'x' => '2'),
		array('k' => '1', 's' => '3', 'a' => '1', 'n' => '1', 'x' => '1'),
		array('k' => '1', 's' => '0', 'a' => '0', 'n' => '4', 'x' => '0'),
		array('k' => '2', 's' => '8', 'a' => '1', 'n' => '2', 'x' => null),
	));

	pg_assert_same(3, $fold['rows']['1']['extra'], 'the answers with an extra question answered');
	pg_assert_same(0, $fold['rows']['2']['extra'], 'none');
	pg_assert_same(3, $fold['total']['extra'], 'and of all rows');
}

// A comments row as pg_feedback_report_comments() gives it.
function feedback_report_test_comment($comment, $answers, $survey = 'Visit')
{
	return array('answered_at' => mktime(9, 30, 0, 3, 4, 2026), 'survey' => $survey, 'score' => '3', 'band' => '1', 'comment' => $comment, 'answers' => $answers, 'record_type' => '', 'record_id' => '0');
}

function test_feedback_report_notes_a_column_per_question()
{
	list($head, $lines) = pg_feedback_report_notes(array(
		feedback_report_test_comment('Slow', array(array('question' => 'Who helped you?', 'answer' => '=1+1'))),
		feedback_report_test_comment(null, array(array('question' => 'Come again?', 'answer' => 'No'), array('question' => 'Who helped you?', 'answer' => 'Ada'))),
		feedback_report_test_comment('Fine', array()),
	));

	pg_assert_same(array(lang('Answered'), lang('Survey'), lang('Score'), lang('Comment'), 'Who helped you?', 'Come again?'), $head, 'each question once');
	pg_assert_same(array('Slow', '=1+1', null), array_slice($lines[0], 3));
	pg_assert_same(array('', 'Ada', 'No'), array_slice($lines[1], 3), 'an answer without a comment has its line');
	pg_assert_same(array('Fine', null, null), array_slice($lines[2], 3), 'no extra answer leaves gaps');

	$sheet = pg_feedback_report_sheet($head, $lines);
	pg_assert_same(array('t' => 's', 'v' => '=1+1'), $sheet[2][4], 'an answer is text, never a formula');
	pg_assert_same(array('t' => 's', 'v' => 'No'), $sheet[3][5]);

	list($head) = pg_feedback_report_notes(array());
	pg_assert_same(4, count($head), 'no answers, the four columns');
}

function test_feedback_report_notes_many_questions_share_a_column()
{
	$answers = array();

	for ($number = 1; $number <= PG_FEEDBACK_SHEET_QUESTIONS + 2; $number++) {
		$answers[] = array('question' => 'Q' . $number, 'answer' => 'A' . $number);
	}

	$answers[] = array('question' => '', 'answer' => 'Alone');
	list($head, $lines) = pg_feedback_report_notes(array(feedback_report_test_comment('', $answers), feedback_report_test_comment('Fine', array())));

	pg_assert_same(4 + PG_FEEDBACK_SHEET_QUESTIONS + 1, count($head), 'the columns end');
	pg_assert_same(lang('Other extra answers'), end($head));
	pg_assert_same("Q21: A21\nQ22: A22\nAlone", end($lines[0]), 'the rest stands together');
	pg_assert_same(count($head), count($lines[1]), 'every line is as wide as the head');
}

// Runs pg_feedback_report_comments() and pg_feedback_contact_card() in a PHP
// process of its own over given database rows; null when PHP cannot be
// started.
function feedback_report_printed(array $rows)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgfbrp');

	if ($file === false) {
		return null;
	}

	$script = '<?php' . "\n"
		. 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');' . "\n"
		. '$GLOBALS["rows"] = ' . var_export($rows, true) . ';' . "\n"
		. <<<'PHP'
$GLOBALS['calls'] = array();
function db_q($sql, array $params = array()) { $GLOBALS['calls'][] = $sql; $GLOBALS['left'] = $GLOBALS['rows']; return true; }
function pg_test_fetch() { return array_shift($GLOBALS['left']); }
function db_items($sql, $key_column = '') { return array(); }
function db_item($sql) { return array(); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function get_absolute_time($spec) { return 'DATE'; }
function pg_schema_has() { return true; }
require_once(PG_FUNCTIONS_DIR . '/../tests/helpers/contact_since_none.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/feedback.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/feedback_sends.php');
$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/feedback_report.php');
eval('?>' . str_replace('mysqli_fetch_assoc($result)', 'pg_test_fetch()', $source));
$comments = pg_feedback_report_comments(array('kind' => 1, 'survey' => 0), '', array(0, 1), 0);
$queries = count($GLOBALS['calls']);
$sql = $GLOBALS['calls'][0];
$card = pg_feedback_contact_card(7, array('email_address' => 'a@example.test', 'mobile_phone' => ''));
echo json_encode(array('comments' => $comments, 'queries' => $queries, 'sql' => $sql, 'card' => $card, 'card_queries' => count($GLOBALS['calls']) - $queries));
PHP;

	file_put_contents($file, $script);
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out);
	@unlink($file);

	$decoded = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($decoded), 'the run answered: ' . implode("\n", $out));

	return is_array($decoded) ? $decoded : null;
}

function test_feedback_report_lists_and_prints_the_extra_answers()
{
	$row = array('id' => '1', 'answered_at' => '1772600000', 'survey' => 'Visit', 'kind' => '1', 'score' => '3', 'band' => '1', 'comment' => null, 'answers' => null, 'record_type' => '', 'record_id' => '0');
	$run = feedback_report_printed(array(
		array('answers' => '[{"question":"Come <again>?","answer":"No & never"}]') + $row,
		array('comment' => 'Slow') + $row,
		array('answers' => '{"broken') + $row,
	));

	if ($run === null) {
		return;
	}

	pg_assert_same(1, $run['queries'], 'one read of the table');
	pg_assert_contains('r.answers', $run['sql']);
	pg_assert_contains(' OR ', $run['sql'], 'an answer without a comment is listed too');
	pg_assert_same(2, count($run['comments']), 'an unreadable value with no comment leaves no empty row');
	pg_assert_same(array(array('question' => 'Come <again>?', 'answer' => 'No & never')), $run['comments'][0]['answers']);
	pg_assert_same(array(), $run['comments'][1]['answers']);
	pg_assert_same(1, $run['card_queries'], 'the card reads once');
	pg_assert_contains('<b>Come &lt;again&gt;?</b><span>No &amp; never</span>', $run['card'], 'the contact card shows them, escaped');
}

function test_feedback_report_screen_prints_the_extra_answers()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/messages_survey_results.php');

	pg_assert_contains("pg_feedback_answers_html(\$comment['answers'])", $screen, 'the comments list');
	pg_assert_contains('pg_feedback_report_notes($comments)', $screen, 'the Comments sheet');
	pg_assert_contains("\$row['extra']", $screen, 'the Results sheet');
}

function test_feedback_report_words_leave_markup_out()
{
	$words = pg_feedback_words(array(
		'<script>alert("hacked")</script> Friendly <strong class="lead">team</strong>',
		'&lt;b&gt;Friendly&lt;/b&gt;&nbsp;team<br/>here',
		'<!-- hidden --> team <style>p{color:red}</style>',
	), 'en', 20);

	pg_assert_same(array('team' => 3, 'friendly' => 2), array_slice($words, 0, 2, true));

	foreach (array('script', 'strong', 'class', 'lead', 'alert', 'nbsp', 'hidden', 'style', 'color') as $markup) {
		pg_assert_false(isset($words[$markup]), $markup . ' is markup');
	}

	$plain = pg_feedback_words(array('Waited 5 < 10 minutes > expected, script writer <3 loved'), 'en', 20);

	foreach (array('minutes', 'expected', 'script', 'writer', 'loved') as $word) {
		pg_assert_true(isset($plain[$word]), $word . ' was written as a word');
	}
}
