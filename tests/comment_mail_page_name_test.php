<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a comment's e-mail writes the page's name encoded in its link:
 * a name with a letter outside ASCII, a bracket or an old name's space ends
 * the link early where a mail program reads it out of plain text.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_comment_mails_encode_the_page_name_in_their_link()
{
	$links = 0;

	foreach (array('add_comment.php', 'includes/fn/mail.php', 'includes/fn/activitypub_comments.php', 'includes/fn/product_questions.php', 'includes/fn/form_reply.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		// What follows the site's address in a mailed link to a page.
		preg_match_all('/URL_SCHEME \. HOSTNAME_SETTING \. PATH \. (?!SOFTWARE_DIRECTORY)([^\n]{0,40})/', $source, $found);

		foreach ($found[1] as $next) {
			$links++;
			pg_assert_same('encode_url_path(', substr($next, 0, 16), $file . ': ' . $next);
		}
	}

	pg_assert_true($links >= 6, 'the links are found: ' . $links);
}
