<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The language of an e-mail to somebody outside the panel that is not about
 * one order: an affiliate's welcome, the answer to a personal data request,
 * a membership's e-mails. What the site knows of the person decides, not the
 * language of whoever sends it (pg_outside_mail_language()).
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
 * The site language a stored code stands for, whatever its letter case.
 * Pure.
 *
 * @param mixed    $code
 * @param string   $source the site's source language
 * @param string[] $served the other languages it serves
 * @return string '' for one the site does not speak
 */
function pg_outside_mail_language_known($code, $source, array $served)
{
    $code = is_string($code) ? strtolower(trim($code)) : '';

    foreach (($code !== '') ? array_merge(array($source), $served) : array() as $known) {
        if (strtolower((string) $known) === $code) {
            return (string) $known;
        }
    }

    return '';
}

/**
 * Which language a person is written to: that of the page they wrote from,
 * else the one their latest order was placed in, else their account's
 * document language, else the site's source language. An order whose
 * acceptance names no language was placed in the source language; one whose
 * pg_lang is null (typed in by staff, a marketplace's, a fee's or a checkout's
 * without a redirect in the source language) or that keeps no acceptance says
 * nothing. Pure.
 *
 * @param string      $page    code of the page, '' when not known
 * @param string|null $order   orders.legal_acceptance of the latest order
 * @param string      $account erp_accounts.language, '' for none
 * @param string      $source
 * @param string[]    $served
 * @return string
 */
function pg_outside_mail_language_pick($page, $order, $account, $source, array $served)
{
    $page = pg_outside_mail_language_known($page, $source, $served);

    if ($page !== '') {
        return $page;
    }

    $kept = is_string($order) ? json_decode($order, true) : null;

    $silent = is_array($kept) && array_key_exists('pg_lang', $kept) && ($kept['pg_lang'] === null);

    if (is_array($kept) && isset($kept['types']) && is_array($kept['types']) && !$silent) {
        $order = empty($kept['pg_lang']) ? $source : pg_outside_mail_language_known($kept['pg_lang'], $source, $served);

        if ($order !== '') {
            return $order;
        }
    }

    $account = pg_outside_mail_language_known($account, $source, $served);

    return ($account !== '') ? $account : $source;
}

/**
 * The legal acceptance of a person's latest placed order, found by the
 * contact, the account or the billing address.
 *
 * @param array $person see pg_outside_mail_language()
 * @return string|null
 */
function pg_outside_mail_last_order(array $person)
{
    if (!pg_schema_has('orders', 'legal_acceptance')) {
        return null;
    }

    $selects = array();
    $values = array();

    foreach (array('contact_id' => 'contact_id', 'user_id' => 'user_id', 'billing_email_address' => 'email') as $column => $key) {
        $value = trim((string) ($person[$key] ?? ''));

        if (($value === '') || ($value === '0')) {
            continue;
        }

        // One SELECT a column: each reads its own index.
        $selects[] = "(SELECT id, order_date, legal_acceptance FROM orders WHERE (" . $column . " = ?) AND (status != 'incomplete') ORDER BY order_date DESC, id DESC LIMIT 1)";
        $values[] = $value;
    }

    if (!$selects) {
        return null;
    }

    $result = db_q(implode(' UNION ALL ', $selects) . ' ORDER BY order_date DESC, id DESC LIMIT 1', $values);
    $row = $result ? mysqli_fetch_assoc($result) : null;

    return is_array($row) ? $row['legal_acceptance'] : null;
}

/**
 * The language somebody outside the panel is written to in, from what the
 * site knows of them (pg_outside_mail_language_pick()).
 *
 * @param array $person contact_id, user_id, email, language (of the page they
 *                      wrote from); each may be missing
 * @return string a code the site speaks
 */
function pg_outside_mail_language(array $person)
{
    $source = pg_tr_source_language();
    $served = pg_tr_served_languages();

    // A site of one language has nothing to look up.
    if (!$served) {
        return $source;
    }

    $contact_id = (int) ($person['contact_id'] ?? 0);
    $account = '';

    if (($contact_id > 0) && pg_schema_has('erp_accounts', 'language')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_account.php');

        $own = pg_contact_account_all($contact_id);

        // The one the contact's card names, before the others of the contact.
        $account = $own ? (string) db_value("SELECT language FROM erp_accounts WHERE id IN (" . implode(', ', $own) . ") AND (language != '') ORDER BY (id = '" . pg_contact_account_id($contact_id) . "') DESC, id LIMIT 1") : '';
    }

    return pg_outside_mail_language_pick((string) ($person['language'] ?? ''), pg_outside_mail_last_order($person), $account, $source, $served);
}

/**
 * Runs the builder of an e-mail in the reader's language
 * (pg_outside_mail_language()). The request has its own language back after,
 * so the caller sends the e-mail outside the builder.
 *
 * @param array    $person see pg_outside_mail_language()
 * @param callable $build
 * @return mixed what the builder returns
 */
function pg_outside_mail_lang(array $person, callable $build)
{
    return pg_tr_hold_language(pg_outside_mail_language($person), $build);
}

/**
 * Runs the builder of an e-mail an account asked for itself: staff read it
 * in the language of their request, anybody else in their page's or the
 * site's (pg_site_lang()).
 *
 * @param int      $role  user.user_role
 * @param callable $build
 * @return mixed what the builder returns
 */
function pg_outside_mail_account_lang($role, callable $build)
{
    return ((int) $role < 3) ? $build() : pg_site_lang($build, true);
}

/**
 * A percentage as the language spoken writes it: %7,5 in Turkish, 7.5% in
 * English. Zeros at the end are dropped.
 *
 * @param float|string $rate
 * @return string
 */
function pg_outside_mail_percent($rate)
{
    $separators = pg_number_separators();
    $number = rtrim(rtrim(number_format((float) $rate, 3, $separators['decimal'], ''), '0'), $separators['decimal']);
    $language = strtolower(substr(pg_page_language(), 0, 2));

    return ($language === 'tr') ? ('%' . $number) : ($number . '%');
}
