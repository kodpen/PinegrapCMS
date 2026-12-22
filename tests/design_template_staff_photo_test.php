<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the photo of the staff directory in the shipped design
 * templates (includes/design_templates/): drawn at a size of its own, so a
 * photo of any shape stays a small picture beside the name.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/template_threads.php');

// The templates still without the size; the list only shrinks.
function design_template_staff_photo_test_left()
{
	return array('pinegrap-launch', 'pinegrap-marina', 'pinegrap-skiresort');
}

function test_design_template_staff_photo_has_a_size()
{
	$with = 0;
	$directories = 0;
	$without = array();
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$id = basename($file, '.php');
		$tpl = _pg_tpl_include($file);
		foreach (isset($tpl['widgets']) && is_array($tpl['widgets']) ? $tpl['widgets'] : array() as $w) {
			if (!isset($w['tree']) || !is_array($w['tree'])) {
				continue;
			}
			foreach (_tpl_threads_nodes($w['tree']) as $node) {
				if (_tpl_threads_binding($node, 'src') !== 'photo' || _tpl_threads_binding($node, 'alt') !== 'full_name') {
					continue;
				}
				$with++;
				$width = isset($node['props']['width']) ? (string) $node['props']['width'] : '';
				$height = isset($node['props']['height']) ? (string) $node['props']['height'] : '';
				// A team list elsewhere may draw it at another size, as a square.
				$directory = !empty($w['config']['search_fields']) || !empty($w['search_fields']);
				$directories += $directory ? 1 : 0;
				if ($width === '' || $width !== $height || ($directory && $width !== '64')) {
					$without[$id] = true;
				}
			}
		}
	}
	pg_assert_true($with >= 50, "the staff photos are found: $with");
	pg_assert_true($directories >= 45, "the directories among them: $directories");
	pg_assert_same(design_template_staff_photo_test_left(), array_keys($without), 'every staff photo is a square, 64 by 64 in the directory');
}
