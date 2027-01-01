<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a duty of the Site keeper that is asked about again: what stood
 * stays for the same words, what was not allowed is offered with its switch
 * off, and what goes is told. The assistant's answers are written here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_ask.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allow.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/site_keeper_plan_test.php');

define('PG_TEST_STANDS_WORDS', 'Every day write a page and a blog post and publish them yourself without asking me, at night too.');

function site_keeper_stands_lists($changes = array())
{
	return $changes + site_keeper_plan_test_lists(array('tier3_site' => false, 'search' => true));
}

// An answer that sees everything the words ask for.
function site_keeper_stands_answer($changes = array())
{
	$yes = array('words' => 'publish them yourself without asking me');

	return $changes + array('name' => 'Blog', 'does' => 'Writes and publishes.',
		'areas' => array('page_new' => array('level' => 'apply') + $yes, 'records' => array('level' => 'apply') + $yes, 'products' => 'propose', 'files' => 'read'),
		'scope' => array('records' => array('forms' => array(12))), 'publish' => $yes, 'at_night' => array('words' => 'at night too'),
		'tier3' => array(array('name' => 'form.update.complete') + $yes), 'reads' => array('order'), 'web_search' => true,
		'mcp' => array(array('id' => 2, 'tools' => array('today'))), 'wakes' => array(array('type' => 'at', 'repeat' => 'daily', 'time' => '09:00')));
}

function site_keeper_stands_read($answer, $text = PG_TEST_STANDS_WORDS, $lists = null)
{
	return ws_keeper_plan_check(array('duties' => $answer ? array($answer + array('duty' => 1)) : array()), array(array('key' => 'a1', 'text' => $text, 'ready' => '')), $lists ?: site_keeper_stands_lists(), 'ai');
}

// The proposal of a new answer, as "Continue" makes it.
function site_keeper_stands_again($allowed, $answer, $text = PG_TEST_STANDS_WORDS, $lists = null)
{
	return ws_keeper_plan_over($allowed, ws_keeper_plan_stands($allowed, site_keeper_stands_read($answer, $text, $lists), $lists ?: site_keeper_stands_lists()));
}

function site_keeper_stands_rights($duty)
{
	return array_intersect_key($duty, array_flip(array('can', 'areas', 'scope', 'publish', 'at_night', 'after_web', 'tier3', 'reads', 'web', 'web_search', 'mcp', 'alone', 'wakes', 'services', 'outside_texts', 'report')));
}

// The card and its switches, with the names of the collections written here.
function site_keeper_stands_drawn($name, ...$arguments)
{
	if (!function_exists('PgKeeperStandsTest\\ws_keeper_allow_changes_html')) {
		eval('namespace PgKeeperStandsTest; ' . pg_test_function_source('ws_keeper_allow_changes_html') . pg_test_function_source('ws_keeper_allow_duty_html')
			. ' function ws_assist_pn_form_name($id) { return "Blog"; } function ws_keeper_rehearsal_place_html() { return ""; } function ws_keeper_article_unfilled_lines() { return array(); }');
	}

	return call_user_func_array('PgKeeperStandsTest\\' . $name, $arguments);
}

// A sparse answer: nothing by itself, less read, another time.
function site_keeper_stands_less()
{
	return array('does' => 'Writes drafts.', 'areas' => array('page_new' => 'propose', 'records' => 'read'), 'wakes' => array(array('type' => 'at', 'repeat' => 'weekly', 'days' => array(1), 'time' => '10:00')));
}

function test_site_keeper_stands_same_words_lose_nothing()
{
	$allowed = site_keeper_stands_read(site_keeper_stands_answer());
	$allowed['duties'][0]['services'] = array(2);
	$allowed['duties'][0]['outside_texts'] = true;
	$was = $allowed['duties'][0];
	pg_assert_same(array(true, true, array('form.update.complete')), array($was['publish'], $was['at_night'], $was['tier3']), 'what a person allowed');
	pg_assert_same(false, site_keeper_stands_read(site_keeper_stands_less())['duties'][0]['publish'], 'and what a second reading makes of it');

	$answers = array('a reading without them' => site_keeper_stands_less(), 'one that cannot do it' => array('can' => false, 'cannot' => array('No.')), 'one that says nothing' => null,
		'the same reading' => site_keeper_stands_answer(), 'one that wakes never' => array('wakes' => array()) + site_keeper_stands_less());

	foreach ($answers as $what => $answer) {
		$plan = site_keeper_stands_again($allowed, $answer);
		pg_assert_same(site_keeper_stands_rights($was), site_keeper_stands_rights($plan['duties'][0]), $what);
		pg_assert_same($was['because'], $plan['duties'][0]['because'], $what . ': the words it stands for');
		pg_assert_same(array(), ws_keeper_plan_lost($allowed, $plan), $what . ': nothing goes');
		pg_assert_same(array(), ws_keeper_plan_unticked($allowed, $plan)['duties'], $what . ': nothing is off');
	}

	// More read, more looked up: it comes and is told as new.
	$more = site_keeper_stands_again($allowed, array('reads' => array('contact'), 'wakes' => array(array('type' => 'event', 'event' => 'order.created'))) + site_keeper_stands_less());
	pg_assert_same(array('order', 'contact'), $more['duties'][0]['reads']);
	pg_assert_same(array('reads', 'wake'), array_column(ws_keeper_plan_difference($allowed, $more), 'code'));
	pg_assert_same(array('today'), array_keys(site_keeper_stands_again($allowed, array('mcp' => array(array('id' => 2, 'tools' => array('today', 'week')))) + site_keeper_stands_answer())['duties'][0]['mcp'][0]['tools']), 'a tool more would take the tick away');
}

// The figure kept from a duty that reads outside pages holds what the site
// added, which goes no higher than what one run may spend now.
function test_site_keeper_stands_keeps_a_figure_a_day_can_hold()
{
	$lists = site_keeper_stands_lists(array('run' => array('records' => 50, 'tokens' => 300000)));
	$text = 'Every day write a blog post from https://paper.example/ and search the web.';
	$answer = array('web' => array('https://paper.example/'), 'web_search' => true);
	$figure = function ($ready, $was, $tokens, $answer) use ($lists, $text) {
		$read = function ($tokens) use ($ready, $answer, $lists, $text) {
			return ws_keeper_plan_check(array('duties' => array(array('duty' => 1, 'tokens' => $tokens) + $answer + site_keeper_stands_less())), array(array('key' => 'a1', 'text' => $text, 'ready' => $ready)), $lists, 'ai');
		};
		$allowed = $read(50000);
		$allowed['duties'][0]['tokens_run'] = $was;

		return ws_keeper_plan_stands($allowed, $read($tokens), $lists)['duties'][0]['tokens_run'];
	};
	pg_assert_same(300000, $figure('blog', 405000, 50000, $answer), 'over it: lowered');
	pg_assert_same(290000, $figure('blog', 290000, 50000, $answer), 'under it: kept');
	pg_assert_same(500000, $figure('blog', 405000, 500000, $answer), 'the assistant\'s own stays');
	pg_assert_same(405000, $figure('', 405000, 50000, array()), 'a duty the site adds nothing to keeps its own');
}

// One reading after another, each allowed: the fault takes a right at the one
// reading that leaves it out, and every later one starts from there.
function test_site_keeper_stands_many_readings_in_a_row()
{
	$first = site_keeper_stands_read(site_keeper_stands_answer());
	$keeper = array('id' => 1, 'living' => true, 'state' => 'on', 'assistant' => 'ai', 'share' => 30, 'report' => array(), 'permission' => array('v' => 1, 'rev' => 1, 'allowed' => $first));
	$answers = array(site_keeper_stands_less(), site_keeper_stands_answer(), array('publish' => false) + site_keeper_stands_answer(), array('tier3' => array()) + site_keeper_stands_answer(),
		null, array('at_night' => false, 'reads' => array(), 'mcp' => array()) + site_keeper_stands_answer(), array('can' => false, 'cannot' => array('No.')), site_keeper_stands_less());

	foreach ($answers as $at => $answer) {
		$text = ($at % 2) ? PG_TEST_STANDS_WORDS : "\n " . PG_TEST_STANDS_WORDS . ' ';
		$allowed = $keeper['permission']['allowed'];
		$proposed = ws_keeper_permission_propose($keeper, ws_keeper_plan_stands($allowed, site_keeper_stands_read($answer, $text), site_keeper_stands_lists()), 1, 1000 + $at);
		$keeper['permission'] = array('v' => 1) + $proposed;
		$keeper['permission'] = array('v' => 1) + ws_keeper_permission_allow($keeper, $proposed['proposed']['mark'], array(), site_keeper_plan_test_holder(), 1, 1000 + $at);
		pg_assert_same(site_keeper_stands_rights($first['duties'][0]), site_keeper_stands_rights($keeper['permission']['allowed']['duties'][0]), 'after reading ' . ($at + 1));
	}

	pg_assert_same(null, ws_keeper_duty_stood($first, array('text' => str_replace('Every', 'every', PG_TEST_STANDS_WORDS)) + $first['duties'][0]), 'one letter is another text');
}

// The summary goes with the rights it was written for.
function test_site_keeper_stands_the_summary_fits_what_stays()
{
	$allowed = site_keeper_stands_read(site_keeper_stands_answer());
	pg_assert_same('Writes and publishes.', site_keeper_stands_again($allowed, site_keeper_stands_less())['duties'][0]['does'], 'one that leaves publishing out');
	pg_assert_same('Puts posts on the site.', site_keeper_stands_again($allowed, array('does' => 'Puts posts on the site.') + site_keeper_stands_answer())['duties'][0]['does'], 'one that has it all');
}

// The site's own lists hold for what stood too.
function test_site_keeper_stands_only_what_the_site_still_has()
{
	$allowed = site_keeper_stands_read(site_keeper_stands_answer());
	$areas = site_keeper_stands_lists()['areas'];
	$plan = site_keeper_stands_again($allowed, site_keeper_stands_answer(), PG_TEST_STANDS_WORDS, site_keeper_stands_lists(array('forms' => array(14 => 'Contact form'), 'reads' => array(), 'mcp' => array(), 'search' => false, 'areas' => array('page_new' => 'propose') + $areas)));
	$duty = $plan['duties'][0];

	pg_assert_same(array('propose', 'read', false, false, array(), array(), array(), false), array($duty['areas']['page_new'], $duty['areas']['records'], $duty['publish'], $duty['at_night'], $duty['tier3'], $duty['reads'], $duty['mcp'], $duty['web_search']));

	// Nothing of it was asked for by the reading: what falls still has its note.
	$lists = site_keeper_stands_lists(array('forms' => array(14 => 'Contact form'), 'reads' => array(), 'mcp' => array(), 'search' => false, 'tier3' => array(), 'areas' => array('page_new' => 'propose') + array_diff_key($areas, array('products' => 1))));
	$less = site_keeper_stands_again($allowed, null, PG_TEST_STANDS_WORDS, $lists)['duties'][0];

	foreach (array(array('site', 'page_new'), array('unknown', 'products'), array('scope', 'records'), array('unknown', 'form.update.complete'), array('unknown', 'order'), array('search', '')) as $note) {
		site_keeper_plan_test_has($less, $note[0], $note[1], implode(' ', $note));
	}

	pg_assert_same(1, count(preg_grep('/: today$/', array_column($less['notes'], 'about'))), 'a tool of a service');

	$lines = ws_keeper_allow_lost_html(array('id' => 1), $allowed, $plan, false);
	pg_assert_contains(h(lang('Until now it publishes by itself; once you allow this plan, it does not any more.')), $lines);
	pg_assert_contains(h(lang(array('string' => '{var:1}: from “{var:2}” to “{var:3}”', 'vars' => array(ws_keeper_named('page_new'), lang('Applies'), lang('Proposes'))))), $lines);
}

function test_site_keeper_stands_changed_words_say_what_goes()
{
	$allowed = site_keeper_stands_read(site_keeper_stands_answer());
	$plan = site_keeper_stands_again($allowed, site_keeper_stands_less(), 'Write a page and a blog post every Monday.');
	pg_assert_same(array(false, array()), array($plan['duties'][0]['publish'], $plan['duties'][0]['tier3']), 'new words, a new reading');

	$codes = array_count_values(array_column(ws_keeper_plan_lost($allowed, $plan), 'code'));
	ksort($codes);
	pg_assert_same(array('at_night' => 1, 'level' => 4, 'mcp' => 1, 'publish' => 1, 'reads' => 1, 'tier3' => 1, 'wake' => 1, 'web_search' => 1), $codes);

	$html = ws_keeper_allow_lost_html(array('id' => 1), $allowed, $plan, false);
	pg_assert_same(1, substr_count($html, h(lang('Until now it publishes by itself; once you allow this plan, it does not any more.'))), 'said once, for pages and articles');
	pg_assert_contains('pg-effect-go', $html);
	pg_assert_contains('ws_keeper_allow_lost_html(', pg_test_function_source('ws_keeper_allow_html'));

	// One that goes on publishing the other way is told what goes by its name.
	$other = site_keeper_stands_again($allowed, array('publish' => false) + site_keeper_stands_answer(), PG_TEST_STANDS_WORDS . ' Keep it short.');
	pg_assert_same(false, strpos(ws_keeper_allow_lost_html(array('id' => 1), $allowed, $other, false), h(lang('Until now it publishes by itself; once you allow this plan, it does not any more.'))));
	pg_assert_same(array('publish'), array_column(ws_keeper_plan_lost($allowed, $other), 'code'));

	$none = site_keeper_stands_again($allowed, array('can' => false), 'Something else.');
	pg_assert_same(array('duty'), array_column(ws_keeper_plan_lost($allowed, $none), 'code'), 'one line for a duty that cannot be done');
	pg_assert_same(array(), ws_keeper_plan_lost(null, $plan), 'nothing was allowed');
	pg_assert_same('', ws_keeper_allow_lost_html(array('id' => 1), $allowed, $allowed, false));
}

// Never allowed, or turned off by hand: the reading asks, the switch is off.
function test_site_keeper_stands_no_right_comes_back_by_itself()
{
	$full = site_keeper_stands_read(site_keeper_stands_answer());
	$off = array('duties' => array('a1' => array('areas' => array('records' => 'propose'), 'publish' => true, 'at_night' => true, 'tier3' => array('form.update.complete'))));
	$allowed = ws_keeper_plan_narrow($full, $off);
	pg_assert_same(false, $allowed['duties'][0]['publish'], 'turned off by hand');

	foreach (array('the same words' => PG_TEST_STANDS_WORDS, 'more words beside the old ones' => PG_TEST_STANDS_WORDS . ' Write short sentences.') as $what => $text) {
		$plan = site_keeper_stands_again($allowed, site_keeper_stands_answer(), $text);
		$unticked = ws_keeper_plan_unticked($allowed, $plan);
		pg_assert_same($off['duties']['a1'], array_replace($off['duties']['a1'], $unticked['duties']['a1']), $what);
		pg_assert_same(4, count($unticked['duties']['a1']), $what);
		pg_assert_same('summary', $plan['duties'][0]['report'], $what . ': nothing is given yet');

		$html = site_keeper_stands_drawn('ws_keeper_allow_changes_html', $plan['duties'][0], $unticked['duties']['a1']);
		pg_assert_same(4, substr_count($html, h(lang('Not allowed until now, so it is off.'))), $what);
		pg_assert_same(1, preg_match('/<input[^>]* checked data-off="areas" data-name="page_new"/', $html), $what . ': what stood is on');
		pg_assert_same(0, preg_match('/<input[^>]* checked data-off="(publish|at_night|tier3)"/', $html), $what);

		$left = ws_keeper_plan_narrow($plan, $unticked);
		pg_assert_same(array(), array_diff(array_column(ws_keeper_plan_difference($allowed, $left), 'code'), array('text')), $what . ': not told as new either');
	}

	$new = site_keeper_stands_again($allowed, array('publish' => array('words' => 'Put them live')) + site_keeper_stands_answer(), PG_TEST_STANDS_WORDS . ' Put them live.');
	pg_assert_same(false, isset(ws_keeper_plan_unticked($allowed, $new)['duties']['a1']['publish']), 'asked for on new words, it is offered as new');
	pg_assert_same(array(), ws_keeper_plan_unticked(null, $full)['duties'], 'nor is anything off in a first plan');
}

// Turned on by the person, it is allowed and told at once.
function test_site_keeper_stands_a_person_turns_it_on()
{
	$holder = site_keeper_plan_test_holder();
	$allowed = ws_keeper_plan_narrow(site_keeper_stands_read(site_keeper_stands_answer()), array('duties' => array('a1' => array('publish' => true))));
	$keeper = array('id' => 1, 'living' => true, 'state' => 'on', 'assistant' => 'ai', 'share' => 30, 'report' => array(), 'permission' => array('v' => 1, 'rev' => 1, 'allowed' => $allowed));
	$proposed = ws_keeper_permission_propose($keeper, ws_keeper_plan_stands($allowed, site_keeper_stands_read(site_keeper_stands_answer()), site_keeper_stands_lists()), 1, 1000);
	$keeper['permission'] = array('v' => 1) + $proposed;
	$allow = function ($off) use ($keeper, $proposed, $holder) {
		$duty = ws_keeper_permission_allow($keeper, $proposed['proposed']['mark'], $off, $holder, 1, 1001)['allowed']['duties'][0];

		return array($duty['publish'], $duty['report']);
	};

	pg_assert_same(array(true, 'at_once'), $allow(array()));
	pg_assert_same(array(false, 'summary'), $allow(array('duties' => array('a1' => array('publish' => true)))));
}

function test_site_keeper_stands_both_ways_of_asking_keep_what_stood()
{
	foreach (array('ws_keeper_ask', 'ws_keeper_question_answer') as $name) {
		$file = PG_FUNCTIONS_DIR . '/includes/workspace/' . (($name === 'ws_keeper_ask') ? 'site_keeper_plan_ask.php' : 'site_keeper_plan_queue.php');
		pg_assert_contains('ws_keeper_plan_stands($allowed, ws_keeper_plan_check(', (string) file_get_contents($file), $name);
	}
}

// The number stands in the box alone; the words neither fill nor change it.
function test_site_keeper_stands_the_box_holds_the_daily_number()
{
	$allowed = site_keeper_stands_read(site_keeper_stands_answer());
	$allowed['duties'][0]['publish_day'] = 4;
	$text = PG_TEST_STANDS_WORDS . ' Publish at most 8 articles a day.';

	foreach (array(array(), array('publish_day' => 8, 'publish_a_day' => 8)) as $more) {
		$duty = site_keeper_stands_again($allowed, $more + site_keeper_stands_answer(), $text)['duties'][0];
		$box = ws_keeper_allow_publishing_html($duty);
		pg_assert_same(4, $duty['publish_day']);
		pg_assert_contains('value="4"', $box);
		pg_assert_contains(h(lang('Whatever the duty\'s words say, this number holds.')), $box);
	}

	pg_assert_contains('Do not write how many publications a day are made', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_ask.php'));
}

// With the switch on no line says that publishing was left out.
function test_site_keeper_stands_no_note_against_publishing()
{
	$answer = site_keeper_stands_answer();
	unset($answer['areas']['page_new']);
	$duty = site_keeper_stands_read($answer)['duties'][0];
	$note = array('code' => 'idle', 'about' => 'publish');
	site_keeper_plan_test_has($duty, 'idle', 'publish', 'the answer named both ways of publishing');
	pg_assert_same(array('form.update.complete'), $duty['tier3'], 'the switch was right');

	$html = site_keeper_stands_drawn('ws_keeper_allow_duty_html', array('id' => 1), $duty, 'W');
	pg_assert_contains('data-off="tier3" data-name="form.update.complete"', $html);
	pg_assert_same(false, strpos($html, h(ws_keeper_note_text($note))));

	$without = array('tier3' => array()) + $duty;
	pg_assert_contains(h(ws_keeper_note_text($note)), site_keeper_stands_drawn('ws_keeper_allow_duty_html', array('id' => 1), $without, 'W'), 'a duty that publishes nothing still says it');
}

// Every code there is, against a duty that holds the right and one that does not.
function test_site_keeper_stands_no_code_speaks_against_the_entry()
{
	$rights = array('page_new', 'records', 'files', 'publish', 'after_web', 'at_night', 'outside_texts', 'web_search', 'form.update.complete', 'order', 'order.created', 'order.update.status', 'Calendar', 'Calendar: today', 'example.com');
	// What each code says of the right it names.
	$left = array('unknown', 'duty', 'hand', 'place', 'words', 'right', 'person', 'later', 'idle', 'unread', 'web', 'site');
	$lower = array('words_apply', 'scope');
	$alone = array('alone', 'alone_range', 'alone_idle');
	$whole = array('silent', 'nothing', 'no_wake', 'search');
	$other = array('never', 'right_words', 'needs', 'untranslated', 'wake', 'every', 'wakes');

	preg_match_all("/case '([a-z_]+)':/", pg_test_function_source('ws_keeper_note_text'), $match);
	pg_assert_same(array(), array_values(array_diff($match[1], $left, $lower, $alone, $whole, $other)), 'a new code says here what it means');

	$empty = ws_keeper_duty(array('key' => 'a1', 'text' => 'Words.', 'can' => true));
	$full = array('areas' => array('page_new' => 'apply', 'records' => 'apply', 'files' => 'apply'), 'publish' => true, 'after_web' => true, 'at_night' => true, 'outside_texts' => true, 'web_search' => true,
		'tier3' => array('form.update.complete'), 'reads' => array('order'), 'wakes' => array(array('type' => 'event', 'event' => 'order.created')), 'alone' => array(array('name' => 'order.update.status', 'words' => '')),
		'mcp' => array(array('id' => 2, 'name' => 'Calendar', 'tools' => array('today' => 'x'))), 'web' => array('https://example.com/')) + $empty;

	foreach (array_merge($left, $lower, $alone, $whole, $other) as $code) {
		foreach (array_merge($rights, array('')) as $about) {
			$note = array('code' => $code, 'about' => $about);
			$says = in_array($code, $whole, true) || (in_array($code, $left, true) && ($about !== ''))
				|| (in_array($code, $lower, true) && isset($full['areas'][$about])) || (in_array($code, $alone, true) && ($about === 'order.update.status'));
			pg_assert_same($says ? array() : array($note), ws_keeper_notes_left(array('notes' => array($note)) + $full), "held: $code $about");
			pg_assert_same(array($note), ws_keeper_notes_left(array('notes' => array($note), 'can' => false) + $empty), "not held: $code $about");
		}
	}

	$note = array('code' => 'idle', 'about' => 'files');
	pg_assert_same(array($note), ws_keeper_notes_left(array('notes' => array($note), 'areas' => array('files' => 'read')) + $empty), 'only read, nothing is changed there');
}
