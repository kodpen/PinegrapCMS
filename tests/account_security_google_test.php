<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Account Security part offers Disconnect for Google by the same rule as
 * for Microsoft and Apple (includes/fn/widgets_account.php): while another way
 * to sign in remains, whether or not the account has a password. A tree saved
 * with the shipped conditions, which asked only for a password, follows the
 * rule without an edit; one with other conditions stays as it is.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _test_asg_node($type, $props, $children = array())
{
	return array('type' => $type, 'props' => $props, 'children' => $children);
}

function _test_asg_provider($key, $form_flag, $note_flag)
{
	return _test_asg_node('semantic', array('tag' => 'div', '_bindings' => array('eo_visible_if' => 'has_' . $key)), array(
		_test_asg_node('content', array('contentType' => 'heading', 'tag' => 'h6', 'text' => $key)),
		_test_asg_node('semantic', array('tag' => 'form', '_bindings' => array('action' => 'account_security_form', 'eo_visible_if' => $form_flag)), array(
			_test_asg_node('content', array('contentType' => 'paragraph', 'text' => 'Connected')),
			_test_asg_node('semantic', array('tag' => 'button', 'text' => 'Disconnect', '_bindings' => array('action' => 'unlink_' . $key))),
		)),
		_test_asg_node('content', array('contentType' => 'paragraph', 'text' => 'Set a password', '_bindings' => array('eo_visible_if' => $note_flag))),
	));
}

function _test_asg_tree($google_form, $google_note)
{
	return _test_asg_node('root', array(), array(
		_test_asg_node('semantic', array('tag' => 'div', '_bindings' => array('eo_visible_if' => 'is_signed_in')), array(
			_test_asg_provider('google', $google_form, $google_note),
			_test_asg_provider('microsoft', 'microsoft_removable', 'microsoft_only'),
			_test_asg_provider('apple', 'apple_removable', 'apple_only'),
		)),
	));
}

// Every condition of the tree, in document order.
function _test_asg_conditions($node)
{
	$out = array();
	if (isset($node['props']['_bindings']['eo_visible_if'])) $out[] = $node['props']['_bindings']['eo_visible_if'];
	foreach ($node['children'] as $child) $out = array_merge($out, _test_asg_conditions($child));
	return $out;
}

// provider => 'button', 'note' or 'both' as the tree draws it.
function _test_asg_drawn($tree, $flags)
{
	_eo_apply_visibility_bindings($tree, $flags);
	$out = array();
	foreach ($tree['children'][0]['children'] as $block) {
		$parts = array();
		foreach ($block['children'] as $child) {
			if (($child['props']['tag'] ?? '') === 'form') $parts[] = 'button';
			if (($child['props']['contentType'] ?? '') === 'paragraph') $parts[] = 'note';
		}
		$out[$block['children'][0]['props']['text']] = implode('+', $parts);
	}
	return $out;
}

function test_disconnect_follows_the_ways_left_in_every_mix()
{
	$providers = array('google', 'microsoft', 'apple');
	$new = _test_asg_tree('google_removable', 'google_only');
	$saved = _test_asg_tree('has_password', 'password_not_set');
	pg_sw_fit_google_disconnect($saved);

	foreach (array(3, 4) as $algo) {
		for ($c = 0; $c < 8; $c++) {
			for ($e = 0; $e < 8; $e++) {
				$connected = $enabled = $removable = $expected = array();
				foreach ($providers as $i => $p) {
					if ($c & (1 << $i)) $connected[] = $p;
					if ($e & (1 << $i)) $enabled[] = $p;
				}
				foreach ($connected as $p) {
					$ok = pg_signin_other_way_in($algo, $connected, $enabled, $p);
					if ($ok) $removable[] = $p;
					$expected[$p] = $ok ? 'button' : 'note';
				}
				$flags = array('is_signed_in' => true, 'has_password' => $algo !== 3, 'password_not_set' => $algo === 3)
					+ pg_sw_account_signin_flags($connected, $removable);
				$case = 'algorithm ' . $algo . ', connected ' . implode(' ', $connected) . ', on ' . implode(' ', $enabled);

				pg_assert_same($expected, _test_asg_drawn($new, $flags), 'new part: ' . $case);
				pg_assert_same($expected, _test_asg_drawn($saved, $flags), 'part saved before: ' . $case);
			}
		}
	}
}

function test_signin_flags_of_the_reported_account()
{
	$flags = pg_sw_account_signin_flags(array('google', 'microsoft'), array('google', 'microsoft'));
	pg_assert_same(true, $flags['google_removable'], 'Google may go while Microsoft works');
	pg_assert_same(false, $flags['google_only']);

	$flags = pg_sw_account_signin_flags(array('google'), array());
	pg_assert_same(false, $flags['google_removable'], 'the only way in stays');
	pg_assert_same(true, $flags['google_only']);

	pg_assert_same(array(false), array_values(array_unique(pg_sw_account_signin_flags(array(), array('google')))), 'nothing connected, nothing shown');
}

function test_a_saved_shipped_google_block_takes_the_new_conditions()
{
	$tree = _test_asg_tree('has_password', 'password_not_set');
	// Restyled and reworded, with the shipped conditions.
	$tree['children'][0]['children'][0]['children'][2]['props']['cssClass'] = 'mine';
	pg_sw_fit_google_disconnect($tree);
	pg_assert_same(_test_asg_conditions(_test_asg_tree('google_removable', 'google_only')), _test_asg_conditions($tree));
	pg_assert_same('mine', $tree['children'][0]['children'][0]['children'][2]['props']['cssClass'], 'nothing else changes');

	$again = $tree;
	pg_sw_fit_google_disconnect($again);
	pg_assert_same($tree, $again, 'a second pass changes nothing');
}

function test_a_changed_google_block_is_left_alone()
{
	$at = array();

	$at['another condition on the form'] = _test_asg_tree('has_devices', 'password_not_set');
	$at['another condition on the note'] = _test_asg_tree('has_password', 'is_signed_in');

	$tree = _test_asg_tree('has_password', 'password_not_set');
	array_pop($tree['children'][0]['children'][0]['children']);
	$at['the note taken out'] = $tree;

	$tree = _test_asg_tree('has_password', 'password_not_set');
	$tree['children'][0]['children'][0]['children'][] = _test_asg_node('content', array('contentType' => 'paragraph', 'text' => 'You have a password',
		'_bindings' => array('eo_visible_if' => 'has_password')));
	$at['a further part under the same condition'] = $tree;

	$tree = _test_asg_tree('has_password', 'password_not_set');
	$tree['children'][0]['children'][0]['children'][1]['children'][] = _test_asg_node('semantic', array('tag' => 'button',
		'_bindings' => array('action' => 'logout_all')));
	$at['another button in the form'] = $tree;

	$tree = _test_asg_tree('has_password', 'password_not_set');
	$tree['children'][0]['children'][0]['children'][1]['children'][1]['props']['_bindings'] = array();
	$at['no Disconnect button'] = $tree;

	$tree = _test_asg_tree('has_password', 'password_not_set');
	unset($tree['children'][0]['children'][0]['props']['_bindings']);
	$at['the block shown to everybody'] = $tree;

	foreach ($at as $label => $before) {
		$after = $before;
		pg_sw_fit_google_disconnect($after);
		pg_assert_same($before, $after, $label);
	}
}

function test_the_shipped_part_and_its_flag_list_carry_the_google_pair()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	pg_assert_contains("asForm(_sdT('Google Form'), 'google_removable',", $js);
	pg_assert_same(1, preg_match("/To disconnect Google, set a password first[^\n]*\n\s*_bindings: \{ eo_visible_if: 'google_only' \}/", $js), 'the note under the form');
	foreach (array('google_removable', 'google_only') as $flag) {
		pg_assert_same(1, preg_match("/\['" . $flag . "',\s*_sdT\(/", $js), $flag . ' is offered under Show only when');
	}
}

function test_the_widget_fits_a_saved_tree_before_it_reads_the_conditions()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_account.php');
	$start = strpos($source, 'function _render_system_widget_account_security(');
	$fit = strpos($source, 'pg_sw_fit_google_disconnect($tree);', $start);

	pg_assert_true($fit !== false && $fit < strpos($source, "_eo_apply_visibility_bindings(\$split['static_tree']", $start));
}
