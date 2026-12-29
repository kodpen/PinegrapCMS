<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the forms, registrations and comments a visitor meets in a site
 * language that is not the source one: the questions a product asks in the
 * cart are offered for translation (includes/translate/content.php:
 * pg_tr_product_form_segments()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/store.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/content.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/jobs.php');

/**
 * What is read of the forms of a small shop in SQLite, in a process of its
 * own.
 *
 * @return array|null null when this PHP has no SQLite
 */
function second_language_forms_run()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	return pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
$db = new PDO("sqlite::memory:");
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec("CREATE TABLE products (id INTEGER, enabled TEXT, form TEXT, form_name TEXT)");
$db->exec("CREATE TABLE custom_form_pages (page_id INTEGER, form_name TEXT, submit_button_label TEXT, confirmation_message TEXT, return_message TEXT, submitter_email TEXT, submitter_email_subject TEXT, submitter_email_format TEXT, submitter_email_body TEXT)");
$db->exec("CREATE TABLE form_fields (id INTEGER, page_id INTEGER, product_id INTEGER, label TEXT, information TEXT, validation_message TEXT, sort_order INTEGER)");
$db->exec("CREATE TABLE form_field_options (id INTEGER, form_field_id INTEGER, label TEXT)");
$db->exec("INSERT INTO products VALUES (1, \'1\', \'1\', \'Guest details\'), (2, \'0\', \'1\', \'Off sale\'), (3, \'1\', \'0\', \'Asks nothing\')");
$db->exec("INSERT INTO custom_form_pages VALUES (9, \'Contact\', \'\', \'\', \'\', \'0\', \'\', \'html\', \'\')");
$db->exec("INSERT INTO form_fields VALUES (11, 0, 1, \'Shirt size\', \'One per guest\', \'Choose a size\', 1), (12, 0, 2, \'Hidden\', \'\', \'\', 1), (13, 0, 3, \'Unasked\', \'\', \'\', 1), (14, 9, 0, \'Message\', \'\', \'\', 1)");
$db->exec("INSERT INTO form_field_options VALUES (1, 11, \'Small\'), (2, 14, \'Reply\')");
function db_items($sql) { global $db; return $db->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function pg_tr_has_column() { return true; }
function pg_tr_form_mail_body_segments() { return array(); }
function pg_tr_field_segments($field, $text, &$position) { return ($text === "") ? array() : array(array("text" => $text, "field" => $field, "position" => $position++)); }
' . pg_test_function_source('pg_tr_form_owner_segments') . pg_test_function_source('pg_tr_form_field_segments') . pg_test_function_source('pg_tr_product_form_segments') . '
$texts = function ($all) { return array_map(function ($segments) { return array_column($segments, "text"); }, $all); };
echo json_encode(array(
	"products" => $texts(pg_tr_product_form_segments()),
	"positions" => array_column(pg_tr_product_form_segments()[1], "position"),
	"off" => pg_tr_product_form_segments(2),
	"pages" => $texts(pg_tr_form_owner_segments()),
	"page" => $texts(pg_tr_form_owner_segments(9)),
));');
}

function test_second_language_forms_product_questions_are_offered()
{
	pg_assert_true(function_exists('pg_tr_product_form_segments'), 'a product\'s questions are read');

	if (!function_exists('pg_tr_product_form_segments') || (($run = second_language_forms_run()) === null)) {
		return;
	}

	pg_assert_same(array(1 => array('Guest details', 'Shirt size', 'One per guest', 'Choose a size', 'Small')), $run['products'], 'of the products on sale that ask');
	pg_assert_same(array(0, 1, 2, 3, 4), $run['positions']);
	pg_assert_same(array(), $run['off']);
	pg_assert_same(array(9 => array('Contact', 'Message', 'Reply')), $run['pages'], 'the page forms alone');
	pg_assert_same($run['pages'], $run['page']);
}

function test_second_language_forms_product_questions_go_with_their_product()
{
	pg_assert_true(in_array(array('product_form', 7), pg_tr_scope_owners('product:7'), true));
	pg_assert_true(in_array('product_form', pg_tr_owner_groups()['catalog']['types'], true));

	$lines = pg_tr_screen_use_lines(array(array('owner_type' => 'product_form', 'owner_id' => 7)), array('product_form:7' => 'COURSE'));
	pg_assert_contains('COURSE', $lines[0]['label'] ?? '');
	pg_assert_same(array('group' => 'catalog'), $lines[0]['scope'] ?? null);

	foreach (array('add_field.php', 'edit_field.php', 'includes/fn/field_list.php') as $file) {
		pg_assert_contains("pg_tr_owner_auto_saved('product', ", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

function test_second_language_forms_a_label_with_an_ending_is_found()
{
	$de = array('Shirt size' => 'Hemdgröße', 'Guest details' => 'Angaben zum Gast');
	$lookup = function ($text) use ($de) {
		return isset($de[$text]) ? array($de[$text], 'text') : null;
	};

	pg_assert_same('Hemdgröße*', pg_tr_ended_text('Shirt size*', $lookup), 'a required question');
	pg_assert_same('Hemdgröße *', pg_tr_ended_text('Shirt size *', $lookup));
	pg_assert_same('Angaben zum Gast (1 of 2)', pg_tr_ended_text('Guest details (1 of 2)', $lookup), 'a form asked once a piece');
	pg_assert_same('Angaben zum Gast (2 / 2)', pg_tr_ended_text('Guest details (2 / 2)', $lookup), 'in the cart widget');
	pg_assert_same('Angaben zum Gast (1 of 2)', pg_tr_ended_text("Guest details\n   (1 of\n   2)", $lookup), 'a layout breaks the line');
	pg_assert_same(null, pg_tr_ended_text('Guest details (2 for 1)', $lookup), 'an offer is no count');
	pg_assert_same(null, pg_tr_ended_text('Allergies*', $lookup), 'no translation, no half');
	pg_assert_same(null, pg_tr_ended_text('Shirt size', $lookup), 'no ending');
	pg_assert_same(null, pg_tr_ended_text('Shirt size (new)', $lookup), 'words in brackets are the text\'s own');
	pg_assert_same(null, pg_tr_ended_text('*', $lookup));
	pg_assert_contains('pg_tr_ended_text($value', pg_test_function_source('pg_tr_db_text'), 'the page\'s pass asks');
}

function test_second_language_forms_quote_and_withdrawal_pages_translate_names()
{
	$quote = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/cart_quotes.php');
	pg_assert_contains("=> pg_tr_data_text(pg_cart_quote_product_name(", $quote, 'a product on the quote\'s page');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_order_told.php');
	$words = pg_test_function_source('pg_order_view_told_event_words');
	pg_assert_contains("pg_tr_data_text((string) \$event['name'])", $words, 'a reserved event\'s name');
	pg_assert_contains("pg_tr_data_text(trim((string) (\$event['location']", $words, 'and its place');
}

function test_second_language_forms_label_inside_a_sentence()
{
	pg_assert_true(function_exists('pg_comment_label_in_sentence'), 'one rule for the label in a sentence');

	if (!function_exists('pg_comment_label_in_sentence')) {
		return;
	}

	pg_assert_same('Bewertung', pg_comment_label_in_sentence('Bewertung', 'de'), 'a German noun keeps its capital');
	pg_assert_same('ileti', pg_comment_label_in_sentence('İleti', 'tr'));
	pg_assert_same('ısmarlama', pg_comment_label_in_sentence('Ismarlama', 'tr'));
	pg_assert_same('évaluation', pg_comment_label_in_sentence('Évaluation', 'fr'));
	pg_assert_same('review', pg_comment_label_in_sentence('Review', 'en'));

	foreach (array('add_or_remove_watcher.php', 'get_page_content.php', 'comment_own.php', 'add_comment.php', 'get_custom_form_screen_content.php', 'includes/fn/widgets_comments.php', 'includes/fn/widgets_comments_recent.php', 'includes/fn/mail.php', 'includes/fn/activitypub_comments.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains('pg_comment_label_in_sentence(', $source, $file);
		pg_assert_same(0, preg_match('/mb_strtolower\((get_comment_label|\$comment_label|\$label[,)])/', $source), $file . ' writes no label in small letters by itself');
	}
}

function test_second_language_forms_screens_of_the_software_directory_are_finished()
{
	pg_assert_true(function_exists('pg_page_type_screen_page'), 'one way to the site\'s page');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/forms.php');
	pg_assert_contains('return $for_mail ? $output : pg_tr_finalize($output);', $source);

	preg_match_all('/\nfunction (get_[a-z_]+_screen)\([^)]*\)\s*\{(.*?)\n\}/s', $source, $matches, PREG_SET_ORDER);
	$drawn = 0;

	foreach ($matches as $match) {
		// The error screen is finished by output_error(), the welcome is a mail.
		if (in_array($match[1], array('get_error_screen', 'get_affiliate_welcome_screen'), true) || (strpos($match[2], 'pg_page_type_live_row(') === false)) {
			continue;
		}

		$drawn++;
		pg_assert_contains("pg_page_type_screen_page(\$row['page_id']", $match[2], $match[1]);
		pg_assert_false(strpos($match[2], 'get_page_content('), $match[1] . ' sends no page unfinished');
	}

	pg_assert_same(13, $drawn);
	pg_assert_same(2, substr_count($source, ', $system_content, $host !== null)'), 'the two staff mails stay unfinished');
	pg_assert_contains("pg_page_type_screen_page(\$row['page_id'], '', \$for_mail)", $source, 'and the sign-up mail');
}
