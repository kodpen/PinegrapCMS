<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the settings, shipping and tool lists printed whole give their
 * figures and moments typed export values from the record: each row
 * function's cell is read in its source, as the screens build them with
 * their own reads.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// file => list of (the typed value as written, what it is)
function list_view_export_values_settings_cells()
{
	return array(
		'includes/fn/shipping_method_list_edit.php' => array(
			array("'money', (int) (\$method[\$field] ?? 0))", 'a weight or item rate in minor units'),
			array("empty(\$method['variable_base_rate']) ? 'money' : ''", 'the base rate, text when it varies by subtotal'),
			array("'number', !empty(\$method['handle_days']) ? (int) \$method['handle_days'] : null)", 'the handling days, blank as shown'),
			array("'number', \$method['base_transit_days'] ?? null)", 'the transit days'),
			array("'datetime', pg_list_export_time(\$method['timestamp'] ?? null))", 'the last change'),
		),
		'includes/fn/zone_list_edit.php' => array(array("'money', (int) \$zone[\$rate])", 'a zone rate in minor units')),
		'includes/fn/container_list_edit.php' => array(array("'money', (\$cost > 0) ? (int) \$container['cost'] : null)", 'a box\'s cost')),
		'includes/fn/tax_zone_list_edit.php' => array(array("'number', (float) \$tax_rate)", 'the tax rate in per cent')),
		'includes/fn/currency_list_edit.php' => array(array("'number', \$rate)", 'the exchange rate')),
		'includes/fn/country_list_edit.php' => array(array("'number', \$country['transit_adjustment_days'] ?? null)", 'the transit adjustment')),
		'includes/fn/referral_source_list_edit.php' => array(array("'number', (int) \$source['sort_order'])", 'the sort order')),
		'includes/fn/style_list_edit.php' => array(array("'number', (int) \$folders)", 'the folders'), array("'number', (int) \$pages)", 'the pages')),
		'includes/fn/field_list.php' => array(array("'number', (int) \$position)", 'the position')),
		'includes/fn/short_link_list_edit.php' => array(
			array("'datetime', pg_list_export_time(\$short_link['created_timestamp']))", 'the moment it was made'),
			array("'datetime', pg_list_export_time(\$short_link['last_modified_timestamp']))", 'the last change'),
		),
		'includes/fn/arrival_date_list_edit.php' => array(array("'date', (string) \$row[\$field])", 'a stored day; words stay text')),
		'includes/fn/comment_list_edit.php' => array(array("'datetime', (\$scheduled === '') ? null : (string) \$comment['publish_date_and_time'])", 'the scheduled moment')),
		'includes/workspace/wtable_list.php' => array(array("'number', (int) \$rows)", 'the rows'), array("'date', pg_list_export_time(\$expires))", 'the day it expires')),
		'includes/fn/duplicate_product_list.php' => array(array("'price' => array('money', (int) \$row['price'])", 'the price'), array("'out_of_stock_date' => array('datetime'", 'the moment it ran out')),
		'database_engine.php' => array(array("'number', (int) \$catalog_row['rows'])", 'a table\'s rows')),
		'view_application_programs.php' => array(array("'number', (int) \$program['entries'])", 'the entries')),
		'cloudflare.php' => array(array("'number', (\$r['ttl'] == 1) ? false : (int) \$r['ttl'])", 'the TTL; Auto keeps its word')),
		'view_supplier_feeds.php' => array(array("'number', (int) \$feed['matched'])", 'the matched products')),
		'view_auto_dialogs.php' => array(array("'number', (int) \$counts['shown'])", 'times shown'), array("'number', (int) \$counts['taken'])", 'times taken')),
		'view_volunteer_programmes.php' => array(array("'number', (int) \$programme['applied'])", 'the applications')),
		'edit_volunteer_programme.php' => array(array("'number', (\$person['show_up'] !== null) ? (int) \$person['show_up'] : false)", 'the show-up rate')),
		'view_pick_waves.php' => array(array("'number', (int) \$wave['units'])", 'the units')),
		'pick_wave.php' => array(array("'number', (int) \$row['units'])", 'the units')),
		'view_queue_places.php' => array(array("'number', (int) \$place['waiting'])", 'the people waiting')),
		'view_markets.php' => array(array("'number', (int) \$markets_place)", 'the place')),
		'view_orders_for_contact.php' => array(array("'datetime', pg_list_export_time(\$row['order_date']))", 'the order\'s moment')),
	);
}

function test_list_view_export_values_settings_lists()
{
	foreach (list_view_export_values_settings_cells() as $file => $cells) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		foreach ($cells as $cell) {
			pg_assert_contains($cell[0], $source, $file . ': ' . $cell[1]);
		}
	}
}

// A contact's orders may be charged in another currency, and the screen
// does not read it: the total stays the shown text.
function test_list_view_export_values_orders_for_contact_total_text()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_orders_for_contact.php');

	pg_assert_false(strpos($source, "'money', (int) \$row['total']") !== false, 'no money value for a total of unknown currency');
}
