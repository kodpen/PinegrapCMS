<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for grouped controls that a screen reader must hear with their
 * heading: the e-document provider radios, the document currencies, the
 * overdue reminder channels, the country restriction exemptions, each target
 * language block and every SMS text in the Site Settings cards, and the
 * permission rows' Select buttons and Select All switches on the user screens,
 * Organize Contacts and the calendar event form.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/user_permissions.php');

function settings_group_names_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_settings_group_names_headings_name_their_groups()
{
	$groups = array(
		'includes/settings/accounting.php' => array(
			'erp_edoc_provider_title' => 'e-Document Provider',
			'erp_fx_currencies_title' => 'Currencies allowed on documents',
		),
		'includes/settings/firewall.php' => array(
			'waf_country_exempt_title' => 'Always let in',
		),
		'includes/settings/languages.php' => array(
			'translation_targets_title' => 'Target languages',
		),
	);

	foreach ($groups as $file => $headings) {
		$src = settings_group_names_source($file);

		foreach ($headings as $id => $heading) {
			pg_assert_true((bool) preg_match('/<div class="col-12(?: pb-0)?" role="group" aria-labelledby="' . $id . '">/', $src), $file . ': the "' . $heading . '" cell is a group');
			pg_assert_true((bool) preg_match('/<(?:div class="form-label"|h6 class="fg-secondary mb-0"|h[3-6] class="pg-group-label[^"]*") id="' . $id . '">\'\s*\.\s*lang\(\'' . preg_quote($heading, '/') . '\'\)/', $src), $file . ': "' . $heading . '" is the heading that names it');
		}
	}

	pg_assert_false(strpos(settings_group_names_source('includes/settings/firewall.php'), '<label class="form-label">\' . lang(\'Always let in\')') !== false, 'Always let in is no longer a label that names nothing');
	pg_assert_false(strpos(settings_group_names_source('includes/settings/languages.php'), '<label class="form-label">\' . lang(\'Target languages\')') !== false, 'Target languages is no longer a label that names nothing');
}

function test_settings_group_names_language_block_is_named_by_its_language()
{
	$src = settings_group_names_source('includes/settings/languages.php');

	// A target language is a list row; its fields sit in its drawer, which
	// pg_settings_drawer() names by its title, the language's name.
	pg_assert_contains('<div class="pg-card-inner-row pg-set-lang-row" data-pg-lang-row="\' . h($translation_code) . \'">', $src, 'each language is a list row');
	pg_assert_contains('$translation_drawer = \'pgset-lang-\' . $translation_code;', $src, 'each language has its drawer');
	pg_assert_contains('h($translation_label),', $src, 'the drawer is titled by the language name');
}

function test_settings_group_names_sms_text_is_named_by_its_event()
{
	$src = settings_group_names_source('includes/fn/sms_messages.php');

	pg_assert_contains('<label class="pg-text-2" for="\' . h($name) . \'on" id="\' . h($name) . \'label">', $src, 'the event switch label has an id');
	pg_assert_contains('id="\' . h($name) . \'text" aria-labelledby="\' . h($name) . \'label"', $src, 'the message box is named by its event');
}

function test_settings_group_names_permission_select_names_its_row()
{
	$html = pg_user_permission_row(array(
		'id' => 'content',
		'gate_field' => '',
		'gate_value' => '',
		'gate_on' => true,
		'counters' => array(),
		'panel' => '<p>list</p>',
		'title' => 'Content',
		'description' => 'Pages',
		'color' => 'red',
		'icon' => 'bi-file',
	));

	pg_assert_contains('id="pgperm_open_content" aria-labelledby="pgperm_open_content pgperm_row_title_content"', $html, 'the Select button reads its own word and the row title');
	pg_assert_contains('<b id="pgperm_row_title_content">Content</b>', $html, 'the row title has an id');
}

function test_settings_group_names_select_all_names_its_list()
{
	$html = pg_user_permission_list('menus', 'Menus', '', 'multiselect-checkbox-checker-3');

	pg_assert_contains('<div class="pg-perm-block-title" id="multiselect-checkbox-checker-3_title">Menus</div>', $html, 'the block title has an id');
	pg_assert_contains('id="multiselect-checkbox-checker-3" class="multiselect-checkbox-checker" type="checkbox" aria-labelledby="multiselect-checkbox-checker-3_label multiselect-checkbox-checker-3_title"', $html, 'Select All reads its list');
	pg_assert_contains('<label for="multiselect-checkbox-checker-3" class="" id="multiselect-checkbox-checker-3_label">', $html, 'the Select All label has an id');

	$bare = pg_user_permission_list('menus', '', '', 'checker-x');
	pg_assert_false(strpos($bare, 'aria-labelledby') !== false, 'a list with no heading keeps its plain label');
}

function test_settings_group_names_organize_contacts_select_all_names_its_list()
{
	// The Organize Selected dialog of the contacts list builds both lists
	// from one template.
	$source = settings_group_names_source('view_contacts.php');

	foreach (array('0' => 'Add to Contact Groups', '1' => 'Remove from Contact Groups') as $n => $heading) {
		pg_assert_contains("array('" . $n . "', lang('" . $heading . "')", $source, $heading . ' list is built');
	}

	pg_assert_contains('id="\' . $checker . \'_title">\' . $organize_list[1] . \'</div>', $source, 'the heading has an id');
	pg_assert_contains('<input id="\' . $checker . \'" class="multiselect-checkbox-checker" type="checkbox" aria-labelledby="\' . $checker . \'_label \' . $checker . \'_title">', $source, 'Select All reads its list');
	pg_assert_contains('<label for="\' . $checker . \'" class="" id="\' . $checker . \'_label">', $source, 'the Select All label has an id');
}
