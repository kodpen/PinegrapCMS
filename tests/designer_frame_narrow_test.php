<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Page Design Studio's frame on a narrow window
 * (assets/css/style_designer.css): from a 1024 px window the bar's Add Page,
 * Preview and Publish are their icons; on a phone the lines around Undo and
 * Redo go and the status bar's Help is its icon; the shut docked bottom
 * panel is one strip of three headers; the rails carry icons only.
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

// The bodies of every top-level @media block of style_designer.css whose
// query is exactly $query, joined.
function designer_frame_narrow_media($query)
{
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');
	$out = '';
	$head = '@media ' . $query . ' {';
	$at = 0;
	while (($start = strpos($css, $head, $at)) !== false) {
		$i = $start + strlen($head);
		$depth = 1;
		$len = strlen($css);
		while (($i < $len) && ($depth > 0)) {
			if ($css[$i] === '{') {
				$depth++;
			} elseif ($css[$i] === '}') {
				$depth--;
			}
			$i++;
		}
		$out .= substr($css, $start + strlen($head), $i - $start - strlen($head)) . "\n";
		$at = $i;
	}

	return $out;
}

function test_designer_bar_words_go_from_1024()
{
	$at1024 = designer_frame_narrow_media('(max-width: 1024px)');

	foreach (array('.sd-tabs-add-txt', '#sd-preview-menu-btn .sd-preview-txt', '#sd-ajax-save .sd-publish-txt', '#sd-publish-page .sd-publish-txt') as $sel) {
		pg_assert_contains($sel, $at1024, $sel . ' is hidden from a 1024 px window');
	}
}

function test_designer_phone_bar_and_status_bar()
{
	$phone = designer_frame_narrow_media('(max-width: 575.98px)');

	pg_assert_contains('.sd-toolbar-actions .sd-bar-line { display: none; }', $phone, 'no lines around Undo and Redo on a phone');
	pg_assert_contains('#sd-status-shortcuts .sd-status-txt { display: none; }', $phone, 'Help is its icon on a phone');
}

function test_designer_docked_bottom_panel_shut_is_one_strip()
{
	$css = pg_test_css_bundle_text('assets/css/style_designer.min.css');

	pg_assert_true(preg_match('/\.sd-panel-bottom\.sd-docked:not\(\.sd-dock-open\) \.sd-bp-grid \{[^}]*flex-direction: row;[^}]*height: 28px;/', $css) === 1, 'the shut docked panel is one 28 px row');
	pg_assert_contains(".sd-panel-bottom.sd-docked .sd-bp-quad.sd-dock-open .sd-bp-quad-body { display: block; }", $css, 'an open part still shows its body');
}

function test_designer_rails_have_no_label()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	pg_assert_true(strpos($js, 'sd-rail-label') === false, 'the rail draws no vertical word');
}

// In a window lower than its rows (a phone on its side) a fixed menu or box
// of the frame scrolls, so its last row can be reached.
function test_designer_fixed_menus_scroll_in_a_low_window()
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/style_designer.css');
	foreach (array('.sd-tab-popmenu', '.sd-vb-menu', '.sd-fr-overlay') as $part) {
		pg_assert_true((bool) preg_match('/^' . preg_quote($part, '/') . ' \{([^}]*)\}/m', $css, $m), $part);
		pg_assert_contains('position:fixed', str_replace(': ', ':', $m[1]), $part);
		pg_assert_contains('overflow-y:auto', str_replace(': ', ':', $m[1]), $part);
	}
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("menu.style.maxHeight = Math.max(120, window.innerHeight - Math.round(r.bottom + 6) - 8) + 'px';", $js, 'the View menu ends above the window\'s foot');
}

// The phone's page bar wraps where one row does not hold it: in one row
// Preview and Publish stood past the window's edge.
function test_designer_phone_bar_wraps()
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/style_designer.css');
	$at = strpos($css, "@media (max-width: 575.98px) {\n    .sd-toolbar.sd-toolbar-tabs {");
	pg_assert_true($at !== false, 'the phone\'s bar');
	$rule = substr($css, (int) $at, (int) strpos($css, '}', (int) $at) - (int) $at);
	pg_assert_contains('flex-wrap: wrap;', $rule);
}
