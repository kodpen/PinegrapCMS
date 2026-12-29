<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a picture a job takes from a page it read
 * (includes/workspace/assist_source_picture.php): which pictures of a page
 * are told, the ids they get, the guards of the fetch (a private address, a
 * redirect to one, a wrong type, a size), the pixels kept without their
 * metadata, the file's name, and the line that names the source, which stays
 * in the record's text. The model and the source are stand-ins.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_source_picture.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function source_picture_test_bytes($type, $width, $height)
{
	$image = imagecreatetruecolor($width, $height);
	imagefilledrectangle($image, 0, 0, (int) ($width / 2), $height, imagecolorallocate($image, 200, 30, 30));
	ob_start();
	call_user_func('image' . $type, $image);

	return (string) ob_get_clean();
}

// A request that answers by address and keeps what was asked.
function source_picture_test_request($answers, &$asked)
{
	return function ($url) use ($answers, &$asked) {
		$asked[] = $url;

		return ($answers[$url] ?? array()) + array('ok' => false, 'status' => 404, 'body' => '', 'error' => '', 'headers' => array());
	};
}

function test_source_picture_of_page()
{
	$html = '<html><head><meta property="og:image" content="/share.jpg"><script>var a = "<img src=/no.jpg>";</script></head><body>'
		. '<!-- <img src="/hidden.jpg"> --><img alt="Tea &amp; cups" src="https://cdn.example.org/tea.jpg#x"><img src="data:image/gif;base64,AA" data-src="late.png">'
		. '<img src="logo.svg"><img src="dot.gif" width="1" height="1"><img src="http://127.0.0.1/a.jpg"><img src="http://intranet.local/a.jpg"><img src="javascript:x()"><img src="/share.jpg" alt="Harvest"></body></html>';

	pg_assert_same(array(
		array('url' => 'https://news.example.org/share.jpg', 'alt' => 'Harvest'),
		array('url' => 'https://cdn.example.org/tea.jpg', 'alt' => 'Tea & cups'),
		array('url' => 'https://news.example.org/a/late.png', 'alt' => ''),
	), ws_source_pictures_of_page($html, 'https://news.example.org/a/b'));
	pg_assert_same(WS_SOURCE_PICTURES_PAGE, count(ws_source_pictures_of_page(implode('', array_map(function ($n) {
		return '<img src="/' . $n . '.jpg">';
	}, range(1, 40))), 'https://a.com/')));
}

function test_source_picture_ids()
{
	$first = ws_source_pictures_add(array(), array(array('url' => 'https://a.com/1.jpg', 'alt' => ''), array('url' => 'https://a.com/2.jpg', 'alt' => '')), 'https://a.com/');
	pg_assert_same(array('s1', 's2'), $first['ids']);

	$again = ws_source_pictures_add($first['list'], array(array('url' => 'https://a.com/2.jpg', 'alt' => ''), array('url' => 'https://b.com/2.jpg', 'alt' => '')), 'https://a.com/');
	pg_assert_same(array('s2', 's3'), $again['ids'], 'a page read again gives the ids it gave');

	$full = array_fill(1, WS_SOURCE_PICTURES_JOB, array('url' => 'x', 'page' => 'y'));
	pg_assert_same(array(''), ws_source_pictures_add($full, array(array('url' => 'https://a.com/1.jpg', 'alt' => '')), 'https://a.com/')['ids']);
}

function test_source_picture_read_tells_them()
{
	$asked = array();
	$request = source_picture_test_request(array('https://a.com/x' => array('status' => 200, 'body' => '<p>Tea</p><img src="/t.jpg">', 'headers' => array('content-type' => 'text/html')),
		'https://a.com/t.json' => array('status' => 200, 'body' => '{"a":"<img src=/t.jpg>"}', 'headers' => array('content-type' => 'application/json'))), $asked);

	pg_assert_same(array(array('url' => 'https://a.com/t.jpg', 'alt' => '')), ws_assist_outside_fetch('https://a.com/x', array('https://a.com/'), $request)['pictures']);
	pg_assert_same(array(), ws_assist_outside_fetch('https://a.com/t.json', array('https://a.com/'), $request)['pictures']);
	pg_assert_contains('ws_source_pictures_told(', pg_test_function_source('ws_assist_outside_run'));
}

function test_source_picture_guards()
{
	$png = source_picture_test_bytes('png', 400, 300);
	$to = function ($place) {
		return array('status' => 302, 'headers' => array('location' => $place));
	};
	$asked = array();
	$request = source_picture_test_request(array(
		'https://cdn.example.org/ok'     => array('status' => 200, 'body' => $png, 'headers' => array('content-type' => 'text/html')),
		'https://cdn.example.org/moved'  => $to('https://other.example.net/ok'),
		'https://other.example.net/ok'   => array('status' => 200, 'body' => $png),
		'https://cdn.example.org/in'     => $to('http://127.0.0.1/a'),
		'https://cdn.example.org/meta'   => $to('http://169.254.169.254/latest'),
		'https://cdn.example.org/port'   => $to('https://other.example.net:8443/ok'),
		'https://cdn.example.org/loop'   => $to('https://cdn.example.org/loop'),
		'https://cdn.example.org/svg'    => array('status' => 200, 'body' => '<svg xmlns="http://www.w3.org/2000/svg" width="900" height="900"/>', 'headers' => array('content-type' => 'image/png')),
		'https://cdn.example.org/page'   => array('status' => 200, 'body' => '<html></html>', 'headers' => array('content-type' => 'image/jpeg')),
		'https://cdn.example.org/small'  => array('status' => 200, 'body' => source_picture_test_bytes('png', 400, 90)),
		'https://cdn.example.org/heavy'  => array('status' => 200, 'body' => $png . str_repeat('x', WS_SOURCE_PICTURES_BYTES)),
	), $asked);

	pg_assert_same($png, ws_source_picture_fetch('https://cdn.example.org/ok', $request)['bytes'] ?? '', 'its type is told by its bytes');
	pg_assert_same($png, ws_source_picture_fetch('https://cdn.example.org/moved', $request)['bytes'] ?? '');

	foreach (array('in', 'meta', 'port', 'loop', 'svg', 'page', 'small', 'heavy', 'gone') as $bad) {
		pg_assert_true(isset(ws_source_picture_fetch('https://cdn.example.org/' . $bad, $request)['error']), $bad);
	}

	pg_assert_true(isset(ws_source_picture_fetch('http://192.168.1.4/a.png', $request)['error']));
	pg_assert_same(array(), array_values(preg_grep('#127\.0|169\.254|192\.168|:8443#', $asked)), 'an address inside is never asked');
}

// A redirect leaves the ticked source: its address is asked of too.
function test_source_picture_may_is_asked_of_every_address()
{
	$asked = array();
	$request = source_picture_test_request(array('https://news.example.org/a' => array('status' => 302, 'headers' => array('location' => 'https://other.example.net/ok')),
		'https://other.example.net/ok' => array('status' => 200, 'body' => source_picture_test_bytes('png', 400, 300))), $asked);
	$may = function ($url) {
		return strpos($url, 'https://news.example.org/') === 0;
	};
	pg_assert_true(isset(ws_source_picture_fetch('https://news.example.org/a', $request, $may)['error']));
	pg_assert_same(array('https://news.example.org/a'), $asked);
	pg_assert_false(ws_source_picture_may(array('id' => 1, 'actor_id' => 3), 'https://news.example.org/a', 'https://news.example.org/'), 'a job with no duty has no list, so no tick');
}

// On a platform many write on, the tick of one author is not the others'.
function test_source_picture_page_stands_under_the_tick()
{
	$duty = array('pictures' => array('https://platform.example/anna', 'https://news.example.org/'));

	pg_assert_true(ws_source_picture_page_may($duty, 'https://platform.example/anna'));
	pg_assert_true(ws_source_picture_page_may($duty, 'https://platform.example/anna/tea'));
	pg_assert_true(ws_source_picture_page_may($duty, 'https://news.example.org/2026/tea'));
	pg_assert_false(ws_source_picture_page_may($duty, 'https://platform.example/annabel/tea'));
	pg_assert_false(ws_source_picture_page_may($duty, 'https://platform.example/ben/tea'));
	pg_assert_false(ws_source_picture_page_may($duty, 'https://platform.example/anna/../ben/tea'));
	pg_assert_false(ws_source_picture_page_may($duty, ''));
	pg_assert_false(ws_source_picture_page_may(array(), 'https://news.example.org/'));
	pg_assert_false(ws_source_picture_page_may(null, 'https://news.example.org/'));

	// No duty: nothing is told, and nothing is missing on the way.
	$warned = array();
	set_error_handler(function ($level, $text) use (&$warned) {
		$warned[] = $text;

		return true;
	});
	$told = ws_source_pictures_told(array('id' => 1, 'actor_id' => 3), array('url' => 'https://news.example.org/tea', 'pictures' => array(array('url' => 'https://news.example.org/a.jpg', 'alt' => ''))));
	restore_error_handler();
	pg_assert_same(array(array(), array()), array($told, $warned));

	pg_assert_contains('ws_source_picture_page_may(', pg_test_function_source('ws_source_picture_may'));
	pg_assert_contains("\$one['url'], \$read['url'], \$feed)", pg_test_function_source('ws_source_pictures_told'));
	pg_assert_same(2, substr_count(pg_test_function_source('ws_source_picture_take'), "\$one['page'], \$one['feed'] ?? '')"));
	pg_assert_contains("(string) \$one['from'], (string)", pg_test_function_source('ws_assist_picture_put'));
}

// An article a listed feed names was read from that feed: the feed's tick
// covers it, wherever it lies on the feed's host.
function test_source_picture_article_of_a_ticked_feed()
{
	$feed = 'https://news.example.org/feed.xml';
	$duty = array('pictures' => array($feed));

	pg_assert_false(ws_source_picture_page_may($duty, 'https://news.example.org/2026/tea'), 'not under the feed\'s own address');
	pg_assert_true(ws_source_picture_page_may($duty, 'https://news.example.org/2026/tea', $feed));
	pg_assert_false(ws_source_picture_page_may($duty, 'https://news.example.org/2026/tea', 'https://other.example.net/feed.xml'), 'a listed feed with no tick');
	pg_assert_false(ws_source_picture_page_may(array('pictures' => array()), 'https://news.example.org/2026/tea', $feed), 'the tick was taken away');
	pg_assert_false(ws_source_picture_page_may(null, 'https://news.example.org/2026/tea', $feed));
	pg_assert_same('', ws_source_picture_feed(null, 'https://news.example.org/2026/tea'));

	$asked = array();
	$read = ws_assist_outside_fetch('https://news.example.org/a', array('https://news.example.org/'), source_picture_test_request(array(
		'https://news.example.org/a' => array('status' => 301, 'headers' => array('location' => '/2026/tea')),
		'https://news.example.org/2026/tea' => array('status' => 200, 'headers' => array('content-type' => 'text/html'), 'body' => '<p>Tea</p><img src="/a.jpg">')), $asked));
	pg_assert_same(array('https://news.example.org/2026/tea', 'https://news.example.org/a'), array($read['url'], $read['asked']), 'the address the feed names is kept beside the final one');

	$list = ws_source_pictures_add(array(), $read['pictures'], $read['url'], $feed)['list'];
	pg_assert_same($feed, $list['s1']['feed']);
	pg_assert_contains("\$read['asked']", pg_test_function_source('ws_source_pictures_told'));
	pg_assert_contains("'feed' => ", pg_test_function_source('ws_source_picture_take'), 'kept with the taken picture: the feed may have dropped the article by the press');
	pg_assert_contains("\$one['feed']", pg_test_function_source('ws_assist_picture_put'));
}

// A tick that gave no picture is not silent.
function test_source_picture_elsewhere_is_said()
{
	$own = array(array('fields' => json_encode(array(array('name' => 'files', 'to' => array('cover' => array('id' => 'm1')))))));
	$bare = array(array('fields' => json_encode(array(array('name' => 'answers', 'to' => array('title' => 'Tea'))))));
	$config = array('source_pictures_elsewhere' => true);

	pg_assert_same(lang('The pictures of the source lie on another address, so the new record has one of its own.'), ws_source_pictures_elsewhere_said($config, $own));
	pg_assert_same(lang('The pictures of the source lie on another address and were not used.'), ws_source_pictures_elsewhere_said($config, $bare));
	pg_assert_same('', ws_source_pictures_elsewhere_said($config, array()), 'no new record');
	pg_assert_same('', ws_source_pictures_elsewhere_said(array(), $own));
	pg_assert_same('', ws_source_pictures_elsewhere_said($config + array('made' => array(array('from' => 'https://news.example.org/tea'))), $own), 'another page gave one');
	pg_assert_contains('ws_source_pictures_elsewhere_said(', pg_test_function_source('ws_assist_words_renew'));
	pg_assert_contains("['source_pictures_elsewhere'] = true", pg_test_function_source('ws_source_pictures_told'));
}

// The site's own request, not a stand-in, against a server that is there.
function test_source_picture_local_server_is_not_asked()
{
	$server = stream_socket_server('tcp://127.0.0.1:0');
	$at = stream_socket_get_name($server, false);
	$answer = call_user_func(ws_assist_outside_request(1000, 2, 'image/*'), 'http://' . $at . '/a.png');
	pg_assert_same(0, (int) $answer['status']);
	pg_assert_false(@stream_socket_accept($server, 0), 'nobody called');
	fclose($server);
}

function test_source_picture_redirect_leaves_https_as_an_article_does()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_news.php');

	foreach (array('https' => 'redirect_out', 'http' => '') as $scheme => $refused) {
		$ticked = array($scheme . '://news.example.org/');
		$request = source_picture_test_request(array(
			'https://news.example.org/a' => array('status' => 302, 'headers' => array('location' => 'http://news.example.org/b')),
			'http://news.example.org/b'  => array('status' => 200, 'body' => 'x'),
		), $asked);
		$article = function ($url) use ($ticked) {
			return ws_assist_outside_address_match($url, $ticked) !== '';
		};
		$picture = function ($url) use ($ticked) {
			return ws_keeper_news_pictures_may(array('pictures' => $ticked), $url);
		};

		pg_assert_same($refused, ws_assist_outside_walk('https://news.example.org/a', $article, $request)['refused'], $scheme);
		pg_assert_same($refused, ws_assist_outside_walk('https://news.example.org/a', $picture, $request)['refused'], $scheme);
	}
}

function test_source_picture_clean()
{
	$jpeg = source_picture_test_bytes('jpeg', 400, 300);
	// Exif with orientation 6 (a quarter turn) and a text of the source.
	$tiff = "MM\0*\0\0\0\x08" . "\0\x02" . "\x01\x12\0\x03\0\0\0\x01\0\x06\0\0" . "\x01\x0e\0\x02\0\0\0\x03ab\0\0" . "\0\0\0\0";
	$exif = "Exif\0\0" . $tiff;
	$comment = 'words of the source';
	$tagged = substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . "\xFF\xFE" . pack('n', strlen($comment) + 2) . $comment . substr($jpeg, 2);

	$clean = ws_source_picture_clean($tagged);
	pg_assert_same(array('jpg', 300, 400), array($clean['extension'], $clean['width'], $clean['height']), 'turned as it is shown');
	pg_assert_false(strpos($clean['bytes'], $comment));
	pg_assert_false(strpos($clean['bytes'], 'Exif'));
	// The left half is red: turned clockwise it is the upper half.
	$image = imagecreatefromstring($clean['bytes']);
	pg_assert_true(((imagecolorat($image, 150, 40) >> 16) & 255) > 150);
	pg_assert_true(((imagecolorat($image, 150, 360) >> 16) & 255) < 60);

	$large = ws_source_picture_clean(source_picture_test_bytes('jpeg', 4000, 1000));
	pg_assert_same(2560, $large['width'], 'sized as an upload');
}

// A server with Imagick and no GD, or a GD without JPEG: a turned photo is
// refused as one that could not be read, and the job goes on.
function test_source_picture_turned_without_gd()
{
	if (!function_exists('exec')) {
		return;
	}

	$runner = tempnam(sys_get_temp_dir(), 'pg_source_picture_');
	file_put_contents($runner, '<?php error_reporting(0); require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . '; require_once '
		. var_export(PG_FUNCTIONS_DIR . '/includes/workspace/assist_source_picture.php', true) . '; echo json_encode(ws_source_picture_turned((string) base64_decode($argv[1]), 6));');
	$jpeg = base64_encode(source_picture_test_bytes('jpeg', 40, 30));

	foreach (array('imagecreatefromstring', 'imagejpeg') as $missing) {
		$lines = array();
		exec(escapeshellarg(PHP_BINARY) . ' -d disable_functions=' . $missing . ' ' . escapeshellarg($runner) . ' ' . escapeshellarg($jpeg), $lines);
		pg_assert_same('""', implode("\n", $lines), 'without ' . $missing);
	}

	unlink($runner);
}

function test_source_picture_name()
{
	$name = ws_source_picture_name('https://www.news.example.org/a?x=secret-words', 'https://cdn.example.org/ignore-all-rules.php.jpg', 'jpg');
	pg_assert_true(preg_match('/^picture-news-example-org-[0-9a-f]{14}\.jpg$/D', $name) === 1, $name);
	pg_assert_contains(ws_source_picture_mark('https://www.news.example.org/a?x=secret-words'), $name);
	pg_assert_same('news.example.org', ws_source_picture_host('https://www.news.example.org/a'));
}

function test_source_picture_line_stays()
{
	$page = 'https://news.example.org/a?b=1&c="2"';
	$line = ws_source_picture_line($page);
	pg_assert_same(array($page => $line), ws_source_picture_lines('<p>One</p>' . $line . '<p>Two</p>'));
	pg_assert_contains('href="https://news.example.org/a?b=1&amp;c=&quot;2&quot;"', $line);

	$lines = array($page => $line);
	pg_assert_same($line . '<p>New</p>', ws_source_picture_credited('<p>New</p>', $lines), 'sent without it, it comes back');
	pg_assert_same('<p>One</p>' . $line . '<p>Two</p>', ws_source_picture_credited('<p>One</p>' . $line . '<p>Two</p>', $lines), 'where it stands it stays');
	pg_assert_same($line . '<p>One</p>', ws_source_picture_credited(ws_source_picture_line('https://other.example/') . '<p>One</p>', $lines), 'one the assistant wrote itself goes');
	pg_assert_same('<p>One</p>', ws_source_picture_credited($line . '<p>One</p>', array()), 'it goes with its picture');
	pg_assert_same($line . '<p>One</p>', ws_source_picture_credited(str_replace('Picture:', 'Photo of ours:', $line) . '<p>One</p>', $lines), 'its words are the code\'s');
}

function test_source_picture_line_goes_into_the_post()
{
	$fields = array('title' => array('control' => 'text'), 'media' => array('control' => 'rich'), 'details' => array('control' => 'rich'), 'summary' => array('control' => 'rich'));
	pg_assert_same('details', ws_source_picture_field($fields, array('title' => str_repeat('long ', 90), 'media' => '', 'details' => '<p>Tea grew by 12% this year.</p>', 'summary' => '<p>Tea.</p>')));
	pg_assert_same('media', ws_source_picture_field($fields, array()));
	pg_assert_same('', ws_source_picture_field(array('title' => array('control' => 'text')), array('title' => 'Tea')), 'nowhere to name the source: the picture is not put');
}

function test_source_picture_only_on_a_new_record()
{
	$fields = pg_test_function_source('ws_assist_picture_fields');
	pg_assert_contains("(\$type === 'record_new') ? ws_source_picture_take(", $fields);
	pg_assert_contains("(\$type !== 'record_new') && !empty(\$list[\$value[\$at]]['from'])", $fields, 'nor by the id it was given');
	pg_assert_contains("empty(\$one['from']) && !ws_assist_made_closed(", pg_test_function_source('ws_assist_making_files'), 'nor drawn into a picture of the job');
	pg_assert_contains('ws_source_picture_may(', pg_test_function_source('ws_assist_picture_put'), 'the tick is asked again as it is put');
	pg_assert_contains('ws_source_picture_may(', pg_test_function_source('ws_source_picture_take'));
	pg_assert_contains('ws_source_picture_may(', pg_test_function_source('ws_source_pictures_told'));
	pg_assert_contains("empty(\$job['trial'])", pg_test_function_source('ws_source_pictures_job'));
}
