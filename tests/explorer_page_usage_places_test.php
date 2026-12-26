<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a page's "Where is it used?" (includes/explorer/
 * handle_page_usage.php) reads every place that links to the page: each text
 * a file's search reads, each record that keeps the page's id, and every way
 * the address is written, without taking another page's.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/explorer_page_usage_run.php');
require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

// The names listed under each label; null when no process can be started.
function explorer_page_usage_places_test_names($role, $rows, $before = '')
{
	$answer = explorer_page_usage_test_answer($role, true, $rows, $before);

	if ($answer === null) {
		return null;
	}

	pg_assert_same('success', $answer['status'] ?? '', (string) ($answer['error'] ?? ''));

	$names = array();

	foreach ($answer['groups'] ?? array() as $group) {
		$names[$group['label']] = array_column($group['items'], 'url', 'name');
	}

	ksort($names);

	return $names;
}

// Every column of the list a file's search reads: a link to the page in it
// is found, one to a page with a longer name is not. A table added to the
// list later is asked here too.
function test_explorer_page_usage_finds_the_page_in_every_text()
{
	$settings = pg_explorer_usage_setting_labels();

	foreach (array('about' => true, 'about-us' => false) as $name => $found) {
		$rows = array();
		$expected = 0;
		$id = 100;

		foreach (pg_explorer_file_usage_text_columns() as $table => $columns) {
			foreach ($columns as $column) {
				$id++;
				$link = in_array($column, array('link_url', 'url'), true) ? ('/' . $name) : ('<a href="{path}' . $name . '">');
				$row = array('id' => $id, 'name' => $table . '.' . $column, $column => $link);

				if ($table === 'config') {
					$rows['config'][0][$column] = ($column === 'cookie_consent_policy_url') ? ('/' . $name) : $link;
				} elseif ($table === 'config_text') {
					foreach (array_keys(pg_explorer_usage_setting_text_labels()) as $setting) {
						$rows['config_text'][] = array('name' => $setting, 'value' => $link);
						$expected++;
					}

					continue;
				} else {
					$label = $row['name'];
					$rows[$table][] = $row + array('page_id' => $id, 'page_name' => $label, 'page_folder' => 1, 'page_type' => 'standard', 'pregion_id' => $id, 'pregion_name' => $label,
						'cregion_id' => $id, 'cregion_name' => $label, 'cregion_designer_type' => 'no', 'dregion_id' => $id, 'dregion_name' => $label, 'style_id' => $id, 'style_name' => $label, 'style_layout' => '',
						'subject' => $label, 'code' => $label, 'form_type' => 'custom', 'menu_id' => 4, 'menu_name' => 'main', 'ad_region_id' => 4, 'published' => 1, 'created_user_id' => 5, 'file_id' => 3, 'action' => '', 'action_item_id' => 0, 'page' => '', 'link_url' => '');
				}

				$expected++;
			}
		}

		$names = explorer_page_usage_places_test_names(1, $rows);

		if ($names === null) {
			return;
		}

		if (!$found) {
			pg_assert_same(array(), $names, 'a longer name is another page');
			continue;
		}

		$listed = array_merge(...array_map('array_keys', array_values($names)));

		foreach ($rows as $table => $table_rows) {
			foreach (in_array($table, array('config', 'config_text'), true) ? array() : $table_rows as $row) {
				pg_assert_true(in_array($row['name'], $listed, true) || in_array($row['code'], $listed, true), $row['name'] . ' is searched');
			}
		}

		foreach (array_merge($settings, pg_explorer_usage_setting_text_labels()) as $label) {
			pg_assert_true(isset($names['Settings'][$label]), $label . ' is searched');
		}

		pg_assert_true($expected > 60, 'the list was walked');
	}
}

// The records that keep the page's id (9), each kind once; the page with
// the id 90 or 19 is another one.
function test_explorer_page_usage_finds_every_record_by_id()
{
	$rows = function ($id, $name) {
		$page = array('page_name' => 'other', 'page_folder' => 1, 'page_type' => 'standard');

		return array(
			'page' => array(
				array('page_id' => 21, 'page_name' => 'bound', 'page_tree_json' => '{"_bindParams":{"href":{"page_id":' . $id . ',"params":[]}}}') + $page),
			'shared_components' => array(
				array('id' => 1, 'name' => 'blog list', 'system_region_config' => '{"custom_form_page_id":' . $id . '}'),
				array('id' => 2, 'name' => 'comments', 'system_region_config' => '{"email_page":"' . $id . '"}'),
				array('id' => 3, 'name' => 'recent', 'system_region_config' => '{"recent_page_ids":[3,' . $id . ',12]}'),
				array('id' => 4, 'name' => 'tag cloud', 'system_region_config' => '{"search_page_name":"' . $name . '"}')),
			'menu_items' => array(array('id' => 5, 'name' => 'item', 'menu_id' => 4, 'menu_name' => 'main', 'link_page_id' => $id, 'link_url' => '')),
			'form_fields' => array(array('id' => 6, 'name' => 'author', 'form_type' => 'custom', 'page_name' => 'form', 'page_folder' => 1, 'reference_page_id' => $id)),
			'offers' => array(array('id' => 7, 'code' => 'TEN', 'upsell_action_page_id' => $id)),
			'calendar_events' => array(array('id' => 8, 'name' => 'fair', 'published' => 1, 'next_page_id' => $id)),
			'email_campaigns' => array(array('id' => 9, 'subject' => 'news', 'created_user_id' => 5, 'page_id' => $id)),
			'email_campaign_profiles' => array(
				array('id' => 10, 'name' => 'thanks', 'created_user_id' => 5, 'page_id' => 0, 'action' => 'custom_form_submitted', 'action_item_id' => $id),
				array('id' => 11, 'name' => 'event', 'created_user_id' => 5, 'page_id' => 0, 'action' => 'calendar_event_reserved', 'action_item_id' => 9)),
			'auto_dialogs' => array(array('id' => 12, 'name' => 'hello', 'url' => '', 'page' => $name)),
			'short_links' => array(
				array('id' => 13, 'name' => 'go', 'destination_type' => 'page', 'page_id' => $id, 'url' => ''),
				array('id' => 14, 'name' => 'typed', 'destination_type' => 'url', 'page_id' => 0, 'url' => 'https://example.com/' . $name . '?x=1')),
			'form_view_directories_form_list_views_xref' => array(array('page_id' => 23, 'page_name' => 'directory', 'form_list_view_page_id' => $id) + $page),
			'course' => array(array('id' => 15, 'name' => 'baking', 'quiz_page_id' => $id)),
			'application_programs' => array(array('id' => 16, 'name' => 'grants', 'page_id' => $id)),
			'volunteer_programmes' => array(array('id' => 17, 'name' => 'helpers', 'coordinators' => '[5]', 'page_id' => $id)),
			'experiments' => array(array('id' => 18, 'name' => 'colour', 'page_folder' => 1, 'goal_target' => (string) $id)),
			'contact_groups' => array(array('id' => 19, 'name' => 'askers', 'rules' => '{"match":"all","items":[{"match":"any","items":[{"key":"submitted_form","op":"yes","value":' . $id . '}]}]}')),
			'user' => array(array('user_id' => 20, 'user_username' => 'ada', 'user_home' => $id)),
			'config' => array(array('ecommerce_kvkk_page_id' => $id)),
			'config_text' => array(
				array('name' => 'search_promoted', 'value' => '[{"word":"us","url":"' . $name . '#team"}]'),
				array('name' => 'lead_score', 'value' => '{"pricing_pages":[3],"contact_pages":[' . $id . ']}'),
				array('name' => 'blog_form_page_id', 'value' => (string) $id)));
	};

	$names = explorer_page_usage_places_test_names(1, $rows(9, 'about'));

	if ($names === null) {
		return;
	}

	pg_assert_same(array(
		'Application programmes' => array('grants' => 'edit_application_program.php?id=16'),
		'Auto Dialogs' => array('hello' => 'edit_auto_dialog.php?id=12'),
		'Calendar Events' => array('fair' => 'edit_calendar_event.php?id=8'),
		'Campaign Profiles' => array('thanks' => 'edit_email_campaign_profile.php?id=10'),
		'Contact Groups' => array('askers' => 'edit_contact_group.php?id=19'),
		'Courses' => array('baking' => 'edit_course.php?id=15'),
		'Email Campaigns' => array('news' => 'edit_email_campaign.php?id=9'),
		'Experiments' => array('colour' => 'experiments.php?id=18'),
		'Form Fields' => array('author' => 'edit_field.php?id=6'),
		'Menu Items' => array('item' => 'edit_menu_item.php?id=5'),
		'Offers' => array('TEN' => 'edit_offer.php?id=7'),
		'Page Settings' => array('directory' => 'edit_page.php?id=23'),
		'Pages' => array('bound' => 'edit_page.php?id=21'),
		'Settings' => array('KVKK Notice Page' => '', 'Promoted Results' => '', 'Contact pages' => '', 'New Post' => ''),
		'Shared Components' => array('blog list' => '', 'comments' => '', 'recent' => '', 'tag cloud' => ''),
		'Short Links' => array('/go' => 'edit_short_link.php?id=13', '/typed' => 'edit_short_link.php?id=14'),
		'Users' => array('ada' => 'edit_user.php?id=20'),
		'Volunteering' => array('helpers' => 'edit_volunteer_programme.php?id=17'),
	), $names);

	pg_assert_same(array(), explorer_page_usage_places_test_names(1, $rows(90, 'about-us')), 'another page\'s id and name');
}

// A person whose screens do not open the places reads the names without a
// link; the people who start on the page are not named to them at all.
function test_explorer_page_usage_links_by_the_viewers_rights()
{
	$names = explorer_page_usage_places_test_names(3, array(
		'login_regions' => array(array('id' => 1, 'name' => 'members', 'logged_in_header' => '<a href="{path}about">')),
		'course' => array(array('id' => 2, 'name' => 'baking', 'classroom_page_id' => 9)),
		'volunteer_programmes' => array(
			array('id' => 3, 'name' => 'theirs', 'coordinators' => '[5]', 'page_id' => 9),
			array('id' => 4, 'name' => 'others', 'coordinators' => '[6]', 'page_id' => 9)),
		'custom_form_pages' => array(
			array('page_id' => 7, 'page_name' => 'contact', 'page_folder' => 1, 'page_type' => 'custom form', 'confirmation_message' => '<a href="{path}about">'),
			array('page_id' => 8, 'page_name' => 'closed', 'page_folder' => 2, 'page_type' => 'custom form', 'confirmation_message' => '<a href="{path}about">')),
		'user' => array(array('user_id' => 20, 'user_username' => 'ada', 'user_home' => 9))));

	if ($names === null) {
		return;
	}

	pg_assert_same(array(
		'Courses' => array('baking' => ''),
		'Login Regions' => array('members' => ''),
		'Page Settings' => array('contact' => 'edit_page.php?id=7', 'closed' => ''),
		'Volunteering' => array('theirs' => 'edit_volunteer_programme.php?id=3', 'others' => ''),
	), $names);
}

// A link the translator chose counts, one line a language; one that came
// with the source text is that text's.
function test_explorer_page_usage_reads_translated_texts()
{
	$own = '<a href="/de/about">';
	$names = explorer_page_usage_places_test_names(1, array('translations' => array(
		array('id' => 1, 'language' => 'de', 'text' => $own, 'source_text' => '<a href="{path}home">'),
		array('id' => 2, 'language' => 'de', 'text' => $own, 'source_text' => 'No link'),
		array('id' => 3, 'language' => 'fr', 'text' => '<a href="{path}about">', 'source_text' => '<a href="{path}about">'))));

	if ($names === null) {
		return;
	}

	pg_assert_same(array('Translations' => array('de' => 'translations.php?language=de')), $names);
}

// Only the flows the person reaches are listed or counted.
function test_explorer_page_usage_reads_the_flows_a_person_reaches()
{
	$handler = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_page_usage.php');
	pg_assert_contains("defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED", $handler, 'behind the flag');
	pg_assert_contains("ws_enabled() && ws_flows_ready()", $handler, 'and its own switches');
	pg_assert_contains("return ws_flow_access(\$usage_viewer, \$row) !== '';", $handler, 'the reach of the person');
}

// The ways a link to this site's page is written, and the addresses that
// are another page's or another site's.
function test_explorer_page_link_found_on_this_site()
{
	$site = array('hosts' => array('shop.example', 'xn--caf-dma.example'), 'path' => '/', 'languages' => array('de', 'pt-br'));

	foreach (array(
		'<a href="https://www.shop.example/about">',
		'<a href="HTTPS://SHOP.example:8443/ABOUT?x=1#team">',
		'<a href="//shop.example/about">',
		'See shop.example/about.',
		'<a href="/de/about">',
		'<a href="{path}pt-br/about#a">',
		'<a href="de/about">',
		'<a href="./about">',
		'<a href="/pages/about">',
		'<a href="/about/">',
		'{"url":"https:\/\/shop.example\/de\/about"}',
		'{"html":"<a href=\\"about\\">"}',
		'<a href="/login?send_to=/about">',
		'[About](/about)',
		'more:/about') as $text) {
		pg_assert_true(pg_explorer_page_link_found($text, 'about', $site), $text);
	}

	foreach (array(
		'<a href="https://other.example/about">',
		'<a href="https://shop.example.org/about">',
		'<a href="//other.example/about">',
		'<a href="/blog/about">',
		'<a href="{path}blog/about">',
		'<a href="/fr/about">',
		'<a href="/about_us">',
		'<a href="/about.html">',
		'<a href="/de/about-us">',
		'<a href="/all-about">',
		'<a href="mailto:x@shop.example/about">',
		'<img alt="about">') as $text) {
		pg_assert_false(pg_explorer_page_link_found($text, 'about', $site), $text);
	}

	pg_assert_true(pg_explorer_page_link_found('<a href="/ÜBER-UNS">', 'über-uns', $site), 'letters beyond ASCII in another case');
	pg_assert_true(pg_explorer_page_link_found('<a href="/%C3%BCber-uns">', 'über-uns', $site), 'the same encoded');
	pg_assert_true(pg_explorer_page_link_found("\xC3 <a href=\"/about\">", 'about', $site), 'a text cut inside a letter');
	pg_assert_false(pg_explorer_page_link_found('/about', 'about', array('path' => '/shop/') + $site), 'outside the site\'s folder');
	pg_assert_true(pg_explorer_page_link_found('/shop/de/about', 'about', array('path' => '/shop/') + $site), 'in the site\'s folder');
}

// The question before a page goes names the live flows that send it as an
// e-mail, to whoever may open them, and says nothing when there are none.
function test_page_delete_question_names_the_flows_that_mail_it()
{
	$graph = function ($nodes) {
		return json_encode(array('v' => 1, 'nodes' => $nodes));
	};
	$mail = function ($page_id) {
		return array('id' => 'mail_1', 'kind' => 'email', 'config' => array('recipient' => 'typed', 'to' => 'a@example.com', 'page_id' => $page_id));
	};
	$rows = array(
		array('id' => 1, 'name' => 'Shipped', 'graph' => $graph(array($mail(9)))),
		array('id' => 2, 'name' => 'Other page', 'graph' => $graph(array($mail(90)))),
		array('id' => 3, 'name' => 'Form', 'graph' => $graph(array(array('id' => 'start', 'kind' => 'event', 'config' => array('page_id' => 9)), $mail(0)))),
		array('id' => 4, 'name' => 'Hidden', 'graph' => $graph(array($mail('9')))),
		array('id' => 5, 'name' => 'Twice', 'graph' => $graph(array($mail(12), $mail(9)))),
		array('id' => 6, 'name' => 'Broken', 'graph' => 'x'));
	$ids = function ($found) { return array_column($found, 'id'); };

	pg_assert_same(array(1, 4, 5), $ids(pg_explorer_page_mail_flows_of($rows, array(9))), 'an e-mail box with the page, not a start on its form');
	pg_assert_same(array(1, 2, 4, 5), $ids(pg_explorer_page_mail_flows_of($rows, array('9', '90'))), 'several pages, each flow once');
	pg_assert_same(array(), pg_explorer_page_mail_flows_of($rows, array(0)), 'a text body is no page');
	pg_assert_same(array(), pg_explorer_page_mail_flows_of($rows, array()));

	pg_assert_same('', pg_explorer_page_mail_flows_text(array(), false), 'nothing to say');
	pg_assert_contains('Shipped, Twice', pg_explorer_page_mail_flows_text(array('Shipped', 'Twice'), false));
	pg_assert_false(strpos(pg_explorer_page_mail_flows_text(array('F1', 'F2', 'F3', 'F4', 'F5', 'F6', 'F7'), true), 'F6'), 'five names, the rest counted');
	$bin = pg_explorer_page_mail_flows_text(array('F1', 'F2', 'F3', 'F4', 'F5', 'F6', 'F7'), 'bin');
	pg_assert_contains('F1, F2, F3, F4, F5', $bin);
	pg_assert_false(strpos($bin, 'F6'), 'the bin\'s question is cut alike');
	pg_assert_true($bin !== pg_explorer_page_mail_flows_text(array('F1', 'F2', 'F3', 'F4', 'F5', 'F6', 'F7'), true), 'it speaks of the bin, not of a selection');
	pg_assert_same(array('count' => 7, 'names' => array('F1', 'F2', 'F3', 'F4', 'F5')), pg_explorer_page_mail_flows_first(array('F1', 'F2', 'F3', 'F4', 'F5', 'F6', 'F7')));

	$reader = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_page_usage.php');
	$reader = substr($reader, (int) strpos($reader, 'function pg_explorer_page_mail_flows('));
	pg_assert_contains("status = 'live'", $reader);
	pg_assert_contains("ws_flow_access(\$viewer, \$row) !== ''", $reader, 'only the flows the person reaches');
	pg_assert_true(strpos($reader, 'if (!$rows)') < strpos($reader, 'bootstrap.php'), 'the Workspace is loaded only when a flow sends the page');

	pg_assert_contains('pg_explorer_page_mail_flows_text(pg_explorer_page_mail_flows($user, array($page_id)), false)', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_page.php'));
	pg_assert_contains('data-confirm-ask="delete_question"', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_pages.php'));
	$bulk = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_pages.php');
	$asked = strpos($bulk, "isset(\$_POST['delete_question'])");
	pg_assert_true(($asked !== false) && ($asked < strpos($bulk, "case 'edit':")), 'answered before anything is changed');
	pg_assert_true(strpos($bulk, 'validate_token_field();') < $asked, 'behind the token');
}

// The page's id in a widget's settings, a design and a flow: 9, not 90, 19
// nor another number of the row.
function test_explorer_page_usage_json_found()
{
	foreach (array('{"page_id":9}', '{"detail_page_id":"9","x":1}', '{"email_page": 9}', '{"recent_page_ids":["9"]}',
		'{"v":1,"nodes":[{"id":"mail_1","kind":"email","config":{"recipient":"record_person","subject":"On its way","body":"","page_id":9}}]}') as $text) {
		pg_assert_true(pg_explorer_page_usage_json_found($text, 9), $text);
	}

	foreach (array('{"page_id":90}', '{"page_id":19}', '{"id":9}', '{"per_page":9}', '{"items_per_page":9}', '{"recent_page_ids":[90,19],"n":9}', '') as $text) {
		pg_assert_false(pg_explorer_page_usage_json_found($text, 9), $text);
	}

	pg_assert_false(pg_explorer_page_usage_json_found('{"page_id":0}', 0), 'no page');
}

// One list of places for both searches: every table of the texts is a
// source, a page's settings or the site's.
function test_explorer_usage_texts_have_a_source_each()
{
	$handler = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_file_usage.php');
	preg_match_all("/\\\$sources\['(\w+)'\] = array\(/", $handler, $sources);
	$tables = array_merge($sources[1], pg_explorer_file_usage_page_setting_tables(), array('config', 'config_text'));

	pg_assert_same(array(), array_values(array_diff(array_keys(pg_explorer_file_usage_text_columns()), $tables)), 'a table of texts without a source');
	pg_assert_contains('foreach (pg_explorer_usage_text_sources(', $handler, 'the file\'s search walks them');
	pg_assert_contains('foreach (pg_explorer_usage_text_sources(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_page_usage.php'), 'and the page\'s');
}

// Every column of the schema that holds a page's id is read, or is left out
// here with its reason: a column a later table adds is decided on, not
// forgotten.
function test_explorer_page_usage_knows_every_page_id_column()
{
	$left_out = array(
		// What belongs to the page itself and goes with it.
		'page.page_id', 'form_fields.page_id', 'form_field_options.page_id', 'target_options.page_id', 'form_list_view_browse_fields.page_id', 'form_list_view_filters.page_id',
		'calendar_views_calendars_xref.page_id', 'calendar_event_views_calendars_xref.page_id', 'form_view_directories_form_list_views_xref.form_view_directory_page_id', 'form_old_address.page_id', 'preview_styles.page_id',
		'page_drafts.page_id', 'page_translations.page_id', 'page_item_translations.page_id', 'page_revisions.page_id', 'record_revisions.page_id', 'designer_page_lock.page_id', 'designer_presence.page_id', 'watchers.page_id',
		'allow_new_comments_for_items.page_id', 'comments.page_id', 'forms.page_id', 'form_signatures.page_id', 'submitted_form_info.page_id',
		// Working records about it: a release, a shared preview, a proposal.
		'page_bundle.failed_page_id', 'page_bundle_item.draft_page_id', 'page_bundle_item.live_page_id', 'design_proposals.page_id', 'prototype_links.start_page_id', 'prototype_comments.page_id', 'prototype_verdicts.page_id', 'ws_ai_requests.page_id',
		// Counts, history and indexes.
		'ai_fetch_daily.page_id', 'orders.checkout_page_id', 'page_click_daily.page_id', 'page_vitals_hourly.page_id', 'search_items.page_id', 'seo_record.page_id', 'submitted_form_view_stats.page_id', 'submitted_form_views.page_id',
		'tag_cloud_keywords_xref.search_results_page_id', 'visitor_content_hourly.page_id');
	$read = pg_explorer_page_usage_id_columns();
	$handler = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_page_usage.php');
	$sources = array('page', 'products', 'offers', 'calendar_events');
	$unknown = array();

	foreach (explorer_page_usage_test_schema() as $table => $columns) {
		foreach (preg_grep('/(^|_)page_id(_|$)/', $columns) as $column) {
			$pointer = pg_explorer_page_usage_pointer_columns(array($column)) && (in_array($table, $sources, true) || preg_match('/_pages$/', $table));
			$own = ($column === 'page_id') && preg_match('/_pages$/', $table);
			$setting = ($table === 'config') && (strpos($handler, "'" . $column . "' => lang(") !== false);

			if (!$pointer && !$own && !$setting && !in_array($column, $read[$table] ?? array(), true) && !in_array($table . '.' . $column, $left_out, true)) {
				$unknown[] = $table . '.' . $column;
			}
		}
	}

	pg_assert_same(array(), $unknown, 'columns that hold a page and are neither read nor left out');
}
