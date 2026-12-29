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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_legal.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_capability.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_held.php');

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
        $address = pg_site_plan_unique($address !== '' ? $address : pg_site_plan_address(pg_address_to_ascii($row['name'])), $taken, $limits['address'], $site);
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
    $caps = implode('; ', array_map(function ($key, $line) {
        return $key . ' (' . $line . ')';
    }, array_keys(pg_site_capability_lines()), pg_site_capability_lines()));

    $rules = array(
        'You plan a small website from its owner\'s brief, the way a web designer plans the pages before drawing them.',
        'Give one page for each page in the brief\'s list, in that order, and no page the owner did not ask for. A page name is in ' . $language . ', at most ' . $limits['name'] . ' characters.',
        'address is the page\'s web address: lower case Latin letters, digits and hyphens, from its name.',
        'purpose is one sentence in ' . $language . ' on what the page is for and who reads it.',
        'sections are the page\'s bands from top to bottom after the header and before the footer, 3 to 8 of them, each one sentence in ' . $language . ' that says what the band shows, for example an intro with a button, three cards, a text beside a picture, a gallery, a contact form, a call to action.',
        'menu is "main" for a page in the main menu, "footer" for a page only linked in the footer, "none" for neither.',
        'Write for the business in the brief, in its tone. Never invent prices, discounts, specifications, delivery times, guarantees, names of people or contact details.',
        'theme answers five questions: brand is the brand colour as #rrggbb; accent is a second colour as #rrggbb or "auto"; look is one of ' . implode(', ', array_keys(pg_design_looks())) . '; type is one of ' . implode(', ', array_keys($q['types'])) . '; room is one of ' . implode(', ', array_keys($q['rooms'])) . '.',        'capabilities are the keys of what the brief asks the site to do, from this list only, none when it asks for none: ' . $caps . '.',
        'cannot names, in ' . $language . ', each thing the brief asks the site to do that neither its pages nor that list can do (a live chat, a members\' marketplace), at most ' . PG_SITE_CAPABILITY_CANNOT . ' short phrases, none otherwise. Selling products, sign-up, a blog, a contact form and search are always made.',
    );
    $rules = array_merge($rules, pg_ai_prompt_rules('writer', ''));
    $rules[] = 'Answer only with JSON: {"pages": [{"name": "", "address": "", "purpose": "", "sections": [""], "menu": "main"}], "theme": {"brand": "#000000", "accent": "auto", "look": "", "type": "", "room": ""}, "capabilities": [], "cannot": []}.';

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
 * answer gives the brief asked with and, as no plan screen follows, the
 * kit and the capabilities ready for the run (plan.run).
 *
 * @param array $request brief, or text, name and design (the open design's id)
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

    require_once(PG_FUNCTIONS_DIR . '/includes/translate/engine_ai.php');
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
        pg_time_limit(ws_ai_call_timeout() + 30);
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

    $shop_on = defined('ECOMMERCE') && ECOMMERCE;
    // What the site does beyond its pages: asked by a page's name or named
    // by the model from the list; the kit parts they need are added.
    $caps = pg_site_capability_asked($pages, isset($answer['capabilities']) ? $answer['capabilities'] : null);
    $more = pg_site_capability_needs($caps, $shop_on);
    $kit = pg_site_plan_kit($in['brief'], $pages, $site, $more);
    $made = pg_site_capability($caps, isset($answer['cannot']) ? $answer['cannot'] : null, $pages, $kit, $site);
    $run = null;

    if (!isset($request['brief'])) {
        $design = isset($request['design']) ? (int) $request['design'] : 0;
        $run = pg_site_plan_run($pages, $kit, $made);
        $run['held'] = $made['caps'] ? pg_site_held(pg_site_held_saved($design), 'pg_design_template')['caps'] : array();
    }

    return array(
        'status' => 'success',
        'plan'   => array(
            'brief'        => $in['brief'],
            'pages'        => $pages,
            'theme'        => pg_site_plan_theme($answer, $in['brief']['colour']),
            // The pages the site needs to work: added by rule, never by
            // the model; not drawn, so they take no draft.
            'kit'          => $kit,
            // The legal pages: found, missing or not needed, by rule.
            'legal'        => pg_site_legal(pg_site_kit_resolve_parts(array_merge(pg_site_plan_kit_parts($in['brief'], $pages, $shop_on), $more))),
            'capabilities' => $made,
        ) + ($run !== null ? array('run' => $run) : array()),
        'drafts' => array(
            'cap'  => $cap,
            'left' => max(0, $cap - (int) $take['count']),
            'run'  => pg_site_plan_cost($pages),
        ),
    );
}

/**
 * The plan's kit and capabilities as the plan screen's "Make my site" hands
 * them to the run (kitPlan() and capsPlan(), assets/js/designer_describe.js),
 * for a plan no screen follows: the rows a plan page stands for left out,
 * 'stands' the plan page's place in the plan. Pure.
 *
 * @param array      $pages pg_site_plan_pages()
 * @param array|null $kit   pg_site_plan_kit()
 * @param array      $caps  pg_site_capability()
 * @return array kit (parts, pages, stands) or null, capabilities (keys,
 *               names, templates, pages, stands, cannot)
 */
function pg_site_plan_run($pages, $kit, $caps)
{
    $index = array_flip(array_column($pages, 'address'));
    $stands = function ($list) use ($index) {
        return array_map(function ($address) use ($index) {
            return $index[$address];
        }, array_intersect_key($list, array_filter($list, function ($address) use ($index) {
            return isset($index[$address]);
        })));
    };
    $rows = function ($list, $stood, $fields) {
        $out = array();
        foreach ($list as $r) {
            if (!isset($stood[$r['key']])) {
                $out[] = array_intersect_key($r, array_flip($fields));
            }
        }
        return $out;
    };
    $run = array('kit' => null);

    if (is_array($kit)) {
        $stood = $stands($kit['stands']);
        $run['kit'] = array('parts' => $kit['parts'], 'pages' => $rows($kit['rows'], $stood, array('key', 'name', 'address')), 'stands' => $stood);
    }

    $stood = $stands($caps['stands']);
    $run['capabilities'] = array(
        'keys'      => array_column($caps['caps'], 'key'),
        'names'     => array_column($caps['caps'], 'name', 'key'),
        'templates' => array_column($caps['caps'], 'template', 'key'),
        'pages'     => $rows($caps['rows'], $stood, array('key', 'cap', 'name', 'address')),
        'stands'    => $stood,
        'cannot'    => $caps['cannot'],
    );

    return $run;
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
            'search'  => pg_site_kit_search_title(),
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
            'forum'       => lang('The forum\'s boards and topics are listed on this page.'),
            'listings'    => lang('The listings are listed on this page.'),
            'jobs'        => lang('The job openings are listed on this page.'),
            'fleet'       => lang('The items to rent are listed on this page.'),
            'book_online' => lang('Visitors book a time on this page.'),
            'events'      => lang('The events are listed on this page.'),
            'courses'     => lang('The courses are listed on this page.'),
        ),
        'withForm'  => lang('It holds a form.'),
        'caps'      => lang('What your brief asks for'),
        'capsLead'  => lang('Pages that make what you described work, taken from Pinegrap\'s designs. A page can be renamed, not removed.'),
        'cannot'    => lang('Describe it cannot make {var:1} yet.'),
        'cannotLead' => lang('The rest of the site is made without it; you can add it later in the editor.'),
        'notMade'   => lang('Not made yet'),
        'elsewhere' => lang('The site has such a page in another design; this design makes its own.'),
        'legal'     => lang('Legal pages'),
        'legalLead' => lang('What the law asks of this site. Pinegrap writes no legal text: a page made here holds headings and lines for you to fill in.'),
        'status'    => array(
            'found'   => lang('Already there'),
            'missing' => lang('Missing'),
            'none'    => lang('Not needed'),
        ),
        'foundAt'   => lang('On the page /{var:1}'),
        'switchOn'  => lang('Switched on in Site Settings › Visitors and privacy › Legal documents.'),
        'answers'   => array(
            'make'  => lang('Make it in this design'),
            'page'  => lang('It is at…'),
            'later' => lang('Later'),
        ),
        'makeOn'    => lang('Switch it on'),
        'pickPage'  => lang('The page it is on'),
        'answer'    => lang('Choose an answer.'),
        'pickOne'   => lang('Choose the page.'),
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

/**
 * The kind of kit page a plan's page stands for, read from its name and
 * address: 'contact', 'blog' (a blog or news page) or 'shop' (products,
 * a shop or a store), '' for any other. A word of the name or the address
 * folded as an address counts, and so does the whole name of the brief's
 * chip of that kind in the panel's language. Pure.
 *
 * @param string $name    the page's name
 * @param string $address its address
 * @return string
 */
function pg_site_plan_kit_role($name, $address)
{
    $words = array(
        'contact' => array('contact', 'iletisim', 'ulasin'),
        'blog'    => array('blog', 'news', 'haber', 'haberler', 'duyuru', 'duyurular'),
        'shop'    => array('shop', 'store', 'products', 'urunler', 'magaza', 'catalog', 'katalog'),
    );
    $chips = array('contact' => 'contact', 'blog' => 'blog', 'shop' => 'products');
    $names = function_exists('pg_site_brief_page_names') ? pg_site_brief_page_names() : array();
    $key = pg_site_plan_name_key($name);
    $tokens = array_merge(explode('-', pg_site_plan_fold($name)), explode('-', pg_site_plan_fold($address)));

    foreach ($words as $role => $list) {
        if (array_intersect($tokens, $list)) {
            return $role;
        }
        if ($key !== '' && isset($names[$chips[$role]]) && pg_site_plan_name_key($names[$chips[$role]]) === $key) {
            return $role;
        }
    }

    return '';
}

/**
 * The kit's parts a plan adds, by rule and never by the model: the account
 * always; the shop when the shop is switched on and the brief sells (a
 * shop site, or a page of products); the blog, with the staff area it
 * needs, when a page is a blog or news; the inbox with a contact page;
 * search and error always. Resolved (pg_site_kit_resolve_parts()). Pure.
 *
 * @param array $brief   pg_site_brief_check()'s brief
 * @param array $pages   pg_site_plan_pages()
 * @param bool  $shop_on the shop is switched on (ECOMMERCE)
 * @return string[] part names
 */
function pg_site_plan_kit_parts($brief, $pages, $shop_on)
{
    $roles = array();

    foreach (is_array($pages) ? $pages : array() as $p) {
        $role = pg_site_plan_kit_role(isset($p['name']) ? $p['name'] : '', isset($p['address']) ? $p['address'] : '');
        if ($role !== '') {
            $roles[$role] = true;
        }
    }

    $parts = array('account', 'search', 'error');
    $sells = (is_array($brief) && isset($brief['kind']) && $brief['kind'] === 'shop') || isset($roles['shop']);

    if ($shop_on && $sells) {
        $parts[] = 'shop';
    }
    if (isset($roles['blog'])) {
        $parts[] = 'blog';
    }
    if (isset($roles['contact'])) {
        $parts[] = 'inbox';
    }

    return pg_site_kit_resolve_parts($parts);
}

/**
 * Who may open a kit page, from its template folder: 'everyone' (public),
 * 'members' (registration) or 'staff' (private, and any other). Pure.
 *
 * @param string $folder a template folder key
 * @return string
 */
function pg_site_plan_kit_access($folder)
{
    $who = array('public' => 'everyone', 'registration' => 'members');

    return isset($who[$folder]) ? $who[$folder] : 'staff';
}

// The kit pages' names in the panel's language, by key: the kit's
// titles, which the rows of the plan screen start with.
function pg_site_plan_kit_names()
{
    return array(
        'login'                  => lang('Log In'),
        'register'               => lang('Sign Up'),
        'forgot_password'        => lang('Forgot Password'),
        'set_password'           => lang('Set Password'),
        'logout'                 => lang('Log Out'),
        'my_account'             => lang('My Account'),
        'profile'                => lang('My Profile'),
        'change_password'        => lang('Change Password'),
        'email_preferences'      => lang('Email Preferences'),
        'email_account_welcome'  => lang('Account Welcome E-mail'),
        'email_password_reset'   => lang('Password Reset E-mail'),
        'contact'                => lang('Contact us'),
        'inbox'                  => lang('Inbox'),
        'conversation'           => lang('Conversation'),
        'email_new_message'      => lang('New Message E-mail'),
        'email_message_received' => lang('Message Received E-mail'),
        'email_reply'            => lang('New Reply E-mail'),
        'email_comment'          => lang('New Comment E-mail'),
        'staff'                  => lang('Staff Area'),
        'staff_entry'            => lang('Add to the Staff Directory'),
        'staff_directory'        => lang('Staff Directory'),
        'blog'                   => lang('Blog'),
        'blog_post'              => lang('Blog Post'),
        'blog_new'               => lang('New Blog Post'),
        'blog_category_new'      => lang('Blog Categories'),
        'shop'                   => lang('Shop'),
        'product'                => lang('Product'),
        'cart'                   => lang('Shopping Cart'),
        'checkout'               => lang('Checkout'),
        'order'                  => lang('Order Summary'),
        'address_book'           => lang('Address Book'),
        'favourites'             => lang('Favourites'),
        'email_order'            => lang('Order Receipt E-mail'),
        'search'                 => pg_site_kit_search_title(),
        'error'                  => lang('Page Not Found'),
    );
}

/**
 * The kit's rows on the plan screen ("Pages the site needs to work"): a
 * kit page a row, with its part, name, address, who may open it and
 * whether the site already has a page at its address. A plan page that
 * stands for a kit page (pg_site_plan_kit_role(): the contact page, the
 * blog, the shop) is that page: the first such plan page is named under
 * 'stands' by its address, and the kit's row waits behind it (the screen
 * shows it again when that plan page is removed). Addresses are unique
 * against the plan's and against the site's (#17154): the template's
 * address, or with -2, -3 (pg_site_plan_unique()); 'elsewhere' says the
 * site already used the template's. Pure apart from $site.
 *
 * @param array         $kit   pg_site_kit_template()
 * @param array         $pages pg_site_plan_pages()
 * @param callable|null $site  function (string $name): bool, true when the site uses it
 * @return array parts, rows (key, part, name, address, who, elsewhere), stands (kit key => plan address)
 */
function pg_site_plan_kit_rows($kit, $pages, $site = null)
{
    $site = is_callable($site) ? $site : null;
    $max = pg_site_plan_limits()['address'];
    $names = pg_site_plan_kit_names();
    $parts = (is_array($kit) && isset($kit['kit_parts'])) ? (array) $kit['kit_parts'] : array();
    $part_of = array();
    $all = pg_site_kit_parts();

    foreach ($parts as $part) {
        foreach ($all[$part]['pages'] as $key) {
            if (!isset($part_of[$key])) {
                $part_of[$key] = $part;
            }
        }
    }

    $taken = array();
    $stands = array();

    foreach (is_array($pages) ? $pages : array() as $p) {
        $address = isset($p['address']) ? (string) $p['address'] : '';
        $taken[$address] = true;
        $role = pg_site_plan_kit_role(isset($p['name']) ? $p['name'] : '', $address);
        if ($role !== '' && isset($part_of[$role]) && !isset($stands[$role])) {
            $stands[$role] = $address;
        }
    }

    $rows = array();

    foreach ((is_array($kit) && isset($kit['pages'])) ? $kit['pages'] : array() as $p) {
        $key = isset($p['key']) ? (string) $p['key'] : '';
        if (!isset($part_of[$key])) {
            continue;
        }
        $base = pg_site_plan_fold(isset($p['name']) ? $p['name'] : $key);
        $base = $base !== '' ? $base : pg_site_plan_address($key);
        $address = pg_site_plan_unique($base, $taken, $max, $site);
        $taken[$address] = true;
        $title = isset($names[$key]) ? $names[$key] : (isset($p['title']) ? (string) $p['title'] : $key);

        $rows[] = array(
            'key'       => $key,
            'part'      => $part_of[$key],
            'name'      => pg_sketch_ai_plain($title, pg_site_plan_limits()['name']),
            'address'   => $address,
            'who'       => pg_site_plan_kit_access(isset($p['folder']) ? (string) $p['folder'] : ''),
            'elsewhere' => $site !== null && call_user_func($site, $base),
        );
    }

    return array('parts' => $parts, 'rows' => $rows, 'stands' => $stands);
}

/**
 * The kit a plan adds, as the plan's answer carries it
 * (pg_site_plan_request()): the parts by rule and their rows, the
 * addresses checked with the site; null when the template the kit is cut
 * from is not there.
 *
 * @param array         $brief pg_site_brief_check()'s brief
 * @param array         $pages pg_site_plan_pages()
 * @param callable|null $site  pg_site_plan_site_taken()
 * @param string[]      $more  parts the plan's capabilities need
 * @return array|null pg_site_plan_kit_rows()
 */
function pg_site_plan_kit($brief, $pages, $site = null, $more = array())
{
    $parts = pg_site_plan_kit_parts($brief, $pages, defined('ECOMMERCE') && ECOMMERCE);
    $kit = pg_site_kit(pg_site_kit_resolve_parts(array_merge($parts, is_array($more) ? $more : array())));

    return is_array($kit) ? pg_site_plan_kit_rows($kit, $pages, $site) : null;
}
