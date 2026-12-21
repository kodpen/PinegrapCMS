<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The plan of pages of the "Describe it" start of the New design window:
 * one Pinegrap AI call turns the brief (includes/fn/site_brief.php) into
 * the site's pages (name, address, purpose, sections in words, place in
 * the menu) and its theme as the answers to the design variables' five
 * questions. The answer is checked and cut here; the person approves the
 * plan in the browser before anything is made. Nothing is stored on the
 * server.
 *
 * The request counts as one draft of "Write with AI" and keeps the pace of
 * the Sketch tool's AI actions (includes/fn/sketch_ai.php), which the run
 * that follows the plan uses page after page.
 *
 * Memory: docs/memory/designer/site-plan-request.md
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_brief.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sketch_ai.php');

// Pages one plan may hold: as many as a brief may ask for.
define('PG_SITE_PLAN_PAGES', 12);
// Sections one page of the plan may describe.
define('PG_SITE_PLAN_SECTIONS', 10);
// Sections a page added on the plan screen is counted with: it has none
// in words until its sketch is described, and a page has 6 to 8.
define('PG_SITE_PLAN_GUESS', 6);
// Tokens the plan's answer is given: room for each page asked for, room
// for the theme and the JSON around them, and never less than the 4,000
// one request had before. A page of 3 to 8 sentences takes about 600.
define('PG_SITE_PLAN_ROOM_PAGE', 600);
define('PG_SITE_PLAN_ROOM_BASE', 1500);
define('PG_SITE_PLAN_ROOM_LEAST', 4000);

/**
 * The longest text of each part of a plan's page, in characters. A page's
 * name takes what a brief's page takes; a section's words are what one
 * band of "Describe the page" is told. Pure.
 *
 * @return array name, purpose, section, address
 */
function pg_site_plan_limits()
{
    return array('name' => 40, 'purpose' => 200, 'section' => 160, 'address' => 60);
}

/**
 * The places a page may take in the menu, the first the default. Pure.
 *
 * @return string[]
 */
function pg_site_plan_menus()
{
    return array('main', 'footer', 'none');
}

/**
 * A page's address: lower case letters, digits and hyphens, Turkish letters
 * and the common accents folded, at most 60 characters; 'page' when
 * nothing is left. Pure.
 *
 * @param mixed $text
 * @return string
 */
function pg_site_plan_address($text)
{
    $text = pg_site_plan_fold($text);

    return ($text === '') ? 'page' : $text;
}

/**
 * Text folded as pg_site_plan_address() folds it, '' when nothing is left.
 * Pure.
 *
 * @param mixed $text
 * @return string
 */
function pg_site_plan_fold($text)
{
    $text = is_scalar($text) ? mb_strtolower(trim((string) $text), 'UTF-8') : '';
    $text = strtr($text, array(
        'ı' => 'i', 'ğ' => 'g', 'ü' => 'u', 'ş' => 's', 'ö' => 'o', 'ç' => 'c',
        'â' => 'a', 'î' => 'i', 'û' => 'u', 'á' => 'a', 'à' => 'a', 'ä' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'í' => 'i', 'ó' => 'o',
        'ú' => 'u', 'ñ' => 'n', 'ß' => 'ss',
    ));
    // The dotted capital I lowers to "i" with a combining dot.
    $text = str_replace("i\xCC\x87", 'i', $text);
    $text = trim((string) preg_replace('/[^a-z0-9]+/', '-', $text), '-');

    return rtrim(substr($text, 0, pg_site_plan_limits()['address']), '-');
}

/**
 * $base, or when it is taken, $base with -2, -3, … that is not; the base
 * is cut so the ending stays within $max characters. $site, when given,
 * says whether the site already uses a name (a page of any design, a
 * file, a short link): such a name is taken too. The plan screen's twin
 * is sdStartParts.describe.unique(). Pure apart from what $site reads.
 *
 * @param string        $base  pg_site_plan_address()
 * @param array         $taken address => true
 * @param int           $max   the address's length limit
 * @param callable|null $site  function (string $name): bool, true when taken
 * @return string
 */
function pg_site_plan_unique($base, $taken, $max, $site = null)
{
    $address = (string) $base;

    for ($n = 2; isset($taken[$address]) || ($site !== null && call_user_func($site, $address)); $n++) {
        $end = '-' . $n;
        $cut = rtrim(substr((string) $base, 0, max(1, (int) $max - strlen($end))), '-');
        $address = ($cut === '' ? 'page' : $cut) . $end;
    }

    return $address;
}

/**
 * The pages of a plan's answer, checked and cut: a page needs a name and
 * one section at least; its address comes from the answer (a full URL gives
 * its path), or from the name when the answer's folds to nothing (the home
 * page's "/"), and is never used twice (a second one gets -2, -3, …); an
 * unknown menu place is the main menu. At most $most pages (the brief's
 * count), never past PG_SITE_PLAN_PAGES, of PG_SITE_PLAN_SECTIONS sections
 * each. The pages the brief asked for ($asked, matched by name folded as
 * pg_site_plan_fold() folds it, each once) are kept first; a page it did
 * not ask for fills only the room left. Kept pages stay in the answer's
 * order. An address the site already uses ($site, see
 * pg_site_plan_site_taken()) is never given: it gets -2, -3, … as a repeat
 * does, or Save would refuse the page's name. Pure apart from $site.
 *
 * @param mixed         $answer {"pages": [{name, address, purpose, sections, menu}]}
 * @param int           $most   the brief's pages, 0 for PG_SITE_PLAN_PAGES
 * @param string[]      $asked  the brief's page names, none to keep the first rows
 * @param callable|null $site   function (string $name): bool, true when the site uses it
 * @return array
 */
function pg_site_plan_pages($answer, $most = 0, $asked = array(), $site = null)
{
    $site = is_callable($site) ? $site : null;
    $limits = pg_site_plan_limits();
    $menus = pg_site_plan_menus();
    $rows = array();
    $most = ((int) $most > 0) ? min((int) $most, PG_SITE_PLAN_PAGES) : PG_SITE_PLAN_PAGES;

    foreach ((is_array($answer) && isset($answer['pages']) && is_array($answer['pages'])) ? $answer['pages'] : array() as $p) {
        if (!is_array($p)) {
            continue;
        }

        $name = pg_sketch_ai_plain(isset($p['name']) ? $p['name'] : '', $limits['name']);
        $sections = array();

        foreach ((isset($p['sections']) && is_array($p['sections'])) ? $p['sections'] : array() as $words) {
            $words = pg_sketch_ai_plain($words, $limits['section']);

            if ($words !== '' && count($sections) < PG_SITE_PLAN_SECTIONS) {
                $sections[] = $words;
            }
        }

        if ($name === '' || !$sections) {
            continue;
        }

        $rows[] = array('p' => $p, 'name' => $name, 'sections' => $sections, 'asked' => false);
    }

    // Each asked name marks the first row of that name; the asked rows take
    // the room first, the rest fill what is left, in the answer's order.
    $want = array();

    foreach (is_array($asked) ? $asked : array() as $a) {
        $key = pg_site_plan_name_key($a);

        if ($key !== '') {
            $want[$key] = isset($want[$key]) ? $want[$key] + 1 : 1;
        }
    }
    $room = $most;

    foreach ($rows as $i => $row) {
        $key = pg_site_plan_name_key($row['name']);

        if ($room > 0 && !empty($want[$key])) {
            $want[$key]--;
            $rows[$i]['asked'] = true;
            $room--;
        }
    }

    $out = array();
    $taken = array();

    foreach ($rows as $row) {
        if (!$row['asked']) {
            if ($room <= 0) {
                continue;
            }
            $room--;
        }
        $p = $row['p'];

        // An address with no letter or digit left ("/" for the home page,
        // a word in another script) would be "page": the name is used.
        $address = isset($p['address']) ? $p['address'] : '';

        if (is_string($address) && preg_match('~^[a-z][a-z0-9+.-]*://~i', trim($address))) {
            $address = (string) parse_url(trim($address), PHP_URL_PATH);
        }
        $address = pg_site_plan_fold($address);
        $address = pg_site_plan_unique($address !== '' ? $address : pg_site_plan_address($row['name']), $taken, $limits['address'], $site);
        $taken[$address] = true;
        $menu = (isset($p['menu']) && is_string($p['menu']) && in_array($p['menu'], $menus, true)) ? $p['menu'] : $menus[0];

        $out[] = array(
            'name'     => $row['name'],
            'address'  => $address,
            'purpose'  => pg_sketch_ai_plain(isset($p['purpose']) ? $p['purpose'] : '', $limits['purpose']),
            'sections' => $row['sections'],
            'menu'     => $menu,
        );
    }

    return $out;
}

/**
 * Whether the site already uses a name, as pg_site_plan_pages() asks it:
 * the page names of every design (the live one, other designs, sites made
 * earlier), files, short links, root folders and the addresses the router
 * keeps, through check_name_availability(), the check a page's Save makes.
 *
 * @return callable function (string $name): bool
 */
function pg_site_plan_site_taken()
{
    return function ($name) {
        return !check_name_availability(array('name' => $name));
    };
}

/**
 * A page name as pg_site_plan_pages() compares a brief's name with an
 * answer's: folded as an address (case, Turkish letters, spaces), or lower
 * case with spaces closed up when nothing is left (another script). Pure.
 *
 * @param mixed $name
 * @return string
 */
function pg_site_plan_name_key($name)
{
    $key = pg_site_plan_fold($name);

    if ($key === '' && is_scalar($name)) {
        $key = (string) preg_replace('/\s+/u', ' ', mb_strtolower(trim((string) $name), 'UTF-8'));
    }

    return $key;
}

/**
 * The plan's theme as the answers to the design variables' five questions
 * (pg_design_variables_answers()): an unknown choice is skipped (''); a
 * colour may come without its #. The brief's brand colour, when given,
 * wins over the model's. Pure.
 *
 * @param mixed  $answer {"theme": {brand, accent, look, type, room}}
 * @param string $colour the brief's brand colour, '' for none
 * @return array brand, accent, look, type, room
 */
function pg_site_plan_theme($answer, $colour)
{
    $theme = (is_array($answer) && isset($answer['theme']) && is_array($answer['theme'])) ? $answer['theme'] : array();

    // A colour written without its # is read as the brief's field reads it.
    foreach (array('brand', 'accent') as $key) {
        if (isset($theme[$key]) && is_string($theme[$key]) && pg_site_brief_colour($theme[$key]) !== '') {
            $theme[$key] = pg_site_brief_colour($theme[$key]);
        }
    }

    if ((string) $colour !== '') {
        $theme['brand'] = (string) $colour;
    }

    return pg_design_variables_answers($theme);
}

/**
 * The drafts of "Write with AI" a run of the plan takes: one a page for its
 * sketch ("Describe the page") and one a section for its texts; a page with
 * no section in words (one added on the plan screen) is counted with
 * PG_SITE_PLAN_GUESS. The plan's own request is already counted. The plan
 * screen's twin is sdStartParts.describe.cost(). Pure.
 *
 * @param array $pages pg_site_plan_pages()
 * @return int
 */
function pg_site_plan_cost($pages)
{
    $cost = 0;

    foreach (is_array($pages) ? $pages : array() as $p) {
        $sections = (isset($p['sections']) && is_array($p['sections'])) ? count($p['sections']) : 0;
        $cost += 1 + ($sections > 0 ? $sections : PG_SITE_PLAN_GUESS);
    }

    return $cost;
}

/**
 * The tokens the plan's answer may take for a brief of $pages pages:
 * PG_SITE_PLAN_ROOM_PAGE a page plus PG_SITE_PLAN_ROOM_BASE, never under
 * PG_SITE_PLAN_ROOM_LEAST; at most PG_SITE_PLAN_PAGES pages count. Pure.
 *
 * @param int $pages
 * @return int
 */
function pg_site_plan_room($pages)
{
    $pages = max(0, min(PG_SITE_PLAN_PAGES, (int) $pages));

    return max(PG_SITE_PLAN_ROOM_LEAST, PG_SITE_PLAN_ROOM_BASE + $pages * PG_SITE_PLAN_ROOM_PAGE);
}

/**
 * The error answer for a plan that could not be read from the model's
 * answer. A cut answer (the model stopped at the room it was given) says
 * so, and hint asks for fewer pages; the plan screen draws hint under the
 * message. Pure.
 *
 * @param bool $cut pg_ai_chat()'s cut
 * @return array status, message, hint, off
 */
function pg_site_plan_unread($cut)
{
    if ($cut) {
        return array(
            'status'  => 'error',
            'message' => lang('The answer was cut short: the plan came out too long for this many pages.'),
            'hint'    => lang('Try again with fewer pages.'),
            'off'     => false,
        );
    }

    return array('status' => 'error', 'message' => lang('The plan of pages could not be made. Please try again.'), 'hint' => '', 'off' => false);
}

/**
 * The request's brief, checked as the pane checks it (pg_site_brief_check()):
 * error '' when it can be asked, else the words of its first mistake. The
 * brief may come as an array or as JSON, or be made from a description
 * (text, with the design's name) by pg_site_brief_from_text().
 *
 * @param array  $request brief, or text and name
 * @param string $site    the site's name, the made brief's name first
 * @param string $purpose the set-up card's purpose, '' for none
 * @return array brief, error
 */
function pg_site_plan_input($request, $site = '', $purpose = '')
{
    $raw = (is_array($request) && isset($request['brief'])) ? $request['brief'] : null;

    if (is_string($raw)) {
        $raw = json_decode($raw, true);
    }

    // The Assistant tab's description: the brief is made from it, named
    // after the site, else after the design the request names.
    if ($raw === null && is_array($request) && isset($request['text']) && is_string($request['text'])) {
        $design = (isset($request['name']) && is_string($request['name'])) ? $request['name'] : '';
        $raw = pg_site_brief_from_text($request['text'], trim((string) $site) !== '' ? (string) $site : $design, (string) $purpose);
    }

    if (!is_array($raw)) {
        return array('brief' => array(), 'error' => lang('Invalid request.'));
    }

    $check = pg_site_brief_check($raw);

    return array('brief' => $check['brief'], 'error' => $check['errors'] ? (string) reset($check['errors']) : '');
}

/**
 * The model's messages for a checked brief.
 *
 * @param array  $brief    pg_site_brief_check()'s brief
 * @param string $language the pages' language, by name
 * @return array
 */
function pg_site_plan_messages($brief, $language)
{
    $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
    $q = pg_design_variables_questions();
    $limits = pg_site_plan_limits();

    $rules = array(
        'You plan a small website from its owner\'s brief, the way a web designer plans the pages before drawing them.',
        'Give one page for each page in the brief\'s list, in that order, and no page the owner did not ask for. A page name is in ' . $language . ', at most ' . $limits['name'] . ' characters.',
        'address is the page\'s web address: lower case Latin letters, digits and hyphens, from its name.',
        'purpose is one sentence in ' . $language . ' on what the page is for and who reads it.',
        'sections are the page\'s bands from top to bottom after the header and before the footer, 3 to 8 of them, each one sentence in ' . $language . ' that says what the band shows, for example an intro with a button, three cards, a text beside a picture, a gallery, a contact form, a call to action.',
        'menu is "main" for a page in the main menu, "footer" for a page only linked in the footer, "none" for neither.',
        'Write for the business in the brief, in its tone. Never invent prices, discounts, specifications, delivery times, guarantees, names of people or contact details.',
        'theme answers five questions: brand is the brand colour as #rrggbb; accent is a second colour as #rrggbb or "auto"; look is one of ' . implode(', ', array_keys(pg_design_looks())) . '; type is one of ' . implode(', ', array_keys($q['types'])) . '; room is one of ' . implode(', ', array_keys($q['rooms'])) . '.',
    );
    $rules = array_merge($rules, pg_ai_prompt_rules('writer', ''));
    $rules[] = 'Answer only with JSON: {"pages": [{"name": "", "address": "", "purpose": "", "sections": [""], "menu": "main"}], "theme": {"brand": "#000000", "accent": "auto", "look": "", "type": "", "room": ""}}.';

    $data = array(
        'name'      => $brief['name'],
        'what'      => $brief['what'],
        'kind'      => $brief['kind'],
        'customers' => $brief['customers'],
        'tone'      => $brief['tone'],
        'pages'     => $brief['pages'],
        'colour'    => $brief['colour'],
    );

    return array(
        array('role' => 'system', 'content' => implode("\n", $rules)),
        array('role' => 'user', 'content' => (string) json_encode($data, $flags)),
    );
}

/**
 * The New design window's request (designer/site_plan): the plan of pages
 * for a brief, with the day's drafts: cap, left after this request, and
 * run, what making the plan would take. off is true when Pinegrap AI is
 * not there, so the window can show the start disabled. The Studio's
 * Assistant tab sends a description (text) instead of a brief; the
 * answer gives the brief asked with.
 *
 * @param array $request brief, or text and name
 * @param array $user    validate_user()
 * @return array the JSON answer
 */
function pg_site_plan_request($request, $user)
{
    $fail = function ($message, $off = false) {
        return array('status' => 'error', 'message' => $message, 'off' => $off);
    };

    $problem = pg_ai_write_problem();

    if ($problem !== '') {
        return $fail(lang('Pinegrap AI is off.') . ' ' . $problem, true);
    }

    $purpose = '';
    if (function_exists('pg_launch_journey_stored')) {
        $stored = pg_launch_journey_stored();
        $purpose = $stored['purpose'] !== '' ? $stored['purpose'] : $stored['suggested'];
    }
    $in = pg_site_plan_input($request, defined('ORGANIZATION_NAME') ? (string) ORGANIZATION_NAME : '', $purpose);

    if ($in['error'] !== '') {
        return $fail($in['error']);
    }

    $state = pg_ai_state();

    if (!$state['ready']) {
        return $fail($state['reason']);
    }

    // The Sketch tool's pace: the run that follows uses those requests.
    if (function_exists('waf_rate_exceeded') && waf_rate_exceeded('sketch_ai|' . (int) $user['id'], 'sketch_ai', PG_SKETCH_AI_PER_MINUTE, 60)) {
        return $fail(lang('You are asking for drafts too quickly. Please wait a moment.'));
    }

    $cap = pg_ai_write_daily_cap();
    $take = pg_ai_write_usage_take($cap);

    if (!$take['taken']) {
        return $fail(lang(array('string' => 'This site has used its {var:1} drafts for today. Writing with AI is open again tomorrow.', 'vars' => $cap)));
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    if (function_exists('set_time_limit') && function_exists('ws_ai_call_timeout')) {
        @set_time_limit(ws_ai_call_timeout() + 30);
    }

    $reply = pg_ai_chat(pg_site_plan_messages($in['brief'], pg_ai_write_site_language()['name']), array(
        'temperature' => 0.5,
        'max_tokens'  => pg_site_plan_room(count($in['brief']['pages'])),
    ));

    if (!$reply['ok']) {
        return $fail($reply['error']);
    }

    $answer = pg_sketch_ai_json($reply['text']);
    $site = pg_site_plan_site_taken();
    $pages = pg_site_plan_pages($answer, count($in['brief']['pages']), $in['brief']['pages'], $site);

    if (!$pages) {
        return pg_site_plan_unread(!empty($reply['cut']));
    }

    return array(
        'status' => 'success',
        'plan'   => array(
            'brief' => $in['brief'],
            'pages' => $pages,
            'theme' => pg_site_plan_theme($answer, $in['brief']['colour']),
            // The pages the site needs to work: added by rule, never by
            // the model; not drawn, so they take no draft.
            'kit'   => pg_site_kit_plan($in['brief'], $pages, $site),
        ),
        'drafts' => array(
            'cap'  => $cap,
            'left' => max(0, $cap - (int) $take['count']),
            'run'  => pg_site_plan_cost($pages),
        ),
    );
}

/**
 * The words of the plan screen (assets/js/designer_describe.js), translated.
 *
 * @return array
 */
function pg_site_plan_texts()
{
    return array(
        'heading'   => lang('Your pages'),
        'lead'      => lang('Rename, reorder, add or remove pages. Nothing is made before "Make my site".'),
        'name'      => lang('Page name'),
        'section1'  => lang('1 section'),
        'sections'  => lang('{var:1} sections'),
        'added'     => lang('Its sections are described from its name.'),
        'menuLabel' => lang('Place in the menu'),
        'menus'     => array(
            'main'   => lang('Main menu'),
            'footer' => lang('Footer only'),
            'none'   => lang('Not in a menu'),
        ),
        'up'        => lang('Move {var:1} up'),
        'down'      => lang('Move {var:1} down'),
        'remove'    => lang('Remove {var:1}'),
        'add'       => lang('Add a page'),
        'newPage'   => lang('New page'),
        'kit'       => lang('Pages the site needs to work'),
        'kitLead'   => lang('Added from your plan so the site works on its own. A page can be renamed, not removed.'),
        'parts'     => array(
            'account' => lang('Member accounts'),
            'inbox'   => lang('Messages'),
            'staff'   => lang('Staff area'),
            'blog'    => lang('Blog'),
            'shop'    => lang('Shop'),
            'search'  => lang('Search'),
            'error'   => lang('Error page'),
        ),
        'who'       => array(
            'everyone' => lang('Everyone may open it'),
            'members'  => lang('Members only'),
            'staff'    => lang('Staff only'),
        ),
        'stands'    => array(
            'contact' => lang('The contact form goes on this page.'),
            'blog'    => lang('The blog\'s posts are listed on this page.'),
            'shop'    => lang('The shop\'s products are listed on this page.'),
        ),
        'elsewhere' => lang('The site has such a page in another design; this design makes its own.'),
        'theme'     => lang('Theme'),
        'themeLead' => lang('Pinegrap AI answered the five questions for you. Every answer can be changed later in Settings, Theme, Variables.'),
        'unset'     => lang('Not chosen'),
        'auto'      => lang('Choose for me'),
        'own'       => lang('I will pick'),
        'drafts'    => lang('Making these pages takes about {var:1} of the {var:2} drafts left today.'),
        'tooMany'   => lang('Making these pages takes about {var:1} drafts and {var:2} are left today. Remove a page, or make the site tomorrow.'),
        'nameEmpty' => lang('Give the page a name.'),
        'noPages'   => lang('Keep one page at least.'),
        'back'      => lang('Back'),
        'make'      => lang('Make my site'),
        'planning'  => lang('Planning your pages…'),
        'network'   => lang('The connection was lost. Please try again.'),
    );
}

/**
 * The theme's choices the plan screen offers: the five questions' labels,
 * the looks, type feels and rooms by key and name.
 *
 * @return array steps, looks, types, rooms
 */
function pg_site_plan_theme_choices()
{
    $q = pg_design_variables_questions();
    $named = function ($list) {
        $out = array();
        foreach ($list as $key => $item) {
            $out[] = array('key' => (string) $key, 'name' => $item['name']);
        }
        return $out;
    };
    $steps = array();

    foreach ($q['steps'] as $key => $step) {
        $steps[$key] = $step['label'];
    }

    return array(
        'steps' => $steps,
        'looks' => $named(pg_design_looks()),
        'types' => $named($q['types']),
        'rooms' => $named($q['rooms']),
    );
}

/**
 * The plan screen's place in the "Describe it" pane: empty and hidden until
 * the plan comes; the part draws it from these words, the theme's choices,
 * the limits and the address that opens the new design.
 *
 * @param bool $from_pages the window was opened from the Pages screen
 * @return string
 */
function pg_site_plan_screen($from_pages)
{
    $limits = pg_site_plan_limits();
    $flags = JSON_UNESCAPED_UNICODE;

    return '<section class="sd-sp" hidden aria-labelledby="sd-sp-title"'
        . ' data-texts="' . h(json_encode(pg_site_plan_texts(), $flags)) . '"'
        . ' data-theme="' . h(json_encode(pg_site_plan_theme_choices(), $flags)) . '"'
        . ' data-limits="' . h(json_encode(array('pages' => PG_SITE_PLAN_PAGES, 'name' => $limits['name'], 'address' => $limits['address'], 'guess' => PG_SITE_PLAN_GUESS))) . '"'
        . ' data-href="' . h(pg_designer_start_go_href('describe', 'bootstrap5', $from_pages)) . '"></section>';
}
