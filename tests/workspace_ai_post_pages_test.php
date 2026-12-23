<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for article pages as a home of posts
 * (includes/workspace/ai_post_pages.php): how a folder of pages made with
 * one design is recognised as a home, the places a drafted article fills,
 * and the new page change it is written as, always a draft.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_areas.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_page_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_page_new.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_posts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/editor.php');

/** An article's body: paragraphs and a heading, longer than the least. */
function ws_test_app_body()
{
	return '<h2>Why it matters</h2>' . str_repeat('<p>A long paragraph of the article that tells the reader something useful about the subject.</p>', 8);
}

/** An article page's text places: its title, a date line, its body. */
function ws_test_app_places()
{
	return array(
		'sd_2:text' => 'Spring in the garden',
		'sd_3:text' => 'March 2026',
		'sd_4:text' => ws_test_app_body(),
	);
}

/** A folder's pages: $articles of design 5, $others not articles. */
function ws_test_app_pages($articles, $others, $style = 5)
{
	$pages = array();

	for ($n = 1; $n <= $articles; $n++) {
		$pages[] = array('id' => $n, 'style' => $style, 'time' => 1000 + $n, 'article' => true);
	}

	for ($n = 1; $n <= $others; $n++) {
		$pages[] = array('id' => 100 + $n, 'style' => $style, 'time' => 2000 + $n, 'article' => false);
	}

	return $pages;
}

// A home's id is its folder's made negative: it never meets a form's page id.
function test_ws_ai_post_pages_home_id()
{
	pg_assert_same(-14, ws_ai_post_pages_home_id(14));
	pg_assert_same(14, ws_ai_post_pages_folder_of(-14));
	pg_assert_same(0, ws_ai_post_pages_folder_of(14), 'a form\'s home has no folder');
}

// The body is the place with the most words, when it is a block of markup
// long enough to be an article; a short page or one long line of words is
// no article.
function test_ws_ai_post_pages_body_key()
{
	pg_assert_same('sd_4:text', ws_ai_post_pages_body_key(ws_test_app_places()));
	pg_assert_same('', ws_ai_post_pages_body_key(array('sd_2:text' => 'Contact us', 'sd_3:text' => '<p>Call us.</p>')), 'too short');
	pg_assert_same('', ws_ai_post_pages_body_key(array('sd_2:text' => str_repeat('words ', 200))), 'no paragraphs');
	pg_assert_same('', ws_ai_post_pages_body_key(array()));
}

// Every place that repeats the page's title in plain words takes the new
// one, with how it is drawn: a content element's markup raw, any other
// escaped. A place with tags of its own is not written.
function test_ws_ai_post_pages_title_keys()
{
	$tree = array('type' => 'root', '_id' => 'sd_0', 'children' => array(
		array('type' => 'content', '_id' => 'sd_1', 'props' => array('contentType' => 'image', 'alt' => 'Spring in the garden')),
		array('type' => 'semantic', '_id' => 'sd_2', 'props' => array('tag' => 'h1', 'text' => 'Spring in the garden')),
		array('type' => 'semantic', '_id' => 'sd_5', 'props' => array('tag' => 'nav'), 'children' => array(
			array('type' => 'content', '_id' => 'sd_6', 'props' => array('contentType' => 'span', 'text' => 'Spring in the garden')),
		)),
		array('type' => 'content', '_id' => 'sd_7', 'props' => array('contentType' => 'heading', 'text' => '<strong>Spring</strong> in the garden')),
	));
	$places = ws_assist_pn_places($tree);

	pg_assert_same(array('sd_1:alt' => 'text', 'sd_2:text' => 'text', 'sd_6:text' => 'inline'), ws_ai_post_pages_title_keys($places, ' Spring  in the GARDEN ', $tree));
	pg_assert_same(array(), ws_ai_post_pages_title_keys($places, 'Another title', $tree));
	pg_assert_same(array(), ws_ai_post_pages_title_keys($places, '', $tree));
}

// A folder is a home when three of its pages or more, made with one design,
// are articles, and they are at least half the pages read; the newest is
// the template.
function test_ws_ai_post_pages_home_of()
{
	$home = ws_ai_post_pages_home_of(ws_test_app_pages(4, 1));

	pg_assert_same(5, $home['style']);
	pg_assert_same(4, $home['template'], 'the newest article');
	pg_assert_same(4, $home['posts']);
	pg_assert_same(array(4, 3, 2, 1), $home['ids']);

	pg_assert_same(null, ws_ai_post_pages_home_of(ws_test_app_pages(2, 0)), 'two articles are not a blog');
	pg_assert_same(null, ws_ai_post_pages_home_of(ws_test_app_pages(3, 4)), 'a few long pages among many others');
	pg_assert_same(null, ws_ai_post_pages_home_of(array()), 'an empty folder');

	// Articles of two designs: the larger group is the home.
	$mixed = array_merge(ws_test_app_pages(3, 0, 5), array(
		array('id' => 50, 'style' => 6, 'time' => 9000, 'article' => true),
	));
	$home = ws_ai_post_pages_home_of($mixed);
	pg_assert_same(5, $home['style']);
	pg_assert_same(3, $home['template']);

	// Split evenly between two designs, neither is three.
	$split = array_merge(ws_test_app_pages(2, 0, 5), array(
		array('id' => 50, 'style' => 6, 'time' => 9000, 'article' => true),
		array('id' => 51, 'style' => 6, 'time' => 9001, 'article' => true),
	));
	pg_assert_same(null, ws_ai_post_pages_home_of($split));
}

// The drafted article is a new page change: the folder, the template, the
// title and body places filled, the body cleaned; never published.
function test_ws_ai_post_pages_change()
{
	$home = array('folder' => 14, 'template' => 4, '__body_key' => 'sd_4:text', '__title_keys' => array('sd_2:text' => 'inline', 'sd_1:alt' => 'text', 'sd_5:text' => 'text'));
	$made = ws_ai_post_pages_change($home, array(
		'title'       => ' Summer  & the roses ',
		'body'        => '<h2>Roses</h2><p>Water them early.</p><script>alert(1)</script>',
		'description' => 'How to keep roses.',
		'publish'     => true,
	));

	pg_assert_same('Summer & the roses', $made['values']['title']);
	pg_assert_same(14, $made['values']['folder']);
	pg_assert_same(4, $made['values']['template']);
	pg_assert_same('How to keep roses.', $made['values']['description']);
	pg_assert_same('sd_4:text', $made['values']['__article_body']);
	pg_assert_same('Summer &amp; the roses', $made['values']['words']['sd_2:text'], 'a content element is drawn raw');
	pg_assert_same('Summer & the roses', $made['values']['words']['sd_5:text'], 'an element that escapes its text is given the title as it is');
	pg_assert_same('Summer & the roses', $made['values']['words']['sd_1:alt'], 'every place that showed the old title');
	pg_assert_same(false, strpos($made['values']['words']['sd_4:text'], 'script'), 'the body is cleaned');
	pg_assert_true(strpos($made['values']['words']['sd_4:text'], '<h2>Roses</h2>') !== false);
	pg_assert_true(!empty($made['removed']['tags']), 'what was taken out is told');
	pg_assert_true(!isset($made['values']['publish']), 'a drafted article is never published');

	// No title place: the body alone, the page's title still set.
	$made = ws_ai_post_pages_change(array('__title_keys' => array()) + $home, array('title' => 'T', 'body' => '<p>B</p>'));
	pg_assert_same(array('sd_4:text'), array_keys($made['values']['words']));
	pg_assert_same('T', $made['values']['title']);

	pg_assert_same('values.title: give the article a title.', ws_ai_post_pages_change($home, array('body' => '<p>B</p>'))['error']);
	pg_assert_same('values.title: write it in plain words, without tags.', ws_ai_post_pages_change($home, array('title' => 'The <br> tag', 'body' => '<p>B</p>'))['error']);
	pg_assert_same('values.body: give the article its body as HTML.', ws_ai_post_pages_change($home, array('title' => 'T'))['error']);
	pg_assert_same('values.body: nothing of it is left once cleaned.', ws_ai_post_pages_change($home, array('title' => 'T', 'body' => '<script>x</script>'))['error']);
	pg_assert_same('values must be an object of field name => value.', ws_ai_post_pages_change($home, null)['error']);

	// Longer than a page's place takes: said as that, not as a changed template.
	pg_assert_same('values.body: at most ' . WS_ASSIST_PT_TEXT_MAX . ' characters with its markup; this one has ' . (WS_ASSIST_PT_TEXT_MAX + 1) . '. Write it shorter.',
		ws_ai_post_pages_change($home, array('title' => 'T', 'body' => '<p>' . str_repeat('a', WS_ASSIST_PT_TEXT_MAX - 6) . '</p>'))['error']);
	pg_assert_true(empty(ws_ai_post_pages_change($home, array('title' => 'T', 'body' => '<p>' . str_repeat('a', WS_ASSIST_PT_TEXT_MAX - 7) . '</p>'))['error']), 'the longest one fits');
}

// The new page change's check lets only the article's body place take new
// markup; every other place keeps its words-only rule.
function test_ws_ai_post_pages_body_markup_free()
{
	$places = ws_test_app_places();
	$texts = array('sd_4:text' => '<h2>New</h2><p>Other markup.</p>');

	pg_assert_same($texts, ws_assist_pn_texts($places, $texts, 'sd_4:text'));
	pg_assert_true(is_string(ws_assist_pn_texts($places, $texts)), 'a job\'s page keeps words only');
	pg_assert_true(is_string(ws_assist_pn_texts($places, array('sd_3:text' => '<b>March</b>'), 'sd_4:text')), 'only the named place is free');
}

// A document fills an article page's title and body, as it fills a form's.
function test_ws_ai_post_pages_document_fields()
{
	pg_assert_same(array('title' => 'title', 'body' => 'body'), ws_ai_posts_document_fields(ws_ai_post_pages_fields()));

	$home = ws_ai_posts_home_present(array('page_id' => -14, 'name' => 'Journal', 'posts' => 6), 'page', 'page', ws_ai_post_pages_fields());
	pg_assert_same(-14, $home['home']);
	pg_assert_same('page', $home['kind']);
	pg_assert_same(false, $home['has_status']);
	pg_assert_same(array('title', 'body', 'description'), array_column($home['fields'], 'name'));
}

// page.page_home is yes, no or empty, never 0: asked for '0', no page of any
// folder is read and no site has a folder of articles.
function test_ws_ai_post_pages_read_past_the_home_page()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/ai_post_pages.php');

	pg_assert_same(3, substr_count($source, "page_home <> 'yes'"), 'the folders, a folder\'s newest pages, their count');
	pg_assert_same(0, substr_count($source, "page_home = '0'"));
}
