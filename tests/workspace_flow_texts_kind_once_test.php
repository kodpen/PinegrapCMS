<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the texts of the ready flow setups (ws_flow_quick_recipes()) and
 * templates (ws_flow_templates()) with the kind's word in place of
 * {{record_title}} ("an invoice", ws_events_title_word()), as a run writes
 * them for an owner who may not read the record: the text does not say the
 * kind a second time, for any kind of record that can start it, in any
 * language of the panel.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_flow_templates_usable_test.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Event => the kind of its record, from the catalogue's source.
function flow_kind_once_test_events()
{
	preg_match_all("/'([a-z_.]+)'(?:\]\s*=|\s*=>)\s*array\('label'[^\n]*?'record'\s*=>\s*'([a-z_]+)'/", pg_test_function_source('ws_events_catalog'), $found);

	return array_combine($found[1], $found[2]);
}

// Every text naming the record, at any depth of a box's settings and of
// the boxes it holds.
function flow_kind_once_test_texts($value)
{
	if (is_string($value)) {
		return (strpos($value, '{{record_title}}') !== false) ? array($value) : array();
	}

	$out = array();

	foreach (is_array($value) ? $value : array() as $inner) {
		$out = array_merge($out, flow_kind_once_test_texts($inner));
	}

	return $out;
}

// Setup or template => its texts and the events that can start it.
function flow_kind_once_test_all($language)
{
	return pg_tr_hold_language($language, function () use ($language) {
		$out = array();

		foreach (ws_flow_quick_recipes(array('me' => 5, 'site_language' => $language)) as $recipe) {
			$events = in_array('record', $recipe['fits'], true) ? array_keys(flow_kind_once_test_events()) : array();

			foreach ($recipe['fits'] as $fit) {
				if (strpos($fit, 'event:') === 0) {
					$events[] = substr($fit, 6);
				}
			}

			$out['setup ' . $recipe['key']] = array(flow_kind_once_test_texts($recipe['steps']), $events);
		}

		foreach (ws_flow_templates(array('site_language' => $language) + ws_flow_templates_usable_test_fill()) as $template) {
			$events = array();

			foreach ($template['graph']['nodes'] as $node) {
				if ($node['kind'] === 'event') {
					$events[] = (string) $node['config']['event'];
				}
			}

			$out['template ' . $template['key']] = array(flow_kind_once_test_texts($template['graph']['nodes']), $events);
		}

		return $out;
	});
}

// The noun of a kind's word: its last word, in Turkish without the ending
// of a compound ("onay isteği"); French and Spanish have it after the
// article ("un devis de panier").
function flow_kind_once_test_noun($word, $language)
{
	$words = explode(' ', mb_strtolower($word));
	$noun = in_array($language, array('fr', 'es'), true) ? $words[1] : end($words);

	return ($language === 'tr') ? preg_replace('/(?<=\pL{4})(ği|ğı|si|sı|i|ı)$/u', '', $noun) : $noun;
}

// The kind said in what the text says beside the record, or ''.
function flow_kind_once_test_said_twice($text, $word, $language)
{
	$beside = mb_strtolower(preg_replace('/\{\{[^}]*\}\}/', ' ', $text));
	$noun = flow_kind_once_test_noun($word, $language);

	return (preg_match('/(?<!\pL)' . preg_quote($noun, '/') . '/u', $beside) === 1) ? $noun : '';
}

function flow_kind_once_test_walk($language)
{
	$kinds = flow_kind_once_test_events();
	$walked = 0;

	foreach (flow_kind_once_test_all($language) as $name => $made) {
		foreach ($made[0] as $text) {
			pg_assert_true((bool) $made[1], $name . ' names the record of an event');

			foreach (array_unique($made[1]) as $event) {
				$word = pg_tr_hold_language($language, function () use ($event, $kinds) {
					return ws_events_title_word($event, '', $kinds[$event] ?? '');
				});

				$walked++;
				pg_assert_same('', flow_kind_once_test_said_twice($text, $word, $language), $language . ', ' . $name . ', ' . $event . ': ' . str_replace('{{record_title}}', $word, $text));

				// "von eine Bestellung": the word takes no case.
				if ($language === 'de') {
					pg_assert_same(0, preg_match('/\b(von|mit|wegen|bei|aus|zu|nach) eine? |\b(an|für|um) ein (Kontakt|Kalendertermin|Kanal)\b|\bein (Kontakt|Kalendertermin|Kanal)\b[^.:?]* \pL+en\b/u', str_replace('{{record_title}}', $word, $text)), $name . ', ' . $event . ' in German: ' . str_replace('{{record_title}}', $word, $text));
				}
			}
		}
	}

	pg_assert_true($walked > 100, 'the setups and the templates were walked: ' . $walked);
}

function test_flow_texts_kind_once_english() { flow_kind_once_test_walk('en'); }
function test_flow_texts_kind_once_turkish() { flow_kind_once_test_walk('tr'); }
function test_flow_texts_kind_once_german() { flow_kind_once_test_walk('de'); }
function test_flow_texts_kind_once_french() { flow_kind_once_test_walk('fr'); }
function test_flow_texts_kind_once_spanish() { flow_kind_once_test_walk('es'); }

// The reader of the texts finds what it looks for.
function test_flow_texts_kind_once_finds_a_second_one()
{
	pg_assert_same('invoice', flow_kind_once_test_said_twice('Collect the overdue invoice {{record_title}}', 'an invoice', 'en'));
	pg_assert_same('fatura', flow_kind_once_test_said_twice('Vadesi geçen {{record_title}} faturasını tahsil et', 'bir fatura', 'tr'));
	pg_assert_same('rechnung', flow_kind_once_test_said_twice('Überfällige Rechnung {{record_title}} einziehen', 'eine Rechnung', 'de'));
	pg_assert_same('', flow_kind_once_test_said_twice('Overdue, collect it: {{record_title}}', 'an invoice', 'en'));
	pg_assert_same('', flow_kind_once_test_said_twice('Due {{trigger.invoice}}: {{record_title}}', 'an invoice', 'en'), 'a value\'s own name is not read');
}

// Every setup or template names a kind of record that is known.
function test_flow_texts_kind_once_knows_the_events()
{
	$kinds = flow_kind_once_test_events();

	foreach (flow_kind_once_test_all('en') as $name => $made) {
		foreach ($made[0] ? $made[1] : array() as $event) {
			pg_assert_true(isset($kinds[$event]), $name . ': ' . $event);
		}
	}
}
