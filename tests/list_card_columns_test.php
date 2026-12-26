<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a list's phone card says: a card shows the record's name
 * and the first shown columns (CARD_COLUMNS in assets/js/pg_list_table.js),
 * so a list's default order starts with what a person reads to act, not
 * with yes/no ticks, which are empty on most rows. A list whose desktop
 * order is right but whose card is not marks its card columns ('card').
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Behind their gates these files only declare functions.
if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

foreach (array(
	'list_table', 'comment_list_edit', 'user_list', 'commerce_list', 'arrival_date_list_edit', 'ship_date_adjustment_list_edit',
	'design_file_list_edit', 'offer_list_edit', 'region_list', 'variant_set_list', 'state_list_edit', 'tax_zone_list_edit',
	'theme_list_edit', 'country_list_edit', 'container_list_edit', 'verified_shipping_address_list_edit', 'currency_list_edit',
	'menu_list_edit', 'referral_source_list_edit', 'style_list_edit', 'zone_list_edit', 'commission_list', 'audit_list', 'site_log_list',
	'product_list', 'list_view_export', 'erp_account_list', 'erp_waybill_list', 'submitted_form_list', 'messages_sends',
) as $list_card_test_module) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $list_card_test_module . '.php');
}

/** The number of columns a phone card shows after the name, as the browser has it. */
function pg_test_list_card_count()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_list_table.js');

	return preg_match('/var CARD_COLUMNS = (\d+);/', $source, $match) ? (int) $match[1] : 0;
}

/** The columns of a card in the list's own order: cardColumns() without a stored choice. */
function pg_test_list_card_keys(array $columns)
{
	$keys = array();
	$marked = array_filter($columns, function ($column) {
		return !empty($column['card']);
	});

	foreach (array_slice($columns, 1, null, true) as $key => $column) {
		if ((!$marked || isset($marked[$key])) && empty($column['hidden']) && (($column['kind'] ?? 'text') !== 'actions') && ($key !== 'actions')) {
			$keys[] = $key;
		}
	}

	return array_slice($keys, 0, pg_test_list_card_count());
}

/** The yes/no ticks among a card's columns. */
function pg_test_list_card_ticks(array $columns)
{
	return array_values(array_filter(pg_test_list_card_keys($columns), function ($key) use ($columns) {
		return ($columns[$key]['kind'] ?? 'text') === 'check';
	}));
}

/** The column specs a screen writes in its own file, in their order: key => kind. */
function pg_test_list_card_file_columns($file)
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	$columns = array();

	preg_match_all("/^\s*(?:'(\w+)' +=>|\\\$columns\['(\w+)'\] =) array\('heading' => (.*)$/m", $source, $rows, PREG_SET_ORDER);

	foreach ($rows as $row) {
		$columns[($row[1] !== '') ? $row[1] : $row[2]] = array(
			'kind' => preg_match("/'kind' => '(\w+)'/", $row[3], $kind) ? $kind[1] : 'text',
			'hidden' => strpos($row[3], "'hidden' => true") !== false,
			'card' => strpos($row[3], "'card' => true") !== false,
		);
	}

	return $columns;
}

function test_list_card_of_a_comment_says_who_what_and_when()
{
	foreach (array(true, false) as $edit) {
		$columns = pg_comment_list_columns($edit);

		pg_assert_same('name', array_keys($columns)[0]);
		pg_assert_same(array('message', 'submitted', 'published', 'rating'), pg_test_list_card_keys($columns));
		pg_assert_same(array('name', 'message', 'submitted', 'published', 'rating', 'featured', 'scheduled', 'publish_cancel', 'go'), array_keys($columns));
	}
}

// Laid out left to right, an Arabic or Hebrew message has its full stop on the
// wrong side, and a narrow column cuts off its beginning instead of its end.
function test_list_card_of_a_comment_lays_the_message_out_in_its_own_direction()
{
	$message = 'شكرا جزيلا على هذه المقالة!';
	$cells = pg_comment_list_cells(array(
		'id' => '9', 'page_id' => '0', 'item_id' => '0', 'item_type' => '', 'name' => 'سارة', 'message' => $message, 'rating' => '0',
		'file_id' => null, 'file_name' => null, 'file_size' => null, 'published' => '1', 'publish_date_and_time' => '0000-00-00 00:00:00',
		'publish_cancel' => '0', 'featured' => '0', 'created_user_id' => '0', 'page_name' => 'blog', 'page_type' => 'standard',
		'page_folder' => '1', 'comments_rating' => '0', 'created_username' => 'admin', 'reference_code' => null, 'submitter_user_id' => null,
		'product_group_address_name' => null, 'product_address_name' => null, 'verified_order_id' => '0', 'kind' => 'comment',
		'answer_count' => '0', 'created_timestamp' => '1700000000',
	), array());

	pg_assert_same('<p class="mb-0" dir="auto">' . $message . '</p>', $cells['message']['html']);
}

function test_list_card_of_a_user_says_the_role_and_the_last_visit()
{
	pg_assert_same(array('role', 'last_online'), array_slice(pg_test_list_card_keys(pg_user_list_columns('default')), 0, 2));
}

function test_list_card_of_a_shipping_method_says_what_it_costs()
{
	$card = array('message', 'code', 'base_rate', 'primary_weight_rate');

	pg_assert_same($card, pg_test_list_card_keys(pg_shipping_method_list_columns(true)), 'with a carrier service');
	pg_assert_same($card, pg_test_list_card_keys(pg_shipping_method_list_columns(false)), 'without one');
}

function test_list_card_of_a_till_says_what_is_in_it()
{
	// A cash till has no bank and no IBAN.
	pg_assert_same(array('kind', 'balance', 'currency', 'bank'), pg_test_list_card_keys(pg_test_list_card_file_columns('erp_cash.php')));
}

/**
 * The lists that name their card's columns, one line a list: its columns,
 * the card, and the start of its desktop order, which the marks never move.
 */
function pg_test_list_card_named()
{
	$order = array('order_number', 'order_date', 'customer', 'status', 'payment', 'shipping', 'items', 'total');
	$invoice = array('number', 'date', 'due', 'account', 'direction', 'status', 'order', 'tax', 'total', 'outstanding', 'actions');
	$lists = array(
		'Orders, all' => array(pg_order_list_columns(true, 'Member ID', true), array('order_date', 'customer', 'status', 'total'), $order),
		'Orders' => array(pg_order_list_columns(false, 'Member ID', false), array('order_date', 'customer', 'status', 'total'), $order),
		'ERP Invoices' => array(pg_test_list_card_file_columns('erp_invoices.php'), array('account', 'direction', 'status', 'total'), $invoice),
		'ERP Accounts' => array(pg_erp_account_list_columns(false, 'Tax number'), array('kind', 'city', 'balance', 'direction'), array('name', 'kind', 'contact', 'tax_number', 'city', 'balance', 'direction', 'actions')),
		'Submitted Forms' => array(pg_submitted_form_list_columns(), array('reference_code', 'status', 'contact', 'submitted'), array('custom_form', 'reference_code', 'status', 'contact', 'user', 'form_editor', 'submitted')),
		// Page, Payment and the SEO score join some lists only: the date stays on the card.
		'Submitted Forms, every added column' => array(pg_submitted_form_list_insert_after(pg_submitted_form_list_columns(true, true, true), 'custom_form', 'seo', pg_list_table_seo_column('seo_record.seo_score')), array('reference_code', 'status', 'contact', 'submitted'), array('custom_form', 'seo', 'page', 'reference_code', 'status', 'payment', 'contact')),
		'Incoming e-invoices' => array(pg_test_list_card_file_columns('erp_inbox.php'), array('date', 'supplier', 'total', 'status'), array('number', 'date', 'supplier', 'type', 'total', 'provider_status', 'status')),
		'Delivery Notes' => array(pg_erp_waybill_list_columns("'open'"), array('ship_date', 'account', 'ship_to', 'status'), array('number', 'date', 'ship_date', 'account', 'ship_to', 'carrier', 'lines', 'order', 'invoice', 'status')),
		'Accountant' => array(pg_test_list_card_file_columns('erp_accountant.php'), array('number', 'account', 'total', 'status'), array('date', 'number', 'account', 'net', 'vat', 'tax2', 'total', 'status')),
		'Subscriptions' => array(pg_test_list_card_file_columns('view_subscriptions.php'), array('customer', 'amount', 'status', 'next_charge'), array('subscription', 'customer', 'product', 'amount', 'period', 'status', 'next_charge')),
		'Returns' => array(pg_test_list_card_file_columns('view_returns.php'), array('customer', 'status', 'requested', 'refund_due'), array('return', 'order', 'customer', 'items', 'reason', 'status', 'requested', 'refund_due')),
		'Pick waves' => array(pg_test_list_card_file_columns('view_pick_waves.php'), array('made', 'units', 'status', 'packed'), array('wave', 'made', 'location', 'addresses', 'units', 'status', 'packed')),
		'Messages, sent' => array(pg_messages_sends_columns(), array('recipient', 'channel', 'state', 'at'), array('what', 'recipient', 'channel', 'source', 'state', 'result', 'at')),
	);

	foreach (array_keys(pg_product_list_filters()) as $filter) {
		$lists['Products, ' . $filter] = array(pg_product_list_columns(pg_product_list_view($filter, true, true, true, array(), true), array()), array('image', 'short_description', 'enabled', 'price'), array('id', 'image', 'seo', 'short_description', 'enabled', 'price'));
		$lists['Products without pictures, ' . $filter] = array(pg_product_list_columns(pg_product_list_view($filter, false, false, false, array(), false), array()), array('short_description', 'enabled', 'price'), array('id'));
	}

	return $lists;
}

function test_list_card_shows_the_columns_the_list_names()
{
	foreach (pg_test_list_card_named() as $name => $list) {
		list($columns, $card, $order) = $list;

		pg_assert_same($card, pg_test_list_card_keys($columns), $name);
		pg_assert_same($order, array_slice(array_keys($columns), 0, count($order)), $name . ': the desktop order stays');
	}
}

// A second line only the card shows: the wide table, the file and the sort
// value of the cell stay as they are without it.
function test_list_card_phone_line_is_read_by_the_card_alone()
{
	$line = pg_list_cell_phone_line(pg_pill('3 days overdue', 'danger') . ' <i class="bi bi-bell-slash"></i>');

	pg_assert_same('', pg_list_cell_phone_line(''), 'nothing to say, no line');
	pg_assert_contains('class="md:d-none"', $line, 'hidden from 768 px, where the card ends');
	pg_assert_contains('3 days overdue', $line);
	pg_assert_same('Issued', pg_list_view_export_text(pg_pill('Issued', 'primary') . $line), 'the file writes the status alone');
}

function test_list_card_of_an_invoice_says_its_term_under_the_status()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/erp_invoices.php');

	pg_assert_same(1, substr_count($source, 'erp_aging_days('), 'the term is worked out once');
	pg_assert_contains("\$output_due .= '<div>' . \$output_term . '</div>';", $source, 'Due Date prints it');
	pg_assert_contains("pg_list_cell_phone_line(\$output_term), 'align-middle', array('data-pg-sort-value' => \$status_text))", $source, 'Status prints the same on a phone and sorts by its word');
}

// The mark reaches the browser as the screen writes it, and a list that
// marks nothing sends the columns it sent before.
function test_list_card_mark_reaches_the_browser()
{
	$columns = pg_list_table_columns(array(
		'name' => array('heading' => 'Name', 'card' => true),
		'total' => array('heading' => 'Total', 'card' => true),
		'note' => array('heading' => 'Note', 'card' => false),
		'buttons' => array('heading' => 'Action', 'kind' => 'actions', 'card' => true),
	));
	$marked = array();

	foreach (pg_list_table_client_columns($columns) as $column) {
		if (array_key_exists('card', $column)) {
			$marked[$column['key']] = $column['card'];
		}
	}

	pg_assert_same(array('total' => true), $marked, 'the name and the buttons are on every card and need no mark');
}

// At most half of a card is yes/no ticks: an off switch prints nothing, so a
// card of ticks is a name alone.
function test_list_cards_are_not_made_of_ticks()
{
	$lists = array(
		'Comments' => pg_comment_list_columns(false),
		'Users' => pg_user_list_columns('default'),
		'Users, my users' => pg_user_list_columns('all_my_users'),
		'Users, contact managers' => pg_user_list_columns('my_contact_managers'),
		'Orders' => pg_order_list_columns(true, 'Member ID', true),
		'Products' => pg_product_list_columns(pg_product_list_view('all_products', true, true, true, array(), true), array()),
		'Gift Cards' => pg_gift_card_list_columns(),
		'Key Codes' => pg_key_code_list_columns(),
		'Shipping Methods' => pg_shipping_method_list_columns(true),
		'Product Attributes' => pg_product_attribute_list_columns(),
		'Arrival Dates' => pg_arrival_date_list_columns(false),
		'Ship Date Adjustments' => pg_ship_date_adjustment_list_columns(false),
		'Offers' => pg_offer_list_columns(),
		'Ad Regions' => pg_ad_region_list_columns(),
		'Login Regions' => pg_login_region_list_columns(),
		'Variant Sets' => pg_variant_set_list_columns(),
		'States' => pg_state_list_columns(false),
		'Tax Zones' => pg_tax_zone_list_columns(false),
		'Themes' => pg_theme_list_columns(false),
		'Countries' => pg_country_list_columns(false),
		'Containers' => pg_container_list_columns(false),
		'Verified Addresses' => pg_verified_address_list_columns(false),
		'Currencies' => pg_currency_list_columns(false),
		'Menus' => pg_menu_list_columns(false),
		'Referral Sources' => pg_referral_source_list_columns(false),
		'Styles' => pg_style_list_columns(false),
		'Shipping Zones' => pg_zone_list_columns(false),
		'Commissions' => pg_commission_list_columns(),
		'Recurring Commission Profiles' => pg_commission_profile_list_columns(),
		'Audit Log' => pg_audit_list_columns(),
		'Site Log' => pg_site_log_list_columns(),
	);

	// The lists whose columns stand in the screen's own file.
	foreach (glob(PG_FUNCTIONS_DIR . '/*.php') as $path) {
		if (strpos(file_get_contents($path), 'pg_list_table_printed(array(') === false) {
			continue;
		}

		$columns = pg_test_list_card_file_columns(basename($path));

		if ($columns) {
			$lists[basename($path)] = $columns;
		}
	}

	pg_assert_true(count($lists) > 50, 'the screens with their own columns are read');

	foreach ($lists as $name => $columns) {
		$ticks = pg_test_list_card_ticks($columns);

		pg_assert_true(count($ticks) <= (int) (pg_test_list_card_count() / 2), $name . ': the card is ' . implode(', ', $ticks));
	}
}
