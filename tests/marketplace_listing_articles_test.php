<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the listings view of marketplace_products.php
 * (includes/api/outbound/listing_articles.php): the order the attribute form
 * asks in, where an article stands, the filters, and the category search.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/listing_articles.php');

function marketplace_listing_articles_test_definitions()
{
	return array(
		array('attribute_id' => '1', 'name' => 'Material', 'mandatory' => '0', 'is_variant' => '0'),
		array('attribute_id' => '2', 'name' => 'Brand', 'mandatory' => '1', 'is_variant' => '0'),
		array('attribute_id' => '3', 'name' => 'Colour', 'mandatory' => '1', 'is_variant' => '1'),
		array('attribute_id' => '4', 'name' => 'Voltage', 'mandatory' => '1', 'is_variant' => '0'),
	);
}

function test_marketplace_listing_articles_required_first_optional_last()
{
	$sections = mp_articles_sections(marketplace_listing_articles_test_definitions());

	pg_assert_same(array('Brand', 'Voltage'), array_column($sections['required'], 'name'));
	pg_assert_same(array('Colour'), array_column($sections['variant'], 'name'), 'a variant attribute is answered by the products, never required here');
	pg_assert_same(array('Material'), array_column($sections['optional'], 'name'));
}

function test_marketplace_listing_articles_missing_answers()
{
	$definitions = marketplace_listing_articles_test_definitions();

	pg_assert_same(array('Brand', 'Voltage'), mp_articles_missing($definitions, array()));
	pg_assert_same(array('Voltage'), mp_articles_missing($definitions, array('2' => 'Osram', '4' => '  ')), 'blank is not an answer');
	pg_assert_same(array(), mp_articles_missing($definitions, array('2' => 'Osram', '4' => '12')));
}

function test_marketplace_listing_articles_state()
{
	$definitions = marketplace_listing_articles_test_definitions();

	$article = array('last_error' => '', 'remote_category_id' => '', 'attributes_json' => '');

	pg_assert_same('none', mp_articles_state($article, null));

	$article['remote_category_id'] = '1000';

	pg_assert_same('unread', mp_articles_state($article, null), 'attributes not in the cache yet');
	pg_assert_same('missing', mp_articles_state($article, $definitions));
	pg_assert_same('ready', mp_articles_state(array_merge($article, array('attributes_json' => '{"2":"Osram","4":"12"}')), $definitions));
	pg_assert_same('ready', mp_articles_state($article, array()), 'a category that asks for nothing');
	pg_assert_same('error', mp_articles_state(array_merge($article, array('last_error' => 'Refused')), $definitions));
}

function test_marketplace_listing_articles_filters_and_page()
{
	$articles = array(
		array('name' => 'LAMP-A', 'title' => 'Desk lamp', 'state' => 'none'),
		array('name' => 'BULB-H4', 'title' => 'H4 bulb', 'state' => 'missing'),
		array('name' => 'BULB-H7', 'title' => 'H7 bulb', 'state' => 'unread'),
		array('name' => 'CABLE', 'title' => 'Cable', 'state' => 'ready'),
		array('name' => 'FUSE', 'title' => 'Fuse', 'state' => 'error'),
	);

	pg_assert_same(array('all' => 5, 'none' => 1, 'missing' => 2, 'ready' => 1, 'errors' => 1), mp_articles_counts($articles));

	$page = mp_articles_page($articles, 'missing', '', 1, 10);

	pg_assert_same(2, $page['total']);
	pg_assert_same(array('BULB-H4', 'BULB-H7'), array_column($page['rows'], 'name'));

	$page = mp_articles_page($articles, 'all', 'h7', 1, 10);

	pg_assert_same(array('BULB-H7'), array_column($page['rows'], 'name'), 'search ignores case');

	$page = mp_articles_page($articles, "x' OR 1", '', 2, 2);

	pg_assert_same(5, $page['total'], 'an unknown filter holds everything');
	pg_assert_same(array('BULB-H7', 'CABLE'), array_column($page['rows'], 'name'));
}

// The Listings search folds İ/I/ı/i and accents on both sides, as the Shop
// and Remote tabs' SQL LIKE under utf8mb4_unicode_ci does.
function test_marketplace_listing_articles_search_folds_turkish_letters_and_accents()
{
	$articles = array(
		array('name' => 'SCARF-1', 'title' => 'İpek Eşarp', 'state' => 'none'),
		array('name' => 'LIGHT-1', 'title' => 'Işık İp', 'state' => 'none'),
		array('name' => 'GARDEN', 'title' => 'Bahçe hortumu', 'state' => 'none'),
		array('name' => 'İNTER-2', 'title' => 'Kapı zili', 'state' => 'none'),
	);

	$names = function ($search) use ($articles) {
		return array_column(mp_articles_page($articles, 'all', $search, 1, 10)['rows'], 'name');
	};

	pg_assert_same(array('SCARF-1'), $names('ipek'), 'a lower-case i finds a capital İ');
	pg_assert_same(array('LIGHT-1'), $names('ışık'), 'a dotless ı finds a capital I');
	pg_assert_same(array('LIGHT-1'), $names('ISIK'), 'capitals without dots and accents find Işık');
	pg_assert_same(array('GARDEN'), $names('bahce'), 'a plain c finds ç');
	pg_assert_same(array('SCARF-1'), $names('EŞARP'), 'an accented query finds the same row');
	pg_assert_same(array('İNTER-2'), $names('inter'), 'the code is folded too');
}

// The Google Product Category search (product_builder.php is a screen and
// cannot be included here) compares folded text, so 'interkom' finds
// 'İnterkomlar' and 'ışık' finds 'Işık'.
function test_google_taxonomy_search_folds_turkish_letters_and_accents()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/product_builder.php');

	$start = strpos($source, 'function pg_pb_google_taxonomy_search(');

	pg_assert_true($start !== false, 'pg_pb_google_taxonomy_search() is in product_builder.php');

	$next = strpos($source, "\nfunction ", $start + 1);
	$body = ($next === false) ? substr($source, $start) : substr($source, $start, $next - $start);

	pg_assert_false(strpos($body, 'mb_stripos(') !== false, 'mb_stripos() folds neither İ/ı nor accents');
	pg_assert_true(strpos($body, 'fold_keyword_for_matching(') !== false, 'the query and the paths are folded');
	pg_assert_true(fold_keyword_for_matching('Elektronik > Haberleşme > İnterkomlar') !== ''
		&& mb_strpos(fold_keyword_for_matching('Elektronik > Haberleşme > İnterkomlar'), fold_keyword_for_matching('interkom')) !== false,
		'the folded path holds the folded query');
	pg_assert_true(mb_strpos(fold_keyword_for_matching('Işık Zamanlayıcıları'), fold_keyword_for_matching('ışık')) !== false);
}

function test_marketplace_listing_articles_category_words_and_label()
{
	pg_assert_same(array('Oto', 'Ampul'), mp_articles_category_words('  Oto > Ampul '));
	pg_assert_same(array(), mp_articles_category_words(' > '));
	pg_assert_same(6, count(mp_articles_category_words('a b c d e f g h')));

	pg_assert_same(array('Auto > Lighting', 'Bulbs'), mp_articles_category_label('Auto > Lighting > Bulbs'));
	pg_assert_same(array('', 'Bulbs'), mp_articles_category_label('Bulbs'));
}

// The category search matches each word under utf8mb4_unicode_ci, which
// keeps a dotless ı apart from i: "kadin" and "KADIN" found no "Kadın"
// path. Each word now also matches with I, İ, ı and i folded alike, and its
// %, _ and \ stay literal.
function test_marketplace_listing_articles_category_where_folds_turkish_i()
{
	$where = mp_articles_category_where(array('kadin', '50%_x'), 'utf8mb4', 'addslashes');

	pg_assert_true(strpos($where, "REPLACE(REPLACE(CONVERT(path USING utf8mb4), 'İ', 'i'), 'ı', 'i') LIKE '%kadin%'") !== false,
		'a word with an i letter is matched against the folded path');
	pg_assert_true(strpos($where, "path LIKE '%50\\\\%\\\\_x%'") !== false, '% and _ are literal');
	pg_assert_true(substr_count($where, ' AND ') >= 1 && strpos($where, ' AND ') === 0, 'every word must be found');

	$capital = mp_articles_category_where(array('KADIN'), 'utf8mb4', 'addslashes');

	pg_assert_true(strpos($capital, "LIKE '%kadin%'") !== false, 'a capital I folds to i');

	pg_assert_same('', mp_articles_category_where(array(), 'utf8mb4', 'addslashes'), 'no word, no condition');
}

// "List on the marketplace" on many ticked cards: each refusal names its
// article, so the operator can tell which card to fix.
function test_marketplace_listing_articles_refusal_names_the_article()
{
	$articles = array(
		array('id' => 7, 'name' => 'BULB-H4', 'title' => 'H4 bulb'),
		array('id' => 9, 'name' => 'FUSE', 'title' => ''),
	);

	$refused = array(7 => 'Brand is missing.', 9 => 'Brand is missing.');

	pg_assert_same('H4 bulb: Brand is missing. FUSE: Brand is missing.', mp_articles_refusal_text($refused, $articles));
	pg_assert_same('Brand is missing.', mp_articles_refusal_text(array(7 => 'Brand is missing.'), $articles), 'one article needs no name');
	pg_assert_same('', mp_articles_refusal_text(array(), $articles));
}

/* -------------------------------- when a category's attributes were read */

function marketplace_listing_articles_test_attribute_rows()
{
	return array(
		array('category_id' => '10', 'attribute_id' => '2', 'name' => 'Brand', 'mandatory' => '1', 'is_variant' => '0', 'values_json' => '[]'),
		array('category_id' => '10', 'attribute_id' => '1', 'name' => 'Material', 'mandatory' => '0', 'is_variant' => '0', 'values_json' => '["Cotton"]'),
	);
}

function test_marketplace_listing_articles_category_read_with_attributes()
{
	$definitions = mp_articles_definitions_group(marketplace_listing_articles_test_attribute_rows(), array('10'));

	pg_assert_same(1, count($definitions));
	pg_assert_true(isset($definitions['10']), 'keyed by the category id as the article holds it');
	pg_assert_same(array('Brand', 'Material'), array_column($definitions['10'], 'name'));
	pg_assert_same(array('Cotton'), $definitions['10'][1]['values'], 'values are decoded');

	$article = array('last_error' => '', 'remote_category_id' => '10', 'attributes_json' => '');

	pg_assert_same('missing', mp_articles_state($article, $definitions['10']));
}

function test_marketplace_listing_articles_category_read_with_none_leaves_both_states()
{
	$definitions = mp_articles_definitions_group(array(), array('20'));

	pg_assert_true(isset($definitions['20']) && ($definitions['20'] === array()), 'read with nothing asked is an empty list, not absent');

	$article = array('last_error' => '', 'remote_category_id' => '20', 'attributes_json' => '');

	$state = mp_articles_state($article, $definitions['20']);

	pg_assert_same('ready', $state, 'not "Attributes not read yet"');
	pg_assert_true(!in_array($state, mp_articles_filter_states('missing'), true), 'not under "Answers needed"');
	pg_assert_same(array(), mp_articles_missing($definitions['20'], array()));
}

function test_marketplace_listing_articles_category_never_read_stays_unread()
{
	$definitions = mp_articles_definitions_group(array(), array());

	pg_assert_same(array(), $definitions);

	$article = array('last_error' => '', 'remote_category_id' => '30', 'attributes_json' => '');

	$state = mp_articles_state($article, isset($definitions['30']) ? $definitions['30'] : null);

	pg_assert_same('unread', $state);
	pg_assert_true(in_array($state, mp_articles_filter_states('missing'), true), 'under "Answers needed"');
}

function test_marketplace_listing_articles_attribute_cache_answers_once_read()
{
	pg_assert_same(false, mp_category_attributes_cached(array(), 0), 'never read: the marketplace is asked');
	pg_assert_same(true, mp_category_attributes_cached(array(), 1766000000), 'read with none: not asked again');
	pg_assert_same(true, mp_category_attributes_cached(marketplace_listing_articles_test_attribute_rows(), 0), 'rows cached before the column existed still answer');
}

function test_marketplace_listing_articles_read_time_reset_rule()
{
	$reader = pg_test_function_source('mp_category_attributes');

	pg_assert_contains('mp_category_attributes_mark_read($key, $category_id, $now);', $reader, 'a successful read, forced or not, writes the time');
	pg_assert_true(strpos($reader, 'mp_category_attributes_mark_read') > strpos($reader, "if (!\$result['ok'])"), 'a failed read writes no time');

	$mark = pg_test_function_source('mp_category_attributes_mark_read');

	pg_assert_contains('attributes_read_timestamp', $mark);
	pg_assert_contains("pg_schema_has('marketplace_categories', 'attributes_read_timestamp')", $mark, 'nothing is written before the upgrade adds the column');

	$refresh = pg_test_function_source('mp_categories_refresh');

	pg_assert_true(strpos($refresh, 'attributes_read_timestamp') === false, 'a tree refresh keeps the time, as it keeps the cached attributes');

	pg_assert_true(strpos(pg_test_function_source('mp_articles_set_category'), 'attributes_read_timestamp') === false, 'an article moved to another category resets nothing: the time belongs to the category');
}

function marketplace_listing_articles_test_step()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	if (!preg_match('/^function upgrade_2026_11_0_mp_category_attributes_read\(\) \{\n(.*?)\n\}\n/ms', $source, $match)) {
		return '';
	}

	return $match[1];
}

function test_marketplace_listing_articles_schema_step_is_called_once_under_its_label()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_same(1, substr_count($source, "\tupgrade_2026_11_0_mp_category_attributes_read(); // 11.0.337\n"), 'called once from upgrade_to_2026_11_0()');
	pg_assert_same(1, substr_count($source, '// 11.0.337'), 'the label is its own');
}

function test_marketplace_listing_articles_schema_step_adds_the_read_time_column()
{
	$step = marketplace_listing_articles_test_step();

	pg_assert_true($step !== '', 'the step function is found');
	pg_assert_contains("install_add_column('marketplace_categories', 'attributes_read_timestamp', \"INT UNSIGNED NOT NULL DEFAULT 0\");", $step, 'the table\'s time columns are INT UNSIGNED, 0 is never read');
	pg_assert_contains('install_note(', $step);
	pg_assert_true(stripos($step, 'ALTER TABLE') === false, 'only the idempotent helper');
	pg_assert_true(stripos($step, 'DELETE') === false && stripos($step, 'UPDATE ') === false, 'running sites start empty and lose nothing');
}
