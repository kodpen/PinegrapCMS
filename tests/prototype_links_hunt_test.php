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
