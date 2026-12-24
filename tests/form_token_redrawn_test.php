<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the form token of a form drawn again with what was typed
 * (liveform.class.php). A sign-in gives the session a new token; the form
 * keeps the typed values and carries the token it is drawn with, not the one
 * it was sent with before.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');

function test_form_token_redrawn_is_the_sessions_own()
{
	$session = $_SESSION ?? null;
	$_SESSION = array('software' => array('token' => 'new', 'liveforms' => array('t_redrawn' => array(0 => array(
		'token' => array('value' => 'old'),
		'city' => array('value' => 'Austin'),
		'page_id' => array('value' => '12'),
	)))));

	$form = new liveform('t_redrawn');
	$drawn = $form->prepare('<form>' . get_token_field() . '<input type="text" name="city" value=""><input type="hidden" name="page_id" value="1"></form>');
	$submitted = $form->field_in_session('token');
	$_SESSION = $session;

	pg_assert_contains('name="token" value="new"', $drawn, 'the token the form is drawn with');
	pg_assert_false(strpos($drawn, 'old'), 'not the one it was sent with');
	pg_assert_contains('name="city" value="Austin"', $drawn, 'what was typed stays');
	pg_assert_contains('name="page_id" value="12"', $drawn, 'and so do the other hidden fields');
	pg_assert_true($submitted, 'the screens still see that the form was sent');
}
