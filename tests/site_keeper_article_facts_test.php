<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests - an article written from the web, opened by a run of the Site keeper
 * that may still publish after reading the web: it is given the facts of it,
 * and its text only where the run gives that right up
 * (ws_keeper_after_web_article()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/site_keeper_after_web_test.php');

// A site where 50 and 54 are the keeper's own articles from the web, 51 the
// team's and 53 of another hand, 52 one of a form the duty does not name;
// page 80 the keeper made from the web, 81 it did not. $ask() is one call in
// a run that read its source: what it is told, and whether the right holds.
function site_keeper_article_facts_test_run($script)
{
	return site_keeper_after_web_test_calls('
		$pdo->exec("INSERT INTO forms (id, page_id, contact_id) VALUES (54, 12, 0)"); $texts = array(50 => true, 51 => true, 54 => true); $from_web = array(50 => true, 54 => true);
		$pdo->exec("UPDATE forms SET address_name = \'lamp-\' || id, reference_code = \'REF\' || id"); $pdo->exec("ALTER TABLE page ADD COLUMN page_name TEXT DEFAULT \'\'"); $pdo->exec("UPDATE page SET page_name = \'page-\' || page_id");
		$did("page_new", "create", 80, array("job" => 3));
		function ws_keeper_words_foreign($kind, $ids) { return array_values(array_intersect($ids, array(80, 81))); }
		function e($text) { return str_replace("\'", "\'\'", $text); }
		define("HOSTNAME_SETTING", "shop.example"); define("PATH", "/"); function pg_short_link_without_language($path) { return preg_replace("~^de/~", "", $path); }
		eval($bare("ai_drawn_page.php", "function ws_ai_drawn_page_address(", "\n}\n") . "\n}");
		$shown = array(); function ws_keeper_facts_shown_keep($id, $of) { $GLOBALS["shown"][] = $of; }
		$told = array("articles_read" => 1, "articles_facts" => array(50 => "Matter 1: A lamp\n- It is blue. | Quote: \"blue\""));
		$start = function ($more = array()) use ($knows, $source) { $knows($more); $source(); };
		$ask = function ($name, $args, $more = null) use ($start, $call, $open, $told) { $start($more ?? $told); $before = $open(); $said = $call($name, $args); return array("said" => $said, "before" => $before, "after" => $open(), "config" => json_decode(db_value("SELECT config FROM ws_assist_jobs"), true)); };
		' . $script);
}

// Every call that hands out the text of article 50.
function site_keeper_article_facts_test_ways()
{
	return array(
		'its record'       => array('read_record', array('type' => 'form', 'id' => 50)),
		'its languages'    => array('read_record', array('type' => ' Record_Translation', 'id' => '50')),
		'its address'      => array('read_page_as_visitor', array('address' => '/news/lamp-50')),
		'its full address' => array('read_page_as_visitor', array('address' => 'https://www.shop.example/de/news/lamp-50/?utm_source=x', 'page_id' => 81)),
		'its code'         => array('read_page_as_visitor', array('address' => '/page-81?r=REF50')),
		'its number'       => array('read_page_as_visitor', array('address' => '/page-81?id=50')),
		'its entry'        => array('read_module', array('kind' => 'form_submissions', 'of_id' => 12, 'id' => 50)),
		'its versions'     => array('read_module', array('kind' => 'submission_revisions', 'of_id' => 12, 'id' => 50)),
	);
}

function test_site_keeper_article_facts_are_given_in_place_of_the_text()
{
	$out = site_keeper_article_facts_test_run('
		foreach (json_decode(' . var_export(json_encode(site_keeper_article_facts_test_ways()), true) . ', true) as $way => $one) {
			$out[$way] = $ask($one[0], $one[1]); $out[$way]["no"] = $ask($one[0], $one[1] + array("give_up_publishing" => false));
			$out[$way]["text"] = $ask($one[0], $one[1] + array("give_up_publishing" => true)); $out[$way]["first"] = $ask($one[0], $one[1] + array("give_up_publishing" => "true"), array());
			$knows(array()); $out[$way]["before any source"] = $call($one[0], $one[1]) !== null; $source(); $out[$way]["before any source"] = $out[$way]["before any source"] && $open(); $knows(array()); $call($one[0], $one[1] + array("give_up_publishing" => true)); $source(); $out[$way]["and then the web"] = $open();
		}
		$out["shown"] = $shown[0];');

	if ($out === null) {
		return;
	}

	foreach (array_keys(site_keeper_article_facts_test_ways()) as $way) {
		$one = $out[$way];
		pg_assert_same(array(true, true), array($one['before'], $one['after']), $way . ': the right stays');
		pg_assert_same($one['said'], $one['no']['said'], $way);
		pg_assert_contains('Quote: "blue"', $one['said']['facts'] ?? '', $way);
		pg_assert_contains('Lamp 50 | /a', $one['said']['article'] ?? '', $way);
		pg_assert_contains('ends this run\'s right to publish', $one['said']['error'] ?? '', $way);
		pg_assert_contains('give_up_publishing', $one['said']['error'] ?? '', $way);

		foreach (array('text', 'first') as $given) {
			pg_assert_same(array(true, null, false), array($one[$given]['before'], $one[$given]['said'], $one[$given]['after']), $way . ': the text, and never the right beside it');
			pg_assert_same('form:50', $one[$given]['config']['outside_record'] ?? null, $way);
		}

		pg_assert_same(array(true, false), array($one['before any source'], $one['and then the web']), $way . ': also where nothing was read yet');
	}

	pg_assert_same(array('shown' => array(), 'named' => array('form:50')), $out['shown'], 'what it was told of stands behind what it writes');
}

// The posts of a home come as a list with facts; whole only as any other text.
function test_site_keeper_article_facts_the_posts_whole_only_without_the_right()
{
	$out = site_keeper_article_facts_test_run('
		$out["list"] = $ask("read_posts", array("home" => 12)); $out["read apart"] = $apart_rows; $out["whole"] = $ask("read_posts", array("home" => 12, "give_up_publishing" => true));
		$out["search"] = $ask("search_records", array("type" => "form", "query" => "lamp", "give_up_publishing" => true));');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(true, 'F'), array($out['list']['after'], $out['list']['said']['facts']));
	pg_assert_same(array(54, 53, 50), $out['read apart'], 'the keeper\'s own from the web are read apart too, the team\'s is not');
	pg_assert_same(array(true, null, false), array($out['whole']['before'], $out['whole']['said'], $out['whole']['after']));
	pg_assert_same(true, $out['search']['after'], 'a search holds no text to give the right up for');
}

function test_site_keeper_article_facts_leave_every_other_reading_as_it_is()
{
	$out = site_keeper_article_facts_test_run('
		$read = array("type" => "form");
		foreach (array("" => array(), " expressly" => array("give_up_publishing" => true)) as $as => $more) { $out["the team\'s" . $as] = $ask("read_record", $read + array("id" => 51) + $more); }
		$out["another form"] = $ask("read_record", $read + array("id" => 52)); $out["gone"] = $ask("read_record", $read + array("id" => 99));
		$out["another page"] = $ask("read_page_as_visitor", array("address" => "/")); $out["elsewhere"] = $ask("read_page_as_visitor", array("address" => "https://other.example/news/lamp-50"));
		$clean_read = function ($more) use ($knows, $call, $source, $open, $read) { $knows(array()); $said = $call("read_record", $read + array("id" => 51) + $more); $source(); return array($said, $open()); };
		$out["clean"] = $clean_read(array()); $out["clean, expressly"] = $clean_read(array("give_up_publishing" => true));
		$own_web = 54; $out["its own draft"] = $ask("read_record", $read + array("id" => 54))["said"]; $out["its own draft, expressly"] = $ask("read_record", $read + array("id" => 54, "give_up_publishing" => true))["after"]; $own_web = 0;
		$out["lost already"] = $ask("read_record", $read + array("id" => 50), array("outside_else" => 1))["said"];
		$duty["after_web"] = false; $out["never held"] = $ask("read_record", $read + array("id" => 50))["said"]; $duty["after_web"] = true;
		$job["actor_id"] = 4; $out["a person\'s job"] = ws_keeper_after_web_article($job, "read_record", $read + array("id" => 50));');

	if ($out === null) {
		return;
	}

	foreach (array('the team\'s', 'the team\'s expressly', 'another form', 'another page', 'elsewhere') as $name) {
		pg_assert_same(array(true, null, false), array($out[$name]['before'], $out[$name]['said'], $out[$name]['after']), $name);
	}

	pg_assert_same(array(true, null, true), array($out['gone']['before'], $out['gone']['said'], $out['gone']['after']), 'a record that does not exist holds no words');

	pg_assert_same(array(array(null, true), array(null, true)), array($out['clean'], $out['clean, expressly']), 'the team\'s in a run that read nothing from outside');
	pg_assert_same(array(null, false), array($out['its own draft'], $out['its own draft, expressly']));
	pg_assert_same(array(null, null, null), array($out['lost already'], $out['never held'], $out['a person\'s job']));
}

// One the reader apart gave no facts of costs no call: its title and address
// where the site may tell them, else its number.
function test_site_keeper_article_facts_without_facts_no_call_is_made()
{
	$out = site_keeper_article_facts_test_run('
		$pdo->exec("UPDATE forms SET address_name = \'marker-53\', reference_code = \'MARKER\' WHERE id = 53"); $apart_rows = "none";
		$out["older"] = $ask("read_record", array("type" => "form", "id" => 54)); $out["another hand"] = $ask("read_record", array("type" => "form", "id" => 53));
		$out["not read yet"] = $ask("read_record", array("type" => "form", "id" => 54), array()); $out["read apart"] = $apart_rows;
		foreach (array("read_page" => array("page_id" => 80), "read_record" => array("type" => "page_text", "id" => 80), "read_page_as_visitor" => array("address" => "/page-80")) as $name => $args) { $out["page"][$name] = $ask($name, $args); $out["page text"][$name] = $ask($name, $args + array("give_up_publishing" => true)); }
		$out["languages"] = $ask("read_record", array("type" => "translation", "id" => 80)); $out["a page of others"] = $ask("read_page", array("page_id" => 81))["said"];');

	if ($out === null) {
		return;
	}

	pg_assert_same('none', $out['read apart']);
	pg_assert_same(array(true, true, true), array($out['older']['after'], $out['another hand']['after'], $out['not read yet']['after']));
	pg_assert_contains('Lamp 54 | /a', $out['older']['said']['article']);
	pg_assert_false(isset($out['older']['said']['facts']));
	pg_assert_same(0, preg_match('/search_records/', $out['older']['said']['error']), 'the facts were told');
	pg_assert_contains('search_records', $out['not read yet']['said']['error'], 'where they come from');
	pg_assert_same(array('error'), array_keys($out['another hand']['said']));
	pg_assert_same(0, preg_match('/marker|Lamp 53/i', json_encode($out['another hand']['said'])));

	foreach ($out['page'] as $name => $one) {
		pg_assert_same(array(array('error'), true), array(array_keys((array) $one['said']), $one['after']), $name);
		pg_assert_same(array(null, false, 'page:80'), array($out['page text'][$name]['said'], $out['page text'][$name]['after'], $out['page text'][$name]['config']['outside_record'] ?? null), $name);
	}

	pg_assert_same(true, $out['languages']['after']);
	pg_assert_same(null, $out['a page of others']);
}

// What the reader's answer holds of an article cannot leave its data block.
function test_site_keeper_article_facts_stay_data()
{
	$source = pg_test_function_source('ws_keeper_after_web_article');
	pg_assert_contains("pg_ai_data_block('facts of this article'", $source);
	pg_assert_contains("pg_ai_data_block('articles by title'", $source);
}

// The argument stands on every tool the site asks it of, for a duty with the
// right alone, and says what it costs.
function test_site_keeper_article_facts_the_argument_is_offered_with_the_right_alone()
{
	$out = site_keeper_after_web_test_run('
		$tool = function ($name) { return array("type" => "function", "function" => array("name" => $name, "description" => "D", "parameters" => array("type" => "object", "properties" => (object) array("id" => array("type" => "integer")), "required" => array("id")))); };
		$tools = array_map($tool, array("search_records", "read_record", "read_page", "read_page_as_visitor", "read_module", "read_posts", "answer"));
		$out["with"] = ws_keeper_after_web_tools($tools, $duty); $out["same"] = ws_keeper_after_web_tools($tools, array("after_web" => false) + $duty) == $tools && ws_keeper_after_web_tools($tools, null) == $tools;');

	if ($out === null) {
		return;
	}

	$has = array();

	foreach ($out['with'] as $tool) {
		$properties = $tool['function']['parameters']['properties'];
		pg_assert_same(array('type' => 'integer'), $properties['id']);
		pg_assert_same(array('id'), $tool['function']['parameters']['required']);

		if (isset($properties['give_up_publishing'])) {
			$has[] = $tool['function']['name'];
			pg_assert_same('boolean', $properties['give_up_publishing']['type']);
			pg_assert_contains('a person publishes', $properties['give_up_publishing']['description']);
		}
	}

	pg_assert_same(array('read_record', 'read_page', 'read_page_as_visitor', 'read_module', 'read_posts'), $has);
	pg_assert_true($out['same']);
	pg_assert_contains('ws_keeper_after_web_tools(', pg_test_function_source('ws_assist_job_tools'));
}

// A long article as the tool answers with it, beside the facts of it at their
// most: what a run pays for the reading, and for every call after it.
function test_site_keeper_article_facts_cost_a_fraction_of_a_long_text()
{
	$text = str_repeat('<p>The lamp of the harbour shines blue at night, and the boats find their way by it.</p>', 240);
	$fact = str_repeat('- The lamp shines blue at night. | Quote: "The lamp of the harbour shines blue at night, and the boats find their way by it."' . "\n", 8);
	$out = site_keeper_article_facts_test_run('$out["said"] = $ask("read_record", array("type" => "form", "id" => 50), array("articles_read" => 1, "articles_facts" => array(50 => ' . var_export("Matter 1: A lamp\n" . $fact, true) . ')))["said"];');

	if ($out === null) {
		return;
	}

	$tokens = function ($answer) {
		return (int) ceil(mb_strlen((string) json_encode($answer, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) / 4);
	};
	$before = $tokens(array('type' => 'form', 'id' => 50, 'text' => mb_substr($text, 0, WS_AI_ANSWER_MAX)));
	$after = $tokens($out['said']);
	pg_assert_same(8, substr_count($out['said']['facts'], '| Quote: '));
	pg_assert_true($after * 4 < $before, $before . ' tokens before, ' . $after . ' after');
}
