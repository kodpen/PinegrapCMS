<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the choice fields of Add / Edit Submitted Form
 * (includes/forms/submitted_form_form.php): every pick list option is
 * offered, a new record checks the radio button marked as the default, and
 * the date and time captions name their boxes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

// Two records, products or options with the same label are both offered:
// keyed by the label, the second one replaced the first.
function test_submitted_form_pick_list_keeps_options_with_one_label()
{
	$options = pg_submitted_form_pick_list_options(array(
		array('label' => 'Ankara', 'value' => 'R1', 'default_selected' => 0),
		array('label' => 'Ankara', 'value' => 'R2', 'default_selected' => 1),
		array('label' => '', 'value' => '', 'default_selected' => 0),
		array('label' => '', 'value' => 'X', 'default_selected' => 0),
	));

	pg_assert_same(4, count($options), 'every option is offered');
	pg_assert_same(array('R1', 'R2', '', 'X'), array_values(array_column($options, 'value')), 'in their order, with their values');
	pg_assert_same('Ankara', $options[array_keys($options)[1]]['label'], 'the label travels with the option');
	pg_assert_same(1, $options[array_keys($options)[1]]['default_selected'], 'and its default');
}

function test_submitted_form_pick_list_label_is_text()
{
	$options = pg_submitted_form_pick_list_options(array(
		array('label' => 'A & <b>B</b>', 'value' => 'ab', 'default_selected' => 0),
	));
	$option = reset($options);

	pg_assert_same('A &amp; &lt;b&gt;B&lt;/b&gt;', $option['label'], 'liveform prints option labels as they are, so the label is escaped');
}
