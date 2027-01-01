<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the words an article of the Site keeper has in common with its
 * sources (includes/workspace/site_keeper_own_words.php): what counts as a
 * run, what a quotation takes out, how often the writer is sent back, and
 * what waits for a person.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_own_words.php');
require_once(__DIR__ . '/helpers/php_run.php');

/** Numbered words, so that each run has one place alone. */
function site_keeper_own_words_test_words($from, $to, $word = 'boat')
{
	return implode(' ', array_map(function ($n) use ($word) {
		return $word . $n;
	}, range($from, $to)));
}

/** The longest run, 0 for none of 15 words or more, null where it could not be read. */
function site_keeper_own_words_test_longest($texts, $source, $before = array())
{
	$read = true;
	$runs = ws_keeper_own_words_runs((array) $texts, (array) $source, $before, $read);

	return $read ? ($runs ? $runs[0]['words'] : 0) : null;
}

function test_site_keeper_own_words_counts_fifteen_in_a_row()
{
	$source = site_keeper_own_words_test_words(1, 40);
	$of = function ($from, $to) { return 'The harbour says ' . site_keeper_own_words_test_words($from, $to) . ' from today on.'; };
	pg_assert_same(0, site_keeper_own_words_test_longest($of(5, 18), $source), 'fourteen');
	pg_assert_same(15, site_keeper_own_words_test_longest($of(5, 19), $source));
	pg_assert_same(34, site_keeper_own_words_test_longest($of(5, 38), $source));
	pg_assert_same(0, site_keeper_own_words_test_longest($of(1, 10) . ' ' . site_keeper_own_words_test_words(12, 25), $source), 'one word left out parts the run');
	pg_assert_same(0, site_keeper_own_words_test_longest($of(1, 15), array(site_keeper_own_words_test_words(1, 8), site_keeper_own_words_test_words(9, 20))), 'no run goes over two sources');
	pg_assert_same(0, site_keeper_own_words_test_longest('', $source));
	pg_assert_same(0, site_keeper_own_words_test_longest($of(1, 30), array()));

	$runs = ws_keeper_own_words_runs(array($of(1, 15) . ' Then ' . site_keeper_own_words_test_words(20, 38) . '.'), array($source));
	pg_assert_same(array(19, 15), array_column($runs, 'words'), 'each run is named, the longest first');
	pg_assert_same(site_keeper_own_words_test_words(20, 38), $runs[0]['text']);
}

function test_site_keeper_own_words_letter_case_punctuation_and_tags_count_for_nothing()
{
	$source = 'The new ferry leaves the harbour at 7.30, costs 1,500 and stops at the old lighthouse; it isn\'t full.';
	pg_assert_same(19, site_keeper_own_words_test_longest('THE NEW FERRY leaves the harbour: at 7.30 costs 1,500 (and stops at the old lighthouse) it isn’t full', $source));
	pg_assert_same(19, site_keeper_own_words_test_longest('<p>The new <b>fer</b>ry leaves<br>the&nbsp;harbour at 7.30,</p><p>costs 1,500 and stops <a href="/x">at the old</a></p><ul><li>light&shy;house; it isn&rsquo;t full</li></ul>', $source), 'over tags, entities and paragraphs');
	pg_assert_same(19, site_keeper_own_words_test_longest(array('The new ferry leaves the harbour', 'at 7.30, costs 1,500 and stops', 'at the old lighthouse; it isn\'t full.'), $source), 'over the fields of one article');
	pg_assert_same(0, site_keeper_own_words_test_longest('The new ferry leaves the harbour at 8.30, costs 1,500 and stops at the old lighthouse', $source), 'another figure is another word');
	pg_assert_same(19, site_keeper_own_words_test_longest('<!-- a --><p title="a > b">x</p>The new ferry leaves the harbour at 7.30, costs 1,500 <!-- x --> and stops at the old lighthouse; it isn\'t full', $source));
}

function test_site_keeper_own_words_turkish_letters()
{
	$source = 'İstanbul\'daki ılık su hattı, IŞIK Vapuru\'nun yeni iskelesine on iki dakikada bir kalkan seferlerle bu yıl bağlandı.';
	pg_assert_same(16, site_keeper_own_words_test_longest('istanbul’daki ILIK SU HATTI ışık vapuru’nun YENİ İSKELESİNE on iki dakikada bir kalkan seferlerle bu yıl', $source));
	pg_assert_same(16, site_keeper_own_words_test_longest("i\u{0307}stanbul'daki ılık su hattı ışık vapuru'nun yeni iskelesine on iki dakikada bir kalkan seferlerle bu yıl", $source), 'a dot written apart');
	pg_assert_same(0, site_keeper_own_words_test_longest('The warm water line in Istanbul now reaches the new pier of the ferry, which leaves every twelve minutes, this year.', $source), 'another language has no run');
}

function test_site_keeper_own_words_a_quotation_is_left_out_in_every_language()
{
	$words = site_keeper_own_words_test_words(1, 20);

	foreach (array('“%s”', '„%s“', '„%s”', '«%s»', '« %s »', '»%s«', '‘%s’', '‚%s‘', '‹%s›', '"%s"', "'%s'", '”%s”', '「%s」', '&ldquo;%s&rdquo;', '&quot;%s&quot;', '&laquo;&nbsp;%s&nbsp;&raquo;', '&#8222;%s&#8220;', '<q>%s</q>', '<blockquote><p>%s</p></blockquote>', '<blockquote>One.<blockquote>%s</blockquote></blockquote>') as $mark) {
		$quoted = sprintf($mark, $words);
		pg_assert_same(0, site_keeper_own_words_test_longest('<p>The port said: ' . $quoted . ', and left.</p>', $words), $mark);
		pg_assert_same(20, site_keeper_own_words_test_longest('<p>The port said: ' . $quoted . ', and left. ' . $words . '</p>', $words), $mark . ': what stands after it counts');
	}

	pg_assert_same(0, site_keeper_own_words_test_longest('“Two boats ‘' . $words . '’ left”', $words), 'a quotation in a quotation');
}

function test_site_keeper_own_words_a_mark_not_closed_takes_nothing_out()
{
	$words = site_keeper_own_words_test_words(1, 20);

	foreach (array('“', '„', '«', '»', '‘', '‚', '"', "'", '”', '’', '&ldquo;', '<q>', '<blockquote>', '</blockquote>', '</q>') as $mark) {
		pg_assert_same(20, site_keeper_own_words_test_longest('<p>It said ' . $mark . $words . '.</p><p>Nothing more.</p>', $words), $mark);
		pg_assert_same(20, site_keeper_own_words_test_longest('<p>It said ' . $mark . 'so.</p><p>' . $words . '</p>', $words), $mark . ' in the paragraph before');
	}

	pg_assert_same(20, site_keeper_own_words_test_longest('<p>It said “so.</p><p>' . $words . '”</p>', $words), 'closed in another paragraph');
	pg_assert_same(20, site_keeper_own_words_test_longest('The 5" pipe ' . $words . ' and the 6" one', $words), 'inches are no quotation');
	pg_assert_same(20, site_keeper_own_words_test_longest("The boat's crew " . $words . ' and the dogs\' tails', $words), 'nor is an apostrophe');
	pg_assert_same(20, site_keeper_own_words_test_longest(array('It said “so', $words . '”'), $words), 'nor does a mark reach into the next field');
}

function test_site_keeper_own_words_languages_written_without_spaces()
{
	$letters = function ($from, $count) { return implode('', array_map(function ($n) { return mb_convert_encoding('&#' . $n . ';', 'UTF-8', 'HTML-ENTITIES'); }, range($from, $from + $count - 1))); };
	$source = @$letters(0x4E00, 60);
	pg_assert_same(0, site_keeper_own_words_test_longest('港' . mb_substr($source, 5, 24) . '港', $source), '24 letters');
	pg_assert_same(15, site_keeper_own_words_test_longest('港' . mb_substr($source, 5, 25) . '港', $source), '25 letters stand for 15 words');
	pg_assert_same(mb_substr($source, 5, 30), ws_keeper_own_words_runs(array('港' . mb_substr($source, 5, 30)), array($source))[0]['text']);
	$thai = str_repeat('เรือข้ามฟากใหม่', 1) . 'ออกจากท่าเรือเวลาเจ็ดโมงเช้าและจอดที่ประภาคารเก่าทุกวัน';
	pg_assert_true(site_keeper_own_words_test_longest($thai, $thai) >= 15, 'Thai');
	pg_assert_same(0, site_keeper_own_words_test_longest('「' . $source . '」と', $source));
}

function test_site_keeper_own_words_only_what_this_run_wrote_counts()
{
	$words = site_keeper_own_words_test_words(1, 60);
	$old = '<p>' . site_keeper_own_words_test_words(1, 20) . '</p>';
	pg_assert_same(0, site_keeper_own_words_test_longest($old . '<p>A new line of its own.</p>', $words, array($old)));
	pg_assert_same(18, site_keeper_own_words_test_longest($old . '<p>Added: ' . site_keeper_own_words_test_words(30, 47) . '</p>', $words, array($old)));
}

// A long official name counts like any other fifteen words: a person looks.
function test_site_keeper_own_words_a_long_name_is_a_run_too()
{
	$name = 'Regulation of the Ministry of Ports and Inland Waterways on the Safe Carriage of Passengers and Vehicles by Ferry';
	pg_assert_same(20, site_keeper_own_words_test_longest('It rests on the ' . $name . '.', 'The ' . $name . ' enters into force.'));
}

function test_site_keeper_own_words_what_cannot_be_read_is_not_clean()
{
	pg_assert_same(null, site_keeper_own_words_test_longest("A broken \xC3 letter", site_keeper_own_words_test_words(1, 20)));
	pg_assert_same(null, site_keeper_own_words_test_longest('An article.', site_keeper_own_words_test_words(1, 20) . " \xC3"));
}

function test_site_keeper_own_words_the_largest_article_is_read_to_its_end()
{
	$out = pg_test_php_run('
		define("PG_FUNCTIONS_DIR", $pg_dir); define("PG_TEST_RUNNER", 1);
		require $pg_dir . "/includes/workspace/site_keeper_own_words.php";
		ini_set("pcre.backtrack_limit", "1000000");
		$words = function ($from, $to) { return implode(" ", array_map(function ($n) { return "boat" . $n; }, range($from, $to))); };
		$source = array(); for ($n = 0; $n < 100; $n++) { $source[] = $words($n * 130, $n * 130 + 129); }
		$out = array(); $times = array();
		foreach (array("plain" => "<p>" . $words(20000, 60000) . "</p>", "marks" => str_repeat("\" \u{201D}a \u{201C}b \'c \u{00AB} <q> ", 10000), "signs" => str_repeat("<a <", 60000), "opens" => str_repeat("<blockquote>", 30000), "blanks" => str_repeat(" \n\t", 100000) . ".", "same" => str_repeat("boat1 ", 40000)) as $name => $text) {
			// What the text before this one left behind is not this one\'s.
			$runs = null; gc_mem_caches();
			$read = true; $at = microtime(true);
			$runs = ws_keeper_own_words_runs(array($text . "<p>" . $words(1, 20) . "</p>"), $source, array(), $read);
			$out[$name] = array($read, $runs[0]["words"] ?? 0); $times[$name] = microtime(true) - $at;
		}
		echo json_encode(array($out, max($times), memory_get_peak_usage(true) / 1048576, $times));');

	if ($out === null) {
		return;
	}

	foreach ($out[0] ?? array('run' => $out) as $name => $one) {
		pg_assert_same(array(true, 20), $one, $name);
	}

	pg_assert_true($out[1] < 5, 'seconds: ' . json_encode($out[3]));
	pg_assert_true($out[2] < 100, 'megabytes: ' . $out[2]);
}

function test_site_keeper_own_words_what_the_writer_was_shown()
{
	$sources = ws_keeper_own_words_sources(array(array('read_facts' => array(
		array('fact' => 'The reader\'s words.', 'quote' => 'the fare rises', 'sentence' => "Today the fare rises.\nAgain the fare rises.", 'before' => 'Not shown.'),
		array('fact' => 'x', 'quote' => 'whole', 'sentence' => '')), 'source_pictures' => array('s1' => array('url' => 'u', 'alt' => 'A ferry at the pier'), 's2' => array('url' => 'v'))), null));
	pg_assert_same(array('' => array('the fare rises whole', 'Today the fare rises. Again the fare rises. whole', 'A ferry at the pier')), $sources);

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_source_picture.php');
	$list = ws_source_pictures_add(array(), array(array('url' => 'u', 'alt' => 'A ferry'), array('url' => 'v', 'alt' => str_repeat('a ferry ', 10))), 'p')['list'];
	pg_assert_same(array(false, true), array(isset($list['s1']['alt']), isset($list['s2']['alt'])), 'a description too short to matter is not kept');

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_news_read.php');
	pg_assert_contains('Never take 15 words or more in a row from a source', ws_keeper_source_short(), 'the writer is told the rule');
}

// The reader splits a long sentence into several quotes: a copy that goes over their border is one run.
function test_site_keeper_own_words_quotes_of_one_address_are_joined()
{
	$fact = function ($from, $to, $url = 'a', $sentence = '') { return array('url' => $url, 'quote' => site_keeper_own_words_test_words($from, $to), 'sentence' => $sentence); };
	$longest = function ($facts, $from, $to, $more = array()) { return site_keeper_own_words_test_longest(site_keeper_own_words_test_words($from, $to), ws_keeper_own_words_sources(array_merge(array(array('read_facts' => $facts)), $more))); };
	pg_assert_same(30, $longest(array($fact(1, 10), $fact(11, 20), $fact(21, 30)), 1, 30));
	pg_assert_same(20, $longest(array($fact(1, 10), $fact(90, 99, 'b'), $fact(11, 20)), 1, 20), 'another address between them parts nothing');
	pg_assert_same(20, $longest(array($fact(1, 10)), 1, 20, array(array('read_facts' => array($fact(11, 20))))), 'read by two runs');
	pg_assert_same(0, $longest(array($fact(1, 10), $fact(11, 20, 'b')), 1, 20), 'two addresses are not joined');
	$whole = site_keeper_own_words_test_words(1, 30);
	pg_assert_same(30, $longest(array($fact(1, 14, 'a', $whole), $fact(10, 24, 'a', $whole)), 1, 30), 'quotes that overlap hide no run of their sentence');
	pg_assert_same(40, $longest(array($fact(1, 14, 'a', $whole), $fact(31, 40)), 1, 40), 'a sentence and the quote after it');
}

// Of one source 300 characters may be quoted in an article, all its quotations together. Each of these words has seven with its space.
function test_site_keeper_own_words_what_is_quoted_beyond_the_limit_counts()
{
	$words = 'site_keeper_own_words_test_words';
	$source = array('a' => array($words(10, 99), $words(20, 60)), 'b' => array($words(10, 99, 'pier')));
	$runs = function ($text, $before = array()) use ($source) { return array_map(function ($run) { return array($run['words'], $run['quoted']); }, ws_keeper_own_words_runs((array) $text, $source, $before)); };
	pg_assert_same(array(), $runs('It said “' . $words(10, 52) . '”.'), '300');
	pg_assert_same(array(array(43, 301)), $runs('It said “' . $words(10, 52) . '.”'), '301');
	pg_assert_same(array(array(50, 349)), $runs('It said “' . $words(10, 59) . '”.'), 'one that passes the limit is measured whole');
	pg_assert_same(array(array(20, 418)), $runs('It said “' . $words(10, 49) . '”, and then “' . $words(60, 79) . '”.'), 'the first fills the room');
	pg_assert_same(array(array(60, 418)), $runs('<blockquote>' . $words(10, 54) . '</blockquote><p>“' . $words(55, 69) . '”</p>'), 'neighbours beyond it make one run, and no mark parts them');
	pg_assert_same(array(array(40, 544)), $runs(implode(' ', array_map(function ($n) use ($words) { return '“' . $words($n, $n + 4) . '”'; }, range(10, 85, 5)))), 'cut into short ones');
	pg_assert_same(array(), $runs('“' . $words(10, 49) . '” and “' . $words(10, 49, 'pier') . '”'), 'two sources have each their room');
	pg_assert_same(array(), $runs('“' . $words(10, 99, 'crane') . '” and “' . $words(10, 49) . '”'), 'words of nowhere take none of it');
	pg_assert_same(array(array(20, 0)), $runs('“' . $words(10, 49) . '” Then ' . $words(60, 79)), 'plain words beside a short quotation');
	pg_assert_same(array(array(20, 418)), $runs(array('“' . $words(10, 49) . '”', '“' . $words(60, 79) . '”')), 'over the fields');
	$long = '“' . $words(10, 59) . '”';
	pg_assert_same(array(), $runs($long . ' More.', array($long)), 'it stood there before');
	pg_assert_same(array(array(20, 488)), $runs('“' . $words(70, 89) . '” ' . $long, array($long)), 'what stood there takes the room first');
	pg_assert_same(array(array(24, 335)), array_slice($runs('“' . $words(10, 33) . ' crane ' . $words(35, 58) . '”'), 0, 1), 'a changed word hides no quotation');
}

function test_site_keeper_own_words_a_title_is_the_same()
{
	$same = function ($title, $of) { return ws_keeper_own_words_title_same(array('Something else', $title), array($of)); };

	foreach (array(array('New Ferry From June', 'new ferry from june'), array('  New  ferry', "New ferry\u{00A0} "), array('New ferry!', 'New ferry'), array('IŞIKLI İSKELE AÇILDI', 'ışıklı iskele açıldı.'), array('Ports &amp; boats', 'Ports & boats'), array('“New ferry”…', '“New ferry')) as $two) {
		pg_assert_same(true, $same($two[0], $two[1]), $two[0]);
	}

	foreach (array(array('New ferry', 'New ferry | The Port'), array('New, ferry', 'New ferry'), array('New ferries', 'New ferry'), array('...', '!'), array('', '')) as $two) {
		pg_assert_same(false, $same($two[0], $two[1]), $two[0]);
	}

	$kept = ws_keeper_own_words_titles_kept(array('read_titles' => array('Old')), array("  The port opens \nMore text", '', 'Old', "The port opens\n"));
	pg_assert_same(array('Old', 'The port opens'), $kept['read_titles']);
}

function test_site_keeper_own_words_a_pages_titles()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_outside.php');
	$page = "<html><head><meta charset=\"windows-1254\"><title>A\xFE\xE7\xFD | The Port</title></head><body><h1 class=\"x\">A <b>new</b><br>ferry &amp; pier</h1><h2>More</h2><h1> </h1></body></html>";
	pg_assert_same(array('Aşçı | The Port', 'A new ferry & pier'), ws_assist_outside_titles($page, 'text/html'));
	pg_assert_same(array(), ws_assist_outside_titles($page, 'text/plain'));
	pg_assert_same(array(), ws_assist_outside_titles('<p>No title</p>', 'text/html'));
}

function test_site_keeper_own_words_the_titles_read_are_kept_on_both_ways()
{
	pg_assert_contains("'titles' => ws_assist_outside_titles(\$body, \$type)", pg_test_function_text('includes/workspace/assist_outside.php', 'ws_assist_outside_fetch'));

	foreach (array('site_keeper_news_read.php' => 'ws_keeper_source_read', 'site_keeper_research_run.php' => 'ws_keeper_research_told') as $file => $function) {
		pg_assert_contains('ws_keeper_own_words_titles_kept(', pg_test_function_text('includes/workspace/' . $file, $function));
	}
}

function test_site_keeper_own_words_reads_the_texts_of_a_change()
{
	$read = true;
	pg_assert_same(array('A title', '<p>x</p>', 'y'), ws_keeper_own_words_texts(array('title' => 'A title', 'complete' => true, 'folder' => 4, 'values' => '{"body":"<p>x</p>","n":{"a":"y"}}'), $read));
	pg_assert_same(true, $read);
}

/**
 * Runs $script with the functions that ask the site replaced: $w holds the
 * job's config, the steps and the tokens of its request, and what stands in
 * the record; log() gives the lines written.
 */
function site_keeper_own_words_test_run($script)
{
	return pg_test_php_run('
		define("PG_FUNCTIONS_DIR", $pg_dir); define("PG_TEST_RUNNER", 1);
		require ' . var_export(__DIR__ . '/helpers/function_text.php', true) . ';
		$w = array("config" => array(), "steps" => 4, "left" => 100000, "stored" => null, "row" => array("status" => "pending", "error" => ""), "log" => array());
		function ws_assist_job($id) { return array("id" => $id, "config" => json_encode($GLOBALS["w"]["config"])); }
		function ws_assist_config_change($id, $change) { $GLOBALS["w"]["config"] = $change($GLOBALS["w"]["config"]); return empty($GLOBALS["w"]["stuck"]); }
		function ws_assist_log($id, $kind, $values) { $GLOBALS["w"]["log"][] = array($kind, $values["why"], $values["words"] ?? ($values["own_words"] ?? null)) + (isset($values["title"]) ? array(3 => $values["title"]) : array()) + (empty($values["quoted"]) ? array() : array(4 => $values["quoted"])); }
		function db_item($sql) { return (strpos($sql, "ws_ai_requests") !== false) ? array("ai_steps" => $GLOBALS["w"]["steps"], "tokens_in" => 30000, "tokens_out" => 10000) : $GLOBALS["w"]["row"]; }
		function db_items($sql) { return array_map(function ($text) { return array("data" => $text); }, (array) $GLOBALS["w"]["stored"]); }
		function db_q($sql, $values) { $GLOBALS["w"]["row"]["error"] = $values[0]; }
		function ws_message_touch($id) { }
		function ws_ai_request_turns($row, $state) { return 12; }
		function ws_keeper_run_left($job, $now) { return $GLOBALS["w"]["left"]; }
		function ws_ai_fields_sent($args) { return $args["fields"]; }
		function ws_ai_chain_steps($chain) { return $chain; }
		function ws_keeper_held_act($change) { return (($change["record_type"] === "page_publish") || (strpos($change["fields"], "complete") !== false)) ? "publish" : ""; }
		function ws_keeper_facts_jobs($job, $changes) { return $GLOBALS["w"]["jobs"] ?? array(array("config" => $GLOBALS["w"]["config"])); }
		function ws_keeper_why_said($why) { return $why . "."; }
		function ws_keeper_change_texts($fields) { return implode("\n", array_filter($fields, "is_string")); }
		function ws_keeper_elements_cut($text) { return $text; }
		require $pg_dir . "/includes/workspace/site_keeper_reading.php";
		eval("?>" . preg_replace("/^\s*require_once\(.*$/m", "", file_get_contents($pg_dir . "/includes/workspace/site_keeper_own_words.php")));
		$words = function ($from, $to) { return implode(" ", array_map(function ($n) { return "boat" . $n; }, range($from, $to))); };
		$facts = array("read_facts" => array(array("fact" => "x", "quote" => $words(1, 40), "sentence" => "")));
		$call = function ($text, $type = "record_new", $id = 0) { return ws_keeper_own_words_refused(array("id" => 1), array(), "propose_change", array("type" => $type, "id" => $id, "fields" => array("body" => $text))); };
		$change = function ($to, $type = "record_new", $action = "create", $from = null) { return array("id" => 7, "message_id" => 1, "record_type" => $type, "action" => $action, "record_id" => 9, "fields" => json_encode(array(array("name" => "body", "from" => $from, "to" => $to)))); };
		' . $script . ' echo json_encode($out);');
}

function test_site_keeper_own_words_the_writer_is_sent_back_once()
{
	$out = site_keeper_own_words_test_run('
		$out["no source"] = $call($words(1, 30));
		$w["config"] = $facts;
		$out["own"] = $call("A text of its own.");
		$w["steps"] = 10; $out["no turn"] = $call($words(1, 30)); $w["steps"] = 9; $w["left"] = 8000; $out["no tokens"] = $call($words(1, 30)); $w["left"] = 100000;
		$w["stuck"] = true; $out["not kept"] = $call($words(1, 30)); $w["stuck"] = false; $w["config"] = $facts; $w["log"] = array();
		$out["first"] = $call("Here " . $words(3, 20) . "."); $out["second"] = $call($words(1, 30)); $out["log"] = $w["log"];
		$w["stored"] = array($words(1, 30)); $out["stood there"] = $call($words(1, 30) . " more", "form", 9);
		$w["stored"] = array("other"); $out["a record"] = $call($words(1, 30), "form", 9) !== ""; $out["once more"] = $call($words(1, 30), "form", 9);
		$titled = array("read_titles" => array("The Port Opens"));
		$w["config"] = $titled; $w["log"] = array(); $out["title"] = $call("the port opens."); $out["title again"] = $call("the port opens."); $out["title log"] = $w["log"];
		$w["config"] = $facts + $titled; $w["log"] = array(); $out["both"] = ws_keeper_own_words_refused(array("id" => 1), array(), "propose_change", array("type" => "record_new", "fields" => array("name" => "The port opens", "body" => $words(1, 20) . ". Then " . $words(25, 40)))); $out["both log"] = $w["log"]; $out["both again"] = $call($words(1, 30));
		$w["config"] = $facts; $w["log"] = array(); $out["long"] = $call("It said “" . $words(1, 40) . " " . $words(1, 20) . "”"); $out["long log"] = $w["log"];
		$w["config"] = $facts; $call($words(1, 30)); $w["stored"] = array("other"); $call($words(1, 30), "form", 9);
		$out["a task"] = $call($words(1, 30), "task");
		$out["marks"] = $w["config"]["own_words_back"];');

	if ($out === null) {
		return;
	}

	foreach (array('no source', 'own', 'no turn', 'no tokens', 'not kept', 'second', 'stood there', 'once more', 'a task', 'title again', 'both again') as $goes) {
		pg_assert_same('', $out[$goes] ?? $out, $goes);
	}

	pg_assert_contains('"' . site_keeper_own_words_test_words(3, 20) . '"', $out['first'], 'the sentences are named');
	pg_assert_contains('quotation marks', $out['first']);
	pg_assert_same(array(array('refused', 'own_words', 18, 0)), $out['log']);
	pg_assert_contains('title', $out['title']);
	pg_assert_same(array(array('refused', 'own_words', 0, 1)), $out['title log'], 'the title alone sends it back too');
	pg_assert_contains('title', $out['both']);
	pg_assert_contains('"' . site_keeper_own_words_test_words(1, 20) . '"', $out['both'], 'all is said at once');
	pg_assert_contains('"' . site_keeper_own_words_test_words(25, 40) . '"', $out['both'], 'the second passage too');
	pg_assert_same(array(array('refused', 'own_words', 20, 1)), $out['both log']);
	pg_assert_contains('At most 300 characters of one source', $out['long']);
	pg_assert_contains('Keep a short quotation', $out['long']);
	pg_assert_false(strpos($out['long'], 'outside quotation marks'));
	pg_assert_same(array(array('refused', 'own_words', 40, 0, 401)), array_map('array_values', $out['long log']));
	pg_assert_same(true, $out['a record']);
	pg_assert_same(array('new', 'form:9'), $out['marks']);
}

function test_site_keeper_own_words_what_waits_for_a_person()
{
	$out = site_keeper_own_words_test_run('
		$publish = array("fields" => "[{\"name\":\"complete\",\"to\":true}]") + $change("", "form", "update");
		$why = function ($change) { return ws_keeper_own_words_why(array("id" => 1, "config" => json_encode($GLOBALS["w"]["config"])), $change); };
		$w["stored"] = array($words(1, 30)); $out["no source"] = $why($publish);
		$w["config"] = $facts;
		$out["published"] = $why($publish); $out["draft"] = $why($change($words(1, 30)));
		$w["stored"] = array("A text of its own."); $out["own"] = $why($publish);
		$w["stored"] = null; $out["nothing to read"] = $why($publish);
		$w["stored"] = array("broken \xC3"); $out["broken"] = $why($publish);
		$w["stored"] = array($words(1, 30)); $w["config"] = array(); $w["jobs"] = array(array("config" => array()), array("config" => $facts)); $out["an earlier run wrote it"] = $why($publish);
		$w["jobs"] = array(array("config" => null)); $out["a writer that is gone"] = $why($publish);
		$w["jobs"] = null; $w["config"] = array("read_facts" => array(), "read_facts_long" => 1); $out["too many facts"] = $why($change("x", "form", "update"));
		$w["config"] = $facts; $both = function ($from, $to) use ($publish) { return array("fields" => json_encode(array(array("name" => "body", "from" => $from, "to" => $to), array("name" => "complete", "to" => true)))) + $publish; };
		$w["stored"] = array("A title.", "old"); $out["published with new words"] = $why($both("old", $words(1, 30)));
		$w["stored"] = array("A title.", $words(1, 30)); $out["mended and published"] = $why($both($words(1, 30), "Its own."));
		$out["an update"] = $why($change($words(1, 30), "form", "update", "old")); $out["old words"] = $why($change($words(1, 30) . " more", "form", "update", $words(1, 30)));
		$w["stored"] = array("“" . $words(1, 40) . " " . $words(1, 20) . "”"); $out["a long quotation"] = $why($publish); $w["stored"][] = $words(1, 20) . "."; $out["and plain words"] = $why($publish);
		$out["a comment"] = $why($change($words(1, 30), "comment", "update"));');

	pg_assert_same(($out === null) ? null : array('no source' => '', 'published' => 'own_words', 'draft' => '', 'own' => '', 'nothing to read' => 'own_words_unread', 'broken' => 'own_words_unread', 'an earlier run wrote it' => 'own_words',
		'a writer that is gone' => 'own_words_unread', 'too many facts' => 'own_words_unread', 'published with new words' => 'own_words', 'mended and published' => '', 'an update' => 'own_words', 'old words' => '', 'a long quotation' => 'own_words_quoted', 'and plain words' => 'own_words', 'a comment' => ''), $out);
}

function test_site_keeper_own_words_a_draft_says_so_on_its_card()
{
	$out = site_keeper_own_words_test_run('
		$w["config"] = $facts; $job = array("id" => 1, "config" => json_encode($facts));
		$tell = function ($change, $why, $status, $error = "") use (&$job) { $GLOBALS["w"]["row"] = array("status" => $status, "error" => $error); $GLOBALS["w"]["log"] = array(); ws_keeper_own_words_told($job, $change, $why, 0); return array($GLOBALS["w"]["row"]["error"], $GLOBALS["w"]["log"]); };
		$copy = $change($words(1, 20));
		$out["written"] = $tell($copy, "", "applied"); $out["other reason"] = $tell($copy, "trial", "pending", "Trial week.");
		$out["told"] = $tell($copy, "trial", "pending", "own_words. And more."); $out["asked later"] = $tell($copy, "second_waits", "pending"); $out["asked alone later"] = $tell($copy, "alone_waits", "pending"); $out["own"] = $tell($change("Its own."), "", "applied"); $out["undone"] = $tell($copy, "", "undone");
		$w["config"] = array("read_titles" => array("The Port Opens")); $job["config"] = json_encode($w["config"]); $out["title"] = $tell($change("The port opens"), "", "applied"); $out["counted"] = $w["config"]["own_words_titles"];
		$w["stored"] = array("The port opens"); $out["title published"] = ws_keeper_own_words_why($job, array("fields" => "[{\"name\":\"complete\",\"to\":true}]") + $change("", "form", "update"));');

	if ($out === null) {
		return;
	}

	$named = 'own_words. “' . mb_substr(site_keeper_own_words_test_words(1, 20), 0, 60) . '…”';
	pg_assert_same(array($named, array(array('not_applied', 'draft', 20))), $out['written'] ?? $out);
	pg_assert_same(array($named . ' Trial week.', array(array('not_applied', 'keeper_own_words', 20))), $out['other reason']);
	pg_assert_same(array(array('', array()), array(7), ''), array($out['title'], $out['counted'], $out['title published']), 'a title is counted, never a reason to wait');
	pg_assert_same(array(array('own_words. And more.', array()), array('', array()), array('', array()), array('', array()), array('', array())), array($out['told'], $out['asked later'], $out['asked alone later'], $out['own'], $out['undone']));
}

function test_site_keeper_own_words_is_asked_on_both_ways()
{
	$held = pg_test_function_text('includes/workspace/site_keeper_second.php', 'ws_keeper_held_why');
	pg_assert_true(strpos($held, 'ws_keeper_facts_why(') < strpos($held, 'ws_keeper_own_words_why($job, $change)'));
	pg_assert_true(strpos($held, 'ws_keeper_own_words_why($job, $change)') < strpos($held, "'second_seen'"), 'before the second check is paid for');
	pg_assert_true(strpos($held, 'ws_keeper_own_words_why($job, $change)') < strpos($held, 'ws_keeper_news_alone_why($job, $change, $now)'), 'before a source is asked about alone');
	pg_assert_contains('ws_keeper_own_words_refused($job, $state, $name, (array) $args)', pg_test_function_text('includes/workspace/site_keeper_gate.php', 'ws_keeper_call_refused'));
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_apply.php');

	foreach (array('own_words', 'own_words_unread') as $code) {
		$said = ws_keeper_why_said($code);
		pg_assert_true(($said !== '') && (mb_strlen($said) < 180), $code);

		foreach (array('tr', 'de', 'es', 'fr') as $language) {
			$texts = json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/' . $language . '/' . strtolower($said[0]) . '.json'), true);
			pg_assert_true(isset($texts[$said]) && (mb_strlen($texts[$said]) <= 185), $language . ' ' . $code);
		}
	}
}
