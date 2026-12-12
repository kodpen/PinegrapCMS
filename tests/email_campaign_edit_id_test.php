<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Guard test for Edit Campaign (edit_email_campaign.php): the screen reads
 * and saves the campaign by the one id its creator check was made on, never
 * by $_GET['id'] or $_POST['id'] beside a check on $_REQUEST['id']. Where
 * request_order is empty PHP fills $_REQUEST from variables_order, and a
 * cookie named id then wins over the query and the form. No database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_email_campaign_edit_one_id()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_email_campaign.php');

	pg_assert_true(preg_match('/\$_(?:GET|POST)\[\'id\'\]/', $source) === 0, 'no read of the id beside the checked one');
	pg_assert_same(1, preg_match_all('/\$_REQUEST\[\'id\'\]/', $source) > 0 ? 1 : 0, 'the id is read once, from the request');
	pg_assert_true(strpos($source, "WHERE id = '\" . \$id . \"'\";") !== false, 'the save names the checked id');
}
