<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the bars of the palette's blocks on a site whose theme file sets
 * `.progress { height: auto; }`, as the older starter themes do: the track is
 * then as high as what is in it, so the block's own rule gives the bar's fill
 * a least height. Without it the bar is not drawn at all.
 *
 * Every class text a block builder gives a Bootstrap progress track is read
 * from the sources, core and block families, and every track of the shipped
 * design templates from their trees; no Node, no database.
 *
 * Run: php tools/test.php designer_progress_bar_height
 *
 * @package     Pinegrap
 * @author      Kodpen
 * @link        https://www.kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/template_threads.php');

function test_designer_progress_tracks_hold_their_height()
{
	$dir = PG_FUNCTIONS_DIR . '/assets/js/';
	$core = (string) pg_test_read_source($dir . 'style_designer.src.js');
	$tracks = 0;

	$files = array_merge(array($dir . 'style_designer.src.js'), glob($dir . 'style_designer_blocks_*.js'));

	foreach ($files as $file) {
		$name = basename($file);

		// The course bars are filled by pg_course.js and have rules of
		// their own.
		if (in_array($name, array('style_designer_blocks_course.js', 'style_designer_blocks_courses.js'), true)) {
			continue;
		}

		preg_match_all('/(?:cssClass: |iv\()\'(progress(?: [^\']*)?)\'/', (string) pg_test_read_source($file), $found);

		foreach ($found[1] as $classes) {
			$tracks++;
			$held = false;

			foreach (explode(' ', $classes) as $class) {
				// A track with its own label in the fill is as high as the text.
				if ($class === 'pg-progress-18' || preg_match('/\.' . preg_quote($class, '/') . ' \.progress-bar \{ min-height: /', $core)) {
					$held = strpos($class, 'pg-') === 0;
				}
				if ($held) {
					break;
				}
			}

			pg_assert_true($held, $name . ': "' . $classes . '" keeps its height where a theme sets height: auto');
		}
	}

	pg_assert_true($tracks >= 9, 'the tracks were found: ' . $tracks);
}

// The rule goes into a design with the block that needs it.
function test_designer_progress_fill_rule_ships_with_its_blocks()
{
	$dir = PG_FUNCTIONS_DIR . '/assets/js/';

	$rows = array(
		'style_designer.src.js' => array('menu-origins', 'maintenance-centered'),
		'style_designer_blocks_carrental.js' => array('carrental-cover'),
		'style_designer_blocks_construction.js' => array('construction-progress'),
		'style_designer_blocks_skiresort.js' => array('skiresort-snow'),
	);

	foreach ($rows as $file => $blocks) {
		$source = (string) pg_test_read_source($dir . $file);

		foreach ($blocks as $block) {
			pg_assert_true(preg_match('/\'' . $block . '\':\s*\[[^\]]*\'pg-progress-fill\'/', $source) === 1, $block . ' lists pg-progress-fill');
		}
	}
}

// Every template file of the folder, so a new one is held to it too: a
// Bootstrap track wears pg-progress-fill and the template ships its rule. The
// course bars are held open by pg_course.js, which draws them.
function test_designer_progress_tracks_of_the_templates_hold_their_height()
{
	$tracks = 0;

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$id = basename($file, '.php');
		$tpl = _tpl_threads_tpl($id);
		$held = 0;

		foreach (_tpl_threads_trees($tpl) as $place => $tree) {
			foreach (_tpl_threads_nodes($tree) as $node) {
				$classes = isset($node['props']['cssClass']) ? explode(' ', (string) $node['props']['cssClass']) : array();
				if (!in_array('progress', $classes, true)) {
					continue;
				}
				$tracks++;

				$attrs = isset($node['props']['_attrs']) ? json_encode($node['props']['_attrs']) : '';
				if (strpos($attrs, '"data-pg-course-bar"') !== false) {
					continue;
				}
				$held++;
				$fills = 0;
				foreach (_tpl_threads_nodes($node) as $child) {
					$fills += in_array('progress-bar', explode(' ', isset($child['props']['cssClass']) ? (string) $child['props']['cssClass'] : ''), true) ? 1 : 0;
				}
				pg_assert_true($fills > 0, $id . ', ' . $place . ': an empty bar has a fill too, which holds it open');
				pg_assert_true(in_array('pg-progress-fill', $classes, true), $id . ', ' . $place . ': "' . implode(' ', $classes) . '" keeps its height where a theme sets height: auto');
			}
		}

		if ($held) {
			pg_assert_contains('.pg-progress-fill .progress-bar { min-height: ', stripslashes(json_encode($tpl['assets'])), $id . ' ships the rule');
		}
	}

	pg_assert_true($tracks >= 9, 'the tracks were found: ' . $tracks);
}
