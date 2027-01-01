<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for get_help_url.php: every panel screen at the root that draws a
 * header (pg_page_shell() or output_header()) has a documentation topic,
 * either as a row in the table or as a 'help' => 'page#anchor' argument, so
 * none of them falls back to the introduction.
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
require_once(PG_FUNCTIONS_DIR . '/get_help_url.php');

// Screens that draw a header but need no topic of their own: script name
// without ".php" => the reason (a popup, a redirect-only screen, a private
// screen). Keep it short; a real screen belongs in the table.
function help_url_test_exempt()
{
	return array();
}

// The root scripts that draw a panel header, as script name => source.
function help_url_test_screens()
{
	$screens = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/*.php') as $file) {
		$source = (string) pg_test_read_source($file);

		if (preg_match('/\b(pg_page_shell|output_header)\s*\(/', $source)) {
			$screens[basename($file, '.php')] = $source;
		}
	}

	ksort($screens);

	return $screens;
}

// True when the source passes its own topic to the header.
function help_url_test_has_help_argument($source)
{
	return (bool) preg_match('/[\'"]help[\'"]\s*=>\s*[\'"][a-z0-9_-]+(#[a-z0-9_-]+)?[\'"]/', $source);
}

// True when the table has a row for the screen: anything else falls back to
// the bare introduction page.
function help_url_test_has_row($screen)
{
	return get_help_url(array('screen' => $screen)) !== 'https://pinegrap.com/introduction';
}

function test_help_url_every_header_screen_has_a_topic()
{
	$exempt = help_url_test_exempt();
	$screens = help_url_test_screens();

	pg_assert_true(count($screens) > 100, 'the sweep finds the panel screens');

	foreach ($screens as $screen => $source) {
		$covered = help_url_test_has_row($screen)
			|| help_url_test_has_help_argument($source)
			|| isset($exempt[$screen]);

		pg_assert_true($covered, $screen . '.php draws a header: add a row to get_help_url.php or pass \'help\' => \'page#anchor\'');
	}
}

function test_help_url_exempt_list_holds_only_uncovered_header_screens()
{
	$screens = help_url_test_screens();

	foreach (help_url_test_exempt() as $screen => $reason) {
		pg_assert_true(trim((string) $reason) !== '', $screen . ' gives a reason');
		pg_assert_true(isset($screens[$screen]), $screen . '.php still draws a header');
		pg_assert_false(help_url_test_has_row($screen), $screen . ' has a row and needs no exemption');
	}
}

function test_help_url_help_argument_form_is_recognised()
{
	pg_assert_true(help_url_test_has_help_argument("pg_page_shell(array('help' => 'workspace-cont#flows'));"));
	pg_assert_true(help_url_test_has_help_argument('output_header(array("help" => "commerce"));'));
	pg_assert_false(help_url_test_has_help_argument("pg_page_shell(array('help' => \$topic));"));
	pg_assert_false(help_url_test_has_help_argument("pg_page_shell(array('help' => 'Not A Topic'));"));
}

// Screens whose section was written after them: each opens the section
// itself, not the top of the page that held its subject before.
function test_help_url_rows_open_their_own_section()
{
	$rows = array(
		'site_keeper'                   => 'site-keeper',
		'settings_workspace_team'       => 'site-settings#workspace-settings',
		'settings_workspace_channels'   => 'site-settings#workspace-settings',
		'workspace_settings'            => 'site-settings#workspace-settings',
		'settings_workspace_assistants' => 'site-settings#assistants-and-agents',
		'workspace_flows'               => 'flows',
		'workspace_wtables'             => 'data-tables',
		'view_bookings'                 => 'calendars#bookings',
		'edit_booking'                  => 'calendars#bookings',
		'view_sms_campaigns'            => 'campaigns#create-edit-campaign-sms',
		'edit_sms_campaign'             => 'campaigns#create-edit-campaign-sms',
		'messages_automatic'            => 'campaigns#automatic-sends',
		'messages_templates'            => 'campaigns#message-templates',
		'messages_surveys'              => 'campaigns#surveys',
		'edit_feedback_survey'          => 'campaigns#create-edit-survey',
		'messages_survey_results'       => 'campaigns#survey-results',
		'messages_channels'             => 'campaigns#communication-area-channels',
		'view_supplier_feeds'           => 'store-automation#supplier-feeds',
		'edit_supplier_feed'            => 'store-automation#supplier-feeds',
		'view_delivery_problems'        => 'store-automation#delivery-problems',
		'view_carrier_scorecard'        => 'store-automation#carrier-scorecard',
		'erp_orders_to_invoice'         => 'erp#order-flow-one-invoice',
		'add_erp_invoice'               => 'erp#invoice-order',
		'import_payments'               => 'erp-cont#import-payments',
		'erp_stock_plan'                => 'erp-cont#stock-planning',
		'erp_makes'                     => 'erp-cont#makes',
		'add_erp_make'                  => 'erp-cont#makes',
		'erp_make'                      => 'erp-cont#makes',
		'erp_accountant'                => 'erp-cont#accountant-pack-invite',
		'view_subscriptions'            => 'commerce#subscriptions',
		'edit_subscription'             => 'commerce#subscriptions-change',
		'edit_subscriptions'            => 'commerce#subscriptions-bulk',
		'device_pairing'                => 'api#device-sessions-pairing',
	);

	foreach ($rows as $screen => $topic) {
		pg_assert_same('https://pinegrap.com/' . $topic, get_help_url(array('screen' => $screen)), $screen);
		pg_assert_same('https://pinegrap.com/tr/' . $topic, get_help_url(array('screen' => $screen, 'languageinfo' => 'tr')), $screen . ' in Turkish');
	}
}

// The Flows screen opened on an automatic e-mail's recipe names the section
// about those e-mails; any other address of it takes the table's row.
function test_help_url_flows_quick_setup_of_an_automatic_mail()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_setup_door.php');

	foreach (pg_mail_setup_recipes() as $recipe) {
		$topic = pg_mail_setup_help_topic($recipe);

		pg_assert_same('campaigns#automatic-sends-store-mails', $topic, $recipe);
		pg_assert_same('https://pinegrap.com/tr/' . $topic, get_help_url(array('screen' => 'workspace_flows', 'topic' => $topic, 'languageinfo' => 'tr')), $recipe);
	}

	foreach (array('', '1', 'order_shipped', 'no_such_recipe', null, array('cart_left')) as $other) {
		$topic = pg_mail_setup_help_topic($other);

		pg_assert_same('', $topic, json_encode($other));
		pg_assert_same('https://pinegrap.com/flows', get_help_url(array('screen' => 'workspace_flows', 'topic' => $topic)), json_encode($other));
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/workspace_flows.php');
	pg_assert_contains("'help' => pg_mail_setup_help_topic(\$_GET['quick'] ?? ''),", $source, 'the screen asks for it');
}

// The same for the screens that pass their own topic: every header the file
// draws names it.
function test_help_url_screens_name_their_own_section()
{
	$screens = array(
		'view_application_programs' => 'forms#application-programmes',
		'edit_application_program'  => 'forms#application-programmes',
		'my_reviews'                => 'forms#application-programmes-review',
		'view_queue_places'         => 'calendars#queue-set-up',
		'edit_queue_place'          => 'calendars#queue-set-up',
		'queue_desk'                => 'calendars#queue-desk',
		'queue_report'              => 'calendars#queue',
		'view_volunteer_programmes' => 'contacts#volunteers',
		'edit_volunteer_programme'  => 'contacts#volunteers',
		'tax_report'                => 'commerce-cont#tax-report',
		'experiments'               => 'visual-page-editor#publish-experiments',
		'page_experiments'          => 'visual-page-editor#publish-experiments',
		'page_bundles'              => 'visual-page-editor#publish-bundles',
		'content_changes'           => 'pages#editing-page-content-approval',
		'whatsapp_template'         => 'campaigns#message-templates',
		'user_hand_over'            => 'users#create-edit-user-hand-over',
	);

	foreach ($screens as $screen => $topic) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $screen . '.php');
		preg_match_all('/\'help\'\s*=>\s*\'([^\']*)\'/', $source, $found);

		pg_assert_same(array($topic), array_values(array_unique($found[1])), $screen . '.php');
	}
}

function test_help_url_settings_category_and_system_tools_rows()
{
	$rows = array(
		'settings_accounting' => 'site-settings#accounting',
		'settings_privacy'    => 'site-settings#visitors-and-privacy',
		'system_tools'        => 'site-settings#system-tools',
	);

	foreach ($rows as $screen => $topic) {
		pg_assert_same('https://pinegrap.com/' . $topic, get_help_url(array('screen' => $screen)), $screen);
		pg_assert_same('https://pinegrap.com/tr/' . $topic, get_help_url(array('screen' => $screen, 'languageinfo' => 'tr')), $screen . ' in Turkish');
	}
}

// Two sections that are not where the screen's name suggests: Connected
// Accounts is written on the Site Settings page, not the API page, and the
// calendar subscription section carries the id work-calendar-subscription.
// A row that names another page or id opens the top of the page instead.
function test_help_url_connected_accounts_and_calendar_subscription_rows()
{
	$rows = array(
		'connections'             => 'site-settings#connected-accounts',
		'workspace_calendar_feed' => 'workspace#work-calendar-subscription',
	);

	foreach ($rows as $screen => $topic) {
		pg_assert_same('https://pinegrap.com/' . $topic, get_help_url(array('screen' => $screen)), $screen);
		pg_assert_same('https://pinegrap.com/tr/' . $topic, get_help_url(array('screen' => $screen, 'languageinfo' => 'tr')), $screen . ' in Turkish');
	}
}

// The documentation pages pinegrap.com serves (workflow/user-docs-pages.md).
// A topic naming any other page opens a missing page, not the top of one.
function help_url_test_pages()
{
	return array(
		'introduction', 'installation', 'system', 'site-settings', 'folders', 'files',
		'pages', 'pages-cont', 'calendars', 'forms', 'contacts', 'users', 'campaigns',
		'ads', 'chat', 'visitors', 'seo', 'design', 'visual-page-editor',
		'visual-page-editor-cont', 'templates', 'multilingual', 'commerce',
		'commerce-cont', 'erp', 'erp-cont', 'workspace', 'workspace-cont', 'api',
		'security', 'artifact-canvas', 'claude',
		'site-keeper', 'assistant', 'flows', 'data-tables', 'store-automation',
		'storefront-api', 'translated-pictures',
	);
}

// Every "page#anchor" written in the table or passed as a literal topic by
// a screen or a helper, as source file => topics.
function help_url_test_written_topics()
{
	$topics = array();
	$table = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_help_url.php');

	preg_match_all('/=>\s*\'([a-z0-9_-]+(?:#[a-z0-9_-]+)?)\',?\s*$/m', $table, $rows);
	$topics['get_help_url.php'] = $rows[1];

	$files = array_merge(glob(PG_FUNCTIONS_DIR . '/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/*/*.php'));

	foreach ($files as $file) {
		$source = (string) pg_test_read_source($file);
		$found = array();

		if (preg_match('/\b(pg_page_shell|output_header)\s*\(/', $source)
			&& preg_match_all('/[\'"]help[\'"]\s*=>\s*[\'"]([a-z0-9_-]+(?:#[a-z0-9_-]+)?)[\'"]/', $source, $help)) {
			$found = array_merge($found, $help[1]);
		}

		if (preg_match_all('/pg_help_url\(array\(\'topic\'\s*=>\s*\'([a-z0-9_-]+(?:#[a-z0-9_-]+)?)\'/', $source, $calls)) {
			$found = array_merge($found, $calls[1]);
		}

		if ($found) {
			$topics[substr($file, strlen(PG_FUNCTIONS_DIR) + 1)] = $found;
		}
	}

	return $topics;
}

function test_help_url_every_topic_names_a_documentation_page()
{
	$pages = array_flip(help_url_test_pages());
	$topics = help_url_test_written_topics();

	pg_assert_true(count($topics['get_help_url.php']) > 300, 'the sweep reads the table rows');
	pg_assert_true(count($topics) > 10, 'the sweep finds the screens that name their own topic');

	foreach ($topics as $file => $list) {
		foreach ($list as $topic) {
			$page = explode('#', $topic, 2)[0];
			pg_assert_true(isset($pages[$page]), $file . ': ' . $topic . ' names a page pinegrap.com does not have');
		}
	}
}

// The prefix follows the panel language; a language with no pages of its
// own, or no language at all, gets the English pages at the root.
function test_help_url_language_prefix()
{
	$cases = array(
		'en' => 'https://pinegrap.com/users#create-edit-user',
		'tr' => 'https://pinegrap.com/tr/users#create-edit-user',
		'de' => 'https://pinegrap.com/users#create-edit-user',
		'pt-BR' => 'https://pinegrap.com/users#create-edit-user',
		'' => 'https://pinegrap.com/users#create-edit-user',
	);

	foreach ($cases as $language => $expected) {
		pg_assert_same($expected, get_help_url(array('screen' => 'add_user', 'languageinfo' => $language)), 'language ' . $language);
	}

	pg_assert_same('https://pinegrap.com/users#create-edit-user', get_help_url(array('screen' => 'add_user')), 'no language');
	pg_assert_same('https://pinegrap.com/tr/installation', get_help_url(array('topic' => 'installation', 'languageinfo' => 'tr')), 'a topic keeps the prefix');
}

// A screen with no row, and a topic that is not "page#anchor", land on the
// introduction; nothing from the topic reaches the address.
function test_help_url_fallbacks_and_unsafe_topics()
{
	pg_assert_same('https://pinegrap.com/introduction', get_help_url(array('screen' => 'no_such_screen')));
	pg_assert_same('https://pinegrap.com/tr/introduction', get_help_url(array('screen' => 'no_such_screen', 'languageinfo' => 'tr')));
	pg_assert_same('https://pinegrap.com/introduction', get_help_url('not an array'));

	foreach (array('"><script>', 'javascript:alert(1)', 'Pages#Edit', 'pages#a#b', '//evil.example', 'pages?x=1', "pages\n") as $topic) {
		pg_assert_same('https://pinegrap.com/introduction', get_help_url(array('topic' => $topic)), 'topic ' . json_encode($topic));
	}
}

// A list whose topic follows ?filter=: a known filter gets its section, an
// unknown one or one that is not a string the list's own topic.
function test_help_url_list_filters()
{
	$saved = $_GET;

	$_GET = array('filter' => 'my_home_pages');
	pg_assert_same('https://pinegrap.com/pages-cont#home-pages', get_help_url(array('screen' => 'view_pages')));

	$_GET = array('filter' => 'no_such_filter');
	pg_assert_same('https://pinegrap.com/pages', get_help_url(array('screen' => 'view_pages')));

	$_GET = array('filter' => array('my_home_pages'));
	pg_assert_same('https://pinegrap.com/pages', get_help_url(array('screen' => 'view_pages')));

	$_GET = $saved;
}

// Every category of the settings dialog opens its own section: the dialog
// asks for 'settings_<key>' (includes/settings/modal.php), and a category
// without a row would open the introduction. The keys are read from the
// source, as pg_settings_categories() needs the database.
function test_help_url_every_settings_category_has_a_row()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');
	$start = strpos($source, 'function pg_settings_categories()');
	$end = strpos($source, "\n}\n", (int) $start);

	pg_assert_true(($start !== false) && ($end !== false), 'pg_settings_categories() is found');

	preg_match_all('/^ {8}\'([a-z_]+)\' => /m', substr($source, (int) $start, (int) $end - (int) $start), $keys);

	pg_assert_true(count($keys[1]) > 15, 'the categories are read');

	foreach ($keys[1] as $key) {
		pg_assert_true(help_url_test_has_row('settings_' . $key), 'settings_' . $key . ' has a row');
	}
}
