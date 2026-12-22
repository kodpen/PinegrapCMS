<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Spanish pack (includes/local/es/) speaks with one voice: one word for
 * a term whichever shard holds the key, one spelling, day and month names in
 * lower case, and what a person types into a command left in English.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function lang_pack_spanish_test_wording()
{
	static $wording = null;

	if ($wording === null) {
		$wording = array();

		foreach (glob(PG_FUNCTIONS_DIR . '/includes/local/es/*.json') as $file) {
			$wording += (array) json_decode((string) file_get_contents($file), true);
		}
	}

	return $wording;
}

// The keys matching $key whose Spanish matches $wrong, none when the pack is
// even.
function lang_pack_spanish_test_found($key, $wrong)
{
	$found = array();

	foreach (lang_pack_spanish_test_wording() as $english => $spanish) {
		if (preg_match($key, (string) $english) && preg_match($wrong, (string) $spanish)) {
			$found[] = $english;
		}
	}

	return $found;
}

function test_lang_pack_spanish_one_word_for_a_term()
{
	// The term in the key, the wordings that are not its word.
	$terms = array(
		array('/passkey/i', '/claves? de acceso|^passkey$/iu', 'passkey = llave de acceso (Clave de acceso is Access key)'),
		array('/^(?!.*opening).*\bhero\b/i', '/\bhero\b|secci[oó]n principal|apertura/iu', 'hero = portada'),
		array('/delivery note/i', '/albar[aá]n/iu', 'delivery note = nota de entrega'),
		array('/purchase order/i', '/pedidos? de compra/iu', 'purchase order = orden de compra'),
		array('/store credit/i', '/crédito de tienda/iu', 'store credit = crédito de la tienda'),
		array('/rate limit/i', '/límites? de solicitudes/iu', 'rate limit = límite de frecuencia'),
		array('/File Manager/', '/gestor de archivos/iu', 'File Manager = Administrador de archivos'),
		array('/exchange rate/i', '/tasas? de cambio/iu', 'exchange rate = tipo de cambio'),
		array('/scheduled jobs?/i', '/tareas? programadas?/iu', 'scheduled job = trabajo programado'),
		array('/watcher/i', '/observador/iu', 'watcher = seguidor'),
		array('/trade-in/i', '/entrega a cuenta|entregas? de usados/iu', 'trade-in = canje'),
	);

	foreach ($terms as $term) {
		pg_assert_same(array(), lang_pack_spanish_test_found($term[0], $term[1]), $term[2]);
	}
}

// A walk-in queue's screens call a desk by the word on their tab, and that
// tab by its own name: Puesto, Puestos. "ask at the desk" is the reception.
function test_lang_pack_spanish_queue_desk_has_one_word()
{
	$wording = lang_pack_spanish_test_wording();
	$files = array_merge(glob(PG_FUNCTIONS_DIR . '/*queue*.php'), glob(PG_FUNCTIONS_DIR . '/includes/fn/walk_in_queue*.php'), array(PG_FUNCTIONS_DIR . '/includes/api/resources/queue.php'));
	$read = 0;
	$found = array();

	foreach ($files as $file) {
		foreach (token_get_all((string) file_get_contents($file)) as $token) {
			$key = (is_array($token) && ($token[0] === T_CONSTANT_ENCAPSED_STRING)) ? stripslashes(substr($token[1], 1, -1)) : '';

			if (!isset($wording[$key]) || !preg_match('/\bdesks?\b/i', $key) || (strpos($key, 'ask at the desk') !== false)) {
				continue;
			}

			$read++;

			if (preg_match('/mostrador|escritorio|\bcajas?\b|oficina|ventanilla/iu', $wording[$key])) {
				$found[] = $key;
			}
		}
	}

	pg_assert_true($read > 20, 'the queue screens name their desks');
	pg_assert_same(array(), array_values(array_unique($found)));
}

// The steps under an assistant's answer say what it did, all in one tense.
function test_lang_pack_spanish_assistant_steps_are_in_the_past()
{
	$wording = lang_pack_spanish_test_wording();
	$steps = array('Read a report', 'Asked for a page change', 'Read a card', 'Read your plans', 'Searched', 'Looked up a record', 'Prepared a proposal', 'Drew a picture', 'Started a video',
		'Wrote a document', 'Drew a video', 'Prepared changes for the canvas', 'Looked for free photos', 'Drew on a canvas', 'Changed the page', 'Used a tool');

	foreach ($steps as $step) {
		pg_assert_same(1, preg_match('/^(Se )?\\p{Lu}?\\p{Ll}*ó\\b/u', $wording[$step] ?? ''), $step);
	}
}

function test_lang_pack_spanish_debit_and_credit_are_a_pair()
{
	$wording = lang_pack_spanish_test_wording();
	pg_assert_same(array('Debe', 'Haber'), array($wording['Debit'] ?? null, $wording['Credit'] ?? null));
}

function test_lang_pack_spanish_one_spelling()
{
	pg_assert_same(array(), lang_pack_spanish_test_found('/./', '/período/iu'), 'periodo');
	pg_assert_same(array(), lang_pack_spanish_test_found('/./', '/vídeo/iu'), 'video');
	pg_assert_same(array(), lang_pack_spanish_test_found('/./', '/[«»]/u'), 'quotation marks as the English has them');
	pg_assert_same(array(), lang_pack_spanish_test_found('/(\d|\})%/', '/(\d|\})[ \x{00A0}\x{202F}]%/u'), 'a percent sign stands at its number');
}

// "Please {go back} and try again.": the link's words are an imperative.
function test_lang_pack_spanish_go_back_in_a_sentence()
{
	$wording = lang_pack_spanish_test_wording();
	pg_assert_same('vuelva atrás', $wording['go back'] ?? null);
}

function test_lang_pack_spanish_days_and_months_are_lower_case()
{
	$wording = lang_pack_spanish_test_wording();
	$expected = array(
		'Mon' => 'lun', 'Tue' => 'mar', 'Wed' => 'mié', 'Thu' => 'jue', 'Fri' => 'vie', 'Sat' => 'sáb', 'Sun' => 'dom',
		'Mo' => 'lu', 'Tu' => 'ma', 'We' => 'mi', 'Th' => 'ju', 'Fr' => 'vi', 'Sa' => 'sá', 'Su' => 'do',
		'Monday' => 'lunes', 'Tuesday' => 'martes', 'Wednesday' => 'miércoles', 'Thursday' => 'jueves', 'Friday' => 'viernes', 'Saturday' => 'sábado', 'Sunday' => 'domingo',
		'Jan' => 'ene', 'Feb' => 'feb', 'Mar' => 'mar', 'Apr' => 'abr', 'May' => 'mayo', 'Jun' => 'jun',
		'Jul' => 'jul', 'Aug' => 'ago', 'Sep' => 'sep', 'Oct' => 'oct', 'Nov' => 'nov', 'Dec' => 'dic',
		'January' => 'enero', 'February' => 'febrero', 'March' => 'marzo', 'April' => 'abril', 'June' => 'junio',
		'July' => 'julio', 'August' => 'agosto', 'September' => 'septiembre', 'October' => 'octubre', 'November' => 'noviembre', 'December' => 'diciembre',
	);

	foreach ($expected as $key => $spanish) {
		pg_assert_same($spanish, $wording[$key] ?? null, $key);
	}
}

// A slash command and the values /wake reads are typed as they are.
function test_lang_pack_spanish_typed_values_stay_english()
{
	foreach (lang_pack_spanish_test_wording() as $english => $spanish) {
		if (preg_match('~^/[a-z]+(?= [A-Z@#]|$)~', (string) $english, $command) && !in_array($english, array('/day', '/hour', '/mo', '/month'), true)) {
			pg_assert_same(0, strpos($spanish, $command[0]), $english);
		}

		foreach (array('every 30m', 'at 21:00') as $value) {
			if (strpos((string) $english, $value) !== false) {
				pg_assert_contains($value, $spanish, $english);
			}
		}
	}
}
