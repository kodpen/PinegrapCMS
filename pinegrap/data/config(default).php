<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

/*
  config.php example
  ---------------------------------
  Normally you do not need to edit this file.
  If [software_directory]/data/config.php is deleted,
  you can copy this file, fill in the values,
  and upload it as data/config.php.
*/

/* -----------------------------
   Database Settings
------------------------------ */
define('DB_HOST', 'localhost');     // Example: 'localhost' or '127.0.0.1'
define('DB_USERNAME', 'pinegrap');  // Example: 'root'
define('DB_PASSWORD', 'secret');    // Example: 'mypassword'
define('DB_DATABASE', 'cmsdb');     // Example: 'pinegrap_cms'

/* -----------------------------
   General Settings
------------------------------ */
define('CDN', true);                  // Use Google CDN for assets
define('ENCRYPTION_KEY', 'my-secret'); // Auto-generated during install, do not change
// Automated upgrade from a cron job over the web:
//   install/index.php?automated_upgrade=true&secret=<this value>
// Optional. Undefined or shorter than 16 characters means the key path is closed.
// A cron that runs php directly (php pinegrap/install/index.php automated_upgrade) never needs it.
// define('AUTOMATED_UPGRADE_SECRET', 'change-this-to-a-long-random-string');
define('DYNAMIC_REGIONS', true);       // Allow dynamic PHP regions in pages
define('PHP_REGIONS', true);           // Allow PHP code in Page Designer regions

/* -----------------------------
   SMTP Mail Settings
------------------------------ */
// System emails
define('SYSTEM_SMTP_HOSTNAME', 'smtp.example.com');
define('SYSTEM_SMTP_USERNAME', 'noreply@example.com');
define('SYSTEM_SMTP_PASSWORD', 'password123');
define('SYSTEM_SMTP_PORT', '587'); // Default: 587

// Email campaign (requires cron job)
define('EMAIL_CAMPAIGN_JOB', true);
define('EMAIL_CAMPAIGN_JOB_NUMBER_OF_EMAILS', '25'); // Default: 25
define('CAMPAIGN_SMTP_HOSTNAME', 'smtp.example.com');
define('CAMPAIGN_SMTP_USERNAME', 'campaign@example.com');
define('CAMPAIGN_SMTP_PASSWORD', 'password123');
define('CAMPAIGN_SMTP_PORT', '587'); // Default: 587

// DKIM signing (optional, improves deliverability)
define('DKIM_DOMAIN', 'example.com');   // Example: 'pinegrap.com'
define('DKIM_SELECTOR', 'mail');        // Example: 'default'

/* -----------------------------
   Environment / Development
------------------------------ */
define('ENVIRONMENT', 'production'); // 'development' or 'production'
define('EDITION', 'Community Edition');        // Edition name (shown in backend footer)

/* -----------------------------
   Developer Lock Settings
------------------------------ */
// Lock specific backend pages with a developer PIN.
// The PIN can be any length (e.g. 4, 6, 8 digits or more).
// The PIN must be numeric.
// Users will be redirected to developer_lock.php if they try to access a locked page without the correct PIN.
// Example: '123456'
define('DEVELOPER_PIN', '123456');

// List of backend pages that require PIN unlock
const LOCKED_PAGES = array(
  "barcode_menu.php",
  "welcome.php"
);

/* -----------------------------
   Sign-in Settings
------------------------------ */
// How many days a "Remember Me" sign-in stays valid.
// These cookies carry a credential, so they expire; the software used to keep
// them for ten years, which outlived the machines they were stored on.
// Leave undefined for the default of 30. Clamped to 365.
// Example: 30
// define('REMEMBER_ME_DAYS', 30);

/* -----------------------------
   UI / Branding
------------------------------ */
define('LOGO_URL', '/pinegrap/assets/images/logo.png'); // Default logo path
// Leave undefined to serve assets/css/backend.min.css (in src mode its sources)
// with a ?v=filemtime cache-bust suffix. Define only to point the control panel
// at a custom stylesheet; naming assets/css/backend.src.css also loads the
// panel's other sources (includes/asset_lists/css/backend.txt) after it.
// Example: '/pinegrap/assets/css/backend.src.css'
// define('CONTROL_PANEL_STYLESHEET_URL', '/pinegrap/assets/css/backend.src.css');

/* -----------------------------
   Error Reporting
------------------------------ */
// If true (or not defined), Pinegrap suppresses notices and deprecated warnings.
// Set to false to let php.ini control error reporting.
define('SET_ERROR_REPORTING', true);

/* -----------------------------
   Language Settings
------------------------------ */
// Default software language (used if DB not available)
// Example: 'en' or 'tr'
define('DEFAULT_SOFTWARE_LANGUAGE','en');

// Enforcement language (overrides all settings, strict)
// Not recommended unless necessary. Leave it undefined unless you need it:
// an empty value is treated as "not enforced".
// define('ENFORCEMENT_SOFTWARE_LANGUAGE','tr');

/* -----------------------------
   Maintenance / Updates
------------------------------ */
// Disable software update check (not recommended)
define('SOFTWARE_UPDATE_CHECK', true);

// Enable migration feature
define('MIG', true);

// Enable/disable automatic backups
define('SOFTWARE_AUTO_BACKUP', true);

// Require HTTPS for all requests
define('REQUIRE_SECURE_MODE', false);

// Trust the SSL headers forwarded by a reverse proxy or CDN (X-Forwarded-Proto,
// Forwarded, X-Forwarded-SSL, Front-End-Https, X-ARR-SSL, CF-Visitor,
// X-Forwarded-Port) from ANY peer.
//
// Normally not needed: when SSL is terminated before the request reaches this
// server (Cloudflare "Flexible" SSL, nginx/HAProxy offloading, a load balancer,
// a tunnel), these headers are believed from a proxy listed in Settings >
// Firewall > Trusted Proxies and from Cloudflare's edge addresses, and Secure
// Mode works without any edit here.
//
// SECURITY: these headers are sent by the client, so anyone who can reach this
// server directly can forge them and bypass Secure Mode. Only enable it when
// the origin is not publicly reachable - firewall it to the proxy's IP ranges
// (Cloudflare publishes theirs), or use Authenticated Origin Pulls.
define('TRUST_PROXY_SSL_HEADERS', false);

// cloudflare api entegration.
define('CLOUDFLARE_API_TOKEN', '');
define('CLOUDFLARE_ZONE_ID', '');

// ── Page cache ──────────────────────────────────────────────────────────
//
// Site Settings, Features, Page Cache writes PAGE_CACHE_TTL: the lifetime, in
// seconds, of a page kept for anonymous visitors. Undefined or 0 is off.
// While it is on, Pinegrap keeps those pages under data/cache/page and the
// router answers from them, and sends the standard cache headers so a CDN or
// reverse proxy may keep them too.
// define('PAGE_CACHE_TTL', 120);

// Set to false to send only the headers and keep no copies on this server
// (a site with a CDN or reverse proxy in front that does the caching).
// define('PAGE_CACHE_FILE', false);

// ── Performance monitor ─────────────────────────────────────────────────
//
// Writes one row per request to perf_log after the response has been sent.
// The cost is small per request but scales with traffic, so on a busy site
// lower the sample rate rather than turning the monitor off entirely: a 10%
// sample gives the same averages and percentiles for a tenth of the writes.
//
// Note: the "write after the response" trick relies on fastcgi_finish_request(),
// which exists only under PHP-FPM. On mod_php, CGI or IIS the write happens
// before the response completes and the visitor waits for it — sample low.

// Turn the monitor off completely.
define('PERF_MONITOR', true);

// Percentage of requests to record (1-100).
define('PERF_MONITOR_SAMPLE_RATE', 100);

// Only record requests slower than this many milliseconds. 0 records all.
define('PERF_MONITOR_MIN_DURATION_MS', 0);

// A request at or above this many milliseconds is kept in full detail in
// perf_log — with its query string, address and user agent — so an outlier can
// actually be investigated. Everything else is only counted in the hourly
// summary. On a healthy site (48 ms average) almost nothing crosses this, so
// the detail table stays small while still catching every real problem.
define('PERF_MONITOR_SLOW_MS', 1000);

// Scripts to leave out of measurement entirely, comma separated.
//
// api.php is excluded by default. It is the internal AJAX endpoint, so every
// dashboard widget and every autocomplete keystroke is one of its requests;
// grouped under one name it dominated the report while saying nothing about
// which page is actually slow.
define('PERF_MONITOR_IGNORE_SCRIPTS', 'api.php');

// Days of history to keep.
define('PERF_MONITOR_RETENTION_DAYS', 30);

// Hard ceiling on stored rows. Retention by age alone cannot bound the table
// on a busy site; this can. Oldest rows are dropped beyond it.
define('PERF_MONITOR_MAX_ROWS', 200000);

// Seconds a run of the general job (job.php) may take before the scheduler
// stops it: a hosting job runner's limit, a Windows task's execution time
// limit. A resumable pass (SEO structure, accessibility) keeps its place and
// stops in time. Not set: PHP's max_execution_time, none on the command line.
// define('JOB_TIME_LIMIT', 300);

// ── SEO structure analysis ───────────────────────────────────────────────
//
// seo_analyze_job.php renders every page in process to examine its markup.
// That is a full request's worth of queries per page, so the job works to a
// time budget and picks up where it left off on the next run rather than
// trying to finish in one go. Raise it on a small site, lower it if the
// nightly window is tight.

// Seconds of work per run.
define('SEO_ANALYZE_TIME_BUDGET', 120);

// Seconds of work for one click of the Analyze HTML Structure button on the
// Pages screen. Much shorter than the job's budget on purpose: this one runs
// inside a browser request, and a screen that sits there for a minute reads as
// a hang. Whatever is left stays queued for the next click or for tonight.
define('SEO_ANALYZE_BUTTON_BUDGET', 20);

// Days between full re-analyses. Editing a page bumps its own timestamp and
// re-queues it on its own, but changing a shared page style or common region
// changes the markup of many pages without touching any of them. Only a full
// pass sees that, and this is how often one starts.
define('SEO_ANALYZE_FULL_REFRESH_DAYS', 7);

// ── Update channel TLS ───────────────────────────────────────────────────
//
// Licence checks, update checks and the update package itself are verified
// against the server's certificate. This is the one channel that carries
// executable code, so an unverified certificate means whoever can intercept
// the connection chooses what gets written into the web root.
//
// If verification fails, the error says so — it never downgrades silently,
// because an attacker only has to break the first attempt to be handed an
// insecure retry.

// Path to a CA bundle (cacert.pem), for servers whose certificate store is
// not on the default search path. Leave empty to use the system store.
define('CURL_CA_BUNDLE', ''); // example: define('CURL_CA_BUNDLE', dirname(__FILE__) . '/cacert.pem');

// Where "Update" on the System Status card's CA certificate bundle row fetches
// the current Mozilla root list from, to replace data/cacert.pem. Leave empty
// for curl.se's published copy. A mirror must be an https address: the file
// decides which certificates outbound connections will trust, and anything
// else is refused. The payment library's own copy under includes/ is never
// touched by this; it ships with software releases.
define('CA_BUNDLE_SOURCE_URL', '');

// Last resort for a host with no usable CA store at all. Leaving this true
// means update packages are accepted without proof of where they came from.
define('ALLOW_INSECURE_UPDATE_TLS', false);

// ── Google product taxonomy ──────────────────────────────────────────
//
// Which category list the product category picker searches. Google publishes
// one per language and the feed has to carry the category in the feed's own
// language, so this normally matches the site's language.
//
// Leave empty to follow the software language. The list is read from
// assets/google_taxonomy/google_taxonomy_<language>.json, a file shipped with
// the software: Google last revised the taxonomy in 2021, so there is nothing
// to keep in sync and no reason to depend on an outbound connection.
//
// The picker stores the numeric id. Google accepts either that or the full
// path in the feed, but the id is language-independent and survives a category
// being renamed.
define('ECOMMERCE_GOOGLE_TAXONOMY_LOCALE', '');


// ── Default shipping carrier ────────────────────────────────────────────────
//
// Which courier a parcel belongs to is normally read from the shipping method
// the customer chose (ship_tos.shipping_method_code): a method code spelled
// "Aras Kargo", "tr-mng" or just "ptt" names its carrier, and the order view
// then prints the carrier's name and links the tracking number to its tracking
// page.
//
// A shop whose method codes say nothing about the courier - "Standart
// Teslimat", "Ücretsiz Kargo" - can name one here for the whole site. It is
// used only as a fallback: a parcel whose method code does name a carrier
// keeps that one. It is asked before the tracking number's own shape, so a
// plain 11-digit number of a Turkish carrier is not taken for a UPS one.
//
// Accepted values, and nothing else:
//
//   yurtici   Yurtiçi Kargo        ups     UPS
//   surat     Sürat Kargo          fedex   FedEx
//   aras      Aras Kargo           usps    USPS
//   mng       MNG Kargo
//   ptt       PTT Kargo            dhl            DHL
//   kolaygelsin  Kolay Gelsin      deutschepost   Deutsche Post
//                                  dpd            DPD
//                                  royalmail      Royal Mail
//
// The list lives in pg_shipping_carriers() (includes/fn/ecommerce.php) with
// each carrier's name and tracking address beside it. A value outside it does
// nothing at all - the customer sees a bare number - so the System Status card
// reports one it does not recognise rather than leaving it to be noticed by a
// customer who could not follow their parcel.
//
// Leave empty to keep reading the carrier from the method code alone.
define('ECOMMERCE_DEFAULT_TRACKING_PROVIDER', '');


// ── Customer return requests ────────────────────────────────────────────────
//
// Whether customers can ask to return goods from My Account. The order view
// then offers each delivery whose goods have left, within the 14-day
// withdrawal period, with the quantities still to give back; the customer
// follows the request there and says when the parcel is on its way. Only the
// customer's side depends on this: staff handle returns either way.
//
// Off by default, like order cancellation (ECOMMERCE_ORDER_CANCEL_ALLOWED).
define('ECOMMERCE_ORDER_RETURNS_ALLOWED', false);


// ── Database availability guard ─────────────────────────────────────────────
//
// A bot flooding a form that sends mail can fill max_user_connections, because
// each request holds its connection across the SMTP round trip. Once the pool
// is full every request fails inside init.php - before the firewall, which
// runs 512 lines later. The site then cannot defend itself, and every failed
// request wrote a full stack trace to the error log.
//
// includes/db_guard.php answers 503 and backs off instead. Nothing here needs
// setting on a healthy site; the defaults are the ones the guard uses.

// Seconds to stop attempting connections after an overload, so the pool can
// drain. Too long keeps the site down after the database has recovered.
// define('DB_UNAVAILABLE_BACKOFF', 30);

// ── AI chat ──────────────────────────────────────────────────────────────
//
// The AI conversation in the staff chat runs a vendor-hosted UI module. The
// launcher loads that module the moment the conversation is opened, so the
// panel pages themselves carry no third-party script. Set this to true to
// have every panel page preload the module in <head> instead, for a faster
// first open at the cost of a request to the vendor per page view. The
// module and API addresses can be overridden with CHAT_AI_SCRIPT_URL and
// CHAT_AI_API_URL.
// define('CHAT_AI_PRELOAD', false);
?>