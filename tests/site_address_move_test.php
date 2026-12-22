<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A site moved to a new address: the addresses the site itself wrote into
 * stored e-mail campaigns, and what the screen says still holds the old one
 * (includes/fn/site_address_move.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/site_address_move.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_address_move.php');
}

function site_address_move_text($text, $old = 'test.example.com', $new = 'https://www.shop.test', $old_path = '/', $new_path = '/')
{
	if (!function_exists('pg_address_move_text')) {
		return 'no pg_address_move_text()';
	}

	return pg_address_move_text($text, $old, $old_path, $new, $new_path);
}

function test_site_address_move_rewrites_stored_campaign()
{
	pg_assert_same(
		'<base href="https://www.shop.test/" /><a href="https://www.shop.test/pinegrap/email_preferences.php?id=<email_address_id></email_address_id>">x</a>',
		site_address_move_text('<base href="http://test.example.com/" /><a href="http://test.example.com/pinegrap/email_preferences.php?id=<email_address_id></email_address_id>">x</a>'),
		'the base and the preferences link follow the site'
	);
	pg_assert_same('https://www.shop.test/a HTTPS', site_address_move_text('HTTPS://Test.Example.com/a HTTPS'), 'any case, either scheme');
	pg_assert_same('Visit https://www.shop.test.', site_address_move_text('Visit http://test.example.com.'), 'a plain text campaign: an address before a full stop');
	pg_assert_same('<img src="//www.shop.test/a.png">', site_address_move_text('<img src="//test.example.com/a.png">'), 'an address without a scheme keeps none');
	pg_assert_same(
		'https://share.test/?u=https%3A%2F%2Fwww.shop.test%2Fnews',
		site_address_move_text('https://share.test/?u=http%3A%2F%2Ftest.example.com%2Fnews'),
		'the address inside a share link'
	);
}

function test_site_address_move_leaves_other_addresses()
{
	foreach (array(
		'http://test.example.com.tr/a',
		'http://test.example.com:8080/a',
		'http://my.test.example.com/a',
		'http://test.example.community/a',
		'info@test.example.com',
		'https://share.test/?u=http%3A%2F%2Ftest.example.com.tr%2Fa',
		'https://share.test/?u=http%3A%2F%2Ftest.example.com%3A8080%2Fa',
	) as $other) {
		pg_assert_same($other, site_address_move_text($other), $other . ' is not the old address');
	}

	pg_assert_same('http://test.example.com/a', site_address_move_text('http://test.example.com/a', ''), 'no old address known');
	pg_assert_same('https://www.shop.test/a', site_address_move_text('http://test.example.com:8000/a', 'test.example.com:8000'), 'a port is part of the address');
}

function test_site_address_move_follows_the_folder()
{
	pg_assert_same(
		'<a href="https://www.shop.test/pinegrap/view_email_campaign.php">x</a> https://www.shop.test/ https://www.shop.test/devices',
		site_address_move_text('<a href="http://test.example.com/dev/pinegrap/view_email_campaign.php">x</a> http://test.example.com/dev/ http://test.example.com/devices', 'test.example.com', 'https://www.shop.test', '/dev/', '/'),
		'a site restored out of a folder'
	);
	pg_assert_same('https://www.shop.test/new/a', site_address_move_text('http://test.example.com/a', 'test.example.com', 'https://www.shop.test', '/', '/new/'), 'into a folder');
}

function test_site_address_move_when_moved()
{
	if (!function_exists('pg_address_move_moved')) {
		pg_assert_true(false, 'pg_address_move_moved() is there');
		return;
	}

	pg_assert_true(pg_address_move_moved('test.example.com', 'www.shop.test'), 'another host');
	pg_assert_false(pg_address_move_moved('Www.Shop.test', 'www.shop.test'), 'the same host in another case');
	pg_assert_false(pg_address_move_moved('', 'www.shop.test'), 'a new site had none');
	pg_assert_false(pg_address_move_moved('test.example.com', ''), 'a cleared Hostname moves nothing');
	pg_assert_true(pg_address_move_moved('shop.test', 'shop.test', '/dev/', '/'), 'the same host, another folder');
	pg_assert_false(pg_address_move_moved('shop.test', 'shop.test', '', '/'), 'no folder stored is the root');
}

function test_site_address_move_is_called()
{
	$save = file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/general.save.php');
	$install = file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_true(strpos($save, 'pg_address_move_campaigns(') > strpos($save, 'hostname = \'" . escape($hostname)'), 'Site Settings > General moves the campaigns once the Hostname is stored');

	$read = strpos($install, 'SELECT hostname, path FROM config');
	$write = strpos($install, 'UPDATE config SET url_scheme = ?, hostname = ?, path = ?');
	pg_assert_true(($read !== false) && ($read < $write), 'a restore reads the backup\'s address before it is replaced');
	pg_assert_true(strpos($install, 'pg_address_move_campaigns(') > $write, 'and moves the campaigns after');
}
