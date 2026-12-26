<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The trail tests/helpers/erp_audit_reader_run.php opens: the lines of a
 * payment, a till, an invoice and some words of an earlier version.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

return array(
	array('request_id' => 'payment', 'description' => 'erp payment was recorded'),
	array('request_id' => 'payment', 'event' => 'erp.receipt.created', 'object_type' => 'receipt', 'object_id' => 7, 'label' => '#7', 'amount' => 123456, 'currency' => 'TRY',
		'detail' => '{"id":7,"direction":"payment","amount":123456,"currency":"TRY","till":"Back drawer"}'),
	array('request_id' => 'till', 'username' => 'keeper', 'description' => 'erp till (Back drawer) was changed'),
	array('request_id' => 'rounding', 'description' => 'erp tahsilatı (#8): INV-3 için nakit 0,04 TL alındı (nakit yuvarlama)'),
	array('request_id' => 'invoice', 'event' => 'erp.invoice.created', 'object_type' => 'invoice', 'object_id' => 3, 'label' => 'INV-3', 'amount' => 98765, 'currency' => 'TRY', 'detail' => '{"id":3,"grand_total":98765}'),
	array('request_id' => 'old', 'description' => 'Back drawer took 777.00 by hand'),
	array('request_id' => 'cancel', 'description' => 'erp receipt (#8) was cancelled (API: Till app, 1a2b)', 'source' => 'api', 'username' => 'Till app'),
);
