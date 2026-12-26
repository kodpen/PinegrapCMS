<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source pins for the contact screens: Organize Contacts reads the ticked
 * group boxes whatever their count, the Description note is not capped,
 * order totals are formatted money, a contact group that holds contacts
 * offers no submitting Delete, and the controls carry translated names.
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

function contact_screens_source($path)
{
	return (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/' . $path);
}

function test_contact_screens_organize_reads_checked_boxes()
{
	// The Organize Selected dialog of the contacts list.
	$source = contact_screens_source('view_contacts.php');

	// With one group the form's named member is the checkbox itself and has
	// no length, so a loop over .length drops the selection.
	pg_assert_true(strpos($source, 'add_to_contact_groups.length') === false, 'organize: no loop over the add boxes by .length');
	pg_assert_true(strpos($source, 'remove_from_contact_groups.length') === false, 'organize: no loop over the remove boxes by .length');
	pg_assert_true(strpos($source, 'dialog.querySelectorAll(\\\'input[name="\\\' + name + \\\'"]:checked\\\')') !== false, 'organize: ticked boxes read by selector');
	pg_assert_true(strpos($source, 'ticked(\\\'add_to_contact_groups\\\')') !== false, 'organize: ticked add boxes read');
	pg_assert_true(strpos($source, 'ticked(\\\'remove_from_contact_groups\\\')') !== false, 'organize: ticked remove boxes read');
}

function test_contact_screens_description_not_capped()
{
	$source = contact_screens_source('includes/forms/contact_form.php');
	pg_assert_true((bool) preg_match('/<textarea[^>]*name="description"[^>]*>/', $source, $match), 'contact form: description textarea found');
	pg_assert_true(strpos($match[0], 'maxlength') === false, 'contact form: description has no maxlength');
}

function test_contact_screens_order_totals_formatted()
{
	$source = contact_screens_source('includes/fn/contact_order_list.php');
	pg_assert_true(strpos($source, '%01.2lf') === false, 'orders for contact: no bare sprintf total');
	pg_assert_true(strpos($source, "pg_order_list_amount_html(\$status, \$row['total'], null, \$row)") !== false, 'orders for contact: total in the order\'s currency, site separators');
}

function test_contact_screens_group_delete_blocked_without_submit()
{
	$source = contact_screens_source('edit_contact_group.php');
	pg_assert_true(strpos($source, 'onclick="alert(') === false, 'contact group: no alert() on Delete');
	pg_assert_same(1, substr_count($source, 'name="submit_delete"'), 'contact group: only the allowed Delete submits');
}

function test_contact_screens_edit_contact_names()
{
	$source = contact_screens_source('edit_contact.php');

	pg_assert_true(strpos($source, '<label for="parasut_contact_id"') !== false, 'edit contact: Parasut label points at its field');
	pg_assert_true((bool) preg_match('/<input[^>]*name="parasut_contact_id" id="parasut_contact_id"/', $source), 'edit contact: Parasut field has its id');
	pg_assert_true((bool) preg_match('/<a [^>]*href="mailto:[^>]*aria-label="\' \. h\(lang\(\'Send Email\'\)\) \. \'"/', $source), 'edit contact: mailto link named Send Email');
	pg_assert_true((bool) preg_match('/<span class="bi bi-envelope" aria-hidden="true"><\/span>/', $source), 'edit contact: mailto icon hidden');

	// The photo is the picture card's tile (includes/forms/contact_form.php).
	pg_assert_false((bool) preg_match('/<button[^>]*opacity-0[^>]*>/', $source), 'edit contact: no hidden spacer button');

	$form = contact_screens_source('includes/forms/contact_form.php');
	pg_assert_true((bool) preg_match_all('/<img [^>]*>/', $form, $images), 'contact photo: picture found');
	foreach ($images[0] as $tag) {
		pg_assert_true(strpos($tag, ' alt="') !== false, 'contact photo: picture has alt: ' . $tag);
	}
}

function test_contact_screens_radio_groups_named()
{
	$group_form = contact_screens_source('includes/forms/contact_group_form.php');
	pg_assert_true(strpos($group_form, 'role="radiogroup" aria-labelledby="email_subscription_type_label"') !== false, 'contact group: subscription type radio group named');
	pg_assert_true(strpos($group_form, 'id="email_subscription_type_label"') !== false, 'contact group: subscription type label id');

	$import = contact_screens_source('import_contacts.php');
	pg_assert_true(strpos($import, 'for=""') === false, 'import: no empty label for');
	pg_assert_true(strpos($import, 'role="radiogroup" aria-labelledby="import_mode_label"') !== false, 'import: mode radio group named');
	pg_assert_true(strpos($import, 'id="import_mode_label"') !== false, 'import: mode label id');
}

function test_contact_screens_subscription_mark_readable()
{
	$source = contact_screens_source('view_contact_groups.php');
	pg_assert_contains("'subscription' => pg_list_table_check_cell(!empty(\$contact_group['email_subscription']))", $source, 'contact groups: subscription mark reads Yes');
}

function test_contact_screens_landmarks_translated()
{
	$paths = array(
		'edit_contact.php',
		'view_contact_groups.php',
		'view_orders_for_contact.php',
		'add_contact.php',
		'add_contact_group.php',
		'edit_contact_group.php',
		'import_contacts.php',
		'organize_contacts.php',
	);
	foreach ($paths as $path) {
		$source = contact_screens_source($path);
		pg_assert_true(strpos($source, 'aria-label="Button Bar"') === false, $path . ': Button Bar translated');
		pg_assert_true(strpos($source, 'aria-label="data edit buttons') === false, $path . ': data edit buttons translated');
	}
}

// The Material Icons ligature beside a label is hidden from screen readers,
// so Save is not read as "save Kaydet"; a plain span carries no href.
function test_contact_screens_icon_ligatures_hidden()
{
	foreach (array('edit_contact.php', 'edit_contact_group.php', 'includes/forms/contact_form.php') as $file) {
		$source = contact_screens_source($file);

		preg_match_all('/<span class="material-icons[^"]*"[^>]*>/', $source, $spans);
		// The contact form draws none any more: its photo card is look A.
		pg_assert_true(($file === 'includes/forms/contact_form.php') || count($spans[0]) > 0, $file . ': ligatures found');
		foreach ($spans[0] as $tag) {
			pg_assert_true(strpos($tag, 'aria-hidden="true"') !== false, $file . ': ligature hidden: ' . $tag);
		}

		pg_assert_false((bool) preg_match('/<span [^>]*href=/', $source), $file . ': no href on a span');
	}
}

// The group list names the By hand / By rule column Membership and puts
// Members over the member count, as the cells come.
function test_contact_screens_group_list_headings_match_cells()
{
	$source = contact_screens_source('view_contact_groups.php');

	// The driver puts every row's cells in the columns' order by key, so the
	// heading over the count is Members and the badge's is Membership.
	pg_assert_true((bool) preg_match("/'kind' => array\\('heading' => lang\\('Membership'\\)[^\\n]*\\n\\s*'members' => array\\('heading' => lang\\('Members'\\)/", $source), 'headings: Membership, then Members');
	pg_assert_contains("'kind' => pg_list_cell(\$output_kind)", $source, 'Membership column holds the kind badge');
	pg_assert_contains("'members' => pg_list_cell_export(pg_list_cell(pg_format_number(\$members, 0)", $source, 'Members column holds the count');
	pg_assert_false(strpos($source, "lang('Contacts')") !== false, 'no Contacts heading over the count');
}

// A save opened without a send to (the hidden field posts it empty) ends on
// the contacts list and announces itself there.
function test_contact_screens_edit_contact_saved_notice_without_send_to()
{
	$source = contact_screens_source('edit_contact.php');

	pg_assert_contains("\$send_to = (isset(\$_REQUEST['send_to']) && is_string(\$_REQUEST['send_to'])) ? \$_REQUEST['send_to'] : '';", $source, 'send to read as a string');
	pg_assert_contains("if ((\$send_to === '') || (mb_strpos(\$send_to, 'view_contacts.php') !== false)) {", $source, 'empty send to counts as the list');
	pg_assert_false(strpos($source, "(isset(\$_REQUEST['send_to']) == FALSE) ||") !== false, 'the empty field no longer hides the notice');
}

// Return in an Edit Contact field presses the form's first submit button.
// With the address suppressed, the subscriber card prints Allow again
// (pg_mail_bounce_contact_badge()) before the save bar, so Return lifted the
// block and dropped the edits. The form opens with a hidden nameless submit
// instead, which reaches the save branch.
function test_contact_screens_edit_contact_return_key_saves()
{
	$source = contact_screens_source('edit_contact.php');
	$start = strpos($source, '<form name="form" action="edit_contact.php"');
	pg_assert_true($start !== false, 'edit contact: main form found');
	$cards = strpos($source, 'pg_contact_form_layout(', $start);
	pg_assert_true($cards !== false, 'edit contact: the cards follow the form opening');
	$opening = substr($source, $start, $cards - $start);

	pg_assert_true((bool) preg_match('/<button\b[^>]*type="submit"[^>]*>/', $opening, $match), 'edit contact: a submit button opens the form');
	pg_assert_false(strpos($match[0], 'name=') !== false, 'edit contact: the first submit button has no name');
	pg_assert_contains('visually-hidden', $match[0], 'edit contact: the first submit button is hidden');
	pg_assert_contains('tabindex="-1"', $match[0], 'edit contact: the first submit button is out of the tab order');
	pg_assert_contains('aria-hidden="true"', $match[0], 'edit contact: the first submit button is hidden from screen readers');
	pg_assert_contains('pg_mail_bounce_contact_badge(', substr($source, $cards), 'edit contact: Allow again stays in the subscriber card');

	// The save branch is the final else: it needs no button name.
	pg_assert_false(strpos($source, "\$_POST['submit_save']") !== false, 'edit contact: the save branch reads no button name');

	$badge = contact_screens_source('includes/fn/mail_bounce_report.php');
	pg_assert_contains('<button type="submit" name="submit_allow_again"', $badge, 'the badge carries the named Allow again submit');
}

// The picture address of an Unsplash pick (contacts.image) is posted back in
// a hidden image_url field. It was printed with the SQL escape e(), which
// leaves a quote standing in HTML (it only adds a backslash), so a stored
// address with a quote broke out of the value and its markup ran on Edit
// Contact; a quote or backslash also came back doubled on the next save.
function test_contact_screens_edit_contact_image_url_html_escaped()
{
	$source = contact_screens_source('includes/forms/contact_form.php');

	pg_assert_true((bool) preg_match('/<input type="hidden" name="image_url" value="(.*?)" ?\/?>/', $source, $match), 'contact photo: image_url field found');
	pg_assert_same("' . h(\$photo['image']) . '", $match[1], 'contact photo: image_url value escaped for HTML');
	pg_assert_false(strpos($source . contact_screens_source('edit_contact.php'), "e(\$row['image'])") !== false, 'edit contact: no SQL escape on the picture address');
}
