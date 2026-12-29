<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the words a request to Pinegrap AI is read by: everyday lines, as
 * people of a shop write them, each with the kinds of change whose rules and
 * the groups of tools its first step is to start with, and those it is not.
 * Read on a site with every kind there is, by the English names of the kinds
 * and by the Turkish ones.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_change_kinds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_everyday_words.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_reading.php');

// What a line is to start with, in words: "stock !product +site -mail" is the
// kind stock, not the kind product, the group site and not the group mail.
function workspace_ai_everyday_words_lines()
{
	return array(
		// E-mail conversations.
		'pg-test Berk Deneme ile yazışmamız bitti, onu kapat.' => 'mail_state !form +mail -post',
		'Mehmet Demir\'le yazışmamız bitti, kapat' => 'mail_state !form +mail -post',
		'MEHMET DEMİR İLE YAZIŞMAMIZ BİTTİ, KAPAT' => 'mail_state !form +mail -post',
		'Mehmet Demirle yazismamiz bitti, kapat' => 'mail_state !form +mail -post',
		'Ayşe Hanım\'la geçen hafta ne yazıştık?' => '!form +mail -post',
		'Selin Kaya ile mesajlaşmamızı kapat' => 'mail_state +mail',
		'Our correspondence with Berk is over, close it' => 'mail_state +mail',
		'Close the conversation with Anna Smith' => 'mail_state +mail',
		'Ali Bey\'in e-postasına yarın döneceğimizi yaz' => 'mail_reply !form +mail',
		'Müşterinin mailine teşekkür edip yanıtla' => 'mail_reply contact +mail',
		'Reply to the e-mail from Berk' => 'mail_reply !form +mail',

		// Sending an order.
		'yalnız #1744 için gönderim tarihi dün olsun' => 'order !form -post',
		'YALNIZ #1744 İÇİN GÖNDERİM TARİHİ DÜN OLSUN' => 'order !form -post',
		'yalniz #1744 icin gonderim tarihi dun olsun' => 'order !form -post',
		'#1744 dün kargolanmış olsun, diğerleri aynı kalsın' => 'order !form',
		'Set the ship date of #1744 to yesterday' => 'order !form',
		'ücretsiz gönderim sınırı 500 olsun' => '!form -post',
		'Gönderim yöntemlerine kapıda teslimi ekle' => 'shipping_method !form -post +site',
		'1741 numaralı siparişi iptal et' => 'order !form +site',
		'Bugün gelen siparişlere irsaliye kes' => 'order +site',
		'Mark order 1744 as shipped' => 'order !form +site',

		// Submissions and posts keep their words.
		'Son gelen gönderiyi onayla' => 'form',
		'İletişim formundan gelen son gönderileri sil' => 'form +module',
		'Son blog yazımın başlığını değiştir' => 'form +post',
		'Blog yazısındaki hatayı düzelt' => 'form +post',
		'Fix the typo in the last blog post' => 'form +post',
		'Yazıcı kağıdının fiyatı 120 olsun' => 'product !form',
		'Posterlerin fiyatını 90 yap' => 'product !form',

		// What was earned: the profit and loss is a report.
		'Geçen ayın kârı ne kadar?' => '+report',
		'GEÇEN AYIN KÂRI NE KADAR?' => '+report',
		'Geçen ayın karı ne kadar?' => '+report',
		'Geçen ay ne kadar kâr ettik?' => '+report',
		'Bu yıl kar ettik mi?' => '+report',
		'Kasımda net kar neydi?' => '+report',
		'Bu yılın kazancı ne?' => '+report',
		'Geçen ay zarar mı ettik?' => '+report',
		'Geçen ayın cirosu ne?' => '+report',
		'What was last month\'s profit?' => '+report',
		'Did we make a loss in November?' => '+report',
		'What did we earn last month?' => '+report',
		'Show me the turnover of November' => '+report',
		'What was our net income this year?' => '+report',
		'Bu siparişin kararını yarın verelim' => '-report',
		'Kargo yarın çıksın' => '-report',

		// Products and stock.
		'Kırmızı kupanın fiyatını 90 yap' => 'product !ad',
		'KIRMIZI KUPANIN FİYATINI 90 YAP' => 'product !ad',
		'kirmizi kupanin fiyatini 90 yap' => 'product !ad',
		'Set the price of the red mug to 90' => 'product !ad',
		'Yeşil kupanın adını Çimen Kupa yap' => '!ad',
		'Bu ürünün adını değiştir' => 'product !ad',
		'Kırmızı kupadan 10 adet daha geldi, ekle' => 'stock !ad',
		'Mavi kupanın stoğunu 40 yap' => 'stock !product !ad',
		'Ürünün barkodu 869000111 olacak' => 'product !stock',
		'Yılbaşına kadar yüzde 10 indirim kuponu hazırla' => 'offer',
		'Make a 10% coupon until New Year' => 'offer',
		'Ana kategoriye bir resim koy' => 'product_group',

		// Quotes, invoices and customers.
		'Yıldız Ltd. için 10 adet kupa teklifi hazırla' => 'erp_quote !stock !ad',
		'Yıldız Ltd\'ye 10 adet kupadan proforma çıkar' => 'erp_quote !stock !ad',
		'Prepare a quote for Yıldız Ltd., 10 mugs' => 'erp_quote !stock',
		'#1741 için fatura kes' => 'order erp_invoice +module',
		'5 adet kupa için fatura kes' => 'erp_invoice !stock !ad +module',
		'Zeynep Ak\'ın adresini değiştir, Kadıköy olacak' => '!ad',
		'Müşterinin telefonunu 0532 111 22 33 yap' => 'contact !ad',
		'Yeni müşteri ekle: Can Er, can@example.com' => 'contact !ad',

		// An old address to another page.
		'/eski-katalog adresine gelenler /katalog sayfasına gitsin' => 'redirect !ad +site +report',
		'Eski kampanya adresini yeni sayfaya yönlendir' => 'redirect !ad +site +report',
		'ESKİ KAMPANYA ADRESİNİ YENİ SAYFAYA YÖNLENDİR' => 'redirect !ad +site +report',
		'eski-urun linkine tiklayanlar ana sayfaya gitsin' => 'redirect +site +report',
		'Bulunamayan adresleri ana sayfaya yönlendir' => 'redirect !ad +site +report',
		'Visitors of /old-catalog should go to /catalog' => 'redirect +site +report',
		'Redirect /summer to the sale page' => 'redirect +site +report',
		'Kampanya için kısa link oluştur' => 'short_link +site',
		'yaz-indirimi diye kısa bir adres aç, ürünlere gitsin' => 'short_link !ad +site',
		'Make a short link for the sale page' => 'short_link +site',

		// A new workbook or document in a channel, and a file that only names records.
		'Bu kanala "Budget 2027.xlsx" adıyla yeni bir Excel dosyası koy: Ay, Tutar sütunları; Ocak 100, Şubat 120.' => 'channel_file +change',
		'BU KANALA YENİ BİR EXCEL DOSYASI KOY' => 'channel_file +change',
		'Make a new workbook named "Budget 2027.xlsx" in this channel.' => 'channel_file +change',
		'Make an empty spreadsheet here' => 'channel_file +change',
		'Yeni bir çalışma kitabı aç' => 'channel_file +change',
		'Yeni bir calisma kitabi ac' => 'channel_file +change',
		'Bana boş bir Word dosyası aç' => 'channel_file note_word +change',
		'Boş bir Word belgesi oluştur' => 'channel_file note_word +change',
		'Create a Word document for the minutes' => 'channel_file note_word +change',
		'Bu Excel dosyasındaki ürünleri ekle' => 'product +change',
		'Add the products of this Excel file' => 'product +change',
		'Sayfadaki hatalı kelimeyi düzelt' => '!channel_file',

		// Tasks, dates and the rest.
		'Bu görevi Ali\'ye ver, cumaya yetişsin' => 'task !ad +task',
		'Bana yarın için bir görev aç' => 'task +task',
		'Cuma saat 10 toplantısını 11\'e al' => 'plan_item',
		'Anneler Günü reklamını yayından kaldır' => 'ad',
		'Turn off the summer ad' => 'ad',
		'Add a new address for Zeynep' => '!ad',
		'Son yoruma teşekkür yaz' => 'comment !form +site',
		'Üst menüye Hakkımızda ekle' => 'menu_item',

		// A new product and a new record, however the line begins: the kinds
		// only a flow's job writes are not a person's.
		'Yeni ürün ekle: kodu PG-TEST-CAY, adı "pg-test Çay", fiyatı 5 dolar, barkodu 8690000000012, içeriği 250 g. Satışa açma.' => 'product !product_new',
		'Şu ürünü ekle: kodu PG-TEST-CAY, adı "pg-test Çay", fiyatı 5 dolar, barkodu 8690000000012, içeriği 250 g. Satışa açma.' => 'product !product_new',
		'Yeni ürün ekle: kodu PG-TEST-YAG, adı "pg-test Zeytinyağı", fiyatı 12 dolar, içeriği 0,75 lt. Satışa açma.' => 'product !product_new',
		'YENİ ÜRÜN EKLE: PG-TEST-CAY' => 'product !product_new',
		'yeni urun ekle: PG-TEST-CAY' => 'product !product_new',
		'Yeni ürün ekle: PG-TEST-CAY, stoğu 20' => 'product stock !product_new',
		'Yeni bir ürün ekle: PG-TEST-CAY, 20 adet' => 'product stock !product_new',
		'Add a new product: code PG-TEST-TEA, name "pg-test Tea", price 5 dollars, barcode 8690000000012, content 250 g. Do not put it on sale.' => 'product !product_new',
		'Add this product: code PG-TEST-TEA, name "pg-test Tea", price 5 dollars, barcode 8690000000012, content 250 g. Do not put it on sale.' => 'product !product_new',
		'Add a new product: code PG-TEST-OIL, name "pg-test Olive oil", price 12 dollars, content 0.75 l. Do not put it on sale.' => 'product !product_new',
		'Add a new product: PG-TEST-TEA, stock 20' => 'product stock !product_new',
		'Yeni ürün ekle ve yeni ürün kategorisi oluştur' => 'product product_group !product_new',
		'Add a new product and a new product group' => 'product product_group !product_new',
		'Haberler sayfasına yeni kayıt ekle' => 'form page !record_new',
		'Add a new record to the team list' => 'form !record_new',
	);
}

// The kinds a line starts with, with the rules that fit the room, in English
// and in Turkish.
function workspace_ai_everyday_words_kinds()
{
	static $kinds = null;

	if ($kinds === null) {
		$guides = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_kinds_all.php') . ' guides 2>&1'), true);
		$words = array();

		foreach (glob(PG_FUNCTIONS_DIR . '/includes/local/tr/*.json') as $file) {
			$words += array_filter((array) json_decode((string) file_get_contents($file), true), 'is_string');
		}

		$kinds = array('en' => (array) ($guides['kinds'] ?? array()), 'start' => (array) ($guides['start'] ?? array()));

		foreach ($kinds['en'] as $kind => $type) {
			$kinds['tr'][$kind] = array('label' => $words[$type['label']] ?? $type['label']) + $type;
		}
	}

	return $kinds;
}

function workspace_ai_everyday_words_start($line, $language)
{
	$kinds = workspace_ai_everyday_words_kinds();
	$start = array();
	$length = 0;

	foreach (ws_ai_change_kinds_named($line, array_diff_key($kinds[$language], ws_ai_change_kinds_job())) as $kind) {
		$more = mb_strlen($kinds['start'][$kind]);

		if ($length + $more <= WS_AI_CHANGE_KINDS_ROOM) {
			$start[] = $kind;
			$length += $more;
		}
	}

	return $start;
}

function test_workspace_ai_everyday_words_start_the_right_kinds_and_tools()
{
	$wrong = array();
	$lines = workspace_ai_everyday_words_lines();
	pg_assert_true(count($lines) >= 60, 'the lines');

	foreach ($lines as $line => $told) {
		foreach (array('en', 'tr') as $language) {
			$kinds = workspace_ai_everyday_words_start($line, $language);
			$groups = ws_ai_tool_groups_called($line, false, ws_ai_change_kinds_reading($kinds));

			foreach (explode(' ', $told) as $want) {
				$name = ltrim($want, '!+-');
				$there = in_array($name, in_array($want[0], array('+', '-'), true) ? $groups : $kinds, true);

				if ($there === in_array($want[0], array('!', '-'), true)) {
					$wrong[] = $line . ' (' . $language . '): ' . $want . '; it starts ' . implode(', ', $kinds) . ' with ' . implode(', ', $groups);
				}
			}
		}
	}

	pg_assert_same('', implode("\n", $wrong));
}

// A request about one record starts with what it may set, whichever it is.
function test_workspace_ai_everyday_words_each_kind_fits_the_room()
{
	$start = workspace_ai_everyday_words_kinds()['start'];
	pg_assert_true(isset($start['product']) && (count($start) > 90), 'every kind');

	foreach ($start as $kind => $rules) {
		pg_assert_true(mb_strlen($rules) <= WS_AI_CHANGE_KINDS_ROOM, $kind . ': ' . mb_strlen($rules) . ' characters of ' . WS_AI_CHANGE_KINDS_ROOM);
	}
}

// One list of the words of a conversation, for the panel and a flow's job.
function test_workspace_ai_everyday_words_one_mail_list()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_reading.php');

	pg_assert_same(ws_ai_mail_words(), ws_ai_tool_groups()['mail']['words']);
	pg_assert_same(ws_ai_mail_words(true), ws_assist_reading_groups()['mail']['words']);
	pg_assert_same(array(), array_diff(ws_ai_mail_words(true), ws_ai_mail_words()), 'a job\'s words are among the panel\'s');
}

// Every kind and group named for its reading tool is one there is.
function test_workspace_ai_everyday_words_reading_tools()
{
	pg_assert_same(array('mail'), ws_ai_change_kinds_reading(array('mail_state')));
	pg_assert_same(array('report', 'site'), ws_ai_change_kinds_reading(array('redirect')));
	pg_assert_same(array(), ws_ai_change_kinds_reading(array('product', 'task')), 'search_records finds these');

	$source = pg_test_function_source('ws_ai_change_kinds_reading');
	preg_match_all("/'(\w+)' *=> array\(/", $source, $groups);
	pg_assert_same(array(), array_values(array_diff($groups[1], array_keys(ws_ai_tool_groups()))));
}
