<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > SEO as folded rows (includes/settings/fold.php): the rows'
 * order, names and icons, and each part's one line of state with its pill
 * and whether it needs attention. The pg_seo_fold_<part>() lines are pure
 * but for lang(); includes/settings/seo.php reads the facts they take.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/ai_crawlers.php');

/**
 * The rows' keys in reading order. A key is its card's id without pgset-.
 *
 * @return string[]
 */
function pg_seo_fold_order()
{
    return array('seo', 'site-icon', 'social', 'structured', 'ai');
}

/**
 * A row's name, icon and tone.
 *
 * @param string $key one of pg_seo_fold_order()
 * @return array name, icon, tone
 */
function pg_seo_fold_face($key)
{
    switch ($key) {
        case 'seo':
            return array('name' => lang('Search engines'), 'icon' => 'bi-search', 'tone' => 'pg-tone-blue');
        case 'site-icon':
            return array('name' => lang('Site icon'), 'icon' => 'bi-app-indicator', 'tone' => 'pg-tone-violet');
        case 'social':
            return array('name' => lang('Social sharing'), 'icon' => 'bi-share', 'tone' => 'pg-tone-teal');
        case 'structured':
            return array('name' => lang('Structured data'), 'icon' => 'bi-braces', 'tone' => 'pg-tone-amber');
        default:
            return array('name' => lang('AI crawlers'), 'icon' => 'bi-robot', 'tone' => 'pg-tone-gray');
    }
}

/**
 * Search engines' line. A robots.txt text whose catch-all group says
 * "Disallow: /" (what Block All Search Engines writes) closes the site and
 * comes first; then a home page that says noindex, which the go-live check
 * holds as a blocker too; then a missing web browser title. All three ask
 * for attention.
 *
 * @param string $title        the Web Browser Title
 * @param string $description  the Web Browser Description
 * @param string $robots       the Additional robots.txt Content
 * @param bool   $indexnow     whether an IndexNow key is connected
 * @param bool   $home_noindex whether the home page says noindex
 * @return array line, pill, attention
 */
function pg_seo_fold_search($title, $description, $robots, $indexnow, $home_noindex = false)
{
    if (pg_robots_catch_all_closed((string) $robots)) {
        return array('line' => lang('Closed to every search engine'), 'pill' => array(lang('Closed to search'), 'pg-tone-amber'), 'attention' => true);
    }

    if ($home_noindex) {
        return array('line' => lang('The home page asks search engines to stay away'), 'pill' => array(lang('Home page hidden'), 'pg-tone-amber'), 'attention' => true);
    }

    if (trim((string) $title) === '') {
        return array('line' => lang('No web browser title yet'), 'pill' => array(lang('Title missing'), 'pg-tone-amber'), 'attention' => true);
    }

    $line = (trim((string) $description) !== '') ? lang('Title and description written') : lang('Title written, no description yet');

    if ($indexnow) {
        $line .= ' · ' . lang('IndexNow connected');
    }

    return array('line' => $line, 'pill' => null, 'attention' => false);
}

/**
 * Site icon's line: whether a site icon is chosen, then the application
 * icon where its column exists. A chosen icon the site does not link
 * (pg_seo_fold_site_icon_fault()) says why and asks for attention.
 *
 * @param string $site_icon the site icon's file name, '' for none
 * @param bool   $app_ready whether the Application Icon field is drawn
 * @param string $app_icon  the application icon, '' for none
 * @param string $fault     pg_seo_fold_site_icon_fault(), '' for none
 * @return array line, pill, attention
 */
function pg_seo_fold_site_icon($site_icon, $app_ready, $app_icon, $fault = '')
{
    if ((trim((string) $site_icon) !== '') && ((string) $fault !== '')) {
        return array('line' => pg_site_icon_error_text($fault), 'pill' => array(lang('Not shown'), 'pg-tone-amber'), 'attention' => true);
    }

    if (trim((string) $site_icon) === '') {
        $line = lang('No site icon yet');
    } else {
        $line = lang('Site icon chosen');

        if ($app_ready) {
            $line .= ' · ' . ((trim((string) $app_icon) !== '') ? lang('application icon chosen') : lang('no application icon'));
        }
    }

    return array('line' => $line, 'pill' => null, 'attention' => false);
}

/**
 * Why the site links no icon for the chosen site icon, as
 * pg_site_icon_page_head() finds it: '' when it is linked or none is chosen,
 * not_png, missing (no such file in Files) or engine (a PNG whose sizes
 * could not be drawn). Reads the disk, draws nothing.
 *
 * @param string $name pg_site_icon_name()
 * @return string
 */
function pg_seo_fold_site_icon_fault($name)
{
    $name = trim((string) $name);

    if ($name === '') {
        return '';
    }

    $kind = pg_site_icon_kind($name);

    if ($kind === '') {
        return 'not_png';
    }

    $source = pg_site_icon_source_path($name);

    if ($source === '') {
        return 'missing';
    }

    return (($kind === 'png') && pg_site_icon_failed(pg_site_icon_stamp($name, $source))) ? 'engine' : '';
}

/**
 * Social sharing's line: the share card on or off where it can be switched,
 * then the default share image when one is chosen.
 *
 * @param bool|null $card  the Share card switch, null where it is not drawn
 * @param string    $image the Default Share Image, '' for none
 * @param bool      $drawn this server draws the card (pg_share_card_active());
 *                         switched on where it cannot, pages share the
 *                         default image instead
 * @return array line, pill, attention
 */
function pg_seo_fold_social($card, $image, $drawn = true)
{
    $chosen = (trim((string) $image) !== '');
    $undrawn = ($card === true) && !$drawn;

    if ($card === null) {
        $line = $chosen ? lang('Default share image chosen') : lang('No default share image');
    } else {
        $line = $card ? ($undrawn ? lang('Share card on, but this server cannot draw it') : lang('Share card on')) : lang('Share card off');

        if ($chosen) {
            $line .= ' · ' . lang('default share image chosen');
        }
    }

    return array('line' => $line, 'pill' => $undrawn ? array(lang('Not drawn'), 'pg-tone-amber') : null, 'attention' => $undrawn);
}

/**
 * Which Google Merchant blocks the site prints on a physical product: each
 * needs the country, the shipping block a shipping rate and the return block
 * a return window, one without the other (pg_product_merchant_jsonld_parts()).
 * Without a rate the shipping methods answer, for their zones' countries.
 *
 * @param string $country       the Merchant Country, '' for none
 * @param int    $shipping_rate minor units, -1 for none
 * @param int    $return_days   -1 for none
 * @param bool   $methods       a shipping method may be told (pg_shipping_markup_methods())
 * @return string both, shipping, returns, methods, methods_returns or '' for none
 */
function pg_seo_fold_merchant_told($country, $shipping_rate, $return_days, $methods = false)
{
    $named = (trim((string) $country) !== '');
    $shipping = $named && ((int) $shipping_rate >= 0);
    $returns = $named && ((int) $return_days >= 0);

    if ($methods && ((int) $shipping_rate < 0)) {
        return $returns ? 'methods_returns' : 'methods';
    }

    if ($shipping && $returns) {
        return 'both';
    }

    return $shipping ? 'shipping' : ($returns ? 'returns' : '');
}

/**
 * Structured data's line: on or off, and the Google Merchant blocks the
 * site prints.
 *
 * @param bool   $on       the structured data switch
 * @param string $merchant pg_seo_fold_merchant_told()
 * @return array line, pill, attention
 */
function pg_seo_fold_structured($on, $merchant)
{
    if (!$on) {
        return array('line' => lang('Off'), 'pill' => null, 'attention' => false);
    }

    $told = array(
        'both'     => lang('shipping and returns told to Google Merchant'),
        'shipping' => lang('shipping told to Google Merchant'),
        'returns'  => lang('returns told to Google Merchant'),
        'methods'  => lang('shipping told from the shipping methods'),
        'methods_returns' => lang('shipping told from the shipping methods, returns told too'),
    );

    return array(
        'line'      => lang('On') . (isset($told[(string) $merchant]) ? ' · ' . $told[(string) $merchant] : ''),
        'pill'      => null,
        'attention' => false,
    );
}

/**
 * AI crawlers' line: training, the assistants where the firewall's switches
 * are drawn, and llms.txt when it is published.
 *
 * @param array $facts    pg_ai_crawler_settings_from_row(): training, agents, llms
 * @param bool  $firewall whether the firewall's AI switches are drawn
 * @return array line, pill, attention
 */
function pg_seo_fold_ai($facts, $firewall)
{
    $parts = array(!empty($facts['training']) ? lang('Training allowed') : lang('Training not allowed'));

    if ($firewall) {
        $parts[] = !empty($facts['agents']) ? lang('assistants let in') : lang('assistants kept out');
    }

    if (!empty($facts['llms'])) {
        $parts[] = lang('llms.txt published');
    }

    return array('line' => implode(' · ', $parts), 'pill' => null, 'attention' => false);
}
