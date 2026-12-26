<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The lists and edit screens of the site's own records (users, contact
 * groups, campaigns, submitted forms, comments, short links, menu items,
 * common regions) show what an assistant has just changed, and a save of a
 * form opened before leaves alone what nobody typed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!class_exists('liveform', false)) {
	require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/audiences.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/minimum_order.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_content.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_campaigns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/short_link_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/contact_group_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/common_region_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_form.php');
require_once(__DIR__ . '/open_screen_follows_test.php');

function test_open_site_field_nobody_changed_takes_what_is_stored()
{
	$kinds = array('name' => 'text', 'on' => 'number', 'from' => 'text', 'to' => 'text');
	$drawn = array('name' => 'A', 'on' => '1', 'from' => 'x', 'to' => 'y');
	$now = array('name' => 'B', 'on' => '0', 'from' => 'x2', 'to' => 'y2');
	$post = array('name' => 'A', 'on' => '1', 'from' => 'x', 'to' => 'typed', 'opened_values' => pg_form_opened_text($drawn, $kinds));
	$kept = pg_form_opened_keep($post, $now, $kinds, array(array('from', 'to')));

	pg_assert_same(array('B', '0', 'x', 'typed'), array($kept['name'], $kept['on'], $kept['from'], $kept['to']), 'fields that belong together stay as posted together');
	pg_assert_same(array('name', 'on'), pg_form_opened_untouched($kept['opened_values'], $kept, $kinds, array(array('from', 'to'))), 'the opened values follow, for a form drawn again');

	$list = pg_form_opened_keep(array('name' => array('x')) + $post, $now, $kinds);
	pg_assert_same(array(array('x'), '0'), array($list['name'], $list['on']), 'a field posted as a list is a change, and says nothing on the way');

	unset($post['on']);
	pg_assert_same(false, isset(pg_form_opened_keep($post, $now, $kinds)['on']), 'a switch turned off is a change');

	unset($post['opened_values']);
	pg_assert_same($post, pg_form_opened_keep($post, $now, $kinds), 'a form without the field is written as posted');
}

function test_open_site_short_link_left_open()
{
	$session = isset($_SESSION) ? $_SESSION : null;
	$_SESSION = array();
	$drawn = array('name' => 'go', 'destination_type' => 'url', 'page_id' => '0', 'product_group_id' => '0', 'product_id' => '0', 'url' => 'https://example.com/a', 'file_id' => '0', 'tracking_code' => '', 'page_type' => null, 'redirect_code' => '301');
	$save = function ($typed, $now) use ($drawn) {
		static $index = 0;
		$form = new liveform('open_site_short_link', ++$index);

		foreach ($typed + array('name' => 'go', 'destination_type' => 'url', 'url' => 'https://example.com/a', 'redirect_code' => '301') as $field => $value) {
			$form->assign_field_value($field, $value);
		}

		$form->assign_field_value('opened_values', pg_form_opened_text(pg_short_link_form_opened_row($drawn), pg_short_link_form_opened_kinds()));
		pg_short_link_form_keep($form, $now + $drawn);

		return array($form->get_field_value('name'), $form->get_field_value('destination_type'), $form->get_field_value('url'), (string) $form->get_field_value('page_id'), (string) $form->get_field_value('redirect_code'));
	};

	pg_assert_same(array('went', 'page', '', '7', '302'), $save(array('name' => 'went'), array('destination_type' => 'page', 'page_id' => '7', 'url' => '', 'redirect_code' => '302')), 'where it leads was changed meanwhile: a new name does not put the old address back');
	pg_assert_same(array('gone', 'url', 'https://example.com/typed', '', '301'), $save(array('url' => 'https://example.com/typed'), array('name' => 'gone', 'destination_type' => 'page', 'page_id' => '7')), 'the destination typed here is written whole');
	$_SESSION = $session;

	pg_assert_same(false, array_key_exists('redirect_code', pg_short_link_form_opened_row(array('name' => 'go'))), 'no answer code before the upgrade');
}

function test_open_site_contact_group_left_open()
{
	$rules = json_encode(pg_audience_rules_clean(''));
	$stored = array('name' => 'News', 'email_subscription' => '1', 'email_subscription_type' => 'open', 'description' => '', 'kind' => 'static', 'rules' => '', 'minimum_order' => '250.00');
	$opened = pg_form_opened_text(pg_contact_group_form_compared($stored), pg_contact_group_form_opened_kinds());
	$post = array('name' => 'Typed', 'email_subscription' => '1', 'email_subscription_type' => 'open', 'description' => '', 'rules' => $rules, 'minimum_order' => '250.00', 'opened_values' => $opened);
	$now = array('email_subscription' => '0', 'email_subscription_type' => 'closed', 'kind' => 'dynamic', 'minimum_order' => '400.00') + $stored;
	$kept = pg_contact_group_form_keep($post, $now);

	pg_assert_same(array('Typed', '0', 'closed', 'dynamic'), array($kept['name'], $kept['email_subscription'], $kept['email_subscription_type'], $kept['kind']));
	pg_assert_same(40000, pg_minimum_order_posted($kept['minimum_order']), 'the minimum order raised meanwhile stays');
	pg_assert_same('99.50', pg_contact_group_form_keep(array('minimum_order' => '99.50') + $post, $now)['minimum_order'], 'one typed here is written');
	pg_assert_same('-5', pg_contact_group_form_keep(array('minimum_order' => '-5') + $post, $now)['minimum_order'], 'one the setting cannot hold is not covered up, the save refuses it');
	pg_assert_same('', pg_contact_group_form_keep(array('minimum_order' => '') + $post, $now)['minimum_order'], 'an emptied box is a change');

	unset($stored['minimum_order'], $now['minimum_order'], $post['minimum_order']);
	$post['opened_values'] = pg_form_opened_text(pg_contact_group_form_compared($stored), pg_contact_group_form_opened_kinds());
	pg_assert_same(false, isset(pg_contact_group_form_keep($post, $now)['minimum_order']), 'nothing of a field this user does not see');
}

function test_open_site_campaign_left_open()
{
	$campaign = array('type' => 'manual', 'format' => 'plain_text', 'page_id' => '0', 'subject' => 'Spring', 'body' => "Hello\nall", 'from_name' => 'Shop', 'from_email_address' => 'a@example.com', 'reply_email_address' => '', 'bcc_email_address' => '', 'purpose' => 'commercial', 'start_time' => '1000-01-01 00:00:00');
	$kinds = pg_email_campaign_form_opened_kinds();
	$post = array('subject' => 'Spring', 'body' => "Hello\r\nall", 'from_name' => 'Typed', 'from_email_address' => 'a@example.com', 'reply_email_address' => '', 'purpose' => 'commercial', 'start_time' => '',
		'opened_values' => pg_form_opened_text(pg_email_campaign_form_drawn($campaign, true), $kinds));
	$now = array('subject' => 'Summer', 'body' => 'Hello you', 'purpose' => 'transactional', 'start_time' => '2027-05-01 10:00:00', 'reply_email_address' => 'r@example.com') + $campaign;
	$kept = pg_email_campaign_form_keep($post, pg_email_campaign_form_drawn($now, true));

	pg_assert_same(array('Summer', 'Hello you', 'Typed', 'r@example.com', 'transactional'), array($kept['subject'], $kept['body'], $kept['from_name'], $kept['reply_email_address'], $kept['purpose']));
	pg_assert_same('2027-05-01 10:00', substr(pg_email_campaign_start_time($kept['start_time'])['value'], 0, 16), 'the send time as the box writes it, so the save reads it');
	pg_assert_same('no date', pg_email_campaign_form_keep(array('start_time' => 'no date') + $post, pg_email_campaign_form_drawn($now, true))['start_time'], 'a text that is no time is still refused');
	pg_assert_same("Hello\r\nall", pg_email_campaign_form_keep($post, pg_email_campaign_form_drawn($campaign, true))['body'], 'nothing changed: as posted');

	$html = pg_email_campaign_form_drawn(array('format' => 'html', 'body' => '<p>a</p><div class="software_email_footer">x</div>', 'type' => 'automatic') + $campaign, false);
	pg_assert_same('<p>a</p>', $html['html_body'], 'the pasted HTML as the box shows it');
	pg_assert_same(array(true, false, false), array(isset($html['bcc_email_address']), isset($html['start_time']), isset($html['body'])), 'only the fields the form draws');
}

function test_open_site_common_region_left_open()
{
	$opened = pg_form_opened_text(array('name' => 'side', 'content' => '<p>a</p>'), pg_common_region_form_opened_kinds());

	pg_assert_same(array('content'), pg_common_region_form_untouched(array('name' => 'typed', 'content' => '<p>a</p>', 'opened_values' => $opened)));
	pg_assert_same(array('name', 'content'), pg_common_region_form_untouched(array('name' => 'side', 'content' => "<p>a</p>\n\n<p>&nbsp;</p>", 'content_untouched' => '1', 'opened_values' => $opened)), 'a text only the editor wrote its own way');
	pg_assert_same(array('name'), pg_common_region_form_untouched(array('name' => 'side', 'content' => '<p>b</p>', 'content_untouched' => '', 'opened_values' => $opened)));
	pg_assert_same(array(), pg_common_region_form_untouched(array('name' => 'side', 'content' => '<p>b</p>', 'content_untouched' => '1')), 'a form without the field is written as posted');

	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/edit_common_region.php');
	pg_assert_contains("(\$component_id || \$typed) ? '' : pg_common_region_form_untouched_field()", $screen, 'the mark never stands with what a refused save posted');
	pg_assert_contains("in_array('content', \$untouched, true)", $screen);
}

// The save must keep before it checks and writes.
function test_open_site_saves_keep_first()
{
	foreach (array(
		'edit_short_link' => array('pg_short_link_form_keep($liveform, $short_link);', 'pg_short_link_form_validate_name('),
		'edit_contact_group' => array('$_POST = pg_contact_group_form_keep(', '$posted_rules = '),
		'edit_email_campaign' => array('$_POST = pg_email_campaign_form_keep(', '$field_errors = pg_email_campaign_field_errors('),
		'edit_common_region' => array('$untouched = pg_common_region_form_untouched(', '$name_error = pg_region_name_refusal('),
	) as $file => $order) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file . '.php');
		$at = strpos($source, $order[0]);
		pg_assert_true(($at !== false) && ($at < strpos($source, $order[1])), $file);
	}

	pg_assert_contains('$rights_was !== pg_user_form_stored_rights_digest(', file_get_contents(PG_FUNCTIONS_DIR . '/edit_user.php'), 'a role or a right changed meanwhile refuses the save');
}

function test_open_site_screens_joined()
{
	foreach (array(
		'includes/fn/user_list' => 'user_account', 'includes/fn/submitted_form_list' => 'form', 'includes/fn/comment_list' => 'comment', 'includes/fn/short_link_list' => 'short_link',
		'includes/fn/messages_campaigns' => 'campaign*2', 'view_contact_groups' => 'contact_group',
		'includes/fn/duplicate_product_list' => 'product', 'includes/fn/contact_order_list' => 'order', 'includes/fn/content_review_list' => 'page*2 form*2+1',
	) as $file => $records) {
		pg_assert_contains("'records' => '" . $records . "'", file_get_contents(PG_FUNCTIONS_DIR . '/' . $file . '.php'), $file);
	}

	pg_assert_contains("'common' => 'common_region'", file_get_contents(PG_FUNCTIONS_DIR . '/view_regions.php'));
	pg_assert_contains("'menu_item:'", file_get_contents(PG_FUNCTIONS_DIR . '/view_menu_items.php'));
	pg_assert_same(array(14, 15), array(pg_messages_campaign_row_id('email', 7), pg_messages_campaign_row_id('sms', 7)), 'the row ids "campaign*2" speaks of');

	foreach (array('edit_user' => 'user_account', 'edit_contact_group' => 'contact_group', 'edit_email_campaign' => 'campaign', 'edit_submitted_form' => 'form',
		'edit_comment' => 'comment', 'edit_short_link' => 'short_link', 'edit_menu_item' => 'menu_item', 'edit_common_region' => 'common_region') as $file => $kind) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file . '.php');
		$form = strpos($source, "pg_record_form_attributes('" . $kind . "', \$id");
		$loaded = strpos($source, "/includes/fn/assistant_panel.php');");

		pg_assert_true(($form !== false) && ($loaded !== false) && ($loaded < $form), $file . ' joins, its function loaded before');
	}
}

// The refresh reads the screen's own address: who may not open it is
// answered by its gate, which stands before the first word of the record.
function test_open_site_refresh_passes_the_screens_gate()
{
	foreach (array(
		'edit_user' => "validate_area_access(\$user, 'manager')", 'edit_contact_group' => 'validate_contact_group_access($user, $id) == false', 'edit_email_campaign' => "\$created_user_id != \$user['id']",
		'edit_submitted_form' => "output_error(lang('Access denied.')", 'edit_comment' => 'check_edit_access($folder_id) == false', 'edit_short_link' => "validate_area_access(\$user, 'manager')",
		'edit_menu_item' => "get_items_user_can_edit('menus'", 'edit_common_region' => "validate_area_access(\$user, 'designer')",
	) as $file => $gate) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file . '.php');
		$at = strpos($source, $gate);
		pg_assert_true(($at !== false) && ($at < strpos($source, 'pg_page_shell(')), $file);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_list.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/short_link_list.php');
	$member = array('id' => 5, 'role' => 3);
	pg_assert_same(array(null, null), array(pg_user_list_source($member, array()), pg_short_link_list_source($member, array())), 'a list this person may not open has no rows for the refresh either');
}

function test_open_site_records_are_found_by_what_an_element_shows()
{
	$got = open_screen_follows_form(<<<'JS'
		var mine = window.pgRecordFollow.mine, told = [{kind: 'page', id: 7, gone: false}, {kind: 'form', id: 7, gone: true}, {kind: 'order', id: 7, gone: false}];
		console.log(JSON.stringify([mine('page*2 form*2+1', told), mine('campaign*2', told), mine('order', told), mine('menu_item:4 order:7', told), mine('page', told).ids]));
JS
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(array('ids' => array('14', '15'), 'gone' => array('15')), $got[0], 'a page and a record of the same number are two rows');
	pg_assert_same(null, $got[1]);
	pg_assert_same(array('ids' => array('7'), 'gone' => array()), $got[2]);
	pg_assert_same(array('ids' => array('7'), 'gone' => array()), $got[3], 'one of several named records');
	pg_assert_same(array('7'), $got[4]);
}

function test_open_site_empty_save_bar_goes()
{
	$got = open_screen_follows_form(<<<'JS'
		var left = null, went = [];
		var bar = {querySelector: function () { return left; }, classList: {add: function (name) { went.push(name); }}};
		live.elements.push(new Field('submit_save', 'Save', {type: 'submit', classList: {add: function () {}}, closest: function (what) { return what === 'nav.buttons' ? bar : null; }}));
		left = {}; await tell([{kind: 'product', id: 12, gone: true}]);
		var kept = went.length;
		left = null; await tell([{kind: 'product', id: 12, gone: true}]);
		console.log(JSON.stringify([kept, went]));
JS
	);

	if ($got !== null) {
		pg_assert_same(array(0, array('d-none')), $got, 'after a deletion the bar goes, unless a link or a button is left in it');
	}
}

function test_open_site_form_with_times_and_marks_of_its_own()
{
	$got = open_screen_follows_form(<<<'JS'
		[live, fresh].forEach(function (form, i) {
			form.elements.push(new Field('8_opened', i ? 'new' : 'old', {type: 'hidden'}));
			form.elements.push(new Field('in_an_hour', i ? '10:01' : '10:00', {hasAttribute: function (name) { return name === 'data-pg-records-time'; }}));
		});
		window.pgRecordFollow.forms[0].was = new (window.pgRecordFollow.forms[0].constructor)(live).was;
		live.elements.slice(-2).forEach(function (el) { el.value = el.defaultValue = (el.name === '8_opened') ? 'old' : '10:00'; });
		window.pgFormKeeper.saved(live);
		await tell([{kind: 'product', id: 12}]);
		console.log(JSON.stringify(out()));
JS
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(array(), $got['lines'], 'the mark of an opened answer follows with the answer');
	pg_assert_same(array('new', '10:00'), array_slice($got['values'], -2));
	pg_assert_same(array('price'), $got['put'], 'a time told from now is no change of the record');
}
