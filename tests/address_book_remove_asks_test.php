<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the Address Book's Remove link: the page asks, the server's own
 * page asks when the page cannot, and only a POST deletes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_account.php');

// The name the question and the notice give an address: the name it is saved
// under, else the person's, the company's, else its first line.
function test_address_book_label_names_the_address()
{
	$row = array('ship_to_name' => ' Holiday home ', 'first_name' => 'Ada', 'last_name' => 'Byron', 'company' => 'Byron Ltd', 'address_1' => '12 High Street', 'city' => 'Leeds');

	pg_assert_same('Holiday home', pg_address_book_label($row));
	$row['ship_to_name'] = '';
	pg_assert_same('Ada Byron', pg_address_book_label($row));
	$row['first_name'] = $row['last_name'] = '';
	pg_assert_same('Byron Ltd', pg_address_book_label($row));
	$row['company'] = ' ';
	pg_assert_same('12 High Street', pg_address_book_label($row));
	pg_assert_same(lang('Address'), pg_address_book_label(array('id' => '3')), 'an empty address still has a word');
}

// The link carries no token: opening it only asks. It names the page to come
// back to when there is one.
function test_address_book_remove_url()
{
	pg_assert_same('/shop/pinegrap/remove_recipient.php?id=7', pg_address_book_remove_url('/shop/pinegrap', 7));
	pg_assert_same('/pinegrap/remove_recipient.php?id=7&send_to=%2Faddresses%3Fa%3D1', pg_address_book_remove_url('/pinegrap', '7', '/addresses?a=1'));
}

// The question of the server's own page: a POST form with the token that
// names the address, and a way back that removes nothing.
function test_address_book_remove_question_page()
{
	$html = pg_address_book_remove_question('/pinegrap/remove_recipient.php?id=7&send_to=%2Fa', 'O\'Hara & <b>Co</b>', '/a?x=1&y=2');

	pg_assert_contains('<form method="post" action="/pinegrap/remove_recipient.php?id=7&amp;send_to=%2Fa"', $html);
	pg_assert_contains('<noscript><style>:root{color-scheme:light}', $html, 'readable in a dark browser without scripts');
	pg_assert_contains('name="token"', $html);
	pg_assert_contains('O&#039;Hara &amp; &lt;b&gt;Co&lt;/b&gt;', $html);
	pg_assert_contains('href="/a?x=1&amp;y=2"', $html);
	pg_assert_same(false, strpos($html, 'confirm('), 'not the browser\'s box');
}

// The page's own dialog: none without an address, else its form posts with
// the token and the names it shows cannot leave the script.
function test_address_book_remove_dialog()
{
	pg_assert_same('', pg_address_book_remove_dialog(array(), 'd1'));

	$html = pg_address_book_remove_dialog(array(
		array('id' => '7', 'ship_to_name' => '</script><b>Öğle</b>'),
		array('id' => 9, 'address_1' => '12 High Street'),
	), 'd1');

	pg_assert_contains('<dialog id="d1"', $html);
	pg_assert_contains('method="post"', $html);
	pg_assert_contains('name="token"', $html);
	pg_assert_contains('"9":', $html);
	pg_assert_same(1, substr_count($html, '</script>'), 'a name does not end the script');
	pg_assert_same(false, strpos($html, 'confirm('), 'not the browser\'s box');
}

// A GET never deletes: the question is drawn and the script ends before the
// DELETE, and the token is asked of the POST alone, so an old link still
// opens once its session has ended.
function test_remove_recipient_deletes_on_post_only()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/remove_recipient.php');
	$post = strpos($source, "if (!\$pg_posted) {");
	$delete = strpos($source, 'DELETE FROM address_book');

	pg_assert_contains("\$pg_posted = (\$_SERVER['REQUEST_METHOD'] ?? '') === 'POST';", $source);
	pg_assert_true($post !== false && $delete !== false && $post < $delete, 'the question comes before the delete');
	pg_assert_true(strpos(substr($source, $post, $delete - $post), 'exit();') !== false, 'and ends there');
	pg_assert_true(preg_match('/if \(\$pg_posted\) \{\s+validate_token_field\(\);/', $source) === 1, 'the token is asked of a POST');
	pg_assert_contains('add_notice(', $source, 'the member is told which one went');
}

// The classic My Account page asks the same way: its layouts lose the
// browser's box and the page carries the dialog, a site's own layout too.
function test_my_account_layouts_ask_with_the_sites_own_dialog()
{
	foreach (array('my_account.php', 'my_account_system.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/templates/' . $file);

		pg_assert_contains("\$recipient['remove_url']", $source, $file);
		pg_assert_same(0, preg_match("/remove_url'\]\)\?>\"[^\n]*confirm\(/", $source), $file);
	}

	pg_assert_contains('pg_address_book_remove_dialog($recipients', (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_my_account.php'));
}
