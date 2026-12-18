<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the reader of incoming e-invoices (includes/erp/edoc/ubl.php):
 * erp_ubl_unpack() takes the XML out of the zip a provider wraps it in, and
 * erp_ubl_read() turns the UBL-TR XML into the header, lines and totals in
 * kurus. The archives and invoices are built here, small.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/ubl.php');

/**
 * A zip archive of the given entries, written as integrators write it: a
 * local header and the data per entry, then the central directory and its
 * end record.
 *
 * @param array $entries  name => content
 * @param bool  $deflate  Deflated (method 8) or stored (method 0)
 * @return string
 */
function erp_ubl_test_zip($entries, $deflate)
{
	$local = '';
	$central = '';

	foreach ($entries as $name => $content) {
		$method = $deflate ? 8 : 0;
		$data = $deflate ? gzdeflate($content) : $content;
		$crc = crc32($content);
		// A modification time and date that are not zero, as every tool writes.
		$fields = pack('vvvVVVvv', $method, 0x6000, 0x5A91, $crc, strlen($data), strlen($content), strlen($name), 0);
		$offset = strlen($local);

		$local .= "PK\x03\x04" . pack('vv', 20, 0) . $fields . $name . $data;
		$central .= "PK\x01\x02" . pack('vvv', 20, 20, 0) . $fields . pack('vvvV', 0, 0, 0, 0) . pack('V', $offset) . $name;
	}

	return $local . $central . "PK\x05\x06" . pack('vvvvVVv', 0, 0, count($entries), count($entries), strlen($central), strlen($local), 0);
}

// An invoice with one line of 1,000.00 at 20% VAT with half of the VAT
// withheld (5/10), so 1,100.00 to pay.
function erp_ubl_test_invoice($doctype = '')
{
	$amount = function ($element, $value) {
		return '<cbc:' . $element . ' currencyID="TRY">' . $value . '</cbc:' . $element . '>';
	};
	$vat = '<cac:TaxTotal>' . $amount('TaxAmount', '200.00') . '<cac:TaxSubtotal>' . $amount('TaxableAmount', '1000.00') . $amount('TaxAmount', '200.00')
		. '<cbc:Percent>20</cbc:Percent><cac:TaxCategory><cac:TaxScheme><cbc:Name>KDV</cbc:Name><cbc:TaxTypeCode>0015</cbc:TaxTypeCode></cac:TaxScheme></cac:TaxCategory></cac:TaxSubtotal></cac:TaxTotal>';
	$withheld = '<cac:WithholdingTaxTotal>' . $amount('TaxAmount', '100.00') . '<cac:TaxSubtotal>' . $amount('TaxableAmount', '200.00') . $amount('TaxAmount', '100.00')
		. '<cbc:Percent>50</cbc:Percent><cac:TaxCategory><cac:TaxScheme><cbc:Name>Temizlik</cbc:Name><cbc:TaxTypeCode>613</cbc:TaxTypeCode></cac:TaxScheme></cac:TaxCategory></cac:TaxSubtotal></cac:WithholdingTaxTotal>';

	return '<?xml version="1.0" encoding="UTF-8"?>' . $doctype
		. '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2" xmlns:x="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2" xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">'
		. '<cbc:ProfileID>TICARIFATURA</cbc:ProfileID><cbc:ID>ABC2026000000001</cbc:ID><cbc:UUID>F47AC10B-58CC-4372-A567-0E02B2C3D479</cbc:UUID>'
		. '<cbc:IssueDate>2026-12-01</cbc:IssueDate><cbc:InvoiceTypeCode>TEVKIFAT</cbc:InvoiceTypeCode><cbc:Note>&note;</cbc:Note><cbc:DocumentCurrencyCode>TRY</cbc:DocumentCurrencyCode>'
		. '<x:AccountingSupplierParty><x:Party><x:PartyIdentification><cbc:ID schemeID="VKN">1234567890</cbc:ID></x:PartyIdentification><x:PartyName><cbc:Name>Supplier &amp; Co</cbc:Name></x:PartyName></x:Party></x:AccountingSupplierParty>'
		. str_replace('cac:', 'x:', $vat . $withheld)
		. '<x:LegalMonetaryTotal>' . $amount('LineExtensionAmount', '1000.00') . $amount('TaxExclusiveAmount', '1000.00') . $amount('TaxInclusiveAmount', '1200.00') . $amount('PayableAmount', '1100.00') . '</x:LegalMonetaryTotal>'
		. '<x:InvoiceLine><cbc:ID>1</cbc:ID><cbc:InvoicedQuantity unitCode="C62">1</cbc:InvoicedQuantity>' . $amount('LineExtensionAmount', '1000.00')
		. str_replace('cac:', 'x:', $vat . $withheld)
		. '<x:Item><cbc:Name>Cleaning</cbc:Name></x:Item><x:Price>' . $amount('PriceAmount', '1000') . '</x:Price></x:InvoiceLine>'
		. '</Invoice>';
}

function erp_ubl_test_plain_invoice()
{
	return str_replace('<cbc:Note>&note;</cbc:Note>', '<cbc:Note>Thank you</cbc:Note>', erp_ubl_test_invoice());
}

// A stored entry is the entry's bytes and nothing after them: the central
// directory once came along and the XML could not be read.
function test_erp_ubl_unpack_stored_entry()
{
	$xml = erp_ubl_test_plain_invoice();
	$unpacked = erp_ubl_unpack(erp_ubl_test_zip(array('invoice.xml' => $xml), false));

	pg_assert_true($unpacked['success'], 'a stored zip is read: ' . $unpacked['error']);
	pg_assert_same(md5($xml), md5($unpacked['xml']), 'the XML as it was packed');
}

function test_erp_ubl_unpack_deflated_entry()
{
	$xml = erp_ubl_test_plain_invoice();
	$unpacked = erp_ubl_unpack(erp_ubl_test_zip(array('invoice.xml' => $xml), true));

	pg_assert_true($unpacked['success'], 'a deflated zip is read: ' . $unpacked['error']);
	pg_assert_same(md5($xml), md5($unpacked['xml']), 'the XML as it was packed');
}

// The stylesheet beside the invoice, a folder before it: the XML is found
// among them, not reported as a damaged archive.
function test_erp_ubl_unpack_finds_the_xml_among_several_entries()
{
	$xml = erp_ubl_test_plain_invoice();

	foreach (array(true, false) as $deflate) {
		$unpacked = erp_ubl_unpack(erp_ubl_test_zip(array('docs/' => '', 'docs/general.xslt' => '<xsl:stylesheet/>', 'docs/invoice.xml' => $xml), $deflate));

		pg_assert_true($unpacked['success'], 'the archive is read: ' . $unpacked['error']);
		pg_assert_same(md5($xml), md5($unpacked['xml']), 'the XML as it was packed');
	}
}

function test_erp_ubl_unpack_refuses_an_entry_too_large_to_read()
{
	$zip = erp_ubl_test_zip(array('invoice.xml' => 'x'), false);
	// The central directory's uncompressed size, raised past the limit.
	$central = strpos($zip, "PK\x01\x02");
	$zip = substr_replace($zip, pack('V', ERP_UBL_MAX_BYTES + 1), $central + 24, 4);

	$unpacked = erp_ubl_unpack($zip);

	pg_assert_false($unpacked['success']);
	pg_assert_same(lang('The document is too large to read.'), $unpacked['error']);
}

// XML handed over without an archive is held to the same limit as an
// archive's entry before the parser builds a tree of it.
function test_erp_ubl_unpack_refuses_plain_xml_too_large_to_read()
{
	$xml = '<Invoice>' . str_repeat(' ', ERP_UBL_MAX_BYTES) . '</Invoice>';
	$unpacked = erp_ubl_unpack($xml);

	pg_assert_false($unpacked['success']);
	pg_assert_same(lang('The document is too large to read.'), $unpacked['error']);
}

function test_erp_ubl_unpack_takes_plain_xml()
{
	$xml = "\xEF\xBB\xBF" . erp_ubl_test_plain_invoice();
	$unpacked = erp_ubl_unpack($xml);

	pg_assert_true($unpacked['success']);
	pg_assert_same(md5($xml), md5($unpacked['xml']), 'the XML as it was packed');
}

function test_erp_ubl_read_amounts_in_kurus()
{
	$read = erp_ubl_read(erp_ubl_test_plain_invoice());

	pg_assert_true($read['success'], 'the invoice is read: ' . $read['error']);
	$document = $read['document'];

	pg_assert_same(array('ABC2026000000001', 'TEVKIFAT', 'TRY'), array($document['number'], $document['type_code'], $document['currency']));
	pg_assert_same(array('Supplier & Co', '1234567890', 'VKN'), array($document['supplier']['title'], $document['supplier']['tax_number'], $document['supplier']['tax_scheme']));
	pg_assert_same(array(100000, 120000, 110000, 20000, 10000), array($document['totals']['tax_exclusive'], $document['totals']['tax_inclusive'],
		$document['totals']['payable'], $document['totals']['tax'], $document['totals']['withholding']));

	$line = $document['lines'][0];
	pg_assert_same(array('Cleaning', 1.0, 'C62', '1000', 100000), array($line['name'], $line['quantity'], $line['unit_code'], $line['price'], $line['line_extension']));
	pg_assert_same(array('0015', 20.0, 20000), array($line['taxes'][0]['code'], $line['taxes'][0]['rate'], $line['taxes'][0]['amount']));
	pg_assert_same(array('613', 50.0, 10000), array($line['withholdings'][0]['code'], $line['withholdings'][0]['rate'], $line['withholdings'][0]['amount']));
}

// A UBL-TR invoice never carries a document type declaration. One that does
// is refused: its entities would be read into the supplier's text (an
// internal one), or reach outside the document (an external one).
function test_erp_ubl_read_refuses_a_document_type_declaration()
{
	$internal = erp_ubl_read(erp_ubl_test_invoice('<!DOCTYPE Invoice [<!ENTITY note "Pay to account 1">]>'));
	$external = erp_ubl_read(erp_ubl_test_invoice('<!DOCTYPE Invoice [<!ENTITY note SYSTEM "file:///etc/hostname">]>'));

	pg_assert_false($internal['success'], 'an internal entity is refused');
	pg_assert_false($external['success'], 'an external entity is refused');
	pg_assert_same(lang('The document carries a document type declaration, which an e-invoice never has.'), $internal['error']);
}
