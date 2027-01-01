<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which sentence a running pre-order is told with: "ships from" for a shipped
 * product and a set with a shipped part, "available from" for everything else
 * (a file, a course, a ticket, a service), asked in one place.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/sqlite.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/** A product row on a running pre-order. */
function preorder_not_shipped_row(array $row)
{
	return $row + array('preorder' => '1', 'preorder_date' => '2027-01-15', 'inventory' => '0', 'inventory_quantity' => '0');
}

function test_preorder_not_shipped_sentences()
{
	$day = pg_preorder_date_text('2027-01-15');
	$file = preorder_not_shipped_row(array('preorder_ships' => '0'));
	$book = preorder_not_shipped_row(array('preorder_ships' => '1'));

	pg_assert_same('Pre-order, available from ' . $day, pg_preorder_label($file, '2027-01-01'));
	pg_assert_same('Pre-order, ships from ' . $day, pg_preorder_label($book, '2027-01-01'));
	pg_assert_same('', pg_preorder_label($file, '2027-01-15'), 'its day has come');
	pg_assert_same('Pre-order, available from ' . $day, pg_preorder_tokens($file, '2027-01-01')['__preorder_label'], 'the widgets');
	pg_assert_same('Pre-order, available from ' . $day, pg_preorder_variant_fields($file, '2027-01-01')['preorder_label'], 'a chosen variant');
	pg_assert_same('Pre-order, available from ' . $day, pg_preorder_order_line_label(array('line_preorder_date' => '2027-01-15', 'preorder' => '0') + $file, '2027-02-01', true, 'screen'), 'a placed line');
	pg_assert_same('2 on pre-order, available from ' . $day, pg_preorder_text('2027-01-15', false, 2), 'a part of a line');
	pg_assert_same('2 on pre-order, ships from ' . $day, pg_preorder_text('2027-01-15', true, 2));
	pg_assert_same(array(1 => 'Pre-order, available from ' . $day, 2 => 'Pre-order, ships from ' . $day),
		pg_preorder_labels_of(array(array('id' => '1') + $file, array('id' => '2') + $book), '2027-01-01'), 'each line of a cart its own');
}

// A caller that did not read whether the product is shipped gets no sentence.
function test_preorder_not_shipped_is_never_guessed()
{
	foreach (array('no key' => array(), 'NULL' => array('preorder_ships' => null)) as $case => $row) {
		$refused = false;

		try {
			pg_preorder_label(preorder_not_shipped_row($row), '2027-01-01');
		} catch (InvalidArgumentException $e) {
			$refused = true;
		}

		pg_assert_true($refused, $case);
	}

	pg_assert_same('', pg_preorder_label(array('preorder' => '0'), '2027-01-01'), 'no pre-order asks nothing');
}

function test_preorder_not_shipped_sql()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'SQLite is not available here');
		return;
	}

	$pdo = pg_test_sqlite();
	$pdo->exec('CREATE TABLE products (id INT, shippable INT, inventory INT, bundle INT)');
	$pdo->exec('CREATE TABLE product_bundle_items (bundle_id INT, product_id INT)');
	$pdo->exec('CREATE TABLE asked (id INT)');
	// A book, an e-book, a course sold by the seat; sets not marked as shipped
	// themselves: e-book and book, e-book and course, one marked as shipped.
	$pdo->exec('INSERT INTO products VALUES (1, 1, 1, 0), (2, 0, 0, 0), (3, 0, 1, 0), (4, 0, 1, 1), (5, 0, 1, 1), (6, 1, 1, 1)');
	$pdo->exec('INSERT INTO product_bundle_items VALUES (4, 2), (4, 1), (5, 2), (5, 3), (6, 2)');
	$pdo->exec('INSERT INTO asked VALUES (1), (2), (3), (4), (5), (6), (7)');
	$read = function ($bundles) use ($pdo) {
		return array_map('intval', $pdo->query('SELECT asked.id, ' . pg_preorder_ships_sql('p', $bundles) . ' FROM asked LEFT JOIN products AS p ON p.id = asked.id')->fetchAll(PDO::FETCH_KEY_PAIR));
	};

	pg_assert_same(array(1 => 1, 2 => 0, 3 => 0, 4 => 1, 5 => 0, 6 => 1, 7 => 1), $read(true), 'a set by its parts; a deleted product as before');
	pg_assert_same(0, $read(false)[4], 'a site without bundles reads the product alone');
	pg_assert_contains('AS preorder_ships', pg_preorder_select_sql('p', true), 'every reader of the columns has the answer');
}

// The sentence is worded in one function, and a row rebuilt from a query
// carries the answer on.
function test_preorder_not_shipped_asked_in_one_place()
{
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));
	$worded = array();

	foreach ($files as $file) {
		$path = str_replace('\\', '/', substr((string) $file, strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) !== '.php') || (strpos($path, 'data/') === 0)) {
			continue;
		}

		if (preg_match("/'(Pre-order|\\{var:1\\} on pre-order), (ships|available) from/", (string) file_get_contents((string) $file))) {
			$worded[] = $path;
		}
	}

	pg_assert_same(array('includes/fn/preorder.php'), $worded);

	foreach (array('includes/fn/widgets_cart.php', 'includes/fn/widgets_catalog.php') as $path) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);
		pg_assert_same(preg_match_all("/'preorder_parts_date'\\s*=>/", $source), preg_match_all("/'preorder_ships'\\s*=>/", $source), $path);
	}
}
