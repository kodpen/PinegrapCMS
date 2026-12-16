<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Designer part 'compoptions', read by pg_designer_part_files()
 * (includes/fn/output.php).
 *
 * A shared component's options: the "Options" rows of the "Shared
 * Component" section, each a switch or a list of choices setting a class
 * or an attribute on an element chosen on the canvas. It reads the model
 * (window.PGComponentOverrides) of the part 'overrides', which the core
 * loads first.
 *
 * Memory: docs/memory/designer/component-options-screen.md
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
	exit;
}

return array(
	'sources' => array(
		'assets/js/style_designer_compoptions.js',
	),
	'styles'  => array(
		'assets/css/style_designer_compoptions.css',
	),
	'when'    => 'always',
);
