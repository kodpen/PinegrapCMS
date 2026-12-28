<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the asker's own earlier talk, read from a channel while a guest
 * is among its readers: what looks like a postal address is left out
 * (ws_contact_values_address()), on every road the talk is read by, and the
 * note to the assistant comes with every such read.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values_reads.php');

/** What the script returns over the records of change_form_reply_run.php; null where SQLite is missing. */
function _test_contact_values_past($script)
{
	$script = '
		require_once(PG_FUNCTIONS_DIR . "/includes/workspace/contact_values.php");
		require_once(PG_FUNCTIONS_DIR . "/includes/workspace/ai_cards.php");
		$at = function ($channel, $more = array()) { return $more + array("id" => 1, "requested_by" => 1, "channel_id" => $channel, "task_id" => 0, "assist_job_id" => 0); };
		' . $script;
	// escapeshellarg() drops letters outside ASCII in the C locale before PHP 8.
	setlocale(LC_CTYPE, 'C.UTF-8');
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_form_reply_run.php') . ' ' . escapeshellarg($script) . ' 2>&1');
	$got = json_decode($output, true);
	pg_assert_true(is_array($got), 'ran: ' . substr($output, 0, 600));

	return (!is_array($got) || !empty($got['skipped'])) ? null : $got['out'];
}

// What stands after the mask, letter for letter: the words around stay.
function test_an_address_is_known_by_its_look()
{
	$lines = array(
		// Turkish
		'Paketi Örnek Mah. Deneme Sok. No: 5 D: 3 34710 Kadıköy/İstanbul adresine yolla.' => '… adresine yolla.',
		'Paketi yarın Moda Caddesi 12/3 adresine yolla' => 'Paketi yarın … adresine yolla',
		'paketi yolla: moda cad no 5 kat 2 daire 4, teşekkürler' => 'paketi yolla: …, teşekkürler',
		'Evi örnek mahallesi deneme sokak 7 numarada.' => '….',
		'ADRES: ÖRNEK MAHALLESİ DENEME SOKAĞI NO:5 KAT:2 DAİRE:4' => 'ADRES: …',
		'Bana 1453. Sokak No:7/A diye yazdı.' => 'Bana … diye yazdı.',
		'Ofis: Deneme Bulvarı\'nda, Örnek Apartmanı kat 3' => 'Ofis: …',
		'B Blok 3. kat, iç kapı 12' => '…',
		'Posta kodu 34710 Kadıköy' => '…',
		'Yeni yeri 34710 Kadıköy oldu' => 'Yeni yeri … oldu',
		'yeni yeri 34710 kadıköy/istanbul oldu' => 'yeni yeri … oldu',
		'oraya yaz: Kadıköy 34710' => 'oraya yaz: …',
		'Masa No: 5' => 'Masa …',
		'fiyat listesi, Kat 2' => 'fiyat listesi, …',
		"Eda\nModa Cad. No: 5\n34710 Kadıköy\nyarın gel" => "Eda\n…\n…\nyarın gel",
		'Yeni ev: Örnek Mahallesi, 1453 Sokak, No 12, Daire 3, Kadıköy, İstanbul' => 'Yeni ev: …',
		'Merkez Mah. Atatürk Cd. 12, 06100 Çankaya/Ankara' => '…',
		// English
		'Send it to 12 Example Street, London SW1A 1AA today' => 'Send it to … today',
		'she lives at 12 example street now' => 'she lives at … now',
		'Ship to 45 Sample Ave., Apt 4B, Springfield, IL 62701 please' => 'Ship to … please',
		'my new home is at Example Road' => 'my new home is at …',
		'ring at flat 3, 2nd floor' => 'ring at …',
		'write to PO Box 123' => 'write to …',
		'the postcode is SW1A 1AA' => 'the postcode is …',
		'zip code: 62701' => '…',
		// German
		'Bitte an Beispielstraße 12a, 10115 Berlin schicken' => 'Bitte an … schicken',
		'wohnt jetzt: Musterstr. 5, 3. Stock' => 'wohnt jetzt: …',
		'er wohnt Am Musterweg 7 seit gestern' => 'er wohnt … seit gestern',
		'sie wohnt in der Berliner Straße 12' => 'sie wohnt in der …',
		'Hausnummer 7, PLZ 10115' => '…',
		'schreib an Postfach 1234' => 'schreib an …',
		'schreib nach A-1010 Wien' => 'schreib nach …',
		'Am Markt 3, 1010 Wien' => '…',
		// French
		'Envoyez au 12 rue de la Paix, 75001 Paris demain' => 'Envoyez au … demain',
		'il habite 5 bis, avenue des Exemples maintenant' => 'il habite … maintenant',
		'on se voit 3 place de l\'Exemple' => 'on se voit …',
		'c\'est au 2e étage, bâtiment B' => 'c\'est au …',
		'code postal 75001' => '…',
		// Spanish
		'Envíalo a Calle Mayor 5, 3º B, 28013 Madrid mañana' => 'Envíalo a … mañana',
		'vive en C/ Ejemplo, nº 7 ahora' => 'vive en … ahora',
		'la oficina: Avda. de la Muestra 22, piso 3, puerta 2' => 'la oficina: …',
		'código postal 28013' => '…',
	);

	foreach ($lines as $line => $told) {
		pg_assert_same($told, ws_contact_values_address($line), $line);
	}
}

function test_a_plain_place_a_date_and_a_price_stay()
{
	foreach (array(
		'Kadıköy\'deyiz', 'Yarın İstanbul\'a geliyorum, akşam Ankara.', 'Toplantı 27 Aralık 2026 Pazar 15:30\'da', '27.12.2026 Kadıköy buluşması', '2026-12-27 14:00',
		'Fiyat 1250 TL', 'Toplam 12500 TL tuttu', '12.500,00 ₺', '12500 Lira', 'Fiyat 12500', '250 ml kupa, 30x40 cm', 'Siparişi <#order:12345> ve <#task:5> ile izle',
		'We are in London', 'See you on 5 May 2026 in Berlin.', 'The total is 12500 USD', 'It costs $45.00', 'EUR 12500 for the lot', 'a 20 °C day', 'https://example.com/a/no-5',
		'Wir sind in Berlin', 'am 5. Mai 2026 in Köln', 'Das kostet 12500 Euro', '1500 Stück',
		'Nous sommes à Paris', 'le 5 mai 2026 à Lyon', 'Le prix est de 12500 euros',
		'Estamos en Madrid', 'el 5 de mayo de 2026 en Sevilla', 'Cuesta 12500 euros', '',
	) as $line) {
		pg_assert_same($line, ws_contact_values_address($line), $line);
	}
}

// Every road the asker's past comes to a channel a guest reads by.
function test_the_askers_past_reaches_a_guests_channel_masked()
{
	$out = _test_contact_values_past('
		$lines = array("lines" => array(
			array("id" => 9, "at" => "2026-12-27 10:00", "from" => "person", "place" => "Contacts", "text" => "Call Ada on 0555 000 00 01 or ada@example.com"),
			array("id" => 8, "at" => "2026-12-27 09:59", "from" => "assistant", "place" => "", "text" => "Ada is at Moda Caddesi 5 since May."),
			array("id" => 7, "at" => "2026-12-27 09:58", "from" => "person", "place" => "Contact · ada@example.com, Moda Caddesi 5", "text" => "who is this"),
			array("id" => 6, "at" => "2026-12-27 09:57", "from" => "person", "place" => "05550000001", "text" => "[voice message: send it to Deneme Sokak No 5 please]"),
			array("id" => 5, "at" => "2026-12-20 09:57", "from" => "person", "place" => "", "text" => "Moda Cad. No: 5 D: 3 34710 Kadıköy/İstanbul"),
			array("id" => 4, "at" => "2026-12-20 09:56", "from" => "person", "place" => "", "text" => "We are in Kadıköy"),
		), "more" => true, "before" => 4);
		$card = ws_ai_card_view("d9.1", "document", "Letter to ada@example.com", "", "Dear Ada, Moda Caddesi 5, 0555 000 00 01", array("street: Moda Caddesi 5", "05550000001", "colour: Red"));
		$card["file"] = array("id" => 3, "name" => "ada-05550000001 ada@example.com.pdf", "url" => "/files/ada@example.com.pdf");
		$plain = ws_ai_card_view("p9.1", "picture", "Red mug", "", "", array());
		$plain["file"] = array("id" => 4, "name" => "mug.png", "url" => "/files/mug.png");
		foreach (array("guest" => 6, "team" => 3, "own" => 4) as $who => $channel) {
			$out[$who] = array(ws_contact_values_read($at($channel), "read_talk", $lines), ws_contact_values_read($at($channel), "read_card", $card), ws_contact_values_read($at($channel), "read_card", $plain));
		}
		return $out + array("sent" => array($lines, $card, $plain),
			"part" => ws_contact_values_past(array("card" => array("handle" => "d9.1"), "part" => "Moda Caddesi 5", "note" => "A part.", "next_from" => 12)),
			"clean" => ws_contact_values_read($at(6), "read_talk", array("lines" => array(), "more" => false, "before" => 0)),
			"error" => ws_contact_values_read($at(6), "read_talk", array("error" => "The request is no longer open.")));');

	if ($out === null) {
		return;
	}

	list($talk, $card, $plain) = $out['guest'];
	pg_assert_same(array('Call Ada on … or …', 'Ada is at … since May.', 'who is this', '[voice message: send it to … please]', '…', 'We are in Kadıköy'), array_column($talk['lines'], 'text'));
	pg_assert_same(array('Contacts', '', 'Contact · …, …', '…', '', ''), array_column($talk['lines'], 'place'));
	pg_assert_same(array_column($out['sent'][0]['lines'], 'at'), array_column($talk['lines'], 'at'));
	pg_assert_same(array(true, 4), array($talk['more'], $talk['before']));
	pg_assert_same(array('d9.1', 'document', 'Letter to …', 'Dear Ada, …, …', array('street: …', '…', 'colour: Red')), array($card['handle'], $card['kind'], $card['title'], $card['text'], $card['rows']));
	pg_assert_same(array(3, ''), array($card['file']['id'], $card['file']['url']), 'the address holds the name');
	pg_assert_same(false, strpos(json_encode($card), 'example.com'));
	pg_assert_same($out['sent'][2]['file'], $plain['file'], 'a name that holds nothing');
	pg_assert_same(array('…', 'A part.', 12), array($out['part']['part'], $out['part']['note'], $out['part']['next_from']));

	// The note comes whether anything was masked or not.
	foreach (array($talk, $card, $plain, $out['clean']) as $told) {
		pg_assert_contains('Write none, not even one you read elsewhere', $told['note'] ?? '');
	}

	pg_assert_same(array('error' => 'The request is no longer open.'), $out['error']);

	// The team and the person's own talk: as it was, key for key.
	pg_assert_same($out['sent'], $out['team']);
	pg_assert_same($out['sent'], $out['own']);
}

// The lines come from the site's own readers: a voice message's words and an
// earlier part of the talk are lines like any other.
function test_both_assistants_read_the_past_through_one_mask()
{
	foreach (array('ws_api_claude_talk' => 'read_talk', 'ws_api_claude_talk_card' => 'read_card') as $handler => $name) {
		$source = pg_test_function_source($handler);
		pg_assert_contains("ws_contact_values_read(\$row, '" . $name . "', ", $source);
		pg_assert_same(false, strpos($source, "array('note' => 1)"), $handler . ' gives the note');
		pg_assert_true(isset(call_user_func($handler . '_schema')['note']), $handler);
	}

	pg_assert_contains('ws_contact_values_read($row, $name, ', pg_test_function_source('ws_ai_permission_tool_asked'));
	// Masked whole before it is cut into parts, so no value stands on both sides of a cut.
	pg_assert_contains('ws_contact_values_past($card)', pg_test_function_source('ws_ai_card_tool_run'));
}

// The other reads of a guest's channel keep the mask they had.
function test_only_the_askers_past_has_the_address_mask()
{
	pg_assert_same(array('notes' => 'Moda Caddesi 5, …'), ws_contact_values_row(array('notes' => 'Moda Caddesi 5, 0555 000 00 01')));
	pg_assert_same(array('type' => 'contact', 'name' => 'Ada, Moda Caddesi 5'), ws_contact_values_out(array('type' => 'contact', 'name' => 'Ada, Moda Caddesi 5')));
	pg_assert_same('Moda Caddesi 5 …', ws_contact_values_masked('Moda Caddesi 5 ada@example.com'));

	$out = _test_contact_values_past('
		$read = array("kind" => "orders", "read" => array("notes" => "Moda Caddesi 5"));
		return array("module" => ws_contact_values_read($at(6), "read_module", $read), "records" => ws_contact_values_read($at(6), "search_records", array("records" => array(array("type" => "contact", "id" => 30, "name" => "Moda Caddesi 5")))),
			"task" => ws_contact_values_read($at(3, array("task_id" => 0, "assist_job_id" => 6)), "read_talk", array("lines" => array(array("text" => "Moda Caddesi 5")))));');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('kind' => 'orders', 'read' => array('notes' => 'Moda Caddesi 5')), $out['module']);
	pg_assert_same('Moda Caddesi 5', $out['records']['records'][0]['name']);
	pg_assert_same(array('lines' => array(array('text' => 'Moda Caddesi 5'))), $out['task']);
}

// "…" is told as a value left out only where something was.
function test_what_was_left_out_is_said_and_only_then()
{
	$out = _test_contact_values_past('
		$line = function ($text) { return array("lines" => array(array("id" => 9, "at" => "2026-12-27 10:00", "from" => "person", "place" => "", "text" => $text)), "more" => false, "before" => 0); };
		$record = function ($about) { return array("tag" => "<#contact:30>", "name" => "Ada", "about" => $about, "fields" => array("first_name" => "Ada"), "note" => "Read it."); };
		$card = function ($text) { return ws_ai_card_view("d9.1", "document", "Letter", "", $text, array()); };
		foreach (array("guest" => 6, "team" => 3, "own" => 4) as $who => $channel) {
			foreach (array("out" => "Call 0555 000 00 01", "short" => "To a@b.co", "clean" => "Call her … tomorrow") as $what => $text) {
				foreach (array("read_talk" => $line($text), "read_card" => $card($text), "read_record" => $record($text)) as $tool => $read) {
					$out[$who][$what][$tool] = (string) (ws_contact_values_read($at($channel), $tool, $read)["note"] ?? "");
				}
			}
			// Masked before it came, as a card cut into parts is.
			foreach (array("before" => array("values_left_out" => true), "none" => array()) as $what => $key) {
				$out[$who][$what] = ws_contact_values_read($at($channel), "read_card", array("card" => $card("Call …")) + $key);
			}
		}
		$out["mail"] = array(ws_contact_values_read($at(6), "list_mail", array("conversations" => array())), ws_contact_values_read($at(6), "list_mail", array("conversations" => array(array("subject" => "Ada", "status" => "open")))));
		return $out;');

	if ($out === null) {
		return;
	}

	foreach (array('read_talk', 'read_card', 'read_record') as $tool) {
		pg_assert_contains(WS_CONTACT_VALUES_LEFT_OUT, $out['guest']['out'][$tool], $tool);
		pg_assert_contains(WS_CONTACT_VALUES_OUTSIDE, $out['guest']['out'][$tool], $tool);
		pg_assert_same($out['guest']['out'][$tool], $out['guest']['short'][$tool], $tool . ': the same words whatever was left out');
		pg_assert_same(false, strpos($out['guest']['clean'][$tool], WS_CONTACT_VALUES_LEFT_OUT), $tool . ': a "…" the person wrote');

		foreach (array('out', 'short', 'clean') as $what) {
			foreach (array('team', 'own') as $who) {
				pg_assert_same(($tool === 'read_record') ? 'Read it.' : '', $out[$who][$what][$tool], $who . ' ' . $tool);
			}
		}
	}

	pg_assert_contains(WS_CONTACT_VALUES_LEFT_OUT, $out['guest']['before']['note']);
	pg_assert_same(false, strpos($out['guest']['none']['note'], WS_CONTACT_VALUES_LEFT_OUT));

	foreach (array('guest', 'team', 'own') as $who) {
		pg_assert_true(!isset($out[$who]['before']['values_left_out']), $who . ': the key is the site\'s own');
	}

	pg_assert_same(false, strpos($out['mail'][0]['note'], WS_CONTACT_VALUES_LEFT_OUT), 'no mail');
	pg_assert_contains(WS_CONTACT_VALUES_LEFT_OUT, $out['mail'][1]['note']);

	foreach (array('the person did write it', 'never that it was not written', 'do not ask for it again') as $words) {
		pg_assert_contains($words, WS_CONTACT_VALUES_LEFT_OUT);
	}
}

// Pinegrap AI's own road: the card is masked before it is cut, and the
// entrance of the tools adds the note.
function test_a_card_masked_before_it_is_read_says_so()
{
	$out = _test_contact_values_past('
		foreach (array("ws_ai_card_tool_run", "ws_ai_card_read_for") as $name) {
			$source = file_get_contents(PG_FUNCTIONS_DIR . "/includes/workspace/ai_cards.php");
			preg_match("/^function " . $name . "\\(.*?^}/ms", $source, $found);
			eval("namespace wcvp; " . $found[0]);
		}
		eval("namespace wcvp; function ws_ai_card_talk_of(\$row) { return array(array(\"id\" => 50), \"\"); }
			function ws_talk_asker_reads(\$asker, \$talk) { return true; }
			function ws_talk_kept_card_read(\$asker, \$talk, \$handle) { return \\ws_ai_card_view(\$handle, \"document\", \"Letter\", \"\", \$GLOBALS[\"text\"], array()); }
			function ws_ai_card_read(\$asker, \$talk, \$handle, \$others) { return \\ws_ai_card_view(\$handle, \"document\", \"Letter\", \"\", \$GLOBALS[\"told\"], array()); }");
		foreach (array("clean" => array("Hello", "Hello"), "past" => array("she is at Moda Caddesi 5", "she is at Moda Caddesi 5"), "told" => array("To a@example.com", "To …"), "long" => array(str_repeat("word ", 3500) . "0555 000 00 01", str_repeat("word ", 3500) . "0555 000 00 01")) as $what => $texts) {
			list($GLOBALS["text"], $GLOBALS["told"]) = $texts;
			foreach (array("guest" => 6, "team" => 3) as $who => $channel) {
				$out[$what][$who] = ws_contact_values_read($at($channel), "read_card", \wcvp\ws_ai_card_tool_run($at($channel), array("id" => 1), array("handle" => "d9.1")));
			}
		}
		return $out;');

	if ($out === null) {
		return;
	}

	foreach (array('clean' => false, 'past' => true, 'told' => true, 'long' => true) as $what => $said) {
		pg_assert_same($said, strpos($out[$what]['guest']['note'], WS_CONTACT_VALUES_LEFT_OUT) !== false, $what);
		pg_assert_same(false, strpos(json_encode($out[$what]), 'values_left_out'), $what);
		pg_assert_same(false, strpos((string) ($out[$what]['team']['note'] ?? ''), WS_CONTACT_VALUES_LEFT_OUT), $what);
	}

	pg_assert_same('she is at …', $out['past']['guest']['card']['text']);
	pg_assert_true(isset($out['long']['guest']['next_from']));
}
