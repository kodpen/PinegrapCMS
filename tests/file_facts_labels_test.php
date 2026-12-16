<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the two helpers of a file's facts: the image size written as
 * the File Manager writes it, and the editor's name.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_image_dimensions_label()
{
	pg_assert_same('600 × 600 px', pg_image_dimensions_label(600, 600));
	pg_assert_same('1920 × 1080 px', pg_image_dimensions_label('1920', '1080'));
	pg_assert_same('13 × 7 px', pg_image_dimensions_label('12.6', 7));
	pg_assert_same('', pg_image_dimensions_label('', 600), 'unknown width');
	pg_assert_same('', pg_image_dimensions_label(0, 600), 'zero width');
	pg_assert_same('', pg_image_dimensions_label(600, 'auto'));
}

function test_user_display_name()
{
	pg_assert_same('Erdal Güral', pg_user_display_name('Erdal', 'Güral', 'admin'));
	pg_assert_same('Erdal', pg_user_display_name(' Erdal ', '', 'admin'));
	pg_assert_same('admin', pg_user_display_name('', '', 'admin'), 'no contact name: the username');
	pg_assert_same('admin', pg_user_display_name(null, null, 'admin'));
	pg_assert_same('', pg_user_display_name(null, null, null));
}

