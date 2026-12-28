<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Designer part 'ai', read by pg_designer_part_files()
 * (includes/fn/output.php).
 *
 * The assistant panel, for designers with the assistant on, the browser
 * check of its proposals, the talk's own cards and the key a request sent
 * again goes under.
 *
 * Memory: docs/memory/designer/designer-parts-on-demand.md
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
		'assets/js/pg_assistant_ask.js',
		'assets/js/pg_assistant_permission.js',
		'assets/js/pg_assistant_feedback.js',
		'assets/js/pg_assistant_plans.js',
		'assets/js/pg_assistant_memory.js',
		'assets/js/pg_assistant_pieces.js',
		'assets/js/pg_assistant_conversations.js',
		'assets/js/pg_assistant_chain.js',
		'assets/js/pg_assistant_cards.js',
		'assets/js/pg_assistant_watch.js',
		'assets/js/pg_assistant_watch_switch.js',
		'assets/js/designer_ai_check.js',
		'assets/js/designer_ai_watch.js',
		'assets/js/workspace_send_key.js',
		'assets/js/designer_ai.js',
	),
	'when'    => 'ai',
);
