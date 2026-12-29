<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults a bug hunt of the Assistant's draw_picture
 * (includes/fn/designer_ai_picture.php) found: each holds what the fixed
 * code does.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_layer_write.php');

function test_designer_ai_picture_hunt_doc_that_cannot_be_kept_is_refused()
{
	// A canvas version refuses a document holding a data: address, so the
	// picture would be saved blank and never drawn.
	$made = pg_design_ai_picture_doc(400, 200, '#ffffff', null, array(array('type' => 'text', 'text' => 'see data:image/png;base64,AAAA')), array('roboto' => 'Roboto'));

	pg_assert_true($made['error'] !== '', 'refused before anything is saved');
	pg_assert_contains('Nothing was drawn', $made['error'], 'the model is told nothing was drawn');
	pg_assert_same(null, $made['doc'], 'no document');

	$fine = pg_design_ai_picture_doc(400, 200, '#ffffff', null, array(array('type' => 'text', 'text' => "مرحبا \u{1F600}")), array('roboto' => 'Roboto'));
	pg_assert_same('', $fine['error'], 'right-to-left text and emoji are kept');
}

function test_designer_ai_picture_hunt_card_shows_the_picture_placed()
{
	// Drawn twice for one place in a request: Apply places the second, so
	// the card shows the second; a later src of another address wins too.
	$ops = array(
		array('op' => 'update', 'node' => 'n1', 'attrs' => array('src' => '/a.png')),
		array('op' => 'update', 'node' => 'n2', 'attrs' => array('src' => '/c.png')),
		array('op' => 'update', 'node' => 'n1', 'attrs' => array('src' => '/b.png', 'alt' => 'B')),
		array('op' => 'update', 'node' => 'n2', 'attrs' => array('alt' => 'only words')),
		array('op' => 'remove', 'node' => 'n3'),
		array('op' => 'update', 'node' => 'n3', 'attrs' => array('src' => '/d.png')),
	);

	pg_assert_same(array(
		array('node' => 'n3', 'src' => '/d.png'),
		array('node' => 'n1', 'src' => '/b.png'),
		array('node' => 'n2', 'src' => '/c.png'),
	), pg_design_ai_picture_placed_srcs($ops), 'the src each place ends with, newest first');
	pg_assert_same(array(), pg_design_ai_picture_placed_srcs(array('x', array('op' => 'css'))), 'none');
}

function test_designer_ai_picture_hunt_tool_gives_a_line_its_ends()
{
	// The shape enum offers a line, which the layer writer draws only from
	// x1, y1, x2 and y2: a model held to the schema could not name them.
	$tool = pg_design_ai_picture_tool();
	$layer = (array) $tool['function']['parameters']['properties']->layers['items']['properties'];

	foreach (array('x1', 'y1', 'x2', 'y2') as $key) {
		pg_assert_same('number', $layer[$key]['type'] ?? null, $key . ' offered');
	}

	$made = pg_design_ai_picture_doc(400, 200, '#ffffff', null, array(array('type' => 'shape', 'shape' => 'line', 'x1' => 0, 'y1' => 100, 'x2' => 400, 'y2' => 100)), array());
	pg_assert_same('line', $made['doc']['layers'][0]['type'] ?? null, 'drawn from its ends');
}

function test_designer_ai_picture_hunt_non_text_argument_is_refused()
{
	// A model may send an object where a text is asked ({"id": 7} for
	// node): refused in words, never a PHP warning.
	$tree = array('_id' => 'r', 'type' => 'root', 'props' => array(), 'children' => array());
	$drawn = pg_design_ai_picture_draw(array('id' => 1), array('page_id' => 1), $tree, array('node' => array('id' => 7)));

	pg_assert_contains('Nothing was drawn', (string) ($drawn['error'] ?? ''), 'refused');
	pg_assert_same('', pg_design_ai_picture_arg(array('file' => array(7)), 'file'), 'an object reads as nothing');
	pg_assert_same('12', pg_design_ai_picture_arg(array('file' => 12), 'file'), 'a number reads as its digits');
	pg_assert_same('hero', pg_design_ai_picture_arg(array('name' => ' hero '), 'name'), 'trimmed');
	pg_assert_same('', pg_design_ai_picture_arg(array(), 'alt'), 'absent');
}

function test_designer_ai_picture_hunt_reads_an_img_tags_own_size()
{
	// An <img width="800" height="400"> keeps its sizes among its attributes
	// (_attrs), not as props: the picture was drawn at 1200 x 600.
	$props = array('tag' => 'img', '_attrs' => array(array('name' => 'src', 'value' => '/x.png'), array('name' => 'Width', 'value' => '800'), array('name' => 'height', 'value' => '400px')));

	pg_assert_same('800', pg_design_ai_picture_own($props, 'width'), 'width from the attributes');
	pg_assert_same(400, pg_design_ai_picture_side(null, pg_design_ai_picture_own($props, 'height'), 600), 'height in pixels');
	pg_assert_same('640', pg_design_ai_picture_own(array('width' => '640', '_attrs' => array(array('name' => 'width', 'value' => '10'))), 'width'), 'a content image\'s own prop first');
	pg_assert_same(null, pg_design_ai_picture_own(array('_attrs' => 'broken'), 'width'), 'none');
}

function test_designer_ai_picture_hunt_outside_address_is_no_file_of_the_site()
{
	// An outside picture of the same name read as the site's canvas file:
	// the card offered to edit the site's file while Place put the outside
	// one in.
	$base = defined('PATH') ? PATH : '/';

	pg_assert_same('', pg_design_ai_picture_file_name('https://cdn.example.org' . $base . 'hero.png'), 'another host');
	pg_assert_same('', pg_design_ai_picture_file_name('//cdn.example.org' . $base . 'hero.png'), 'another host without a scheme');
	pg_assert_same('hero.png', pg_design_ai_picture_file_name($base . 'hero.png'), 'the site\'s own address');

	if (defined('HOSTNAME')) {
		pg_assert_same('hero.png', pg_design_ai_picture_file_name('https://' . strtoupper(HOSTNAME) . $base . 'hero.png'), 'the site\'s host');
	}
}

function test_designer_ai_picture_hunt_a_file_gone_from_the_disk_is_no_picture()
{
	// The row stands in Files and its bytes do not: getimagesize('') throws
	// on PHP 8, which ended the request, or the whole job of an assistant.
	$source = str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_attach.php');", '', pg_test_function_source('pg_design_ai_picture_base'));
	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);' . "\n" . <<<'PHP'
$there = tempnam(sys_get_temp_dir(), 'pgpic');
file_put_contents($there, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
function e($value) { return $value; }
function db_value($sql) { return (strpos($sql, "'gone.png'") !== false) ? 8 : 7; }
function pg_design_ai_attach_resolve($user, $input) { return array('ok' => true, 'attachments' => array(array('picture' => true, 'url' => '/a.png', 'name' => 'a.png'))); }
function pg_file_local_copy($id) { return ($id === 7) ? $GLOBALS['there'] : ''; }
PHP
		. "\n" . $source . "\n" . <<<'PHP'
$out = array(pg_design_ai_picture_base(array('id' => 1), '8'), pg_design_ai_picture_base(array('id' => 1), 'gone.png'), pg_design_ai_picture_base(array('id' => 1), '7'));
unlink($there);
echo json_encode($out);
PHP
	);

	if ($ran === null) {
		return;
	}

	$there = array('id' => 7, 'url' => '/a.png', 'width' => 1, 'height' => 1, 'name' => 'a.png');
	pg_assert_same(array(null, null, $there), $ran, 'gone by its id and by its name, and one that is there');
}
