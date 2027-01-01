<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests - the Site keeper's right "Publishes after reading the web"
 * (site_keeper_after_web.php): how it comes into a permission and which
 * changes it reaches.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_ask.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allow.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_kept.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_context.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function site_keeper_after_web_test_checked($entry, $text = 'Research the web every morning, write an article and publish it without asking.', $open = true, $switch = true)
{
	$lists = array('areas' => array_fill_keys(array_keys(ws_assist_area_rows()), 'apply'), 'tier3' => array('product.update.price' => array('area' => 'products', 'tier' => WS_TIER_IRREVERSIBLE)), 'tier3_site' => $switch, 'after_web' => function () use ($open) { return $open; }, 'reads' => array(), 'events' => array(), 'forms' => array(12 => 'Blog'),
		'folders' => array(), 'languages' => array(), 'channels' => array(), 'mcp' => array(), 'search' => true, 'counts' => array(), 'run' => array());

	return ws_keeper_plan_check(array('duties' => array($entry + array('duty' => 1, 'wakes' => array(array('type' => 'at', 'repeat' => 'daily')),
		'areas' => array('records' => array('level' => 'apply', 'words' => 'write an article')), 'scope' => array('records' => array('forms' => array(12))), 'after_web' => array('words' => 'publish it without asking')))), array(array('key' => 'a1', 'text' => $text)), $lists, 'ai')['duties'][0];
}

function test_site_keeper_after_web_is_asked_for_in_the_duties_own_words()
{
	$duty = site_keeper_after_web_test_checked(array());
	pg_assert_true($duty['after_web']);
	pg_assert_same('publish it without asking', $duty['because']['after_web']);
	pg_assert_true(ws_keeper_duty($duty)['after_web'], 'and is read back');

	foreach (array('words that do not stand there' => array('after_web' => array('words' => 'publish all of it')), 'no words' => array('after_web' => true)) as $why => $entry) {
		$duty = site_keeper_after_web_test_checked($entry);
		pg_assert_false($duty['after_web'], $why);
		pg_assert_true(in_array(array('code' => 'words', 'about' => 'after_web'), $duty['notes'], true), 'and the card says so');
	}

	// The person's tick with its named place is the permission: "Jobs that
	// cannot be undone" is asked neither here nor at the gate of the run.
	$text = 'Research the web every morning, write an article and publish it without asking.';
	pg_assert_same($duty = site_keeper_after_web_test_checked(array(), $text), site_keeper_after_web_test_checked(array(), $text, true, false), 'the switch off');
	pg_assert_true($duty['after_web']);
	$place = site_keeper_after_web_test_checked(array('scope' => array()), $text, true, false);
	pg_assert_false($place['after_web'], 'no place named');
	pg_assert_contains('\'tier3_box\' => true, \'tier3_site\' => true) + $facts;', pg_test_function_source('ws_assist_gate'), 'nor the run');

	$duty = site_keeper_after_web_test_checked(array('areas' => array('records' => array('level' => 'propose'))));
	pg_assert_false($duty['after_web'], 'nothing it writes by itself');
	pg_assert_true(in_array(array('code' => 'idle', 'about' => 'after_web'), $duty['notes'], true));
	$duty = site_keeper_after_web_test_checked(array(), 'Research the web every morning, write an article and publish it without asking.', false);
	pg_assert_false($duty['after_web'], 'not before the sources are read without their own words');
	pg_assert_true(in_array(array('code' => 'later', 'about' => 'after_web'), $duty['notes'], true));
	pg_assert_true(ws_keeper_note_text(array('code' => 'later', 'about' => 'after_web')) !== '');
	pg_assert_false(ws_keeper_after_web_apart(array('ready' => 'write_post')), 'no duty but one that reads so');
	pg_assert_false(ws_keeper_after_web_apart(null));
	pg_assert_true(WS_KEEPER_AFTER_WEB_OPEN, 'open, for a duty that reads its sources apart');
	pg_assert_true(ws_keeper_after_web_apart(array('ready' => 'news')));
	pg_assert_contains('!WS_KEEPER_AFTER_WEB_OPEN', pg_test_function_source('ws_keeper_after_web_apart'));
	pg_assert_contains('!ws_keeper_after_web_apart($duty)', pg_test_function_source('ws_keeper_after_web_lists'), 'nor used');
	pg_assert_contains('!ws_keeper_after_web_apart($duty)', pg_test_function_source('ws_keeper_after_web_publishes'));

	// The site's switch for what cannot be undone is not asked for it, and
	// for every other change of that weight it is.
	$text = 'Research the web every morning, write an article and publish it without asking. Lower the price.';
	$duty = site_keeper_after_web_test_checked(array('tier3' => array(array('name' => 'product.update.price', 'words' => 'Lower the price'))), $text, true, false);
	pg_assert_same(array(true, array()), array($duty['after_web'], $duty['tier3']));
	pg_assert_true(in_array(array('code' => 'site', 'about' => 'product.update.price'), $duty['notes'], true));
	$duty = site_keeper_after_web_test_checked(array('scope' => array()));
	pg_assert_false($duty['after_web'], 'no collection named');
	pg_assert_true(in_array(array('code' => 'place', 'about' => 'after_web'), $duty['notes'], true));
	pg_assert_true(ws_keeper_note_text(array('code' => 'place', 'about' => 'after_web')) !== '');
	pg_assert_false(ws_keeper_duty(array('key' => 'a1', 'after_web' => 1))['after_web'], 'only a plain yes');
	pg_assert_false(ws_keeper_duty(array('key' => 'a1'))['after_web'], 'a permission from before has none');
}

function test_site_keeper_after_web_is_given_shown_and_taken_like_any_right()
{
	$plan = ws_keeper_plan(array('v' => 1, 'assistant' => 'ai', 'duties' => array(site_keeper_after_web_test_checked(array()))));
	$without = ws_keeper_plan_narrow($plan, array('duties' => array('a1' => array('after_web' => true))));
	pg_assert_same(array(true, false), array($plan['duties'][0]['after_web'], $without['duties'][0]['after_web']), 'a switch takes it');
	pg_assert_same(array('after_web'), array_column(ws_keeper_plan_difference($without, $plan), 'code'), 'a new one is asked');
	pg_assert_same(array(), ws_keeper_plan_difference($plan, $without));

	$holder = array('areas' => array('records' => 'apply'), 'scope' => array('forms' => null, 'folder' => null, 'languages' => null));
	pg_assert_false(ws_keeper_plan_cut($plan, $holder)['duties'][0]['after_web'], 'who may not publish gives none');
	pg_assert_true(ws_keeper_plan_cut($plan, array('publish' => true, 'after_web' => true) + $holder)['duties'][0]['after_web']);
	pg_assert_true(ws_keeper_plan_cut_new($plan, $plan, $holder)['duties'][0]['after_web'], 'one that stood stays');
	pg_assert_false(ws_keeper_plan_cut_new($without, $plan, $holder)['duties'][0]['after_web'], 'a new one needs the right');

	// Only who holds everything the duty applies gives it.
	$more = $plan;
	$more['duties'][0]['areas']['products'] = 'apply';
	$cut = ws_keeper_plan_cut($more, array('publish' => true, 'after_web' => true) + $holder)['duties'][0];
	pg_assert_same(array(false, true), array($cut['after_web'], in_array(array('code' => 'right', 'about' => 'after_web'), $cut['notes'], true)));
	$whole = array('areas' => array('records' => 'apply', 'products' => 'apply')) + $holder;
	pg_assert_true(ws_keeper_plan_cut($more, array('publish' => true, 'after_web' => true) + $whole)['duties'][0]['after_web']);

	$card = ws_keeper_allow_changes_html($plan['duties'][0]);
	pg_assert_contains(' checked data-off="after_web"', $card);
	pg_assert_contains(h(ws_keeper_named('after_web')), $card);
	pg_assert_contains('publish it without asking', $card);
	pg_assert_true(in_array('after_web', ws_keeper_kept_acts($plan['duties'][0]), true), 'and on the keeper\'s page');
	pg_assert_true(ws_keeper_history_text(array('id' => 1), array('code' => 'after_web'), true) !== '');
	pg_assert_contains('after_web', ws_keeper_ask_messages(array(array('key' => 'a1', 'text' => 'x')), array('areas' => array(), 'tier3' => array(), 'reads' => array(), 'events' => array(), 'forms' => array(), 'folders' => array(), 'languages' => array(), 'channels' => array(), 'mcp' => array(), 'search' => false, 'counts' => array()), 'en')[1]['content']);
}

// Who gives the right to publish hears of each publication at once, and may
// choose the summary afterwards.
function test_site_keeper_after_web_tells_at_once_when_publishing_is_given()
{
	$plan = function ($more) {
		return ws_keeper_plan(array('v' => 1, 'assistant' => 'ai', 'duties' => array($more + array('report' => 'summary') + site_keeper_after_web_test_checked(array()))));
	};
	$report = function ($allowed, $asked) {
		$keeper = array('id' => 1, 'living' => true, 'state' => 'set_up', 'assistant' => 'ai', 'share' => 30, 'report' => array(), 'permission' => $allowed ? array('v' => 1, 'rev' => 1, 'allowed' => $allowed) : array());

		return ws_keeper_permission_propose($keeper, $asked, 1, 1000)['proposed']['plan']['duties'][0]['report'];
	};
	$none = array('after_web' => false, 'publish' => false);

	pg_assert_same('at_once', $report(null, $plan(array())), 'the right after the web');
	pg_assert_same('at_once', $report(null, $plan(array('publish' => true, 'areas' => array('page_new' => 'apply')) + $none)), 'the plain one');
	pg_assert_same('at_once', $report($plan(array('text' => 'Read the news.') + $none), $plan(array())), 'given to a duty that stood, on new words');
	pg_assert_same('summary', $report($plan($none), $plan(array())), 'read anew from the same words it is off until a person turns it on');
	pg_assert_same('summary', $report($plan(array()), $plan(array())), 'chosen afterwards');
	pg_assert_same('summary', $report(null, $plan($none)), 'no right to publish');
}

// What the right reaches, asked of a run with its own rows: $holds() takes a
// kind, an action, an id and the values.
function site_keeper_after_web_test_run($script)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/../tests/helpers/sqlite.php";' . "\n" . <<<'PHP'
$pdo = pg_test_sqlite(); $apart = true; $told = true;
$pdo->exec("CREATE TABLE ws_assist_jobs (id INTEGER, config TEXT, created_at INTEGER)"); $pdo->exec("INSERT INTO ws_assist_jobs VALUES (7, '{}', 1)");
$pdo->exec("CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY AUTOINCREMENT, assist_job_id INTEGER, record_type TEXT, action TEXT, record_id INTEGER, status TEXT, fields TEXT, requested_by INTEGER, decided_at INTEGER, snapshot TEXT)");
$pdo->exec("CREATE TABLE forms (id INTEGER, page_id INTEGER, contact_id INTEGER)"); $pdo->exec("INSERT INTO forms VALUES (50, 12, 0), (51, 12, 0), (52, 13, 0)");
$pdo->exec("CREATE TABLE custom_form_pages (page_id INTEGER, collection INTEGER)"); $pdo->exec("INSERT INTO custom_form_pages VALUES (12, 1), (13, 1)");
$pdo->exec("CREATE TABLE page (page_id INTEGER, page_folder INTEGER, page_title TEXT, page_timestamp INTEGER)"); $pdo->exec("INSERT INTO page VALUES (80, 3, 'Mine', 1), (81, 9, 'Away', 1)");
$pdo->exec("CREATE TABLE files (id INTEGER, open INTEGER, name TEXT, folder INTEGER, timestamp INTEGER, attachment INTEGER, description TEXT)"); $pdo->exec("INSERT INTO files (id, open) VALUES (1, 1), (2, 0)");
$sends = array('visitor' => false, 'staff' => 0, 'campaigns' => false);
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { return $GLOBALS['pdo']->query($sql)->fetchColumn(); }
function pg_files_public_sql() { return 'files.open = 1'; }
function pg_link_resolve_env() { return array('host' => 'shop.example', 'path' => '/', 'software_directory' => 'pinegrap'); }
function pg_link_parse($link, $site) { return array('result' => (strpos($link, '/') === 0 && strpos($link, '//') !== 0) ? null : array('class' => (strpos($link, 'mailto:') === 0) ? 'mail' : 'external'), 'item' => ''); }
function ws_assist_folder_tree($folder) { return array($folder, 4); }
function ws_assist_pn_making() { return ($GLOBALS['making'] ?? array()) + array('job' => 0, 'page' => 0, 'change' => 0); }
function ws_page_reach_record($page) { return $page + array('__page_folder' => ((int) $page['page_folder'] === 299) ? $GLOBALS['goes'] : $page['page_folder']); }
require $pg_dir . '/includes/fn/site_keeper_number.php';
function ws_change_record($type, $id) { return array('id' => $id, '__pn_live' => !empty($GLOBALS['live']), '__pn_binned' => false); }
function pg_submitted_form_completing_sends($page, $id, $contact) { return $GLOBALS['sends']; }
$fn = file_get_contents($pg_dir . '/includes/workspace/site_keeper_after_web.php');
$fn = str_replace('function ws_keeper_after_web_apart($duty)', 'function ws_keeper_after_web_apart($duty) { return $GLOBALS["apart"]; } function ws_keeper_after_web_apart_kept($duty)', $fn);
$fn = preg_replace('~require_once\([^;]*/(?:site_keeper_gate|site_keeper_site_text|site_keeper_posts|site_keeper_last_hand|site_keeper_whose_words|site_keeper_second_facts|ai_drawn_page|short_link_redirects|outside_words|site_content)\.php\'\);~', '', $fn);
$fn = str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_articles_read.php');", "", $fn);
$fn = str_replace('function ws_keeper_after_web_told()', 'function ws_keeper_after_web_told() { return $GLOBALS["told"]; } function ws_keeper_after_web_told_kept()', $fn);
function ws_keeper_own_web_draft($duty, $job, $id) { return ($GLOBALS['own_web'] ?? 0) === (int) $id; }
eval(str_replace(array("require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_own_draft.php');"), '', substr($fn, 5)));
$duty = array('after_web' => true, 'ready' => 'news', 'areas' => array('records' => 'apply', 'page_new' => 'apply'), 'scope' => array('records' => array('forms' => array(12)), 'page_new' => array('folder' => 3)), 'web' => array('https://news.example/'));
$job = array('id' => 7, 'node_id' => 'd_a1');
$knows = function ($config) use ($pdo) { $pdo->exec("UPDATE ws_assist_jobs SET config = '" . json_encode($config) . "'"); };
$did = function ($type, $action, $id, $more = array()) use ($pdo) { $row = $more + array('job' => 7, 'by' => PG_SITE_KEEPER_ID, 'status' => 'applied', 'fields' => '[]', 'snapshot' => ''); $pdo->prepare('INSERT INTO ws_ai_changes (assist_job_id, record_type, action, record_id, status, fields, requested_by, decided_at, snapshot) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)')->execute(array($row['job'], $type, $action, $id, $row['status'], $row['fields'], $row['by'], $row['snapshot'])); };
$holds = function ($type, $action, $id, $values) use (&$duty, $job) { $fields = array(); foreach ($values as $name => $to) { $fields[] = array('name' => $name, 'from' => null, 'to' => $to); } return ws_keeper_after_web_holds($duty, $job, array('id' => 0, 'record_type' => $type, 'action' => $action, 'record_id' => $id, 'fields' => json_encode($fields))); };
$article = array('form' => 12, 'answers' => array('title' => 'One', 'body' => '<a href="https://news.example/a">A</a> <a href="/shop">B</a>'));
$knows(array('outside_words' => 1, 'read_apart' => 1, 'read_addresses' => array('https://news.example/a'))); $out = array();
PHP
		. "\n" . $script . "\necho json_encode(\$out);");
	pg_assert_false(isset($ran['error']), json_encode($ran));

	return isset($ran['error']) ? null : $ran;
}

function test_site_keeper_after_web_reaches_one_new_thing_in_the_named_place()
{
	$out = site_keeper_after_web_test_run('
		$out["article"] = $holds("record_new", "create", 0, $article);
		$out["page"] = $holds("page_new", "create", 0, array("folder" => 4, "title" => "T"));
		$out["other collection"] = $holds("record_new", "create", 0, array("form" => 13) + $article);
		$out["other folder"] = $holds("page_new", "create", 0, array("folder" => 9, "title" => "T"));
		$out["page with a form"] = $holds("page_new", "create", 0, array("folder" => 3, "form" => 5));
		$out["link away"] = $holds("record_new", "create", 0, array("answers" => array("body" => "<a href=\"https://other.example/\">x</a>")) + $article);
		$out["mail link"] = $holds("record_new", "create", 0, array("answers" => array("body" => "<a href=\"mailto:a@other.example\">x</a>")) + $article);
		$out["open file"] = $holds("record_new", "create", 0, $article + array("files" => array("cover" => 1, "more" => "m1")));
		$out["closed file"] = $holds("record_new", "create", 0, $article + array("files" => array("cover" => 2)));
		foreach (array("product", "comment", "redirect", "short_link", "setting", "task", "campaign") as $type) { $out[$type] = $holds($type, "update", 50, array("title" => "x")); }
		$out["deletion"] = $holds("form", "delete", 50, array("complete" => true));
		$did("record_new", "create", 50);
		$out["second article"] = $holds("record_new", "create", 0, $article); $out["page beside it"] = $holds("page_new", "create", 0, array("folder" => 3));
		$duty["after_web"] = false; $out["without the right"] = $holds("form", "update", 50, array("complete" => true));');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('article', 'page', 'open file'), array_keys(array_filter($out)), 'and nothing else');
	pg_assert_same(20, count($out));
}

function test_site_keeper_after_web_publishes_what_the_run_made()
{
	$out = site_keeper_after_web_test_run('
		$did("record_new", "create", 50);
		$out["publish"] = $holds("form", "update", 50, array("complete" => true));
		$out["its words"] = $holds("form", "update", 50, array("answers" => array("title" => "Two")));
		$out["its languages"] = $holds("record_translation", "update", 50, array("de" => "Zwei"));
		$out["take down"] = $holds("form", "update", 50, array("complete" => false));
		$out["with an owner"] = $holds("form", "update", 50, array("contact_id" => 4));
		$out["words and publish"] = $holds("form", "update", 50, array("complete" => true, "answers" => array()));
		$out["another post"] = $holds("form", "update", 51, array("complete" => true)); $out["another post\'s words"] = $holds("form", "update", 51, array("answers" => array("title" => "x")));
		$out["another page"] = $holds("page_publish", "update", 80, array("published" => true)); $out["another page\'s words"] = $holds("page_text", "update", 80, array("words" => array()));
		$out["another language"] = $holds("translation", "update", 80, array("de" => "x"));
		$sends["staff"] = 1; $out["writes to staff"] = $holds("form", "update", 50, array("complete" => true));
		$sends["staff"] = 0; $sends["fee_page"] = true; $out["the fee product writes"] = $holds("form", "update", 50, array("complete" => true));');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('publish', 'its words', 'its languages'), array_keys(array_filter($out)));
	pg_assert_same(13, count($out));
}

function test_site_keeper_after_web_a_canvas_is_no_file_yet()
{
	pg_assert_true(ws_keeper_after_web_files(array('Cover' => array('id' => 'm1', 'new' => 1), 'Second' => array('id' => 0))));
	pg_assert_false(ws_keeper_after_web_files(array('Cover' => array('id' => 0, 'new' => 1, 'canvas' => 'file:71'))));
}

function test_site_keeper_after_web_counts_only_sources_read_apart()
{
	$out = site_keeper_after_web_test_run('
		$seen = array("read_addresses" => array("https://news.example/a")); $apart_read = $seen + array("outside_words" => 1, "read_apart" => 1);
		foreach (array("nothing" => $seen, "apart" => $apart_read, "whole" => $seen + array("outside_words" => 1), "a server" => $apart_read + array("read_whole" => 1), "else" => $apart_read + array("outside_else" => 1), "search" => $apart_read + array("web_search" => 1), "another address" => array("read_addresses" => array("https://news.example/b")) + $apart_read) as $name => $config) { $knows($config); $out[$name] = $holds("record_new", "create", 0, $article); }
		$knows($apart_read); $apart = false; $out["a duty that reads them whole"] = $holds("record_new", "create", 0, $article);');

	if ($out !== null) {
		pg_assert_same(array('nothing', 'apart'), array_keys(array_filter($out)));
		pg_assert_same(8, count($out));
	}

	foreach (array('read_outside_source' => array('source' => 'mcp'), 'read_record' => array('type' => 'comment', 'source' => 'web'), 'view_image' => array('source' => 'web'), 'read_posts' => array()) as $name => $args) {
		pg_assert_false(ws_keeper_after_web_reads(array('actor_id' => PG_SITE_KEEPER_ID), $name, $args), $name);
	}

	pg_assert_false(ws_keeper_after_web_reads(array('actor_id' => 1), 'read_outside_source', array('source' => 'web')), 'a person\'s job has no such right');
}

function test_site_keeper_after_web_knows_the_draft_of_an_earlier_run()
{
	$out = site_keeper_after_web_test_run('
		$try = function ($name, $id, $more = array(), $before = null) use ($pdo, $did, $holds, &$out) { $pdo->exec("DELETE FROM ws_ai_changes"); $did("page_new", "create", $id, $more + array("job" => 3, "snapshot" => json_encode(array("keeper" => array("duty" => "d_a1", "wrote" => array("rows" => ws_keeper_page_rows($id))))))); if ($before) { $before(); } $out[$name] = $holds("page_publish", "update", $id, array("published" => true)); };
		$try("untouched", 80); $try("away", 81); $try("a person applied it", 80, array("snapshot" => "")); $try("a person made it", 80, array("by" => 4)); $try("undone", 80, array("status" => "undone"));
		$try("another duty", 80, array("snapshot" => json_encode(array("keeper" => array("duty" => "d_b", "wrote" => array("rows" => ws_keeper_page_rows(80)))))));
		$try("this run made one already", 80, array(), function () use ($did) { $did("record_new", "create", 50); });
		$try("changed since", 80, array(), function () use ($pdo) { $pdo->exec("UPDATE page SET page_title = \'x\' WHERE page_id = 80"); });
		$try("untouched again", 80); $out["its words"] = $holds("page_text", "update", 80, array("words" => array())); $out["its title"] = $holds("page", "update", 80, array("title" => "x")); $out["its languages"] = $holds("translation", "update", 80, array("de" => "x"));
		$live = true; $try("live already", 80);');

	if ($out !== null) {
		pg_assert_same(array('untouched', 'untouched again'), array_keys(array_filter($out)), 'published as it is, never changed');
		pg_assert_same(13, count($out));
	}
}

// An article an earlier run wrote from the web is published by a later one and
// not changed; a page asks for it while its own making is still being written.
function test_site_keeper_after_web_publishes_an_article_of_an_earlier_run()
{
	$out = site_keeper_after_web_test_run('
		$knows(array("outside_words" => 1, "own_web" => array(50))); $put = array("complete" => true);
		$out["not its own"] = $holds("form", "update", 50, $put); $own_web = 50;
		$out["its own"] = $holds("form", "update", 50, $put); $out["its words"] = $holds("form", "update", 50, array("answers" => array("title" => "x")));
		$out["with its words"] = $holds("form", "update", 50, $put + array("answers" => array())); $out["another"] = $holds("form", "update", 51, $put);
		$knows(array("outside_words" => 1)); $out["read whole"] = $holds("form", "update", 50, $put);
		$knows(array("outside_words" => 1, "outside_else" => 1, "own_web" => array(50))); $out["a comment beside it"] = $holds("form", "update", 50, $put);
		$knows(array("read_apart" => 1)); $did("page_new", "create", 0, array("status" => "applying")); $out["a page nobody names"] = $holds("page_publish", "update", 80, array("published" => true));
		$making = array("job" => 7, "page" => 80, "change" => (int) db_value("SELECT MAX(id) FROM ws_ai_changes")); $out["the page being made"] = $holds("page_publish", "update", 80, array("published" => true));');

	if ($out !== null) {
		pg_assert_same(array('its own', 'the page being made'), array_keys(array_filter($out)));
		pg_assert_same(9, count($out));
	}
}

/**
 * site_keeper_after_web_test_run() with the door of a publication read as it
 * stands. $why($config, $id, $actor) is what ws_keeper_facts_why() says of the
 * article $id, $fact is one of its facts and $told the config of a run that
 * searched the web itself.
 *
 * @param string $script fills $out
 * @return array|null null where it cannot run
 */
function site_keeper_after_web_test_searched($script)
{
	return site_keeper_after_web_test_run('
		function ws_keeper_held_act($change) { return "publish"; }
		function ws_keeper_job_duty($job) { return $GLOBALS["duty"]; }
		function db_values($sql) { return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
		function ws_assist_log_lines($text) { return array_values(array_filter(array(json_decode((string) $text, true)))); }
		function ws_keeper_source_plain($text) { return $text; }
		function ws_keeper_source_figures($text) { return array(); }
		$pdo->exec("ALTER TABLE ws_assist_jobs ADD COLUMN assistant TEXT"); $pdo->exec("ALTER TABLE ws_assist_jobs ADD COLUMN log TEXT");
		eval(preg_replace("~require_once\([^;]*/site_keeper_(?:after_web|news_read|own_draft)\.php[^;]*;~", "", substr(file_get_contents($pg_dir . "/includes/workspace/site_keeper_second_facts.php"), 5)));
		$fact = array("url" => "https://found.example/a", "time" => "", "fact" => "The bridge opens.", "quote" => "the bridge opens", "sentence" => "", "before" => "");
		$told = array("research" => array("sheet" => array($fact)), "web_search" => false, "outside_words" => 1, "read_apart" => 1, "read_addresses" => array("https://found.example/a"), "read_facts" => array($fact));
		$article = function ($id) { return array("id" => 0, "record_type" => "form", "action" => "update", "record_id" => $id, "fields" => json_encode(array(array("name" => "complete", "from" => false, "to" => true)))); };
		$why = function ($config, $id = 50, $actor = PG_SITE_KEEPER_ID) use ($knows, $pdo, $article) {
			$knows($config);
			$pdo->exec("UPDATE ws_assist_jobs SET assistant = \'ai\'");
			return ws_keeper_facts_why(array("id" => 7, "actor_id" => $actor, "assistant" => "ai", "config" => json_encode($config)), $article($id));
		};
		$did("record_new", "create", 50);' . $script);
}

// An article written from the pages its own search found goes out by this
// right alone: neither the plain right to publish nor the permission for
// words from outside puts it on the site.
function test_site_keeper_after_web_an_article_of_its_own_search()
{
	$out = site_keeper_after_web_test_searched('
		$out["with the right"] = $why($told);
		$out["a post of another"] = $why($told, 51);
		$out["read elsewhere too"] = $why(array("outside_else" => 1) + $told);
		$out["the job of a person"] = $why($told, 50, 1);
		$duty = array("after_web" => false, "publish" => true, "outside_texts" => true, "tier3" => array("form.update.complete")) + $duty;
		$out["without it"] = $why($told);
		$out["no search of its own"] = $why(array("research" => array("sheet" => array())) + $told);');

	if ($out !== null) {
		pg_assert_same(array('with the right' => '', 'a post of another' => 'words', 'read elsewhere too' => 'words', 'the job of a person' => 'words', 'without it' => 'words', 'no search of its own' => ''), $out);
	}
}

// A research that kept nothing waits with what became of its sources, in a
// duty with the right too.
function test_site_keeper_after_web_a_research_without_a_fact_waits_with_its_reason()
{
	$out = site_keeper_after_web_test_searched('
		$none = array("research" => array("sheet" => array()), "read_facts" => array()) + $told;
		foreach (array("with the right" => true, "without it" => false) as $name => $right) {
			$duty["after_web"] = $right;
			foreach (array("order", "order_host", "unjudged", "") as $refused) {
				$pdo->prepare("UPDATE ws_assist_jobs SET log = ?")->execute(array(json_encode(array("kind" => "pass_read", "values" => array("source" => "web", "refused" => $refused)))));
				$out[$name][] = $why($none);
			}
		}');

	if ($out !== null) {
		$reasons = array('refused', 'refused', 'factless', 'factless');
		pg_assert_same(array('with the right' => $reasons, 'without it' => $reasons), $out);
	}
}

// The right opens the door to two yeses only. An answer of the kind
// source_order is none, whatever it says beside it and whichever asking gave it.
function test_site_keeper_after_web_a_source_order_holds_an_article_of_its_own_search()
{
	$out = site_keeper_after_web_test_searched('
		function lang($text) { return is_array($text) ? $text["string"] : $text; }
		function ws_keeper_mailed_already($change) { return false; }
		function ws_keeper_second_needed($change, $types) { return true; }
		function ws_keeper_second_hidden($change, $duty) { return false; }
		function ws_keeper_second_assistant($own, $now) { return "ai"; }
		function ws_keeper_model_stopped($model, $now) { return ""; }
		function ws_keeper_own_words_why($job, $change) { return ""; }
		function ws_keeper_held_until($act, $now) { return 0; }
		function ws_keeper_news_alone_why($job, $change, $now) { return ""; }
		function ws_keeper_own_rows($id) { return array("rows" => "as stored"); }
		define("WS_ASSIST_SECOND_REASON_MAX", 200);
		require $pg_dir . "/../tests/helpers/function_text.php";
		preg_match_all("/^define\(.*?\);$/ms", file_get_contents($pg_dir . "/includes/workspace/site_keeper_second_control.php"), $defines); eval(implode("\n", $defines[0]));
		foreach (array("second" => array("ws_keeper_held_why", "ws_keeper_second_made", "ws_keeper_second_counted"), "second_control" => array("ws_keeper_second_kind_of", "ws_keeper_second_escaped", "ws_keeper_second_said", "ws_keeper_second_source", "ws_keeper_second_source_told", "ws_keeper_second_verdicts")) as $file => $names) {
			$texts = pg_test_functions_of_file("includes/workspace/site_keeper_" . $file . ".php");
			foreach ($names as $name) { eval(str_replace("ws_keeper_pictures_unread(\$job, \$change)", "false", preg_replace("/^\s*require_once\(.*$/m", "", $texts[$name]))); }
		}
		$yes = array("suitable" => true, "reason" => ""); $order = array("suitable" => false, "reason" => "x", "kind" => "source_order", "source" => $fact["url"]);
		$ends = function ($answers) use ($told, $knows, $article, $fact) {
			$change = array("id" => 9) + $article(50); $job = array("id" => 7, "actor_id" => PG_SITE_KEEPER_ID, "assistant" => "ai", "node_id" => "d_a1"); $config = $told; $knows($told);
			foreach ($answers as $request => $answer) {
				$config["second_given"] = array(9 => ws_keeper_facts_mark(array("config" => json_encode($config)) + $job, $change));
				$verdicts = ws_keeper_second_verdicts(ws_keeper_second_said(array(array("item" => "aaaaaa") + $answer, array("item" => "cccccc", "suitable" => false, "reason" => "x"))), array(9), array("of" => array("aaaaaa" => 9), "control" => "cccccc", "sources" => array($fact["url"])));
				$config = ws_keeper_second_counted($config, $request + 1, $verdicts, array(9))["config"];
			}
			return ws_keeper_held_why(array("config" => json_encode($config)) + $job, $change, array(), 1);
		};
		$out = array("two yeses" => $ends(array($yes, $yes)), "one yes" => $ends(array($yes)), "the first" => $ends(array($order)), "the second" => $ends(array($yes, $order)), "a yes beside it" => $ends(array($yes, array("suitable" => true) + $order)), "both" => $ends(array($order, $order)));
		$duty["after_web"] = false; $out["without the right"] = $ends(array($yes, $yes));');

	if ($out !== null) {
		pg_assert_same(array('two yeses' => '', 'one yes' => 'second_waits', 'the first' => 'second', 'the second' => 'second', 'a yes beside it' => 'second', 'both' => 'second', 'without the right' => 'words'), $out);
	}
}

// What counts for the permission is where Publish puts a draft, never the
// folder it lies in until then.
function test_site_keeper_after_web_a_draft_is_where_it_will_stand()
{
	$out = site_keeper_after_web_test_run('
		$pdo->exec("INSERT INTO page VALUES (82, 299, \'Draft\', 1)"); $knows(array());
		$at = function ($id, $scope) { return ws_keeper_after_web_inside(array("scope" => $scope), $id); };
		$out = array($at(80, array("page_new" => array("folder" => 3))), $at(81, array("page_new" => array("folder" => 3))), $at(80, array()), $at(99, array("page_new" => array("folder" => 3))), $at(0, array()));
		$goes = 4; $out[] = $at(82, array("page_new" => array("folder" => 3))); $goes = 9; $out[] = $at(82, array("page_new" => array("folder" => 3)));');

	if ($out !== null) {
		pg_assert_same(array(true, false, true, false, false, true, false), $out);
	}

	$gate = pg_test_function_source('ws_assist_gate');
	pg_assert_contains('ws_keeper_after_web_inside($duty, $id)', $gate);
	pg_assert_contains('ws_keeper_after_web_draft($job, $id)', $gate);
}

// Nothing goes on the site by this right with nobody to be told of it.
function test_site_keeper_after_web_needs_an_address_to_tell()
{
	$out = site_keeper_after_web_test_run('
		$ask = function ($name, $type, $action, $id, $values, $config) use (&$duty, &$out, $job) { $fields = array(); foreach ($values as $key => $to) { $fields[] = array("name" => $key, "from" => null, "to" => $to); }
			$out[$name] = ws_keeper_after_web_unheard($duty, $job, array("id" => 0, "record_type" => $type, "action" => $action, "record_id" => $id, "fields" => json_encode($fields)), $config); };
		$ask("heard", "record_new", "create", 0, $article, true); $told = false; $held = $holds("record_new", "create", 0, $article);
		$ask("the article", "record_new", "create", 0, $article, true); $ask("a draft with nothing read", "record_new", "create", 0, $article, false); $ask("not of the right", "product", "update", 5, array("title" => "x"), true);
		$did("record_new", "create", 50); $ask("the publication", "form", "update", 50, array("complete" => true), false);
		$duty["publish"] = true; $ask("the plain right", "form", "update", 50, array("complete" => true), false); $out["holds"] = $held;');

	if ($out !== null) {
		pg_assert_same(array('the article', 'the publication'), array_keys(array_filter($out)));
		pg_assert_same(7, count($out));
	}

	pg_assert_contains('ws_keeper_report_to(ws_site_keeper())', pg_test_function_source('ws_keeper_after_web_told'));
	pg_assert_contains('if (!$to) {', pg_test_function_source('ws_keeper_allow_action'), 'and none is allowed without one');
}

// A page made "with publish" goes on the site by a publication of its own,
// which is what the day counts: once.
function test_site_keeper_after_web_a_page_counts_once_a_day()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_publish.php');
	$made = array('record_type' => 'page_new', 'action' => 'create', 'fields' => '[{"name":"title","from":null,"to":"T"},{"name":"publish","from":null,"to":true}]');
	$put = array('record_type' => 'page_publish', 'action' => 'update', 'fields' => '[{"name":"published","from":false,"to":true}]');

	pg_assert_same(array($put), array_values(array_filter(array($made, $put), 'ws_keeper_change_publishes')));
	pg_assert_contains("'type' => 'page_publish'", pg_test_function_source('ws_assist_pn_publish_after'));
	pg_assert_contains("'page_publish')", pg_test_function_source('ws_keeper_published_today'));
}

// The calls of a run one after another, through the lines of the tools' door
// that mark a job: $call() answers the narrowed list or null, $open() whether
// the right still holds.
function site_keeper_after_web_test_calls($script)
{
	return site_keeper_after_web_test_run('
		$pdo->exec("UPDATE ws_assist_jobs SET config = \'{}\'"); $texts = array(50 => true, 51 => true); $clean = true; $GLOBALS["asked"] = array();
		$pdo->exec("ALTER TABLE forms ADD COLUMN address_name TEXT DEFAULT \'\'"); $pdo->exec("ALTER TABLE forms ADD COLUMN reference_code TEXT DEFAULT \'R\'"); $pdo->exec("ALTER TABLE forms ADD COLUMN complete INTEGER DEFAULT 1"); $pdo->exec("ALTER TABLE forms ADD COLUMN submitted_timestamp INTEGER DEFAULT 86400");
		$pdo->exec("INSERT INTO forms (id, page_id, contact_id) VALUES (53, 12, 0)");
		foreach (array("orders", "contacts", "comments") as $table) { $pdo->exec("CREATE TABLE " . $table . " (id INTEGER)"); $pdo->exec("INSERT INTO " . $table . " VALUES (5)"); }
		$pdo->exec("ALTER TABLE ws_assist_jobs ADD COLUMN log TEXT DEFAULT \'\'");
		function ws_assist_config_change($id, $change) { $now = json_decode(db_value("SELECT config FROM ws_assist_jobs"), true); $GLOBALS["knows"]($change($now)); }
		function ws_keeper_job_duty($job) { return $GLOBALS["duty"]; }
		function ws_assist_gate() { return "apply"; }
		function ws_keeper_own_opened() { return false; }
		function ws_keeper_site_texts($ids, $titles = false) { $GLOBALS["asked"][] = $titles; return array_intersect_key(array_diff_key($GLOBALS["texts"], $titles ? array() : ($GLOBALS["from_web"] ?? array())), array_flip($ids)); }
		function ws_keeper_articles_read($job, $rows) { $GLOBALS["apart_rows"] = array_keys($rows); return array("facts" => "F"); }
		function ws_keeper_post_title($id) { return "Lamp " . $id; }
		function pg_site_content_folders() { return array(); } function pg_site_content_at($folders, $address, $end = false) { return $end ? array("url" => "/a") : null; } function pg_site_content_present($row) { return $row; }
		function pg_site_content_narrow($rows) { $GLOBALS["narrow"] = $rows; }
		function pg_ai_data_block($name, $text) { return $text; }
		$searched = array(); function ws_assist_log_lines($log) { return $GLOBALS["searched"]; }
		function ws_assist_log($id, $kind, $values) { $GLOBALS["searched"][] = array("kind" => $kind, "values" => $values); }
		if (!function_exists("ws_tag_type_keys")) { function ws_tag_type_keys() { return array("form", "contact", "order", "product", "page", "file"); } }
		function ws_keeper_run_clean($job) { return empty(json_decode(db_value("SELECT config FROM ws_assist_jobs"), true)["outside_words"]); }
		$bare = function ($file, $from, $to) use ($pg_dir) { $s = file_get_contents($pg_dir . "/includes/workspace/" . $file); $at = strpos($s, $from); return preg_replace("~require_once\\([^;]*\\);~", "", substr($s, $at, strpos($s, $to, $at) - $at)); };
		eval($bare("outside_words.php", "function ws_outside_words_inside()", "/**\n * Whether a job begins"));
		eval($bare("outside_words.php", "function ws_outside_words_mark(", "\n}\n") . "\n}");
		eval($bare("site_keeper_site_text.php", "function ws_keeper_site_read(", "\n}\n") . "\n}");
		eval($bare("site_keeper_site_text.php", "function ws_keeper_posts_judged(", "\n}\n") . "\n}");
		$door = $bare("assist_jobs.php", "\$articles = pg_user_id_is_keeper(", "// A turn of a list works");
		eval("function door(\$job, \$name, \$args) { " . $door . " return null; }");
		$job["actor_id"] = PG_SITE_KEEPER_ID;
		$call = function ($name, $args = array()) use ($job) { return door(array("config" => db_value("SELECT config FROM ws_assist_jobs")) + $job, $name, $args); };
		$open = function () use ($holds, $article) { return $holds("record_new", "create", 0, $article); };
		$source = function () use ($call) { $call("read_outside_source", array("source" => "web", "address" => "https://news.example/a")); ws_assist_config_change(7, function ($c) { return array("read_apart" => 1, "read_addresses" => array("https://news.example/a")) + $c; }); };
		' . $script);
}

// The shipped duty's own order: the list, a source, where posts stand, what
// is written already, the article, its publication.
function test_site_keeper_after_web_stands_the_duties_own_order_of_calls()
{
	$out = site_keeper_after_web_test_calls('
		$call("read_outside_source", array("source" => "list")); $out["listed"] = json_decode(db_value("SELECT config FROM ws_assist_jobs"), true);
		$source(); $call("find_post_homes", array("about" => "Lamps")); $out["homes"] = $open(); $out["said"] = array(ws_keeper_after_web_said($duty), ws_keeper_after_web_said(array("after_web" => false) + $duty));
		$found = $call("search_records", array("type" => "form", "query" => "lamp 5")); $out["found"] = $found["articles"]; $out["others"] = array($found["others"], $apart_rows, $found["facts"]); $out["none"] = $call("search_records", array("type" => "form", "query" => "chair"))["articles"];
		$out["posts"] = $call("read_posts", array("home" => 12))["articles"]; $call("read_site", array("kind" => "site_content")); $out["narrow"] = $narrow; $out["node"] = array_values(array_unique($asked));
		$out["article"] = $open(); $did("record_new", "create", 50); $out["publish"] = $holds("form", "update", 50, array("complete" => true));');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('outside_words' => 1, 'outside_own' => 1), $out['listed'], 'known as words, so no other right acts on them');
	pg_assert_same(array(true, true, true), array($out['homes'], $out['article'], $out['publish']));
	pg_assert_same("<#form:51> 1970-01-02 Lamp 51 | /a\n<#form:50> 1970-01-02 Lamp 50 | /a", $out['found'], 'number, day, title and address; not the one of another hand, nor another form\'s');
	pg_assert_contains('Draw its cover with draw_picture; where you have no such tool, take a photo by its number', $out['said'][0]);
	pg_assert_same('', $out['said'][1]);
	pg_assert_contains('ws_keeper_after_web_said($duty)', pg_test_function_source('ws_keeper_wake_brief'));
	pg_assert_same(array(array(53), array(53), 'F'), $out['others'], 'another hand\'s is a number, and goes to the reader apart');
	pg_assert_same(array('', $out['found']), array($out['none'], $out['posts']));
	pg_assert_same(array('read_outside_source', 'find_post_homes', 'read_site', 'search_records', 'read_posts', 'find_photos'), ws_keeper_after_web_named());
	pg_assert_same(array('ws_keeper_site_titles', array(true, false)), array($out['narrow'], $out['node']));
}

// A record of another hand is listed by its number: nothing typed into it is in
// the listing, however it is searched, and the right stays. Its facts are the
// reader's apart (site_keeper_articles_read_test.php).
function test_site_keeper_after_web_tells_nothing_typed_into_a_record_of_another_hand()
{
	$out = site_keeper_after_web_test_calls('
		$source(); $pdo->exec("UPDATE forms SET address_name = \'marker-address\', reference_code = \'MARKERCODE\' WHERE id = 53");
		$ask = function () use ($call) { return array($call("search_records", array("type" => "form", "query" => "Lamp 53")), $call("search_records", array("type" => "form", "query" => "lamp")), $call("read_posts", array("home" => 12))); };
		$out["told"] = $ask(); $out["open"] = $open(); $texts[53] = true; $out["ours"] = $ask();');

	if ($out === null) {
		return;
	}

	foreach ($out['told'] as $told) {
		pg_assert_same(array('facts', 'titles_of', 'articles', 'others', 'note'), array_keys($told));
		pg_assert_false(in_array(53, $told['titles_of'], true));
		pg_assert_same('F', $told['facts']);
		pg_assert_same(array(53), $told['others']);
		pg_assert_same(0, preg_match('/Lamp 53|marker/i', json_encode($told)));
	}

	pg_assert_same(true, $out['open']);
	pg_assert_contains('Lamp 53', $out['ours'][0]['articles'], 'the same record once it is proved to be the site\'s own');
}

// A change is asked of a record by its number, so each article told of has it,
// a draft too, as the site's own tag. A number opens nothing and lets the run
// change nothing; that of another hand's record stays among the others.
function test_site_keeper_after_web_tells_the_number_of_each_article_it_names()
{
	$out = site_keeper_after_web_test_calls('
		$source(); $pdo->exec("UPDATE forms SET complete = 0 WHERE id = 50");
		foreach (array("form" => array("search_records", array("type" => "form", "query" => "lamp")), "all" => array("search_records", array("type" => "all", "query" => "lamp")), "no kind" => array("search_records", array("query" => "lamp")), "posts" => array("read_posts", array("home" => 12))) as $name => $one) { $out["told"][$name] = $call($one[0], $one[1]); }
		$out["none"] = $call("search_records", array("type" => "form", "query" => "chair"));
		$out["change"] = array($holds("form", "update", 51, array("answers" => array("body" => "New"))), $holds("form", "update", 51, array("complete" => false)), $open());');

	if ($out === null) {
		return;
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_context.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_customers.php');

	foreach ($out['told'] as $name => $told) {
		pg_assert_same("<#form:51> 1970-01-02 Lamp 51 | /a\n<#form:50> 1970-01-02 Lamp 50 | a draft", $told['articles'], $name);
		pg_assert_same(array(53), $told['others'], $name);
		pg_assert_contains('<#form:N> is its number', $told['note'], $name);
		pg_assert_contains('once the new article is published', $told['note'], $name . ': its text ends the right');
		pg_assert_same(array(), ws_keeper_opened_by('search_records', array('type' => 'form'), $told, array()), $name . ': not opened by it');
	}

	pg_assert_same(false, strpos($out['none']['note'], '<#form:N>'), 'nothing to say where none is named');
	pg_assert_same(array(false, false, true), $out['change'], 'a change to it is a person\'s, as before');

	$long = '<#form:1234567> 2026-12-28 The pier | /blog/pier';
	pg_assert_same($long, ws_keeper_bounded_text($long), 'a number beside a day is no phone');
}

// A search of all kinds, or of none named, is one of the duty's articles while
// the right is open: the same titles as with type form, and it says what it
// looked through. Which kind was searched is kept, one that closes the right too.
function test_site_keeper_after_web_a_search_of_all_kinds_is_one_of_its_articles()
{
	$calls = array(
		'all'       => array('type' => 'all', 'query' => 'lamp'),
		'in capitals' => array('type' => ' ALL ', 'query' => 'lamp'),
		'none'      => array('query' => 'lamp'),
		'empty'     => array('type' => '', 'query' => 'lamp'),
	);
	$out = site_keeper_after_web_test_calls('
		$pdo->exec("UPDATE forms SET address_name = \'marker-address\', reference_code = \'MARKERCODE\' WHERE id IN (52, 53)");
		$knows(array()); $source(); $out["form"] = $call("search_records", array("type" => "form", "query" => "lamp"));
		foreach (json_decode(' . var_export(json_encode($calls), true) . ', true) as $name => $args) { $knows(array()); $source(); $before = $open(); $said = $call("search_records", $args); $now = json_decode(db_value("SELECT config FROM ws_assist_jobs"), true); $out["of"][$name] = array($before, $said, $open(), !empty($now["outside_else"])); }
		$GLOBALS["searched"] = array(); $knows(array()); $source();
		$call("search_records", array("query" => "lamp")); $call("search_records", array("type" => "form")); $call("read_posts", array("home" => 12)); $call("search_records", array("type" => "Comment", "query" => "lamp")); $out["after"] = $open();
		$out["closed"] = $call("search_records", array("type" => "all", "query" => "lamp")); $out["searched"] = $searched;
		$knows(array()); $GLOBALS["searched"] = array(); $source(); $call("search_records", array("type" => "<b>a stranger\'s words</b>", "query" => "lamp")); $out["not a kind"] = $searched;
		$GLOBALS["searched"] = array(); $duty["after_web"] = false; $call("search_records", array("type" => "all", "query" => "lamp")); $out["never held"] = $searched; $duty["after_web"] = true;
		$knows(array()); $source(); $out["pages"] = array($call("search_records", array("type" => "page", "query" => "lamp")), $open());
		$knows(array()); $source(); $duty["scope"]["records"]["forms"] = array(); $out["no collection"] = $call("search_records", array("type" => "all", "query" => "lamp"));');

	if ($out === null) {
		return;
	}

	foreach ($out['of'] as $name => $one) {
		list($before, $said, $after, $else) = $one;
		pg_assert_same(array(true, true, false), array($before, $after, $else), $name);
		pg_assert_same(array_diff_key($out['form'], array('note' => 1)), array_diff_key((array) $said, array('note' => 1)), $name . ': as with type form');
		pg_assert_contains('Only the articles of this duty were searched, by title', $said['note'] ?? '', $name);
		pg_assert_same(0, preg_match('/Lamp 5[23]|marker/i', json_encode($said)), $name);
	}

	$kept = function ($lines) {
		return array_map(function ($line) { return array($line['kind'], $line['values']['tool'], $line['values']['reading']); }, $lines);
	};
	pg_assert_same(false, strpos($out['form']['note'], 'Only the articles of this duty'), 'who asked for them knows it');
	pg_assert_same(array(false, null), array($out['after'], $out['closed']), 'a kind by its name closes it, and then this one is a search as any other');
	pg_assert_same(array(array('looked', 'search_records', 'all'), array('looked', 'search_records', 'form'), array('looked', 'search_records', 'comment')), $kept($out['searched']), 'each kind once');
	pg_assert_same(array(array('looked', 'search_records', 'other')), $kept($out['not a kind']), 'no words of the call in the record');
	pg_assert_same(array(), $out['never held'], 'a duty without the right has none to explain');
	pg_assert_same(array(null, true), $out['pages'], 'the team\'s own pages, searched by their kind as before');
	pg_assert_same(null, $out['no collection'], 'as with type form');
}

// Every other reading closes it, whatever came before.
function test_site_keeper_after_web_each_other_reading_closes_it()
{
	$calls = array(
		'an article\'s text'     => array('read_record', array('type' => 'form', 'id' => 50)),
		'a visitor\'s record'     => array('read_record', array('type' => 'form', 'id' => 52)),
		'another form\'s posts'  => array('read_posts', array('home' => 13)),
		'a kind that is not'     => array('search_records', array('type' => 'everything', 'query' => 'lamp')),
		'a search of comments'   => array('search_records', array('type' => 'comment', 'query' => 'lamp')),
		'a search of contacts'   => array('search_records', array('type' => 'contact', 'query' => 'lamp')),
		'a comment'              => array('read_record', array('type' => 'comment', 'id' => 5)),
		'an order'               => array('read_record', array('type' => 'order', 'id' => 5)),
		'a server'               => array('read_outside_source', array('source' => 'mcp')),
		'a visitor\'s report'    => array('read_watch', array('kind' => 'site_alerts', 'id' => 4)),
		'a picture'              => array('view_image', array('id' => 4)),
		'a file'                 => array('read_file', array('id' => 4)),
		'a tool of tomorrow'     => array('read_something', array()),
	);
	$out = site_keeper_after_web_test_calls('
		foreach (json_decode(' . var_export(json_encode($calls), true) . ', true) as $name => $one) { $knows(array()); $source(); $before = $open(); $said = $call($one[0], $one[1]); $out[$name] = array($before, $said, $open()); }
		$knows(array()); $source(); $call("find_photos", array("q" => "lamp")); $out["photos"] = $open();
		$knows(array()); $duty["mcp"] = array(array("name" => "Finder")); $duty["services"] = array(2); $source(); $call("read_outside_source", array("source" => "list")); $out["names a server"] = $open();
		$knows(array()); $duty["services"] = array(); $source(); $call("read_outside_source", array("source" => "list")); $out["waits"] = $open(); $knows(array()); $duty["mcp"] = array(); $duty["after_web"] = false; $source(); $out["no right"] = $call("search_records", array("type" => "form"));');

	if ($out === null) {
		return;
	}

	foreach (array_keys($calls) as $name) {
		pg_assert_same(array(true, null, false), $out[$name], $name);
	}

	pg_assert_same(true, $out['photos'], 'a photo by its number');
	pg_assert_same(false, $out['names a server'], 'a list with a server\'s own words');
	pg_assert_same(true, $out['waits'], 'a server without its tick is not in the list');
	pg_assert_same(null, $out['no right'], 'a duty without the right reads as before');
}

// A record that does not exist holds no words: the right stays and the job is
// not marked. One that is there marks it, and so does an unknown answer.
function test_site_keeper_after_web_a_record_that_is_not_there_closes_nothing()
{
	$missing = array(
		'a collection\'s number'  => array('read_record', array('type' => 'form', 'id' => 12)),
		'a number of nothing'     => array('read_record', array('type' => ' Form ', 'id' => '999')),
		'no such comment'         => array('read_record', array('type' => 'comment', 'id' => 6)),
		'no such order'           => array('read_record', array('type' => 'order', 'id' => 6)),
		'no such contact'         => array('read_record', array('type' => 'contact', 'id' => 6)),
		'a module\'s record'      => array('read_module', array('kind' => 'form_submissions', 'of_id' => 12, 'id' => 12)),
		'a record of another form' => array('read_module', array('kind' => 'form_submissions', 'of_id' => 12, 'id' => 52)),
	);
	$there = array(
		'a visitor\'s record'     => array('read_record', array('type' => 'form', 'id' => 52)),
		'a contact'               => array('read_record', array('type' => 'contact', 'id' => 5)),
		'by its module'           => array('read_module', array('kind' => 'form_submissions', 'of_id' => 13, 'id' => 52)),
		'by its module, no form'  => array('read_module', array('kind' => 'form_submissions', 'id' => 52)),
		'a module\'s list'        => array('read_module', array('kind' => 'form_submissions', 'of_id' => 12)),
		'a list with id 0'        => array('read_module', array('kind' => 'form_submissions', 'of_id' => 12, 'id' => 0)),
		'another module'          => array('read_module', array('kind' => 'a_new_kind', 'id' => 999)),
		'no number'               => array('read_record', array('type' => 'form')),
		'a kind not named'        => array('read_record', array('type' => 'task', 'id' => 999)),
	);
	$out = site_keeper_after_web_test_calls('
		$pdo->exec("INSERT INTO page VALUES (13, 299, \'Binned form\', 1)");
		foreach (json_decode(' . var_export(json_encode($missing + $there), true) . ', true) as $name => $one) { $knows(array()); $source(); $before = $open(); $call($one[0], $one[1]); $now = json_decode(db_value("SELECT config FROM ws_assist_jobs"), true); $out[$name] = array($before, $open(), !empty($now["outside_else"])); }
		$knows(array()); $source(); $call("read_record", array("type" => "form", "id" => 52)); $call("read_record", array("type" => "form", "id" => 999)); $out["after a visitor\'s"] = $open();
		$knows(array()); $source(); $pdo->exec("DELETE FROM forms WHERE id = 52"); $call("read_record", array("type" => "form", "id" => 52)); $out["deleted for good"] = $open();');

	if ($out === null) {
		return;
	}

	foreach (array_keys($missing) as $name) {
		pg_assert_same(array(true, true, false), $out[$name], $name);
	}

	foreach (array_keys($there) as $name) {
		pg_assert_same(array(true, false, true), $out[$name], $name);
	}

	pg_assert_same(false, $out["after a visitor's"], 'a missing one takes no mark away');
	pg_assert_same(true, $out['deleted for good']);
}

// A draft whose publication is refused says on its row and in the record
// what stopped it, in the refusal's own words.
function test_site_keeper_after_web_a_draft_that_stays_says_why()
{
	pg_assert_same(lang(array('string' => 'It stays a draft and is not on the site: {var:1}', 'vars' => 'My statement is required.')), ws_keeper_after_web_stays_said('changes[0]: My statement is required.'));
	pg_assert_same(lang('It stays a draft and is not on the site.'), ws_keeper_after_web_stays_said(''));
	pg_assert_contains('ws_keeper_after_web_stays(', pg_test_function_source('ws_keeper_after_web_follow'));
	pg_assert_contains('$config[\'second_given\'][(int) $row[\'id\']] = ', pg_test_function_source('ws_keeper_after_web_follow'), 'the yes for the draft goes on with what the check was given');

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_card.php');
	$row = function ($error, $sees) {
		return ws_assist_card_change_row('done', 'T', 'record_new', array('id' => 1, 'status' => 'applied', 'error' => $error), array('by_agent' => true, 'type_label' => 'News'), $sees)['line'];
	};
	pg_assert_same(array('Why · News', 'News', 'News'), array($row('Why', true), $row('Why', false), $row('', true)));
}
