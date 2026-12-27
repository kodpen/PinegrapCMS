<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The French pack (includes/local/fr/) speaks with one voice: one word for
 * a term whichever shard holds the key, French typographic marks, day and
 * month names in lower case, and what a person types into a command left in
 * English.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function lang_pack_french_test_wording()
{
	static $wording = null;

	if ($wording === null) {
		$wording = array();

		foreach (glob(PG_FUNCTIONS_DIR . '/includes/local/fr/*.json') as $file) {
			$wording += (array) json_decode((string) file_get_contents($file), true);
		}
	}

	return $wording;
}

// The keys matching $key whose French matches $wrong, none when the pack is
// even.
function lang_pack_french_test_found($key, $wrong)
{
	$found = array();

	foreach (lang_pack_french_test_wording() as $english => $french) {
		if (preg_match($key, (string) $english) && preg_match($wrong, (string) $french)) {
			$found[] = $english;
		}
	}

	return $found;
}

function test_lang_pack_french_one_word_for_a_term()
{
	// The term in the key, the wordings that are not its word.
	$terms = array(
		array('/^(?!.*(consent|tick|opt-in|SMS box|Remember|billing address|wheel|check ?box)).*\bbox(es)?\b.*\b(flow|run|arrows?)\b/i', '/\bcases? (?!à cocher)|\bboîtes? (suivante|précédente|de tâche)/iu', 'a flow\'s box = bloc'),
		array('/taproom/i', '/^(?!.*salle de dégustation).*\bbar\b/iu', 'taproom = salle de dégustation'),
		array('/quiet hours/i', '/heures calmes/iu', 'quiet hours = heures de silence'),
		array('/health plan/i', '/forfaits? santé/iu', 'health plan = formule santé'),
		array('/two-step/i', '/vérification en deux/iu', 'two-step verification = validation en deux étapes'),
		array('/watcher/i', '/abonné|suiveur/iu', 'watcher = observateur'),
		array('/digest/i', '/récapitulatif/iu', 'digest = résumé'),
		array('/rate limit/i', '/limites? de débit/iu', 'rate limit = limite de requêtes'),
		array('/cart quote/i', '/devis (du )?panier/iu', 'cart quote = devis de panier'),
		array('/packing slip/i', '/bordereaux? d’expédition/iu', 'packing slip = bordereau d’emballage'),
		array('/key code/i', '/codes? de clé/iu', 'key code = code clé'),
		array('/^(?!.*(primary|simple)).*\bexperiments?\b/i', '/expérience/iu', 'experiment = test'),
		array('/\bbundle/i', '/l’ensemble|cet ensemble|un ensemble/iu', 'bundle = lot'),
		array('/e-archive/i', '/arşiv|archives? électronique/iu', 'e-Archive = e-Archive'),
		array('/members.? area/i', '/espace des membres/iu', 'members\' area = espace membres'),
		array('/\bbranch/i', '/antenne/iu', 'a library\'s branch = annexe'),
		array('/feature/i', '/en vedette/iu', 'featured = mis en avant'),
		array('/^(?!.*(time stamp|form tokens)).*token/i', '/jeton/iu', 'token = token'),
		array('/catalog manager/i', '/gestionnaire de catalogue/iu', 'Catalog Manager = Gestionnaire du catalogue'),
		array('/shipping zone/i', '/zones? d’expédition/iu', 'shipping zone = zone de livraison'),
		array('/tax zone/i', '/zones? de taxe/iu', 'tax zone = zone fiscale'),
	);

	foreach ($terms as $term) {
		pg_assert_same(array(), lang_pack_french_test_found($term[0], $term[1]), $term[2]);
	}
}

function test_lang_pack_french_typographic_marks()
{
	pg_assert_same(array(), lang_pack_french_test_found('/./', '/[“”]/u'), 'quotation marks are « »');
	pg_assert_same(array(), lang_pack_french_test_found('/./', '/«[^\x{00A0}]|[^\x{00A0}]»/u'), 'a no-break space inside « »');
	pg_assert_same(array(), lang_pack_french_test_found('/./', '/[a-zàâçéèêëîïôûù]\'[a-zàâçéèêëîïôûùh]/iu'), 'the apostrophe is ’');
	pg_assert_same(array(), lang_pack_french_test_found('/./', '/[\x{202F}\x{2009}]/u'), 'one kind of no-break space');
	pg_assert_same(array(), lang_pack_french_test_found('/./', '/[\pL)}»] [:?!%](?=\s|$)/u'), 'no plain space before a mark');
	pg_assert_same(array(), lang_pack_french_test_found('/./', '/\\\\u[0-9a-f]{4}/i'), 'a character, not its code: a no-break space escaped twice');
	// #REF! and its like are codes, not sentences.
	pg_assert_same(array(), lang_pack_french_test_found('/^[^#]/', '/\pL[?!](?=\s|$)/u'), 'a no-break space before ? and !');
}

// "Please {go back} and try again.": the link's words are an imperative.
function test_lang_pack_french_go_back_in_a_sentence()
{
	$wording = lang_pack_french_test_wording();
	pg_assert_same('revenez en arrière', $wording['go back'] ?? null);
}

// get_relative_time() gives "ago" or "from now" as the second value; French
// writes it before the count.
function test_lang_pack_french_relative_time_puts_its_word_first()
{
	$wording = lang_pack_french_test_wording();
	pg_assert_same('il y a', $wording['ago'] ?? null);
	pg_assert_same('dans', $wording['from now'] ?? null);
	pg_assert_same('min', $wording['min ago'] ?? null);

	foreach (array('minute', 'hour', 'day') as $unit) {
		pg_assert_same(0, strpos($wording['{var:1} ' . $unit . '{suffix:1} {var:2}'] ?? '', '{var:2} {var:1} '), $unit);
	}
}

function test_lang_pack_french_days_and_months_are_lower_case()
{
	$wording = lang_pack_french_test_wording();
	$expected = array(
		'Mon' => 'lun.', 'Tue' => 'mar.', 'Wed' => 'mer.', 'Thu' => 'jeu.', 'Fri' => 'ven.', 'Sat' => 'sam.', 'Sun' => 'dim.',
		'Monday' => 'lundi', 'Tuesday' => 'mardi', 'Wednesday' => 'mercredi', 'Thursday' => 'jeudi', 'Friday' => 'vendredi', 'Saturday' => 'samedi', 'Sunday' => 'dimanche',
		'Jan' => 'janv.', 'Feb' => 'févr.', 'Mar' => 'mars', 'Apr' => 'avr.', 'May' => 'mai', 'Jun' => 'juin',
		'Jul' => 'juil.', 'Aug' => 'août', 'Sep' => 'sept.', 'Oct' => 'oct.', 'Nov' => 'nov.', 'Dec' => 'déc.',
		'January' => 'janvier', 'February' => 'février', 'March' => 'mars', 'April' => 'avril', 'June' => 'juin',
		'July' => 'juillet', 'August' => 'août', 'September' => 'septembre', 'October' => 'octobre', 'November' => 'novembre', 'December' => 'décembre',
	);

	foreach ($expected as $key => $french) {
		pg_assert_same($french, $wording[$key] ?? null, $key);
	}
}

// A slash command and the values /wake reads are typed as they are.
function test_lang_pack_french_typed_values_stay_english()
{
	foreach (lang_pack_french_test_wording() as $english => $french) {
		if (preg_match('~^/[a-z]+(?= [A-Z@#]|$)~', (string) $english, $command) && !in_array($english, array('/day', '/hour', '/mo', '/month'), true)) {
			pg_assert_same(0, strpos($french, $command[0]), $english);
		}

		foreach (array('every 30m', 'at 21:00') as $value) {
			if (strpos((string) $english, $value) !== false) {
				pg_assert_contains($value, $french, $english);
			}
		}
	}
}

// The word that stands in {var:N} may begin with a vowel ("Aperçu de Agence"
// for "Aperçu d’Agence"): a label takes a colon or « » before it instead.
function test_lang_pack_french_no_open_de_before_a_name()
{
	$wording = lang_pack_french_test_wording();
	$keys = array(
		'Preview of {var:1}', 'Sessions of {var:1}', 'Statement of {var:1}', 'Plan of {var:1}', 'Pool of {var:1}',
		'Copy of {var:1}', 'Count of {var:1}', 'Sum of {var:1}', 'Rows of {var:1}', 'Variant of {var:1}',
		'New value of {var:1}', 'New version of {var:1}', 'Weekly hours of {var:1}', 'Open the account of {var:1}',
		'The value of {var:1} was changed.', 'The status of {var:1} is now {var:2}',
	);

	foreach ($keys as $key) {
		pg_assert_true(isset($wording[$key]), $key);
		pg_assert_same(0, preg_match('/\bde \{var:1\}/u', $wording[$key] ?? ''), $key);
	}
}

// Keys whose English has a second meaning: the French is the one the panel
// shows them for.
function test_lang_pack_french_words_of_the_screen_that_shows_them()
{
	$wording = lang_pack_french_test_wording();
	$expected = array(
		'Return Visit'            => 'Visite de retour',   // a visitor's, not a check-up
		'Came back'               => 'Personnes revenues', // "Revenus" reads as income
		'No box'                  => 'Aucune boîte mail',  // the settings' mailboxes, not a flow's box
		'Talk with a guest'       => 'Échanger avec un invité',
		'With code'               => 'Avec code',
		'Outline view'            => 'Vue en plan',
		'From {var:1} to {var:2}' => 'Du {var:1} au {var:2}', // both are dates
	);

	foreach ($expected as $key => $french) {
		pg_assert_same($french, $wording[$key] ?? null, $key);
	}
}
