<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Every name the main menu shows a viewer is found by the panel's search
 * box in that viewer's language, typed whole and by its first word, and
 * leads to the same screen; what the menu does not show a viewer is not
 * offered. The names are read from the menu output_menu() draws, so a new
 * entry is held to this without a line here.
 *
 * tests/helpers/menu_search_run.php draws the menu and asks for the list;
 * the search itself is assets/js/pg_panel_search.js under Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once PG_FUNCTIONS_DIR . '/includes/fn/panel_screens.php';

// The viewers: every role, and a user (role 3) with each right alone.
function menu_search_viewers()
{
	$modules = array('ECOMMERCE', 'CALENDARS', 'FORMS', 'ADS', 'ECOMMERCE_SHIPPING', 'DYNAMIC_REGIONS', 'AFFILIATE_PROGRAM', 'ERP', 'ERP_ENABLED', 'WORKSPACE_ENABLED');
	$rights = array('manage_ecommerce', 'manage_ecommerce_reports', 'manage_erp', 'manage_erp_cash', 'manage_erp_settings', 'manage_workspace', 'manage_forms', 'manage_visitors', 'manage_emails', 'manage_calendars', 'manage_contacts', 'manage_packing', 'create_pages');
	// The rights that count with a row of their own: a folder, a contact
	// group, a calendar.
	$rows = array('folder' => array('aclfolder'), 'manage_contacts' => array('users_contact_groups_xref'), 'manage_calendars' => array('users_calendars_xref'));
	$make = function ($role, $right = '') use ($modules, $rights, $rows) {
		$user = array('id' => 9, 'role' => $role, 'username' => 'reader');

		foreach ($rights as $name) {
			$user[$name] = ($name === $right) ? 1 : 0;
		}

		$user['manage_ecommerce'] = ($right === 'manage_ecommerce') ? 'yes' : 'no';

		return array('user' => $user, 'count' => ($role < 3) ? 1 : 0, 'holds' => $rows[$right] ?? array(), 'constants' => array_fill_keys($modules, true) + array('CHAT_ENABLED' => false));
	};

	$viewers = array('administrator' => $make(0), 'designer' => $make(1), 'manager' => $make(2), 'user without a right' => $make(3), 'user with a folder' => $make(3, 'folder'));

	foreach ($rights as $right) {
		$viewers['user with ' . $right] = $make(3, $right);
	}

	return $viewers;
}

// The menu, the Workspace places and the search box's list of each viewer in
// a language, by the viewer's name; four are asked at a time.
function menu_search_answers($viewers, $language)
{
	$answers = array();

	foreach (array_chunk($viewers, 4, true) as $some) {
		$open = array();

		foreach ($some as $who => $viewer) {
			$errors = tempnam(sys_get_temp_dir(), 'pgms');
			$open[$who] = array(popen(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/menu_search_run.php') . ' ' . escapeshellarg(json_encode($viewer + array('language' => $language))) . ' 2>' . escapeshellarg($errors), 'r'), $errors);
		}

		foreach ($open as $who => $run) {
			$answers[$who] = json_decode((string) stream_get_contents($run[0]), true);
			pclose($run[0]);
			$said = trim((string) file_get_contents($run[1]));
			unlink($run[1]);
			pg_assert_true(is_array($answers[$who]), $language . ', ' . $who . ': the menu and the list are drawn: ' . substr($said, 0, 800));
			pg_assert_same('', $said, $language . ', ' . $who . ': nothing goes wrong on the way');
		}
	}

	return $answers;
}

// The menu's names with their addresses, read from its markup as a browser
// reads it. An address the menu asks before following is that of the screen
// that asks in the search box; an entry that only opens a second panel of
// the menu (Other) leads to no screen.
function menu_search_names($answer)
{
	$page = new DOMDocument();
	@$page->loadHTML('<?xml encoding="UTF-8"><div>' . $answer['menu'] . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING);
	$path = new DOMXPath($page);
	$names = array();

	foreach ($path->query('//a[@href]') as $link) {
		$in_panel = $path->query('ancestor::*[contains(concat(" ", @class, " "), " pg-menu-panel ")]', $link)->length > 0;

		if ($in_panel && $link->hasAttribute('data-pg-menu-panel')) {
			continue;
		}

		if ($link->hasAttribute('data-pg-menu-label')) {
			$name = $link->getAttribute('data-pg-menu-label');
		} else {
			$name = '';

			foreach ($path->query('.//text()[not(ancestor::*[local-name()="svg"]) and not(ancestor::*[contains(@class, "visually-hidden") or contains(@class, "pg-menu-badge") or contains(@class, "pg-menu-live") or contains(@class, "pg-menu-hint")])]', $link) as $text) {
				$name .= $text->nodeValue;
			}
		}

		$name = trim(preg_replace('/\s+/u', ' ', $name));

		if ($name !== '') {
			$names[] = array('name' => $name, 'url' => $link->hasAttribute('data-confirm-content') ? '/pinegrap/system_tools.php' : $link->getAttribute('href'));
		}
	}

	foreach ($answer['workspace'] as $place) {
		foreach (array_unique(array($place['label'], $place['short'] ?? $place['label'])) as $name) {
			$names[] = array('name' => $name, 'url' => html_entity_decode($place['url'], ENT_QUOTES, 'UTF-8'));
		}
	}

	return $names;
}

// The addresses the search box finds for each words, in each round; null
// without Node.
function menu_search_find($rounds)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	preg_match('/^window\.pgFoldTR = function \(s\) \{.*?^\};$/ms', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js'), $fold);
	$file = tempnam(sys_get_temp_dir(), 'pgms');
	file_put_contents($file, 'var window = { pgLang: String }, document = { readyState: "loading", addEventListener: function () {} };' . "\n"
		. $fold[0] . "\n" . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_panel_search.js') . "\n"
		. 'var rounds = ' . json_encode($rounds) . ';' . "\n"
		. 'Promise.all(rounds.map(function (round) { return Promise.all(round.words.map(function (words) {'
		. ' var group = window.pgPanelScreens.group(words, round.actions);'
		. ' return (group.more ? group.more.load() : Promise.resolve({ items: [] })).then(function (rest) {'
		. ' return group.items.concat(rest.items).map(function (item) { return item.url; }); }); })); }))'
		. '.then(function (found) { console.log(JSON.stringify(found)); });');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	$found = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($found), 'the search runs: ' . substr(implode("\n", $out), 0, 500));

	return $found;
}

function test_panel_search_finds_every_name_of_the_main_menu()
{
	if (!class_exists('DOMDocument')) {
		return;
	}

	$rounds = array();
	$shown = array();

	// Every viewer in English, and the three roles of the staff, whose menus
	// hold every name, in Turkish.
	foreach (array('en' => menu_search_viewers(), 'tr' => array_slice(menu_search_viewers(), 0, 3)) as $language => $viewers) {
		foreach (menu_search_answers($viewers, $language) as $who => $answer) {
			$names = menu_search_names($answer);
			$words = array();

			foreach ($names as $entry) {
				$words[] = $entry['name'];
				$words[] = preg_split('/\s+/u', $entry['name'])[0];
			}

			$shown[] = array('who' => $language . ', ' . $who, 'names' => $names);
			$rounds[] = array('actions' => $answer['actions'], 'words' => $words);
		}
	}

	$found = menu_search_find($rounds);

	foreach ($shown as $round => $menu) {
		$missed = array();

		foreach ($menu['names'] as $place => $entry) {
			foreach (array(2 * $place, 2 * $place + 1) as $asked) {
				if (($found !== null) && !in_array($entry['url'], $found[$round][$asked], true)) {
					$missed[] = $rounds[$round]['words'][$asked] . ' (' . $entry['url'] . ')';
				}
			}
		}

		pg_assert_same(array(), $missed, $menu['who'] . ': names of the menu the search does not find (' . count($missed) . ' of ' . (2 * count($menu['names'])) . ')');
	}

	// The administrator's menu is the whole one, so nothing was left out of
	// the reading.
	pg_assert_true(count($shown[0]['names']) > 200, 'the menu is read whole: ' . count($shown[0]['names']));

	// What the administrator's menu holds and a viewer's does not is not in
	// that viewer's list.
	$all = array_unique(array_column($shown[0]['names'], 'url'));

	foreach ($shown as $round => $menu) {
		$hidden = array_diff($all, array_column($menu['names'], 'url'));
		$offered = array_values(array_intersect(array_column($rounds[$round]['actions'], 'url'), $hidden));
		pg_assert_same(array(), $offered, $menu['who'] . ': offered though the menu does not show it');
	}
}

function test_panel_search_menu_entries_are_joined_by_address()
{
	$menu = '<a id="menu_item_4" href="/p/a.php" title="Pages"><svg><text>28</text></svg><span>Pages</span><span class="pg-menu-badge">3</span></a>'
		. '<div id="menu_panel_4"><a href=\'/p/b.php?x=1&amp;y=2\' class=\'btn bi bi-box bi-me-2\'>R &amp; D</a>'
		. '<a href="/p/other.php" data-pg-menu-panel="x">Other</a><a href="/p/purge.php?token=1" data-confirm-content="Sure?">Purge</a></div>';
	$entries = pg_panel_menu_entries($menu);
	pg_assert_same(array('Pages', 'R & D', 'Purge'), array_column($entries, 'name'), 'names without counts and drawings');
	pg_assert_same(array('', 'Pages', 'Pages'), array_column($entries, 'row'), 'the row an entry stands under');
	pg_assert_same('/p/b.php?x=1&y=2', $entries[1]['url'], 'the address decoded');
	pg_assert_same('bi-box', $entries[1]['icon'], 'the entry\'s own icon');

	$list = pg_panel_search_menu_actions(array(array('label' => 'All Pages', 'icon' => 'bi-x', 'url' => '/p/a.php', 'keys' => array('sayfa'))), $entries);
	pg_assert_same(array('sayfa', 'Pages'), $list[0]['keys'], 'a listed address gets the menu\'s name');
	pg_assert_same(array('All Pages', 'Pages - R & D'), array_column($list, 'label'), 'another entry gets a line; one that asks gets none');
}

function test_dashboard_pins_offer_only_addresses_a_pin_keeps()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_cards_personal.js');
	$php = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/personal.php');
	pg_assert_true(preg_match("/preg_match\\('(\\/\\^\\[a-z0-9_\\]\\+.*?\\$\\/)', \\\$url\\)/", $php, $rule) === 1, 'the stored rule is found');
	pg_assert_contains($rule[1] . '.test(url)', $js, 'pinChoices() asks the same rule');
}
