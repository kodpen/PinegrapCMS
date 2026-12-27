<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the cookie consent helpers in includes/fn/consent.php: reading
 * the pg_consent cookie value, holding a script back for a category, finding
 * the scripts a page holds back on its own, the notice's first view and
 * switches, and the Google Consent Mode default at the top of <head>.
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

// Each answered category comes back with its flag; unanswered ones are absent.
function test_consent_parse_reads_answers()
{
	pg_assert_same(array('analytics' => true, 'marketing' => false), pg_consent_parse('1.a1.m0'), 'both');
	pg_assert_same(array('analytics' => false), pg_consent_parse('1.a0'), 'one answered');
	pg_assert_same(array(), pg_consent_parse('1'), 'decided with no optional category');
}

// Unknown versions, garbage and non-strings are no answer; unknown parts are skipped.
function test_consent_parse_refuses_malformed_values()
{
	foreach (array('', '2.a1', 'a1.m1', 'yes', '1a1', null, array('1.a1'), 1) as $raw) {
		pg_assert_same(array(), pg_consent_parse($raw), var_export($raw, true));
	}

	pg_assert_same(array('marketing' => true), pg_consent_parse('1.x1.a2.m1.a'), 'unknown parts skipped');
}

// Without the setting (constant undefined here) every category is allowed.
function test_consent_allows_everything_when_off()
{
	pg_assert_false(pg_consent_enabled(), 'off in the test runner');
	pg_assert_true(pg_consent_allows('analytics'), 'analytics');
	pg_assert_true(pg_consent_allows('marketing'), 'marketing');
}

// Inline and external scripts become inert; src moves to data-pg-src, an old type goes.
function test_consent_hold_scripts_makes_tags_inert()
{
	$html = '<script async src="https://www.googletagmanager.com/gtag/js?id=G-1"></script>'
		. '<script>gtag(\'js\', new Date());</script>'
		. '<script type="text/javascript" data-src="keep">x()</script>';

	$held = pg_consent_hold_scripts($html, 'analytics');

	pg_assert_same(
		'<script type="text/plain" data-pg-consent="analytics" data-pg-consent-builtin="1" async data-pg-src="https://www.googletagmanager.com/gtag/js?id=G-1"></script>'
		. '<script type="text/plain" data-pg-consent="analytics" data-pg-consent-builtin="1">gtag(\'js\', new Date());</script>'
		. '<script type="text/plain" data-pg-consent="analytics" data-pg-consent-builtin="1" data-src="keep">x()</script>',
		$held
	);

	pg_assert_same($held, pg_consent_hold_scripts($held, 'analytics'), 'holding twice changes nothing');
}

// Tagged scripts are found by category, named or not, each name once; the
// software's own held tags are not among them.
function test_consent_page_services_lists_tagged_scripts()
{
	$content = '<script type="text/plain" data-pg-consent="marketing" data-pg-consent-name="Meta Pixel">a()</script>'
		. "<script data-pg-consent='analytics' type='text/plain' src='x.js'></script>"
		. '<script type="text/plain" data-pg-consent="marketing" data-pg-consent-name="Meta Pixel">b()</script>'
		. '<script type="text/plain" data-pg-consent="marketing" data-pg-consent-name="Tom &amp; Co">c()</script>'
		. '<script type="text/plain" data-pg-consent="other">d()</script>'
		. '<script>e()</script>'
		. pg_consent_hold_scripts('<script src="https://www.googletagmanager.com/gtag/js?id=G-1"></script>', 'analytics');

	pg_assert_same(
		array('analytics' => array(''), 'marketing' => array('Meta Pixel', 'Tom & Co')),
		pg_consent_page_services($content)
	);

	pg_assert_same(array('analytics' => array(), 'marketing' => array()), pg_consent_page_services('<p>none</p>'), 'nothing tagged');
}

// The notice lists a tag whatever the case of its category
// (data-pg-consent="Marketing"), so the script that starts it after consent
// must read the category the same way, or an accepted service never runs.
function test_consent_script_reads_the_category_like_the_notice()
{
	pg_assert_same(array('analytics' => array(), 'marketing' => array('Pixel')), pg_consent_page_services('<script type="text/plain" data-pg-consent="Marketing" data-pg-consent-name="Pixel"></script>'), 'listed');

	$script = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_consent.js');

	pg_assert_contains("(node.getAttribute('data-pg-consent') || '').toLowerCase()", $script, 'started');
}

// A tag commented out in the page never runs and pg_consent.js never finds
// it, so the notice must not ask about it.
function test_consent_page_services_skips_commented_out_scripts()
{
	$content = '<!-- <script type="text/plain" data-pg-consent="marketing" data-pg-consent-name="Meta Pixel">a()</script> -->'
		. "<!--[if lt IE 9]><script type=\"text/plain\" data-pg-consent=\"analytics\" data-pg-consent-name=\"Old\"></script><![endif]-->\n"
		. '<script type="text/plain" data-pg-consent="analytics" data-pg-consent-name="Hotjar">b()</script>';

	pg_assert_same(
		array('analytics' => array('Hotjar'), 'marketing' => array()),
		pg_consent_page_services($content)
	);
}

// A site tag marked for a category but written without type="text/plain"
// ran at once, before any answer, while the notice listed it as a service
// that "starts only if you allow it". The notice holds it the way the site
// should have; a tag already held, a tag of no known category and a plain
// script stay as they are.
function test_consent_holds_marked_scripts_written_to_run()
{
	pg_assert_same(
		'<script type="text/plain" data-pg-consent="marketing" data-pg-consent-name="Pixel" data-pg-src="https://px.example/p.js" async></script>',
		pg_consent_hold_marked('<script data-pg-consent="marketing" data-pg-consent-name="Pixel" src="https://px.example/p.js" async></script>'),
		'external, no type'
	);

	pg_assert_same(
		'<script type="text/plain" data-pg-consent=Analytics>a()</script>',
		pg_consent_hold_marked('<script type="text/javascript" data-pg-consent=Analytics>a()</script>'),
		'inline, a script type, unquoted category'
	);

	foreach (array(
		'<script type="text/plain" data-pg-consent="marketing" src="x.js"></script>',
		"<script type='text/plain' data-pg-consent='analytics'>a()</script>",
		'<script data-pg-consent="other">a()</script>',
		'<script data-pg-consent-name="Pixel">a()</script>',
		'<script src="x.js"></script>',
	) as $tag) {
		pg_assert_same($tag, pg_consent_hold_marked($tag), $tag);
	}

	$page = '<html><head></head><body><script data-pg-consent="marketing" src="https://px.example/p.js"></script></body></html>';

	pg_assert_contains('<script type="text/plain" data-pg-consent="marketing" data-pg-src="https://px.example/p.js"></script>', pg_consent_insert($page, array()), 'held on the page');
}

// A marked module keeps its type for pg_consent.js (data-pg-type): before,
// holding dropped type="module" and the script started as a classic one,
// where its import statements fail. A classic type needs nothing kept.
function test_consent_hold_marked_keeps_a_module_type()
{
	pg_assert_same(
		'<script type="text/plain" data-pg-type="module" data-pg-consent="marketing" data-pg-src="/m.js"></script>',
		pg_consent_hold_marked('<script type="module" data-pg-consent="marketing" src="/m.js"></script>'),
		'module'
	);

	pg_assert_same(
		"<script type=\"text/plain\" data-pg-type=\"module\" data-pg-consent='analytics'>import a from '/a.js';</script>",
		pg_consent_hold_marked("<script data-pg-consent='analytics' type='module'>import a from '/a.js';</script>"),
		'inline module, single quotes'
	);
}

// A marked player (iframe) loaded before any answer and after "Reject all":
// it waits as a marked script does. Its address and its own document are kept
// aside, so the browser has nothing to ask for; its other attributes stay.
function test_consent_holds_marked_players_written_to_load()
{
	$cases = array(
		'address' => array(
			'<iframe data-pg-consent="marketing" data-pg-consent-name="YouTube" src="https://www.youtube.com/embed/a?x=1&amp;y=2" width="560" height="315" title="Video" allow="autoplay; encrypted-media" loading="lazy" allowfullscreen></iframe>',
			'<iframe data-pg-consent="marketing" data-pg-consent-name="YouTube" data-pg-src="https://www.youtube.com/embed/a?x=1&amp;y=2" width="560" height="315" title="Video" allow="autoplay; encrypted-media" loading="lazy" allowfullscreen></iframe>',
		),
		'any case, unquoted' => array(
			"<IFRAME SRC=https://v.example/1/ data-pg-consent=Marketing></IFRAME>",
			'<IFRAME data-pg-src=https://v.example/1/ data-pg-consent="marketing"></IFRAME>',
		),
		'unquoted before a closing slash' => array(
			'<iframe src="/v" data-pg-consent=analytics/></iframe>',
			'<iframe data-pg-src="/v" data-pg-consent="analytics"></iframe>',
		),
		'its own document' => array(
			"<iframe data-pg-consent='analytics' srcdoc='<a href=\"/x\"><img src=\"https://v.example/p.jpg\"></a>' src = '/v'></iframe>",
			"<iframe data-pg-consent=\"analytics\" data-pg-srcdoc='<a href=\"/x\"><img src=\"https://v.example/p.jpg\"></a>' data-pg-src = '/v'></iframe>",
		),
		'over several lines, a title that reads like an attribute' => array(
			"<iframe\n\ttitle=\"a > b src=c\"\n\tsrc=\"/v\"\n\tdata-pg-consent=\"marketing\"\n></iframe>",
			"<iframe\n\ttitle=\"a > b src=c\"\n\tdata-pg-src=\"/v\"\n\tdata-pg-consent=\"marketing\"\n></iframe>",
		),
		'no space between the attributes' => array(
			'<iframe data-pg-consent="marketing"src="/v"></iframe>',
			'<iframe data-pg-consent="marketing"data-pg-src="/v"></iframe>',
		),
		'an address left beside the held one' => array(
			'<iframe src="about:blank" data-pg-consent="marketing" data-pg-src="/v"></iframe>',
			'<iframe data-pg-consent="marketing" data-pg-src="/v"></iframe>',
		),
	);

	foreach ($cases as $label => $case) {
		pg_assert_same($case[1], pg_consent_hold_marked($case[0]), $label);
		pg_assert_same($case[1], pg_consent_hold_marked($case[1]), $label . ': holding twice changes nothing');
	}

	pg_assert_contains(
		'<iframe data-pg-consent="marketing" data-pg-src="/v"></iframe>',
		pg_consent_insert('<html><head></head><body><iframe data-pg-consent="marketing" src="/v"></iframe></body></html>', array()),
		'held on the page'
	);
}

// What nobody marked keeps every byte.
function test_consent_leaves_unmarked_players_as_they_are()
{
	foreach (array(
		'<iframe src="https://www.youtube.com/embed/a" width=560 allowfullscreen></iframe>',
		'<iframe data-pg-consent="other" src="/v"></iframe>',
		'<iframe data-pg-consent-name="YouTube" src="/v"></iframe>',
		'<iframe title=\'data-pg-consent="marketing"\' src="/v"></iframe>',
		'<iframe srcdoc="<p data-pg-consent=\'marketing\'>a</p>" src="/v"></iframe>',
		'<iframe-box data-pg-consent="marketing" src="/v"></iframe-box>',
		'<iframe data-pg-consent="marketing"></iframe>',
		'<iframe data-pg-consent="marketing" title="open src="/v">',
	) as $tag) {
		pg_assert_same($tag, pg_consent_hold_marked($tag), $tag);
	}
}

// One player is held the same way whether its author marked it or the caller
// chose it: the mark is added when the tag has none.
function test_consent_holds_one_player_for_a_category()
{
	pg_assert_same(
		'<iframe data-pg-consent="marketing" data-pg-src="/v" title="a > b" allowfullscreen>',
		pg_consent_hold_player('<iframe src="/v" title="a > b" allowfullscreen>', 'marketing'),
		'unmarked'
	);

	pg_assert_same(
		'<iframe data-pg-src="/v" data-pg-consent="analytics">',
		pg_consent_hold_player('<iframe src="/v" data-pg-consent="other">', 'analytics'),
		'another mark'
	);

	pg_assert_same('<iframe title="a">', pg_consent_hold_player('<iframe title="a">', 'marketing'), 'nothing to load');
}

// The notice asks about a marked player as about a marked script, by the
// same rules, and not about one no visitor's browser meets.
function test_consent_page_services_lists_marked_players()
{
	$content = '<script type="text/plain" data-pg-consent="marketing" data-pg-consent-name="Pixel"></script>'
		. '<iframe title="a > b" data-pg-consent="Marketing" data-pg-consent-name="Tom &amp; Co" src="/1"></iframe>'
		. '<iframe data-pg-consent=marketing data-pg-consent-name=Vimeo src=/2></iframe>'
		. '<iframe data-pg-consent="marketing" data-pg-consent-name="Pixel" src="/3"></iframe>'
		. "<iframe data-pg-consent='analytics' src='/4'></iframe>"
		. '<!-- <iframe data-pg-consent="analytics" data-pg-consent-name="Old" src="/5"></iframe> -->'
		. '<iframe data-pg-consent="other" data-pg-consent-name="Other" src="/6"></iframe>'
		. '<iframe title=\'data-pg-consent="analytics" data-pg-consent-name="Title"\' src="/7"></iframe>'
		. '<iframe data-pg-consent-name="Unmarked" src="/8"></iframe>';

	$expected = array('analytics' => array(''), 'marketing' => array('Pixel', 'Tom & Co', 'Vimeo'));

	pg_assert_same($expected, pg_consent_page_services($content), 'as written');
	pg_assert_same($expected, pg_consent_page_services(pg_consent_hold_marked($content)), 'once held');
}

// The pop-up cookies an older front end wrote with an encoded name
// (software%5Bauto_dialog_<id>%5D, still read by popup_memory()) go with a
// marketing refusal too, as the unencoded ones do.
function test_consent_revokes_the_encoded_pop_up_cookies()
{
	$revoke = pg_consent_revoke_names();

	pg_assert_true(in_array('software%5Bauto_dialog_*', $revoke['marketing'], true), 'encoded per-row cookies by prefix');
}

// A held tag with its category or name unquoted (valid HTML) is listed:
// before, the notice missed it, never asked about its category and the
// script never started.
function test_consent_page_services_reads_unquoted_attributes()
{
	pg_assert_same(
		array('analytics' => array(), 'marketing' => array('Hotjar')),
		pg_consent_page_services('<script type=text/plain data-pg-consent=marketing data-pg-consent-name=Hotjar>a()</script>')
	);
}

// The list the Translations screen takes in is every lang() key the notice
// prints: a key added to the notice and missing here would stay untranslated
// until a visitor happened to see it.
function test_consent_ui_keys_match_the_notice()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/consent.php') . pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/consent_players.php');

	preg_match_all("/lang\\('((?:[^'\\\\]|\\\\.)*)'\\)/", $source, $matches);

	$used = array_values(array_unique(array_map('stripslashes', $matches[1])));
	$listed = pg_consent_ui_keys();

	sort($used);
	sort($listed);

	pg_assert_same($used, $listed);
}

// The cookies the software writes on visitor pages are in the notice's
// list: the view mode a signed-in user gets on every page (get_page.php,
// update_view_page_mode.php) and the language the redirect remembers.
function test_consent_catalogue_lists_the_view_mode_and_language_cookies()
{
	$catalogue = pg_consent_catalogue('<p>page</p>');
	$names = array();

	foreach ($catalogue['necessary'] as $row) {
		$names[] = $row[0];
	}

	pg_assert_true(in_array('software[view_page_mode]', $names, true), 'the view mode of a signed-in user');

	foreach (array('get_page.php', 'update_view_page_mode.php') as $file) {
		pg_assert_contains("setcookie('software[view_page_mode]'", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file . ' still writes it');
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/consent.php');
	$from = strpos($source, 'function pg_consent_catalogue(');
	$section = substr($source, $from, strpos($source, "\n}\n", $from) - $from);

	pg_assert_contains("pg_lang_redirect_enabled()", $section, 'the language cookie only where the redirect writes it');
	pg_assert_contains("array(PG_LANGUAGE_COOKIE, true, lang('", $section, 'the language the visitor chose');
}

// The page cache's marker cookie is listed as necessary, only while the cache
// is on (it is off in the test runner, so the row is absent here).
function test_consent_catalogue_lists_the_page_cache_marker()
{
	$names = array();

	foreach (pg_consent_catalogue('<p>page</p>')['necessary'] as $row) {
		$names[] = $row[0];
	}

	pg_assert_false(in_array(PG_PAGE_CACHE_MARKER, $names, true), 'not while the cache is off');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/consent.php');
	$from = strpos($source, 'function pg_consent_catalogue(');
	$section = substr($source, $from, strpos($source, "
}
", $from) - $from);

	pg_assert_contains('(pg_page_cache_ttl() > 0)', $section, 'only while the cache is on');
	pg_assert_contains("array(PG_PAGE_CACHE_MARKER, true, lang('", $section, 'as a necessary cookie');
	pg_assert_contains("setcookie(PG_PAGE_CACHE_MARKER", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/page_cache.php'), 'page_cache.php still writes it');
}

// On a page in a language with no language file only the cookie window is
// read from the site's translations; the rest of the software's wording
// never is, whatever the request.
function test_consent_only_the_cookie_window_is_translated()
{
	pg_assert_same(null, pg_tr_ui_text('Cancel'), 'a word of the dynamic code block');
	pg_assert_same(null, pg_tr_ui_text('Deactivate Fullscreen Mode'), 'a word of the toolbar');
	pg_assert_true(in_array('Accept all', pg_consent_ui_keys(), true), 'a word of the cookie window is listed');
}

// A page that holds a script of each optional category, so the notice asks
// about both (the test runner has no visitor tracking or Google Analytics).
function consent_test_page_with_categories()
{
	return '<html><head><title>t</title></head><body>'
		. '<script type="text/plain" data-pg-consent="analytics" data-pg-consent-name="Hotjar"></script>'
		. '<script type="text/plain" data-pg-consent="marketing" data-pg-consent-name="Meta Pixel"></script>'
		. '</body></html>';
}

// The buttons of one view of the notice, as (class, action) pairs in order.
// A view runs from its marker to the next view's, the last one to the end.
function consent_test_view_buttons($markup, $view)
{
	$start = strpos($markup, 'data-pg-cc-view="' . $view . '"');

	if ($start === false) {
		return null;
	}

	$end = strpos($markup, 'data-pg-cc-view=', $start + 1);
	$section = substr($markup, $start, (($end === false) ? strlen($markup) : $end) - $start);

	preg_match_all('/<button type="button" class="([^"]*)" data-pg-cc="([^"]+)">/', $section, $buttons, PREG_SET_ORDER);

	return array_map(function ($button) {
		return array($button[1], $button[2]);
	}, $buttons);
}

// Refusing is offered exactly like accepting: the first view has Settings,
// Reject all and Accept all, none of them drawn as the one to press, with
// the two answers in the equal-width row.
function test_consent_notice_offers_refusal_like_acceptance()
{
	$markup = pg_consent_markup(consent_test_page_with_categories());

	pg_assert_same(
		array(array('pg-cc-btn', 'settings'), array('pg-cc-btn', 'reject'), array('pg-cc-btn', 'accept')),
		consent_test_view_buttons($markup, 'intro'),
		'first view'
	);

	pg_assert_contains('<div class="pg-cc-actions pg-cc-choices">', $markup, 'equal-width row');
	pg_assert_contains('>Reject all</button>', $markup, 'reject label');
	pg_assert_contains('>Accept all</button>', $markup, 'accept label');
	pg_assert_contains('data-categories="analytics,marketing"', $markup, 'both categories asked');

	pg_assert_same(
		array(array('pg-cc-btn', 'reject'), array('pg-cc-btn pg-cc-primary', 'save')),
		consent_test_view_buttons($markup, 'prefs'),
		'settings view unchanged'
	);
}

// With only necessary cookies there is nothing to refuse: the first view
// keeps Settings and OK.
function test_consent_notice_without_optional_categories_keeps_ok()
{
	$markup = pg_consent_markup('<html><head></head><body><p>plain</p></body></html>');

	pg_assert_same(
		array(array('pg-cc-btn', 'settings'), array('pg-cc-btn pg-cc-primary', 'accept')),
		consent_test_view_buttons($markup, 'intro')
	);

	pg_assert_false(strpos($markup, 'pg-cc-choices') !== false, 'no answer row');
	pg_assert_contains('data-categories=""', $markup, 'nothing to ask');
}

// No optional category is ticked for the visitor; pg_consent.js turns on
// only what the stored answer allows.
function test_consent_notice_ticks_no_category()
{
	$markup = pg_consent_markup(consent_test_page_with_categories());

	preg_match_all('/<input\b[^>]*class="pg-cc-switch"[^>]*>/', $markup, $switches);

	pg_assert_same(2, count($switches[0]), 'one switch per optional category');

	foreach ($switches[0] as $switch) {
		pg_assert_same(0, preg_match('/\schecked\b/', $switch), $switch);
	}
}

// Statistics decides analytics storage, marketing the three advertising
// types; unanswered and refused are denied.
function test_consent_mode_states_follow_answers()
{
	pg_assert_same(
		array('ad_storage' => 'denied', 'ad_user_data' => 'denied', 'ad_personalization' => 'denied', 'analytics_storage' => 'denied'),
		pg_consent_mode_states(array()),
		'no answer'
	);

	pg_assert_same(
		array('ad_storage' => 'denied', 'ad_user_data' => 'denied', 'ad_personalization' => 'denied', 'analytics_storage' => 'granted'),
		pg_consent_mode_states(pg_consent_parse('1.a1.m0')),
		'statistics only'
	);

	pg_assert_same(
		array('ad_storage' => 'granted', 'ad_user_data' => 'granted', 'ad_personalization' => 'granted', 'analytics_storage' => 'denied'),
		pg_consent_mode_states(array('marketing' => true)),
		'marketing only, statistics unanswered'
	);
}

// The default is a gtag-style command queued on dataLayer; window.gtag is
// not defined by it.
function test_consent_mode_script_queues_the_default()
{
	pg_assert_same(
		'<script data-pg-consent-mode>window.dataLayer=window.dataLayer||[];'
		. '(function(){function gtag(){dataLayer.push(arguments);}'
		. 'gtag("consent","default",{"ad_storage":"denied","ad_user_data":"denied","ad_personalization":"denied","analytics_storage":"granted"});})();</script>',
		pg_consent_mode_script(array('analytics' => true, 'marketing' => false))
	);
}

// The script's update uses the same state names as the default.
function test_consent_mode_states_match_the_script()
{
	$script = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_consent.js');

	foreach (array_keys(pg_consent_mode_states(array())) as $state) {
		pg_assert_contains($state . ':', $script, $state);
	}

	pg_assert_contains("'consent', 'update'", $script, 'sent as an update');
}

// Straight after <head>, or after a character-set <meta> that opens it;
// false without a <head> tag (<header> is not one).
function test_consent_mode_position_opens_the_head()
{
	$page = '<!DOCTYPE html><html><head><title>t</title><script src="a.js"></script></head><body></body></html>';
	pg_assert_same(strpos($page, '<title>'), pg_consent_mode_position($page), 'plain head');

	$page = "<html>\n<HEAD lang=\"tr\">\n    <meta charset=\"utf-8\">\n    <script></script>";
	pg_assert_same(strpos($page, "\n    <script>"), pg_consent_mode_position($page), 'after the charset meta');

	$page = '<head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"><script></script>';
	pg_assert_same(strpos($page, '<script>'), pg_consent_mode_position($page), 'after the http-equiv charset');

	$page = '<head><title>t</title><meta charset="utf-8">';
	pg_assert_same(strlen('<head>'), pg_consent_mode_position($page), 'a later charset meta stays where it is');

	pg_assert_false(pg_consent_mode_position('<html><body><header>x</header></body></html>'), 'no head');
}

// The default runs before every script of the page, Google's included, and
// the notice sits before the last </body>.
function test_consent_insert_puts_the_default_before_any_script()
{
	$page = '<!DOCTYPE html><html><head><meta charset="utf-8">'
		. '<script async src="https://www.googletagmanager.com/gtag/js?id=G-1"></script>'
		. '</head><body><p>x</p></body></html>';

	$result = pg_consent_insert($page, array());
	$default = strpos($result, '<script data-pg-consent-mode>');

	pg_assert_same(strlen('<!DOCTYPE html><html><head><meta charset="utf-8">'), $default, 'top of the head');
	pg_assert_true($default < strpos($result, 'googletagmanager.com'), 'before the Google tag');
	pg_assert_contains('"analytics_storage":"denied"', $result, 'nothing answered, nothing granted');
	pg_assert_same(1, substr_count($result, 'id="pg-cc"'), 'one notice');
	pg_assert_true(strpos($result, 'id="pg-cc"') < strrpos($result, '</body>'), 'notice inside the body');
	pg_assert_same(1, substr_count($result, 'data-pg-consent-mode'), 'one default');
}

// No </body>: not a whole page, left alone. No <head>: the notice only.
function test_consent_insert_needs_a_whole_page()
{
	pg_assert_same('<rss><item/></rss>', pg_consent_insert('<rss><item/></rss>', array()), 'feed');

	$result = pg_consent_insert('<p>fragment</p></body>', array('analytics' => true));

	pg_assert_contains('id="pg-cc"', $result, 'notice');
	pg_assert_false(strpos($result, 'data-pg-consent-mode') !== false, 'no default without a head');
}

// Only a value the notice's script writes is an answer: version 1, known
// letters, each at most once.
function test_consent_answer_valid_is_strict()
{
	foreach (array('1', '1.a1', '1.m0', '1.a1.m0', '1.m1.a0') as $raw) {
		pg_assert_true(pg_consent_answer_valid($raw), $raw);
	}

	foreach (array('', '2.a1', 'a1', '1.', '1.x1', '1.a2', '1.a1.a0', '1.a1.m0.', '1.A1', " 1.a1", null, array('1.a1'), 1) as $raw) {
		pg_assert_false(pg_consent_answer_valid($raw), var_export($raw, true));
	}
}

// A line break after the value is no value the script writes: without the
// D modifier "$" also matched before a final "\n" and the answer was taken.
function test_consent_answer_valid_refuses_a_trailing_line_break()
{
	foreach (array("1\n", "1.a1\n", "1.a1.m0\n") as $raw) {
		pg_assert_false(pg_consent_answer_valid($raw), var_export($raw, true));
		pg_assert_same(null, pg_consent_answer_changes('', $raw), var_export($raw, true));
	}
}

// One row per category whose answer differs from the cookie before it.
function test_consent_answer_changes_lists_what_changed()
{
	pg_assert_same(
		array(
			array('channel' => 'cookie', 'purpose' => 'analytics', 'status' => 'granted'),
			array('channel' => 'cookie', 'purpose' => 'marketing', 'status' => 'granted'),
		),
		pg_consent_answer_changes('', '1.a1.m1'),
		'first answer, accept all'
	);

	pg_assert_same(
		array(array('channel' => 'cookie', 'purpose' => 'marketing', 'status' => 'refused')),
		pg_consent_answer_changes('1.a1.m1', '1.a1.m0'),
		'marketing withdrawn'
	);

	pg_assert_same(
		array(array('channel' => 'cookie', 'purpose' => 'analytics', 'status' => 'refused')),
		pg_consent_answer_changes('garbage', '1.a0'),
		'an unreadable cookie before counts as no answer'
	);

	pg_assert_same(array(), pg_consent_answer_changes('1.a1.m0', '1.m0.a1'), 'same answer, other order');
	pg_assert_same(array(), pg_consent_answer_changes('', '1'), 'nothing optional to answer');
	pg_assert_same(array(), pg_consent_answer_changes('1.a1.m1', '1.a1'), 'a category not in the answer is not a change');
}

// An answer the script could not have written records nothing.
function test_consent_answer_changes_refuses_a_malformed_answer()
{
	foreach (array('', '1.a1.a0', '1.z1', '2.a1', null) as $raw) {
		pg_assert_same(null, pg_consent_answer_changes('', $raw), var_export($raw, true));
	}

	// Longer than any value the script writes: refused before it is split.
	pg_assert_same(null, pg_consent_answer_changes(str_repeat('1.a1', 9), '1.a1'), 'long value before');
	pg_assert_same(null, pg_consent_answer_changes(str_repeat('1.a1', 8 * 1024 * 1024 / 4), '1.a1'), 'very long value before');
	pg_assert_false(pg_consent_answer_valid('1' . str_repeat('.a1', 11)), 'long answer');
	pg_assert_same(array(), pg_consent_answer_changes('1.a1.m1', '1.a1.m1'), 'a value at the usual length');
}

// The endpoint takes posts from the site's own pages only: Sec-Fetch-Site
// when the browser sends it, otherwise the Origin against the host.
function test_consent_answer_same_origin()
{
	pg_assert_true(pg_consent_answer_same_origin(array('HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_HOST' => 'example.com')), 'fetch metadata');
	pg_assert_false(pg_consent_answer_same_origin(array('HTTP_SEC_FETCH_SITE' => 'cross-site', 'HTTP_ORIGIN' => 'https://example.com', 'HTTP_HOST' => 'example.com')), 'cross-site wins over a matching origin');
	pg_assert_false(pg_consent_answer_same_origin(array('HTTP_SEC_FETCH_SITE' => 'same-site', 'HTTP_HOST' => 'example.com')), 'a sibling subdomain');
	pg_assert_true(pg_consent_answer_same_origin(array('HTTP_ORIGIN' => 'https://Example.com', 'HTTP_HOST' => 'example.com')), 'origin, host case');
	pg_assert_true(pg_consent_answer_same_origin(array('HTTP_ORIGIN' => 'http://example.com:8080', 'HTTP_HOST' => 'example.com:8080')), 'origin with a port');
	pg_assert_false(pg_consent_answer_same_origin(array('HTTP_ORIGIN' => 'https://evil.test', 'HTTP_HOST' => 'example.com')), 'other origin');
	pg_assert_false(pg_consent_answer_same_origin(array('HTTP_ORIGIN' => 'https://example.com.evil.test', 'HTTP_HOST' => 'example.com')), 'suffix');
	pg_assert_false(pg_consent_answer_same_origin(array('HTTP_ORIGIN' => 'null', 'HTTP_HOST' => 'example.com')), 'opaque origin');
	pg_assert_false(pg_consent_answer_same_origin(array('HTTP_HOST' => 'example.com')), 'neither header');
	pg_assert_false(pg_consent_answer_same_origin(array('HTTP_ORIGIN' => 'https://example.com')), 'no host');
}

// The notice names the endpoint only when it has something to ask, and the
// script sends the answer from decide(), never the stored answer of a page
// view (consent_js_revoke_test.php runs one).
function test_consent_notice_names_the_answer_endpoint()
{
	pg_assert_contains('/consent_answer.php"', pg_consent_markup(consent_test_page_with_categories()), 'with categories');
	pg_assert_contains(' data-log="', pg_consent_markup(consent_test_page_with_categories()), 'attribute');
	pg_assert_false(strpos(pg_consent_markup('<html><head></head><body></body></html>'), 'data-log=') !== false, 'nothing to ask');

	$script = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_consent.js');
	$decide = substr($script, strpos($script, 'function decide('), 600);

	pg_assert_contains('report(', $decide, 'decide reports');
	// The third is send_unsent(), for an answer given while offline.
	pg_assert_same(3, substr_count($script, 'report('), 'one definition, the call in decide(), the unsent answer');
}

// The endpoint counts per address before it writes and reads the signed-in
// user from initialize_user(), not from the session's user name.
function test_consent_answer_endpoint_throttles_before_writing()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/consent_answer.php');
	$throttle = strpos($source, 'pg_consent_answer_throttled()');

	pg_assert_true($throttle !== false, 'throttled');
	pg_assert_true($throttle < strpos($source, 'pg_consent_log_record('), 'before the write');
	pg_assert_contains('429', $source, 'refused with 429');
	pg_assert_contains('USER_EMAIL_ADDRESS', $source, 'user from initialize_user()');
	pg_assert_false(strpos($source, 'sessionusername') !== false, 'no lookup by user name');
}

function test_consent_ga_tag_id_takes_only_google_tag_ids()
{
	pg_assert_same('G-PG1234ABCD', pg_ga_tag_id(' G-PG1234ABCD '), 'trimmed');
	pg_assert_same('UA-12345678-1', pg_ga_tag_id('UA-12345678-1'), 'the old form');
	pg_assert_same('AW-123456789', pg_ga_tag_id('AW-123456789'));
	pg_assert_same('GT-ABCD1234', pg_ga_tag_id('GT-ABCD1234'));
	pg_assert_same('', pg_ga_tag_id('G-PG"T\'1'), 'a quote breaks the tag');
	pg_assert_same('', pg_ga_tag_id('G-1</script>'));
	pg_assert_same('', pg_ga_tag_id('GTM-ABCD12'), 'a Tag Manager container is no gtag ID');
	pg_assert_same('', pg_ga_tag_id(''));
	pg_assert_same('', pg_ga_tag_id(null));
}

function test_consent_ga_tag_and_analytics_link_are_printed_escaped()
{
	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');
	pg_assert_contains('$google_analytics_tag_id = strtoupper(pg_ga_tag_id(GOOGLE_ANALYTICS_WEB_PROPERTY_ID));', $page);
	pg_assert_false(strpos($page, "' . GOOGLE_ANALYTICS_WEB_PROPERTY_ID . '") !== false, 'the stored ID is never printed raw');

	$save = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/privacy.save.php');
	$write = strpos($save, 'db("UPDATE config');
	$at = strpos($save, "mark_error('tracking_code_duration'");
	pg_assert_true(($at !== false) && ($at < $write), 'tracking_code_duration refused before the write');

	// The tag ID and the analytics address are taken on Google Analytics'
	// page of Connections, each only in its own format (pg_ga_tag_input()).
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/google_analytics.php');
	$taken = pg_ga_tag_input(array('google_analytics_web_property_id' => 'G-1"><script>', 'stats_url' => 'javascript:alert(1)'));
	pg_assert_same(array('google_analytics_web_property_id', 'stats_url'), array_keys($taken['errors']), 'both refused');

	$menu = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/output.php');
	pg_assert_contains('h(STATS_URL)', $menu);
}

// The pop-ups' one cookie and the per-row cookies auto dialogs wrote before
// it are a marketing row of the notice while Auto Dialogs are on, and the
// notice deletes both when marketing is refused.
function test_consent_lists_and_revokes_the_pop_up_cookies()
{
	$row = pg_consent_popup_row();

	pg_assert_same('pg_popup, software[auto_dialog_*]', $row[0], 'the one cookie and the old per-row ones');
	pg_assert_true($row[1], 'listed as cookie names');
	pg_assert_true(in_array($row[2], pg_consent_ui_keys(), true), 'its purpose is in the cookie window\'s wording');

	$revoke = pg_consent_revoke_names();

	pg_assert_true(in_array('pg_popup', $revoke['marketing'], true), 'the one cookie goes with marketing');
	pg_assert_true(in_array('software[auto_dialog_*', $revoke['marketing'], true), 'the per-row cookies go with it, by prefix');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/consent.php');
	$from = strpos($source, 'function pg_consent_catalogue(');
	$section = substr($source, $from, strpos($source, "\n}\n", $from) - $from);

	pg_assert_contains("if (defined('AUTO_DIALOGS') && AUTO_DIALOGS) {\n" . '        $catalogue[\'marketing\'][] = pg_consent_popup_row();', $section, 'a marketing row while Auto Dialogs are on');
}

// An answer over the address's log limit (many visitors behind one carrier
// or office address) records no rows, but a refusal still takes effect:
// before, the 429 skipped the hooks, and a just-completed order's ad rows
// kept the buyer's ids and went out after marketing was refused.
function test_consent_answer_acts_on_a_refusal_over_the_log_limit()
{
	$refusal = array(array('channel' => 'cookie', 'purpose' => 'marketing', 'status' => 'refused'));

	pg_assert_same(true, pg_consent_answer_acts($refusal, 200), 'recorded');
	pg_assert_same(true, pg_consent_answer_acts($refusal, 429), 'over the log limit');

	foreach (array(400, 403, 405, 413) as $status) {
		pg_assert_same(false, pg_consent_answer_acts($refusal, $status), (string) $status);
	}

	pg_assert_same(false, pg_consent_answer_acts(array(), 200), 'no change');
	pg_assert_same(false, pg_consent_answer_acts(null, 200), 'malformed');
}

// Measuring refusing visitors without cookies: the software's Google tag
// runs when statistics are allowed, or when the switch acts and the page
// gets the Consent Mode default; otherwise it waits held, as before.
function test_consent_ga_tag_runs_in_every_combination()
{
	foreach (array(true, false) as $allowed) {
		foreach (array(true, false) as $cookieless) {
			foreach (array(true, false) as $has_default) {
				pg_assert_same($allowed || ($cookieless && $has_default), pg_ga_tag_runs($allowed, $cookieless, $has_default),
					'allowed ' . var_export($allowed, true) . ', switch ' . var_export($cookieless, true) . ', default ' . var_export($has_default, true));
			}
		}
	}

	pg_assert_false(pg_ga_tag_runs(false, true, false), 'a page without <head> keeps the hold: the tag would run as granted');
	pg_assert_false(pg_ga_tag_runs(false, false, true), 'switch off: nothing goes to Google before an answer');
}

function test_consent_ga_cookieless_acts_only_with_the_tag_and_the_notice()
{
	pg_assert_true(pg_ga_cookieless_acts(true, true, 'G-ABC123', true), 'on, with a tag and the notice');
	pg_assert_false(pg_ga_cookieless_acts(false, true, 'G-ABC123', true), 'off by default');
	pg_assert_false(pg_ga_cookieless_acts(true, false, 'G-ABC123', true), 'Google Analytics off');
	pg_assert_false(pg_ga_cookieless_acts(true, true, '', true), 'no valid tag');
	pg_assert_false(pg_ga_cookieless_acts(true, true, 'G-ABC123', false), 'the notice off: the tag already runs for everyone');
}

function test_consent_default_lands_only_with_a_head_before_the_body_end()
{
	pg_assert_true(pg_consent_mode_default_lands('<html><head><title>x</title></head><body>x</body></html>'), 'a whole page');
	pg_assert_false(pg_consent_mode_default_lands('<html><body>x</body></html>'), 'no <head> tag');
	pg_assert_false(pg_consent_mode_default_lands('<html><head></head><p>x</p></html>'), 'no </body>: no notice, no default');
	pg_assert_false(pg_consent_mode_default_lands('<p>x</p></body><head>'), 'a <head> after the last </body>');
	pg_assert_false(pg_consent_default_reaches('<html><head></head><body></body></html>', false), 'not while editing');
}

function test_consent_page_output_unholds_the_tag_only_through_the_switch()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');
	$from = strpos($source, '$google_analytics_tag_id = strtoupper(pg_ga_tag_id(');
	$section = substr($source, $from, strpos($source, '// if the mode is edit', $from) - $from);

	pg_assert_contains("if (!pg_ga_tag_runs(\n                pg_consent_drawn_allows('analytics'),\n                pg_ga_cookieless_active(),\n                pg_consent_default_reaches(\$content, \$mode != 'edit')\n            )) {\n                \$output_google_analytics = pg_consent_hold_scripts(\$output_google_analytics, 'analytics');", $section, 'held unless pg_ga_tag_runs() says it runs');
	pg_assert_true(strpos($section, 'pg_ga_purchase_event(') < strpos($section, 'pg_ga_tag_runs('), 'the purchase event is part of the tag the switch unholds');

	// The page with a default ahead of the unheld tag: denied comes first.
	$page = pg_consent_insert('<html><head><script async src="https://www.googletagmanager.com/gtag/js?id=G-ABC123"></script></head><body><p>x</p></body></html>', array('analytics' => false));
	pg_assert_true(strpos($page, '"analytics_storage":"denied"') < strpos($page, 'googletagmanager.com/gtag/js'), 'the denied default is queued before the tag loads');
}

function test_consent_notice_row_says_what_reaches_google_while_the_switch_is_on()
{
	$off = pg_consent_ga_purpose(false);
	$on = pg_consent_ga_purpose(true);

	pg_assert_same(lang('Google Analytics: tells visits apart to measure how the site is used.'), $off, 'switch off: the row as before');
	pg_assert_contains(lang('If you refuse, Google Analytics still gets a measurement without cookies: your IP address and browser details reach Google, no cookie is set.'), $on, 'switch on: the visitor is told');
	pg_assert_true(in_array('If you refuse, Google Analytics still gets a measurement without cookies: your IP address and browser details reach Google, no cookie is set.', pg_consent_ui_keys(), true), 'a key of the Cookie window group');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/consent.php');
	pg_assert_contains("array('_ga, _ga_*', true, pg_consent_ga_purpose(pg_ga_cookieless_active()))", $source, 'the catalogue row follows the switch');
}

function test_consent_ga_row_only_for_a_tag_the_page_prints()
{
	pg_assert_true(pg_ga_tag_prints(true, 'G-ABC123'), 'on with a Google tag ID');
	pg_assert_true(pg_ga_tag_prints(1, ' G-ABC123 '), 'the stored ID is trimmed like the page trims it');
	pg_assert_false(pg_ga_tag_prints(true, 'GTM-ABC123'), 'a Tag Manager ID prints no tag');
	pg_assert_false(pg_ga_tag_prints(true, ''), 'no ID');
	pg_assert_false(pg_ga_tag_prints(false, 'G-ABC123'), 'Google Analytics off');

	// The notice lists _ga only where get_page_content.php prints the tag.
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/consent.php');
	pg_assert_contains("if (pg_ga_tag_prints(defined('GOOGLE_ANALYTICS') && GOOGLE_ANALYTICS, defined('GOOGLE_ANALYTICS_WEB_PROPERTY_ID') ? GOOGLE_ANALYTICS_WEB_PROPERTY_ID : '')) {", $source, 'the catalogue asks the same test as the page');
}

// On a phone 100vh is the viewport with the browser bar folded away: a long
// Settings view grew under the bar and its title and close button could not
// be reached. The card's height follows the visible viewport (dvh), with vh
// kept before it for browsers without dvh.
function test_consent_card_height_follows_the_visible_viewport()
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/pg_consent.css');

	pg_assert_same(2, preg_match_all('/max-height:\s*calc\(100vh - \d+px\);\s*max-height:\s*calc\(100dvh - \d+px - env\(safe-area-inset-top, 0px\) - env\(safe-area-inset-bottom, 0px\)\);/', $css), 'each max-height of the card has its dvh twin');
}

// On a right-to-left page the notice's text starts on the right and the
// close button's pull goes to its outer side; a fixed left alignment pressed
// the title against the close button.
function test_consent_notice_follows_the_page_direction()
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/pg_consent.css');

	pg_assert_same(0, preg_match('/text-align:\s*left|margin:\s*0 -6px 0 0/', $css), 'no physical left alignment or right pull');
	pg_assert_true(strpos($css, 'text-align: start;') !== false, 'text starts at the page direction');
	pg_assert_true(strpos($css, 'margin-inline-end: -6px;') !== false, 'the close button pulls to its outer side');
}

// The notice follows a larger text size chosen in the browser, and a design
// that makes the root text smaller never shrinks it.
function test_consent_notice_text_follows_the_browser_text_size()
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/pg_consent.css');

	pg_assert_same(0, preg_match('/font-size:\s*[\d.]+(?:px|rem)\s*;/', $css), 'no size bound to one unit');
	preg_match_all('/font-size:\s*max\(([\d.]+)px, ([\d.]+)rem\);/', $css, $sizes, PREG_SET_ORDER);
	pg_assert_true(count($sizes) >= 9, 'the sizes are written with both units');
	foreach ($sizes as $size) {
		pg_assert_same((float) $size[1], round($size[2] * 16, 4), $size[0] . ' is the same size at the default text size');
	}
	pg_assert_contains("    width: 360px;\n    width: max(360px, 22.5rem);\n", $css, 'the card widens with its text');
}
