<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the names of the fields of a proposed change: every field of
 * every kind (ws_change_types()) has the label its edit screen draws, one a
 * field, and what an assistant is told of a field, its refusal and the
 * answer to its proposal (includes/workspace/change_fields.php) say that
 * label, in English and in Turkish.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_screen_fill.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The files that draw the edit screen of each kind.
function pg_test_field_label_screens()
{
	$product = array('product_builder.php', 'includes/fn/product_customs.php', 'includes/fn/product_on_behalf.php', 'includes/fn/market_prices.php');
	$workspace = array('includes/workspace/screen.php', 'includes/workspace/flows.php', 'includes/workspace/task_links.php', 'includes/workspace/task_fields.php', 'includes/workspace/labels.php', 'includes/workspace/timeline.php');

	return array(
		'product'              => $product,
		'product_new'          => $product,
		'stock'                => $product,
		'variant_set'          => array_merge(array('includes/forms/product_group_form.php', 'edit_product_group.php'), $product),
		'product_group'        => array('includes/forms/product_group_form.php', 'edit_product_group.php'),
		'contact'              => array('includes/forms/contact_form.php', 'edit_contact.php'),
		'calendar_event'       => array('includes/forms/calendar_event_form.php'),
		'page'                 => array('edit_page.php', 'includes/forms/page_form.php'),
		'offer'                => array('includes/templates/edit_offer.php'),
		'order'                => array('view_order.php', 'includes/fn/order_staff_note.php'),
		'erp_account'          => array('includes/erp/account_form.php', 'erp_account_prices.php'),
		'erp_quote'            => array('add_erp_quote.php', 'edit_erp_quote.php', 'includes/erp/invoice_form.php'),
		'erp_invoice'          => array('add_erp_invoice.php', 'edit_erp_invoice.php', 'includes/erp/invoice_form.php'),
		'user'                 => array('includes/forms/user_form.php'),
		'comment'              => array('edit_comment.php', 'view_comments.php'),
		'task'                 => $workspace,
		'plan_item'            => $workspace,
		'shipping_method'      => array('includes/forms/shipping_method_form.php'),
		'shipping_zone'        => array('includes/forms/zone_form.php'),
		'tax_zone'             => array('includes/forms/tax_zone_form.php'),
		'country'              => array('includes/forms/country_form.php'),
		'state'                => array('includes/forms/state_form.php'),
		'arrival_date'         => array('includes/forms/arrival_date_form.php'),
		'ship_date_adjustment' => array('includes/forms/ship_date_adjustment_form.php'),
		'verified_address'     => array('includes/forms/verified_shipping_address_form.php'),
		'referral_source'      => array('includes/forms/referral_source_form.php'),
		'currency'             => array('includes/forms/currency_form.php'),
		'menu_item'            => array('includes/forms/menu_item_form.php'),
		'short_link'           => array('includes/forms/short_link_form.php'),
		'calendar'             => array('includes/forms/calendar_form.php'),
		'campaign'             => array('includes/forms/email_campaign_form.php', 'add_email_campaign.php', 'includes/fn/campaign_content.php'),
		'contact_group'        => array('includes/forms/contact_group_form.php'),
		'event_location'       => array('includes/forms/calendar_event_location_form.php'),
		'ad'                   => array('includes/forms/ad_form.php'),
		'ad_region'            => array('includes/forms/ad_region_form.php'),
		'auto_dialog'          => array('includes/forms/auto_dialog_form.php', 'includes/templates/edit_auto_dialog.php'),
		'common_region'        => array('includes/forms/common_region_form.php'),
		'gift_card'            => array('includes/forms/gift_card_form.php'),
	);
}

// Labels no edit screen writes in these words, and why.
function pg_test_field_label_exceptions()
{
	$box = 'the screen has a control with no label of its own: ';
	$none = 'no box of the edit screen: ';
	$words = 'the card shows Yes and No, the screen the two choices: ';

	return array(
		'product.meta_keywords' => $none . 'kept for the API, named as on Edit Product Group',
		'product_new.meta_keywords' => $none . 'as product',
		'product.options' => $box . 'an attribute each',
		'product_new.options' => $box . 'an attribute each',
		'product.content' => $box . 'an amount beside its unit',
		'product.group_ids' => $box . 'the tree of groups',
		'product.submit_form_create_fields' => $box . 'the rows under Create Submitted Form',
		'product.submit_form_update_fields' => $box . 'the rows under Update Submitted Form',
		'product.submit_form_quantity_type' => $box . 'two choices',
		'product.form_quantity_type' => $box . 'two choices',
		'product.vat_exemption_code' => $box . 'the list beside a tax rate of 0',
		'product.bundle_items' => $box . 'the table under This product is a bundle',
		'contact.tax_number' => 'named by the country of the shop (pg_vat_tax_number_label())',
		'shipping_method.carrier_tax_number' => 'named by the country of the shop (pg_vat_tax_number_label())',
		'erp_account.contact_id' => $box . 'the linked contact',
		'erp_account.is_person' => 'the card shows Yes and No, the screen the two choices: Person, Company',
		'erp_account.currency' => $box . 'chosen beside the account\'s name',
		'erp_quote.account_id' => $box . 'the account picker',
		'erp_invoice.account_id' => $box . 'the account picker',
		'erp_quote.lines' => $box . 'the table of lines',
		'erp_invoice.lines' => $box . 'the table of lines',
		'erp_quote.currency' => $box . 'chosen beside the account',
		'erp_invoice.currency' => $box . 'chosen beside the account',
		'page.share_image' => $none . 'the og:image line of the page\'s meta tags',
		'plan_item.people' => $box . 'the faces of the people',
		'variant_set.parent_name' => $none . 'the parent group by its name',
		'variant_set.axes' => $box . 'the attributes of the set',
		'variant_set.price_rules' => $box . 'the price table',
		'variant_set.price' => $box . 'the price the rules start from',
		'variant_set.variants' => $box . 'the table of variants',
		'variant_set.remove' => $box . 'the table of variants',
		'variant_set.images' => $box . 'the pictures',
		'product.compare_at_price' => 'named by its part of the screen, whose box says Amount',
		'variant_set.compare_at_price' => 'as product',
		'calendar_event.location' => 'the places are ticked, or one is typed under "Or enter special Location"',
		'product_group.images' => $box . 'the pictures',
		'product_group.product_ids' => $box . 'the list of products',
		'contact.member_id' => 'the site names it (MEMBER_ID_LABEL)',
		'order.status' => $box . 'the state in the head',
		'order.custom_field_1' => 'the page that asked it names it',
		'order.custom_field_2' => 'the page that asked it names it',
		'order.cancel_booking' => $none . 'the booking screen\'s own',
		'order.restock' => 'the Cancel window\'s switch (pg_order_cancel_stock_switches())',
		'order.restock_sent' => 'the Cancel window\'s switch (pg_order_cancel_stock_switches())',
		'user.role' => $box . 'the role cards',
		'page.meta_keywords' => $none . 'kept for the API',
		'page.noindex' => $words . 'Closed, Open',
		'offer.status' => $words . 'the Enabled switch',
		'offer.conditions' => $box . 'the If column',
		'offer.actions' => $box . 'the Then column',
		'calendar_event.calendar_ids' => $box . 'a switch a calendar',
		'comment.reply' => $none . 'the answer is written on the page',
		'comment.published' => $box . 'the switch of the list',
		'task.assignees' => $box . 'the faces of the people',
		'task.checklist_add' => 'what is done to the checklist',
		'task.item_checked' => 'what is done to the checklist',
		'task.item_cleared' => 'what is done to the checklist',
		'shipping_method.offered_on' => $box . 'a switch a day',
		'shipping_method.first_item_excluded' => $box . 'a switch a rate',
		'shipping_method.realtime_service' => $box . 'the carrier\'s service',
		'shipping_method.label_driver' => $box . 'the carrier\'s label',
		'shipping_method.label_service' => $box . 'the carrier\'s label',
		'shipping_method.handling_on' => $box . 'a switch a day',
		'shipping_method.transit_on' => $box . 'a switch a day',
		'ship_date_adjustment.days' => $box . 'a number and a direction in one row',
		'ship_date_adjustment.direction' => $box . 'a number and a direction in one row',
		'currency.base' => $words . 'Base',
		'menu_item.new_window' => $words . 'Same Window, New Window',
		'campaign.status' => $none . 'set on the campaign\'s own page',
		'campaign.contact_group_ids' => $box . 'a list of groups',
		'campaign.excluded_contact_group_ids' => $box . 'a list of groups',
		'contact_group.subscription_type' => $words . 'Open, Closed',
		'ad_region.display_type' => $words . 'Static, Dynamic',
		'auto_dialog.enabled' => $box . 'the switch in the summary',
	);
}

// The kinds with no edit screen of their own: a part of a talk, a move of a
// record, a draft. A new kind goes here or gets its screen above.
function pg_test_field_label_no_screen()
{
	return array('channel', 'file', 'form', 'setting', 'task_note', 'task_file', 'note', 'page_text', 'form_new', 'record_new', 'page_new', 'page_publish',
		'exchange_rates', 'folder', 'group_members', 'channel_file', 'message_file', 'task_copy', 'message_mark', 'return', 'commission', 'cart_quote', 'subscription', 'product_attribute', 'calendar_day');
}

// The label a piece of source writes: lang('X'), "{var:1} Name" of a word,
// and pieces joined by a dot.
function pg_test_field_label_of_code($code)
{
	if (!($code instanceof PgTestSourceExpression)) {
		return (string) $code;
	}

	$code = preg_replace_callback("/lang\(array\('string' => '\{var:1\} (\w+)', 'vars' => lang\('([^']+)'\)\)\)/", function ($match) {
		return "'" . $match[2] . ' ' . $match[1] . "'";
	}, (string) $code);

	// A price is named by what the site types it with, a field by the site.
	$code = preg_replace("/^\w+\((?:'[A-Z_0-9]+', )?lang\('([^']+)'\).*$/", "'$1'", preg_replace("/^\(defined.*: lang\('([^']+)'\)$/", "'$1'", $code));
	preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $code, $pieces);

	return stripslashes(implode('', $pieces[1]));
}

// Every kind the code knows: as this run offers it, and as the catalogue
// writes it, for what this site does not run.
function pg_test_field_label_kinds($with_columns = false)
{
	$kinds = array();
	$columns = array();

	foreach (array(ws_change_types(), pg_test_ws_change_types()) as $types) {
		foreach ($types as $type => $kind) {
			foreach (array('fields', 'create', 'update', 'members', 'ship') as $part) {
				foreach ((array) ($kind[$part] ?? array()) as $name => $field) {
					$kinds[$type][$part][$name] = $kinds[$type][$part][$name] ?? pg_test_field_label_of_code($field[2] ?? '');
					$columns[$type][$name] = ltrim((string) ($field[3] ?? ''), '_') ?: $name;
				}
			}
		}
	}

	return $with_columns ? $columns : $kinds;
}

function test_workspace_change_field_labels_every_field_has_one_of_its_own()
{
	$kinds = pg_test_field_label_kinds();
	pg_assert_true(count($kinds) > 50, 'the kinds are read');

	foreach ($kinds as $type => $parts) {
		// What one change of the kind takes: its fields with a new one's, or
		// an action's own.
		$takes = array_merge(array(($parts['fields'] ?? array()) + ($parts['create'] ?? array())), array_values(array_diff_key($parts, array('fields' => 0, 'create' => 0))));

		foreach ($takes as $labels) {
			foreach ($labels as $name => $label) {
				pg_assert_true(trim($label) !== '', $type . '.' . $name . ' has a label');
				pg_assert_true($label !== $name, $type . '.' . $name . ' is not named by its key');
			}

			$twice = array_diff_assoc($labels, array_unique($labels));
			pg_assert_same(array(), $twice, $type . ': one label a field');
		}
	}
}

function test_workspace_change_field_labels_are_the_edit_screens()
{
	$screens = pg_test_field_label_screens();
	$except = pg_test_field_label_exceptions();
	$used = array();
	$columns = pg_test_field_label_kinds(true);

	foreach (pg_test_field_label_kinds() as $type => $parts) {
		if (in_array($type, pg_test_field_label_no_screen(), true)) {
			continue;
		}

		pg_assert_true(isset($screens[$type]), $type . ': name the files of its edit screen in this test, or why it has none');
		$source = '';

		foreach ($screens[$type] ?? array() as $file) {
			$source .= (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		}

		// "Event Name" is written as "{var:1} Name" of the word.
		$source = preg_replace("/array\('string'\s*=>\s*'\{var:1\} (\w+)',\s*'vars'\s*=>\s*lang\('([^']+)'\)\)/", "lang('$2 $1')", $source);

		foreach ($parts as $labels) {
			foreach ($labels as $name => $label) {
				if (isset($except[$type . '.' . $name])) {
					$used[$type . '.' . $name] = true;
					continue;
				}

				// The label of the very box, where the screen writes one.
				$box = array();

				if (preg_match_all('/<label[^>]*\bfor="' . preg_quote($columns[$type][$name], '/') . '"[^>]*>(.{0,90}?)<\/label>/s', $source, $written)) {
					foreach ($written[1] as $piece) {
						if (preg_match("/lang\('((?:[^'\\\\]|\\\\.)+)'\)/", $piece, $match)) {
							$box[] = stripslashes($match[1]);
						}
					}
				}

				if ($box) {
					$parts_of = explode(' › ', str_replace(' & Time', ' › & Time', $label));
					pg_assert_true((bool) array_intersect($box, $parts_of), $type . '.' . $name . ' "' . $label . '" is the label of its box, "' . implode('", "', array_unique($box)) . '"');
				}

				foreach (explode(' › ', str_replace(' & Time', ' › & Time', $label)) as $piece) {
					// A box the site names itself.
					$drawn = (strpos($source, "lang('" . addcslashes($piece, "'") . "')") !== false)
						|| (preg_match('/^Custom field \d$/', $piece) && (strpos($source, 'pg_pb_custom_product_field_labels()') !== false));
					$drawn = $drawn || ((substr($piece, -4) === ' (%)') && (strpos($source, "lang('" . substr($piece, 0, -4) . "')") !== false));
					pg_assert_true($drawn, $type . '.' . $name . ' "' . $label . '" is in the words of its edit screen');
				}
			}
		}
	}

	pg_assert_same(array(), array_values(array_diff(array_keys($except), array_keys($used))), 'an exception that is no field');
}

// A product has no short description: its short_description is the Product
// Name of its screen, and an assistant that is asked for a short description
// must not write it there.
function test_workspace_change_field_labels_product_short_description()
{
	foreach (array('product', 'product_new') as $type) {
		foreach (array('en', 'tr') as $language) {
			$labels = pg_test_field_label_in($language, array('Product Name', 'Full Description', 'Short Description'));

			pg_assert_true($labels['Product Name'] !== $labels['Short Description'], $language);
			pg_assert_same('product_name', ws_change_field_called($type, 'short_description'));
			pg_assert_same('product_name = "' . $labels['Product Name'] . '" [the name customers see, never a sentence]',
				ws_change_field_told($type, 'short_description', array('long', 100, $labels['Product Name'], 'short_description')), $language);
		}
	}

	pg_assert_same('short_description', ws_change_field_called('product_group', 'short_description'), 'a group has one');

	foreach (array('update', 'create') as $action) {
		$refused = ws_change_fields_misread(array(array('type' => 'product', 'action' => $action, 'fields' => array('short_description' => 'Soft cotton'))));

		pg_assert_contains('changes[0]: ', $refused);
		pg_assert_contains(' has no field short_description.', $refused, $action);
		pg_assert_contains('product_name = "Product Name"', $refused, 'the nearest is named by its label');
		pg_assert_contains('full_description = "Full Description"', $refused);
		pg_assert_contains('ask the person which one they mean', $refused);
	}

	pg_assert_same('', ws_change_fields_misread(array(array('type' => 'product', 'fields' => array('product_name' => 'Shirt')), array('type' => 'product_group', 'fields' => array('short_description' => 'Shirts')))));

	foreach (array(array('field' => 'title, short_description'), array('only_empty' => 'short_description'), array('rows' => array(array('name' => 'A', 'short_description' => 'B'))), array('fields' => array('short_description' => 'B'))) as $bulk) {
		pg_assert_contains('no field short_description', ws_change_fields_misread(array(array('type' => 'product', 'action' => 'bulk', 'bulk' => $bulk))));
	}
}

// A few keys in one of the language files.
function pg_test_field_label_in($language, $keys)
{
	$out = array_combine($keys, $keys);

	foreach (($language === 'tr') ? $keys : array() as $key) {
		$shard = json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/tr/' . strtolower($key[0]) . '.json'), true);
		$shard = $shard['strings'] ?? ($shard['translations'] ?? $shard);
		pg_assert_true(isset($shard[$key]), $key . ' is translated');
		$out[$key] = (string) $shard[$key];
	}

	return $out;
}

// The name an assistant gives and the key a caller's own code sends reach
// the same column, everywhere a change is read.
function test_workspace_change_field_labels_names_are_read_as_keys()
{
	pg_assert_same(array('short_description' => 'Shirt', 'price' => 5), ws_change_fields_keyed('product', array('product_name' => 'Shirt', 'price' => 5)));
	pg_assert_same(array('short_description' => 'Shirt'), ws_change_fields_keyed('product', array('product_name' => 'Shirt', 'short_description' => 'Old')), 'the name of its own wins');
	pg_assert_same(array('product_name' => 'Shirt'), ws_change_fields_keyed('product_group', array('product_name' => 'Shirt')), 'no other kind');
	pg_assert_same(array('name' => 'A', 'product_name' => 'Shirt'), ws_change_fields_named('product', array('name' => 'A', 'short_description' => 'Shirt')), 'and as it is read');
	pg_assert_same(array('type' => 'product', 'field' => 'title,short_description', 'only_empty' => 'short_description', 'rows' => array(array('short_description' => 'B'))),
		ws_change_bulk_keyed(array('type' => 'product', 'field' => 'title, product_name', 'only_empty' => 'product_name', 'rows' => array(array('product_name' => 'B')))));

	pg_assert_contains('ws_change_fields_keyed($type', pg_test_function_source('ws_changes_input'));
	pg_assert_contains('ws_change_bulk_keyed($bulk)', pg_test_function_source('ws_bulk_input'));

	// Every door of an assistant refuses the misread key first.
	foreach (array('ws_ai_propose_change', 'ws_ai_propose_bulk', 'ws_api_claude_fields_named', 'ws_api_proposal_rows', 'ws_assist_mcp_store') as $function) {
		pg_assert_contains('ws_change_fields_misread(', pg_test_function_source($function), $function);
	}

	foreach (array('ws_api_claude_answer', 'ws_api_claude_place_changes') as $function) {
		pg_assert_contains('ws_api_claude_fields_named(', pg_test_function_source($function), $function);
	}

	// An application's own key goes on sending what GET /products gives.
	pg_assert_contains("['kind'] ?? '') === 'oauth')", pg_test_function_source('ws_api_proposal_rows'));
}

// A proposal is answered with the label and both values the card writes.
function test_workspace_change_field_labels_proposal_tells_the_card()
{
	$told = ws_change_card_told('product', 'update', array(
		array('name' => 'short_description', 'from' => 'Old shirt', 'to' => 'New shirt'),
		array('name' => 'enabled', 'from' => false, 'to' => true),
	), 7);

	pg_assert_same(array(
		array('field' => 'product_name', 'label' => 'Product Name', 'from' => 'Old shirt', 'to' => 'New shirt'),
		array('field' => 'enabled', 'label' => 'Enabled', 'from' => 'No', 'to' => 'Yes'),
	), $told);

	pg_assert_same(array(array('field' => 'name', 'label' => 'Product Group Name', 'to' => 'Shirts')), ws_change_card_told('product_group', 'create', array(array('name' => 'name', 'from' => null, 'to' => 'Shirts'))), 'a new record had no value');
	pg_assert_same(array(), ws_change_card_told('product', 'delete', array(array('name' => 'name', 'from' => 'A', 'to' => null))));
	pg_assert_same(array(array('name' => 'short_description', 'from' => null, 'to' => 'Shirt')), ws_change_fields_typed('product', array('short_description' => 'Shirt', 'price' => 'much')), 'what is no value of its field is left out');

	$bulk = ws_change_bulk_told(array('type' => 'product'), array('field' => 'short_description'), array(array('id' => 1, 'label' => 'Shirt', 'from' => 'a', 'to' => 'b')));
	pg_assert_same(array('fields' => array(array('field' => 'product_name', 'label' => 'Product Name')), 'first' => array(array('name' => 'Shirt', 'from' => 'a', 'to' => 'b'))), $bulk['card']);

	pg_assert_contains("'card' => \$card", pg_test_function_source('ws_ai_propose_change'));
	pg_assert_contains('ws_change_bulk_told(', pg_test_function_source('ws_ai_propose_bulk'));
}

function test_workspace_change_field_labels_nearest_fields()
{
	$types = ws_change_types();
	pg_assert_same('name', ws_change_fields_near('product_group', $types['product_group']['fields'], 'group name')[0]);
	pg_assert_same('meta_description', ws_change_fields_near('page', $types['page']['fields'], 'browser description')[0]);
	pg_assert_contains('phone = "Mobile Phone"', ws_change_field_unknown('contact', 'update', 'mobile'));
}

// The open form: the box of the Product Name goes by that name, and a name
// the screen has not is refused with the nearest.
function test_workspace_change_field_labels_open_form()
{
	$field = function ($label, $now = '') {
		return array('label' => $label, 'type' => 'text', 'choices' => array(), 'more' => 0, 'now' => $now);
	};
	$look = array('look' => '1-1', 'screen' => 'edit_product.php', 'title' => 'Edit Product', 'fields' => array(
		'short_description' => $field('Product Name', 'Old shirt'), 'full_description' => $field('Full Description')));

	pg_assert_contains('product_name | text | Product Name', ws_ai_fill_look_text($look));

	$checked = ws_ai_fill_check($look, array('product_name' => 'New shirt'));
	pg_assert_same(array('short_description' => 'New shirt'), $checked['fields'], 'written into the box');
	pg_assert_same(array(array('key' => 'product_name', 'label' => 'Product Name', 'from' => 'Old shirt', 'to' => 'New shirt')), ws_ai_fill_written($look, $checked['fields']));

	$refused = ws_ai_fill_check($look, array('short_description' => 'Soft cotton'));
	pg_assert_same(array(), $refused['fields']);
	pg_assert_contains('product_name "Product Name"', $refused['refused']['short_description']);
	pg_assert_contains('ask the person which one they mean', $refused['error']);

	$look['fields']['short_description']['label'] = 'Short Description';
	pg_assert_same(array('short_description' => 'Soft cotton'), ws_ai_fill_check($look, array('short_description' => 'Soft cotton'))['fields'], 'a group\'s screen has the box');
}
