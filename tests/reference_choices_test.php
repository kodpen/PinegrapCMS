<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the records a reference field offers a visitor
 * (includes/fn/reference_choices.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/reference_choices.php');

function pg_test_reference_view($set = array())
{
	return $set + array('access' => 'public', 'viewable' => true, 'page_id' => 1, 'filters' => '');
}

function pg_test_reference_shown($views, $signed_in = false, $own = '')
{
	return pg_reference_shown_condition(true, $views, $signed_in, $own, function ($view) {
		return $view['filters'];
	});
}

function test_only_a_form_without_a_record_view_holds_back_nothing()
{
	$none = function () {
		return '';
	};
	pg_assert_same(null, pg_reference_shown_condition(false, array(), false, '', $none), 'a plain list');
	pg_assert_same('(0 = 1)', pg_reference_shown_condition(true, array(), false, '', $none), 'its view stands where nobody opens it');
	pg_assert_same('(0 = 1)', pg_test_reference_shown(array(pg_test_reference_view(array('access' => 'logged_in', 'filters' => 'a')))), 'only a view behind a sign-in');
	pg_assert_same('((a))', pg_test_reference_shown(array(pg_test_reference_view(array('access' => 'logged_in', 'filters' => 'a'))), true), 'the same view, signed in');
}

// The module run on its own source, the site's facts given: $site has
// 'designed' (component id => array('form', 'cfg', 'pages')) and 'classic'
// (rows of the classic form item views' query).
function pg_test_reference_site($site, $signed_in = false)
{
	if (!function_exists('PgTestReferenceSite\pg_reference_shown_sql')) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/reference_choices.php');
		$source = preg_replace(array('/^<\?php/', '/^\s*require_once\(.*\);$/m', '/static \$cache = array\(\);/'), array('', '', '$cache = array();'), $source);
		eval('namespace PgTestReferenceSite; use \PgTestReferenceSite as S;'
			. 'function pg_form_reference_has_record_page($form) { return pg_ap_record_view_ids($form) || !empty(S::$site["classic"]) || !empty(S::$site["classic_closed"]); }'
			. 'function pg_ap_record_view_ids($form) { $ids = array(); foreach (S::$site["designed"] ?? array() as $id => $one) if ($one["form"] === $form) $ids[] = $id; return $ids; }'
			. 'function pg_record_file_widget_pages($ids, $page_ids = null, $anonymous = false) { S::$scans += ($page_ids === null) ? 1 : 0; $out = array(); foreach ($ids as $id) { $out[$id] = array(); foreach (S::$site["designed"][$id]["pages"] as $n => $page) $out[$id][] = array("page_id" => $id * 10 + $n, "binned" => $page === "bin", "draft" => $page === "drafts", "viewable" => $page === "open" || $page === "archived" || ($page === "private" && !$anonymous && S::$signed_in)); } return $out; }'
			. 'function pg_sw_widget_page_index() { S::$scans += 10; $index = array("pages" => array(), "by_sid" => array()); $folders = array("open" => 1, "archived" => 1, "private" => 2, "drafts" => 3); foreach (S::$site["designed"] as $id => $one) foreach ($one["pages"] as $n => $page) if ($page !== "bin") { $index["by_sid"][$id][] = count($index["pages"]); $index["pages"][] = array("page_id" => $id * 10 + $n, "page_folder" => $folders[$page]); } return $index; }'
			. 'function db_values($sql) { $out = array(); foreach (S::$site["designed"] ?? array() as $id => $one) foreach ($one["pages"] as $n => $page) if ($page === "archived") $out[] = $id * 10 + $n; return $out; }'
			. 'function db_items($sql) { if (strpos($sql, "shared_components") === false) return S::$site["classic"] ?? array(); $out = array(); foreach (S::$site["designed"] as $id => $one) $out[] = array("id" => $id, "system_region_config" => json_encode($one["cfg"] + array("filters" => array("f" . $id)))); return $out; }'
			. 'function pg_sw_record_view_filters($cfg) { return $cfg["filters"]; }'
			. 'function pg_sw_filters_compare_viewer($filters) { return in_array("viewer", $filters, true); }'
			. 'function pg_sw_record_filter_clause($form, $filters, $page, $strict) { return array("join" => "", "where" => $filters ? " AND " . implode(" AND ", $filters) : ""); }'
			. 'function pg_designer_not_binned_sql($column) { return ""; }'
			. 'function pg_page_is_draft($folder) { return $folder === 3; }'
			. 'function pg_record_file_folder_public($folder) { return $folder === 1; }'
			. 'function check_view_access($folder) { return $folder === 1 || S::$signed_in; }'
			. 'function pg_seo_rendering() { return false; }'
			. 'function pg_sw_render_context() { return array(); }'
			. 'function pg_preview_as_viewer() { return array("signed_in" => S::$signed_in, "id" => S::$signed_in ? 5 : 0); }'
			. $source);
	}

	PgTestReferenceSite::$site = $site;
	PgTestReferenceSite::$signed_in = $signed_in;
	PgTestReferenceSite::$scans = 0;

	return \PgTestReferenceSite\pg_reference_shown_sql(9);
}

class PgTestReferenceSite
{
	public static $site = array();
	public static $signed_in = false;
	public static $scans = 0;
}

function test_the_rule_holds_wherever_the_view_stands()
{
	$at = function ($page, $cfg = array()) {
		return array('designed' => array(4 => array('form' => 9, 'cfg' => $cfg, 'pages' => ($page === '') ? array() : array($page))));
	};
	$nothing = '(0 = 1)';
	$shown = '(((1 = 1 AND f4)))';
	$places = array(
		// where the view stands => array(nobody signed in, signed in)
		'a public page'           => array($at('open'), $shown, $shown),
		'a page behind a sign-in' => array($at('private'), $nothing, $shown),
		'a view for the signed-in' => array($at('open', array('access_control' => 'logged_in')), $nothing, $shown),
		'the drafts'              => array($at('drafts'), $nothing, $nothing),
		'the recycle bin'         => array($at('bin'), $nothing, $nothing),
		'an archived folder'      => array($at('archived'), $nothing, $nothing),
		'no page yet'             => array($at(''), $nothing, $nothing),
	);

	foreach ($places as $place => $case) {
		pg_assert_same($case[1], pg_test_reference_site($case[0]), $place);
		pg_assert_same($case[2], pg_test_reference_site($case[0], true), $place . ', signed in');
	}

	pg_assert_same(null, pg_test_reference_site(array()), 'a form with no record view');
	pg_assert_same(null, pg_test_reference_site(array('designed' => array(4 => array('form' => 8, 'cfg' => array(), 'pages' => array('drafts'))))), 'a view of another form');
}

function test_the_rule_holds_for_a_classic_record_page()
{
	$classic = function ($folder, $own = 0) {
		return array('classic' => array(array('custom_form_page_id' => 9, 'page_id' => 7, 'page_folder' => $folder, 'submitter_security' => $own)));
	};

	pg_assert_same(null, pg_test_reference_site($classic(1)), 'public: it has no filters');
	pg_assert_same('(0 = 1)', pg_test_reference_site($classic(2)), 'behind a sign-in');
	pg_assert_same(null, pg_test_reference_site($classic(2), true), 'behind a sign-in, signed in');
	pg_assert_same('(0 = 1)', pg_test_reference_site($classic(3), true), 'the drafts');
	pg_assert_same('(0 = 1)', pg_test_reference_site($classic(1, 1)), 'for the submitter');
	pg_assert_contains("forms.user_id = '5'", (string) pg_test_reference_site($classic(1, 1), true), 'for the submitter, signed in');
	pg_assert_same('(0 = 1)', pg_test_reference_site(array('classic_closed' => true), true), 'the recycle bin');
}

// System Status asks for many forms at once: the same views, one read.
function test_the_views_of_many_forms_are_read_at_once()
{
	$designed = array();
	foreach (array('open', 'private', 'drafts', 'bin', 'archived') as $n => $page) {
		$designed[$n + 1] = array('form' => $n + 1, 'cfg' => array(), 'pages' => array($page));
	}

	pg_test_reference_site(array('designed' => $designed));
	$one_by_one = array();
	foreach (array(1, 2, 3, 4, 5) as $form) {
		$one_by_one += \PgTestReferenceSite\pg_reference_views_read(array($form), true);
	}

	PgTestReferenceSite::$scans = 0;
	pg_assert_same($one_by_one, \PgTestReferenceSite\pg_reference_views_read(array(1, 2, 3, 4, 5), true));
	pg_assert_same(10, PgTestReferenceSite::$scans, 'the index alone');
	pg_assert_same(array(1, 1, 0, 0, 0), array_values(array_map('count', $one_by_one)));
}

function test_a_sign_in_is_offered_only_where_it_could_give_a_choice()
{
	pg_assert_false(pg_reference_behind_sign_in(array()), 'no view anybody may open: drafts, bin, archive');
	pg_assert_false(pg_reference_behind_sign_in(array(pg_test_reference_view(array('filters' => array())))), 'a public view that shows none');

	foreach (array(array('access' => 'logged_in'), array('access' => 'submitter_only'), array('viewable' => false)) as $set) {
		pg_assert_true(pg_reference_behind_sign_in(array(pg_test_reference_view(array('filters' => array())), pg_test_reference_view($set + array('filters' => array())))), json_encode($set));
	}

	pg_assert_true(pg_reference_behind_sign_in(array(pg_test_reference_view(array('filters' => array(array('field' => 'owner', 'dynamic_value' => 'viewer')))))), 'a view of the reader\'s own records');
	pg_assert_same('', pg_reference_sign_in_hint(9, array('AAA' => 'Flat')), 'there is something to choose');
}

function test_a_record_counts_when_any_open_view_shows_it()
{
	$live = pg_test_reference_view(array('filters' => 'live'));
	pg_assert_same('((live))', pg_test_reference_shown(array($live)));
	pg_assert_same('((live) OR (old))', pg_test_reference_shown(array($live, pg_test_reference_view(array('filters' => 'old')))));
	pg_assert_same('((live))', pg_test_reference_shown(array($live, $live)), 'one view on two pages');
	pg_assert_same(null, pg_test_reference_shown(array($live, pg_test_reference_view())), 'a view without filters shows every record');
	pg_assert_same('(0 = 1)', pg_test_reference_shown(array(pg_test_reference_view(array('filters' => 'live', 'viewable' => false)))), 'no page the visitor may open');
}

function test_a_view_behind_a_sign_in_counts_for_who_may_open_it()
{
	$views = array(
		pg_test_reference_view(array('filters' => 'live')),
		pg_test_reference_view(array('access' => 'logged_in', 'filters' => 'members')),
		pg_test_reference_view(array('access' => 'submitter_only')),
	);
	pg_assert_same('((live))', pg_test_reference_shown($views), 'nobody signed in');
	pg_assert_same('((live) OR (members) OR (mine))', pg_test_reference_shown($views, true, 'mine'), 'signed in');

	$views[2]['filters'] = 'new';
	pg_assert_same('((live) OR (members) OR (mine AND new))', pg_test_reference_shown($views, true, 'mine'), 'their own, under its filters');
}

function test_a_stored_choice_stays_a_choice()
{
	$label = function ($code) {
		return $code;
	};
	pg_assert_same(array('AAA' => 'Flat', 'BBB' => 'BBB', 'CCC' => 'CCC'), pg_reference_with_stored(array('AAA' => 'Flat'), array('BBB, AAA', 'CCC', ''), $label));
	pg_assert_same(array('AAA' => 'Flat'), pg_reference_with_stored(array('AAA' => 'Flat'), array(null, array('x')), $label));
}

function test_the_visitor_doors_ask_what_the_visitor_is_shown()
{
	$read = function ($file) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	};
	pg_assert_contains('$collection_kinds = pg_reference_visitor_kinds(', $read('custom_form.php'), 'the send');
	pg_assert_contains('pg_reference_visitor_options(', $read('includes/fn/custom_form.php'), 'the form');
	pg_assert_contains('pg_reference_visitor_kinds(pg_coll_field_kinds((int) $page_id), $stored_answers', $read('edit_submitted_form.php'), 'an edit from a form item view page');
	pg_assert_same(2, substr_count($read('includes/fn/record_edit.php'), '= pg_reference_visitor_options(') + substr_count($read('includes/fn/record_edit.php'), '? pg_reference_visitor_options('), 'record edit in place');
	pg_assert_same(4, preg_match_all('/[=?] pg_reference_visitor_rows_spec\\(/', $read('includes/fn/collection_rows.php')), 'the rows of a record');
	pg_assert_contains('pg_reference_told_loaded(', $read('includes/fn/collections.php'), 'a referenced record printed on a page');

	foreach (array('includes/forms/submitted_form_form.php', 'includes/import/write_record.php', 'includes/api/resources/forms.php') as $panel) {
		pg_assert_false(strpos($read($panel), 'pg_reference_visitor_options('), 'the panel offers every record: ' . $panel);
	}
}

// The list is cut at the newest; what a send or an address names is asked
// for by itself, under the condition the list has.
function test_a_record_older_than_the_list_is_asked_for_by_itself()
{
	$asked = array();
	$offered = function ($codes) use (&$asked) {
		$asked[] = $codes;
		return array_intersect_key(array('OLD' => 'Old flat'), array_flip($codes));
	};
	$list = array('NEW' => 'New flat');

	pg_assert_same(array('NEW' => 'New flat', 'OLD' => 'Old flat'), pg_reference_with_asked($list, 'OLD', $offered));
	pg_assert_same($list, pg_reference_with_asked($list, 'HIDDEN', $offered), 'one the site does not show is no choice');
	pg_assert_same(array('NEW' => 'New flat', 'OLD' => 'Old flat'), pg_reference_with_asked($list, array('NEW, OLD', 'HIDDEN'), $offered), 'several');
	pg_assert_same(array(array('OLD'), array('HIDDEN'), array('OLD', 'HIDDEN')), $asked, 'a listed one is not asked again');

	$asked = array();
	pg_assert_same($list, pg_reference_with_asked($list, array('NEW', '', null, array('x')), $offered));
	pg_assert_same(array(), $asked, 'nothing to ask');
}

function test_every_visitor_door_asks_for_the_value_sent()
{
	$read = function ($file) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	};
	pg_assert_contains(', array(), $liveform);', $read('custom_form.php'), 'the send');
	pg_assert_contains('pg_reference_visitor_kinds(pg_coll_field_kinds((int) $page_id), $stored_answers, $liveform)', $read('edit_submitted_form.php'), 'an edit from a form item view page');
	pg_assert_same(4, preg_match_all('/pg_reference_visitor_rows_spec\\(.*\\$posted\\);?$/m', $read('includes/fn/collection_rows.php')), 'the rows');
	pg_assert_contains('pg_cf_reference_ask($cf_field_map', $read('includes/fn/widgets.php'), 'a value an address gives');
	pg_assert_contains('pg_reference_option_rows(', $read('get_form_item_view.php'), 'the edit form of a form item view page');
}

function test_the_edit_form_of_a_record_page_draws_the_records()
{
	pg_assert_same(
		array(
			array('id' => '5_ref0', 'label' => 'Flat', 'value' => 'AAA', 'default_selected' => 0),
			array('id' => '5_ref1', 'label' => 'House', 'value' => '123', 'default_selected' => 0),
		),
		pg_reference_option_rows(5, array('AAA' => 'Flat', '123' => 'House')));
}
