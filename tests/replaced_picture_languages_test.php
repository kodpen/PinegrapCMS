<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A picture turned from the picture menu gives up the pictures drawn
 * from it in other languages, so a visitor in another language is not shown
 * the picture as it was before the turn.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_replaced_picture_turned_drops_its_languages()
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/picture_file_actions.php');
	$written = strpos($code, "pg_audit_record('update', 'files', \$file_id, \$audit_before);");
	$dropped = strpos($code, 'pg_picture_tr_forget($file_id);');

	pg_assert_true(($written !== false) && ($dropped !== false) && ($dropped > $written), 'after the turned file is written');
}
