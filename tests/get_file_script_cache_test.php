<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_file_cache_lifetime() (includes/http_range.php): a .css or .js
 * file asked for at its bare address is answered no-cache, so a file saved
 * again in Edit JS or Edit CSS reaches browsers and CDNs at once; so is a
 * document (a price list PDF), which a page links by its bare address. A
 * stamped address, a picture, a video, a sound and a font keep a week. And
 * that get_file.php sends it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/http_range.php');

function test_file_cache_lifetime_bare_script_asks_again()
{
	pg_assert_same('no-cache', pg_file_cache_lifetime('js', array()), 'a bare .js address');
	pg_assert_same('no-cache', pg_file_cache_lifetime('css', array('name' => 'site.css')), 'a bare .css address');
	pg_assert_same('no-cache', pg_file_cache_lifetime('js', array('v' => '')), 'an empty stamp is no stamp');
	pg_assert_same('no-cache', pg_file_cache_lifetime('js', array('v' => array('1'))), 'a stamp that is not a string');
}

function test_file_cache_lifetime_stamped_script_keeps_a_week()
{
	pg_assert_same('max-age=604800', pg_file_cache_lifetime('js', array('v' => '1733820000')), '?v=');
	pg_assert_same('max-age=604800', pg_file_cache_lifetime('css', array('_t' => '1733820000')), '?_t= of the designer canvas');
}

function test_file_cache_lifetime_other_files_keep_a_week()
{
	pg_assert_same('max-age=604800', pg_file_cache_lifetime('jpg', array()), 'a picture');
	pg_assert_same('max-age=604800', pg_file_cache_lifetime('mp4', array()), 'a video');
	pg_assert_same('max-age=604800', pg_file_cache_lifetime('mov', array()), 'a phone\'s video');
	pg_assert_same('max-age=604800', pg_file_cache_lifetime('woff2', array()), 'a font');
}

// A document is linked by its bare address in a page, an e-mail or a QR
// code: a newer price list under the same name must reach a returning visitor.
function test_file_cache_lifetime_bare_document_asks_again()
{
	foreach (array('pdf', 'docx', 'xlsx', 'csv', 'zip', 'vtt', 'ics', '') as $extension) {
		pg_assert_same('no-cache', pg_file_cache_lifetime($extension, array('name' => 'price-list')), 'a bare .' . $extension . ' address');
	}

	pg_assert_same('max-age=604800', pg_file_cache_lifetime('pdf', array('v' => '1733820000')), 'a stamped document');
}

function test_get_file_sends_the_lifetime()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_file.php');

	pg_assert_contains("\$cache_control_type . ', ' . pg_file_cache_lifetime(\$extension, \$_GET)", $source, 'get_file.php sends the lifetime');
}
