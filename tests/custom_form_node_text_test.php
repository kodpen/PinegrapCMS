<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for _pg_cf_node_text() (includes/fn/custom_form.php): the words a
 * designed form's label, legend or option shows, stored as plain text.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');

function _test_node_text_semantic($tag, $text, $children = array(), $attrs = array())
{
	$pairs = array();

	foreach ($attrs as $name => $value) {
		$pairs[] = array('name' => $name, 'value' => $value);
	}

	return array('type' => 'semantic', 'props' => array('tag' => $tag, 'text' => $text, '_attrs' => $pairs), 'children' => $children);
}

function _test_node_text_content($text, $type = 'span')
{
	return array('type' => 'content', 'props' => array('contentType' => $type, 'text' => $text), 'children' => array());
}

function test_node_text_reads_a_content_nodes_markup_as_words()
{
	$star = _test_node_text_semantic('span', '*');
	pg_assert_same('Name & Surname *', _pg_cf_node_text(_test_node_text_semantic('label', '', array(_test_node_text_content('Name &amp; Surname'), $star))));
	pg_assert_same('Your full name', _pg_cf_node_text(_test_node_text_content('Your <strong>full</strong> name', 'paragraph')), 'its tags are taken out');
	pg_assert_same('Name (as in passport)', _pg_cf_node_text(_test_node_text_content('Name<br>(as&nbsp;in passport)')), 'a line break is a space');
	pg_assert_same('Age < 18', _pg_cf_node_text(_test_node_text_content('Age &lt; 18')), 'a decoded sign is no tag');
	pg_assert_same('R&D', _pg_cf_node_text(array('type' => 'content', 'props' => array('contentType' => 'custom_html', 'html' => '<i>R&amp;D</i>'))), 'custom HTML too');
}

function test_node_text_leaves_a_semantic_nodes_text_as_it_is()
{
	pg_assert_same('Age <18 & over', _pg_cf_node_text(_test_node_text_semantic('label', 'Age <18 & over')));
	pg_assert_same('Write &amp; for &', _pg_cf_node_text(_test_node_text_semantic('label', 'Write &amp; for &')), 'plain text that names an entity');
}

function test_node_text_labels_legends_and_options_of_a_form()
{
	$tree = array('type' => 'container', 'props' => array(), 'children' => array(
		_test_node_text_semantic('label', '', array(_test_node_text_content('Name &amp; Surname'), _test_node_text_semantic('span', '*')), array('for' => 'n')),
		_test_node_text_semantic('input', '', array(), array('type' => 'text', 'name' => 'full_name', 'id' => 'n')),
		_test_node_text_semantic('fieldset', '', array(
			_test_node_text_semantic('legend', '', array(_test_node_text_content('Tea &amp; coffee'))),
			_test_node_text_semantic('input', '', array(), array('type' => 'radio', 'name' => 'drink', 'id' => 'd1', 'value' => 'tea')),
			_test_node_text_semantic('label', '', array(_test_node_text_content('Milk &amp; sugar')), array('for' => 'd1')),
		)),
		_test_node_text_semantic('select', '', array(
			_test_node_text_semantic('option', '', array(_test_node_text_content('Bed &amp; breakfast'))),
		), array('name' => 'stay', 'id' => 's')),
	));
	$fields = array();

	foreach (_pg_cf_controls($tree, 0) as $field) {
		$fields[$field['name']] = $field;
	}

	pg_assert_same('Name & Surname *', $fields['full_name']['label']);
	pg_assert_same('Tea & coffee', $fields['drink']['label']);
	pg_assert_same('Milk & sugar', $fields['drink']['options'][0]['label']);
	pg_assert_same('Bed & breakfast', $fields['stay']['options'][0]['label']);
	pg_assert_same('Bed & breakfast', $fields['stay']['options'][0]['value']);
}
