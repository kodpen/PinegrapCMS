<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A page converted from a classic page type and opened outside its flow
 * (includes/fn/converted_page.php): the shipping steps without a recipient,
 * set password without a good token, e-mail preferences signed out, a record,
 * event or product page with no item in its address, a record or event that is
 * not there. It answers as the classic page; a page built in the visual designer keeps its widget's own answer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The drawn page is the only row of the site.
class ConvertedPageOnlyRow implements ArrayAccess
{
	private $page;
	public function __construct($page) { $this->page = $page; }
	#[\ReturnTypeWillChange]
	public function offsetExists($query) { return true; }
	#[\ReturnTypeWillChange]
	public function offsetGet($query)
	{
		$item = (strpos((string) $query, 'page_type, page_home, page_folder FROM page') !== false) ? $this->page : null;
		return array('db_value' => null, 'db_values' => array(), 'db_item' => $item, 'db_items' => array());
	}
	#[\ReturnTypeWillChange]
	public function offsetSet($query, $value) {}
	#[\ReturnTypeWillChange]
	public function offsetUnset($query) {}
}

function converted_page_row($type, $home = '')
{
	return array('page_id' => '9', 'page_type' => $type, 'page_home' => $home, 'page_folder' => '3');
}

// What a widget answers on a page of $type: its HTML, or "refused: <words>"
// when the request ends in the error page.
function converted_page_widget($kind, $type, $get = array(), $mode = 'preview')
{
	pg_widget_load('account');
	$tree = json_encode(array('type' => 'root', '_id' => 'r', 'props' => array(), 'children' => array(
		array('type' => 'content', '_id' => 'c', 'props' => array('contentType' => 'paragraph', 'text' => 'Own words'), 'children' => array()),
	)));
	$kept = &pg_db_kept();
	$before = $kept;
	$kept = array('open' => 1, 'answers' => new ConvertedPageOnlyRow(converted_page_row($type))) + $before;
	$prev = pg_sw_render_context(array('email' => false, 'page_id' => 9));
	$throws = pg_error_throws();
	$old = $_GET;
	$session = isset($_SESSION) ? $_SESSION : null;
	pg_error_throws(true);
	pg_sw_item_missing(false);
	pg_sw_item_view_bare(false);
	$_GET = array('page' => 'the-page') + $get;
	try {
		if ($kind === 'form_item_view') return _render_system_widget_form_item_view(5, $tree, 7, array());
		if ($kind === 'calendar_event_view') return _render_system_widget_calendar_event_view($tree, 7, array());
		return call_user_func('_render_system_widget_' . $kind, $tree, 7, array(), $mode);
	} catch (RuntimeException $e) {
		return 'refused: ' . $e->getMessage();
	} finally {
		$_GET = $old;
		$_SESSION = $session;
		pg_error_throws($throws);
		pg_sw_render_context($prev);
		$kept = $before;
	}
}

// The file's functions beside stand-ins for what ends or answers a request.
function converted_page_answer($call, $page, $get = array(), $editor = false)
{
	if (!class_exists('PgTestConvertedPage\Said', false)) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/converted_page.php');
		$source = substr($source, strpos($source, '/**', strpos($source, "if (!defined('PG_FUNCTIONS_DIR'))")));
		$source = str_replace(array('exit();', "require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_link_gone.php');"), array('throw new \RuntimeException("end");', ''), $source);
		eval('namespace PgTestConvertedPage; const PATH = "/"; const SOFTWARE_DIRECTORY = "pinegrap"; const URL_SCHEME = "https://"; const HOSTNAME = "shop.test";'
			. 'class Said { public static $all = array(); public static $page = null; public static $editor = false; }'
			. 'class liveform { public $text = ""; public function __construct($name) {} public function mark_error($field, $text) { $this->text = $text; } public function get_messages() { return "message"; } public function remove() {} }'
			. 'function output_error($text, $code = 0) { Said::$all[] = "error " . $code; throw new \RuntimeException("end"); }'
			. 'function error($text, $code = 0) { Said::$all[] = "said " . $code; return "gone"; }'
			. 'function header($line) { Said::$all[] = $line; }'
			. 'function log_activity($text) {}'
			. 'function check_edit_access($folder) { return Said::$editor; }'
			. 'function pg_page_edit_access($page_id, $folder) { return Said::$editor; }'
			. 'function pg_sw_drawn_page_id() { return 9; }'
			. 'function db_item($query) { return Said::$page; }'
			. 'function pg_tr_script_url($url) { return $url; }'
			. 'function pg_log_lang($text) { return ""; }'
			. 'function pg_sw_submitted_form_visible($form, $access, $page_id) { return $access === "public"; }'
			. 'function pg_calendar_event_occurrence_takes_place($event, $recurrence) { return $recurrence === 0; }'
			. 'function get_request_uri() { return "/prefs"; }'
			. 'function pg_url_without_send_to($url) { return $url; }'
			. 'function pg_sign_in_screen_url($type, $script) { return "/forgot"; }'
			. 'function pg_email_preferences_signature_valid($address, $signature) { return $signature === "good"; }'
			. 'function pg_sw_item_missing($mark = null) { Said::$all[] = "missing"; }'
			. 'function pg_catalog_gone_answer_html($form, $answer) { return $answer; }'
			. 'function pg_catalog_item_gone_link_html($url) { return ""; }'
			. 'function pg_wishlist_widget_shop_url($id) { return ""; }'
			. $source);
	}

	\PgTestConvertedPage\Said::$all = array();
	\PgTestConvertedPage\Said::$page = $page;
	\PgTestConvertedPage\Said::$editor = $editor;
	$old = $_GET;
	$_GET = $get;

	try {
		\PgTestConvertedPage\Said::$all[] = 'answer ' . json_encode(call_user_func_array('PgTestConvertedPage\\' . $call[0], array_slice($call, 1)));
	} catch (\RuntimeException $end) {
		if ($end->getMessage() !== 'end') throw $end;
	} finally {
		$_GET = $old;
	}

	return implode(', ', \PgTestConvertedPage\Said::$all);
}

function test_converted_page_is_told_by_its_own_type()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/converted_page.php');
	pg_assert_true(pg_converted_page_is(converted_page_row('form item view'), 'form_item_view'), 'a converted record page');
	pg_assert_true(pg_converted_page_is(converted_page_row('calendar event view'), 'calendar_event_view'), 'a converted event page');
	pg_assert_true(pg_converted_page_is(converted_page_row('catalog detail'), 'catalog_item_view'), 'a converted product page');
	pg_assert_true(pg_converted_page_is(converted_page_row('set password'), 'set_password'), 'a converted set password page');
	pg_assert_false(pg_converted_page_is(converted_page_row('standard'), 'form_item_view'), 'a built page');
	pg_assert_false(pg_converted_page_is(converted_page_row('form item view'), 'calendar_event_view'), 'an event widget placed on a record page');
	pg_assert_false(pg_converted_page_is(converted_page_row('form item view', 'yes'), 'form_item_view'), 'the home page');
	pg_assert_false(pg_converted_page_is(null, 'form_item_view'), 'no page');
}

function test_converted_shipping_steps_without_a_recipient()
{
	foreach (array('shipping_address_and_arrival' => 'shipping address and arrival', 'shipping_method' => 'shipping method') as $kind => $type) {
		$call = array('pg_converted_shipping_answer', $kind, 'preview');
		pg_assert_same('answer ' . json_encode('<div class="software_' . $kind . '">message</div>'), converted_page_answer($call, converted_page_row($type)), $type . ': the classic message');
		pg_assert_same('answer null', converted_page_answer($call, converted_page_row('standard')), $type . ': a built page draws its own block');
		pg_assert_same('answer null', converted_page_answer($call, converted_page_row($type), array('from' => 'control_panel')), $type . ': opened from the panel');
		pg_assert_same('answer null', converted_page_answer(array('pg_converted_shipping_answer', $kind, 'edit'), converted_page_row($type)), $type . ': the editor');
	}
	foreach (array('address' => 'shipping_address_and_arrival', 'method' => 'shipping_method') as $file => $kind) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_shipping_' . $file . '.php');
		pg_assert_contains("    } else {\n        // A page converted from the classic step says what that step said.\n", $source, $kind . ': only without a recipient');
		pg_assert_contains("pg_converted_shipping_answer('" . $kind . "', \$mode)", $source, $kind . ': asks for its own kind');
	}
}

function test_converted_set_password_without_a_good_token()
{
	pg_assert_contains('refused: ', converted_page_widget('set_password', 'set password', array('k' => 'nope')), 'an unknown token');
	pg_assert_contains('Own words', converted_page_widget('set_password', 'standard'), 'a built page draws its own refusal');
	pg_assert_contains('Own words', converted_page_widget('set_password', 'set password', array(), 'edit'), 'the editor draws the form');

	$page = converted_page_row('set password');
	pg_assert_same('error 0', converted_page_answer(array('pg_converted_set_password_answer', 'missing', '', 'preview'), $page), 'the error page');
	pg_assert_same('answer true', converted_page_answer(array('pg_converted_set_password_answer', 'missing', '', 'preview'), $page, array(), true), 'who edits the page sees the form');
	pg_assert_same('error 0', converted_page_answer(array('pg_converted_set_password_answer', 'expired', '', 'preview'), $page, array(), true), 'an old token is refused to them too');
	pg_assert_same('answer false', converted_page_answer(array('pg_converted_set_password_answer', 'missing', '', 'preview'), converted_page_row('standard')), 'a built page');
}

function test_converted_email_preferences_signed_out()
{
	pg_assert_contains('Own words', converted_page_widget('email_preferences', 'standard'), 'a built page draws its own block');
	pg_assert_contains('if (!$signed_in) {', pg_test_function_source('_render_system_widget_email_preferences'), 'only a visitor who is not signed in');
	pg_assert_contains('pg_converted_email_preferences_answer($link_id, $link_sig, $mode);', pg_test_function_source('_render_system_widget_email_preferences'), 'the widget asks');

	$page = converted_page_row('email preferences');
	$link = base64_encode(str_rot13('ann@example.com'));
	pg_assert_same('Location: https://shop.test/pinegrap/registration_entrance.php?send_to=%2Fprefs', converted_page_answer(array('pg_converted_email_preferences_answer', '', '', 'preview'), $page), 'to sign in');
	pg_assert_same('Location: https://shop.test/pinegrap/registration_entrance.php?send_to=%2Fprefs', converted_page_answer(array('pg_converted_email_preferences_answer', $link, '', 'preview'), $page), 'a link without its signature');
	pg_assert_same('error 0', converted_page_answer(array('pg_converted_email_preferences_answer', $link, 'bad', 'preview'), $page), 'a signature that is not the site\'s');
	pg_assert_same('Location: https://shop.test/pinegrap/email_preferences.php?id=' . urlencode($link) . '&sig=good', converted_page_answer(array('pg_converted_email_preferences_answer', $link, 'good', 'preview'), $page), 'a person with another address by now');
	pg_assert_same('answer null', converted_page_answer(array('pg_converted_email_preferences_answer', '', '', 'preview'), converted_page_row('standard')), 'a built page');
}

function test_converted_item_page_without_an_item()
{
	pg_assert_contains('refused: ', converted_page_widget('calendar_event_view', 'calendar event view'), 'a converted event page');

	foreach (array('form_item_view', 'calendar_event_view') as $kind) {
		pg_assert_false(strpos(converted_page_widget($kind, 'standard'), 'refused: '), $kind . ': a built page is drawn');
		pg_assert_true(pg_sw_item_view_bare(), $kind . ': with noindex');
		pg_assert_false(pg_sw_item_missing(), $kind . ': and 200');
	}

	pg_assert_same('error 404', converted_page_answer(array('pg_converted_bare_item_answer', 'form_item_view'), converted_page_row('form item view')), 'record: 404');
	pg_assert_same('answer null', converted_page_answer(array('pg_converted_bare_item_answer', 'form_item_view'), converted_page_row('form item view'), array(), true), 'record: who edits the page sees it');
	pg_assert_same('error 404', converted_page_answer(array('pg_converted_bare_item_answer', 'calendar_event_view'), converted_page_row('calendar event view')), 'event: 404');
	pg_assert_same('answer null', converted_page_answer(array('pg_converted_bare_item_answer', 'calendar_event_view'), converted_page_row('calendar event view'), array('from' => 'control_panel')), 'event: opened from the panel');
	pg_assert_same('missing, said 404, answer "gone"', converted_page_answer(array('pg_converted_bare_item_answer', 'catalog_item_view'), converted_page_row('catalog detail')), 'product: 404 on the page itself');
	pg_assert_same('answer null', converted_page_answer(array('pg_converted_bare_item_answer', 'catalog_item_view'), converted_page_row('standard')), 'product: a built page');
}

// The words of the error page, through the widget itself.
function test_converted_item_page_names_what_is_not_there()
{
	pg_assert_contains('pg_converted_missing_record_answer($form_row, $access_control);', pg_test_function_source('_render_system_widget_form_item_view'), 'the record widget asks');
	pg_assert_contains('refused: ' . strip_tags(lang('The requested calendar event could not be found. <a href="javascript:history.go(-1)">Go back</a>.')), converted_page_widget('calendar_event_view', 'calendar event view', array('id' => 'nope')), 'an unknown event');

	foreach (array('form_item_view' => array('r' => 'NOPE'), 'calendar_event_view' => array('id' => 'nope')) as $kind => $get) {
		pg_assert_false(strpos(converted_page_widget($kind, 'standard', $get), 'refused: '), $kind . ': a built page is drawn');
		pg_assert_true(pg_sw_item_missing(), $kind . ': with its 404');
	}
	pg_sw_item_missing(false);
}

function test_converted_record_page_with_a_record_it_does_not_show()
{
	$page = converted_page_row('form item view');
	$row = array('id' => '4', 'reference_code' => 'ABC');
	$answer = function ($form_row, $access, $page, $editor = false) {
		return converted_page_answer(array('pg_converted_missing_record_answer', $form_row, $access), $page, array('r' => 'ABC'), $editor);
	};
	pg_assert_same('error 404', $answer(null, 'public', $page), 'not there');
	pg_assert_same('error 404', $answer($row, 'public', $page), 'not Complete: as one that is not there');
	pg_assert_same('error 0', $answer($row, 'submitter_only', $page), 'not for this person: the classic refusal');
	pg_assert_same('answer null', $answer(null, 'public', $page, true), 'who edits the page sees it');
	pg_assert_same('answer null', $answer(null, 'public', converted_page_row('standard')), 'a built page');
}

function test_converted_event_page_with_an_event_it_does_not_show()
{
	$page = converted_page_row('calendar event view');
	foreach (array('not there' => array(false, 0), 'not published' => array(array('published' => '0'), 0), 'a date that does not take place' => array(array('published' => '1'), 9), 'of another calendar' => array(array('published' => '1'), 0)) as $case => $asked) {
		pg_assert_same('error 0', converted_page_answer(array('pg_converted_missing_event_answer', $asked[0], $asked[1]), $page), $case . ': the error page with 200, as classic');
	}
	pg_assert_same('answer null', converted_page_answer(array('pg_converted_missing_event_answer', false, 0), $page, array('from' => 'control_panel')), 'opened from the panel');
	pg_assert_same('answer null', converted_page_answer(array('pg_converted_missing_event_answer', false, 0), converted_page_row('standard')), 'a built page');
}

// The password rules: pale and small on a built page, in the page's own text
// on a converted one.
function test_converted_password_rules_look()
{
	if (!class_exists('PgTestPasswordRules\Said', false)) {
		eval('namespace PgTestPasswordRules; const STRONG_PASSWORD = true;'
			. 'class Said { public static $converted = null; }'
			. 'function defined($name) { return true; } function function_exists($name) { return true; }'
			. 'function get_strong_password_requirements() { return "rules"; }'
			. 'function pg_converted_page($kind, $mode) { return Said::$converted === array($kind, $mode) ? array() : null; }'
			. pg_test_function_source('_pg_acct_password_rules'));
	}
	\PgTestPasswordRules\Said::$converted = array('set_password', 'preview');
	pg_assert_same('<div class="pg-password-rules">rules</div>', \PgTestPasswordRules\_pg_acct_password_rules('set_password', 'preview'), 'converted');
	pg_assert_same('<div class="pg-password-rules small text-muted">rules</div>', \PgTestPasswordRules\_pg_acct_password_rules('change_password', 'preview'), 'built');
	pg_assert_contains("_pg_acct_password_rules('set_password', \$mode)", pg_test_function_source('_render_system_widget_set_password'), 'set password asks for its own kind');
	pg_assert_contains("_pg_acct_password_rules('change_password', \$mode)", pg_test_function_source('_render_system_widget_change_password'), 'change password asks for its own kind');
}

// The note above locked boxes stands before the form, in the classic look.
function test_converted_email_preferences_note()
{
	$source = pg_test_function_source('_render_system_widget_email_preferences');
	pg_assert_contains("if (pg_converted_page('email_preferences', \$mode) !== null) {\n            \$note_above = pg_email_boxes_locked_note(\$viewer['id'], \$locked, \$answers_where === '', 'classic');", $source, 'a converted page');
	pg_assert_contains('return $note_above . _pg_member_apply_tokens(', $source, 'above the form');
}

// The designer's Preview, the SEO pass and an e-mail draw the widget whole.
function test_converted_page_is_drawn_whole_in_the_background()
{
	$seo = pg_seo_rendering();
	pg_seo_rendering(true);
	$html = converted_page_widget('calendar_event_view', 'calendar event view');
	pg_seo_rendering($seo);
	pg_assert_false(strpos($html, 'refused: '), 'the Preview');
}
