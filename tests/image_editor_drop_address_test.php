<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an item dropped or pasted on the Artifact Canvas by its address:
 * which address a drag or a clipboard carries and whether it is this site's
 * (M.dropAddress() of assets/js/pg_image_editor_model.js, run under Node),
 * the name and kind the action site_file reads from a path, its refusals,
 * and the editor taking the item by its kind.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script with the model as M and answers its JSON; null without Node.
function image_editor_drop_address_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgiedra');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// text/uri-list first, else the first picture, video or sound of
// text/html, else a text/plain that is one http(s) address; same site or
// another, the path without its query.
function test_image_editor_drop_address_reads()
{
	$r = image_editor_drop_address_node(
		'var o = "https://site.test";' . "\n"
		. 'console.log(JSON.stringify({'
		. ' uri: M.dropAddress({ uri: "# comment\r\nhttps://site.test/photo.png?v=3#top", html: "<img src=\"/other.png\">" }, o),'
		. ' html: M.dropAddress({ html: "<p><video controls src=\'/clip.mp4\'></video><img src=\"/a.png\"></p>" }, o),'
		. ' sound: M.dropAddress({ html: "<audio><source type=\"audio/mpeg\" src=\"/song.mp3?a=1&amp;b=2\"></audio>" }, o),'
		. ' text: M.dropAddress({ text: "  https://SITE.test:443/a%20b.webp  " }, o),'
		. ' other: M.dropAddress({ uri: "https://other.test/photo.png" }, o),'
		. ' port: M.dropAddress({ uri: "https://site.test:8443/photo.png" }, o),'
		. ' scheme: M.dropAddress({ uri: "http://site.test/photo.png" }, o),'
		. ' relative: M.dropAddress({ uri: "//site.test/photo.png" }, o),'
		. ' textPath: M.dropAddress({ text: "/home/me/rec.mp4" }, o),'
		. ' words: M.dropAddress({ text: "see https://site.test/a.png" }, o),'
		. ' data: M.dropAddress({ uri: "data:image/png;base64,AAAA" }, o),'
		. ' user: M.dropAddress({ uri: "https://me@site.test/a.png" }, o),'
		. ' none: M.dropAddress({}, o), nothing: M.dropAddress(null, o),'
		. ' takes: M.dropTakes(["text/uri-list"]), plain: M.dropTakes(["text/plain", "text/html"])'
		. ' }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('url' => 'https://site.test/photo.png?v=3#top', 'same' => true, 'path' => '/photo.png'), $r['uri'], 'the uri list wins, its comment skipped, the query left out of the path');
	pg_assert_same(array('url' => 'https://site.test/clip.mp4', 'same' => true, 'path' => '/clip.mp4'), $r['html'], 'the first video of the HTML');
	pg_assert_same(array('url' => 'https://site.test/song.mp3?a=1&b=2', 'same' => true, 'path' => '/song.mp3'), $r['sound'], 'a sound\'s source, its entities decoded');
	pg_assert_same(array('url' => 'https://SITE.test:443/a%20b.webp', 'same' => true, 'path' => '/a%20b.webp'), $r['text'], 'one address as text; case and the default port are the same site');
	pg_assert_false($r['other']['same'], 'another host is another site');
	pg_assert_false($r['port']['same'], 'another port is another site');
	pg_assert_false($r['scheme']['same'], 'another scheme is another site');
	pg_assert_true($r['relative']['same'], 'a protocol-relative address of the site');
	pg_assert_same(null, $r['textPath'], 'a file\'s path as text is no address');
	pg_assert_same(null, $r['words'], 'text with an address inside is no address');
	pg_assert_same(null, $r['data'], 'a data address is not fetched');
	pg_assert_same(null, $r['user'], 'an address with a user name is refused');
	pg_assert_same(null, $r['none'], 'nothing carried');
	pg_assert_same(null, $r['nothing'], 'no data');
	pg_assert_true($r['takes'], 'a drag with an address is taken');
	pg_assert_false($r['plain'], 'text dragged from a page is not');
}

// The name a path names: one segment after the base, decoded; anything
// else, another site's address above all, is no name.
function test_image_editor_site_file_name()
{
	pg_assert_same('photo.png', pg_image_editor_site_file_name('/photo.png', '/'), 'a file at the root');
	pg_assert_same('a b.png', pg_image_editor_site_file_name('/a%20b.png?v=3#top', '/'), 'decoded, the query and fragment left out');
	pg_assert_same('clip.mp4', pg_image_editor_site_file_name('/shop/clip.mp4', '/shop/'), 'under the site\'s base');
	pg_assert_same('', pg_image_editor_site_file_name('/clip.mp4', '/shop/'), 'outside the base');
	pg_assert_same('', pg_image_editor_site_file_name('/folder/photo.png', '/'), 'a deeper path is no file of Files');
	pg_assert_same('', pg_image_editor_site_file_name('https://other.test/photo.png', '/'), 'a whole address is never taken');
	pg_assert_same('', pg_image_editor_site_file_name('//other.test/photo.png', '/'), 'nor a protocol-relative one');
	pg_assert_same('', pg_image_editor_site_file_name('/%2e%2e%2fconfig.php', '/'), 'an encoded slash');
	pg_assert_same('', pg_image_editor_site_file_name('/.htaccess', '/'), 'a dot name');
	pg_assert_same('', pg_image_editor_site_file_name('/a%00.png', '/'), 'a control character');
	pg_assert_same('', pg_image_editor_site_file_name('/', '/'), 'the site itself');
	pg_assert_same('', pg_image_editor_site_file_name(array('/a.png'), '/'), 'not a string');
}

// The three kinds of layer (and the SVG) by the name's extension.
function test_image_editor_site_file_kind()
{
	pg_assert_same('picture', pg_image_editor_site_file_kind('photo.JPG'), 'a picture');
	pg_assert_same('picture', pg_image_editor_site_file_kind('photo.webp'), 'a WebP picture');
	pg_assert_same('svg', pg_image_editor_site_file_kind('logo.svg'), 'an SVG');
	pg_assert_same('video', pg_image_editor_site_file_kind('clip.mp4'), 'a video');
	pg_assert_same('video', pg_image_editor_site_file_kind('clip.webm'), 'a WebM video');
	pg_assert_same('sound', pg_image_editor_site_file_kind('song.mp3'), 'a sound');
	pg_assert_same('', pg_image_editor_site_file_kind('report.pdf'), 'a PDF is no layer');
	pg_assert_same('', pg_image_editor_site_file_kind('app.webmanifest'), 'a .webmanifest is no video');
	pg_assert_same('', pg_image_editor_site_file_kind('page'), 'no extension');
}

// What the action refuses before it reads Files, in the one set of words.
function test_image_editor_site_file_refusals()
{
	$user = array('id' => 1, 'role' => 0);

	foreach (array(array(), array('path' => ''), array('path' => 'https://other.test/a.png'), array('path' => '//other.test/a.png'),
		array('path' => '/folder/a.png'), array('path' => '/report.pdf'), array('path' => '/.htaccess'), array('path' => array('/a.png'))) as $request) {
		list($r, $code) = pg_image_editor_action_site_file($request, $user);

		pg_assert_same('error', $r['status'], 'refused: ' . json_encode($request));
		pg_assert_same(lang('Sorry, we could not find the file.'), $r['message'], 'the words of a missing file: ' . json_encode($request));
		pg_assert_same(200, $code, 'answered as the editor answers a refusal: ' . json_encode($request));
	}

	$src = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/image_editor_drop.php');
	$start = strpos($src, 'function pg_image_editor_action_site_file(');
	$body = substr($src, $start);

	// The gates of Import's own lists, then the conversation's readers.
	foreach (array('get_folders_that_user_has_access_to(', 'pg_image_editor_closed_folder_ids()', 'pg_image_editor_sticker_where(', 'pg_image_editor_sound_where(',
		'pg_image_editor_sticker_rows(', 'pg_image_editor_sound_rows(', 'pg_picture_tr_hidden_sql(', 'pg_image_editor_workspace_closed(', 'pg_chat_attachment_files_refused(') as $gate) {
		pg_assert_contains($gate, $body, 'the action keeps ' . $gate);
	}

	pg_assert_false(strpos($src, 'file_get_contents(') !== false || strpos($src, 'curl_') !== false, 'nothing is fetched');
	pg_assert_same(1, substr_count($body, "lang('"), 'one set of words for a missing and a closed file');
}

// The editor: a drop without files and a paste with only an address go to
// dropAddress(); another site's address is said, never fetched; with the
// API the action answers the file, made a layer by its kind.
function test_image_editor_drop_address_editor()
{
	$artboard = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_artboard.js');
	$start = strpos($artboard, 'Editor.prototype.bindDrop = function');
	$bind = substr($artboard, $start, strpos($artboard, 'function dropData(') - $start);

	pg_assert_contains('self.dropAddress(M.dropAddress(dropData(e.dataTransfer), location.origin), at)', $bind, 'a drop without files goes by its address');
	pg_assert_contains("addEventListener('dragstart'", $bind, 'a drag from inside the window is not taken');

	$start = strpos($artboard, 'Editor.prototype.dropAddress = function');
	$take = substr($artboard, $start, strpos($artboard, 'Editor.prototype.dropSiteFile = function') - $start);

	pg_assert_contains("t('dropOutside')", $take, 'another site is said');
	pg_assert_true(strpos($take, 'addr.same') < strpos($take, 'fetch('), 'and refused before anything is fetched');
	pg_assert_contains("action: 'site_file', path: addr.path", $take, 'the action takes the path only');
	pg_assert_contains("credentials: 'same-origin'", $take, 'a callback save reads with the person\'s own session');
	pg_assert_contains("t('clipNeedsFiles')", $take, 'a video needs Files there');
	pg_assert_contains("t('soundNeedsFiles')", $take, 'a sound too');
	pg_assert_contains('self.dropFiles([f], at)', $take, 'the picture goes through Import');
	pg_assert_contains('/\\.(jpe?g|png|gif|webp)$/i.test(name)', $take, 'a picture is told by its name there, M.importKind() reading its type');

	$start = strpos($artboard, 'Editor.prototype.dropSiteFile = function');
	$site = substr($artboard, $start, 1200);

	pg_assert_contains('this.clipPicked(f, null)', $site, 'a video as Video from the site');
	pg_assert_contains('this.addSound(f)', $site, 'a sound as Add sound');
	pg_assert_contains('this.importPicked(f)', $site, 'a picture and an SVG as From the site');
	pg_assert_contains('this.frameDropAt(', $site, 'a photo frame under it is filled');

	$sticker = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_sticker.js');
	$start = strpos($sticker, 'Editor.prototype.addFilePicture = function');
	pg_assert_contains('self.dropPlace(spot', substr($sticker, $start, 900), 'a picture of Files lands under the pointer');

	$layers = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_layers.js');
	$start = strpos($layers, 'Editor.prototype.onPaste = function');
	pg_assert_contains("(choice.action === '') && this.dropAddress", substr($layers, $start, 2400), 'a paste with only an address, copied layers first');

	$php = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php');
	pg_assert_contains("'dropOutside'       => lang('This item is on another site: copy it and paste it here, or save it and drop the file.')", $php, 'the words of another site');
}
