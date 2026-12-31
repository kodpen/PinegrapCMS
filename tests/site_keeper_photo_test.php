<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a free photo in a run of the Site keeper
 * (includes/workspace/site_keeper_photo.php): what the run is told of one,
 * the number that stands for it, the Content rules that keep photos away,
 * and where a stranger's words about it may not come.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_photo.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/stopped_patterns.php');

// Every text of a photo's record a person outside writes, each with a mark.
function site_keeper_photo_record($over = array())
{
	return $over + array('id' => 'openverse:1', 'title' => 'TITLE-MARK', 'creator' => 'CREATOR-MARK', 'creatorUrl' => 'https://a.example/MARK', 'license' => 'cc0', 'licenseUrl' => 'https://b.example/MARK',
		'page' => 'https://c.example/MARK', 'thumb' => 'https://api.openverse.org/MARK', 'full' => 'https://api.openverse.org/MARK', 'width' => 1600, 'height' => 900, 'source' => 'openverse',
		'sourceName' => 'SOURCE-MARK', 'licenseName' => 'LICENCE-MARK', 'description' => 'TEXT-MARK', 'tags' => array('TAG-MARK'), 'creditRequired' => false);
}

function test_site_keeper_photo_is_told_as_number_size_and_licence()
{
	$told = ws_keeper_photo_told(3, site_keeper_photo_record());
	pg_assert_same(array('photo' => 3, 'width' => 1600, 'height' => 900, 'license' => 'CC0'), $told);
	pg_assert_same(false, strpos(json_encode($told), 'MARK'));

	// The sizes and the licence are a stranger's as well.
	$odd = ws_keeper_photo_told('4 MARK', site_keeper_photo_record(array('width' => '20 MARK', 'height' => array('MARK'), 'license' => 'MARK')));
	pg_assert_same(false, strpos(json_encode($odd), 'MARK'));
	pg_assert_same('', $odd['license']);

	pg_assert_same('Pixabay', ws_keeper_photo_licence(site_keeper_photo_record(array('source' => 'pixabay', 'license' => 'MARK'))));
	pg_assert_same('Public domain', ws_keeper_photo_licence(site_keeper_photo_record(array('license' => 'PDM'))));
	pg_assert_same('', ws_keeper_photo_licence(site_keeper_photo_record(array('creditRequired' => true))), 'one that needs its credit beside it');
}

function test_site_keeper_photo_keeps_its_number()
{
	$first = ws_keeper_photo_numbered(array(), array(array('id' => 'a'), array('id' => 'b')), 'lamp');
	pg_assert_same(array(1, 2), $first['numbers']);
	$next = ws_keeper_photo_numbered($first['finds'], array(array('id' => 'b'), array('id' => 'c')), 'desk');
	pg_assert_same(array(2, 3), $next['numbers']);
	pg_assert_same(array('id' => 'b', 'q' => 'lamp'), $next['finds'][2]);

	$many = array_map(function ($n) { return array('id' => 'x' . $n); }, range(1, WS_KEEPER_PHOTO_FINDS + 5));
	$kept = ws_keeper_photo_numbered($next['finds'], $many, 'lamp');
	pg_assert_same(WS_KEEPER_PHOTO_FINDS, count($kept['finds']));
	pg_assert_same('x' . (WS_KEEPER_PHOTO_FINDS + 5), $kept['finds'][max($kept['numbers'])]['id'], 'the numbers stay when the oldest go');
}

function test_site_keeper_photo_and_the_content_rules()
{
	$closed = array('Covers are drawn.', 'Every cover image is an illustration in our two colours.', "Tone: calm.\nNever use stock photos.", 'No photos.', 'Use drawings, not photos.', 'Kapak görselleri çizimdir.',
		'KAPAKLAR ÇİZİLİR.', 'Yazılarda fotoğraf kullanılmaz.', 'Fotoğraf kullanma.', 'Titelbilder werden gezeichnet.', 'Keine Fotos.', 'Les couvertures sont dessinées.', 'Pas de photos.', 'Las portadas son ilustraciones.', 'No use fotos.');
	$open = array('', 'Write short sentences.', 'Covers are photos, never drawings.', 'Kapaklarda fotoğraf kullan.', 'A photo tells more than words.', 'Name the source of every picture.', 'Do not make up figures.', 'Kapaklar fotoğraf olsun, çizim değil.', 'Bilder sind Fotos, keine Zeichnungen.');

	foreach ($closed as $rules) {
		pg_assert_same(true, ws_keeper_photo_ruled_out($rules), $rules);
	}

	foreach ($open as $rules) {
		pg_assert_same(false, ws_keeper_photo_ruled_out($rules), $rules);
	}
}

function test_site_keeper_photo_credit_is_one_line_of_plain_text()
{
	$name = ws_keeper_photo_credit(array('creator' => "<b>Maria</b>\n(https://evil.example/x)", 'license' => 'cc0'));
	pg_assert_same(array('creator' => 'Maria', 'license' => 'cc0'), $name);
	pg_assert_same('', ws_keeper_photo_credit(array('creator' => 'look at evil.example now'))['creator']);
	pg_assert_same(WS_KEEPER_PHOTO_AUTHOR, mb_strlen(ws_keeper_photo_credit(array('creator' => str_repeat('ab ', 90)))['creator']));
}

function test_site_keeper_photo_goes_nowhere_else()
{
	$job = array('id' => 7, 'actor_id' => PG_SITE_KEEPER_ID);
	pg_assert_true(ws_keeper_photo_call_refused($job, 'place_photo', array('id' => '3')) !== '');
	pg_assert_true(ws_keeper_photo_call_refused($job, 'edit_canvas', array('operations' => array(array('op' => 'add', 'type' => 'text'), array('op' => 'add', 'type' => ' Photo ', 'id' => '3')))) !== '');
	pg_assert_same('', ws_keeper_photo_call_refused($job, 'edit_canvas', array('operations' => array(array('op' => 'add', 'type' => 'text')))));
	pg_assert_same('', ws_keeper_photo_call_refused($job, 'propose_record', array('files' => array('Cover' => array('source' => 'openverse', 'id' => '3')))));
	pg_assert_contains('ws_keeper_photo_call_refused($job, $name, (array) $args)', pg_test_function_source('ws_keeper_call_refused'));

	// A file's description holds the author's name.
	pg_assert_same(array('data' => array(array('id' => 1, 'name' => 'a.jpg'))), ws_keeper_photo_unnamed(array('data' => array(array('id' => 1, 'name' => 'a.jpg', 'description' => 'MARK')))));
	pg_assert_same(true, ws_keeper_photo_reads_files('read_site', array('kind' => 'files')));
	pg_assert_same(true, ws_keeper_photo_reads_files('read_record', array('type' => 'File')));
	pg_assert_same(false, ws_keeper_photo_reads_files('read_site', array('kind' => 'products')));
	pg_assert_contains('ws_keeper_photo_unnamed(', pg_test_function_source('ws_keeper_answer_of'));
	pg_assert_contains('ws_keeper_photo_unnamed(', pg_test_function_source('ws_keeper_outside_least'));
}

// In a process of its own: the site's address is a constant there.
function test_site_keeper_photo_is_shown_in_the_mail()
{
	$out = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
foreach (array('URL_SCHEME' => 'https://', 'HOSTNAME_SETTING' => 'shop.example', 'PATH' => '/', 'SOFTWARE_DIRECTORY' => 'pinegrap') as $name => $value) {
	define($name, $value);
}
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_guest_page_html_attrs() { return 'lang="en"'; }
require $pg_dir . '/includes/workspace/site_keeper_report.php';
require $pg_dir . '/includes/workspace/site_keeper_report_made.php';
$one = array('type' => 'form', 'id' => 5, 'where' => 'Blog', 'title' => 'Lamps', 'url' => 'https://site.example/lamps', 'run' => 0, 'at' => 0, 'sources' => array(), 'unseen' => '', 'alone' => true, 'state' => 'live');
$photo = array('url' => 'https://site.example/lamp.jpg', 'alt' => 'desk "lamp"', 'credit' => 'Photo by <Maria>');
echo json_encode(array(
	ws_keeper_report_html('Report', ws_keeper_made_parts(array($one + array('photos' => array($photo)))), false),
	ws_keeper_report_html('Report', ws_keeper_made_parts(array($one)), false),
));
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(false, isset($out['error']), substr((string) ($out['error'] ?? ''), 0, 600));
	pg_assert_contains('<img src="https://site.example/lamp.jpg" alt="desk &quot;lamp&quot;"', $out[0]);
	pg_assert_contains('Photo by &lt;Maria&gt;', $out[0]);
	pg_assert_contains('Its picture is a free photo no person has looked at yet. See whether it suits the site:', $out[0]);
	pg_assert_same(false, strpos($out[1], '<img'));
}

// Content rules that could not be read to their end leave no photo.
function test_site_keeper_photo_waits_for_rules_that_cannot_be_read()
{
	$long = 'Write short sentences and name no ' . str_repeat('a', 3900) . ' beside a photo.';

	foreach (array('a broken text' => array("Write short sentences.\xC3", null), 'a long text' => array($long, 1000), 'at once' => array('Write short sentences.', 0)) as $what => $case) {
		$read = null;
		$ask = function () use ($case, &$read) {
			return ws_keeper_photo_ruled_out($case[0], $read);
		};
		pg_assert_same(true, ($case[1] === null) ? $ask() : pg_test_patterns_stopped($ask, $case[1]), $what);
		pg_assert_same(false, $read, $what);
	}

	foreach (array('' => false, 'Write short sentences.' => false, 'No photos.' => true) as $rules => $closed) {
		$read = null;
		pg_assert_same($closed, ws_keeper_photo_ruled_out($rules, $read), $rules);
		pg_assert_same(true, $read, $rules);
	}
}

function test_site_keeper_photo_tells_the_run_why_none_is_taken()
{
	eval('namespace PgKeeperPhotoTest; class R { public static $rules = ""; } function ws_keeper_outside_is($job) { return false; } function ws_content_rules() { return R::$rules; }
		function ws_keeper_photo_ruled_out($rules, &$read = null) { return \ws_keeper_photo_ruled_out($rules, $read); } '
		. preg_replace('/^\s*require_once\(.*$/m', '', pg_test_function_source('ws_keeper_photo_closed')));
	$closed = function ($rules) {
		\PgKeeperPhotoTest\R::$rules = $rules;

		return \PgKeeperPhotoTest\ws_keeper_photo_closed(array('id' => 1));
	};
	pg_assert_same('', $closed('Write short sentences.'));
	pg_assert_contains('ask for drawn pictures', $closed('No photos.'));
	pg_assert_contains('could not be read', $closed("Write short sentences.\xC3"));
}
