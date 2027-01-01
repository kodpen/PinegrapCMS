<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The one list of settings screens: the categories the site settings are split
 * into, and the neighbouring screens that live beside them.
 *
 * Read by four places -- the dialog's sidebar and the link helper
 * (includes/fn/output.php), the main menu's System tools row
 * (output_menu(), same file), the category screens
 * (includes/settings/screen.php) and the command palette (api.php). One list, because they all name the same
 * screens with the same gates, and copies of that answer drift: a screen added
 * to one is missing from the others and nothing says so.
 *
 * Gates are data here and they decide VISIBILITY only. Every screen keeps its
 * own validate_*_access() call at the top of the file, which is what actually
 * grants access -- a button that is not drawn is not a permission check.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_SETTINGS_ENTRY') && !defined('PG_SETTINGS_MENU')) {
    exit;
}


/**
 * The search terms of one settings section, from the comma-separated list
 * lang() returns for it.
 *
 * The list in the source is English. Its translation is the whole list in the
 * panel language: the English terms kept, because an operator types "ssl" or
 * "waf" whatever the language, and the local words added, spelling variants
 * included. One string per section keeps it a single tr.json value rather
 * than an array of keys, and splitting here keeps the consumers unchanged.
 *
 * Every term comes back a string. The repeats are dropped through the keys of
 * an array, and PHP turns a key that reads as a number ("503") into an
 * integer; sent on as a number, it broke the command palette, whose matcher
 * lower-cases every term and stopped at the first that had no toLowerCase().
 *
 * @param string $terms comma-separated terms
 * @return array lower-case terms, empty entries and repeats dropped
 */
function pg_settings_keywords($terms)
{
    $keywords = array();

    foreach (explode(',', (string) $terms) as $term) {
        $term = mb_strtolower(trim($term), 'UTF-8');
        if ($term !== '') {
            $keywords[$term] = true;
        }
    }

    return array_map('strval', array_keys($keywords));
}


/**
 * The categories, in the order they are read.
 *
 * Each section id is the id the card carries on its screen, so it is at once
 * the scroll target, the #hash a deep link arrives on and what the toolbar chip
 * points at. Moving a card between screens is a line here and a block moved in
 * includes/settings/<key>.php.
 *
 * The keywords are the field names of a section rather than its title, because
 * nobody searches for "Feature Options" when they are looking for the cart. The
 * hub search and the command palette both read them. Each list is written in
 * English and translated as a whole through lang(); pg_settings_keywords()
 * turns the translated list back into an array.
 *
 * A category whose cards draw a field as a list names it under 'lists', with
 * how many levels of keys it carries; every other field holds one value and a
 * save that posts it as a list is refused (pg_settings_refuse_lists()). A
 * card that moves takes its list fields with it.
 *
 * 'group' names the heading the category sits under in the dialog's list
 * (pg_settings_groups()). The groups follow the order of this list, so a
 * category joins a group by its place here as well as by its key.
 *
 * @return array key => array(label, group, icon, description, sections, keywords, lists)
 */
function pg_settings_categories()
{
    $categories = array(

        'general' => array(
            'label' => lang('General'),
            'group' => 'site',
            'icon'  => 'bi-sliders',
            'description' => lang('Who runs the site, where it is, its licence and its clock.'),
            'sections' => array(
                'pgset-organization' => lang('Organization'),
                'pgset-server'   => lang('Site address'),
                'pgset-software' => lang('Software'),
                'pgset-datetime' => lang('Date and time'),
            ),
            'keywords' => array(
                'pgset-organization' => pg_settings_keywords(lang('organization, company, name, address, logo, support, email, tax number, tax office, vkn, seller')),
                'pgset-server'   => pg_settings_keywords(lang('hostname, domain, site address, ip, proxy, proxy address, outgoing proxy, other host names, redirect, https')),
                'pgset-software' => pg_settings_keywords(lang('software, language, licence, license, subscription, error, debug')),
                'pgset-datetime' => pg_settings_keywords(lang('date, time, timezone, format')),
            ),
        ),

        'appearance' => array(
            'label' => lang('Appearance'),
            'group' => 'site',
            'icon'  => 'bi-brush',
            'description' => lang('How the panel looks for everyone who uses it.'),
            'sections' => array(
                'pgset-theme'     => lang('Panel look'),
                'pgset-dashboard' => lang('Dashboard'),
                'pgset-editor'    => lang('Rich-text editor'),
                'pgset-private-label' => lang('Private label branding'),
            ),
            'keywords' => array(
                'pgset-theme'     => pg_settings_keywords(lang('theme, appearance, color, custom css, panel css, acrylic')),
                'pgset-dashboard' => pg_settings_keywords(lang('dashboard, widget, card style, backdrop, refresh, reset widgets, welcome')),
                'pgset-editor'    => pg_settings_keywords(lang('editor, text, wysiwyg, rich, font')),
                'pgset-private-label' => pg_settings_keywords(lang('private label, branding, white label, logo, stylesheet, footer links')),
            ),
        ),

        'features' => array(
            'label' => lang('Features'),
            'group' => 'site',
            'icon'  => 'bi-toggles',
            'description' => lang('What the site has on, and how its search, pages and images behave.'),
            'sections' => array(
                'pgset-features' => lang('Modules'),
                'pgset-search-tuning' => lang('Site search'),
                'pgset-sharing' => lang('Sharing buttons'),
                'pgset-site-push' => lang('Visitor notifications'),
                'pgset-place-map' => lang('Maps'),
                'pgset-page-clicks' => lang('Clicks and scrolling'),
                'pgset-content-approval' => lang('Content approval'),
                'pgset-page-cache' => lang('Speed'),
                'pgset-images'   => lang('Images'),
                'pgset-revisions' => lang('Page revisions'),
                'pgset-signature' => lang('Signature time stamp'),
                'pgset-badge'    => lang('Badge'),
            ),
            'keywords' => array(
                'pgset-features' => pg_settings_keywords(lang('module, modules, feature, commerce, accounting, courses, lessons, tickets, qr code, calendar, form, ads, auto dialog, sharing, workspace, mobile')),
                'pgset-search-tuning' => pg_settings_keywords(lang('search, search type, synonym, synonyms, promoted, recommended, pinned result')),
                'pgset-sharing' => pg_settings_keywords(lang('sharing, share buttons, social, facebook, linkedin, whatsapp, telegram, pinterest, reddit')),
                'pgset-site-push' => pg_settings_keywords(lang('notifications, push, notify me, subscribe, browser, visitors, news')),
                'pgset-place-map' => pg_settings_keywords(lang('map, maps, places, locations, tiles, openstreetmap, store finder, branches')),
                'pgset-page-clicks' => pg_settings_keywords(lang('clicks, scrolling, scroll depth, links, buttons, visitors, statistics, privacy')),
                'pgset-content-approval' => pg_settings_keywords(lang('approval, approve, content, editor, manager, review, waiting, publish')),
                'pgset-page-cache' => pg_settings_keywords(lang('speed, cache, page cache, cdn, proxy, varnish, nginx, cloudflare, performance, monitoring, prefetch, speculation rules, preload, s-maxage, cache-control')),
                'pgset-images'   => pg_settings_keywords(lang('image, photo, optimization, webp, avif, responsive, quality, size, upload, watermark')),
                'pgset-revisions' => pg_settings_keywords(lang('revision, revisions, history, version, versions, restore, retention, page, designer')),
                'pgset-signature' => pg_settings_keywords(lang('signature, timestamp, time stamp, tsa, rfc 3161, credit, kamusm, kamu sm, e-guven, e-tugra, contract, evidence, proof')),
                'pgset-badge'    => pg_settings_keywords(lang('badge, member, label, comments')),
            ),
        ),

        'seo' => array(
            'label' => 'SEO',
            'group' => 'site',
            'icon'  => 'bi-search',
            'description' => lang('Search engines, the site icon, social sharing, structured data and AI crawlers.'),
            'sections' => array(
                'pgset-seo'       => lang('Search engines'),
                'pgset-site-icon' => lang('Site icon'),
                'pgset-social'    => lang('Social sharing'),
                'pgset-structured' => lang('Structured data'),
                'pgset-ai'        => lang('AI crawlers'),
            ),
            'keywords' => array(
                'pgset-seo'       => pg_settings_keywords(lang('seo, meta, robots, sitemap, title, description, canonical, indexnow')),
                'pgset-site-icon' => pg_settings_keywords(lang('site icon, favicon, app icon, installed application, home screen')),
                'pgset-social'    => pg_settings_keywords(lang('sharing, social, og, open graph, share image')),
                'pgset-structured' => pg_settings_keywords(lang('structured data, jsonld, json-ld, schema, merchant, shipping, returns')),
                'pgset-ai'        => pg_settings_keywords(lang('ai, artificial intelligence, llms.txt, robots, crawler, bot, gptbot, claudebot, chatgpt, content signal, training')),
            ),
        ),

        'privacy' => array(
            'label' => lang('Visitors and privacy'),
            'group' => 'site',
            'icon'  => 'bi-incognito',
            'description' => lang('What the site records of its visitors, how long it keeps personal data and what it asks them.'),
            'sections' => array(
                'pgset-analytics' => lang('Visitor tracking'),
                'pgset-retention' => lang('How long we keep data'),
                'pgset-cookies'   => lang('Cookie consent'),
                'pgset-interest-score' => lang('Interest score'),
                'pgset-location-database' => lang('Location database'),
                'pgset-legal'     => lang('Legal documents'),
                'pgset-kvkk'      => lang('KVKK notice'),
                'pgset-a11y-statement' => lang('Accessibility statement'),
                'pgset-privacy-centre' => lang('Privacy centre'),
            ),
            'keywords' => array(
                'pgset-analytics' => pg_settings_keywords(lang('visitor, analytics, tracking code, tracking, statistics, google analytics, paid')),
                'pgset-retention' => pg_settings_keywords(lang('retention, ip address, how long, keep, period, delete, visitor records, daily summary, log, audit trail, firewall log, api log, recycle bin, trash, deleted items')),
                'pgset-cookies'   => pg_settings_keywords(lang('cookie, cookies, consent, gdpr, kvkk, privacy, cookie policy, banner, notice')),
                'pgset-interest-score' => pg_settings_keywords(lang('interest score, lead score, hot contacts, lead, scoring, pricing page, half-life')),
                'pgset-location-database' => pg_settings_keywords(lang('location database, location, country, geo, geolocation, geo ip, ip geolocation, db-ip, geoblocking, visitor location')),
                'pgset-legal'     => pg_settings_keywords(lang('legal, contract, distance sales contract, pre-information form, terms, withdrawal, consumer')),
                'pgset-kvkk'      => pg_settings_keywords(lang('kvkk, kvkk notice, personal data, explicit consent, consent sentence, privacy notice, gdpr')),
                'pgset-a11y-statement' => pg_settings_keywords(lang('accessibility, statement, accessibility statement, wcag, en 301 549, european accessibility act, disability')),
                'pgset-privacy-centre' => pg_settings_keywords(lang('privacy centre, personal data, inventory, kvkk, gdpr, verbis, retention, transfer abroad')),
            ),
        ),

        'languages' => array(
            'label' => lang('Languages and Translation'),
            'group' => 'site',
            'icon'  => 'bi-globe',
            'description' => lang('The language the pages are written in, the languages they are served in, and the engines that translate them.'),
            'sections' => array(
                'pgset-languages' => lang('Site languages'),
                'pgset-language-redirect' => lang('Automatic language redirect'),
                'pgset-translation-engines' => lang('Translation engines'),
            ),
            'keywords' => array(
                'pgset-languages' => pg_settings_keywords(lang('language, languages, translation, translate, multilingual, prefix, hreflang, locale, source language') . ', ' . lang('currency sign, currency symbol, price format')),
                'pgset-language-redirect' => pg_settings_keywords(lang('redirect, automatic, browser language, accept-language, location, country, geolocation, geo ip, visitor language')),
                'pgset-translation-engines' => pg_settings_keywords(lang('google translate, google cloud, api key, chrome, translator, engine, machine translation, attribution, style note')),
            ),
            'lists' => array(
                'languages' => 2,
            ),
        ),

        'contact' => array(
            'label' => lang('Communication'),
            'group' => 'site',
            'icon'  => 'bi-chat-dots',
            'description' => lang('How people reach the site, and how the site reaches them.'),
            'sections' => array(
                'pgset-chat'      => lang('Chat'),
                'pgset-chat-site' => lang('Chat on the site'),
                'pgset-sms'       => lang('SMS'),
                'pgset-sms-messages' => lang('SMS messages'),
                'pgset-whatsapp'  => lang('WhatsApp'),
                'pgset-whatsapp-messages' => lang('WhatsApp messages'),
                'pgset-iys'       => lang('İYS'),
            ),
            'keywords' => array(
                'pgset-chat'      => pg_settings_keywords(lang('chat, team chat, live chat, message, direct message, direct messages, attachments, folder')),
                'pgset-chat-site' => pg_settings_keywords(lang('live support, bubble, widget, operator, visitor, welcome message, captcha, puzzle, attachments, voice message, offline')),
                'pgset-sms'       => pg_settings_keywords(lang('sms, text message, netgsm, sender name, header, msgheader, mobile, phone, iys, test message')),
                'pgset-sms-messages' => pg_settings_keywords(lang('sms, text message, order received, order shipped, order delivered, tracking number, template')),
                'pgset-whatsapp'  => pg_settings_keywords(lang('whatsapp, meta, cloud api, business account, phone number id, access token, system user, webhook, verify token, template, test message')),
                'pgset-whatsapp-messages' => pg_settings_keywords(lang('whatsapp, order received, order shipped, order delivered, back in stock, template, variable')),
                'pgset-iys'       => pg_settings_keywords(lang('iys, ileti yönetim sistemi, consent, permission, brand, marketing, opt-in, refusal')),
            ),
        ),

        // The site's e-mail in one category with two tabs, each under the
        // gate its category had before: Sending (SMTP Settings' cards, which
        // write config.php defines, the campaign texts and MailChimp) for a
        // manager, Mailboxes (incoming e-mail's boxes) for a holder of the
        // Workspace settings right whatever the Workspace's switch says
        // (gate 'mail', pg_settings_mail_settings_allowed()). Each tab's
        // cards are its old module's (includes/settings/mail_sending.php,
        // mailboxes.php); email.php draws them, email.save.php writes them.
        'email' => pg_settings_email_category(),

        'security' => array(
            'label' => lang('Accounts and sign-in'),
            'group' => 'security',
            'icon'  => 'bi-shield-lock',
            'description' => lang('How people sign in, what keeps accounts safe, and what a form accepts.'),
            'sections' => array(
                'pgset-session'    => lang('Passwords and sessions'),
                'pgset-throttle'   => lang('Sign-in attempts'),
                'pgset-mfa'        => lang('Two-step verification'),
                'pgset-device'     => lang('Devices'),
                'pgset-signin'     => lang('Sign in with Google, Microsoft and Apple'),
                'pgset-captcha'    => lang('Forms and spam'),
                'pgset-membership' => lang('Registration and membership'),
                'pgset-audit'      => lang('Audit trail'),
                'pgset-deletion'   => lang('Deleting many at once'),
                'pgset-encryption' => lang('Encryption key'),
            ),
            'keywords' => array(
                'pgset-session'    => pg_settings_keywords(lang('security, password, session, strong password, password hint, remember me, forgot password')),
                'pgset-throttle'   => pg_settings_keywords(lang('login, sign-in, throttle, failed sign-in, lockout, brute force, attempts')),
                'pgset-mfa'        => pg_settings_keywords(lang('two-step, two factor, 2fa, totp, authenticator, mfa, verification code') . ', ' . lang('passkey, webauthn')),
                'pgset-device'     => pg_settings_keywords(lang('device, remember me, remember, limit')),
                'pgset-signin'     => pg_settings_keywords(lang('google, oauth, sign in with google, sso, client id, client secret')
                    . ', ' . lang('microsoft, entra, azure, outlook, office 365, sign in with microsoft, sso')
                    . ', ' . lang('apple, icloud, sign in with apple, services id, team id, key id, p8')),
                'pgset-captcha'    => pg_settings_keywords(lang('captcha, spam, robot, bot, turnstile, cloudflare, hcaptcha, site key, secret key, stopforumspam, form limits, blocked email')),
                'pgset-membership' => pg_settings_keywords(lang('membership, registration, sign up, signup, approval, verification, member number, account exists, e-mail address, disclose, hide')),
                'pgset-audit'      => pg_settings_keywords(lang('audit, audit trail, changes, history, retention, kvkk, gdpr, who changed')),
                'pgset-deletion'   => pg_settings_keywords(lang('bulk delete, mass deletion, delete all, clear log') . ', ' . lang('workspace, bulk changes, assistant, delete in bulk, claude, pinegrap ai')),
                'pgset-encryption' => pg_settings_keywords(lang('encryption, encryption key, config.php, card number, two-step, secret, openssl')),
            ),
        ),

        'firewall' => array(
            'label' => lang('Firewall and HTTPS'),
            'group' => 'security',
            'icon'  => 'bi-bricks',
            'description' => lang('The request filter, the limits on one address, bot policy, address lists, countries, trusted proxies, HTTPS and security headers.'),
            'sections' => array(
                'pgset-headers' => lang('HTTPS'),
                'pgset-waf'     => lang('Firewall'),
                'pgset-limits'  => lang('Limits'),
                'pgset-bots'    => lang('Bots'),
                'pgset-iplists' => lang('Addresses'),
                'pgset-countries' => lang('Countries'),
                'pgset-proxies' => lang('Trusted proxies'),
                'pgset-waf-logs' => lang('Logs'),
            ),
            'keywords' => array(
                'pgset-headers' => pg_settings_keywords(lang('https, ssl, secure mode, certificate, header, csp, content security policy, hsts, frame, clickjacking, nosniff, referrer, system info, phpinfo')),
                'pgset-waf'     => pg_settings_keywords(lang('waf, firewall, attack, signature, monitor, block mode, sensitivity')),
                'pgset-limits'  => pg_settings_keywords(lang('rate limit, requests per minute, ban, automatic ban, temporary ban, open at once, limit')),
                'pgset-bots'    => pg_settings_keywords(lang('bot, crawler, googlebot, ai, gptbot, claudebot')),
                'pgset-iplists' => pg_settings_keywords(lang('ip, ip block, block, allow, allow list, banned, ban, release')),
                'pgset-countries' => pg_settings_keywords(lang('country, countries, geo, geoblocking, location, region, tor, block country, allow country')),
                'pgset-proxies' => pg_settings_keywords(lang('proxy, trusted proxy, load balancer, cdn, x-forwarded-for, visitor address, real ip')),
                'pgset-waf-logs' => pg_settings_keywords(lang('log, firewall log, retention, log size, plain-text log, fail2ban, iptables')),
            ),
        ),

        'commerce' => array(
            'label' => lang('Ecommerce'),
            'group' => 'selling',
            'icon'  => 'bi-shop',
            'description' => lang('How the shop sells, takes payment and ships.'),
            'sections' => array(
                'pgset-store'     => lang('Store'),
                'pgset-payments'  => lang('Payment methods'),
                'pgset-shipping'  => lang('Shipping'),
                'pgset-address-autocomplete' => lang('Address autocomplete'),
                'pgset-stock-locations' => lang('Stock locations'),
                'pgset-giftcards' => lang('Gift cards'),
                'pgset-rewards'   => lang('Rewards'),
                'pgset-reference-price' => lang('Reference price'),
                'pgset-proofs'    => lang('Proofs'),
                'pgset-withdrawal' => lang('Withdrawal online'),
                'pgset-affiliate' => lang('Affiliate programme'),
                'pgset-referral'  => lang('Referral programme'),
                'pgset-feeds'     => lang('Product feeds'),
            ),
            'keywords' => array(
                'pgset-store'     => pg_settings_keywords(lang('store, commerce, ecommerce, order number, tax, vat, barcode, currency, product images, photo reviews, custom product field, label, pack, low stock, stock threshold')),
                'pgset-payments'  => pg_settings_keywords(lang('payment, card, credit card, iyzico, iyzipay, paypal, stripe, installment, wire transfer, cash on delivery, 3d secure') . ', ideal, bancontact, eps, przelewy24, klarna, afterpay, clearpay'),
                'pgset-shipping'  => pg_settings_keywords(lang('shipping, cargo, delivery, ups, fedex, usps, recipient, address verification, units, kg, kilograms, centimetres, pounds, inches')),
                'pgset-address-autocomplete' => pg_settings_keywords(lang('address, autocomplete, suggestions, google places, mapbox, photon, openstreetmap')),
                'pgset-stock-locations' => pg_settings_keywords(lang('stock location, location, warehouse, shop, store, consignment, transfer, stock history')),
                'pgset-giftcards' => pg_settings_keywords(lang('gift card, givex, validity, store credit, refund bonus')),
                'pgset-rewards'   => pg_settings_keywords(lang('reward, points, goal, loyalty, store credit, membership, reward e-mail')),
                'pgset-reference-price' => pg_settings_keywords(lang('reference price, price before discount, lowest price, 30 days, 10 days, compare-at price, omnibus, price label')),
                'pgset-proofs'    => pg_settings_keywords(lang('proof, proofs, approval, approve, reminder, made to order, print, engraving')),
                'pgset-withdrawal' => pg_settings_keywords(lang('withdrawal, right of withdrawal, withdraw, cancellation, consumer law, eu, terms, returns')),
                'pgset-affiliate' => pg_settings_keywords(lang('affiliate, commission, referral')),
                'pgset-referral'  => pg_settings_keywords(lang('referral, refer a friend, friend, invite, store credit, reward')),
                'pgset-feeds'     => pg_settings_keywords(lang('product feed, feed, merchant center, google shopping, openai, chatgpt, shopping agent, jsonl, csv, tsv, xml, rss')),
            ),
            'lists' => array(
                'product_feed_excluded_groups' => 1,
                'stock_location_name' => 1,
                'stock_location_address' => 1,
                'stock_location_order' => 1,
                'stock_location_enabled' => 1,
                'stock_location_closed' => 1,
                'stock_location_left' => 1,
                'stock_location_off' => 1,
            ),
        ),

        'accounting' => array(
            'label' => lang('Accounting'),
            'group' => 'selling',
            'icon'  => 'bi-calculator',
            'description' => lang('The ERP, the e-document provider, the accounting rules and the document templates.'),
            'sections' => array(
                'pgset-erp'       => lang('Documents'),
                'pgset-erp-sales' => lang('Sales'),
                'pgset-erp-orders' => lang('Web orders'),
                'pgset-auto-receipts' => lang('Automatic receipts'),
                'pgset-erp-accounts' => lang('Customer accounts'),
                'pgset-erp-currency' => lang('Foreign currency'),
                'pgset-erp-notices' => lang('Reminders and notices'),
                'pgset-invoice'   => lang('E-Invoice'),
                'pgset-erp-rules' => lang('Accounting rules'),
                'pgset-fiscal-year' => lang('Fiscal year'),
                'pgset-late-fee'  => lang('Late payment fee'),
                'pgset-remainder' => lang('Small remainders'),
                'pgset-efatura-threshold' => lang('e-Fatura threshold'),
                'pgset-stock-plan' => lang('Stock planning'),
                'pgset-erp-templates' => lang('Document templates'),
            ),
            'keywords' => array(
                'pgset-erp'       => pg_settings_keywords(lang('erp, erp module, account, cash, bank, bookkeeping, invoice series, document number, tax name, payment term, due date')),
                'pgset-erp-sales' => pg_settings_keywords(lang('walk-in sales, retail customer, till, local sale, prices with tax, stock, invoices change stock') . ', ' . lang('cash rounding, smallest coin')),
                'pgset-erp-orders' => pg_settings_keywords(lang('automatic invoice, web order, order paid, order shipped, marketplace, trendyol, n11, invoice e-mail, tax on shipping, surcharge')),
                'pgset-auto-receipts' => pg_settings_keywords(lang('automatic receipt, receipt, collection, till, bank account, payment method, paid order')),
                'pgset-erp-accounts' => pg_settings_keywords(lang('credit limit, account prices, on account, open account, checkout, customer account')),
                'pgset-erp-currency' => pg_settings_keywords(lang('foreign currency, exchange rate, exchange difference, usd, eur, currency')),
                'pgset-erp-notices' => pg_settings_keywords(lang('overdue, reminder, collection, notice, low stock, quote expiry, follow-up')),
                'pgset-invoice'   => pg_settings_keywords(lang('invoice, e-invoice, e-archive, e-document, provider, parasut, isbasi, accounting')),
                'pgset-erp-rules' => pg_settings_keywords(lang('accounting rules, vat, withholding, exemption code, zero-rated, expense category')),
                'pgset-fiscal-year' => pg_settings_keywords(lang('fiscal year, financial year, accounting year, tax year, first day of the year, year start')),
                'pgset-late-fee'  => pg_settings_keywords(lang('late payment fee, late fee, interest, overdue, default interest')),
                'pgset-remainder' => pg_settings_keywords(lang('small remainder, a few cents left, write off, give up, close the remainder')),
                'pgset-efatura-threshold' => pg_settings_keywords(lang('e-fatura, threshold, limit, gross sales, system status')),
                'pgset-stock-plan' => pg_settings_keywords(lang('stock planning, safety days, cover days, dead stock, reorder, purchase order')),
                'pgset-erp-templates' => pg_settings_keywords(lang('template, invoice template, delivery note, reconciliation letter, pdf, print, html')),
            ),
            'lists' => array(
                'erp_fx_currencies' => 1,
            ),
        ),

        'bookings' => array(
            'label' => lang('Bookings'),
            'group' => 'selling',
            'icon'  => 'bi-calendar-check',
            'description' => lang('The services that can be booked, the staff who take them, the rooms and equipment they need, the booking rules, which booking messages go, the contact for bookings and the booking widget\'s texts.'),
            'sections' => array(
                'pgset-booking-services' => lang('Bookable services'),
                'pgset-booking-staff'    => lang('Staff'),
                'pgset-booking-resources' => lang('Rooms and equipment'),
                'pgset-booking-policy'   => lang('Booking rules'),
                'pgset-booking-messages' => lang('Messages'),
                'pgset-booking-contact'  => lang('Contact for bookings'),
                'pgset-booking-texts'    => lang('Booking widget texts'),
            ),
            'keywords' => array(
                'pgset-booking-services' => pg_settings_keywords(lang('booking, appointment, service, duration, length, buffer, price, deposit, reservation')),
                'pgset-booking-staff'    => pg_settings_keywords(lang('booking, appointment, staff, working hours, opening hours, time off, holiday, day off, schedule')),
                'pgset-booking-resources' => pg_settings_keywords(lang('booking, appointment, room, device, equipment, resource, table, chair, out of use')),
                'pgset-booking-policy'   => pg_settings_keywords(lang('booking, appointment, lead time, horizon, cancellation, reschedule, hold, reminder, confirmation')),
                'pgset-booking-messages' => pg_settings_keywords(lang('booking, appointment, reminder, mail, e-mail, text message, SMS, campaign profile, notification')),
                'pgset-booking-contact'  => pg_settings_keywords(lang('booking, appointment, contact, phone, telephone, e-mail address, call')),
                'pgset-booking-texts'    => pg_settings_keywords(lang('booking, appointment, widget, text, message')),
            ),
            'lists' => array(
                'booking_service' => 2,
                'booking_staff'   => 3,
                'booking_resource' => 3,
                'booking_need'    => 3,
            ),
        ),

        'api' => array(
            'label' => lang('Integrations'),
            'group' => 'running',
            'icon'  => 'bi-plug',
            'description' => lang('The application API, its uploads and logs, Google reviews, and the screens that connect the site to other services.'),
            'sections' => array(
                'pgset-api'         => lang('Application API'),
                'pgset-api-storage' => lang('Uploads and logs'),
                'pgset-google-reviews' => lang('Google reviews'),
                'pgset-integration-links' => lang('Related screens'),
            ),
            'keywords' => array(
                'pgset-api'         => pg_settings_keywords(lang('api, application, key, https, openapi, swagger, webhook, integration')),
                'pgset-api-storage' => pg_settings_keywords(lang('log, retention, upload folder, file')),
                'pgset-google-reviews' => pg_settings_keywords(lang('google reviews, reviews, rating, google maps, places api, place id, business profile')),
                'pgset-integration-links' => pg_settings_keywords(lang('application access, connected accounts, oauth, marketplaces, workspace settings, integration')),
            ),
        ),

        'fediverse' => array(
            'label' => lang('Fediverse'),
            'group' => 'running',
            'icon'  => 'bi-mastodon',
            'description' => lang('The site\'s Fediverse account, what it publishes, its followers and blocks, and the delivery log.'),
            'sections' => array(
                'pgset-fediverse'            => lang('Fediverse account'),
                'pgset-fediverse-publish'    => lang('What is published'),
                'pgset-fediverse-followers'  => lang('Followers and blocks'),
                'pgset-fediverse-deliveries' => lang('Deliveries'),
            ),
            'keywords' => array(
                'pgset-fediverse'            => pg_settings_keywords(lang('fediverse, activitypub, mastodon, handle, webfinger, profile, avatar, follow')),
                'pgset-fediverse-publish'    => pg_settings_keywords(lang('fediverse, activitypub, mastodon, publish, form, folder, article, post')),
                'pgset-fediverse-followers'  => pg_settings_keywords(lang('fediverse, activitypub, mastodon, follower, followers, block, server, domain, account')),
                'pgset-fediverse-deliveries' => pg_settings_keywords(lang('fediverse, activitypub, delivery, deliveries, failed, retry, try again, outbox, queue')),
            ),
            'lists' => array(
                'ap_forms'   => 1,
                'ap_folders' => 1,
            ),
        ),

        'maintenance' => array(
            'label' => lang('Updates and maintenance'),
            'group' => 'running',
            'icon'  => 'bi-wrench-adjustable',
            'description' => lang('The update channel, scheduled jobs, backups, operations alerts and maintenance mode.'),
            'sections' => array(
                'pgset-channel'     => lang('Update channel'),
                'pgset-maintenance' => lang('Maintenance mode'),
                'pgset-development' => lang('Development mode'),
                'pgset-cron'        => lang('Scheduled jobs'),
                'pgset-backup'      => lang('Backups'),
                'pgset-storage'     => lang('Storage'),
                'pgset-problem-report' => lang('Problem report'),
                'pgset-alerts'      => lang('Operations alerts'),
                'pgset-sales-watch' => lang('Sales watch'),
                'pgset-chat-notify' => lang('Chat notifications'),
            ),
            'keywords' => array(
                'pgset-channel'     => pg_settings_keywords(lang('update, channel, beta, stable, version')),
                'pgset-maintenance' => pg_settings_keywords(lang('maintenance, offline, closed, 503, coming soon, health, uptime, monitor')),
                'pgset-development' => pg_settings_keywords(lang('development, environment, debug, source files, integrity, security alert')),
                'pgset-cron'        => pg_settings_keywords(lang('cron, scheduled, task, job, schedule, automatic')),
                'pgset-backup'      => pg_settings_keywords(lang('backup, zip, ftp, s3, retention, remote, archive')),
                'pgset-storage'     => pg_settings_keywords(lang('storage, object storage, s3, bucket, endpoint, files, uploads')),
                'pgset-problem-report' => pg_settings_keywords(lang('problem report, error report, errors, php errors, diagnostics, json')),
                'pgset-alerts'      => pg_settings_keywords(lang('alert, alerts, notification, e-mail, push, monitoring, backup failed, cron stopped, integrity, warning')),
                'pgset-sales-watch' => pg_settings_keywords(lang('sales watch, orders stopped, payment broken, price error, returns, sensitivity, pause')),
                'pgset-chat-notify' => pg_settings_keywords(lang('slack, teams, telegram, chat, notification, channel, webhook')),
            ),
            'lists' => array(
                'job_dispatch_job' => 1,
                'notify_new_codes'     => 1,
                'notify_new_events'    => 1,
                'notify_target_label'  => 1,
                'notify_target_delete' => 1,
                'notify_target_codes'  => 2,
                'notify_target_events' => 2,
                'sales_watch_alerts'   => 1,
                'sales_watch_pause'    => 1,
            ),
        ),

        // One scan of the site's health, files and security, its problems
        // and the maintenance tools. The Tools card left Updates and
        // maintenance and the Security Scan card left Firewall and HTTPS,
        // their ids kept (pg_settings_legacy_anchors()).
        'maintenance_scan' => array(
            'label' => lang('Maintenance scan'),
            'group' => 'running',
            'icon'  => 'bi-clipboard2-pulse',
            'description' => lang('Checks the site\'s health, files and security in one scan and lists only what it found wrong.'),
            'sections' => array(
                'pgset-scan'      => lang('Problems'),
                'pgset-tools'     => lang('Tools'),
                'pgset-scan-kept' => lang('Quarantine and ignored'),
                'pgset-scan-schedule' => lang('Schedule'),
            ),
            'keywords' => array(
                'pgset-scan'      => pg_settings_keywords(lang('maintenance scan, scan, problem, problems, security scan, malware, web shell, finding, planted file, php2shell')),
                'pgset-tools'     => pg_settings_keywords(lang('tools, cache, clear cache, purge, database, table scan, check tables, certificate, ca bundle, cacert, clean up, disk usage, fix, permissions, web server rules')),
                'pgset-scan-kept' => pg_settings_keywords(lang('quarantine, ignored, restore, reopen, security finding')),
                'pgset-scan-schedule' => pg_settings_keywords(lang('schedule, daily, weekly, monthly, by hand, scheduled scan, alert')),
            ),
        ),

        // The Workspace's own settings, gated by the Workspace settings right
        // rather than the manager role (pg_settings_category_open()). The old
        // Workspace Settings screen is an address sending here
        // (pg_settings_workspace_link()).
        'workspace_team' => array(
            'label' => lang('Team and working hours'),
            'group' => 'workspace',
            'gate'  => 'workspace',
            'icon'  => 'bi-people',
            'description' => lang('The departments, the team, its task labels, the working day and week, and the days off.'),
            'sections' => array(
                'pgset-ws-departments' => lang('Departments'),
                'pgset-ws-people'      => lang('Team members'),
                'pgset-ws-labels'      => lang('Labels'),
                'pgset-ws-defaults'    => lang('Working week'),
                'pgset-ws-calendar'    => lang('Working calendar'),
            ),
            'keywords' => array(
                'pgset-ws-departments' => pg_settings_keywords(lang('workspace, department, departments, team lead, own department, channel, archive')),
                'pgset-ws-people'      => pg_settings_keywords(lang('workspace, team, team members, job title, hours a day, working days, not in the team')),
                'pgset-ws-labels'      => pg_settings_keywords(lang('workspace, label, labels, task labels, tone, colour, archive')),
                'pgset-ws-defaults'    => pg_settings_keywords(lang('workspace, working day, working days, hours, week, estimate, planning board, default')),
                'pgset-ws-calendar'    => pg_settings_keywords(lang('workspace, holiday, holidays, days off, leave, give leave, working calendar, calendar feed')),
            ),
            'lists' => array(
                'ws_workdays' => 1,
                'ws_people'   => 3,
                'ws_dept'     => 3,
                'ws_label'    => 3,
                'ws_hol'      => 1,
                'ws_feed'     => 1,
            ),
        ),

        'workspace_assistants' => array(
            'label' => lang('Assistants and agents'),
            'group' => 'workspace',
            'gate'  => 'workspace',
            'icon'  => 'bi-robot',
            'description' => lang('Who works on the site, what they may do and what runs by itself.'),
            'sections' => array(
                'pgset-ws-agents'            => lang('Assistants and agents'),
                'pgset-ws-permissions'       => lang('Permissions'),
                'pgset-ws-never'             => lang('Do not touch'),
                'pgset-ws-content-rules'     => lang('Content rules'),
                'pgset-ws-keeper'            => lang('Site keeper'),
                'pgset-ws-digest'            => lang('Daily digest'),
                'pgset-ws-assist'            => lang('Assistant jobs in flows'),
                'pgset-ws-mcp'               => lang('MCP servers'),
                'pgset-ws-voice'             => lang('Voice message transcripts'),
                'pgset-ws-canvas-templates'  => lang('Canvas templates'),
                'pgset-ws-use'               => lang('Use by person'),
            ),
            'keywords' => array(
                // Claude's and Pinegrap AI's fields are in their rows' drawers.
                'pgset-ws-agents'            => pg_settings_keywords(lang('workspace, agent, agents, handle, push door, poll door, model, provider, token limit') . ', '
                    . lang('workspace, claude, assistant, routine, key, secret, daily summary, connection') . ', '
                    . lang('add an assistant, new agent, add an agent, new application, key and secret, add a server') . ', '
                    . lang('workspace, pinegrap ai, assistant, licence, subscription key, key, connection')),
                'pgset-ws-permissions'       => pg_settings_keywords(lang('workspace, assistant, agent, permission, permissions, access, scope, reads, proposes, without asking, off') . ', '
                    . lang('workspace, assistant, without asking, allow for good, permission, product on sale, offer')),
                'pgset-ws-never'             => pg_settings_keywords(lang('workspace, assistant, do not touch, never change, protected records, page, form, product, file')),
                'pgset-ws-content-rules'     => pg_settings_keywords(lang('workspace, assistant, content rules, blog, post, page text, product description, cover, style')),
                'pgset-ws-keeper'            => pg_settings_keywords(lang('workspace, site keeper, assistant, duty, duties, permission, trial week')),
                'pgset-ws-digest'            => pg_settings_keywords(lang('workspace, daily digest, daily summary, claude, pinegrap ai, channel, hour')),
                'pgset-ws-assist'            => pg_settings_keywords(lang('workspace, flows, assistant jobs, stop all, token share, outside assistants')),
                'pgset-ws-mcp'               => pg_settings_keywords(lang('workspace, mcp, mcp server, tools')),
                'pgset-ws-voice'             => pg_settings_keywords(lang('workspace, voice, transcript, speech, spoken answers, key')),
                'pgset-ws-canvas-templates'  => pg_settings_keywords(lang('workspace, canvas, template, design, agent, named layers')),
                'pgset-ws-use'               => pg_settings_keywords(lang('workspace, assistant, use by person, tokens, requests, may use assistants, usage')),
            ),
            'lists' => array(
                // An agent's form, and the mark of what it was drawn with.
                'ws_agent' => 2,
                'ws_agent_was' => 1,
                'ws_mcp'   => 3,
                // Daily digest: its topics' boxes.
                'ws_digest_topic' => 1,
                // The drawer of "Do not touch"; Assistant jobs in flows' area checks.
                'ws_assist_never' => 1,
                'ws_assist_outside_areas' => 1,
                // A form still open with the switches of "Changes without asking".
                'ws_standing_was' => 2,
                'ws_standing' => 2,
                // An assistant's permission window: assistant and permission, as
                // drawn and as posted, its application, its switch.
                'ws_permission_was' => 2,
                'ws_permission' => 2,
                'ws_permission_app' => 1,
                'ws_permission_asked_was' => 1,
                'ws_permission_asked' => 1,
            ),
        ),

        'workspace_channels' => array(
            'label' => lang('Channels'),
            'group' => 'workspace',
            'gate'  => 'workspace',
            'icon'  => 'bi-chat-square-text',
            'description' => lang('Channel templates, GitHub links, link previews and calls.'),
            'sections' => array(
                'pgset-ws-templates'       => lang('Channel templates'),
                'pgset-ws-github'          => lang('GitHub repositories'),
                'pgset-ws-link-preview'    => lang('Link previews'),
                'pgset-ws-calls'           => lang('Calls'),
            ),
            'keywords' => array(
                'pgset-ws-templates'       => pg_settings_keywords(lang('workspace, channel template, templates, archive')),
                'pgset-ws-github'          => pg_settings_keywords(lang('workspace, github, repository, webhook, pull request')),
                'pgset-ws-link-preview'    => pg_settings_keywords(lang('workspace, link, preview, card, web address')),
                'pgset-ws-calls'           => pg_settings_keywords(lang('workspace, call, voice call, video call, stun, turn, relay')),
            ),
        ),

    );

    // The e-invoice card carries Turkish e-document providers only, and the
    // e-Fatura threshold is a Turkish rule; outside Turkey, with no provider
    // in use, both are left out of the list (the cards are still drawn,
    // hidden, so a save never finds their fields missing).
    if (function_exists('pg_edoc_settings_shown') && !pg_edoc_settings_shown()) {
        unset($categories['accounting']['sections']['pgset-invoice'], $categories['accounting']['keywords']['pgset-invoice']);
        unset($categories['accounting']['sections']['pgset-efatura-threshold'], $categories['accounting']['keywords']['pgset-efatura-threshold']);
        $categories['accounting']['description'] = lang('The ERP, the accounting rules and the document templates.');
    }

    // The Dashboard card is drawn for designers and administrators only
    // (pg_dashboard_appearance_allowed()); for anyone else, a manager opening
    // Appearance included, no chip or search result points at it.
    if (!pg_dashboard_appearance_allowed(defined('USER_ROLE') ? USER_ROLE : null)) {
        unset($categories['appearance']['sections']['pgset-dashboard'], $categories['appearance']['keywords']['pgset-dashboard']);
        $categories['appearance']['description'] = lang('The panel theme and the rich-text editor.');
    }

    // Private Label Branding is drawn and saved for administrators only, as
    // private_label.php was; for anyone else no chip or search result points
    // at it. An administrator also sees the Dashboard card, so the
    // description names all four cards.
    if (!defined('USER_ROLE') || ((int) USER_ROLE !== 0)) {
        unset($categories['appearance']['sections']['pgset-private-label'], $categories['appearance']['keywords']['pgset-private-label']);
    } else {
        $categories['appearance']['description'] = lang('The panel theme, the dashboard, the rich-text editor and private label branding.');

        // The set-up card's fields on the Dashboard card are an
        // administrator's alone: only their search knows the words.
        $categories['appearance']['keywords']['pgset-dashboard'] = array_merge(
            $categories['appearance']['keywords']['pgset-dashboard'], pg_settings_keywords(lang('set-up card, site purpose, agency summary')));
    }

    // The Sales watch card is drawn only with the shop on; with it off, no
    // chip or search result points at a card that is not there.
    if (!defined('ECOMMERCE') || (ECOMMERCE !== true)) {
        unset($categories['maintenance']['sections']['pgset-sales-watch'], $categories['maintenance']['keywords']['pgset-sales-watch']);
    }

    // Content Approval is drawn and saved for designers and administrators
    // only (pg_content_proposals_may_set()): a Manager's own saves are the
    // ones it holds, so no chip or search result points a Manager at it.
    if (!defined('USER_ROLE') || ((int) USER_ROLE > 1)) {
        unset($categories['features']['sections']['pgset-content-approval'], $categories['features']['keywords']['pgset-content-approval']);
    }

    return $categories;
}


/**
 * The E-mail category: the e-mail the site sends and the mailboxes it reads,
 * as two tabs, each with the gate, the cards and the module its category had
 * before (pg_settings_moved_categories()). Kept apart from
 * pg_settings_categories() so it is read without the database. Pure but for
 * lang().
 *
 * @return array a category of pg_settings_categories(), with 'tabs': key =>
 *               array(label, gate, module, prep, sections)
 */
function pg_settings_email_category()
{
    return array(
        'label' => lang('E-mail'),
        'group' => 'site',
        'icon'  => 'bi-envelope-at',
        'description' => lang('The e-mail the site sends, and the mailboxes it reads.'),
        'sections' => array(
            'pgset-mail-system'    => lang('How e-mail leaves'),
            'pgset-mail-domain'    => lang('Sending domain'),
            'pgset-mail-campaign'  => lang('Campaign mail'),
            'pgset-mail-test'      => lang('Send a test'),
            'pgset-ws-mail'        => lang('Mailboxes'),
        ),
        'keywords' => array(
            'pgset-mail-system'    => array_values(array_unique(array_merge(pg_settings_keywords(lang('smtp, mail, e-mail, sending service, postmark, mailgun, brevo, resend, amazon ses, api key, webhook')), pg_settings_keywords(lang('smtp, mail, e-mail, hostname, port, username, password, gmail, microsoft, connected account, test e-mail'))))),
            'pgset-mail-domain'    => array_values(array_unique(array_merge(pg_settings_keywords(lang('spf, dkim, dmarc, bounce, complaint, spam, reputation, sending domain')), pg_settings_keywords(lang('dkim, selector, domain, txt record, dns, signature'))))),
            'pgset-mail-campaign'  => array_values(array_unique(array_merge(pg_settings_keywords(lang('campaign, campaign job, smtp, e-mail campaign, bulk mail')), pg_settings_keywords(lang('campaign, newsletter, subscribe, opt-in, footer'))))),
            'pgset-mail-test'      => pg_settings_keywords(lang('test e-mail, send a test, test')),
            'pgset-ws-mail'        => pg_settings_keywords(lang('workspace, mailbox, mailboxes, e-mail')),
        ),
        'tabs' => array(
            'sending' => array(
                'label'    => lang('E-mail sending'),
                'gate'     => '',
                'module'   => 'mail_sending',
                'prep'     => true,
                'sections' => array('pgset-mail-system', 'pgset-mail-domain', 'pgset-mail-campaign', 'pgset-mail-test'),
            ),
            'mailboxes' => array(
                'label'    => lang('Mailboxes'),
                'gate'     => 'mail',
                'module'   => 'mailboxes',
                'prep'     => false,
                'sections' => array('pgset-ws-mail'),
            ),
        ),
        'lists' => array(
            'ws_mail' => 3,
        ),
    );
}


/**
 * The headings over the dialog's list of categories, in their order.
 *
 * Labels, not links: they only break the list into landmarks, which matters
 * most in the phone drawer, where thirteen rows have nothing else to hold on
 * to. A category names its heading with the 'group' key of
 * pg_settings_categories(); the System tools row closes the last one.
 *
 * @return array key => label
 */
function pg_settings_groups()
{
    return array(
        'site'     => lang('Site'),
        'security' => lang('Security'),
        'selling'  => lang('Selling'),
        'running'  => lang('Running the site'),
        'workspace' => lang('Workspace'),
    );
}


/**
 * Whether a reader passes a gate: 'mail' (Mailboxes) for a holder of the
 * Workspace settings right whatever the switch, 'workspace' for that holder
 * while the Workspace is on, anything else for a manager (role 0-2). Pure.
 *
 * @param string $gate
 * @param array  $reader pg_settings_reader(): manager, workspace, mail (bool)
 * @return bool
 */
function pg_settings_gate_open($gate, $reader)
{
    if ($gate === 'mail') {
        return !empty($reader['mail']);
    }

    if ($gate === 'workspace') {
        return !empty($reader['workspace']);
    }

    return !empty($reader['manager']);
}


/**
 * Whether a reader may open a category.
 *
 * A category gated 'workspace' opens for a holder of the Workspace settings
 * right while the Workspace is on, one gated 'mail' for that holder whatever
 * the switch, and for nobody else: a manager kept out of the team is refused
 * it, and a basic user holding the right opens it without being a manager.
 * A category with tabs (E-mail) opens when the reader may open one of its
 * tabs, each under its own gate. Every other category opens for a manager
 * (role 0-2) alone. The dialog's list, its search, the page path and both
 * save paths ask this one question. Pure.
 *
 * @param array $category an entry of pg_settings_categories()
 * @param array $reader   pg_settings_reader(): manager, workspace (bool)
 * @return bool
 */
function pg_settings_category_open($category, $reader)
{
    if (!empty($category['tabs'])) {
        return pg_settings_tabs_open($category, $reader) !== array();
    }

    return pg_settings_gate_open(isset($category['gate']) ? (string) $category['gate'] : '', $reader);
}


/**
 * The tabs of a category a reader may open, in their order. Pure.
 *
 * @param array $category an entry of pg_settings_categories()
 * @param array $reader   pg_settings_reader()
 * @return array tab key => tab
 */
function pg_settings_tabs_open($category, $reader)
{
    $open = array();

    foreach ((array) ($category['tabs'] ?? array()) as $tab_key => $tab) {

        if (pg_settings_gate_open((string) ($tab['gate'] ?? ''), $reader)) {
            $open[$tab_key] = $tab;
        }
    }

    return $open;
}


/**
 * A category as a reader sees it: a category with tabs keeps only the tabs
 * the reader may open, and only their sections and keywords, so the list,
 * the search and the section chips never name a card of a tab the reader
 * may not open. Any other category is returned as it is. Pure.
 *
 * @param array $category an entry of pg_settings_categories()
 * @param array $reader   pg_settings_reader()
 * @return array
 */
function pg_settings_category_for_reader($category, $reader)
{
    if (empty($category['tabs'])) {
        return $category;
    }

    $category['tabs'] = pg_settings_tabs_open($category, $reader);
    $keep = array();

    foreach ($category['tabs'] as $tab) {
        foreach ((array) $tab['sections'] as $id) {
            $keep[$id] = true;
        }
    }

    $category['sections'] = array_intersect_key((array) $category['sections'], $keep);
    $category['keywords'] = array_intersect_key((array) ($category['keywords'] ?? array()), $keep);

    return $category;
}


/**
 * Whether drawing a category for a reader reads prep.php's values: never
 * for a Workspace category, whose reader may be no manager; for a category
 * with tabs only when the reader opens a tab that reads them. Pure.
 *
 * @param array $category an entry of pg_settings_categories()
 * @param array $reader   pg_settings_reader()
 * @return bool
 */
function pg_settings_category_reads_prep($category, $reader)
{
    if (!empty($category['tabs'])) {

        foreach (pg_settings_tabs_open($category, $reader) as $tab) {
            if (!empty($tab['prep'])) {
                return true;
            }
        }

        return false;
    }

    return !pg_settings_category_is_workspace($category);
}


/**
 * The categories that became tabs of another, by their old key: their
 * pages, links and #settings/<key> addresses open that category on that
 * tab. Pure.
 *
 * @return array old key => array(category key, tab key)
 */
function pg_settings_moved_categories()
{
    return array(
        'mail_sending' => array('email', 'sending'),
        'mailboxes'    => array('email', 'mailboxes'),
    );
}


/**
 * The id of a tab's panel, the section an address names to open it. Pure.
 *
 * @param string $key the category's key
 * @param string $tab the tab's key
 * @return string
 */
function pg_settings_tab_section($key, $tab)
{
    return 'pgset-' . $key . '-' . $tab;
}


/**
 * What decides which categories a reader opens: the manager role and the
 * Workspace settings right (pg_settings_workspace_settings_allowed()).
 *
 * @param array $user the row validate_user() returned
 * @return array manager, workspace, mail (bool)
 */
function pg_settings_reader($user)
{
    return array(
        'manager'   => isset($user['role']) && ((int) $user['role'] <= 2),
        'workspace' => is_array($user) && pg_settings_workspace_settings_allowed($user),
        'mail'      => is_array($user) && pg_settings_mail_settings_allowed($user),
    );
}


/**
 * The categories a reader may open, in their order.
 *
 * @param array      $user       the row validate_user() returned
 * @param array|null $reader     pg_settings_reader(), read from $user when not given
 * @param array|null $categories pg_settings_categories(), read when not given
 * @return array key => category, as pg_settings_categories() returns them
 */
function pg_settings_categories_for($user, $reader = null, $categories = null)
{
    if (!is_array($reader)) {
        $reader = pg_settings_reader($user);
    }

    $open = array();

    foreach ((is_array($categories) ? $categories : pg_settings_categories()) as $key => $category) {

        if (pg_settings_category_open($category, $reader)) {
            $open[$key] = pg_settings_category_for_reader($category, $reader);
        }
    }

    return $open;
}


/**
 * Whether a reader may open one category; false for a key that is not one.
 * An old key of a category that became a tab (pg_settings_moved_categories())
 * asks that tab's gate.
 *
 * @param string     $key
 * @param array      $user   the row validate_user() returned
 * @param array|null $reader pg_settings_reader(), read from $user when not given
 * @return bool
 */
function pg_settings_may_open($key, $user, $reader = null)
{
    $reader = is_array($reader) ? $reader : pg_settings_reader($user);
    $moved = pg_settings_moved_categories();

    // A category that became a tab answers with that tab's gate.
    if (isset($moved[$key])) {
        $category = pg_settings_category($moved[$key][0]);
        $tab = ($category !== null) ? ($category['tabs'][$moved[$key][1]] ?? null) : null;

        return ($tab !== null) && pg_settings_gate_open((string) ($tab['gate'] ?? ''), $reader);
    }

    $category = pg_settings_category($key);

    if ($category === null) {
        return false;
    }

    return pg_settings_category_open($category, $reader);
}


/**
 * Whether a category is one of the Workspace's, which reads nothing of the
 * site settings' preparation (includes/settings/prep.php) and is refused in
 * the Workspace's words. Pure.
 *
 * @param array|null $category an entry of pg_settings_categories()
 * @return bool
 */
function pg_settings_category_is_workspace($category)
{
    return is_array($category) && isset($category['gate']) && in_array($category['gate'], array('workspace', 'mail'), true);
}


/**
 * The categories under their headings.
 *
 * A heading with no category the reader may open is left out; one with a
 * single category keeps its heading. A category that names no known group
 * goes under Running the site rather than out of the list: the Workspace
 * heading holds the Workspace's own categories alone.
 *
 * @param array $categories as pg_settings_categories() returns them
 * @return array group key => array(label, categories: list of category keys)
 */
function pg_settings_grouped($categories)
{
    $groups = pg_settings_groups();
    $grouped = array();

    foreach ($groups as $group => $label) {
        $grouped[$group] = array('label' => $label, 'categories' => array());
    }

    foreach ($categories as $key => $category) {
        $group = (isset($category['group']) && isset($groups[$category['group']])) ? $category['group'] : 'running';
        $grouped[$group]['categories'][] = $key;
    }

    return array_filter($grouped, function ($group) {
        return !empty($group['categories']);
    });
}

/**
 * One category, or null when the key is not one of ours.
 *
 * @param string $key
 * @return array|null
 */
function pg_settings_category($key)
{
    $categories = pg_settings_categories();

    return isset($categories[$key]) ? $categories[$key] : null;
}


/**
 * The hidden field every settings form carries: the release it was drawn in
 * (pg_settings_form_outdated()).
 *
 * @param string $form id of the form, for a field printed outside it
 * @return string HTML
 */
function pg_settings_release_field($form = '')
{
    return '<input type="hidden" name="pg_settings_release" value="' . h(pg_code_version()) . '"'
        . (($form !== '') ? ' form="' . h($form) . '"' : '') . ' />';
}


/**
 * Whether a posted settings form was drawn by another release.
 *
 * A save module stores an empty value for a field it does not find, as an
 * unticked box is not posted at all. A form opened before an update and saved
 * after it lacks the settings the update brought, so they were switched off
 * without a word. A form that names no release comes from one older than the
 * field. An unreadable version list ('') refuses nothing. Pure.
 *
 * @param mixed  $drawn the posted pg_settings_release, null when missing
 * @param string $now   pg_code_version()
 * @return bool
 */
function pg_settings_form_outdated($drawn, $now)
{
    return ((string) $now !== '') && (!is_string($drawn) || ($drawn !== (string) $now));
}


/**
 * Refuse a save whose form was drawn by another release: nothing is written
 * and the message says so. Runs before the category's module, in the dialog's
 * endpoint and in the page path alike.
 *
 * @param object $liveform
 * @param bool   $redrawn the answer is the page drawn again, not the dialog
 * @return bool true when the save was refused
 */
function pg_settings_refuse_outdated($liveform, $redrawn)
{
    if (!pg_settings_form_outdated(isset($_POST['pg_settings_release']) ? $_POST['pg_settings_release'] : null, pg_code_version())) {
        return false;
    }

    $liveform->add_error($redrawn
        ? lang('Nothing was saved, because the panel was updated after this page was opened. The settings below are the stored ones: make your changes again and save.')
        : lang('Nothing was saved, because the panel was updated after this page was opened. Reload the page and make your changes again.'));

    return true;
}


/**
 * Refuse a save that posts a list in a field the cards draw as one value.
 *
 * The save modules read every other field as one value. A list stopped the
 * save with a TypeError in escape() or trim(), stored "Array" where (string)
 * read it (the host name, the firewall lists, Mailchimp's key) and counted as
 * ticked in a checkbox. "Not given" is no answer here either: a module writes
 * an empty value for a field it does not find. So the save is refused the way
 * a module refuses a field it marks -- every field is marked, nothing of the
 * category is written and every stored setting stays as it was. Only a
 * hand-made request gets here; the cards never post a list where they draw
 * none.
 *
 * Runs before the category's module, in the dialog's endpoint and in the
 * page path alike.
 *
 * @param string $key
 * @param object $liveform
 * @return bool true when the save was refused
 */
function pg_settings_refuse_lists($key, $liveform)
{
    $category = pg_settings_category($key);

    // The page path's decoy field (includes/settings/screen.php) is posted by
    // every category.
    $lists = array('fake_user' => 1) + ((($category !== null) && isset($category['lists'])) ? $category['lists'] : array());

    foreach (pg_request_unexpected_lists($_POST, $lists) as $name) {
        $liveform->mark_error($name, lang(array('string' => 'Sorry, the value you entered for {var:1} is not valid.', 'vars' => h($name))));
    }

    return $liveform->check_form_errors();
}


/**
 * What a settings page posted, by the name of the control that sent it, so a
 * refused save can put it back into the form it redraws
 * (pgSettingsRestore(), backend.src.js). Every value is a list: a name can
 * be posted more than once. A list of plain values ("x[]") is given under
 * both "x[]" and "x[0]", "x[1]", ..., so a control named either way finds
 * it. The token, the decoy field and the save button are left out. Pure.
 *
 * @param array $post $_POST
 * @return array control name => list of strings
 */
function pg_settings_typed_values($post)
{
    $typed = array();
    $skip  = array('token' => true, 'fake_user' => true, 'submitted_button_field' => true, 'submit_save' => true, 'pg_settings_release' => true);

    $walk = function ($name, $value) use (&$walk, &$typed) {

        if (!is_array($value)) {
            $typed[$name][] = (string) $value;
            return;
        }

        $list = ($value !== array()) && (array_keys($value) === range(0, count($value) - 1));

        foreach ($value as $key => $item) {

            if ($list && !is_array($item)) {
                $typed[$name . '[]'][] = (string) $item;
            }

            $walk($name . '[' . $key . ']', $item);
        }
    };

    foreach ((array) $post as $name => $value) {

        if (!isset($skip[(string) $name])) {
            $walk((string) $name, $value);
        }
    }

    return $typed;
}


/**
 * The posted values that may be printed back into the page: a password or a
 * file control of the drawn markup is left out, so a secret typed into a
 * refused save never travels back in the page source. Pure.
 *
 * @param array  $typed pg_settings_typed_values()
 * @param string $html  the drawn cards
 * @return array
 */
function pg_settings_typed_restorable($typed, $html)
{
    $typed = is_array($typed) ? $typed : array();

    if (preg_match_all('/<input\b[^>]*>/i', (string) $html, $inputs)) {

        foreach ($inputs[0] as $tag) {

            if (preg_match('/\btype\s*=\s*["\']?(password|file)\b/i', $tag) && preg_match('/\bname\s*=\s*"([^"]*)"/i', $tag, $name)) {
                unset($typed[html_entity_decode($name[1], ENT_QUOTES, 'UTF-8')]);
            }
        }
    }

    return $typed;
}


/**
 * The fields a refused save marked, by name, each with its sentence ('' when
 * it was marked without one), so the dialog can mark them in view. Read from
 * the liveform's state: the form-level errors (_form_error_N) and the notice
 * and warning lists belong to no field and are left out.
 *
 * @param array $state the liveform's session entry
 * @return array field name => sentence
 */
function pg_settings_marked_fields($state)
{
    $fields = array();

    foreach ((array) $state as $name => $field) {

        if (!is_string($name) || ($name === 'notices') || ($name === 'warnings') || (strpos($name, '_form_error_') === 0)) {
            continue;
        }

        if (!is_array($field) || empty($field['error'])) {
            continue;
        }

        $fields[$name] = isset($field['error_message']) ? (string) $field['error_message'] : '';
    }

    return $fields;
}


/**
 * The script that renders a category.
 *
 * @param string $key
 * @return string
 */
function pg_settings_url($key)
{
    return 'settings_' . $key . '.php';
}


/**
 * An address a save module hands over for the browser to go to once the
 * save is done: a service's sign-in started by a card button (the MCP
 * servers' Connect). The dialog's endpoint answers it as its reload address,
 * the page path redirects to it instead of back to the screen. Called with
 * an address to set it, without one to read it.
 *
 * @param string|null $url
 * @return string '' when none was handed over
 */
function pg_settings_go($url = null)
{
    static $go = '';

    if ($url !== null) {
        $go = (string) $url;
    }

    return $go;
}


/**
 * A save module says its post stored nothing (Add a mailbox's Test
 * connection tries a server and keeps the result only in the session):
 * the screen and the dialog then add no "saved" line and write no Site Log
 * or audit line. Called with a bool to set it, without one to read it.
 *
 * @param bool|null $set
 * @return bool
 */
function pg_settings_stored_nothing($set = null)
{
    static $nothing = false;

    if ($set !== null) {
        $nothing = (bool) $set;
    }

    return $nothing;
}


/**
 * The general line a finished save is answered with, or '' when the post
 * stored nothing (pg_settings_stored_nothing()): a test's own notice is then
 * all that is said.
 *
 * @param string $language a panel language to say it in, '' for the current
 * @return string
 */
function pg_settings_saved_line($language = '')
{
    if (pg_settings_stored_nothing()) {
        return '';
    }

    return ($language !== '')
        ? lang(array('string' => 'The Site Settings have been saved.', 'language' => $language))
        : lang('The Site Settings have been saved.');
}


/**
 * Marks a save during which the database refused a write, so that neither
 * door says "saved" over a setting that stayed as it was. A save module
 * writes most settings one by one and does not read each answer.
 *
 * @param liveform $liveform
 * @param int      $before   pg_db_refused() before the module ran
 * @return bool  whether something was refused
 */
function pg_settings_mark_refused($liveform, $before)
{
    if (pg_db_refused() <= (int) $before) {
        return false;
    }

    $liveform->mark_error('_error', h(lang('Some of the settings could not be saved. Please save them again.')));

    return true;
}


/**
 * The old anchors of a card that left Site Settings for a service's page of
 * Connections: a link to one opens that page, not the dialog. Pure.
 *
 * @return array old anchor => registry key of the service (connections.php?service=)
 */
function pg_settings_anchors_to_connections()
{
    return array(
        // MailChimp's card left E-mail › Sending; before that it was a card
        // of Communication.
        'pgset-mailchimp' => 'mailchimp',
        'mailchimp_row'   => 'mailchimp',
        'mailchimp_key'   => 'mailchimp',
    );
}


/**
 * Where a link written before the split should land.
 *
 * A #hash never reaches the server, so an old settings.php#pgset-waf cannot be
 * redirected here; the hub carries a script that reads the fragment and uses
 * this map. The known callers inside the software were updated as well -- this
 * is for the bookmarks, and for any link that was missed.
 *
 * @return array old section id => array(category key, section id there)
 */
function pg_settings_legacy_anchors()
{
    return array(
        'pgset-general'    => array('general',    'pgset-server'),
        'pgset-datetime'   => array('general',    'pgset-datetime'),
        'pgset-theme'      => array('appearance', 'pgset-theme'),
        'pgset-editor'     => array('appearance', 'pgset-editor'),
        // The set-up card's fields left General's Organization for the
        // Dashboard card.
        'launch_purpose'   => array('appearance', 'pgset-dashboard'),
        'launch_show'      => array('appearance', 'pgset-dashboard'),
        'pgset-features'   => array('features',   'pgset-features'),
        // Courses and Tickets were cards of their own; their switches are
        // rows of the Modules board now.
        'pgset-courses'    => array('features',   'pgset-features'),
        'pgset-event-tickets' => array('features', 'pgset-features'),
        'pgset-images'     => array('features',   'pgset-images'),
        'pgset-signature'  => array('features',   'pgset-signature'),
        'pgset-seo'        => array('seo',        'pgset-seo'),
        // The IndexNow key moved onto IndexNow's page of Connections; an old
        // link to its field lands on the card that shows the connection.
        'indexnow_key'     => array('seo',        'pgset-seo'),
        'pgsub-site-icon'  => array('seo',        'pgset-site-icon'),
        'pgsub-app'        => array('seo',        'pgset-site-icon'),
        'pgsub-social'     => array('seo',        'pgset-social'),
        'pgsub-structured' => array('seo',        'pgset-structured'),
        'pgset-feeds'      => array('commerce',   'pgset-feeds'),
        'pgset-analytics'  => array('privacy',    'pgset-analytics'),
        // The Google tag and the Google Analytics figures moved onto Google
        // Analytics' page of Connections; an old link to one of their fields
        // lands on the card that shows the connection.
        'google_analytics' => array('privacy',    'pgset-analytics'),
        'google_analytics_web_property_id' => array('privacy', 'pgset-analytics'),
        'stats_url'        => array('privacy',    'pgset-analytics'),
        'ga_property'      => array('privacy',    'pgset-analytics'),
        // The visitor records' periods and daily summary moved into How
        // long we keep data; a link to one of their fields lands there.
        'visitor_retention_days' => array('privacy', 'pgset-retention'),
        'visitor_ip_days'  => array('privacy',    'pgset-retention'),
        'visitor_summary'  => array('privacy',    'pgset-retention'),
        'recycle_retention_days' => array('privacy', 'pgset-retention'),
        // The location database's button left Countries and Automatic
        // Language Redirect for a row of its own.
        'geo_db_refresh'   => array('privacy',    'pgset-location-database'),
        // The Google Cloud Translation key moved onto its page of
        // Connections; an old link to its field lands on the card that shows
        // the connection.
        'translation_google_key' => array('languages', 'pgset-translation-engines'),
        'pgset-cookies'    => array('privacy',    'pgset-cookies'),
        'pgset-legal'      => array('privacy',    'pgset-legal'),
        // Communication's campaign texts moved into E-mail sending, now the
        // E-mail category's Sending tab; an old Communication link lands
        // there. MailChimp's card left for Connections
        // (pg_settings_anchors_to_connections()).
        'pgset-campaigns'  => array('email', 'pgset-mail-campaign'),
        'pgset-organization' => array('general',  'pgset-organization'),
        'pgset-chat'       => array('contact',    'pgset-chat'),
        // The bubble's fields left Chat for Chat on the site; an old link to
        // one of them lands there.
        'chat_site_enabled' => array('contact',   'pgset-chat-site'),
        'chat_operator_user_id' => array('contact', 'pgset-chat-site'),
        'chat_captcha'     => array('contact',    'pgset-chat-site'),
        // The WhatsApp and İYS accounts moved onto their pages of
        // Connections; an old link to their fields lands on the card that
        // shows the connection.
        'whatsapp_app_id'  => array('contact',    'pgset-whatsapp'),
        'iys_user'         => array('contact',    'pgset-iys'),
        // Each SMS provider's account moved onto its page of Connections;
        // an old link to its fields lands on the SMS card.
        'sms_netgsm_user'  => array('contact',    'pgset-sms'),
        'sms_iletimerkezi_user' => array('contact', 'pgset-sms'),
        'sms_twilio_user'  => array('contact',    'pgset-sms'),
        'pgset-security'   => array('security',   'pgset-session'),
        'pgsub-devices'    => array('security',   'pgset-device'),
        'pgsub-signin'     => array('security',   'pgset-signin'),
        // Google's sign-in fields moved onto Google's page of Connections; an
        // old link to them lands on the card's row that leads there.
        'oauth_google_row' => array('security',   'pgset-signin'),
        // Apple's application moved onto Sign in with Apple's page; an old
        // link to its fields lands on the card's row that leads there.
        'signin_apple_row' => array('security',   'pgset-signin'),
        'apple_client_id'  => array('security',   'pgset-signin'),
        // The CAPTCHA providers' keys moved onto their pages; an old link to
        // them lands on the card that chooses the provider.
        'captcha_turnstile_site_key' => array('security', 'pgset-captcha'),
        'captcha_hcaptcha_site_key'  => array('security', 'pgset-captcha'),
        // The card gateways' keys moved onto their pages of Connections; an
        // old link to them lands on the card that chooses the gateway.
        'ecommerce_iyzipay_api_key'                        => array('commerce', 'pgset-payments'),
        'ecommerce_stripe_api_key'                         => array('commerce', 'pgset-payments'),
        'ecommerce_paypal_payflow_pro_partner'             => array('commerce', 'pgset-payments'),
        'ecommerce_paypal_payments_pro_api_username'       => array('commerce', 'pgset-payments'),
        'ecommerce_authorizenet_api_login_id'              => array('commerce', 'pgset-payments'),
        'ecommerce_clearcommerce_client_id'                => array('commerce', 'pgset-payments'),
        'ecommerce_first_data_global_gateway_store_number' => array('commerce', 'pgset-payments'),
        'ecommerce_sage_merchant_id'                       => array('commerce', 'pgset-payments'),
        // So did the shipping services' keys; an old link lands on the
        // Shipping card that switches them on.
        'ups_client_id'                => array('commerce', 'pgset-shipping'),
        'fedex_client_id'              => array('commerce', 'pgset-shipping'),
        'usps_client_id'               => array('commerce', 'pgset-shipping'),
        'label_geliver__api_token'     => array('commerce', 'pgset-shipping'),
        'label_basitkargo__api_token'  => array('commerce', 'pgset-shipping'),
        'label_kargonomi__api_token'   => array('commerce', 'pgset-shipping'),
        'label_aras__username'         => array('commerce', 'pgset-shipping'),
        'label_shippo__api_token'      => array('commerce', 'pgset-shipping'),
        'label_sendcloud__public_key'  => array('commerce', 'pgset-shipping'),
        'pgset-membership' => array('security',   'pgset-membership'),
        // The sign-in throttle left Session & Password for Sign-in attempts,
        // Allow Mass Deletion for Deleting many at once.
        'login_throttle'   => array('security',   'pgset-throttle'),
        'login_throttle_attempts' => array('security', 'pgset-throttle'),
        'mass_deletion'    => array('security',   'pgset-deletion'),
        // The assistants' bulk deletes left Assistants and agents for it too.
        'pgset-ws-bulk'    => array('security',   'pgset-deletion'),
        'pgset-waf'        => array('firewall',   'pgset-waf'),
        'pgsub-bots'       => array('firewall',   'pgset-bots'),
        'pgsub-iplists'    => array('firewall',   'pgset-iplists'),
        'pgsub-headers'    => array('firewall',   'pgset-headers'),
        // The firewall log's fields and the plain-text block log left the
        // Firewall and HTTPS cards for the Logs row.
        'waf_log_retention_days' => array('firewall', 'pgset-waf-logs'),
        'waf_log_max_rows' => array('firewall',   'pgset-waf-logs'),
        'waf_text_log'     => array('firewall',   'pgset-waf-logs'),
        'pgset-ecommerce'  => array('commerce',   'pgset-store'),
        'pgsub-store'      => array('commerce',   'pgset-store'),
        // The label rule left Shipping and the custom product field labels
        // left Payment methods for Store's Labels and Products groups.
        'pack_before_label' => array('commerce',  'pgset-store'),
        'ecommerce_custom_product_field_1_label' => array('commerce', 'pgset-store'),
        'ecommerce_low_stock_threshold' => array('commerce', 'pgset-store'),
        // The barcode label template is edited in a drawer of Store.
        'barcode_label_template' => array('commerce', 'pgset-label-template'),
        'pgsub-shipping'   => array('commerce',   'pgset-shipping'),
        'pgsub-giftcards'  => array('commerce',   'pgset-giftcards'),
        // The reward programme left Gift Cards & Rewards for Rewards; an old
        // link to its fields lands there.
        'pgsub-rewards'    => array('commerce',   'pgset-rewards'),
        'ecommerce_reward_program' => array('commerce', 'pgset-rewards'),
        'ecommerce_reward_program_points' => array('commerce', 'pgset-rewards'),
        'credit_points_per_unit' => array('commerce', 'pgset-rewards'),
        'credit_points_smallest' => array('commerce', 'pgset-rewards'),
        'ecommerce_reward_program_membership' => array('commerce', 'pgset-rewards'),
        'ecommerce_reward_program_email' => array('commerce', 'pgset-rewards'),
        'pgsub-invoice'    => array('accounting', 'pgset-invoice'),
        'pgset-invoice'    => array('accounting', 'pgset-invoice'),
        'pgset-erp'        => array('accounting', 'pgset-erp'),
        'pgsub-payments'   => array('commerce',   'pgset-payments'),
        'pgset-affiliate'  => array('commerce',   'pgset-affiliate'),
        'pgset-channel'    => array('maintenance', 'pgset-channel'),
        'pgset-cron'       => array('maintenance', 'pgset-cron'),
        'pgset-alerts'     => array('maintenance', 'pgset-alerts'),
        'pgset-chat-notify' => array('maintenance', 'pgset-chat-notify'),
        'pgset-maintenance' => array('maintenance', 'pgset-maintenance'),
        'pgset-backup'     => array('maintenance', 'pgset-backup'),
        // The Tools card left Updates and maintenance and the Security Scan
        // card left Firewall and HTTPS for the Maintenance scan; a link to
        // either lands on its row there.
        'pgset-tools'      => array('maintenance_scan', 'pgset-tools'),
        'pgset-scan'       => array('maintenance_scan', 'pgset-scan'),
        'pgset-google-reviews' => array('api',    'pgset-google-reviews'),
        // The ERP card was cut by topic into six rows of Accounting, the
        // first keeping its id; an old link to a field that left it lands on
        // the row that holds the field now.
        'erp_enabled' => array('accounting', 'pgset-erp'),
        'erp_walkin_account_id' => array('accounting', 'pgset-erp-sales'),
        'local_sale_prices' => array('accounting', 'pgset-erp-sales'),
        'cash_rounding' => array('accounting', 'pgset-erp-sales'),
        'erp_stock_documents' => array('accounting', 'pgset-erp-sales'),
        'erp_auto_invoice_on' => array('accounting', 'pgset-erp-orders'),
        'erp_auto_invoice_min_total' => array('accounting', 'pgset-erp-orders'),
        'erp_auto_invoice_tax_number_only' => array('accounting', 'pgset-erp-orders'),
        'erp_auto_invoice_marketplace' => array('accounting', 'pgset-erp-orders'),
        'erp_books_start_date' => array('accounting', 'pgset-erp-orders'),
        'erp_invoice_mail_auto' => array('accounting', 'pgset-erp-orders'),
        'erp_invoice_mail_message' => array('accounting', 'pgset-erp-orders'),
        'erp_shipping_tax' => array('accounting', 'pgset-erp-orders'),
        'erp_auto_receipts' => array('accounting', 'pgset-auto-receipts'),
        'erp_credit_limit_mode' => array('accounting', 'pgset-erp-accounts'),
        'erp_credit_counter_mode' => array('accounting', 'pgset-erp-accounts'),
        'erp_storefront_account_prices' => array('accounting', 'pgset-erp-accounts'),
        'erp_open_account_payment' => array('accounting', 'pgset-erp-accounts'),
        'erp_fx_enabled' => array('accounting', 'pgset-erp-currency'),
        'erp_fx_row' => array('accounting', 'pgset-erp-currency'),
        'erp_fx_auto_diff' => array('accounting', 'pgset-erp-currency'),
        'erp_overdue_notify_days' => array('accounting', 'pgset-erp-notices'),
        'erp_overdue_notify_frequency' => array('accounting', 'pgset-erp-notices'),
        'erp_overdue_notify_hour' => array('accounting', 'pgset-erp-notices'),
        'erp_overdue_notify_panel' => array('accounting', 'pgset-erp-notices'),
        'erp_overdue_notify_email' => array('accounting', 'pgset-erp-notices'),
        'erp_overdue_notify_push' => array('accounting', 'pgset-erp-notices'),
        'erp_overdue_notify_customer' => array('accounting', 'pgset-erp-notices'),
        'erp_overdue_notify_recipients' => array('accounting', 'pgset-erp-notices'),
        'erp_notify_collections' => array('accounting', 'pgset-erp-notices'),
        'erp_notify_collection_min' => array('accounting', 'pgset-erp-notices'),
        'erp_notify_low_stock' => array('accounting', 'pgset-erp-notices'),
        'erp_notify_quote_expiry' => array('accounting', 'pgset-erp-notices'),
        'erp_notify_quote_expiry_days' => array('accounting', 'pgset-erp-notices'),
        'erp_quote_expiry_followup' => array('accounting', 'pgset-erp-notices'),
        // Workspace Settings cards moved into Team and working hours.
        'ws-departments'   => array('workspace_team', 'pgset-ws-departments'),
        'ws-people'        => array('workspace_team', 'pgset-ws-people'),
        'ws-defaults'      => array('workspace_team', 'pgset-ws-defaults'),
        'ws-calendar'      => array('workspace_team', 'pgset-ws-calendar'),
        // Workspace Settings cards moved into Assistants and agents.
        'ws-claude'        => array('workspace_assistants', 'pgset-ws-claude'),
        'ws-agents'        => array('workspace_assistants', 'pgset-ws-agents'),
        'ws-ai'            => array('workspace_assistants', 'pgset-ws-ai'),
        'ws-mcp'           => array('workspace_assistants', 'pgset-ws-mcp'),
        // Claude and Pinegrap AI became rows of the one list: their old cards'
        // ids are their drawers' now, and open them.
        'pgset-ws-claude'  => array('workspace_assistants', 'pgset-ws-claude'),
        'pgset-ws-ai'      => array('workspace_assistants', 'pgset-ws-ai'),
        // "Changes without asking" is the last stop of the permission windows.
        'pgset-ws-standing' => array('workspace_assistants', 'pgset-ws-permissions'),
        // Voice message transcripts moved from Channels into Assistants and agents.
        'ws-voice'         => array('workspace_assistants', 'pgset-ws-voice'),
        'pgset-ws-voice'   => array('workspace_assistants', 'pgset-ws-voice'),
        'ws-templates'     => array('workspace_channels', 'pgset-ws-templates'),
        'ws-mail'          => array('email', 'pgset-ws-mail'),
        'ws-bulk'          => array('security', 'pgset-deletion'),
        // SMTP Settings became the E-mail category's Sending tab; its
        // screen's card anchors (smtp_settings.php#mail_domain_card).
        // The Sending service card went into How e-mail leaves' ways sheet.
        'mail_transport_card' => array('email', 'pgset-mail-system'),
        'pgset-mail-transport' => array('email', 'pgset-mail-system'),
        'mail_domain_card' => array('email', 'pgset-mail-domain'),
        // The DKIM TXT Record card went into Sending domain's DKIM row.
        'pgset-mail-dkim'  => array('email', 'pgset-mail-domain'),
        // The GitHub repository links are managed on GitHub's page of
        // Connections; the card that held them keeps its place and leads there.
        'ws-github'        => array('workspace_channels', 'pgset-ws-github'),
        'pgset-ws-github'  => array('workspace_channels', 'pgset-ws-github'),
    );
}


/**
 * The screens the Integrations category links, each under its own gate.
 *
 * Application Access, the other side (what connects to the site), and every
 * System tools screen the registry of outside services names as a place
 * (pg_connections_registry()), in the order and under the gates of
 * pg_settings_tool_groups(): a screen the user may not open there is not
 * linked here. Workspace Settings follows for a member holding the
 * workspace settings right (ws_screen_gate()). The facts that need the
 * database are passed in, or read here when they are not, so the list can
 * be tested without one.
 *
 * @param array $user  the row validate_user() returned
 * @param array $facts optional: 'tools' (pg_settings_tool_groups($user)) and
 *                     'workspace_settings' (bool)
 * @return array of array(label, icon, url)
 */
function pg_settings_integration_links($user, $facts = null)
{
    $role = isset($user['role']) ? (int) $user['role'] : 3;

    // The settings dialog itself is a manager's door.
    if ($role > 2) {
        return array();
    }

    $facts = is_array($facts) ? $facts : array();

    if (!isset($facts['tools'])) {
        $facts['tools'] = pg_settings_tool_groups($user);
    }

    if (!isset($facts['workspace_settings'])) {
        $facts['workspace_settings'] = pg_settings_workspace_settings_allowed($user);
    }

    $screens = array('api_settings.php' => true);

    foreach (pg_connections_registry() as $row) {
        if (substr($row['place'], 0, 1) !== '#') {
            $screens[$row['place']] = true;
        }
    }

    $links = array();

    foreach ((array) $facts['tools'] as $group) {
        foreach ((isset($group['items']) ? $group['items'] : array()) as $item) {
            if (isset($screens[(string) strtok((string) $item['url'], '?')]) && !isset($item['confirm'])) {
                $links[] = array('label' => $item['label'], 'icon' => $item['icon'], 'url' => $item['url']);
            }
        }
    }

    if (!empty($facts['workspace_settings'])) {
        $links[] = array('label' => lang('Workspace Settings'), 'icon' => 'bi-people', 'url' => pg_settings_workspace_link());
    }

    return $links;
}


/**
 * Whether the Workspace settings would open for this user: the module on and
 * installed, a member of the team with the settings right (ws_screen_gate()).
 *
 * @param array $user the row validate_user() returned
 * @return bool
 */
function pg_settings_workspace_settings_allowed($user)
{
    if (!defined('WORKSPACE_ENABLED') || !WORKSPACE_ENABLED || !defined('PG_FUNCTIONS_DIR')) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');

    if (!ws_ready() || !ws_enabled()) {
        return false;
    }

    $rights = ws_rights($user);

    return !empty($rights['member']) && !empty($rights['settings']);
}


/**
 * Whether a person may open the Mailboxes category: the Workspace's tables
 * are installed and they hold its settings right as their account reads,
 * whatever the Workspace's switch says, so a box stays reachable from Site
 * Settings with the Workspace off.
 *
 * @param array $user
 * @return bool
 */
function pg_settings_mail_settings_allowed($user)
{
    if (!defined('PG_FUNCTIONS_DIR') || !is_file(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php')) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');

    if (!ws_ready() || !ws_mail_ready()) {
        return false;
    }

    $rights = ws_rights($user);

    return !empty($rights['member']) && !empty($rights['settings']);
}


/**
 * The neighbouring screens, grouped the way the Settings menu groups them.
 *
 * The groups are the point: what the operator is looking for is either a screen
 * that WATCHES the site, one that CONNECTS it to something, a job that CHANGES
 * something, or one that keeps the INFRASTRUCTURE. Every gate here is the gate
 * the menu already applied, so the hub and the menu show the same rows.
 *
 * @param array $user the row validate_user() returned
 * @return array group label => array of array(label, icon, url, target, confirm)
 */
function pg_settings_tool_groups($user)
{
    $role = isset($user['role']) ? (int) $user['role'] : 3;

    $ecommerce = (defined('ECOMMERCE') && ECOMMERCE === true);

    $groups = array();

    // Watching: the logs and who is signed in.
    $groups[] = array(
        'label' => lang('Monitoring'),
        'icon'  => 'bi-activity',
        'items' => array(
            array('label' => lang('Site Log'), 'icon' => 'bi-card-list', 'url' => 'view_log.php'),
            array('label' => lang('Audit trail'), 'icon' => 'bi-clipboard-check', 'url' => 'view_audit_log.php'),
            array('label' => lang('Sessions'), 'icon' => 'bi-laptop',    'url' => 'view_sessions.php'),
        ),
    );

    // Connections: apps and marketplaces. Mail sending is the E-mail
    // sending category of the dialog.
    $connections = array(
        array('label' => lang('Application Access'), 'icon' => 'bi-key',         'url' => 'api_settings.php'),
        array('label' => lang('Connections'),        'icon' => 'bi-cloud-check', 'url' => 'connections.php'),
    );

    if ($ecommerce) {
        $connections[] = array('label' => lang('Marketplaces'), 'icon' => 'bi-buildings', 'url' => 'marketplace_settings.php');
    }

    $groups[] = array('label' => lang('Connections'), 'icon' => 'bi-plug', 'items' => $connections);

    // Commerce lists. USER_MANAGE_ECOMMERCE is the panel's ecommerce rule
    // (role < 3, or a role-3 user carrying the flag); the menu has always
    // applied it together with the feature switch.
    if (defined('USER_MANAGE_ECOMMERCE') && USER_MANAGE_ECOMMERCE && $ecommerce) {
        // Named apart from the Ecommerce category: the menu lists both as
        // entries of one panel.
        $groups[] = array(
            'label' => lang('Store Lists'),
            'icon'  => 'bi-bag',
            'items' => array(
                array('label' => lang('All Referral Sources'), 'icon' => 'bi-signpost-2',        'url' => 'view_referral_sources.php'),
                array('label' => lang('All Currencies'),       'icon' => 'bi-coin',              'url' => 'view_currencies.php'),
            ),
        );
    }

    // Jobs. The ones that change or remove something sit here together, and
    // they wear the same colour as every other row: severity is carried by the
    // icon and by the confirmation, not by a tint.
    // On a hosted site the hosting platform updates and repairs the software,
    // and both screens refuse (pg_hosted()).
    $tools = array();

    if (!pg_hosted()) {
        $tools[] = array('label' => lang('Check for Updates'), 'icon' => 'bi-arrow-repeat', 'url' => 'software_update.php');
    }

    // Writing the release package over the software is an administrator's
    // job, like the screen's own door.
    if (($role === 0) && !pg_hosted()) {
        $tools[] = array('label' => lang('Repair Software'), 'icon' => 'bi-bandaid', 'url' => 'software_repair.php');
    }

    // The System Info page opens for an Administrator, or for everybody
    // while its switch is on (pg_system_info_open()).
    if (($role === 0) || pg_system_info_public()) {
        $tools[] = array('label' => lang('System Informations'), 'icon' => 'bi-info-circle', 'url' => 'si.php', 'target' => '_blank');
    }

    // Only while monitoring is on: with it off the screen is empty, and a
    // control that leads nowhere is worse than no control.
    if (defined('PERF_MONITOR_ENABLED') && (((int) PERF_MONITOR_ENABLED) === 1)) {
        $tools[] = array('label' => lang('Performance Log'), 'icon' => 'bi-stopwatch', 'url' => 'view_performance_log.php');
    }

    // Clean Up opens its list in place, in the Tools row of the
    // Maintenance scan.
    $tools[] = array('label' => lang('Clean Up'), 'icon' => 'bi-eraser', 'url' => pg_settings_link('maintenance_scan', 'pgset-tools'));

    $tools[] = array('label' => lang('Database Engine'), 'icon' => 'bi-database-gear', 'url' => 'database_engine.php');

    $tools[] = array(
        'label'   => lang('Purge Cache'),
        'icon'    => 'bi-trash3',
        'url'     => 'purge_cache.php?token=' . urlencode((string) (isset($_SESSION['software']['token']) ? $_SESSION['software']['token'] : '')),
        'confirm' => lang('All server-side caches will be cleared.'),
    );

    $tools[] = array('label' => lang('Mail queue'), 'icon' => 'bi-envelope-arrow-up', 'url' => 'mail_queue.php');

    // Every part of the panel's look, live: for the Designer role and above,
    // as the screen's own door (design_examples.php).
    if ($role <= 1) {
        $tools[] = array('label' => lang('Design examples'), 'icon' => 'bi-palette', 'url' => 'design_examples.php');
    }

    // Reinstall needs the installer to still be on disk; once it is deleted
    // (which the panel recommends) the link would 404.
    if (is_dir(PG_FUNCTIONS_DIR . '/install')) {
        $tools[] = array('label' => lang('Reinstall or Upgrade'), 'icon' => 'bi-box-arrow-in-down', 'url' => 'install');
    }

    $groups[] = array('label' => lang('Jobs'), 'icon' => 'bi-tools', 'items' => $tools);

    // Infrastructure: backups (the Designer's and the Administrator's,
    // pg_backup_role_allowed()),
    // and Cloudflare while it is connected (Connections › Cloudflare). With
    // neither, the group is not drawn.
    $infrastructure = array();

    if (pg_backup_role_allowed($role)) {
        $infrastructure[] = array('label' => lang('Backup Manager'), 'icon' => 'bi-archive', 'url' => 'backups.php');
    }

    if (($role < 1) && function_exists('pg_cloudflare_connected') && pg_cloudflare_connected()) {
        $infrastructure[] = array('label' => lang('Cloudflare Tools'), 'icon' => 'bi-cloud', 'url' => 'cloudflare.php');
    }

    if ($infrastructure) {
        $groups[] = array('label' => lang('Infrastructure'), 'icon' => 'bi-hdd-stack', 'items' => $infrastructure);
    }

    return $groups;
}


/**
 * Search words of each system tool, by its script, in Turkish and English.
 * A tool missing here is still found by its own label. The command palette
 * and the Site Settings search both read them; each adds the names of the
 * outside services a tool holds in its own way.
 *
 * @return array script => list of words
 */
function pg_settings_tool_keys()
{
    return array(
        'system_tools.php'          => array('sistem araclari', 'sistem araçları', 'araclar', 'araçlar', 'system tools', 'tools', 'sis'),
        'view_log.php'              => array('log', 'kayit', 'site log', 'journal', 'akt'),
        'view_audit_log.php'        => array('denetim', 'denetim izi', 'audit', 'audit trail', 'kim degistirdi', 'den'),
        'view_sessions.php'         => array('oturum', 'oturumlar', 'session', 'sessions', 'giris yapan', 'otu'),
        'api_settings.php'          => array('uygulama erisimi', 'uygulama erişimi', 'api anahtar', 'application access', 'api key', 'token', 'uyg'),
        'connections.php'           => array('baglanti', 'connections', 'bagli hesap', 'connected account', 'entegrasyon', 'integration', 'dis hizmet', 'service', 'google', 'microsoft', 'oauth', 'bagla', 'connect'),
        'marketplace_settings.php'  => array('pazaryeri', 'pazar yeri', 'marketplace', 'trendyol', 'hepsiburada', 'n11', 'ebay', 'etsy', 'amazon', 'tiktok', 'tiktok shop', 'paz'),
        'view_referral_sources.php' => array('yonlendiren', 'yönlendiren', 'referans kaynak', 'referral', 'referral source', 'yon'),
        'view_currencies.php'       => array('para', 'doviz', 'döviz', 'currency', 'cur'),
        'software_update.php'       => array('guncelle', 'güncelle', 'guncelleme', 'güncelleme', 'update', 'updates', 'gun'),
        'software_repair.php'       => array('onar', 'onarim', 'onarım', 'repair', 'yazilim onar', 'ona'),
        'si.php'                    => array('sistem bilgi', 'system info', 'php info', 'phpinfo', 'sunucu bilgi', 'server info'),
        'view_performance_log.php'  => array('performans', 'performance', 'yavas', 'slow', 'per'),
        'settings_maintenance_scan.php' => array('temizle', 'temizlik', 'clean', 'clean up', 'eski dosya', 'tem'),
        'database_engine.php'       => array('veritabani', 'veritabanı', 'database', 'innodb', 'myisam', 'tablo onar', 'motor', 'vt'),
        'purge_cache.php'           => array('onbellek', 'önbellek', 'cache', 'purge', 'purge cache', 'temizle cache', 'onb'),
        'design_examples.php'       => array('tasarim ornekleri', 'tasarım örnekleri', 'design examples', 'gorunum', 'görünüm', 'look', 'recipe', 'tas'),
        'mail_queue.php'            => array('posta kuyrugu', 'posta kuyruğu', 'mail kuyruk', 'mail queue', 'queue', 'giden posta', 'kuy'),
        'install'                   => array('yeniden kur', 'kurulum', 'reinstall', 'upgrade', 'install', 'kur'),
        'backups.php'               => array('yedek', 'yedekler', 'backup', 'backups', 'bak', 'yed'),
        'cloudflare.php'            => array('cloudflare', 'cdn', 'clo'),
    );
}


/**
 * How many links the tool groups hold, over all groups.
 *
 * @param array $groups pg_settings_tool_groups()
 * @return int
 */
function pg_settings_tool_count($groups)
{
    $count = 0;

    foreach ((array) $groups as $group) {
        $count += isset($group['items']) ? count($group['items']) : 0;
    }

    return $count;
}


/**
 * The System tools screen's body: one card per group, its links under it.
 *
 * Each link keeps what the group gave it: its target, and its question
 * (data-confirm-content, which the panel's confirm handler asks before the
 * link is followed). A group with no link is not drawn.
 *
 * @param array  $groups   pg_settings_tool_groups()
 * @param string $base_url the software directory, ending in a slash
 * @return string
 */
function pg_settings_tool_cards($groups, $base_url)
{
    $output = '';

    foreach ((array) $groups as $group) {

        if (empty($group['items'])) {
            continue;
        }

        $links = '';

        foreach ($group['items'] as $item) {

            $target  = isset($item['target']) ? ' target="' . h($item['target']) . '" rel="noopener"' : '';
            $confirm = isset($item['confirm']) ? ' data-confirm-content="' . h($item['confirm']) . '"' : '';
            $away    = isset($item['target']) ? '<i class="bi bi-box-arrow-up-right ms-auto fg-secondary" aria-hidden="true"></i>' : '';

            $links .= '
                        <a class="list-group-item list-group-item-action d-flex align-items-center gap-5" href="' . h($base_url . $item['url']) . '"' . $target . $confirm . '>
                            <i class="bi ' . h($item['icon']) . '" aria-hidden="true"></i>
                            <span>' . h($item['label']) . '</span>' . $away . '
                        </a>';
        }

        $output .= '
            <div class="col-12 md:col-6 xl:col-4">
                <div class="card h-100">
                    <div class="card-header d-flex align-items-center gap-5">
                        <i class="bi ' . h($group['icon']) . '" aria-hidden="true"></i>
                        <h2 class="h6 mb-0">' . h($group['label']) . '</h2>
                    </div>
                    <div class="list-group list-group-flush">' . $links . '
                    </div>
                </div>
            </div>';
    }

    return ($output === '') ? '' : '
        <div class="row g-8 my-12">' . $output . '
        </div>';
}


/**
 * The "System tools" row at the end of the dialog's list, or an empty string
 * when the user has no tool. It leaves the dialog, like the rows it replaced.
 *
 * @param array $groups pg_settings_tool_groups()
 * @return string
 */
function pg_settings_tools_link($groups)
{
    if (pg_settings_tool_count($groups) === 0) {
        return '';
    }

    return
        '<a class="pg-sm-link pg-sm-away" href="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/system_tools.php') . '">'
        . '<i class="bi bi-tools" aria-hidden="true"></i>'
        . '<span>' . h(lang('System tools')) . '</span>'
        . '<i class="bi bi-chevron-right pg-sm-out" aria-hidden="true"></i></a>';
}


/**
 * "Last modified 5 hours ago by admin", or an empty string. The relative
 * time sits mid-sentence, so "a moment ago" keeps a small letter.
 *
 * Shown by the hub and by the category screens, from one place: the hub is
 * often opened to find out what somebody else changed, and the answer must not
 * differ between the screens that give it.
 *
 * @param array $row the config row
 * @return string
 */
function pg_settings_last_modified($row)
{
    $timestamp = isset($row['last_modified_timestamp']) ? (int) $row['last_modified_timestamp'] : 0;

    if ($timestamp <= 0) {
        return '';
    }

    $output = lang('Last modified') . ' ' . get_relative_time(array('timestamp' => $timestamp, 'mid_sentence' => true)) . ' ';

    $user_id = isset($row['last_modified_user_id']) ? (int) $row['last_modified_user_id'] : 0;

    if ($user_id > 0) {

        $username = db_value("SELECT user_username FROM user WHERE user_id = '" . $user_id . "'");

        if ($username != '') {
            $output .= lang(array('string' => 'by {var:1}', 'vars' => array(h($username))));
        }
    }

    return $output;
}


/**
 * The config row, read once per request.
 *
 * Every settings surface reads the same row -- the modal's panes, the tiles,
 * the save -- and the row is one line of one table. Memoized so opening a pane
 * and saving it in the same request do not each go and ask.
 *
 * @param bool $again re-read after a write
 * @return array
 */
function pg_settings_config_row($again = false)
{
    static $row = null;

    if ($row === null || $again) {

        $result = mysqli_query(db::$con, "SELECT * FROM config");

        if (!$result) {
            output_error('Query failed.');
        }

        $row = mysqli_fetch_assoc($result);
    }

    return $row;
}
