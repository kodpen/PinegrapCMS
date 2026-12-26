<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The figures and the country names of a page follow the page's language
 * (pg_page_language()), the source one too and also where the software has no
 * texts for it; the panel, a job and a line for the staff keep the panel's.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * What one request writes and reads, in another process: the constants of a
 * request cannot be taken back.
 *
 * @param string $site   the source language chosen, '' for none
 * @param string $panel  the software's language
 * @param string $script the script the request runs
 * @param bool   $api    whether the request came in at the API's entry
 * @return array|null null where a process cannot be started
 */
function page_language_figures_test_run($site, $panel, $script, $api = false)
{
	if (!function_exists('exec')) {
		return null;
	}

	$code = '
		error_reporting(E_ALL);
		set_error_handler(function ($no, $message) { throw new ErrorException($message); });
		list(, $dir, $site, $panel, $script, $api) = $argv;
		$_SERVER["SCRIPT_NAME"] = "/pinegrap/" . $script;
		$_SERVER["SCRIPT_FILENAME"] = "";
		define("PG_FUNCTIONS_DIR", $dir);
		define("SOFTWARE_LANGUAGE", $panel);
		define("TRANSLATION_SOURCE_LANGUAGE", ($site !== "") ? $site : $panel);
		define("TRANSLATION_SOURCE_CHOSEN", $site !== "");
		if ($api === "1") { define("PG_API_ENTRY", true); }
		function waf_script_name() { return basename($_SERVER["SCRIPT_NAME"]); }
		require $dir . "/functions.php";
		require_once $dir . "/includes/fn/outside_mail_language.php";
		$figure = function () { return pg_format_number(1234.5); };
		$out = array(
			"language" => pg_page_language(),
			"figure" => $figure(),
			"input" => pg_format_input_amount(1234.5),
			"script" => array_slice(json_decode(pg_money_format_json(), true), 0, 2),
			"quantity" => array(pg_cart_posted_quantity("1.250"), pg_cart_posted_quantity("1,250"), pg_cart_posted_quantity("1 250")),
			"amount" => array(pg_parse_amount("1.234"), pg_parse_amount("1,234")),
			"country" => pg_geo_country_label("Brazil", "BR"),
			"percent" => pg_outside_mail_percent(7.5),
			"word" => lang("Cancel"),
			"staff" => pg_staff_lang(function () use ($figure) { return $figure() . " " . pg_geo_country_label("Brazil", "BR"); }),
			"held" => pg_tr_hold_language("de", $figure),
			"mail" => pg_site_lang($figure),
		);
		$draw = function ($inside) use ($figure) { $page = new PgPageDrawing(); return $inside($figure); };
		$out["drawn"] = $draw(function ($figure) { return $figure(); });
		$out["drawn_mail"] = pg_staff_lang(function () use ($draw) { return $draw(function ($figure) { return $figure(); }); });
		$out["drawn_line"] = $draw(function ($figure) { return pg_staff_lang($figure); });
		$out["after"] = $figure();
		pg_visitor_request(true);
		$out["public_action"] = $figure();
		echo json_encode($out);';
	$lines = array();
	$status = 1;

	exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' -- ' . escapeshellarg(PG_FUNCTIONS_DIR)
		. ' ' . escapeshellarg($site) . ' ' . escapeshellarg($panel) . ' ' . escapeshellarg($script) . ' ' . ($api ? '1' : '0') . ' 2>&1', $lines, $status);

	$out = json_decode(implode("\n", $lines), true);

	pg_assert_true(($status === 0) && is_array($out), 'the request ran: ' . implode(' ', $lines));

	return is_array($out) ? $out : null;
}

// A shop in a language the software has no texts for, with an English panel.
function test_page_language_figures_of_a_source_language_without_texts()
{
	$sites = array(
		'pt-BR' => array('1.234,50', array(1250, null, null), array(1234, 1.234), 'Brasil'),
		'el'    => array('1.234,50', array(1250, null, null), array(1234, 1.234), 'Βραζιλία'),
		'pl'    => array("1\u{00A0}234,50", array(null, null, 1250), array(1234, 1.234), 'Brazylia'),
	);

	foreach ($sites as $site => $wanted) {
		$out = page_language_figures_test_run($site, 'en', 'router.php');

		if ($out === null) {
			return;
		}

		pg_assert_same($site, $out['language'], $site . ': the page\'s language');
		pg_assert_same($wanted[0], $out['figure'], $site . ': a figure');
		pg_assert_same('1234,50', $out['input'], $site . ': an amount in a box');
		pg_assert_same(',', $out['script']['decimal'], $site . ': the scripts\' decimal mark');
		pg_assert_same($wanted[1], $out['quantity'], $site . ': a typed quantity');
		pg_assert_same((float) $wanted[2][0], (float) $out['amount'][0], $site . ': 1.234 typed');
		pg_assert_same((float) $wanted[2][1], (float) $out['amount'][1], $site . ': 1,234 typed');
		pg_assert_same('7,5%', $out['percent'], $site . ': a percentage');
		pg_assert_same('Cancel', $out['word'], $site . ': the software\'s own words stay');
		pg_assert_same('1,234.50 Brazil', $out['staff'], $site . ': a line for the staff is the panel\'s');
		pg_assert_same('1.234,50', $out['held'], $site . ': an e-mail in German');
		pg_assert_same($wanted[0], $out['mail'], $site . ': an e-mail in the site\'s language');
		pg_assert_same('1,234.50', $out['drawn_line'], $site . ': a line for the staff begun inside a page');

		if (class_exists('Locale')) {
			pg_assert_same($wanted[3], $out['country'], $site . ': a country');
		}
	}
}

// The panel and the job, on the same site: their own figures; a page or an
// e-mail they draw for a visitor has the site's.
function test_page_language_figures_the_panel_and_the_job()
{
	foreach (array('view_orders.php', 'job.php', 'api.php') as $script) {
		$out = page_language_figures_test_run('el', 'en', $script);

		if ($out === null) {
			return;
		}

		pg_assert_same('en', $out['language'], $script);
		pg_assert_same('1,234.50', $out['figure'], $script . ': a figure');
		pg_assert_same(array(null, 1250, null), $out['quantity'], $script . ': a typed quantity');
		pg_assert_same('Brazil', $out['country'], $script . ': a country');
		pg_assert_same('1.234,50', $out['mail'], $script . ': a customer\'s e-mail');
		pg_assert_same('1.234,50', $out['drawn'], $script . ': a page drawn there');
		pg_assert_same('1.234,50', $out['drawn_mail'], $script . ': an e-mail\'s page');
		pg_assert_same('1,234.50', $out['after'], $script . ': its own again after the page');
		pg_assert_same('1.234,50', $out['public_action'], $script . ': an action a visitor\'s page calls');
	}

	$out = page_language_figures_test_run('el', 'en', 'router.php', true);
	pg_assert_same('1,234.50', $out['figure'], 'the API, routed by the same script');
}

// Every other pair: the page's language counts, whichever the panel has; with
// none chosen the pages are in the panel's.
function test_page_language_figures_of_the_other_pairs()
{
	$cases = array(
		array('tr', 'tr', '1.234,50', '%7,5', 'Brezilya'),
		array('en', 'en', '1,234.50', '7.5%', 'Brazil'),
		array('', 'tr', '1.234,50', '%7,5', 'Brezilya'),
		array('tr', 'en', '1.234,50', '%7,5', 'Brezilya'),
		array('en', 'tr', '1,234.50', '7.5%', 'Brazil'),
	);

	foreach ($cases as $case) {
		$out = page_language_figures_test_run($case[0], $case[1], 'cart_action.php');

		if ($out === null) {
			return;
		}

		$name = 'site ' . $case[0] . ', panel ' . $case[1];
		pg_assert_same($case[2], $out['figure'], $name . ': a figure');
		pg_assert_same($case[3], $out['percent'], $name . ': a percentage');

		if (class_exists('Locale')) {
			pg_assert_same($case[4], $out['country'], $name . ': a country');
		}
	}
}

/**
 * The scripts without a check of the panel that write or read a figure, a
 * country or a cart, and answer no visitor's page.
 *
 * @return array script => the reason
 */
function page_language_figures_test_not_a_page()
{
	$part = 'a part other scripts load';
	$staff = 'read by the staff';
	$guest = 'takes its language by pg_guest_page_language()';

	return array(
		'functions.php' => $part, 'init.php' => $part, 'liveform.class.php' => $part, 'shipping.php' => $part, 'get_page_content.php' => $part,
		'seo_structure.php' => $part, 'waf.php' => $part, 'mailchimp.php' => $staff, 'job.php' => $staff, 'seo_analyze_job.php' => $staff,
		'get_sitemap_info.php' => $staff, 'update_search_index.php' => $staff, 'view_folder_and_files_f.php' => $staff,
		'cart_quote.php' => $guest,
	);
}

// A script a page's forms go to reads "1.250" as the page writes it only
// while it is on the list; a new one fails here until it is sorted.
function test_page_language_figures_no_script_is_forgotten()
{
	$listed = pg_tr_request_scripts();
	$others = page_language_figures_test_not_a_page();

	foreach ($listed as $script) {
		pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/' . $script), $script . ' is there');
	}

	pg_assert_same(count($listed), count(array_unique($listed)), 'each once');

	foreach (glob(PG_FUNCTIONS_DIR . '/*.php') as $path) {
		$script = basename($path);

		// The get_*.php files draw a part of a page for the router.
		if ((strpos($script, 'get_') === 0) || in_array($script, $listed, true) || isset($others[$script])) {
			continue;
		}

		$source = pg_test_read_source($path);

		if (preg_match('/output_header\(|\bvalidate_[a-z_]*(?:access|user)\(/', $source)) {
			continue;
		}

		pg_assert_same(0, preg_match('/\b(?:initialize_order|prepare_price_for_output|pg_format_(?:number|money|input_amount)|pg_parse_amount|pg_normalize_amount|pg_cart_posted_quantity|select_country|pg_geo_country_label\w*|get_page_content)\(/', $source),
			$script . ' writes or reads a figure: add it to pg_tr_request_scripts(), or here with its reason');
	}
}

// api.php says which calls are a visitor's before anything is written, and a
// page says so for as long as it is drawn.
function test_page_language_figures_the_doors_say_it()
{
	$api = pg_test_read_source(PG_FUNCTIONS_DIR . '/api.php');
	$said = strpos($api, "pg_visitor_request(!empty(pg_panel_action(\$action)['public']));");

	pg_assert_true(($said !== false) && ($said < strpos($api, 'pg_panel_dispatch($action, $request);')), 'before the action runs');
	pg_assert_contains('$pg_page_drawing = new PgPageDrawing();', pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php'));
	pg_assert_contains("define('TRANSLATION_SOURCE_CHOSEN'", pg_test_read_source(PG_FUNCTIONS_DIR . '/init.php'));
}

// Feeds, structured data, the API's figures, webhooks and the requests to a
// payment service keep the machine format: none of them asks how the page
// writes a figure.
function test_page_language_figures_machine_formats_stay()
{
	$files = array_merge(
		array(PG_FUNCTIONS_DIR . '/includes/fn/product_feeds.php', PG_FUNCTIONS_DIR . '/feed.php', PG_FUNCTIONS_DIR . '/shipworks.php',
			PG_FUNCTIONS_DIR . '/includes/fn/merchant_center.php', PG_FUNCTIONS_DIR . '/includes/fn/merchant_center_push.php',
			PG_FUNCTIONS_DIR . '/includes/fn/ad_conversions.php', PG_FUNCTIONS_DIR . '/includes/fn/events.php', PG_FUNCTIONS_DIR . '/includes/fn/seo.php'),
		glob(PG_FUNCTIONS_DIR . '/includes/payments/*.php')
	);

	foreach ($files as $path) {
		$source = pg_test_read_source($path);

		if (basename($path) === 'iyzico.php') {
			// The instalment table a visitor reads.
			$source = str_replace('array(pg_format_money($price[0], $symbol, $suffix), pg_format_money($price[1], $symbol, $suffix))', '', $source);
		}

		pg_assert_same(0, preg_match('/\b(?:pg_number_separators|pg_format_number|pg_format_money|pg_money_text|pg_format_input_amount|prepare_price_for_output)\(/', $source), basename($path));
	}
}
