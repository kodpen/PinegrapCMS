<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Bike Shop": a bicycle shop with a repair workshop. The
 * home opens on the workbench (the workshop's load this week beside the
 * newest bikes), then the next group ride, the bike fit and the parts by
 * group; the Workshop, Sizes, Bike Fit and Group Rides pages are its own;
 * repairs and fits are requests followed from My Account; bikes, parts,
 * accessories and workshop vouchers are the catalog with the shop.
 *
 * The pages are built in the files of pinegrap-bikeshop/, included here in
 * one scope in this order: parts.php (data and node helpers), cards.php
 * (shared parts and cards), mail.php (e-mail page parts), then the page
 * files, account.php last. Each page file returns its pages and widgets;
 * this file merges them, marks the contact page's search sections and adds
 * the look, the fonts and the pbs- rules.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

$bikeshop_dir = __DIR__ . '/pinegrap-bikeshop';
include $bikeshop_dir . '/parts.php';
include $bikeshop_dir . '/cards.php';
include $bikeshop_dir . '/mail.php';
$public_part   = include $bikeshop_dir . '/pages_public.php';
$requests_part = include $bikeshop_dir . '/requests.php';
$rides_part    = include $bikeshop_dir . '/rides.php';
$shop_part     = include $bikeshop_dir . '/shop.php';
$standard_part = include $bikeshop_dir . '/standard.php';
$account_part  = include $bikeshop_dir . '/account.php';

$bikeshop_pages = array();
$bikeshop_widgets = array();
foreach (array($public_part, $requests_part, $rides_part, $shop_part, $standard_part, $account_part) as $part) {
    foreach ($part['pages'] as $p) $bikeshop_pages[] = $p;
    foreach ($part['widgets'] as $key => $w) $bikeshop_widgets[$key] = $w;
}

// The support center's search sections the page files leave to the
// assembly: page key => layer name => anchor id and the topics a visitor
// may search for that the part does not say itself.
$search_sections = array(
    'contact' => array(
        lang('Contact Details') => array('contact-details', lang('address, phone, opening hours, workshop drop-off')),
        lang('Inbox Note')      => array('inbox-note', lang('answer, reply, conversation, inbox')),
    ),
);
$mark_sections = function (&$node, $names) use (&$mark_sections) {
    if (!is_array($node)) return;
    $label = isset($node['props']['_label']) ? (string)$node['props']['_label'] : '';
    if ($label !== '' && isset($names[$label]) && empty($node['props']['searchSection'])) {
        $node['props']['id'] = $names[$label][0];
        $node['props']['searchSection'] = true;
        $node['props']['searchKeywords'] = $names[$label][1];
    }
    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$child) $mark_sections($child, $names);
        unset($child);
    }
};
foreach ($bikeshop_pages as &$p) {
    if (isset($search_sections[$p['key']])) $mark_sections($p['tree'], $search_sections[$p['key']]);
}
unset($p);

// The template's own rules: the condensed display face on headings and the
// brand, the orange edge of the workbench, prices in tabular figures, the
// ride card's top rule, a product card's description cut to three lines,
// the workbench's shop column hidden when the shop leaves it empty, and the
// sign-in widgets' cards squared with the orange top edge (their layout is
// the widget's own starter). The two fonts are declared only under the
// template's own look and with no look chosen: another look brings its own.
$bikeshop_css = '[data-pg-look="technical"], [data-pg-look="technical"] [data-bs-theme], [data-pg-look=""], [data-pg-look=""] [data-bs-theme] {
  --pg-font-heading: "Saira Condensed", "Arial Narrow", sans-serif;
  --pg-font-body: "Schibsted Grotesk", system-ui, sans-serif;
}
.pbs-display, .pbs-brand { font-family: var(--pg-font-heading); letter-spacing: .02em; }
.pbs-bench-shop:not(:has(*)) { display: none; }
.pbs-brand { font-weight: 800; line-height: 1; }
.pbs-card-text { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 3; line-clamp: 3; overflow: hidden; }
.pbs-card-text > :last-child { margin-bottom: 0; }
.pbs-row-picture { width: 7rem; }
.pbs-display { font-weight: 700; line-height: 1.05; }
.pbs-eyebrow { letter-spacing: .12em; }
.pbs-hero .breadcrumb { --bs-breadcrumb-divider: "/"; }
.pbs-mark { border-color: var(--bs-primary) !important; }
.pbs-price { font-variant-numeric: tabular-nums; white-space: nowrap; }
.pbs-ride { border-top: 4px solid var(--bs-primary) !important; }
.pbs-sign-in .card { border: 0; border-top: 4px solid var(--bs-primary); border-radius: 0; }
.pbs-workbench { background-image: linear-gradient(90deg, rgba(var(--bs-emphasis-color-rgb), .04) 1px, transparent 1px); background-size: 24px 24px; }
@media (prefers-reduced-motion: reduce) {
  .pbs-ride { transition: none; }
}';

// The price of a service booked online, in minor units of the site's base
// currency; the dollar's figure for a currency without its own.
$booking_price = function (array $prices) use ($base_currency) {
    return 100 * (isset($prices[$base_currency]) ? $prices[$base_currency] : $prices['USD']);
};

return array(
    'name'        => lang('Bike Shop'),
    'version'     => '1.0.20',
    'framework'   => 'bootstrap5',
    'order'       => 147,
    'icon'        => 'bi-bicycle',
    'description' => lang('A bicycle shop with a repair workshop: the workshop\'s week on the home, service and bike fit requests followed from the account, frame sizes, group rides by date, bikes, parts and vouchers in the shop, and News.'),
    'highlights'  => array(
        lang('Workshop board with this week\'s load and the next free drop-off'),
        lang('Service and bike fit requests with status and messages'),
        lang('Frame size chart and bike fit packages'),
        lang('Group rides by date, pace and drop rule'),
        lang('Bikes, parts, accessories and workshop vouchers in the shop'),
    ),
    'look'        => 'technical',
    'palette'     => 'amber',
    'palettes'    => array('terracotta', 'warm-mono', 'amber'),
    'looks'       => array('technical', 'layered'),
    'features'    => array('commerce', 'forms'),
    'signature_pages' => array('workshop', 'sizes', 'fit', 'rides'),
    // A bike fit at a free time on the booking page: the fit packages with
    // the fitting studio's hours (parts.php's $opening_hours).
    'booking'     => array(
        'services' => array(
            array('name' => $fit_kinds['basic']['title'], 'minutes' => 60, 'price' => $booking_price($fit_prices['basic'])),
            array('name' => $fit_kinds['full']['title'], 'minutes' => 150, 'price' => $booking_price($fit_prices['full'])),
            array('name' => $fit_kinds['cleat']['title'], 'minutes' => 30, 'price' => $booking_price($fit_prices['cleat'])),
        ),
        'staff' => array('hours' => array(
            2 => array(array('10:00', '17:00')),
            3 => array(array('10:00', '17:00')),
            4 => array(array('10:00', '17:00')),
            5 => array(array('10:00', '17:00')),
            6 => array(array('10:00', '16:00')),
        )),
    ),
    'catalog'     => $shop_part['catalog'],
    'contact_groups' => array(
        'newsletter' => array(
            'name'         => lang('Newsletter'),
            'description'  => lang('Riders who get the shop\'s news, new bikes and group rides by e-mail.'),
            'subscription' => true,
        ),
    ),
    'folders'     => array(
        'root'         => array('name' => lang('Bike Shop'), 'access' => 'public'),
        'public'       => array('name' => lang('Public'), 'access' => 'public', 'parent' => 'root'),
        'registration' => array('name' => lang('Members'), 'access' => 'registration', 'parent' => 'root'),
        'private'      => array('name' => lang('Staff'), 'access' => 'private', 'parent' => 'root'),
    ),
    'pages'       => $bikeshop_pages,
    'widgets'     => $bikeshop_widgets,
    'shared'      => array(
        'account_bar'  => array('name' => lang('Bike Shop: Account Bar'), 'tree' => $account_bar_tree()),
        'notice'       => array('name' => lang('Bike Shop: Notice'), 'tree' => $notice()),
        'header'       => array('name' => lang('Bike Shop: Header'), 'tree' => $header()),
        'footer'       => array('name' => lang('Bike Shop: Footer'), 'tree' => $footer()),
        'staff_bar'    => array('name' => lang('Bike Shop: Staff Bar'), 'tree' => $staff_bar()),
        'email_header' => array('name' => lang('Bike Shop: E-mail Header'), 'tree' => $email_header_tree()),
        'email_footer' => array('name' => lang('Bike Shop: E-mail Footer'), 'tree' => $email_footer_tree()),
    ),
    'assets'      => array(
        'css'   => pg_design_template_user_styles(array('pg-bike-num', 'pg-bike-key'), $bikeshop_css),
        'fonts' => json_encode(array(
            array('family' => 'Saira Condensed', 'weights' => array(400, 600, 700, 800), 'enabled' => true),
            array('family' => 'Schibsted Grotesk', 'weights' => array(400, 500, 600, 700), 'enabled' => true),
        )),
    ),
);
