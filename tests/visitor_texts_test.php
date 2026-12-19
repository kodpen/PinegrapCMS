<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pure parts of includes/fn/visitor_texts.php: how a referring
 * address or a user agent is cut and cleaned before it is hashed, the SQL
 * that reads both kinds of visitor row, the joins a query takes for it, and
 * the moment before which an unused value may go.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Nothing to keep for an empty text or a value that is not text at all.
function test_visitor_text_clean_empty_and_non_text()
{
	pg_assert_same('', pg_visitor_text_clean(''));
	pg_assert_same('', pg_visitor_text_clean(null));
	pg_assert_same('', pg_visitor_text_clean(array('x')), 'an array');
	pg_assert_same('42', pg_visitor_text_clean(42));
}

// Cut to the 255 characters of the columns it replaces, counted in
// characters and not bytes, so the hash is of what the list stores.
function test_visitor_text_clean_cuts_to_255_characters()
{
	pg_assert_same(255, mb_strlen(pg_visitor_text_clean(str_repeat('a', 400)), 'UTF-8'));
	pg_assert_same(str_repeat('ç', 255), pg_visitor_text_clean(str_repeat('ç', 300)), 'two-byte characters');
	pg_assert_same('Mozilla/5.0 😀', pg_visitor_text_clean('Mozilla/5.0 😀'), 'a four-byte character stays');
	pg_assert_same('https://www.google.com/', pg_visitor_text_clean('https://www.google.com/'));
}

// Bytes that are not UTF-8 are replaced, so the text the list keeps is the
// one that was hashed.
function test_visitor_text_clean_makes_utf8()
{
	$clean = pg_visitor_text_clean("Agent \xC3\x28 end");

	pg_assert_true(mb_check_encoding($clean, 'UTF-8'), 'valid UTF-8');
	pg_assert_contains('Agent', $clean);
	pg_assert_contains('end', $clean);
}

// No joins for a query that reads neither column; one per column it reads.
function test_visitor_text_joins_follow_the_columns_named()
{
	pg_assert_same('', pg_visitor_text_joins('', 'visitors', true));
	pg_assert_same('', pg_visitor_text_joins('visitors.city, visitors.http_referer', 'visitors', true), 'the plain column needs none');

	$agent = pg_visitor_text_joins("COALESCE(vt_agent.text_value, visitors.user_agent) LIKE '%iPad%'", 'visitors', true);

	pg_assert_same(' LEFT JOIN visitor_texts AS vt_agent ON (vt_agent.text_id = visitors.user_agent_id)', $agent);

	$both = pg_visitor_text_joins('COALESCE(vt_referer.text_value, v.http_referer), COALESCE(vt_agent.text_value, v.user_agent)', 'v', true);

	pg_assert_contains('LEFT JOIN visitor_texts AS vt_referer ON (vt_referer.text_id = v.http_referer_id)', $both);
	pg_assert_contains('LEFT JOIN visitor_texts AS vt_agent ON (vt_agent.text_id = v.user_agent_id)', $both);
}

// A report filter's value is typed by the user and lands in the WHERE the
// joins are looked for in: an alias inside a quoted value is no column read.
// Before the step (a large MyISAM table can stay there) a join would name a
// number column the table does not have, and the report failed to open.
function test_visitor_text_joins_ignore_an_alias_inside_a_value()
{
	$where = "WHERE (visitors.utm_source = 'vt_agent.x') AND (visitors.city LIKE '%vt_referer.%')";

	pg_assert_same('', pg_visitor_text_joins($where, 'visitors', true), 'list ready: no join for a value');
	pg_assert_same('', pg_visitor_text_joins($where, 'visitors', false), 'before the step: no join');
	pg_assert_same('', pg_visitor_text_joins('COALESCE(vt_agent.text_value, visitors.user_agent)', 'visitors', false), 'before the step the list is never joined');

	$sql = pg_visitor_text_joins("COALESCE(vt_referer.text_value, visitors.http_referer) = 'vt_agent.x'", 'visitors', true);

	pg_assert_contains('AS vt_referer', $sql, 'the column read');
	pg_assert_true(strpos($sql, 'vt_agent') === false, 'not the alias in the value');
}

// Without the list (here: no database at all) a column reads itself, as
// before the step; a column the list does not hold always does.
function test_visitor_text_sql_falls_back_to_the_column()
{
	pg_assert_same('visitors.http_referer', pg_visitor_text_sql('http_referer'));
	pg_assert_same('visitors.user_agent', pg_visitor_text_sql('user_agent'));
	pg_assert_same('visitors.utm_term', pg_visitor_text_sql('utm_term'));
	pg_assert_same('', pg_visitor_text_joins(pg_visitor_text_sql('user_agent')));
}

// A value may go once it was last used two days before the oldest visit
// left, or two days ago when there is none; a clock ahead of the database
// never moves the moment past now.
function test_visitor_texts_prune_before()
{
	$now = 1790000000;
	$two_days = 2 * PG_VISITOR_TEXT_REFRESH_SECONDS;

	pg_assert_same(1780000000 - $two_days, pg_visitor_texts_prune_before(1780000000, $now));
	pg_assert_same($now - $two_days, pg_visitor_texts_prune_before(0, $now), 'no visit left');
	pg_assert_same($now - $two_days, pg_visitor_texts_prune_before($now + 5000, $now), 'oldest visit in the future');
	pg_assert_same(0, pg_visitor_texts_prune_before(100, 200), 'never below 0');
}

// The step adds the number columns the module reads.
function test_visitor_texts_step_adds_the_columns_read()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.4.10.php');
	$start = strpos($source, 'function upgrade_2026_4_10_visitor_texts()');

	pg_assert_true($start !== false, 'the step is there');

	$body = substr($source, $start);

	pg_assert_contains("install_create_table('visitor_texts'", $body);

	foreach (pg_visitor_text_columns() as $column => $text) {
		pg_assert_contains("'" . $text['id'] . "'", $body, $column);
	}
}

// The referring address on the visitor screen is visitor input: linked only
// when it is an http or https address, opened without handing the panel tab
// or its address to the other site, and shown as plain text otherwise (an
// app's referrer, a path that would open the panel itself, a script).
function test_visitor_referer_html()
{
	pg_assert_same('-', pg_visitor_referer_html(''));
	pg_assert_same('-', pg_visitor_referer_html(null));

	pg_assert_same('<a class="pg-link-secondary text-break" href="https://www.google.com/" target="_blank" rel="noopener noreferrer">https://www.google.com/</a>', pg_visitor_referer_html('https://www.google.com/'));
	pg_assert_contains('href="HTTP://Example.com/a?b=1&amp;c=&quot;2&quot;"', pg_visitor_referer_html('HTTP://Example.com/a?b=1&c="2"'), 'any case, escaped');

	pg_assert_same('android-app://com.google.android.gm/', pg_visitor_referer_html('android-app://com.google.android.gm/'), 'an app: no empty link');
	pg_assert_same('/pinegrap/view_users.php', pg_visitor_referer_html('/pinegrap/view_users.php'), 'a path on this site');
	pg_assert_same('//evil.example/', pg_visitor_referer_html('//evil.example/'), 'protocol-relative');
	pg_assert_same('javascript:alert(1)', pg_visitor_referer_html('javascript:alert(1)'));
	pg_assert_same('&lt;b&gt;x', pg_visitor_referer_html('<b>x'), 'plain text escaped');
	pg_assert_same('https://a b/', pg_visitor_referer_html('https://a b/'), 'a space is no address');

	$long = 'https://example.com/' . str_repeat('ç', 200);
	$html = pg_visitor_referer_html($long);

	pg_assert_contains('href="' . $long . '"', $html, 'the link keeps the whole address');
	pg_assert_contains('>' . mb_substr($long, 0, 100, 'UTF-8') . '...</a>', $html, 'the text is cut at 100 characters');
}
