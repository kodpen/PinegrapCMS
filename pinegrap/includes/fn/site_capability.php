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
 * @return array caps (key, name, folders, forms), rows (key, cap, name, address, who, form, elsewhere), stands, missing
 */
function pg_site_capability_rows($keys, $templates, $pages, $taken = array(), $site = null)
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
            if (!isset($by_key[$key])) {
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
    $out = pg_site_capability_rows($keys, $templates, $pages, $taken, $site);
    $out['cannot'] = pg_site_capability_cannot($cannot, $keys, $shop_on);
    $names = pg_site_capability_names();
    foreach ($out['missing'] as $cap) {
        $out['cannot'][] = $names[$cap];
    }
    unset($out['missing']);

    return $out;
}
