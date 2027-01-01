<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an order says about the legal documents
 * (orders.legal_acceptance): an empty one is read as both documents accepted,
 * so every door that writes or completes an order fills it, with "no document
 * shown" where its buyer was shown none. The doors are found in the source: a
 * new one fails here until it says what it does.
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

/** The function a place of a file stands in, '' for the file's own code. */
function order_says_documents_test_function_at($source, $at)
{
	return preg_match_all('/^function\s+(\w+)\s*\(/m', substr($source, 0, $at), $found) ? end($found[1]) : '';
}

/** A function of the product's, '' as the name for a whole file. */
function order_says_documents_test_part($path, $function)
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);

	if ($function === '') {
		return $source;
	}

	return preg_match('/^function ' . $function . '\(.*?^\}/ms', $source, $found) ? $found[0] : '';
}

/**
 * Every place of the product's code a pattern finds, as path:function.
 *
 * @param string $pattern
 * @param string $word    a word every match holds, for a quick first look
 * @return string[]
 */
function order_says_documents_test_places($pattern, $word)
{
	static $sources = null;

	if ($sources === null) {
		$sources = array();

		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
			$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

			if ((substr($path, -4) !== '.php') || preg_match('~^(data|vendor|includes/(local|vendor|lib|migrations))/~', $path)) {
				continue;
			}

			$source = (string) file_get_contents($file->getPathname());

			if (stripos($source, 'orders') !== false) {
				$sources[$path] = str_replace("\r\n", "\n", $source);
			}
		}
	}

	$places = array();

	foreach ($sources as $path => $source) {
		if ((stripos($source, $word) === false) || !preg_match_all($pattern, $source, $found, PREG_OFFSET_CAPTURE)) {
			continue;
		}

		foreach ($found[0] as $match) {
			// A comment that names the statement or the function is no door.
			$line = ltrim(substr($source, (int) strrpos(substr($source, 0, $match[1]), "\n"), 200));

			if (preg_match('~^(\*|//|#|/\*)~', $line) !== 1) {
				$places[] = $path . ':' . order_says_documents_test_function_at($source, $match[1]);
			}
		}
	}

	$places = array_values(array_unique($places));
	sort($places);

	return $places;
}

/**
 * Every door that writes an orders row. 'cart' opens an incomplete order that
 * another door completes; every other one names what its own code writes.
 */
function test_order_says_documents_every_door_that_writes_an_order()
{
	$doors = array(
		'includes/api/outbound/orders.php:mp_order_write' => 'pg_order_no_document_shown_json(time())',
		'includes/fn/ecommerce.php:initialize_order' => 'cart',
		'includes/fn/form_payments.php:pg_form_payment_order_insert' => "\$order['legal_acceptance'] = pg_form_payment_order_language(",
		'includes/fn/local_order.php:pg_local_order_open' => 'cart',
		'includes/fn/subscription_renewal.php:pg_subscription_renewal_order_write' => "\$columns['legal_acceptance'] = pg_order_no_document_shown_json(\$now, \$language)",
		'order_history_reorder.php:' => 'cart',
	);

	$found = order_says_documents_test_places('/\b(?:INSERT|REPLACE)\s+(?:IGNORE\s+)?INTO\s+`?orders`?(?![\w`])/i', 'orders');
	$known = array_keys($doors);
	sort($known);
	pg_assert_same($known, $found, 'a door that writes an order says here what it writes into legal_acceptance');

	foreach ($doors as $place => $writes) {
		list($path, $function) = explode(':', $place);
		$part = order_says_documents_test_part($path, $function);
		pg_assert_true($part !== '', $place);

		if ($writes === 'cart') {
			pg_assert_false(preg_match("/status\\s*=\\s*'(?!incomplete)\\w+'/", $part) === 1, $place . ' opens a cart only');
		} else {
			pg_assert_contains($writes, $part, $place);
		}
	}
}

/** Every door that completes an order, and every caller of the shared one. */
function test_order_says_documents_every_door_that_completes_an_order()
{
	// A campaign has the same word for its end.
	$completes = array_values(array_filter(
		order_says_documents_test_places("/(?<!AND )(?<!WHERE )status\\s*=\\s*'complete'\\s*[,\"]/", "'complete'"),
		function ($place) {
			list($path, $function) = explode(':', $place);

			return preg_match('/(UPDATE|INTO)\s+orders\b/i', order_says_documents_test_part($path, $function)) === 1;
		}));

	pg_assert_same(array(
		'includes/api/outbound/orders.php:mp_order_write',
		'includes/fn/local_order.php:pg_local_order_complete',
		'includes/fn/order_completion.php:pg_order_complete_query',
	), $completes, 'an order is completed here only');

	$local = order_says_documents_test_part('includes/fn/local_order.php', 'pg_local_order_complete');
	pg_assert_contains("legal_acceptance = COALESCE(legal_acceptance, '\" . escape(pg_order_no_document_shown_json(\$now)) . \"'),", $local, 'the counter sale, the API: none shown');
	pg_assert_contains("\" . \$sql_legal . \"\n            last_modified_timestamp", $local);

	pg_assert_same(array(
		'includes/fn/order_completion.php:pg_order_complete_from_payment',
		'includes/fn/order_follow.php:pg_order_follow_complete',
		'includes/fn/subscription_renewal.php:pg_subscription_renewal_order_write',
		'includes/fn/typed_submission_fee.php:pg_typed_fee_write',
		'submit_order.php:submit_order',
	), order_says_documents_test_places('/(?<![\w>$:])(?<!function )pg_order_complete\((?!\))/', 'pg_order_complete('), 'the callers of the shared completion');

	// The checkout hands over no acceptance, so the completion writes it; the
	// others complete a row its own door wrote.
	pg_assert_contains('pg_order_complete_keep_language($order_id, $documents, $context);', order_says_documents_test_part('includes/fn/order_completion.php', 'pg_order_complete'));
	$submit = order_says_documents_test_part('submit_order.php', '');
	$call = substr($submit, (int) strpos($submit, '= pg_order_complete('), 5000);
	pg_assert_false(strpos(substr($call, 0, (int) strpos($call, ');' . "\n\n")), "'legal_acceptance'") !== false, 'the checkout leaves it to the completion');
	pg_assert_contains('pg_order_no_document_shown_json(', order_says_documents_test_part('includes/fn/order_follow.php', 'pg_order_follow_columns'));
	pg_assert_contains('pg_form_payment_order_write(', order_says_documents_test_part('includes/fn/typed_submission_fee.php', 'pg_typed_fee_write'));
	pg_assert_contains('pg_form_payment_order_insert(', order_says_documents_test_part('includes/fn/booking_deposits.php', 'pg_booking_deposit_order_write'));
}

/**
 * The three doors that write their own row and the checkout's completion, run
 * with a database that hands back what it was asked to write.
 */
function order_says_documents_test_shop()
{
	static $ready = false;

	if ($ready) {
		return;
	}

	$ready = true;
	$code = 'namespace order_says_documents_shop;
		class written extends \Exception {}
		function defined($name) { return \defined($name); }
		function pg_schema_has($table, $column = "") { return $GLOBALS["order_says_documents"]["column"]; }
		function pg_tr_active() { return $GLOBALS["order_says_documents"]["language"] !== ""; }
		function pg_tr_language() { return $GLOBALS["order_says_documents"]["language"]; }
		function pg_tr_served_languages() { return array("ca", "de"); }
		function pg_legal_documents_enabled() { return $GLOBALS["order_says_documents"]["documents"]; }
		function pg_legal_kvkk_enabled() { return false; }
		function generate_order_reference_code() { return "REF"; }
		function db_value($sql) { return $GLOBALS["order_says_documents"]["row"]; }
		function db_q($sql, $params = array()) { throw new written(\json_encode(array($sql, $params))); }
		function db($sql) { throw new written(\json_encode(array($sql, array()))); }
		function e($value) { return \str_replace("\'", "\'\'", (string) $value); }
		function mp_order_match_product($account, $line) { return array("id" => 1, "name" => "SKU"); }
		function mp_order_contact($customer, $billing) { return 1; }
		function mp_order_address_lines($a, $b) { return array("address_1" => $a, "address_2" => $b); }
		function mp_order_totals($lines, $shipping) { return array("subtotal" => 1000, "tax" => 0, "discount" => 0, "shipping" => 0, "total" => 1000); }
		function pg_order_charged_for($currency, $date) { return null; }
		function pg_subscription_address_order($row, $order) { return $order; }
		function pg_subscription_renewal_figures($row, $item) { return array("total" => 1000); }
		function pg_subscription_renewal_tax_order($order, $vat, $today, $rate) { return $order; }
		function pg_subscription_renewal_line_rate($item, $figures) { return null; }
		function pg_subscription_renewal_currency_columns($order, $charged) { return array(); }
		function pg_subscription_renewal_charged_code($row, $order) { return "EUR"; }
		function pg_subscription_renewal_tax_columns($order) { return array(); }
		function pg_order_contact_there($order_id) { return 5; }
	';

	foreach (array(
		'includes/fn/form_payments.php:pg_form_payment_order_insert',
		'includes/fn/order_completion.php:pg_order_complete_keep_language',
		'includes/api/outbound/orders.php:mp_order_write',
		'includes/fn/subscription_renewal.php:pg_subscription_renewal_order_write',
	) as $place) {
		list($path, $function) = explode(':', $place);
		$code .= "\n" . order_says_documents_test_part($path, $function);
	}

	// mp_order_date() is the product's own where the marketplaces are loaded.
	eval($code . "\n" . order_says_documents_test_part('includes/api/outbound/orders.php', 'mp_order_date'));
}

/**
 * What a door writes into the column.
 *
 * @return array|null the note, null when nothing was written
 */
function order_says_documents_test_note($function, array $arguments, array $shop = array())
{
	order_says_documents_test_shop();
	$GLOBALS['order_says_documents'] = $shop + array('column' => true, 'language' => '', 'documents' => true, 'row' => null);

	try {
		call_user_func_array('order_says_documents_shop\\' . $function, $arguments);
	} catch (\order_says_documents_shop\written $written) {
		list($sql, $params) = json_decode($written->getMessage(), true);
		$text = $sql . ' ' . implode(' ', array_map('strval', $params));

		return preg_match('/\{"types".*?\}/', $text, $found) ? json_decode($found[0], true) : null;
	}

	return null;
}

function order_says_documents_test_doors()
{
	$order = array_fill_keys(array('id', 'user_id', 'contact_id', 'currency_code', 'billing_salutation', 'billing_first_name', 'billing_last_name', 'billing_company',
		'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state', 'billing_zip_code', 'billing_country', 'billing_phone_number',
		'billing_fax_number', 'billing_email_address', 'custom_field_1', 'custom_field_2', 'po_number'), '');
	$package = array(
		'lines' => array(array('code' => 'A', 'name' => 'A')), 'currency' => 'PLN', 'remote_order_id' => '77', 'placed_at' => 1760000000,
		'customer' => array('first_name' => "O'Hara", 'last_name' => '', 'email' => 'a@example.com', 'company' => '', 'phone' => ''),
		'billing' => array('address_1' => 'x', 'city' => '', 'state' => '', 'zip' => '', 'country' => 'PL'),
	);

	return array(
		'a form\'s fee, a booking\'s deposit' => array('pg_form_payment_order_insert', array(array('order' => array('status' => 'incomplete'), 'item' => array('quantity' => 1)))),
		'a renewal' => array('pg_subscription_renewal_order_write', array(array('id' => 1), array('order' => $order, 'item' => array('product_id' => 1)), array(), 1800000000)),
		'a marketplace\'s order' => array('mp_order_write', array(array(), $package, 5)),
	);
}

function test_order_says_documents_none_shown_by_the_doors_without_a_checkout()
{
	foreach (order_says_documents_test_doors() as $door => $call) {
		$note = order_says_documents_test_note($call[0], $call[1]);

		pg_assert_true(is_array($note), $door . ' writes the note on a page in the site\'s own language');
		pg_assert_same(false, $note['shown'] ?? null, $door . ': no document shown');
		pg_assert_same(array(), $note['types'] ?? null, $door . ': none accepted');
		pg_assert_same(null, order_says_documents_test_note($call[0], $call[1], array('column' => false)), $door . ' on a site without the column');

		// As the payment service's message and the mails read it.
		$read = pg_order_legal_acceptance_read(json_encode($note), '192.0.2.1', 1, array('ca', 'de'));
		pg_assert_same(array(), $read['types'], $door);
		pg_assert_same('', $read['language'], $door . ': the site\'s own language');
		pg_assert_false(pg_order_complete_keeps_legal_documents(array('legal_acceptance' => $read)), $door . ': no copy is kept or mailed');
	}

	$fee = order_says_documents_test_doors()['a form\'s fee, a booking\'s deposit'];
	$note = order_says_documents_test_note($fee[0], $fee[1], array('language' => 'ca'));
	pg_assert_same('ca', $note['pg_lang'] ?? null, 'a page in another language keeps it');
	pg_assert_same(false, $note['shown'] ?? null);
}

/** A checkout that finished without a payment service's page. */
function test_order_says_documents_accepted_where_the_checkout_showed_them()
{
	$note = order_says_documents_test_note('pg_order_complete_keep_language', array(1, array('preinfo', 'contract'), array()));
	pg_assert_same(array('preinfo', 'contract'), $note['types'] ?? null, 'shown and accepted, in the site\'s own language');
	pg_assert_false(array_key_exists('shown', (array) $note), 'they were shown');
	pg_assert_same(array('preinfo', 'contract'), pg_order_legal_acceptance_read(json_encode($note), '', 1)['types']);

	$note = order_says_documents_test_note('pg_order_complete_keep_language', array(1, array(), array()), array('documents' => false));
	pg_assert_same(false, $note['shown'] ?? null, 'a store with the documents off');

	// A try that went to a payment service before the documents were on.
	$row = '{"types":[],"ip":"","user_agent":"","at":5,"pg_lang":"","shown":false,"sealed":{"base":"EUR","rate":"1.5"}}';
	$json = pg_order_legal_acceptance_in_language($row, array('contract', 'preinfo'), 9, '', true);
	pg_assert_same(array('types' => array('preinfo', 'contract'), 'ip' => '', 'user_agent' => '', 'at' => 9, 'pg_lang' => '', 'sealed' => array('base' => 'EUR', 'rate' => '1.5')), json_decode((string) $json, true), 'the later checkout\'s types, the sealed rate kept');
	pg_assert_same(null, pg_order_legal_acceptance_in_language($row, array(), 9, '', true), 'none accepted: the row stays');

	pg_assert_same(null, order_says_documents_test_note('pg_order_complete_keep_language', array(1, array(), array('renewal' => true))), 'a renewal keeps its own');
	pg_assert_same(null, order_says_documents_test_note('pg_order_complete_keep_language', array(1, array(), array('legal_acceptance' => array()))), 'a payment message leaves the row');
}

/** The note itself changes nothing for a reader of the order's language. */
function test_order_says_documents_readers_of_the_language()
{
	$note = pg_order_no_document_shown_json(1800000000);
	$served = array('ca', 'de');

	pg_assert_same(array('types' => array(), 'ip' => '', 'user_agent' => '', 'at' => 1800000000, 'pg_lang' => null, 'shown' => false), json_decode($note, true));

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/access_ending_mails.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_in_flight.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/outside_mail_language.php');

	foreach (array(null, $note, pg_order_legal_acceptance_in_language(null, array('preinfo', 'contract'), 1800000000, '')) as $row) {
		pg_assert_same('', pg_order_legal_acceptance_read($row, '', 0, $served)['language'], 'mails, texts, waybills, the account\'s language');
		pg_assert_same('', pg_subscription_renewal_language(array('legal_acceptance' => $row), $served), 'a renewal');
		pg_assert_same('de', pg_outside_mail_language_pick('', $row, 'de', 'en', $served), 'a mail about no order goes on to the account\'s language');
		pg_assert_same(null, pg_base_move_sealed_note(4, null, $row), 'no rate was sealed');
		pg_assert_same($row, pg_base_move_sealed_strip($row), 'the export has nothing to take out');
	}

	// A language named later, and a note of the exchange rate beside it.
	pg_assert_same('de', json_decode(pg_order_legal_acceptance_in_language($note, array(), 9, 'de'), true)['pg_lang']);
	pg_assert_same(null, pg_order_legal_acceptance_in_language($note, array(), 9, ''), 'already said');
	$sealed = pg_base_move_sealed_json($note, array('order_id' => 4, 'base' => 'EUR', 'rate' => '1.1'), 4);
	pg_assert_same(array('base' => 'EUR', 'rate' => '1.1'), pg_base_move_sealed_note(4, null, $sealed));
}
