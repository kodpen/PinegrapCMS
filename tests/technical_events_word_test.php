<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One English word, two senses. lang('Events') is the calendar's word
 * ("Veranstaltungen", "Etkinlikler"); what an integration is told about or
 * sends is "Ereignisse", "Olaylar". The screens that mean the second read a
 * key with the sense in brackets and fall back to the plain English word. The
 * other words split the same way are held here too.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function technical_events_word_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

/**
 * How a screen reads a word in one sense: the key with the sense, else the
 * plain word.
 */
function technical_events_word_read($key, $word)
{
	return "(lang(array('string' => '" . $key . "', 'if_known' => true)) ?? lang('" . $word . "'))";
}

function technical_events_word_in($key, $code)
{
	return lang(array('string' => $key, 'language' => $code, 'if_known' => true));
}

// file => how many times the word stands there. A plain lang('Events') beside
// the counted ones is the calendar's word come back.
function test_technical_events_have_their_own_word_on_the_connection_screens()
{
	$places = array(
		'includes/workspace/github_links.php'    => 1,
		'includes/fn/accounting_sync_log.php'    => 1,
		'includes/fn/ad_conversions_log.php'     => 1,
	);

	foreach ($places as $file => $count) {
		$source = technical_events_word_source($file);

		pg_assert_same($count, substr_count($source, technical_events_word_read('Events (technical)', 'Events')), $file . ': the technical word');
		pg_assert_same($count, preg_match_all('/lang\(\s*[\'"]Events?[\'"]\s*\)/', $source), $file . ': no calendar word');
	}
}

// The API, webhook and connection screens hold no calendar, so the plain word
// is wrong in any file of theirs, a new one included. The Events tab of an
// application's drawer still reads it, the one place left out here.
function test_no_integration_screen_uses_the_calendar_word()
{
	$files = array_merge(
		array(PG_FUNCTIONS_DIR . '/api_settings.php', PG_FUNCTIONS_DIR . '/connections.php', PG_FUNCTIONS_DIR . '/view_waf_log.php'),
		glob(PG_FUNCTIONS_DIR . '/includes/api/*.php'),
		glob(PG_FUNCTIONS_DIR . '/includes/api/outbound/*.php'),
		glob(PG_FUNCTIONS_DIR . '/includes/fn/{ad_conversions,accounting_sync,connections,github}*.php', GLOB_BRACE)
	);
	$found = array();

	foreach ($files as $file) {
		if (basename($file) === 'app_drawer_view.php') {
			continue;
		}

		$source = str_replace(technical_events_word_read('Events (technical)', 'Events'), '', (string) file_get_contents($file));

		if (preg_match('/lang\(\s*[\'"](Events?|events?|All events|Any event|New event)[\'"]\s*\)/', $source, $match)) {
			$found[] = basename($file) . ': ' . $match[1];
		}
	}

	pg_assert_true(count($files) > 20, 'the files were found');
	pg_assert_same(array(), $found);
}

function test_the_two_senses_of_events_in_each_language()
{
	$technical = array('tr' => 'Olaylar', 'de' => 'Ereignisse', 'es' => 'Eventos', 'fr' => 'Événements');
	$calendar = array('tr' => 'Etkinlikler', 'de' => 'Veranstaltungen', 'es' => 'Eventos', 'fr' => 'Événements');

	foreach ($technical as $code => $word) {
		pg_assert_same($word, technical_events_word_in('Events (technical)', $code), $code . ': technical');
		pg_assert_same($calendar[$code], technical_events_word_in('Events', $code), $code . ': calendar');
	}

	// English has no wording of its own, so the screens show "Events".
	pg_assert_same(null, technical_events_word_in('Events (technical)', 'en'), 'the bracket is never shown in English');
}

// Every sentence of these screens that speaks of technical events, in the two
// languages that have a word for each sense.
function test_sentences_about_technical_events_do_not_say_the_calendar_word()
{
	$files = array_merge(
		array(PG_FUNCTIONS_DIR . '/api_settings.php', PG_FUNCTIONS_DIR . '/connections.php', PG_FUNCTIONS_DIR . '/includes/workspace/github_links.php'),
		array(PG_FUNCTIONS_DIR . '/includes/api/app_drawer_view.php', PG_FUNCTIONS_DIR . '/includes/api/console_view.php'),
		glob(PG_FUNCTIONS_DIR . '/includes/fn/{ad_conversions,accounting_sync,connections,github}*.php', GLOB_BRACE)
	);
	$checked = 0;
	$found = array();

	foreach ($files as $file) {
		preg_match_all("/(?:lang\(|'string'\s*=>\s*)'((?:[^'\\\\]|\\\\.)*)'/", (string) file_get_contents($file), $matches);

		foreach (array_unique($matches[1]) as $literal) {
			$key = stripslashes($literal);

			// The plain word is only the fallback; a sentence that names a
			// calendar means the calendar's events.
			if (($key === 'Events') || !preg_match('/\bevents?\b/i', $key) || preg_match('/calendar/i', $key)) {
				continue;
			}

			$checked++;

			foreach (array('tr' => '/etkinli[kğ]/iu', 'de' => '/veranstaltung/iu') as $code => $wrong) {
				if (preg_match($wrong, (string) technical_events_word_in($key, $code))) {
					$found[] = $code . ': ' . $key;
				}
			}
		}
	}

	pg_assert_true($checked > 30, 'the sentences were found: ' . $checked);
	pg_assert_same(array(), $found);

	// Two of the Workspace: a flow's event, and the events of a record.
	pg_assert_true(strpos((string) technical_events_word_in('When the event names nobody on the team', 'de'), 'Ereignis') !== false, 'a flow is started by an event');
	pg_assert_same('Datensatz-Ereignisse', technical_events_word_in('Record events', 'de'), 'a name, not "to record events"');
}

// A buyer's purchase is not the accounting's purchase invoice.
function test_a_buyers_purchase_has_its_own_word()
{
	$log = technical_events_word_source('includes/fn/ad_conversions_log.php');
	$settings = technical_events_word_source('includes/fn/ad_conversions.php');

	pg_assert_same(1, substr_count($log, technical_events_word_read('Purchase (by a customer)', 'Purchase')));
	pg_assert_same(1, substr_count($log, "lang('Purchase')"));
	pg_assert_same(0, substr_count($settings, "lang('Purchase')"));
	pg_assert_same(2, substr_count($settings, "pg_ad_conversion_log_event_label('purchase')"));

	pg_assert_same('Satın alma', technical_events_word_in('Purchase (by a customer)', 'tr'));
	pg_assert_same('Kauf', technical_events_word_in('Purchase (by a customer)', 'de'));
	pg_assert_same('Alış', technical_events_word_in('Purchase', 'tr'), 'the invoice direction keeps its word');
	pg_assert_same('Einkauf', technical_events_word_in('Purchase', 'de'), 'the invoice direction keeps its word');
}

// "Answer" is the text; the button that sends it is a verb.
function test_the_answer_button_is_a_verb()
{
	$read = technical_events_word_read('Answer (button)', 'Answer');

	pg_assert_contains('ms-auto">\' . ' . $read . " . '</button>", technical_events_word_source('marketplace_settings.php'));
	pg_assert_same(1, preg_match("/'ci_send'\s+=> " . preg_quote($read, '/') . '/', technical_events_word_source('includes/workspace/status.php')));

	pg_assert_same(
		array('Yanıtla', 'Antworten', 'Responder', 'Répondre'),
		array_map(function ($code) { return technical_events_word_in('Answer (button)', $code); }, array('tr', 'de', 'es', 'fr'))
	);
}

// The offer a customer is sent is no promotion of the shop ("Aktion").
function test_the_offer_to_a_customer_is_no_promotion()
{
	pg_assert_contains('$task(' . technical_events_word_read('Offer (to a customer)', 'Offer') . ',', technical_events_word_source('includes/workspace/templates.php'));
	pg_assert_same('Angebot', technical_events_word_in('Offer (to a customer)', 'de'));
	pg_assert_same('Aktion', technical_events_word_in('Offer', 'de'), 'the shop\'s offers keep their word');
}

// Words that already had the right key: a period starts and ends, a margin of
// money is no outer space, a conversion rate is no set of taxes.
function test_shared_words_with_a_better_key()
{
	$hours = technical_events_word_source('includes/fn/widgets_volunteer_hours.php');
	$flows = technical_events_word_source('includes/workspace/flows.php');

	pg_assert_same(0, preg_match_all("/lang\('(From|To)'\)/", $hours), 'the sender and the recipient of a message');
	pg_assert_same(1, preg_match("/'fl_assist_hours_from'\s+=> lang\('Start'\)/", $flows));
	pg_assert_same(1, preg_match("/'fl_assist_hours_to'\s+=> lang\('End'\)/", $flows));
	pg_assert_contains("pg_figure_grid_cell(lang('Profit margin')", technical_events_word_source('includes/fn/product_insights.php'));

	foreach (array('experiments.php', 'page_experiments.php') as $file) {
		$source = technical_events_word_source($file);

		pg_assert_same(0, substr_count($source, "lang('Rate')"), $file);
		pg_assert_contains("lang('Conversion rate')", $source, $file);
	}
}

// "Erneut versuchen" beside the pill and the order's link is wider than a
// phone: the row's actions take a second line.
function test_the_accounting_cards_actions_wrap_on_a_phone()
{
	pg_assert_contains('<div class="pg-list-row-actions flex-wrap">', technical_events_word_source('includes/fn/accounting_sync_log.php'));
}

// The button that ties a repository to a channel is a verb, "Link" a noun.
function test_the_link_button_of_a_repository_is_a_verb()
{
	pg_assert_contains(technical_events_word_read('Link (button)', 'Link') . ") . '</button>", technical_events_word_source('includes/workspace/github_links.php'));
	pg_assert_same(
		array('Bağla', 'Verknüpfen', 'Vincular', 'Lier'),
		array_map(function ($code) { return technical_events_word_in('Link (button)', $code); }, array('tr', 'de', 'es', 'fr'))
	);
}
