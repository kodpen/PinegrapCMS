<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The capabilities of a "Describe it" plan: what a site does beyond its
 * content pages and its kit (member posting, collections with a form, a
 * list and a detail page, booking, events, courses), each taken from the
 * design template that ships it, with its pages, folders and forms. The
 * plan asks for a capability by rule (a plan page's name) or when the
 * model names it from this list; what the brief asks that the list cannot
 * make is said on the plan screen before the run.
 *
 * Memory: docs/memory/designer/site-plan-capabilities.md
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// What the brief asks that no capability can make, named at most.
define('PG_SITE_CAPABILITY_CANNOT', 3);

/**
 * The capabilities in the order the plan screen lists them. 'template' is
 * the shipped template the pages are taken from; 'pages' its page keys,
 * the first the one a plan page of the same kind stands for; 'needs' the
 * kit's parts the pages link to (pg_site_kit_parts()); 'words' folded
 * address parts a plan page's name or address asks for it by; 'chip' the
 * brief's page chip that asks for it by its whole name. Pure.
 *
 * @return array key => template, pages, needs, words, chip
 */
function pg_site_capability_items()
{
    return array(
        'forum'    => array(
            'template' => 'pinegrap-forum',
            'pages'    => array('forum', 'board', 'topic', 'new_topic', 'my_topics', 'report', 'staff_topics', 'staff_reports', 'staff_report', 'email_topic_new', 'email_report_new', 'email_report_received'),
            'needs'    => array('account', 'staff'),
            'words'    => array('forum', 'forumlar', 'topluluk', 'community'),
            'chip'     => '',
        ),
        'listings' => array(
            'template' => 'pinegrap-realestate',
            'pages'    => array('listings', 'listing', 'listing_new'),
            'needs'    => array('account', 'staff'),
            'words'    => array('listings', 'ilanlar', 'ilan', 'portfoy'),
            'chip'     => '',
        ),
        'jobs'     => array(
            'template' => 'pinegrap-recruitment',
            'pages'    => array('jobs', 'job', 'job_new', 'apply', 'application_view', 'my_applications', 'staff_applications', 'email_application_new', 'email_application_received'),
            'needs'    => array('account', 'staff'),
            'words'    => array('jobs', 'careers', 'kariyer', 'vacancies', 'acik-pozisyonlar'),
            'chip'     => '',
        ),
        'fleet'    => array(
            'template' => 'pinegrap-carrental',
            'pages'    => array('fleet', 'car', 'car_new', 'book', 'booking_view', 'my_bookings', 'staff_bookings', 'email_booking_new', 'email_booking_received'),
            'needs'    => array('account', 'staff'),
            'words'    => array('fleet', 'filo', 'filomuz', 'rentals', 'kiralama'),
            'chip'     => '',
        ),
        'booking'  => array(
            'template' => 'pinegrap-salon',
            'pages'    => array('book_online', 'appointment', 'appointment_view', 'my_appointments', 'email_appointment_new', 'email_appointment_received'),
            'needs'    => array('account'),
            'words'    => array('booking', 'book', 'randevu', 'rezervasyon', 'appointment', 'appointments'),
            'chip'     => 'booking',
        ),
        'events'   => array(
            'template' => 'pinegrap-events',
            'pages'    => array('events', 'event_view', 'calendar', 'calendar_event', 'event_new', 'registration', 'registration_view', 'my_registrations', 'tickets', 'email_registration_new', 'email_registration_received'),
            'needs'    => array('account', 'staff'),
            'words'    => array('events', 'etkinlik', 'etkinlikler', 'calendar', 'takvim'),
            'chip'     => 'events',
        ),
        'courses'  => array(
            'template' => 'pinegrap-courses',
            'pages'    => array('courses', 'my_courses', 'enrolment', 'enrolment_view', 'assignment', 'assignment_view', 'my_assignments', 'staff_enrolments', 'staff_assignments', 'email_enrolment_new', 'email_enrolment_received', 'email_assignment_new', 'email_assignment_received'),
            'needs'    => array('account', 'staff'),
            'words'    => array('courses', 'kurs', 'kurslar', 'egitim', 'egitimler', 'classes'),
            'chip'     => 'courses',
        ),
    );
}

/**
 * The capabilities' names in the panel's language, by key.
 *
 * @return array
 */
function pg_site_capability_names()
{
    return array(
        'forum'    => lang('Member posting (forum)'),
        'listings' => lang('Listings'),
        'jobs'     => lang('Job openings and applications'),
        'fleet'    => lang('Rentals and their bookings'),
        'booking'  => lang('Online booking'),
        'events'   => lang('Events and registration'),
        'courses'  => lang('Courses and enrolment'),
    );
}

/**
 * What each capability is, for the model's list: one line a key.
 *
 * @return array key => line
 */
function pg_site_capability_lines()
{
    return array(
        'forum'    => 'members start topics and reply, moderators keep it tidy',
        'listings' => 'a list of items the staff add (houses, products to show, places), each with its page',
        'jobs'     => 'job openings with an application form, applicants follow theirs',
        'fleet'    => 'items to rent (cars, boats, equipment) with a booking request form',
        'booking'  => 'visitors book a time with the business online',
        'events'   => 'a list and calendar of events, with registration (tickets when the shop is on)',
        'courses'  => 'courses with enrolment and assignments for students',
    );
}

/**
 * The capability a plan page stands for, read from its name and address
 * as pg_site_plan_kit_role() reads a kit page's kind; '' for none. Pure.
 *
 * @param string $name    the page's name
 * @param string $address its address
 * @return string
 */
function pg_site_capability_role($name, $address)
{
    $chips = function_exists('pg_site_brief_page_names') ? pg_site_brief_page_names() : array();
    $key = pg_site_plan_name_key($name);
    $tokens = array_merge(explode('-', pg_site_plan_fold($name)), explode('-', pg_site_plan_fold($address)));
    $folded = pg_site_plan_fold($name);

    foreach (pg_site_capability_items() as $cap => $item) {
        foreach ($item['words'] as $word) {
            if (strpos($word, '-') !== false ? strpos('-' . $folded . '-', '-' . $word . '-') !== false : in_array($word, $tokens, true)) {
                return $cap;
            }
        }
        if ($item['chip'] !== '' && $key !== '' && isset($chips[$item['chip']]) && pg_site_plan_name_key($chips[$item['chip']]) === $key) {
            return $cap;
        }
    }

    return '';
}

/**
 * The capabilities a plan asks for, in the list's order: those a plan
 * page asks for by its name (pg_site_capability_role()) and those the
 * model named (only keys of the list). Pure.
 *
 * @param array $pages pg_site_plan_pages()
 * @param mixed $named the model's capabilities
 * @return string[] keys
 */
function pg_site_capability_asked($pages, $named)
{
    $want = array();

    foreach (is_array($pages) ? $pages : array() as $p) {
        $cap = pg_site_capability_role(isset($p['name']) ? (string) $p['name'] : '', isset($p['address']) ? (string) $p['address'] : '');
        if ($cap !== '') {
            $want[$cap] = true;
        }
    }
    foreach (is_array($named) ? $named : array() as $key) {
        if (is_string($key)) {
            $want[strtolower(trim($key))] = true;
        }
    }

    return array_values(array_filter(array_keys(pg_site_capability_items()), function ($key) use ($want) {
        return isset($want[$key]);
    }));
}

/**
 * The kit's parts the asked capabilities need; the shop too for events
 * while the shop is on (tickets are sold through it). Pure.
 *
 * @param string[] $keys    pg_site_capability_asked()
 * @param bool     $shop_on the shop is switched on (ECOMMERCE)
 * @return string[] part names, not resolved
 */
function pg_site_capability_needs($keys, $shop_on)
{
    $items = pg_site_capability_items();
    $parts = array();

    foreach (is_array($keys) ? $keys : array() as $key) {
        if (isset($items[$key])) {
            $parts = array_merge($parts, $items[$key]['needs']);
        }
        if ($key === 'events' && $shop_on) {
            $parts[] = 'shop';
        }
    }

    return array_values(array_unique($parts));
}

/**
 * What the brief asks that the list cannot make, as the model named it:
 * short plain phrases, each once, at most PG_SITE_CAPABILITY_CANNOT; and a line
 * for tickets while the shop is off. Pure.
 *
 * @param mixed    $named   the model's cannot list
 * @param string[] $keys    pg_site_capability_asked()
 * @param bool     $shop_on the shop is switched on
 * @return string[]
 */
function pg_site_capability_cannot($named, $keys, $shop_on)
{
    $out = array();
    $seen = array();

    foreach (is_array($named) ? $named : array() as $phrase) {
        if (!is_string($phrase) || count($out) >= PG_SITE_CAPABILITY_CANNOT) {
            continue;
        }
        $phrase = pg_sketch_ai_plain($phrase, 80);
        $key = pg_site_plan_name_key($phrase);
        if ($phrase !== '' && !isset($seen[$key])) {
            $seen[$key] = true;
            $out[] = $phrase;
        }
    }
    if (!$shop_on && in_array('events', is_array($keys) ? $keys : array(), true)) {
        $out[] = lang('Selling tickets online, while the shop is switched off');
    }

    return $out;
}

/**
 * Who may open a capability's page, from its template folder's access:
 * 'everyone' (public), 'members' (registration, membership) or 'staff'
 * (private, and any other). Pure.
 *
 * @param string $access a template folder's access
 * @return string
 */
function pg_site_capability_access($access)
{
    $who = array('public' => 'everyone', 'registration' => 'members', 'membership' => 'members');

    return isset($who[$access]) ? $who[$access] : 'staff';
}

/**
 * The capabilities' rows on the plan screen: a capability's pages taken
 * from its template, each with its name (the template's title), address
 * (the template's page name, unique after $taken and the site's), who may
 * open it, whether it holds a form and whether the site already used its
 * address. A plan page of the same kind stands for the capability's first
 * page ('stands': its key => the plan page's address), whose row the
 * screen then holds back. A capability whose template is missing is left
 * out and named under 'missing'. Pure apart from $site.
 *
 * @param string[]      $keys      pg_site_capability_asked()
 * @param array         $templates template id => template (pages, folders)
 * @param array         $pages     pg_site_plan_pages()
 * @param array         $taken     address => true: the kit's rows
 * @param callable|null $site      function (string $name): bool
 * @param bool          $shop_on   the shop is switched on; a page that only
 *                                 sells is no row without it
 * @return array caps (key, name, folders, forms), rows (key, cap, name, address, who, form, elsewhere), stands, missing
 */
function pg_site_capability_rows($keys, $templates, $pages, $taken = array(), $site = null, $shop_on = true)
{
    $site = is_callable($site) ? $site : null;
    $items = pg_site_capability_items();
    $names = pg_site_capability_names();
    $max = pg_site_plan_limits()['address'];
    $taken = is_array($taken) ? $taken : array();
    $out = array('caps' => array(), 'rows' => array(), 'stands' => array(), 'missing' => array());

    foreach (is_array($pages) ? $pages : array() as $p) {
        $address = isset($p['address']) ? (string) $p['address'] : '';
        $taken[$address] = true;
        $cap = pg_site_capability_role(isset($p['name']) ? (string) $p['name'] : '', $address);
        if ($cap !== '' && in_array($cap, (array) $keys, true) && !isset($out['stands'][$items[$cap]['pages'][0]])) {
            $out['stands'][$items[$cap]['pages'][0]] = $address;
        }
    }

    foreach (is_array($keys) ? $keys : array() as $cap) {
        if (!isset($items[$cap])) {
            continue;
        }
        $tpl = isset($templates[$items[$cap]['template']]) ? $templates[$items[$cap]['template']] : null;
        $by_key = array();
        foreach ((is_array($tpl) && isset($tpl['pages'])) ? $tpl['pages'] : array() as $p) {
            if (isset($p['key'])) {
                $by_key[$p['key']] = $p;
            }
        }
        if (!$by_key) {
            $out['missing'][] = $cap;
            continue;
        }

        $folders = array();
        $forms = array();

        foreach ($items[$cap]['pages'] as $key) {
            if (!isset($by_key[$key]) || (!$shop_on && _pg_site_capability_sells($tpl, $key))) {
                continue;
            }
            $p = $by_key[$key];
            $folder = isset($p['folder']) ? (string) $p['folder'] : '';
            $access = isset($tpl['folders'][$folder]['access']) ? (string) $tpl['folders'][$folder]['access'] : '';
            $base = pg_site_plan_fold(isset($p['name']) ? (string) $p['name'] : $key);
            $base = $base !== '' ? $base : pg_site_plan_address($key);
            $address = pg_site_plan_unique($base, $taken, $max, $site);
            $taken[$address] = true;
            $folders[$folder] = true;
            if (isset($p['form'])) {
                $forms[] = $key;
            }

            $out['rows'][] = array(
                'key'       => $key,
                'cap'       => $cap,
                'name'      => pg_sketch_ai_plain(isset($p['title']) ? (string) $p['title'] : $key, pg_site_plan_limits()['name']),
                'address'   => $address,
                'who'       => pg_site_capability_access($access),
                'form'      => isset($p['form']),
                'elsewhere' => $site !== null && call_user_func($site, $base),
            );
        }

        $out['caps'][] = array('key' => $cap, 'name' => $names[$cap], 'template' => $items[$cap]['template'], 'folders' => array_keys($folders), 'forms' => $forms);
    }

    return $out;
}

/**
 * The capabilities a plan answer carries (pg_site_plan_request()): the
 * rows of those asked, their templates read, the addresses after the
 * plan's and the kit's; 'cannot' what the brief asks that the list cannot
 * make, and the name of an asked capability whose template is missing.
 *
 * @param string[]      $keys    pg_site_capability_asked()
 * @param mixed         $cannot  the model's cannot list
 * @param array         $pages   pg_site_plan_pages()
 * @param array|null    $kit     pg_site_plan_kit()
 * @param callable|null $site    pg_site_plan_site_taken()
 * @return array pg_site_capability_rows() and cannot
 */
function pg_site_capability($keys, $cannot, $pages, $kit, $site = null)
{
    $items = pg_site_capability_items();
    $templates = array();

    foreach ($keys as $cap) {
        $id = $items[$cap]['template'];
        $tpl = function_exists('pg_design_template') ? pg_design_template($id) : null;
        if (is_array($tpl) && !empty($tpl['builtin'])) {
            $templates[$id] = $tpl;
        }
    }

    $taken = array();
    foreach ((is_array($kit) && isset($kit['rows'])) ? $kit['rows'] : array() as $r) {
        $taken[$r['address']] = true;
    }

    $shop_on = defined('ECOMMERCE') && ECOMMERCE;
    $out = pg_site_capability_rows($keys, $templates, $pages, $taken, $site, $shop_on);
    $out['cannot'] = pg_site_capability_cannot($cannot, $keys, $shop_on);
    $names = pg_site_capability_names();
    foreach ($out['missing'] as $cap) {
        $out['cannot'][] = $names[$cap];
    }
    unset($out['missing']);

    return $out;
}

// Whether a page of the template only sells: it places a widget of the
// shop. Pure.
function _pg_site_capability_sells($tpl, $key)
{
    foreach ((isset($tpl['widgets']) && is_array($tpl['widgets'])) ? $tpl['widgets'] : array() as $w) {
        if (isset($w['page'], $w['requires']) && $w['page'] === $key && $w['requires'] === 'ecommerce') {
            return true;
        }
    }

    return false;
}

/**
 * A capability's e-mail pages among its pages. Pure.
 *
 * @param string $cap a key of pg_site_capability_items()
 * @return string[] page keys
 */
function pg_site_capability_email_pages($cap)
{
    $items = pg_site_capability_items();

    return array_values(array_filter(isset($items[$cap]) ? $items[$cap]['pages'] : array(), function ($key) {
        return strpos($key, 'email_') === 0;
    }));
}

/**
 * A page part without what the site does not get: a band shared by the
 * template's pages, a widget not carried and a link to a page not made
 * go, and with them whatever is left holding nothing or a heading alone.
 * Pure.
 *
 * @param mixed $node
 * @param array $keys    page key => true: the pages a link may lead to
 * @param array $widgets widget key => true: the widgets carried
 * @return mixed the node, or null when it goes
 */
function _pg_site_capability_strip($node, $keys, $widgets)
{
    if (!is_array($node)) {
        return $node;
    }
    $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
    if (isset($node['type']) && $node['type'] === 'shared_ref') {
        $key = isset($props['templateWidget']) ? (string) $props['templateWidget'] : '';
        return ($key !== '' && isset($widgets[$key])) ? $node : null;
    }
    $href = isset($props['href']) && is_string($props['href']) ? $props['href'] : '';
    if (preg_match('/^\{\{(?:page|tab):([a-z0-9_-]+)\}\}/', $href, $m) && !isset($keys[$m[1]])) {
        return null;
    }
    if (!empty($node['children']) && is_array($node['children'])) {
        $children = array();
        foreach ($node['children'] as $child) {
            $child = _pg_site_capability_strip($child, $keys, $widgets);
            if ($child !== null) {
                $children[] = $child;
            }
        }
        // A heading left alone over what went names nothing; the page's
        // own h1 stays.
        $left = (count($children) < count($node['children'])) ? array_filter($children, function ($c) {
            $p = (isset($c['props']) && is_array($c['props'])) ? $c['props'] : array();
            return !(isset($p['contentType']) && $p['contentType'] === 'heading') || (isset($p['tag']) && $p['tag'] === 'h1');
        }) : $children;
        if (!$left && (!isset($props['text']) || (string) $props['text'] === '') && empty($props['_bindings'])) {
            return null;
        }
        $node['children'] = $children;
    }

    return $node;
}

/**
 * A page's band with room above and below: a template that spaces its
 * bands with a class of its own styles leaves none in the site's theme.
 * Pure.
 *
 * @param array $node a child of the page's main element
 * @return array
 */
function _pg_site_capability_band($node)
{
    if (!isset($node['type']) || $node['type'] !== 'semantic' || !isset($node['props']['tag']) || !in_array($node['props']['tag'], array('header', 'section'), true)) {
        return $node;
    }
    $class = isset($node['props']['cssClass']) ? (string) $node['props']['cssClass'] : '';
    foreach (array('t' => 'pt-5', 'b' => 'pb-5') as $side => $room) { /* @pg-site-output */
        if (!preg_match('/(^| )p[y' . $side . ']?-[0-9]/', $class)) {
            $class .= ' ' . $room;
        }
    }
    $node['props']['cssClass'] = trim($class);

    return $node;
}

/**
 * A capability cut out of its template, ready for
 * pg_design_template_prepare_from(): its pages, widgets, folders, forms
 * and e-mail pages, cut as the site kit is (pg_site_kit_cut()). A page
 * that only sells (tickets) goes while the shop is off. Of the template's
 * catalog and contact groups only what the pages name comes, and of its
 * features those the pages work with, for Publish to switch on; the shop
 * is never switched on by a capability. Pure.
 *
 * @param string   $cap     a key of pg_site_capability_items()
 * @param array    $tpl     its template (pg_design_template())
 * @param bool     $shop_on the shop is switched on
 * @param string[] $has     page keys the site has besides: a link to one
 *                          of them stays (the kit's pages, home)
 * @return array|null the template, 'kit_parts' its marker for Publish;
 *                    null for an unknown capability or none of its pages
 */
function pg_site_capability_template($cap, $tpl, $shop_on, $has = array())
{
    $items = pg_site_capability_items();
    if (!isset($items[$cap]) || !is_array($tpl) || empty($tpl['pages'])) {
        return null;
    }

    $all = (isset($tpl['widgets']) && is_array($tpl['widgets'])) ? $tpl['widgets'] : array();
    $pages = array();
    $refs = array();
    foreach ($tpl['pages'] as $p) {
        $key = isset($p['key']) ? (string) $p['key'] : '';
        if (!in_array($key, $items[$cap]['pages'], true) || !isset($p['tree'])) {
            continue;
        }
        if (!$shop_on && _pg_site_capability_sells($tpl, $key)) {
            continue;
        }
        $pages[] = $key;
        $placed = array();
        _pg_site_kit_widget_refs($p['tree'], $placed);
        $refs += array_flip($placed);
    }
    if (!$pages) {
        return null;
    }

    $keys = array_values(array_unique(array_merge($pages, array_map('strval', (array) $has))));
    $made = array_flip($keys);

    // A widget of no one page (a board's count) comes when a kept page
    // places it, unless its form is on a page that is not made (the
    // newsletter band's).
    $loose = array();
    $carried = array();
    foreach ($all as $wkey => $w) {
        $wpage = isset($w['page']) ? (string) $w['page'] : '';
        if ($wpage !== '') {
            if (isset($made[$wpage])) {
                $carried[$wkey] = true;
            }
            continue;
        }
        $source = isset($w['config']['form_page_id']) ? (string) $w['config']['form_page_id'] : '';
        $lost = pg_sw_widget_kind(isset($w['config']) ? $w['config'] : array()) === 'custom_form'
            && !(preg_match('/^\{\{tab:([a-z0-9_-]+)\}\}$/', $source, $m) && isset($made[$m[1]]));
        if (isset($refs[$wkey]) && !$lost) {
            $loose[$wkey] = $carried[$wkey] = true;
        }
    }

    $emails = pg_site_capability_email_pages($cap);
    foreach ($tpl['pages'] as $i => $p) {
        $key = isset($p['key']) ? (string) $p['key'] : '';
        if (!in_array($key, $pages, true) || in_array($key, $emails, true)) {
            continue;
        }
        $main = array();
        foreach (_pg_feature_pages_main_children($p['tree']) as $node) {
            $node = _pg_site_capability_strip($node, $made, $carried);
            if ($node !== null) {
                $main[] = _pg_site_capability_band($node);
            }
        }
        $tpl['pages'][$i]['tree'] = pg_feature_pages_framed_tree(array('props' => array(), 'before' => array(), 'after' => array()), $main);
    }

    $out = array('id' => $items[$cap]['template']) + pg_site_kit_cut($tpl, $pages, $keys, $loose, $emails);

    // What the pages name, by its token.
    $json = (string) json_encode(array($out['pages'], $out['widgets']), JSON_UNESCAPED_SLASHES);
    $named = function ($list, $token) use ($json) {
        return array_filter(is_array($list) ? $list : array(), function ($key) use ($json, $token) {
            return strpos($json, '{{' . $token . ':' . $key . '}}') !== false;
        }, ARRAY_FILTER_USE_KEY);
    };
    $kept = array('root' => true);
    foreach ($out['pages'] as $p) {
        $kept[isset($p['folder']) ? (string) $p['folder'] : ''] = true;
    }
    $out['folders'] = array_filter($out['folders'], function ($key) use ($kept, $json) {
        return isset($kept[$key]) || strpos($json, '{{folder:' . $key . '}}') !== false;
    }, ARRAY_FILTER_USE_KEY);
    $out['contact_groups'] = $named(isset($tpl['contact_groups']) ? $tpl['contact_groups'] : array(), 'contact_group');

    if ($shop_on && isset($tpl['catalog']) && is_array($tpl['catalog'])) {
        $catalog = $tpl['catalog'];
        $catalog['groups'] = $named(isset($catalog['groups']) ? $catalog['groups'] : array(), 'product_group');
        $catalog['fees'] = $named(isset($catalog['fees']) ? $catalog['fees'] : array(), 'product');
        if ($catalog['groups'] || $catalog['fees']) {
            $out['catalog'] = $catalog;
        }
    }

    $features = array('forms');
    foreach ((isset($tpl['features']) && is_array($tpl['features'])) ? $tpl['features'] : array() as $name) {
        if ($name === 'forms' || (!$shop_on && in_array($name, array('commerce', 'tickets'), true))) {
            continue;
        }
        $features[] = $name;
    }
    $out['features'] = $features;

    foreach ($out['widgets'] as $w) {
        if (pg_sw_widget_kind($w['config']) === 'booking' && isset($tpl['booking'])) {
            $out['booking'] = $tpl['booking'];
        }
    }

    $out['kit_parts'] = array('capability:' . $cap);

    return $out;
}

/**
 * What a capability's first page shows below its title: its bands for a
 * plan page that stands for it and has a title and an intro of its own.
 * The page header gives only its lists and buttons. Pure.
 *
 * @param array $page the page of pg_site_capability_template()
 * @return array[] the bands; empty when the page places no widget (the
 *                 courses list is the plan page's own cards)
 */
function pg_site_capability_list($page)
{
    $refs = array();
    _pg_site_kit_widget_refs($page['tree'], $refs);
    if (!$refs) {
        return array();
    }

    $words = function ($node) use (&$words) {
        $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
        $type = isset($props['contentType']) ? $props['contentType'] : '';
        if ($type === 'heading' || $type === 'paragraph' || (isset($props['tag']) && $props['tag'] === 'nav')) {
            return null;
        }
        if (!empty($node['children'])) {
            $node['children'] = array_values(array_filter(array_map($words, $node['children'])));
            if (!$node['children']) {
                return null;
            }
        }

        return $node;
    };

    $bands = array();
    foreach (_pg_feature_pages_main_children($page['tree']) as $band) {
        if (isset($band['props']['tag']) && $band['props']['tag'] === 'header') {
            $band = $words($band);
            if ($band === null) {
                continue;
            }
            $band['props']['tag'] = 'section';
        }
        $bands[] = $band;
    }

    return $bands;
}

/**
 * A capability as an approved "Describe it" plan names it, as the site
 * kit is (pg_site_kit_for_plan()): the rows' names and addresses, and the
 * plan page that stands for its first page. That page's list becomes one
 * shared component ('stood_<key>') for the run to place on the plan page.
 * Pure.
 *
 * @param array $tpl        pg_site_capability_template()
 * @param array $plan_caps  the plan's capabilities (pages, stands)
 * @param array $plan_pages the plan's pages (name, address, tab)
 * @return array the template, ready for pg_design_template_prepare_from()
 */
function pg_site_capability_for_plan($tpl, $plan_caps, $plan_pages)
{
    $out = pg_site_kit_for_plan($tpl, $plan_caps, $plan_pages);

    foreach ($tpl['pages'] as $p) {
        $key = (string) $p['key'];
        if (!isset($out['page_links'][$key])) {
            continue;
        }
        $bands = pg_site_capability_list($p);
        if (!$bands) {
            continue;
        }
        foreach ($tpl['widgets'] as $wkey => $w) {
            if (isset($w['page']) && (string) $w['page'] === $key) {
                $w['page'] = '';
                $out['widgets'][$wkey] = $w;
            }
        }
        $out['shared']['stood_' . $key] = array(
            'name'  => (string) (isset($p['title']) ? $p['title'] : $key),
            'tree'  => array('type' => 'root', 'props' => array(), 'children' => $bands),
            'stood' => $key,
        );
    }

    return $out;
}

/**
 * The capabilities of an approved plan opened after its site kit, in one
 * answer (pg_site_kit_prepare()): each cut by the builder the Studio
 * Assistant uses, its links and settings leading to the kit's pages, its
 * folders the kit's. One that cannot be opened is left out: the run names
 * a capability none of whose pages came.
 *
 * @param array $tp         the kit's answer
 * @param array $plan_caps  keys, pages (key, name, address), stands
 * @param array $plan_pages the plan's pages (name, address, tab)
 * @param array $tabs       kit page key => editor tab
 * @param array $names      kit page key => page name
 * @param array $user
 * @return array the answer with the capabilities' pages, widgets, shared
 *               components, folders, e-mail pages, marker parts and lists
 */
function pg_site_capability_join($tp, $plan_caps, $plan_pages, $tabs, $names, $user)
{
    $items = pg_site_capability_items();
    $asked = (isset($plan_caps['keys']) && is_array($plan_caps['keys'])) ? $plan_caps['keys'] : array();
    $shop_on = defined('ECOMMERCE') && ECOMMERCE;
    $first = reset($plan_pages);
    if (is_array($first) && isset($first['address']) && is_string($first['address'])) {
        $names['home'] = pg_site_plan_fold($first['address']);
    }

    foreach (array_keys($items) as $cap) {
        $src = in_array($cap, $asked, true) ? pg_design_template($items[$cap]['template']) : null;
        if (!is_array($src) || empty($src['builtin'])) {
            continue;
        }
        $tpl = pg_site_capability_template($cap, $src, $shop_on, array_keys($tabs + $names));
        if ($tpl === null) {
            continue;
        }
        $tpl = pg_site_capability_for_plan($tpl, $plan_caps, $plan_pages);
        $tpl['page_links'] += $names;
        $stands = $tpl['tab_links'];
        $tpl['tab_links'] += $tabs;
        $made = pg_design_template_prepare_from($tpl, $user);
        if (empty($made['ok'])) {
            continue;
        }

        foreach (array('pages', 'widgets', 'shared', 'folders') as $list) {
            $tp[$list] = array_merge($tp[$list], $made[$list]);
        }
        $tp['email_pages'] = array_merge($tp['email_pages'], pg_site_capability_email_pages($cap));
        $tp['kit_parts'] = array_merge($tp['kit_parts'], $tpl['kit_parts']);
        foreach ($made['shared'] as $row) {
            $key = (strpos($row['key'], 'stood_') === 0) ? substr($row['key'], 6) : '';
            if ($key !== '' && isset($stands[$key])) {
                $tp['stood'][] = array('key' => $key, 'tab' => $stands[$key], 'widget' => array('id' => $row['id'], 'name' => $row['name']));
            }
        }
    }

    return $tp;
}

/**
 * The capabilities' set-up at Publish joined to the site kit's
 * (designer/template_setup): the features and the sample booking services
 * of the capabilities named in the kit's parts ('capability:<key>').
 *
 * @param array      $setup pg_site_kit_setup_template()
 * @param string[]   $parts the design's kit parts
 * @param bool       $shop_on the shop is switched on
 * @param callable|null $read function (string $id): array|null, the template
 * @return array the set-up template
 */
function pg_site_capability_setup($setup, $parts, $shop_on, $read = null)
{
    $items = pg_site_capability_items();

    foreach (is_array($parts) ? $parts : array() as $part) {
        $cap = (is_string($part) && strpos($part, 'capability:') === 0) ? substr($part, 11) : '';
        if (!isset($items[$cap])) {
            continue;
        }
        $made = pg_site_capability_template($cap, call_user_func($read !== null ? $read : 'pg_design_template', $items[$cap]['template']), $shop_on);
        if ($made === null) {
            continue;
        }
        $setup['features'] = array_values(array_unique(array_merge($setup['features'], $made['features'])));
        if (isset($made['booking'])) {
            $setup['booking'] = $made['booking'];
        }
    }

    return $setup;
}
