<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One English word, two senses. lang('Item') heads the products of a cart, an
 * order, a receipt, a packing slip and an invoice: "Ürün", "Artikel",
 * "Artículo", "Article". An entry of a list that holds no products reads a key
 * with the sense in brackets, and the list layers of a design are "List Item".
 * The other short words split the same way are held here too.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function item_word_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function item_word_in($key, $code)
{
	return lang(array('string' => $key, 'language' => $code, 'if_known' => true));
}

/**
 * How a screen reads a word in one sense: the key with the sense, else the
 * plain word.
 */
function item_word_read($key, $word)
{
	return "(lang(array('string' => '" . $key . "', 'if_known' => true)) ?? lang('" . $word . "'))";
}

function test_item_is_a_product_in_every_pack()
{
	$words = array(
		'Item'           => array('tr' => 'Ürün', 'de' => 'Artikel', 'es' => 'Artículo', 'fr' => 'Article'),
		'Items'          => array('tr' => 'Ürünler', 'de' => 'Artikel', 'es' => 'Artículos', 'fr' => 'Articles'),
		// The count of products beside the cart link in a page's header.
		'Item{suffix:1}' => array('tr' => 'Ürün', 'de' => 'Artikel', 'es' => 'Artículo(s)', 'fr' => 'Article(s)'),
	);

	foreach ($words as $key => $packs) {
		foreach ($packs as $code => $word) {
			pg_assert_same($word, item_word_in($key, $code), $key . ' in ' . $code);
		}
	}
}

// "Article" is a written text, the news post of the bike shop's form; the word
// for a product belongs to "Item" alone.
function test_article_is_a_written_text()
{
	$packs = array('tr' => 'Yazı', 'de' => 'Artikel', 'es' => 'Artículo', 'fr' => 'Article');

	foreach ($packs as $code => $word) {
		pg_assert_same($word, item_word_in('Article', $code), 'Article in ' . $code);
	}
}

// The headings of the shop read the plain key, so the product word reaches
// them: a cart, an order, a receipt, a packing slip, an invoice.
function test_the_shop_headings_read_the_product_word()
{
	$files = array(
		'get_shopping_cart.php', 'get_express_order.php', 'get_order_preview.php', 'get_order_receipt.php',
		'get_order_form.php', 'get_shipping_method.php', 'get_view_order_screen_content.php',
		'order_invoice_print.php', 'print_packing_slip.php', 'includes/fn/legal_documents.php',
		'includes/templates/shopping_cart.php', 'includes/templates/express_order.php',
		'includes/templates/order_form.php', 'includes/templates/order_preview.php',
		'includes/templates/order_receipt.php', 'includes/templates/shipping_method.php',
		'includes/templates/view_order.php',
	);

	foreach ($files as $file) {
		$source = item_word_source($file);

		pg_assert_contains("lang('Item')", $source, $file);
		pg_assert_same(false, strpos($source, 'Item (of a list)'), $file . ': not the list word');
	}
}

function test_a_list_without_products_reads_the_list_word()
{
	$item = item_word_read('Item (of a list)', 'Item');
	$places = array(
		'import.php'                            => 1,
		'includes/visitors/content.php'         => 1,
		'includes/erp/accountant.php'           => 1,
		'includes/workspace/flow_loops.php'     => 1,
		'includes/workspace/templates.php'      => 2,
		'includes/workspace/wtable_starters.php' => 1,
	);

	foreach ($places as $file => $count) {
		$source = item_word_source($file);

		pg_assert_same($count, substr_count($source, $item), $file . ': the list word');
		pg_assert_same($count, substr_count($source, "lang('Item')"), $file . ': no product word');
	}

	$tables = item_word_source('workspace_wtables.php');

	pg_assert_same(1, substr_count($tables, item_word_read('Items (of a list)', 'Items')), 'the kind of a list column\'s entries');
	pg_assert_same(1, substr_count($tables, "lang('Items')"), 'no product word beside it');

	foreach (array('tr', 'de', 'es', 'fr') as $code) {
		foreach (array('Item' => 'Item (of a list)', 'Items' => 'Items (of a list)') as $word => $key) {
			$text = item_word_in($key, $code);

			pg_assert_true(is_string($text) && ($text !== ''), $key . ' in ' . $code);
			pg_assert_true($text !== item_word_in($word, $code), $key . ' is not the product word in ' . $code);
		}
	}
}

// The layers of a design's list hold a line of text, not a product. The
// server's template and its palette twin keep one name.
function test_a_list_layer_of_a_design_is_a_list_item()
{
	$folder = PG_FUNCTIONS_DIR . '/includes/design_templates';
	$files = glob(PG_FUNCTIONS_DIR . '/assets/js/style_designer_blocks_*.js');

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
		if ($file->getExtension() === 'php') {
			$files[] = $file->getPathname();
		}
	}

	pg_assert_true(count($files) > 100, 'the templates and the block families were read');

	$found = array();

	foreach ($files as $file) {
		if (preg_match('/\'(?:li|ul|ol)\'[^\n]*?(?:lang|_sdT)\(\'Items?\'\)/', (string) file_get_contents($file))) {
			$found[] = basename(dirname($file)) . '/' . basename($file);
		}
	}

	pg_assert_same(array(), $found, 'a list layer named with the product word');

	foreach (array('tr', 'de', 'es', 'fr') as $code) {
		pg_assert_true(item_word_in('List Item', $code) !== item_word_in('Item', $code), 'List Item in ' . $code);
	}
}

// "Complete" and "Incomplete" are states (an order, a form); the buttons say
// what a press does.
function test_the_form_buttons_say_what_they_do()
{
	$source = item_word_source('get_form_item_view.php');

	pg_assert_contains('name="complete_button" value="Complete" class="software_input_submit_primary save_button">\' . lang(\'Submit\')', $source);
	pg_assert_contains('name="incomplete_button" value="Incomplete" class="software_input_submit_secondary">\' . lang(\'Convert Incomplete\')', $source);

	foreach (array('tr', 'de', 'es', 'fr') as $code) {
		pg_assert_true(!in_array(item_word_in('Convert Incomplete', $code), array(null, item_word_in('Incomplete', $code)), true), 'Convert Incomplete in ' . $code);
	}
}

// A waybill's plate is the vehicle's; the architecture template's "Plate" is
// a drawing of a book.
function test_a_waybill_names_the_vehicles_plate()
{
	foreach (array('edit_erp_waybill.php', 'view_folders.php', 'includes/erp/drawer.php', 'includes/erp/waybill_form.php', 'includes/erp/waybills.php') as $file) {
		$source = item_word_source($file);

		pg_assert_same(1, substr_count($source, item_word_read('Plate (of a vehicle)', 'Plate')), $file);
		pg_assert_same(1, substr_count($source, "lang('Plate')"), $file . ': no drawing');
	}

	foreach (array('tr' => array('Plaka', 'Levha'), 'de' => array('Kennzeichen', 'Tafel'), 'es' => array('Matrícula', 'Lámina'), 'fr' => array('Immatriculation', 'Planche')) as $code => $words) {
		pg_assert_same($words, array(item_word_in('Plate (of a vehicle)', $code), item_word_in('Plate', $code)), $code);
	}
}

function test_a_queue_ticket_has_a_queue_number()
{
	$queue = item_word_source('includes/api/resources/queue.php');

	pg_assert_same(2, substr_count($queue, "api_fail_not_found(lang('Queue number'))"));
	pg_assert_same(false, strpos($queue, "lang('Number')"), 'the kind of a value');
	pg_assert_contains("\$value('number', 'text', lang('Queue number'))", item_word_source('includes/workspace/flow_anchors.php'));
}

function test_body_and_browse_read_as_words_of_their_language()
{
	pg_assert_same('Textkörper', item_word_in('Body', 'de'));
	pg_assert_same('Göz at', item_word_in('Browse', 'tr'));
}

// The Design examples screen draws the document head in a card narrower than
// a window: its row breaks there, a window's own head stays one row.
function test_the_example_of_the_document_head_breaks_inside_its_card()
{
	$css = item_word_source('assets/css/backend.src.css');

	pg_assert_same(1, preg_match('/\.pg-doc-head-host > \.pg-doc-head \{\s*flex-wrap: wrap;\s*height: auto;/', $css), 'the example');
	pg_assert_same(1, preg_match('/\n\.pg-doc-head \{([^}]*)\}/', $css, $rule));
	pg_assert_same(false, strpos($rule[1], 'flex-wrap'), 'a window\'s head');
}
