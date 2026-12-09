<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the page pass of picture text translation: which addresses of a
 * page name this site's pictures, each place a language's picture is swapped
 * in (src, srcset, a source's srcset, the share picture, a link to a
 * picture, url() in a style attribute) and the places left alone, that only
 * a drawn row is swapped, the waiting rows a first visit notes, the one
 * query a page costs and the folder rule that keeps the source's rights.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The site's hosts the tests read addresses against.
function picture_translation_page_hosts()
{
	return array('example.com' => true, 'www.example.com' => true);
}

// banner.jpg and hero.png have an English picture each.
function picture_translation_page_map()
{
	return array('banner.jpg' => 'banner-en-12.jpg', 'hero.png' => 'hero en.png');
}

// The swap of one stretch of HTML with the tests' map, base '/'.
function picture_translation_page_swap($html)
{
	return pg_picture_tr_page_swap($html, '/', picture_translation_page_hosts(), picture_translation_page_map());
}

// An address names a picture of this site: root-relative or on its own host,
// with a width or a format, never another host, a folder or another type.
function test_picture_translation_page_url_name()
{
	$hosts = picture_translation_page_hosts();

	pg_assert_same('banner.jpg', pg_picture_tr_url_name('/banner.jpg', '/', $hosts), 'root-relative');
	pg_assert_same('banner.jpg', pg_picture_tr_url_name('/banner.jpg?w=960&amp;f=webp', '/', $hosts), 'with a width and a format');
	pg_assert_same('banner.jpg', pg_picture_tr_url_name('https://www.example.com/banner.jpg', '/', $hosts), 'on its own host');
	pg_assert_same('hero en.png', pg_picture_tr_url_name('/hero%20en.png', '/', $hosts), 'an encoded name is decoded');
	pg_assert_same('banner.jpg', pg_picture_tr_url_name('/site/banner.jpg', '/site/', $hosts), 'below the site path');
	pg_assert_same('', pg_picture_tr_url_name('https://cdn.other.com/banner.jpg', '/', $hosts), 'another host');
	pg_assert_same('', pg_picture_tr_url_name('/pinegrap/assets/x.png', '/', $hosts), 'a folder');
	pg_assert_same('', pg_picture_tr_url_name('/document.pdf', '/', $hosts), 'not a picture');
	pg_assert_same('', pg_picture_tr_url_name('banner.jpg', '/', $hosts), 'a relative address');
	pg_assert_same('', pg_picture_tr_url_name('data:image/png;base64,AAAA', '/', $hosts), 'a data address');
	pg_assert_same('', pg_picture_tr_url_name('/about', '/', $hosts), 'a page');
}

// Every place the pass reads is swapped; host, width, format and the quote
// stay.
function test_picture_translation_page_swaps_each_place()
{
	pg_assert_same('<img src="/banner-en-12.jpg" alt="Sale">', picture_translation_page_swap('<img src="/banner.jpg" alt="Sale">'), 'img src');
	pg_assert_same('<img srcset="/banner-en-12.jpg?w=480 480w, /banner-en-12.jpg?w=960 960w, /banner-en-12.jpg 1200w" src="/banner-en-12.jpg">',
		picture_translation_page_swap('<img srcset="/banner.jpg?w=480 480w, /banner.jpg?w=960 960w, /banner.jpg 1200w" src="/banner.jpg">'), 'img srcset');
	pg_assert_same('<source type="image/webp" srcset="/banner-en-12.jpg?w=960&amp;f=webp 960w">',
		picture_translation_page_swap('<source type="image/webp" srcset="/banner.jpg?w=960&amp;f=webp 960w">'), 'a source srcset');
	pg_assert_same('<meta property="og:image" content="https://example.com/banner-en-12.jpg">',
		picture_translation_page_swap('<meta property="og:image" content="https://example.com/banner.jpg">'), 'the share picture');
	pg_assert_same('<a href="/banner-en-12.jpg" data-fancybox>', picture_translation_page_swap('<a href="/banner.jpg" data-fancybox>'), 'a link to the picture');
	pg_assert_same('<div style="background-image:url(\'/hero%20en.png\')">', picture_translation_page_swap('<div style="background-image:url(\'/hero.png\')">'), 'url() in a style attribute');
	pg_assert_same('<div style="background:url(&quot;/hero%20en.png?w=1440&quot;) center">', picture_translation_page_swap('<div style="background:url(&quot;/hero.png?w=1440&quot;) center">'), 'url() quoted as an entity');
	pg_assert_same("<img src='/banner-en-12.jpg'>", picture_translation_page_swap("<img src='/banner.jpg'>"), 'single quotes');
}

// The places the pass leaves alone keep the source picture.
function test_picture_translation_page_leaves_other_places()
{
	$untouched = array(
		'a style block'     => '<style>.hero{background:url(/hero.png)}</style>',
		'JSON-LD'           => '<script type="application/ld+json">{"image":"https://example.com/banner.jpg"}</script>',
		'variant data'      => '<script>pgCivVariants={"photo":"/banner.jpg"}</script>',
		'another meta'      => '<meta name="thumbnail" content="/banner.jpg">',
		'a data attribute'  => '<img data-src="/banner.jpg" src="/other.jpg">',
		'a picture of no row' => '<img src="/other.jpg">',
		'another host'      => '<img src="https://cdn.other.com/banner.jpg">',
		'text'              => '<p>/banner.jpg</p>',
	);

	foreach ($untouched as $label => $html) {
		pg_assert_same($html, picture_translation_page_swap($html), $label);
	}
}

// The names a page shows, once each, from every place the pass reads.
function test_picture_translation_page_names()
{
	$html = '<head><meta property="og:image" content="https://example.com/share.jpg"></head>'
		. '<img src="/banner.jpg" srcset="/banner.jpg?w=480 480w">'
		. '<div style="background:url(/hero.png)"></div><a href="/about">x</a>'
		. '<script>var x = "/hidden.jpg";</script>';

	pg_assert_same(array('share.jpg', 'banner.jpg', 'hero.png'), pg_picture_tr_page_names($html, '/', picture_translation_page_hosts()), 'names in order, once each');
}

// Only a drawn row whose picture sits in the source's folder is swapped; a
// picture with uses and no row in the language gets a waiting row, never in
// a right-to-left language.
function test_picture_translation_page_plan()
{
	$rows = array(
		array('id' => '1', 'name' => 'banner.jpg', 'state' => '1', 'picture' => 'banner-en.jpg', 'has_uses' => '1'),
		array('id' => '2', 'name' => 'old.jpg', 'state' => '2', 'picture' => 'old-en.jpg', 'has_uses' => '1'),
		array('id' => '3', 'name' => 'wait.jpg', 'state' => '0', 'picture' => null, 'has_uses' => '1'),
		array('id' => '4', 'name' => 'new.jpg', 'state' => null, 'picture' => null, 'has_uses' => '1'),
		array('id' => '5', 'name' => 'photo.jpg', 'state' => null, 'picture' => null, 'has_uses' => null),
		array('id' => '6', 'name' => 'moved.jpg', 'state' => '1', 'picture' => null, 'has_uses' => '1'),
	);

	$plan = pg_picture_tr_page_plan($rows, false);
	pg_assert_same(array('banner.jpg' => 'banner-en.jpg'), $plan['map'], 'only the drawn row with its picture in the folder');
	pg_assert_same(array(4), $plan['waiting'], 'a picture with words met for the first time');

	$rtl = pg_picture_tr_page_plan($rows, true);
	pg_assert_same(array(), $rtl['waiting'], 'no waiting row for a right-to-left language');
}

// The query finds the language's picture only in the source's folder, so
// it is served by the source's rights (a private folder stays private).
function test_picture_translation_page_query_keeps_the_folder()
{
	$sql = pg_picture_tr_page_sql(array('banner.jpg', "o'neil.png"), 'en');

	pg_assert_contains('p.folder = f.folder', $sql, 'the picture in the source folder');
	pg_assert_contains("ft.language = 'en'", $sql, 'the language');
	pg_assert_contains("'o\\'neil.png'", $sql, 'names escaped');
	pg_assert_contains("u.owner_type = 'file'", $sql, 'whether the picture has words');
}

// One query reads a page; a first visit adds one insert; a page with no
// picture of this site asks nothing.
function test_picture_translation_page_pass_queries()
{
	$calls = array();
	$query = function ($sql) use (&$calls) {
		$calls[] = $sql;

		if (strpos($sql, 'SELECT') === 0) {
			return array(
				array('id' => '1', 'name' => 'banner.jpg', 'state' => '1', 'picture' => 'banner-en.jpg', 'has_uses' => '1'),
				array('id' => '4', 'name' => 'new.jpg', 'state' => null, 'picture' => null, 'has_uses' => '1'),
			);
		}

		return true;
	};

	$html = '<img src="/banner.jpg"><img src="/new.jpg"><img src="/banner.jpg?w=480">';
	$out = pg_picture_tr_page_apply($html, 'en', '/', picture_translation_page_hosts(), false, $query);

	pg_assert_same('<img src="/banner-en.jpg"><img src="/new.jpg"><img src="/banner-en.jpg?w=480">', $out, 'swapped');
	pg_assert_same(2, count($calls), 'one read and one insert');
	pg_assert_contains('INSERT IGNORE INTO file_translation', $calls[1], 'the waiting row');
	pg_assert_contains("('4', 'en', 0,", $calls[1], 'for the new picture, waiting');

	$calls = array();
	pg_assert_same('<p>No pictures</p>', pg_picture_tr_page_apply('<p>No pictures</p>', 'en', '/', picture_translation_page_hosts(), false, $query), 'nothing to swap');
	pg_assert_same(0, count($calls), 'no query for a page with no picture');
}

// The pass runs in the finished-page pass of a page in another language,
// after the links are rewritten.
function test_picture_translation_page_pass_hooked()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/translate/render.php');
	$links = strpos($source, '$content = pg_tr_rewrite_links($content, $prefix);');
	$pass = strpos($source, 'pg_picture_tr_page_pass($content, $current)');

	pg_assert_true($pass !== false, 'called');
	pg_assert_true($pass > $links, 'after the links are made root-relative');
}

// A language's picture carries its drawing time (?v=<drawn_at>), so a
// redraw under the same name is a new address for a browser or a CDN
// (platform/panel-picture-change-stamp.md); a width or a format keeps its
// query and the stamp follows it.
function test_picture_translation_page_change_stamp()
{
	$stamps = array('banner.jpg' => 1700000000);
	$swap = function ($html) use ($stamps) {
		return pg_picture_tr_page_swap($html, '/', picture_translation_page_hosts(), picture_translation_page_map(), $stamps);
	};

	pg_assert_same('<img src="/banner-en-12.jpg?v=1700000000">', $swap('<img src="/banner.jpg">'), 'img src');
	pg_assert_same('<img srcset="/banner-en-12.jpg?w=480&amp;v=1700000000 480w, /banner-en-12.jpg?v=1700000000 1200w">',
		$swap('<img srcset="/banner.jpg?w=480 480w, /banner.jpg 1200w">'), 'every srcset candidate');
	pg_assert_same('<source srcset="/banner-en-12.jpg?w=960&amp;f=webp&amp;v=1700000000 960w">',
		$swap('<source srcset="/banner.jpg?w=960&amp;f=webp 960w">'), 'after a width and a format');
	pg_assert_same('<meta property="og:image" content="https://example.com/banner-en-12.jpg?v=1700000000">',
		$swap('<meta property="og:image" content="https://example.com/banner.jpg">'), 'the share picture');
	pg_assert_same('<div style="background:url(&quot;/banner-en-12.jpg?w=1440&amp;v=1700000000&quot;)">',
		$swap('<div style="background:url(&quot;/banner.jpg?w=1440&quot;)">'), 'url() in a style attribute');
	pg_assert_same('<a href="/banner-en-12.jpg?v=1700000000#top">', $swap('<a href="/banner.jpg#top">'), 'before a fragment');
	pg_assert_same('<img src="/hero%20en.png">', $swap('<img src="/hero.png">'), 'no drawing time, no stamp');
	pg_assert_same('<img src="/other.jpg">', $swap('<img src="/other.jpg">'), 'a picture of no row keeps its address');

	pg_assert_same(array('banner.jpg' => 1700000000), pg_picture_tr_page_plan(array(
		array('id' => '1', 'name' => 'banner.jpg', 'state' => '1', 'picture' => 'banner-en.jpg', 'drawn_at' => '1700000000', 'has_uses' => '1'),
		array('id' => '2', 'name' => 'old.jpg', 'state' => '2', 'picture' => 'old-en.jpg', 'drawn_at' => '1600000000', 'has_uses' => '1'),
	), false)['stamps'], 'the stamps of the swapped pictures only');
	pg_assert_contains('ft.drawn_at', pg_picture_tr_page_sql(array('banner.jpg'), 'en'), 'read by the page\'s one query');

	$calls = array();
	$query = function ($sql) use (&$calls) {
		$calls[] = $sql;

		return array(array('id' => '1', 'name' => 'banner.jpg', 'state' => '1', 'picture' => 'banner-en.jpg', 'drawn_at' => '42', 'has_uses' => '1'));
	};
	pg_assert_same('<img src="/banner-en.jpg?v=42">', pg_picture_tr_page_apply('<img src="/banner.jpg">', 'en', '/', picture_translation_page_hosts(), false, $query), 'the pass stamps it');
	pg_assert_same(1, count($calls), 'no query more');
}

// get_file.php reads only w and f: the stamp changes neither the derivative
// asked for nor whether one is asked.
function test_picture_translation_page_stamp_ignored_by_get_file()
{
	pg_assert_same(pg_image_derivative_request(array('w' => '480')), pg_image_derivative_request(array('w' => '480', 'v' => '1700000000')), 'the same derivative with or without v');
	pg_assert_same(null, pg_image_derivative_request(array('v' => '1700000000')), 'v alone asks for the original');
}

// banner.jpg, intro.mp4 and intro.webm have an English copy each.
function picture_translation_page_video_swap($html, $stamps = array())
{
	$map = array('banner.jpg' => 'banner-en-12.jpg', 'intro.mp4' => 'intro-en.mp4', 'intro.webm' => 'intro-en.webm');

	return pg_picture_tr_page_swap($html, '/', picture_translation_page_hosts(), $map, $stamps);
}

// The extensions are split: a picture's, a video's (MP4, WebM); an address
// is read for the kind its place takes.
function test_picture_translation_page_video_url_name()
{
	$hosts = picture_translation_page_hosts();

	pg_assert_same(array('mp4', 'webm'), pg_picture_tr_extensions('video'), 'the video extensions');
	pg_assert_true(!in_array('mp4', pg_picture_tr_extensions(), true), 'a picture place takes no video');
	pg_assert_same('intro.mp4', pg_picture_tr_url_name('/intro.mp4', '/', $hosts, 'video'), 'an MP4 in a video place');
	pg_assert_same('intro.webm', pg_picture_tr_url_name('https://example.com/intro.webm?x=1', '/', $hosts, 'video'), 'a WebM on its own host');
	pg_assert_same('', pg_picture_tr_url_name('/intro.mp4', '/', $hosts), 'an MP4 in a picture place');
	pg_assert_same('', pg_picture_tr_url_name('/banner.jpg', '/', $hosts, 'video'), 'a picture in a video place');
	pg_assert_same('intro.mp4', pg_picture_tr_url_name('/intro.mp4', '/', $hosts, 'any'), 'a place that takes both');
	pg_assert_same('banner.jpg', pg_picture_tr_url_name('/banner.jpg', '/', $hosts, 'any'), 'a picture where both are taken');
	pg_assert_same('', pg_picture_tr_url_name('https://cdn.other.com/intro.mp4', '/', $hosts, 'video'), 'another host');
}

// A video's src and poster, a source's MP4 or WebM src and the og:video
// metas are swapped; host, query and quote stay.
function test_picture_translation_page_swaps_video_places()
{
	pg_assert_same('<video src="/intro-en.mp4" poster="/banner-en-12.jpg" autoplay muted loop>',
		picture_translation_page_video_swap('<video src="/intro.mp4" poster="/banner.jpg" autoplay muted loop>'), 'a video src and its poster');
	pg_assert_same('<source src="/intro-en.webm" type="video/webm"><source src="/intro-en.mp4" type="video/mp4">',
		picture_translation_page_video_swap('<source src="/intro.webm" type="video/webm"><source src="/intro.mp4" type="video/mp4">'), 'a source of each format');
	pg_assert_same('<source src="/banner-en-12.jpg">', picture_translation_page_video_swap('<source src="/banner.jpg">'), 'a source\'s picture still swapped');
	pg_assert_same('<meta property="og:video" content="https://example.com/intro-en.mp4">',
		picture_translation_page_video_swap('<meta property="og:video" content="https://example.com/intro.mp4">'), 'og:video');
	pg_assert_same('<meta property="og:video:url" content="/intro-en.mp4"><meta property="og:video:secure_url" content="https://www.example.com/intro-en.webm">',
		picture_translation_page_video_swap('<meta property="og:video:url" content="/intro.mp4"><meta property="og:video:secure_url" content="https://www.example.com/intro.webm">'), 'og:video:url and :secure_url');
	pg_assert_same("<video poster='/banner-en-12.jpg' src='/intro-en.mp4'>", picture_translation_page_video_swap("<video poster='/banner.jpg' src='/intro.mp4'>"), 'single quotes');
}

// A poster that is the video's own frame (?w=&f=webp, the designer's "Use
// a frame of the video") follows the language's copy of the video, its
// width and format kept.
function test_picture_translation_page_swaps_a_video_frame_poster()
{
	pg_assert_same('<video src="/intro-en.mp4" poster="/intro-en.mp4?w=1440&amp;f=webp">',
		picture_translation_page_video_swap('<video src="/intro.mp4" poster="/intro.mp4?w=1440&amp;f=webp">'), 'the frame follows the video');
	pg_assert_same('<video src="/intro-en.webm?v=5" poster="/intro-en.webm?w=1440&f=webp&amp;v=5">',
		picture_translation_page_video_swap('<video src="/intro.webm" poster="/intro.webm?w=1440&f=webp">', array('intro.webm' => 5)), 'a WebM frame, stamped');
	pg_assert_same('<video poster="/other.mp4?w=1440&amp;f=webp">', picture_translation_page_video_swap('<video poster="/other.mp4?w=1440&amp;f=webp">'), 'a video of no row');
	pg_assert_same('<img src="/intro.mp4?w=1440&amp;f=webp">', picture_translation_page_video_swap('<img src="/intro.mp4?w=1440&amp;f=webp">'), 'an img takes no video');
	pg_assert_same(array('intro.mp4'), pg_picture_tr_page_names('<video poster="/intro.mp4?w=1440&amp;f=webp"></video>', '/', picture_translation_page_hosts()), 'the frame names its video');
}

// The places that take no video, or no picture, and the places the pass
// never reads keep the source.
function test_picture_translation_page_leaves_other_video_places()
{
	$untouched = array(
		'a video src is a video'  => '<video src="/banner.jpg">',
		'an img takes no video'   => '<img src="/intro.mp4">',
		'og:image takes no video' => '<meta property="og:image" content="/intro.mp4">',
		'og:video takes no picture' => '<meta property="og:video" content="/banner.jpg">',
		'og:video:type'           => '<meta property="og:video:type" content="video/mp4">',
		'a source srcset'         => '<source srcset="/intro.mp4">',
		'a link to a video'       => '<a href="/intro.mp4">',
		'url() of a video'        => '<div style="background:url(/intro.mp4)">',
		'a data attribute'        => '<video data-src="/intro.mp4" data-poster="/banner.jpg">',
		'a script'                => '<script>player.load("/intro.mp4", {poster: "/banner.jpg"});</script>',
		'a style block'           => '<style>video{background:url(/banner.jpg)}</style>',
		'another host'            => '<video src="https://cdn.other.com/intro.mp4">',
		'a video of no row'       => '<video src="/other.mp4">',
	);

	foreach ($untouched as $label => $html) {
		pg_assert_same($html, picture_translation_page_video_swap($html), $label);
	}
}

// A drawn video carries its drawing time as a picture does.
function test_picture_translation_page_video_change_stamp()
{
	$stamps = array('intro.mp4' => 1700000000, 'banner.jpg' => 1700000001);

	pg_assert_same('<video src="/intro-en.mp4?v=1700000000" poster="/banner-en-12.jpg?w=960&amp;v=1700000001">',
		picture_translation_page_video_swap('<video src="/intro.mp4" poster="/banner.jpg?w=960">', $stamps), 'src and poster stamped');
	pg_assert_same('<meta property="og:video" content="https://example.com/intro-en.mp4?v=1700000000">',
		picture_translation_page_video_swap('<meta property="og:video" content="https://example.com/intro.mp4">', $stamps), 'og:video stamped');
}

// The names a page shows include its videos and posters, once each.
function test_picture_translation_page_video_names()
{
	$html = '<meta property="og:video" content="https://example.com/intro.mp4">'
		. '<video poster="/poster.jpg" autoplay><source src="/intro.webm" type="video/webm"><source src="/intro.mp4" type="video/mp4"></video>'
		. '<video src="/clip.mp4" poster="/clip.mp4"></video><script>var v = "/hidden.mp4";</script>';

	pg_assert_same(array('intro.mp4', 'poster.jpg', 'intro.webm', 'clip.mp4'), pg_picture_tr_page_names($html, '/', picture_translation_page_hosts()), 'videos and posters in order, once each');
}

// A page with a video costs one read; a video met for the first time gets
// a waiting row in the same one insert.
function test_picture_translation_page_video_pass_queries()
{
	$calls = array();
	$query = function ($sql) use (&$calls) {
		$calls[] = $sql;

		if (strpos($sql, 'SELECT') === 0) {
			return array(
				array('id' => '7', 'name' => 'intro.mp4', 'state' => '1', 'picture' => 'intro-en.mp4', 'drawn_at' => '9', 'has_uses' => '1'),
				array('id' => '8', 'name' => 'poster.jpg', 'state' => null, 'picture' => null, 'has_uses' => '1'),
				array('id' => '9', 'name' => 'new.webm', 'state' => null, 'picture' => null, 'has_uses' => '1'),
			);
		}

		return true;
	};

	$html = '<video src="/intro.mp4" poster="/poster.jpg"><source src="/new.webm" type="video/webm"></video>';
	$out = pg_picture_tr_page_apply($html, 'en', '/', picture_translation_page_hosts(), false, $query);

	pg_assert_same('<video src="/intro-en.mp4?v=9" poster="/poster.jpg"><source src="/new.webm" type="video/webm"></video>', $out, 'the drawn video swapped');
	pg_assert_same(2, count($calls), 'one read and one insert');
	pg_assert_contains("'intro.mp4'", $calls[0], 'the video named in the read');
	pg_assert_contains("('8', 'en', 0,", $calls[1], 'the poster waits');
	pg_assert_contains("('9', 'en', 0,", $calls[1], 'the video waits');
}

// A page save reads the same places: a video and a poster the page's code
// shows start to wait at the save, in one read and one insert.
function test_picture_translation_page_video_save_rows()
{
	$calls = array();
	$query = function ($sql) use (&$calls) {
		$calls[] = $sql;

		if (strpos($sql, 'SELECT') === 0) {
			return array(array('id' => '7', 'folder' => '1'), array('id' => '8', 'folder' => '1'));
		}

		return 2;
	};

	$saved = pg_picture_tr_save_rows('<video src="/intro.mp4" poster="/poster.jpg"></video>', array('de'), '/', picture_translation_page_hosts(), $query);

	pg_assert_same(array(7, 8), $saved['files'], 'the video and its poster');
	pg_assert_same(2, count($calls), 'one read and one insert');
	pg_assert_contains("'intro.mp4'", $calls[0], 'the video named in the read');
	pg_assert_contains("'poster.jpg'", $calls[0], 'the poster named in the read');
	pg_assert_contains("('7', 'de', 0,", $calls[1], 'the video waits');
}
