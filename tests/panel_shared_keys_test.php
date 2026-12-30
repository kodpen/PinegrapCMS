<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Short shared keys read in the sense of each screen: SEO stays SEO, the
 * cheque direction filter has its own key beside the cheque status, the
 * uptime note names uptime monitors, the audit trail's action has its own
 * "created" key, and the visitor report's order steps
 * and page views read as the order flow, not as data recovery. The Page
 * Design Studio's labels ask a key with their sense in brackets, and the
 * plain word where a language has no such key.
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
require_once(__DIR__ . '/helpers/language_map.php');

function panel_shared_keys_source($path)
{
	return (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/' . $path);
}

function test_panel_shared_keys_seo_is_seo()
{
	$map = pg_test_language_map();

	pg_assert_same('SEO', $map['SEO'] ?? null, 'SEO');
}

function test_panel_shared_keys_cheque_direction_has_its_own_key()
{
	$map = pg_test_language_map();

	pg_assert_same('Verilen', $map['Given out'] ?? null, 'Given out');
	// The cheque status and the privacy export's consent state keep "Given".
	pg_assert_same('Verildi', $map['Given'] ?? null, 'Given');

	$source = panel_shared_keys_source('erp_cheques.php');

	pg_assert_false(strpos($source, "lang('Given')") !== false, 'erp_cheques.php has no lang(\'Given\')');
	pg_assert_same(2, substr_count($source, "lang('Given out')"), 'erp_cheques.php direction label and filter');
}

// The audit trail's action reads "Oluşturuldu" under its own key; "Created"
// stays "Oluşturulma", the column header of about 30 lists.
function test_panel_shared_keys_audit_action_has_its_own_key()
{
	$map = pg_test_language_map();

	pg_assert_same('Oluşturuldu', $map['Record created'] ?? null, 'Record created');
	pg_assert_same('Oluşturulma', $map['Created'] ?? null, 'Created');

	$source = panel_shared_keys_source('includes/fn/audit_view.php');

	pg_assert_true(strpos($source, "'create'  => lang('Record created')") !== false, 'audit action create label');
	pg_assert_false(strpos($source, "lang('Created')") !== false, 'audit_view.php has no lang(\'Created\')');
}

function test_panel_shared_keys_uptime_note_names_uptime_monitors()
{
	$map = pg_test_language_map();
	$key = 'Uptime monitors can poll this address. It answers 200 while the site is up and its general job runs, and 503 during maintenance or when the general job has stopped:';

	pg_assert_true(isset($map[$key]), 'uptime note key exists');
	pg_assert_same(0, strpos($map[$key] ?? '', 'Çalışma süresi (uptime) izleyicileri '), 'uptime note prefix');
	pg_assert_same(':', substr($map[$key] ?? '', -1), 'uptime note keeps its colon');
}

function test_panel_shared_keys_visitor_report_order_steps()
{
	$map = pg_test_language_map();
	$expected = array(
		'Order Checked Out' => 'Ödemeye Geçildi',
		'Order Not Checked Out' => 'Ödemeye Geçilmedi',
		'Checked Out' => 'Ödemeye geçildi',
		'Not Checked Out' => 'Ödemeye geçilmedi',
		'Order Retrieved' => 'Sipariş Geri Çağrıldı',
		'Order Not Retrieved' => 'Sipariş Geri Çağrılmadı',
		'Retrieved' => 'Geri çağrıldı',
		'Not Retrieved' => 'Geri çağrılmadı',
		'Reorder/Retrieve Order Next Page' => 'Siparişi Yinele/Geri Çağır Sonraki Sayfası',
		'Retrieve' => 'Geri Çağır',
		'The order is complete. You may only retrieve incomplete orders.' => 'Sipariş tamamlanmış. Yalnızca tamamlanmamış siparişleri geri çağırabilirsiniz.',
		'Page Views' => 'Sayfa Görüntüleme',
	);

	foreach ($expected as $key => $value) {
		pg_assert_same($value, $map[$key] ?? null, $key);
	}
}

// The comments quote starter is named "Alıntılar" under its own key; "Quotes"
// stays the ERP quotations screen. The product rating line reads its count
// word from a visible key; "reviews" stays the design templates' address slug.
function test_panel_shared_keys_starter_labels_have_their_own_keys()
{
	$map = pg_test_language_map();

	pg_assert_same('Alıntılar', $map['Quotations'] ?? null, 'Quotations');
	pg_assert_same('Fiyat Teklifleri', $map['Quotes'] ?? null, 'Quotes');
	pg_assert_same('değerlendirme', $map['review(s)'] ?? null, 'review(s)');
	pg_assert_same('degerlendirmeler', $map['reviews'] ?? null, 'reviews');

	$source = panel_shared_keys_source('includes/fn/widgets_starters.php');

	pg_assert_true(strpos($source, "'label' => lang('Quotations')") !== false, 'quote starter label');
	pg_assert_true(strpos($source, "lang('review(s)')") !== false, 'rating count word');
	pg_assert_false(strpos($source, "lang('Quotes')") !== false, 'widgets_starters.php has no lang(\'Quotes\')');
	pg_assert_false(strpos($source, "lang('reviews')") !== false, 'widgets_starters.php has no lang(\'reviews\')');
}

// A revision's source is a noun under its own key, not the Edit and Restore
// button labels that sit beside Compare and Load.
function test_panel_shared_keys_revision_sources_are_nouns()
{
	$map = pg_test_language_map();

	pg_assert_same('Düzenleme', $map['Edited'] ?? null, 'Edited');
	pg_assert_same('Geri yükleme', $map['Restoration'] ?? null, 'Restoration');
	pg_assert_same('Düzenle', $map['Edit'] ?? null, 'Edit');
	pg_assert_same('Geri Yükle', $map['Restore'] ?? null, 'Restore');

	$source = panel_shared_keys_source('includes/fn/record_revisions.php');
	$start = (int) strpos($source, 'function pg_record_revision_source_label(');
	$body = substr($source, $start, (int) strpos($source, "\n}\n", $start) - $start);

	pg_assert_true(strpos($body, "lang('Edited')") !== false, 'edit source label');
	pg_assert_true(strpos($body, "lang('Restoration')") !== false, 'restore source label');
	pg_assert_false(strpos($body, "lang('Edit')") !== false, 'no Edit button key');
	pg_assert_false(strpos($body, "lang('Restore')") !== false, 'no Restore button key');
}

// The audit trail's type and action names have their own keys: "Return" is
// the ERP return invoice, and Cancelled, Refunded, Exported and Merged are
// states or column headers elsewhere.
function test_panel_shared_keys_audit_names_have_their_own_keys()
{
	$map = pg_test_language_map();

	pg_assert_same('İade talebi', $map['Return request'] ?? null, 'Return request');
	pg_assert_same('İptal edildi', $map['Record cancelled'] ?? null, 'Record cancelled');
	pg_assert_same('İade edildi', $map['Record refunded'] ?? null, 'Record refunded');
	pg_assert_same('Dışa aktarıldı', $map['Record exported'] ?? null, 'Record exported');
	pg_assert_same('Birleştirildi', $map['Records merged'] ?? null, 'Records merged');
	pg_assert_same('İade Faturası', $map['Return'] ?? null, 'Return keeps the ERP sense');

	$labels = pg_audit_view_labels('type') + pg_audit_view_labels('action');

	pg_assert_same(lang('Return request'), $labels['order_return'], 'order_return type');
	pg_assert_same(lang('Record cancelled'), pg_audit_view_labels('action')['cancel'], 'cancel action');
	pg_assert_same(lang('Record refunded'), pg_audit_view_labels('action')['refund'], 'refund action');
	pg_assert_same(lang('Record exported'), pg_audit_view_labels('action')['export'], 'export action');
	pg_assert_same(lang('Records merged'), pg_audit_view_labels('action')['merge'], 'merge action');
}

// "Return" is the ERP's return invoice: a flow's values name the return's
// number and the run by keys of their own, in every language of the panel.
function test_panel_shared_keys_flow_values_name_their_own_record()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_runs.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_anchors.php');

	$labels = array();

	foreach (ws_flow_event_outputs() as $event => $values) {
		foreach ($values as $value) {
			if (in_array($value['key'], array('return_id', 'run_id'), true)) {
				pg_assert_same('number', $value['type'], $event . ' ' . $value['key']);
				$labels[$value['key']][$value['label']] = true;
			}
		}
	}

	pg_assert_same(array(lang('Return No.')), array_keys($labels['return_id'] ?? array()), 'the number of a return');
	pg_assert_same(array(lang('Flow run')), array_keys($labels['run_id'] ?? array()), 'the run of a flow');
	pg_assert_same(array('key' => 'run_id', 'type' => 'number', 'label' => lang('Flow run')), ws_flow_kinds()['start_flow']['outputs'][0] ?? null, 'the run another flow started');

	pg_assert_same('İade No', pg_test_language_map()['Return No.'] ?? null, 'Return No.');
	pg_assert_same('Akış çalıştırması', pg_test_language_map()['Flow run'] ?? null, 'Flow run');

	foreach (array('tr', 'de', 'fr', 'es') as $code) {
		$map = pg_test_language_map($code);

		foreach (array('Return No.', 'Flow run', 'Return request', 'Return date') as $key) {
			pg_assert_true(trim((string) ($map[$key] ?? '')) !== '', $code . ' has ' . $key);
		}
	}

	pg_assert_same('Rückfahrtsdatum', pg_test_language_map('de')['Return date'] ?? null, 'the way back of a ferry, not goods given back');
}

// A shopper's return and the way back of a ferry booking are no invoice.
function test_panel_shared_keys_return_is_the_invoice_only()
{
	$places = array(
		'includes/workspace/flow_anchors.php' => 'Return No.',
		'includes/api/resources/storefront_addresses_returns.php' => 'Return request',
		'includes/design_templates/pinegrap-ferry/bookings.php' => 'Return date',
	);

	foreach ($places as $file => $key) {
		$source = panel_shared_keys_source($file);

		pg_assert_false(strpos($source, "lang('Return')"), $file . ' does not ask for the return invoice');
		pg_assert_true(strpos($source, "lang('" . $key . "')") !== false, $file . ' asks for ' . $key);
	}
}

// The UTM field reads "Mecra" under its own key; "Medium" stays "Orta", a
// size and a font weight.
function test_panel_shared_keys_utm_medium_has_its_own_key()
{
	$map = pg_test_language_map();

	pg_assert_same('Mecra', $map['UTM medium'] ?? null, 'UTM medium');
	pg_assert_same('Orta', $map['Medium'] ?? null, 'Medium');

	foreach (array('view_visitor_report.php', 'view_order_report.php', 'view_visitor.php') as $path) {
		pg_assert_false(strpos(panel_shared_keys_source($path), "lang('Medium')") !== false, $path . ' has no lang(\'Medium\')');
	}
}

// key => array(the plain word, Turkish, how often each script asks it).
function panel_shared_keys_studio_labels()
{
	$studio = 'style_designer.src.js';

	return array(
		'State (condition)' => array('State', 'Durum', array($studio => 3, 'style_designer_blocks_course.js' => 1)),
		'Property (of a style)' => array('Property', 'Özellik', array($studio => 10)),
		'Answer by (date)' => array('Answer by', 'Son yanıt tarihi', array($studio => 1)),
		'Black (colour)' => array('Black', 'Siyah', array($studio => 1)),
		'Contact (ways to get in touch)' => array('Contact', 'İletişim', array($studio => 3, 'style_designer_sketchbuild.js' => 1)),
		'Near (when close)' => array('Near', 'Yakınken', array($studio => 1)),
		'Frequency (of payments)' => array('Frequency', 'Ödeme sıklığı', array($studio => 5)),
		'Visit (to the site)' => array('Visit', 'Ziyaret', array('style_designer_previewas.js' => 1)),
		'First visit (to the site)' => array('First visit', 'İlk ziyaret', array('style_designer_previewas.js' => 1)),
		'Returning (visitor)' => array('Returning', 'Tekrar gelen', array('style_designer_previewas.js' => 1)),
		'Passes (a check)' => array('Passes', 'Yeterli', array('style_designer_styleguide.js' => 1)),
		'Point (of an arrow)' => array('Point', 'Uç', array('style_designer_shape.js' => 2)),
		'Points (which way)' => array('Points', 'Yön', array('style_designer_shape.js' => 2)),
		'Cover (fill the box)' => array('Cover', 'Kapla', array('style_designer_shape.js' => 1, 'style_designer_bglayers.js' => 2)),
		'Centre (position)' => array('Centre', 'Orta', array($studio => 2)),
		'Parent (element)' => array('Parent', 'Üst öğe', array($studio => 1)),
		'Origin (of a transform)' => array('Origin', 'Merkez', array($studio => 2, 'style_designer_states.js' => 1)),
		'Scale (size)' => array('Scale', 'Ölçek', array($studio => 2, 'style_designer_states.js' => 1, 'style_designer_styleguide.js' => 1)),
	);
}

function test_panel_shared_keys_studio_labels_ask_their_own_keys()
{
	$sources = array();
	$maps = array();

	foreach (array('tr', 'de', 'es', 'fr') as $code) {
		$maps[$code] = pg_test_language_map($code);
	}

	foreach (panel_shared_keys_studio_labels() as $key => $label) {
		list($plain, $turkish, $places) = $label;

		pg_assert_same($turkish, $maps['tr'][$key] ?? null, $key);

		foreach (array('de', 'es', 'fr') as $code) {
			pg_assert_true(isset($maps[$code][$key]), $key . ' in ' . $code);
			pg_assert_false(strpos($maps[$code][$key] ?? '', '(') !== false, $key . ' has no bracket in ' . $code);
		}

		foreach ($places as $file => $count) {
			if (!isset($sources[$file])) {
				$sources[$file] = panel_shared_keys_source('assets/js/' . $file);
			}
			pg_assert_same($count, substr_count($sources[$file], "_sdT('" . $key . "', null, '" . $plain . "')"), $key . ' in ' . $file);
		}
	}

	// The address fields keep the province, the link target its frame, and the
	// entrance animation its growth.
	pg_assert_true(substr_count($sources['style_designer.src.js'], "_sdT('State')") >= 5, 'the address State fields');
	pg_assert_contains("_sdT('Parent')", $sources['style_designer.src.js'], 'the link target');
	pg_assert_contains("_sdT('Scale')", $sources['style_designer.src.js'], 'the entrance animation');
	foreach (array('Property', 'Answer by', 'Black', 'Contact', 'Near', 'Frequency', 'Centre', 'Origin') as $plain) {
		pg_assert_false(strpos($sources['style_designer.src.js'], "_sdT('" . $plain . "')") !== false, 'no plain ' . $plain . ' in the studio');
	}
}

// The ready-made sections' labels with a sense of their own: key => the plain
// word, its Turkish, and the section files that ask it and how often.
function panel_shared_keys_section_labels()
{
	return array(
		'Range (of a car)' => array('Range', 'Menzil', array('dealership' => 1)),
		'Condition (new or used)' => array('Condition', 'Durum', array('dealership' => 1)),
		'From (a place)' => array('From', 'Nereli', array('music' => 1)),
		'Release (of a record)' => array('Release', 'Yayın', array('music' => 1)),
		'Shows (concerts)' => array('Shows', 'Konserler', array('music' => 1)),
		'Tour Links (of a band)' => array('Tour Links', 'Turne Bağlantıları', array('music' => 1)),
		'From (a starting price)' => array('From', 'Başlangıç fiyatı', array('locations' => 1)),
		'Clear (sky)' => array('Clear', 'Açık', array('planetarium' => 1)),
		'About Link (what it is)' => array('About Link', 'Bilgi Bağlantısı', array('planetarium' => 1)),
		'Show Facts (of a dome show)' => array('Show Facts', 'Gösteri Bilgileri', array('planetarium' => 1)),
		'Object Card (in the sky)' => array('Object Card', 'Gök Cismi Kartı', array('planetarium' => 1)),
		'Object Facts (in the sky)' => array('Object Facts', 'Gök Cismi Bilgileri', array('planetarium' => 1)),
		'Legend (of signs)' => array('Legend', 'Açıklamalar', array('planetarium' => 1, 'campsite' => 1)),
		'Wrap (for a gift)' => array('Wrap', 'Paket', array('boutique' => 3)),
		'Number (in a list)' => array('Number', 'Numara', array('boutique' => 1, 'store' => 1)),
		'Size Card (of a ring)' => array('Size Card', 'Ölçü Kartı', array('boutique' => 1)),
		'Sizes Row (of rings)' => array('Sizes Row', 'Ölçüler Satırı', array('boutique' => 1)),
		'Room (to stay in)' => array('Room', 'Oda', array('hotel' => 1)),
		'View (from a room)' => array('View', 'Manzara', array('hotel' => 1)),
		'Work (of art)' => array('Work', 'Eser', array('artgallery' => 1)),
		'Availability (of a work)' => array('Availability', 'Satış Durumu', array('artgallery' => 1)),
		'Available (work for sale)' => array('Available', 'Satışta', array('artgallery' => 3)),
		'Sold (work)' => array('Sold', 'Satıldı', array('artgallery' => 1)),
		'Rule (a drawn line)' => array('Rule', 'Çizgi', array('artgallery' => 1)),
		'Chart (of ages)' => array('Chart', 'Yaş Tablosu', array('veterinary' => 1)),
		'7 years (of age)' => array('7 years', '7 yaş', array('veterinary' => 1)),
		'Points (in a list)' => array('Points', 'Maddeler', array('market' => 2)),
		'Pin (on a picture)' => array('Pin', 'İşaret', array('store' => 1)),
		'Scale (to compare on)' => array('Scale', 'Ölçek', array('campsite' => 1)),
	);
}

function test_panel_shared_keys_section_labels_ask_their_own_keys()
{
	$maps = array();
	foreach (array('tr', 'de', 'es', 'fr') as $code) {
		$maps[$code] = pg_test_language_map($code);
	}

	foreach (panel_shared_keys_section_labels() as $key => $label) {
		list($plain, $turkish, $places) = $label;

		pg_assert_same($turkish, $maps['tr'][$key] ?? null, $key);
		foreach (array('de', 'es', 'fr') as $code) {
			pg_assert_true(isset($maps[$code][$key]), $key . ' in ' . $code);
			pg_assert_false(strpos($maps[$code][$key] ?? '', '(') !== false, $key . ' has no bracket in ' . $code);
		}

		foreach ($places as $name => $count) {
			$source = panel_shared_keys_source('assets/js/style_designer_blocks_' . $name . '.js');
			pg_assert_same($count, substr_count($source, "_sdT('" . $key . "', null, '" . $plain . "')"), $key . ' in ' . $name);
			pg_assert_false(strpos($source, "_sdT('" . $plain . "')") !== false, 'no plain ' . $plain . ' in ' . $name);
		}
	}

	// Where German, Spanish and French had the other sense too.
	$others = array(
		array('de', 'Scale (to compare on)', 'Skala'), array('de', 'Clear (sky)', 'Klar'), array('de', 'From (a starting price)', 'Ab'),
		array('es', 'Chart (of ages)', 'Tabla de edades'), array('es', 'Room (to stay in)', 'Habitación'), array('es', 'Clear (sky)', 'Despejado'),
		array('fr', 'Chart (of ages)', 'Tableau des âges'), array('fr', 'Work (of art)', 'Œuvre'), array('fr', 'Clear (sky)', 'Dégagé'),
	);
	foreach ($others as $other) {
		pg_assert_same($other[2], $maps[$other[0]][$other[1]] ?? null, $other[1] . ' in ' . $other[0]);
	}
}

// The words the other screens read stay as they are.
function test_panel_shared_keys_studio_leaves_the_shared_words()
{
	$map = pg_test_language_map();
	$shared = array(
		'Answer by' => 'Yanıt yolu', 'Black' => 'Siyah (900)', 'First visit' => 'İlk muayene',
		'Parent' => 'Üst Çerçeve', 'Scale' => 'Büyüme', 'Cover' => 'Kapak',
	);

	foreach ($shared as $key => $value) {
		pg_assert_same($value, $map[$key] ?? null, $key);
	}
}

// The payment schedule is drawn twice, by the studio's canvas and by PHP: both
// ask the same key, so a layer has one name.
function test_panel_shared_keys_payment_frequency_is_one_key_on_both_sides()
{
	$asked = "(lang(array('string' => 'Frequency (of payments)', 'if_known' => true)) ?? lang('Frequency'))";
	$places = array('widgets_cart.php' => 1, 'widgets_lists_sources.php' => 1, 'widgets_order_form.php' => 2, 'widgets_parts.php' => 1);

	foreach ($places as $file => $count) {
		$source = panel_shared_keys_source('includes/fn/' . $file);
		pg_assert_same($count, substr_count($source, $asked), $file);
		pg_assert_same($count, substr_count($source, "lang('Frequency')"), $file . ' asks the plain word only as the fallback');
	}
}

// A key the language does not carry shows the plain word, never its bracket.
function test_panel_shared_keys_studio_third_argument()
{
	$found = array();
	$code = 1;
	@exec('node --version 2>&1', $found, $code);
	if ($code !== 0) {
		return;
	}

	$source = panel_shared_keys_source('assets/js/style_designer.src.js');
	$start = strpos($source, '    function _sdT(key, vars) {');
	$body = substr($source, $start, strpos($source, "\n    }\n", $start) + 7 - $start);
	$script = "var sdDesign = { i18n: { 'State': 'Eyalet', 'Near (close)': 'Yak\\u0131nken' } };\n" . $body
		. "var out = [_sdT('State (condition)', null, 'State'), _sdT('Near (close)', null, 'Near'), _sdT('State')];\n"
		. "sdDesign.i18n = [];\n"
		. "out.push(_sdT('State (condition)', null, 'State'), _sdT('{var:1} left (days)', 3, '{var:1} left'), _sdT('Plain {var}', 'x'));\n"
		. 'process.stdout.write(JSON.stringify(out));';
	$out = json_decode((string) shell_exec('node -e ' . escapeshellarg($script) . ' 2>&1'), true);

	pg_assert_same(array('Eyalet', 'Yakınken', 'Eyalet', 'State', '3 left', 'Plain x'), $out, 'the word shown');
}

// The History panel has one word for a snapshot.
function test_panel_shared_keys_history_panel_has_one_word_for_a_snapshot()
{
	$map = pg_test_language_map();
	$texts = array(
		'Local snapshots' => 'Yerel anlık görüntüler', 'New Snapshot' => 'Yeni anlık görüntü', 'Snapshot name:' => 'Anlık görüntü adı:',
		'There is no snapshot yet' => 'Henüz anlık görüntü yok', 'Take a Snapshot' => 'Anlık görüntü al',
	);

	foreach ($texts as $key => $value) {
		pg_assert_same($value, $map[$key] ?? null, $key);
	}

	$german = pg_test_language_map('de');
	pg_assert_same('Lokale Snapshots', $german['Local snapshots'] ?? null, 'Local snapshots in German');
}

// The service a booking or a queue number is for is "Hizmet", as the screens
// where services are kept say it; "Service" stays "Servis", a carrier's, a
// mail or DNS service and a workshop's.
function test_panel_shared_keys_booked_service_has_its_own_key()
{
	$expected = array(
		'tr' => array('Hizmet', 'Hizmetler', 'Servis'),
		'de' => array('Leistung', 'Leistungen', 'Dienst'),
		'es' => array('Servicio', 'Servicios', 'Servicio'),
		'fr' => array('Service', 'Services', 'Service'),
	);

	foreach ($expected as $code => $words) {
		$map = pg_test_language_map($code);

		pg_assert_same($words[0], $map['Service (booked)'] ?? null, $code . ': Service (booked)');
		pg_assert_same($words[1], $map['Services (booked)'] ?? null, $code . ': Services (booked)');
		pg_assert_same($words[2], $map['Service'] ?? null, $code . ': Service');
	}

	pg_assert_same('Bir hizmet seçin:', pg_test_language_map()['Choose a service:'] ?? null, 'Choose a service:');

	foreach (array('cloudflare.php', 'privacy_centre.php', 'view_shipping_methods.php', 'includes/fn/mail_transport.php', 'includes/fn/commerce_list.php',
		'includes/fn/shipping_method_list_edit.php', 'includes/forms/shipping_method_form.php') as $path) {
		pg_assert_true(strpos(panel_shared_keys_source($path), "lang('Service')") !== false, $path . ' keeps the shared key');
	}
}

// Every booking, queue and survey file, and the shared files that name a
// booking's service, read the key with the sense and never the plain word.
function test_panel_shared_keys_no_booking_file_reads_the_plain_service()
{
	$root = dirname(__DIR__) . '/pinegrap/';
	$read = array();

	foreach (array('Service', 'Services') as $word) {
		$read[] = "(lang(array('string' => '" . $word . " (booked)', 'if_known' => true)) ?? lang('" . $word . "'))";
	}

	$files = array('includes/fn/privacy_kept_threads.php', 'includes/fn/widgets_account.php', 'includes/fn/widgets_lists_order.php', 'includes/forms/contact_group_form.php',
		'includes/workspace/flow_anchors.php', 'includes/workspace/flow_record_get.php', 'includes/workspace/change_scopes.php', 'includes/workspace/ai_agenda_kinds.php',
		'messages_survey_results.php', 'edit_feedback_survey.php');

	foreach (array('*book*.php', '*queue*.php', 'includes/fn/*book*.php', 'includes/fn/*queue*.php', 'includes/api/resources/*book*.php', 'includes/api/resources/*queue*.php',
		'includes/workspace/*book*.php', 'includes/workspace/*agenda*.php') as $pattern) {
		foreach ((array) glob($root . $pattern) as $file) {
			$files[] = substr($file, strlen($root));
		}
	}

	pg_assert_true(in_array('edit_booking.php', $files, true) && in_array('edit_queue_place.php', $files, true), 'the screens are found');

	foreach (array_unique($files) as $path) {
		$rest = str_replace($read, '', panel_shared_keys_source($path));

		pg_assert_same(0, preg_match('/\blang\(\s*[\'"]Services?[\'"]/', $rest), $path . ': no plain Service');
	}

	// The Page Design Studio's twin of the bookings lists and the starter.
	$editor = panel_shared_keys_source('assets/js/style_designer.src.js');

	pg_assert_same(4, substr_count($editor, "_sdT('Service (booked)', null, 'Service')"), 'the layers and values of a booking in the editor');
	pg_assert_same(0, preg_match('/_sdT\(\'Services?\'\)/', $editor), 'no plain Service in the editor');
}

// The languages a second sense is worded in beside the English key.
function panel_shared_keys_senses($key, array $words)
{
	foreach ($words as $code => $word) {
		pg_assert_same($word, pg_test_language_map($code)[$key] ?? null, $code . ' ' . $key);
	}
}

// Every read of a plain word in these files names its sense first.
function panel_shared_keys_only_with_sense(array $files, $word, $sense)
{
	$read = array("(lang(array('string' => '" . $word . ' (' . $sense . ")', 'if_known' => true)) ?? lang('" . $word . "'))", "_sdT('" . $word . ' (' . $sense . ")', null, '" . $word . "')");

	foreach ($files as $path) {
		$source = panel_shared_keys_source($path);
		$rest = str_replace($read, '', $source, $count);

		pg_assert_true($count > 0, $path . ' asks ' . $word . ' with its sense');
		pg_assert_same(0, preg_match('/\b(?:lang|_sdT)\(\s*[\'"]' . $word . '[\'"]/', $rest), $path . ': no plain ' . $word);
	}
}

// A counter people are called to is no writing desk.
function test_panel_shared_keys_queue_desk_is_a_counter()
{
	panel_shared_keys_senses('Desk (of a queue)', array('tr' => 'Masa', 'de' => 'Schalter', 'es' => 'Puesto', 'fr' => 'Guichet'));
	panel_shared_keys_senses('Desks (of a queue)', array('tr' => 'Masalar', 'de' => 'Schalter', 'es' => 'Puestos', 'fr' => 'Guichets'));

	panel_shared_keys_only_with_sense(array('queue_report.php', 'includes/api/resources/queue.php', 'includes/workspace/flow_anchors.php', 'includes/fn/whatsapp_messages.php'), 'Desk', 'of a queue');
	panel_shared_keys_only_with_sense(array('edit_queue_place.php', 'includes/fn/walk_in_queue_places.php'), 'Desks', 'of a queue');
}

// Hours a volunteer worked are not opening hours.
function test_panel_shared_keys_volunteer_hours_are_worked()
{
	panel_shared_keys_senses('Hours (worked)', array('tr' => 'Saatler', 'de' => 'Stunden', 'es' => 'Horas', 'fr' => 'Heures'));
	panel_shared_keys_only_with_sense(array('edit_volunteer_programme.php', 'includes/fn/widgets_volunteering.php', 'includes/fn/widgets_volunteer_hours.php', 'assets/js/style_designer.src.js'), 'Hours', 'worked');
}

// CSS classes are not the lessons of a gym.
function test_panel_shared_keys_css_classes_are_not_lessons()
{
	panel_shared_keys_senses('Classes (CSS)', array('tr' => 'Sınıflar', 'de' => 'Klassen', 'es' => 'Clases', 'fr' => 'Classes'));
	panel_shared_keys_senses('Classes', array('de' => 'Kurse', 'fr' => 'Cours'));
	panel_shared_keys_only_with_sense(array('view_menus.php', 'includes/fn/menu_list_edit.php', 'includes/forms/menu_item_form.php', 'includes/forms/menu_form.php', 'assets/js/style_designer.src.js', 'assets/js/style_designer_issues.js'), 'Classes', 'CSS');
}

// The button that begins the designer's tour is no first day of a period.
function test_panel_shared_keys_tour_button_begins_the_tour()
{
	panel_shared_keys_senses('Start (the tour)', array('tr' => 'Başla', 'de' => 'Starten', 'es' => 'Empezar', 'fr' => 'Commencer'));
	panel_shared_keys_only_with_sense(array('assets/js/style_designer_tour.js'), 'Start', 'the tour');
}

function test_panel_shared_keys_the_colour_black_is_no_font_weight()
{
	panel_shared_keys_only_with_sense(array('includes/fn/office.php', 'includes/fn/look_examples.php'), 'Black', 'colour');
}

// Lines somebody draws are no lines of an invoice.
function test_panel_shared_keys_drawn_lines_are_no_invoice_lines()
{
	panel_shared_keys_senses('Lines (drawn)', array('tr' => 'Çizgiler', 'de' => 'Linien', 'es' => 'Líneas', 'fr' => 'Lignes'));
	panel_shared_keys_senses('Lines', array('tr' => 'Kalemler', 'de' => 'Positionen'));
	panel_shared_keys_only_with_sense(array('includes/fn/image_editor.php', 'includes/fn/design_themes.php'), 'Lines', 'drawn');
}

// Who follows a course is no learner of a driving school.
function test_panel_shared_keys_course_learners_do_not_learn_to_drive()
{
	panel_shared_keys_senses('Learners (of a course)', array('tr' => 'Kursiyerler', 'de' => 'Teilnehmer', 'es' => 'Alumnos', 'fr' => 'Élèves'));
	panel_shared_keys_senses('Learners', array('de' => 'Fahrschüler'));
	panel_shared_keys_only_with_sense(array('view_courses.php', 'edit_course.php'), 'Learners', 'of a course');
}

// Who is invited to an event or a channel is no guest of a hotel.
function test_panel_shared_keys_invited_guests_stay_in_no_hotel()
{
	panel_shared_keys_senses('Guests (invited)', array('tr' => 'Misafirler', 'de' => 'Gäste', 'es' => 'Invitados', 'fr' => 'Invités'));
	panel_shared_keys_senses('Guests', array('es' => 'Huéspedes'));
	panel_shared_keys_only_with_sense(array('event_check_in.php', 'includes/workspace/guests.php'), 'Guests', 'invited');
}

// Where something stands on the screen is no town or room.
function test_panel_shared_keys_a_place_on_the_screen_is_a_position()
{
	panel_shared_keys_senses('Place (on the screen)', array('tr' => 'Yer', 'de' => 'Position', 'es' => 'Posición', 'fr' => 'Position'));
	panel_shared_keys_senses('Place', array('de' => 'Ort', 'fr' => 'Lieu'));
	panel_shared_keys_only_with_sense(array('includes/forms/auto_dialog_form.php', 'includes/workspace/ai_design_part_kinds.php', 'includes/workspace/ai_board_kinds.php'), 'Place', 'on the screen');
}

// What a browser asks the server for is no wish of a person.
function test_panel_shared_keys_server_requests_are_no_wishes()
{
	panel_shared_keys_senses('Requests (to the server)', array('tr' => 'İstekler', 'de' => 'Anfragen', 'es' => 'Peticiones', 'fr' => 'Requêtes'));
	panel_shared_keys_senses('Requests', array('fr' => 'Demandes'));
	panel_shared_keys_only_with_sense(array('cloudflare.php', 'includes/dashboard/v2/cards/perf.php', 'includes/fn/not_found_log_list.php'), 'Requests', 'to the server');
}

// The networks a page is shared on are not work somebody sells, and sold work is no network.
function test_panel_shared_keys_services_are_networks_or_sold_work()
{
	panel_shared_keys_senses('Services (networks)', array('tr' => 'Servisler', 'de' => 'Dienste', 'es' => 'Servicios', 'fr' => 'Services'));
	panel_shared_keys_senses('Services (booked)', array('tr' => 'Hizmetler', 'de' => 'Leistungen'));
	panel_shared_keys_only_with_sense(array('includes/settings/features.php'), 'Services', 'networks');
	panel_shared_keys_only_with_sense(array('oss_report.php', 'includes/fn/site_brief.php'), 'Services', 'booked');
}

// The sample page of the look examples is a home page; "Home" is where a contact lives.
function test_panel_shared_keys_a_home_page_is_no_home_address()
{
	panel_shared_keys_senses('Home', array('tr' => 'Ev', 'de' => 'Privat'));
	$source = panel_shared_keys_source('includes/fn/look_examples.php');

	pg_assert_true(strpos($source, "'page_name' => lang('Home page')") !== false, 'the sample page is a home page');
	pg_assert_false(strpos($source, "lang('Home')") !== false, 'look_examples.php has no plain Home');
}
