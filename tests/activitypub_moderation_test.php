<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for ActivityPub moderation (includes/fn/activitypub_moderation.php):
 * the value a block is stored with, typed as an address, a host or a
 * handle, and which known actors a block covers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_moderation.php');

function test_ap_block_normalize_actor()
{
	pg_assert_same('https://mastodon.example/users/alice', pg_ap_block_normalize('actor', ' https://mastodon.example/users/alice#main-key '));
	pg_assert_same('', pg_ap_block_normalize('actor', 'mastodon.example/users/alice'), 'no scheme');
	pg_assert_same('', pg_ap_block_normalize('actor', 'ftp://mastodon.example/a'), 'other scheme');
	pg_assert_same('', pg_ap_block_normalize('actor', 'https://a.example/x y'), 'space');
	pg_assert_same('', pg_ap_block_normalize('actor', array('x')), 'not a string');
	pg_assert_same('', pg_ap_block_normalize('actor', 'https://' . str_repeat('a', 260) . '.example/'), 'too long');
}

function test_ap_block_normalize_domain()
{
	pg_assert_same('mastodon.example', pg_ap_block_normalize('domain', 'Mastodon.Example'));
	pg_assert_same('mastodon.example', pg_ap_block_normalize('domain', '.mastodon.example.'));
	pg_assert_same('mastodon.example', pg_ap_block_normalize('domain', 'https://mastodon.example/users/alice'));
	pg_assert_same('mastodon.example', pg_ap_block_normalize('domain', '@alice@mastodon.example'));
	pg_assert_same('mastodon.example', pg_ap_block_normalize('domain', 'mastodon.example:8443/path'));
	pg_assert_same('', pg_ap_block_normalize('domain', 'localhost'), 'one label');
	pg_assert_same('', pg_ap_block_normalize('domain', 'bad_host.example'), 'underscore');
	pg_assert_same('', pg_ap_block_normalize('domain', '%.example'), 'wildcard');
	pg_assert_same('', pg_ap_block_normalize('server', 'mastodon.example'), 'unknown kind');
}

function test_ap_block_actors_by_domain()
{
	$block = array('kind' => 'domain', 'value' => 'spam.example');
	$known = array(
		'https://spam.example/users/a',
		'https://eu.spam.example/users/b',
		'https://notspam.example/users/c',
		'https://spam.example.org/users/d',
		'https://spam.example/users/a',
		'',
	);

	pg_assert_same(array('https://spam.example/users/a', 'https://eu.spam.example/users/b'), pg_ap_block_actors($block, $known));
}

function test_ap_block_actors_by_actor()
{
	$block = array('kind' => 'actor', 'value' => 'https://mastodon.example/users/alice');
	$known = array('https://mastodon.example/users/alice', 'https://mastodon.example/users/alicia', 'https://mastodon.example/users/bob');

	pg_assert_same(array('https://mastodon.example/users/alice'), pg_ap_block_actors($block, $known));
}

function test_ap_like_escape()
{
	pg_assert_same('a\\_b\\%c\\\\', pg_ap_like_escape('a_b%c\\'));
}

// A delivery waiting for, or failed at, a blocked server is never posted:
// Try again or a row queued before the block would otherwise send it.
function test_ap_delivery_blocked_ids()
{
	$blocks = array(
		array('kind' => 'domain', 'value' => 'spam.example'),
		array('kind' => 'actor', 'value' => 'https://mastodon.example/users/alice'),
	);
	$rows = array(
		array('id' => '3', 'inbox' => 'https://spam.example/inbox'),
		array('id' => '4', 'inbox' => 'https://eu.spam.example/users/x/inbox'),
		array('id' => '5', 'inbox' => 'https://notspam.example/inbox'),
		array('id' => '6', 'inbox' => 'https://mastodon.example/inbox'),
		array('id' => '7', 'inbox' => ''),
	);

	pg_assert_same(array(3, 4), pg_ap_delivery_blocked_ids($rows, $blocks), 'a blocked server and its subdomains');
	pg_assert_same(array(), pg_ap_delivery_blocked_ids($rows, array()), 'nothing blocked');
}

// A block drops what still waits or failed for the blocked inboxes, so Try
// again cannot send it; the job checks each due delivery against the blocks.
function test_ap_block_drops_unsent_deliveries()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_moderation.php');
	$outbox = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');

	pg_assert_contains("state != 'sent' AND inbox LIKE ?", $source, 'a domain block drops queued and failed rows');
	pg_assert_contains("SELECT inbox FROM ap_followers WHERE actor_id = ?", $source, 'an account block reads the follower\'s own inbox first');
	pg_assert_contains('pg_ap_delivery_blocked_ids(', $outbox, 'the delivery job skips blocked inboxes');
}

function test_ap_block_normalize_domain_typed_in_its_own_script()
{
	if (!function_exists('idn_to_ascii')) {
		pg_assert_same('', pg_ap_block_normalize('domain', 'bücher.example'), 'without intl it is refused');

		return;
	}

	// Servers send the ASCII form; a name typed in its own letters is
	// stored that way, or the block never matched.
	pg_assert_same('xn--bcher-kva.example', pg_ap_block_normalize('domain', 'Bücher.example'));
	pg_assert_same('xn--bcher-kva.example', pg_ap_block_normalize('domain', '@alice@bücher.example'));
	pg_assert_same('xn--bcher-kva.example', pg_ap_block_normalize('domain', 'https://bücher.example/users/alice'));
	pg_assert_true(pg_ap_blocked('https://social.xn--bcher-kva.example/users/a', array(array('kind' => 'domain', 'value' => pg_ap_block_normalize('domain', 'bücher.example')))));
}
