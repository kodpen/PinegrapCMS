<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the stock photos an agent places on a canvas
 * (includes/workspace/canvas_photos.php): the host check, the search
 * addresses and answers of Openverse and Unsplash read as the editor's
 * model reads them, the credit line, the picture layer with its credit, the
 * read showing it, and the rows of the two routes. No network.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_edit.php');

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_canvas.php');

// An Openverse record as the API answers one.
function workspace_canvas_photos_openverse_raw($over = array())
{
	return $over + array(
		'id' => 'A1B2C3D4-0000-4000-8000-00000000000F', 'title' => ' Pine cone ', 'creator' => 'Ada', 'creator_url' => 'https://example.org/ada',
		'license' => 'CC0', 'license_url' => 'https://creativecommons.org/publicdomain/zero/1.0/', 'foreign_landing_url' => 'http://example.org/page',
		'url' => 'https://elsewhere.example/raw.jpg', 'width' => 4000, 'height' => 3000,
	);
}

// An Unsplash photo as the API answers one.
function workspace_canvas_photos_unsplash_raw($over = array())
{
	return $over + array(
		'id' => 'Ab_9-x', 'width' => 6000, 'height' => 4000, 'alt_description' => 'a pine forest',
		'urls' => array('regular' => 'https://images.unsplash.com/photo-1?w=1080', 'small' => 'https://images.unsplash.com/photo-1?w=400'),
		'links' => array('html' => 'https://unsplash.com/photos/Ab_9-x', 'download_location' => 'https://api.unsplash.com/photos/Ab_9-x/download?ixid=1'),
		'user' => array('name' => 'Grace', 'links' => array('html' => 'https://unsplash.com/@grace')),
	);
}

function test_workspace_canvas_photos_host_allowed()
{
	pg_assert_true(ws_canvas_photo_host_allowed('https://api.openverse.org/v1/images/?q=a'), 'Openverse\'s API');
	pg_assert_true(ws_canvas_photo_host_allowed('https://api.unsplash.com/photos/x'), 'Unsplash\'s API');
	pg_assert_true(ws_canvas_photo_host_allowed('https://images.unsplash.com/photo-1'), 'Unsplash\'s pictures');
	pg_assert_true(ws_canvas_photo_host_allowed('https://pixabay.com/get/a.jpg') && ws_canvas_photo_host_allowed('https://cdn.pixabay.com/a.jpg'), 'Pixabay\'s pictures');

	foreach (array('http://api.openverse.org/v1/', 'https://api.openverse.org:8443/v1/', 'https://u:p@api.unsplash.com/', 'https://evil.example/?h=api.unsplash.com',
		'https://api.openverse.org.evil.example/', 'https://evil.pixabay.com/a.jpg', 'https://127.0.0.1/', 'https://api.unsplash.com/a b', null, 'ftp://api.unsplash.com/') as $url) {
		pg_assert_same(false, ws_canvas_photo_host_allowed($url), 'refused: ' . var_export($url, true));
	}
}

function test_workspace_canvas_photos_openverse_shaping()
{
	pg_assert_same('https://api.openverse.org/v1/images/?q=pine%20cone&license=cc0,pdm&category=photograph&page_size=20&page=2', ws_canvas_photo_openverse_search_url(' pine cone ', 2), 'as M.openverseListUrl()');
	pg_assert_same('', ws_canvas_photo_openverse_search_url('  ', 1), 'no search without words');
	pg_assert_true(strpos(ws_canvas_photo_openverse_search_url('a', 0), '&page=1') !== false, 'a page from 1');

	$record = ws_canvas_photo_openverse_record(workspace_canvas_photos_openverse_raw());
	pg_assert_same('a1b2c3d4-0000-4000-8000-00000000000f', $record['id'], 'the id in lower case');
	pg_assert_same('https://api.openverse.org/v1/images/a1b2c3d4-0000-4000-8000-00000000000f/thumb/', $record['thumb'], 'the preview on Openverse\'s own proxy, never the record\'s address');
	pg_assert_same($record['thumb'] . '?full_size=true', $record['full'], 'the full size on the proxy');
	pg_assert_same(array('Pine cone', 'Ada', 'cc0', ''), array($record['title'], $record['creator'], $record['license'], $record['page']), 'trimmed, licence in lower case, a link only over https');
	pg_assert_same(null, ws_canvas_photo_openverse_record(workspace_canvas_photos_openverse_raw(array('license' => 'by'))), 'another licence is dropped');
	pg_assert_same(null, ws_canvas_photo_openverse_record(workspace_canvas_photos_openverse_raw(array('id' => '../x'))), 'an id that is no UUID is dropped');

	$list = ws_canvas_photo_openverse_list(array('page' => 1, 'page_count' => 3, 'results' => array(workspace_canvas_photos_openverse_raw(), workspace_canvas_photos_openverse_raw(array('license' => 'by-sa')))));
	pg_assert_same(array(1, true), array(count($list['photos']), $list['more']), 'usable records and a next page');
	pg_assert_same(array('photos' => array(), 'more' => false), ws_canvas_photo_openverse_list('nonsense'), 'an answer that is no list');
}

function test_workspace_canvas_photos_unsplash_shaping()
{
	pg_assert_same('https://api.unsplash.com/photos?order_by=popular&per_page=20&page=1', ws_canvas_photo_unsplash_search_url('', 1), 'popular photos without words');
	pg_assert_same('https://api.unsplash.com/search/photos?query=pine%20forest&per_page=20&page=3', ws_canvas_photo_unsplash_search_url('pine forest', 3), 'a search, with no key in the address');

	$record = ws_canvas_photo_unsplash_record(workspace_canvas_photos_unsplash_raw());
	pg_assert_same(array('Ab_9-x', 'https://images.unsplash.com/photo-1?w=1080', 'https://images.unsplash.com/photo-1?w=400', 'Grace'), array($record['id'], $record['src'], $record['thumb'], $record['name']), 'as pgUnsplash.pure.photo()');
	pg_assert_same('https://unsplash.com/@grace?utm_source=pinegrap&utm_medium=referral', $record['profile'], 'the referral on the profile');
	pg_assert_same('https://api.unsplash.com/photos/Ab_9-x/download?ixid=1', $record['download'], 'the download address on Unsplash\'s API');

	$elsewhere = ws_canvas_photo_unsplash_record(workspace_canvas_photos_unsplash_raw(array('links' => array('html' => 'https://unsplash.com/photos/x', 'download_location' => 'https://evil.example/d'))));
	pg_assert_same('', $elsewhere['download'], 'a download address elsewhere is never called');
	pg_assert_same(null, ws_canvas_photo_unsplash_record(workspace_canvas_photos_unsplash_raw(array('urls' => array('regular' => 'https://evil.example/p.jpg')))), 'a picture off Unsplash\'s host is dropped');

	$popular = ws_canvas_photo_unsplash_list(array_fill(0, 20, workspace_canvas_photos_unsplash_raw()), 1);
	pg_assert_same(array(20, true), array(count($popular['photos']), $popular['more']), 'a full popular page has a next one');
	$search = ws_canvas_photo_unsplash_list(array('total_pages' => 2, 'results' => array(workspace_canvas_photos_unsplash_raw())), 2);
	pg_assert_same(array(1, false), array(count($search['photos']), $search['more']), 'the last page of a search');
}

function test_workspace_canvas_photos_credit_and_answer()
{
	$open = ws_canvas_photo_openverse_record(workspace_canvas_photos_openverse_raw());
	$credit = ws_canvas_photo_layer_credit('openverse', $open);
	pg_assert_same(array('source', 'title', 'creator', 'creatorUrl', 'license', 'licenseUrl', 'page'), array_keys($credit), 'the credit M.openverseLayer() keeps');
	pg_assert_same('Photo by Ada via Openverse · CC0 (no rights reserved)', ws_canvas_photo_credit_line($credit), 'the panel\'s words');
	pg_assert_same('Photo by an unknown author via Openverse · Public domain', ws_canvas_photo_credit_line(array('source' => 'openverse', 'license' => 'pdm', 'creator' => ' ')), 'no creator, public domain');

	$uns = ws_canvas_photo_unsplash_record(workspace_canvas_photos_unsplash_raw());
	pg_assert_same('Photo by Grace on Unsplash', ws_canvas_photo_credit_line(ws_canvas_photo_layer_credit('unsplash', $uns)), 'the Unsplash credit');
	pg_assert_same('', ws_canvas_photo_credit_line(array('source' => 'unsplash', 'name' => 'Grace', 'profile' => 'https://evil.example', 'page' => 'https://unsplash.com/x')), 'links off unsplash.com show nothing, as M.pictureCredit()');
	pg_assert_same('', ws_canvas_photo_credit_line(array('source' => 'openverse', 'license' => 'by')), 'another licence shows nothing');
	pg_assert_same('', ws_canvas_photo_credit_line('x'), 'no credit');

	// Another source, and a licence the panel has no words for, by the names the answer gave.
	$named = array('source' => 'pixabay', 'sourceName' => 'Pixabay', 'license' => 'pixabay', 'licenseName' => 'Pixabay Content License', 'id' => 'pixabay:1') + $open;
	$credit = ws_canvas_photo_layer_credit('openverse', $named);
	pg_assert_same(array('source', 'title', 'creator', 'creatorUrl', 'license', 'licenseUrl', 'page', 'sourceName', 'licenseName'), array_keys($credit));
	pg_assert_same('Photo by Ada on Pixabay · Pixabay Content License', ws_canvas_photo_credit_line($credit));
	pg_assert_same('Photo by an unknown author on Pixabay · Pixabay Content License', ws_canvas_photo_credit_line(array('creator' => '') + $credit));
	pg_assert_same('', ws_canvas_photo_credit_line(array('sourceName' => '') + $credit), 'no name, no line');
	$by = ws_canvas_photo_layer_credit('openverse', array('source' => 'openverse', 'sourceName' => 'Openverse', 'license' => 'by', 'licenseName' => 'CC BY 4.0') + $open);
	pg_assert_same('Photo by Ada on Openverse · CC BY 4.0', ws_canvas_photo_credit_line($by));
	$same = ws_canvas_photo_layer_credit('openverse', array('source' => 'openverse', 'sourceName' => 'Openverse', 'licenseName' => 'CC0') + $open);
	pg_assert_same(ws_canvas_photo_layer_credit('openverse', $open), $same, 'Openverse\'s own keep their words');
	pg_assert_same('Pixabay', ws_canvas_photo_picture('openverse', array('title' => '') + $named, array())['fileName'], 'a photo without a title is named by its source');

	$answer = ws_canvas_photo_answer('unsplash', $uns);
	pg_assert_same(array('id', 'preview', 'width', 'height', 'author', 'license', 'credit'), array_keys($answer), 'only what a caller needs to choose');
	pg_assert_same(array('Ab_9-x', 'Grace', 'unsplash'), array($answer['id'], $answer['author'], $answer['license']), 'its id, author and licence');
	pg_assert_true(strpos(json_encode($answer), 'download') === false, 'no download address in the answer');
	pg_assert_same('cc0', ws_canvas_photo_answer('openverse', $open)['license'], 'the Openverse licence');
}

function test_workspace_canvas_photos_refusal()
{
	pg_assert_same('down', ws_canvas_stock_refusal(null), 'nothing came back');
	pg_assert_same('busy', ws_canvas_stock_refusal(array('status' => 429)), 'the rate limit');
	pg_assert_same('missing', ws_canvas_stock_refusal(array('status' => 404)), 'an unknown photo');
	pg_assert_same('down', ws_canvas_stock_refusal(array('status' => 401)), 'a refused key says nothing of the key');
	pg_assert_same('down', ws_canvas_stock_refusal(array('status' => 200, 'capped' => true)), 'an answer over its cap');
	pg_assert_same('', ws_canvas_stock_refusal(array('status' => 200, 'capped' => false)), 'usable');
}

function test_workspace_canvas_photos_layer_and_read()
{
	$doc = json_decode(json_encode(ws_canvas_from_svg('<svg xmlns="http://www.w3.org/2000/svg" width="1000" height="500"><rect width="1000" height="500" fill="#eeeeee"/></svg>')['doc']), true);
	$open = ws_canvas_photo_openverse_record(workspace_canvas_photos_openverse_raw());
	$uns = ws_canvas_photo_unsplash_record(workspace_canvas_photos_unsplash_raw());
	$pictures = array(
		'o' => ws_canvas_photo_picture('openverse', $open, array('id' => 7, 'url' => '/pine-cone.jpg', 'width' => 400, 'height' => 300)),
		'u' => ws_canvas_photo_picture('unsplash', $uns, array()),
	);
	$resolve = function ($op) use ($pictures) {
		return $pictures[$op['file']] ?? null;
	};

	$done = ws_canvas_edit_apply($doc, array(
		array('op' => 'add', 'type' => 'picture', 'file' => 'o', 'name' => 'cone'),
		array('op' => 'add', 'type' => 'picture', 'file' => 'u', 'x' => 0, 'y' => 0, 'w' => 300, 'h' => 200),
	), null, $resolve);
	pg_assert_same('', $done['error'], 'placed');

	$o = $done['doc']['layers'][1];
	pg_assert_same(array('image', '/pine-cone.jpg', 7, 'Pine cone', 'Pine cone', 'cone'), array($o['type'], $o['src'], $o['fileId'], $o['alt'], $o['fileName'], $o['name']), 'a picture of the kept file with its text');
	pg_assert_same(ws_canvas_photo_layer_credit('openverse', $open), $o['credit'], 'its credit as the editor keeps it');
	pg_assert_same(array(266.67, 200), array($o['w'], $o['h']), 'sized as any added picture: at most 40 % of the board');

	$u = $done['doc']['layers'][2];
	pg_assert_same(array('https://images.unsplash.com/photo-1?w=1080', false, 'a pine forest', 300, 200), array($u['src'], isset($u['fileId']), $u['alt'], $u['w'], $u['h']), 'the returned address, no file, its box');
	pg_assert_same('unsplash', $u['credit']['source'], 'the Unsplash credit');

	$read = ws_canvas_layer_read($o);
	pg_assert_same('Photo by Ada via Openverse · CC0 (no rights reserved)', $read['credit'], 'the read shows the credit line');
	pg_assert_same(null, ws_canvas_layer_read($done['doc']['layers'][0])['credit'], 'a layer without one');
	pg_assert_true(array_key_exists('credit', ws_api_canvas_returns()['layers'][0]), 'declared in the read');
}

function test_workspace_canvas_photos_rows()
{
	$routes = array_column(ws_canvas_api_routes(), null, 'id');
	$search = $routes['workspace.canvas.photos'] ?? null;
	$place = $routes['workspace.messages.canvas.photo'] ?? null;

	pg_assert_true(is_array($search) && is_array($place), 'both routes');
	pg_assert_same(array('GET', '/workspace/canvas/photos', 'workspace:read'), array($search['method'], $search['path'], $search['scope']), 'the search reads');
	pg_assert_same(array('POST', '/workspace/messages/{id}/canvas/photo', 'workspace:write', true), array($place['method'], $place['path'], $place['scope'], $place['dry_run']), 'the placing writes, with a dry run');
	pg_assert_same(PG_PHOTO_ROUTE_ID, array_column($place['params'], 'max_length', 'name')['photo'], 'a photo\'s id with its source');
	pg_assert_same(array(true, true), array(!isset($search['mcp']), !isset($place['mcp'])), 'both are MCP tools: no own-words write');

	$params = array_column($place['params'], null, 'name');
	pg_assert_same(array('openverse', 'unsplash'), $params['source']['values'], 'the two sources');
	pg_assert_true(isset($params['version'], $params['photo'], $params['x'], $params['w']), 'version, photo and a box');
	pg_assert_true(isset($place['returns']['photo']['credit']), 'the answer names the credit');
}

function test_workspace_canvas_photos_search_page_past_the_end()
{
	// Openverse refuses a page past its last one (or past the 240 results a
	// keyless caller may page through) with 400; that is an empty last page,
	// not a source that did not answer.
	foreach (array(400, 404) as $status) {
		pg_assert_same(array('error' => '', 'photos' => array(), 'more' => false), ws_canvas_photo_search_read('openverse', array('status' => $status, 'body' => '{"detail":"Invalid page."}', 'capped' => false), 13), 'status ' . $status . ': an empty page');
	}

	pg_assert_same('busy', ws_canvas_photo_search_read('openverse', array('status' => 429, 'body' => '', 'capped' => false), 1)['error'], 'the rate limit stays busy');
	pg_assert_same('down', ws_canvas_photo_search_read('unsplash', null, 1)['error'], 'nothing came back');

	$answer = json_encode(array('page' => 2, 'page_count' => 3, 'results' => array(workspace_canvas_photos_openverse_raw())));
	$read = ws_canvas_photo_search_read('openverse', array('status' => 200, 'body' => $answer, 'capped' => false), 2);
	pg_assert_same(array('', 1, true), array($read['error'], count($read['photos']), $read['more']), 'a usable page');
}

function test_workspace_canvas_photos_more_within_the_route()
{
	$routes = array_column(ws_canvas_api_routes(), null, 'id');
	$page = array_column($routes['workspace.canvas.photos']['params'], null, 'name')['page'];
	pg_assert_same(ws_canvas_photo_page_max(), $page['max'], 'the route\'s last page');

	$last = ws_canvas_photo_page_max();
	$search = json_encode(array('total_pages' => 400, 'results' => array(workspace_canvas_photos_unsplash_raw())));
	pg_assert_same(false, ws_canvas_photo_search_read('unsplash', array('status' => 200, 'body' => $search, 'capped' => false), $last)['more'], 'no next page the route refuses');
	pg_assert_same(true, ws_canvas_photo_search_read('unsplash', array('status' => 200, 'body' => $search, 'capped' => false), $last - 1)['more'], 'the page before it has one');

	$popular = json_encode(array_fill(0, 20, workspace_canvas_photos_unsplash_raw()));
	pg_assert_same(false, ws_canvas_photo_search_read('unsplash', array('status' => 200, 'body' => $popular, 'capped' => false), $last)['more'], 'nor on the popular list');
}

function test_workspace_canvas_photos_file_stem()
{
	// The kept file's name: a dot in the title would give it another
	// extension the upload rules refuse ("flickr.com.png"), so the photo
	// could never be kept.
	foreach (array('Photo from flickr.com', 'config.ini', 'run.sh', 'Lake.PHP') as $title) {
		$stem = ws_canvas_photo_file_stem($title);
		pg_assert_same(false, pg_upload_name_blocked($stem . '.png'), 'kept: ' . $title);
		pg_assert_true(strpos($stem, '.') === false, 'no dot: ' . $title);
	}

	pg_assert_same('Pine cone', ws_canvas_photo_file_stem(' Pine cone '), 'a plain title as it is');
	pg_assert_same('Openverse', ws_canvas_photo_file_stem(''), 'no title');
	pg_assert_same('Openverse', ws_canvas_photo_file_stem(' ... '), 'only dots');
}

// A photo with a quarter turn in its Exif is shown with its sides swapped, so
// that is the size its layer is made in; the bytes stay as they came.
function test_workspace_canvas_photos_shown_size()
{
	if (!function_exists('imagejpeg')) {
		pg_assert_true(true, 'no GD here');
		return;
	}

	$image = imagecreatetruecolor(12, 8);
	ob_start();
	imagejpeg($image);
	$jpeg = (string) ob_get_clean();
	pg_image_destroy($image);

	foreach (array(1 => array(12, 8), 3 => array(12, 8), 6 => array(8, 12), 8 => array(8, 12)) as $orientation => $size) {
		$exif = "Exif\x00\x00II" . pack('vVv', 42, 8, 1) . pack('vvVvv', 0x0112, 3, 1, $orientation, 0) . pack('V', 0);
		$photo = substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2);
		$checked = ws_canvas_photo_checked($photo);
		pg_assert_same($size, array($checked[2], $checked[3]), 'orientation ' . $orientation);
		pg_assert_true($checked[0] === $photo, 'the photo as it came');
	}

	$plain = ws_canvas_photo_checked($jpeg);
	pg_assert_same(array(12, 8), array($plain[2], $plain[3]), 'no Exif');
}
