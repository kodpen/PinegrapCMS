<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the fields an update of the external API gets as null
 * (api_null_fields(), includes/api/router.php): null counts as not sent, so
 * the answer of the call that goes on names them in warnings.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');

// An update of a thing with a name, a day, a note null clears and a default.
function api_null_fields_test_route($method = 'PATCH')
{
	return array('id' => 'things.update', 'method' => $method, 'path' => '/things/{id}', 'path_values' => array('id' => '4'), 'params' => array(
		array('name' => 'id', 'in' => 'path', 'type' => 'int', 'required' => true),
		array('name' => 'name', 'in' => 'body', 'type' => 'string'),
		array('name' => 'due_date', 'in' => 'body', 'type' => 'string'),
		array('name' => 'note', 'in' => 'body', 'type' => 'string', 'nullable' => true),
		array('name' => 'kind', 'in' => 'body', 'type' => 'string', 'default' => 'a')
	));
}

function test_api_update_names_the_null_fields_it_left()
{
	$sent = array('name' => 'A', 'due_date' => null, 'note' => null, 'kind' => null);

	pg_assert_same(array('due_date'), api_null_fields(api_null_fields_test_route(), $sent));
	pg_assert_same(array(), api_null_fields(api_null_fields_test_route(), array('name' => 'A', 'due_date' => '')));
	pg_assert_same(array(), api_null_fields(api_null_fields_test_route('POST'), $sent), 'a create reads null as the default');
	pg_assert_same(array('due_date'), api_null_fields(array('also_accepts' => array('PATCH')) + api_null_fields_test_route('POST'), $sent));

	$body = api_null_answered(array('id' => 4, 'warnings' => array('one')), array('due_date'));

	pg_assert_same('one', $body['warnings'][0]);
	pg_assert_contains('due_date', $body['warnings'][1]);
	pg_assert_same(array('id' => 4), api_null_answered(array('id' => 4), array()), 'nothing left, no key');
}

// The validation keeps the names, a read inside the write leaves them, and a
// handler whose warnings are objects takes the sentence once.
function test_api_null_note_is_kept_and_settled()
{
	api_request_body_keys(array('name', 'due_date'));
	$values = api_validate_input(api_null_fields_test_route(), array('name' => 'A', 'due_date' => null));

	pg_assert_false(array_key_exists('due_date', $values));

	api_request_body_keys(array());
	api_validate_input(array('method' => 'GET', 'params' => array()), array());

	pg_assert_contains('due_date', api_unread_take());
	pg_assert_same('', api_unread_take());
	pg_assert_same(array(), api_null_note());
}
