<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The guide's store topic (includes/fn/agent_guide.php): products, stock,
 * orders and the store's settings - the records, the tool for each job, what
 * a write needs first and the frequent mistakes. Tools are named as
 * {tool:route.id}; the order statuses are api_order_statuses(), and every
 * tool of the area marked moves_money (a return's refund among them) is
 * named here, both held by tests/agent_guide_areas_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide_store_recipes.php');

function pg_agent_guide_store_sections() {

	return array(

		array(
			'id'      => 'records',
			'heading' => 'The records',
			'lines'   => array(
				'Product: an item for sale. name is its SKU and unique; price is in minor units; stock is kept apart from the product.',
				'Product group: a category page, and the parent the variants of one article hang from (sizes, colours).',
				'Order: status is one of incomplete, complete, exported, cancelled (incomplete is a basket); type is online, local (a counter sale) or marketplace. It has lines and a shipment per shipping address.',
				'Store settings: shipping methods, shipping and tax zones, countries and states, currencies.'
			)
		),

		array(
			'id'      => 'jobs',
			'heading' => 'Which tool for which job',
			'lines'   => array(
				'Recipes, read before the job: store/variant-product, store/product-fields.',
				'Catalogue: {tool:products.list} (updated_since for what changed), {tool:products.get}, {tool:products.create}, {tool:products.update}; many prices in one call: {tool:products.prices}.',
				'Stock: {tool:inventory.write} (op set or adjust), many at once {tool:inventory.bulk}; never through the product update. To offer a product read inventory.web_order_quantity, not quantity.',
				'Groups and variants: {tool:product_groups.list}, {tool:product_groups.variant_sets_create} for one article in several forms.',
				'Orders: {tool:orders.list} (modified_since for what changed), {tool:orders.get}; status and note {tool:orders.update}; tracking numbers {tool:orders.ship}; a text the customer typed wrong in a product\'s form {tool:orders.answers.update}; a return {tool:orders.returns.create}.',
				'Proofs: {tool:orders.proofs.waiting}; ask before {tool:orders.proofs.send}, {tool:orders.proofs.approve}: they write to the buyer.',
				'A variant set already made: {tool:product_groups.variant_sets_update} adds variants or options and takes variants out.',
				'An order\'s money: {tool:orders.payment.record} records a payment that arrived (the customer is mailed), {tool:orders.payment.undo} takes a wrong record back, {tool:orders.refund.record} with manual records the refund a cancelled order still owes. Send the amount: another one than the awaited or owed one is refused.',
				'Settings: {tool:store.shipping_methods}, {tool:store.zones}, {tool:store.tax_zones}, {tool:store.countries} (with their states), {tool:store.currencies}, {tool:store.markets} (the ids market_prices takes).',
				'Settings writes: {tool:store.shipping_methods.create}, {tool:store.shipping_methods.update}, {tool:store.zones.create}, {tool:store.zones.update}, {tool:store.tax_zones.create}, {tool:store.tax_zones.update}, {tool:store.currencies.create}, {tool:store.currencies.update}.',
				'These cost, sell or refund, so ask the person before each call: {tool:orders.create} records a counter sale (stock goes down, an invoice may be issued); {tool:orders.labels.create} buys a carrier label; {tool:returns.update} with refund gives a return\'s money back; {tool:orders.refund.record} with service sends an amount of an order that stays back through its payment service. When that answer says unclear, never send it again: the person looks at the payment service first.'
			)
		),

		array(
			'id'      => 'writes',
			'heading' => 'Before a write',
			'lines'   => array(
				'Call the write with dry_run true first and tell the person what it will change.',
				'Over the REST API, send an Idempotency-Key with a create, a stock adjust and a sale, so a retry does not do it twice; a tool call carries none, so after an error read {tool:orders.list} or {tool:products.list} before sending it again.',
				'Read the order before {tool:orders.labels.create}: each call buys another label.'
			)
		),

		array(
			'id'      => 'mistakes',
			'heading' => 'Frequent mistakes',
			'lines'   => array(
				'A price as 19.99: send 1999. A decimal is refused, never rounded.',
				'A sale of a few days made by lowering many prices: they change at once and stay, and under a lowest-price rule no old price stands beside them. {tool:offers.create} on a product group starts and ends by its dates and shows the old price.',
				'A name another product has: 409 name_taken, since the name is the SKU.',
				'Stock sent to {tool:products.update}: it is not written there. A bundle\'s stock follows its products.',
				'group_ids, attributes and images on an update replace the whole list; an empty list removes them all.',
				'canceled with one L: the status is cancelled. An order is never moved back to incomplete.',
				'Tracking numbers on {tool:orders.ship} replace that address\'s list: send all of them each time. The customer is told only with notify true.',
				'5000 yen sent as 5000 to {tool:orders.payment.record}: an amount of an order is in hundredths whatever its currency, 500000.'
			)
		)

	);

}
