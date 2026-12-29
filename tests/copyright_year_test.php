<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the living year of a copyright line: a page made from a ready
 * design keeps it as a marked year (pg_year_mark()), and every drawing and
 * every answered page brings it to the year of the day (pg_year_live(),
 * includes/fn/page_facts.php; _sdYearLive() in the editor).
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

function copyright_year_mark($year, $words = null)
{
	return '<span data-pg-year="' . $year . '">' . ($words === null ? $year : $words) . '</span>';
}

function copyright_year_node($text, $content_type = 'paragraph', $type = 'content')
{
	return array('type' => $type, 'props' => array('contentType' => $content_type, 'tag' => 'span', 'text' => $text), 'children' => array());
}

// Only a year that follows ©, in a text printed as markup, is marked.
function test_copyright_year_is_marked_when_a_design_is_filled()
{
	$vars = array('year' => '2026', 'site_name' => 'Fish &amp; Co', 'pages' => array());
	$m = copyright_year_mark(2026);

	foreach (array(
		'© {{year}} {{site_name}}'      => '© ' . $m . ' Fish &amp; Co',
		'&copy; {{year}}'               => '&copy; ' . $m,
		'©{{year}}'                     => '©' . $m,
		'© 2019–{{year}} Site'          => '© 2019–' . $m . ' Site',
		'© 2019 - {{year}}'             => '© 2019 - ' . $m,
		'© 2019&ndash;{{year}}'         => '© 2019&ndash;' . $m,
		'Reviewed in {{year}}.'         => 'Reviewed in 2026.',
		'© Site. Founded in {{year}}'   => '© Site. Founded in 2026',
	) as $text => $filled) {
		$node = _pg_tpl_fill(copyright_year_node($text), $vars);
		pg_assert_same($filled, $node['props']['text'], $text);
	}

	$tree = _pg_tpl_fill(array('type' => 'root', 'props' => array(), 'children' => array(copyright_year_node('© {{year}}', 'span'))), $vars);
	pg_assert_same('© ' . $m, $tree['children'][0]['props']['text'], 'a node inside a tree');

	$semantic = _pg_tpl_fill(copyright_year_node('© {{year}}', '', 'semantic'), $vars);
	pg_assert_same('© 2026', $semantic['props']['text'], 'a text printed escaped keeps digits');

	$image = _pg_tpl_fill(array('type' => 'content', 'props' => array('contentType' => 'image', 'alt' => '© {{year}}'), 'children' => array()), $vars);
	pg_assert_same('© 2026', $image['props']['alt'], 'an attribute keeps digits');
}

function test_copyright_year_is_the_year_it_is_read()
{
	$line = '© ' . copyright_year_mark(2026) . ' Site';

	pg_assert_same('© ' . copyright_year_mark(2027) . ' Site', pg_year_live($line, true, 2027), 'a drawing keeps the mark');
	pg_assert_same('© 2027 Site', pg_year_live($line, false, 2027), 'a page prints digits alone');
	pg_assert_same('© 2026 Site', pg_year_live($line, false, 2026));
	pg_assert_same('© 2028 Site', pg_year_live(pg_year_live($line, true, 2027), false, 2028), 'renewed again a year later');
	pg_assert_same('no mark 2026', pg_year_live('no mark 2026', false, 2027));

	// What a person typed.
	pg_assert_same('© 2024 Site', pg_year_live('© ' . copyright_year_mark(2026, '2024') . ' Site', false, 2027), 'typed over');
	pg_assert_same('© 2024 Site', pg_year_live('© ' . copyright_year_mark(2026, '2024') . ' Site', true, 2027), 'typed over, in a drawing');
	pg_assert_same('© 2019–2027', pg_year_live('© ' . copyright_year_mark(2026, '2019–2026'), false, 2027), 'a first year typed before it');
	pg_assert_same('© 2026–2027', pg_year_live('© ' . copyright_year_mark(2026, '2026–2026'), false, 2027), 'the last of two');
	pg_assert_same('© 20261', pg_year_live('© ' . copyright_year_mark(2026, '20261'), false, 2027), 'not inside a longer number');
	pg_assert_same('© <b title="2026">2027</b>', pg_year_live('© ' . copyright_year_mark(2026, '<b title="2026">2026</b>'), false, 2027), 'made bold');
	pg_assert_same('© <span class="x" style="color:red">2027</span>', pg_year_live('© <span class="x" data-pg-year="2026" style="color:red">2026</span>', false, 2027), 'its own look stays');
	pg_assert_same('', pg_year_live(copyright_year_mark(2026, ''), false, 2027));

	// Two lines on one page, a broken mark.
	pg_assert_same('2027<p>a</p>2027', pg_year_live(copyright_year_mark(2025) . '<p>a</p>' . copyright_year_mark(2026), false, 2027));
	pg_assert_same('<span data-pg-year="x">2026</span>', pg_year_live('<span data-pg-year="x">2026</span>', false, 2027));
}

// The last evening of a year and the first half hour of the next, by the
// site's own zone.
function test_copyright_year_turns_at_the_sites_midnight()
{
	$before = date_default_timezone_get();
	$line = '© ' . copyright_year_mark(2000);

	foreach (array('Europe/Istanbul', 'America/New_York') as $zone) {
		date_default_timezone_set($zone);
		pg_assert_same('© ' . date('Y'), pg_year_live($line, false), $zone);
		// A copy kept on 31 December ends with the year.
		$evening = (new DateTime('2026-12-31 23:59:00', new DateTimeZone($zone)))->getTimestamp();
		pg_assert_same('2027-01-01 00:00:00', date('Y-m-d H:i:s', pg_page_cache_day_end($evening)), $zone);
	}

	date_default_timezone_set($before);
}

// The renderer: the stored body holds this year and its mark; the page pass
// takes the mark off.
function test_copyright_year_through_the_renderer()
{
	foreach (array('paragraph', 'heading', 'span', 'link', 'text') as $kind) {
		$html = _render_tree_node(copyright_year_node('© ' . copyright_year_mark(2019) . ' Site', $kind));
		pg_assert_contains('© ' . copyright_year_mark(date('Y')) . ' Site', $html, $kind);
		pg_assert_contains('© ' . date('Y') . ' Site', pg_page_facts_apply($html), $kind);
		pg_assert_same(false, strpos(pg_page_facts_apply($html), 'data-pg-year'), $kind);
	}

	// A bound component or pop-up is finished by its own pass.
	pg_assert_same('<p>© ' . date('Y') . '</p>', pg_common_region_component_finish('<p>© ' . copyright_year_mark(2019) . '</p>'));

	// The page's own pass is asked for when nothing but a year needs it.
	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');
	pg_assert_contains("strpos(\$content, 'data-pg-year') !== false) {\n        \$content = pg_page_facts_apply(", $page);
}

// Saving a design as a template: a mark stays, plain digits become the
// placeholder, a first year stays.
function test_copyright_year_survives_a_template_made_from_a_design()
{
	$ctx = array('year' => '2026');
	$line = '© ' . copyright_year_mark(2026) . ' Site';

	pg_assert_same($line, pg_dtc_tokenize_string($line, $ctx));
	pg_assert_same('© {{year}} Site', pg_dtc_tokenize_string('© 2026 Site', $ctx));
	pg_assert_same('© 2019–{{year}} Site', pg_dtc_tokenize_string('© 2019–2026 Site', $ctx));
	pg_assert_same('© 2019 Site', pg_dtc_tokenize_string('© 2019 Site', $ctx));
}

// The two cleaners of inline markup let the mark through.
function test_copyright_year_passes_the_cleaners()
{
	$line = '© ' . copyright_year_mark(2026) . ' Site';

	pg_assert_same($line, pg_tr_clean_inline($line), 'a translation');
	require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
	$dropped = array();
	pg_assert_same($line, pg_design_ai_clean_inline($line, $dropped), 'the design assistant');
}

// Every shipped page or mail line "© {{year}}" stands where it is marked.
function test_copyright_year_no_shipped_line_is_left_as_digits()
{
	$files = array_merge(glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*/*.php'));
	$seen = 0;

	foreach ($files as $file) {
		foreach (preg_grep('/©[^\'"]*\{\{year\}\}/u', file($file)) as $n => $row) {
			$seen++;
			pg_assert_same(1, preg_match('/\$(para|text|p)\(|\'type\' => \'content\'/', $row), basename($file) . ':' . ($n + 1) . ' ' . trim($row));
		}
	}

	pg_assert_same(true, $seen > 10, 'lines were read');
}

// The editor's twin answers as the server does.
function test_copyright_year_in_the_editor()
{
	if (!function_exists('exec')) {
		return;
	}

	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return;
	}

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$start = strpos($js, 'function _sdYearLive(');
	pg_assert_same(true, $start !== false);
	$function = substr($js, $start, strpos($js, "\n    }\n", $start) + 6 - $start);
	$cases = array(
		'© ' . copyright_year_mark(2026) . ' Site',
		'© ' . copyright_year_mark(2026, '2024'),
		'© ' . copyright_year_mark(2026, '2019–2026'),
		'© ' . copyright_year_mark(2026, '2026–2026'),
		'© ' . copyright_year_mark(2026, '20261'),
		'© ' . copyright_year_mark(2026, '<b title="2026">2026</b>'),
		'© <span class="x" data-pg-year="2026" style="color:red">2026</span>',
		'© <span class="x" data-pg-year="2026">2024</span>',
		copyright_year_mark(2025) . '<p>a</p>' . copyright_year_mark(2026),
		copyright_year_mark(2026, ''),
		'plain 2026',
	);
	$file = tempnam(sys_get_temp_dir(), 'pgyear');
	file_put_contents($file, $function . "\nconsole.log(JSON.stringify(" . json_encode($cases) . '.map(function (t) { return _sdYearLive(t, 2027); })));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	unlink($file);
	pg_assert_same(0, $status, implode("\n", $out));

	foreach ((array) json_decode(implode('', $out), true) as $i => $answer) {
		pg_assert_same(pg_year_live($cases[$i], true, 2027), $answer, $cases[$i]);
	}
}

// The readers of a stored tree name the year of the day, and reading
// changes nothing in it.
function test_copyright_year_for_the_readers_of_a_stored_page()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_page_text.php');
	$stored = '© ' . copyright_year_mark(2019) . ' Site';
	$tree = pg_design_ai_tree(array('type' => 'root', '_id' => 'sd_1', 'props' => array(), 'children' => array(copyright_year_node($stored))));
	$now = '© ' . date('Y') . ' Site';

	pg_assert_same($stored, $tree['children'][0]['props']['text'], 'loading a tree keeps the stored text');
	$plain = pg_tree_search_plain_text($tree);
	pg_assert_contains(date('Y') . ' Site', $plain, 'plain text');
	pg_assert_same(false, strpos($plain, '2019'));
	$range = $tree;
	$range['children'][0]['props']['text'] = '© 2015–' . copyright_year_mark(2019) . ' Site';
	pg_assert_same('© 2015–' . date('Y') . ' Site', trim(pg_tree_search_plain_text($range)), 'the mark leaves no space in a range');
	pg_assert_same('© 2015–' . date('Y') . ' Site', pg_design_ai_plain_text($range['children'][0]['props']['text']));
	pg_assert_same($now, ws_assist_pt_show(array('a' => $stored)), 'a proposed change as a line');

	$view = pg_design_ai_view($tree);
	pg_assert_contains($now, json_encode($view['outline'], JSON_UNESCAPED_UNICODE), 'the outline');
	pg_assert_contains('© ' . copyright_year_mark(date('Y')) . ' Site', $view['html'], 'the page as HTML');

	// The same HTML handed back is no change; new words are.
	$dropped = array();
	$used = array();
	$id = $tree['children'][0]['_id'];
	$index = array($id => $tree['children'][0]);
	$back = pg_design_ai_html_nodes($view['html'], $index, $dropped, $used);
	pg_assert_contains(json_encode($stored), json_encode($back), 'handed back as it was read');
	$back = pg_design_ai_html_nodes(str_replace('Site', 'Shop', $view['html']), $index, $dropped, $used);
	pg_assert_contains(json_encode('© ' . copyright_year_mark(date('Y')) . ' Shop'), json_encode($back), 'other words');
}
