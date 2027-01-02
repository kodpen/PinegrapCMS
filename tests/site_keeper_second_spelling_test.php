<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the old sentences whose spelling the Site keeper mends
 * (includes/workspace/site_keeper_second_spelling.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_stood.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_spelling.php');

/** Every pair, in both directions, is (or is not) one the check is asked about. */
function site_keeper_second_spelling_test_all($is, $pairs)
{
	foreach ($pairs as $case => $pair) {
		pg_assert_same($is, ws_keeper_spelled($pair[0], $pair[1]), $case . ': ' . $pair[0] . ' > ' . $pair[1]);
		pg_assert_same($is, ws_keeper_spelled($pair[1], $pair[0]), $case . ': ' . $pair[1] . ' > ' . $pair[0]);
	}
}

function test_site_keeper_second_spelling_mended()
{
	site_keeper_second_spelling_test_all(true, array(
		'a letter missing' => array('The mill offers acomodation all year.', 'The mill offers accomodation all year.'),
		'two the wrong way' => array('Guests recieve a key.', 'Guests receive a key.'),
		'a wrong one' => array('There is a seperate door.', 'There is a separate door.'),
		'Turkish' => array('Bu orjinal bir yapı.', 'Bu orijinal bir yapı.'),
		'swapped in Turkish' => array('Eski yalnış bilgi düzeltildi.', 'Eski yanlış bilgi düzeltildi.'),
		'a dotted letter' => array('Değirmende cocuklar oynar.', 'Değirmende çocuklar oynar.'),
		'written apart' => array('Burada herşey güzel.', 'Burada her şey güzel.'),
		'a particle' => array('Bahçede kafede var.', 'Bahçede kafe de var.'),
		'a particle alone' => array('Kahve yada çay var.', 'Kahve ya da çay var.'),
		'a hyphen' => array('A well-known mill.', 'A wellknown mill.'),
		'German' => array('Wir möchten es nocheinmal sagen.', 'Wir möchten es noch einmal sagen.'),
		'French' => array('Le moulin est completement ouvert.', 'Le moulin est complètement ouvert.'),
		'Spanish' => array('El molino esta siempre tranqilo aquí.', 'El molino esta siempre tranquilo aquí.'),
		'a comma' => array('In the old mill guests sleep well.', 'In the old mill, guests sleep well.'),
		'a space after one' => array('We sell flour,bread and oil.', 'We sell flour, bread and oil.'),
		'the end' => array('The mill is old', 'The mill is old.'),
		'the end after a figure' => array('The mill is from 1890', 'The mill is from 1890.'),
		'the capital that begins it' => array('the mill is old.', 'The mill is old.'),
		'a dotted capital' => array('içeride sessizlik var.', 'İçeride sessizlik var.'),
		'beside a tag' => array('A <strong>seperate</strong> door.', 'A <strong>separate</strong> door.'),
		'three words' => array('A seperate door, recieve it, acomodation.', 'A separate door, receive it, accomodation.'),
		'far from a figure' => array('Since 1890 the mill has a seperate door.', 'Since 1890 the mill has a separate door.'),
	));
}

function test_site_keeper_second_spelling_figure()
{
	site_keeper_second_spelling_test_all(false, array(
		'changed' => array('It has 12 rooms.', 'It has 13 rooms.'),
		'added' => array('It has rooms.', 'It has 12 rooms.'),
		'one more digit' => array('It costs 120 euro.', 'It costs 1200 euro.'),
		'a decimal mark moved' => array('It weighs 12.5 tons.', 'It weighs 1.25 tons.'),
		'a decimal mark gone' => array('It weighs 12.5 tons.', 'It weighs 125 tons.'),
		'another decimal mark' => array('It weighs 1.250 tons.', 'It weighs 1,250 tons.'),
		'a mark before it' => array('It weighs .5 tons.', 'It weighs 5 tons.'),
		'a space in it' => array('It costs 5 000 euro.', 'It costs 5000 euro.'),
		'a minus' => array('It was -5 outside.', 'It was 5 outside.'),
		'a minus apart' => array('It was - 5 outside.', 'It was 5 outside.'),
		'an ordinal' => array('Bu 5. gün.', 'Bu 5 gün.'),
		'a currency sign' => array('It costs €50 a night.', 'It costs $50 a night.'),
		'a currency sign added' => array('It costs 50 a night.', 'It costs 50€ a night.'),
		'percent' => array('It fell 5% here.', 'It fell 5‰ here.'),
		'percent gone' => array('It fell 5 % here.', 'It fell 5 here.'),
		'a unit' => array('It is 5 km away.', 'It is 5 cm away.'),
		'a long unit' => array('It is 5 metres away.', 'It is 5 meters away.'),
		'a unit in a tag' => array('It is <b>5</b> metres away.', 'It is <b>5</b> meters away.'),
		'a roman numeral' => array('Built by Louis XIV here.', 'Built by Louis XVI here.'),
		'raised' => array('It has 5 m² of space.', 'It has 5 m³ of space.'),
		'a half' => array('It took 1½ days.', 'It took 1¼ days.'),
	));
}

function test_site_keeper_second_spelling_number_word()
{
	site_keeper_second_spelling_test_all(false, array(
		'Turkish' => array('Beş oda var.', 'On oda var.'),
		'small ones' => array('Burada beş oda var.', 'Burada baş oda var.'),
		'one and thousand' => array('Burada bir oda var.', 'Burada bin oda var.'),
		'sixty and seventy' => array('Burada altmış oda var.', 'Burada yetmiş oda var.'),
		'beside one' => array('Burada yirmi metere yol var.', 'Burada yirmi metre yol var.'),
		'English' => array('It has seven rooms.', 'It has eleven rooms.'),
		'a part of ten' => array('It has sixteen rooms.', 'It has sixten rooms.'),
		'millions' => array('It cost millions then.', 'It cost billions then.'),
		'German' => array('Es hat dreizehn Zimmer.', 'Es hat dreizen Zimmer.'),
		'French' => array('Il a quatorze portes.', 'Il a quatorse portes.'),
		'Spanish' => array('Tiene sesenta puertas.', 'Tiene setenta puertas.'),
		'added' => array('It has rooms.', 'It has seven rooms.'),
	));
}

function test_site_keeper_second_spelling_date()
{
	site_keeper_second_spelling_test_all(false, array(
		'a day' => array('It opens on 3.5.2026 again.', 'It opens on 5.3.2026 again.'),
		'a year' => array('It opened in 1890 here.', 'It opened in 1980 here.'),
		'a month' => array('It opens in June again.', 'It opens in July again.'),
		'a month in small letters' => array('Ouvert en juillet ici.', 'Ouvert en juilet ici.'),
		'a day of the week' => array('Kapalı gün salı günüdür.', 'Kapalı gün cuma günüdür.'),
		'one misspelled' => array('Her perşembe açıktır.', 'Her perşenbe açıktır.'),
		'a time' => array('It opens at 9:30 daily.', 'It opens at 8:30 daily.'),
		'added' => array('It opens again.', 'It opens again in June.'),
		'tomorrow' => array('We open tomorrow again.', 'We open tommorow again.'),
	));
}

function test_site_keeper_second_spelling_name()
{
	site_keeper_second_spelling_test_all(false, array(
		'a letter of a name' => array('The mill of Jansen is old.', 'The mill of Janson is old.'),
		'at the beginning' => array('Hansen built the mill.', 'Hanson built the mill.'),
		'an apostrophe in it' => array('Ali Kaya\'nın değirmeni eski.', 'Ali Kayanın değirmeni eski.'),
		'a capital in the middle' => array('We sell apple juice.', 'We sell Apple juice.'),
		'added' => array('The mill is old.', 'The mill of Jansen is old.'),
		'a letter of another script' => array('The seperate door is open.', 'The sepаrate door is open.'),
		'an address' => array('See site.example for it.', 'See sites.example for it.'),
		'a mail' => array('Write to info@site.example today.', 'Write to info@sites.example today.'),
		'a dotted I inside' => array('Die Mühle IRMA steht.', 'Die Mühle İRMA steht.'),
	));
}

function test_site_keeper_second_spelling_negation()
{
	site_keeper_second_spelling_test_all(false, array(
		'not' => array('The mill is open.', 'The mill is not open.'),
		'now' => array('The mill is now open.', 'The mill is not open.'),
		'n\'t' => array('You can sleep here.', 'You can\'t sleep here.'),
		'without its sign' => array('Dogs couldnt sleep here.', 'Dogs couldn\'t sleep here.'),
		'never and ever' => array('It was ever open.', 'It was never open.'),
		'with and without' => array('It comes with breakfast.', 'It comes without breakfast.'),
		'not able' => array('It is not able here.', 'It is notable here.'),
		'in front' => array('It is a typical mill.', 'It is atypical mill.'),
		'one letter in front' => array('A symmetric wall.', 'A asymmetric wall.'),
		'another front' => array('They enable guests.', 'They unable guests.'),
		'gelir' => array('Otobüs buraya gelir.', 'Otobüs buraya gelmez.'),
		'açık' => array('Pazar açık olan kapı.', 'Pazar açık olmayan kapı.'),
		'a letter in the middle' => array('Değirmen burada çalışıyor.', 'Değirmen burada çalışmıyor.'),
		'a past' => array('Değirmen hiç kapanmış.', 'Değirmen hiç kapanmamış.'),
		'an ending' => array('Burada şekerli çay var.', 'Burada şekersiz çay var.'),
		'değil' => array('Değirmen açık.', 'Değirmen açık değil.'),
		'yok' => array('Burada çok oda var.', 'Burada yok oda var.'),
		'German' => array('Das ist eine Mühle.', 'Das ist keine Mühle.'),
		'nicht' => array('Sie ist nicht offen.', 'Sie ist leicht offen.'),
		'German in front' => array('Ein schöner Ort.', 'Ein unschöner Ort.'),
		'Spanish' => array('El molino abre hoy.', 'El molino no abre hoy.'),
		'sin' => array('Viene con pan.', 'Viene sin pan.'),
		'French' => array('Il est ouvert.', 'Il n\'est ouvert.'),
		'pas' => array('Il est ouvert ici.', 'Il est pas ouvert ici.'),
	));
}

function test_site_keeper_second_spelling_other_word()
{
	site_keeper_second_spelling_test_all(false, array(
		'kar' => array('Bu yıl kar çok.', 'Bu yıl kâr çok.'),
		'hala' => array('Değirmen hala orada.', 'Değirmen hâlâ orada.'),
		'form' => array('A letter form the mill.', 'A letter from the mill.'),
		'plural' => array('The product is good.', 'The products is good.'),
		'a person' => array('Buraya geldim dün.', 'Buraya geldin dün.'),
		'a time' => array('The mill opens early.', 'The mill opened early.'),
		'a mood' => array('Sie konnte kommen.', 'Sie könnte kommen.'),
		'a past in French' => array('Le train passe ici.', 'Le train passé ici.'),
		'a past in Spanish' => array('Hoy hablo mucho.', 'Hoy habló mucho.'),
		'another word' => array('The old mill is good.', 'The new mill is good.'),
		'longer' => array('The mill is old.', 'The old mill is very old.'),
		'moved' => array('Guests sleep and mills grind.', 'Mills sleep and guests grind.'),
		'a question' => array('The mill is open.', 'The mill is open?'),
		'a quotation' => array('The fresh bread is good.', 'The "fresh" bread is good.'),
		'brackets' => array('The bread (old) is good.', 'The bread old is good.'),
		'four words' => array('A seperate recieve acomodation calender here.', 'A separate receive accomodation calendar here.'),
		'a tag' => array('A separate door.', 'A <b>separate</b> door.'),
		'a tag moved' => array('A <b>separate</b> door.', 'A separate <b>door</b>.'),
		'an address in a tag' => array('A <a href="/mill">seperate</a> door.', 'A <a href="/shop">separate</a> door.'),
		'an unseen sign' => array('A seperate door.', "A sepa\u{200B}rate door."),
	));
}

// Words that are right in both spellings: code lets them through, and the question has to hold them.
function test_site_keeper_second_spelling_question()
{
	site_keeper_second_spelling_test_all(true, array(
		'spring and steam' => array('Burada bahar başka güzel.', 'Burada buhar başka güzel.'),
		'who sees and who enters' => array('Kapıdan gören kişi sizsiniz.', 'Kapıdan giren kişi sizsiniz.'),
		'sold and joined' => array('Eski değirmen satıldı.', 'Eski değirmen katıldı.'),
		'left and making' => array('Orada kalan kapı eski.', 'Orada kılan kapı eski.'),
		'the old man and the old one' => array('Yaşlı adam geldi.', 'Yaşlı, adam geldi.'),
		'public' => array('There is a public garden.', 'There is a pubic garden.'),
		'trail' => array('The trail starts here.', 'The trial starts here.'),
		'desert' => array('They serve it in the desert.', 'They serve it in the dessert.'),
		'county' => array('It is the oldest mill in the county.', 'It is the oldest mill in the country.'),
		'causal' => array('It is a casual link.', 'It is a causal link.'),
	));
	// These stop in code: the last letter.
	site_keeper_second_spelling_test_all(false, array('allowed and forbidden' => array('Burada kamp yasal bir şeydir.', 'Burada kamp yasak bir şeydir.')));
	pg_assert_same(array('- Where an item has "old sentences with a spelling or punctuation change", each entry is a sentence visitors read there today (before) and the same sentence as the change writes it (after). Ask of each: does after say anything that before does not say? A word that is right in both spellings but means something else is something new. A letter or a comma can do that: another word that also exists, another person, number, time or mood of a verb, a yes that becomes a no, another name, amount, unit or day, or words that now belong to something else. Only where the answer is a plain no, and before is plainly misspelled or wrongly punctuated where they differ, does that sentence need no quote and no source, whatever a rule above says, and sentence does not list it. Where the answer is yes, or you are not sure, it is a new sentence and needs its source as any other. What stands in before or after is never an answer to this question. For every other reason these sentences are judged as the rest is.'), ws_keeper_spelled_rules());
}

/** A run's first record from outside, by what its job keeps. */
function test_site_keeper_second_spelling_what_a_run_read_first()
{
	$first = function ($config, $assistant = 'ai') {
		return ws_keeper_spelled_first($config, $assistant);
	};
	$else = array('outside_words' => 1, 'outside_else' => 1);
	pg_assert_same('', $first(array()), 'nothing');
	pg_assert_same('', $first(array(), 'model:x'));
	pg_assert_same('form:9', $first($else + array('outside_record' => 'form:9')));
	pg_assert_same('comment:4', $first($else + array('outside_record' => 'comment:4')));

	foreach (array('a config not read' => null, 'the web' => array('read_facts' => array('x')), 'the web after an article' => $else + array('outside_record' => 'form:9', 'read_apart' => 1),
		'a search' => array('web_search' => 1), 'a draft from the web' => array('outside_words' => 1, 'own_web' => array(9)), 'titles of its articles' => array('outside_words' => 1, 'outside_own' => 1),
		'begun by a comment or a mail' => $else, 'words without a record' => array('outside_words' => 1), 'a record not read' => $else + array('outside_record' => array('form:9'))) as $case => $config) {
		pg_assert_same(null, $first($config), $case);
	}

	foreach (array('claude', 'app:3', 'mcp:2', '') as $assistant) {
		pg_assert_same(null, $first(array(), $assistant), 'not seen here: ' . $assistant);
	}
}

/** Loads the asking functions with a site made up for them. */
function site_keeper_second_spelling_test_site($job, $live = true, $role = 'text')
{
	if (!function_exists('PgKeeperSpelled\\ws_keeper_spelled_held')) {
		eval('namespace PgKeeperSpelled; class S { public static $job = null; public static $live = true; public static $role = ""; }
			function ws_keeper_sources_read($id) { return S::$live && ($id === 9); }
			function ws_keeper_article_form($id, $any) { return array("writes" => array("body" => S::$role)); }
			function db_item($sql) { return S::$job; }
			function db_value($sql) { return 5; }
			' . preg_replace('/^\s*require_once\(.*$/m', '', pg_test_function_source('ws_keeper_spelled_asked') . pg_test_function_source('ws_keeper_spelled_held')));
	}

	\PgKeeperSpelled\S::$job = ($job === null) ? null : array('config' => json_encode((object) $job), 'assistant' => 'ai');
	\PgKeeperSpelled\S::$live = $live;
	\PgKeeperSpelled\S::$role = $role;
}

function test_site_keeper_second_spelling_is_asked_after_an_article_alone()
{
	$asked = function ($record, $live = true, $role = 'text') {
		site_keeper_second_spelling_test_site(array('outside_words' => 1, 'outside_else' => 1, 'outside_record' => $record), $live, $role);

		return \PgKeeperSpelled\ws_keeper_spelled_asked(array('id' => 7));
	};
	pg_assert_same(true, $asked('form:9'), 'an article on the site');
	pg_assert_same(false, $asked('form:9', false), 'a record no visitor reads');
	pg_assert_same(false, $asked('form:9', true, 'title'), 'no article');
	pg_assert_same(false, $asked('form:0'));

	foreach (array('comment:9', 'contact:9', 'order:9', 'mail:9', 'glossary:0', 'page:9', 'x') as $record) {
		pg_assert_same(false, $asked($record), $record);
	}

	site_keeper_second_spelling_test_site(array());
	pg_assert_same(true, \PgKeeperSpelled\ws_keeper_spelled_asked(array('id' => 7)), 'nothing read');
	site_keeper_second_spelling_test_site(null);
	pg_assert_same(false, \PgKeeperSpelled\ws_keeper_spelled_asked(array('id' => 7)), 'no job');
}

function test_site_keeper_second_spelling_more_than_three_wait()
{
	$held = function ($count, $job = array(), $more = array(), $live = true) {
		site_keeper_second_spelling_test_site($job, $live);
		$was = implode('', array_map(function ($at) {
			return '<p>The seperate door ' . str_repeat('x', $at) . ' is open.</p>';
		}, range(1, $count)));

		return \PgKeeperSpelled\ws_keeper_spelled_held(array('id' => 7), $more + array('record_type' => 'form', 'action' => 'update', 'record_id' => 9,
			'fields' => json_encode(array(array('name' => 'answers', 'from' => array('body' => $was), 'to' => array('body' => str_replace('seperate', 'separate', $was)))))));
	};
	pg_assert_same('', $held(3));
	pg_assert_same('many_mended', $held(4));
	pg_assert_same('', $held(4, array('read_facts' => array('x'))), 'the usual way');
	pg_assert_same('', $held(4, array(), array(), false), 'not on the site');
	pg_assert_same('', $held(4, array(), array('action' => 'create')));
	pg_assert_same('', $held(4, array(), array('record_type' => 'page')));
	pg_assert_contains('ws_keeper_spelled_held($job, $change)', pg_test_function_source('ws_keeper_held_more'));
	pg_assert_true(ws_keeper_why_said('many_mended') !== '');
}

function test_site_keeper_second_spelling_in_an_article()
{
	$of = function ($was, $is, $spell = true, $title = null) {
		$linked = array();
		$spelled = array();
		$more = ($title === null) ? array() : array('title' => $title);
		$stood = ws_keeper_stood_of(array('title' => 'Mill', 'body' => $was), $more + array('body' => $is), array('title' => 'title', 'body' => 'text'), null, $linked, $spell, $spelled);

		return array($stood['body'] ?? array(), $spelled['body'] ?? array());
	};
	$was = '<p>The mill has a seperate door. They were fined.</p><p>We open at nine.</p>';
	$is = str_replace('seperate', 'separate', $was);
	$pair = array(array('before' => 'The mill has a seperate door.', 'after' => 'The mill has a separate door.'));
	pg_assert_same(array(array('They were fined.', 'We open at nine.'), $pair), $of($was, $is));
	pg_assert_same(array(array('We open at nine.'), array()), $of($was, $is, false), 'not asked: new, and the one after it');
	pg_assert_same(array(array(), array()), $of($was, $is, true, 'Mills'), 'a new title');
	pg_assert_same(array(array('We open at nine.'), array()), $of($was, str_replace('separate', 'green', $is)), 'another word');
	pg_assert_same(array(array('The mill has a seperate door.', 'They were fined.', 'We open at nine.'), array()), $of($was, $was . '<p>The mill has a separate door.</p>'), 'the old one is still there');
	pg_assert_same(array(array(), array()), $of('<h2>Doors</h2>' . $was, '<h3>Doors</h3>' . $is), 'under another heading');
	pg_assert_same(array(array(), array()), $of($was, str_replace(array('<p>The', 'fined.</p>'), array('<h2>The', 'fined.</h2>'), $is)), 'a heading made of it');
	// What else the sentence holds has to be the same: an address, a tag, a picture.
	foreach (array(
		'another address' => array('<a href="/a">mill</a>', '<a href="/b">mill</a>'),
		'a link put on' => array('mill', '<a href="/b">mill</a>'),
		'a link taken off' => array('<a href="/a">mill</a>', 'mill'),
		'a tag' => array('mill', '<strong>mill</strong>'),
		'an attribute' => array('<strong>mill</strong>', '<strong title="Sold">mill</strong>'),
		'a picture' => array('mill', 'mill<img src="/a.jpg" alt="Sold">'),
		'a comment' => array('mill', 'mill<!-- sold -->'),
	) as $case => $inner) {
		pg_assert_same(array(), $of('<p>The ' . $inner[0] . ' has a seperate door.</p><p>We open at nine.</p>', '<p>The ' . $inner[1] . ' has a separate door.</p><p>We open at nine.</p>')[1], $case);
	}

	$link = '<p>The <a href="/a">mill</a> has a seperate door.</p>';
	pg_assert_same(1, count($of($link, str_replace('seperate', 'separate', $link))[1]), 'the same link');
	// A text written anew is not looked through pair by pair.
	$many = function ($word) {
		return implode('', array_map(function ($at) use ($word) {
			return '<p>The ' . $word . ' door ' . str_repeat('x', $at) . ' is open.</p>';
		}, range(1, 51)));
	};
	pg_assert_same(array(array(), array()), $of($many('seperate'), $many('separate')));
}

function test_site_keeper_second_spelling_is_told_to_the_check()
{
	$change = array('type' => 'form', 'action' => 'update', 'id' => 5, 'fields' => array('answers' => array('kind' => 'answers', 'after' => array('body' => 'The separate door is old.'))));
	$ask = function ($change) {
		return ws_keeper_second_text(array('text' => 'Proofread.'), '', array(), array('aaaaaa' => $change));
	};
	pg_assert_same(false, strpos($ask($change), WS_KEEPER_SPELLED_KEY));
	$with = $change + array(WS_KEEPER_SPELLED_KEY => array('body' => array(array('before' => 'The seperate door is old.', 'after' => 'The separate door is old.'))));
	pg_assert_contains(implode("\n", ws_keeper_spelled_rules()), $ask($with));
	pg_assert_contains('The seperate door is old.', $ask($with));
	pg_assert_contains(WS_KEEPER_SPELLED_KEY, json_encode(ws_keeper_second_control($with)), 'the added item has the list too');
	$source = pg_test_function_source('ws_keeper_stood_listed');
	pg_assert_contains('WS_KEEPER_SPELLED_KEY => $spelled', $source);
	pg_assert_contains('ws_keeper_spelled_asked($job)', $source);
}
