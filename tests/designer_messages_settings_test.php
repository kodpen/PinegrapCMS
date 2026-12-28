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
	pg_assert_contains("'<!--pg-messages-placeholder' + set + '-->\\n'", $entry);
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

// A page body holding one Messages node with these props, as the save writes it.
function designer_messages_settings_test_body($props)
{
	$node = array('type' => 'content', 'props' => array('contentType' => 'messages') + $props, 'children' => array());
	return generate_style_code_from_tree(array('type' => 'root', 'props' => array(), 'children' => array($node)), 'x');
}

// The placeholder of such a body, '' when it has none.
function designer_messages_settings_test_marker($props)
{
	return preg_match('/<!--pg-messages-placeholder.*?-->/', designer_messages_settings_test_body($props), $m) ? $m[0] : '';
}

// The saved body of a page holds the placeholder, never the messages pending
// in the session of whoever saves the design, and leaves those where they are.
function test_designer_messages_settings_page_body_keeps_a_placeholder()
{
	$saved = isset($_SESSION) ? $_SESSION : null;
	$session = array('software' => array('liveforms' => array('panel_form' => array(0 => array('notices' => array('Only for the editor'))))));
	$_SESSION = $session;
	$plain = designer_messages_settings_test_body(array());
	$left = $_SESSION;
	if ($saved === null) {
		unset($_SESSION);
	} else {
		$_SESSION = $saved;
	}
	pg_assert_same(false, strpos($plain, 'Only for the editor'), 'the editor\'s own notice is not stored in the page');
	pg_assert_same($session, $left, 'the pending messages stay for the screen they belong to');
	pg_assert_contains('<!--pg-messages-placeholder-->', $plain, 'no setting: the first form');
	pg_assert_same('<!--pg-messages-placeholder:accent:1-->', designer_messages_settings_test_marker(array('alertLook' => 'accent', 'dismissButton' => true)), 'a setting without class or style: the second form');
	pg_assert_same('<!--pg-messages-placeholder-->', designer_messages_settings_test_marker(array('cssClass' => '', 'inlineStyle' => '', '_attrs' => array())));
}

// A class and a style go through the placeholder into every box.
function test_designer_messages_settings_page_body_carries_class_and_style()
{
	$marker = designer_messages_settings_test_marker(array('cssClass' => 'mb-5', 'alertLook' => 'solid',
		'inlineStyle' => 'color:#123456', 'maxWidth' => '300', '_attrs' => array(array('name' => 'style', 'value' => 'content:"-->"'))));
	pg_assert_same(1, preg_match('/^' . pg_messages_marker_pattern() . '$/', $marker), 'the placeholder is one the page reads: ' . $marker);
	$set = pg_messages_marker_settings($marker);
	pg_assert_same('mb-5', $set['class']);
	pg_assert_same('color:#123456;max-width:300px;content:"-->"', $set['style']);
	$boxes = pg_messages_form_alerts(array('email' => array('error' => true, 'error_message' => 'x'), 'notices' => array('y')), $set, $set['class']);
	pg_assert_same(2, count($boxes));
	foreach ($boxes as $box) {
		pg_assert_contains(' text-bg-', $box);
		pg_assert_contains(' mb-5" style="--bs-link-color-rgb:255,255,255;--bs-link-hover-color-rgb:255,255,255;color:#123456;max-width:300px;content:&quot;--&gt;&quot;" role="alert">', $box, 'one style attribute, escaped');
	}
}

// The placeholder stands in HTML that people edit: what it carries is printed
// escaped, and one that cannot be read is the plain alert.
function test_designer_messages_settings_marker_is_untrusted()
{
	$with = function ($data) {
		return '<!--pg-messages-placeholder::0:' . base64_encode(is_string($data) ? $data : json_encode($data)) . '-->';
	};
	$set = pg_messages_marker_settings($with(array('class' => '"><script>x</script><?php y ?>', 'style' => 'a:b" onclick="z"><cregion>c</cregion><!--pg-custom-php:eA==-->')));
	$html = pg_messages_alert_html('notice', '', $set, $set['class']);
	pg_assert_same(false, strpos($html, '<script'), 'no tag from the class');
	pg_assert_same(false, strpos($html, '<?'), 'no PHP open tag');
	pg_assert_same(false, strpos($html, '<cregion'), 'no region tag');
	pg_assert_same(false, strpos($html, '<!--pg-'), 'no marker');
	pg_assert_same(false, strpos($html, '" onclick="'), 'no attribute of its own');
	$plain = array('look' => '', 'dismiss' => false);
	pg_assert_same($plain, pg_messages_marker_settings($with('not json')));
	pg_assert_same($plain, pg_messages_marker_settings($with('"text"')));
	pg_assert_same($plain, pg_messages_marker_settings($with(array('class' => array('x'), 'style' => 5))));
	pg_assert_same($plain, pg_messages_marker_settings('<!--pg-messages-placeholder::0:=-->'));
	pg_assert_same($plain, pg_messages_marker_settings('<!--pg-messages-placeholder::0:%%-->'));
	pg_assert_same(0, preg_match('/' . pg_messages_marker_pattern() . '/', '<!--pg-messages-placeholder::0:"x-->'), 'only base64 is part of the placeholder');
}

// Inside a widget the node's style reaches the box as well, as on the canvas.
function test_designer_messages_settings_widget_node_style()
{
	$saved = isset($_SESSION) ? $_SESSION : null;
	$_SESSION = array('software' => array('liveforms' => array('login' => array(0 => array('notices' => array('Hello'))))));
	$html = _render_tree_node(array('type' => 'content', 'props' => array('contentType' => 'messages', 'formName' => 'login',
		'cssClass' => 'mb-5', 'inlineStyle' => 'color:red;'), 'children' => array()), 0);
	if ($saved === null) {
		unset($_SESSION);
	} else {
		$_SESSION = $saved;
	}
	pg_assert_contains(' show mb-5" style="color:red" role="alert">', $html);
}

// The page fills the placeholder with the class it carries, and holds the
// messages back where nobody reads them.
function test_designer_messages_settings_page_reader()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');
	pg_assert_contains("pg_messages_form_alerts(\$lf_data, \$pg_messages_set, isset(\$pg_messages_set['class']) ? \$pg_messages_set['class'] : '')", $source);
	pg_assert_same(3, substr_count($source, 'pg_messages_marker_pattern()'), 'one pattern finds, fills and removes');
	$at = strpos($source, 'Messages placeholder expansion');
	pg_assert_contains('!pg_sw_messages_held_back()', substr($source, $at, 1500), 'not in the Preview or the SEO pass');
	pg_assert_contains('UPDATE_SEARCH_INDEX', substr($source, $at, 1500), 'not in the search index');
}

// The editor's HTML holds the placeholder the server writes, byte for byte.
function test_designer_messages_settings_marker_twin()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return;
	}
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$script = "function _sdT(s) { return s; }\n";
	foreach (array('_sdUniqueClasses', 'getNodeExtraClasses', 'getNodeExtraStyle', '_sdSizingValue', '_sdCssLen', '_sdRatioCss', '_sdNodeStyle', '_sdFontFamilyCss', '_sdUserAttrValue') as $name) {
		$at = strpos($js, '    function ' . $name . '(');
		if (!pg_assert_true($at !== false, 'the designer has ' . $name . '()')) {
			return;
		}
		$script .= substr($js, $at, strpos($js, "\n    }\n", $at) + 7 - $at);
	}
	$at = strpos($js, "        messages: {\n");
	$script .= 'var CONTENT = {' . substr($js, $at, strpos($js, "        breadcrumb: {\n", $at) - $at) . "};\n";

	$cases = array(
		array(),
		array('dismissButton' => true),
		array('alertLook' => 'solid'),
		array('cssClass' => 'mb-5'),
		array('inlineStyle' => 'color:red; '),
		array('cssClass' => 'a "b" <c> --> /é ğ', 'inlineStyle' => 'background:url("/x.png")', 'fontFamily' => 'IBM Plex Mono', 'alertLook' => 'accent'),
		array('cssClass' => 'mb-5 focus-ring', 'focusRing' => true, 'width' => '50%', 'maxWidth' => '300', '_attrs' => array(array('name' => 'style', 'value' => ' color:blue;'))),
	);
	$script .= 'console.log(JSON.stringify(' . json_encode($cases) . '.map(function (p) { return CONTENT.messages.toHTML(Array.isArray(p) ? {} : p, ""); })));';
	$file = tempnam(sys_get_temp_dir(), 'pgmessages');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", array_slice($out, 0, 8)));
	$drawn = json_decode(implode("\n", $out), true);
	foreach ($cases as $i => $props) {
		pg_assert_same(designer_messages_settings_test_marker($props) . "\n", isset($drawn[$i]) ? $drawn[$i] : null, 'case ' . $i);
	}
}
