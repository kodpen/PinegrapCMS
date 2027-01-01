<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Front-end translation: the request context and the door to the subsystem.
 *
 * A page of a visual design is served in another language under a virtual
 * language directory (/en/about). router.php recognises the prefix and
 * defines FRONTEND_LANGUAGE before anything else is loaded; everything that
 * draws the page asks pg_tr_active() and, when it says yes, reads its texts
 * through the hooks below. The texts themselves, their extraction, the
 * drawing and the engines live in includes/translate/, which is loaded only
 * on a request that needs it: a page in the source language never pays for
 * the subsystem.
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
 * Whether the translation schema is in place. The config columns and the
 * tables arrive in one step, so the column init.php read is the whole answer.
 */
function pg_tr_ready()
{
    return defined('TRANSLATION_READY') && TRANSLATION_READY;
}

/**
 * The subsystem's files. Idempotent; call before using anything that is not
 * in this module.
 */
function pg_tr_load()
{
    static $loaded = false;

    if ($loaded) {
        return;
    }

    $loaded = true;

    require_once(PG_FUNCTIONS_DIR . '/includes/translate/store.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/translate/reach.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/translate/extract.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/translate/render.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/translate/engines.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/translate/jobs.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/translate/seo.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/translate/search.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/translate/content.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/translate/calendar_events.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/translate/photo_gallery.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/translate/screen.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/translate/hand_save.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/translate/activity.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/translate/glossary.php');
}

/**
 * The language the current front-end request is served in, or '' when it is
 * the source language (or not a front-end request at all).
 */
function pg_tr_language()
{
    $held = pg_tr_held_language();

    if ($held !== '') {
        return $held;
    }

    return defined('FRONTEND_LANGUAGE') ? (string) FRONTEND_LANGUAGE : '';
}

/**
 * True while a page is drawn in a target language: the router found a prefix,
 * the schema is in place and the language is one of the enabled ones.
 */
function pg_tr_active()
{
    static $active = null;

    // A part of the request written for the site's own people (the
    // administrator's copy of a form e-mail) is drawn in the source language.
    if (pg_tr_suspend()) {
        return false;
    }

    // A language held for one part of the request (pg_tr_in_language())
    // was checked to be served when it was taken. The source language held
    // for an e-mail (pg_site_lang()) is no translation: its pages have no
    // directory, and /<source>/page would be a page that is not there.
    if (pg_tr_held_language() !== '') {
        return (pg_tr_held_language() !== pg_tr_source_language());
    }

    if ($active !== null) {
        return $active;
    }

    $active = false;

    if (!defined('FRONTEND_LANGUAGE') || !pg_tr_ready()) {
        return $active;
    }

    $row = pg_tr_language_row(FRONTEND_LANGUAGE);

    $active = (is_array($row) && ((int) $row['enabled'] === 1) && (FRONTEND_LANGUAGE !== pg_tr_source_language()));

    return $active;
}

/**
 * Holds the request in the source language while it draws something for the
 * site's own people - the administrator's e-mail of a form posted from a page
 * in another language - and lets it go again.
 *
 * @param bool|null $on true to hold, false to let go, null to ask
 * @return bool whether the request is held
 */
function pg_tr_suspend($on = null)
{
    static $depth = 0;

    if ($on === true) {
        $depth++;
    } elseif (($on === false) && ($depth > 0)) {
        $depth--;
    }

    return ($depth > 0);
}

/**
 * The language held for one part of the request (pg_tr_hold_language()),
 * '' when none is. A constant cannot be taken back, so a request with no
 * page language (a payment service's message) that must draw something in
 * the visitor's language holds it here instead of defining
 * FRONTEND_LANGUAGE; pg_tr_language(), pg_tr_active() and lang() read it
 * first.
 *
 * @param string|null $set the language to hold ('' lets go); null to ask
 * @return string
 */
function pg_tr_held_language($set = null)
{
    static $held = '';

    if ($set !== null) {
        $held = (string) $set;
    }

    return $held;
}

/**
 * Runs $build with $code held as the request's language and gives the
 * request back the language it had, even when $build throws. No check:
 * pg_tr_in_language() is the caller for a language read from stored data.
 * An empty $code runs $build as the request is.
 *
 * @param string   $code
 * @param callable $build
 * @return mixed what $build returns
 */
function pg_tr_hold_language($code, callable $build)
{
    $code = (string) $code;

    if ($code === '') {
        return $build();
    }

    $before = pg_tr_held_language();
    pg_tr_held_language($code);

    try {
        return $build();
    } finally {
        pg_tr_held_language($before);
    }
}

/**
 * Runs $build in the site language $code when the site still serves it
 * (pg_tr_request_language(), the rule a form posted with pg_lang goes
 * through), else in the request's own language, and gives the request its
 * language back after.
 *
 * @param string   $code
 * @param callable $build
 * @return mixed what $build returns
 */
function pg_tr_in_language($code, callable $build)
{
    return pg_tr_hold_language(pg_tr_request_language((string) $code), $build);
}

/**
 * The language a request may be served in when it names $code (pg_lang):
 * an enabled language that is not the source language, else ''. Pure.
 *
 * @param string     $code
 * @param array|null $row    the language's site_languages row, null for none
 * @param string     $source pg_tr_source_language()
 * @return string
 */
function pg_tr_served_code($code, $row, $source)
{
    $code = trim((string) $code);

    if (($code === '') || !preg_match('/^[a-z]{2,3}(-[A-Za-z]{2,4})?$/', $code)) {
        return '';
    }

    if (!is_array($row) || ((int) ($row['enabled'] ?? 0) !== 1) || ($code === (string) $source)) {
        return '';
    }

    return $code;
}

/**
 * pg_tr_served_code() against the site's languages now: the code, or ''
 * when the site does not serve it in another language (or has no
 * translation schema).
 *
 * @param string $code
 * @return string
 */
function pg_tr_request_language($code)
{
    if (!pg_tr_ready() || (trim((string) $code) === '')) {
        return '';
    }

    $code = trim((string) $code);

    return pg_tr_served_code($code, pg_tr_language_row($code), pg_tr_source_language());
}

/**
 * The languages the site serves besides its own: the enabled ones that are
 * not the source language. array() without the translation schema.
 *
 * @return string[]
 */
function pg_tr_served_languages()
{
    if (!pg_tr_ready()) {
        return array();
    }

    $source = pg_tr_source_language();
    $codes = array();

    foreach (pg_tr_languages() as $code => $row) {
        if (pg_tr_served_code((string) $code, $row, $source) !== '') {
            $codes[] = (string) $code;
        }
    }

    return $codes;
}

/**
 * A visitor's e-mail (an order receipt, a form's copy to the person who sent
 * it) drawn while the request is in another language: the texts from the
 * database translated like the page's, the links into the language's
 * directory. A piece of a page a script asks for later (a widget's part drawn
 * for the picked variant) goes the same way. Unchanged in the source language.
 *
 * @param string $html
 * @return string
 */
function pg_tr_email($html)
{
    if (!pg_tr_active() || !is_string($html) || ($html === '')) {
        return $html;
    }

    pg_tr_load();

    return pg_tr_rewrite_links(pg_tr_render_db_texts($html), pg_tr_prefix(pg_tr_language()));
}

/**
 * The language the pages are written in: the setting, or the panel language
 * when the setting is empty.
 */
function pg_tr_source_language()
{
    if (defined('TRANSLATION_SOURCE_LANGUAGE') && (TRANSLATION_SOURCE_LANGUAGE !== '')) {
        return (string) TRANSLATION_SOURCE_LANGUAGE;
    }

    return 'en';
}

/**
 * The source language a stored setting stands for: the setting, or the panel
 * language when the setting is empty, or English when the panel language is
 * empty or 'undefined'. init.php resolves TRANSLATION_SOURCE_LANGUAGE from
 * the config row the same way; this is for code that has just read or is
 * about to write the columns.
 *
 * @param string $stored         config.translation_source_language
 * @param string $panel_language config.software_language
 * @return string
 */
function pg_tr_effective_source_language($stored, $panel_language)
{
    $stored = (string) $stored;

    if ($stored !== '') {
        return $stored;
    }

    $panel_language = (string) $panel_language;

    return (($panel_language !== '') && ($panel_language !== 'undefined')) ? $panel_language : 'en';
}

/**
 * The site_languages rows, enabled ones by default, in display order.
 *
 * Between the new files and the finished upgrade steps the table may not be
 * there yet, and pg_tr_ready() does not say so: init.php gives the config keys
 * an older row lacks null. The site has no languages then. Any other failed
 * read, and every one after the steps have run, ends the request.
 *
 * @param bool $enabled_only
 * @return array code => row
 */
function pg_tr_languages($enabled_only = true, $recheck = false)
{
    static $all = null;

    if (!pg_tr_ready()) {
        return array();
    }

    if (($all === null) || $recheck) {
        $all = array();
        $sql = "SELECT * FROM site_languages ORDER BY sort_order, code";

        if (function_exists('pg_schema_upgrade_pending') && pg_schema_upgrade_pending()) {
            $rows = array();
            $result = db_q($sql);

            if ($result) {
                while ($row = mysqli_fetch_assoc($result)) {
                    $rows[] = $row;
                }
            } elseif (mysqli_errno(db::$con) === 1146) {
                // No such table. A connection keeps its last error until the
                // next statement, and output_error() reads one as a failed
                // database: a missing page would lose the site's error page.
                db_q("DO 0");
            } else {
                pg_db_failed();
            }
        } else {
            $rows = db_items($sql);
        }

        if (is_array($rows)) {
            foreach ($rows as $row) {
                $all[$row['code']] = $row;
            }
        }
    }

    if (!$enabled_only) {
        return $all;
    }

    $enabled = array();

    foreach ($all as $code => $row) {
        if ((int) $row['enabled'] === 1) {
            $enabled[$code] = $row;
        }
    }

    return $enabled;
}

/**
 * One language's row, or null.
 */
function pg_tr_language_row($code)
{
    $languages = pg_tr_languages(false);

    return isset($languages[$code]) ? $languages[$code] : null;
}

/**
 * The address prefix of a language: its own prefix, or its code, lower-cased
 * as the router matches it (pt-BR is served under /pt-br/).
 */
function pg_tr_prefix($code)
{
    $row = pg_tr_language_row($code);

    if (is_array($row) && ($row['prefix'] !== '')) {
        return strtolower((string) $row['prefix']);
    }

    return strtolower((string) $code);
}

/**
 * prefix => code of the enabled languages, as the router reads them from
 * config.translation_prefixes ("en=en,de=de").
 *
 * @return array
 */
function pg_tr_prefix_map()
{
    if (!defined('TRANSLATION_PREFIXES')) {
        return array();
    }

    return pg_lang_prefix_pairs(TRANSLATION_PREFIXES);
}

/**
 * The names a page, a file or a short link may not take: the prefix and the
 * code of every language the site knows, enabled or not. A page called "en"
 * would be shadowed by the language directory, so the name is refused before
 * that can happen.
 *
 * @return array lower-case names
 */
function pg_tr_reserved_names()
{
    $names = array();

    foreach (pg_tr_prefix_map() as $prefix => $code) {
        $names[mb_strtolower($prefix)] = true;
        $names[mb_strtolower($code)] = true;
    }

    foreach (pg_tr_languages(false) as $code => $row) {
        $names[mb_strtolower($code)] = true;

        if ($row['prefix'] !== '') {
            $names[mb_strtolower($row['prefix'])] = true;
        }
    }

    return array_keys($names);
}

/**
 * Whether a name collides with a language directory. Only the whole first
 * segment counts: "en" is reserved, "en.png" and "english" are not.
 */
function pg_tr_is_reserved_name($name)
{
    $name = mb_strtolower(trim((string) $name), 'UTF-8');

    if ($name === '') {
        return false;
    }

    $first = $name;
    $slash = mb_strpos($name, '/');

    if ($slash !== false) {
        $first = mb_substr($name, 0, $slash);
    }

    return in_array($first, pg_tr_reserved_names(), true);
}

/**
 * An AJAX request from a translated page says which language the page was in
 * (pg_lang, in the query string or the JSON body). Only an enabled language
 * is accepted; anything else leaves the request in the source language.
 *
 * @param array|null $body the decoded JSON body, when the caller has one
 */
function pg_tr_define_from_request($body = null)
{
    if (defined('FRONTEND_LANGUAGE') || !pg_tr_ready()) {
        return;
    }

    $code = '';

    if (isset($_GET['pg_lang']) && is_string($_GET['pg_lang'])) {
        $code = $_GET['pg_lang'];
    } elseif (is_array($body) && isset($body['pg_lang']) && is_string($body['pg_lang'])) {
        $code = $body['pg_lang'];
    } elseif (isset($_POST['pg_lang']) && is_string($_POST['pg_lang'])) {
        $code = $_POST['pg_lang'];
    }

    $code = pg_tr_request_language($code);

    if ($code === '') {
        return;
    }

    define('FRONTEND_LANGUAGE', $code);
    define('LANGUAGE_PREFIX', pg_tr_prefix($code));
    define('LANGUAGE_PATH', PATH . LANGUAGE_PREFIX . '/');

    // A script that answers a form with a redirect (to a confirmation page,
    // the next checkout step) sends the visitor to the page in this language.
    // Through the shared list: header_register_callback() keeps only one
    // callback, and the page cache's marker cookie needs the slot too.
    if (function_exists('pg_header_callback_add')) {
        pg_header_callback_add('pg_tr_redirect_hook');
    } elseif (!headers_sent() && function_exists('header_register_callback')) {
        header_register_callback('pg_tr_redirect_hook');
    }
}

/**
 * The header callback pg_tr_define_from_request() registers.
 */
function pg_tr_redirect_hook()
{
    pg_tr_load();
    pg_tr_redirect_rewrite();
}

/**
 * The address of a software script (logout.php, index.php,
 * registration_entrance.php) that a page drawn in another language sends
 * its visitor to, with that language as pg_lang. A link or a redirect to a
 * script is not rewritten with the page's links (pg_tr_rewrite_links()
 * leaves the software directory alone), so without it the script answered
 * in the source language and sent the visitor on to a page in it: the
 * sign-in redirect of a private page and the account menu's Log Out left
 * /en/ for the Turkish pages (#9052). With it, init.php gives the script the
 * language and its own redirect to a page gets the language's directory
 * (pg_tr_redirect_hook()). In the source language the address is left as
 * it is.
 *
 * Pure when $language is given.
 *
 * @param string      $url      the address, unescaped
 * @param string|null $language the page's language code, '' for the source
 *                              language; null for the page being drawn
 * @return string
 */
function pg_tr_script_url($url, $language = null)
{
    if ($language === null) {
        $language = pg_tr_active() ? pg_tr_language() : '';
    }

    $url = (string) $url;
    $language = (string) $language;

    if ($language === '') {
        return $url;
    }

    $fragment = '';
    $hash = strpos($url, '#');

    if ($hash !== false) {
        $fragment = (string) substr($url, $hash);
        $url = (string) substr($url, 0, $hash);
    }

    return $url . ((strpos($url, '?') === false) ? '?' : '&') . 'pg_lang=' . rawurlencode($language) . $fragment;
}

/**
 * The software scripts a visitor is sent on to while signing in, signing up,
 * confirming something or reading a mailed link. A redirect to one of them
 * from a script that answers in another language keeps that language
 * (pg_tr_redirect_script_url()). A panel screen is not on the list: the panel
 * speaks the software language.
 *
 * @return array file names
 */
function pg_tr_visitor_scripts()
{
    return array(
        'index.php', 'registration_entrance.php', 'registration_confirmation.php', 'membership_entrance.php', 'membership_confirmation.php',
        'forgot_password.php', 'set_password.php', 'change_password.php', 'mfa.php', 'device_limit.php', 'logout.php',
        'my_account.php', 'my_account_profile.php', 'account_security.php', 'email_preferences.php', 'update_address_book.php',
        'confirm_account_address.php', 'confirm_email_address.php', 'confirm_membership.php', 'confirm_sign_up.php', 'confirm_subscription.php', 'privacy_request.php', 'booking_manage.php', 'tickets.php',
        'open_paid_form.php',
        'track_shipment.php', 'withdraw.php', 'payment_return.php', 'legal_document.php', 'support_request.php', 'volunteer.php', 'certificate.php', 'queue.php', 'book_with.php', 'proof.php',
        'remove_item_from_cart.php', 'remove_gift_card_from_order.php', 'remove_recipient.php',
        'order_history_reorder.php', 'order_history_retrieve_order.php', 'order_history_delete_order.php', 'order_invoice_print.php',
    );
}

/**
 * The scripts that answer a visitor: the pages themselves (router.php), the
 * ones a visitor is sent on to (pg_tr_visitor_scripts()) and the ones the
 * forms and scripts of a page post to. What they write and read is in the
 * page's language (pg_visitor_request()). api.php is not here: the panel
 * calls it too, and its table of actions says which are the visitors'.
 *
 * @return array file names
 */
function pg_tr_request_scripts()
{
    return array_merge(pg_tr_visitor_scripts(), array(
        'router.php', 'add_comment.php', 'add_or_remove_watcher.php', 'add_to_cart.php', 'affiliate_sign_up_form.php',
        'affiliate_sign_up_confirmation.php', 'billing_information.php', 'booking_slots.php', 'cart_action.php', 'catalog_detail.php',
        'convert_reward_points.php', 'course_action.php', 'custom_form.php', 'data_rows.php', 'email_a_friend.php', 'express_order.php',
        'order_form.php', 'order_history_view_order.php', 'order_preview.php', 'order_return.php', 'reorder.php', 'reserve_calendar_event.php',
        'retrieve_order.php', 'shipping_address_and_arrival.php', 'shipping_method.php', 'shopping_cart.php', 'stock_notify.php',
        'submit_order.php', 'subscription_action.php', 'volunteer_certificate.php', 'wishlist.php',
    ));
}

/**
 * The name of the software script an address of this site points to
 * ("tickets.php"), '' for a page, a file or another site.
 *
 * @param string $url unescaped, absolute or root-relative
 * @return string
 */
function pg_tr_script_name($url)
{
    $url = trim((string) $url);
    $host = '';

    if (preg_match('~^(?:https?:)?//([^/?#]*)(.*)$~is', $url, $match)) {
        $host = strtolower(preg_replace('~:\d+$~', '', $match[1]));
        $url = $match[2];

        $own = array();

        foreach (array('HOSTNAME', 'HOSTNAME_SETTING') as $constant) {
            if (defined($constant)) {
                $own[] = strtolower(preg_replace('~:\d+$~', '', trim((string) constant($constant))));
            }
        }

        if (($host === '') || !in_array($host, $own, true)) {
            return '';
        }
    }

    return preg_match('~^' . preg_quote(PATH . SOFTWARE_DIRECTORY, '~') . '/([a-z0-9_]+\.php)(?:[?#]|$)~i', $url, $match)
        ? strtolower($match[1])
        : '';
}

/**
 * The target of a redirect with the language added when it is a visitor's
 * script (pg_tr_visitor_scripts()) that does not carry one yet.
 *
 * @param string $url      the Location value
 * @param string $language '' leaves it as it is
 * @return string
 */
function pg_tr_redirect_script_url($url, $language)
{
    if (((string) $language === '') || preg_match('~[?&]pg_lang=~', (string) $url)
        || !in_array(pg_tr_script_name($url), pg_tr_visitor_scripts(), true)) {
        return (string) $url;
    }

    return pg_tr_script_url($url, $language);
}

/**
 * The HTML of a screen a software script draws for a visitor without a page
 * of the site (pg_secure_card(), pg_secure_cards(), the second sign-in step),
 * kept in the language it was opened in. Such a screen never passes
 * pg_tr_finalize(), so its form posted without pg_lang and its links to other
 * scripts dropped it: the next answer came in the source language.
 *
 * Every form that posts gets pg_lang as a hidden field unless it has one, and
 * every link to a software script gets it in its address. Pure when
 * $language is given.
 *
 * @param string      $html
 * @param string|null $language '' for the source language; null for the
 *                              language of the request
 * @return string
 */
function pg_tr_script_screen($html, $language = null)
{
    $html = (string) $html;

    if ($language === null) {
        $language = pg_tr_active() ? pg_tr_language() : '';
    }

    if ((string) $language === '') {
        return $html;
    }

    $hidden = '<input type="hidden" name="pg_lang" value="' . h($language) . '">';

    $done = preg_replace_callback('~(<form\b[^>]*>)(.*?)(?=</form>)~is', function ($match) use ($hidden) {
        if (!preg_match('~\smethod\s*=\s*["\']?post~i', $match[1]) || (stripos($match[2], 'name="pg_lang"') !== false)) {
            return $match[0];
        }

        return $match[1] . $hidden . $match[2];
    }, $html);

    return pg_tr_script_links(is_string($done) ? $done : $html, $language);
}

/**
 * The links of a piece of HTML that open a software script, with the
 * language in their address. On a page of the site only a visitor's scripts
 * are meant (pg_tr_visitor_scripts()): a design's "Track your order" and an
 * order's legal documents opened in the source language.
 *
 * @param string     $html
 * @param string     $language
 * @param array|null $scripts file names to take, null for every script
 * @return string
 */
function pg_tr_script_links($html, $language, $scripts = null)
{
    $done = preg_replace_callback('~(<a\b[^>]*?\shref=")([^"]*)(")~i', function ($match) use ($language, $scripts) {
        // A look at the raw text first: a page holds hundreds of links and
        // few to a script.
        if (stripos($match[2], '.php') === false) {
            return $match[0];
        }

        $url = html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $script = pg_tr_script_name($url);

        if (($script === '') || (is_array($scripts) && !in_array($script, $scripts, true)) || preg_match('~[?&]pg_lang=~', $url)) {
            return $match[0];
        }

        return $match[1] . h(pg_tr_script_url($url, $language)) . $match[3];
    }, $html);

    return is_string($done) ? $done : $html;
}

/**
 * sitemap.xml with the other languages' addresses and their alternates
 * (get_sitemap_info.php).
 */
function pg_tr_sitemap($content)
{
    if (!pg_tr_ready() || !pg_tr_languages()) {
        return $content;
    }

    pg_tr_load();

    return pg_tr_sitemap_render($content);
}

/**
 * After a page is saved in the Visual Page Editor: for every language set to
 * translate on save whose engine works without the Translations screen
 * (Pinegrap AI, Claude, Google), the page's pending texts become a job. The
 * job is only opened here - Claude is told, the server engines are worked by
 * the scheduled job - so saving takes no longer than it did.
 *
 * @param int $page_id
 * @param int $user_id
 */
function pg_tr_auto_update_page($page_id, $user_id = 0)
{
    if (!pg_tr_ready() || ((int) $page_id <= 0)) {
        return;
    }

    $auto = pg_tr_auto_languages();

    if (!$auto) {
        return;
    }

    pg_tr_load();
    pg_tr_auto_update($auto, 'page:' . (int) $page_id, $user_id);
}

/**
 * The owner types whose save opens a job of its own
 * (pg_tr_owner_auto_saved()); a type is also the name of its scope.
 *
 * @return string[]
 */
function pg_tr_saved_owner_types()
{
    return array('product', 'product_group', 'offer', 'form', 'booking_service', 'shipping_method', 'contact_group', 'campaign_profile', 'calendar_event', 'gallery_album', 'gallery_photo', 'menu');
}

/**
 * After a product, product group, offer, form, bookable service, shipping
 * method, mailing list, automatic e-mail, calendar event, photo gallery
 * album (a folder) or photo (a file), or an item of a menu was saved in the panel, the Workspace or through the API: each
 * language set to translate on save whose engine is ready gets a job for that
 * item's pending texts (the
 * whole menu's for one of its items), opened the way a page save opens one
 * (pg_tr_auto_update(): only that item is read again, no engine is called
 * here, an open job of the same scope is not opened twice). A disabled product or offer, a closed service, a contact group
 * that is no mailing list, an event that is over, a
 * folder or file no gallery shows or a menu no page shows has
 * nothing to translate.
 * The pictures in a product's or group's rich texts wait to be drawn in the
 * other languages from then on (pg_picture_tr_item_saved()), whether a
 * language translates on save or not.
 *
 * Callers come here only from a save by a signed-in user who may edit the
 * record, or by the external API's key: never from what a visitor does (a
 * booking, a reservation, a checkout, a change of their subscriptions).
 *
 * @param string $owner_type one of pg_tr_saved_owner_types()
 * @param int    $owner_id   the item's id; a form's page id; a menu item's menu id
 * @param int    $user_id
 * @return int jobs opened
 */
function pg_tr_owner_auto_saved($owner_type, $owner_id, $user_id = 0)
{
    $owner_id = (int) $owner_id;

    if (!pg_tr_ready() || ($owner_id <= 0) || !in_array($owner_type, pg_tr_saved_owner_types(), true)) {
        return 0;
    }

    $auto = pg_tr_auto_languages();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    $pictures = pg_picture_tr_item_type($owner_type) && pg_picture_tr_item_ready($user_id);

    if (!$auto && !$pictures) {
        return 0;
    }

    pg_tr_load();

    // With no engine ready the item is not even read again.
    foreach ($auto as $code => $row) {
        $spec = pg_tr_engine((string) $row['engine']);

        if (!$spec || empty($spec['ready'])) {
            unset($auto[$code]);
        }
    }

    $opened = $auto ? pg_tr_auto_update($auto, $owner_type . ':' . $owner_id, $user_id) : 0;

    if ($pictures) {
        pg_picture_tr_item_saved($owner_type, $owner_id, $user_id);
    }

    return $opened;
}

/**
 * The target languages set to translate on save whose engine works without
 * the Translations screen (Pinegrap AI, Claude, Google).
 *
 * @return array code => site_languages row
 */
function pg_tr_auto_languages()
{
    $auto = array();

    foreach (pg_tr_languages() as $code => $row) {
        if (($code !== pg_tr_source_language()) && !empty($row['auto_update']) && in_array((string) $row['engine'], array('ai', 'claude', 'google'), true)) {
            $auto[$code] = $row;
        }
    }

    return $auto;
}

/**
 * Whether a save sends texts to a translation service by itself: a target
 * language is set to translate on save and its engine is ready, as
 * pg_tr_auto_update() asks before it opens a job.
 *
 * @return bool
 */
function pg_tr_auto_sends()
{
    $auto = pg_tr_auto_languages();

    if (!$auto) {
        return false;
    }

    pg_tr_load();

    foreach ($auto as $row) {
        if (!empty(pg_tr_engine((string) $row['engine'])['ready'])) {
            return true;
        }
    }

    return false;
}

/**
 * After a record of a custom form was created or changed: when a translated
 * page draws the form's records (a list or record view widget that includes
 * them in the translation), each language set to translate on save whose
 * engine is ready gets a job for the records' pending texts, opened the way
 * pg_tr_auto_update_page() opens one (pg_tr_auto_update(): no engine is
 * called here, and an open job of the same scope is not opened twice). The
 * pictures in the saved record's rich texts and upload fields wait to be
 * drawn in the other languages from then on (pg_picture_tr_texts_saved(),
 * pg_picture_tr_record_files_saved()), whether a language
 * translates on save or not.
 *
 * Callers come here only for a record saved by someone who may edit the
 * form's records (pg_tr_records_editor()): the submitted form screens, a
 * staff member's entry on the site, the external API with a key. A
 * visitor's submission never does, so nobody outside spends the site's
 * engine credit by posting a form.
 *
 * @param int  $form_page_id the custom form's page
 * @param int  $user_id
 * @param bool $texts        false for the pictures of the record alone: a
 *                           caller that saves many asks for the texts once,
 *                           after the last, as each time reads the whole form
 * @return int jobs opened
 */
function pg_tr_records_saved($form_page_id, $user_id = 0, $texts = true)
{
    $form_page_id = (int) $form_page_id;

    if (!pg_tr_ready() || ($form_page_id <= 0)) {
        return 0;
    }

    $opened = pg_tr_form_records_saved($form_page_id, $user_id, $texts);

    // The rows of its Record rows fields are records of other forms, written
    // with it.
    foreach ($texts ? pg_tr_rows_forms_of($form_page_id, pg_coll_field_kinds($form_page_id)) : array() as $rows_page_id) {
        $opened += pg_tr_form_records_saved($rows_page_id, $user_id);
    }

    return $opened;
}

/**
 * The forms whose records are the rows of a form's Record rows fields. Pure.
 *
 * @param int   $form_page_id
 * @param array $kinds        pg_coll_field_kinds() of the form
 * @return int[] form page ids, each once, never the form's own
 */
function pg_tr_rows_forms_of($form_page_id, $kinds)
{
    $forms = array();

    foreach ($kinds as $kind) {
        if (($kind['kind'] === 'rows') && ((int) $kind['reference_page_id'] > 0) && ((int) $kind['reference_page_id'] !== (int) $form_page_id)) {
            $forms[(int) $kind['reference_page_id']] = true;
        }
    }

    return array_keys($forms);
}

/**
 * pg_tr_records_saved() for the records of one form.
 *
 * @param int  $form_page_id
 * @param int  $user_id
 * @param bool $texts
 * @return int jobs opened
 */
function pg_tr_form_records_saved($form_page_id, $user_id = 0, $texts = true)
{
    $form_page_id = (int) $form_page_id;

    if (!pg_tr_ready() || ($form_page_id <= 0)) {
        return 0;
    }

    $auto = $texts ? pg_tr_auto_languages() : array();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    $pictures = pg_picture_tr_item_ready($user_id);

    if (!$auto && !$pictures) {
        return 0;
    }

    pg_tr_load();

    // Only records a page draws translated: the uses of the form's records,
    // or a page that names them (pg_tr_extract_page()). The same read brings
    // the rich texts of the record just saved, for their pictures.
    $rows = db_items(pg_tr_records_saved_sql($form_page_id, $pictures ? (int) $user_id : 0, pg_schema_has('form_fields', 'translate_values')));

    if (!is_array($rows) || !$rows) {
        return 0;
    }

    // With no engine ready the records are not even read again.
    foreach ($auto as $code => $row) {
        $spec = pg_tr_engine((string) $row['engine']);

        if (!$spec || empty($spec['ready'])) {
            unset($auto[$code]);
        }
    }

    $opened = $auto ? pg_tr_auto_update($auto, 'records:' . $form_page_id, $user_id) : 0;

    if ($pictures) {
        pg_picture_tr_texts_saved(array_column($rows, 'data'), $user_id);
        pg_picture_tr_record_files_saved(array_column($rows, 'file_id'), $user_id);
    }

    return $opened;
}

/**
 * The read of a record's save: a row when a page draws the form's records
 * translated, none otherwise. With a user, one row for each rich text of
 * the complete record of the form that user saved last (data, null when it
 * has none), out of the fields translated, and one for each file of Files in
 * its upload fields (file_id): a caller hands over the form only, and every
 * save stamps its record with who saved it. A file uploaded for the record
 * is left out: a language's picture of it would open to more people. Pure.
 *
 * @param int  $form_page_id
 * @param int  $user_id      0 leaves the record's texts out
 * @param bool $switch       whether form_fields.translate_values exists
 * @return string SQL
 */
function pg_tr_records_saved_sql($form_page_id, $user_id, $switch = true)
{
    $form_page_id = (int) $form_page_id;
    $user_id = (int) $user_id;
    $shown = "SELECT 1 AS used FROM translation_uses
              WHERE (owner_type = 'form_records' AND owner_id = '$form_page_id')
                 OR (owner_type = 'page_ref' AND node_id = 'form_records' AND field = '$form_page_id') LIMIT 1";

    if ($user_id <= 0) {
        return $shown;
    }

    return "SELECT shown.used, texts.data, texts.file_id
            FROM ($shown) shown
            LEFT JOIN (
                SELECT form_data.data, files.id AS file_id
                FROM form_data
                INNER JOIN form_fields ON form_fields.id = form_data.form_field_id
                LEFT JOIN files ON files.id = form_data.file_id AND form_fields.type = 'file upload' AND files.attachment = '0'
                WHERE form_data.form_id = (
                        SELECT id FROM forms
                        WHERE page_id = '$form_page_id' AND complete = '1' AND last_modified_user_id = '$user_id'
                        ORDER BY last_modified_timestamp DESC, id DESC LIMIT 1)
                  AND (files.id IS NOT NULL OR (form_fields.type = 'text area'
                  AND form_fields.wysiwyg = '1'" . ($switch ? "
                  AND " . pg_tr_field_on_sql() : '') . "))
            ) texts ON 1 = 1";
}

/**
 * Whether a signed-in user may edit a custom form's records, the test the
 * submitted form screens make: a manager or above (Designer 1 is above
 * Manager 2), or a user with the forms right and edit access to the form
 * page's folder.
 *
 * @param mixed $role               user.role; anything but a number is nobody
 * @param mixed $manage_forms       user.manage_forms
 * @param bool  $folder_edit_access check_edit_access() of the form's folder
 * @return bool
 */
function pg_tr_records_editor($role, $manage_forms, $folder_edit_access)
{
    if (!is_numeric($role)) {
        return false;
    }

    return ((int) $role <= 2) || (!empty($manage_forms) && $folder_edit_access);
}

/**
 * After a page, or a shared component or widget, was saved: what the pages
 * drawing it answered the search engines in the other languages is dropped
 * with their drawn bodies (pg_tr_invalidate_pages()). A new or changed text
 * has no reviewed translation yet, so a page that answered "index" may now
 * answer noindex; until it is drawn in the language again, sitemap.xml and
 * the alternates leave that language's address out. The pages placing a
 * component are the ones the last extraction found (translation_uses rows
 * of owner type page_ref).
 *
 * @param string $owner_type page | shared
 * @param int    $owner_id
 */
function pg_tr_owner_saved($owner_type, $owner_id)
{
    $owner_id = (int) $owner_id;

    if (!pg_tr_ready() || ($owner_id <= 0) || !pg_tr_languages()) {
        return;
    }

    pg_tr_load();

    if ($owner_type === 'page') {
        pg_tr_invalidate_pages('', $owner_id);
        return;
    }

    if ($owner_type !== 'shared') {
        return;
    }

    $rows = db_items("SELECT DISTINCT owner_id FROM translation_uses
                      WHERE owner_type = 'page_ref' AND node_id = 'shared' AND field = '$owner_id'");

    foreach ((array) $rows as $row) {
        pg_tr_invalidate_pages('', (int) $row['owner_id']);
    }
}

/**
 * What the visual editor needs for its Translate section: the target
 * languages and where translations are read and written. Null on a site with
 * one language or before the 2026.4.6 upgrade.
 *
 * Whoever may edit a page's text in the editor may edit its translations
 * there: a manager every text of the site, a user (role 3) the texts of the
 * pages whose folder they have edit rights to (translations_action.php
 * checks each request). The Translations screen itself stays the manager's,
 * so a user gets no link to it.
 *
 * @param array $user
 * @return array|null
 */
function pg_tr_editor_config($user)
{
    if (!pg_tr_ready() || !is_array($user) || ((int) $user['role'] > 3)) {
        return null;
    }

    $source = pg_tr_source_language();
    $languages = array();

    foreach (pg_tr_languages() as $code => $row) {
        if ($code === $source) {
            continue;
        }

        pg_tr_load();
        $languages[] = array('code' => (string) $code, 'label' => pg_tr_language_label($code));
    }

    if (!$languages) {
        return null;
    }

    return array(
        'source'    => $source,
        'languages' => $languages,
        // Whether a save sends its texts to a translation service by itself.
        'auto'      => pg_tr_auto_sends(),
        'actionUrl' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/translations_action.php',
        'screenUrl' => ((int) $user['role'] <= 2) ? OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/translations.php' : '',
    );
}

/**
 * Whether the answers given in a form's text field are translated: the one
 * answer every reader of form_fields.translate_values asks for. 0 is off and
 * 2 on, both turned by hand; 1 is a switch nobody turned, off for a field
 * only staff see on a form that is no collection, else on. Twins:
 * pg_tr_field_on_sql() and _cfTranslateAnswer() (style_designer.src.js).
 * Pure.
 *
 * @param mixed $value      form_fields.translate_values; null before the
 *                          column exists: on
 * @param mixed $office     form_fields.office_use_only
 * @param mixed $collection custom_form_pages.collection of the form's page
 * @return bool
 */
function pg_tr_field_on($value, $office, $collection)
{
    if ($value === null) {
        return true;
    }

    $value = (int) $value;

    return ($value === 1) ? (empty($office) || !empty($collection)) : ($value !== 0);
}

/**
 * pg_tr_field_on() as a condition on the table form_fields; asked only where
 * form_fields.translate_values exists.
 *
 * @param bool|null $collections whether custom_form_pages.collection exists; null looks
 * @return string
 */
function pg_tr_field_on_sql($collections = null)
{
    if ($collections === null) {
        $collections = pg_schema_has('custom_form_pages', 'collection');
    }

    return "(form_fields.translate_values > '1' OR (form_fields.translate_values = '1' AND (form_fields.office_use_only = '0'"
        . ($collections ? " OR EXISTS (SELECT 1 FROM custom_form_pages WHERE custom_form_pages.page_id = form_fields.page_id AND custom_form_pages.collection = '1')" : '')
        . ')))';
}

/**
 * The form_data readers' column `field_translate`: 1 or 0 as
 * pg_tr_field_on() answers, or nothing before the upgrade adds the switch.
 *
 * @return string with its comma
 */
function pg_tr_field_on_column()
{
    return pg_schema_has('form_fields', 'translate_values') ? ' ' . pg_tr_field_on_sql() . ' AS field_translate,' : '';
}

/**
 * Whether the form on a page is used as a collection.
 *
 * @param int $page_id
 * @return bool
 */
function pg_tr_form_collects($page_id)
{
    return ((int) $page_id > 0) && pg_schema_has('custom_form_pages', 'collection')
        && ((int) db_value("SELECT collection FROM custom_form_pages WHERE page_id = '" . (int) $page_id . "'") === 1);
}

/**
 * The "Include in translation" switches of forms' fields a design save
 * carries: form page id => (field id => 1 or 0). Anything that is not a
 * positive id is left out; at most 1000 fields.
 *
 * @param mixed $raw the posted JSON object (or an array already decoded)
 * @return array<int,array<int,int>>
 */
function pg_tr_field_switch_flags($raw)
{
    if (is_string($raw)) {
        $raw = json_decode($raw, true);
    }

    $out = array();
    $taken = 0;

    foreach (is_array($raw) ? $raw : array() as $page_id => $fields) {
        if (((int) $page_id <= 0) || !ctype_digit((string) $page_id) || !is_array($fields)) {
            continue;
        }

        foreach ($fields as $field_id => $on) {
            if (((int) $field_id <= 0) || !ctype_digit((string) $field_id) || is_array($on)) {
                continue;
            }

            if ($taken++ >= 1000) {
                return $out;
            }

            $out[(int) $page_id][(int) $field_id] = !empty($on) ? 1 : 0;
        }
    }

    return $out;
}

/**
 * Write the "Include in translation" switches of the custom form on
 * $page_id for $user: only form_fields.translate_values, only of the form's
 * text boxes and text areas, and only when the person may change the form.
 * A switch turned by hand is stored as 2 or 0, so it stays when the default
 * of the field changes (pg_tr_field_on()).
 * The page's design, draft and versions are left as they are: the row is
 * the record (pg_cf_translate_flag()). The texts of a field switched out
 * leave the store.
 *
 * @param array         $user   validate_user()'s row (id, role)
 * @param int           $page_id
 * @param array<int,int> $fields field id => 1 or 0
 * @return array<int,int> the switches written
 */
function pg_tr_field_switch_set($user, $page_id, $fields)
{
    $page_id = (int) $page_id;

    if (!$fields || !pg_schema_has('form_fields', 'translate_values') || !pg_form_person_may_change($user, $page_id)) {
        return array();
    }

    $ids = db_values("SELECT id FROM form_fields
                      WHERE page_id = '$page_id' AND form_type = 'custom' AND type IN ('text box', 'text area')
                        AND id IN (" . implode(',', array_map('intval', array_keys($fields))) . ")
                      ORDER BY id");
    $written = array();

    foreach ((array) $ids as $id) {
        $id = (int) $id;
        $on = !empty($fields[$id]) ? 1 : 0;

        if (db("UPDATE form_fields SET translate_values = '" . ($on ? 2 : 0) . "', user = '" . (int) $user['id'] . "', timestamp = UNIX_TIMESTAMP() WHERE id = '$id'")) {
            $written[$id] = $on;
        }
    }

    if ($written) {
        require_once(PG_FUNCTIONS_DIR . '/includes/translate/record_texts.php');
        pg_tr_form_fields_saved($page_id);
    }

    return $written;
}

/**
 * A record's own fields in the current language, for a form list or form
 * item view widget that includes its records in the translation: the text
 * boxes and text areas, the fields pg_tr_extract_form_records() reads. Done
 * on the raw values, before the widget escapes them and turns line breaks
 * into <br>. Unchanged in the source language.
 *
 * A list's records are drawn in the source language until translated and
 * never keep the page out of the search engines (counted as data,
 * pg_tr_render_scope()). The record a record view shows is the words of
 * that record's own page ($own): it stays out until they are translated
 * and reviewed.
 *
 * @param array $fields identifier => array('data', 'type', 'wysiwyg',
 *                      'translate'), as pg_sw_index_form_data() builds them
 * @param bool  $own    true for the record of a record view
 * @return array
 */
function pg_tr_record_fields($fields, $own = false)
{
    if (!pg_tr_active() || !is_array($fields)) {
        return $fields;
    }

    pg_tr_load();

    $scope = pg_tr_render_scope($own ? 'own' : 'data');

    foreach ($fields as $key => $field) {
        if (!pg_tr_record_field_translatable($field)) {
            continue;
        }

        $fields[$key]['data'] = !empty($field['wysiwyg'])
            ? pg_tr_render_html_value($field['data'])
            : pg_tr_render_text($field['data'], 'text');
    }

    pg_tr_render_scope($scope);

    return $fields;
}

/**
 * Whether pg_tr_record_fields() translates one of a record's values: a text
 * box or text area with a value, in a field not switched out of translation
 * (form_fields.translate_values). A value left out is never looked up, so it
 * neither shows a translation nor counts toward keeping the page out of the
 * search engines. A value without the flag (read before the column existed)
 * is included.
 *
 * @param mixed $field array('data', 'type', 'translate')
 * @return bool
 */
function pg_tr_record_field_translatable($field)
{
    if (!is_array($field) || !isset($field['data'], $field['type']) || ($field['data'] === '')
        || !in_array($field['type'], array('text box', 'text area'), true)) {
        return false;
    }

    return !isset($field['translate']) || !empty($field['translate']);
}

/**
 * A product's own texts in the current language, for an answer the page's
 * scripts write into a page drawn in that language (api.php get_product,
 * the variant chooser's refresh): the name the visitor reads
 * (short_description) as one text, the rich-text fields by their blocks, as
 * the page itself has them translated (pg_tr_render_db_texts()). Unchanged in
 * the source language and for a field without a translation.
 *
 * @param array $product a products row
 * @return array
 */
function pg_tr_product_fields($product)
{
    if (!pg_tr_active() || !is_array($product)) {
        return $product;
    }

    pg_tr_load();

    if (isset($product['short_description']) && ((string) $product['short_description'] !== '')) {
        $found = pg_tr_db_text((string) $product['short_description'], array('text'));

        if ($found !== null) {
            $product['short_description'] = $found[0];
        }
    }

    foreach (array('full_description', 'details', 'out_of_stock_message') as $field) {
        if (isset($product[$field]) && ((string) $product[$field] !== '')) {
            $product[$field] = pg_tr_render_html_value((string) $product[$field]);
        }
    }

    return $product;
}

/**
 * Rows of shop items a script writes into a page drawn in the current
 * language (the products bought together): the name, the picture's alt text
 * and the link, as the page itself has them. Unchanged in the source language.
 *
 * @param array $items rows with 'short_description', 'image_alt', 'url'
 * @return array
 */
function pg_tr_shop_items($items)
{
    if (!pg_tr_active() || !is_array($items)) {
        return $items;
    }

    pg_tr_load();

    $prefix = pg_tr_prefix(pg_tr_language());

    foreach ($items as $key => $item) {
        foreach (array('short_description', 'image_alt') as $field) {
            if (isset($item[$field]) && ((string) $item[$field] !== '')) {
                $items[$key][$field] = pg_tr_data_text((string) $item[$field]);
            }
        }

        if (isset($item['url']) && ((string) $item['url'] !== '')) {
            $items[$key]['url'] = html_entity_decode(pg_tr_rewrite_url(h((string) $item['url']), $prefix, true), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
    }

    return $items;
}

/**
 * A label a message repeats (a form field's), in the current language.
 */
function pg_tr_label($text)
{
    return pg_tr_text((string) $text, 'text', 'content');
}

/**
 * Whether a language has a file of its own for the software's wording: its
 * folder of shards (includes/local/<code>/) or its single
 * includes/local/<code>.json (pg_lang_source()). One that has one speaks
 * it; for one that has none, the cookie window is translated through the
 * site's translations (pg_tr_ui_text()) and the rest of the wording stays
 * English.
 *
 * @param string $code
 * @return bool
 */
function pg_tr_ui_has_file($code)
{
    static $known = array();

    $code = (string) $code;

    if (!isset($known[$code])) {
        $known[$code] = (bool) preg_match('/^[a-z]{2,3}(-[A-Za-z]{2,4})?$/', $code)
            && (pg_lang_source($code) !== null);
    }

    return $known[$code];
}

/**
 * A text of the cookie window (a lang() key of pg_consent_ui_keys()) on a
 * page drawn in a language with no language file: the site's translation of
 * it, a template whose {var} placeholders lang() fills in. Null while there
 * is none - lang() keeps the English wording - and for every other key: the
 * software's own wording (the toolbar, the dynamic code block, the widgets'
 * labels) is the interface language the settings choose, not part of the
 * site's translations. Null as well in the source language, in a language
 * with a file and in the panel.
 *
 * @param string $key
 * @return string|null
 */
function pg_tr_ui_text($key)
{
    static $busy = false;
    static $keys = null;

    if ($keys === null) {
        $keys = function_exists('pg_consent_ui_keys') ? array_flip(pg_consent_ui_keys()) : array();
    }

    if (!isset($keys[(string) $key])) {
        return null;
    }

    // The lookup itself may print through lang() (a message of the store):
    // that one stays as it is. Before the configuration is read there is no
    // answer yet, and pg_tr_active() would keep a "no" for the request.
    if ($busy || !pg_tr_ready() || !pg_tr_active() || pg_tr_ui_has_file(pg_tr_language())) {
        return null;
    }

    $busy = true;
    pg_tr_load();
    $text = pg_tr_ui_translate($key);
    $busy = false;

    return $text;
}

/**
 * The number ("1.234,56") or date ("j.n.Y") format of the language a page is
 * served in, '' in the source language or when the language has none.
 *
 * @param string $what number | date
 * @return string
 */
function pg_tr_locale($what)
{
    if (!pg_tr_active()) {
        return '';
    }

    pg_tr_load();

    return pg_tr_locale_value($what);
}

/**
 * How a language writes the figure 1234.56 ("1.234,56"): the site's own
 * setting for it, else the list of known languages; '' for a language
 * neither knows.
 *
 * @param string $code
 * @return string
 */
function pg_tr_number_sample($code)
{
    pg_tr_load();

    return pg_tr_locale_value('number', $code);
}

/**
 * The visual pages whose translated texts match a site search made on a page
 * in another language; empty in the source language.
 *
 * @return array of array(page_id, name, folder_id, title, excerpt)
 */
function pg_tr_search_pages($query)
{
    if (!pg_tr_active()) {
        return array();
    }

    pg_tr_load();

    return pg_tr_search_pages_find($query);
}

/**
 * The products and product groups whose translated texts match a search made
 * on a page in another language, best first; empty in the source language.
 *
 * @return string[] "product:<id>" and "product_group:<id>" keys
 */
function pg_tr_search_catalog($query)
{
    if (!pg_tr_active()) {
        return array();
    }

    pg_tr_load();

    return pg_tr_search_catalog_find($query);
}

/**
 * What the shop's search box finds in the texts a page in another language
 * shows (pg_tr_search_shop_find()); empty in the source language.
 *
 * @return array term => array('products' => ids, 'groups' => ids, 'options' => ids)
 */
function pg_tr_search_shop($query)
{
    if (!pg_tr_active()) {
        return array();
    }

    pg_tr_load();

    return pg_tr_search_shop_find($query);
}

/**
 * The search index items of the form records whose translated texts match a
 * search made on a page in another language, best first, then of those found
 * by a row their page shows (site_search_rows.php); empty in the source
 * language. $fence and $live are the caller's search_items conditions.
 *
 * @return array search_items rows
 */
function pg_tr_search_records($query, $fence, $live)
{
    if (!pg_tr_active()) {
        return array();
    }

    pg_tr_load();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_search_rows.php');

    $items = pg_tr_search_record_items(pg_tr_search_records_find($query), $fence, $live);

    return array_values(array_column(array_merge($items, pg_search_rows_translated($query, $fence, $live)), null, 'url'));
}

/**
 * The records of a form whose translated texts, in the fields a list's own
 * search box searches, match a search made on a page in another language;
 * empty in the source language.
 *
 * @return int[] forms.id
 */
function pg_tr_search_list_records($form_page_id, array $field_ids, $query)
{
    if (!pg_tr_active()) {
        return array();
    }

    pg_tr_load();

    return pg_tr_search_list_records_find($form_page_id, $field_ids, $query);
}

/**
 * The query string an address of the software gets on a translated page, so
 * a request made from it is answered in the same language; '' otherwise.
 */
function pg_tr_ajax_suffix($first = true)
{
    if (!pg_tr_active()) {
        return '';
    }

    return ($first ? '?' : '&') . 'pg_lang=' . rawurlencode(pg_tr_language());
}

/**
 * The render hook: a node's props with their texts replaced by the current
 * language's translations. Called by _render_tree_node() for every node, so
 * the shared components and the system widgets drawn on every request go
 * through the same door as the page body.
 *
 * @param array  $props
 * @param string $type  the node type (content, semantic, component, ...)
 * @return array
 */
function pg_tr_props($props, $type)
{
    if (!pg_tr_active()) {
        return $props;
    }

    pg_tr_load();

    return pg_tr_render_props($props, $type);
}

/**
 * Turns the mark pg_tr_render_lang_mark() left on a node into a lang
 * attribute among the ones the renderer already draws (_render_extra_attrs()),
 * and takes the mark off. A lang the node was given in the designer wins.
 *
 * @param array $props
 * @return array
 */
function pg_tr_lang_attr_props($props)
{
    if (!isset($props['_tr_lang'])) {
        return $props;
    }

    $lang = (string) $props['_tr_lang'];
    unset($props['_tr_lang']);

    if ($lang === '') {
        return $props;
    }

    $attrs = (!empty($props['_attrs']) && is_array($props['_attrs'])) ? $props['_attrs'] : array();

    foreach ($attrs as $attr) {
        if (is_array($attr) && isset($attr['name']) && (strtolower(trim((string) $attr['name'])) === 'lang')) {
            return $props;
        }
    }

    $attrs[] = array('name' => 'lang', 'value' => $lang);
    $props['_attrs'] = $attrs;

    return $props;
}

/**
 * A node's props with the text its value condition compares with read in
 * the current language (the "_cond:" fields of pg_tr_node_fields()). The
 * renderer asks for it before it reads the condition, then drops the
 * condition, so its other texts go through pg_tr_props() once as before.
 *
 * @param array  $props
 * @param string $type
 * @return array
 */
function pg_tr_condition_props($props, $type)
{
    if (!pg_tr_active()) {
        return $props;
    }

    // pg_tr_node_fields() is the subsystem's: the renderer asks here before
    // pg_tr_props(), so this may be the request's first call into it.
    pg_tr_load();

    foreach (pg_tr_node_fields($type, $props) as $spec) {
        if (strpos($spec[0], '_cond:') !== 0) {
            continue;
        }

        $raw = pg_tr_field_get($props, $spec[0]);
        $translated = pg_tr_render_text($raw, $spec[1]);

        if ($translated !== $raw) {
            pg_tr_field_set($props, $spec[0], $translated);
        }
    }

    return $props;
}

/**
 * One text in the current language, or the text itself when there is no
 * translation (or no translation context).
 *
 * @param string $text
 * @param string $format text | inline
 * @param string $kind   content | seo | ui | option
 */
function pg_tr_text($text, $format = 'text', $kind = 'content')
{
    if (!pg_tr_active() || ($text === '') || ($text === null)) {
        return $text;
    }

    pg_tr_load();

    return pg_tr_render_text($text, $format, $kind);
}

/**
 * A stored day as a sentence tells it: in the form of the language the page or
 * the e-mail is written in, as the order's own dates stand on it, else in the
 * site's date order. Never for a field, which is read back in the site's order.
 *
 * @param string $day YYYY-MM-DD
 * @return string plain text
 */
function pg_tr_day_text($day)
{
    return (string) prepare_form_data_for_output((string) $day, 'date', false, pg_tr_locale('date'));
}

/**
 * pg_tr_text() for a text a widget reads from the database for a list of
 * other places (a search result's title, another page's title, a keyword):
 * drawn in the current language when it has a translation, and never
 * counted toward the page's own words (pg_tr_render_scope()).
 *
 * @param string $text
 * @param string $format text | inline
 * @param string $kind   content | seo | ui | option
 */
function pg_tr_data_text($text, $format = 'text', $kind = 'content')
{
    if (!pg_tr_active() || ($text === '') || ($text === null)) {
        return $text;
    }

    pg_tr_load();

    $scope = pg_tr_render_scope('data');
    $text = pg_tr_render_text($text, $format, $kind);
    pg_tr_render_scope($scope);

    return $text;
}

/**
 * The language a rendered document's <html> tag carries: a missing lang
 * attribute is added and "en" is replaced, while any other language is kept.
 * The designer's output carries the fixed lang="en" of
 * generate_style_code_from_tree(), which says nothing about the page; another
 * value was written into a style by hand and stands. Only the first <html>
 * tag is read, so one quoted in the body is left alone. A language written
 * from right to left brings dir="rtl", unless the tag names a direction.
 *
 * @param string $content  the rendered document
 * @param string $language the language code to set
 * @return string
 */
function pg_tr_html_lang($content, $language)
{
    $language = (string) $language;

    if (($language === '') || !is_string($content) || ($content === '')) {
        return $content;
    }

    // The attribute with its value double-quoted, single-quoted or bare, and
    // spaces allowed around "=", as an HTML parser reads it.
    $pattern = '~\slang\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+))~i';

    return preg_replace_callback('~<html\b([^>]*)>~i', function ($match) use ($language, $pattern) {
        $attrs = $match[1];

        if (!preg_match($pattern, $attrs, $lang)) {
            return '<html' . $attrs . ' lang="' . h($language) . '"' . pg_tr_dir_attr($language, $attrs) . '>';
        }

        $value = trim($lang[1] . (isset($lang[2]) ? $lang[2] : '') . (isset($lang[3]) ? $lang[3] : ''));

        if (strtolower($value) !== 'en') {
            return '<html' . $attrs . pg_tr_dir_attr($value, $attrs) . '>';
        }

        return '<html' . preg_replace($pattern, ' lang="' . h($language) . '"', $attrs, 1) . pg_tr_dir_attr($language, $attrs) . '>';
    }, $content, 1);
}

/**
 * The <html lang> of an e-mail body drawn from a designed page: the stored
 * body carries the fixed lang="en" of generate_style_code_from_tree(), and an
 * e-mail never passes pg_tr_finalize(). $language is the language the e-mail
 * is written in; '' or 'en' leaves the body as it is.
 *
 * @param string $html
 * @param string $language
 * @return string
 */
function pg_tr_mail_html_lang($html, $language)
{
    $language = (string) $language;

    if (($language === '') || ($language === 'en')) {
        return $html;
    }

    return pg_tr_rtl_mail(pg_tr_html_lang($html, $language));
}

/**
 * The language an e-mail drawn now is written in: the visitor's while the
 * request is in another language (their copy of a form, an order receipt),
 * else the site's own (an administrator's notification, a scheduled job).
 *
 * @return string
 */
function pg_tr_mail_language()
{
    return pg_tr_active() ? pg_tr_language() : pg_tr_source_language();
}

/**
 * The assembled page on its way out: the language attributes, the address
 * prefix on the links to pages, the alternates, the language switchers. Also
 * runs for a page in the source language, which gets the alternates and the
 * switchers alone. The error screen leaves through here too
 * (output_error()).
 *
 * @param string $content
 * @return string
 */
function pg_tr_finalize($content)
{
    // A page in the site's own language says which one it is: the browser
    // changes case by the page's language, and "müşteri" in capitals is
    // "MÜŞTERİ" in Turkish and "MÜŞTERI" in English. With languages set up,
    // the language pass below sets every page's.
    if (!pg_tr_active()) {
        $source = pg_tr_source_language();

        if ($source !== '' && $source !== 'en') {
            $content = pg_tr_html_lang($content, $source);
        }
    }

    if (pg_tr_ready() && pg_tr_languages()) {
        pg_tr_load();
        $content = pg_tr_render_finalize($content);
    }

    $content = pg_tr_rtl_page($content);

    // The language switchers last: the language pass has run, so their
    // names and addresses stay as drawn (widgets_language.php). A site with
    // one language loses them.
    if (strpos($content, 'data-pg-language-switcher=') !== false) {
        pg_widget_load('language');
        $content = pg_language_switcher_expand($content);
    }

    // The script a page showing a text with marks needs (editor.php).
    return function_exists('pg_rich_text_marks_inject') ? pg_rich_text_marks_inject($content) : $content;
}

/**
 * The drawn body of a page in the current language, from the cache or drawn
 * now. Falls back to the source body when there is nothing to draw from.
 *
 * @param int    $page_id
 * @param string $page_tree_code the source body
 * @param string $style_name
 * @param string $additional_body_classes
 * @return string
 */
function pg_tr_page_body($page_id, $page_tree_code, $style_name, $additional_body_classes)
{
    // The site's own language held for a mail (pg_site_lang()): the page's own
    // body is that language's, and no translated copy of it is kept.
    if (!pg_tr_active() || ($page_tree_code === '') || (pg_tr_language() === pg_tr_source_language())) {
        return $page_tree_code;
    }

    pg_tr_load();

    return pg_tr_render_page_body((int) $page_id, $page_tree_code, $style_name, $additional_body_classes);
}
