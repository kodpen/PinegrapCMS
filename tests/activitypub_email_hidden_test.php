<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the e-mail addresses in the posts sent to Fediverse followers
 * (includes/fn/activitypub_outbox.php): what a record's Article leaves out
 * while e-mail protection is on, what stays, and that no post sent before is
 * sent again for it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');
require_once(__DIR__ . '/activitypub_late_record_test.php');

define('AP_EMAIL_TEST_LINK', '<p><a href="https://bakery.example/news/7">https://bakery.example/news/7</a></p>');

function ap_email_test_site()
{
	return array('base' => 'https://bakery.example/', 'host' => 'bakery.example', 'handle' => 'news', 'software_directory' => 'pinegrap');
}

/**
 * The Article of a record with this title and description.
 */
function ap_email_test_article($title, $description, $images = array())
{
	return pg_ap_object_for_record(array(
		'id'          => 7,
		'url'         => 'https://bakery.example/news/7',
		'title'       => $title,
		'description' => $description,
		'images'      => $images,
		'published'   => 1793865600,
		'updated'     => 1793865600,
	), ap_email_test_site());
}

/**
 * The Article's content without the link to the post that ends it.
 */
function ap_email_test_content($description)
{
	$content = ap_email_test_article('A post', $description)['content'];
	pg_assert_same(AP_EMAIL_TEST_LINK, substr($content, -strlen(AP_EMAIL_TEST_LINK)), 'the link to the post stays');

	return substr($content, 0, -strlen(AP_EMAIL_TEST_LINK));
}

function test_ap_email_a_record_text_leaves_the_address_out()
{
	$cases = array(
		// Plain text, as pg_ap_record_fields() hands it on.
		nl2br("Order your cake at orders@bakery.example by Friday.\nWe bake &amp; deliver.") => array('orders@', 'Order your cake at … by Friday.', 'We bake &amp; deliver.'),
		// Rich text with a mail link.
		'<p>Write to <a href="mailto:jane@bakery.example?subject=Cake">Jane</a> or <strong>orders@bakery.example</strong>.</p>' => array('bakery.example', 'Write to Jane or <strong>…</strong>.'),
		'<p>Sipariş için siparis@firin.example adresine yazın, <a href="mailto:siparis@firin.example">siparis@firin.example</a>.</p>' => array('siparis@', 'Sipariş için … adresine yazın,'),
		'<p dir="rtl">راسلنا على info@firm.example للحصول على عرض</p>' => array('info@', 'راسلنا على … للحصول على عرض'),
		// Written with a character reference.
		'<p>Write to orders&#64;bakery.example today</p>' => array('orders', 'Write to … today'),
	);

	foreach ($cases as $description => $expected) {
		$content = ap_email_test_content($description);
		pg_assert_false(strpos($content, $expected[0]) !== false, 'no address: ' . $content);
		pg_assert_false(stripos($content, 'mailto:') !== false, 'no mail link: ' . $content);

		foreach (array_slice($expected, 1) as $words) {
			pg_assert_true(strpos($content, $words) !== false, $words . ' in ' . $content);
		}
	}
}

function test_ap_email_the_name_and_the_pictures_text_leave_it_out()
{
	$picture = 'https://bakery.example/files/@bakery/cake.jpg';
	$article = ap_email_test_article('Cakes: orders@bakery.example', '<p><img src="/files/@bakery/cake.jpg" alt="Ask jane@bakery.example"></p>', array($picture));

	pg_assert_same('Cakes: …', $article['name']);
	pg_assert_same('Cakes: …', $article['attachment'][0]['name']);
	pg_assert_same($picture, $article['attachment'][0]['url'], 'the address of the picture stays');
	pg_assert_true(strpos($article['content'], 'src="' . $picture . '"') !== false, 'in the text too');
	pg_assert_true(strpos($article['content'], 'alt="Ask …"') !== false, $article['content']);
}

function test_ap_email_a_text_of_nothing_but_an_address_counts_as_empty()
{
	foreach (array('orders@bakery.example', '<p><a href="mailto:orders@bakery.example">orders@bakery.example</a></p>') as $description) {
		pg_assert_same('', ap_email_test_content($description), $description);
	}

	pg_assert_same('https://bakery.example/news/7', ap_email_test_article('orders@bakery.example', '')['name'], 'the name of a post without a title');
	pg_assert_true(strpos(ap_email_test_content('<p>orders@bakery.example</p><p><img src="/a.jpg"></p>'), '<img ') !== false, 'a picture is kept');
	pg_assert_same('<p>…</p>', ap_email_test_content('<p>…</p>'), 'an ellipsis of the author stays');
}

function test_ap_email_what_is_no_address_stays()
{
	$texts = array(
		'<p>Follow @bakery@social.example for more</p>',
		'<p><a href="https://social.example/@jane" class="u-url mention">@jane</a> baked it</p>',
		'<p>See <a href="https://video.example/@bakery/cakes">https://video.example/@bakery/cakes</a></p>',
		'<p>Write to orders (at) bakery.example</p>',
	);

	foreach ($texts as $text) {
		pg_assert_same(pg_ap_content_html($text, ap_email_test_site()), ap_email_test_content($text));
	}

	pg_assert_same('News of @bakery@social.example', ap_email_test_article('News of @bakery@social.example', '')['name']);
}

function test_ap_email_the_texts_typed_for_the_head_stay()
{
	$article = pg_ap_object_for_page(array(
		'page_id'               => 3,
		'page_name'             => 'contact',
		'page_title'            => 'Contact: hello@bakery.example',
		'page_meta_description' => 'Write to hello@bakery.example',
		'published'             => 1793865600,
		'updated'               => 1793865600,
	), ap_email_test_site());

	pg_assert_same('Contact: hello@bakery.example', $article['name']);
	pg_assert_true(strpos($article['content'], '<p>Write to hello@bakery.example</p>') === 0, $article['content']);
}

function test_ap_email_the_profile_of_the_account_stays()
{
	$site = ap_email_test_site() + array('name' => 'Bakery', 'summary' => 'Orders: orders@bakery.example', 'type' => 'Organization', 'icon' => '', 'public_key' => 'KEY', 'version' => '1', 'followers' => 0);

	pg_assert_true(strpos(json_encode(pg_ap_actor($site)), 'orders@bakery.example') !== false);
}

function test_ap_email_with_the_protection_off_nothing_changes()
{
	if (!class_exists('PgTestApEmailOff\Loaded', false)) {
		eval('namespace PgTestApEmailOff;
			class Loaded {}
			function pg_email_protection_on($email, $mode) { return false; }
			' . pg_test_function_source('pg_ap_object_for_record'));
	}

	$description = '<p>Write to <a href="mailto:jane@bakery.example">jane@bakery.example</a></p>';
	$article = \PgTestApEmailOff\pg_ap_object_for_record(array(
		'id'          => 7,
		'url'         => 'https://bakery.example/news/7',
		'title'       => 'Ask jane@bakery.example',
		'description' => $description,
		'published'   => 1793865600,
		'updated'     => 1793865600,
	), ap_email_test_site());

	pg_assert_same('Ask jane@bakery.example', $article['name']);
	pg_assert_same(pg_ap_content_html($description, ap_email_test_site()) . AP_EMAIL_TEST_LINK, $article['content']);
	pg_assert_true(strpos($article['content'], 'jane@bakery.example</a>') !== false);
}

// A post sent with the address in clear, before this version: the sweep reads
// change times alone, so its new text is no change until the record is.
function test_ap_email_a_post_sent_before_is_not_sent_again()
{
	ap_late_test_setup();
	$now = AP_LATE_TEST_NOW;
	$object = 'https://blog.example/@news/r/1';
	$text = array('title' => 'Cakes', 'description' => '<p>Write to orders@bakery.example</p>');
	ap_late_test_sweep($now - 5000);
	ap_late_test_record(1, $now - 4000, true, $text);
	\PgTestApLate\Site::$log[] = array('activity_id' => $object . '#create-' . ($now - 4000), 'time' => $now - 3900, 'body' => array('type' => 'Create', 'object' => array(
		'id' => $object, 'published' => pg_ap_time($now - 4000), 'content' => $text['description'],
	)));

	pg_assert_same(array(), ap_late_test_sweep($now), 'no Update after the site was updated');
	pg_assert_same(array(), ap_late_test_sweep($now + 900), 'nor later');

	\PgTestApLate\Site::$records[1]['changed'] = $now + 1000;
	pg_assert_same(array('Update 1' => $now - 4000), ap_late_test_sweep($now + 1800), 'the record was changed');

	$sent = end(\PgTestApLate\Site::$log);
	pg_assert_true(strpos($sent['body']['object']['content'], '<p>Write to …</p>') === 0, $sent['body']['object']['content']);
}
