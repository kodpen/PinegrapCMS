<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source pins for the ERP quote screens on a phone: a cell holding free text
 * (an account name, a line's description, an e-mail recipient with its
 * error) keeps a minimum width, so the table scrolls sideways instead of
 * squeezing that text into a column a few letters wide and a row thousands
 * of pixels tall.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function erp_quotes_hunt_source($path)
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $path);
}

function test_erp_quote_mail_history_recipient_keeps_its_width()
{
	pg_assert_contains(
		'<td class="text-break" style="min-width:14rem">\' . h((string) $mail[\'to_address\'])',
		erp_quotes_hunt_source('edit_erp_quote.php'),
		'the recipient and its error are not squeezed to a few letters'
	);
}

function test_erp_quote_read_view_description_keeps_its_width()
{
	pg_assert_contains(
		'<td style="min-width:14rem">\' . h((string) $line[\'description\'])',
		erp_quotes_hunt_source('edit_erp_quote.php'),
		'a long description is not squeezed beside the figures'
	);
}

function test_erp_quote_list_account_keeps_its_width()
{
	pg_assert_contains(
		'<td style="min-width:14rem;max-width:280px" class="text-break">\' . h((string) $row[\'account_title\']) . \'</td>',
		erp_quotes_hunt_source('erp_quotes.php'),
		'the longest account name is not squeezed to a few letters'
	);
}
