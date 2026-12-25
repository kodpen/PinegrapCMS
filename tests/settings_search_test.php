<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The search of the Site Settings dialog and the headings over its list: the
 * search index built from the registry and the labels the cards draw, the
 * four group headings in the list's order, and the palette keywords that
 * missed a card or found the wrong one.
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

if (!defined('PG_SETTINGS_MENU')) {
	define('PG_SETTINGS_MENU', true);
}

if (!defined('PG_SETTINGS_ENTRY')) {
	define('PG_SETTINGS_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/search.php');
require_once __DIR__ . '/helpers/language_map.php';

function settings_search_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

// The category keys of the registry and the group each one names, in the
// order of the list. pg_settings_categories() asks the database, so the
// source is read rather than called.
function settings_search_test_registry_groups()
{
	$source = settings_search_test_source('includes/settings/registry.php');

	preg_match_all("/\n        '([a-z_]+)' => (?:array\(\n            'label' => .*?\n            'group' => '([a-z_]+)',|pg_settings_([a-z_]+)_category\(\),)/", $source, $match, PREG_SET_ORDER);

	$groups = array();

	// A category kept in a function of its own (E-mail) names its group there.
	foreach ($match as $hit) {
		$groups[$hit[1]] = (isset($hit[3]) && ($hit[3] !== '')) ? call_user_func('pg_settings_' . $hit[3] . '_category')['group'] : $hit[2];
	}

	return $groups;
}

// Each section's keyword lists as the registry writes them: section id =>
// the English sources passed to lang().
function settings_search_test_keyword_sources()
{
	$source = settings_search_test_source('includes/settings/registry.php');
	$lists = array();

	preg_match_all("/'(pgset-[a-z0-9-]+)'\s*=>\s*pg_settings_keywords\(/", $source, $match, PREG_OFFSET_CAPTURE);

	foreach ($match[0] as $i => $whole) {
		$start = $whole[1];
		$end = strpos($source, "),\n", $start);
		$segment = substr($source, $start, $end - $start);

		preg_match_all("/lang\('((?:[^'\\\\]|\\\\.)*)'\)/", $segment, $texts);

		$lists[$match[1][$i][0]] = array_map('stripslashes', $texts[1]);
	}

	return $lists;
}

// A section's terms in one language, as pg_settings_keywords() returns them.
function settings_search_test_terms($sources, $code)
{
	$map = ($code === 'en') ? array() : pg_test_language_map($code);
	$texts = array();

	foreach ($sources as $source) {
		$texts[] = isset($map[$source]) ? $map[$source] : $source;
	}

	return pg_settings_keywords(implode(', ', $texts));
}

// The palette's own test (screenRank() in pg_panel_search.js): a term that
// starts with the query, or a query that starts with the term when the term
// has four letters or more or is a whole word of the query.
function settings_search_test_palette_hits($query, $terms)
{
	foreach ($terms as $term) {
		if (strpos($term, $query) === 0) {
			return true;
		}

		if ((strpos($query, $term) === 0) && ((mb_strlen($term, 'UTF-8') >= 4) || ($query === $term) || (substr($query, strlen($term), 1) === ' '))) {
			return true;
		}
	}

	return false;
}

function test_settings_search_groups_in_order()
{
	pg_assert_same(
		array('site', 'security', 'selling', 'running', 'workspace'),
		array_keys(pg_settings_groups()),
		'the five headings, in the order of the list');

	pg_assert_same('Running the site', pg_settings_groups()['running'], 'the managers\' last heading');
	pg_assert_same('Workspace', pg_settings_groups()['workspace'], 'the Workspace\'s own heading');
}

function test_settings_search_every_category_names_its_group()
{
	pg_assert_same(array(
		'general'     => 'site',
		'appearance'  => 'site',
		'features'    => 'site',
		'seo'         => 'site',
		'privacy'     => 'site',
		'languages'   => 'site',
		'contact'     => 'site',
		'email'       => 'site',
		'security'    => 'security',
		'firewall'    => 'security',
		'commerce'    => 'selling',
		'accounting'  => 'selling',
		'bookings'    => 'selling',
		'api'         => 'running',
		'fediverse'   => 'running',
		'maintenance' => 'running',
		'maintenance_scan' => 'running',
		'workspace_team'       => 'workspace',
		'workspace_assistants' => 'workspace',
		'workspace_channels'   => 'workspace',
	), settings_search_test_registry_groups(), 'each category under its heading, in today\'s order');
}

function test_settings_search_grouped_skips_an_empty_group_and_keeps_the_order()
{
	$categories = array(
		'general'  => array('label' => 'General', 'group' => 'site'),
		'seo'      => array('label' => 'SEO', 'group' => 'site'),
		'commerce' => array('label' => 'Ecommerce', 'group' => 'selling'),
		'api'      => array('label' => 'Integrations', 'group' => 'running'),
	);

	$grouped = pg_settings_grouped($categories);

	pg_assert_same(array('site', 'selling', 'running'), array_keys($grouped), 'Security has no row and no heading');
	pg_assert_same(array('general', 'seo'), $grouped['site']['categories'], 'rows under Site');
	pg_assert_same('Selling', $grouped['selling']['label'], 'heading label');
}

function test_settings_search_grouped_puts_an_unnamed_group_last()
{
	$grouped = pg_settings_grouped(array(
		'extra'   => array('label' => 'Extra'),
		'general' => array('label' => 'General', 'group' => 'site'),
	));

	pg_assert_same(array('site', 'running'), array_keys($grouped), 'a category without a group goes under Running the site, never under Workspace');
	pg_assert_same(array('extra'), $grouped['running']['categories'], 'under Running the site');
}

function test_settings_search_card_labels_from_the_drawn_cards()
{
	$html = '
		<div id="pgset-features" class="pg-set-card">
			<h3 class="pg-set-card-title">Feature Options</h3>
			<label for="a">Prefetch Menu Links</label>
			<label class="x" for="b"><span>Speculation</span> &amp; Rules:</label>
			<div id="pgsub-inner"><label for="c">Prefetch Menu Links</label></div>
			<label for="d">   </label>
		</div>
		<div id="pgset-images" class="pg-set-card">
			<legend>Image Quality *</legend>
			<label for="e">WebP</label>
		</div>
		<div id="pgset-unlisted"><label>Not a card of ours</label></div>';

	$labels = pg_settings_card_labels($html, array('pgset-features', 'pgset-images'));

	pg_assert_same(array('Feature Options', 'Prefetch Menu Links', 'Speculation & Rules'), $labels['pgset-features'], 'heading, labels, repeats dropped');
	pg_assert_same(array('Image Quality', 'WebP'), $labels['pgset-images'], 'a legend, stops at an id not on the list');
}

// A card heading that holds a button, a link or a state pill is the card's
// name: their words are no field of it. Read with them, the hits showed
// "Calls Off" or "Channel templates New template" under the card, and "off"
// found every card that was off.
function test_settings_search_card_labels_leave_a_heading_s_buttons_and_pills()
{
	$html = '
		<div id="pgset-ws-calls" class="pg-set-card"><div class="card">
			<div class="card-header bg-reset border-0 d-flex">
				<span class="pg-title-section ws-grow">Calls</span>
				<span class="pg-pill">Off</span>
			</div>
			<div class="card-body"><label for="a">Relay server</label></div>
		</div></div>
		<div id="pgset-ws-templates" class="pg-set-card"><div class="card">
			<div class="card-header d-flex">
				<span class="pg-title-section">Channel templates</span>
				<a class="pg-button pg-button-sm" href="x.php">New template</a>
				<button type="button" class="pg-button">Show all</button>
			</div>
			<h4>Archived <span class="pg-pill pg-pill-success">2</span></h4>
		</div></div>';

	$labels = pg_settings_card_labels($html, array('pgset-ws-calls', 'pgset-ws-templates'));

	pg_assert_same(array('Calls', 'Relay server'), $labels['pgset-ws-calls'], 'the heading without its pill');
	pg_assert_same(array('Channel templates', 'Archived'), $labels['pgset-ws-templates'], 'the heading without its link and button');

	$index = pg_settings_search_index(
		array('workspace_channels' => array('label' => 'Channels', 'sections' => array('pgset-ws-calls' => 'Calls'))),
		array('workspace_channels' => $labels));

	pg_assert_same(array('Relay server'), $index[1]['fields'], 'the card name is not repeated as a field');
}

function test_settings_search_card_labels_skip_a_sentence()
{
	$labels = pg_settings_card_labels('<div id="pgset-x"><label>' . str_repeat('word ', 30) . '</label><label>Short</label></div>', array('pgset-x'));

	pg_assert_same(array('Short'), $labels['pgset-x'], 'a paragraph-long label is not a name');
}

function test_settings_search_index_from_registry_and_labels()
{
	$categories = array(
		'features' => array(
			'label' => 'Features',
			'sections' => array('pgset-features' => 'Feature Options', 'pgset-images' => 'Image Optimization'),
			'keywords' => array('pgset-features' => array('cart', 'prefetch')),
		),
	);

	$index = pg_settings_search_index($categories, array(
		'features' => array('pgset-features' => array('Feature Options', 'Prefetch Menu Links')),
	));

	pg_assert_same(array(
		array('pane' => 'features', 'card' => '', 'title' => 'Features', 'place' => '', 'keys' => array(), 'fields' => array(), 'services' => array()),
		array('pane' => 'features', 'card' => 'pgset-features', 'title' => 'Feature Options', 'place' => 'Features', 'keys' => array('cart', 'prefetch'), 'fields' => array('Prefetch Menu Links'), 'services' => array()),
		array('pane' => 'features', 'card' => 'pgset-images', 'title' => 'Image Optimization', 'place' => 'Features', 'keys' => array(), 'fields' => array(), 'services' => array()),
	), $index, 'a category row, then its cards with their keywords and the labels beside the title');
}

function test_settings_search_index_only_lists_the_registry_sections()
{
	$index = pg_settings_search_index(
		array('appearance' => array('label' => 'Appearance', 'sections' => array('pgset-theme' => 'Theme'), 'keywords' => array())),
		array('appearance' => array('pgset-private-label' => array('Logo'), 'pgset-theme' => array('Acrylic'))));

	pg_assert_same(2, count($index), 'a card the registry left out for this role has no row');
	pg_assert_same(array('Acrylic'), $index[1]['fields'], 'the listed card keeps its labels');
}

function test_settings_search_logo_no_longer_finds_e_invoice()
{
	$lists = settings_search_test_keyword_sources();

	foreach (array('en', 'tr') as $code) {
		pg_assert_false(settings_search_test_palette_hits('logo', settings_search_test_terms($lists['pgset-invoice'], $code)), 'logo on E-Invoice (' . $code . ')');
		pg_assert_true(settings_search_test_palette_hits('logo', settings_search_test_terms($lists['pgset-organization'], $code)), 'logo on Organization (' . $code . ')');
	}
}

function test_settings_search_missed_words_find_their_card()
{
	$lists = settings_search_test_keyword_sources();

	$cases = array(
		'favicon'    => 'pgset-site-icon',
		'kvkk'       => 'pgset-cookies',
		'workspace'  => 'pgset-integration-links',
		'prefetch'   => 'pgset-page-cache',
		'encryption' => 'pgset-encryption',
	);

	foreach ($cases as $query => $section) {
		foreach (array('en', 'tr') as $code) {
			pg_assert_true(settings_search_test_palette_hits($query, settings_search_test_terms($lists[$section], $code)), $query . ' on ' . $section . ' (' . $code . ')');
		}
	}
}

function test_settings_search_the_dialog_draws_headings_and_a_search_box()
{
	$modal = settings_search_test_source('includes/settings/modal.php');

	pg_assert_contains('pg_settings_grouped(', $modal);
	pg_assert_contains('class="pg-sm-group"', $modal);
	pg_assert_contains('id="pg_settings_modal_search"', $modal);
	pg_assert_contains("lang('Search settings')", $modal);

	$pane = settings_search_test_source('settings_pane.php');

	pg_assert_contains('pg_settings_search_build(', $pane);
}

// Runs the dialog's matcher (fold(), wordStarts(), score(), rankHits() of
// backend.src.js) over rows under Node; the titles of the hits in order, or
// null when Node is missing (skipped).
function settings_search_test_rank($rows, $query)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}

	$js = settings_search_test_source('assets/js/backend.src.js');
	$code_js = '';

	foreach (array('fold', 'wordStarts', 'score', 'rankHits') as $name) {
		$start = strpos($js, "\n    function " . $name . '(');
		$end = ($start === false) ? false : strpos($js, "\n    }\n", $start);
		if (!pg_assert_true(($start !== false) && ($end !== false), 'backend.src.js has ' . $name . '()')) {
			return null;
		}
		$code_js .= substr($js, $start, $end - $start + 6) . "\n";
	}

	$code_js .= 'var q = fold(' . json_encode($query) . ').replace(/\s+/g, " ").trim();' . "\n"
		. 'console.log(JSON.stringify(rankHits(' . json_encode($rows) . ', q).map(function (h) { return h.row.title; })));';

	$file = tempnam(sys_get_temp_dir(), 'pgsss');
	file_put_contents($file, $code_js);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
	$res = json_decode(implode("\n", $out), true);

	return is_array($res) ? $res : null;
}

function settings_search_test_row($title, $keys, $fields = array())
{
	return array('pane' => 'p', 'card' => 'c', 'title' => $title, 'place' => 'Place', 'keys' => $keys, 'fields' => $fields);
}

// A card listed earlier whose keyword is only the query's first word no
// longer comes before the card whose field label or keyword is the query.
function test_settings_search_full_field_name_ranks_its_own_card_first()
{
	$rows = array(
		settings_search_test_row('Tarih ve Saat', array('zaman', 'saat dilimi')),
		settings_search_test_row('Yazılım', array('dil', 'sürüm')),
		settings_search_test_row('Kuruluş', array('logo', 'kuruluş')),
		settings_search_test_row('İlgili ekranlar', array('çalışma alanı')),
		settings_search_test_row('Kampanyalar', array('alt bilgi')),
		settings_search_test_row('Google, Microsoft ve Apple ile Giriş', array('google', 'oauth')),
		settings_search_test_row('İmza Zaman Damgası', array('zaman damgası', 'tsa')),
		settings_search_test_row('Site Dilleri', array('diller'), array('Dil Ekle')),
		settings_search_test_row('Özellik Seçenekleri', array('özellik'), array('Çalışma Alanını Etkinleştir')),
		settings_search_test_row('Özel Marka Kimliği', array('private label'), array('Logo URL', 'Alt Bilgi Bağlantısı 1 Etiketi')),
		settings_search_test_row('Google Yorumları', array('google reviews', 'places api')),
	);

	$cases = array(
		'zaman damgası sunucu'          => 'İmza Zaman Damgası',
		'dil ekle'                      => 'Site Dilleri',
		'çalışma alanını etkinleştir'   => 'Özellik Seçenekleri',
		'logo url'                      => 'Özel Marka Kimliği',
		'alt bilgi bağlantısı 1 etiketi' => 'Özel Marka Kimliği',
		'google reviews'                => 'Google Yorumları',
		'ZAMAN DAMGASI SUNUCU'          => 'İmza Zaman Damgası',
	);

	foreach ($cases as $query => $first) {
		$titles = settings_search_test_rank($rows, $query);
		if ($titles === null) {
			return;
		}
		pg_assert_same($first, isset($titles[0]) ? $titles[0] : null, $query . ' finds its own card first');
	}

	// The short keyword still finds its card, after the better hit.
	$titles = settings_search_test_rank($rows, 'logo url');
	pg_assert_true(in_array('Kuruluş', $titles, true), 'logo url still lists the card keyed "logo"');
}

// The order between the ranks that were right stays: a name, then a keyword
// the query starts, then a field label; one rank's exact text comes first.
function test_settings_search_name_still_beats_keyword_and_field()
{
	$rows = array(
		settings_search_test_row('Uyarılar Paneli', array(), array('Önbellek')),
		settings_search_test_row('Hız', array('önbellek ayarları')),
		settings_search_test_row('Önbellek', array()),
	);

	pg_assert_same(array('Önbellek', 'Hız', 'Uyarılar Paneli'), settings_search_test_rank($rows, 'önbellek'), 'name, keyword, field');

	$rows = array(
		settings_search_test_row('A', array('smtp sunucusu')),
		settings_search_test_row('B', array('smtp')),
	);

	pg_assert_same(array('B', 'A'), settings_search_test_rank($rows, 'smtp'), 'an exact keyword before a longer one');
}

function settings_search_test_tool_groups()
{
	return array(
		array('label' => 'Monitoring', 'icon' => 'bi-activity', 'items' => array(
			array('label' => 'Site Log', 'icon' => 'bi-card-list', 'url' => 'view_log.php'),
		)),
		array('label' => 'Empty', 'icon' => 'bi-x', 'items' => array()),
		array('label' => 'Jobs', 'icon' => 'bi-tools', 'items' => array(
			array('label' => 'System Informations', 'icon' => 'bi-info-circle', 'url' => 'si.php', 'target' => '_blank'),
			array('label' => 'Clean Up', 'icon' => 'bi-eraser', 'url' => 'settings_maintenance_scan.php#pgset-tools'),
			array('label' => 'Purge Cache', 'icon' => 'bi-trash3', 'url' => 'purge_cache.php?token=x', 'confirm' => 'Sure?'),
		)),
	);
}

// The System tools row and every tool the reader may open are in the index,
// each with the screen it opens.
function test_settings_search_index_lists_the_system_tools()
{
	$rows = pg_settings_search_tool_rows(settings_search_test_tool_groups(), '/pg/');

	pg_assert_same(5, count($rows), 'the screen and four tools');
	pg_assert_same('System tools', $rows[0]['title']);
	pg_assert_same('/pg/system_tools.php', $rows[0]['url']);
	pg_assert_true(in_array('sistem araçları', $rows[0]['keys'], true), 'the screen keeps its Turkish word');

	pg_assert_same('Site Log', $rows[1]['title']);
	pg_assert_same('/pg/view_log.php', $rows[1]['url']);
	pg_assert_same('System tools › Monitoring', $rows[1]['place']);
	pg_assert_same('', $rows[1]['pane'], 'a tool opens no pane');

	pg_assert_same('_blank', $rows[2]['target'], 'System Informations keeps its new tab');
	pg_assert_same('/pg/system_tools.php', $rows[4]['url'], 'a tool that asks first opens the screen');

	pg_assert_true(in_array('temizle', $rows[3]['keys'], true), 'Clean Up keeps temizle');
	pg_assert_true(!in_array('tem', $rows[3]['keys'], true), 'the palette shorthand tem is left out');
	pg_assert_true(!in_array('sis', $rows[0]['keys'], true), 'the palette shorthand sis is left out');

	pg_assert_same(array(), pg_settings_search_tool_rows(array(array('label' => 'X', 'icon' => 'bi-x', 'items' => array())), '/pg/'), 'no tool, no row');
}

function test_settings_search_build_appends_the_tools_and_hits_link_out()
{
	$search = settings_search_test_source('includes/settings/search.php');

	pg_assert_contains('pg_settings_search_tool_rows(pg_settings_tool_groups($user)', $search);

	$js = settings_search_test_source('assets/js/backend.src.js');

	pg_assert_contains('if (hit.row.url) {', $js);
	pg_assert_contains("\$(el).on('click', 'button.pg-sm-hit'", $js);

	$panel = settings_search_test_source('includes/panel/search.php');

	pg_assert_contains('pg_settings_tool_keys()', $panel);
	pg_assert_true(strpos($panel, 'function pg_panel_search_tool_keys(') === false, 'one list of tool words, in the registry');
}

// Every card's Turkish keyword list keeps its English terms: an operator
// types "private label" or "audit" whatever the panel language.
function test_settings_search_turkish_keywords_keep_the_english_terms()
{
	foreach (settings_search_test_keyword_sources() as $section => $sources) {
		$english = settings_search_test_terms($sources, 'en');
		$turkish = settings_search_test_terms($sources, 'tr');

		pg_assert_same(array(), array_values(array_diff($english, $turkish)), $section . ' keeps its English terms in Turkish');
	}

	$terms = settings_search_test_terms(settings_search_test_keyword_sources()['pgset-private-label'], 'tr');

	foreach (array('private label', 'white label', 'özel etiket') as $query) {
		pg_assert_true(settings_search_test_palette_hits($query, $terms), $query . ' finds Private Label Branding in Turkish');
	}
}

// A service typed in the search finds the card or tool its setting lives on
// (the registry of outside services): the dialog ranks the names after
// every other match, the palette takes them as keywords.
function test_settings_search_finds_a_service_by_its_name()
{
	$index = pg_settings_search_index(
		array('contact' => array('label' => 'Communication', 'sections' => array('pgset-sms' => 'SMS'), 'keywords' => array('pgset-sms' => array('sms')))),
		array());

	pg_assert_same(array('sms'), $index[1]['keys'], 'the card keeps its own words');
	pg_assert_true(in_array('netgsm', $index[1]['services'], true), 'Netgsm finds the SMS card');

	$mail = pg_settings_search_index(
		array('email' => array('label' => 'E-mail', 'sections' => array('pgset-mail-system' => 'How e-mail leaves'), 'keywords' => array('pgset-mail-system' => array('smtp')))),
		array());

	pg_assert_true(in_array('postmark', $mail[1]['services'], true), 'Postmark finds How e-mail leaves, where its way is chosen');

	$rows = pg_settings_search_tool_rows(array(array('label' => 'Connections', 'icon' => 'bi-plug', 'items' => array(
		array('label' => 'Marketplaces', 'icon' => 'bi-buildings', 'url' => 'marketplace_settings.php'),
	))), '/pg/');

	pg_assert_true(in_array('trendyol', $rows[1]['services'], true), 'Trendyol finds Marketplaces in the dialog');
	pg_assert_same(array(), $rows[0]['services'], 'the System tools row holds no service');

	$actions = pg_panel_search_tool_actions(array(array('label' => 'Connections', 'icon' => 'bi-plug', 'items' => array(
		array('label' => 'Marketplaces', 'icon' => 'bi-buildings', 'url' => 'marketplace_settings.php'),
	))), '/pg', array());

	pg_assert_true(in_array('trendyol', $actions[1]['keys'], true), 'Trendyol finds Marketplaces in the palette');
	pg_assert_same(count($actions[1]['keys']), count(array_unique($actions[1]['keys'])), 'no word twice');

	pg_assert_contains("pg_connections_place_words(\n                        '#settings/' . \$settings_key", settings_search_test_source('includes/panel/search.php'), 'the palette\'s cards gain the names too');
}

// The search rows of every card and System tools screen, as the dialog's
// index holds them, without or with the names of the outside services each
// place holds ('services'; the palette merges them into its keywords). Card
// titles are their ids; keywords are the English sources.
function settings_search_test_service_rows($with_services)
{
	$source = settings_search_test_source('includes/settings/registry.php');
	$lists = settings_search_test_keyword_sources();
	$rows = array();

	preg_match_all("/\n        '([a-z_]+)' => array\(\n            'label'.*?'sections' => array\((.*?)\n            \),/s", $source, $match);

	foreach ($match[1] as $i => $category) {
		preg_match_all("/'(pgset-[a-z0-9-]+)'/", $match[2][$i], $ids);

		foreach ($ids[1] as $id) {
			$row = settings_search_test_row($id, isset($lists[$id]) ? settings_search_test_terms($lists[$id], 'en') : array());

			if ($with_services) {
				$row['services'] = pg_connections_place_services('#settings/' . $category . '/' . $id);
			}

			$rows[] = $row;
		}
	}

	foreach (pg_settings_tool_keys() as $script => $words) {
		$row = settings_search_test_row($script, $words);

		if ($with_services) {
			$row['services'] = pg_connections_place_services($script);
		}

		$rows[] = $row;
	}

	return $rows;
}

// The titles of the hits the dialog shows (its first 30) for each query, in
// one Node run; null when Node is missing (skipped).
function settings_search_test_shown_hits($rows, $queries)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}

	$js = settings_search_test_source('assets/js/backend.src.js');
	$code_js = '';

	foreach (array('fold', 'wordStarts', 'score', 'rankHits') as $name) {
		$start = strpos($js, "\n    function " . $name . '(');
		$end = strpos($js, "\n    }\n", $start);
		$code_js .= substr($js, $start, $end - $start + 6) . "\n";
	}

	$code_js .= 'var rows = ' . json_encode($rows) . ', out = {};' . "\n"
		. json_encode(array_values($queries)) . '.forEach(function (raw) {'
		. ' var q = fold(raw).replace(/\s+/g, " ").trim();'
		. ' out[raw] = rankHits(rows, q).slice(0, 30).map(function (h) { return h.row.title; }); });' . "\n"
		. 'console.log(JSON.stringify(out));';

	$file = tempnam(sys_get_temp_dir(), 'pgsss');
	file_put_contents($file, $code_js);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
	$res = json_decode(implode("\n", $out), true);

	return is_array($res) ? $res : null;
}

// The queries the service names could disturb: every name, its first two
// and three letters, and every word a card or tool already answered to.
function settings_search_test_service_queries()
{
	$queries = array();

	foreach (pg_connections_place_keys() as $names) {
		foreach ($names as $name) {
			$queries[$name] = true;
			$queries[mb_substr($name, 0, 2, 'UTF-8')] = true;
			$queries[mb_substr($name, 0, 3, 'UTF-8')] = true;
		}
	}

	foreach (settings_search_test_service_rows(false) as $row) {
		foreach ($row['keys'] as $key) {
			$queries[(string) $key] = true;
		}
	}

	return array_map('strval', array_keys($queries));
}

// The service names only add: every card or tool the dialog showed for a
// query before it still shows (within its first 30), and the palette, which
// keeps every action one of whose keys matches, keeps every earlier match.
function test_settings_search_service_names_keep_every_earlier_hit()
{
	$queries = settings_search_test_service_queries();
	$before = settings_search_test_shown_hits(settings_search_test_service_rows(false), $queries);
	$after = settings_search_test_shown_hits(settings_search_test_service_rows(true), $queries);

	if (($before === null) || ($after === null)) {
		return;
	}

	$lost = array();

	foreach ($queries as $query) {
		foreach (array_diff($before[$query], $after[$query]) as $title) {
			$lost[] = $query . ' → ' . $title;
		}
	}

	pg_assert_same(array(), $lost, 'the dialog keeps every earlier hit');
	pg_assert_true(in_array('pgset-ws-agents', $after['deepseek'], true) && !in_array('pgset-ws-agents', $before['deepseek'], true), 'deepseek newly finds the Agents card');
	pg_assert_same(array(), $before['deepseek'], 'deepseek found nothing before');

	$lost = array();
	$old = settings_search_test_service_rows(false);
	$new = settings_search_test_service_rows(true);

	foreach ($queries as $query) {
		foreach ($old as $i => $row) {
			$palette = array_merge($new[$i]['keys'], isset($new[$i]['services']) ? $new[$i]['services'] : array());

			if (settings_search_test_palette_hits($query, $row['keys']) && !settings_search_test_palette_hits($query, $palette)) {
				$lost[] = $query . ' → ' . $row['title'];
			}
		}
	}

	pg_assert_same(array(), $lost, 'the palette keeps every earlier hit');
}

// A hit found by a field's label names that label; the dialog finds it among
// the card's labels the way pg_settings_card_labels() read them (spaces
// folded, no trailing colon or star, case and Turkish letters folded), so it
// can bring that field into view instead of leaving it below the card's top.
function test_settings_search_hit_finds_its_field_label_in_the_card()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return;
	}

	$js = settings_search_test_source('assets/js/backend.src.js');
	$code_js = '';

	foreach (array('fold', 'labelText', 'labelAt') as $name) {
		$start = strpos($js, "\n    function " . $name . '(');
		$end = ($start === false) ? false : strpos($js, "\n    }\n", $start);
		if (!pg_assert_true(($start !== false) && ($end !== false), 'backend.src.js has ' . $name . '()')) {
			return;
		}
		$code_js .= substr($js, $start, $end - $start + 6) . "\n";
	}

	$texts = array("Ad ve adres", "Kuruluş  Adı", "Kuruluş Posta\n Kodu:", "IBAN *", "İzleme kodu");
	$cases = array(
		array('Kuruluş Posta Kodu', 2),
		array('kurulus adi', 1),
		array('IBAN', 3),
		array('izleme kodu', 4),
		array('Posta Kodu', -1),
		array('', -1),
	);

	$code_js .= 'var texts = ' . json_encode($texts) . ';' . "\n"
		. 'console.log(JSON.stringify(' . json_encode(array_column($cases, 0)) . '.map(function (f) { return labelAt(texts, f); })));';

	$file = tempnam(sys_get_temp_dir(), 'pgssf');
	file_put_contents($file, $code_js);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
	pg_assert_same(array_column($cases, 1), json_decode(implode("\n", $out), true), 'each field finds its own label, a part of one finds none');
}
