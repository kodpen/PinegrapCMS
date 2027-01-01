<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a bundle does with what its products carry of their own
 * (includes/fn/bundle_parts.php, includes/fn/preorder.php): a product that
 * gives something when it is sold is refused as a part, the latest pre-order
 * date among the products is the bundle's, the prices of its own a product
 * has in a market or for an account are told, and the buyer reads what the
 * bundle held. No database is reached.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_receipt_notes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_order_told.php');

function bundle_parts_told_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function bundle_parts_told_test_body($file, $function)
{
	$source = bundle_parts_told_test_source($file);
	$start = strpos($source, "\nfunction " . $function . '(');

	return ($start === false) ? '' : substr($source, $start, (int) strpos($source, "\n}\n", $start) - $start);
}

// Every kind of gift, alone, is refused with a reason that names it.
function test_bundle_parts_told_every_gift_is_refused()
{
	$rows = array(
		'access'     => array('grant_private_access' => '1'),
		'membership' => array('membership_renewal' => '30'),
		'tickets'    => array('gives_tickets' => '1'),
		'email_page' => array('email_page' => '12'),
		'form'       => array('submit_form' => '1', 'submit_form_custom_form_page_id' => '9', 'submit_form_create' => '1'),
		'comment'    => array('add_comment' => '1', 'add_comment_page_id' => '9'),
	);

	$kinds = pg_product_gift_kinds();

	pg_assert_same(array_keys($rows), array_keys($kinds), 'a kind added to the list has a row here');

	foreach ($rows as $kind => $row) {
		pg_assert_same(array($kind), pg_product_gifts($row), $kind);
		pg_assert_same($kinds[$kind]['refusal'], pg_bundle_component_problem($row), $kind . ' is refused');
		pg_assert_true(pg_bundle_part_gift_note($row + array('name' => 'P')) !== '', $kind . ' is told');
	}

	pg_assert_same(array('form'), pg_product_gifts(array('submit_form' => '1', 'submit_form_custom_form_page_id' => '9', 'submit_form_update' => '1')), 'a form it updates');
}

// A switch that is on without what it needs gives nothing at the sale.
function test_bundle_parts_told_plain_products_go_in()
{
	$rows = array(
		'nothing'             => array('membership_renewal' => '0', 'gives_tickets' => '0', 'email_page' => null),
		'a form with no page' => array('submit_form' => '1', 'submit_form_custom_form_page_id' => '0', 'submit_form_create' => '1'),
		'a form that neither' => array('submit_form' => '1', 'submit_form_custom_form_page_id' => '9', 'submit_form_create' => '0', 'submit_form_update' => '0'),
		'a comment nowhere'   => array('add_comment' => '1', 'add_comment_page_id' => '0'),
		'points and a group'  => array('reward_points' => '50', 'contact_group_id' => '3'),
	);

	foreach ($rows as $name => $row) {
		pg_assert_same('', pg_bundle_component_problem($row), $name);
		pg_assert_same('', pg_bundle_part_gift_note($row), $name);
	}
}

// A bundle that holds such a product already is saved as before; one that
// grants private access is refused at its next save.
function test_bundle_parts_told_a_held_part_stays()
{
	pg_assert_same('', pg_bundle_component_problem(array('membership_renewal' => '30'), true));
	pg_assert_same('', pg_bundle_component_problem(array('gives_tickets' => '1', 'email_page' => '4'), true));
	pg_assert_same('A product that grants private access cannot be part of a bundle.', pg_bundle_component_problem(array('membership_renewal' => '30', 'grant_private_access' => '1'), true));
	pg_assert_true(pg_bundle_component_problem(array('gift_card' => '1'), true) !== '', 'the other rules hold for it');
}

// The completion gives a line what these functions give. One added to it must
// be given a kind in pg_product_gift_kinds(), or a reason here why a bundle's
// own row covers it.
function test_bundle_parts_told_the_completion_has_no_other_gift()
{
	$known = array(
		'pg_order_complete_line_stock'         => 'taken off the products themselves',
		'pg_order_complete_line_reservation'   => 'the line names the event, not the product',
		'pg_order_complete_line_membership'    => 'membership',
		'pg_order_complete_line_folder_access' => 'access',
		'pg_order_paid_access_line_hold'       => 'gives nothing: membership and access wait for the payment',
		'pg_order_paid_access_group_waits'     => 'gives nothing: tells whether the contact group waits for the payment',
		'pg_order_line_reward_points'          => 'the bundle has points of its own',
		'pg_order_complete_line_gift_cards'    => 'a gift card is refused by itself',
		'pg_event_tickets_complete_line'       => 'tickets',
		'pg_order_line_watcher'                => 'form',
		'pg_order_complete_line_form_update'   => 'form',
		'pg_order_complete_line_form_create'   => 'form',
		'pg_order_complete_line_watcher'       => 'form',
		'pg_order_complete_line_comments'      => 'comment',
		'pg_order_complete_line_email_page'    => 'email_page',
		'pg_order_complete_line_campaigns'     => 'campaigns are the shop\'s own mails',
	);

	preg_match_all('/\b(pg_\w+)\(\s*\$product,/', bundle_parts_told_test_body('includes/fn/order_completion.php', 'pg_order_complete_lines'), $called);
	preg_match_all('/\b(pg_\w+)\(\$product\)/', bundle_parts_told_test_body('includes/fn/order_completion.php', 'pg_order_complete_lines'), $alone);

	$called = array_values(array_unique(array_merge($called[1], $alone[1])));

	pg_assert_true(count($called) > 8, 'the calls are found');
	pg_assert_same(array(), array_values(array_diff($called, array_keys($known))), 'every gift of the completion is known to the bundle rule');
}

// The rule's columns are read wherever it is asked.
function test_bundle_parts_told_the_columns_are_read()
{
	$columns = pg_product_gift_select_sql('products');

	pg_assert_contains(', products.membership_renewal', $columns);
	pg_assert_contains(', products.submit_form_update', $columns);
	pg_assert_false(strpos($columns, 'gives_tickets') !== false, 'not before the upgrade');

	foreach (array('includes/fn/bundles.php' => 2, 'add_order.php' => 1) as $file => $times) {
		pg_assert_same($times, substr_count(bundle_parts_told_test_source($file), "pg_product_gift_select_sql('products')"), $file);
	}

	foreach (array('includes/fn/ecommerce.php', 'duplicate_products.php') as $file) {
		pg_assert_contains('pg_bundle_items_save($new_product_id, pg_bundle_items($id), $id);', bundle_parts_told_test_source($file), 'a copy keeps the contents of its source');
	}
}

// The part's own screen names the bundles, cut after five with a count.
function test_bundle_parts_told_the_holders()
{
	$bundles = array();

	for ($i = 1; $i <= 7; $i++) {
		$bundles[] = array('id' => $i, 'name' => 'B' . $i, 'short_description' => 'Set <' . $i . '>');
	}

	$note = pg_bundle_gift_holders_note(array('membership', 'tickets'), $bundles, '/edit_product.php?id=');

	pg_assert_contains('<a href="/edit_product.php?id=1">Set &lt;1&gt; (B1)</a>', $note);
	pg_assert_contains('and 2 more', $note);
	pg_assert_contains('(membership days, event tickets)', $note);
	pg_assert_false(strpos($note, 'id=6') !== false, 'the sixth is counted');
	pg_assert_same('', pg_bundle_gift_holders_note(array(), $bundles, ''), 'gives nothing');
	pg_assert_same('', pg_bundle_gift_holders_note(array('tickets'), array(), ''), 'in no bundle');
}

// A bundle ships when the last of its products does.
function test_bundle_parts_told_preorder_date()
{
	$today = '2026-12-24';
	$bundle = array('preorder_ships' => '1', 'preorder' => '0', 'preorder_date' => null, 'inventory' => '1', 'inventory_quantity' => '4');

	pg_assert_same('2027-02-02', pg_preorder_active_date($bundle + array('preorder_parts_date' => '2027-02-02'), $today), 'its products\' latest day, whatever its own count says');
	pg_assert_same('', pg_preorder_active_date($bundle + array('preorder_parts_date' => '2026-12-24'), $today), 'the day has come');
	pg_assert_same('', pg_preorder_active_date($bundle + array('preorder_parts_date' => null), $today), 'none waits');

	$own = array('preorder' => '1', 'preorder_date' => '2027-03-01', 'inventory' => '0');
	pg_assert_same('2027-03-01', pg_preorder_active_date($own + array('preorder_parts_date' => '2027-02-02'), $today), 'its own day when later');
	pg_assert_same('2027-04-02', pg_preorder_active_date($own + array('preorder_parts_date' => '2027-04-02'), $today), 'its products\' when later');
	pg_assert_same('2027-02-02', pg_preorder_line_date($bundle + array('preorder_parts_date' => '2027-02-02'), $today), 'the order line keeps it');
	pg_assert_true(pg_preorder_label($bundle + array('preorder_parts_date' => '2027-02-02'), $today) !== '', 'the note is drawn');
}

function test_bundle_parts_told_preorder_sql()
{
	pg_assert_same(', p.preorder, p.preorder_date, ' . pg_preorder_ships_sql('p', false) . ' AS preorder_ships', pg_preorder_select_sql('p', true, false), 'no bundles yet');

	$sql = pg_preorder_select_sql('p', true, true);
	pg_assert_contains('AS preorder_parts_date', $sql);
	pg_assert_contains('p.bundle = 1 AND (p.inventory = 0 OR p.inventory_quantity > 0 OR p.backorder = 1)', $sql, 'a bundle nobody can buy names no day');
	pg_assert_contains('product_bundle_items.bundle_id = p.id', $sql);
	pg_assert_contains('NOT (bundle_part.inventory = 1 AND bundle_part.inventory_quantity > 0)', $sql, 'a product in stock ships now');

	pg_assert_contains('(products.preorder = 1 OR products.bundle = 1)', pg_preorder_order_lines_sql(5, 0, '', true), 'the arrival date asks a bundle too');
	pg_assert_contains('AND products.preorder = 1', pg_preorder_order_lines_sql(5, 0, '', false));

	$waits = pg_preorder_line_waits_sql('2026-12-24', true);
	pg_assert_contains('order_item_components.order_item_id = order_items.id', $waits, 'the products it was sold with');
	pg_assert_contains("sold_part.preorder_date > '2026-12-24'", $waits);
	pg_assert_false(strpos(pg_preorder_line_waits_sql('2026-12-24', false), 'order_item_components') !== false);
	pg_assert_contains('order_item_components', pg_preorder_line_day_sql(true));
	pg_assert_same('IFNULL(products.preorder_date, order_items.preorder_date)', pg_preorder_line_day_sql(false));
}

// A set sold for the trousers' day follows that day when it is moved, to an
// earlier one too: the line's own day stood in the way, so the product page
// said 31 January and the buyer's order 10 February.
function test_bundle_parts_told_preorder_day_moved_earlier()
{
	if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE products (id INT, preorder INT, preorder_date TEXT)');
	$db->exec('CREATE TABLE order_items (id INT, product_id INT, preorder_date TEXT)');
	$db->exec('CREATE TABLE order_item_components (order_item_id INT, product_id INT)');
	$db->exec("INSERT INTO products VALUES (1, 1, '2027-01-21'), (2, 1, '2027-02-10'), (3, 0, NULL), (9, 0, NULL)");
	$db->exec("INSERT INTO order_items VALUES (1, 9, '2027-02-10'), (2, 2, '2027-02-10')");
	$db->exec('INSERT INTO order_item_components VALUES (1, 1), (1, 2), (1, 3)');

	$day = function ($line) use ($db) {
		return $db->query('SELECT ' . str_replace('GREATEST(', 'MAX(', pg_preorder_line_day_sql(true)) . '
			FROM order_items LEFT JOIN products ON products.id = order_items.product_id WHERE order_items.id = ' . $line)->fetchColumn();
	};

	pg_assert_same('2027-02-10', $day(1), 'the day of its last part');

	$db->exec("UPDATE products SET preorder_date = '2027-01-31' WHERE id = 2");
	pg_assert_same('2027-01-31', $day(1), 'moved earlier');
	pg_assert_same('2027-01-31', $day(2), 'as a line of the trousers alone');

	$db->exec("UPDATE products SET preorder_date = '2027-03-02' WHERE id = 2");
	pg_assert_same('2027-03-02', $day(1), 'put off');

	$db->exec("UPDATE products SET preorder = 1, preorder_date = '2027-03-15' WHERE id = 9");
	pg_assert_same('2027-03-15', $day(1), 'a day of the set\'s own, later than its parts\'');

	$db->exec('UPDATE products SET preorder = 0');
	$db->exec('UPDATE products SET preorder_date = NULL WHERE id IN (2, 9)');
	pg_assert_same('2027-02-10', $day(1), 'taken off by hand: the day it was sold with');
}

// Rows rebuilt from a query carry the bundle's date on.
function test_bundle_parts_told_preorder_rebuilt_rows()
{
	pg_assert_contains("'preorder_parts_date'      => (string)(\$r['preorder_parts_date'] ?? '')", bundle_parts_told_test_source('includes/fn/widgets_cart.php'));
	pg_assert_contains("'preorder_parts_date' => \$_vr['preorder_parts_date'] ?? ''", bundle_parts_told_test_source('includes/fn/widgets_catalog.php'));
	pg_assert_same(1, substr_count(bundle_parts_told_test_source('product_builder.php'), 'pg_bundle_preorder_moved('));
	pg_assert_same(1, substr_count(bundle_parts_told_test_source('includes/api/resources/products.php'), 'pg_bundle_preorder_moved('));
}

// The receipt e-mail is drawn before the line is given its date: it reads the
// product, as it did before the line kept one.
function test_bundle_parts_told_preorder_in_the_mail()
{
	$row = array('line_preorder_date' => null, 'preorder_ships' => '1', 'preorder' => '1', 'preorder_date' => '2027-02-02', 'inventory' => '1', 'inventory_quantity' => '0');

	pg_assert_true(pg_preorder_order_line_label($row, '2026-12-24', true, 'customer') !== '', 'the mail');
	pg_assert_same('', pg_preorder_order_line_label($row, '2026-12-24', true, 'screen'), 'a page opened later');
	pg_assert_same('', pg_preorder_order_line_label(array('preorder' => '0') + $row, '2026-12-24', true, 'customer'), 'from stock');
}

function test_bundle_parts_told_price_gaps()
{
	pg_assert_same('', pg_bundle_price_gaps_html(array('markets' => array(), 'accounts' => array()), true));

	$html = pg_bundle_price_gaps_html(array('markets' => array('Germany', 'A&B', 'C', 'D', 'E', 'F', 'G'), 'accounts' => array('Dealer <1>')), true);
	pg_assert_contains('Germany, A&amp;B, C, D, E and 2 more', $html);
	pg_assert_contains('Dealer &lt;1&gt;', $html);
	pg_assert_contains('converted', $html, 'what the bundle costs there');

	$counted = pg_bundle_price_gaps_html(array('markets' => array(), 'accounts' => array('Dealer', 'Other')), false);
	pg_assert_false(strpos($counted, 'Dealer') !== false, 'no account name without the right to the accounts');
	pg_assert_contains('(accounts: 2)', $counted);
	pg_assert_false(strpos($counted, 'markets') !== false);

	$card = pg_market_prices_card_html(array(3 => array('name' => 'DE', 'currency_code' => 'EUR', 'enabled' => 1)), array(), array(), '<p>N</p>');
	pg_assert_contains('role="status"><p>N</p>', $card);
}

function test_bundle_parts_told_contents_words()
{
	$parts = array(
		array('quantity' => '2', 'name' => 'MUG', 'short_description' => '<b>Mug</b>'),
		array('quantity' => '1', 'name' => 'TEA', 'short_description' => ''),
		array('quantity' => '1', 'name' => null, 'short_description' => null),
	);

	pg_assert_same('4 × Mug, 2 × TEA, 2 × A removed product', pg_bundle_contents_words($parts, 2), 'counted for the whole line');
	pg_assert_same('', pg_bundle_contents_words(array(), 2), 'an older order');

	$contents = array(7 => array('name' => 'Set <A>', 'words' => '1 × Mug & Tea'));
	pg_assert_same('Contents: 1 × Mug & Tea', pg_bundle_contents_line($contents, 7));
	pg_assert_same('', pg_bundle_contents_line($contents, 8));
}

// Page, HTML mail and plain text take it from the receipt's notes; a layout
// of the page's own without the place gets it above the order.
function test_bundle_parts_told_contents_on_the_receipt()
{
	$notes = array('members' => array(), 'no_renewal' => false, 'booking' => null, 'contents' => array(7 => array('name' => 'Set <A>', 'words' => '1 × Mug & Tea')));

	pg_assert_same('<div class="pg-order-receipt-contents">Contents: 1 × Mug &amp; Tea</div>', pg_order_receipt_line_html($notes, 7));
	pg_assert_same("  Contents: 1 × Mug & Tea\n", pg_order_receipt_line_text($notes, 7));
	pg_assert_same('', pg_order_receipt_line_html($notes, 8));
	pg_assert_same(array(), pg_order_receipt_layout_messages($notes, null), 'the built-in layout prints it under the line');
	pg_assert_same(array(), pg_order_receipt_layout_messages($notes, '<?=$item[\'member_line\']?>'));
	pg_assert_same(array('contents_line' => '<p><strong>Set &lt;A&gt;</strong> - Contents: 1 × Mug &amp; Tea</p>'), pg_order_receipt_layout_messages($notes, '<table>'));

	$told = array('account_email' => '', 'account_url' => '', 'account_mine' => false, 'waiting' => '', 'no_renewal' => '', 'members' => array(), 'contents' => $notes['contents'], 'bookings' => array(), 'return_url' => '');
	pg_assert_contains('Contents: 1 × Mug &amp; Tea', pg_order_view_told_html($told, '{}'), 'a designed page without the token');
	pg_assert_same('', pg_order_view_told_html($told, '{"text":"^^__item_contents^^"}'), 'with it, under the line');

	$row = pg_sw_list_order_item_row(array('id' => 7, 'contents' => 'Contents: 1 × Mug & Tea'));
	pg_assert_same('Contents: 1 × Mug & Tea', $row['__item_contents'], 'the items list');
}

function test_bundle_parts_told_contents_on_the_other_papers()
{
	pg_assert_same(3, substr_count(bundle_parts_told_test_source('get_view_order_screen_content.php'), 'pg_order_receipt_line_html($line_notes,'), 'My Account: both tables and the layout\'s rows');
	pg_assert_same(2, substr_count(bundle_parts_told_test_source('includes/templates/view_order.php'), "\$item['member_line']"), 'both tables of the layout');
	pg_assert_same(2, substr_count(bundle_parts_told_test_source('order_invoice_print.php'), '$line_contents($it)'), 'the printed summary');
	pg_assert_contains("pg_order_receipt_audience() !== 'screen'", bundle_parts_told_test_body('includes/fn/bundle_parts.php', 'pg_bundle_order_contents'), 'the mail is drawn before the sale keeps the contents');
}

// The order's screen tells staff what to hand over.
function test_bundle_parts_told_on_the_order_screen()
{
	pg_assert_same(2, substr_count(bundle_parts_told_test_source('view_order.php'), "(\$bundle_gift_lines[(int) \$order_item_id] ?? '')"), 'shipped and unshipped lines');
	pg_assert_contains('pg_bundle_part_note($product_id, $gifts_before)', bundle_parts_told_test_source('edit_product.php'), 'a gift turned on is told at once');
}

// The form of a bundle that opens a folder says when, while a part is awaited.
function test_bundle_parts_told_when_its_file_opens()
{
	$gives = array('grant_private_access' => '1', 'private_folder' => '135');
	$note = pg_bundle_file_note($gives, true);

	pg_assert_contains('opens when the last product in it is out', $note);
	pg_assert_contains('beside the others with an offer', $note);
	pg_assert_same('', pg_bundle_file_note($gives, false), 'no part on pre-order');
	pg_assert_same('', pg_bundle_file_note(array('grant_private_access' => '0', 'private_folder' => '135'), true), 'access switched off');
	pg_assert_same('', pg_bundle_file_note(array('grant_private_access' => '1', 'private_folder' => '0'), true), 'no folder');
	pg_assert_same('', pg_bundle_file_note(array(), true), 'a row without the columns');
	pg_assert_contains('pg_bundle_file_note($values, $file_waits)', bundle_parts_told_test_source('product_builder.php'), 'the Bundle card');
}

// "Sommaire" is a book's table of contents: a French receipt says what the set holds.
function test_bundle_contents_word_in_french()
{
	$words = json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/fr/c.json'), true);

	pg_assert_same('Contenu', $words['Contents'] ?? $words['strings']['Contents'] ?? null);
}
