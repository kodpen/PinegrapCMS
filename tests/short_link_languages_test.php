<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the short links a language leaves behind when it is switched off,
 * removed or given another address prefix (includes/fn/short_link_redirects.php):
 * which links are told as the software's own, what a save adds, turns and
 * deletes, where an old address then leads and what the save says.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A stored link as the plan reads it.
function short_link_languages_test_link($id, $name, $url, $code, $more = array())
{
	return $more + array('id' => $id, 'name' => $name, 'destination_type' => 'url', 'url' => $url, 'redirect_code' => $code, 'link_mode' => 'permanent', 'expires_at' => 0, 'recycled' => 0);
}

// The pair a save writes for a prefix.
function short_link_languages_test_pair($id, $name, $to)
{
	$base = ($to === '') ? '/' : '/' . $to . '/';
	$code = ($to === '') ? 302 : 301;

	return array(short_link_languages_test_link($id, $name, $base, $code), short_link_languages_test_link($id + 1, $name . '/*', $base . '$1', $code));
}

// The plan in short: names deleted, name => target turned, name => target added.
function short_link_languages_test_plan($before, $after, $links = array(), $stored = array())
{
	$plan = pg_short_link_languages_plan($before, $after, $stored, $links, '/');
	$out = array('delete' => array(), 'turn' => array(), 'add' => array());

	foreach ($plan['delete'] as $link) {
		$out['delete'][] = $link['name'];
	}

	foreach (array('turn', 'add') as $part) {
		foreach ($plan[$part] as $link) {
			$out[$part][$link['name']] = $link['redirect_code'] . ' ' . $link['url'];
		}
	}

	return $out;
}

function test_short_link_languages_switched_off_leads_to_the_source_pages()
{
	$plan = short_link_languages_test_plan(array('en' => 'en', 'de' => 'de'), array('de' => 'de'));

	pg_assert_same(array('en' => '302 /', 'en/*' => '302 /$1'), $plan['add'], 'the pair, for now');
	pg_assert_same(array(), $plan['delete'], 'nothing goes');
	pg_assert_same(array(), $plan['turn'], 'nothing is turned');

	$none = array('delete' => array(), 'turn' => array(), 'add' => array());
	pg_assert_same($none, short_link_languages_test_plan(array('en' => 'en'), array('en' => 'en')), 'a save that changes no prefix writes nothing');
	pg_assert_same($none, short_link_languages_test_plan(array('en' => 'en'), array('en' => 'en', 'fr' => 'fr')), 'nor does a language added under a free name');
}

function test_short_link_languages_changed_prefix_leads_to_the_new_one()
{
	$plan = short_link_languages_test_plan(array('en' => 'en'), array('eng' => 'en'));

	pg_assert_same(array('en' => '301 /eng/', 'en/*' => '301 /eng/$1'), $plan['add'], 'the pair, for good');
}

function test_short_link_languages_no_chain()
{
	$old = short_link_languages_test_pair(1, 'en', 'eng');

	$plan = short_link_languages_test_plan(array('eng' => 'en'), array('english' => 'en'), $old);
	pg_assert_same(array('en' => '301 /english/', 'en/*' => '301 /english/$1'), $plan['turn'], 'the oldest address goes straight to the newest');
	pg_assert_same(array('eng' => '301 /english/', 'eng/*' => '301 /english/$1'), $plan['add'], 'and so does the one just left');

	$plan = short_link_languages_test_plan(array('eng' => 'en'), array(), $old);
	pg_assert_same(array('en' => '302 /', 'en/*' => '302 /$1'), $plan['turn'], 'switched off: to the source pages');

	$plan = short_link_languages_test_plan(array('eng' => 'en'), array('en' => 'en'), $old);
	pg_assert_same(array('en', 'en/*'), $plan['delete'], 'back to the first prefix: its own links go');
	pg_assert_same(array('eng' => '301 /en/', 'eng/*' => '301 /en/$1'), $plan['add'], 'the other way round now');
	pg_assert_same(array(), $plan['turn'], 'a deleted link is not turned as well');
}

function test_short_link_languages_served_again()
{
	$plan = short_link_languages_test_plan(array(), array('en' => 'en'), short_link_languages_test_pair(1, 'en', ''));
	pg_assert_same(array('en', 'en/*'), $plan['delete'], 'its links go');

	// Served again under another prefix than its code or the one it was
	// saved with: those addresses follow it.
	$links = array_merge(short_link_languages_test_pair(1, 'en', ''), short_link_languages_test_pair(3, 'us', ''), short_link_languages_test_pair(5, 'fr', ''));
	$plan = short_link_languages_test_plan(array(), array('eng' => 'en'), $links, array('en' => 'us'));
	pg_assert_same(array('en' => '301 /eng/', 'en/*' => '301 /eng/$1', 'us' => '301 /eng/', 'us/*' => '301 /eng/$1'), $plan['turn'], 'another language\'s stay');
}

function test_short_link_languages_prefixes_change_hands()
{
	$plan = short_link_languages_test_plan(array('a-b' => 'x', 'fr' => 'fr'), array('fr' => 'x', 'ff' => 'fr'), short_link_languages_test_pair(1, 'old', 'fr'));

	pg_assert_same(array('old' => '301 /ff/', 'old/*' => '301 /ff/$1'), $plan['turn'], 'an old address follows its language, not its prefix');
	pg_assert_same(array('a-b' => '301 /fr/', 'a-b/*' => '301 /fr/$1'), $plan['add'], 'a prefix another language took gets no link');
}

function test_short_link_languages_own_links()
{
	$own = function ($link) {
		return pg_short_link_language_own($link, array('eng'), '/');
	};

	pg_assert_same(array('name' => 'en', 'pattern' => false, 'to' => ''), $own(short_link_languages_test_link(1, 'en', '/', 302)), 'to the root');
	pg_assert_same(array('name' => 'pt-br', 'pattern' => true, 'to' => 'eng'), $own(short_link_languages_test_link(1, 'pt-br/*', '/eng/$1', 301)), 'to a prefix');

	foreach (array(
		'another answer to the root' => array('en', '/', 301),
		'another answer to a prefix' => array('en', '/eng/', 302),
		'a page of the site' => array('en', '/english-page', 301),
		'a path that is no prefix served' => array('news', '/blog/', 301),
		'a full address' => array('en', 'https://example.com/', 302),
		'another star' => array('en*', '/$1', 302),
		'a deeper name' => array('en/shop/*', '/$1', 302),
		'a pattern to one address' => array('en/*', '/', 302),
		'a name no prefix can have' => array('home-pages', '/', 302),
	) as $what => $row) {
		pg_assert_same(null, $own(short_link_languages_test_link(1, $row[0], $row[1], $row[2])), $what);
	}

	pg_assert_same(null, $own(short_link_languages_test_link(1, 'en', '/', 302, array('link_mode' => 'timed', 'expires_at' => 5))), 'a link that closes');
	pg_assert_same(null, $own(short_link_languages_test_link(1, 'en', '', 302, array('destination_type' => 'page'))), 'a link to a page');

	$plan = pg_short_link_languages_plan(array(), array('en' => 'en'), array(), array(short_link_languages_test_link(1, 'en', '/kampanya', 301)), '/');
	pg_assert_same(array(), $plan['delete'], 'a hand-written link is not touched');
}

// A site below a folder: a short link's /x is read from the host's root.
function test_short_link_languages_base_path()
{
	$plan = pg_short_link_languages_plan(array('en' => 'en', 'de' => 'de'), array('deu' => 'de'), array(), array(), '/cms/');

	pg_assert_same(array('/cms/', '/cms/$1', '/cms/deu/', '/cms/deu/$1'), array_column($plan['add'], 'url'), 'under the site\'s own path');
	pg_assert_same('', pg_short_link_language_own($plan['add'][0] + array('destination_type' => 'url'), array(), '/cms/')['to'], 'and told as its own there');
}

// What the visitor gets: every segment, the query string, and no loop.
function test_short_link_languages_where_an_old_address_leads()
{
	$plan = pg_short_link_languages_plan(array('en' => 'en', 'de' => 'de'), array('deu' => 'de'), array(), array(), '/');
	$links = array();

	foreach ($plan['add'] as $position => $link) {
		$links[] = short_link_languages_test_link($position + 1, $link['name'], $link['url'], $link['redirect_code']);
	}

	$index = pg_short_link_index($links);
	$leads = function ($path, $query) use ($index) {
		$match = pg_short_link_match_in($path, $index);

		return ($match === null) ? null : pg_short_link_location($match['link'], $match['captures'], $query, 'https://example.com', '/');
	};

	pg_assert_same('https://example.com/', $leads('en', ''), '/en');
	pg_assert_same('https://example.com/?a=1', $leads('en/', 'a=1'), '/en/?a=1');
	pg_assert_same('https://example.com/a/b/c?x=1&y=2', $leads('en/a/b/c', 'x=1&y=2'), 'several segments and the query string');
	pg_assert_same('https://example.com/deu/sepet?k=9', $leads('de/sepet', 'k=9'), 'another prefix');
	pg_assert_same(null, $leads('entry', ''), 'a whole segment only');

	foreach ($links as $link) {
		pg_assert_same(null, pg_short_link_redirect_problem($link, $links, 'example.com', '/', array('deu' => 'de')), 'passes the checks: ' . $link['name']);
	}
}

function test_short_link_languages_messages()
{
	$said = pg_short_link_languages_messages(array(
		'written' => array(
			array('name' => 'en', 'url' => '/cms/', 'redirect_code' => 302),
			array('name' => 'en/*', 'url' => '/cms/$1', 'redirect_code' => 302),
			array('name' => 'de/*', 'url' => '/cms/deu/$1', 'redirect_code' => 301),
		),
		'removed' => array(array('name' => 'fr'), array('name' => 'fr/*')),
		'skipped' => array(array('name' => 'de', 'why' => 'taken', 'message' => ''), array('name' => 'it/*', 'why' => 'problem', 'message' => 'Because.')),
	), '/cms/');

	pg_assert_same(3, count($said['notes']), 'one note a prefix');
	pg_assert_contains('/cms/en/', $said['notes'][0], 'the old address');
	pg_assert_contains('302', $said['notes'][0], 'its answer');
	pg_assert_contains('en, en/*', $said['notes'][0], 'the links by name');
	pg_assert_contains('/cms/deu/', $said['notes'][1], 'the new address');
	pg_assert_contains('fr, fr/*', $said['notes'][2], 'what was removed');
	pg_assert_same(2, count($said['warnings']), 'one warning a link left out');
	pg_assert_contains('/cms/de ', $said['warnings'][0], 'the address that leads nowhere');
	pg_assert_contains('Because.', $said['warnings'][1], 'and why');

	pg_assert_same(array('notes' => array(), 'warnings' => array()), pg_short_link_languages_messages(array('written' => array(), 'removed' => array(), 'skipped' => array()), '/'), 'nothing to say');
}

// The save reads what is served before it writes, and writes the links once the
// new prefixes are stored; without either the plan sees no difference.
function test_short_link_languages_save_order()
{
	$save = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/languages.save.php');
	$at = array();

	foreach (array('$translation_served_before = ', 'db("UPDATE config SET " . implode', 'pg_tr_prefixes_rewrite($translation_effective_source);', '= pg_short_link_languages_messages(pg_short_link_languages_apply(') as $line) {
		$at[] = strpos($save, $line);
	}

	$sorted = $at;
	sort($sorted);

	pg_assert_false(in_array(false, $at, true), 'every step is there');
	pg_assert_same($sorted, $at, 'in this order');
}
