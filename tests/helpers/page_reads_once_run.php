<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the reads the parts of a designed product page share (the offers, the
 * page's layout and comment settings, the product's comment thread) as often
 * as the page asks them, in an in-memory SQLite database, and prints the
 * answers and the statements as JSON. The functions are the product's own,
 * read from its files; only mysqli_*() is replaced. A process of its own,
 * because the test runner has the real db_*().
 *
 * Not a test file.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
	throw new ErrorException($message, 0, $severity, $file, $line);
});

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('ECOMMERCE_SHIPPING', false);
define('ECOMMERCE_RECIPIENT_MODE', 'single recipient');

class db { public static $con = true; }

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$ran = array();

function once_query($connection, $sql)
{
	global $pdo, $ran;

	$ran[] = (string) preg_replace('/\s+/', ' ', trim($sql));
	$statement = $pdo->query(str_replace('CURRENT_DATE()', "date('now')", $sql));

	return $statement->columnCount() ? new ArrayIterator(array_map(function ($row) {
		return array_map(function ($value) { return ($value === null) ? null : (string) $value; }, $row);
	}, $statement->fetchAll(PDO::FETCH_ASSOC))) : true;
}

function once_assoc($rows)
{
	$row = $rows->current();
	$rows->next();

	return $row;
}

function once_row($rows)
{
	$row = once_assoc($rows);

	return is_array($row) ? array_values($row) : $row;
}

function escape($value) { return str_replace("'", "''", (string) $value); }
function e($value) { return escape($value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function output_error($message) { throw new RuntimeException($message); }
function pg_shop_money_step() { return 1; }
function pg_round_to_step($value, $step) { return (int) $value; }
function pg_market_cart_offer_row($row) { return $row; }
function pg_offer_product_discount_price($price, $amount, $percentage, $step) { return $price - $amount - (int) round($price * $percentage / 100); }
function pg_offer_codes_same($one, $other) { return $one === $other; }
function pg_offer_customer_conditions_met($offer_id) { return true; }
function pg_offer_cart_conditions_met($offer_id, $ship_to_id = 0) { return true; }
function pg_offer_rule_products_gone($quantity, $products) { return false; }
function pg_offer_cart_added_lines_amount() { return 0; }
function pg_order_item_active_sql() { return ' AND (order_items.saved_for_later = 0)'; }
function pg_erp_member_prices() { return array(); }
function pg_multi_page_design_ready() { return true; }
function pg_reviews_ready() { return true; }
function pg_sw_widget_kind($cfg) { return $cfg['regionType'] ?? ''; }
function pg_product_question_widget_shows($cfg) { return $cfg['shows'] ?? ''; }

// The functions $names of a file, from its own text; those it does not have
// (a page that keeps nothing) are left out.
function once_load($file, array $names)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
	$code = '';

	foreach ($names as $name) {
		if (preg_match('/^function &?' . $name . '\(.*?^\}/ms', $source, $found)) {
			$code .= $found[0] . "\n";
		}
	}

	eval(str_replace(array('mysqli_query(', 'mysqli_fetch_assoc(', 'mysqli_fetch_row('), array('once_query(', 'once_assoc(', 'once_row('), $code));
}

once_load('includes/fn/core.php', array('pg_db_counters', 'pg_db_run', 'pg_db_bind', 'db_q', 'pg_db_kept', 'pg_db_is_keeping', 'pg_db_keeping',
	'pg_db_keepable', 'pg_db_written_words', 'pg_db_kept_drop', 'pg_db_keep', 'pg_db_kept_answer', 'db_q_rows', 'db_value', 'db_values', 'db_item', 'db_items',
	'pg_page_drawing', 'pg_page_read', 'db_page_value', 'db_page_item', 'db_page_items'));
once_load('includes/fn/ecommerce.php', array('pg_offer_guest_view', 'get_discounted_product_prices', 'validate_offer', 'get_order_subtotal', 'pg_page_offer_prices'));
once_load('includes/fn/market_prices.php', array('pg_market_visitor_offers'));
once_load('includes/fn/widgets_catalog.php', array('_civ_select_group_id'));
once_load('includes/fn/seo.php', array('pg_page_tree_sql_expr', 'pg_page_tree_json'));
once_load('includes/fn/widgets_comments.php', array('_pg_comments_widget_page_row', 'pg_comments_tree_census', '_pg_comments_census_walk', 'pg_comments_component_census'));
once_load('includes/fn/reviews.php', array('pg_review_gate_applies', 'pg_review_item_is_product'));
once_load('includes/fn/comments.php', array('pg_comment_classic_item_shown'));

if (!function_exists('pg_page_drawing')) {
	function pg_page_drawing($draw) { return call_user_func($draw); }
}

if (!function_exists('pg_page_offer_prices')) {
	function pg_page_offer_prices($for_member = true, &$offer_ends = null) { return get_discounted_product_prices($for_member, $offer_ends); }
}

$page_columns = array('comments', 'comments_label', 'comments_message', 'comments_rating', 'comments_allow_new_comments', 'comments_disallow_new_comment_message',
	'comments_automatic_publish', 'comments_allow_user_to_select_name', 'comments_require_login_to_comment', 'comments_allow_file_attachments',
	'comments_show_submitted_date_and_time', 'comments_administrator_email_to_email_address', 'comments_administrator_email_conditional_administrators',
	'comments_submitter_email_page_id', 'comments_watcher_email_page_id', 'comments_watchers_managed_by_submitter');

foreach (array(
	'CREATE TABLE offers (id INTEGER, code, only_apply_best_offer INTEGER, start_date, end_date, status, require_code INTEGER, scope, offer_rule_id INTEGER)',
	"INSERT INTO offers VALUES (1, 'A', 0, '2019-01-01', '2099-12-31', 'enabled', 0, 'order', 0), (2, 'B', 0, '2019-01-01', '2098-12-31', 'enabled', 0, 'order', 5)",
	'CREATE TABLE offer_rules (id INTEGER, required_subtotal INTEGER, required_quantity INTEGER)',
	'INSERT INTO offer_rules VALUES (5, 5000, 0)',
	'CREATE TABLE offer_rules_products_xref (offer_rule_id INTEGER, product_id INTEGER)',
	'CREATE TABLE offer_actions (id INTEGER, type, discount_product_product_id INTEGER, discount_product_group_id INTEGER, discount_product_amount INTEGER, discount_product_percentage INTEGER)',
	"INSERT INTO offer_actions VALUES (1, 'discount product', 10, 0, 100, 0), (2, 'discount product', 10, 0, 0, 50)",
	'CREATE TABLE offers_offer_actions_xref (offer_id INTEGER, offer_action_id INTEGER)',
	'INSERT INTO offers_offer_actions_xref VALUES (1, 1), (2, 2)',
	'CREATE TABLE products (id INTEGER, price INTEGER)',
	'INSERT INTO products VALUES (10, 1000)',
	'CREATE TABLE orders (id INTEGER, special_offer_code)',
	"INSERT INTO orders VALUES (7, '')",
	'CREATE TABLE order_items (order_id INTEGER, price INTEGER, quantity INTEGER, saved_for_later INTEGER)',
	'INSERT INTO order_items VALUES (7, 6000, 1, 0)',
	'CREATE TABLE product_groups (id INTEGER, address_name, enabled INTEGER, display_type)',
	"INSERT INTO product_groups VALUES (3, 'big-chair', 1, 'select')",
	'CREATE TABLE style (style_id INTEGER, style_tree_json)',
	"INSERT INTO style VALUES (1, '')",
	'CREATE TABLE page (page_id INTEGER, page_name, page_folder INTEGER, page_type, page_style INTEGER, page_tree_json, ' . implode(', ', $page_columns) . ')',
	"INSERT INTO page (page_id, page_name, page_folder, page_type, page_style, page_tree_json, comments, comments_label) VALUES (8, 'product', 1, 'standard', 1,
		'{\"type\":\"root\",\"children\":[{\"type\":\"shared_ref\",\"props\":{\"sharedId\":9}}]}', 1, 'Review')",
	'CREATE TABLE shared_components (id INTEGER, tree_json, system_region_config)',
	"INSERT INTO shared_components VALUES (9, '{\"type\":\"root\",\"children\":[]}', '{\"regionType\":\"comments\"}')",
) as $sql) {
	$pdo->exec($sql);
}

// What the parts of the page ask, in turn.
$draw = function () {
	$ends = null;

	return array(
		'prices'     => array(pg_page_offer_prices(), pg_page_offer_prices(), pg_page_offer_prices(false, $ends)),
		'ends'       => $ends,
		'own_offers' => pg_market_visitor_offers(true) === pg_market_visitor_offers(false),
		'group'      => array(_civ_select_group_id('big-chair'), _civ_select_group_id('big-chair')),
		'tree'       => array(pg_page_tree_json(8) !== '', pg_page_tree_json(8) !== ''),
		'components' => array(pg_comments_component_census(array(9)), pg_comments_component_census(array(9))),
		'page'       => array(_pg_comments_widget_page_row(8), _pg_comments_widget_page_row(8), _pg_comments_widget_page_row(8)),
		'reviewed'   => array(pg_review_gate_applies('product_group', 3), pg_review_gate_applies('product_group', 3)),
		'shown'      => array(pg_comment_classic_item_shown(8, 'product_group', 3), pg_comment_classic_item_shown(8, 'product_group', 3)),
	);
};

if (!function_exists('_civ_select_group_id')) {
	function _civ_select_group_id($address_name)
	{
		return (int) db_value("SELECT id FROM product_groups WHERE address_name = '" . e($address_name) . "' AND enabled = 1 AND display_type = 'select' LIMIT 1");
	}
}

$answer = array('plain' => $draw(), 'plain_ran' => $ran);
$ran = array();
$answer['drawn'] = pg_page_drawing($draw);
$answer['drawn_ran'] = $ran;

// A write between two questions of one page, and a cart that comes to be.
$answer['changed'] = pg_page_drawing(function () {
	$seen = array(pg_page_offer_prices()[10], _pg_comments_widget_page_row(8)['comments_label']);
	db_q('UPDATE offer_actions SET discount_product_amount = ? WHERE id = ?', array(300, 1));
	pg_db_run("UPDATE page SET comments_label = 'Question' WHERE page_id = 8");
	$seen[] = pg_page_offer_prices()[10];
	$seen[] = _pg_comments_widget_page_row(8)['comments_label'];
	$_SESSION['ecommerce']['order_id'] = 7;
	$seen[] = pg_page_offer_prices()[10];
	$seen[] = pg_page_offer_prices(false)[10];
	unset($_SESSION['ecommerce']['order_id']);
	$seen[] = pg_page_offer_prices()[10];

	return $seen;
});

echo json_encode($answer);
