<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a form with more fields than max_input_vars
 * (includes/fn/post_vars.php): the body is read as PHP reads it, only a form
 * that carries the session's token is completed, and a multipart form that
 * lost its token is told apart.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/post_vars.php');

function test_post_vars_parse_reads_a_body_as_php_does()
{
	$bodies = array(
		'a=1&b=2',
		'a=1&a=2',
		'a[]=1&a[]=2&a[]=3',
		'a[x]=1&a[]=2&a[5]=3&a[]=4',
		'a[1][b][]=1&a[1][b][]=2&a[2][b][]=3',
		'a[][b]=1&a[][b]=2',
		'a=1&a[b]=2',
		'a.b=1&c d=2&%20e=3',
		'n=%C4%B0%C4%9F+x%26y%3Dz&empty=&bare',
		'a%5B%5D=1&a%5B%5D=2',
		'a[b=1&=x&&c=3',
		'a[ ]=1&a[b]c=2',
	);

	foreach ($bodies as $body) {
		$expected = array();
		parse_str($body, $expected);
		pg_assert_same($expected, pg_post_vars_parse($body), $body);
	}
}

function test_post_vars_complete_a_cut_form_with_the_token()
{
	$body = '';

	for ($i = 1; $i <= 1500; $i++) {
		$body .= 'field_' . $i . '=' . $i . '&';
	}

	$vars = pg_post_vars_complete($body . 'submit_update=Update&token=abc', 1000, 'abc');

	pg_assert_same(1502, count($vars), 'every field is there');
	pg_assert_same('1500', $vars['field_1500'], 'the last line');
	pg_assert_same('abc', $vars['token'], 'the token');

	pg_assert_same(null, pg_post_vars_complete($body . 'token=other', 1000, 'abc'), 'another token');
	pg_assert_same(null, pg_post_vars_complete($body, 1000, 'abc'), 'no token');
	pg_assert_same(null, pg_post_vars_complete($body . 'token=', 1000, ''), 'no session');
	pg_assert_same(null, pg_post_vars_complete('a=1&token=abc', 1000, 'abc'), 'a form that fits');
	pg_assert_same(null, pg_post_vars_complete(str_repeat('a=1&', PG_POST_VARS_MAX) . 'token=abc', 1000, 'abc'), 'past our own limit');
}

function test_post_vars_lost_multipart_form()
{
	$full = array('quantity' => array_fill(0, 1000, '1'));
	$type = 'multipart/form-data; boundary=x';

	pg_assert_true(pg_post_vars_lost($full, array(), $type, 1000), 'the token was cut');
	pg_assert_false(pg_post_vars_lost($full + array('token' => 'a'), array(), $type, 1000), 'the token came');
	pg_assert_false(pg_post_vars_lost($full, array('token' => 'a'), $type, 1000), 'the token is in the address');
	pg_assert_false(pg_post_vars_lost(array('a' => '1'), array(), $type, 1000), 'a short form without a token');
	pg_assert_false(pg_post_vars_lost($full, array(), 'application/x-www-form-urlencoded', 1000), 'not multipart');
}
