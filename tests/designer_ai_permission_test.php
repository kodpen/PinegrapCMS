<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the page permission an assistant's application lacks
 * (includes/fn/designer_ai_permission.php): what is lacking, its Application
 * Access label, who may give it, the scopes after giving, and the settings
 * rows' line while it is lacking.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PATH')) {
	define('PATH', '/');
}

if (!defined('SOFTWARE_DIRECTORY')) {
	define('SOFTWARE_DIRECTORY', 'pinegrap');
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_permission.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_fold.php');

function test_designer_ai_permission_lacking()
{
	pg_assert_same(array('design:write'), pg_design_ai_lacking(array('design:read', 'pages:read')), 'a read-only application lacks the write');
	pg_assert_same(array('design:read', 'design:write'), pg_design_ai_lacking(array()), 'an application with nothing lacks both');
	pg_assert_same(array(), pg_design_ai_lacking(array('design:read', 'design:write')), 'both held: nothing lacking');
}

function test_designer_ai_permission_labels()
{
	$groups = array(
		'pages'  => array('label' => 'Pages', 'read' => 'pages:read', 'write' => 'pages:write'),
		'design' => array('label' => 'Page design', 'read' => 'design:read', 'write' => 'design:write'),
	);

	pg_assert_same(array('Page design'), pg_design_ai_lacking_labels(array('design:read', 'design:write'), $groups), 'one label a group, never a scope code');
	pg_assert_same(array('Page design'), pg_design_ai_lacking_labels(array('design:write'), $groups), 'the write alone is the same label');
	pg_assert_same(array('odd:write'), pg_design_ai_lacking_labels(array('odd:write'), $groups), 'a scope of no group keeps its code');
}

function test_designer_ai_permission_may_give()
{
	pg_assert_true(pg_design_ai_may_give(0, 0), 'an administrator gives on an administrator\'s application');
	pg_assert_true(pg_design_ai_may_give(1, 1), 'a designer gives on a designer\'s application');
	pg_assert_true(pg_design_ai_may_give(1, 2), 'a designer gives on a manager\'s application');
	pg_assert_true(pg_design_ai_may_give(1, null), 'an application without an owner');
	pg_assert_true(!pg_design_ai_may_give(1, 0), 'a designer may not change an administrator\'s application');
	pg_assert_true(!pg_design_ai_may_give(1, '0'), 'the owner\'s role as the database gives it');
	pg_assert_true(!pg_design_ai_may_give(2, 2), 'a manager may not hand design permissions');
	pg_assert_true(!pg_design_ai_may_give(3, null), 'a user may not');
}

function test_designer_ai_permission_scopes_given()
{
	pg_assert_same(array('design:write', 'pages:read', 'workspace:write'), pg_design_ai_scopes_given(array('workspace:write', 'design:read', 'pages:read')), 'the read becomes the write, the rest stays, sorted');
	pg_assert_same(array('design:write'), pg_design_ai_scopes_given(array()), 'nothing held: the write alone');
	pg_assert_same(array('design:write', 'orders:read'), pg_design_ai_scopes_given(array('design:write', 'orders:read', 'orders:read')), 'already held: unchanged, no twice');
}

function test_designer_ai_permission_settings_line()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_list.php');

	$facts = array('enabled' => true, 'missing' => array(), 'error' => '', 'last_run' => 0, 'pages_lacking' => true);
	$claude = ws_assistants_list_claude($facts, time());

	pg_assert_contains(lang('cannot change pages yet'), $claude['line'], 'Claude\'s row names what it cannot do');
	pg_assert_same(lang('Ready'), $claude['state']['words'], 'the pill stays Ready');
	pg_assert_same(lang('Built in') . ' · ' . lang('cannot change pages yet'), ws_assistants_list_ai($facts)['line'], 'Pinegrap AI\'s row the same');
	pg_assert_same(lang('Built in'), ws_assistants_list_ai(array('pages_lacking' => false) + $facts)['line'], 'with the permission, the line alone');

	$off = ws_assistants_list_claude(array('enabled' => false, 'missing' => array('x')) + $facts, time());

	pg_assert_same(lang('Off'), $off['state']['words'], 'switched off says so');
	pg_assert_false(strpos($off['line'], lang('cannot change pages yet')) !== false, 'and nothing of pages');
}

function test_designer_ai_permission_fault_sentence()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

	pg_assert_same(lang('A system error occurred.') . ' ' . lang(array('string' => 'Error record: {var:1}', 'vars' => 'a1b2c3d4e5f6')),
		pg_design_ai_fault_sentence('a1b2c3d4e5f6'), 'the API\'s sentence and the record\'s id');
	pg_assert_same(lang('A system error occurred.'), pg_design_ai_fault_sentence(''), 'without an id, the sentence alone');
	pg_assert_true(strpos(pg_design_ai_fault_sentence('x'), 'could not be reached') === false, 'never read as a model out of reach');
}
