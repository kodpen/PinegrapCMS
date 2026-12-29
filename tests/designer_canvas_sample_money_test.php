<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The amounts of the canvas samples: the designer writes one as
 * pg_format_money() does in every currency, and no sample carries a sign or
 * a code of its own.
 */

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_currency.php');

function designer_sample_money_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
}

function designer_sample_money_cut($source, $from, $to)
{
	$start = strpos($source, $from);
	$end = ($start === false) ? false : strpos($source, $to, $start);
	pg_assert_true($end !== false, $from . ' is found');

	return substr($source, (int) $start, (int) $end - (int) $start);
}

// Dollar, euro, yen (no decimals) and Kuwaiti dinar (three).
function test_designer_sample_money_is_written_as_the_site_writes_it()
{
	if (!function_exists('exec') || (trim((string) @shell_exec('node --version 2>/dev/null')) === '')) {
		return;
	}

	$amounts = array(0, 50, 900, 1050, 49.9, 9.98, 1183.9);
	$cases = array();
	$expected = array();
	foreach (array('USD' => '$', 'EUR' => 'E', 'JPY' => 'Y', 'KWD' => 'K') as $code => $symbol) {
		$decimals = pg_currency_written_decimals($code);
		foreach ($amounts as $amount) {
			// A sample is rounded where the currency has no decimals; a
			// stored price keeps its fraction there.
			$sample = ($decimals === 0) ? round($amount) : $amount;
			$cases[] = array($code, $symbol, $decimals, $amount);
			$expected[] = array(
				$symbol . pg_money_figure($sample, $code),
				$symbol . pg_money_figure($sample, $code),
				$symbol . pg_money_figure($amount, $code),
				pg_money_figure($sample, $code) . ' ' . $code,
			);
		}
	}

	$separators = pg_number_separators();
	$functions = designer_sample_money_cut(designer_sample_money_source(), 'function _sdBaseCurrencyCode(', '    // A stored number with the marks');
	$file = tempnam(sys_get_temp_dir(), 'pgsample') . '.js';
	file_put_contents($file, "var software_money_format;\n" . $functions . "\nconsole.log(JSON.stringify(" . json_encode($cases) . '.map(function (c) {'
		. ' var marks = ' . json_encode($separators) . ';'
		// The visitor's currency, then the shop's own beside another picked one.
		. ' software_money_format = {decimal: marks.decimal, thousands: marks.thousands, sign: "-¤1", symbol: c[1], decimals: c[2], base: {symbol: c[1], code: c[0], decimals: c[2]}};'
		. ' var own = _sdMoney(c[3]);'
		. ' software_money_format.symbol = "?"; software_money_format.decimals = 2;'
		. ' return [own, _sdMoney(c[3], c[1], true), _sdMoney(c[3], c[1]), _sdMoneyCoded(c[3])]; })));');
	$lines = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $lines);
	unlink($file);
	pg_assert_same($expected, json_decode(implode("\n", $lines), true), implode("\n", array_slice($lines, 0, 5)));
}

// A sign or a code typed into a sample stands beside totals in the shop's
// currency.
function test_designer_samples_carry_no_currency_of_their_own()
{
	$source = designer_sample_money_source();
	$parts = array(
		array('var SD_LIST_SAMPLE_ROWS = {', "\n    };"),
		array('var _SD_LIST_ROW_PREVIEWS = {', "\n    };"),
		array('var _SD_LIST_CARD_SAMPLES = {', "\n    };"),
		array('function _sdOrderSample(', "\n    }\n"),
		array('function _sdAccountSample(', "\n    }\n"),
		array('function _sdAccountSectionHtml(', "\n    }\n"),
		array('function _sdCatalogDetailSectionHtml(', "\n    }\n"),
	);
	foreach ($parts as $part) {
		$text = designer_sample_money_cut($source, $part[0], $part[1]);
		pg_assert_same(0, preg_match_all('/₺|€|\$\d|\bTRY\b|\bUSD\b/u', $text, $found), $part[0] . ' ' . implode(' ', $found[0]));
	}
	// Texts a new block is born with, and the values outside the lists.
	pg_assert_same(0, preg_match_all('/\'[^\'\n]*(?:₺\d|\(\$\d)[^\'\n]*\'/u', $source, $found), implode(' ', $found[0]));
}
