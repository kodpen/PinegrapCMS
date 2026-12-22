<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the legal check of a "Describe it" plan
 * (includes/fn/site_legal.php): which items a site needs, the rows read
 * from the settings and the site's pages (found, missing, not needed), the
 * three answers of a missing row and the plan screen's twin of them
 * (assets/js/designer_describe.js) run in Node, and the legal page builder,
 * which writes headings and fill-in lines and calls no model.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_plan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_legal.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_kit.php');

function _site_legal_row($rows, $key)
{
	foreach ($rows as $r) {
		if ($r['key'] === $key) {
			return $r;
		}
	}
	return null;
}

function _site_legal_site($pages = array(), $kvkk = 0, $terms = 0, $documents = false)
{
	return array('pages' => $pages, 'kvkk' => $kvkk, 'terms' => $terms, 'documents' => $documents);
}

// A site with sign-up or a contact form collects personal data; the shop's
// items come only with the shop.
function test_site_legal_needs()
{
	pg_assert_same(array('data' => true, 'shop' => false), pg_site_legal_needs(array('account', 'search', 'error')));
	pg_assert_same(array('data' => true, 'shop' => true), pg_site_legal_needs(array('account', 'shop')));
	pg_assert_same(array('data' => true, 'shop' => false), pg_site_legal_needs(array('inbox')));
	pg_assert_same(array('data' => false, 'shop' => false), pg_site_legal_needs(array('search', 'error')));
	pg_assert_same(array('data' => false, 'shop' => false), pg_site_legal_needs(null));
}

// Rows read from the settings and the site's pages.
function test_site_legal_rows_read_settings_and_pages()
{
	$site = _site_legal_site(array(7 => 'kvkk-aydinlatma-metni', 8 => 'gizlilik-politikasi', 9 => 'satis-kosullari', 10 => 'about'), 7, 0, true);
	$rows = pg_site_legal_rows(array('data' => true, 'shop' => true), $site);

	pg_assert_same(array('kvkk', 'privacy', 'cookies', 'documents', 'returns', 'terms', 'seller', 'accessibility'), array_column($rows, 'key'));

	$kvkk = _site_legal_row($rows, 'kvkk');
	pg_assert_same('found', $kvkk['status'], 'the KVKK page set in the settings');
	pg_assert_same(array('id' => 7, 'name' => 'kvkk-aydinlatma-metni'), $kvkk['page']);
	pg_assert_same(array(), $kvkk['answers']);

	pg_assert_same('found', _site_legal_row($rows, 'privacy')['status'], 'a page recognised by its name');
	pg_assert_same(8, _site_legal_row($rows, 'privacy')['page']['id']);
	pg_assert_same('found', _site_legal_row($rows, 'documents')['status'], 'the legal documents switch');
	pg_assert_same(null, _site_legal_row($rows, 'documents')['page']);

	$cookies = _site_legal_row($rows, 'cookies');
	pg_assert_same('missing', $cookies['status']);
	pg_assert_same(array('make', 'page', 'later'), $cookies['answers'], 'a missing page row takes the three answers');

	$terms = _site_legal_row($rows, 'terms');
	pg_assert_same('missing', $terms['status'], 'a terms page not set on the checkout is missing');
	pg_assert_same(9, $terms['suggest'], 'the page recognised by its name is offered');
}

// A page set in a setting counts only while it is there; the KVKK page is
// read from the setting, never from a name alone.
function test_site_legal_rows_settings_only()
{
	$site = _site_legal_site(array(7 => 'kvkk'), 99, 7, false);
	$rows = pg_site_legal_rows(array('data' => true, 'shop' => true), $site);

	$kvkk = _site_legal_row($rows, 'kvkk');
	pg_assert_same('missing', $kvkk['status'], 'the set page is gone');
	pg_assert_same(7, $kvkk['suggest']);

	pg_assert_same('found', _site_legal_row($rows, 'terms')['status'], 'the checkout\'s Terms Page');
	pg_assert_same(7, _site_legal_row($rows, 'terms')['page']['id']);

	$documents = _site_legal_row($rows, 'documents');
	pg_assert_same('missing', $documents['status']);
	pg_assert_same(array('make', 'later'), $documents['answers'], 'a setting has no page to point at');
}

// Not needed: the shop's items without the shop, everything on a site that
// collects no personal data.
function test_site_legal_rows_not_needed()
{
	$rows = pg_site_legal_rows(array('data' => true, 'shop' => false), _site_legal_site());

	foreach (array('documents', 'returns', 'terms', 'seller', 'accessibility') as $key) {
		pg_assert_same('none', _site_legal_row($rows, $key)['status'], $key);
		pg_assert_same(array(), _site_legal_row($rows, $key)['answers'], $key);
	}
	pg_assert_same('missing', _site_legal_row($rows, 'kvkk')['status']);

	$rows = pg_site_legal_rows(array('data' => false, 'shop' => false), _site_legal_site());
	pg_assert_same(array('none'), array_values(array_unique(array_column($rows, 'status'))));
}

// A page is recognised by what its name says as a whole: a word of an item
// inside another word, or beside words of a shop or a blog, is no legal page.
function test_site_legal_names_recognised()
{
	$is = function ($name) {
		$hit = array();
		foreach (pg_site_legal_rows(array('data' => true, 'shop' => true), _site_legal_site(array(5 => $name))) as $r) {
			if ($r['page'] || $r['suggest']) {
				$hit[] = $r['key'] . ($r['suggest'] ? '?' : '');
			}
		}
		return implode(' ', $hit);
	};

	foreach (array(
		'best-sellers', 'bestsellers', 'seller-login', 'cok-satici-urunler', 'returning-customers', 'my-returns', 'tax-returns',
		'cookie-recipes', 'chocolate-cookies', 'cookies-and-cream', 'aydinlatma-urunleri', 'bahce-aydinlatma', 'iadeli-taahhutlu-posta', 'affiliate-terms',
	) as $name) {
		pg_assert_same('', $is($name), $name);
	}

	foreach (array(
		'privacy-policy' => 'privacy', 'PrivacyPolicy' => 'privacy', 'gizlilik-politikasi' => 'privacy', 'gizlilik-ve-cerez-politikasi' => 'privacy cookies', 'privacy-and-cookies' => 'privacy cookies',
		'cookie-policy' => 'cookies', 'cookiepolicy' => 'cookies', 'cerez-politikasi' => 'cookies', 'cerezler' => 'cookies?', 'cookies' => 'cookies?',
		'returns' => 'returns', 'return-policy' => 'returns', 'refund_policy' => 'returns', 'shipping-returns' => 'returns', 'iade-ve-degisim' => 'returns', 'iade-kosullari' => 'returns', 'cayma-hakki' => 'returns', 'right-of-withdrawal' => 'returns',
		'seller-information' => 'seller', 'satici-bilgileri' => 'seller', 'kunye' => 'seller', 'imprint' => 'seller', 'company-info' => 'seller',
		'accessibility' => 'accessibility', 'erisilebilirlik-beyani' => 'accessibility',
		'kvkk-aydinlatma-metni' => 'kvkk?', 'aydinlatma-metni' => 'kvkk?', 'personal-data-notice' => 'kvkk?',
		'terms-of-sale' => 'terms?', 'terms' => 'terms?', 'satis-kosullari' => 'terms?', 'mesafeli-satis-sozlesmesi' => 'terms?',
	) as $name => $keys) {
		pg_assert_same($keys, $is($name), $name);
	}

	// The item's own address in the panel's language, as the run names it.
	foreach (pg_site_legal_names() as $key => $name) {
		if ($key !== 'documents') {
			pg_assert_true(strpos($is(pg_site_plan_address($name)), $key) !== false, $name);
			pg_assert_true(strpos($is(pg_site_plan_address($name) . '-2'), $key) !== false, $name . ' (2)');
		}
	}
}

// The answer carries the rows and the site's pages for the picker.
function test_site_legal_answer()
{
	$legal = pg_site_legal(array('account'), _site_legal_site(array(3 => 'cerez-politikasi')));

	pg_assert_same(array(array('id' => 3, 'name' => 'cerez-politikasi')), $legal['pages']);
	pg_assert_same('found', _site_legal_row($legal['rows'], 'cookies')['status']);
}

// A made page: the title, the line to complete it, a heading a section with
// its fill-in line; the seller's details Pinegrap keeps stand in their place.
function test_site_legal_page_builder()
{
	foreach (array('kvkk', 'privacy', 'cookies', 'returns', 'terms', 'seller', 'accessibility') as $key) {
		$page = pg_site_legal_page($key, array());
		pg_assert_true(is_array($page), $key);
		pg_assert_same('legal_' . $key, $page['key']);
		pg_assert_same('public', $page['folder']);
		pg_assert_same(pg_site_plan_address($page['title']), $page['name']);

		$body = $page['tree'][0]['children'][0]['children'];
		pg_assert_same('h1', $body[0]['props']['tag']);
		$sections = pg_site_legal_sections($key);
		pg_assert_same(2 + 2 * count($sections), count($body), $key . ': a heading and a line a section');
		pg_assert_same(array_values($sections), array_values(array_map(function ($n) { return $n['props']['text']; }, array_filter(array_slice($body, 2), function ($n) { return !isset($n['props']['tag']); }))));
	}

	pg_assert_same(null, pg_site_legal_page('documents'));
	pg_assert_same(null, pg_site_legal_page('nothing'));

	$seller = pg_site_legal_page('seller', array('name' => 'Örnek Ltd. Şti.', 'address' => '', 'tax_office' => 'Kadıköy', 'tax_number' => '', 'email' => 'info@example.com'));
	$texts = array_map(function ($n) { return $n['props']['text']; }, $seller['tree'][0]['children'][0]['children']);
	pg_assert_true(in_array('Örnek Ltd. Şti.', $texts, true), 'the trade name from the settings');
	pg_assert_true(in_array('Kadıköy', $texts, true));
	pg_assert_true(in_array('info@example.com', $texts, true));
	pg_assert_true(in_array(lang('Fill in: the seller\'s address.'), $texts, true), 'an empty setting keeps its line');
	pg_assert_true(in_array(lang('Fill in: the MERSİS number.'), $texts, true), 'MERSİS is not a setting');
}

// No legal text comes from a model: the module calls no AI.
function test_site_legal_calls_no_model()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/site_legal.php');

	pg_assert_same(0, preg_match('/\b(pg_ai_|ws_ai_|pg_sketch_ai_)\w*\s*\(/', $src), 'no AI call in site_legal.php');
}

// The screen's twin: a recognised page starts answered, the three answers
// checked, the approved plan's legal rows.
function test_site_legal_screen_twin()
{
	$limits = pg_site_plan_limits();
	$L = array('pages' => PG_SITE_PLAN_PAGES, 'name' => $limits['name'], 'address' => $limits['address'], 'guess' => PG_SITE_PLAN_GUESS);
	$legal = pg_site_legal(array('account', 'shop'), _site_legal_site(array(5 => 'satis-kosullari', 6 => 'gizlilik'), 0, 0, false));
	$body = 'var L = ' . json_encode($L) . '; var legal = d.legalOf(' . json_encode($legal) . ");\n"
		. "function row(k) { return legal.rows.filter(function (r) { return r.key === k; })[0]; }\n"
		. "var first = d.checkLegal(legal);\n"
		. "legal.rows.forEach(function (r) { if (r.status === 'missing' && !r.answer) { r.answer = 'later'; } });\n"
		. "row('kvkk').answer = 'make'; row('cookies').answer = 'page'; row('documents').answer = 'page';\n"
		. "var second = d.checkLegal(legal);\n"
		. "row('cookies').pageId = 6; row('documents').answer = 'make';\n"
		. "var third = d.checkLegal(legal);\n"
		. "var run = d.legalPlan(legal, { 'home': true }, L);\n"
		. "console.log(JSON.stringify({ terms: row('terms'), first: first, second: second, third: third, run: run, none: d.legalPlan(null, {}, L), off: d.legalOf(null) }));";
	$r = _site_legal_node($body);
	if ($r === null) {
		return;
	}
	pg_assert_same('page', $r['terms']['answer'], 'the recognised page starts answered');
	pg_assert_same(5, $r['terms']['pageId']);
	pg_assert_same(array('kvkk' => 'answer', 'cookies' => 'answer', 'documents' => 'answer', 'returns' => 'answer', 'seller' => 'answer', 'accessibility' => 'answer'), $r['first'], 'every other missing row asks');
	pg_assert_same(array('cookies' => 'page', 'documents' => 'answer'), $r['second'], 'no page chosen; no page answer for a setting');
	pg_assert_same(array(), $r['third']);

	$run = array();
	foreach ($r['run'] as $row) {
		$run[$row['key']] = $row;
	}
	pg_assert_same(array('kvkk', 'privacy', 'cookies', 'documents', 'returns', 'terms', 'seller', 'accessibility'), array_keys($run), 'needed rows only');
	pg_assert_same(array('key' => 'kvkk', 'status' => 'missing', 'answer' => 'make', 'name' => lang('KVKK Notice'), 'address' => pg_site_plan_address(lang('KVKK Notice'))), $run['kvkk']);
	pg_assert_same(array('key' => 'privacy', 'status' => 'found', 'answer' => '', 'page' => 6), $run['privacy']);
	pg_assert_same(array('key' => 'cookies', 'status' => 'missing', 'answer' => 'page', 'page' => 6), $run['cookies']);
	pg_assert_same(array('key' => 'documents', 'status' => 'missing', 'answer' => 'make'), $run['documents'], 'switched on, no page');
	pg_assert_same(array('key' => 'returns', 'status' => 'missing', 'answer' => 'later'), $run['returns']);
	pg_assert_same(null, $r['none']);
	pg_assert_same(null, $r['off']);
}

// A taken address gets -2 on the made page.
function test_site_legal_screen_twin_unique()
{
	$limits = pg_site_plan_limits();
	$L = array('pages' => PG_SITE_PLAN_PAGES, 'name' => $limits['name'], 'address' => $limits['address'], 'guess' => PG_SITE_PLAN_GUESS);
	$legal = pg_site_legal(array('account'), _site_legal_site());
	$taken = array(pg_site_plan_address(lang('Privacy policy')) => true);
	$body = 'var L = ' . json_encode($L) . '; var legal = d.legalOf(' . json_encode($legal) . ");\n"
		. "legal.rows.forEach(function (r) { r.answer = r.status === 'missing' ? 'make' : ''; });\n"
		. 'console.log(JSON.stringify(d.legalPlan(legal, ' . json_encode($taken) . ', L)));';
	$r = _site_legal_node($body);
	if ($r === null) {
		return;
	}
	pg_assert_same(pg_site_plan_address(lang('Privacy policy')) . '-2', $r[1]['address']);
}

// Node with the part's pure parts as `d`; null without Node.
function _site_legal_node($body)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/designer_describe.js');
	$file = tempnam(sys_get_temp_dir(), 'pglegal') . '.js';
	file_put_contents($file, "var window = {};\n" . $js . "\nvar d = window.sdStartParts.describe;\n" . $body . "\n");
	$lines = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);
	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $lines));

	return json_decode(implode("\n", $lines), true);
}

// The run reads the plan's kept rows: only a missing row with a known
// answer acts; "It is at…" needs a page, "Make it" on the documents row is
// its switch; a found row, an unknown key or answer and a repeat are dropped.
function test_site_legal_plan_rows()
{
	$rows = pg_site_legal_plan(array(
		array('key' => 'kvkk', 'status' => 'missing', 'answer' => 'make', 'name' => 'KVKK Aydınlatma Metni', 'address' => 'KVKK Aydınlatma'),
		array('key' => 'kvkk', 'status' => 'missing', 'answer' => 'later'),
		array('key' => 'privacy', 'status' => 'found', 'answer' => '', 'page' => 4),
		array('key' => 'cookies', 'status' => 'missing', 'answer' => 'later'),
		array('key' => 'terms', 'status' => 'missing', 'answer' => 'page', 'page' => '12'),
		array('key' => 'returns', 'status' => 'missing', 'answer' => 'page', 'page' => 0),
		array('key' => 'documents', 'status' => 'missing', 'answer' => 'make'),
		array('key' => 'seller', 'status' => 'missing', 'answer' => 'write'),
		array('key' => 'nothing', 'status' => 'missing', 'answer' => 'make'),
		'kvkk',
	));

	pg_assert_same(array('kvkk', 'cookies', 'terms', 'documents'), array_keys($rows));
	pg_assert_same(array('answer' => 'make', 'page' => 0, 'name' => 'KVKK Aydınlatma Metni', 'address' => 'kvkk-aydinlatma'), $rows['kvkk'], 'a page to make keeps its name, its address folded');
	pg_assert_same(12, $rows['terms']['page'], '"It is at…" with its page');
	pg_assert_same('make', $rows['documents']['answer'], 'the documents row is switched on');
	pg_assert_same(array(), pg_site_legal_plan('x'), 'no rows');
}

// The kit with the legal answers: a page a "make" row, named as the plan
// said; the documents switch carried as a marker part; "Later" named.
function test_site_legal_kit()
{
	$kit = array('pages' => array(array('key' => 'login', 'name' => 'login')), 'kit_parts' => array('account', 'shop'));
	$out = pg_site_legal_kit($kit, pg_site_legal_plan(array(
		array('key' => 'kvkk', 'status' => 'missing', 'answer' => 'make', 'name' => 'Aydınlatma', 'address' => 'aydinlatma'),
		array('key' => 'returns', 'status' => 'missing', 'answer' => 'make', 'name' => '', 'address' => ''),
		array('key' => 'cookies', 'status' => 'missing', 'answer' => 'later'),
		array('key' => 'terms', 'status' => 'missing', 'answer' => 'page', 'page' => 9),
		array('key' => 'documents', 'status' => 'missing', 'answer' => 'make'),
	)), array());

	pg_assert_same(array('login', 'legal_kvkk', 'legal_returns'), array_column($out['pages'], 'key'), 'the made pages after the kit\'s');
	pg_assert_same(array('aydinlatma', 'Aydınlatma', 'public'), array($out['pages'][1]['name'], $out['pages'][1]['title'], $out['pages'][1]['folder']), 'named and titled as the plan said, in the public folder');
	$tree = $out['pages'][1]['tree'];
	pg_assert_same(array('root', 'main', 'h1'), array($tree['type'], $tree['children'][0]['props']['tag'], $tree['children'][0]['children'][0]['children'][0]['children'][0]['props']['tag']), 'a template page: one root, the content in <main>, its H1 first');
	pg_assert_same(pg_site_legal_page('returns', array())['name'], $out['pages'][2]['name'], 'no name given: the builder\'s');
	pg_assert_same(array('account', 'shop', 'legal_documents'), $out['kit_parts'], '"Switch it on" goes to Publish as a marker part');
	pg_assert_same(array(pg_site_legal_names()['cookies']), $out['legal_later'], 'a later row is named');
	pg_assert_true(!in_array('legal_documents', pg_site_kit_resolve_parts($out['kit_parts']), true), 'the kit itself ignores the marker');
}
