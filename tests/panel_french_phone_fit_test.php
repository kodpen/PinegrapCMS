<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The rules that keep a panel language with longer words inside its boxes:
 * a toolbar button longer than a phone's row, My calendar's one-line bar and
 * its weekday heads, the module tag of the dashboard's "Next up" card.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function panel_french_phone_fit_test_css($file)
{
	return preg_replace('/\s+/', ' ', (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/' . $file));
}

function test_panel_french_phone_fit_toolbar_button_breaks_its_label()
{
	pg_assert_contains(
		'@media (max-width: 575.98px) { #button_bar > .btn, #button_bar > form > .btn { max-width: 100%; white-space: normal; } }',
		panel_french_phone_fit_test_css('backend.src.css')
	);
}

function test_panel_french_phone_fit_my_calendar()
{
	$css = panel_french_phone_fit_test_css('backend.src.css');
	pg_assert_contains('.ws-mycal-screen .pg-toolbar.ws-bar { column-gap: 2px; }', $css);
	pg_assert_contains('.ws-cal-head > div { padding-inline: .25rem; letter-spacing: 0; text-align: center; white-space: nowrap; }', $css);
}

// "Comptabilité" and "Formulaire" at 11 px, extra bold, need 76 px and the
// tag's own padding.
function test_panel_french_phone_fit_dashboard_queue_tag()
{
	pg_assert_contains('.pg-dash-queue-row { display: grid; grid-template-columns: 5.25rem minmax(0, 1fr) auto;', panel_french_phone_fit_test_css('pg_dash.src.css'));
}
