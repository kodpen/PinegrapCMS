<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The step "Permission" of the Site keeper's set-up (includes/workspace/
 * site_keeper_allow.php): that a duty's card says everything the duty may do,
 * each act of its own behind a switch, and that "Allow and start" sends on
 * what the person was shown and nothing the browser made up.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allow.php');
require_once(__DIR__ . '/helpers/php_run.php');

function site_keeper_allow_test_duty($more = array())
{
	return ws_keeper_duty($more + array('key' => 'a1', 'text' => 'Mend the products', 'name' => '<i>Products</i>', 'does' => 'Mends <b>texts</b>', 'can' => true,
		'wakes' => array(array('type' => 'at', 'repeat' => 'daily', 'every' => 1, 'time' => '09:00')), 'report' => 'at_once', 'runs_day' => 1));
}

function site_keeper_allow_test_full()
{
	return site_keeper_allow_test_duty(array('areas' => array('products' => 'apply', 'page_new' => 'apply', 'comments' => 'propose', 'files' => 'read'), 'publish' => true,
		'tier3' => array('product.update.price', 'product.delete'), 'reads' => array('site_alerts'), 'web' => array('https://example.com/a'), 'web_search' => true,
		'because' => array('products' => 'mend "them"', 'publish' => 'publish it'), 'mcp' => array(array('id' => 2, 'name' => 'Docs', 'tools' => array('find' => 'h'))),
		'notes' => array(array('code' => 'web', 'about' => 'example.org'))));
}

// Whatever the plan holds stands on the card: a right that is not drawn
// would be allowed unseen.
function test_site_keeper_allow_card_says_what_it_does_not_touch()
{
	$duty = site_keeper_allow_test_duty(array('areas' => array('products' => 'apply'), 'tier3' => array('product.update.price', 'product.delete')));
	$html = ws_keeper_allow_touch_html($duty);

	pg_assert_same(4, substr_count($html, 'data-touch="'));
	pg_assert_same(4, substr_count($html, ' checked'), 'each holds until a person turns it off');
	pg_assert_same(array('prices' => array(ws_keeper_named('product.update.price'))), ws_keeper_allow_touch_held($duty));
	pg_assert_contains(h(ws_keeper_named('product.update.price')), $html, 'a price named above is still held, and the line says so');
	pg_assert_contains(' open', $html);

	$off = ws_keeper_allow_touch_html(array('touch' => array('prices')) + $duty);
	pg_assert_same(3, substr_count($off, ' checked'));
	pg_assert_same(false, strpos($off, '<details class="pg-sub-fold" open'));
	pg_assert_same('', ws_keeper_allow_touch_html(site_keeper_allow_test_duty(array('areas' => array('products' => 'read')))), 'a duty that only looks has none');

	// The site's list stands above the duty's own lines, without a switch.
	$site = ws_keeper_allow_touch_html($duty, array(array('type' => 'page', 'id' => 4, 'label' => 'Home <1>')));
	pg_assert_same(4, substr_count($site, 'data-touch="'));
	pg_assert_same(1, preg_match('/The site&#0?39;s list.*Home &lt;1&gt;.*Added for this duty.*data-touch="/s', $site));
	pg_assert_false(strpos($html, 'data-ws-keeper-site-never') !== false, 'nothing about a list that is empty');

	$facts = ws_keeper_allow_facts_html(array('id' => 1), array('touch' => array('prices')) + $duty, array('products'));
	pg_assert_contains(h(lang('Legal pages')), $facts);
	pg_assert_same(false, strpos($facts, h(lang('Prices, discounts and tax'))));
}

function test_site_keeper_allow_card_says_every_right()
{
	$html = ws_keeper_allow_duty_html(array('id' => 1, 'role' => 0), site_keeper_allow_test_full(), 'Writer');

	foreach (array('products', 'page_new', 'comments', 'files', 'site_alerts', 'product.update.price', 'product.delete', 'publish', 'outside_texts') as $about) {
		pg_assert_contains(h(ws_keeper_named($about)), $html, $about);
	}

	foreach (array('https://example.com/a', h(lang('Web search')), 'Docs (find)', 'Writer', '&lt;i&gt;Products&lt;/i&gt;', 'Mends &lt;b&gt;texts&lt;/b&gt;', 'mend &quot;them&quot;', h(ws_keeper_note_text(array('code' => 'web', 'about' => 'example.org')))) as $said) {
		pg_assert_contains($said, $html);
	}
}

function test_site_keeper_allow_every_act_of_its_own_is_a_switch()
{
	$html = ws_keeper_allow_changes_html(site_keeper_allow_test_full());

	preg_match_all('/<input type="checkbox" class="pg-switch" id="([^"]+)" aria-describedby="([^"]+)"( checked)? data-(off|on)="(\w+)"(?: data-name="([^"]+)")?>/', $html, $found, PREG_SET_ORDER);
	pg_assert_same(array(
		array(' checked', 'off', 'areas', 'page_new'), array(' checked', 'off', 'areas', 'products'), array(' checked', 'off', 'publish', ''),
		array(' checked', 'off', 'tier3', 'product.update.price'), array(' checked', 'off', 'tier3', 'product.delete'), array('', 'on', 'outside_texts', ''),
	), array_map(function ($one) {
		return array($one[3], $one[4], $one[5], $one[6] ?? '');
	}, $found), 'the one only a person turns on comes last and is off');

	foreach ($found as $one) {
		pg_assert_contains('<label class="pg-set-fold-name" for="' . $one[1] . '">', $html);
		pg_assert_contains('id="' . $one[2] . '"', $html);
	}

	pg_assert_same(4, substr_count($html, 'ws-keeper-weighs'), 'publishing, what weighs more and the outside switch stand on the tint');
	pg_assert_contains(h(lang('On: what a visitor, a mail or a web page says can lead to a change, an answer or a published comment on your site that nobody has read before. Off: these wait for you. A new page waits for you either way.')), $html);
}

function test_site_keeper_allow_a_publication_names_its_place()
{
	eval('namespace PgKeeperAllowTest; ' . pg_test_function_source('ws_keeper_allow_changes_html') . ' function ws_assist_pn_form_name($id) { return ($id === 12) ? "Blog & more" : ""; }');
	$html = \PgKeeperAllowTest\ws_keeper_allow_changes_html(site_keeper_allow_test_duty(array('areas' => array('records' => 'apply'), 'tier3' => array(WS_KEEPER_PUBLISH_NAME), 'scope' => array('records' => array('forms' => array(12))),
		'because' => array(WS_KEEPER_PUBLISH_NAME => 'publish it'))));
	pg_assert_contains(h(lang('Publishing')) . ': Blog &amp; more', $html, 'what and where');
	pg_assert_contains('data-off="tier3" data-name="' . WS_KEEPER_PUBLISH_NAME . '"', $html, 'the same switch');
	pg_assert_contains('whatever “Jobs that cannot be undone” says', $html, 'and what does not hold it');

	$html = ws_keeper_allow_changes_html(site_keeper_allow_test_duty(array('areas' => array('records' => 'apply'), 'tier3' => array(WS_KEEPER_PUBLISH_NAME))));
	pg_assert_false(strpos($html, 'whatever “Jobs') !== false, 'with no place named the switch does hold it');
}

// The person who gives the right reads whether pages nobody listed count too.
function test_site_keeper_allow_after_the_web_names_the_pages_its_search_finds()
{
	eval('namespace PgKeeperAllowWebTest; function ws_ai_web_offered() { return $GLOBALS["site_keeper_allow_test_offered"]; } ' . pg_test_function_source('ws_keeper_allow_changes_html'));
	$says = function ($search, $offered) {
		$GLOBALS['site_keeper_allow_test_offered'] = $offered;

		return strpos(\PgKeeperAllowWebTest\ws_keeper_allow_changes_html(site_keeper_allow_test_duty(array('after_web' => true, 'web_search' => $search))), 'or pages I found by searching the web') !== false;
	};

	pg_assert_same(array(true, false, false), array($says(true, true), $says(false, true), $says(true, false)), 'a duty that searches, where the site offers it');
	unset($GLOBALS['site_keeper_allow_test_offered']);
}

// What the check of the sources cannot promise stands where the right is given, and there alone.
function test_site_keeper_allow_after_the_web_says_what_its_check_may_miss()
{
	$limit = h(lang('A statement that stands in one source alone can go on the site even where it is wrong or steered: I stop the steering I recognise, and I do not recognise all of it.'));
	$at = function ($duty) use ($limit) {
		return substr_count(ws_keeper_allow_changes_html(site_keeper_allow_test_duty($duty)), $limit);
	};

	pg_assert_same(array(1, 0), array($at(array('after_web' => true, 'publish' => true)), $at(array('publish' => true))));
}

// What it does after words from outside too stands under that switch, each
// entry with its values and a switch that takes it away.
function test_site_keeper_allow_shows_each_single_change_with_a_switch()
{
	$duty = site_keeper_allow_test_duty(array('areas' => array('products' => 'apply'), 'tier3' => array('product.update.enabled'), 'alone' => array(
		array('name' => 'product.update.enabled', 'values' => array(false), 'words' => 'take "it" off sale'),
		array('name' => 'stock.update.quantity', 'from' => 0, 'to' => 500, 'words' => 'between 0 and 500'))));
	$card = ws_keeper_allow_duty_html(array('id' => 1, 'role' => 0), $duty, 'Writer');
	$html = ws_keeper_allow_alone_html($duty);

	pg_assert_contains($html, $card);
	pg_assert_contains(h(ws_keeper_alone_head($duty)), $html);
	pg_assert_true(strpos($card, 'data-on="outside_texts"') < strpos($card, 'data-off="alone"'), 'under the switch it goes with');
	preg_match_all('/ checked data-off="alone" data-name="([^"]+)">/', $html, $found);
	pg_assert_same(array('product.update.enabled', 'stock.update.quantity'), $found[1], 'on, as the duty asks for it');

	foreach ($duty['alone'] as $entry) {
		pg_assert_contains(h(ws_keeper_alone_text($entry)), $html);
		pg_assert_contains(h($entry['words']), $html);
	}

	pg_assert_same('', ws_keeper_allow_alone_html(site_keeper_allow_test_full()), 'nothing where there is no list');
	pg_assert_contains("kind === 'alone'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/site_keeper.js'), 'and the script sends its name');
}

function test_site_keeper_allow_a_duty_that_only_looks_says_so()
{
	$looks = site_keeper_allow_test_duty(array('areas' => array('products' => 'read')));
	$proposes = site_keeper_allow_test_duty(array('areas' => array('products' => 'propose')));

	pg_assert_same('', ws_keeper_allow_changes_html($looks));
	pg_assert_contains(h(lang('Nothing. I only look and tell you.')), ws_keeper_allow_duty_html(array('id' => 1), $looks, 'W'));
	pg_assert_contains(h(lang('Nothing by myself.')), ws_keeper_allow_duty_html(array('id' => 1), $proposes, 'W'));
	pg_assert_contains(h(lang('What I propose, and you decide')), ws_keeper_allow_duty_html(array('id' => 1), $proposes, 'W'));
	pg_assert_same(array(0, 1), array(substr_count(ws_keeper_allow_duty_html(array('id' => 1), $looks, 'W'), 'theme-warning'), substr_count(ws_keeper_allow_duty_html(array('id' => 1), array('fits' => false) + $looks, 'W'), 'theme-warning')), 'one that does not fit the day says so');
}

function test_site_keeper_allow_says_what_is_never_allowed()
{
	$html = ws_keeper_allow_never_html();

	foreach (ws_keeper_never_topics() as $label) {
		pg_assert_contains(h($label), $html);
	}
}

// The real action over stand-ins: what reaches ws_keeper_allow().
function test_site_keeper_allow_sends_on_only_what_was_shown()
{
	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); $calls = array();' . "\n" . <<<'PHP'
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function h($text) { return $text; }
function say($name, $what) { $GLOBALS['calls'][] = array($name, $what); }
function ws_action_ok($data) { return array('ok' => $data); }
function ws_action_error($message) { return array('error' => $message); }
function ws_site_keeper() { return array('living' => true); }
function ws_keeper_proposal($keeper, $mark, $now) { return ($mark === 'm1') ? array('plan' => array('assistant' => 'ai', 'report_to' => array('a@example.test'), 'report_channel' => 5, 'duties' => array(array('key' => 'a1', 'name' => 'One', 'can' => true), array('key' => 'b2', 'name' => 'Two', 'can' => false)))) : null; }
function ws_keeper_plan_narrow($plan, $off) { $plan['duties'] = array_values(array_filter($plan['duties'], function ($duty) use ($off) { return ($off['duties'][$duty['key']] ?? null) !== true; })); return $plan; }
function ws_scheduled_draft_addresses($list) { return array_values(array_filter($list, function ($one) { return strpos($one, '@') !== false; })); }
function ws_scheduled_draft_int($value) { return (int) $value; }
function ws_site_keeper_channel_refusal($viewer, $id) { return ($id > 0) ? '' : 'no channel'; }
function ws_site_keeper_channel_assistant_refusal($assistant, $id) { return ($id === 9) ? 'not in it' : ''; }
function ws_keeper_propose($viewer, $plan, $now) { say('propose', array($plan['report_to'], $plan['report_channel'], count($plan['duties']))); return array('ok' => true, 'error' => '', 'mark' => 'm2'); }
function ws_model_agent_id_of($key) { return 0; }
function ws_keeper_publish_day_large($value) { return $value === '99999999999999999999'; }
function ws_keeper_lists($viewer, $assistant, $model) { return array(); }
function ws_keeper_allow($viewer, $mark, $off, $lists, $now, $trial, $on, $whole) { $GLOBALS['whole'][] = $whole; say('allow', array($mark, $off, $trial, $on)); return $GLOBALS['answer']; }
function ws_keeper_setup_card_html($title, $help, $body, $foot) { return $body; }
function ws_keeper_page_chosen($viewer, $plan, $sent, $off) { return array('plan' => (($sent === 'one') ? array('page' => 7) : array()) + $plan, 'off' => $off, 'error' => ($sent === 'bad') ? 'no such page' : ''); }
PHP
	. "\n" . preg_replace('/^<\?php|^\s*require_once\([^;]*\);$/m', '', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allow.php')) . "\n" . <<<'PHP'
$fine = array('ok' => true, 'error' => '', 'stopped' => array());
$run = function ($request, $answer) { $GLOBALS['calls'] = array(); $GLOBALS['answer'] = $answer; return array(ws_keeper_allow_action(array('id' => 1), $request, 1000), $GLOBALS['calls']); };
$good = array('mark' => 'm1', 'off' => array('duties' => array('a1' => array('publish' => true))), 'on' => array('a1'), 'trial' => true, 'report_to' => 'a@example.test', 'channel_id' => '5', 'plan' => array('mine'));
echo json_encode(array(
	'old'     => $run(array('mark' => 'm0') + $good, $fine),
	'shape'   => $run(array('mark' => array('m1')) + $good, $fine),
	'none'    => $run(array('off' => array('duties' => array('a1' => true))) + $good, $fine),
	'typo'    => $run(array('report_to' => 'a@example.test, b') + $good, $fine),
	'nobody'  => $run(array('report_to' => ' ') + $good, $fine),
	'channel' => $run(array('channel_id' => 0) + $good, $fine),
	'not_in'  => $run(array('channel_id' => 9) + $good, $fine),
	'good'    => $run($good, $fine),
	'large'   => $run(array('off' => array('duties' => array('a1' => array('publish_day' => '99999999999999999999')))) + $good, $fine),
	'large_off' => $run(array('off' => array('duties' => array('b2' => array('publish_day' => '99999999999999999999')))) + $good, $fine),
	'page'    => $run(array('pages' => 'bad') + $good, $fine),
	'chosen'  => $run(array('pages' => 'one') + $good, $fine),
	'moved'   => $run(array('report_to' => 'a@example.test, c@example.test', 'channel_id' => 6) + $good, array('ok' => false, 'error' => 'later')),
	'stopped' => $run($good, array('stopped' => array('a1' => 'why')) + $fine),
	'whole'   => array_map(function ($more) use ($run, $good, $fine) { $GLOBALS['whole'] = array(); $run($more + $good, $fine); return $GLOBALS['whole']; }, array(array(), array('alone' => false), array('alone' => 'false'), array('alone' => 1), array('alone' => true))),
));
PHP
	);

	if ($ran === null) {
		return;
	}

	pg_assert_true(isset($ran['good']), substr((string) json_encode($ran), 0, 600));

	foreach (array('old', 'shape', 'none', 'typo', 'nobody', 'channel', 'not_in', 'large', 'page') as $case) {
		pg_assert_true(isset($ran[$case][0]['error']), $case);
		pg_assert_same(array(), $ran[$case][1], $case . ': nothing is proposed or allowed');
	}

	pg_assert_true(isset($ran['large_off'][0]['ok']), 'a number of a duty that is not started holds nothing up');
	pg_assert_same('Leave at least one duty on.', $ran['none'][0]['error'], 'one that cannot be done is no duty left on');
	pg_assert_same(array(array('ok' => array('url' => 'site_keeper.php')), array(array('allow', array('m1', array('duties' => array('a1' => array('publish' => true))), true, array('a1'))))), $ran['good']);
	pg_assert_same(array(array('propose', array(array('a@example.test', 'c@example.test'), 6, 2)), array('allow', array('m2', array('duties' => array('a1' => array('publish' => true))), true, array('a1')))), $ran['moved'][1], 'a new address is under the mark before it is allowed');
	pg_assert_same(array('mark' => 'm2', 'error' => 'later'), $ran['moved'][0], 'and the page goes on with the mark that is good now');
	pg_assert_same(array('propose', 'allow'), array_column($ran['chosen'][1], 0), 'a page to copy is under the mark before it is allowed');
	pg_assert_contains('why', $ran['stopped'][0]['ok']['html'], 'a duty that does not start is not told as started');
	pg_assert_same(array(array(false), array(false), array(false), array(false), array(true)), $ran['whole'], 'a step opened while the keeper only proposed is no yes to the work by itself');
	pg_assert_contains("(WS_SITE_KEEPER_ALONE ? ' data-alone' : '')", pg_test_function_source('ws_keeper_allow_html'), 'it stands beside the sentence it follows');
	pg_assert_contains("alone: plan.hasAttribute('data-alone')", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/site_keeper.js'));
}

// Said once, where such an assistant is given a duty that publishes.
function test_site_keeper_allow_an_outside_assistants_articles_wait()
{
	$post = site_keeper_allow_test_duty(array('areas' => array('records' => 'apply'), 'tier3' => array('form.update.complete')));
	$looks = site_keeper_allow_test_duty(array('areas' => array('products' => 'apply')));
	$html = ws_keeper_allow_agent_html('agent:3', array($looks, $post, site_keeper_allow_test_full()));

	pg_assert_same(1, substr_count($html, h(lang('This assistant works outside the site, which cannot see what it read. The articles and pages it writes wait for you on a card; you put each on the site with one press.'))));
	pg_assert_same(array('', '', ''), array(ws_keeper_allow_agent_html('agent:3', array($looks)), ws_keeper_allow_agent_html('ai', array($post)), ws_keeper_allow_agent_html('model:2', array($post))), 'no duty publishes, or the site sees what its writer read');
}

// A right to publish the duty asked for and did not get stands open.
function test_site_keeper_allow_a_withheld_right_to_publish_stands_open()
{
	$note = function ($code, $about) { return array('code' => $code, 'about' => $about); };
	$notes = array($note('site', 'after_web'), $note('words', 'publish'), $note('idle', 'products'), $note('place', 'after_web'));
	pg_assert_same(array($notes[0], $notes[3]), ws_keeper_allow_held($notes));

	$html = ws_keeper_allow_duty_html(array('id' => 1), site_keeper_allow_test_duty(array('areas' => array('products' => 'read'), 'notes' => array($notes[0], $notes[2]))), 'W');
	list($open, $fold) = explode('<details', $html, 2) + array('', '');
	pg_assert_contains(h(ws_keeper_note_text($notes[0])), $open);
	pg_assert_same(array(false, true), array(strpos($fold, h(ws_keeper_note_text($notes[0]))) !== false, strpos($fold, h(ws_keeper_note_text($notes[2]))) !== false), 'said once; the rest stays folded');
}

// The site looks at the addresses itself, so the two ends of a day are said.
function test_site_keeper_allow_says_what_following_the_news_costs()
{
	$says = function ($more) {
		return ws_keeper_allow_duty_html(array('id' => 1), array('tokens_run' => 57000, 'tokens_day' => 2736000) + site_keeper_allow_test_duty($more), 'W');
	};
	$line = h(lang(array('string' => 'A wake that finds nothing new costs nothing. One that does costs about {var:1} tokens, so a day costs up to {var:2} if every wake finds something.', 'vars' => array(pg_format_number(57000, 0), pg_format_number(2736000, 0)))));

	pg_assert_contains($line, $says(array('ready' => WS_KEEPER_NEWS)));
	pg_assert_same(false, strpos($says(array('ready' => 'blog')), $line), 'every other duty spends at each wake');
	pg_assert_contains(h(lang('Its share of the day, in percent')), $says(array('fits' => false)), 'the setting that raises the day is named as it stands there');
}

// A duty whose run may take the whole share says what becomes of the
// addresses it does not reach, under the site's own share and a lower one.
function test_site_keeper_allow_says_what_the_whole_share_means()
{
	$said = function ($duty, $day, $most = 300000) {
		return ws_keeper_allow_tokens_said($duty + site_keeper_allow_test_duty(array()), ($day === null) ? array() : array('day' => $day, 'run_tokens' => $most));
	};
	$news = array('web' => array('https://example.com/a'), 'tokens_run' => 300000, 'fits' => true);
	$whole = lang('This duty asks for the whole of the keeper\'s share of the day, so it begins only on a day when nothing of it is used yet.');
	$rest = lang('Where the tokens do not reach, the last addresses are not checked that day, and nothing of them is published.');
	$over = lang('One run of this duty needs more tokens than the keeper\'s whole share of the day, so it does not begin by itself. “Its share of the day, in percent” on the Site keeper\'s page raises that.');

	pg_assert_same($whole . ' ' . $rest, $said($news, 300000));
	pg_assert_same($over, $said($news, 100000), 'a share a person made lower');
	pg_assert_same($over, $said(array('fits' => false) + $news, 100000), 'one sentence, not two that disagree');
	pg_assert_same($rest, $said($news, 900000), 'a day with more in it: the run\'s own most still ends it');
	pg_assert_same($whole, $said(array('web' => array()) + $news, 300000), 'a duty that reads no address');
	pg_assert_same('', $said(array('tokens_run' => 57000) + $news, 300000));
	pg_assert_same('', $said($news, null), 'nothing is known of the day');
	pg_assert_contains('not run every time', $said(array('tokens_run' => 57000, 'fits' => false) + $news, 100000));
	pg_assert_contains(h($whole . ' ' . $rest), ws_keeper_allow_duty_html(array('id' => 1), $news + site_keeper_allow_test_duty(array()), 'W', null, false, array(), array('day' => 300000, 'run_tokens' => 300000)));
}

// While the keeper does nothing by itself no line of the card promises that
// it does, and every right it holds is still named, as one it proposes with.
function test_site_keeper_allow_card_while_it_only_proposes()
{
	$duty = array('after_web' => true, 'at_night' => true) + site_keeper_allow_test_full();
	$card = ws_keeper_allow_duty_html(array('id' => 1, 'role' => 0), $duty, 'Writer', null, true);

	foreach (array('What I do by myself', 'I change them at once, without asking you. Off: I propose and you decide.', 'How many I publish by myself in a day',
		'May change the site, answer and publish after reading from outside', 'What I also do after reading from outside') as $promise) {
		pg_assert_same(false, strpos($card, h(lang($promise))), $promise);
	}

	pg_assert_same(false, strpos($card, 'data-off="areas"'));

	foreach (array('products', 'page_new', 'comments', 'publish', 'product.update.price', 'product.delete') as $name) {
		pg_assert_contains(h(ws_keeper_named($name)), $card, $name . ' is named');
	}

	pg_assert_same(4, substr_count($card, 'data-touch="'), 'what it leaves alone is still theirs to say');
	pg_assert_same('propose', ws_keeper_duty_proposing($duty)['areas']['products']);
	pg_assert_same('read', ws_keeper_duty_proposing($duty)['areas']['files']);
	pg_assert_contains('$rehearsed[$duty[\'key\']] ?? null, !WS_SITE_KEEPER_ALONE, ', pg_test_function_source('ws_keeper_allow_html'));
}

function test_site_keeper_allow_new_rights_while_it_only_proposes()
{
	$asks = array(
		array('duty' => 'A', 'code' => 'level', 'about' => 'products', 'to' => 'apply'),
		array('duty' => 'A', 'code' => 'publish', 'about' => '', 'to' => ''),
		array('duty' => 'A', 'code' => 'after_web', 'about' => '', 'to' => ''),
		array('duty' => 'A', 'code' => 'at_night', 'about' => '', 'to' => ''),
		array('duty' => 'A', 'code' => 'tier3', 'about' => 'product.delete', 'to' => ''),
		array('duty' => 'A', 'code' => 'duty', 'about' => '', 'to' => ''),
	);

	pg_assert_same($asks, ws_keeper_asks_shown($asks, false));
	pg_assert_same(array(array('products', 'propose'), array('publish', 'propose'), array('product.delete', 'propose'), array('', '')),
		array_map(function ($item) { return array($item['about'], $item['to']); }, ws_keeper_asks_shown($asks, true)));
}
