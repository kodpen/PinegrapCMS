<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The store's recipes: sub-topics of the guide's store topic, read as
 * store/<name> over GET /guide, the MCP server's guide_read and
 * pinegrap://guide/store/<name>. Each says how an everyday job is done whole:
 * what to ask the person first, the tools in order, what the card shows and
 * what cannot be done. Pinegrap AI is told the same jobs under the same names
 * (includes/workspace/ai_job_recipes.php) and the skill products points here;
 * tests/agent_guide_job_recipes_test.php holds the names together and each
 * text to the size of a topic.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
	exit;
}

/**
 * The store's recipes, in the order they are listed: name => title, when,
 * builder (the function giving its sections).
 *
 * @return array
 */
function pg_agent_guide_store_subtopics() {

	return array(
		'variant-product' => array(
			'title'   => 'A product with variants',
			'when'    => 'Before making or changing one article sold in several sizes, colours or other forms.',
			'builder' => 'pg_agent_guide_recipe_variant_product'
		),
		'product-fields' => array(
			'title'   => 'Every field of a product',
			'when'    => 'Before filling in or changing more of a product than its price or its texts.',
			'builder' => 'pg_agent_guide_recipe_product_fields'
		)
	);

}

function pg_agent_guide_recipe_variant_product() {

	return array(

		array(
			'id'      => 'ask',
			'heading' => 'Ask the person first',
			'lines'   => array(
				'What it varies on and the options of each (Size: S, M, L), and whether every combination is sold.',
				'The price, whether it includes tax, and which options cost more or less. Prices are kept without tax: of one said to include it, send the part without it.',
				'A code (SKU) for each variant, or a pattern to build them from. Its stock and pictures where they have them: never make up a stock count or a picture.',
				'The category, and whether it goes on sale at once: it stays off sale unless enabled is true.'
			)
		),

		array(
			'id'      => 'steps',
			'heading' => 'In this order',
			'lines'   => array(
				'Look whether the article is there already: {tool:product_groups.list} and {tool:products.list}.',
				'Read what the shop tells variants apart by: {tool:product_attributes.list}. Use its own words where one fits; an attribute or option it lacks is named by its word and made with the set. One marked several is never a variant\'s.',
				array('module' => 'workspace', 'text' => 'As a card the person applies: {tool:workspace.changes.propose} in a channel they name, with {type variant_set, action create, fields}: name, short_description (what customers see), parent_name or parent_id, price (minor units), axes [{name, options}] and variants, a row each: name (its SKU), attributes [{attribute, option}], and its own price, quantity, barcode or images where it has them. price_rules in place of a price a row. Weight and sizes take their unit: "300 g".'),
				// The fallback is for a door that does not load the Workspace.
				array('module' => 'workspace', 'text' => 'Several new articles, each with its variants, are one card, never a card each: one change {type variant_set, action bulk, bulk {action create, rows}}, a row a set with the fields above. At most ' . (defined('WS_BULK_SETS_MAX') ? WS_BULK_SETS_MAX : 20) . ' sets a card; more go as further bulk changes in the same call. No name, SKU or barcode twice among them.'),
				'Or written at once, after a dry run and the person\'s yes: {tool:product_groups.variant_sets_create}, the same rows with inventory and inventory_quantity for the stock, and weight_unit and dimension_unit beside the figures.',
				'A set that is there: {type variant_set, action update, id} on a card, or {tool:product_groups.variant_sets_update}: variants to add, axes with new options, remove with product ids.'
			)
		),

		array(
			'id'      => 'card',
			'heading' => 'What the person sees',
			'lines'   => array(
				'One card for the whole set: under Compare each variant with its options, code, price and stock, and what is made beside the products (a new attribute, option or category).',
				'A set is written whole or not at all. A refusal names the variant (a code in use, a picture the site does not have): correct that row and send the set again.',
				array('module' => 'workspace', 'text' => 'Many sets: a row a set with its number of variants and its prices, every variant under Compare. One faulty row refuses the whole proposal and is named. Once applied, a set that cannot be made is named with its reason and the others are made.')
			)
		),

		array(
			'id'      => 'limits',
			'heading' => 'What cannot be done',
			'lines'   => array(
				'Never make the variants as separate products: they would have no picker.',
				array('module' => 'workspace', 'text' => 'On a card a set takes at most 100 variants. Sets that are there are not changed in bulk: a change each.'),
				'A set that is there takes no new attribute: that is done on the product screen.',
				'A variant taken out leaves the set only. Its product stays on sale at its own address until it is switched off.'
			)
		)

	);

}

function pg_agent_guide_recipe_product_fields() {

	return array(

		array(
			'id'      => 'ask',
			'heading' => 'Ask the person first',
			'lines'   => array(
				'Which product, by its code or its name, and which values. Leave out what they did not give and say what is still empty; never make up a barcode, a tariff code, a weight or a stock count.',
				'For a new one: its code, name and price, whether it is on sale at once (off unless enabled is true), and which pictures: none, or files already on the site.',
				'Where it ships to: a new product without zone_ids ships to every zone, an empty list to none.'
			)
		),

		array(
			'id'      => 'steps',
			'heading' => 'In this order',
			'lines'   => array(
				'Read it as it is: {tool:products.get}, with include_texts true where one of its long texts is to change, and {tool:products.sale_settings} for the subscription, gift card, required product, commission, e-mails after the order and product form.',
				array('module' => 'workspace', 'text' => 'As one card the person applies: {tool:workspace.changes.propose} in a channel they name, with type product and all its fields together, the sale settings too. Send dry_run true first: a field the kind does not take is refused with the list of the ones it takes. The stock of a product that is there is a change of its own: {type stock, id, fields {quantity}}.'),
				'Or written at once, after a dry run and the person\'s yes: {tool:products.create} or {tool:products.update}, then {tool:products.sale_settings_update}; stock with {tool:inventory.write}, a shelf address with {tool:products.shelf}, what a picture shows with {tool:products.image_details}.',
				'name is the code (SKU), short_description the name customers see. To rename a product change both where both hold the old name.',
				'Prices of other markets: market_prices with the ids {tool:store.markets} gives. Options of a single product: ids from {tool:product_attributes.list}.',
				'images, group_ids, zone_ids and options (attributes on the product tools) are the whole list: send the ones that stay as well.',
				'Weight and sizes with their unit: "300 g" on a card, weight_unit and dimension_unit on the product tools.'
			)
		),

		array(
			'id'      => 'card',
			'heading' => 'What the person sees',
			'lines'   => array(
				'One card with each field\'s old and new value, applied by them with their own rights. Say which fields you left empty.'
			)
		),

		array(
			'id'      => 'limits',
			'heading' => 'What cannot be done',
			'lines'   => array(
				'A barcode is added, never taken off. A bundle\'s stock follows its products.',
				'The questions of a product form are drawn on the product screen.',
				'Several forms of one article are a variant set: store/variant-product.',
				'Many products changed the same way are one bulk change, not a card each; many prices are one call of {tool:products.prices}.'
			)
		)

	);

}
