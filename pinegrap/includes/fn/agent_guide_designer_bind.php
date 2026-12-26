<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The guide's sub-topic designer/bind-list: how a list drawn on a page is
 * bound to a collection with the bind_list operation (includes/fn/
 * designer_ai_bind.php). An operation with a sub-topic of its own has its
 * line there and not in the designer topic's Operations, which is held to
 * the size of one topic (pg_agent_guide_designer_tool_subtopics()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
	exit;
}

/**
 * The operations whose line stands in a sub-topic of their own: operation
 * name => the sub-topic's name under designer/.
 *
 * @return array
 */
function pg_agent_guide_designer_tool_subtopics() {

	return array('bind_list' => 'bind-list', 'move_to_variables' => 'move-to-variables');

}

/* @pg-site-output */
function pg_agent_guide_recipe_bind_list() {

	require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

	$ops = pg_design_ai_ops_guide();

	return array(

		array(
			'id'      => 'operation',
			'heading' => 'The operation',
			'lines'   => array(
				$ops['bind_list'],
				'node is the element holding the items, such as a .row of cards; its first item (or the one named as item) is repeated for every record and the others give way to the records.',
				'fields: an element inside that item => a field of the collection by its name or label. A heading, a text or a link shows it as its words, a picture as its src; {"field":"form_item_view","as":"href"} makes a link open the record.',
				'A record\'s own fields every collection has: submitted_date_and_time (its date), form_item_view (its page), address_name.'
			)
		),

		array(
			'id'      => 'sentence',
			'heading' => 'Reading the request',
			'lines'   => array(
				'Find the collection the request names with {tool:forms.list} (is_collection) and its fields with {tool:forms.get}; never guess a field\'s name.',
				'"only news": a filter, {"field":"category","operator":"is equal to","value":"news"}; operators: is equal to, is not equal to, contains, does not contain, is less than, is greater than (or equal to).',
				'"newest first": order submitted_date_and_time desc; "A to Z": the title field asc. "the last six": max_results 6.'
			)
		),

		array(
			'id'      => 'check',
			'heading' => 'Before proposing it',
			'lines'   => array(
				'Bind every element that should change from record to record: words left unbound repeat the same on every card.',
				'A list inside a system widget or a shared component is already theirs; bind only a list of the page\'s own elements.',
				'The person applies it in the Page Design Studio, where the list becomes a list widget; nothing is written before.'
			)
		)
	);

}
