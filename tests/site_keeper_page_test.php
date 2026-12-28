<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the new page of the Site keeper (includes/workspace/
 * site_keeper_page.php): what may be a template, that the template and the
 * folder are a person's to name, that everything is asked again as the page is
 * made, whoever presses, that the design save lets that one page through and
 * gives no role, and which page its Undo leaves alone.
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
require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_page_new.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_ask.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_difference.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_page.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/sqlite.php');

function site_keeper_page_test_duty($more = array())
{
	return ws_keeper_duty($more + array('key' => 'a', 'name' => 'Blog', 'text' => 'Write a page', 'can' => true, 'areas' => array('page_new' => 'apply', 'page_info' => 'read'),
		'template' => 10, 'scope' => array('page_new' => array('folder' => 3)), 'wakes' => array(array('type' => 'at', 'repeat' => 'daily'))));
}

function site_keeper_page_test_plan($duties)
{
	return ws_keeper_plan(array('v' => 1, 'assistant' => 'ai', 'report_to' => array('one@example.com'), 'report_channel' => 5, 'duties' => $duties));
}

// The site the namespace below reads: tables, people, the keeper's row.
function &site_keeper_page_test_site()
{
	static $site = array();

	return $site;
}

/**
 * site_keeper_page.php as it stands, in a namespace whose own functions answer
 * for the database and the people; every other function is the real one.
 */
function site_keeper_page_test_ask($function, ...$arguments)
{
	site_keeper_page_test_load();

	return call_user_func('PgKeeperPageTest\\' . $function, ...$arguments);
}

function site_keeper_page_test_load()
{
	static $made = false;

	if (!$made) {
		$made = true;
		eval('namespace PgKeeperPageTest; ' . preg_replace(array('/^<\?php/', '/^\s*require_once\([^;]*\);$/m'), '', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_page.php'))
			. pg_test_function_source('ws_change_write_page_new') . pg_test_function_source('ws_assist_pn_tool_run') . '
			function ws_assist_tool_run($row, &$state, $name, $call) { if ($call["field"] === "words") { return array("error" => "refused"); } $state["proposals"]["changes"]["page_new:create:0"]["fields"][$call["field"]] = $call["value"]; return array("ok" => true); }
			function ws_assist_log($job, $kind, $values = array()) { $site = &\site_keeper_page_test_site(); $site["log"][] = array($kind, $values["about"] ?? ""); }
			function site() { return \site_keeper_page_test_site(); }
			function db_items($sql) { return site()["pdo"]->query($sql)->fetchAll(\PDO::FETCH_ASSOC); }
			function db_item($sql) { return db_items($sql)[0] ?? null; }
			function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
			function pg_schema_has() { return true; }
			function pg_page_revisions_ready() { return true; }
			function pg_page_off_site_folder_ids() { return array(90, 91); }
			function pg_checkout_page_off_site($id) { return in_array((int) db_value("SELECT page_folder FROM page WHERE page_id = " . (int) $id), array(90, 91), true); }
			function _pg_cf_page_form_widgets($id) { return site()["own_form"] ?? array(); }
			function ws_assist_pn_load() {}
			function ws_assist_pn_made_now() { return 0; }
			function ws_assist_pn_template($id) { $row = db_item("SELECT page_id, page_name, page_title, page_folder, tree AS tree_json, 1 AS style_id FROM page WHERE page_id = " . (int) $id . " AND tree <> \'\' AND page_folder <> 90"); return $row ? array("page_id" => (int) $row["page_id"]) + $row : "no template"; }
			function ws_site_keeper() { return site()["keeper"]; }
			function ws_ai_viewer($id) { return site()["people"][$id] ?? null; }
			function ws_viewer_folder_open($viewer, $folder) { return !in_array((int) $folder, $viewer["shut"] ?? array(), true); }
			function ws_assist_folder_tree($folder) { return ((int) $folder === 3) ? array(3, 4, 91) : array((int) $folder); }
			function ws_assist_up_in_hand() { return site()["change"] ?? array(); }
			function ws_assist_job($id) { return site()["job"]; }
			function ws_assist_job_settings($job) { return array("template" => \PgKeeperPageTest\site()["box"] ?? 10, "scope" => array("page_new" => array("folder" => 3))); }
			function pg_design_ai_tree($json) { return is_array($json) ? $json : json_decode($json, true); }
			function pg_design_ai_index($tree) { return array(); }
			function pg_designer_tree_encode($tree) { return json_encode($tree); }
			function _validate_and_clean_tree_json($json) { return array("ok" => true, "cleaned_json" => $json); }
			function pg_coll_pages_taken($names) { return false; }
			function ws_account_username($id) { return "keeper"; }
			function ws_change_log($line) {}
			function pg_designer_save_page($style, $page, $user) { $site = &\site_keeper_page_test_site(); $site["saved"] = array($page["page_name"], $page["page_draft"], \pg_designer_lets_new_page($style, $page, $user)); return array("ok" => true, "page_id" => 77); }
		');
	}
}

// A site with a template (10) of plain content and the keeper allowed by person 1.
function site_keeper_page_test_start($duty = array())
{
	$site = &site_keeper_page_test_site();
	$pdo = pg_test_sqlite();
	$pdo->exec('CREATE TABLE page (page_id INTEGER, page_name TEXT, page_title TEXT, page_folder INTEGER, page_type TEXT, page_user INTEGER, tree TEXT)');
	$pdo->exec('CREATE TABLE shared_components (id INTEGER, tree_json TEXT, system_region_config TEXT)');
	$pdo->exec('CREATE TABLE folder (folder_id INTEGER)');
	$pdo->exec('INSERT INTO folder VALUES (3), (4), (8), (90), (91)');
	$pdo->exec('CREATE TABLE config (ecommerce_kvkk_page_id INTEGER)');
	$pdo->exec('INSERT INTO config VALUES (0)');

	foreach (array('express_order_pages', 'order_preview_pages', 'affiliate_sign_up_form_pages') as $table) {
		$pdo->exec('CREATE TABLE ' . $table . ' (terms_page_id INTEGER)');
	}

	$pdo->exec('CREATE TABLE page_revisions (page_id INTEGER, user_id INTEGER)');
	$pdo->exec('CREATE TABLE ws_assist_jobs (id INTEGER, run_id INTEGER)');
	$pdo->exec('INSERT INTO ws_assist_jobs VALUES (50, 5), (51, 5), (60, 6)');
	$pdo->exec('CREATE TABLE ws_ai_changes (id INTEGER, assist_job_id INTEGER, record_type TEXT, action TEXT, status TEXT, record_id INTEGER, requested_by INTEGER)');
	$insert = $pdo->prepare('INSERT INTO page VALUES (?, ?, ?, ?, ?, ?, ?)');
	$plain = json_encode(array('type' => 'root', 'children' => array(array('_id' => 't1', 'type' => 'content', 'props' => array('contentType' => 'heading', 'tag' => 'h1', 'text' => 'Garden')))));

	foreach (array(array(10, 'garden', 'Garden', 3, 'standard', 1, $plain), array(11, 'other', 'Other', 3, 'standard', 1, $plain)) as $row) {
		$insert->execute($row);
	}

	$duty = site_keeper_page_test_duty($duty);
	$plan = site_keeper_page_test_plan(array($duty));
	$given = ws_keeper_permission_given(array(), null, $plan, 1);
	$site = array('pdo' => $pdo, 'job' => array('id' => 50, 'run_id' => 5, 'actor_id' => PG_SITE_KEEPER_ID, 'node_id' => 'd_a'),
		'keeper' => array('id' => 1, 'living' => true, 'state' => 'set_up', 'allowed_by' => 1, 'allowed_at' => 5, 'permission' => array('v' => 1, 'rev' => 1, 'allowed' => $plan, 'given' => $given)),
		'people' => array(1 => array('id' => 1, 'role' => 1), 2 => array('id' => 2, 'role' => 2)));

	return $pdo;
}

function site_keeper_page_test_why($values = array(), $change = 100)
{
	return site_keeper_page_test_ask('ws_keeper_page_why', site_keeper_page_test_site()['job'], $values + array('template' => 10, 'folder' => 3, 'title' => 'Roses in spring'), $change);
}

function test_site_keeper_page_template_is_a_persons_to_name()
{
	pg_assert_same(10, site_keeper_page_test_duty()['template'], 'kept with the area');

	foreach (array('read', 'off') as $level) {
		pg_assert_same(0, site_keeper_page_test_duty(array('areas' => array('page_new' => $level)))['template'], 'no page to copy where none is made: ' . $level);
	}

	pg_assert_same('apply', site_keeper_page_test_duty(array('areas' => array('page_new' => 'apply'), 'template' => -4))['areas']['page_new']);
	pg_assert_same(0, site_keeper_page_test_duty(array('template' => -4))['template']);

	// An assistant's answer that names one is not heard.
	$checked = ws_keeper_duty_check(array('areas' => array('page_new' => array('level' => 'propose')), 'template' => 10, 'page_new' => array('template' => 10)), 'Write a page',
		array('areas' => array('page_new' => 'apply'), 'folders' => array(3 => 'News'), 'tier3' => array(), 'reads' => array(), 'events' => array(), 'forms' => array(), 'mcp' => array(), 'channels' => array(), 'languages' => array(), 'search' => false, 'tier3_site' => false, 'counts' => array(), 'run' => array('records' => 1, 'tokens' => 1)));
	pg_assert_same(0, ws_keeper_duty(array('key' => 'a', 'can' => true) + $checked)['template']);
}

function test_site_keeper_page_another_template_is_asked_again()
{
	$plan = site_keeper_page_test_plan(array(site_keeper_page_test_duty()));
	$other = site_keeper_page_test_plan(array(site_keeper_page_test_duty(array('template' => 11))));
	$moved = site_keeper_page_test_plan(array(site_keeper_page_test_duty(array('scope' => array('page_new' => array('folder' => 8))))));
	$none = site_keeper_page_test_plan(array(site_keeper_page_test_duty(array('template' => 0))));

	pg_assert_same(array(), ws_keeper_plan_difference($plan, $plan));
	pg_assert_same(array(array('template', 11)), array_map(function ($item) { return array($item['code'], $item['about']); }, ws_keeper_plan_difference($plan, $other)));
	pg_assert_same(array('scope'), array_column(ws_keeper_plan_difference($plan, $moved), 'code'), 'nor another folder in silence');
	pg_assert_same(array(), ws_keeper_plan_difference($plan, $none), 'none asks for nothing');

	// Whoever names another page or folder gives it; the rest keeps its name.
	$given = ws_keeper_permission_given(array(), null, $plan, 1);
	pg_assert_same(array(1), ws_keeper_page_givers($given, $plan['duties'][0]));
	pg_assert_same(array(2, 1), ws_keeper_page_givers(ws_keeper_permission_given($given, $plan, $other, 2), $other['duties'][0]));
	pg_assert_same(array(1, 2), ws_keeper_page_givers(ws_keeper_permission_given($given, $plan, $moved, 2), $moved['duties'][0]));
	pg_assert_same(array(0), ws_keeper_page_givers(array(), $plan['duties'][0]), 'a part nobody gave');
}

function test_site_keeper_page_a_new_plan_keeps_what_a_person_named()
{
	$allowed = site_keeper_page_test_plan(array(site_keeper_page_test_duty()));
	$asked = site_keeper_page_test_plan(array(site_keeper_page_test_duty(array('template' => 0, 'scope' => array('page_new' => array('folder' => 8)), 'text' => 'Write two'))));
	$duty = ws_keeper_page_carried($allowed, $asked)['duties'][0];

	pg_assert_same(array(10, 3), array($duty['template'], $duty['scope']['page_new']['folder']), 'an answer moves neither');
	pg_assert_same(0, ws_keeper_page_carried(null, $asked)['duties'][0]['template'], 'and gives none');
	pg_assert_same(11, ws_keeper_page_carried($allowed, site_keeper_page_test_plan(array(site_keeper_page_test_duty(array('template' => 11)))))['duties'][0]['template'], 'a person\'s own choice stays');

	// Who may design no page allows the rest and leaves both as they stood.
	$wanted = site_keeper_page_test_plan(array(site_keeper_page_test_duty(array('template' => 11, 'scope' => array('page_new' => array('folder' => 8))))));
	$holder = array('areas' => array('page_new' => 'read', 'page_info' => 'apply'), 'tier3' => array(), 'reads' => array(), 'events' => array(), 'scope' => array('folder' => null), 'publish' => false, 'web' => false, 'search' => false, 'mcp' => array());
	$cut = ws_keeper_plan_cut_new($allowed, $wanted, $holder)['duties'][0];
	pg_assert_same(array('apply', 10, 3), array($cut['areas']['page_new'], $cut['template'], $cut['scope']['page_new']['folder']));
	pg_assert_same(0, ws_keeper_plan_cut_new(null, $wanted, $holder)['duties'][0]['template'], 'and gives none of their own');
	pg_assert_same(11, ws_keeper_plan_cut_new($allowed, $wanted, array('areas' => array('page_new' => 'apply', 'page_info' => 'apply')) + $holder)['duties'][0]['template']);
}

function test_site_keeper_page_the_box_names_it_and_no_duty_changes_it()
{
	$plan = site_keeper_page_test_plan(array(site_keeper_page_test_duty(), site_keeper_page_test_duty(array('key' => 'b', 'template' => 11, 'areas' => array('page_new' => 'propose', 'page_text' => 'apply'))),
		site_keeper_page_test_duty(array('key' => 'c', 'template' => 0, 'areas' => array('page_text' => 'apply')))));

	pg_assert_same(10, ws_keeper_job_settings(ws_step_assist_normalize(array()), ws_keeper_plan_duty($plan, 'a'))['template']);

	$settings = ws_keeper_job_settings(ws_step_assist_normalize(array('never' => array(array('type' => 'product', 'id' => 4)))), ws_keeper_plan_duty($plan, 'c'));
	pg_assert_same(0, $settings['template']);
	pg_assert_same(array('page:10', 'page:11', 'product:4'), array_map(function ($one) { return $one['type'] . ':' . $one['id']; }, $settings['never']));

	foreach (array('page', 'page_text', 'page_publish') as $type) {
		pg_assert_true(ws_assist_never_has($settings['never'], $type, 10), $type . ' of a template');
	}

	pg_assert_same(0, ws_keeper_job_settings(ws_step_assist_normalize(array('template' => 12)), null)['template'], 'no duty has no page to copy');
}

function test_site_keeper_page_markup_no_template_holds()
{
	$search = '<form role="search" action="/search" method="get"><input type="search" name="query"><button>Go</button></form>';

	foreach (array(
		'' => array('Two words', '<strong>Two</strong> words', '1 < 2', $search, '<script type="application/ld+json">{"a":1}</script>'),
		'form' => array('<form method="post"><input type="search"></form>', '<form><input type="text" name="name"></form>', '<input name="card">', '<textarea></textarea>', $search . '<select></select>',
			str_replace('<button>', '<input type="password" name="p"><button>', $search), str_replace('method="get"', 'method=post', $search)),
		'code' => array('<script>pay()</script>', '<script src="https://pay.example/x.js"></script>', '<iframe src="/checkout"></iframe>', '<!--pg-custom-php:YQ==-->', '<?php echo 1;', '<object data="x"></object>'),
	) as $why => $texts) {
		foreach ($texts as $text) {
			pg_assert_same((string) $why, ws_keeper_page_markup_why($text), $text);
		}
	}

	$node = function ($props, $type = 'content') { return array('type' => 'root', 'children' => array(array('type' => 'container', 'children' => array(array('type' => $type, 'props' => $props))))); };
	pg_assert_same('', ws_keeper_page_tree_why($node(array('contentType' => 'heading', 'tag' => 'h2', 'text' => 'Forms and orders'))));
	pg_assert_same('code', ws_keeper_page_tree_why($node(array('contentType' => 'custom_php', 'code' => 'YQ=='))));
	pg_assert_same('form', ws_keeper_page_tree_why($node(array('tag' => 'form'), 'container')));
	pg_assert_same('form', ws_keeper_page_tree_why($node(array('contentType' => 'custom_html', 'html' => '<form></form>'))));
	pg_assert_same('form', ws_keeper_page_tree_why($node(array('contentType' => 'paragraph', 'attrs' => array('x' => array('<input>'))))), 'however deep it lies');
}

function test_site_keeper_page_names_of_legal_and_order_pages()
{
	foreach (array('kvkk', 'privacy-policy', 'Gizlilik Politikası', 'cookies', 'Çerez Politikası', 'iade-ve-cayma', 'terms', 'terms-2', 'Terms of Sale', 'seller-information', 'Accessibility Statement', 'mesafeli-satis-sozlesmesi') as $name) {
		pg_assert_same('legal', ws_keeper_page_name_why($name), $name);
	}

	foreach (array('checkout', 'Checkout', 'cart', 'shopping-cart-2', 'payment', 'odeme', 'Ödeme', 'sepet', 'Sepetim', 'express-checkout', 'order-preview') as $name) {
		pg_assert_same('checkout', ws_keeper_page_name_why($name), $name);
	}

	foreach (array('Roses in spring', 'about-us', 'Best sellers', 'how-to-cook', 'garden-2027', 'Order in the kitchen') as $name) {
		pg_assert_same('', ws_keeper_page_name_why($name), $name);
	}
}

function test_site_keeper_page_is_made_from_the_one_template_alone()
{
	$pdo = site_keeper_page_test_start();

	pg_assert_same('', site_keeper_page_test_why(), 'all in order');
	pg_assert_same('', site_keeper_page_test_why(array('folder' => 4)), 'a folder under it');

	foreach (array(
		'template' => array(array('template' => 11), array('template' => 0)),
		'folder'   => array(array('folder' => 8), array('folder' => 0), array('folder' => 91)),
		'form'     => array(array('form' => 5)),
		'address'  => array(array('title' => 'Privacy policy'), array('title' => 'Checkout')),
	) as $why => $cases) {
		foreach ($cases as $values) {
			pg_assert_same($why, site_keeper_page_test_why($values), json_encode($values));
		}
	}

	// The template as it is now, not as it was allowed.
	$pages = function ($set) use ($pdo) {
		$pdo->exec('UPDATE page SET ' . $set . ' WHERE page_id = 10');
		$why = site_keeper_page_test_why();
		$pdo->exec("UPDATE page SET page_folder = 3, page_type = 'standard', page_name = 'garden', page_title = 'Garden' WHERE page_id = 10");

		return $why;
	};
	pg_assert_same('gone', $pages('page_folder = 90'), 'binned');
	pg_assert_same('off_site', $pages('page_folder = 91'), 'a draft');
	pg_assert_same('kind', $pages("page_type = 'express order'"));
	pg_assert_same('legal', $pages("page_name = 'privacy-policy'"));
	pg_assert_same('checkout', $pages("page_title = 'Checkout'"));
	pg_assert_same('', site_keeper_page_test_why());

	$pdo->exec('UPDATE config SET ecommerce_kvkk_page_id = 10');
	pg_assert_same('legal', site_keeper_page_test_why(), 'whatever its name');
	$pdo->exec('UPDATE config SET ecommerce_kvkk_page_id = 0');
	$pdo->exec('INSERT INTO order_preview_pages VALUES (10)');
	pg_assert_same('legal', site_keeper_page_test_why(), 'the terms a checkout names');
	$pdo->exec('DELETE FROM order_preview_pages');

	$site = &site_keeper_page_test_site();
	$site['own_form'] = array(array('tree_json' => ''));
	pg_assert_same('form', site_keeper_page_test_why(), 'a form of its own');
	$site['own_form'] = array();

	$pdo->exec("UPDATE page SET tree = '' WHERE page_id = 10");
	pg_assert_same('gone', site_keeper_page_test_why());
	$pdo->exec('DELETE FROM page WHERE page_id = 10');
	pg_assert_same('gone', site_keeper_page_test_why());
}

function test_site_keeper_page_widgets_a_template_shows()
{
	$pdo = site_keeper_page_test_start();
	$pdo->exec("UPDATE page SET tree = '" . json_encode(array('type' => 'root', 'children' => array(array('type' => 'shared_ref', 'props' => array('sharedId' => 7))))) . "' WHERE page_id = 10");
	$with = function ($config, $tree = '{}') use ($pdo) {
		$pdo->exec('DELETE FROM shared_components');
		$pdo->prepare('INSERT INTO shared_components VALUES (7, ?, ?)')->execute(array($tree, $config));

		return site_keeper_page_test_why();
	};

	pg_assert_same('form', site_keeper_page_test_why(), 'a part that is gone: nobody knows what it held');
	pg_assert_same('', $with(''), 'a plain component');
	pg_assert_same('', $with('{"regionType":"menu_region"}'));

	foreach (array('express_order', 'billing_information', 'order_preview', 'shopping_cart', 'order_form') as $kind) {
		pg_assert_same('checkout', $with('{"regionType":"' . $kind . '"}'), $kind);
	}

	foreach (array('custom_form', 'login_form', 'registration', 'booking', 'comments', 'membership', 'accessibility_statement', 'a_kind_that_comes_later') as $kind) {
		pg_assert_same('form', $with('{"regionType":"' . $kind . '"}'), $kind);
	}

	pg_assert_same('code', $with('', json_encode(array('type' => 'content', 'props' => array('contentType' => 'custom_html', 'html' => '<script>x()</script>')))), 'inside a component');

	// One in another.
	$pdo->exec('DELETE FROM shared_components');
	$pdo->prepare('INSERT INTO shared_components VALUES (7, ?, ?), (8, ?, ?)')->execute(array('{"type":"shared_ref","props":{"sharedId":8}}', '', '{}', '{"regionType":"express_order"}'));
	pg_assert_same('checkout', site_keeper_page_test_why());
	$pdo->exec("UPDATE shared_components SET tree_json = '{\"props\":{\"sharedId\":7}}', system_region_config = '' WHERE id = 8");
	pg_assert_same('', site_keeper_page_test_why(), 'a circle ends');
}

function test_site_keeper_page_the_persons_who_gave_it_still_may()
{
	site_keeper_page_test_start();
	$site = &site_keeper_page_test_site();

	foreach (array('a manager by now' => array('role' => 2), 'may not edit the template' => array('role' => 1, 'shut' => array(3))) as $what => $person) {
		$site['people'][1] = array('id' => 1) + $person;
		pg_assert_same('person', site_keeper_page_test_why(), $what);
	}

	$site['people'][1] = array('id' => 1, 'role' => 1, 'shut' => array(4));
	pg_assert_same('person', site_keeper_page_test_why(array('folder' => 4)), 'nor the folder');
	pg_assert_same('', site_keeper_page_test_why());
	$site['people'][1] = null;
	pg_assert_same('person', site_keeper_page_test_why(), 'an account that is gone or switched off');
	$site['people'][1] = array('id' => 1, 'role' => 0);
	$site['keeper']['permission']['given']['a|template|10'] = 2;
	pg_assert_same('person', site_keeper_page_test_why(), 'each part by who gave it');
	unset($site['keeper']['permission']['given']['a|template|10']);
	pg_assert_same('person', site_keeper_page_test_why(), 'and one nobody gave');
	pg_assert_false(site_keeper_page_test_ask('ws_keeper_page_person_may', array('id' => PG_SITE_KEEPER_ID, 'role' => 0), 10, 3), 'never the keeper itself');
}

function test_site_keeper_page_only_what_the_permission_names_now()
{
	foreach (array(array('template' => 0), array('scope' => array()), array('areas' => array('page_new' => 'read')), array('can' => false)) as $duty) {
		site_keeper_page_test_start($duty);
		pg_assert_same('permission', site_keeper_page_test_why(), json_encode($duty));
		pg_assert_false(site_keeper_page_test_ask('ws_keeper_page_allowed', 'page_new', 0), json_encode($duty));
	}

	$pdo = site_keeper_page_test_start();
	$site = &site_keeper_page_test_site();
	pg_assert_true(site_keeper_page_test_ask('ws_keeper_page_allowed', 'page_new', 0));
	pg_assert_false(site_keeper_page_test_ask('ws_keeper_page_allowed', 'page_new', 77), 'no page is its to delete');
	pg_assert_false(site_keeper_page_test_ask('ws_keeper_page_allowed', 'page', 0));
	pg_assert_false(site_keeper_page_test_ask('ws_keeper_page_allowed', 'page_publish', 77));
	$pdo->exec("INSERT INTO ws_ai_changes VALUES (1, 50, 'page_new', 'create', 'applied', 77, 5)");
	pg_assert_false(site_keeper_page_test_ask('ws_keeper_page_allowed', 'page_publish', 77), 'a draft somebody else made');
	$pdo->exec('UPDATE ws_ai_changes SET requested_by = ' . PG_SITE_KEEPER_ID);
	pg_assert_true(site_keeper_page_test_ask('ws_keeper_page_allowed', 'page_publish', 77));

	foreach (array(array('state' => 'paused'), array('living' => false)) as $change) {
		$site['keeper'] = $change + $site['keeper'];
		pg_assert_same('permission', site_keeper_page_test_why());
		pg_assert_false(site_keeper_page_test_ask('ws_keeper_page_allowed', 'page_new', 0));
	}

	site_keeper_page_test_start();
	$site['job']['node_id'] = 'd_b';
	pg_assert_same('permission', site_keeper_page_test_why(), 'another duty\'s run');
	pg_assert_same('permission', site_keeper_page_test_ask('ws_keeper_page_why', null, array('template' => 10, 'folder' => 3, 'title' => 'Roses')), 'and no run at all');
}

function test_site_keeper_page_one_in_a_run()
{
	$pdo = site_keeper_page_test_start();
	$row = function ($id, $job, $status, $type = 'page_new') use ($pdo) {
		$pdo->exec('DELETE FROM ws_ai_changes');
		$pdo->exec("INSERT INTO ws_ai_changes VALUES ($id, $job, '$type', 'create', '$status', 70, 1)");

		return site_keeper_page_test_why();
	};

	foreach (array('applying', 'applied', 'undone') as $status) {
		pg_assert_same('one', $row(1, 50, $status), $status);
		pg_assert_same('one', $row(1, 51, $status), 'by another job of the run: ' . $status);
	}

	pg_assert_same('', $row(100, 50, 'applying'), 'the change in hand is not a second');

	foreach (array('pending', 'dismissed', 'failed', 'stale') as $status) {
		pg_assert_same('', $row(1, 50, $status), $status);
	}

	pg_assert_same('', $row(1, 60, 'applied'), 'another run');
	pg_assert_same('', $row(1, 50, 'applied', 'record_new'));
}

// The maker itself asks, whoever applies the change.
function test_site_keeper_page_the_maker_asks_whoever_presses()
{
	$pdo = site_keeper_page_test_start();
	$site = &site_keeper_page_test_site();
	$site['change'] = array('id' => 100, 'assist_job_id' => 50, 'requested_by' => PG_SITE_KEEPER_ID);
	$make = function ($viewer, $values = array()) use (&$site) {
		$site['saved'] = null;

		return array(site_keeper_page_test_ask('ws_change_write_page_new', $viewer, 'create', null, $values + array('template' => 10, 'folder' => 3, 'title' => 'Roses in spring', 'name' => 'home')), $site['saved']);
	};
	$keeper = array('id' => PG_SITE_KEEPER_ID, 'role' => 2);
	$person = array('id' => 1, 'role' => 0);

	$made = $make($keeper);
	pg_assert_same(array(true, 77), array($made[0]['ok'], $made[0]['id']));
	pg_assert_same(array('roses-in-spring', 1, true), $made[1], 'a draft, its address out of the title, saved as the one page let through');
	pg_assert_same(null, pg_designer_new_page_let(), 'and nothing is let through after it');

	foreach (array($keeper, $person) as $viewer) {
		foreach (array(array('template' => 11), array('folder' => 8), array('title' => 'Privacy policy')) as $values) {
			$made = $make($viewer, $values);
			pg_assert_same(array(false, null), array($made[0]['ok'], $made[1]), json_encode($values));
			pg_assert_true($made[0]['error'] !== '', 'with its reason');
		}
	}

	$pdo->exec("UPDATE page SET page_folder = 90 WHERE page_id = 10");
	pg_assert_false($make($person)[0]['ok'], 'a card pressed after the template went to the Recycle Bin');
	$pdo->exec("UPDATE page SET page_folder = 3 WHERE page_id = 10");

	// A change of the keeper's without its run is nobody's to make.
	$site['change'] = array('id' => 100, 'requested_by' => PG_SITE_KEEPER_ID);
	pg_assert_false($make($person)[0]['ok']);

	// A person's own assistant is asked none of this.
	$site['change'] = array('id' => 100, 'requested_by' => 1);
	$made = $make($person, array('template' => 11, 'folder' => 8));
	pg_assert_same(array(true, array('home', 1, false)), array($made[0]['ok'], $made[1]));
}

// The page is told no before a word of it is written, and one that is refused
// at a field leaves nothing to be made of the fields before it.
function test_site_keeper_page_the_tool_leaves_no_half_page()
{
	site_keeper_page_test_start();
	$site = &site_keeper_page_test_site();
	$propose = function ($args, $before = array()) use (&$site) {
		$site['log'] = array();
		$state = $before;
		$row = array('assist_job_id' => 50);
		site_keeper_page_test_load();
		$out = \PgKeeperPageTest\ws_assist_pn_tool_run($row, $state, $args);

		return array($out['error'] ?? '', $state, $site['log']);
	};
	$texts = array('texts' => array('t1:text' => 'Roses'));
	$other = array('proposals' => array('changes' => array('page_info:update:3' => array('fields' => array('title' => 'x')))));

	pg_assert_same(array('refused', array(), array()), $propose(array('title' => 'Roses') + $texts));
	pg_assert_same(array('refused', $other, array()), $propose(array('title' => 'Roses') + $texts, $other), 'what it proposed before stays');

	foreach (array('address' => array('title' => 'Checkout') + $texts, 'form' => array('title' => 'Roses', 'form' => 4) + $texts) as $why => $args) {
		$said = $propose($args);
		pg_assert_same(array(array(), array(array('refused', $why))), array($said[1], $said[2]), $why);
	}
}

function test_site_keeper_page_the_save_lets_one_page_through()
{
	$page = array('page_id' => 0, 'page_name' => 'roses', 'page_draft' => 1, 'tree_json' => '{}');
	$keeper = array('id' => PG_SITE_KEEPER_ID, 'role' => 2);

	pg_assert_false(pg_designer_is_full($keeper), 'the keeper is no designer');
	pg_designer_new_page_let(null);
	pg_assert_false(pg_designer_lets_new_page(4, $page, $keeper), 'nothing was let');
	pg_designer_new_page_let(array(4, $page));
	pg_assert_true(pg_designer_lets_new_page(4, $page, $keeper));
	pg_assert_false(pg_designer_lets_new_page(5, $page, $keeper), 'another design');
	pg_assert_false(pg_designer_lets_new_page(4, array('tree_json' => '{"a":1}') + $page, $keeper), 'another tree');
	pg_assert_false(pg_designer_lets_new_page(4, $page, array('id' => 9, 'role' => 2)), 'somebody else');

	foreach (array(array('page_id' => 3), array('page_draft' => 0)) as $change) {
		pg_designer_new_page_let(array(4, $change + $page));
		pg_assert_false(pg_designer_lets_new_page(4, $change + $page, $keeper), json_encode($change));
	}

	pg_designer_new_page_let(null);
}

function test_site_keeper_page_undo_leaves_a_persons_page_alone()
{
	$pdo = site_keeper_page_test_start();
	$pdo->exec("INSERT INTO page VALUES (77, 'roses', 'Roses', 91, 'standard', " . PG_SITE_KEEPER_ID . ", '{}')");
	$pdo->exec('INSERT INTO page_revisions VALUES (77, ' . PG_SITE_KEEPER_ID . '), (10, 1)');
	pg_assert_false(site_keeper_page_test_ask('ws_keeper_page_touched', 77), 'as the keeper left it');
	$pdo->exec('UPDATE page SET page_user = 1 WHERE page_id = 77');
	pg_assert_true(site_keeper_page_test_ask('ws_keeper_page_touched', 77), 'a person\'s hand last');
	$pdo->exec('UPDATE page SET page_user = ' . PG_SITE_KEEPER_ID . ' WHERE page_id = 77');
	$pdo->exec('INSERT INTO page_revisions VALUES (77, 1)');
	pg_assert_true(site_keeper_page_test_ask('ws_keeper_page_touched', 77), 'or a person\'s save before the keeper\'s');

	// Asked before anything is taken back.
	$source = (string) pg_test_function_source('ws_agent_change_undo');
	pg_assert_true((strpos($source, 'ws_keeper_page_touched(') !== false) && (strpos($source, 'ws_keeper_page_touched(') < strpos($source, 'ws_assist_pn_undo_publishing(')));
}

function test_site_keeper_page_the_choice_of_the_permission_step()
{
	$pdo = site_keeper_page_test_start();
	$plan = site_keeper_page_test_plan(array(site_keeper_page_test_duty(array('template' => 0, 'scope' => array()))));
	$choose = function ($sent, $off = array(), $viewer = array('id' => 1, 'role' => 0)) use ($plan) {
		$done = site_keeper_page_test_ask('ws_keeper_page_chosen', $viewer, $plan, $sent, $off);
		$duty = ws_keeper_plan_narrow($done['plan'], $done['off'])['duties'][0] ?? null;

		return array($done['error'] !== '', $duty ? ($duty['areas']['page_new'] ?? '') : '', $duty['template'] ?? 0, $duty['scope']['page_new']['folder'] ?? 0);
	};

	pg_assert_same(array(false, 'apply', 10, 4), $choose(array('a' => array('template' => 10, 'folder' => 4))));
	pg_assert_same(array(false, 'apply', 10, 3), $choose(array('a' => array('template' => '10', 'folder' => 0))), 'the template\'s own folder');

	foreach (array(null, 'x', array(), array('a' => 'x'), array('a' => array('template' => 0, 'folder' => 3)), array('b' => array('template' => 10))) as $sent) {
		pg_assert_same(array(false, 'read', 0, 0), $choose($sent), 'none makes none: ' . json_encode($sent));
	}

	foreach (array(array('template' => 99), array('template' => 10, 'folder' => 90), array('template' => 10, 'folder' => 555)) as $one) {
		pg_assert_true($choose(array('a' => $one))[0], json_encode($one));
	}

	pg_assert_true($choose(array('a' => array('template' => 10)), array(), array('id' => 2, 'role' => 2))[0], 'who may design no page names none');
	pg_assert_true($choose(array('a' => array('template' => 10)), array(), array('id' => 1, 'role' => 1, 'shut' => array(3)))[0], 'nor one of a folder that is shut to them');
	$pdo->exec("UPDATE page SET page_name = 'checkout' WHERE page_id = 10");
	pg_assert_true($choose(array('a' => array('template' => 10)))[0], 'nor a checkout page');
	pg_assert_same(array(false, '', 0, 0), $choose(array('a' => array('template' => 10)), array('duties' => array('a' => true))), 'a duty that is off is not asked');
}

function test_site_keeper_page_every_refusal_has_its_sentence()
{
	preg_match_all("/return '([a-z_]+)';/", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_page.php'), $found);

	foreach (array_unique($found[1]) as $why) {
		pg_assert_true(ws_keeper_page_said($why) !== '', $why);
	}

	pg_assert_same('', ws_keeper_page_said(''));
}
