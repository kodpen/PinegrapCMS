<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Designer part 'formtry', read by pg_designer_part_files()
 * (includes/fn/output.php).
 *
 * "Try the form" on the canvas: a Custom Form widget's controls answer and
 * its rules, required marks and steps act as on the site, decided by the
 * site's own rule twin. Run when the switch on the widget's band goes on.
 *
 * Memory: docs/memory/designer/form-try-canvas.md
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
		'assets/js/pg_form_rules.js',
		'assets/js/pg_form_try.js',
		'assets/js/style_designer_formtry.js',
	),
	'when'    => 'always',
);
