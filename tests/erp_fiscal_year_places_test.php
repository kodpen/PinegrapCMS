<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Every place of the ERP that still counts a year as the calendar year: a
 * '01-01' or '12-31', date('Y'), SQL YEAR(), the year cut out of a date, or
 * a year made with mktime(). The firm sets the day its fiscal year starts on
 * (includes/erp/fiscal_year.php), so a place that is not on the list fails
 * here and is told to ask that module; a place that went is taken off.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The patterns of a calendar year in a PHP source without its comments.
function erp_fiscal_year_places_test_patterns()
{
	return array(
		// '01-01' or '12-31' that ends a date.
		'/01-01(?!\d)|12-31(?!\d)/',
		// date('Y'), gmdate("y"), ->format('Y').
		'/(?:\b(?:gm)?date|->format)\s*\(\s*[\'"][yYo][\'"]/',
		// YEAR(column) in SQL, DATE_FORMAT(column, '%Y') and the year units.
		'/(?<![A-Za-z_>$])YEAR\s*\(/',
		'/[\'"]%[Yy]\\\\?[\'"]|EXTRACT\s*\(\s*YEAR/',
		// The year cut out of a date as a number.
		'/\(int\)\s*substr\s*\((?:[^()]|\([^()]*\))*,\s*0,\s*4\s*\)/',
		// 1 January by mktime() or in words.
		'/mktime\s*\(\s*0,\s*0,\s*0,\s*1,\s*1,/',
		'/(?:first day of january|1 january|january 1)/i',
		'/\[\s*[\'"](?:year|tm_year)[\'"]\s*\]\s*\+\s*1900|getdate\s*\(/',
	);
}

/**
 * The places of one source, by the function they stand in ('' for the
 * screen's own code).
 *
 * @param string $source
 * @return array function => number of places
 */
function erp_fiscal_year_places_test_find($source)
{
	$parts = array('' => '');
	$function = '';
	$waiting = false;
	$depth = 0;
	$opened = 0;

	foreach (token_get_all($source) as $token) {
		$text = is_array($token) ? $token[1] : $token;
		$type = is_array($token) ? $token[0] : null;

		if (($type === T_COMMENT) || ($type === T_DOC_COMMENT)) {
			continue;
		}

		if (($type === T_FUNCTION) && ($function === '')) {
			$waiting = true;
		} elseif ($waiting && ($type === T_STRING)) {
			$function = $text;
			$opened = $depth;
			$parts[$function] = '';
			$waiting = false;
		} elseif ($waiting && ($text === '(')) {
			// A function without a name belongs to what holds it.
			$waiting = false;
		}

		$parts[$function] .= $text;

		if (($text === '{') || ($type === T_CURLY_OPEN) || ($type === T_DOLLAR_OPEN_CURLY_BRACES)) {
			$depth++;
		} elseif ($text === '}') {
			$depth--;

			if (($function !== '') && ($depth === $opened)) {
				$function = '';
			}
		}
	}

	$found = array();

	foreach ($parts as $name => $code) {
		$count = 0;

		foreach (erp_fiscal_year_places_test_patterns() as $pattern) {
			$count += preg_match_all($pattern, $code);
		}

		if ($count > 0) {
			$found[(string) $name] = $count;
		}
	}

	return $found;
}

// The ERP's sources: the module and its screens at the root.
function erp_fiscal_year_places_test_files()
{
	$files = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes/erp', FilesystemIterator::SKIP_DOTS)) as $file) {
		if ($file->getExtension() === 'php') {
			$files[] = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));
		}
	}

	foreach (glob(PG_FUNCTIONS_DIR . '/*erp_*.php') as $file) {
		$files[] = basename($file);
	}

	sort($files);

	return array_values(array_diff($files, array('includes/erp/fiscal_year.php')));
}

/**
 * The list: what the place does with the year => file => function ('' for the
 * screen's own code) => number of places.
 */
function erp_fiscal_year_places_test_list()
{
	return array(
		// A year picked or proposed as a period: follows the fiscal year next.
		'period' => array(
			// "This year" of the period links.
			'erp_cashflow.php' => array('' => 1),
			// The quarter and the year picked when the address names none.
			'erp_profit.php' => array('' => 2),
			'erp_profitability.php' => array('' => 2),
			'erp_vat_report.php' => array('' => 2),
			// The years the expenses list offers.
			'includes/erp/expenses.php' => array('erp_expense_period_years' => 2),
			// The year filter of the files screen.
			'includes/erp/files.php' => array('erp_files_list' => 1, 'erp_files_expense_list' => 1),
			// The day a late fee is counted from, and what the API says of it.
			'includes/erp/late_fee.php' => array('erp_late_fee_default_from' => 1),
			'includes/erp/api.php' => array('erp_api_routes' => 2),
			'includes/erp/profit.php' => array('erp_profit_period' => 2, 'erp_profit_period_choices' => 1, 'erp_profit_period_title' => 2),
			// The first day of a reconciliation letter's statement.
			'includes/erp/reconciliation.php' => array('erp_reconciliation_options' => 1),
		),
		// The year a document number is counted in (issue_year).
		'number' => array(
			'includes/erp/edoc/service.php' => array('erp_edoc_invoice_redate_allowed' => 1),
			'includes/erp/invoice_manual.php' => array('erp_invoice_issue' => 1),
			'includes/erp/numbering.php' => array('erp_number_styles' => 1, 'erp_number_years' => 1),
			'includes/erp/order_bridge.php' => array('erp_invoice_from_order_locked' => 1),
			'includes/erp/purchase_orders.php' => array('erp_purchase_order_save' => 1),
			'includes/erp/quotes.php' => array('erp_quote_save' => 1),
			'includes/erp/returns.php' => array('erp_invoice_return' => 1),
			'includes/erp/waybills.php' => array('erp_waybill_create_locked' => 1),
		),
		// The calendar year by law: the e-Fatura threshold of Türkiye.
		'law' => array(
			'includes/erp/efatura_threshold.php' => array('erp_efatura_threshold_years' => 1, 'erp_efatura_threshold_sales' => 2, 'erp_efatura_threshold_cache_fresh' => 1),
		),
		// The first and the last day a date field takes.
		'bounds' => array(
			'edit_erp_till.php' => array('' => 4),
			'erp_invoices.php' => array('' => 2),
			'erp_profit.php' => array('' => 4),
			'erp_profitability.php' => array('' => 4),
			'erp_vat_report.php' => array('' => 4),
			'includes/erp/api_resources.php' => array('erp_api_report_period' => 1),
		),
		// A date taken apart to build a day, or a stand-in for no date.
		'no year' => array(
			'includes/erp/accountant.php' => array('erp_accountant_period' => 1),
			'includes/erp/invoice_recurring.php' => array('erp_invoice_recurring_day' => 1),
			'includes/erp/late_fee.php' => array('erp_late_fee_invoices' => 1),
			'includes/erp/notify.php' => array('erp_overdue_calendar_slot' => 1, 'erp_overdue_period_sent' => 1),
			'includes/erp/order_bridge.php' => array('erp_invoice_from_order_locked' => 1),
			'includes/erp/remainder.php' => array('erp_remainder_late_fee_sql' => 1),
			'includes/erp/stock_plan.php' => array('erp_stock_plan_day_sort_value' => 1),
		),
	);
}

function test_erp_fiscal_year_places_reads_a_source()
{
	$source = "<?php\n// date('Y') in a comment\n\$a = date('Y');\nfunction one(\$d) { \$f = function () { return date('Y-m-d'); }; return (int) substr((string) \$d, 0, 4) . \"-01-01\"; }\nfunction two() { return \"{\$a} YEAR(doc_date)\"; }\n\$b = '1000-01-011';\n";
	pg_assert_same(array('' => 1, 'one' => 2, 'two' => 1), erp_fiscal_year_places_test_find($source), 'by function, comments left out');
	pg_assert_same(array(), erp_fiscal_year_places_test_find("<?php \$a = date('Y-m-d') . fiscal_year(1) . substr(\$month, 0, 4);"), 'a whole date and a label are no year');
}

function test_erp_fiscal_year_places_are_all_listed()
{
	$listed = array();

	foreach (erp_fiscal_year_places_test_list() as $files) {
		foreach ($files as $file => $functions) {
			foreach ($functions as $function => $count) {
				$listed[$file][$function] = (isset($listed[$file][$function]) ? $listed[$file][$function] : 0) + $count;
			}
		}
	}

	foreach (erp_fiscal_year_places_test_files() as $file) {
		$found = erp_fiscal_year_places_test_find((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
		$known = isset($listed[$file]) ? $listed[$file] : array();

		foreach ($found + $known as $function => $unused) {
			$now = isset($found[$function]) ? $found[$function] : 0;
			$was = isset($known[$function]) ? $known[$function] : 0;
			$place = $file . (($function === '') ? '' : ', ' . $function . '()');

			pg_assert_same($was, $now, ($now > $was)
				? $place . ' counts a year from 1 January. The firm sets the day its fiscal year starts on: ask erp_fiscal_year_of() in includes/erp/fiscal_year.php, and list the place here only when it is the calendar year by law or no year at all'
				: $place . ' no longer counts a year from 1 January: take it off the list');
		}

		unset($listed[$file]);
	}

	pg_assert_same(array(), array_keys($listed), 'no listed file is gone');
}
