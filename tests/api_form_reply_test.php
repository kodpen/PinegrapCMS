<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the API's reply to a form submission
 * (includes/api/resources/form_reply.php): the forms:reply scope of its own,
 * a key refused, the Reply card's right besides the scope, each refusal of
 * the card answered by its own status, the rehearsal that sends nothing, and
 * the reply as the card lists it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_MCP_ENTRY')) {
	define('PG_MCP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_permissions_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');

function api_form_reply_test_route($id)
{
	foreach (api_schema() as $route) {
		if ($route['id'] === $id) {
			return $route;
		}
	}

	return array();
}

function api_form_reply_test_owner($role, $manage_forms)
{
	return array(
		'id' => 9, 'username' => 'editor', 'role' => $role,
		'manage_ecommerce' => false, 'manage_contacts' => false, 'manage_forms' => $manage_forms,
	);
}

// The routes: the send under forms:reply with a rehearsal, the list under
// forms:read.
function test_api_form_reply_routes()
{
	$send = api_form_reply_test_route('forms.submission_reply');
	pg_assert_same('POST', $send['method'], 'a POST');
	pg_assert_same('/forms/{id}/submissions/{submission_id}/reply', $send['path'], 'its path');
	pg_assert_same('forms:reply', $send['scope'], 'its own scope');
	pg_assert_true(!empty($send['dry_run']), 'rehearsable');
	pg_assert_true(!isset($send['mcp']) || ($send['mcp'] !== false), 'an MCP tool');

	$message = null;
	foreach ($send['params'] as $param) {
		if ($param['name'] === 'message') {
			$message = $param;
		}
	}
	pg_assert_same(pg_form_reply_max_length(), $message['max_length'], 'the card\'s limit');
	pg_assert_true(!empty($message['required']), 'message required');

	$list = api_form_reply_test_route('forms.submission_replies');
	pg_assert_same('GET', $list['method'], 'the list is a GET');
	pg_assert_same('forms:read', $list['scope'], 'read under forms:read');
}

// forms:reply is a consent row of its own, never part of forms:write, given
// with the forms right only, and never in the assistant plugin's set.
function test_api_form_reply_scope_of_its_own()
{
	$groups = api_scope_groups();
	pg_assert_same('forms:reply', $groups['forms_reply']['write'], 'a row of its own');
	pg_assert_same('forms:write', $groups['forms']['write'], 'forms:write stays as it was');

	$text = api_settings_group_text('forms_reply', $groups['forms_reply']);
	pg_assert_contains('in your name', $text[1], 'its own sentence on the consent screen');

	pg_assert_true(in_array('forms:reply', api_owner_scopes(api_form_reply_test_owner(2, false)), true), 'a manager');
	pg_assert_true(in_array('forms:reply', api_owner_scopes(api_form_reply_test_owner(3, true)), true), 'a user with the forms right');
	pg_assert_false(in_array('forms:reply', api_owner_scopes(api_form_reply_test_owner(3, false)), true), 'a user without it');

	pg_assert_false(in_array('forms:reply', api_plugin_writes(), true), 'an assistant key never sends');
}

// The scope alone is not enough: the person is one the card shows to.
function test_api_form_reply_card_right()
{
	pg_assert_true(api_form_reply_card_right(api_form_reply_test_owner(0, false)), 'administrator');
	pg_assert_true(api_form_reply_card_right(api_form_reply_test_owner(2, false)), 'manager');
	pg_assert_true(api_form_reply_card_right(api_form_reply_test_owner(3, true)), 'the forms right');
	pg_assert_true(api_form_reply_card_right(api_form_reply_test_owner(3, 'yes')), 'the right as yes');
	pg_assert_false(api_form_reply_card_right(api_form_reply_test_owner(3, false)), 'a user without it');
	pg_assert_false(api_form_reply_card_right(api_form_reply_test_owner(3, '')), 'an empty right');
	pg_assert_false(api_form_reply_card_right(null), 'no owner');
}

// Each refusal of the card has its own answer; the card's text is the
// message (the handler passes it on unchanged).
function test_api_form_reply_failures()
{
	pg_assert_same(array(422, 'validation_failed', 'message'), api_form_reply_failure('message'), 'empty or too long');
	pg_assert_same(array(409, 'no_address', null), api_form_reply_failure('no_address'), 'no address');
	pg_assert_same(array(409, 'conversation_on_site', null), api_form_reply_failure('conversation'), 'a conversation');
	pg_assert_same(404, api_form_reply_failure('not_found')[0], 'gone');
	pg_assert_same(array(502, 'mail_not_sent', null), api_form_reply_failure('not_sent'), 'the mailer refused');
	pg_assert_same(500, api_form_reply_failure('not_kept')[0], 'sent, not kept');
}

// The order of the handler: a key refused first, then the folder (404), the
// card's right, the card's checks, the rehearsal, and only then the send.
function test_api_form_reply_handler_order()
{
	$source = pg_test_function_source('api_form_submission_reply');

	$steps = array(
		'api_current_device() === null',
		'api_form_reply_person_refusal()',
		'api_form_submission_owned(',
		'api_form_reply_card_right(',
		'pg_form_reply_check(',
		'api_dry_run_stop(',
		'pg_form_reply_send(',
	);

	$at = -1;
	foreach ($steps as $step) {
		$here = strpos($source, $step);
		pg_assert_true(($here !== false) && ($here > $at), $step . ' in its place');
		$at = ($here === false) ? $at : $here;
	}

	pg_assert_contains("\$check['text']", $source, 'the card\'s words');
	pg_assert_contains("pg_comments_mask_email(\$check['to'])", $source, 'the address masked');
	pg_assert_contains("'subject' => \$check['subject']", $source, 'the subject');
	pg_assert_contains('$text, $failure[2]', $source, 'the mailer\'s words');
	pg_assert_false(strpos($source, 'email(array(') !== false, 'sends only through the card\'s function');
}

// A key's refusal names the person's own connection.
function test_api_form_reply_person_refusal()
{
	pg_assert_contains('application key', api_form_reply_person_refusal(), 'says a key cannot');
	pg_assert_same('j***@example.com', pg_comments_mask_email('jane@example.com'), 'the mask the rehearsal shows');
}

// A reply as the card lists it.
function test_api_form_reply_present()
{
	$reply = api_form_reply_present(array(
		'id' => '4', 'message' => "Hi\nthere", 'created_user_id' => '7', 'created_timestamp' => 1700000000,
		'name' => 'old', 'created_username' => 'ayse',
	), 12);

	pg_assert_same(4, $reply['id'], 'id');
	pg_assert_same(12, $reply['submission_id'], 'submission');
	pg_assert_same("Hi\nthere", $reply['message'], 'text as written');
	pg_assert_same(7, $reply['user_id'], 'who');
	pg_assert_same('ayse', $reply['name'], 'the account\'s name now');
	pg_assert_same(array_keys(api_form_reply_schema()), array_keys($reply), 'the schema\'s keys');

	$gone = api_form_reply_present(array('id' => 5, 'message' => 'x', 'created_user_id' => 0, 'created_timestamp' => 0, 'name' => 'mehmet', 'created_username' => null), 12);
	pg_assert_same('mehmet', $gone['name'], 'the stored name of a deleted account');
	pg_assert_same(null, $gone['user_id'], 'no account');
}

// FormSubmission says whether it was answered.
function test_api_form_reply_answered_on_submission()
{
	pg_assert_same('boolean', api_form_submission_schema()['answered'], 'declared');
	pg_assert_contains("'answered'", pg_test_function_source('api_form_submission_present'), 'presented');
}

// The MCP tool says the e-mail cannot be taken back and to rehearse first.
function test_api_form_reply_mcp_guidance()
{
	$guidance = pg_mcp_tool_guidance_own('forms.submission_reply');

	pg_assert_contains('at once', $guidance, 'at once');
	pg_assert_contains('cannot be taken back', $guidance, 'not undone');
	pg_assert_contains('dry_run', $guidance, 'rehearse first');
	pg_assert_same('forms_submission_reply', pg_mcp_tool_name('forms.submission_reply'), 'the tool name');
}

// The consent screen's Forms row says what forms:write lets an application
// do: since the create and delete routes it adds and deletes records, so the
// person granting it is told so.
function test_api_forms_consent_line_names_what_writing_does()
{
	$groups = api_scope_groups();
	$text = api_settings_group_text('forms', $groups['forms']);

	pg_assert_contains('adds', $text[1], 'a new record');
	pg_assert_contains('deletes', $text[1], 'a deleted record');
}
