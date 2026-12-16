<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the design file cards' Design File switch
 * (includes/forms/design_file_form.php): unchecked for a plain file,
 * checked for a design file, absent below the designer role.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/design_file_form.php');

function test_file_form_design_switch_checked_or_not()
{
	$html = pg_design_file_form_access_card('', array('design' => true, 'design_checked' => false));
	pg_assert_contains('id="design" name="design" value="1">', $html, 'unchecked Design File switch for a plain file');

	$html = pg_design_file_form_access_card('', array('design' => true, 'design_checked' => true));
	pg_assert_contains('id="design" name="design" value="1" checked="checked">', $html, 'checked Design File switch for a design file');

	$html = pg_design_file_form_access_card('', array('design' => false, 'design_checked' => true));
	pg_assert_false(strpos($html, 'id="design"') !== false, 'no Design File switch below the designer role');
}
