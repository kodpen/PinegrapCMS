<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the carrier label driver layer (includes/fn/carrier_labels.php):
 * driver keys and definitions, what info() may declare, the answer shape and
 * what it refuses, masking of the account's secrets, the options a parcel row
 * gets, the account fields and what a post of the Shipping card decides. No
 * service and no database is reached: the test driver below lives in this
 * file and is registered with its path.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A driver with every operation, answering what its arguments ask for.
function pg_label_pgtestship_info()
{
	return array(
		'carriers' => array('aras', 'nowhere', 'yurtici', 7),
		'formats'  => array('zpl', 'png', 'pdf'),
		'services' => array('ARAS_STD' => ' Aras Standard ', 'bad code' => 'Spaced', 'NONAME' => '', 7 => 'Numbered'),
	);
}

function pg_label_pgtestship_fields()
{
	return array(
		array('name' => 'api_key', 'label' => 'API Key', 'required' => true),
		array('name' => 'api_secret', 'type' => 'secret', 'label' => 'API Secret', 'required' => true),
		array('name' => 'mode', 'type' => 'select', 'label' => 'Environment', 'options' => array('test' => 'Test', 'live' => 'Live'), 'default' => 'test'),
		array('name' => 'labels_only', 'type' => 'switch', 'label' => 'Labels only'),
	);
}

function pg_label_pgtestship_test($account)
{
	if ($account['api_secret'] === 'wrong-secret') {
		return array('success' => false, 'error' => 'Invalid key wrong-secret for ' . $account['api_key'], 'raw' => array('request' => array('secret' => 'wrong-secret')));
	}

	return array('success' => true, 'account' => 'Test Shop', 'arguments' => func_num_args());
}

function pg_label_pgtestship_create($shipment, $account)
{
	return $shipment;
}

function pg_label_pgtestship_rate($shipment, $account)
{
	return array('success' => true, 'quotes' => $shipment);
}

function pg_label_pgtestship_track($reference, $account)
{
	throw new \RuntimeException('connection reset');
}

function pg_label_pgtestship_cancel($reference, $account)
{
	return pg_label_pgtestship_undefined_helper();
}

function carrier_labels_test_register()
{
	static $done = false;

	if (!$done) {
		pg_label_driver_register('pgtestship', array('label' => 'Test Shipping', 'file' => __FILE__, 'portal' => 'https://example.com/keys'));
		$done = true;
	}
}

function carrier_labels_test_stored($values = array(), $secrets = array(), $enabled = false, $exists = true)
{
	return array(
		'values'        => $values,
		'secrets'       => $secrets,
		'secret_stored' => ($secrets !== array()),
		'readable'      => true,
		'enabled'       => $enabled,
		'exists'        => $exists,
	);
}

function test_carrier_labels_key_rules()
{
	foreach (array('aggregator', 'yurtici', 'aras_v2', str_repeat('a', 32)) as $key) {
		pg_assert_true(pg_label_key_valid($key), $key);
	}

	foreach (array('a', 'Aras', '1ship', 'ship__x', 'ship_', 'ship-x', str_repeat('a', 33), 12, null) as $key) {
		pg_assert_false(pg_label_key_valid($key), var_export($key, true));
	}

	pg_assert_same('label_a_b__c', pg_label_input_name('a_b', 'c'));
	pg_assert_same('label_yurtici', pg_label_settings_key('yurtici'));
}

function test_carrier_labels_definition_needs_label_and_safe_file()
{
	pg_assert_same(null, pg_label_driver_definition_normalize('x1', array('file' => '/a/b.php'), ''));
	pg_assert_same(null, pg_label_driver_definition_normalize('x1', array('label' => 'X', 'file' => 'b.php'), ''), 'relative file for an add-on');
	pg_assert_same(null, pg_label_driver_definition_normalize('x1', array('label' => 'X', 'file' => '/a/../b.php'), ''));
	pg_assert_same(null, pg_label_driver_definition_normalize('x1', array('label' => 'X', 'file' => '/a/b.txt'), ''));

	$definition = pg_label_driver_definition_normalize('x1', array('label' => ' X ', 'file' => 'b.php', 'portal' => 'http://insecure.example'), '/dir/');
	pg_assert_same(array('key' => 'x1', 'label' => 'X', 'file' => '/dir/b.php', 'portal' => ''), $definition);
}

function test_carrier_labels_register_refuses_taken_key()
{
	carrier_labels_test_register();

	pg_assert_true(pg_label_driver('pgtestship') !== null);
	pg_assert_false(pg_label_driver_register('pgtestship', array('label' => 'Again', 'file' => __FILE__)));
	pg_assert_same('Test Shipping', pg_label_driver('pgtestship')['label']);
}

// Only carriers and formats the store knows, so the card and the shipment
// row never see a name of the service's own.
function test_carrier_labels_info_keeps_known_carriers_and_formats()
{
	carrier_labels_test_register();

	pg_assert_same(array('carriers' => array('yurtici', 'aras'), 'formats' => array('pdf', 'zpl'), 'services' => array('ARAS_STD' => 'Aras Standard'), 'rates' => 'address', 'collects' => false), pg_label_info('pgtestship'));
	pg_assert_same(array('carriers' => array(), 'formats' => array(), 'services' => array(), 'rates' => 'address', 'collects' => false), pg_label_info('nodriver'));
	pg_assert_same('national', pg_label_info_normalize(array('rates' => 'national'))['rates']);
	pg_assert_same('address', pg_label_info_normalize(array('rates' => 'city'))['rates']);
}

function test_carrier_labels_can_asks_the_functions()
{
	carrier_labels_test_register();

	pg_assert_true(pg_label_can('pgtestship', 'create'));
	pg_assert_false(pg_label_can('pgtestship', 'label'));
	pg_assert_false(pg_label_can('pgtestship', 'info'), 'info is not an operation');
	pg_assert_false(pg_label_can('nodriver', 'create'));
}

function test_carrier_labels_answer_drops_unknown_keys()
{
	$answer = pg_label_answer('create', array(
		'success'         => true,
		'reference'       => 'SHP-1001',
		'tracking_number' => ' 1234567890 ',
		'carrier'         => 'Aras Kargo',
		'tracking_url'    => 'https://kargotakip.example/1234567890',
		'status'          => 'created',
		'status_at'       => 1790000000,
		'cod_amount'      => 5000,
		'aggregator_fee'  => '12.40',
	));

	pg_assert_true($answer['success']);
	pg_assert_same('1234567890', $answer['tracking_number']);
	pg_assert_same('aras', $answer['carrier']);
	pg_assert_same('created', $answer['status']);
	pg_assert_same(1790000000, $answer['status_at']);
	pg_assert_false(array_key_exists('cod_amount', $answer));
	pg_assert_false(array_key_exists('aggregator_fee', $answer));
}

function test_carrier_labels_answer_refuses_what_cannot_be_trusted()
{
	$answer = pg_label_answer('create', array('success' => true, 'reference' => 'SHP-1', 'tracking_number' => '12'));
	pg_assert_false($answer['success'], 'too short a number');
	pg_assert_true($answer['unclear']);

	$answer = pg_label_answer('create', array('success' => true, 'tracking_number' => '1234567890'));
	pg_assert_false($answer['success'], 'no reference');

	$answer = pg_label_answer('label', array('success' => true, 'label' => 'not a pdf', 'label_format' => 'pdf'));
	pg_assert_false($answer['success'], 'not a PDF');
	pg_assert_same('', $answer['label']);

	$answer = pg_label_answer('label', array('success' => true, 'label' => "%PDF-1.4\n", 'label_format' => 'pdf'));
	pg_assert_true($answer['success']);
	pg_assert_same("%PDF-1.4\n", $answer['label']);

	$answer = pg_label_answer('label', array('success' => true, 'label' => "^XA^FO50,50^FDx^FS^XZ", 'label_format' => 'zpl'));
	pg_assert_true($answer['success']);

	$answer = pg_label_answer('track', array('success' => true, 'status' => 'lost_somewhere'));
	pg_assert_false($answer['success'], 'unknown status');

	$answer = pg_label_answer('create', array('success' => true, 'reference' => 'SHP-1', 'tracking_number' => '1234567890', 'tracking_url' => 'javascript:alert(1)', 'carrier' => 'Unheard Of Cargo'));
	pg_assert_true($answer['success']);
	pg_assert_same('', $answer['tracking_url']);
	pg_assert_same('', $answer['carrier']);

	$answer = pg_label_answer('test', 'yes');
	pg_assert_false($answer['success']);
	pg_assert_true($answer['error'] !== '');

	$answer = pg_label_answer('test', array('success' => 1));
	pg_assert_false($answer['success'], 'only true is success');
}

// A quote is charged at checkout as it stands: one that is not a whole
// amount of 0 or more with a service and a currency is dropped.
function test_carrier_labels_answer_keeps_only_quotes_that_can_be_charged()
{
	$answer = pg_label_answer('rate', array('success' => true, 'quotes' => array(
		array('service' => ' YURTICI_STANDART ', 'carrier' => 'Yurtiçi Kargo', 'amount' => 13140, 'currency' => 'try', 'fee' => 5),
		array('service' => 'FREE', 'amount' => 0, 'currency' => 'EUR'),
		array('service' => 'DECIMAL', 'amount' => 131.4, 'currency' => 'TRY'),
		array('service' => 'TEXT', 'amount' => '13140', 'currency' => 'TRY'),
		array('service' => 'NEGATIVE', 'amount' => -1, 'currency' => 'TRY'),
		array('service' => 'two words', 'amount' => 100, 'currency' => 'TRY'),
		array('service' => str_repeat('A', 61), 'amount' => 100, 'currency' => 'TRY'),
		array('service' => 'NOCURRENCY', 'amount' => 100, 'currency' => 'TL'),
		array('amount' => 100, 'currency' => 'TRY'),
		'not a quote',
	)));

	pg_assert_true($answer['success']);
	pg_assert_same(array(
		array('service' => 'YURTICI_STANDART', 'carrier' => 'yurtici', 'amount' => 13140, 'currency' => 'TRY'),
		array('service' => 'FREE', 'carrier' => '', 'amount' => 0, 'currency' => 'EUR'),
	), $answer['quotes']);
}

// A label's price is kept as the service wrote it, a plain decimal and a
// currency code; anything else is no price, never repaired.
function test_carrier_labels_answer_keeps_a_price_it_can_read()
{
	$keep = function ($price) {
		return pg_label_answer('create', array('success' => true, 'reference' => 'R1', 'tracking_number' => 'TRK12345', 'price' => $price))['price'];
	};

	pg_assert_same(array('value' => '24.10', 'currency' => 'TRY'), $keep(array('value' => ' 24.10 ', 'currency' => 'try')));
	pg_assert_same(array('value' => '0', 'currency' => 'EUR'), $keep(array('value' => 0, 'currency' => 'EUR')));
	pg_assert_same(array('value' => '6.123456', 'currency' => 'EUR'), $keep(array('value' => '6.123456', 'currency' => 'EUR')));

	foreach (array(
		array('value' => '24,10', 'currency' => 'TRY'),
		array('value' => '-1.00', 'currency' => 'TRY'),
		array('value' => 24.1, 'currency' => 'TRY'),
		array('value' => '1.2345678', 'currency' => 'EUR'),
		array('value' => '24.10', 'currency' => 'TL'),
		array('value' => '24.10'),
		'24.10 TRY',
	) as $price) {
		pg_assert_same(array(), $keep($price), json_encode($price));
	}

	pg_assert_same(array(), pg_label_answer('create', array('success' => true))['price'], 'no price given');
	pg_assert_same(array(), pg_label_failure('x')['price']);
}

function test_carrier_labels_rate_without_a_quote_is_a_plain_failure()
{
	carrier_labels_test_register();

	pg_assert_true(pg_label_can('pgtestship', 'rate'));

	$answer = pg_label_call('pgtestship', 'rate', array(array(array('service' => 'X', 'amount' => 1.5, 'currency' => 'TRY')), array()));
	pg_assert_false($answer['success']);
	pg_assert_false($answer['unclear'], 'asking for a price changes nothing');
	pg_assert_same(array(), $answer['quotes']);
	pg_assert_true($answer['error'] !== '');

	$answer = pg_label_call('pgtestship', 'rate', array(array(array('service' => 'X', 'amount' => 150, 'currency' => 'TRY')), array()));
	pg_assert_true($answer['success']);
	pg_assert_same(150, $answer['quotes'][0]['amount']);
}

function test_carrier_labels_call_pads_arguments_and_masks_secrets()
{
	carrier_labels_test_register();

	$answer = pg_label_call('pgtestship', 'test', array(array('api_key' => 'K1', 'api_secret' => 'right-secret', 'mode' => 'test'), 'extra'));
	pg_assert_true($answer['success']);
	pg_assert_same('Test Shop', $answer['account']);

	$answer = pg_label_call('pgtestship', 'test', array(array('api_key' => 'K1', 'api_secret' => 'wrong-secret', 'mode' => 'test')));
	pg_assert_false($answer['success']);
	pg_assert_same('Invalid key **** for K1', $answer['error']);
	pg_assert_same('****', $answer['raw']['request']['secret']);
}

function test_carrier_labels_call_failures()
{
	carrier_labels_test_register();

	$answer = pg_label_call('pgtestship', 'track', array('SHP-1', array()));
	pg_assert_false($answer['success']);
	pg_assert_true($answer['unclear'], 'an exception may have gone out');
	pg_assert_same('RuntimeException', $answer['raw']['exception']);

	$answer = pg_label_call('pgtestship', 'cancel', array('SHP-1', array()));
	pg_assert_false($answer['success']);
	pg_assert_false($answer['unclear'], 'an Error stops before sending');

	pg_assert_false(pg_label_call('pgtestship', 'label', array())['success']);
	pg_assert_false(pg_label_call('pgtestship', 'explode', array())['success']);
	pg_assert_false(pg_label_call('nodriver', 'test', array())['success']);
}

// The parcel row gets the columns every row has, never the service's own.
function test_carrier_labels_shipment_options()
{
	carrier_labels_test_register();

	$answer = pg_label_call('pgtestship', 'create', array(array(
		'success'         => true,
		'reference'       => 'AGG-77',
		'tracking_number' => '1234567890',
		'carrier'         => 'yurtici',
		'tracking_url'    => 'https://www.yurticikargo.com/x',
		'barcode'         => 'B123',
	), array()));

	pg_assert_true($answer['success']);
	pg_assert_same(array('source' => 'carrier', 'carrier' => 'yurtici', 'tracking_url' => 'https://www.yurticikargo.com/x'), pg_label_shipment_options($answer));
	pg_assert_same(array('source' => 'carrier'), pg_label_shipment_options(pg_label_answer('create', array('success' => true, 'reference' => 'A', 'tracking_number' => '1234567890'))));
}

function test_carrier_labels_fields_and_account()
{
	carrier_labels_test_register();

	$fields = pg_label_fields('pgtestship');
	pg_assert_same(array('api_key', 'api_secret', 'mode'), array_column($fields, 'name'), 'switches left out');
	pg_assert_same(array(), pg_label_fields('nodriver'));

	$account = pg_label_account($fields, carrier_labels_test_stored(array('api_key' => 'K1'), array('api_secret' => 'S1')));
	pg_assert_same(array('api_key' => 'K1', 'api_secret' => 'S1', 'mode' => 'test'), $account);
}

function test_carrier_labels_decide_not_posted()
{
	carrier_labels_test_register();

	pg_assert_same(array('posted' => false), pg_label_settings_decide('pgtestship', pg_label_fields('pgtestship'), array('ups_client_id' => ''), carrier_labels_test_stored()));
}

function test_carrier_labels_decide_required_only_when_on()
{
	carrier_labels_test_register();
	$fields = pg_label_fields('pgtestship');

	$off = pg_label_settings_decide('pgtestship', $fields, array('label_pgtestship__present' => '1'), carrier_labels_test_stored(array(), array(), false, false));
	pg_assert_same(array(), $off['marks']);
	pg_assert_false($off['changed'], 'no row for a driver never set up');

	$on = pg_label_settings_decide('pgtestship', $fields, array('label_pgtestship__present' => '1', 'label_pgtestship__enabled' => '1'), carrier_labels_test_stored(array(), array(), false, false));
	pg_assert_same(array('label_pgtestship__api_key', 'label_pgtestship__api_secret'), array_keys($on['marks']));
	pg_assert_true($on['changed']);
}

function test_carrier_labels_decide_keeps_stored_secret()
{
	carrier_labels_test_register();
	$fields = pg_label_fields('pgtestship');
	$stored = carrier_labels_test_stored(array('api_key' => 'K1', 'mode' => 'live'), array('api_secret' => 'S1'), true);

	$post = array(
		'label_pgtestship__present'    => '1',
		'label_pgtestship__enabled'    => '1',
		'label_pgtestship__api_key'    => ' K1 ',
		'label_pgtestship__api_secret' => '',
		'label_pgtestship__mode'       => 'nonsense',
		'label_test'                   => 'pgtestship',
	);

	$decision = pg_label_settings_decide('pgtestship', $fields, $post, $stored);
	pg_assert_same(array(), $decision['marks']);
	pg_assert_same(array(), $decision['secrets']);
	pg_assert_same(array('api_key' => 'K1', 'mode' => 'live'), $decision['values']);
	pg_assert_false($decision['changed'], 'nothing changed');
	pg_assert_true($decision['test']);

	$post['label_pgtestship__api_secret'] = 'S2';
	$post['label_test'] = 'other';
	$decision = pg_label_settings_decide('pgtestship', $fields, $post, $stored);
	pg_assert_same(array('api_secret' => 'S2'), $decision['secrets']);
	pg_assert_true($decision['changed']);
	pg_assert_false($decision['test']);

	unset($post['label_pgtestship__enabled']);
	$post['label_pgtestship__api_secret'] = '';
	$decision = pg_label_settings_decide('pgtestship', $fields, $post, $stored);
	pg_assert_false($decision['enabled']);
	pg_assert_true($decision['changed'], 'switched off');
}

function test_carrier_labels_mask_walks_arrays()
{
	pg_assert_same(array('a' => '****x', 'b' => array('c' => 'y****'), 'n' => 5), pg_label_mask(array('a' => 'sec1x', 'b' => array('c' => 'ysec2')), array('sec1', 'sec2')) + array('n' => 5));
}

function carrier_labels_test_svg($inside = '<text x="10" y="20">10042</text>')
{
	return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="100mm" height="150mm" viewBox="0 0 400 600">' . $inside . '</svg>';
}

function test_carrier_labels_svg_needs_an_svg_root()
{
	pg_assert_true(in_array('svg', pg_label_formats(), true));
	pg_assert_true(pg_label_document_valid(carrier_labels_test_svg(), 'svg'));
	pg_assert_true(pg_label_document_valid("\xEF\xBB\xBF<!-- label --><svg><rect width=\"1\" height=\"1\"/></svg>", 'svg'), 'byte order mark and comment');
	pg_assert_false(pg_label_document_valid('<html><svg></svg></html>', 'svg'), 'not the root');
	pg_assert_false(pg_label_document_valid('<svgx></svgx>', 'svg'));
	pg_assert_false(pg_label_document_valid('<svg width="1">', 'svg'), 'never closed');
	pg_assert_false(pg_label_document_valid("%PDF-1.4\n", 'svg'));
	pg_assert_false(pg_label_document_valid(carrier_labels_test_svg(), 'pdf'));

	$answer = pg_label_answer('label', array('success' => true, 'label' => carrier_labels_test_svg(), 'label_format' => 'svg'));
	pg_assert_true($answer['success']);
	pg_assert_same('svg', $answer['label_format']);
}

function test_carrier_labels_svg_refuses_external_references()
{
	$refused = array(
		'image href'       => '<image href="https://evil.example/p.png" width="1" height="1"/>',
		'xlink href'       => '<image xlink:href="//evil.example/p.png"/>',
		'link'             => '<a href="javascript:alert(1)"><text>x</text></a>',
		'encoded link'     => '<a xlink:href="&#106;avascript:alert(1)"><text>x</text></a>',
		'use of a file'    => '<use href="other.svg#a"/>',
		'style url'        => '<rect style="fill:url(https://evil.example/x)"/>',
		'fill url'         => '<rect fill="url(\'http://evil.example/x\')"/>',
		'import'           => '<style>@import "https://evil.example/a.css";</style>',
		'script'           => '<script>alert(1)</script>',
		'event'            => '<rect onload="alert(1)"/>',
		'foreign object'   => '<foreignObject><iframe src="https://evil.example"></iframe></foreignObject>',
		'nested svg image' => '<image href="data:image/svg+xml;base64,PHN2Zz48L3N2Zz4="/>',
	);

	foreach ($refused as $name => $inside) {
		pg_assert_false(pg_label_svg_valid(carrier_labels_test_svg($inside)), $name);
	}

	pg_assert_false(pg_label_svg_valid('<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]><svg>&x;</svg>'), 'entities');
	pg_assert_false(pg_label_svg_valid('<?xml-stylesheet href="https://evil.example/a.css"?><svg></svg>'), 'stylesheet');

	pg_assert_true(pg_label_svg_valid(carrier_labels_test_svg('<defs><path id="b" d="M0 0h2v40H0z"/></defs><use xlink:href="#b"/><rect fill="url(#g)"/><image href="data:image/png;base64,iVBORw0KGgo=" width="10" height="10"/>')), 'own references and an embedded PNG');
	pg_assert_true(pg_label_svg_valid(carrier_labels_test_svg('<text>Teslim: Ayşe, Konak</text>')), 'text naming no address');
}

// A national price list is cached once for every address; an address-priced
// one per country and postal code.
function test_carrier_labels_rate_zone()
{
	$recipient = array('country' => 'nl', 'zip' => '5611 em');

	pg_assert_same('', pg_label_rate_zone(array('rates' => 'national'), $recipient));
	pg_assert_same('NL-5611EM', pg_label_rate_zone(array('rates' => 'address'), $recipient));
	pg_assert_same('GB-E161ZE', pg_label_rate_zone(array(), array('country' => 'GB', 'zip' => 'E16 1ZE')));
	pg_assert_same('DE-', pg_label_rate_zone(array(), array('country' => 'DE')));
	pg_assert_same('----', pg_label_rate_zone(array(), array('zip' => "-'\"")));
	pg_assert_same(40, strlen(pg_label_rate_zone(array(), array('country' => 'US', 'zip' => str_repeat('9', 60)))));
}

function test_carrier_labels_decide_auto_label()
{
	carrier_labels_test_register();
	$fields = pg_label_fields('pgtestship');
	$values = array('api_key' => 'k', 'mode' => 'test');
	$post = array('label_pgtestship__present' => '1', 'label_pgtestship__enabled' => '1', 'label_pgtestship__api_key' => 'k', 'label_pgtestship__mode' => 'test', 'label_pgtestship__auto_label' => '1');

	// Turned on: the time it was turned on is kept with it.
	$on = pg_label_settings_decide('pgtestship', $fields, $post, carrier_labels_test_stored($values, array('api_secret' => 's'), true), 1000);
	pg_assert_true($on['changed']);
	pg_assert_same('1', $on['values']['auto_label']);
	pg_assert_same('1000', $on['values']['auto_label_since']);

	// Left on: the first time stays and nothing changes.
	$kept = $values + array('auto_label' => '1', 'auto_label_since' => '1000');
	$again = pg_label_settings_decide('pgtestship', $fields, $post, carrier_labels_test_stored($kept, array('api_secret' => 's'), true), 5000);
	pg_assert_false($again['changed']);
	pg_assert_same('1000', $again['values']['auto_label_since']);

	// The driver back on after being off: orders paid meanwhile get none.
	$back = pg_label_settings_decide('pgtestship', $fields, $post, carrier_labels_test_stored($kept, array('api_secret' => 's'), false), 5000);
	pg_assert_same('5000', $back['values']['auto_label_since']);

	// Turned off: both values go, and that is a change.
	unset($post['label_pgtestship__auto_label']);
	$off = pg_label_settings_decide('pgtestship', $fields, $post, carrier_labels_test_stored($kept, array('api_secret' => 's'), true), 5000);
	pg_assert_true($off['changed']);
	pg_assert_false(isset($off['values']['auto_label']));
	pg_assert_false(isset($off['values']['auto_label_since']));

	// Never on with the driver off.
	$post['label_pgtestship__auto_label'] = '1';
	unset($post['label_pgtestship__enabled']);
	$driver_off = pg_label_settings_decide('pgtestship', $fields, $post, carrier_labels_test_stored($values, array('api_secret' => 's'), true), 5000);
	pg_assert_false(isset($driver_off['values']['auto_label']));
}

// The format a label is fetched again in: the one the label was made in, else
// the account's Label Format, else the driver's first.
function test_carrier_labels_fetch_format_follows_the_account()
{
	$info = array('formats' => array('pdf', 'zpl'));

	pg_assert_same('zpl', pg_label_fetch_format($info, array('label_format' => 'zpl')), 'the account asks for ZPL');
	pg_assert_same('pdf', pg_label_fetch_format($info, array('label_format' => 'zpl'), 'pdf'), 'the label was made as a PDF');
	pg_assert_same('zpl', pg_label_fetch_format($info, array('label_format' => 'zpl'), ''), 'a label kept without a document');
	pg_assert_same('pdf', pg_label_fetch_format($info, array('label_format' => 'png')), 'a format the driver does not give');
	pg_assert_same('pdf', pg_label_fetch_format($info, array()));
	pg_assert_same('svg', pg_label_fetch_format(array('formats' => array('svg')), array('label_format' => 'zpl')));
	pg_assert_same('pdf', pg_label_fetch_format(array('formats' => array()), array()));
}
