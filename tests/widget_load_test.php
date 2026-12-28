<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The widget families functions.php leaves to pg_widget_load(): each comes
 * alone, a page without one brings none, a widget's dispatch brings its own,
 * and the reading of the code that proves every caller loads what it names
 * (functions_manifest_load_test.php) tells one family from another.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/helpers/file_loads.php';
require_once __DIR__ . '/functions_manifest_load_test.php';
require_once dirname(__DIR__) . '/tools/load_peaks.php';

// The families as the loader's list has them: array(family => files).
function widget_load_test_families()
{
	$families = array();

	foreach (file_loads_file('includes/fn/widget_load.php')['loads'] as $function => $loads) {
		if (strpos($function, 'pg_widget_load:') === 0) {
			$families[substr($function, 15)] = array_column($loads, 1);
		}
	}

	return $families;
}

// The names of these families' files, in the order a sorted list has them.
function widget_load_test_names($families)
{
	$names = array();

	foreach ($families as $family) {
		$names = array_merge($names, array_map('basename', widget_load_test_families()[$family]));
	}

	sort($names);

	return $names;
}

// The files each step brings, in a process that has functions.php alone.
function test_a_widget_family_comes_alone()
{
	$families = array_diff_key(widget_load_test_families(), array('template' => true));

	pg_assert_same(32, count($families), 'the families apart');

	list($exit, $output) = pg_load_run('
$files = function () { return array_map("basename", get_included_files()); };
require_once(PG_FUNCTIONS_DIR . "/functions.php");
$had = $files();
$came = array("" => array_values(preg_grep("/^widget/", $had)));
foreach (explode(",", "' . implode(',', array_keys($families)) . '") as $family) {
	pg_widget_load($family);
	pg_widget_load($family);
	$came[$family] = array_values(array_diff($files(), $had));
	$had = $files();
}
echo "came:" . json_encode($came);', '256M');
	$came = json_decode(substr($output, (int) strpos($output, 'came:') + 5), true);

	pg_assert_true(($exit === 0) && is_array($came), 'the families are read: ' . substr($output, 0, 300));

	foreach ($families as $family => $files) {
		$names = array_map('basename', $files);

		pg_assert_same(array(), array_values(array_intersect($names, $came[''])), $family . ' is not part of every request');
		pg_assert_same($names, $came[$family], $family . ' brings its own files and no other');
	}

	pg_assert_true(in_array('widget_helpers.php', $came[''], true), 'the small questions are there for everybody');
}

// The answer of helpers/widget_family_draw_run.php for the kinds asked.
function widget_load_test_draw($asked)
{
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -d memory_limit=256M ' . escapeshellarg(__DIR__ . '/helpers/widget_family_draw_run.php') . ' ' . implode(' ', $asked) . ' 2>&1');
	$answer = json_decode(substr($output, (int) strpos($output, 'answer:') + 7), true);

	pg_assert_true(is_array($answer), 'the page is drawn: ' . substr($output, 0, 300));

	return $answer;
}

// A page with each kind of widget and a page without any.
function test_a_drawn_widget_brings_its_family()
{
	$kinds = array(
		'error_page' => 'error', 'language_switcher' => 'language', 'folder_view' => 'folder_view',
		'photo_gallery' => 'photo_gallery', 'menu_region' => 'menu', 'ad_region' => 'ad_region',
		'tag_cloud_region' => 'tag_cloud', 'google_reviews' => 'google_reviews',
		'accessibility_statement' => 'accessibility', 'data_view' => 'data_view',
	);
	$answer = widget_load_test_draw(array_keys($kinds));

	pg_assert_same(array(), $answer['plain']['files'], 'a page without a widget brings no widget file');
	pg_assert_same('<p>No widget</p>', $answer['plain']['html']);

	foreach ($kinds as $kind => $family) {
		// The first one with a list brings the names of the lists too.
		$files = ($family === 'folder_view') ? array('folder_view', 'list_sources') : array($family);

		pg_assert_same(widget_load_test_names($files), $answer['kinds'][$kind]['files'], $kind . ' brings its family alone');
		pg_assert_same('', $answer['kinds'][$kind]['undefined'], $kind . ' finds all it calls');
	}

	// The second widget of the menu family and the two of the comments, each
	// in a process where it is the first of its family.
	$comments = array('widgets_comments.php', 'widgets_comments_recent.php');

	foreach (array('menu_sequence_region' => array('widgets_menu.php'), 'comments' => $comments, 'comments:recent' => $comments) as $kind => $files) {
		$answer = widget_load_test_draw(array($kind));

		pg_assert_same($files, $answer['kinds'][$kind]['files'], $kind . ' brings its family alone');
		pg_assert_same('', $answer['kinds'][$kind]['undefined'], $kind . ' finds all it calls');
	}
}

// The cart and the checkout's steps, each in a process where it is the first:
// a step brings its own file and those of the steps it asks, and no more.
function test_a_drawn_checkout_widget_brings_the_steps_it_asks()
{
	$kinds = array(
		'cart_link' => array('cart_link'),
		'shopping_cart' => array('cart', 'express_order', 'part_forms'),
		'express_order' => array('cart', 'express_order'),
		'order_form' => array('account', 'cart', 'order_form'),
		'order_preview' => array('cart', 'express_order', 'order_preview'),
		'shipping_address_and_arrival' => array('account', 'shipping_address'),
		'shipping_method' => array('account', 'cart', 'shipping_address', 'shipping_method'),
		'billing_information' => array('account', 'billing_information', 'express_order', 'shipping_address'),
	);

	foreach ($kinds as $kind => $families) {
		$answer = widget_load_test_draw(array($kind));
		$files = $answer['kinds'][$kind]['files'];
		sort($files);

		pg_assert_same(array(), $answer['plain']['files'], 'a page without a widget brings no widget file');
		pg_assert_same(widget_load_test_names($families), $files, $kind . ' brings what it asks');
		pg_assert_same('', $answer['kinds'][$kind]['undefined'], $kind . ' finds all it calls');
	}

	// All of them on one page, a page's usual way to have several.
	$answer = widget_load_test_draw(array_keys($kinds));

	foreach (array_keys($kinds) as $kind) {
		pg_assert_same('', $answer['kinds'][$kind]['undefined'], $kind . ' beside the others');
	}
}

// The account, affiliate and booking widgets, each in a process where it is
// the first of its family.
function test_a_drawn_account_widget_brings_its_family()
{
	$alone = array('login_region', 'logout', 'change_password', 'set_password', 'email_preferences', 'account_security',
		'account_invoices', 'account_email', 'my_account');
	$kinds = array_fill_keys($alone, array('account')) + array(
		'account_profile' => array('account', 'billing_information', 'shipping_address'),
		'address_book' => array('account', 'shipping_address'),
		'affiliate_sign_up_form' => array('account', 'affiliate_sign_up', 'shipping_address'),
		'booking' => array('booking'),
		// These ask the small questions of widget_helpers.php alone.
		'login_form' => array(),
		'registration' => array(),
		'membership' => array(),
		'forgot_password' => array(),
	);

	foreach ($kinds as $kind => $families) {
		$answer = widget_load_test_draw(array($kind));
		$files = $answer['kinds'][$kind]['files'];
		sort($files);

		pg_assert_same(array(), $answer['plain']['files'], 'a page without a widget brings no widget file');
		pg_assert_same(widget_load_test_names($families), $files, $kind . ' brings what it asks');
		pg_assert_same('', $answer['kinds'][$kind]['undefined'], $kind . ' finds all it calls');
	}

	$answer = widget_load_test_draw(array_keys($kinds));

	foreach (array_keys($kinds) as $kind) {
		pg_assert_same('', $answer['kinds'][$kind]['undefined'], $kind . ' beside the others');
	}
}

// The shop's widgets, each in a process where it is the first of its family.
function test_a_drawn_shop_widget_brings_its_family()
{
	$kinds = array(
		'catalog_listing' => array('catalog'),
		'catalog_item_view' => array('catalog', 'list_sources'),
		'wishlist' => array('wishlist'),
	);

	foreach ($kinds as $kind => $families) {
		$answer = widget_load_test_draw(array($kind));
		$files = $answer['kinds'][$kind]['files'];
		sort($files);

		pg_assert_same(array(), $answer['plain']['files'], 'a page without a widget brings no widget file');
		pg_assert_same(widget_load_test_names($families), $files, $kind . ' brings what it asks');
		pg_assert_same('', $answer['kinds'][$kind]['undefined'], $kind . ' finds all it calls');
	}

	$answer = widget_load_test_draw(array_keys($kinds));

	foreach (array_keys($kinds) as $kind) {
		pg_assert_same('', $answer['kinds'][$kind]['undefined'], $kind . ' beside the others');
	}
}

// The order's page, which has no file of its own, and the views of a form's
// records, which need none.
function test_a_drawn_order_view_brings_the_lists_and_the_forms()
{
	$answer = widget_load_test_draw(array('order_view'));
	$files = $answer['kinds']['order_view']['files'];
	sort($files);

	pg_assert_same(array(), $answer['plain']['files'], 'a page without a widget brings no widget file');
	pg_assert_same(widget_load_test_names(array('cart_lists', 'express_order', 'order_lists', 'part_forms')), $files, 'the order view brings what it asks');
	pg_assert_same('', $answer['kinds']['order_view']['undefined'], 'the order view finds all it calls');
}

// Runs code in a process that has what functions.php loads and no more;
// what it leaves in $said.
function widget_load_test_alone($code)
{
	list($exit, $output) = pg_load_run('define("PATH", "/"); define("SOFTWARE_DIRECTORY", "pinegrap"); define("ECOMMERCE", true); define("URL_SCHEME", "https://");
require_once(PG_FUNCTIONS_DIR . "/functions.php");
' . $code . '
echo "said:" . json_encode(array($said, array_values(preg_grep("/^widgets_(lists_(cart|checkout|order|sources)|parts_forms|starters|gallery)/", array_map("basename", get_included_files())))));', '256M');
	$said = json_decode(substr($output, (int) strpos($output, 'said:') + 5), true);

	pg_assert_true(($exit === 0) && is_array($said), 'it runs to its end: ' . substr($output, 0, 400));

	return $said;
}

// A default part is named in a list of pairs, which the reading of the code
// takes for a mere word: each one is built here from the token that asks for
// it, and once at the end of a layout that places none. Each in a process
// where it is the first, as another part may have brought its file.
function test_every_default_part_is_built_in_a_process_of_its_own()
{
	$parts = pg_sw_default_part_tokens();
	$built = 0;

	foreach (array('order_view', 'shopping_cart') as $kind) {
		foreach (array_merge(array(''), array_column($parts[$kind], 0)) as $token) {
			list($said, $files) = widget_load_test_alone('
$tree = json_encode(array("type" => "root", "props" => array(), "children" => array(
	array("type" => "content", "props" => array("contentType" => "custom_html", "html" => "<p>^^' . $token . '^^</p>"), "children" => array()),
	array("type" => "loop_area", "props" => array(), "children" => array(array("type" => "heading", "props" => array("content" => "One"), "children" => array()))),
)));
$said = strlen(pg_sw_default_parts_apply($tree, "' . $kind . '")) > strlen($tree);');
			$built++;

			pg_assert_same(true, $said, $kind . ' is given its part for ' . $token);
			pg_assert_same(array('widgets_parts_forms.php'), $files, $kind . ' brings the forms and no list for ' . $token);
		}
	}

	pg_assert_same(13, $built, 'the parts of the two kinds and a layout without any');
}

// A kind without such a form brings no file of it.
function test_a_default_part_of_the_shop_brings_no_forms()
{
	list(, $files) = widget_load_test_alone('$said = strlen(pg_sw_default_parts_apply(\'{"type":"root","props":{},"children":[{"type":"content","props":{"html":"^^__breadcrumb_html^^"},"children":[]}]}\', "catalog_listing"));');

	pg_assert_same(array(), $files);
}

// What the lists are called and the layouts of the gallery, each asked first.
function test_the_lists_and_the_layouts_come_with_the_question()
{
	list($sources, $files) = widget_load_test_alone('$said = array_keys(pg_sw_list_sources());');

	pg_assert_same(array('widgets_lists_sources.php'), $files, 'the names of the lists bring no reader of rows');
	pg_assert_same(array(), array_values(array_diff(array('order.items', 'account.orders', 'cart.items', 'checkout.offers', 'shipping.items'), $sources)));

	list($layouts, $files) = widget_load_test_alone('pg_widget_load("gallery"); $said = count(pg_sw_starter_layouts("shopping_cart"));');

	pg_assert_true($layouts > 0, 'the cart has a starter');
	pg_assert_true(in_array('widgets_starters.php', $files, true), 'the gallery brings the starters');
}

// The record of the threads the widgets drew is one, wherever its reader and
// its writer stand: a page's widget keeps the classic block from drawing the
// thread a second time, and a page without the widget keeps its block.
function test_the_classic_comments_block_knows_the_drawn_widget()
{
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -d memory_limit=256M ' . escapeshellarg(__DIR__ . '/helpers/comments_widget_record_run.php') . ' 2>&1');
	$answer = json_decode(substr($output, (int) strpos($output, 'answer:') + 7), true);
	$files = array('widgets_comments.php', 'widgets_comments_recent.php');

	pg_assert_same(array(
		'plain' => array('pages' => array(), 'classic' => false, 'files' => array(), 'left' => array()),
		'classic' => array('pages' => array(), 'classic' => true, 'files' => $files, 'left' => array()),
		'widget' => array('pages' => array(12 => true), 'classic' => false, 'files' => $files, 'left' => array()),
	), $answer, substr($output, 0, 400));
}

// A caller of one family that loads another, or one it does not write out, is
// named by the reading of the code.
function test_a_load_of_another_widget_family_is_seen()
{
	$product = function ($load) {
		return functions_manifest_load_test_product(array(
			'init.php' => 'require_once(PG_FUNCTIONS_DIR . "/functions.php");',
			'functions.php' => 'require_once(PG_FUNCTIONS_DIR . "/includes/fn/pg_doors.php");',
			'includes/fn/pg_doors.php' => 'function pg_doors_load($family) { static $loaded = array(); if (isset($loaded[$family])) { return; } $loaded[$family] = true; $families = array("one" => array("/includes/fn/pg_apart.php"), "two" => array("/includes/fn/pg_second.php", "/includes/fn/pg_third.php"), "both" => ["/includes/fn/pg_second.php", "/includes/fn/pg_apart.php"]); foreach ($families[$family] as $file) { require_once(PG_FUNCTIONS_DIR . $file); } }',
			'includes/fn/pg_apart.php' => 'function pg_apart_door() {}',
			'includes/fn/pg_second.php' => 'function pg_second_door() {}',
			'includes/fn/pg_third.php' => 'function pg_third_door() {}',
			'pg_screen.php' => 'include("init.php"); function pg_screen_work($family) { ' . $load . ' pg_apart_door(); } pg_screen_work("one");',
		), 'includes/fn/pg_apart.php', true);
	};
	$says = array('pg_screen.php pg_screen_work() names pg_apart_door of pg_apart.php');

	pg_assert_same(array(), $product('pg_doors_load("one");'), 'its own family');
	pg_assert_same(array(), $product('pg_doors_load("both");'), 'a family of several files');
	pg_assert_same($says, $product('pg_doors_load("two");'), 'another family');
	pg_assert_same($says, $product('pg_doors_load("three");'), 'a family that is not there');
	pg_assert_same($says, $product('pg_doors_load($family);'), 'a family in a variable');
	pg_assert_same($says, $product('if ($family) { pg_doors_load("one"); }'), 'in another branch');
	pg_assert_same($says, $product(''), 'none');
}

// Every place that calls the loader writes a family of its list out.
function test_every_widget_family_asked_for_is_in_the_list()
{
	$families = widget_load_test_families();
	$asked = array();
	$unwritten = array();

	foreach (file_loads_files() as $file) {
		foreach (file_loads_file($file)['names'] as $function => $names) {
			$plain = 0;

			foreach ($names as $named) {
				if ($named[0] === 'pg_widget_load') {
					$plain++;
				} elseif (strpos($named[0], 'pg_widget_load:') === 0) {
					$plain--;
					$asked[substr($named[0], 15)] = true;
				}
			}

			if ($plain !== 0) {
				$unwritten[] = $file . ' ' . $function . '()';
			}
		}
	}

	pg_assert_same(array(), $unwritten, 'each writes the family out');
	pg_assert_same(array(), array_keys(array_diff_key($asked, $families)), 'each is in the list of pg_widget_load()');
	pg_assert_same(array(), array_keys(array_diff_key($families, $asked)), 'and each of the list is asked for');
}

// The one place that reads a template loads the family 'template' first, and
// that family has every widget file the templates name.
function test_the_design_templates_have_their_widget_files()
{
	$families = widget_load_test_families();
	$family = array_fill_keys($families['template'], true);
	$homes = array();
	$seen = 0;
	$missing = array();

	foreach ($families as $files) {
		foreach ($files as $file) {
			$homes += array_fill_keys(array_keys(file_loads_file($file)['declared']), $file);
		}
	}

	foreach (file_loads_files() as $file) {
		foreach ((strpos($file, 'includes/design_templates/') === 0) ? file_loads_file($file)['names'] : array() as $names) {
			foreach ($names as $named) {
				$home = $homes[$named[0]] ?? null;
				$seen += ($home !== null) ? 1 : 0;

				if (($home !== null) && !isset($family[$home])) {
					$missing[] = $file . ' names ' . $named[0] . ' of ' . basename($home);
				}
			}
		}
	}

	$door = array_column(file_loads_file('includes/fn/designer.php')['names']['_pg_tpl_include'] ?? array(), 0);

	pg_assert_true(in_array('pg_widget_load:template', $door, true), '_pg_tpl_include() loads the family');
	pg_assert_true($seen > 100, 'the templates are among the callers: ' . $seen);
	pg_assert_same(array(), array_values(array_unique($missing)), 'pg_widget_load(\'template\') brings all they name');
}
