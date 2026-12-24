<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a help centre whose articles and categories are renamed, moved,
 * taken off the site and brought back: the search without the records that
 * are gone (includes/fn/site_search.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_search.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_old_address.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/support_requests.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/support_forms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function test_help_centre_grows_search_item_record()
{
	pg_assert_same(array('code' => 'ABC123'), pg_search_item_record('help-article?r=ABC123', 'help-article'));
	pg_assert_same(array('name' => 'iade'), pg_search_item_record('help-article/iade', 'help-article'));
	pg_assert_same(array('name' => 'iade'), pg_search_item_record('help-article/Iade', 'help-article'), 'an address reads in any case');
	pg_assert_same(null, pg_search_item_record('help-article', 'help-article'), 'the page itself');
	pg_assert_same(null, pg_search_item_record('calendar-event?id=5', 'calendar-event'), 'an event');
	pg_assert_same(null, pg_search_item_record('help-articles/iade', 'help-article'), 'another page');
	pg_assert_same(null, pg_search_item_record('files/iade.pdf', ''), 'a file');
}

function test_help_centre_grows_search_leaves_gone_records_out()
{
	$items = array(
		array('url' => 'help-article/iade', 'page_id' => 4),
		array('url' => 'help-article/silinen', 'page_id' => 4),
		array('url' => 'help-article?r=GONE', 'page_id' => '4'),
		array('url' => 'help-article?r=LIVE', 'page_id' => 4),
		array('url' => 'blog/silinen', 'page_id' => 9),
		array('url' => 'help-article', 'page_id' => 4),
		array('url' => 'guide.pdf', 'page_id' => 0),
	);
	$kept = pg_search_items_keep_open($items, array(4 => 'help-article'), array(4 => array('codes' => array('LIVE' => true), 'names' => array('iade' => true))));
	pg_assert_same(array('help-article/iade', 'help-article?r=LIVE', 'blog/silinen', 'help-article', 'guide.pdf'), array_column($kept, 'url'));
	pg_assert_same(count($items), count(pg_search_items_keep_open($items, array(), array())), 'no page read, nothing left out');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/site_search.php');
	pg_assert_contains('return pg_search_items_open($items);', $source, 'every index search asks');
	$legacy = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_search_results.php');
	pg_assert_same(2, preg_match_all('/SELECT\s+(?:id,\s+)?page_id,\s+url,/', $legacy), 'the classic page reads the page of each row');
}

// The breadcrumbs of an article in a sub-category: Category leads to the
// category, whose form has no Category but one field naming its parent.
function test_help_centre_grows_path_climbs_through_the_parent()
{
	$field = function ($id, $to, $changes = array()) {
		return array_merge(array('id' => $id, 'page_id' => 7, 'type' => 'pick list', 'multiple' => 0, 'collection_kind' => 'reference', 'reference_page_id' => $to), $changes);
	};
	$parent = array('id' => 3, 'page_id' => 7, 'reference_page_id' => 7);
	pg_assert_same($parent, pg_sw_list_tree_own_field(array($field(2, 9), $field('3', '7'))), 'the field that points into its own form');
	pg_assert_same($parent, pg_sw_list_tree_own_field(array($field(3, 7), $field(4, 7, array('multiple' => 1)), $field(5, 7, array('type' => 'check box')))), 'related records are no parent');
	pg_assert_same(null, pg_sw_list_tree_own_field(array($field(3, 7), $field(4, 7))), 'two of them: nothing says which');
	pg_assert_same(null, pg_sw_list_tree_own_field(array($field(3, 7, array('collection_kind' => '')))), 'no reference');
	pg_assert_same(null, pg_sw_list_tree_own_field(array()), 'no field');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_lists_tree.php');
	pg_assert_contains('(($level > 0) ? _pg_sw_list_tree_own_field($form) : null)', $source, 'the shown record itself is read by the named field only');
}

// An article taken off the site, given a new title and brought back: the
// address in customers' e-mails is the one it left the site with.
function test_help_centre_grows_name_kept_as_a_record_leaves()
{
	$on = array('address_name' => 'iade', 'complete' => 1);
	$off = array('address_name' => 'iade', 'complete' => 0);
	pg_assert_true(pg_record_old_address_leaves($on, $off), 'taken off the site');
	pg_assert_true(pg_record_old_address_leaves($on, array('address_name' => 'geri-gonderme', 'complete' => 0)), 'renamed in the same save');
	pg_assert_false(pg_record_old_address_leaves($off, $off), 'a draft stays a draft');
	pg_assert_false(pg_record_old_address_leaves($off, $on), 'published');
	pg_assert_false(pg_record_old_address_leaves($on, $on), 'still on the site');
	pg_assert_false(pg_record_old_address_leaves(array('address_name' => ' ', 'complete' => 1), $off), 'no name to keep');
	pg_assert_false(pg_record_old_address_leaves(null, $off), 'no state before');

	$revisions = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/record_revisions.php');
	$after = substr($revisions, strpos($revisions, 'function pg_record_revision_after('));
	pg_assert_true(strpos($after, 'pg_record_old_address_taken_off(') < strpos($after, "if (!\$plan['write'])"), 'kept also by a save that only changes the status');
	$list = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php');
	pg_assert_contains('pg_record_old_address_taken_off(', $list, 'the list keeps it for a form that is no collection');
}

// The hourly index run reads an article changed since its row also when the
// row stands at its address name, and moves the row of a renamed one.
function test_help_centre_grows_delta_reads_named_records()
{
	$rows = array('iade' => 100, 'kargo' => 100, 'eski' => 100, 'alinan' => 100, '2024' => 100);
	$live = array(
		array('reference_code' => 'A', 'address_name' => 'iade', 'last_modified_timestamp' => '150'),
		array('reference_code' => 'B', 'address_name' => 'kargo', 'last_modified_timestamp' => '90'),
		array('reference_code' => 'C', 'address_name' => 'alinan', 'last_modified_timestamp' => '90'),
		array('reference_code' => 'E', 'address_name' => '2024', 'last_modified_timestamp' => '101'),
	);
	$old = array(
		array('old_name' => 'eski', 'reference_code' => 'D', 'address_name' => 'yeni'),
		array('old_name' => 'eski', 'reference_code' => 'B', 'address_name' => 'kargo'),
		array('old_name' => 'alinan', 'reference_code' => 'D', 'address_name' => 'yeni'),
	);
	$found = pg_search_index_delta_named($rows, $live, $old);
	pg_assert_same(array('A' => true, 'E' => true, 'D' => true), $found['records'], 'changed after its row, or renamed');
	pg_assert_same(array('eski' => array('reference_code' => 'D', 'address_name' => 'yeni')), $found['moved'], 'the newest holder of the name; a name in use again is not moved');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/site_search.php');
	pg_assert_contains('pg_search_index_delta_records($record_rows, $forms) + pg_search_index_delta_named_targets()', $source, 'the hourly run asks for them');
}

// The articles a form offers on a page in another language: asked in that
// language, and leading to its pages.
function test_help_centre_grows_suggestions_in_the_pages_language()
{
	$found = array('featured' => array(), 'pages' => array(array('title' => 'Return', 'url' => '/help-article/iade', 'excerpt' => '')));
	$rows = pg_article_suggest_rows($found, 5, function ($url) { return '/en' . $url; });
	pg_assert_same('/en/help-article/iade', $rows[0]['url'], 'the address of the language');
	pg_assert_same('/help-article/iade', pg_article_suggest_rows($found, 5)[0]['url'], 'as found without one');

	$endpoint = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/article_suggest.php');
	pg_assert_contains("'pg_article_suggest_address'", $endpoint, 'the endpoint writes them so');
	$form = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
	pg_assert_contains("pg_tr_script_url(\$endpoint . '?folder=' . \$folder)", $form, 'the control asks in the language of its page');
}

// An article linked in the team's answer is a link on the customer's
// request page as well; the customer's own words never are.
function test_help_centre_grows_answer_keeps_its_links()
{
	$html = '<div class="ws-text">Bakın: <a href="https://example.com/help/iade?a=1&amp;b=2" target="_blank">İade <strong>nasıl</strong> yapılır</a>.<br>' . "\n" . 'Teşekkürler</div>';
	pg_assert_same('Bakın: <a href="https://example.com/help/iade?a=1&amp;b=2" target="_blank" rel="noopener noreferrer">İade nasıl yapılır</a>.<br />' . "\n" . 'Teşekkürler',
		pg_support_request_text_html('Bakın: İade nasıl yapılır. Teşekkürler', $html), 'the linked words, the line break once');
	pg_assert_same('Bak (<a href="https://example.com/iade" target="_blank" rel="noopener noreferrer">https://example.com/iade</a>).<br />' . "\n" . '&lt;b&gt;',
		pg_support_request_text_html("Bak (https://example.com/iade).\n<b>", ''), 'an address in a plain answer, everything else escaped');

	pg_assert_same("- bir<br />\n- iki", pg_support_request_text_html('', "<ul><li>bir</li>\n<li>iki</li></ul>"), 'list items follow each other');

	$odd = pg_support_request_text_html('x', '<p><a href="javascript:alert(1)">a</a> <a href="https://e.com/&quot; onclick=&quot;x">b</a> <script>c</script><img src=x onerror=y> ' . "\u{E000}0\u{E001}" . '</p>');
	pg_assert_same('a b  0', $odd, 'no other address and no markup gets through');
	pg_assert_same('https://example.com/iade', pg_support_request_text_html(' https://example.com/iade ', null), 'the customer\'s own mail has no link');
}

// A request sent from an article names it: the form's field stores the
// article's code, which the team cannot read.
function test_help_centre_grows_request_names_the_article()
{
	$rows = array(
		array('form_field_id' => '1', 'data' => 'K4DM5NNPWP'),
		array('form_field_id' => '2', 'data' => 'AAA, GONE'),
		array('form_field_id' => '3', 'data' => 'K4DM5NNPWP, x'),
		array('form_field_id' => '4', 'data' => ''),
	);
	$reference = array('kind' => 'reference', 'reference_page_id' => 9);
	$labels = array('K4DM5NNPWP' => 'İade nasıl yapılır', 'AAA' => 'Kargom nerede');
	$named = pg_support_form_rows_labelled($rows, array(1 => $reference, 2 => $reference, 3 => array('kind' => 'number', 'reference_page_id' => 0), 4 => $reference), function ($kind, $code) use ($labels) {
		return $labels[$code] ?? null;
	});
	pg_assert_same(array('İade nasıl yapılır', 'Kargom nerede, GONE', 'K4DM5NNPWP, x', ''), array_column($named, 'data'));

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/support_forms.php');
	$request = substr($source, strpos($source, 'function pg_support_form_request('));
	pg_assert_true(strpos($request, 'pg_support_form_rows_labelled(') < strpos($request, 'pg_support_form_subject('), 'the subject and the text both name it');
}
