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
	pg_assert_same(array('pictures laid in it' => array(array('file name' => 'logo.png'))), ws_keeper_picture_given(array('id' => 'm1'), null, array(array('file name' => 'logo.png'))));
}

function test_site_keeper_pictures_unread()
{
	$svg = function ($markup) { return array('type' => 'svg', 'markup' => $markup); };
	$unread = function ($layers, $more = array()) { return ws_keeper_picture_unread(site_keeper_pictures_test_doc($layers, $more)); };

	foreach (array('text', 'rect', 'ellipse', 'line', 'arrow', 'triangle', 'polygon', 'star', 'bubble', 'sticker') as $type) {
		pg_assert_false($unread(array(array('type' => $type))), $type);
	}

	foreach (array('image', 'frame', 'data', 'video', 'pen', 'path', 'something new', null) as $type) {
		pg_assert_true($unread(array(array('type' => $type))), (string) $type . ' cannot be read');
	}

	pg_assert_true(ws_keeper_picture_unread(null), 'a picture without its document');
	pg_assert_true(ws_keeper_picture_unread(array('v' => 1)), 'nor with one of no layers');
	pg_assert_true($unread(array(), array('source' => array('id' => 1))), 'drawn over a photo');
	pg_assert_true($unread(array(array('type' => 'rect', 'fill' => array('src' => '/a.png')))), 'a picture in a shape');
	pg_assert_true($unread(array(array('type' => 'glyph', 'set' => 'bi', 'code' => 1))), 'an icon nobody can name');
	pg_assert_false($unread(array(array('type' => 'image', 'hidden' => true))), 'what is hidden is not shown');
	pg_assert_true($unread(array(array('type' => 'rect'), array('type' => 'text', 'text' => '12', 'hidden' => true, 'clipMask' => 'g1'))), 'a group seen in the shape of a hidden text');

	pg_assert_false($unread(array($svg('<g fill="url(#a)"><rect width="9" height="9"/><use xlink:href="#b"/></g>')), array('svgDefs' => '<defs><linearGradient id="a"><stop offset="0"/></linearGradient><circle id="b" r="3"/></defs>')), 'shapes alone');
	pg_assert_false($unread(array($svg('<svg xmlns="http://www.w3.org/2000/svg"><style>.a{fill:url(#a)}</style><filter id="f"><feGaussianBlur stdDeviation="2"/></filter><circle class="a" r="9"/></svg>'))));

	$tabler = ws_canvas_tabler_layer('coffee', array(), 100, 100);
	pg_assert_false($unread(array($tabler)), 'an icon known by its name');
	pg_assert_same(array('icon: coffee'), ws_keeper_picture_words(site_keeper_pictures_test_doc(array($tabler))));
	pg_assert_true($unread(array(array('markup' => ws_canvas_tabler_markup('M0 0h9', '#000000', 2)) + $tabler)), 'another drawing under its name');

	foreach (array('<text>12</text>', '<g><text><textPath href="#a">12</textPath></text></g>', '<image href="#a"/>', '<foreignObject><p>12</p></foreignObject>', '<use href="other.svg#a"/>', '<filter><feImage href="#a"/></filter>',
		'<rect style="fill:url(a.png)"/>', '<path d="M0 0h9"/>', '<polyline points="0,0 9,9"/>', '<polygon points="0,0 9,9 0,9"/>', '<rect style="clip-path:polygon(0 0, 9px 9px)"/>', '<style>@import "a.css";</style>', '<g>', '<!DOCTYPE svg><svg/>') as $markup) {
		pg_assert_true($unread(array($svg($markup))), $markup);
		pg_assert_true($unread(array(), array('svgDefs' => $markup)), 'as a definition: ' . $markup);
	}

	pg_assert_true($unread(array(array('type' => 'svg'))));
}

// A picture laid in a drawing holds it unless the site stands behind that one.
function test_site_keeper_pictures_laid_in()
{
	$doc = site_keeper_pictures_test_doc(array(array('type' => 'image', 'src' => '/logo.png'), array('type' => 'rect', 'fill' => array('src' => '/b.png')), array('type' => 'image', 'src' => '/logo.png')));
	pg_assert_same(array('/logo.png', '/b.png'), ws_keeper_picture_srcs($doc));
	pg_assert_same(array(), ws_keeper_picture_srcs(null));
	pg_assert_true(ws_keeper_picture_unread($doc));
	pg_assert_true(ws_keeper_picture_unread($doc, function ($src) { return $src === '/logo.png'; }), 'one of them is enough');
	pg_assert_false(ws_keeper_picture_unread($doc, function ($src) { return true; }));
	pg_assert_true(ws_keeper_picture_unread(site_keeper_pictures_test_doc(array(array('type' => 'image'))), function ($src) { return true; }), 'a picture of no address');
	pg_assert_true(ws_keeper_picture_unread(site_keeper_pictures_test_doc(array(array('type' => 'video', 'src' => '/a.mp4'))), function ($src) { return true; }), 'only a still picture');

	foreach (array('Harbour · Photo by A via Openverse · CC0', 'Photo by A on Unsplash') as $said) {
		pg_assert_true(ws_keeper_picture_credited($said), $said);
	}

	pg_assert_false(ws_keeper_picture_credited('The harbour at noon'));
}

function test_site_keeper_pictures_stood()
{
	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);' . "\n" . <<<'PHP'
$file = array('id' => 7, 'name' => 'logo.png', 'folder' => 3, 'timestamp' => 100, 'attachment' => 0, 'description' => 'Our logo');
$folders = array(3 => array('folder_parent' => 1, 'folder_timestamp' => 90), 1 => array('folder_parent' => 0, 'folder_timestamp' => 50));
$open = true;
function ws_assist_pl_io($what, $value) { return ($what === 'file') ? (($value === '/logo.png') ? 7 : 0) : $GLOBALS['open']; }
function db_item($sql) { return preg_match("/folder_id = '(\d+)'/", $sql, $m) ? ($GLOBALS['folders'][(int) $m[1]] ?? null) : $GLOBALS['file']; }
require $pg_dir . '/includes/workspace/site_keeper_reading.php';
eval(preg_replace('/^\s*require_once\(.*$/m', '', substr((string) file_get_contents($pg_dir . '/includes/workspace/site_keeper_pictures.php'), 5)));
$one = array('began' => 200, 'own' => array(8));
$is = function ($src = '/logo.png', $more = array()) use ($one) { return ws_keeper_picture_stood($src, $more + $one) !== null; };
$doc = array('layers' => array(array('type' => 'image', 'src' => '/logo.png'), array('type' => 'image', 'src' => '/other.png')));
$out['given'] = ws_keeper_picture_laid_in($one, $doc);
$out['stood'] = $is();
$out['elsewhere'] = $is('https://news.example/logo.png');
$out['own'] = $is('/logo.png', array('own' => array(7)));
$out['no start'] = array($is('/logo.png', array('began' => 0)), ws_keeper_picture_stood('/logo.png', array()) !== null);
$out['changed since'] = $is('/logo.png', array('began' => 100));
$open = false;
$out['closed'] = $is();
$open = true;
$file['attachment'] = 1;
$out['upload of a form'] = $is();
$file['attachment'] = 0;
$file['description'] = 'Harbour · Photo by A via Openverse · CC0';
$out['no author'] = ws_keeper_picture_laid_in($one, $doc);
$folders[1]['folder_timestamp'] = 200;
$out['folder opened since'] = $is();
$folders = array();
$out['no folder'] = $is();
echo json_encode($out);
PHP
	);

	if ($ran !== null) {
		pg_assert_same(array('given' => array(array('file name' => 'logo.png', 'alternative text' => 'Our logo')), 'stood' => true, 'elsewhere' => false, 'own' => false, 'no start' => array(false, false),
			'changed since' => false, 'closed' => false, 'upload of a form' => false, 'no author' => array(array('file name' => 'logo.png')), 'folder opened since' => false, 'no folder' => false), $ran);
	}
}

// What let a photo or a source's picture in stands; everything else is asked.
function test_site_keeper_pictures_wait()
{
	pg_assert_true(ws_keeper_picture_waits(array('id' => 'm1', 'file_id' => 5), null));
	pg_assert_false(ws_keeper_picture_waits(array('id' => 'm1', 'file_id' => 5), site_keeper_pictures_test_doc(array(site_keeper_pictures_test_text('12')))));
	pg_assert_false(ws_keeper_picture_waits(array('id' => 'p1', 'photo' => 'x'), null));
	pg_assert_false(ws_keeper_picture_waits(array('id' => 'm1', 'file_id' => 5, 'from' => 'https://news.example/a.jpg'), null));
}

// A file of the site put by its number or name is a picture of the change too.
function test_site_keeper_pictures_named()
{
	$put = function ($name, $to, $from = null) { return array(array('name' => 'title', 'to' => 'A title'), array('name' => $name, 'from' => $from, 'to' => $to)); };
	pg_assert_same(array(71), ws_keeper_pictures_named($put('files', array('Cover' => array('id' => 71, 'name' => 'a.png', 'new' => 1), 'Second' => array('id' => 0, 'name' => ''), 'Third' => array('id' => 'm1')), array('Cover' => array('id' => 5)))));
	pg_assert_same(array(null), ws_keeper_pictures_named($put('files', array('Cover' => array('id' => 0, 'new' => 1, 'canvas' => 'file:71')))));
	pg_assert_same(array(71), ws_keeper_pictures_named($put('share_image', array('tags' => array(array('name' => 'og:image', 'content' => '/a.png')), 'file' => 71, 'name' => 'a.png'))));
	pg_assert_same(array(), ws_keeper_pictures_named($put('share_image', array('tags' => array(), 'file' => 0, 'name' => ''))));
	pg_assert_same(array('a.png', 'b.png'), ws_keeper_pictures_named($put('images', array('a.png', 'm1', 'b.png'))));
	pg_assert_same(array('c.png'), ws_keeper_pictures_named($put('variants', array(array('sku' => 'x', 'images' => array('c.png'))))));
	pg_assert_same(array(71, 72), ws_keeper_pictures_named(array('files' => array('Cover' => 71, 'Second' => array('id' => '72')))), 'the plain form');
	pg_assert_same(array(), ws_keeper_pictures_named(null));
	pg_assert_same(array(), ws_keeper_pictures_named($put('answers', array('files' => 'none', 'images' => array('x.png'), 'picture' => '5'))), 'fields of a form');
	pg_assert_same(array(), ws_keeper_pictures_named($put('pictures', array('hero' => 'm1', 'side' => 'p2'))));
	pg_assert_same(array(), ws_keeper_pictures_named($put('canvas', 0)));

	// A form not known waits, one added later too.
	foreach (array(array('files', array('Cover' => 'canvas:12')), array('files', array('Cover' => array('id' => 'canvas:file:71'))), array('files', array('Cover' => array('url' => '/a.png'))), array('files', array('Cover' => 'a.png')), array('files', array('Cover' => -5)),
		array('share_image', 'https://news.example/a.png'), array('share_image', array('tags' => array(array('name' => 'og:image', 'content' => '/a.png')))), array('share_image', array('tags' => array(array('name' => 'og:image', 'content' => '/a.png')), 'file' => 0)),
		array('images', array(array('name' => 'a.png'))), array('images', array(true)), array('pictures', array('hero' => array('source' => 'openverse', 'id' => 'x'))), array('picture', 'canvas:12'), array('canvas', 12)) as $form) {
		pg_assert_same(array(null), ws_keeper_pictures_named($put($form[0], $form[1])), json_encode($form));
	}
}

// A picture written into a text is one the change puts; what it showed before is not.
function test_site_keeper_pictures_written()
{
	$own = function ($src) { return array('src' => $src); };
	pg_assert_same(array($own('/a.jpg'), $own('/b.jpg?w=1&v=2'), $own('/c.jpg')), ws_keeper_pictures_written(array('body' => '<p>1 < 2 <img src="/a.jpg" alt=""><IMG alt=x SRC=\'/b.jpg?w=1&amp;v=2\'><img src=/c.jpg></p>', 'title' => 'x')));
	pg_assert_same(array($own('/b.jpg')), ws_keeper_pictures_written('<img src="/a.jpg"><img src="/b.jpg">', '<img src="/a.jpg"><iframe src="/f"></iframe>'));
	pg_assert_same(array(), ws_keeper_pictures_written('<h2>A</h2><p>B <a href="/c.jpg">C</a></p>'));
	pg_assert_same(array(), ws_keeper_pictures_written(null));

	// Only the src of the tag itself is its address.
	pg_assert_same(array($own('/b.jpg')), ws_keeper_pictures_written('<img alt="A" data-src="/a.jpg" src="/b.jpg"/>'));
	pg_assert_same(array($own('/b.jpg?v=1&w=2')), ws_keeper_pictures_written('<img src="/b.jpg?v=1&w=2">'));

	foreach (array('<img src="/a.jpg" src="/b.jpg">', '<img src="/a.jpg"src="/b.jpg">', '<img src="/a b.jpg">', '<img src="/a.jpg\'?">', '<img src>', '<img src="">', '<img src=/a.jpg/b=c>', '<img src=\'/a.jpg',
		'<p style="background-image:image-set(\'/a.jpg\' 1x)">', '<style>', '<link rel="stylesheet" href="/a.css">', '<base href="/b/">',
		'<img alt="a > b" src="/a.jpg">', '<img>', '<img src="/a.jpg" srcset="/b.jpg 2x">', '<iframe src="/f">', '<svg viewBox="0 0 1 1">', '<video poster="/a.jpg">', '<div style="background:url(/a.jpg)">', '<td background="/a.jpg">') as $tag) {
		pg_assert_same(array(null), ws_keeper_pictures_written($tag), $tag);
	}

	pg_assert_same(array($own('/a.jpg')), ws_keeper_pictures_named(array(array('name' => 'answers', 'from' => null, 'to' => array('body' => '<img src="/a.jpg">')))));
}

function test_site_keeper_pictures_named_are_read_or_wait()
{
	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); define("PG_TEST_RUNNER", 1); require $pg_dir . "/../tests/helpers/function_text.php";' . "\n" . <<<'PHP'
$rows = array(71 => array('id' => 71, 'name' => 'harbour.jpg', 'timestamp' => 100, 'description' => 'The harbour'), 72 => array('id' => 72, 'name' => 'late.png', 'timestamp' => 300, 'description' => ''), 80 => array('id' => 80, 'name' => 'own.png', 'timestamp' => 300, 'description' => ''));
$list = array('m1' => array('id' => 'm1', 'file_id' => 80, 'name' => 'own.png'));
function e($text) { return $text; }
function ws_canvas_open_doc($id) { return ($id === 80) ? (object) array('v' => 1, 'layers' => array((object) array('type' => 'text', 'text' => '12'))) : null; }
function ws_assist_pl_io($what, $value) { return ($what === 'file') ? (array_column($GLOBALS['rows'], 'id', 'name')[ltrim($value, '/')] ?? 0) : true; }
function ws_assist_picture_list($job_id) { return $GLOBALS['list']; }
function db_items($sql) { return $GLOBALS['before']; }
function db_item($sql) { return preg_match("/FROM files WHERE id = '(\d+)'/", $sql, $m) ? (isset($GLOBALS['rows'][(int) $m[1]]) ? $GLOBALS['rows'][(int) $m[1]] + array('folder' => 1, 'attachment' => 0) : null) : array('folder_parent' => 0, 'folder_timestamp' => 50); }
function db_value($sql) { return (strpos($sql, 'created_at') !== false) ? 200 : (preg_match("/name = '([^']+)'/", $sql, $m) ? (array_column($GLOBALS['rows'], 'id', 'name')[$m[1]] ?? '') : ''); }
require $pg_dir . '/includes/workspace/site_keeper_reading.php';
eval(preg_replace('/^\s*require_once\(.*$/m', '', substr((string) file_get_contents($pg_dir . '/includes/workspace/site_keeper_pictures.php'), 5)));
eval(pg_test_function_text('includes/workspace/assist_picture.php', 'ws_assist_picture_is'));
eval(pg_test_function_text('includes/workspace/assist_jobs.php', 'ws_assist_change_fields'));
$before = array();
$job = array('id' => 4);
$change = function ($field, $to) { return array('id' => 9, 'record_type' => 'form', 'record_id' => 8, 'fields' => json_encode(array(array('name' => $field, 'from' => null, 'to' => $to)))); };
foreach (array('stood' => array('files', array('Cover' => array('id' => 71))), 'by name' => array('images', array('harbour.jpg')), 'late' => array('files', array('Cover' => array('id' => 72))), 'gone' => array('images', array('no.png')),
	'canvas' => array('files', array('Cover' => array('id' => 0, 'canvas' => 12))), 'own by number' => array('share_image', array('file' => 80)), 'one of two' => array('images', array('harbour.jpg', 'late.png')),
	'in a text' => array('answers', array('body' => '<img src="/harbour.jpg">')), 'in a text late' => array('answers', array('body' => '<img src="/late.png">')), 'in a text away' => array('answers', array('body' => '<img src="https://news.example/a.png">'))) as $case => $given) {
	$one = $change($given[0], $given[1]);
	$out[$case] = array(ws_keeper_pictures_unread($job, $one), ws_keeper_pictures_all($job, $one, array()));
}
$before = array(array('assist_job_id' => 4, 'fields' => $change('files', array('Cover' => array('id' => 72)))['fields']));
$out['laid before'] = ws_keeper_pictures_unread($job, $change('complete', true));
echo json_encode($out);
PHP
	);

	if ($ran !== null) {
		$harbour = array('harbour.jpg' => array('file name' => array('harbour.jpg'), 'alternative text' => array('The harbour')));
		pg_assert_same(array('stood' => array(false, $harbour), 'by name' => array(false, $harbour), 'late' => array(true, array()), 'gone' => array(true, array()), 'canvas' => array(true, array()),
			'own by number' => array(false, array('m1' => array('as drawn' => array('12'), 'file name' => array('own.png')))), 'one of two' => array(true, $harbour),
			'in a text' => array(false, $harbour), 'in a text late' => array(true, array()), 'in a text away' => array(true, array()), 'laid before' => true), $ran);
	}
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
require $pg_dir . '/includes/workspace/site_keeper_reading.php';
eval(preg_replace('/^\s*require_once\(.*$/m', '', substr((string) file_get_contents($pg_dir . '/includes/workspace/site_keeper_pictures.php'), 5)));
eval(pg_test_function_text('includes/workspace/assist_picture.php', 'ws_assist_picture_is'));
function ws_assist_picture_list($job_id) { return $GLOBALS['list'][$job_id] ?? array(); }
$row = function ($id) { return array('assist_job_id' => 3, 'fields' => json_encode(array(array('name' => 'files', 'to' => array('cover' => array('id' => $GLOBALS['list'][3][$id]['put']['id'], 'name' => 'x')), 'put' => array(array('id' => $id)))))); };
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
