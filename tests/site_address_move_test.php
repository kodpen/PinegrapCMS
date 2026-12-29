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

function site_address_move_left($changes = array())
{
	return array_merge(array('replace' => array(), 'open' => array(), 'passkeys' => 0, 'push' => 0, 'followers' => 0, 'services' => 0, 'apps' => 0, 'calendars' => 0, 'product_feeds' => 0, 'flows' => 0, 'search_console' => false), $changes);
}

function test_site_address_move_says_what_is_left()
{
	if (!function_exists('pg_address_move_lines')) {
		pg_assert_true(false, 'pg_address_move_lines() is there');
		return;
	}

	pg_assert_same(array(), pg_address_move_lines('test.example.com', site_address_move_left()), 'nothing left, nothing said');

	$lines = pg_address_move_lines('test.example.com', site_address_move_left(array('replace' => array('Page Regions' => 3, 'Ads' => 1), 'open' => array('Menu Items' => 2))));
	pg_assert_same(2, count($lines), 'one line for each way to change it');
	pg_assert_true(strpos($lines[0], 'test.example.com') !== false, 'the old address is named');
	pg_assert_true(strpos($lines[0], 'Page Regions (3), Ads (1)') !== false, 'with the places and their counts');
	pg_assert_true(strpos($lines[1], 'Menu Items (2)') !== false, 'a menu is opened by hand');

	foreach (array('passkeys', 'push', 'followers', 'services', 'apps', 'calendars', 'product_feeds', 'flows') as $kind) {
		pg_assert_same(1, count(pg_address_move_lines('test.example.com', site_address_move_left(array($kind => 4)))), $kind . ' has a line');
	}

	pg_assert_same(1, count(pg_address_move_lines('test.example.com', site_address_move_left(array('search_console' => true)))), 'Search Console has a line');
}

// A picture put into a Workspace note is stored with the site's full address:
// after a move the note asked the old server for it.
function test_site_address_move_note_files()
{
	if (!function_exists('pg_address_move_note')) {
		pg_assert_true(false, 'pg_address_move_note() is there');
		return;
	}

	$note = function ($body, $old_path = '/', $new_path = '/') {
		return pg_address_move_note($body, 'test.example.com', $old_path, 'https://www.shop.test', $new_path, function ($name) {
			return in_array($name, array('plan.jpg', 'fiyat listesi ş.pdf'), true);
		});
	};

	pg_assert_same('a ![plan](https://www.shop.test/plan.jpg) b', $note('a ![plan](http://test.example.com/plan.jpg) b'), 'a picture');
	pg_assert_same('[Liste](https://www.shop.test/fiyat%20listesi%20%C5%9F.pdf)', $note('[Liste](https://test.example.com/fiyat%20listesi%20%C5%9F.pdf)'), 'a file with an encoded name');
	pg_assert_same('![plan](https://www.shop.test/new/plan.jpg)', $note('![plan](http://test.example.com/dev/plan.jpg)', '/dev/', '/new/'), 'its folder too');

	foreach (array(
		'[the old shop](https://test.example.com/shop)',
		'https://test.example.com/plan.jpg',
		'![plan](https://test.example.com.tr/plan.jpg)',
		'![plan](https://cdn.example.com/plan.jpg)',
		'![plan](https://test.example.com/a/plan.jpg)',
	) as $kept) {
		pg_assert_same($kept, $note($kept), $kept . ' is no file link of this site');
	}
}

// A site set up on a new server under a passing address and then given its own
// again: the save said its passkeys and subscribers no longer worked there.
function test_site_address_move_home_again()
{
	if (!function_exists('pg_address_move_home_since')) {
		pg_assert_true(false, 'pg_address_move_home_since() is there');
		return;
	}

	$record = pg_address_move_record('Www.Shop.test', 1700000000);

	pg_assert_same(1700000000, pg_address_move_home_since($record, 'www.shop.test'), 'back home');
	pg_assert_same(0, pg_address_move_home_since($record, 'shop.test'), 'without www. it is another host to a passkey');
	pg_assert_same(0, pg_address_move_home_since($record, 'new.shop.test'), 'another address');
	pg_assert_same(0, pg_address_move_home_since('', 'www.shop.test'), 'no move on record');
	pg_assert_same(0, pg_address_move_home_since(pg_address_move_record('', 1700000000), ''), 'no address');
}

// An order's mail or text message caught in the queue by the move linked to
// the old address.
function test_site_address_move_queued_mail()
{
	$mail = array('type' => 'system', 'to' => 'ada@old.example.test', 'subject' => 'Order', 'body' => '<a href="http://old.example.test/receipt?o=1">Order</a>', 'attachments' => array(array('content_base64' => 'eA==')));
	$moved = pg_address_move_mail($mail, 'old.example.test', '/', 'http://shop.example.test', '/');

	pg_assert_same('<a href="http://shop.example.test/receipt?o=1">Order</a>', $moved['body'], 'the link follows');
	pg_assert_same('ada@old.example.test', $moved['to'], 'whom it goes to stays');
	pg_assert_same($mail['attachments'], $moved['attachments'], 'and what is attached');
	pg_assert_same(null, pg_address_move_mail(array('body' => 'Hello', 'to' => 'ada@old.example.test'), 'old.example.test', '/', 'http://shop.example.test', '/'), 'a message without a link is not written again');
}

// Visitors and printed links stayed on the old address for good, and nothing
// said that a setting sends them on.
function test_site_address_move_old_address_still_answers()
{
	pg_assert_contains('old.example.test', pg_address_move_answers_line('old.example.test', 'shop.example.test', false), 'said while it is off');
	pg_assert_same('', pg_address_move_answers_line('old.example.test', 'shop.example.test', true), 'already sent on');
	pg_assert_same('', pg_address_move_answers_line('192.0.2.7', 'shop.example.test', false), 'an address by number is never sent on');
	pg_assert_same('', pg_address_move_answers_line('localhost:8000', 'shop.example.test', false), 'nor a local copy');
}

// A name typed wrong, or not yet pointed here, was saved without a word while
// the redirect sent every visitor to it.
function test_site_address_move_new_address_leads_nowhere()
{
	$none = function () { return false; };
	$some = function () { return true; };

	pg_assert_contains('visitors are already', pg_address_move_unknown_line('shop.example.test', true, $none), 'the redirect is named');
	pg_assert_contains('links in e-mails', pg_address_move_unknown_line('shop.example.test:8080', false, $none), 'and without it what uses the name');
	pg_assert_same('', pg_address_move_unknown_line('shop.example.test', true, $some), 'a known name is not');
	pg_assert_same('', pg_address_move_unknown_line('localhost:8000', true, $none), 'nor a local copy');
	pg_assert_same('', pg_address_move_unknown_line('192.0.2.7', true, $none), 'nor an address by number');
}

// The feed files kept the old address of every product until the daily job.
function test_site_address_move_feeds_and_queues_follow_at_once()
{
	$save = file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/general.save.php');

	foreach (array('pg_address_move_feeds_due()', 'pg_address_move_queued(', 'pg_address_move_unknown_line(', 'pg_address_move_answers_line(') as $call) {
		pg_assert_true(strpos($save, $call) > strpos($save, 'pg_address_move_moved('), $call);
	}
}

function test_site_address_move_captcha_keys_have_their_own_line()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/site_address_move.php');

	pg_assert_same(1, count(pg_address_move_lines('test.example.com', site_address_move_left(array('captcha' => 1)))), 'said');
	pg_assert_contains("(provider NOT LIKE 'captcha\\\\_%')", $source, 'and not counted as a service that calls the site');
}

// The places the lines count follow Find & Replace's: a blog post is a submitted form.
function test_site_address_move_counts_submitted_forms()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/site_address_move.php');

	pg_assert_true(strpos($source, "array('form_data', '1', array('data'), lang('Submitted Forms'), 'replace')") !== false, 'blog posts and collection records');

	foreach (array('calendar_events', 'custom_form_pages', 'order_preview_pages', 'express_order_pages', 'login_regions',
		'form_fields', 'form_list_view_pages', 'form_item_view_pages', 'offers', 'sms_campaigns', 'connect_apps', 'whatsapp_templates', 'config_text', 'feedback_surveys',
		'volunteer_programmes', 'application_programs', 'ws_saved_replies', 'ws_mail_boxes', 'ws_profiles', 'ws_flows') as $table) {
		pg_assert_true(strpos($source, "array('" . $table) !== false, $table . ' holds texts people write');
	}

	foreach (array('includes/settings/general.save.php', 'install/index.php') as $place) {
		pg_assert_true(strpos(file_get_contents(PG_FUNCTIONS_DIR . '/' . $place), 'pg_address_move_notes(') !== false, $place . ' moves the notes');
	}
}

function test_site_address_move_search_console_property()
{
	if (!function_exists('pg_address_move_property_covers')) {
		pg_assert_true(false, 'pg_address_move_property_covers() is there');
		return;
	}

	pg_assert_true(pg_address_move_property_covers('', 'www.shop.test'), 'no property linked');
	pg_assert_true(pg_address_move_property_covers('sc-domain:shop.test', 'www.shop.test'), 'a name under the domain');
	pg_assert_true(pg_address_move_property_covers('sc-domain:shop.test', 'shop.test:8080'), 'the domain itself');
	pg_assert_false(pg_address_move_property_covers('sc-domain:shop.test', 'myshop.test'), 'another domain with the same end');
	pg_assert_false(pg_address_move_property_covers('http://test.example.com/', 'www.shop.test'), 'the old address');
	pg_assert_true(pg_address_move_property_covers('https://www.shop.test/', 'www.shop.test'), 'the new address');
}

function test_site_address_move_finds_the_old_host()
{
	if (!function_exists('pg_address_move_where')) {
		pg_assert_true(false, 'pg_address_move_where() is there');
		return;
	}

	list($where, $values) = pg_address_move_where(array('a', 'b'), 'Test.example.com:8000');
	pg_assert_same(4, count($values), 'two values a column');
	pg_assert_same(4, substr_count($where, '?'), 'as many placeholders');

	$pattern = '~' . $values[1] . '~';
	foreach (array('http://test.example.com:8000/a', 'http:\\/\\/test.example.com:8000\\/a"', '//test.example.com:8000', 'http://test.example.com:8000.') as $found) {
		pg_assert_same(1, preg_match($pattern, $found), $found . ' is found');
	}
	foreach (array('http://test.example.com/a', 'http://test.example.com:80001/', 'x@test.example.com:8000') as $other) {
		pg_assert_same(0, preg_match($pattern, $other), $other . ' is not');
	}
}

function test_site_address_move_is_said()
{
	$save = file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/general.save.php');
	$install = file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_true(strpos($save, 'pg_address_move_lines(') !== false, 'Site Settings > General says what is left');
	pg_assert_true(strpos($install, 'pg_address_move_lines(') !== false, 'and so does the end of a restore');
}

function test_settings_window_prints_each_message_on_its_own_line()
{
	$js = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');

	pg_assert_true(strpos($js, "return (list && list.length) ? list.join('\\n') : '';") !== false, 'the messages stay apart');
	pg_assert_true(strpos($js, "String(text).split('\\n').forEach(function (line, index) {") !== false, 'and each gets a line');
	pg_assert_same(0, substr_count($js, "response.errors.join(' '), true, words("), 'errors too');
}
