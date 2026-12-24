<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Web Designer Portfolio": a freelance web designer's
 * site. A home page with selected work, the services and what clients
 * say; the work list with filters by kind of project and one case-study
 * page per project; the services with three packages, the way of working,
 * the about page (story, skills, tools, experience) and the questions; a
 * project brief the client follows from their account, with its status
 * and the designer's messages; a contact page whose messages become
 * conversations, the Journal (the blog) with its post page, a newsletter,
 * the sign-in and account pages, a staff area (the new case study form,
 * the briefs, the blog and staff directory forms), a help center that
 * searches the whole site and the e-mails. Built on Bootstrap 5. Read by
 * pg_design_templates() (includes/fn/designer.php).
 *
 * The pages are built in includes/design_templates/pinegrap-portfolio/
 * (not read as templates of their own): parts.php holds the node builders,
 * the designer's data and the parts every page repeats; mail.php the
 * e-mail builders; pages_public.php, work.php, briefs.php, standard.php
 * and account.php the pages and widgets. Each is included here in this one
 * scope, in that order, and uses the variables the files before it set.
 * parts.php keeps the sample case studies in $projects, so no part's
 * return is kept under that name.
 *
 * Opening the template gives the site the newsletter's contact group
 * ('contact_groups'), made once and found again by its name the next time
 * (_pg_tpl_contact_groups()); the designer sends new case studies and
 * Journal posts to it by hand. There is no shop: a website is quoted, not
 * bought through a cart.
 *
 * A case study is a record of the Projects form, a collection: the staff
 * add one on the new case study page and the lists show it at once,
 * filtered by the address (?category=). A brief is a record of the Project
 * Briefs form; a visitor without an account gets one (auto-registration),
 * so the brief's page and My Briefs show it at once. Its Status is an
 * office-use-only field the designer changes in the control panel; the
 * messages under it are the page's comments, mailed to the client and to
 * the designer.
 *
 * Placeholders, filled when the template is opened (pg_design_template_prepare()):
 *   {{page:<key>}}                  address of the template page with that key
 *   {{tab:<key>}}                   that page in a widget setting; its id once published
 *   {{folder:<key>}}                id of that template folder
 *   {{contact_group:<key>}}         id of a contact group below
 *   {{site_name}}, {{site_email}}, {{year}}
 * See includes/design_templates/hello-pinegrap.php for widgets, shared
 * components and 'requires'.
 *
 * The version follows the template, not the software: raise it whenever the
 * pages change, so a design records which edition it started from.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The parts set variables of their own in this scope, so what each returns
// is kept under a _part name ($projects is parts.php's sample data). The
// public part returns its pages only.
$portfolio_dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-portfolio';
include $portfolio_dir . '/parts.php';
include $portfolio_dir . '/mail.php';
$public_part   = include $portfolio_dir . '/pages_public.php';
$work_part     = include $portfolio_dir . '/work.php';
$brief_part    = include $portfolio_dir . '/briefs.php';
$standard_part = include $portfolio_dir . '/standard.php';
$account_part  = include $portfolio_dir . '/account.php';

// The pages in the order the editor lists them: the visitor's pages, the
// work, the briefs, the standard pages, the account and staff pages, the
// e-mails last of each part.
$pages   = array_merge($public_part, $work_part['pages'], $brief_part['pages'], $standard_part['pages'], $account_part['pages']);
$widgets = array_merge($work_part['widgets'], $brief_part['widgets'], $standard_part['widgets'], $account_part['widgets']);

// ── Search sections ─────────────────────────────────────────────────────
// The parts of the pages the site search points a result at (Search and
// SERP in the editor's options): a result that matches one links to it,
// the words are marked when the visitor arrives, and the page's structured
// data names it. A part is found by its id ('#…') or by the name it has in
// the layer tree, once per page; it keeps an id it already has. The topics
// are words a visitor may search for that the part does not say itself.
// The services, the packages, the way of working, the about page, the
// questions and the privacy notice are marked where they are built.
$search_sections = array(
    'contact' => array(
        lang('Contact Details') => array('contact-details', lang('address, phone, e-mail, answer time, location')),
        lang('Inbox Note')      => array('inbox-note', lang('answer, reply, conversation, inbox')),
    ),
);
$searchable_tree = function ($node, $marks, &$used) use (&$searchable_tree) {
    if (!is_array($node)) return $node;
    if (isset($node['props']) && is_array($node['props'])) {
        $p = $node['props'];
        $name = isset($p['customName']) ? (string)$p['customName'] : (isset($p['_label']) ? (string)$p['_label'] : '');
        $key = null;
        if (!empty($p['id']) && isset($marks['#' . $p['id']]) && !isset($used['#' . $p['id']])) {
            $key = '#' . $p['id'];
        } elseif ($name !== '' && isset($marks[$name]) && !isset($used[$name])) {
            $key = $name;
        }
        if ($key !== null) {
            $used[$key] = true;
            if (empty($p['id'])) $node['props']['id'] = $marks[$key][0];
            $node['props']['searchSection'] = true;
            if ($marks[$key][1] !== '') $node['props']['searchKeywords'] = $marks[$key][1];
        }
    }
    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as $i => $child) $node['children'][$i] = $searchable_tree($child, $marks, $used);
    }
    return $node;
};
foreach ($pages as $i => $p) {
    if (!isset($search_sections[$p['key']])) continue;
    $used = array();
    $pages[$i]['tree'] = $searchable_tree($p['tree'], $search_sections[$p['key']], $used);
}

// ── The template's own look ─────────────────────────────────────────────
// Two fonts: a strong geometric sans for the headings and the figures, a
// quiet sans for the rest.
$portfolio_fonts = array(
    array('family' => 'Space Grotesk', 'weights' => array('500', '700'), 'enabled' => true),
    array('family' => 'Inter', 'weights' => array('400', '500', '600', '700', '800'), 'enabled' => true),
);

// The template's own CSS in User Styles. Every class is named pdp- (the
// forum template owns pf-); no block rule's class is named here. Selectors
// use descendants and pseudo-classes only, so they hold on the editor's
// canvas too. Colours are tokens only, so they follow any palette in both
// themes; a tint mixed with color-mix() comes after a plain fallback.
$portfolio_css = implode("\n", array(
    '[data-pg-look="bold"],[data-pg-look="bold"] [data-bs-theme],[data-pg-look=""],[data-pg-look=""] [data-bs-theme]{--pg-font-heading:"Space Grotesk",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;'
        . '--pg-font-body:"Inter",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;'
        . '--pg-heading-weight:700;--pg-display-weight:700;--pg-heading-tracking:-.02em;--pg-heading-line-height:1.1}',
    'h1,h2,h3,h4,h5,h6,.h1,.h2,.h3,.h4,.h5,.h6,.display-1,.display-2,.display-3,.display-4,.display-5,.display-6{font-family:var(--pg-font-heading)}',
    'body{font-family:var(--pg-font-body)}',
    // Large titles and figures: the heading font, drawn a little tighter.
    '.pdp-display{font-family:var(--pg-font-heading);letter-spacing:-.02em}',
    // The small line over a title: spaced capitals.
    '.pdp-eyebrow{letter-spacing:.14em;font-size:.75rem}',
    // The designer's name in the header, in the heading font.
    '.pdp-brand{font-family:var(--pg-font-heading);font-weight:700;letter-spacing:-.01em}',
    // The home page's first section: a soft wash of the palette's colour.
    '.pdp-hero{background-color:var(--bs-tertiary-bg)}',
    '@supports (background-color:color-mix(in srgb,red 8%,blue)){.pdp-hero{background-image:linear-gradient(160deg,color-mix(in srgb,var(--bs-primary) 8%,var(--bs-body-bg)) 0%,var(--bs-body-bg) 65%);background-color:var(--bs-body-bg)}}',
    // Case-study cards rise a little under the pointer.
    '.pdp-lift{transition:transform .2s ease}',
    '.pdp-lift:hover,.pdp-lift:focus-visible,.pdp-lift:focus-within{transform:translateY(-4px)}',
    '@media (prefers-reduced-motion:reduce){.pdp-lift{transition:none}.pdp-lift:hover,.pdp-lift:focus-visible,.pdp-lift:focus-within{transform:none}}',
    // From 1200 to 1400 px the header's links and buttons share one row with
    // the name: the links are set a size smaller and closer together.
    '@media (min-width:1200px) and (max-width:1399.98px){.pdp-nav{--bs-nav-link-font-size:.875rem;--bs-navbar-nav-link-padding-x:.375rem}}',
    // Dark theme, grey sections (the account bar, page headers, grey bands):
    // the palette's primary and second colours are made readable on the
    // page background and fall to about 4:1 on this lighter grey. Links,
    // eyebrows and outline buttons there take the primary's emphasis tint,
    // lightened a fifth towards the text colour where the browser mixes
    // colours (some palettes' tint is as dark as the primary itself), and
    // the second colour gives way to the body's second text colour.
    '[data-bs-theme=dark] .bg-body-tertiary :is(.text-primary,.link-primary){color:var(--bs-primary-text-emphasis)!important}',
    '[data-bs-theme=dark] .bg-body-tertiary .btn-outline-primary{--bs-btn-color:var(--bs-primary-text-emphasis)}',
    '@supports (color:color-mix(in srgb,red 50%,blue)){'
        . '[data-bs-theme=dark] .bg-body-tertiary :is(.text-primary,.link-primary){color:color-mix(in srgb,var(--bs-primary-text-emphasis) 80%,var(--bs-emphasis-color))!important}'
        . '[data-bs-theme=dark] .bg-body-tertiary .btn-outline-primary{--bs-btn-color:color-mix(in srgb,var(--bs-primary-text-emphasis) 80%,var(--bs-emphasis-color))}}',
    '[data-bs-theme=dark] .bg-body-tertiary .link-secondary{color:var(--bs-secondary-color)!important}',
    // The same in the light theme (the page header's breadcrumb, a
    // comment's Share and Edit): Warm Mono's second colour reads 4.22:1
    // on this grey.
    '.bg-body-tertiary .link-secondary{color:var(--bs-secondary-color)!important}',
    '[data-bs-theme=dark] .bg-body-tertiary .btn-outline-secondary{--bs-btn-color:var(--bs-secondary-color)}',
    // Pills, tabs and underlined links there (filters, the staff bar) read
    // the link colour: they take the same tint.
    '[data-bs-theme=dark] .bg-body-tertiary .nav{--bs-nav-link-color:var(--bs-primary-text-emphasis)}',
    '@supports (color:color-mix(in srgb,red 50%,blue)){[data-bs-theme=dark] .bg-body-tertiary .nav{--bs-nav-link-color:color-mix(in srgb,var(--bs-primary-text-emphasis) 80%,var(--bs-emphasis-color))}}',
    // The primary's soft tint (the account card, soft bands): a palette's
    // primary and second colours are made readable on the page background
    // and fall under 4.5:1 here with several palettes (Coral 3.41:1, the
    // second colour of Graphite 3.16:1). Text, links and outline buttons
    // take the colour's emphasis tint, Bootstrap's pair for a soft tint.
    '.bg-primary-subtle :is(.text-primary,.link-primary){color:var(--bs-primary-text-emphasis)!important}',
    '.bg-primary-subtle :is(.btn-outline-primary,.btn-link){--bs-btn-color:var(--bs-primary-text-emphasis)}',
    '.bg-primary-subtle .link-secondary{color:var(--bs-secondary-text-emphasis)!important}',
    '.bg-primary-subtle .btn-outline-secondary{--bs-btn-color:var(--bs-secondary-text-emphasis)}',
    // A solid button on a dark ground: several palettes' colours are as dark
    // as the ground itself (Graphite, Warm Mono, the second colour of Royal
    // and Plum), so the button keeps an edge mixed from its own text colour.
    '[data-bs-theme=dark] :is(.btn-primary,.btn-secondary){--bs-btn-border-color:color-mix(in srgb,var(--bs-btn-color) 35%,var(--bs-btn-bg))}',
));

return array(
    'name'        => lang('Web Designer Portfolio'),
    'version'     => '1.0.12',
    'framework'   => 'bootstrap5',
    'order'       => 72,
    'icon'        => 'bi-vector-pen',
    'description' => lang('A freelance web designer: selected work with a case study per project and filters by kind, services with three packages, the way of working, about and questions, a project brief the client follows from their account, a newsletter, the Journal, an inbox, a staff area and a help center that searches the whole site.'),

    // The theme the template is made for; the operator can pick another
    // before opening it, and change it later in the editor. The e-mails'
    // inline colours are this palette's graphite. The template's own look
    // travels in its User Styles ('assets'), so it holds under any look and
    // palette.
    'look'        => 'bold',
    'palette'     => 'graphite',
    'palettes'    => array('deep-teal', 'warm-mono', 'graphite'),
    'looks'       => array('bold', 'layered'),

    // What the installer lists on the template's card, after the points
    // every template shares.
    'highlights'  => array(
        lang('Selected work with a case-study page per project, filters by kind of project, and six sample case studies the staff replace from a form.'),
        lang('Services with three packages, the way of working week by week, an about page with skills, tools and experience, and the questions clients ask.'),
        lang('A project brief with its own page, status and the designer\'s messages, followed from the client\'s account.'),
        lang('A newsletter, the Journal, an inbox, a staff area with the briefs and a help center.'),
    ),

    // Made (or found again) when the template is opened; see _pg_tpl_folders().
    'folders'     => array(
        'root'         => array('name' => 'pinegrap_portfolio', 'access' => 'public'),
        'public'       => array('name' => 'public', 'parent' => 'root', 'access' => 'public'),
        'registration' => array('name' => 'registration', 'parent' => 'root', 'access' => 'registration'),
        'private'      => array('name' => 'private', 'parent' => 'root', 'access' => 'private'),
    ),

    'contact_groups' => array(
        'newsletter' => array(
            'name'         => lang('Portfolio Newsletter'),
            'description'  => lang('The addresses left on the newsletter form of the web designer\'s site.'),
            'subscription' => true,
        ),
    ),

    'pages'       => $pages,

    // The sector's own pages, compared beside home by the likeness test
    // (pg_design_template_likeness_pages()).
    'signature_pages' => array('work', 'project', 'services', 'process'),

    'widgets'     => $widgets,

    'shared'      => array(
        'account_bar'  => array('name' => lang('Portfolio Account Bar'), 'tree' => $account_bar_tree()),
        'notice'       => array('name' => lang('Portfolio Notice'), 'tree' => $notice()),
        'header'       => array('name' => lang('Portfolio Header'), 'tree' => $header()),
        'footer'       => array('name' => lang('Portfolio Footer'), 'tree' => $footer()),
        'staff_bar'    => array('name' => lang('Portfolio Staff Bar'), 'tree' => $staff_bar()),
        'brief_band'   => array('name' => lang('Portfolio Brief Band'), 'tree' => $brief_band()),
        'email_header' => array('name' => lang('Portfolio E-mail Header'), 'tree' => $email_header_tree()),
        'email_footer' => array('name' => lang('Portfolio E-mail Footer'), 'tree' => $email_footer_tree()),
    ),

    // The template's own look: the Portfolio blocks' rules (the studio hero
    // and the case study the pages place) and its pdp- rules in one User
    // Styles entry, and its two fonts.
    'assets'      => array(
        'css'   => pg_design_template_user_styles(array('portfolio-studio', 'portfolio-case'), $portfolio_css),
        'fonts' => json_encode($portfolio_fonts),
    ),
);
