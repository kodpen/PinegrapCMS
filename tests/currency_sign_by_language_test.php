<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The currency sign stands where the language being written puts it
 * (pg_money_placed(), pg_tr_known_languages()): "1.234,56 €", "€ 1.234,56",
 * "1 234,56 zł". Turkish and English stay as they were to the character, the
 * scripts write the same as the server, and nothing puts a sign beside a
 * figure by itself.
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
 * What one request prints, in another process: the constants of a request
 * cannot be taken back.
 *
 * @param string $site   the source language of the pages
 * @param string $panel  the software's language
 * @param string $script the script the request runs
 * @param string $choice config_text currency_sign
 * @param array  $money  base code and symbol, visitor code, symbol and rate
 * @return array|null null where a process cannot be started
 */
function currency_sign_test_run($site, $panel, $script, $choice = '', $money = array('EUR', '&euro;', 'EUR', '&euro;', 1))
{
	if (!function_exists('exec')) {
		return null;
	}

	$code = '
		error_reporting(E_ALL);
		set_error_handler(function ($no, $message) { throw new ErrorException($message); });
		list(, $dir, $site, $panel, $script, $choice, $money) = $argv;
		$money = json_decode($money, true);
		$_SERVER["SCRIPT_NAME"] = "/pinegrap/" . $script;
		$_SERVER["SCRIPT_FILENAME"] = "";
		define("PG_FUNCTIONS_DIR", $dir);
		define("SOFTWARE_LANGUAGE", $panel);
		define("TRANSLATION_SOURCE_LANGUAGE", $site);
		define("TRANSLATION_SOURCE_CHOSEN", true);
		define("BASE_CURRENCY_CODE", $money[0]);
		define("BASE_CURRENCY_SYMBOL", $money[1]);
		define("VISITOR_CURRENCY_CODE", $money[2]);
		define("VISITOR_CURRENCY_SYMBOL", $money[3]);
		define("VISITOR_CURRENCY_EXCHANGE_RATE", $money[4]);
		define("VISITOR_CURRENCY_CODE_FOR_OUTPUT", ($money[0] === $money[2]) ? "" : " " . $money[2]);
		define("PG_ERP_ENTRY", true);
		function waf_script_name() { return basename($_SERVER["SCRIPT_NAME"]); }
		require $dir . "/functions.php";
		require_once $dir . "/includes/erp/money.php";
		require_once $dir . "/includes/erp/stock_count_value.php";
		if ($choice !== "") {
			// The row as a request that read it once keeps it.
			$pattern = pg_money_sign_pattern_of(pg_tr_known_languages()[pg_page_language()][6], $choice);
		}
		$all = function () use ($money) {
			$out = array();
			foreach (array(0, 0.004, -0.004, 9.9, -12, 1234.5, -1234567.891) as $amount) {
				$out["format"][] = pg_format_money($amount, $money[1]);
				$out["code"][] = pg_format_money($amount, "", " CHF");
				$out["text"][] = pg_money_text($amount, $money[1]);
				$out["visitor"][] = pg_visitor_money($amount);
				$out["visitor_text"][] = pg_visitor_money_text($amount);
				$out["panel"][] = prepare_amount($amount);
				$out["price"][] = prepare_price_for_output($amount * 100, false, 0, "plain_text");
				$out["struck"][] = prepare_price_for_output($amount * 100, true, $amount * 50, "html");
				$out["order"][] = pg_order_money(array("charged_currency" => ""), (int) round($amount * 100));
				$out["erp"][] = erp_money_out((int) round($amount * 100));
				$out["count"][] = erp_stock_count_value_format((int) round($amount * 100), array("symbol" => "€", "suffix" => ""), 2);
			}
			return $out;
		};
		$out = $all();
		$out["staff"] = pg_staff_lang(function () { return prepare_amount(1234.5); });
		$out["mail"] = pg_tr_hold_language("nl", function () { return pg_money_text(1234.5, "€"); });
		$out["script"] = json_decode(pg_money_format_json(), true)["sign"];
		$out["chosen"] = isset($pattern) ? pg_money_placed("1,00", "€", "", "-", $pattern) : "";
		echo json_encode($out);';
	$lines = array();
	$status = 1;

	exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' -- ' . implode(' ', array_map('escapeshellarg',
		array(PG_FUNCTIONS_DIR, $site, $panel, $script, $choice, json_encode($money)))) . ' 2>&1', $lines, $status);

	$out = json_decode(implode("\n", $lines), true);

	pg_assert_true(($status === 0) && is_array($out), 'the request ran: ' . implode(' ', $lines));

	return is_array($out) ? $out : null;
}

// Turkish and English are pinned to the character, on the site and in the
// panel, in a currency with decimals, one without and a picked second one.
function test_currency_sign_turkish_and_english_are_unchanged()
{
	$amounts = array(0, 0.004, -0.004, 9.9, -12, 1234.5, -1234567.891);

	foreach (array('tr' => array(',', '.'), 'en' => array('.', ',')) as $language => $marks) {
		foreach (array('router.php', 'view_orders.php') as $script) {
			foreach (array(array('TRY', '&#8378;', 'TRY', '&#8378;', 1), array('JPY', '&yen;', 'JPY', '&yen;', 1), array('TRY', '&#8378;', 'USD', '$', 0.5)) as $money) {
				$out = currency_sign_test_run($language, $language, $script, '', $money);

				if ($out === null) {
					return;
				}

				$old = function ($amount, $symbol, $suffix, $code, $exact = false) use ($marks) {
					$places = (($code === 'JPY') && (fmod(round($amount * 100), 100) == 0)) ? 0 : 2;
					$minus = $exact ? ($amount < 0) : (round($amount, 2) < 0);

					return ($minus ? '-' : '') . $symbol . number_format(abs($amount), $places, $marks[0], $marks[1]) . $suffix;
				};
				$text = html_entity_decode($money[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
				$suffix = ($money[0] === $money[2]) ? '' : ' ' . $money[2];
				$shown = html_entity_decode($money[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
				$where = $language . ', ' . $script . ', ' . $money[2];

				foreach ($amounts as $i => $amount) {
					$minor = (int) round($amount * 100) / 100;
					pg_assert_same($old($amount, $money[1], '', $money[0]), $out['format'][$i], $where . ': a figure');
					pg_assert_same($old($amount, '', ' CHF', 'CHF'), $out['code'][$i], $where . ': a currency named by its code');
					pg_assert_same($old($amount, $text, '', $money[0]), $out['text'][$i], $where . ': plain text');
					pg_assert_same($old($amount * $money[4], $money[3], $suffix, $money[2]), $out['visitor'][$i], $where . ': the visitor\'s currency');
					pg_assert_same($old($amount * $money[4], $shown, $suffix, $money[2]), $out['visitor_text'][$i], $where . ': the same as text');
					pg_assert_same($old($amount, $money[1], '', $money[0], true), $out['panel'][$i], $where . ': the panel');
					pg_assert_same($old($amount * $money[4], $money[3], $suffix, $money[2]), $out['price'][$i], $where . ': a price');
					pg_assert_same('<span style="text-decoration: line-through; white-space: nowrap">' . $old($amount * $money[4], $money[3], $suffix, $money[2])
						. '</span> <span style="white-space: nowrap" class="software_discounted_price">' . $old($amount / 2 * $money[4], $money[3], $suffix, $money[2]) . '</span>',
						$out['struck'][$i], $where . ': a struck price');
					pg_assert_same($old($minor, $text, '', $money[0]), $out['order'][$i], $where . ': an order\'s amount');
					pg_assert_same($old($minor, $text, '', $money[0]), $out['erp'][$i], $where . ': a paper');
				}

				pg_assert_same('-¤1', $out['script'], $where . ': the scripts');
			}
		}
	}
}

// The panel here is English in every case: the page alone decides.
function test_currency_sign_follows_the_page()
{
	$n = "\u{00A0}";
	$sites = array(
		'de'    => array("1.234,50{$n}€", "-12,00{$n}€", "1.234,50{$n}CHF", "+1.234,50{$n}€"),
		'nl'    => array("€{$n}1.234,50", "€{$n}-12,00", "1.234,50{$n}CHF", "€{$n}+1.234,50"),
		'pl'    => array("1{$n}234,50{$n}€", "-12,00{$n}€", "1{$n}234,50{$n}CHF", "+1{$n}234,50{$n}€"),
		'pt-BR' => array("€{$n}1.234,50", "-€{$n}12,00", "1.234,50{$n}CHF", "+€{$n}1.234,50"),
		'ar'    => array("1,234.50{$n}€", "-12.00{$n}€", "1,234.50{$n}CHF", "+1,234.50{$n}€"),
		'bn'    => array('1,234.50€', '-12.00€', "1,234.50{$n}CHF", '+1,234.50€'),
		'ja'    => array('€1,234.50', '-€12.00', "1,234.50{$n}CHF", '+€1,234.50'),
	);

	foreach ($sites as $site => $wanted) {
		$out = currency_sign_test_run($site, 'en', 'router.php');

		if ($out === null) {
			return;
		}

		foreach (array('text', 'visitor_text', 'order', 'erp') as $kind) {
			pg_assert_same($wanted[0], $out[$kind][5], $site . ': ' . $kind);
			pg_assert_same($wanted[1], $out[$kind][4], $site . ': ' . $kind . ' below zero');
		}

		pg_assert_same(str_replace('€', '&euro;', $wanted[0]), $out['price'][5], $site . ': a price, its symbol as stored');
		pg_assert_contains(str_replace('€', '&euro;', $wanted[0]) . '</span> <span', $out['struck'][5], $site . ': a struck price');
		pg_assert_same(str_replace($n . 'CHF', ' CHF', $wanted[2]), $out['code'][5], $site . ': a currency named by its code');
		pg_assert_same($wanted[3], $out['count'][5], $site . ': a difference with its plus');
		pg_assert_same('&euro;1,234.50', $out['staff'], $site . ': a line for the staff is the panel\'s');
		pg_assert_same("€{$n}1.234,50", $out['mail'], $site . ': an e-mail in Dutch');
	}

	// The panel by its own language, whatever the site is written in.
	$panel = currency_sign_test_run('de', 'en', 'view_orders.php');
	pg_assert_same('&euro;1,234.50', $panel['panel'][5], 'an English panel of a German site');
	$panel = currency_sign_test_run('en', 'de', 'view_orders.php');
	pg_assert_contains("{$n}&euro;", $panel['panel'][5], 'a German panel of an English site');

	// A second currency beside the shop's own: sign, then its code.
	$picked = currency_sign_test_run('de', 'en', 'router.php', '', array('EUR', '&euro;', 'USD', '$', 2));
	pg_assert_same("2.469,00{$n}$ USD", $picked['visitor'][5], 'a picked currency');
	$yen = currency_sign_test_run('de', 'en', 'router.php', '', array('JPY', '&yen;', 'JPY', '&yen;', 1));
	pg_assert_same("-12{$n}¥", $yen['visitor_text'][4], 'a currency without decimals');
}

function test_currency_sign_table_and_choice()
{
	pg_tr_load();
	$n = "\u{00A0}";

	foreach (pg_tr_known_languages() as $code => $row) {
		pg_assert_true(in_array($row[6] ?? null, array('-¤1', '-¤ 1', '¤ -1', '-1 ¤', '-1¤'), true), $code . ' has a pattern');

		$before = pg_money_sign_pattern_of($row[6], 'before');
		$after = pg_money_sign_pattern_of($row[6], 'after');
		pg_assert_true(strpos($before, '¤') < strpos($before, '1'), $code . ': always before');
		pg_assert_true(strpos($after, '¤') > strpos($after, '1'), $code . ': always after');
		pg_assert_false(strpos($before . $after, ' '), $code . ': no space a line can break at');
	}

	pg_assert_same('-¤1', pg_money_sign_pattern_of('-1 ¤', 'before'), 'German, always before');
	pg_assert_same("¤{$n}-1", pg_money_sign_pattern_of('¤ -1', 'before'), 'Dutch keeps its space');
	pg_assert_same("-1{$n}¤", pg_money_sign_pattern_of('-¤1', 'after'), 'Turkish, always after');
	pg_assert_same('-1¤', pg_money_sign_pattern_of('-1¤', 'after'), 'Bengali keeps its way');
	pg_assert_same("-1{$n}¤", pg_money_sign_pattern_of('-1 ¤', ''), 'by language');

	pg_assert_same('5 USD', pg_money_placed('5', '', ' USD', '', '-1 ¤'), 'no sign, no space for it');
	pg_assert_same('-5', pg_money_placed('5', '', '', '-', '¤ -1'));
	pg_assert_same('-CHF 5', pg_money_placed('5', 'CHF ', '', '-', '-¤1'), 'a symbol kept with its blank');
	pg_assert_same("CHF{$n}5", pg_money_placed('5', 'CHF ', '', '', "¤{$n}-1"), 'one space, not two');
	pg_assert_same("11{$n}R1-", pg_money_placed('11', 'R1-', '', '', "-1{$n}¤"), 'a symbol is written as it is');
}

// The scripts' twins of pg_money_placed().
function test_currency_sign_scripts_write_the_same()
{
	if (!function_exists('exec') || (trim((string) @shell_exec('node --version 2>/dev/null')) === '')) {
		return;
	}

	pg_tr_load();
	$cases = array();

	foreach (array_unique(array_column(pg_tr_known_languages(), 6)) as $pattern) {
		foreach (array('', 'before', 'after') as $choice) {
			$own = pg_money_sign_pattern_of($pattern, $choice);

			foreach (array(array('€', ''), array('$', ' USD'), array('', ' CHF'), array('CHF ', '')) as $marks) {
				foreach (array(false, true) as $negative) {
					$cases[] = array($own, '1,234.50', $marks[0], $marks[1], $negative, pg_money_placed('1,234.50', $marks[0], $marks[1], $negative ? '-' : '', $own));
				}
			}
		}
	}

	$cut = function ($file, $from, $to) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$start = strpos($source, $from);
		$end = ($start === false) ? false : strpos($source, $to, $start);
		pg_assert_true($end !== false, $file . ': ' . $from . ' is found');

		return substr($source, (int) $start, (int) $end - (int) $start);
	};
	$format = 'software_money_format = {decimal: ".", thousands: ",", sign: c[0], symbol: "?"};';
	$scripts = array(
		'frontend.src.js' => array($cut('frontend.src.js', 'function software_place_money(', 'function software_format_money('), $format . 'return software_place_money(c[1], c[2], c[3], c[4]);'),
		'frontend.min.js' => array($cut('frontend.min.js', 'function software_place_money(', 'function software_format_money('), $format . 'return software_place_money(c[1], c[2], c[3], c[4]);'),
		'backend.src.js' => array('var window = {};' . $cut('assets/js/backend.src.js', 'window.pgMoneyPlaced = ', "// The page's form token."), 'return window.pgMoneyPlaced(c[0], c[1], c[2], c[3], c[4]);'),
		// The designer has no suffix, and a visitor's symbol for none.
		'style_designer.src.js' => array($cut('assets/js/style_designer.src.js', 'function _sdMoney(', "\n\n"), $format . 'return c[2] && !c[3] ? _sdMoney(c[4] ? -1234.5 : 1234.5, c[2]) : c[5];'),
	);

	foreach ($scripts as $name => $script) {
		$file = tempnam(sys_get_temp_dir(), 'pgsign') . '.js';
		file_put_contents($file, "var software_money_format;\n" . $script[0] . "\nconsole.log(JSON.stringify(" . json_encode($cases) . '.map(function (c) { ' . $script[1] . ' })));');
		$lines = array();
		exec('node ' . escapeshellarg($file) . ' 2>&1', $lines);
		unlink($file);
		pg_assert_same(array_column($cases, 5), json_decode(implode("\n", $lines), true), $name . ': ' . implode("\n", array_slice($lines, 0, 5)));
	}
}

// The till's quick amounts are whole figures, whatever stands behind them.
function test_currency_sign_till_quick_amounts()
{
	if (!function_exists('exec') || (trim((string) @shell_exec('node --version 2>/dev/null')) === '')) {
		return;
	}

	$panel = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$till = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/add_order.js');
	pg_assert_true((bool) preg_match('/window\.pgMoneyPlaced = function .*?\n\};/s', $panel, $placed), 'pgMoneyPlaced() is found');
	pg_assert_true((bool) preg_match('/    function amountText\(.*?(?=\n\n    \/\/)/s', $till, $money), 'the till\'s money functions are found');
	$file = tempnam(sys_get_temp_dir(), 'pgtill') . '.js';
	file_put_contents($file, 'var window = {}, cfg, decimalMark = ",", thousandsMark = ".", moneyStep = 1;' . "\n" . $placed[0] . "\n" . $money[0] . "\n"
		. 'var out = []; [["-1 ¤", "€"], ["-¤1", "₺"]].forEach(function (c) { cfg = {sign: c[0], symbol: c[1]}; out.push(money(100000, true), money(-123450)); });'
		. 'moneyStep = 100; out.push(money(100000), money(100000, true)); console.log(JSON.stringify(out));');
	$lines = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $lines);
	unlink($file);
	pg_assert_same(array('1.000 €', '-1.234,50 €', '₺1.000', '-₺1.234,50', '₺1.000', '₺1.000'), json_decode(implode("\n", $lines), true), implode("\n", array_slice($lines, 0, 5)));
}

// What reads a printed amount back, or measures it.
function test_currency_sign_readers_of_a_printed_amount()
{
	$n = "\u{00A0}";
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');
	$german = array('decimal' => ',', 'thousands' => '.');

	pg_assert_same('1,234.56', pg_order_page_list_amount_term("1.234,56{$n}€", $german, '€'), 'an amount copied from the list finds it');
	pg_assert_same('1,234.56', pg_order_page_list_amount_term("€{$n}1.234,56", $german, '€'));
	pg_assert_same(-12.5, pg_parse_amount("-12,50{$n}€"));
	pg_assert_same("<small>€</small>-5,00", pg_report_figure_value_html("€{$n}-5,00"), 'a figure of a report');
	pg_assert_same('5,00<small>€</small>', pg_report_figure_value_html("5,00{$n}€"));

	// An SMS stays in the short alphabet.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms_reply.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms_messages.php');
	$order = array('id' => 1, 'order_number' => 7, 'total' => 123450, 'billing_first_name' => 'Ada', 'billing_last_name' => 'Test');
	$parts = pg_order_money_parts('EUR', 'TRY', '&#8378;', array('EUR' => '€'));
	$total = pg_tr_hold_language('de', function () use ($order, $parts) {
		return pg_sms_order_fields($order, $parts)['total'];
	});
	pg_assert_same('1.234,50 €', $total, 'a plain space beside the sign');
	pg_assert_same('gsm', pg_sms_parts('Total ' . $total)['encoding']);
}

// The setting stands beside the languages and is one config_text row.
function test_currency_sign_setting()
{
	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/languages.php');
	$save = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/languages.save.php');

	pg_assert_contains('<select name="currency_sign" id="currency_sign"', $screen);
	pg_assert_contains("pg_config_text_save('currency_sign', in_array(\$currency_sign, array('before', 'after'), true) ? \$currency_sign : '');", $save);
	pg_assert_contains("pg_config_text('currency_sign')", pg_test_function_source('pg_money_sign_choice'));
}

// No place puts a currency sign beside a figure by itself. The ones named
// here do, each for its reason.
function test_currency_sign_no_place_writes_it_by_itself()
{
	$allowed = array(
		// A box a person types an amount into: the sign is the box's label.
		'get_order_form.php' => 1, 'get_express_order.php' => 1, 'get_shopping_cart.php' => 1,
		// A cell of a spreadsheet shows the format its file holds.
		'assets/js/pg_office_view.js' => 1, 'includes/fn/office.php' => 1,
		// The legal limits and the smallest order, in the store country's separators.
		'includes/settings/accounting.php' => 3,
		// An exchange rate: "1 $ = 41,20 ₺".
		'includes/dashboard/v2/cards/fx.php' => 1, 'includes/dashboard/widgets/widget_16.php' => 1,
		// Only on a page without frontend.js, where no language is known.
		'includes/fn/widgets_express_order.php' => 6,
	);
	$symbol = '(?:[$\w]*(?:symbol|SYMBOL)|\$?(?:sym|cur|curr|currency)|(?:C|cfg|data|meta|marks)\.(?:currency|symbol|currencySymbol))\b(?:\(\)|\'\]|"\]|\)|,\s*ENT_[^)]*\))*';
	$figure = '(?:\w*number_format|pg_format_\w+|pg_money_\w+|prepare_\w+|erp_\w+|round|abs|\$\w*(?:amount|price|total|cost|figure|value|text)\w*|\$amounts\[|\$form->output_field|\'\^\^amount|\'\d|\(\$)';
	$patterns = array(
		'php' => array(
			'/' . $symbol . '\s*\.\s*(?:h\()?' . $figure . '/',
			'/(?:number_format|pg_format_number|pg_money_figure|pg_format_input_amount)\(.{0,200}\)\s*\.\s*(?:\'[^\']?\'\s*\.\s*)?(?:h\()?(?:html_entity_decode\()?(?:\(string\)\s*)?\$?\w*(?:symbol|SYMBOL)\b/',
			'/[\'"][₺€£$][\'"]\s*\.\s*' . $figure . '/u',
			'/\$rate_display \. \' \' \. BASE_CURRENCY_SYMBOL/',
		),
		'js' => array(
			'/(?:\b\w*[sS]ymbol|\bsym|BASE_SYMBOL|\b(?:C|cfg|data|marks)\.currency|_symbol\|\|""\))\)?\s*\+\s*(?![\'"]<|\'|array\()[(\w+]/',
			'/(?:figure|price|amount|text|toFixed\(2\)|join\([^)]*\))\w*\)?\s*\+\s*(?:[\'"] ?[\'"]\s*\+\s*)?(?:\w+\.)*(?:\w*[sS]ymbol|sym)\b/',
			'/attr\("data-symbol"\) \+/',
			'/html\(\w*symbol\)\.text\(\) \+/',
		),
	);
	$found = array();
	$scanned = 0;
	$files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS), function ($file) {
		return !$file->isDir() || !in_array($file->getFilename(), array('vendor', 'lib', 'data', 'local', 'migrations', 'dompdf', 'node_modules'), true);
	}));

	foreach ($files as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if (!preg_match('/\.(php|js)$/', $path, $kind) || (strpos($path, '.min.') !== false)) {
			continue;
		}

		$scanned++;

		foreach (explode("\n", (string) file_get_contents($file->getPathname())) as $number => $line) {
			if ((stripos($line, 'sym') === false) && (stripos($line, 'curr') === false) && !preg_match('/[\'"][₺€£$][\'"]/u', $line)) {
				continue;
			}

			if (preg_match('#^\s*(//|\*|/\*)#', $line)) {
				continue;
			}

			// A PHP file writes scripts too.
			foreach (($kind[1] === 'php') ? array_merge($patterns['php'], $patterns['js']) : $patterns['js'] as $pattern) {
				if (preg_match($pattern, $line)) {
					$found[$path][] = ($number + 1) . ': ' . trim(substr($line, 0, 160));
					break;
				}
			}
		}
	}

	pg_assert_true($scanned > 1000, 'the product tree was read');

	foreach ($found as $path => $lines) {
		pg_assert_true(count($lines) <= ($allowed[$path] ?? 0), $path . ' writes a currency sign beside a figure: use pg_money_placed() or its twins. ' . implode(' | ', $lines));
	}

	foreach ($allowed as $path => $count) {
		pg_assert_same($count, count($found[$path] ?? array()), $path . ': as many as named here');
	}
}

// The installer stores "AED" with a no-break space after it, which trim()
// leaves on: a sign after the figure ended in a blank.
function test_currency_sign_stored_with_a_no_break_space()
{
	foreach (array("AED\u{00A0}", 'AED ', 'AED&nbsp;', 'AED&#160;') as $stored) {
		pg_assert_same("29.31\u{00A0}AED", pg_money_placed('29.31', $stored, '', '', "-1\u{00A0}¤"), 'after the figure');
		pg_assert_same("AED\u{00A0}-29.31", pg_money_placed('29.31', $stored, '', '-', "¤\u{00A0}-1"), 'before it, with the language\'s own space');
	}

	pg_assert_same("AED\u{00A0}29.31", pg_money_placed('29.31', "AED\u{00A0}", '', '', '-¤1'), 'right before the figure the blank stays');
	pg_assert_same('&#8380;', pg_money_symbol_bare('&#8380;'), 'a sign without a blank');
	pg_assert_same("\xA0x", pg_money_symbol_bare("\xA0x "), 'text that is not UTF-8');
}

// Spanish is written in two ways: the sign after the figure in Spain, before
// it in the Americas.
function test_currency_sign_spanish_asks_the_stores_country()
{
	foreach (array('MX', 'GT', 'CR', 'PA', 'DO', 'US', 'EC', 'BO', 'CL', 'mx') as $country) {
		pg_assert_same('-¤1', pg_money_sign_for_country('es', '-1 ¤', $country), 'close to the figure: ' . $country);
	}

	foreach (array('PE', 'AR', 'CO', 'UY', 'PY') as $country) {
		pg_assert_same('-¤ 1', pg_money_sign_for_country('es', '-1 ¤', $country), 'with a space: ' . $country);
	}

	foreach (array('ES', 'DE', '') as $country) {
		pg_assert_same('-1 ¤', pg_money_sign_for_country('es', '-1 ¤', $country), 'after the figure: ' . $country);
	}

	pg_assert_same('-1 ¤', pg_money_sign_for_country('de', '-1 ¤', 'MX'));
	pg_assert_same('-¤1', pg_money_sign_for_country('en', '-¤1', 'AR'));

	$source = pg_test_function_source('pg_money_sign_pattern');
	pg_assert_true(strpos($source, 'pg_number_store_country()') !== false, 'the sign asks the country the separators ask');
}
