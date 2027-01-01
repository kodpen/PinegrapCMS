<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Rows of the server lists built from made-up records, for the tests of
 * "Export this view to Excel": each builder answers the list's columns (every
 * view's columns together) and the cells its row function gives. A list
 * whose row function reads the database answers the cells its pure export
 * figures function gives (pg_list_cells_export()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

foreach (array('PATH' => '/', 'OUTPUT_PATH' => '/', 'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap', 'BASE_CURRENCY_SYMBOL' => '$', 'DATE_FORMAT' => 'day_month', 'TIME_FORMAT' => 'twenty_four_hours') as $list_view_export_rows_name => $list_view_export_rows_value) {
	if (!defined($list_view_export_rows_name)) {
		define($list_view_export_rows_name, $list_view_export_rows_value);
	}
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

foreach (pg_list_table_definitions() as $list_view_export_rows_definition) {
	require_once(PG_FUNCTIONS_DIR . '/' . $list_view_export_rows_definition['file']);
}

foreach (array('waf.php', 'seo.php', 'product_builder.php', 'includes/fn/mail_queue.php', 'includes/fn/lead_score.php', 'includes/fn/kb_votes.php', 'includes/fn/messages_area.php', 'includes/fn/audit_view.php', 'includes/fn/content_review.php', 'includes/fn/report_view.php', 'includes/fn/customer_rhythm_pass.php', 'includes/fn/designer.php', 'includes/erp/bootstrap.php', 'includes/erp/drawer.php', 'includes/erp/list_export.php') as $list_view_export_rows_file) {
	require_once(PG_FUNCTIONS_DIR . '/' . $list_view_export_rows_file);
}

// The moment every made-up record is stamped with.
function list_view_export_rows_time()
{
	return 1795000000;
}

// Every cell of a column list, empty, for a figures function to fill.
function list_view_export_rows_blank(array $columns)
{
	$cells = array();

	foreach (array_keys($columns) as $key) {
		$cells[$key] = pg_list_cell('');
	}

	return $cells;
}

function list_view_export_rows_pages()
{
	$columns = pg_page_list_columns(array('custom_form' => true, 'style_heading' => 'Style', 'previewing_other_theme' => false));
	$page = array('seo_impact' => '57', 'seo_views' => '9', 'page_timestamp' => (string) list_view_export_rows_time());

	return array('columns' => $columns, 'cells' => pg_list_cells_export(list_view_export_rows_blank($columns), pg_page_list_export_figures($page)));
}

function list_view_export_rows_users()
{
	$columns = pg_user_list_columns('default') + pg_user_list_columns('my_contact_managers');
	$row = array('timestamp' => (string) list_view_export_rows_time(), 'last_seen' => (string) (list_view_export_rows_time() + 60));

	return array('columns' => $columns, 'cells' => pg_list_cells_export(list_view_export_rows_blank($columns), pg_user_list_export_figures($row)));
}

function list_view_export_rows_comments()
{
	$record = array('id' => '7', 'page_id' => '4', 'item_id' => '0', 'item_type' => '', 'subject' => '', 'name' => 'Ada', 'message' => 'Merhaba', 'rating' => '4',
		'file_name' => null, 'published' => '0', 'publish_date_and_time' => '2030-05-06 14:30:00', 'publish_cancel' => '1', 'featured' => '1', 'page_name' => 'blog',
		'page_type' => 'standard', 'page_folder' => '1', 'comments_rating' => '1', 'created_username' => 'admin', 'reference_code' => null,
		'product_group_address_name' => null, 'product_address_name' => null, 'verified_order_id' => '0', 'kind' => 'comment', 'answer_count' => '0',
		'created_timestamp' => (string) list_view_export_rows_time());

	return array('columns' => pg_comment_list_columns(true), 'cells' => pg_comment_list_cells($record, array()));
}

function list_view_export_rows_contacts()
{
	$columns = pg_contact_list_columns('all_contacts', true, true) + pg_contact_list_hot_columns(array(), true);
	$contact = array('timestamp' => (string) list_view_export_rows_time(), 'lead_interest' => '72', 'lead_last_visit' => (string) (list_view_export_rows_time() + 60));

	return array('columns' => $columns, 'cells' => pg_list_cells_export(list_view_export_rows_blank($columns), pg_contact_list_export_figures($contact)));
}

function list_view_export_rows_submitted_form_record($values = array())
{
	return array_merge(array(
		'id' => '21', 'form_name' => 'Contact us', 'reference_code' => 'R21', 'complete' => '1', 'contact_id' => '0', 'contact_name' => '',
		'submitted_username' => 'ali', 'last_modified_username' => '', 'form_editor_username' => '',
		'submitted_timestamp' => (string) list_view_export_rows_time(), 'last_modified_timestamp' => (string) (list_view_export_rows_time() + 60),
	), $values);
}

function list_view_export_rows_submitted_forms()
{
	$columns = pg_submitted_form_list_vote_columns(pg_submitted_form_list_columns(true, true, true));
	$row = pg_submitted_form_list_row(list_view_export_rows_submitted_form_record(), false);
	// The vote counts come from their own read: the cells as they are built.
	$row['cells']['helpful_yes'] = pg_list_cell_export(pg_list_cell('3'), 'number', 3);
	$row['cells']['helpful_no'] = pg_list_cell_export(pg_list_cell('1'), 'number', 1);

	return array('columns' => $columns, 'cells' => $row['cells']);
}

function list_view_export_rows_site_log()
{
	$entry = array('log_id' => '5', 'log_description' => 'Signed in', 'log_ip' => '10.0.0.1', 'log_user' => 'ali', 'log_timestamp' => (string) list_view_export_rows_time());

	return array('columns' => pg_site_log_list_columns(), 'cells' => pg_site_log_list_row($entry)['cells']);
}

function list_view_export_rows_audit()
{
	$line = array(
		'id' => '9', 'created_at' => (string) list_view_export_rows_time(), 'request_id' => '', 'source' => 'panel',
		'user_id' => '3', 'username' => 'ann', 'ip' => '10.0.0.1', 'action' => 'update', 'entity_type' => 'page',
		'entity_id' => '5', 'label' => 'Home', 'before_json' => null, 'after_json' => null,
	);

	return array('columns' => pg_audit_list_columns(), 'cells' => pg_audit_list_row($line, array(), array(), 0)['cells']);
}

function list_view_export_rows_waf_event($values = array())
{
	return array_merge(array(
		'id' => '4', 'log_timestamp' => (string) list_view_export_rows_time(), 'last_seen' => (string) (list_view_export_rows_time() + 60), 'hit_count' => '12',
		'action' => 'would-block', 'ip_address' => '203.0.113.7', 'rule_id' => 'sqli-1', 'reference' => '',
		'score' => '8', 'method' => 'GET', 'request_url' => '/', 'user_agent' => 'curl', 'target' => 'query', 'matched' => 'x',
	), $values);
}

function list_view_export_rows_waf()
{
	return array('columns' => pg_waf_log_list_columns(), 'cells' => pg_waf_log_list_row(list_view_export_rows_waf_event(), list_view_export_rows_time() + 120)['cells']);
}

function list_view_export_rows_messages_sends()
{
	$record = array('sid' => pg_messages_sends_sid(9, 3), 'at' => list_view_export_rows_time(), 'channel' => 'whatsapp', 'row_kind' => 'message', 'recipient' => '905321234567',
		'what' => 'order', 'source' => 'order', 'state' => 'sent', 'done' => 0, 'total' => 0, 'error' => '', 'attempts' => 1,
		'next_at' => 0, 'expires' => 0);

	return array('columns' => pg_messages_sends_columns(), 'cells' => pg_messages_sends_row($record, list_view_export_rows_time() + 120)['cells']);
}

function list_view_export_rows_content_review_record($values = array())
{
	return array_merge(array(
		'item_kind' => 'page', 'item_id' => '5', 'item_name' => 'Home', 'page_style' => '0', 'has_tree' => '0', 'folder_id' => '1', 'kind_name' => '',
		'user_id' => '0', 'review_on' => '2026-12-20', 'interval_months' => '0', 'reviewed_at' => '0', 'reviewed_by' => '0',
		'changed_at' => (string) list_view_export_rows_time(), 'seo_checked_at' => '0', 'seo_score' => '0', 'views' => '40',
	), $values);
}

function list_view_export_rows_content_review_row($values = array())
{
	$facts = array('names' => array(), 'revisions' => array(), 'findings' => array(), 'members' => array());
	$context = array('role' => 0, 'today' => '2026-12-08', 'draft' => 0, 'pass_done' => false);

	return pg_content_review_list_row(list_view_export_rows_content_review_record($values), $facts, $context);
}

function list_view_export_rows_content_review()
{
	return array('columns' => pg_content_review_list_columns('all'), 'cells' => list_view_export_rows_content_review_row()['cells']);
}

function list_view_export_rows_customer_rhythm_record($values = array())
{
	return array_merge(array(
		'id' => 3, 'contact_id' => 0, 'orders' => 4, 'first_order_at' => 0, 'last_order_at' => list_view_export_rows_time(), 'last_order_id' => 9,
		'interval_days' => 30, 'stage' => 4, 'chance' => 31, 'expected_value' => 125050, 'next_due_at' => list_view_export_rows_time() + (30 * 86400),
	), $values);
}

function list_view_export_rows_customer_rhythm()
{
	return array('columns' => pg_customer_rhythm_list_columns(true), 'cells' => pg_customer_rhythm_list_row(list_view_export_rows_customer_rhythm_record(), true, list_view_export_rows_time() + 86400)['cells']);
}

function list_view_export_rows_products()
{
	$_SESSION['software']['list_state']['view_products'] = array();
	$view = pg_product_list_view('all_products', true, true, false, array(1 => 'Colour', 2 => '', 3 => '', 4 => ''), true);
	$columns = pg_product_list_columns($view, pg_pb_quick_edit_columns());
	$view['columns'] = array_keys($columns);
	$product = array(
		'id' => '12', 'name' => 'MUG-1', 'enabled' => '1', 'image_name' => '', 'inventory' => '1', 'inventory_quantity' => '4',
		'short_description' => 'Mug', 'price' => '125050', 'compare_at_price' => '150000', 'taxable' => '1', 'form_name' => '',
		'seo_score' => '40', 'seo_flags' => '0', 'seo_checked_at' => '0', 'seo_analysis_current' => '0', 'seo_impact' => '57', 'seo_views' => '9',
		'shippable' => '1', 'selection_type' => 'quantity', 'default_quantity' => '3', 'custom_field_1' => '', 'custom_field_2' => '',
		'custom_field_3' => '', 'custom_field_4' => '', 'recurring' => '0', 'recurring_start' => '0', 'number_of_payments' => '6',
		'payment_period' => 'Monthly', 'recurring_schedule_editable_by_customer' => '0', 'barcode_count' => '0', 'user' => 'ali',
		'out_of_stock' => '0', 'out_of_stock_timestamp' => (string) list_view_export_rows_time(), 'timestamp' => (string) list_view_export_rows_time(),
		'weight' => '0', 'primary_weight_points' => '2', 'secondary_weight_points' => '5', 'length' => '0', 'width' => '0', 'height' => '0',
		'container_required' => '0', 'preparation_time' => '7', 'free_shipping' => '0', 'extra_shipping_cost' => '990',
	);
	$context = array('quick_edit' => pg_pb_quick_edit_columns(), 'more_images' => array(), 'zones' => array());

	return array('columns' => $columns, 'cells' => pg_product_list_row($product, $view, $context)['cells']);
}

function list_view_export_rows_orders()
{
	foreach (array('AFFILIATE_PROGRAM' => true, 'MEMBER_ID_LABEL' => 'Member ID') as $name => $value) {
		if (!defined($name)) {
			define($name, $value);
		}
	}

	$_SESSION['software']['list_state']['view_orders'] = array();
	$order = array(
		'id' => '7', 'status' => 'complete', 'order_number' => '1007', 'total' => '125050', 'order_date' => (string) list_view_export_rows_time(),
		'type' => 'local', 'billing_first_name' => 'Ada', 'billing_last_name' => 'Can', 'billing_company' => '', 'contact_first_name' => '',
		'contact_last_name' => '', 'card_number' => '', 'card_verification_number' => '', 'username' => 'ali', 'tracking_code' => '',
		'member_id' => '', 'affiliate_code' => '', 'payment_method' => '', 'paid_at' => '0', 'parasut_exported' => '0', 'parasut_invoice_id' => '',
	);
	$context = array(
		'cart_totals' => array(), 'states' => array(), 'profits' => array(7 => array('net' => 40000, 'revenue' => 125050, 'missing' => 0)), 'parcels' => array(),
		'profit_on' => true, 'paid_known' => true, 'quick_edit' => array(), 'one_currency' => true, 'back' => '/view_orders.php',
	);

	return array('columns' => pg_order_page_list_columns(true, array()), 'cells' => pg_order_page_list_row($order, $context)['cells']);
}

function list_view_export_rows_orders_for_contact()
{
	$order = array(
		'id' => '7', 'status' => 'complete', 'order_number' => '1007', 'total' => '125050', 'order_date' => (string) list_view_export_rows_time(),
		'type' => 'online', 'payment_method' => '', 'transaction_id' => '', 'paid_at' => '0', 'parasut_exported' => '0', 'parasut_invoice_id' => '',
	);
	$columns = array(
		'order_number' => array('heading' => 'Order Number'),
		'total' => array('heading' => 'Total', 'kind' => 'money'),
		'status' => array('heading' => 'Status', 'kind' => 'badge'),
		'order_date' => array('heading' => 'Order Date', 'kind' => 'date'),
	);

	return array('columns' => $columns, 'cells' => pg_contact_order_list_row($order, false, array(), '/view_orders_for_contact.php?id=3')['cells']);
}

function list_view_export_rows_gift_cards()
{
	$gift_card = array(
		'id' => '7', 'code' => '4059436642850475', 'balance' => '2500', 'amount' => '5000', 'expiration_date' => '2027-11-04', 'notes' => '', 'credit_user_id' => '0',
		'from_name' => 'Ada', 'recipient_email_address' => 'ada@example.com', 'delivery_date' => '2026-12-05',
		'created_timestamp' => (string) list_view_export_rows_time(), 'last_modified_timestamp' => (string) list_view_export_rows_time(),
		'created_username' => 'ali', 'last_modified_username' => 'ali',
	);

	return array('columns' => pg_gift_card_list_columns(), 'cells' => pg_gift_card_list_row_cells($gift_card, '2026-11-05', array()));
}

function list_view_export_rows_key_codes()
{
	$key_code = array(
		'id' => '7', 'code' => 'SPRING', 'offer_code' => 'SPRING', 'enabled' => '1', 'expiration_date' => '2027-11-04', 'notes' => '', 'single_use' => '0',
		'report' => 'key_code', 'last_modified_timestamp' => (string) list_view_export_rows_time(), 'last_modified_username' => 'ali',
		'offer_id' => '3', 'offer_description' => 'Spring offer', 'offer_status' => 'enabled', 'offer_start_date' => '2026-01-01', 'offer_end_date' => '2099-01-01',
	);

	return array('columns' => pg_key_code_list_columns(), 'cells' => pg_key_code_list_row_cells($key_code, '2026-11-05', array()));
}

function list_view_export_rows_short_links()
{
	$link = array(
		'id' => '7', 'name' => 'promo', 'destination_type' => 'url', 'page_id' => '0', 'page_name' => null, 'product_group_id' => '0', 'product_id' => '0',
		'product_group_address_name' => null, 'product_address_name' => null, 'url' => '/new', 'file_id' => '0', 'file_name' => null, 'tracking_code' => '', 'redirect_code' => '301', 'is_pattern' => '0',
		'created_timestamp' => (string) list_view_export_rows_time(), 'last_modified_timestamp' => (string) list_view_export_rows_time(),
		'created_username' => 'ali', 'last_modified_username' => 'ali',
	);

	return array('columns' => pg_short_link_list_columns(true, true), 'cells' => pg_short_link_list_cells($link, array()));
}

function list_view_export_rows_withdrawals()
{
	$statement = array(
		'id' => '4', 'order_id' => '5', 'order_number' => '1005', 'name' => 'Ada', 'email' => 'ada@example.com', 'whole' => '0', 'status' => 'received',
		'submitted_at' => (string) list_view_export_rows_time(), 'receipt_sent_at' => '0',
	);

	return array('columns' => pg_withdrawal_list_columns(), 'cells' => pg_withdrawal_list_cells($statement, array(11 => 2), array(11 => 'Mug'), '2026-11-05', array('day' => '2026-11-18', 'waits' => true)));
}

function list_view_export_rows_stock_moves()
{
	$record = array(
		'pg_lt_id' => '5', 'created_at' => (string) list_view_export_rows_time(), 'product_id' => '12', 'product_name' => 'MUG-1', 'product_title' => '',
		'location_id' => '1', 'reason' => 'sale', 'delta' => '-3', 'quantity_after' => '17', 'ref' => '1001', 'note' => '', 'username' => 'ali',
	);

	// The columns are built inside pg_stock_move_list_source(), after its
	// reads: its typed ones as they stand there.
	$columns = array(
		'created' => array('heading' => 'Date'),
		'delta' => array('heading' => 'Change', 'kind' => 'number'),
		'after' => array('heading' => 'Quantity after', 'kind' => 'number'),
	);

	return array('columns' => $columns, 'cells' => pg_stock_move_row($record, array(), array())['cells']);
}

function list_view_export_rows_commissions()
{
	$cells = pg_commission_list_row(array(
		'id' => '7', 'affiliate_code' => 'A1', 'reference_code' => 'R1', 'status' => 'paid', 'amount' => '125050',
		'created_timestamp' => (string) list_view_export_rows_time(), 'last_modified_timestamp' => (string) list_view_export_rows_time(), 'affiliate_name' => 'Ayşe',
		'order_number' => '1001', 'period' => null, 'product_name' => null, 'product_short_description' => null,
		'created_username' => 'ali', 'last_modified_username' => null,
	))['cells'];

	return array('columns' => pg_commission_list_columns(), 'cells' => $cells);
}

function list_view_export_rows_commission_profiles()
{
	$cells = pg_commission_profile_list_row(array(
		'id' => '3', 'affiliate_code' => 'A1', 'enabled' => '1', 'amount' => '990', 'start_date' => '2026-12-01', 'period' => 'monthly',
		'order_number' => '1001', 'product_name' => 'Box', 'product_short_description' => '', 'number_of_commissions' => '2',
		'created_timestamp' => (string) list_view_export_rows_time(), 'last_modified_timestamp' => (string) list_view_export_rows_time(), 'affiliate_name' => 'Ayşe',
		'created_username' => 'ali', 'last_modified_username' => 'veli',
	))['cells'];

	return array('columns' => pg_commission_profile_list_columns(), 'cells' => $cells);
}

function list_view_export_rows_repricing()
{
	$listing = array(
		'product_id' => '12', 'code' => 'MUG-1', 'title' => 'Mug', 'price' => '125050', 'buybox_price' => '119900', 'floor' => '90000',
		'buybox_ours' => '2', 'by' => 'robot', 'strategy' => MP_PRICING_STRATEGY_FIXED, 'change' => null,
	);

	return array('columns' => mp_repricing_product_list_columns(), 'cells' => mp_repricing_product_list_row(array('id' => '3', 'provider' => 'trendyol'), $listing)['cells']);
}

function list_view_export_rows_repricing_log()
{
	$entry = array('id' => '9', 'product_id' => '12', 'name' => null, 'old_price' => '125050', 'new_price' => '119900', 'reason' => 'robot', 'sent' => '1', 'at' => (string) list_view_export_rows_time());

	return array('columns' => mp_repricing_log_list_columns(), 'cells' => mp_repricing_log_list_row($entry)['cells']);
}

function list_view_export_rows_erp_accounts()
{
	$account = array(
		'id' => '12', 'kind' => 'both', 'title' => 'Yıldız Ltd', 'is_person' => '0', 'tax_number' => '1234567890', 'tax_office' => '', 'email' => '', 'phone' => '',
		'address' => '', 'district' => '', 'city' => 'İzmir', 'country_code' => 'TR', 'postcode' => '', 'status' => 'passive', 'currency' => 'TRY',
		'balance' => '-125050', 'balance_fc' => '0', 'live_contact_id' => null,
	);

	return array('columns' => pg_erp_account_list_columns(false, 'Tax number'), 'cells' => pg_erp_account_list_rows(array($account), array('role' => 0), true, '/erp_accounts.php')[0]['cells']);
}

function list_view_export_rows_erp_stock()
{
	$product = array(
		'product_id' => '12', 'product_name' => 'Mug', 'product_sku' => 'MUG-1', 'inventory' => '1', 'inventory_quantity' => '4', 'closed_quantity' => 1,
		'avg_cost' => '1250', 'last_cost' => '1300', 'last_cost_date' => '2026-11-05', 'supplier_held' => false,
	);

	return array('columns' => pg_erp_stock_list_columns(pg_erp_stock_list_worth_sql('c.avg_cost', 'p.inventory_quantity', '0', 1), array('avg_cost' => 'c.avg_cost', 'last_cost' => 'c.last_cost'), true), 'cells' => pg_erp_stock_list_rows(array($product), true, 1)[0]['cells']);
}

function list_view_export_rows_erp_makes()
{
	$columns = pg_erp_make_list_columns();

	return array('columns' => $columns, 'cells' => pg_list_cells_export(list_view_export_rows_blank($columns), pg_erp_make_list_figures(array('make_date' => '2026-11-05', 'cost_total' => '4000'))));
}

function list_view_export_rows_erp_orders_to_invoice()
{
	$order = array(
		'id' => '12', 'order_number' => '1042', 'order_date' => (string) list_view_export_rows_time(), 'total' => '125050', 'status' => 'complete',
		'payment_method' => 'Credit/Debit Card', 'transaction_id' => '', 'paid_at' => (string) list_view_export_rows_time(), 'gift_card_short' => '0', 'billing_company' => 'Yıldız Ltd',
	);

	return array('columns' => pg_erp_order_invoice_list_columns(), 'cells' => pg_erp_order_invoice_list_rows(array($order), '/erp_orders_to_invoice.php', true)[0]['cells']);
}

function list_view_export_rows_not_found()
{
	$record = array('id' => '7', 'path' => 'eski/adres', 'referrer' => 'https://example.com/a', 'hit_count' => '1204', 'crawler_hits' => '0',
		'first_seen' => (string) list_view_export_rows_time(), 'last_seen' => (string) list_view_export_rows_time());

	return array('columns' => pg_not_found_log_list_columns(), 'cells' => pg_not_found_log_list_rows(array($record), array(), '/view_not_found_log.php')[0]['cells']);
}

function list_view_export_rows_duplicate_products()
{
	$columns = array();

	foreach (array_keys(pg_duplicate_product_list_views()) as $view) {
		$columns += pg_duplicate_product_list_columns($view, true, array(1 => 'Colour'));
	}

	$product = array(
		'id' => '12', 'name' => 'MUG-1', 'enabled' => '1', 'image_name' => '', 'inventory' => '1', 'inventory_quantity' => '4',
		'short_description' => 'Mug', 'price' => '125050', 'taxable' => '1', 'form_name' => '', 'default_quantity' => '3', 'recurring_start' => '0',
		'number_of_payments' => '6', 'weight' => '2.5000', 'primary_weight_points' => '2', 'secondary_weight_points' => '5', 'length' => '0', 'width' => '0',
		'height' => '0', 'container_required' => '0', 'preparation_time' => '7', 'free_shipping' => '0', 'extra_shipping_cost' => '990', 'user' => 'ali',
		'out_of_stock_timestamp' => (string) list_view_export_rows_time(), 'timestamp' => (string) list_view_export_rows_time(),
	);

	return array('columns' => $columns, 'cells' => pg_duplicate_product_list_row($product, $columns, array('allowed' => array(1 => 'Europe'), 'disallowed' => array()))['cells']);
}

function list_view_export_rows_verified_addresses()
{
	$address = array(
		'id' => '7', 'company' => 'Acme', 'address_1' => '9 Oak St', 'address_2' => '', 'city' => 'Austin', 'state_id' => '5', 'state_name' => 'Texas', 'zip_code' => '73301',
		'country_name' => 'United States', 'country_code' => 'US', 'created_username' => 'ali', 'created_timestamp' => (string) list_view_export_rows_time(),
		'last_modified_username' => 'ali', 'last_modified_timestamp' => (string) list_view_export_rows_time(),
	);

	return array('columns' => pg_verified_address_list_columns(true), 'cells' => pg_verified_address_list_cells($address, array()));
}

function list_view_export_rows_erp_waybills()
{
	$waybill = array(
		'id' => '12', 'status' => 'issued', 'full_number' => 'IRS2026000000012', 'issue_date' => '2026-11-05', 'ship_date' => '2026-11-06', 'invoice_id' => '0',
		'invoice_number' => null, 'invoice_status' => null, 'order_id' => '0', 'order_number' => null, 'order_exists' => null, 'order_date' => null,
		'account_title' => 'Yıldız Ltd', 'ship_to_title' => '', 'ship_to_city' => 'İzmir', 'carrier_title' => 'Kargo', 'line_count' => '3',
	);

	return array('columns' => pg_erp_waybill_list_columns("'open'"), 'cells' => pg_erp_waybill_list_rows(array($waybill), '/erp_waybills.php')[0]['cells']);
}

// The builder of each server list, by its name in pg_list_table_definitions().
function list_view_export_rows_builders()
{
	return array(
		'view_pages' => 'list_view_export_rows_pages',
		'view_users' => 'list_view_export_rows_users',
		'view_contacts' => 'list_view_export_rows_contacts',
		'view_comments' => 'list_view_export_rows_comments',
		'view_submitted_forms' => 'list_view_export_rows_submitted_forms',
		'view_products' => 'list_view_export_rows_products',
		'duplicate_products' => 'list_view_export_rows_duplicate_products',
		'view_orders' => 'list_view_export_rows_orders',
		'view_orders_for_contact' => 'list_view_export_rows_orders_for_contact',
		'view_gift_cards' => 'list_view_export_rows_gift_cards',
		'view_key_codes' => 'list_view_export_rows_key_codes',
		'view_verified_shipping_addresses' => 'list_view_export_rows_verified_addresses',
		'view_short_links' => 'list_view_export_rows_short_links',
		'view_withdrawals' => 'list_view_export_rows_withdrawals',
		'view_log' => 'list_view_export_rows_site_log',
		'view_audit_log' => 'list_view_export_rows_audit',
		'view_not_found_log' => 'list_view_export_rows_not_found',
		'view_waf_log' => 'list_view_export_rows_waf',
		'view_stock_moves' => 'list_view_export_rows_stock_moves',
		'view_commissions' => 'list_view_export_rows_commissions',
		'view_recurring_commission_profiles' => 'list_view_export_rows_commission_profiles',
		'messages_sends' => 'list_view_export_rows_messages_sends',
		'view_content_review' => 'list_view_export_rows_content_review',
		'marketplace_repricing' => 'list_view_export_rows_repricing',
		'marketplace_repricing_log' => 'list_view_export_rows_repricing_log',
		'erp_accounts' => 'list_view_export_rows_erp_accounts',
		'erp_waybills' => 'list_view_export_rows_erp_waybills',
		'erp_orders_to_invoice' => 'list_view_export_rows_erp_orders_to_invoice',
		'erp_stock' => 'list_view_export_rows_erp_stock',
		'erp_makes' => 'list_view_export_rows_erp_makes',
		'customer_rhythm' => 'list_view_export_rows_customer_rhythm',
	);
}
