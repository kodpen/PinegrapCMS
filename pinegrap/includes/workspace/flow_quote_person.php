<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the person of an ERP sales quote, as a flow's e-mail, SMS and
 * WhatsApp boxes write to them (recipient record_person). Loaded only by a
 * box whose run a quote started: it brings the ERP module with it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The customer of a sales quote, when the flow's owner may open the quote:
 * the quote screen's own right (validate_erp_access()), read from the
 * account as it is now. The address is the one the quote's "Send to the
 * customer" e-mail starts with and the phone the one its paper prints, each
 * from the function that makes them, so an account that gets several people
 * changes there alone.
 *
 * @param array $owner the flow's owner
 * @param int   $id    erp_quotes.id
 * @return array|null email, phone, country (the account's, to read the
 *                    phone by), contact_id (the account's contact, 0 for
 *                    none), language (what the customer is written to in, ''
 *                    for the site's); null for a quote the owner may not open
 */
function ws_flow_quote_person($owner, $id)
{
    // Asked at each send: a role kept from an earlier step of the same job
    // is let go.
    ws_person_ask_again((int) $owner['id']);
    $viewer = ws_change_viewer_for_id((int) $owner['id']);

    if (!is_array($viewer) || empty($viewer['erp'])) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    $quote = erp_quote((int) $id);

    if (!is_array($quote)) {
        return null;
    }

    $paper = erp_quote_document_source($quote)['invoice'];
    $account = erp_account((int) $quote['account_id']);
    $contact_id = is_array($account) ? pg_contact_since_of('erp_accounts', $account['id'], $account['contact_id']) : 0;

    if (($contact_id > 0) && !db_value("SELECT id FROM contacts WHERE id = '" . $contact_id . "'")) {
        $contact_id = 0;
    }

    return array(
        'email'      => trim((string) erp_quote_mail_defaults($quote)['to']),
        'phone'      => trim((string) $paper['live_phone']),
        'country'    => (string) $paper['live_country_code'],
        'contact_id' => $contact_id,
        'language'   => erp_account_language((int) $quote['account_id']),
    );
}

/**
 * Why no marketing goes to a quote whose account has no contact: a yes is
 * kept with a contact, so there is nobody who could have given it.
 *
 * @return string
 */
function ws_flow_quote_marketing_line()
{
    return lang('The account of the quote has no contact who could have agreed to marketing, so nothing was sent.');
}
