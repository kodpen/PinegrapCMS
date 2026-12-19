<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in the share links of a design's prototype
 * (includes/fn/prototype_links.php): a parameter name PHP cuts at a NUL byte
 * keeping the token in a logged address, and a token with a trailing line
 * break taken for a token's shape.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype_links.php');

function prototype_links_hunt_test_token()
{
	return 'AbCdEf0123456789_-AbCdEf0123456789_-AbCdEfG';
}

// PHP reads a parameter name up to its first NUL byte: "link%00x=<token>"
// arrives as $_GET['link'], so the logged address must not keep it.
function test_prototype_links_hunt_redacts_a_name_php_cuts_at_nul()
{
	$token = prototype_links_hunt_test_token();

	parse_str('link%00x=' . $token, $parsed);
	pg_assert_same($token, isset($parsed['link']) ? $parsed['link'] : null, 'PHP reads it as link');

	pg_assert_same('/p/prototype.php?link%00x=***', pg_proto_link_redact_uri('/p/prototype.php?link%00x=' . $token));
	pg_assert_same('/p/prototype.php?page=3&LINK%00%00=***', pg_proto_link_redact_uri('/p/prototype.php?page=3&LINK%00%00=' . $token));
	pg_assert_same('/p/prototype.php?xlink%00=abc', pg_proto_link_redact_uri('/p/prototype.php?xlink%00=abc'), 'another name');

	$server = pg_proto_link_redact_server(array('REQUEST_URI' => '/p/prototype.php?link%00x=' . $token, 'QUERY_STRING' => 'link%00x=' . $token));
	pg_assert_false(strpos($server['REQUEST_URI'], $token), 'REQUEST_URI');
	pg_assert_false(strpos($server['QUERY_STRING'], $token), 'QUERY_STRING');
}

// "$" in a pattern also matches before a final line break: a token with one
// is no token, never reaches the database and is counted as no guess.
function test_prototype_links_hunt_token_shape_refuses_a_trailing_line_break()
{
	$token = prototype_links_hunt_test_token();

	pg_assert_true(pg_proto_link_token_shape($token));
	pg_assert_false(pg_proto_link_token_shape($token . "\n"), 'a line break after it');
	pg_assert_false(pg_proto_link_offence_due('unknown', $token . "\n"), 'no offence for it');
	pg_assert_true(pg_proto_link_offence_due('unknown', $token), 'a guess still counts');
}
