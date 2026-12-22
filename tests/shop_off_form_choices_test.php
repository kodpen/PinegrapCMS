<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the choices of a panel form that need the shop while E-commerce
 * is switched off (pg_shop_choices(), pg_shop_choice_refused(),
 * includes/fn/shop_switch.php): a new record is not offered them and the save
 * refuses them; a record that already has one keeps it, marked. Asked by the
 * short link screens and list, the file manager's link window, the external
 * API, the auto dialog screens, the campaign profile screens and a page's
 * experiments. The state of the
 * shop is handed in: another test of the run may have defined ECOMMERCE.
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
require_once(PG_FUNCTIONS_DIR . '/includes/explorer/short_links.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/short_link_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/short_link_list_edit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/auto_dialog_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/experiments_sheet.php');

function shop_off_form_choices_form($values)
{
	return new class($values) {
		public $values;
		public $errors = array();

		public function __construct($values)
		{
			$this->values = $values;
		}

		public function get_field_value($field)
		{
			return $this->values[$field] ?? '';
		}

		public function check_field_error($field)
		{
			return isset($this->errors[$field]);
		}

		public function check_form_errors()
		{
			return count($this->errors) > 0;
		}

		public function mark_error($field, $message = '')
		{
			$this->errors[$field] = $message;
		}

		public function validate_required_field($field, $message = '')
		{
			if (trim((string) $this->get_field_value($field)) === '') {
				$this->mark_error($field, $message);
			}
		}
	};
}

function test_shop_choices_are_left_out_or_kept_marked()
{
	$options = array('Page' => 'page', 'Product' => 'product', 'Group' => 'group');
	$shop = array('product', 'group');

	pg_assert_same($options, pg_shop_choices($options, $shop, '', true), 'the shop is on: every choice');
	pg_assert_same(array('Page' => 'page'), pg_shop_choices($options, $shop, '', false), 'a new record');
	pg_assert_same(array('Page' => 'page'), pg_shop_choices($options, $shop, 'page', false), 'a record with another choice');
	pg_assert_same(array('page', 'product'), array_values(pg_shop_choices($options, $shop, 'product', false)), 'the stored one stays in its place');
	pg_assert_same('Product (' . lang('shop off') . ')', array_search('product', pg_shop_choices($options, $shop, 'product', false), true), 'marked');
}

function test_shop_choice_refused_unless_stored()
{
	$shop = array('product', 'group');

	pg_assert_false(pg_shop_choice_refused('product', $shop, '', true), 'the shop is on');
	pg_assert_true(pg_shop_choice_refused('product', $shop, '', false), 'a new record');
	pg_assert_true(pg_shop_choice_refused('product', $shop, 'group', false), 'another shop choice than the stored one');
	pg_assert_false(pg_shop_choice_refused('product', $shop, 'product', false), 'the stored one');
	pg_assert_false(pg_shop_choice_refused('page', $shop, '', false), 'a choice without the shop');
	pg_assert_false(pg_shop_choice_refused(array('product'), $shop, '', false), 'a list is left to the form\'s own check');
}

function test_short_link_form_with_the_shop_off()
{
	$offered = function ($stored, $on) {
		return array_values(pg_short_link_form_destination_options($stored, $on));
	};

	pg_assert_same(array('', 'page', 'product_group', 'product', 'url', 'file'), $offered('', true), 'the shop is on');
	pg_assert_same(array('', 'page', 'url', 'file'), $offered('', false), 'Create Short Link');
	pg_assert_same(array('', 'page', 'product', 'url', 'file'), $offered('product', false), 'Edit Short Link of a product link');

	foreach (array('product', 'product_group') as $type) {
		$form = shop_off_form_choices_form(array('destination_type' => $type));
		pg_short_link_form_validate_destination($form, null, false);
		pg_assert_same(lang('E-commerce is not enabled on this site.'), $form->errors['destination_type'] ?? '', $type . ' sent for a new link');
	}

	$form = shop_off_form_choices_form(array('destination_type' => 'product'));
	pg_short_link_form_validate_destination($form, array('destination_type' => 'product', 'page_id' => '1', 'product_group_id' => '0', 'product_id' => '3', 'file_id' => '0'), false);
	pg_assert_false(isset($form->errors['destination_type']), 'the stored type is kept');
	pg_assert_true(isset($form->errors['product_id']), 'its product is still asked for');

	pg_assert_contains("'destination_type' => \$short_link['destination_type']", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_short_link.php'), 'the edit screen passes the stored type');
}

function test_short_link_request_with_the_shop_off()
{
	foreach (array('product', 'product_group') as $type) {
		$read = pg_short_link_read_request(array('destination_type' => $type), null, null, false);
		pg_assert_same(array('destination_type', lang('E-commerce is not enabled on this site.')), array($read['error'], $read['message']), $type . ' for a new link');

		$read = pg_short_link_read_request(array('destination_type' => $type), null, array('destination_type' => $type), false);
		pg_assert_true($read['error'] !== 'destination_type', $type . ' kept on its own link');
	}
}

function test_short_link_list_with_the_shop_off()
{
	$types = function ($on) {
		return array_keys(pg_short_link_quick_edit_columns(array(), true, 191, 2048, $on)['destination_type']['options']);
	};

	pg_assert_same(array('page', 'product_group', 'product', 'url', 'file'), $types(true), 'the shop is on');
	pg_assert_same(array('page', 'url', 'file'), $types(false), 'the shop is off');
	pg_assert_contains('pg_short_link_url_max(), !pg_shop_off())', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_short_links.php'), 'the list asks the switch');
}

function test_auto_dialog_audience_with_the_shop_off()
{
	$offered = function ($stored, $on) {
		return array_values(pg_auto_dialog_form_offered_fields(pg_auto_dialog_form_open_fields(), $stored, $on)['audience'][1]);
	};

	pg_assert_same(array('all', 'cart'), $offered('', true), 'the shop is on');
	pg_assert_same(array('all'), $offered('', false), 'Create Auto Dialog');
	pg_assert_same(array('all'), $offered('all', false), 'a dialog for all visitors');
	pg_assert_same(array('all', 'cart'), $offered('cart', false), 'a dialog that has it keeps it');

	pg_assert_same(lang('E-commerce is not enabled on this site.'), pg_auto_dialog_form_audience_problem('cart', '', false), 'sent for a new dialog');
	pg_assert_same('', pg_auto_dialog_form_audience_problem('cart', 'cart', false), 'kept');
	pg_assert_same('', pg_auto_dialog_form_audience_problem('cart', '', true), 'the shop is on');
	pg_assert_same('', pg_auto_dialog_form_audience_problem('all', '', false), 'all visitors');

	pg_assert_contains('pg_auto_dialog_form_audience_problem(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/design_dialogs_regions.php'), 'the external API');
	pg_assert_contains('pg_auto_dialog_form_offered_fields(pg_auto_dialog_form_open_fields(), ', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/templates/edit_auto_dialog.php'), 'the form');
}

function test_experiment_goal_with_the_shop_off()
{
	$sent = array('name' => 'Button', 'goal_kind' => 'order', 'goal_target' => '', 'weight_b' => '50');

	pg_assert_same(array(), pg_experiment_sheet_clean($sent, true)['errors'], 'the shop is on');
	pg_assert_same(array('shop'), pg_experiment_sheet_clean($sent, false)['errors'], 'an order goal needs the shop');
	pg_assert_same(array(), pg_experiment_sheet_clean(array('goal_kind' => 'form') + $sent, false)['errors'], 'a form goal does not');
	pg_assert_same(lang('E-commerce is not enabled on this site.'), pg_experiment_sheet_error_message('shop'), 'the message');
	pg_assert_contains("\$goal_options = pg_shop_choices(\$goal_options, array('order'), '');", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/page_experiments.php'), 'the form');
}

// Its action stays on a campaign profile while the shop is off, so that the
// profile can be renamed, changed and switched off.
function test_campaign_profile_action_with_the_shop_off()
{
	$form = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_profile_form.php');
	$cards = substr($form, (int) strpos($form, 'function pg_email_campaign_profile_form_cards('));
	$validate = substr($form, (int) strpos($form, 'function pg_email_campaign_profile_form_validate('));

	pg_assert_contains("(!pg_shop_off() || pg_email_campaign_profile_action_needs_commerce((string) (\$keep_pages['action'] ?? '')))", $cards, 'the order actions and their rows are drawn for a profile that has one');
	pg_assert_true(preg_match('/\\$action_options \+= pg_shop_choices\(\s*\\$commerce_options,.*?\\$keep_pages\[\'action\'\]/s', $cards) === 1, 'only its own is offered, marked');
	pg_assert_contains("pg_shop_choice_refused(\$liveform->get('action'), array(\$liveform->get('action')), \$stored_action, \$shop_on)", $validate, 'the save keeps it and refuses another');

	$edit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_email_campaign_profile.php');

	pg_assert_contains("'action' => \$email_campaign_profile['action'],", $edit, 'the edit screen draws the stored action');
	pg_assert_contains("pg_email_campaign_profile_form_validate(\$liveform, \$id, \$email_campaign_profile['action']);", $edit, 'and checks with it');
	pg_assert_contains('pg_email_campaign_profile_form_validate($liveform);', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_email_campaign_profile.php'), 'the create screen keeps none');
	pg_assert_contains("pg_shop_choice_refused(\$values['action'], array(\$values['action']), (\$row === null) ? '' : (string)\$row['action'])", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/campaign_profiles.php'), 'the external API');
}
