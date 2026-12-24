<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Messages node's settings (includes/fn/designer_messages.php):
 * the alert look and the dismiss button, the page-level placeholder that
 * carries them, the unchanged output of a node with neither set, and the
 * editor's twin in assets/js/style_designer.src.js.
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

// With no setting the box is the one liveform::output_errors() prints, so a
// published page keeps its output.
function test_designer_messages_settings_default_output_unchanged()
{
	$html = pg_messages_alert_html('error', '<p class="error">Wrong code</p>', pg_messages_settings(array()), 'mt-2');
	pg_assert_same(
		'<div class="software_error alert alert-danger alert-dismissible show mt-2" role="alert">'
		. '<button type="button" style="display:none;" class="btn-close no-popover" data-bs-dismiss="alert" aria-label="' . h(lang('Close')) . '"></button>'
		. '<h5 class="alert-heading description">' . lang('An error occurred') . ':</h5>'
		. '<p class="error">Wrong code</p></div>',
		$html
	);
	$notice = pg_messages_alert_html('notice', '<p class="notice">Saved</p>');
	pg_assert_contains('class="software_notice alert alert-success alert-dismissible show" role="alert"', $notice);
	pg_assert_same(false, strpos($notice, 'alert-heading'), 'a notice has no heading');
	pg_assert_contains('class="software_warning alert alert-warning alert-dismissible show"', pg_messages_alert_html('warning', ''));
}

function test_designer_messages_settings_looks_and_button()
{
	$accent = pg_messages_alert_html('error', '', array('look' => 'accent', 'dismiss' => false));
	pg_assert_contains('alert-dismissible show border-0 border-start border-4 border-danger"', $accent);
	$solid = pg_messages_alert_html('notice', '', array('look' => 'solid', 'dismiss' => true));
	pg_assert_contains('show text-bg-success"', $solid);
	pg_assert_contains('<button type="button" class="btn-close no-popover btn-close-white" data-bs-dismiss="alert"', $solid, 'shown, white on a filled box');
	$solid_warning = pg_messages_alert_html('warning', '', array('look' => 'solid', 'dismiss' => true));
	pg_assert_same(false, strpos($solid_warning, 'btn-close-white'), 'the yellow box keeps the dark button');
	pg_assert_contains('show py-2 small"', pg_messages_alert_html('notice', '', array('look' => 'compact')));
	pg_assert_contains('alert-dismissible show"', pg_messages_alert_html('notice', '', array('look' => 'bogus" onclick="x')), 'an unknown look is the standard one');
	pg_assert_contains('mt-2 &quot;x"', pg_messages_alert_html('notice', '', array(), 'mt-2 "x'), 'the CSS class is escaped');
}

function test_designer_messages_settings_from_props()
{
	pg_assert_same(array('look' => '', 'dismiss' => false), pg_messages_settings(null));
	pg_assert_same(array('look' => 'solid', 'dismiss' => true), pg_messages_settings(array('alertLook' => 'solid', 'dismissButton' => true)));
	pg_assert_same(array('look' => '', 'dismiss' => false), pg_messages_settings(array('alertLook' => array('x'), 'dismissButton' => '')));
}

function test_designer_messages_settings_marker()
{
	pg_assert_same(array('look' => '', 'dismiss' => false), pg_messages_marker_settings('<!--pg-messages-placeholder-->'));
	pg_assert_same(array('look' => 'accent', 'dismiss' => true), pg_messages_marker_settings('<!--pg-messages-placeholder:accent:1-->'));
	pg_assert_same(array('look' => '', 'dismiss' => true), pg_messages_marker_settings('<!--pg-messages-placeholder::1-->'));
	pg_assert_same(array('look' => '', 'dismiss' => false), pg_messages_marker_settings('<!--pg-messages-placeholder:evil:0-->'));
	pg_assert_same(array('look' => '', 'dismiss' => false), pg_messages_marker_settings('<!--pg-other-->'));
}

// A widget's Messages node carries its settings into the boxes it prints.
function test_designer_messages_settings_tree_node()
{
	$saved = isset($_SESSION) ? $_SESSION : null;
	$_SESSION = array('software' => array('liveforms' => array(
		'login' => array(0 => array('email' => array('error' => true, 'error_message' => 'Enter your e-mail'))),
	)));
	$node = array('type' => 'content', 'props' => array('contentType' => 'messages', 'cssClass' => '', 'formName' => 'login',
		'alertLook' => 'accent', 'dismissButton' => true), 'children' => array());
	$html = _render_tree_node($node, 0);
	pg_assert_contains('alert-danger alert-dismissible show border-0 border-start border-4 border-danger"', $html);
	pg_assert_contains('<button type="button" class="btn-close no-popover" data-bs-dismiss="alert"', $html);
	pg_assert_contains('Enter your e-mail', $html);
	if ($saved === null) {
		unset($_SESSION);
	} else {
		$_SESSION = $saved;
	}
}

// The editor's content registry knows the same looks and writes the
// placeholder the server reads.
function test_designer_messages_settings_editor_twin()
{
	$js = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$at = strpos($js, "        messages: {\n");
	pg_assert_true($at !== false, 'messages entry found');
	$entry = substr($js, $at, strpos($js, "        breadcrumb: {\n", $at) - $at);
	pg_assert_contains("looks: ['', 'accent', 'solid', 'compact']", $entry);
	pg_assert_contains("defaultProps: { cssClass: '', alertLook: '', dismissButton: false }", $entry);
	pg_assert_contains("' border-0 border-start border-4 border-' + colour", $entry);
	pg_assert_contains("'<!--pg-messages-placeholder:' + look + ':' + (p.dismissButton ? '1' : '0') + '-->", $entry);
	pg_assert_contains("return pad + '<!--pg-messages-placeholder-->\\n';", $entry, 'no setting: the old placeholder');
}

// One liveform index's boxes (pg_messages_form_alerts()): errors first, then
// notices, then warnings, each kind in one box, in the node's settings.
function test_designer_messages_settings_form_alerts_mixed_kinds()
{
	$boxes = pg_messages_form_alerts(array(
		'email'    => array('error' => true, 'error_message' => 'Enter your e-mail'),
		'name'     => array('error' => false, 'error_message' => ''),
		'notices'  => array('Saved', 'Sent'),
		'warnings' => array('Check the <a href="#email">e-mail</a>'),
	), array('look' => 'compact', 'dismiss' => false), 'mt-2');
	pg_assert_same(3, count($boxes));
	pg_assert_contains('software_error alert alert-danger alert-dismissible show py-2 small mt-2"', $boxes[0]);
	pg_assert_contains('<p class="error mb-0">Enter your e-mail</p>', $boxes[0]);
	pg_assert_contains('<p class="notice">Saved</p><p class="notice mb-0">Sent</p></div>', $boxes[1], 'no space under the last line');
	pg_assert_contains('<p class="warning mb-0">Check the <a href="#email">e-mail</a></p>', $boxes[2], 'a field link stays a link');
	pg_assert_same(array(), pg_messages_form_alerts(null));
	pg_assert_same(array(), pg_messages_form_alerts(array('notices' => array('', array('x')), 'warnings' => 'x')), 'empty or broken lines draw no box');
}

// A field marked without a sentence of its own (change_password.php marks
// new_password_verify so) still shows the error box with its heading, as
// liveform::output_errors() does; before, the node printed nothing and the
// visitor saw the form come back with no reason.
function test_designer_messages_settings_form_alerts_marked_without_sentence()
{
	$boxes = pg_messages_form_alerts(array('new_password_verify' => array('error' => true, 'error_message' => '')));
	pg_assert_same(1, count($boxes));
	pg_assert_contains(lang('An error occurred') . ':</h5></div>', $boxes[0]);
}

// Two fields failing in the same words are read once, at page level too
// (the placeholder printed the sentence twice).
function test_designer_messages_settings_form_alerts_same_sentence_once()
{
	$boxes = pg_messages_form_alerts(array(
		'billing_first_name'  => array('error' => true, 'error_message' => 'First name is required.'),
		'shipping_first_name' => array('error' => true, 'error_message' => 'First name is required.'),
	));
	pg_assert_same(1, substr_count($boxes[0], 'First name is required.'));
}

// A message is printed through pg_defuse_page_message(): a region tag or a
// placeholder inside it stays text, so a message cannot pull a region or
// the messages themselves into the page.
function test_designer_messages_settings_form_alerts_defused()
{
	$boxes = pg_messages_form_alerts(array('notices' => array('<cregion>x</cregion> <!--pg-messages-placeholder-->')));
	pg_assert_contains('&lt;cregion>', $boxes[0]);
	pg_assert_same(false, strpos($boxes[0], '<!--pg-messages-placeholder'), 'the placeholder is broken');
}

// A link inside a filled box takes the box's text colour: the theme's blue
// link on the red or green fill could hardly be read.
function test_designer_messages_settings_solid_link_colour()
{
	pg_assert_contains('style="--bs-link-color-rgb:255,255,255;--bs-link-hover-color-rgb:255,255,255;"', pg_messages_alert_html('error', '', array('look' => 'solid')));
	pg_assert_contains('style="--bs-link-color-rgb:0,0,0;--bs-link-hover-color-rgb:0,0,0;"', pg_messages_alert_html('warning', '', array('look' => 'solid')));
	pg_assert_same(false, strpos(pg_messages_alert_html('error', '', array('look' => 'accent')), '--bs-link-color-rgb'), 'only the filled look');
}

// Both places that print the node build their boxes with the same function.
function test_designer_messages_settings_one_builder()
{
	pg_assert_contains('pg_messages_form_alerts(', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/designer.php'));
	pg_assert_contains('pg_messages_form_alerts(', pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php'));
}

// A paragraph's bottom margin under the last line is an empty strip in the
// box: it has none, whatever the kind; the lines above keep their space.
function test_designer_messages_settings_no_strip_under_the_last_line()
{
	$boxes = pg_messages_form_alerts(array(
		'email'    => array('error' => true, 'error_message' => 'Enter your e-mail'),
		'phone'    => array('error' => true, 'error_message' => 'Enter your phone'),
		'notices'  => array('Sign in to see your order', ''),
		'warnings' => array('Read <p class="warning">this</p>'),
	));

	pg_assert_contains('<p class="error">Enter your e-mail</p><p class="error mb-0">Enter your phone</p></div>', $boxes[0]);
	pg_assert_contains('<p class="notice mb-0">Sign in to see your order</p></div>', $boxes[1]);
	pg_assert_contains('<p class="warning mb-0">Read <p class="warning">this</p></p></div>', $boxes[2], 'the line itself, not markup inside it');

	$js = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("'<p class=\"error mb-0\">' + esc(_sdT('Sample error", $js, 'the canvas draws the same box');
}
