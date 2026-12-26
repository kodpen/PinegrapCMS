<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The guide's sub-topic designer/move-to-variables: how the colours, font
 * sizes and fonts a page repeats in its inline styles are moved to the
 * design's variables with the move_to_variables operation (includes/fn/
 * designer_ai_vars.php). Its line stands here, not in the designer topic's
 * Operations (pg_agent_guide_designer_tool_subtopics()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
	exit;
}

/* @pg-site-output */
function pg_agent_guide_recipe_move_to_variables() {

	require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

	$ops = pg_design_ai_ops_guide();

	return array(

		array(
			'id'      => 'operation',
			'heading' => 'The operation',
			'lines'   => array(
				$ops['move_to_variables'],
				'It reads the inline styles of the page\'s own elements: color, background-color, border-color, font-size and font-family. A value written once, a var() or a keyword is not moved; a widget\'s or a shared component\'s styles are theirs.',
				'Send it with no values first: the refusal lists each repeated value with its kind and how many times it is used.'
			)
		),

		array(
			'id'      => 'choose',
			'heading' => 'Choosing the variable',
			'lines'   => array(
				'A colour the request calls the brand, the accent or the text takes that built-in variable (brand, accent, neutral, surface, text, success, warning, danger); its light value becomes the colour, so every element that already reads it changes too.',
				'A font becomes font_heading or font_body; a font size from 12px to 24px may become size_base, which every text of the design follows.',
				'Anything else becomes a new colour or size of the design\'s own, under a short name the person will recognise, such as "Card text"; a design keeps at most 24.'
			)
		),

		array(
			'id'      => 'check',
			'heading' => 'Before proposing it',
			'lines'   => array(
				'The card lists each value with a checkbox; the person leaves out what should stay as it is and applies the rest in the Page Design Studio. Nothing is written before.',
				'Say in the answer which built-in variable changes for the whole design, not only for this page.'
			)
		)
	);

}
