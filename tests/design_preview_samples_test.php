<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the samples a template's preview draws
 * (includes/fn/design_preview_samples.php): a row for each sample product or
 * record, the sign-in pages in the tour, Add to Cart, and the sign-in
 * layouts against the editor's own (_buildStarterTree()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _design_preview_samples_tpl()
{
	$form = array('key' => 'ride_new', 'folder' => 'private', 'tree' => array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'input', '_attrs' => array(array('name' => 'name', 'value' => 'ride_date'), array('name' => 'type', 'value' => 'date'))), 'children' => array()),
		array('type' => 'semantic', 'props' => array('tag' => 'input', '_attrs' => array(array('name' => 'name', 'value' => 'title'))), 'children' => array()),
		array('type' => 'semantic', 'props' => array('tag' => 'input', '_attrs' => array(array('name' => 'name', 'value' => 'pace'))), 'children' => array()),
	)), 'form' => array('sample_records' => array(
		array('title' => 'Past ride', 'ride_date' => '2001-05-06', 'pace' => 'Social'),
		array('title' => 'Late ride', 'ride_date' => '2091-05-07', 'pace' => array('Fast', 'Steady')),
		array('title' => 'Early ride', 'ride_date' => '2090-05-06'),
	)));
	return array(
		'id' => 'pinegrap-test',
		'pages' => array($form, array('key' => 'ride', 'folder' => 'public', 'tree' => array())),
		'widgets' => array(),
		'catalog' => array('groups' => array('bikes' => array('title' => 'Bikes', 'products' => array(
			array('sku' => 'A', 'title' => 'Road', 'description' => 'One', 'price' => array('USD' => 1450), 'featured' => true),
			array('sku' => 'B', 'title' => 'Gravel', 'description' => 'Two', 'price' => array('USD' => 90)),
		)))),
	);
}

function _design_preview_samples_titles($context, $token)
{
	return array_map(function ($row) use ($token) { return $row ? $row['values'][$token] : null; }, $context['rows']);
}

function test_design_preview_samples_products()
{
	$tpl = _design_preview_samples_tpl();
	$list = function ($config) use ($tpl) {
		return _pg_tpl_preview_context($tpl, array('config' => $config + array('regionType' => 'catalog_listing', 'product_group_id' => '{{product_group:bikes}}')));
	};
	$all = $list(array());
	pg_assert_same(array('Road', 'Gravel'), _design_preview_samples_titles($all, '__short_description'), 'a row a product, no third row');
	pg_assert_same(array(true, false), array($all['rows'][0]['flags']['catalog_item_is_featured'], $all['rows'][1]['flags']['catalog_item_is_featured']), 'its own flags');
	pg_assert_same(array('Gravel', 'Road'), _design_preview_samples_titles($list(array('order_by_field' => 'price', 'order_by_direction' => 'ASC')), '__short_description'), 'cheapest first');
	pg_assert_same(array('Road'), _design_preview_samples_titles($list(array('max_results' => 1)), '__short_description'), 'the list\'s own limit');
	pg_assert_same(array(null), $list(array('product_group_id' => '{{product_group:none}}'))['rows'], 'no samples: the card once');
}

function test_design_preview_samples_records()
{
	$tpl = _design_preview_samples_tpl();
	$config = array('regionType' => 'form_list_view', 'custom_form_page_id' => '{{tab:ride_new}}', 'order_by_field' => 'ride_date', 'order_by_direction' => 'ASC');
	$from_today = array('field' => 'ride_date', 'operator' => 'is greater than or equal to', 'value' => '', 'dynamic_value' => 'current date');
	$titles = function ($filters) use ($tpl, $config) {
		return _design_preview_samples_titles(_pg_tpl_preview_context($tpl, array('config' => $config + array('filters' => $filters))), 'title');
	};
	pg_assert_same(array('Past ride', 'Early ride', 'Late ride'), $titles(array()), 'by date');
	pg_assert_same(array('Early ride', 'Late ride'), $titles(array($from_today)), 'from today on');
	pg_assert_same(array('Late ride'), $titles(array(array('field' => 'pace', 'operator' => 'is equal to', 'value' => 'Steady'))), 'one of several answers');
	pg_assert_same(3, count($titles(array(array('field' => 'pace', 'operator' => 'is equal to', 'value' => '', 'dynamic_value' => 'url parameter')))), 'an address value nobody gave');
	pg_assert_same(3, count($titles(array(array('field' => 'number_of_views', 'operator' => 'is greater than', 'value' => '0')))), 'a count no sample carries');
	pg_assert_same(array(null), _pg_tpl_preview_context($tpl, array('config' => array('regionType' => 'google_reviews')))['rows'], 'a kind without samples');
}

function test_design_preview_samples_fill_a_card()
{
	$tpl = _design_preview_samples_tpl();
	$node = function ($props) { return array('type' => 'semantic', 'props' => $props + array('tag' => 'span'), 'children' => array()); };
	$tpl['widgets']['list'] = array('page' => 'rides', 'config' => array('regionType' => 'form_list_view', 'custom_form_page_id' => '{{tab:ride_new}}', 'detail_page_id' => '{{tab:ride}}',
		'order_by_field' => 'ride_date', 'order_by_direction' => 'DESC', 'max_results' => 2), 'tree' => array('type' => 'root', 'children' => array(array('type' => 'loop_area', 'props' => array(), 'children' => array(
			$node(array('text' => 'Written', '_bindings' => array('text' => 'title', 'href' => 'form_item_view'))),
			$node(array('text' => '01', '_bindings' => array('text' => 'ride_date'), '_bindFormats' => array('text' => 'Y'))),
			$node(array('text' => 'Pace', '_bindings' => array('text' => 'pace', 'show_if' => 'pace'))),
			$node(array('text' => 'Kept', '_bindings' => array('text' => 'submitter_name'), '_attrs' => array(array('name' => 'title', 'value' => '^^title^^')))),
		)))));
	$out = _pg_tpl_preview_tree(array('type' => 'shared_ref', 'props' => array('templateWidget' => 'list')), $tpl);
	$texts = array_map(function ($n) { return $n['props']['text']; }, $out['children']);
	pg_assert_same(array('Late ride', '2091', 'Fast, Steady', 'Kept', 'Early ride', '2090', 'Kept'), $texts, 'each row its own values, a part without its value left out');
	pg_assert_same('{{page:ride}}', $out['children'][0]['props']['href'], 'the link names the record\'s page');
	pg_assert_same('Late ride', $out['children'][3]['props']['_attrs'][0]['value'], 'a name in an attribute');
	pg_assert_false(strpos(json_encode($out), '_bindings') !== false, 'no binding left');

	$link = _pg_tpl_preview_bind($node(array('href' => '{{page:ride}}?day=1#top')), $tpl, null);
	pg_assert_same('{{page:ride}}#top', $link['props']['href'], 'a page\'s preview address takes no values');
}

function test_design_preview_samples_every_shipped_list()
{
	$once = array();
	foreach (array('pinegrap-bikeshop', 'pinegrap-news', 'pinegrap-clinic', 'pinegrap-market') as $id) {
		$tpl = pg_design_template($id);
		foreach ($tpl['widgets'] as $key => $w) {
			if (!is_array($w['tree']) || !in_array(pg_sw_widget_kind($w['config']), array('catalog_listing', 'form_list_view'), true)) continue;
			$rows = _pg_tpl_preview_context($tpl, $w)['rows'];
			if ($rows[0] === null) continue;
			$seen = array();
			foreach ($rows as $row) {
				unset($row['values']['__loop_index'], $row['values']['submitted_date_and_time'], $row['values']['last_modified_date_and_time'], $row['values']['newest_activity_date_and_time']);
				$seen[] = json_encode($row['values']);
			}
			if (count(array_unique($seen)) !== count($seen)) $once[] = $id . '/' . $key;
		}
	}
	pg_assert_same(array(), $once, 'no list shows one sample twice');
}

function test_design_preview_samples_visitor_pages()
{
	$tpl = pg_design_template('pinegrap-bikeshop');
	pg_assert_same(array('login', 'register', 'forgot_password'), array_keys(pg_design_template_visitor_pages($tpl)), 'the pages a visitor meets');
	pg_assert_same('', pg_design_template_cart_page($tpl), 'its cart has no layout of its own');

	$home = pg_design_template_preview_html('pinegrap-bikeshop', 'home', '', '', '?p={page}');
	pg_assert_contains('href="?p=login"', $home, 'Sign In opens its page');
	pg_assert_contains('href="?p=register"', $home, 'Register opens its page');
	$login = pg_design_template_preview_html('pinegrap-bikeshop', 'login', '', '', '?p={page}');
	foreach (array('name="email"', 'name="password"', 'href="?p=register"', 'href="?p=forgot_password"') as $part) pg_assert_contains($part, $login);
	pg_assert_false(strpos($login, 'autofocus') !== false, 'the page takes no focus from the tour');
	$register = pg_design_template_preview_html('pinegrap-bikeshop', 'register', '', '', '?p={page}');
	pg_assert_contains('href="?p=login"', $register);
	pg_assert_false(strpos($register, h(lang('Continue as a Guest'))) !== false, 'no guest button');

	$tour = pg_design_tour_html(array('where' => 'panel', 'template' => 'pinegrap-bikeshop'));
	pg_assert_contains('<optgroup label="' . h(lang('Account')) . '"><option value="login">', $tour, 'the tour lists them');
	pg_assert_contains('name="pg-design-tour" title="', $tour, 'the frame\'s page knows it is in the tour');
	pg_assert_contains('sandbox="allow-scripts"', $tour, 'the frame keeps its sandbox');
	pg_assert_contains('if(keys.indexOf(e.data.pgDesignPreviewOpen)>=0)open(', $tour, 'the tour opens only a page of its list');
	pg_assert_contains('pgDesignPreviewOpen', $home, 'a link asks the tour for its page');
}

function test_design_preview_samples_add_to_cart_answers()
{
	$tpl = _design_preview_samples_tpl();
	$button = array('type' => 'component', 'props' => array('componentType' => 'btn', 'btnElement' => 'button', 'text' => 'Add', '_bindings' => array('action' => 'catalog_add_to_cart')), 'children' => array());
	$marks = function ($tpl) use ($button) {
		return _pg_tpl_preview_bind($button, $tpl, null)['props']['_attrs'];
	};
	pg_assert_same(array(array('name' => 'data-pg-preview-cart', 'value' => '')), $marks($tpl), 'no cart to open');
	$tpl['pages'][] = array('key' => 'cart', 'folder' => 'public', 'title' => 'Cart', 'tree' => array('type' => 'root', 'children' => array(array('type' => 'shared_ref', 'props' => array('templateWidget' => 'cart')))));
	$tpl['widgets']['cart'] = array('page' => 'cart', 'config' => array('regionType' => 'shopping_cart'), 'tree' => 'starter');
	pg_assert_same('', $marks($tpl)[0]['value'], 'a cart the editor lays out');
	$tpl['widgets']['cart']['tree'] = array('type' => 'root', 'children' => array());
	pg_assert_same('{{page:cart}}', $marks($tpl)[0]['value'], 'the template\'s own cart page');
	pg_assert_same(array('cart' => 'Cart'), pg_design_template_visitor_pages($tpl), 'which the tour then lists');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_preview_forms.php');
	$foot = _pg_tpl_preview_foot('<button data-pg-preview-cart="">');
	pg_assert_contains(h(lang('This is a preview of the template: it takes no order.')), $foot);
	pg_assert_contains('role="status"', $foot);
	$plain = _pg_tpl_preview_foot('<p></p>');
	pg_assert_contains('preventDefault', $plain, 'nothing is submitted');
	pg_assert_false(strpos($plain, 'pg-preview-note') !== false, 'no line where nothing is sold or sent');
}

// The editor's case of each sign-in kind run in Node, against its PHP twin.
function test_design_preview_samples_starter_twins()
{
	$node = trim((string) shell_exec('command -v node 2>/dev/null'));
	if ($node === '') return;
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($source, 'function _buildStarterTree(');
	// Ids are made up on each side, and an attribute list is a set.
	$plain = function ($n) use (&$plain) {
		$props = (array) $n['props'];
		if (isset($props['id'])) $props['id'] = 'id';
		$attrs = array();
		foreach (isset($props['_attrs']) ? $props['_attrs'] : array() as $a) $attrs[$a['name']] = ($a['name'] === 'for') ? 'id' : $a['value'];
		ksort($attrs);
		$props['_attrs'] = $attrs;
		if (isset($props['text'])) $props['text'] = lang($props['text']);
		if (isset($props['customName'])) $props['customName'] = lang($props['customName']);
		if (isset($props['cssClass'])) $props['cssClass'] = trim($props['cssClass']);
		ksort($props);
		return array($n['type'], $props, array_map($plain, $n['children']));
	};
	foreach (array('login_form', 'registration', 'forgot_password') as $kind) {
		$at = strpos($source, "case '" . $kind . "': {", $from);
		$case = substr($source, $at, strpos($source, "\n            }\n", $at) - $at + 15);
		$file = tempnam(sys_get_temp_dir(), 'pgst');
		file_put_contents($file, 'function createNode(t,p,c){return{type:t,props:p,children:c||[]};}function _sdT(s){return s;}'
			. 'function f(k){switch(k){' . $case . '}}process.stdout.write(JSON.stringify(f(' . json_encode($kind) . ')));');
		$tree = json_decode((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file)), true);
		unlink($file);
		pg_assert_true(is_array($tree), $kind . ': the editor\'s layout is read');
		if (is_array($tree)) pg_assert_same($plain($tree), $plain(_pg_tpl_preview_starter_tree($kind)), $kind . ': the preview draws the editor\'s layout');
	}
}
