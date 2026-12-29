<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rules of a kind of change given when needed
 * (ai_change_kinds.php): which kinds a request's words name, and the first
 * call for a kind not told, which is answered with its rules and makes no
 * card. How big a step is: workspace_ai_step_size_test.php.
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

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_change_kinds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_chain.php');

// The gate as it runs for a person who may change every kind but an order.
function ws_ai_change_kinds_test_gate($row, &$state, $kinds, $given = array(), $bulk = false)
{
	if (!function_exists('ws_ai_change_kinds_test_gate_run')) {
		$source = str_replace(
			array('function ws_ai_change_kinds_gate(', 'ws_ai_asker($row)', 'ws_ai_change_kinds_allowed($asker, $channel_id)', 'ws_ai_change_kinds_rules($asker, $channel_id, array($kind), $bulk)'),
			array('function ws_ai_change_kinds_test_gate_run(', "array('id' => 3)", "array_diff_key(ws_change_types(), array('order' => 1))", "((\$bulk ? 'BULK ' : '') . 'RULES OF ' . \$kind)"),
			pg_test_function_source('ws_ai_change_kinds_gate')
		);
		eval($source);
	}

	return ws_ai_change_kinds_test_gate_run($row, $state, $kinds, $given, $bulk);
}

function test_ws_ai_change_kinds_named_by_the_words()
{
	$types = ws_change_types();
	$first = function ($words) use ($types) {
		return ws_ai_change_kinds_named($words, $types)[0] ?? '';
	};

	foreach (array(
		'Kırmızı kupanın STOĞUNU 50 yap' => 'stock', 'Fiyatı 90 olsun' => 'product', 'Yüzde 10 indirim kuponu oluştur' => 'offer', 'Siparişi teslim edildi yap' => 'order',
		'Etkinliği cumaya al' => 'calendar_event', 'Move the event to Friday' => 'calendar_event', 'Son blog yazımın başlığını değiştir' => 'form', 'Add a short link' => 'short_link',
		'Kargo ücretini 60 yap' => 'shipping_method',
	) as $words => $kind) {
		pg_assert_same($kind, $first($words), $words);
	}

	pg_assert_same(array('stock'), ws_ai_change_kinds_named('Kask ürününün stokunu 20 yap', $types), 'a product named for its stock is the stock alone');
	pg_assert_true(in_array('product', ws_ai_change_kinds_named('Ürünün fiyatını 90, stokunu 20 yap', $types), true), 'with its price as well');
	pg_assert_same(array(), ws_ai_change_kinds_named('Onu cumaya al', $types), 'none');
	pg_assert_same(array('x'), ws_ai_change_kinds_named('Zımbayı düzelt', array('x' => array('label' => 'X', 'words' => array('zımba')))), 'a new kind brings its words in its row');
}

// An account of the ERP, by its everyday names and by a reminder of what is
// owed; "fatura" and "hatırlatma" alone are of other things too.
function test_ws_ai_change_kinds_an_account_and_its_reminder()
{
	$types = ws_change_types() + array('erp_account' => array('label' => 'ERP carisi'), 'erp_invoice' => array('label' => 'Fatura'));

	foreach (array(
		'Vadesi geçmiş faturası olan herkese hatırlatma gönder',
		'VADESİ GEÇMİŞ FATURASI OLAN HERKESE HATIRLATMA GÖNDER',
		'Vadesi gecmis faturasi olan herkese hatirlatma gonder',
		'Vadesi geçmiş faturası olan bütün carilere tek kartta, toplu ödeme hatırlatması hazırla',
		'Yıldız Ltd ve Ada Ticaret carilerine hatırlatma at',
		'Yildiz Ltd ve Ada Ticaret carilerine hatirlatma at',
		'Müşterilere ödeme hatırlatması gönder',
		'Musterilere odeme hatirlatmasi gonder',
		'Faturası geciken müşterileri uyar',
		'Gecikmiş faturalar için müşterilere mail at',
		'Gecikmis faturalar icin musterilere mail at',
		'Bana borcu olan herkese hatırlatma yolla',
		'Bize ödeme yapmayanlara hatırlatma gönder',
		'Ödemesini geciktiren firmalara hatırlatma yaz',
		'Tahsilat için carilere hatırlatma maili at',
		'Alacaklarımızı hatırlatalım',
		'Kurtuluş Ltd\'ye borcunu hatırlat',
		'Vadesi geçen faturaları hatırlat',
		'Ada Ticaret carisinin telefonunu değiştir',
		'Cari hesabın vergi dairesini düzelt',
		'Yeni bir cari kart aç',
		'Send a reminder to everybody with an overdue invoice',
		'Send payment reminders to all customers who owe us money',
		'Remind Ada Ltd and Yildiz Ltd of their unpaid invoices',
		'Send dunning letters to the overdue accounts',
		'Chase the accounts that are late with their payments',
		'Change the phone of the current account Ada Ltd',
	) as $words) {
		pg_assert_same('erp_account', ws_ai_change_kinds_named($words, $types)[0] ?? '', $words);
	}

	foreach (array(
		'1741 numaralı siparişe fatura kes',
		'1741 numarali siparise fatura kes',
		'Son faturayı bul',
		'Bu ayın faturalarını listele',
		'Fatura adresini değiştir',
		'Yarın için bana bir hatırlatma kur',
		'Yarin icin bana bir hatirlatma kur',
		'Yarın saat 10\'da fatura kesmeyi bana hatırlat',
		'Kira ödemesi için takvime hatırlatma ekle',
		'Cuma günkü toplantı için ekibe hatırlatma gönder',
		'Göreve hatırlatma ekle',
		'Vadesi geçmiş görevleri Ayşe\'ye hatırlat',
		'Vadesi gecmis gorevleri Ayse\'ye hatirlat',
		'Yarın randevusu olan müşterilere hatırlatma gönder',
		'Rezervasyonu olan müşterilere hatırlatma maili at',
		'Etkinliğe kayıtlı müşterilere hatırlatma yolla',
		'Sepetini bırakan müşterilere hatırlatma gönder',
		'Geciken siparişleri kargolandı yap',
		'Geciken kargolar için müşterilere mail at',
		'Cari yılın hedeflerini not al',
		'Cari ay raporunu sayfaya ekle',
		'Invoice order 1741',
		'Find the last invoice of Ada',
		'Remind me tomorrow to issue the invoice',
		'Add a reminder to the calendar event',
		'Remind the customers of their booking on Friday',
		'Remind the team of the overdue tasks',
		'Change the password of my account',
	) as $words) {
		pg_assert_false(in_array('erp_account', ws_ai_change_kinds_named($words, $types), true), $words);
	}

	pg_assert_same(array(), ws_ai_change_kinds_named('Vadesi geçmiş faturası olan herkese hatırlatma gönder', array('task' => array('label' => 'Task'))), 'not a kind the person may not change');
}

function test_ws_ai_change_kinds_first_call_gets_the_rules()
{
	$state = array('change_kinds' => array('stock'));
	$told = ws_ai_change_kinds_test_gate(array('id' => 1, 'ai_steps' => 2), $state, array('product'), array('price' => 50));

	pg_assert_same('RULES OF product', $told['rules']);
	pg_assert_contains('product (' . ws_change_types()['product']['label'] . ')', $told['note'], 'with the label its short line leaves out');
	pg_assert_false(isset($told['error']), 'no failed try');
	pg_assert_true(ws_ai_holds_answer('propose_change', $told), 'an answer of the same turn waits');
	pg_assert_true(ws_ai_change_kinds_test_gate(array('id' => 1, 'ai_steps' => 2), $state, array('product')) !== null, 'a second call of the turn was written before they were read');
	pg_assert_same(null, ws_ai_change_kinds_test_gate(array('id' => 1, 'ai_steps' => 3), $state, array('product')), 'the next step goes on');
	pg_assert_same(null, ws_ai_change_kinds_test_gate(array('id' => 1, 'ai_steps' => 0), $state, array('stock')), 'a kind the request started with');
	pg_assert_same(null, ws_ai_change_kinds_test_gate(array('id' => 1, 'ai_steps' => 0), $state, array('order')), 'a kind not theirs is refused by the call\'s own checks, without its rules');
	pg_assert_same(null, ws_ai_change_kinds_test_gate(array('id' => 1, 'ai_steps' => 0), $state, array('no_such')), 'and one that is none');

	$none = array();
	pg_assert_same(null, ws_ai_change_kinds_test_gate(array('id' => 1, 'ai_steps' => 0), $none, array('product')), 'a flow\'s job and a request begun before were given every rule');
}

// A product starts without its long fields: the first call that names one is
// given them, and only that once.
function test_ws_ai_change_kinds_later_fields_are_told_by_the_call()
{
	$types = ws_change_types();
	$later = ws_ai_change_later($types['product']);

	pg_assert_true((count($later) > 0) && (count($later) < count($types['product']['fields'])), 'some of its fields');
	pg_assert_same(array(), ws_ai_change_later($types['stock']), 'a kind that says none');

	$state = array('change_kinds' => array('product'));
	pg_assert_same(null, ws_ai_change_kinds_test_gate(array('ai_steps' => 0), $state, array('product'), array('price' => 50)), 'a field told at the start');
	pg_assert_same('RULES OF product', ws_ai_change_kinds_test_gate(array('ai_steps' => 0), $state, array('product'), array($later[0] => 1))['rules'] ?? '', $later[0]);
	pg_assert_same(null, ws_ai_change_kinds_test_gate(array('ai_steps' => 1), $state, array('product'), array($later[0] => 1)), 'the call after them');
}

function test_ws_ai_change_kinds_a_chain_and_a_bulk_change()
{
	$state = array('change_kinds' => array('product', 'task'));
	$told = ws_ai_change_kinds_test_gate(array('ai_steps' => 1), $state, array('contact', 'form', 'contact'));
	pg_assert_same("RULES OF contact\nRULES OF form", $told['rules'], 'every kind of a chain at once');

	pg_assert_same('BULK RULES OF product', ws_ai_change_kinds_test_gate(array('ai_steps' => 1), $state, array('product'), array(), true)['rules'], 'a product\'s bulk rules come with the first bulk call');
	pg_assert_same(null, ws_ai_change_kinds_test_gate(array('ai_steps' => 2), $state, array('product'), array(), true));
	pg_assert_same(null, ws_ai_change_kinds_test_gate(array('ai_steps' => 1), $state, array('task'), array(), true), 'a task\'s stand in the tool');
}

// The rules never use up the request: with no turn left to call again the
// call is checked as it is, but an amount is not guessed.
function test_ws_ai_change_kinds_on_the_last_turn()
{
	$state = array('change_kinds' => array());
	$row = array('id' => 1, 'ai_steps' => ws_ai_request_turns(array(), array()) - 2);

	pg_assert_same(null, ws_ai_change_kinds_test_gate($row, $state, array('contact'), array('first_name' => 'Ada')));
	pg_assert_contains('No turn is left', ws_ai_change_kinds_test_gate($row, $state, array('product'), array('price' => 50))['error']);
}

// What propose_change says on a site with every kind there is.
function ws_ai_change_kinds_test_guides()
{
	static $guides = null;

	if ($guides === null) {
		$guides = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_kinds_all.php') . ' guides 2>&1'), true);
	}

	return (array) $guides;
}

// A kind not told is its key alone, on the line of its area, with a word where
// the key does not say what it is.
function test_ws_ai_change_kinds_by_area()
{
	$guides = ws_ai_change_kinds_test_guides();
	$areas = ws_ai_change_areas();
	$named = array();

	pg_assert_true(count($guides['kinds']) >= 100, 'every kind there is');

	foreach ($guides['kinds'] as $kind => $entry) {
		pg_assert_true(isset($areas[$entry['area'] ?? '']), $kind . ' says its area, a key of ws_ai_change_areas(), beside its label');
		pg_assert_true(strlen($entry['hint'] ?? '') <= 40, $kind . ': a word or two');

		// The memory has tools of its own.
		// Two are a flow's job's.
		if (($kind !== 'memory_record') && !isset(ws_ai_change_kinds_job()[$kind])) {
			$named[$entry['area']][] = $kind . (isset($entry['hint']) ? ' (' . $entry['hint'] . ')' : '');
		}
	}

	pg_assert_same(array(), array_diff(array_keys($areas), array_keys($named)), 'no area without a kind');

	foreach ($named as $area => $kinds) {
		pg_assert_contains("\n" . $areas[$area] . ': ' . implode(', ', $kinds) . "\n", $guides['short'], $areas[$area]);
	}

	pg_assert_false(strpos($guides['short'], "\n- ") !== false, 'no kind has a line of its own');
	pg_assert_same(array('Orders: order', 'Other: some_new, x (y)'), ws_ai_change_areas_lines(array('' => array('some_new'), 'nope' => array('x (y)'), 'orders' => array('order'))), 'a kind with no known area is listed all the same');
}

// What a kind makes is not left to its key where another kind seems to say it
// cannot be made: "file" lists the formats a canvas is saved in, and a request
// for a workbook was refused with them.
function test_ws_ai_change_kinds_a_new_workbook_is_said_beside_its_key()
{
	$short = ws_ai_change_kinds_test_guides()['short'];

	foreach (ws_ai_wf_kinds()['channel_file']['fields']['new'][1] as $format) {
		pg_assert_same(1, preg_match('/ channel_file \([^)]*\b' . $format . '\b[^)]*\)/', $short), $format);
	}
}

// A kind that is made in, or from, a record of another area says so in its key
// or in the words beside it: its own area's line would not lead to it.
function test_ws_ai_change_kinds_say_the_record_of_another_area()
{
	$guides = ws_ai_change_kinds_test_guides();
	$met = array();

	foreach ($guides['kinds'] as $kind => $entry) {
		foreach ((array) ($entry['required'] ?? array()) as $field) {
			$of = preg_replace('/_ids?$/', '', $field);

			if (($of !== $field) && isset($guides['kinds'][$of]) && ($guides['kinds'][$of]['area'] !== $entry['area'])) {
				$met[] = $kind;
				pg_assert_contains($of, $kind . ' ' . ($entry['hint'] ?? ''), $kind . ' needs a ' . $of . ' and says so');
			}
		}
	}

	pg_assert_true(in_array('note_word', $met, true), 'a note sent to a channel is one of them: ' . implode(', ', $met));
}

// Who reads every kind whole reads no word of the areas.
function test_ws_ai_change_kinds_whole_guide_as_it_was()
{
	$guides = ws_ai_change_kinds_test_guides();

	pg_assert_true(strlen($guides['whole']) > 60000, 'the whole guide');
	pg_assert_same($guides['plain'], $guides['whole'], 'the same with and without the areas');

	foreach (ws_ai_change_areas() as $title) {
		pg_assert_false(strpos($guides['whole'], "\n" . $title . ': ') !== false, $title);
	}
}

// The rules hold what the short line leaves out: the actions with the fields.
function test_ws_ai_change_kinds_rules_name_the_actions()
{
	$guides = ws_ai_change_kinds_test_guides();

	foreach ($guides['kinds'] as $kind => $entry) {
		pg_assert_true((string) $entry['label'] !== '', $kind . ' has a label');

		if ($kind !== 'memory_record') {
			pg_assert_same(0, strpos($guides['told'][$kind], '- ' . $kind . ' (' . implode(', ', $entry['actions']) . '): '), $kind);
			pg_assert_contains($guides['told'][$kind], $guides['whole'], $kind . ' is told in the words of the whole guide');
		}
	}
}

// propose_change over the gate above; the record itself is not looked up.
function ws_ai_change_kinds_test_propose($row, &$state, $args)
{
	if (!function_exists('ws_ai_change_kinds_test_propose_run')) {
		eval(str_replace(
			array('function ws_ai_propose_change(', 'ws_ai_asker($row)', 'ws_ai_change_kinds_gate('),
			array('function ws_ai_change_kinds_test_propose_run(', "array('id' => 3)", 'ws_ai_change_kinds_test_gate('),
			pg_test_function_source('ws_ai_propose_change')
		));
	}

	return ws_ai_change_kinds_test_propose_run($row, $state, $args);
}

// An action a kind does not have: the kind not told yet is answered with its
// rules and the actions it takes, a told one with its actions.
function test_ws_ai_change_kinds_an_action_it_does_not_have()
{
	$state = array('change_kinds' => array());
	$call = array('type' => 'stock', 'action' => 'delete', 'id' => 5);
	$first = ws_ai_change_kinds_test_propose(array('id' => 1, 'ai_steps' => 1), $state, $call);

	pg_assert_same('RULES OF stock', $first['rules'] ?? '');
	pg_assert_contains('A stock takes these actions: update.', $first['note']);
	pg_assert_false(isset($first['error']), 'no failed try');

	$second = ws_ai_change_kinds_test_propose(array('id' => 1, 'ai_steps' => 2), $state, $call);
	pg_assert_same(array('error' => 'A stock takes these actions: update.'), $second);

	$whole = array();
	pg_assert_same($second, ws_ai_change_kinds_test_propose(array('id' => 1, 'ai_steps' => 1), $whole, $call), 'as before for who was given every rule');
}

function test_ws_ai_change_kinds_are_asked_before_a_card()
{
	foreach (array('ws_ai_propose_change', 'ws_ai_propose_bulk', 'ws_ai_propose_chain') as $function) {
		$source = pg_test_function_source($function);
		pg_assert_true((strpos($source, 'ws_ai_change_kinds_gate(') > 0) && (strpos($source, 'ws_ai_change_kinds_gate(') < strpos($source, "['proposals']['changes'][")), $function);
	}
}

// The kinds a person's request may be told, on a site with every kind: none
// that only a flow's job writes, each of which has a twin that is there.
function test_ws_ai_change_kinds_of_a_job_are_not_told_in_a_talk()
{
	$guides = ws_ai_change_kinds_test_guides();
	$job = ws_ai_change_kinds_job();

	foreach ($guides['kinds'] as $kind => $entry) {
		pg_assert_same(isset($job[$kind]), ($entry['hint'] ?? '') === 'in a job', $kind . ': the hint and the list say the same');
	}

	foreach ($job as $kind => $twin) {
		pg_assert_true(isset($guides['kinds'][$twin]), $kind . ' has a twin');
		pg_assert_same(array(), array_diff($guides['kinds'][$kind]['actions'], $guides['kinds'][$twin]['actions']), $kind . ': its actions are the twin\'s too');
		pg_assert_false(in_array($kind, $guides['allowed'], true), $kind . ' is not a kind of a talk');
		pg_assert_true(in_array($twin, $guides['allowed'], true), $twin . ' is');
		pg_assert_same(0, preg_match('/\b' . $kind . '\b/', $guides['short']), $kind . ' is not named to it');
		pg_assert_contains("\n- " . $kind . ' (', $guides['whole'], $kind . ' is told to a job');
	}
}

// What a request begins with, in a channel and in the person's own talk.
function test_ws_ai_change_kinds_a_new_product_starts_with_the_product()
{
	$starts = ws_ai_change_kinds_test_guides()['starts'];

	foreach (array('channel', 'talk') as $where) {
		pg_assert_same(array('product'), $starts[$where]['Yeni ürün ekle: PG-TEST-CAY, barkodu 8690000000012, içeriği 250 g'], $where);
		pg_assert_same(array('product'), $starts[$where]['Şu ürünü ekle: PG-TEST-CAY, barkodu 8690000000012, içeriği 250 g'], $where);
		pg_assert_same(array('product'), $starts[$where]['Add a new product: PG-TEST-TEA, barcode 8690000000012, content 250 g'], $where);
		pg_assert_same(array('form'), $starts[$where]['Yeni kayıt ekle'], $where);
		pg_assert_same(array(), $starts[$where]['Onu cumaya al'], $where . ': a request that names no kind starts with none');
	}
}

// A call that names a job's kind outside a job is read as the person's twin.
function test_ws_ai_change_kinds_a_jobs_kind_becomes_the_persons()
{
	$talk = array('id' => 1, 'ai_steps' => 1);
	$job = array('assist_job_id' => 7) + $talk;
	$fields = array('name' => 'PG-TEST-CAY');

	pg_assert_same(array('product', $fields), ws_ai_change_kind_mapped($talk, 'product_new', 'create', $fields));
	pg_assert_same(array('product_new', $fields), ws_ai_change_kind_mapped($job, 'product_new', 'create', $fields), 'a job\'s stays');
	pg_assert_same(array('stock', $fields), ws_ai_change_kind_mapped($talk, 'stock', 'update', $fields), 'any other stays');
	pg_assert_same(array('form', array('answers' => array('Title' => 'A'), 'form_id' => 12, 'complete' => false)), ws_ai_change_kind_mapped($talk, 'record_new', 'create', array('form' => 12, 'answers' => array('Title' => 'A'))), 'a record saved for later');
	pg_assert_same(array('form', array('form_id' => 12, 'complete' => true)), ws_ai_change_kind_mapped($talk, 'record_new', 'create', array('form_id' => 12, 'complete' => true)), 'unless it is said');
	pg_assert_same(array('form', array()), ws_ai_change_kind_mapped($talk, 'record_new', 'delete', array()));
	pg_assert_same(array('record_new', array('form' => 12)), ws_ai_change_kind_mapped($job, 'record_new', 'create', array('form' => 12)));

	$call = array('type' => 'product_new', 'action' => 'create', 'id' => 0, 'fields' => $fields);
	$state = array('change_kinds' => array());
	pg_assert_same('RULES OF product', ws_ai_change_kinds_test_propose($talk, $state, $call)['rules'] ?? '', 'the rules of the product');

	$state = array('change_kinds' => array('product'));
	pg_assert_contains('A product takes these actions: ', ws_ai_change_kinds_test_propose($talk, $state, array('action' => 'ship') + $call)['error'], 'its own checks');

	$state = array();
	pg_assert_contains('A product_new takes these actions: ', ws_ai_change_kinds_test_propose($job, $state, array('action' => 'ship') + $call)['error'], 'and a job\'s');

	foreach (array('ws_ai_propose_change', 'ws_ai_propose_bulk', 'ws_ai_propose_chain') as $function) {
		$source = pg_test_function_source($function);
		pg_assert_true((strpos($source, 'ws_ai_change_kind_mapped(') > 0) && (strpos($source, 'ws_ai_change_kind_mapped(') < strpos($source, 'ws_ai_change_kinds_gate(')), $function . ' reads the kind before the gate');
	}
}
