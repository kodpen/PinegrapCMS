<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for site search tuning (includes/fn/site_search_tuning.php): the
 * synonym and promoted-result boxes read and written back, the searches a
 * query is expanded to, the promoted results of a query, and how both change
 * the widget's results (pg_search_tuning_apply(), with stub searches).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_search_synonyms_parse_reads_one_group_per_line()
{
	$groups = pg_search_synonyms_parse("Kargo, Teslimat , gönderi\r\n\nkahve\nİade,iade, return\n , ,");
	pg_assert_same(array(array('kargo', 'teslimat', 'gönderi'), array('iade', 'return')), $groups,
		'folded, each word once, a line of one word is no group');
	pg_assert_same(array(), pg_search_synonyms_parse(array('x')), 'a posted array is nothing');
	pg_assert_same("kargo, teslimat, gönderi\niade, return", pg_search_synonyms_format($groups));
	pg_assert_same($groups, pg_search_synonyms_parse(pg_search_synonyms_format($groups)), 'the box reads back the same');

	$many = pg_search_synonyms_parse(str_repeat("a, b\n", 300));
	pg_assert_same(PG_SEARCH_SYNONYM_GROUPS_MAX, count($many));
	$wide = pg_search_synonyms_parse(implode(',', range(1, 50)));
	pg_assert_same(PG_SEARCH_SYNONYM_WORDS_MAX, count($wide[0]));
}

function test_search_expand_whole_query_and_single_words()
{
	$groups = array(array('kargo', 'teslimat', 'gönderi'), array('ücret', 'fiyat'));

	pg_assert_same(array('kargo', 'teslimat', 'gönderi'), pg_search_expand('Kargo', $groups));
	pg_assert_same(array('kahve'), pg_search_expand('kahve', $groups), 'no group, only the typed search');
	pg_assert_same(array(), pg_search_expand('  ', $groups));
	pg_assert_same(array('kargo ücret', 'teslimat ücret', 'gönderi ücret', 'kargo fiyat'),
		pg_search_expand('kargo ücret', $groups), 'a word is replaced, at most four searches');
	pg_assert_same(array('kargo', 'teslimat'), pg_search_expand('kargo', $groups, 2));
	pg_assert_same(array('kargo'), pg_search_expand('kargo', 'not a list'));

	// A phrase in a group matches the whole query.
	pg_assert_same(array('iade süresi', 'cayma hakkı'), pg_search_expand('İade  süresi', array(array('iade süresi', 'cayma hakkı'))));

	// A capital I is lowered by the page's language.
	$light = array(array('ışık', 'lamba'));
	pg_assert_same(array('ışık', 'lamba'), pg_search_expand('IŞIK', $light, PG_SEARCH_EXPAND_MAX, 'tr'), 'IŞIK is ışık on a Turkish page');
	pg_assert_same(array('işik'), pg_search_expand('IŞIK', $light), 'without a language I is i');
}

function test_search_promoted_parse_keeps_paths_on_this_site()
{
	$entries = pg_search_promoted_parse(
		"İade, return => /iade-kosullari | İade Koşulları\n"
		. "kahve => urunler/kahve?renk=1\n"
		. "x => https://example.com/\n"
		. "y => //example.com\n"
		. "z => ../config\n"
		. "w => a\\b\n"
		. "v => javascript:alert(1)\n"
		. "no arrow here\n"
		. " => sayfa\n"
		. "u => \n");

	pg_assert_same(2, count($entries), 'only the two paths on this site');
	pg_assert_same(array('terms' => array('iade', 'return'), 'url' => 'iade-kosullari', 'title' => 'İade Koşulları'), $entries[0]);
	pg_assert_same(array('terms' => array('kahve'), 'url' => 'urunler/kahve?renk=1', 'title' => ''), $entries[1]);

	pg_assert_same("iade, return => iade-kosullari | İade Koşulları\nkahve => urunler/kahve?renk=1", pg_search_promoted_format($entries));
	pg_assert_same($entries, pg_search_promoted_parse(pg_search_promoted_format($entries)), 'the box reads back the same');
}

function test_search_promoted_rejected_names_the_lines_left_out()
{
	$text = "iade => iade\n"
		. "  \n"
		. " bozuk satır \n"
		. "dış => https://evil.example.com/x | Dış\n"
		. "şğü => <b>x</b> | <i>y</i>\n"
		. "kahve => urunler/kahve";

	pg_assert_same(array('bozuk satır', 'dış => https://evil.example.com/x | Dış', 'şğü => <b>x</b> | <i>y</i>'), pg_search_promoted_rejected($text));
	pg_assert_same(array('iade', 'urunler/kahve'), array_column(pg_search_promoted_parse($text), 'url'), 'markup is no address');
	pg_assert_same(array(), pg_search_promoted_rejected(''));
	pg_assert_same(array(), pg_search_promoted_rejected(null));
}

function test_search_promoted_for_matches_a_whole_term()
{
	$entries = array(
		array('terms' => array('iade', 'return'), 'url' => 'iade', 'title' => ''),
		array('terms' => array('iade'), 'url' => 'iade', 'title' => 'again'),
		array('terms' => array('iade'), 'url' => 'sss', 'title' => ''),
	);

	pg_assert_same(array('iade', 'sss'), array_column(pg_search_promoted_for(' İADE ', $entries), 'url'), 'each address once, in order');
	pg_assert_same(array(), pg_search_promoted_for('iade kosullari', $entries), 'a longer search is no match');
	pg_assert_same(array(), pg_search_promoted_for('', $entries));

	$light = array(array('terms' => array('ışık'), 'url' => 'lamba', 'title' => ''));
	pg_assert_same(array('lamba'), array_column(pg_search_promoted_for('IŞIK', $light, 'tr'), 'url'), 'IŞIK on a Turkish page meets the ışık line');
	pg_assert_same(array(), pg_search_promoted_for('IŞIK', $light, 'en'), 'elsewhere IŞIK is işik');
}

function site_search_tuning_test_row($url)
{
	return array('title' => $url, 'url' => $url);
}

function test_search_tuning_apply_adds_synonym_results_and_pins_promoted()
{
	$found = array(
		'featured' => array(),
		'catalog'  => array(site_search_tuning_test_row('/p/1')),
		'pages'    => array(site_search_tuning_test_row('/kargo'), site_search_tuning_test_row('/iade')),
		'limited'  => false,
	);
	$asked = array();
	$collect = function ($q) use (&$asked) {
		$asked[] = $q;
		return array(
			'featured' => array(),
			'catalog'  => array(),
			'pages'    => array(site_search_tuning_test_row('/kargo'), site_search_tuning_test_row('/' . $q)),
			'limited'  => ($q === 'gönderi'),
		);
	};
	$row = function ($entry) {
		return ($entry['url'] === 'gizli') ? null : array('title' => 'R', 'url' => '/' . $entry['url'], 'promoted' => true);
	};

	$out = pg_search_tuning_apply('Kargo', $found, $collect,
		array(array('kargo', 'teslimat', 'gönderi')),
		array(array('terms' => array('kargo'), 'url' => 'iade'), array('terms' => array('kargo'), 'url' => 'gizli')),
		$row);

	pg_assert_same(array('teslimat', 'gönderi'), $asked, 'each other word searched once');
	pg_assert_same(array('/iade'), array_column($out['featured'], 'url'), 'the promoted address first; one the visitor may not see is left out');
	pg_assert_same(array('/kargo', '/teslimat', '/gönderi'), array_column($out['pages'], 'url'), 'synonym results after the typed ones, each once, the pinned one moved up');
	pg_assert_same(array('/p/1'), array_column($out['catalog'], 'url'));
	pg_assert_true($out['limited'], 'a cut synonym search says so');

	$asked = array();
	$same = pg_search_tuning_apply('kahve', $found, $collect, array(), array(), $row);
	pg_assert_same($found, $same, 'nothing set, nothing changed');
	pg_assert_same(array(), $asked);
}

function test_search_tuning_is_applied_and_edited()
{
	$widgets = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_contains("return pg_search_tuning_apply(\$query, \$found, function (\$alt) use (\$cfg, \$advanced) {", $widgets);
	pg_assert_contains('function _pg_sw_search_collect_one($query, $cfg, $advanced = null)', $widgets);

	$card = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/features.php');
	pg_assert_contains('name="search_tuning_card"', $card);
	pg_assert_contains('h($search_synonyms_text)', $card);
	pg_assert_contains('h($search_promoted_text)', $card);

	$save = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/features.save.php');
	pg_assert_contains("array_key_exists('search_tuning_card', \$_POST)", $save, 'a screen without the card keeps the rows');
}

function test_search_promoted_add_line_starts_a_line_for_the_term()
{
	pg_assert_same('kargo süresi => ', pg_search_promoted_add_line('', ' Kargo  Süresi '));
	pg_assert_same("iade => iade\nkargo => ", pg_search_promoted_add_line("iade => iade\n", 'kargo'));
	pg_assert_same('iade => iade', pg_search_promoted_add_line('iade => iade', 'İADE'), 'a term already promoted adds nothing');
	pg_assert_same('x => y', pg_search_promoted_add_line('x => y', '  '));
	pg_assert_same('a b => ', pg_search_promoted_add_line('', 'a,b'), 'a comma would split the term');
	pg_assert_contains('pg_search_promoted_add_line($search_promoted_text, $_GET[\'search_promote\'])',
		(string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/features.php'));
}

function test_search_result_address_drops_the_back_link()
{
	pg_assert_same('/urun/kalem', pg_search_result_address('/urun/kalem?previous_url_id=3'));
	pg_assert_same('/urun/kalem?renk=mavi', pg_search_result_address('/urun/kalem?previous_url_id=3&renk=mavi'));
	pg_assert_same('/urun/kalem?renk=mavi', pg_search_result_address('/urun/kalem?renk=mavi&previous_url_id=12#a'));
	pg_assert_same('/kargo', pg_search_result_address('/kargo?highlight=kargo%20s%C3%BCresi#teslimat'), 'a page result pointed at its section is the page');
	pg_assert_same('/sayfa?r=AB12', pg_search_result_address('/sayfa?r=AB12'));
	pg_assert_same('/sayfa', pg_search_result_address('/sayfa'));
}

function test_search_tuning_apply_pins_a_promoted_product_once()
{
	// A catalog row carries the back link (?previous_url_id=); the promoted
	// line names the product's bare address.
	$found = array(
		'featured' => array(),
		'catalog'  => array(site_search_tuning_test_row('/urun/kalem?previous_url_id=3'), site_search_tuning_test_row('/urun/silgi?previous_url_id=3')),
		'pages'    => array(),
		'limited'  => false,
	);
	$collect = function ($q) {
		return array('featured' => array(), 'catalog' => array(site_search_tuning_test_row('/urun/kalem?previous_url_id=3')), 'pages' => array());
	};
	$row = function ($entry) {
		return array('title' => 'R', 'url' => '/' . $entry['url'], 'promoted' => true);
	};
	$out = pg_search_tuning_apply('kalem', $found, $collect, array(array('kalem', 'dolma kalem')),
		array(array('terms' => array('kalem'), 'url' => 'urun/kalem')), $row);
	pg_assert_same(array('/urun/kalem'), array_column($out['featured'], 'url'), 'the pinned product first');
	pg_assert_same(array('/urun/silgi?previous_url_id=3'), array_column($out['catalog'], 'url'), 'its catalog row leaves the list');
}

function test_search_tuning_apply_lists_a_page_pointed_at_two_sections_once()
{
	// The typed word and its synonym point the same page at different
	// sections (?highlight=…#section); the page is one result.
	$found = array('featured' => array(), 'catalog' => array(),
		'pages' => array(site_search_tuning_test_row('/kargo?highlight=kargo#ucret')), 'limited' => false);
	$collect = function ($q) {
		return array('featured' => array(), 'catalog' => array(),
			'pages' => array(site_search_tuning_test_row('/kargo?highlight=' . rawurlencode($q) . '#sure'), site_search_tuning_test_row('/iade')));
	};
	$out = pg_search_tuning_apply('kargo', $found, $collect, array(array('kargo', 'teslimat')), array(), function ($e) { return null; });
	pg_assert_same(array('/kargo?highlight=kargo#ucret', '/iade'), array_column($out['pages'], 'url'));

	$pin = pg_search_tuning_apply('kargo', $found, $collect, array(), array(array('terms' => array('kargo'), 'url' => 'kargo')),
		function ($e) { return array('title' => 'R', 'url' => '/' . $e['url']); });
	pg_assert_same(array('/kargo'), array_column($pin['featured'], 'url'), 'the pinned page');
	pg_assert_same(array(), $pin['pages'], 'its section row leaves the list');
}

function test_search_promoted_file_names_read_an_address_as_the_site_opens_it()
{
	pg_assert_same(array('guide.pdf'), pg_search_promoted_file_names('guide.pdf?v=2#page=4'));
	pg_assert_same(array('my%20guide.pdf', 'my guide.pdf'), pg_search_promoted_file_names('my%20guide.pdf'), 'as the link writes it and as it was typed');
	pg_assert_same(array('docs/guide.pdf'), pg_search_promoted_file_names('docs/guide.pdf'), 'a folder is part of the name');
	pg_assert_same(array('Files/Guide.pdf', 'Guide.pdf'), pg_search_promoted_file_names('Files/Guide.pdf'), 'the old address form');
	pg_assert_same(array('en/files/guide.pdf', 'files/guide.pdf', 'guide.pdf'), pg_search_promoted_file_names('en/files/guide.pdf', array('en')));
	pg_assert_same(array('en/guide.pdf'), pg_search_promoted_file_names('en/guide.pdf'), 'no language of the site');
	pg_assert_same(array(), pg_search_promoted_file_names('?q=1'), 'the home page');
	pg_assert_same(array('%FF.pdf'), pg_search_promoted_file_names('%FF.pdf'), 'no text');
}

/**
 * The addresses among these that make a promoted row for a person, in the
 * world of folder_hidden_test_run(): file f<n>.txt lies in folder n.
 *
 * @param int      $person
 * @param string[] $addresses
 * @param string   $before PHP run before the question
 * @return array|null
 */
function site_search_tuning_test_promoted($person, $addresses, $before = '')
{
	require_once(__DIR__ . '/folder_hidden_test.php');

	$functions = '';

	foreach (array('pg_search_promoted_row', 'pg_search_promoted_file_names', 'pg_search_promoted_file_refused', 'pg_lang_prefix_pairs', 'encode_url_path') as $name) {
		$functions .= function_exists($name) ? pg_test_function_source($name) . "\n" : '';
	}

	$run = folder_hidden_test_run($person, '
		$run("CREATE TABLE page (page_id INTEGER, page_name TEXT, page_title TEXT, page_meta_description TEXT, page_folder INTEGER, page_search INTEGER)");
		$run("CREATE TABLE recycle_bin (id INTEGER, item_type TEXT, item_id INTEGER, original_parent_id INTEGER)");
		$run("DROP TABLE files");
		$run("CREATE TABLE files (id INTEGER, name TEXT COLLATE NOCASE, folder INTEGER, attachment INTEGER, erp_doc_type TEXT)");
		$run("INSERT INTO page VALUES (1, \'about\', \'About us\', \'\', 4, 1), (2, \'closed\', \'Closed\', \'\', 12, 1)");
		$folder(61, 1, "private");
		$folder(62, 1, "registration");
		$folder(70, 0, "private");
		$run("ALTER TABLE folder ADD COLUMN folder_archived INTEGER DEFAULT 0");
		$run("UPDATE config SET recycle_folder_id = 70");
		$run("INSERT INTO recycle_bin VALUES (1, \'file\', 991, 4), (2, \'file\', 992, 12)");
		foreach (array(4, 12, 61, 62) as $id) {
			$run("INSERT INTO files (id, name, folder, attachment) VALUES (" . (900 + $id) . ", \'f$id.txt\', $id, 0)");
		}
		$run("INSERT INTO files (id, name, folder, attachment) VALUES (990, \'my plan.txt\', 12, 0), (991, \'old4.txt\', 70, 0), (992, \'old12.txt\', 70, 0)");
		define("TRANSLATION_PREFIXES", "en=en");
		function pg_page_view_access($id, $folder) { return $folder == 4; }
		' . $before . '
		' . $functions . '
		// No file here came with a record.
		file_put_contents($box . "/includes/record_files.php", "<?php function pg_record_file_own_access() { return false; }");
		require_once($box . "/includes/fn/file_open.php");
		$rows = array();
		$queries = 0;
		foreach (' . var_export($addresses, true) . ' as $address) {
			$row = pg_search_promoted_row(array("url" => $address, "title" => ""));
			if ($row) { $rows[] = $row["name"] . "|" . $row["title"]; }
		}
		unlink($box . "/includes/record_files.php");
		echo json_encode(array("hidden" => array(), "rows" => $rows));
		exit;');

	return $run ? $run['rows'] : null;
}

function test_search_promoted_file_is_a_row_for_who_may_open_it()
{
	$files = array('f4.txt', 'F12.TXT', 'f12.txt?v=2', 'files/f12.txt', 'en/f12.txt', 'my%20plan.txt', 'f61.txt', 'f62.txt', 'old4.txt', 'old12.txt');
	$in = site_search_tuning_test_promoted(6, $files);

	if ($in === null) {
		return;
	}

	$names = function ($rows) {
		return array_map(function ($row) { return explode('|', $row)[0]; }, $rows);
	};

	pg_assert_same(array('f4.txt', 'F12.TXT', 'f12.txt', 'files/f12.txt', 'en/f12.txt', 'my%20plan.txt', 'f61.txt', 'f62.txt', 'old4.txt', 'old12.txt'), $names($in), 'let through');
	pg_assert_same(array('f4.txt', 'f61.txt', 'f62.txt', 'old4.txt'), $names(site_search_tuning_test_promoted(1, $files)), 'refused by the place it lies in');

	$outsider = '$run("DELETE FROM aclfolder WHERE aclfolder_user = 9"); $run("INSERT INTO ws_profiles VALUES (9, 1)");';
	pg_assert_same(array('f4.txt', 'f62.txt'), $names(site_search_tuning_test_promoted(9, $files, $outsider)), 'refused by the folder\'s own access');
}

function test_search_promoted_page_and_other_addresses_stay()
{
	$rows = site_search_tuning_test_promoted(1, array('about', 'closed', 'shop/mug', 'nothing.txt'));

	if ($rows === null) {
		return;
	}

	pg_assert_same(array('about|About us', 'shop/mug|/shop/mug', 'nothing.txt|/nothing.txt'), $rows);
}
