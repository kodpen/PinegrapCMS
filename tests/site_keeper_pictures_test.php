<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pictures the Site keeper's second check is given, and those
 * that wait for a person (includes/workspace/site_keeper_pictures.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_pictures.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/function_text.php');

function site_keeper_pictures_test_doc($layers, $more = array())
{
	return array('v' => 1, 'artboard' => array('width' => 100, 'height' => 100), 'layers' => $layers) + $more;
}

function site_keeper_pictures_test_text($text, $more = array())
{
	return $more + array('id' => 'l1', 'type' => 'text', 'text' => $text, 'x' => 0, 'y' => 0, 'w' => 50, 'h' => 20);
}

// The check reads what a visitor reads, whether a translation has use of it or not.
function test_site_keeper_pictures_every_word()
{
	$doc = site_keeper_pictures_test_doc(array(
		site_keeper_pictures_test_text('Open today'),
		site_keeper_pictures_test_text('12'),
		site_keeper_pictures_test_text('AB-12', array('id' => '')),
		site_keeper_pictures_test_text('Far away', array('x' => 5000)),
		site_keeper_pictures_test_text(7),
		site_keeper_pictures_test_text(' '),
		site_keeper_pictures_test_text('Not shown', array('hidden' => true)),
		array('type' => 'sticker', 'label' => 'NEW'),
		array('type' => 'glyph', 'set' => 'emoji', 'code' => 9749),
		array('type' => 'glyph', 'set' => 'bi', 'code' => ws_canvas_write_icon('1-circle')),
		array('type' => 'rect'),
	));

	pg_assert_same(array('Open today', '12', 'AB-12', 'Far away', '7', 'NEW', '☕', 'icon: 1-circle'), ws_keeper_picture_words($doc));
	pg_assert_same(array(), ws_keeper_picture_words(null));
	pg_assert_false(ws_keeper_picture_unread($doc), 'all of it is text');
}

function test_site_keeper_pictures_given()
{
	$doc = site_keeper_pictures_test_doc(array(site_keeper_pictures_test_text('12')));
	pg_assert_same(array('as drawn' => array('12'), 'de' => array('Zwölf'), 'file name' => array('cover.png'), 'alternative text' => array('A cover')),
		ws_keeper_picture_given(array('id' => 'm1', 'file_id' => 5, 'name' => 'cover.png', 'alt' => ' A cover ', 'words_in' => array('de' => array('12' => 'Zwölf'))), $doc));

	$photo = array('id' => 'p1', 'photo' => 'x', 'alt' => 'harbour', 'title' => 'harbour', 'credit' => array('creator' => 'Somebody'));
	pg_assert_same(array('alternative text' => array('harbour')), ws_keeper_picture_given($photo + array('apart' => 1), null), 'the words it looked for, never the author');
	pg_assert_same(array(), ws_keeper_picture_given($photo, null), 'a title of the source\'s is a stranger\'s');
}

function test_site_keeper_pictures_unread()
{
	$svg = function ($markup) { return array('type' => 'svg', 'markup' => $markup); };
	$unread = function ($layers, $more = array()) { return ws_keeper_picture_unread(site_keeper_pictures_test_doc($layers, $more)); };

	foreach (array('text', 'rect', 'ellipse', 'line', 'arrow', 'pen', 'path', 'triangle', 'polygon', 'star', 'bubble', 'sticker') as $type) {
		pg_assert_false($unread(array(array('type' => $type))), $type);
	}

	foreach (array('image', 'frame', 'data', 'video', 'something new', null) as $type) {
		pg_assert_true($unread(array(array('type' => $type))), (string) $type . ' cannot be read');
	}

	pg_assert_true(ws_keeper_picture_unread(null), 'a picture without its document');
	pg_assert_true(ws_keeper_picture_unread(array('v' => 1)), 'nor with one of no layers');
	pg_assert_true($unread(array(), array('source' => array('id' => 1))), 'drawn over a photo');
	pg_assert_true($unread(array(array('type' => 'rect', 'fill' => array('src' => '/a.png')))), 'a picture in a shape');
	pg_assert_true($unread(array(array('type' => 'glyph', 'set' => 'bi', 'code' => 1))), 'an icon nobody can name');
	pg_assert_false($unread(array(array('type' => 'image', 'hidden' => true))), 'what is hidden is not shown');

	pg_assert_false($unread(array($svg('<g fill="url(#a)"><path d="M0 0h9"/><use xlink:href="#b"/></g>')), array('svgDefs' => '<defs><linearGradient id="a"><stop offset="0"/></linearGradient><circle id="b" r="3"/></defs>')), 'shapes alone');
	pg_assert_false($unread(array($svg('<svg xmlns="http://www.w3.org/2000/svg"><style>.a{fill:url(#a)}</style><filter id="f"><feGaussianBlur stdDeviation="2"/></filter><path class="a" d="M0 0h9"/></svg>'))));

	foreach (array('<text>12</text>', '<g><text><textPath href="#a">12</textPath></text></g>', '<image href="#a"/>', '<foreignObject><p>12</p></foreignObject>', '<use href="other.svg#a"/>', '<filter><feImage href="#a"/></filter>',
		'<path style="fill:url(a.png)" d="M0 0h9"/>', '<style>@import "a.css";</style>', '<g>', '<!DOCTYPE svg><svg/>') as $markup) {
		pg_assert_true($unread(array($svg($markup))), $markup);
		pg_assert_true($unread(array(), array('svgDefs' => $markup)), 'as a definition: ' . $markup);
	}

	pg_assert_true($unread(array(array('type' => 'svg'))));
}

// What let a photo or a source's picture in stands; everything else is asked.
function test_site_keeper_pictures_wait()
{
	pg_assert_true(ws_keeper_picture_waits(array('id' => 'm1', 'file_id' => 5), null));
	pg_assert_false(ws_keeper_picture_waits(array('id' => 'm1', 'file_id' => 5), site_keeper_pictures_test_doc(array(site_keeper_pictures_test_text('12')))));
	pg_assert_false(ws_keeper_picture_waits(array('id' => 'p1', 'photo' => 'x'), null));
	pg_assert_false(ws_keeper_picture_waits(array('id' => 'm1', 'file_id' => 5, 'from' => 'https://news.example/a.jpg'), null));
}

// A publication names no picture itself: those laid before are read with it.
function test_site_keeper_pictures_of_a_publication()
{
	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); define("PG_TEST_RUNNER", 1); require $pg_dir . "/../tests/helpers/function_text.php";' . "\n" . <<<'PHP'
$of = function ($text) { return (object) array('v' => 1, 'layers' => array($text === null ? (object) array('type' => 'image') : (object) array('type' => 'text', 'text' => $text))); };
$docs = array(5 => $of('12'), 6 => $of('13'), 50 => $of('AB-12'), 60 => $of(null));
$list = array(3 => array('m1' => array('id' => 'm1', 'file_id' => 5, 'name' => 'own.png', 'alt' => 'A cover', 'put' => array('id' => 50)), 'm2' => array('id' => 'm2', 'file_id' => 6, 'name' => 'b.png', 'put' => array('id' => 60)), 'm3' => array('id' => 'm3', 'file_id' => 6, 'put' => array('id' => 70))));
function ws_canvas_open_doc($id) { return $GLOBALS['docs'][$id] ?? null; }
function ws_assist_change_fields($change) { return array_column(json_decode($change['fields'], true), 'name'); }
function db_items($sql) { $GLOBALS['sql'] = $sql; return $GLOBALS['before']; }
function db_value($sql) { return (strpos($sql, "'70'") !== false) ? '' : ((strpos($sql, "'50'") !== false) ? 'cover.png' : 'b-1.png'); }
eval(preg_replace('/^\s*require_once\(.*$/m', '', substr((string) file_get_contents($pg_dir . '/includes/workspace/site_keeper_pictures.php'), 5)));
eval(pg_test_function_text('includes/workspace/assist_picture.php', 'ws_assist_picture_is'));
function ws_assist_picture_list($job_id) { return $GLOBALS['list'][$job_id] ?? array(); }
$row = function ($id) { return array('assist_job_id' => 3, 'fields' => json_encode(array(array('name' => 'files', 'to' => array('cover' => 'x'), 'put' => array(array('id' => $id)))))); };
$change = function ($type, $field, $to = true) { return array('id' => 9, 'record_type' => $type, 'record_id' => 8, 'fields' => json_encode(array(array('name' => $field, 'to' => $to)))); };
$before = array($row('m1'), $row('m3'));
$job = array('id' => 4);
$out['read'] = ws_keeper_pictures_all($job, $change('form', 'complete'), array('cover.png' => array('as drawn' => array('AB-12'), 'de' => array('Zwei')), 'old.png' => array('as drawn' => array('Hello'))));
$out['asked'] = (strpos($sql, "'record_new','form'") !== false) && (strpos($sql, "status = 'applied'") !== false);
$out['goes'] = ws_keeper_pictures_unread($job, $change('form', 'complete'));
$before[] = $row('m2');
$out['waits'] = array(ws_keeper_pictures_unread($job, $change('form', 'complete')), ws_keeper_pictures_unread($job, $change('page_publish', 'publish')));
$out['no publication'] = ws_keeper_pictures_unread($job, $change('form', 'answers'));
$out['its own'] = array(ws_keeper_pictures_unread(array('id' => 3), $change('record_new', 'files', array('cover' => 'm1'))), ws_keeper_pictures_unread(array('id' => 3), $change('page', 'share_image', array('file' => 'm3'))));
$docs[6] = null;
$out['its own unread'] = ws_keeper_pictures_unread(array('id' => 3), $change('page', 'share_image', array('file' => 'm3')));
$out['m9 of no job'] = ws_keeper_pictures_all($job, $change('page', 'title', 'm9'), array());
echo json_encode($out);
PHP
	);

	if ($ran !== null) {
		pg_assert_same(array(
			'read' => array('cover.png' => array('as drawn' => array('AB-12'), 'file name' => array('cover.png'), 'alternative text' => array('A cover'), 'de' => array('Zwei')), 'old.png' => array('as drawn' => array('Hello'))),
			'asked' => true, 'goes' => false, 'waits' => array(true, true), 'no publication' => false, 'its own' => array(false, false), 'its own unread' => true, 'm9 of no job' => array()), $ran);
	}
}

// An item too long to be read whole is held, however it got long.
function test_site_keeper_pictures_too_long_is_never_cut()
{
	$doc = site_keeper_pictures_test_doc(array_map(function ($n) { return site_keeper_pictures_test_text($n . str_repeat('a', 1000)); }, range(1, 1 + (int) (WS_KEEPER_SECOND_CHARS / 1000))));
	$given = ws_keeper_picture_given(array('id' => 'm1'), $doc);
	pg_assert_same(count($doc['layers']), count($given['as drawn']));
	pg_assert_same('', ws_keeper_second_text(array('text' => 'x'), '', array(), array(9 => array('words' => $given))));
}
