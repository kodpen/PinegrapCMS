<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a job's picture in the fields beside a product's: a record's
 * upload field and a page's share picture (change_picture.php), a new page's
 * picture places (assist_page_new.php) and the picture a file holds
 * (assist_picture_file.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_assist_picture_test.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture_card.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture_file.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_page_new.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_picture.php');

function test_workspace_assist_picture_more_parts()
{
	$photo = array('source' => 'openverse', 'id' => 'x');

	pg_assert_same(array('m1', 'a.jpg'), ws_assist_picture_parts('m1, a.jpg', 'many'));
	pg_assert_same(array($photo), ws_assist_picture_parts($photo, 'many'), 'one photo without a list');
	pg_assert_same(array($photo), ws_assist_picture_parts($photo, 'page'));
	pg_assert_same(null, ws_assist_picture_parts(array('m1', 'm2'), 'one'));
	pg_assert_same(array('Cover' => 'm1'), ws_assist_picture_parts('{"Cover": "m1"}', 'files'));
	pg_assert_same(null, ws_assist_picture_parts($photo, 'places'), 'a photo is no map of places');
	pg_assert_same(null, ws_assist_picture_parts(array('m1'), 'places'));
	pg_assert_same(array('Cover' => 'm1'), ws_assist_picture_ids(array('Cover' => array('id' => 'm1', 'name' => 'm2'), 'Side' => array('id' => 4)), 'files'), 'a name is no id');
	pg_assert_same(array('file' => 'p1'), ws_assist_picture_ids(array('tags' => array(), 'file' => 'p1', 'name' => 'm1'), 'page'));
	pg_assert_same(array(), ws_assist_picture_ids('9c1185a5c5e9fc54612808977ee8f548b2258d31', 'one'));
}

// Which fields take one, and what a number or an empty value stays.
function test_workspace_assist_picture_more_args()
{
	workspace_assist_picture_site();
	$ask = function ($type, $field, $value) {
		return workspace_assist_picture_ask($value, $field, $type);
	};

	pg_assert_same('m1', $ask('page', 'share_image', 'cover.png')['value']);
	pg_assert_same('45', $ask('page', 'share_image', '45')['value'], 'a file of the site goes to the field\'s own check');
	pg_assert_same('', $ask('page', 'share_image', '')['value']);
	pg_assert_same(array('Cover' => 'm1', 'Side' => 12), $ask('form', 'files', array('Cover' => 'm1', 'Side' => 12))['value']);
	pg_assert_same('m2', $ask('file', 'picture', 'm2')['value']);
	pg_assert_same(array('sd_3' => 'p1'), $ask('page_new', 'pictures', array('sd_3' => array('source' => 'openverse', 'id' => 'known')))['value']);

	foreach (array(array('page', 'share_image', 'm9'), array('form', 'files', array('Cover' => 'm9')), array('file', 'picture', 'other.png'), array('file', 'picture', '45')) as $case) {
		pg_assert_same(array('error' => ws_assist_picture_missing()), $ask($case[0], $case[1], $case[2]), json_encode($case));
	}
}

// Outside a job's check an id is no file: no other change can hold one.
function test_workspace_assist_picture_more_only_in_a_job()
{
	pg_assert_same(null, ws_cp_id('m1'));
	pg_assert_same(null, ws_cp_value(array('record_files', array(20), 'Files', '__files'), array('Cover' => 'm1')));
	pg_assert_same(null, ws_assist_picture_value(array('file_picture', 0), 'm1'));
	pg_assert_same(null, ws_assist_picture_value(array('page_pictures', 12), array('sd_3' => 'm1')));

	$field = array('record_files', array(20), 'Files', '__files');
	$to = array('Cover' => array('id' => 'm1', 'name' => 'A picture', 'new' => 1));
	pg_assert_same($to, ws_cp_pair($field, array('Cover' => array('id' => 0, 'name' => '')), $to)['to'], 'an empty field takes one too');
	pg_assert_same('Cover: A picture', ws_cp_show($field, $to), 'never told as no file');
	pg_assert_same('A picture', ws_cp_page_shown(array('tags' => array(), 'file' => 'm1', 'name' => 'A picture'))['name']);
}

function test_workspace_assist_picture_more_laid()
{
	$lay = function ($type, $field, $value) {
		return wapt_ws_assist_pictures_lay(array('id' => 3), array('assist_job_id' => 7, 'record_type' => $type, 'action' => 'update'), array('record' => array('id' => 5),
			'fields' => array(array('name' => $field, 'to' => $value)), 'values' => array($field => $value)));
	};

	workspace_assist_picture_site();
	$out = $lay('form', 'files', array('Cover' => array('id' => 'm1', 'name' => 'A picture', 'new' => 1), 'Side' => array('id' => 12, 'name' => 'side.pdf', 'new' => 1)));
	pg_assert_same(array('Cover' => array('id' => 50, 'name' => 'cover[1].png', 'new' => 1), 'Side' => array('id' => 12, 'name' => 'side.pdf', 'new' => 1)), $out['values']['files']);
	pg_assert_same($out['values'], $GLOBALS['wapt']['checked'][0], 'the file put is asked of as any file is');

	$GLOBALS['wapt']['refusal'] = 'Not here.';
	pg_assert_same(array('error' => 'Not here.'), $lay('page', 'share_image', array('tags' => array(), 'file' => 'p1', 'name' => 'A picture')));
	$GLOBALS['wapt']['refusal'] = '';
	pg_assert_same(50, $lay('page', 'share_image', array('tags' => array(), 'file' => 'p1', 'name' => 'A picture'))['values']['share_image']['file']);

	$place = $lay('page_new', 'pictures', array('sd_3' => 'm1'))['values']['pictures']['sd_3'];
	pg_assert_same(array(8, 6), array($place['width'], $place['height']));
	pg_assert_contains('cover', $place['url']);
}

// The author and the licence stand whole in the description, or it waits.
function test_workspace_assist_picture_more_credited()
{
	$fields = array(array('name' => 'picture', 'from' => 'a', 'to' => 'b'));
	list($with, $values) = ws_assist_picture_credited($fields, array('picture' => 'b'), array('description' => 'Our oven'), 'Photo by Maria');
	pg_assert_same(array('name' => 'description', 'from' => 'Our oven', 'to' => 'Our oven · Photo by Maria'), $with[1], 'a field of the change, so its Undo takes it back');
	pg_assert_same('Our oven · Photo by Maria', $values['description']);

	$fields[] = array('name' => 'description', 'from' => 'Our oven', 'to' => 'New');
	pg_assert_same('New · Photo by Maria', ws_assist_picture_credited($fields, array('picture' => 'b', 'description' => 'New'), array('description' => 'Our oven'), 'Photo by Maria')[0][1]['to']);
	pg_assert_contains('no room', ws_assist_picture_credited($fields, array(), array('description' => str_repeat('a', 250)), 'Photo by Maria')['error'], 'nobody\'s words are cut');

	// The next picture takes the earlier photo's credit out, and only that.
	$to = function ($description, $credit, $before) {
		return ws_assist_picture_credited(array(array('name' => 'picture')), array('picture' => 'b'), array('description' => $description), $credit, $before);
	};
	pg_assert_same('Our oven · Photo by Ada', $to('Our oven · Photo by Maria', 'Photo by Ada', 'Photo by Maria')[1]['description']);
	pg_assert_same('Our oven', $to('Our oven · Photo by Maria', '', 'Photo by Maria')[1]['description']);
	pg_assert_same('', $to('Photo by Maria', '', 'Photo by Maria')[1]['description']);
	pg_assert_same(array(array('name' => 'picture')), $to('Photo by Maria, 2020', '', 'Photo by Maria')[0], 'words somebody wrote on stay');
	pg_assert_same(array('picture' => 'b'), $to('Our oven', '', '')[1]);
}

// The card: what goes and what comes, before and after the apply.
function test_workspace_assist_picture_more_plan()
{
	$list = array('m1' => array('id' => 'm1', 'file_id' => 10, 'alt' => ''));
	$told = function ($sides) {
		return array_map(function ($side) {
			return array_map(function ($one) {
				return $one['id'] . '|' . $one['file_id'] . '|' . $one['file'];
			}, $side);
		}, $sides);
	};
	$put = array(array('id' => 'm1', 'name' => 'cover[1].png', 'alt' => '', 'credit' => ''));

	pg_assert_same(array('from' => array('|5|'), 'to' => array('m1|10|')), $told(ws_assist_picture_plan(array('from' => 'aa', 'to' => 'm1'), $list, 'one', 5)));
	pg_assert_same(array('from' => array(), 'to' => array('m1|5|')), $told(ws_assist_picture_plan(array('from' => 'aa', 'to' => 'bb', 'put' => $put), $list, 'one', 5)), 'applied, the file holds the new one');
	pg_assert_same(array('from' => array('|4|old.jpg'), 'to' => array('m1|10|', '|9|b.pdf')), $told(array_map('array_values', ws_assist_picture_plan(array('from' => array('Cover' => array('id' => 4, 'name' => 'old.jpg')),
		'to' => array('Cover' => array('id' => 'm1', 'name' => 'x'), 'Side' => array('id' => 9, 'name' => 'b.pdf'))), $list, 'files'))), 'a file by its id: its name may be another\'s by now');
	pg_assert_same(array('from' => array(), 'to' => array('m1|10|')), $told(array_map('array_values', ws_assist_picture_plan(array('to' => array('sd_3' => 'm1')), $list, 'places'))));
}

// The Undo puts back by the bytes; the field is within the reversible tier.
function test_workspace_assist_picture_more_undo()
{
	pg_assert_same(WS_TIER_REVERSIBLE, ws_change_tier('file', 'update', array('picture')));
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('file', 'update', array('unknown')));
	$row = array('record_type' => 'file', 'action' => 'update', 'record_id' => 5, 'fields' => json_encode(array(array('name' => 'picture', 'from' => 'old', 'to' => 'new', 'put' => array(array('id' => 'm1'))))));
	pg_assert_same(array('action' => 'update', 'fields' => array(array('name' => 'picture', 'from' => 'new', 'to' => 'old'))), ws_agent_undo_reverse($row));
	pg_assert_same('label', ws_change_decision_says('file', 'picture', 'update', true));
}

function test_workspace_assist_picture_more_as()
{
	workspace_assist_picture_site();
	$png = (string) file_get_contents($GLOBALS['wapt']['path']);
	$clear = imagecreatetruecolor(4, 4);
	imagealphablending($clear, false);
	imagesavealpha($clear, true);
	imagefill($clear, 0, 0, imagecolorallocatealpha($clear, 0, 0, 0, 127));
	ob_start();
	imagepng($clear);
	$clear = (string) ob_get_clean();

	pg_assert_same($png, ws_assist_picture_as($png, 'png'), 'the same format is not drawn again');
	$jpg = ws_assist_picture_as($clear, 'jpg');
	pg_assert_same(IMAGETYPE_JPEG, getimagesizefromstring($jpg)[2]);
	$image = imagecreatefromstring($jpg);
	pg_assert_true((imagecolorat($image, 1, 1) & 0xFF) > 250, 'see-through becomes white');
	pg_assert_same('', ws_assist_picture_as('no picture', 'png'));
}

// A new page: the picture stands in its place with its words and size.
function test_workspace_assist_picture_more_places()
{
	ws_assist_pn_load();
	$image = function ($id, $props) {
		return array('_id' => $id, 'type' => 'content', 'props' => $props + array('contentType' => 'image'), 'children' => array());
	};
	$tree = array('_id' => 'r', 'type' => 'root', 'props' => array(), 'children' => array(
		$image('a', array('src' => '/old.jpg', 'alt' => 'Old', 'width' => '350', 'height' => '')),
		$image('b', array('src' => '/b.jpg', 'alt' => 'B', '_bindings' => array('src' => 'image'))),
		array('_id' => 'c', 'type' => 'content', 'props' => array('contentType' => 'text', 'text' => 'Words'), 'children' => array()),
	));

	pg_assert_same(array('a' => 'Old'), ws_assist_picture_places($tree), 'a bound picture and a text are no place');
	$new = array('url' => '/new.png', 'alt' => 'New', 'width' => 800, 'height' => 600);
	$props = ws_assist_picture_placed($tree, array('a' => $new))['children'][0]['props'];
	pg_assert_same(array('/new.png', 'New', '800', ''), array($props['src'], $props['alt'], $props['width'], $props['height']));
	pg_assert_same('Said', ws_assist_picture_placed($tree, array('a' => $new), array('a:alt' => 'Said'))['children'][0]['props']['alt']);
	pg_assert_same(null, ws_assist_picture_placed($tree, array('b' => $new)));
	pg_assert_same(null, ws_assist_picture_placed($tree, array('a' => 'm1')), 'an id never becomes an address');
}

// A file, a job's picture and a canvas in three upload fields of one change.
function test_workspace_assist_picture_more_beside_a_canvas()
{
	$field = array('record_files', array(20), 'Files', '__files');
	$to = array('Cover' => array('id' => 'm1', 'name' => 'A picture', 'new' => 1), 'Banner' => array('id' => 0, 'name' => '', 'new' => 1, 'canvas' => 12), 'Side' => array('id' => 9, 'name' => 'b.pdf', 'new' => 1));
	$from = array_fill_keys(array_keys($to), array('id' => 0, 'name' => ''));

	pg_assert_same($to, ws_cp_pair($field, $from, $to)['to'], 'each is a change');
	pg_assert_same(array_diff_key($to, array('Side' => 0)), ws_cp_pair($field, array('Side' => array('id' => 9, 'name' => 'b.pdf')) + $from, $to)['to'], 'but the file it holds');

	$row = array('assist_job_id' => 7, 'fields' => json_encode(array(array('name' => 'files', 'from' => null, 'to' => $to))));
	pg_assert_true(ws_change_job_pictures($row) && ws_change_takes_canvas($row), 'both are laid as it is applied');
	pg_assert_true(strpos(pg_test_function_source('ws_change_apply'), 'ws_change_covers_lay($viewer, $change, (array) $pictures + $laid)') !== false, 'the canvas over the pictures');

	$sides = ws_assist_picture_plan(array('to' => $to), array('m1' => array('id' => 'm1', 'file_id' => 10, 'alt' => '')), 'files');
	pg_assert_same(array('', 'A canvas', ''), array_column($sides['to'], 'title'), 'the card names the canvas too');
	pg_assert_same(array('Cover', 'Banner', 'Side'), array_column($sides['to'], 'field'), 'each with its field');
	$shown = ws_assist_picture_shown($sides['to'][1], null, 'missing');
	pg_assert_same(array('A canvas', '', 'Its file was deleted.', true), array($shown['title'], $shown['thumb'], $shown['note'], $shown['new']), 'a canvas that is gone');
}

// Each kind of picture an upload field can get, for a reader who may open it
// and for one who may not: named for both, its picture and address for the
// first alone. File 7 is a site's, 71 drawn in a conversation, 72 the canvas
// of message 12, 73 one not drawn yet, 10 made by the job.
function test_workspace_assist_picture_more_drawer_of_a_record()
{
	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PATH', '/');
function lang($text) { return is_array($text) ? str_replace('{var:1}', is_array($text['vars']) ? $text['vars'][0] : $text['vars'], $text['string']) : $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function e($text) { return addslashes((string) $text); }
function encode_url_path($text) { return rawurlencode($text); }
function ws_file_thumb_url($url) { return $url . '&thumb'; }
function pg_photo_route_host_allowed($url) { return strpos($url, 'https://api.openverse.org/') === 0; }
function pg_files_refusals($ids, $viewer) { return ($viewer['id'] === 1) ? array() : array_fill_keys($ids, 'workspace'); }
function ws_change_types() { return array_fill_keys(array('form', 'record_new'), array('fields' => array('files' => array('record_files', array(20), 'Files', '__files')))); }
function ws_change_field($type, $name) { return $type['fields'][$name] ?? null; }
function ws_message($id) { return array('id' => $id, 'file_id' => ($id === 12) ? 72 : 73, 'deleted_at' => 0); }
function ws_canvas_message_states($ids) { return array(73 => array('pending' => true)); }
function ws_canvas_open_doc($id) { return ($id === 71) ? json_decode('{"layers":[{"type":"svg","markup":"<g><text>Sale</text></g>"}]}') : null; }
function ws_change_form_id_of($row, $values) { return 3; }
function ws_change_form_known($id) { return array('name' => 'Blog', 'fields' => array('cover' => array('label' => 'Cover picture:'))); }
function ws_change_answer_label($label, $name) { return ($label !== '') ? rtrim($label, ':') : $name; }
function ws_plain_field_words($text) { return (string) $text; }
function ws_change_name_value() { return null; }
function ws_assist_diff_correct_html() { return ''; }
function ws_canvas_ai_photo_load() {}
function pg_photo_credit_text($credit) { return 'Photo by ' . $credit['creator']; }
function db_value($sql) {
	return json_encode(array('made' => array(array('id' => 'm1', 'kind' => 'picture', 'state' => 'done', 'status' => 'done', 'file_id' => 10, 'name' => 'made.png', 'alt' => 'A loaf')),
		'photos' => array(array('id' => 'p1', 'source' => 'openverse', 'photo' => 'x', 'title' => 'Bread', 'alt' => 'Bread', 'thumb' => 'https://api.openverse.org/v1/x', 'credit' => array('source' => 'openverse', 'creator' => 'Maria', 'license' => 'cc0')))));
}
function db_items($sql) {
	$GLOBALS['asked'] = ($GLOBALS['asked'] ?? 0) + 1;
	// Message 14 is deleted.
	if (strpos($sql, 'FROM ws_messages')) {
		return array_values(array_filter(array(array('id' => 12, 'file_id' => 72), array('id' => 13, 'file_id' => 73)), function ($row) use ($sql) { return preg_match('/\b' . $row['id'] . '\b/', substr($sql, strpos($sql, 'IN ('))); }));
	}
	$names = array(7 => 'site.jpg', 71 => 'drawn.png', 72 => 'canvas.png', 73 => 'blank.png', 10 => 'made.png', 8 => 'plan.pdf');
	preg_match('/id IN \(([0-9,]+)\)/', $sql, $ids);
	return array_map(function ($id) use ($names) { return array('id' => $id, 'name' => $names[$id] ?? '', 'timestamp' => 5); }, array_filter(array_map('intval', explode(',', $ids[1] ?? '')), function ($id) use ($names) { return isset($names[$id]); }));
}
function db_item($sql) { return $GLOBALS['change']; }
function ws_keeper_change_publishes($change) { return false; }
foreach (array('assist_picture', 'change_picture', 'change_cover', 'assist_picture_card', 'assist_record_new') as $file) {
	eval('?>' . preg_replace('/^\s*require_once\(.*\n/m', '', file_get_contents($pg_dir . '/includes/workspace/' . $file . '.php')));
}
if (!function_exists('ws_assist_made_done')) {
	function ws_assist_made_done($config) { return (array) ($config['made'] ?? array()); }
}
$new = function ($id, $name = '', $more = array()) { return array('id' => $id, 'name' => $name, 'new' => 1) + $more; };
$to = array('cover' => $new(0, '', array('canvas' => 'file:71')), 'b' => $new(0, '', array('canvas' => 12)), 'c' => $new(0, '', array('canvas' => 13)),
	'd' => $new(7, 'site.jpg'), 'e' => $new('m1', 'A picture'), 'f' => $new('p1', 'Photo'), 'g' => $new(8, 'plan.pdf'), 'h' => $new(99, 'gone.jpg'));
$out = array();
foreach (array('all' => $to, 'alone' => array('cover' => $to['cover'])) as $case => $files) {
	$change = array('id' => 5, 'assist_job_id' => 2, 'record_type' => 'record_new', 'record_id' => 0, 'action' => 'create', 'status' => 'pending', 'fields' => json_encode(array(
		array('name' => 'files', 'from' => null, 'to' => $files))));
	foreach (array(1, 2) as $reader) {
		$data = ws_assist_picture_record_files(array('id' => $reader), array('change_id' => 5, 'hidden' => false, 'status' => 'pending', 'pictures' => array()));
		foreach ($data['pictures']['files']['to'] as $one) {
			$out[$case][$reader][$one['field']] = array($one['title'], $one['thumb'], $one['note']);
		}
		$out[$case . '_label'][$reader] = array($data['pictures']['files']['to'][0]['label'], $data['pictures']['files']['to'][0]['said'] !== '');
	}
}
$words = array('reason' => '', 'notes' => array(), 'looked' => array(), 'rule' => '', 'warning' => '', 'approvals' => '', 'may_apply' => false, 'may_dismiss' => false, 'url' => '', 'title' => '');
$out['html'] = ws_assist_rn_diff_html($data + $words, $change, array('cover' => 'Cover picture'), 'Blog')['body'];
$out['hidden'] = ws_assist_picture_record_files(array('id' => 1), array('change_id' => 5, 'hidden' => true, 'status' => 'pending', 'pictures' => array()))['pictures'];
$change['record_type'] = 'page';
$out['page'] = ws_assist_picture_record_files(array('id' => 1), array('change_id' => 5, 'hidden' => false, 'status' => 'pending', 'pictures' => array()))['pictures'];
// The row of the work card.
$change['record_type'] = 'record_new';
$card = function ($canvases, $reader) use ($new, $change) {
	$changes = array();
	foreach ($canvases as $at => $canvas) {
		$changes[] = array('id' => $at + 1, 'fields' => json_encode(array(array('name' => 'files', 'from' => null, 'to' => array('cover' => $new(0, '', array('canvas' => $canvas))))))) + $change;
	}
	$GLOBALS['asked'] = 0;
	return array_map('ws_assist_picture_row_html', ws_assist_picture_sides(array('id' => $reader), $changes, true));
};
foreach (array(1, 2) as $reader) {
	$out['card'][$reader] = $card(array('file:71', 12, 13, 14), $reader);
	$out['asked'][] = $GLOBALS['asked'];
}
$card(array(12), 1);
$out['asked'][] = $GLOBALS['asked'];
$swap = array('fields' => json_encode(array(array('name' => 'files', 'from' => array('cover' => array('id' => 7, 'name' => 'site.jpg')), 'to' => array('cover' => $new(0, '', array('canvas' => 12))))))) + $change;
$out['swap'] = array_map('ws_assist_picture_row_html', ws_assist_picture_sides(array('id' => 1), array($swap), true))[5];
$site = array('fields' => json_encode(array(array('name' => 'files', 'from' => null, 'to' => array('cover' => $to['d']))))) + $change;
$out['site'] = array_map('ws_assist_picture_row_html', ws_assist_picture_sides(array('id' => 1), array($site), true))[5];
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	$closed = 'You may not open its folder.';
	pg_assert_same(null, $run['error'] ?? null);
	pg_assert_same(array(
		'cover' => array('drawn.png', '/drawn.png?v=5&thumb', ''), 'b' => array('canvas.png', '/canvas.png?v=5&thumb', ''), 'c' => array('blank.png', '', ''),
		'd' => array('site.jpg', '/site.jpg?v=5&thumb', ''), 'e' => array('made.png', '/made.png?v=5&thumb', ''), 'f' => array('Photo “Bread”', 'https://api.openverse.org/v1/x', ''),
		'g' => array('plan.pdf', '', ''), 'h' => array('gone.jpg', '', 'Its file was deleted.'),
	), $run['all'][1], 'one who may open them');
	pg_assert_same(array(
		'cover' => array('A canvas', '', $closed), 'b' => array('A canvas', '', $closed), 'c' => array('A canvas', '', $closed),
		'd' => array('site.jpg', '', $closed), 'e' => array('A picture', '', $closed), 'f' => array('Photo “Bread”', 'https://api.openverse.org/v1/x', ''),
		'g' => array('plan.pdf', '', $closed), 'h' => array('gone.jpg', '', 'Its file was deleted.'),
	), $run['all'][2], 'one who may not');
	pg_assert_same(array('cover' => array('drawn.png', '/drawn.png?v=5&thumb', '')), $run['alone'][1], 'a canvas and nothing else');
	pg_assert_same(array('Cover picture', true), $run['alone_label'][1], 'its field, and that a text is part of the drawing');
	pg_assert_contains('<td>Cover picture</td><td><ul class="ws-diff-pics">', $run['html']);
	pg_assert_same(false, strpos($run['html'], 'drawn.png'), 'nothing of it for who may not open it');
	pg_assert_same(array(), $run['hidden'], 'no values, no pictures');
	pg_assert_same(array(), $run['page'], 'another kind keeps its own');

	// The row of the work card, for a canvas and nothing else.
	$card = $run['card'];
	pg_assert_contains('src="/drawn.png?v=5&amp;thumb"', $card[1][1], 'a conversation\'s file');
	pg_assert_contains('src="/canvas.png?v=5&amp;thumb"', $card[1][2], 'a message\'s canvas');
	pg_assert_true((strpos($card[1][3], '<img') === false) && (strpos($card[1][3], 'blank.png') !== false), 'one not drawn yet is named');
	pg_assert_contains('A canvas · Its file was deleted.', $card[1][4], 'one that is gone');

	foreach (array(1, 2, 3) as $id) {
		pg_assert_contains('A canvas · ' . $closed, $card[2][$id]);
		pg_assert_false((bool) preg_match('/<img|\.png/', $card[2][$id]), 'no picture, name or address for who may not open it');
	}

	pg_assert_same($run['asked'][0], $run['asked'][2], 'four canvases ask as often as one');
	pg_assert_true((strpos($run['swap'], '/site.jpg') < strpos($run['swap'], 'bi-arrow-right')) && (strpos($run['swap'], 'bi-arrow-right') < strpos($run['swap'], '/canvas.png')), 'the old picture, an arrow, the canvas');
	pg_assert_same('', $run['site'], 'a file of the site alone stays in words');
	pg_assert_contains("implode(',', \$holders) . \")\"), true));", pg_test_function_source('ws_assist_cards_map'), 'the card asks for a canvas alone');
}
