<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The prototype viewer (prototype.php): one design's draft pages played as a
 * clickable prototype.
 *
 * The viewer is two requests. The signed-in one draws a small bar (the
 * design's name, its draft pages, a hotspots switch, close) around a
 * sandboxed frame. The frame is a second request with no session and no
 * cookie at all, admitted by a short-lived signed address the first one
 * made and bound to the browser it made it for (the session cookie is
 * compared, no session is started): there is no signed-in person in it
 * whose rights could decide what a list or a widget shows, so the draft is
 * drawn exactly as a signed-out visitor would get it once it is published.
 * Every link of the drawn page is resolved (includes/fn/link_resolve.php)
 * and rewritten here: to another draft of the design it stays in the
 * prototype, to a page on the site it opens that page in a new tab, to
 * nothing it is marked and goes nowhere.
 *
 * Loaded by prototype.php only (and by the tests).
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
 * How long a frame address is accepted, in seconds: fifteen minutes. A click
 * in the prototype goes back through the viewer, which makes a new one.
 *
 * @return int
 */
function pg_proto_frame_ttl()
{
    return 900;
}

/**
 * Whether a role may open the viewer: administrators, designers and managers
 * (0-2), the people who can already open a saved draft at its address.
 *
 * @param mixed $role USER_ROLE or a user row's role
 * @return bool
 */
function pg_proto_viewer_role_allowed($role)
{
    if (is_int($role)) {
        $role = (string) $role;
    }

    return is_string($role) && in_array($role, array('0', '1', '2'), true);
}

/**
 * A short piece of address text (a record code, the part of a pretty address
 * after the page name) as the viewer passes it on: plain text without control
 * characters, at most $max characters, '' otherwise.
 *
 * @param mixed $value
 * @param int   $max
 * @return string
 */
function pg_proto_clean_text($value, $max)
{
    if (!is_string($value) || ($value === '') || (mb_strlen($value) > $max) || preg_match('/[\x00-\x1F\x7F]/', $value)) {
        return '';
    }

    return $value;
}

/**
 * A section name (the fragment of a link) as the viewer passes it on to the
 * frame's address: at most 200 characters without control characters, every
 * character a fragment may not hold written as a %-escape (an escape already
 * written stays as it is); '' otherwise.
 *
 * @param mixed $value
 * @return string
 */
function pg_proto_clean_fragment($value)
{
    // The limit counts the name, not its escapes: the viewer cleans the
    // escaped form it is handed again, and must keep what the link kept.
    if (!is_string($value) || ($value === '') || (strlen(rawurldecode($value)) > 200) || preg_match('/[\x00-\x1F\x7F]/', $value)) {
        return '';
    }

    $clean = preg_replace_callback('~[^A-Za-z0-9\-._\~!$&\'()*+,;=:@/?%]~', function ($match) {
        return rawurlencode($match[0]);
    }, $value);

    return is_string($clean) ? $clean : '';
}

/**
 * The signature of a frame address: design, page, person, expiry, and the
 * item and record the page shows, so an address opens only the view it was
 * made for. Its own prefix keeps it apart from any other HMAC made with the
 * same key; the item and the record are %-escaped, so no ':' of theirs can
 * shift a part into the next.
 *
 * @param mixed  $style_id
 * @param mixed  $page_id
 * @param mixed  $user_id  the person the viewer was opened by
 * @param mixed  $expires  Unix time
 * @param string $key      ENCRYPTION_KEY
 * @param string $sub      the part of a pretty address after the page name
 * @param string $record   a record code (?r=)
 * @param mixed  $bundle_id a release bundle whose preview the frame draws,
 *                          0 for a design's prototype (its signature stays
 *                          as it was)
 * @return string 64 hex characters, '' when any part is missing
 */
function pg_proto_frame_sign($style_id, $page_id, $user_id, $expires, $key, $sub = '', $record = '', $bundle_id = 0)
{
    $style_id = (int) $style_id;
    $page_id = (int) $page_id;
    $user_id = (int) $user_id;
    $expires = (int) $expires;
    $key = (string) $key;

    if (($style_id <= 0) || ($page_id <= 0) || ($user_id <= 0) || ($expires <= 0) || ($key === '')) {
        return '';
    }

    // The item and the record are escaped, so a bundle's part can never be
    // read as theirs: a bundle's address does not open a design's frame, nor
    // the other way round.
    return hash_hmac('sha256', 'prototype-frame:' . $style_id . ':' . $page_id . ':' . $user_id . ':' . $expires
        . ':' . rawurlencode((string) $sub) . ':' . rawurlencode((string) $record)
        . (((int) $bundle_id > 0) ? ':bundle:' . (int) $bundle_id : ''), $key);
}

/**
 * What binds a frame address to the browser the viewer made it for: a MAC of
 * the address's signature and that browser's session id, sent as b=. The
 * page's own scripts run in the frame and can read its address (a tag pasted
 * into the design reports it to its vendor), so the address must open
 * nothing without the session cookie it was made for, which those scripts
 * cannot read. A MAC of its own rather than a part of the signature: an
 * address asked for by another browser, or by the same one after its
 * session changed, is refused without being counted as a forgery
 * (pg_proto_frame_state() answers 'unbound', not 'invalid').
 *
 * @param string $signature pg_proto_frame_sign()
 * @param string $client    the viewer's session id
 * @param string $key       ENCRYPTION_KEY
 * @return string 64 hex characters, '' when any part is missing
 */
function pg_proto_frame_bind($signature, $client, $key)
{
    $signature = (string) $signature;
    $client = (string) $client;
    $key = (string) $key;

    if (($signature === '') || ($client === '') || ($key === '')) {
        return '';
    }

    return hash_hmac('sha256', 'prototype-bind:' . $signature . ':' . $client, $key);
}

/**
 * The frame's address: the viewer, the signed query and the section the
 * frame scrolls to. A fragment never reaches the server, so it is no part of
 * the signature.
 *
 * @param string $viewer PATH . SOFTWARE_DIRECTORY . '/prototype.php'
 * @param string $query  pg_proto_frame_query()
 * @param string $anchor pg_proto_clean_fragment()
 * @return string
 */
function pg_proto_frame_url($viewer, $query, $anchor = '')
{
    return (string) $viewer . '?' . (string) $query . (((string) $anchor !== '') ? '#' . (string) $anchor : '');
}

/**
 * The address a visitor would ask the drawn page by: what the frame's
 * widgets read as the request (get_request_uri()) for the links they build
 * to the page itself (language switcher, calendar, sign-in's way back), in
 * place of the frame's own signed address.
 *
 * @param string $path   PATH
 * @param string $name   page name
 * @param string $sub    the part of a pretty address after the page name
 * @param string $record a record code (?r=)
 * @return string
 */
function pg_proto_public_uri($path, $name, $sub = '', $record = '')
{
    $uri = (string) $path . encode_url_path((string) $name);

    if ((string) $sub !== '') {
        $uri .= '/' . encode_url_path((string) $sub);
    }

    if ((string) $record !== '') {
        $uri .= '?r=' . rawurlencode((string) $record);
    }

    return $uri;
}

/**
 * The pg_consent cookie value of a visitor who refused every optional
 * category (pg_consent_parse() reads it back): the frame's answer to the
 * cookie notice, so no tag held for consent starts in a prototype.
 *
 * @param array $letters pg_consent_category_letters()
 * @return string
 */
function pg_proto_consent_refused($letters)
{
    $value = '1';

    foreach ((array) $letters as $letter) {
        $value .= '.' . $letter . '0';
    }

    return $value;
}

/**
 * Cuts the language directory off an item name (/de/about is the page
 * "about" in German): only a prefix the site has, compared as written, the
 * way router.php compares it.
 *
 * @param string $item      pg_link_parse() item
 * @param array  $languages prefix => language code (pg_tr_prefix_map())
 * @return array language (the prefix, '' for none), item (the rest)
 */
function pg_proto_split_language($item, $languages)
{
    return pg_link_split_language($item, $languages);
}

/**
 * The query string of a frame address, without the leading "?".
 *
 * @param string $bind      pg_proto_frame_bind(), '' for none
 * @param int    $bundle_id a release bundle's preview (k=), 0 for none
 * @return string
 */
function pg_proto_frame_query($style_id, $page_id, $user_id, $expires, $signature, $sub = '', $record = '', $bind = '', $bundle_id = 0)
{
    $query = 'frame=1'
        . '&s=' . (int) $style_id
        . '&p=' . (int) $page_id
        . '&u=' . (int) $user_id
        . '&e=' . (int) $expires
        . '&sig=' . rawurlencode((string) $signature);

    if ((string) $bind !== '') {
        $query .= '&b=' . rawurlencode((string) $bind);
    }

    if ((int) $bundle_id > 0) {
        $query .= '&k=' . (int) $bundle_id;
    }

    if ((string) $sub !== '') {
        $query .= '&sub=' . rawurlencode((string) $sub);
    }

    if ((string) $record !== '') {
        $query .= '&r=' . rawurlencode((string) $record);
    }

    return $query;
}

/**
 * Reads a frame address from the request. Design, page, person and expiry
 * are plain positive whole numbers written as such; the signature is 64
 * lower-case hex characters. Anything else is no address. The record code
 * and the sub-address are optional and dropped when they are not plain text;
 * a binding that is not 64 hex characters is read as none (an address that
 * is not bound, not a forged one). A release bundle (k) is optional, a
 * plain positive whole number when given.
 *
 * @param mixed $source $_GET
 * @return array|null s, p, u, e, k (int, 0 for no bundle), sig, sub, r, b
 *                    (string)
 */
function pg_proto_frame_parse($source)
{
    if (!is_array($source)) {
        return null;
    }

    $parsed = array();

    foreach (array('s', 'p', 'u', 'e') as $name) {
        $value = isset($source[$name]) ? $source[$name] : null;

        if (!is_string($value) || (preg_match('/^[1-9][0-9]{0,9}$/', $value) !== 1) || ((string) (int) $value !== $value)) {
            return null;
        }

        $parsed[$name] = (int) $value;
    }

    $signature = isset($source['sig']) ? $source['sig'] : null;

    if (!is_string($signature) || (preg_match('/^[0-9a-f]{64}$/', $signature) !== 1)) {
        return null;
    }

    $parsed['k'] = 0;

    if (isset($source['k'])) {
        $bundle = $source['k'];

        if (!is_string($bundle) || (preg_match('/^[1-9][0-9]{0,9}$/', $bundle) !== 1) || ((string) (int) $bundle !== $bundle)) {
            return null;
        }

        $parsed['k'] = (int) $bundle;
    }

    $parsed['sig'] = $signature;
    $parsed['sub'] = pg_proto_clean_text(isset($source['sub']) ? $source['sub'] : '', 255);
    $parsed['r'] = pg_proto_clean_text(isset($source['r']) ? $source['r'] : '', 100);

    $bind = isset($source['b']) ? $source['b'] : '';
    $parsed['b'] = (is_string($bind) && (preg_match('/^[0-9a-f]{64}$/', $bind) === 1)) ? $bind : '';

    return $parsed;
}

/**
 * What a frame address can do now: 'ok'; 'invalid' (not parsed, no key, a
 * signature that does not match, or an expiry further ahead than the viewer
 * ever sets); 'expired'; 'unbound' (a valid address that is not bound to the
 * browser asking for it, pg_proto_frame_bind()).
 *
 * @param array|null  $parsed pg_proto_frame_parse()
 * @param string      $key
 * @param int         $now
 * @param string|null $client the asking browser's session cookie ('' for
 *                            none); null checks the signature alone
 * @return string
 */
function pg_proto_frame_state($parsed, $key, $now, $client = null)
{
    if (!is_array($parsed) || !isset($parsed['s'], $parsed['p'], $parsed['u'], $parsed['e'], $parsed['sig'])) {
        return 'invalid';
    }

    $expected = pg_proto_frame_sign($parsed['s'], $parsed['p'], $parsed['u'], $parsed['e'], $key,
        isset($parsed['sub']) ? $parsed['sub'] : '', isset($parsed['r']) ? $parsed['r'] : '',
        isset($parsed['k']) ? (int) $parsed['k'] : 0);

    if (($expected === '') || !hash_equals($expected, (string) $parsed['sig'])) {
        return 'invalid';
    }

    if ((int) $parsed['e'] > ((int) $now + pg_proto_frame_ttl() + 60)) {
        return 'invalid';
    }

    if ((int) $parsed['e'] < (int) $now) {
        return 'expired';
    }

    // Checked last: only an address that is genuine and in time can be
    // refused as asked for in the wrong browser.
    if ($client !== null) {
        $bind = pg_proto_frame_bind($parsed['sig'], $client, $key);

        if (($bind === '') || !isset($parsed['b']) || !hash_equals($bind, (string) $parsed['b'])) {
            return 'unbound';
        }
    }

    return 'ok';
}

/**
 * The pages of a design's prototype: its pages in the Drafts folder (a
 * scheduled page is one until it goes live), none in the Recycle Bin, in the
 * order of the editor's tab strip (pg_designer_tab_layout_normalize(): the
 * listed tabs, then the rest by id).
 *
 * A release bundle's preview passes the bundle's pages: then the set is the
 * drafts still waiting in it, once each, in the bundle's order (they may
 * belong to more than one design, so no tab strip orders them), and each
 * page says which live page it replaces (0 for a new page) and its design.
 *
 * @param array             $rows            page rows of the design: page_id,
 *                                           page_name, page_title,
 *                                           page_folder, publish_at
 *                                           (optional), page_style (read
 *                                           for a bundle)
 * @param int               $draft_folder_id pg_page_draft_folder_id()
 * @param int[]             $bin_folder_ids  pg_recycle_bin_folder_ids()
 * @param array|string|null $tab_layout      style.style_tab_layout
 * @param array|null        $bundle_items    pg_page_bundle_items() rows:
 *                                           draft_page_id, live_page_id,
 *                                           live_name, status; null for a
 *                                           design's prototype
 * @return array[] id, name, title, publish_at, scheduled; for a bundle also
 *                 replaces, replaces_name, style
 */
function pg_proto_page_set($rows, $draft_folder_id, $bin_folder_ids, $tab_layout, $bundle_items = null)
{
    $draft_folder_id = (int) $draft_folder_id;

    if ($draft_folder_id <= 0) {
        return array();
    }

    $bins = array();

    foreach ((array) $bin_folder_ids as $folder_id) {
        $bins[(int) $folder_id] = true;
    }

    if (isset($bins[$draft_folder_id])) {
        return array();
    }

    $pages = array();

    foreach ((array) $rows as $row) {
        if (!is_array($row)) {
            continue;
        }

        $id = isset($row['page_id']) ? (int) $row['page_id'] : 0;
        $folder = isset($row['page_folder']) ? (int) $row['page_folder'] : 0;

        if (($id <= 0) || ($folder !== $draft_folder_id)) {
            continue;
        }

        $publish_at = isset($row['publish_at']) ? (int) $row['publish_at'] : 0;

        $pages[$id] = array(
            'id' => $id,
            'name' => isset($row['page_name']) ? (string) $row['page_name'] : '',
            'title' => isset($row['page_title']) ? (string) $row['page_title'] : '',
            'publish_at' => $publish_at,
            'scheduled' => ($publish_at > 0),
        );
    }

    if (!$pages) {
        return array();
    }

    if (is_array($bundle_items)) {
        return pg_proto_bundle_page_order($pages, $rows, $bundle_items);
    }

    $layout = pg_designer_tab_layout_normalize($tab_layout, array_keys($pages));
    $ordered = array();

    foreach ($layout['tabs'] as $tab) {
        $ordered[] = $pages[(int) $tab['id']];
    }

    return $ordered;
}

/**
 * A bundle's drafts in the bundle's order (pg_proto_page_set()): an item
 * already written to the site, a draft no longer in Drafts and a second
 * listing of the same draft are left out. Pure.
 *
 * @param array[] $pages        id => pg_proto_page_set() page, Drafts only
 * @param array   $rows         the page rows, for page_style
 * @param array   $bundle_items pg_page_bundle_items() rows
 * @return array[]
 */
function pg_proto_bundle_page_order($pages, $rows, $bundle_items)
{
    $styles = array();

    foreach ((array) $rows as $row) {
        if (is_array($row) && isset($row['page_id'])) {
            $styles[(int) $row['page_id']] = isset($row['page_style']) ? (int) $row['page_style'] : 0;
        }
    }

    $ordered = array();
    $seen = array();

    foreach ((array) $bundle_items as $item) {
        if (!is_array($item) || !isset($item['draft_page_id']) || (isset($item['status']) && ((string) $item['status'] !== 'waiting'))) {
            continue;
        }

        $id = (int) $item['draft_page_id'];

        if (!isset($pages[$id]) || isset($seen[$id])) {
            continue;
        }

        $seen[$id] = true;
        $page = $pages[$id];
        $page['replaces'] = isset($item['live_page_id']) ? max(0, (int) $item['live_page_id']) : 0;
        $page['replaces_name'] = ($page['replaces'] > 0) && isset($item['live_name']) ? (string) $item['live_name'] : '';
        $page['style'] = isset($styles[$id]) ? $styles[$id] : 0;
        $ordered[] = $page;
    }

    return $ordered;
}

/**
 * The live pages a bundle's preview replaces: live page id => the draft
 * drawn in its place (pg_proto_link_target()'s ctx replaced). Empty for a
 * design's prototype. Pure.
 *
 * @param array[] $pages pg_proto_page_set()
 * @return array
 */
function pg_proto_bundle_replaced($pages)
{
    $replaced = array();

    foreach ((array) $pages as $page) {
        if (!empty($page['replaces']) && !isset($replaced[(int) $page['replaces']])) {
            $replaced[(int) $page['replaces']] = (int) $page['id'];
        }
    }

    return $replaced;
}

/**
 * The viewer's address for a release bundle's preview, which the bar's and
 * the frame's links add a page to (pg_proto_viewer_url()).
 *
 * @param string $viewer    PATH . SOFTWARE_DIRECTORY . '/prototype.php'
 * @param int    $bundle_id
 * @return string
 */
function pg_proto_bundle_viewer($viewer, $bundle_id)
{
    return (string) $viewer . '?bundle=' . (int) $bundle_id;
}

/**
 * The page a prototype opens on: the asked one when it is in the set, else
 * the first (fallback says the asked one was passed over).
 *
 * @param array[] $pages        pg_proto_page_set()
 * @param int     $requested_id
 * @return array id (0 for an empty set), fallback
 */
function pg_proto_start_page($pages, $requested_id)
{
    $requested_id = (int) $requested_id;

    if (!$pages) {
        return array('id' => 0, 'fallback' => false);
    }

    foreach ($pages as $page) {
        if ($page['id'] === $requested_id) {
            return array('id' => $requested_id, 'fallback' => false);
        }
    }

    return array('id' => (int) $pages[0]['id'], 'fallback' => ($requested_id > 0));
}

/**
 * A flow id as the viewer's address may carry it (?flow=): `f<n>`, the
 * shape pg_designer_tab_layout_flows() keeps; '' for anything else, which
 * the viewer ignores.
 *
 * @param mixed $value
 * @return string
 */
function pg_proto_flow_id($value)
{
    return (is_string($value) && preg_match('/^f[1-9][0-9]{0,5}$/D', $value)) ? $value : '';
}

/**
 * The prototype's flows (designer/prototype-flows.md), each with only the
 * steps the viewer can draw: the flow's pages that are in the prototype's
 * page set, in the flow's order, with their notes. A flow none of whose
 * pages is a draft any more stands without steps. Pure.
 *
 * @param array|string|null $layout style.style_tab_layout
 * @param array[]           $pages  pg_proto_page_set()
 * @return array[] id, name ('' for none), steps: [{id, note}]
 */
function pg_proto_flow_list($layout, $pages)
{
    if (is_string($layout)) {
        $layout = ($layout === '') ? null : json_decode($layout, true);
    }

    if (!is_array($layout) || !isset($layout['flows'])) {
        return array();
    }

    $known = array();

    foreach ((array) $pages as $page) {
        if (is_array($page) && isset($page['id'])) {
            $known[(int) $page['id']] = true;
        }
    }

    $list = array();

    foreach (pg_designer_tab_layout_flows($layout['flows'], $known) as $flow) {
        $steps = array();

        foreach ($flow['pages'] as $row) {
            $steps[] = array('id' => (int) $row['p'], 'note' => (string) $row['note']);
        }

        $list[] = array('id' => $flow['id'], 'name' => $flow['name'], 'steps' => $steps);
    }

    return $list;
}

/**
 * One flow of the prototype (pg_proto_flow_list()) by its id; null for an
 * id not shaped `f<n>`, unknown, or a prototype without pages. Pure.
 *
 * @param array|string|null $layout style.style_tab_layout
 * @param mixed             $id     ?flow=
 * @param array[]           $pages  pg_proto_page_set()
 * @return array|null id, name, steps
 */
function pg_proto_flow_pick($layout, $id, $pages)
{
    $id = pg_proto_flow_id($id);

    if (($id === '') || !$pages) {
        return null;
    }

    foreach (pg_proto_flow_list($layout, $pages) as $flow) {
        if ($flow['id'] === $id) {
            return $flow;
        }
    }

    return null;
}

/**
 * The viewer's address while a flow is played: the base with the flow, and
 * the step a page outside the flow was reached from (?step=, from 1; left
 * out for the first), which pg_proto_viewer_url() adds a page to. The base
 * itself with no flow.
 *
 * @param string $base   the viewer's base (pg_proto_viewer_url())
 * @param string $flow_id
 * @param int    $step
 * @return string
 */
function pg_proto_flow_base($base, $flow_id, $step)
{
    $flow_id = pg_proto_flow_id($flow_id);

    if ($flow_id === '') {
        return (string) $base;
    }

    $url = (string) $base . ((strpos((string) $base, '?') === false) ? '?' : '&') . 'flow=' . $flow_id;

    return ((int) $step > 1) ? $url . '&step=' . (int) $step : $url;
}

/**
 * The first page of a flow that the viewer can draw, 0 for none or no
 * flow.
 *
 * @param array|null $flow pg_proto_flow_pick()
 * @return int
 */
function pg_proto_flow_first($flow)
{
    return (is_array($flow) && !empty($flow['steps'])) ? (int) $flow['steps'][0]['id'] : 0;
}

/**
 * The viewer's address for one page of the prototype.
 *
 * @param string $base   PATH . SOFTWARE_DIRECTORY . '/prototype.php', or a
 *                       share link's viewer with its token already in the
 *                       query (pg_proto_link_viewer_base())
 * @param int    $page_id
 * @param string $sub    the part of a pretty address after the page name
 * @param string $record a record code (?r=)
 * @param string $anchor the section the page opens at (pg_proto_clean_fragment())
 * @return string
 */
function pg_proto_viewer_url($base, $page_id, $sub = '', $record = '', $anchor = '')
{
    $url = (string) $base . ((strpos((string) $base, '?') === false) ? '?' : '&') . 'page=' . (int) $page_id;

    if ((string) $sub !== '') {
        $url .= '&sub=' . rawurlencode((string) $sub);
    }

    if ((string) $record !== '') {
        $url .= '&r=' . rawurlencode((string) $record);
    }

    if ((string) $anchor !== '') {
        $url .= '&anchor=' . rawurlencode((string) $anchor);
    }

    return $url;
}

/**
 * The record code (?r=) a link names, as the viewer passes it on; '' for
 * none.
 *
 * @param string $href
 * @return string
 */
function pg_proto_href_record($href)
{
    $query = parse_url((string) $href, PHP_URL_QUERY);

    if (!is_string($query) || ($query === '')) {
        return '';
    }

    parse_str($query, $query_values);

    return pg_proto_clean_text(isset($query_values['r']) ? $query_values['r'] : '', 100);
}

/**
 * Where a link to one view of a page of the prototype leads: a section of
 * the view in the frame scrolls there ('#name'; drawing the view again would
 * put the visitor back at the top), anything else goes through the viewer.
 *
 * @param array  $ctx      pg_proto_link_target()
 * @param int    $page_id  a page of the prototype
 * @param string $sub      the part of a pretty address after the page name
 * @param string $record   a record code (?r=)
 * @param string $fragment pg_proto_clean_fragment()
 * @return array kind (anchor, prototype), page_id, href
 */
function pg_proto_view_target($ctx, $page_id, $sub, $record, $fragment)
{
    $page_id = (int) $page_id;
    $same_view = ($page_id === (isset($ctx['current_page']) ? (int) $ctx['current_page'] : 0))
        && ((string) $sub === (isset($ctx['current_sub']) ? (string) $ctx['current_sub'] : ''))
        && ((string) $record === (isset($ctx['current_record']) ? (string) $ctx['current_record'] : ''));

    if ($same_view && ((string) $fragment !== '')) {
        return array('kind' => 'anchor', 'page_id' => $page_id, 'href' => '#' . $fragment);
    }

    return array('kind' => 'prototype', 'page_id' => $page_id,
        'href' => pg_proto_viewer_url(isset($ctx['viewer']) ? (string) $ctx['viewer'] : '', $page_id, $sub, $record, $fragment));
}

/**
 * Where one link of a drawn draft leads in the prototype.
 *
 * Kinds: prototype (another page of the prototype, or the page on view
 * showing another item: the viewer's address for it, with the section the
 * link names), anchor (a section of the view in the frame: '#name', scrolled
 * there), site (a page, file or item on the site, or a page in another
 * language: opens there in a new tab), draft (a draft of another design or
 * an item under one: marked, goes nowhere), broken (nothing by that name, a
 * binned page or an item under one, an empty or unreadable address: marked,
 * goes nowhere), external (another host), contact (mailto, tel, sms), and
 * '' for what is left as it is (a bare anchor, a script address, a toggle).
 *
 * In a release bundle's preview a link to a live page the bundle replaces
 * opens its replacement, with the item, record and section it names; every
 * other live page opens on the site.
 *
 * @param string $href decoded attribute value
 * @param array  $ctx  env, maps, form_names (pg_link_resolve_item()),
 *                     proto (page id => true), draft_folder, bin_folders
 *                     (folder id => true), current_page, current_sub,
 *                     current_record (the view in the frame), languages
 *                     (pg_tr_prefix_map()), viewer, replaced (optional:
 *                     pg_proto_bundle_replaced())
 * @return array kind, page_id, href ('' for draft and broken)
 */
function pg_proto_link_target($href, $ctx)
{
    $href = trim((string) $href);
    $env = isset($ctx['env']) ? $ctx['env'] : array();
    $maps = isset($ctx['maps']) ? $ctx['maps'] : array();
    $proto = isset($ctx['proto']) ? $ctx['proto'] : array();
    $out = array('kind' => '', 'page_id' => 0, 'href' => $href);

    $parsed = pg_link_parse($href, $env);

    if ($parsed['result'] !== null) {
        switch ($parsed['result']['class']) {
            case 'anchor':
            case 'script':
                return $out;

            case 'mailto':
            case 'tel':
            case 'sms':
                $out['kind'] = 'contact';
                return $out;

            case 'host':
            case 'ftp':
            case 'data':
            case 'scheme':
                $out['kind'] = 'external';
                return $out;

            case 'self':
                // A bare query string is read against the view on screen, as
                // a browser reads it: the page and the item stay, the query
                // (so the record) and the fragment are the link's own.
                if (strpos($href, '?') === 0) {
                    return pg_proto_view_target($ctx,
                        isset($ctx['current_page']) ? (int) $ctx['current_page'] : 0,
                        isset($ctx['current_sub']) ? (string) $ctx['current_sub'] : '',
                        pg_proto_href_record($href),
                        pg_proto_clean_fragment(parse_url($href, PHP_URL_FRAGMENT)));
                }

                $out['kind'] = 'site';
                return $out;

            case 'outside':
            case 'robots':
            case 'backend':
                $out['kind'] = 'site';
                return $out;

            default:
                return array('kind' => 'broken', 'page_id' => 0, 'href' => '');
        }
    }

    // A page in another language is the same page under a language
    // directory; its name decides as it does without one.
    $split = pg_proto_split_language($parsed['item'], isset($ctx['languages']) ? $ctx['languages'] : array());
    $item = $split['item'];
    $resolved = pg_link_resolve_item($item, $maps, isset($ctx['form_names']) ? $ctx['form_names'] : array());

    if ($resolved['type'] === 'unknown') {
        return array('kind' => 'broken', 'page_id' => 0, 'href' => '');
    }

    $record = pg_proto_href_record($href);
    $fragment = pg_proto_clean_fragment(parse_url($href, PHP_URL_FRAGMENT));

    // The page the address is drawn on: the page itself, or for a pretty
    // address (a product, a record) the page before the slash, whose folder
    // decides as it does for a link to that page. Under a page of the
    // prototype it is that page showing the item.
    $page_id = ($resolved['type'] === 'page') ? (int) $resolved['id'] : 0;
    $sub = '';

    if (in_array($resolved['type'], array('page', 'product', 'product_group'), true) && (mb_strpos($item, '/') !== false)) {
        $prefix = mb_substr($item, 0, mb_strpos($item, '/'));

        if (isset($maps['pages'][$prefix])) {
            $page_id = (int) $maps['pages'][$prefix]['id'];
            $sub = trim(mb_substr($item, mb_strpos($item, '/') + 1), '/');
        }
    }

    // A page the bundle replaces is drawn as its replacement; another
    // language's version stays the live one, since the frame draws the
    // source language only.
    if (($page_id > 0) && ($split['language'] === '') && isset($ctx['replaced'][$page_id])) {
        return pg_proto_view_target($ctx, (int) $ctx['replaced'][$page_id], $sub, $record, $fragment);
    }

    $in_proto = ($page_id > 0) && isset($proto[$page_id]);

    // The frame draws the source language only, so another language's
    // version of a draft opens on the site like any other page.
    if ($in_proto && ($split['language'] === '')) {
        return pg_proto_view_target($ctx, $page_id, $sub, $record, $fragment);
    }

    if (($resolved['type'] === 'page') && ($page_id <= 0)) {
        return array('kind' => 'broken', 'page_id' => 0, 'href' => '');
    }

    if (($page_id > 0) && !$in_proto) {
        $folder = null;

        foreach ((isset($maps['pages']) ? $maps['pages'] : array()) as $page) {
            if ((int) $page['id'] === $page_id) {
                $folder = (int) $page['folder'];
                break;
            }
        }

        if (($folder !== null) && isset($ctx['bin_folders'][$folder])) {
            return array('kind' => 'broken', 'page_id' => $page_id, 'href' => '');
        }

        if (($folder !== null) && isset($ctx['draft_folder']) && ($folder === (int) $ctx['draft_folder'])) {
            return array('kind' => 'draft', 'page_id' => $page_id, 'href' => '');
        }
    }

    // A relative address is read against the site root (pg_link_parse());
    // the frame is not at the site root, so it is written out in full.
    $site_href = $href;

    if (!preg_match('~^(/|[a-z][a-z0-9+.-]*:)~i', $href)) {
        $site_href = (isset($env['path']) ? (string) $env['path'] : '/') . $href;
    }

    return array('kind' => 'site', 'page_id' => $page_id, 'href' => $site_href);
}

/**
 * Splits markup into the parts whose links are page links and the parts
 * that only look like markup: script and style bodies, text areas and
 * comments. Odd indexes are the second kind.
 *
 * @param string $html
 * @return string[]|null null when the markup could not be split
 */
function pg_proto_html_parts($html)
{
    $parts = preg_split('~(<script\b[^>]*>.*?</script\s*>|<style\b[^>]*>.*?</style\s*>|<textarea\b[^>]*>.*?</textarea\s*>|<!--.*?-->)~is', (string) $html, -1, PREG_SPLIT_DELIM_CAPTURE);

    return is_array($parts) ? $parts : null;
}

/**
 * Every tag of a piece of markup, read the way a browser tokenizes it:
 * group 1 is the name as written ("/name" for an end tag), group 2 what
 * follows up to the ">" that ends the tag. A quote opens a quoted value only
 * after "=", and a quoted value runs to its own closing quote, so a "<a"
 * written inside another tag's attribute value (a popover's content, a
 * custom element's setting) is part of that tag and never read as a link.
 * Every repeat is possessive: markup that does not close cannot make the
 * match backtrack.
 *
 * @return string a preg pattern
 */
function pg_proto_tag_pattern()
{
    return '~<(/?[a-z][^\s/>]*+)((?:[\s/]++|(?:=[^\s/>=]*+|[^\s/>=]++)(?:\s*+=\s*+(?:"[^"]*+"|\'[^\']*+\'|[^\s"\'>][^\s>]*+)?)?)*+)>~i';
}

/**
 * The attributes of one start tag, in order: name (lower case), value
 * (decoded; null for an attribute written without one) and the text it was
 * written as.
 *
 * @param string $inner the tag without "<", its name and ">" (group 2 of
 *                      pg_proto_tag_pattern())
 * @return array[]
 */
function pg_proto_tag_attributes($inner)
{
    // An unquoted value runs to the next space, as the browser tokenizes it:
    // "=", "<" and "`" in it are part of the value (href=/shop?r=12).
    preg_match_all('~([^\s"\'<>/=`]+)(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s"\'>][^\s>]*))?~', (string) $inner, $matches, PREG_SET_ORDER);

    $attributes = array();

    foreach ($matches as $match) {
        $value = null;

        if (isset($match[2]) && ($match[2] !== '')) {
            $raw = $match[2];

            if (($raw[0] === '"') || ($raw[0] === "'")) {
                $raw = substr($raw, 1, -1);
            }

            $value = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        } elseif (strpos($match[0], '=') !== false) {
            $value = '';
        }

        $attributes[] = array('name' => strtolower($match[1]), 'value' => $value, 'text' => $match[0]);
    }

    return $attributes;
}

/**
 * The href of every link in the markup, decoded, in order, outside scripts,
 * styles, text areas and comments.
 *
 * @param string $html
 * @return string[]
 */
function pg_proto_html_hrefs($html)
{
    $parts = pg_proto_html_parts($html);
    $hrefs = array();

    if ($parts === null) {
        return $hrefs;
    }

    foreach ($parts as $index => $part) {
        if (($index % 2) === 1) {
            continue;
        }

        if (!preg_match_all(pg_proto_tag_pattern(), $part, $tags, PREG_SET_ORDER)) {
            continue;
        }

        foreach ($tags as $tag) {
            if (strtolower($tag[1]) !== 'a') {
                continue;
            }

            foreach (pg_proto_tag_attributes(isset($tag[2]) ? $tag[2] : '') as $attribute) {
                if (($attribute['name'] === 'href') && ($attribute['value'] !== null)) {
                    $hrefs[] = $attribute['value'];
                    break;
                }
            }
        }
    }

    return $hrefs;
}

/**
 * The links of a drawn page rewritten for the prototype. Each link's href is
 * handed to $classify (pg_proto_link_target()); a link it leaves alone (kind
 * '') keeps its tag exactly as written. Other attributes keep their place
 * and text; href, target, rel and the viewer's own data attributes are
 * written anew. Scripts, styles, text areas and comments are not touched.
 *
 * @param string   $html
 * @param callable $classify href => pg_proto_link_target() result
 * @param array    $strings  broken, draft: the title an inert link gets
 * @return string the markup unchanged when it could not be read
 */
function pg_proto_rewrite_links($html, $classify, $strings = array())
{
    $parts = pg_proto_html_parts($html);

    if ($parts === null) {
        return (string) $html;
    }

    $rewrite_tag = function ($match) use ($classify, $strings) {
        // Only a link is rewritten; every other tag is matched so that what
        // its attribute values hold is never taken for a link.
        if ((strtolower($match[1]) !== 'a') || !isset($match[2]) || (trim($match[2]) === '')) {
            return $match[0];
        }

        $attributes = pg_proto_tag_attributes($match[2]);
        $href = null;

        foreach ($attributes as $attribute) {
            if (($attribute['name'] === 'href') && ($attribute['value'] !== null)) {
                $href = $attribute['value'];
                break;
            }
        }

        if ($href === null) {
            return $match[0];
        }

        $target = call_user_func($classify, $href);
        $kind = (is_array($target) && isset($target['kind'])) ? (string) $target['kind'] : '';

        if ($kind === '') {
            return $match[0];
        }

        $inert = (($kind === 'broken') || ($kind === 'draft'));
        $set = array();

        if ($inert) {
            $set['data-pg-proto'] = $kind;
            $set['data-pg-proto-href'] = $href;
            $set['aria-disabled'] = 'true';
        } else {
            $set['href'] = (string) $target['href'];
            // A section of the view scrolls inside the frame, another page
            // of the prototype moves the viewer, the rest opens a new tab.
            $set['target'] = ($kind === 'prototype') ? '_top' : (($kind === 'anchor') ? '_self' : '_blank');

            if (($kind !== 'prototype') && ($kind !== 'anchor')) {
                $rel = '';

                foreach ($attributes as $attribute) {
                    if ($attribute['name'] === 'rel') {
                        $rel = (string) $attribute['value'];
                    }
                }

                $tokens = preg_split('/\s+/', trim($rel), -1, PREG_SPLIT_NO_EMPTY);
                $wanted = ($kind === 'site') ? array('noopener') : array('noopener', 'noreferrer');

                foreach ($wanted as $token) {
                    if (!in_array($token, array_map('strtolower', $tokens), true)) {
                        $tokens[] = $token;
                    }
                }

                $set['rel'] = implode(' ', $tokens);
            }

            $set['data-pg-proto'] = $kind;
        }

        $written = array();
        $out = '<' . $match[1];
        $present = array();

        foreach ($attributes as $attribute) {
            $name = $attribute['name'];
            $present[$name] = true;

            // An inert link has no address, so nothing opens it.
            if ($inert && ($name === 'href')) {
                continue;
            }

            if (array_key_exists($name, $set)) {
                if (!isset($written[$name])) {
                    $out .= ' ' . $name . '="' . h($set[$name]) . '"';
                    $written[$name] = true;
                }
                continue;
            }

            $out .= ' ' . $attribute['text'];
        }

        foreach ($set as $name => $value) {
            if (!isset($written[$name])) {
                $out .= ' ' . $name . '="' . h($value) . '"';
            }
        }

        if ($inert) {
            if (!isset($present['role'])) {
                $out .= ' role="link"';
            }

            if (!isset($present['title']) && isset($strings[$kind]) && ((string) $strings[$kind] !== '')) {
                $out .= ' title="' . h($strings[$kind]) . '"';
            }
        }

        return $out . '>';
    };

    foreach ($parts as $index => $part) {
        if (($index % 2) === 1) {
            continue;
        }

        $rewritten = preg_replace_callback(pg_proto_tag_pattern(), $rewrite_tag, $part);

        if ($rewritten !== null) {
            $parts[$index] = $rewritten;
        }
    }

    return implode('', $parts);
}

/**
 * Whether a frame is drawn for comments: with node marks (data-pg-node) and
 * the comment script. Only a share link's frame, and only with the link's
 * "Allow comments" on a site that keeps comments; the staff viewer (no link)
 * and every served page stay as they are. Pure.
 *
 * @param array|null $link  prototype_links row, null for the staff viewer
 * @param bool       $ready pg_proto_comments_ready()
 * @return bool
 */
function pg_proto_frame_comment_mode($link, $ready)
{
    return (bool) $ready && is_array($link) && !empty($link['allow_comments']) && ((string) $link['allow_comments'] !== '0');
}

/**
 * The frame's own additions to a drawn page: robots and referrer meta tags,
 * the cookie and storage shim and the marks' styles at the start of the
 * head, the helper script at the end of the body. The script outlines the
 * links while the viewer's hotspots switch is on (a message from the
 * viewer), flashes them for a moment when a click misses (lands on no link,
 * button or field) while the switch is off, keeps inert links inert, opens a link a script drew later in a
 * new tab, and says why a form does not send (the frame's sandbox stops the
 * submission itself).
 *
 * With `comments` (a link's frame drawn for comments,
 * pg_proto_frame_comment_mode()) the script also has the comment mode: while
 * the viewer has it on, a click follows nothing and is posted to the viewer
 * as a place (the nearest marked node and the click inside it as two
 * percentages), and the pins the viewer sends are drawn over their nodes. The
 * frame never gets a comment's name or text, only its number and place.
 *
 * @param string $html
 * @param array  $strings forms, broken, draft; comments (bool), pin (the
 *                        pin's label, {n} for its number)
 * @param array  $cookies name => value the shim's jar starts with (the
 *                        cookie notice's answer)
 * @return string
 */
function pg_proto_frame_inject($html, $strings, $cookies = array())
{
    $html = (string) $html;
    $config = array(
        'forms' => isset($strings['forms']) ? (string) $strings['forms'] : '',
        'broken' => isset($strings['broken']) ? (string) $strings['broken'] : '',
        'draft' => isset($strings['draft']) ? (string) $strings['draft'] : '',
    );
    $comments = !empty($strings['comments']);

    if ($comments) {
        $config['pin'] = isset($strings['pin']) ? (string) $strings['pin'] : '{n}';
    }

    $jar = array();

    foreach ((array) $cookies as $name => $value) {
        $jar[(string) $name] = (string) $value;
    }

    // First in the head, before any script of the page: in the frame's
    // opaque origin reading document.cookie or the storage objects throws,
    // which stopped the site's own scripts. They get a cookie jar and
    // storage that live in memory for this view only, a first visit that
    // keeps nothing; the jar holds the answer the server drew the page with,
    // so a script reading the consent cookie sees the same refusal.
    $shim = '<script id="pg-proto-shim">(function () {'
        . 'var jar = ' . json_encode((object) $jar, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . ';'
        . 'try { void document.cookie; } catch (e) {'
        . 'try { Object.defineProperty(document, "cookie", { configurable: true,'
        . 'get: function () { var out = []; for (var k in jar) { if (Object.prototype.hasOwnProperty.call(jar, k)) out.push(k + "=" + jar[k]); } return out.join("; "); },'
        . 'set: function (v) {'
        . 'v = String(v); var pair = v.split(";")[0], at = pair.indexOf("=");'
        . 'if (at < 1) return;'
        . 'var name = pair.slice(0, at).trim(), age = /;\s*max-age=(-?\d+)/i.exec(v), exp = /;\s*expires=([^;]+)/i.exec(v);'
        . 'if ((age && +age[1] <= 0) || (exp && Date.parse(exp[1]) < Date.now())) { delete jar[name]; } else { jar[name] = pair.slice(at + 1).trim(); }'
        . '} }); } catch (e2) {}'
        . '}'
        . 'function memory() { var d = {}; return {'
        . 'getItem: function (k) { k = String(k); return Object.prototype.hasOwnProperty.call(d, k) ? d[k] : null; },'
        . 'setItem: function (k, v) { d[String(k)] = String(v); },'
        . 'removeItem: function (k) { delete d[String(k)]; },'
        . 'clear: function () { d = {}; },'
        . 'key: function (i) { var keys = Object.keys(d); return (i >= 0 && i < keys.length) ? keys[i] : null; },'
        . 'get length() { return Object.keys(d).length; }'
        . '}; }'
        . '["localStorage", "sessionStorage"].forEach(function (name) {'
        . 'try { void window[name]; } catch (e) { try { Object.defineProperty(window, name, { configurable: true, value: memory() }); } catch (e2) {} }'
        . '});'
        . '})();</script>';

    $head = '<meta name="robots" content="noindex, nofollow"><meta name="referrer" content="no-referrer">'
        . $shim
        . '<style id="pg-proto-style">'
        // The cookie notice is answered with no (prototype.php) and not
        // shown: nothing is kept between pages, so it would open on every
        // one, and an answer given there would start the tags it holds.
        . '#pg-cc{display:none!important}'
        . 'a[data-pg-proto="broken"],a[data-pg-proto="draft"]{cursor:not-allowed;text-decoration-line:underline;text-decoration-style:wavy;text-decoration-color:#dc3545}'
        . '.pg-proto-hotspots a[data-pg-proto="prototype"],.pg-proto-hotspots a[data-pg-proto="anchor"]{outline:2px solid rgba(13,110,253,.9)!important;outline-offset:2px;background-color:rgba(13,110,253,.12)!important}'
        . '.pg-proto-hotspots a[data-pg-proto="site"],.pg-proto-hotspots a[data-pg-proto="external"],.pg-proto-hotspots a[data-pg-proto="contact"]{outline:2px dashed rgba(25,135,84,.9)!important;outline-offset:2px}'
        . '.pg-proto-hotspots a[data-pg-proto="broken"],.pg-proto-hotspots a[data-pg-proto="draft"]{outline:2px dashed rgba(220,53,69,.95)!important;outline-offset:2px}'
        // A missed click flashes the links that lead somewhere (not the
        // broken ones or other designs' drafts) and fades out.
        . '.pg-proto-flash a[data-pg-proto]:not([data-pg-proto="broken"]):not([data-pg-proto="draft"]){animation:pg-proto-flash .9s ease-out}'
        . '@keyframes pg-proto-flash{0%,35%{outline:2px solid rgba(13,110,253,.9);outline-offset:2px;background-color:rgba(13,110,253,.18)}100%{outline:2px solid rgba(13,110,253,0);outline-offset:2px;background-color:rgba(13,110,253,0)}}'
        . '@media (prefers-reduced-motion:reduce){.pg-proto-flash a[data-pg-proto]:not([data-pg-proto="broken"]):not([data-pg-proto="draft"]){animation:none;outline:2px solid rgba(13,110,253,.9)!important;outline-offset:2px}}'
        . '.pg-proto-toast{position:fixed;left:50%;bottom:16px;z-index:2147483647;max-width:calc(100% - 32px);padding:8px 14px;border-radius:8px;background:rgba(33,37,41,.95);color:#fff;font:14px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;opacity:0;pointer-events:none;transform:translate(-50%,12px);transition:opacity .2s,transform .2s}'
        . '.pg-proto-toast-on{opacity:1;transform:translate(-50%,0)}'
        . '@media (prefers-reduced-motion:reduce){.pg-proto-toast{transition:none}}'
        . ($comments ? pg_proto_frame_comment_css() : '')
        . '</style>';

    $script = '<script id="pg-proto-frame">(function () {'
        . 'var cfg = ' . json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . ';'
        . 'var root = document.documentElement, toastEl = null, toastTimer = 0, flashTimer = 0;'
        . 'function toast(text) {'
        . 'if (!text || !document.body) return;'
        . 'if (!toastEl) { toastEl = document.createElement("div"); toastEl.className = "pg-proto-toast"; toastEl.setAttribute("role", "status"); document.body.appendChild(toastEl); }'
        . 'toastEl.textContent = text; toastEl.classList.add("pg-proto-toast-on");'
        . 'clearTimeout(toastTimer); toastTimer = setTimeout(function () { toastEl.classList.remove("pg-proto-toast-on"); }, 2600);'
        . '}'
        . ($comments ? 'var pgComment = { on: false };document.addEventListener("click", function (e) { if (pgComment.on && pgComment.click) pgComment.click(e); }, true);' : '')
        // The viewer switches the hotspots; a phone's viewer asks where the
        // page is scrolled to before it draws it again after a save, and
        // hands the place back to the new drawing.
        . 'window.addEventListener("message", function (e) {'
        . 'if (e.source !== window.parent || !e.data) return;'
        . 'var kind = e.data.pgPrototype;'
        . 'if (kind === "hotspots") { root.classList.toggle("pg-proto-hotspots", !!e.data.on); }'
        . 'else if (kind === "where") { window.parent.postMessage({ pgPrototype: "where", y: Math.round(window.pageYOffset || root.scrollTop || 0) }, "*"); }'
        . 'else if (kind === "scroll") { var y = +e.data.y; if (y > 0 && isFinite(y)) window.scrollTo(0, y); }'
        . '});'
        // A click that lands on nothing clickable flashes the links of the
        // page, so a reviewer sees where the prototype goes on. Not while
        // the hotspots are outlined anyway, nor while selecting text or
        // placing a comment.
        . 'function miss(e) {'
        . 'var t = e.target;'
        . 'if (e.button !== 0 || root.classList.contains("pg-proto-hotspots")' . ($comments ? ' || pgComment.on' : '') . ') return;'
        . 'if (!t || !t.closest || t.closest("a, button, input, select, textarea, label, summary, video, audio, [role=button], [role=link], [role=tab], [onclick], [contenteditable]")) return;'
        . 'try { var sel = window.getSelection(); if (sel && !sel.isCollapsed) return; } catch (err) {}'
        . 'if (!document.querySelector("a[data-pg-proto]:not([data-pg-proto=broken]):not([data-pg-proto=draft])")) return;'
        . 'root.classList.remove("pg-proto-flash"); void root.offsetWidth; root.classList.add("pg-proto-flash");'
        . 'clearTimeout(flashTimer); flashTimer = setTimeout(function () { root.classList.remove("pg-proto-flash"); }, 900);'
        . '}'
        // The sandbox refuses a submission before any submit event fires, so
        // the note goes with the click or the Enter key that would send it.
        . 'function sends(el) {'
        . 'var b = (el && el.closest) ? el.closest("button, input") : null;'
        . 'if (!b || !b.form) return false;'
        . 'var type = (b.getAttribute("type") || (b.tagName === "BUTTON" ? "submit" : "text")).toLowerCase();'
        . 'return type === "submit" || type === "image";'
        . '}'
        . 'document.addEventListener("keydown", function (e) {'
        . 'var t = e.target;'
        . 'if (e.key !== "Enter" || !t || t.tagName !== "INPUT" || !t.form) return;'
        . 'if (/^(button|checkbox|radio|file|reset|submit|image)$/i.test(t.type || "")) return;'
        . 'e.preventDefault(); toast(cfg.forms);'
        . '}, true);'
        // A plain click on a link to another view of the prototype is handed
        // to the viewer, which opens it on its own address: a share link's
        // viewer holds the token the frame's links never carry (they name the
        // link by its id), so the way on does not end with the session that
        // opened the link. Only the page number and the view's item go. A
        // click asking for a new tab, or a page outside a viewer, keeps the
        // link's own address.
        . 'function go(e, a) {'
        . 'if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || window.parent === window) return false;'
        . 'var q;'
        . 'try { q = new URL(a.getAttribute("href") || "", document.baseURI).searchParams; } catch (err) { return false; }'
        . 'var page = q.get("page") || "";'
        . 'if (!/^[0-9]+$/.test(page)) return false;'
        . 'window.parent.postMessage({ pgPrototype: "go", page: page, sub: q.get("sub") || "", r: q.get("r") || "", anchor: q.get("anchor") || "" }, "*");'
        . 'return true;'
        . '}'
        . 'document.addEventListener("click", function (e) {'
        . 'if (sends(e.target)) { e.preventDefault(); e.stopImmediatePropagation(); toast(cfg.forms); return; }'
        . 'var a = (e.target && e.target.closest) ? e.target.closest("a") : null;'
        . 'if (!a) { miss(e); return; }'
        . 'var kind = a.getAttribute("data-pg-proto");'
        . 'if (kind === "prototype" && go(e, a)) { e.preventDefault(); return; }'
        . 'if (kind === "broken" || kind === "draft") { e.preventDefault(); e.stopImmediatePropagation(); toast(cfg[kind]); return; }'
        . 'if (kind || !a.hasAttribute("href")) return;'
        . 'var href = a.getAttribute("href") || "";'
        . 'if (href.charAt(0) === "#" || /^javascript:/i.test(href)) return;'
        . 'a.setAttribute("target", "_blank"); a.setAttribute("rel", "noopener noreferrer");'
        . '}, true);'
        . 'document.addEventListener("submit", function (e) { e.preventDefault(); e.stopImmediatePropagation(); toast(cfg.forms); }, true);'
        . ($comments ? pg_proto_frame_comment_script() : '')
        . 'try { window.parent.postMessage({ pgPrototype: "ready" }, "*"); } catch (err) {}'
        . '})();</script>';

    if (preg_match('~<head\b[^>]*>~i', $html, $match, PREG_OFFSET_CAPTURE)) {
        $at = $match[0][1] + strlen($match[0][0]);
        $html = substr($html, 0, $at) . $head . substr($html, $at);
    } else {
        $html = $head . $html;
    }

    $body_end = strripos($html, '</body>');

    if ($body_end !== false) {
        return substr($html, 0, $body_end) . $script . substr($html, $body_end);
    }

    return $html . $script;
}

/**
 * The comment mode's styles in the frame: the crosshair while the mode is on,
 * the pins (a drop whose point is the place), a resolved one greyed, the one
 * open in the viewer ringed, the new one while its box is open dashed.
 *
 * @return string
 */
function pg_proto_frame_comment_css()
{
    return 'html.pg-proto-commenting,html.pg-proto-commenting *{cursor:crosshair!important}'
        . '.pg-proto-pins{position:fixed;inset:0;z-index:2147483646;pointer-events:none;overflow:hidden}'
        . '.pg-proto-pin{position:absolute;box-sizing:border-box;min-width:28px;height:28px;margin:-28px 0 0 0;padding:0 7px;border:2px solid #fff;border-radius:14px 14px 14px 2px;background:#0d6efd;color:#fff;font:600 12px/24px system-ui,-apple-system,"Segoe UI",sans-serif;text-align:center;box-shadow:0 2px 6px rgba(0,0,0,.35);cursor:pointer!important;pointer-events:auto}'
        . '.pg-proto-pin:focus-visible{outline:3px solid rgba(13,110,253,.5);outline-offset:2px}'
        . '.pg-proto-pin-done{background:#6c757d}'
        . '.pg-proto-pin-on{box-shadow:0 0 0 3px rgba(13,110,253,.45),0 2px 6px rgba(0,0,0,.35)}'
        . '.pg-proto-pin-draft{background:#fff;color:#0d6efd;border:2px dashed #0d6efd}'
        . '.pg-proto-mark{position:absolute;box-sizing:border-box;border:2px solid #fd7e14;background:rgba(253,126,20,.08);border-radius:2px;pointer-events:none}';
}

/**
 * The comment mode's part of the frame script (pg_proto_frame_inject()),
 * inside its closure: `cfg.pin`, `root` and `pgComment` (the click hook
 * registered before the link handler, so a click in the mode follows no
 * link) are there. Messages from the viewer: `comment` with on, pins
 * [{id, n, node, x, y, done}], draft {node, x, y} or null, active (a pin
 * id) and marks (node ids "Show what changed" outlines, drawn under the
 * pins whatever the mode). To the viewer: `place` {node, x, y, vx, vy}, `pin` {id, vx, vy} and
 * `missing` {ids}: the pins whose node is not drawn on the page.
 *
 * @return string
 */
function pg_proto_frame_comment_script()
{
    return 'var pins = [], marks = [], draft = null, active = 0, layer = null, lastMissing = "", tick = 0, timer = 0;'
        . 'var NODE = /^[A-Za-z0-9_-]{1,64}$/;'
        . 'function num(v) { return typeof v === "number" && isFinite(v) && v >= 0 && v <= 100; }'
        . 'function pinOk(p) { return p && NODE.test(String(p.node)) && num(p.x) && num(p.y); }'
        . 'function nodeEl(id) { return document.querySelector("[data-pg-node=\"" + id + "\"]"); }'
        . 'function drawn(el) { if (!el) return null; var r = el.getBoundingClientRect(); return (r.width > 0 || r.height > 0) ? r : null; }'
        // The drawn node a point is nearest to; of equals the outer one, which
        // comes first in the document.
        . 'function nearest(x, y) {'
        . 'var best = null, least = Infinity;'
        . 'Array.prototype.forEach.call(document.querySelectorAll("[data-pg-node]"), function (n) {'
        . 'var r = drawn(n);'
        . 'if (!r) return;'
        . 'var dx = Math.max(r.left - x, 0, x - r.right), dy = Math.max(r.top - y, 0, y - r.bottom), d = dx * dx + dy * dy;'
        . 'if (d < least) { least = d; best = n; }'
        . '});'
        . 'return best;'
        . '}'
        . 'function draw() {'
        . 'tick = 0;'
        . 'if (!document.body) return;'
        . 'if (!layer) { layer = document.createElement("div"); layer.className = "pg-proto-pins"; document.body.appendChild(layer); }'
        . 'layer.textContent = "";'
        . 'marks.forEach(function (id) {'
        . 'var r = drawn(nodeEl(id));'
        . 'if (!r) return;'
        . 'var m = document.createElement("div");'
        . 'm.className = "pg-proto-mark";'
        . 'm.style.left = Math.round(r.left) + "px"; m.style.top = Math.round(r.top) + "px";'
        . 'm.style.width = Math.round(r.width) + "px"; m.style.height = Math.round(r.height) + "px";'
        . 'layer.appendChild(m);'
        . '});'
        . 'var missing = [], list = pins.slice();'
        . 'if (draft) list.push({ id: 0, n: "+", node: draft.node, x: draft.x, y: draft.y });'
        . 'list.forEach(function (p) {'
        . 'var r = drawn(nodeEl(p.node));'
        . 'if (!r) { if (p.id) missing.push(p.id); return; }'
        . 'if (!pgComment.on) return;'
        . 'var b = document.createElement("button");'
        . 'b.type = "button";'
        . 'b.className = "pg-proto-pin" + (p.done ? " pg-proto-pin-done" : "") + (p.id ? "" : " pg-proto-pin-draft") + ((p.id && p.id === active) ? " pg-proto-pin-on" : "");'
        . 'b.textContent = String(p.n);'
        . 'b.style.left = Math.round(r.left + r.width * p.x / 100) + "px";'
        . 'b.style.top = Math.round(r.top + r.height * p.y / 100) + "px";'
        . 'if (p.id) { b.setAttribute("data-pg-pin", String(p.id)); b.setAttribute("aria-label", String(cfg.pin).replace("{n}", String(p.n))); } else { b.tabIndex = -1; b.setAttribute("aria-hidden", "true"); }'
        . 'layer.appendChild(b);'
        . '});'
        . 'var key = missing.join(",");'
        . 'if (key !== lastMissing) { lastMissing = key; try { window.parent.postMessage({ pgPrototype: "missing", ids: missing }, "*"); } catch (err) {} }'
        . '}'
        . 'function soon() { if (!tick) tick = (window.requestAnimationFrame || setTimeout)(draw); }'
        . 'window.addEventListener("scroll", soon, true);'
        . 'window.addEventListener("resize", soon);'
        . 'window.addEventListener("load", soon);'
        // A page that moves on its own (a slider, an image loading late)
        // moves the nodes under the pins.
        . 'function watch() { clearInterval(timer); timer = ((pgComment.on && pins.length + (draft ? 1 : 0)) || marks.length) ? setInterval(soon, 700) : 0; }'
        . 'window.addEventListener("message", function (e) {'
        . 'if (e.source !== window.parent || !e.data || e.data.pgPrototype !== "comment") return;'
        . 'pgComment.on = !!e.data.on;'
        . 'root.classList.toggle("pg-proto-commenting", pgComment.on);'
        . 'pins = Array.isArray(e.data.pins) ? e.data.pins.filter(function (p) { return pinOk(p) && typeof p.id === "number" && p.id > 0; }).slice(0, 500) : [];'
        . 'draft = pinOk(e.data.draft) ? e.data.draft : null;'
        . 'active = (typeof e.data.active === "number") ? e.data.active : 0;'
        . 'marks = Array.isArray(e.data.marks) ? e.data.marks.filter(function (id) { return typeof id === "string" && NODE.test(id); }).slice(0, 500) : [];'
        . 'lastMissing = null;'
        . 'draw(); watch();'
        . '});'
        . 'pgComment.click = function (e) {'
        . 'e.preventDefault(); e.stopImmediatePropagation();'
        . 'var t = e.target, pin = (t && t.closest) ? t.closest("[data-pg-pin]") : null;'
        . 'if (pin) { var pr = pin.getBoundingClientRect(); window.parent.postMessage({ pgPrototype: "pin", id: parseInt(pin.getAttribute("data-pg-pin"), 10), vx: pr.left, vy: pr.bottom }, "*"); return; }'
        . 'var el = (t && t.closest) ? t.closest("[data-pg-node]") : null, r = drawn(el);'
        // Beside every node (the empty part under a short page): the nearest
        // one takes the comment, its pin on the edge the click is closest to.
        . 'if (!r) { el = nearest(e.clientX, e.clientY); r = drawn(el); }'
        . 'if (!r) return;'
        . 'var x = Math.min(100, Math.max(0, (e.clientX - r.left) / (r.width || 1) * 100)), y = Math.min(100, Math.max(0, (e.clientY - r.top) / (r.height || 1) * 100));'
        . 'window.parent.postMessage({ pgPrototype: "place", node: el.getAttribute("data-pg-node"), x: Math.round(x * 100) / 100, y: Math.round(y * 100) / 100, vx: e.clientX, vy: e.clientY }, "*");'
        . '};';
}

/**
 * The viewer's page: the bar and the frame the draft is drawn in.
 *
 * The frame's sandbox gives the page its scripts, new tabs and a click that
 * moves the viewer to another page, and nothing else: no form is sent, and
 * without allow-same-origin the page has its own opaque origin, so neither
 * its scripts nor its requests carry the viewer's session cookie or reach
 * the site's storage.
 *
 * A share link with "Allow comments" adds `comments`: the comment mode's
 * settings (pg_proto_viewer_comments()), printed as JSON for
 * assets/js/pg_proto_comments.js with the Comment button and its bar.
 *
 * @param array $view design, pages (pg_proto_page_set()), current, fallback,
 *                    fallback_text (optional), frame_url, viewer, close_url
 *                    ('' for none), software, lang, error, empty_title and
 *                    empty_text (optional: what an empty set says),
 *                    wide_pages (optional: the page chooser is not held
 *                    to 16rem, for a release bundle's longer names),
 *                    comments (optional), review_states (optional: page
 *                    id => pg_proto_review_page_states() state, marked in
 *                    the page list)
 * @return string
 */
function pg_proto_shell_html($view)
{
    $pages = isset($view['pages']) ? (array) $view['pages'] : array();
    $current = isset($view['current']) ? (int) $view['current'] : 0;
    $viewer = isset($view['viewer']) ? (string) $view['viewer'] : '';
    $software = isset($view['software']) ? (string) $view['software'] : '';
    $design = isset($view['design']) ? (string) $view['design'] : '';
    $frame_url = isset($view['frame_url']) ? (string) $view['frame_url'] : '';
    $error = isset($view['error']) ? (string) $view['error'] : '';
    // A share link's viewer has no editor to go back to: no close button.
    $close_url = isset($view['close_url']) ? (string) $view['close_url'] : '';
    $version = function ($path) {
        return (string) @filemtime(PG_FUNCTIONS_DIR . $path);
    };
    // The bar's buttons share one look, the page's own outlined button
    // (.pg-proto-btn below); the comment script copies the class.
    $tool = 'pg-proto-btn';
    // The comment mode only with a frame to comment on.
    $comments = (isset($view['comments']) && is_array($view['comments']) && ($frame_url !== '') && ($error === '') && $pages) ? $view['comments'] : null;

    // A flow played (pg_proto_flow_pick(), with a step to show): the bar
    // walks its steps. flow_at is the page's step, -1 off the path; then
    // flow_back is the step it was left from (?step=), held to the flow.
    $flows = (isset($view['flows']) && is_array($view['flows'])) ? $view['flows'] : array();
    $flow = (isset($view['flow']) && is_array($view['flow']) && !empty($view['flow']['steps'])) ? $view['flow'] : null;
    $flow_at = -1;
    $flow_back = 0;
    $flow_name = function ($one) {
        return ((string) $one['name'] !== '') ? (string) $one['name'] : lang('Untitled flow');
    };

    if ($flow !== null) {
        foreach ($flow['steps'] as $position => $one) {
            if ((int) $one['id'] === $current) {
                $flow_at = $position;
            }
        }

        $asked = isset($view['flow_step']) ? (int) $view['flow_step'] : 0;
        $flow_back = ($flow_at >= 0) ? $flow_at : max(0, min(count($flow['steps']), $asked) - 1);
    }

    // A page of the flow is named by the flow alone; a click in the frame
    // also carries the step it leaves from, for "Back to page N".
    $flow_viewer = ($flow !== null) ? pg_proto_flow_base($viewer, $flow['id'], 0) : $viewer;
    $frame_viewer = ($flow !== null) ? pg_proto_flow_base($viewer, $flow['id'], $flow_back + 1) : $viewer;

    $index = -1;
    $options = '';
    $review_states = (isset($view['review_states']) && is_array($view['review_states'])) ? $view['review_states'] : array();
    $review_words = array(
        'approved' => lang('Approved'),
        'changes_requested' => lang('Changes requested'),
        'not_reviewed' => lang('Not reviewed'),
        'changed' => lang('Changed since'),
    );

    foreach ($pages as $position => $page) {
        if ($page['id'] === $current) {
            $index = $position;
        }

        $label = ($page['title'] !== '') ? $page['title'] : $page['name'];

        if (!empty($page['scheduled'])) {
            $label .= ' (' . lang('scheduled to go live') . ')';
        }

        // A bundle's replacement keeps its own title and names the live
        // page it stands for.
        if (!empty($page['replaces'])) {
            $label .= ' (' . lang(array('string' => 'replaces {var:1}', 'vars' => array(((string) $page['replaces_name'] !== '') ? (string) $page['replaces_name'] : '#' . (int) $page['replaces']))) . ')';
        }

        // A link asking approval marks each page with its review state.
        $review = isset($review_states[$page['id']]) ? (string) $review_states[$page['id']] : '';

        if (isset($review_words[$review])) {
            $label .= ' · ' . $review_words[$review];
        }

        $options .= '<option value="' . h(pg_proto_viewer_url($viewer, $page['id'])) . '"' . ((($page['id'] === $current) && ($flow === null)) ? ' selected' : '') . '>' . h($label) . '</option>';
    }

    // The group "Flows" above the pages: a flow opens on its first step; a
    // flow with no draft left is listed, not offered.
    if ($flows) {
        $flow_options = '';

        foreach ($flows as $one) {
            if (empty($one['steps'])) {
                $flow_options .= '<option disabled>' . h($flow_name($one) . ' · ' . lang('This flow has no page to show.')) . '</option>';
                continue;
            }

            $flow_options .= '<option value="' . h(pg_proto_viewer_url(pg_proto_flow_base($viewer, $one['id'], 0), $one['steps'][0]['id'])) . '"'
                . ((($flow !== null) && ($flow['id'] === $one['id'])) ? ' selected' : '') . '>' . h($flow_name($one)) . '</option>';
        }

        $options = '<optgroup label="' . h(lang('Flows')) . '">' . $flow_options . '</optgroup><optgroup label="' . h(lang('Pages')) . '">' . $options . '</optgroup>';
    }

    $step = function ($page_id, $icon, $label, $base) {
        if ($page_id <= 0) {
            return '<span class="pg-proto-btn pg-proto-icon disabled" aria-disabled="true" title="' . h($label) . '"><span class="bi ' . $icon . '" aria-hidden="true"></span><span class="visually-hidden">' . h($label) . '</span></span>';
        }

        return '<a class="pg-proto-btn pg-proto-icon" href="' . h(pg_proto_viewer_url($base, $page_id)) . '" title="' . h($label) . '"><span class="bi ' . $icon . '" aria-hidden="true"></span><span class="visually-hidden">' . h($label) . '</span></a>';
    };

    // Previous and next walk the flow while one is played (off the path,
    // from the step it was left at), else the pages.
    if ($flow !== null) {
        $from = ($flow_at >= 0) ? $flow_at : $flow_back;
        $previous = isset($flow['steps'][$from - 1]) ? (int) $flow['steps'][$from - 1]['id'] : 0;
        $next = isset($flow['steps'][$from + 1]) ? (int) $flow['steps'][$from + 1]['id'] : 0;
        $step_base = $flow_viewer;
    } else {
        $previous = (($index > 0) && isset($pages[$index - 1])) ? (int) $pages[$index - 1]['id'] : 0;
        $next = (($index >= 0) && isset($pages[$index + 1])) ? (int) $pages[$index + 1]['id'] : 0;
        $step_base = $viewer;
    }

    if ($flow === null) {
        $where = '<span class="pg-proto-count fg-secondary small">' . (($index >= 0) ? ($index + 1) : 0) . ' / ' . count($pages) . '</span>';
    } elseif ($flow_at >= 0) {
        $where = '<span class="pg-proto-count fg-secondary small">' . h(lang(array('string' => 'Page {var:1} of {var:2}', 'vars' => array($flow_at + 1, count($flow['steps']))))) . '</span>';
    } else {
        // A page outside the flow, reached by a link in the frame.
        $where = '<span class="badge theme-warning pg-proto-off">' . h(lang('Off the path')) . '</span>'
            . '<a class="pg-proto-btn" id="pg-proto-back" href="' . h(pg_proto_viewer_url($flow_viewer, $flow['steps'][$flow_back]['id'])) . '" title="' . h(lang(array('string' => 'Back to page {var:1}', 'vars' => array($flow_back + 1)))) . '"><span class="bi bi-arrow-return-left" aria-hidden="true"></span><span class="pg-proto-label">' . h(lang(array('string' => 'Back to page {var:1}', 'vars' => array($flow_back + 1)))) . '</span></a>';
    }

    // A played flow's words are one group, so a phone gives them a row of
    // their own under previous, the chooser and next.
    if ($flow !== null) {
        $where = '<span class="pg-proto-where">' . $where
            . '<a class="pg-proto-btn" id="pg-proto-leave" href="' . h(pg_proto_viewer_url($viewer, $current)) . '">' . h(lang('Leave the flow')) . '</a></span>';
    }

    $nav = '';

    if ($pages) {
        $nav = '<div class="pg-proto-nav' . (!empty($view['wide_pages']) ? ' pg-proto-nav-wide' : '') . (($flow !== null) ? ' pg-proto-nav-flow' : '') . '">'
            . $step($previous, 'bi-chevron-left', lang('Previous page'), $step_base)
            . '<select class="form-control form-control-sm" id="pg-proto-pages" aria-label="' . h(lang('Pages')) . '">' . $options . '</select>'
            . $step($next, 'bi-chevron-right', lang('Next page'), $step_base)
            . $where
            . '</div>';
    }

    // The note of the flow's step, plain text with its line breaks.
    $note = '';

    if (($flow !== null) && ($flow_at >= 0) && ((string) $flow['steps'][$flow_at]['note'] !== '')) {
        $note = '<div class="pg-proto-note small" id="pg-proto-note" role="note"><span class="pg-proto-note-head">' . h(lang('Note')) . '</span>'
            . '<span class="pg-proto-note-text">' . h((string) $flow['steps'][$flow_at]['note']) . '</span></div>';
    }

    $notice = '';

    if (!empty($view['fallback'])) {
        $notice = '<div class="pg-proto-notice alert theme-warning rounded-0 border-0 border-bottom small py-1 px-5 mb-0" role="status">'
            . h(isset($view['fallback_text']) ? (string) $view['fallback_text'] : lang('The page you opened is not a saved draft of this design, so the prototype starts at its first draft.')) . '</div>';
    }

    if ($error !== '') {
        $main = '<div class="pg-proto-empty"><p class="mb-0">' . h($error) . '</p></div>';
    } elseif (($frame_url === '') || !$pages) {
        $main = '<div class="pg-proto-empty"><p class="fw-semibold mb-1">' . h(isset($view['empty_title']) ? (string) $view['empty_title'] : lang('This design has no draft pages.')) . '</p>'
            . '<p class="fg-secondary small mb-0">' . h(isset($view['empty_text']) ? (string) $view['empty_text'] : lang('Save a page as a draft in the Page Design Studio to play it here as a prototype.')) . '</p></div>';
    } else {
        $main = '<iframe id="pg-proto-frame" class="pg-proto-frame" src="' . h($frame_url) . '"'
            . ' title="' . h(lang('Prototype')) . '"'
            . ' sandbox="allow-scripts allow-popups allow-popups-to-escape-sandbox allow-top-navigation-by-user-activation"'
            . ' referrerpolicy="no-referrer"></iframe>';
    }

    // The device switch only with a page to size: Desktop fills the window,
    // Tablet and Phone draw the frame at their width (the script and the
    // body's data-size).
    $sizes = '';

    if (($error === '') && ($frame_url !== '') && $pages) {
        foreach (array('desktop' => array('bi-display', lang('Desktop')), 'tablet' => array('bi-tablet', lang('Tablet')), 'phone' => array('bi-phone', lang('Phone'))) as $size => $part) {
            $sizes .= '<button type="button" class="' . $tool . '" data-size="' . $size . '" aria-pressed="' . (($size === 'desktop') ? 'true' : 'false') . '" title="' . h($part[1]) . '">'
                . '<span class="bi ' . $part[0] . '" aria-hidden="true"></span><span class="pg-proto-size-label">' . h($part[1]) . '</span></button>';
        }

        $sizes = '<div class="pg-proto-sizes" id="pg-proto-sizes" role="group" aria-label="' . h(lang('Device size')) . '">' . $sizes . '</div>';
    }

    $title = lang('Prototype') . (($design !== '') ? ' · ' . $design : '');

    return '<!DOCTYPE html>
<html' . pg_guest_page_html_attrs(isset($view['lang']) ? $view['lang'] : 'en') . '>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<title>' . h($title) . '</title>
' . pg_old_browser_notice() . '
<link rel="stylesheet" href="' . h($software) . '/assets/lib/bootstrap-6/css/bootstrap.min.css?v=' . $version('/assets/lib/bootstrap-6/css/bootstrap.min.css') . '">
<link rel="stylesheet" href="' . h($software) . '/assets/fonts/bootstrap-icons/bootstrap-icons.min.css?v=' . $version('/assets/fonts/bootstrap-icons/bootstrap-icons.min.css') . '">
<style>
/* Token layer of this page, which does not load backend.src.css: the
   --pg-* names its rules read, mapped to the Bootstrap variables. */
:root, [data-bs-theme] {
  --pg-bg-1: var(--bs-bg-1);
  --pg-bg-body: var(--bs-bg-body);
  --pg-border-color: var(--bs-border-color);
  --pg-fg-body: var(--bs-fg-body);
  --pg-fg-2: var(--bs-fg-2);
  --pg-accent: var(--bs-primary-base);
  --pg-accent-fg: var(--bs-primary-fg);
  --pg-accent-ring: var(--bs-primary-focus-ring);
}
/* The page never scrolls: no gutter kept for a scroll bar. */
html, body { height: 100%; }
:root { scrollbar-gutter: auto; }
body.pg-proto { display: flex; flex-direction: column; margin: 0; overflow: hidden; background: var(--pg-bg-1); }
.pg-proto-bar { display: flex; align-items: center; gap: .5rem 1rem; flex-wrap: wrap; padding: .375rem 1rem; background: var(--pg-bg-body); border-bottom: 1px solid var(--pg-border-color); }
.pg-proto-title { display: flex; align-items: center; gap: .5rem; min-width: 0; flex: 1 1 12rem; }
.pg-proto-name { font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pg-proto-nav { display: flex; align-items: center; gap: .375rem; flex: 0 1 auto; min-width: 0; }
.pg-proto-nav select.form-control { width: auto; max-width: 16rem; min-width: 8rem; }
/* A wide chooser is as wide as its longest name needs, up to the bar\'s
   width; the bar wraps it to its own row before a name is cut. */
@media (min-width: 576px) {
  .pg-proto-nav-wide { max-width: 100%; }
  .pg-proto-nav-wide select.form-control { max-width: none; }
}
/* Right to left, previous and next point the other way, and the chooser\'s
   arrow leaves the side its text starts on. */
[dir="rtl"] .pg-proto-nav .bi-chevron-left, [dir="rtl"] .pg-proto-nav .bi-chevron-right { transform: scaleX(-1); }
[dir="rtl"] .pg-proto-nav select.form-control { padding-inline: .5rem 2rem; background-position: left .5rem center; }
.pg-proto-count { white-space: nowrap; }
/* A flow played: the count says "Page 2 of 5", or "Off the path" with the
   way back; "Leave the flow" closes the row. The row wraps before it cuts. */
.pg-proto-nav-flow { flex-wrap: wrap; }
.pg-proto-where { display: flex; flex: none; align-items: center; gap: .375rem; min-width: 0; }
.pg-proto-off { flex: none; }
/* The step\'s note, a strip under the bar on the accent\'s tint. */
.pg-proto-note { display: flex; align-items: baseline; gap: .75rem; padding: .5rem 1rem; background: color-mix(in srgb, var(--pg-accent) 9%, var(--pg-bg-body)); border-bottom: 1px solid var(--pg-border-color); color: var(--pg-fg-body); }
.pg-proto-note-head { flex: none; font-weight: 600; color: var(--pg-accent-fg); }
.pg-proto-note-text { min-width: 0; white-space: pre-line; overflow-wrap: anywhere; }
.pg-proto-tools { display: flex; align-items: center; gap: .375rem; margin-inline-start: auto; }
.pg-proto-frame { flex: 1 1 auto; width: 100%; border: 0; background: #fff; }
/* The look\'s outlined button, drawn from the tokens above. The review
   box\'s choices copy the class and toggle Bootstrap\'s btn-solid and
   btn-outline on it: the rules here outweigh both. */
.pg-proto-btn, .pg-proto-btn.btn-outline, .pg-proto-btn.btn-solid { display: inline-flex; flex: none; align-items: center; justify-content: center; gap: .375rem; height: 30px; padding: 0 10px; border: 1px solid var(--pg-border-color); border-radius: 8px; background: var(--pg-bg-body); color: var(--pg-fg-body); box-shadow: none; font: inherit; font-size: .875rem; font-weight: 500; line-height: 1; white-space: nowrap; text-decoration: none; cursor: pointer; }
.pg-proto-btn:hover, .pg-proto-btn.btn-outline:hover { background: var(--pg-bg-1); border-color: var(--pg-border-color); color: var(--pg-fg-body); }
.pg-proto-btn.active, .pg-proto-btn[aria-pressed="true"], .pg-proto-btn[aria-checked="true"], .pg-proto-btn.btn-solid, .pg-proto-btn.btn-solid:hover { position: relative; z-index: 1; background: color-mix(in srgb, var(--pg-accent) 14%, var(--pg-bg-body)); border-color: color-mix(in srgb, var(--pg-accent) 55%, var(--pg-border-color)); color: var(--pg-accent-fg); }
.pg-proto-btn:focus-visible { position: relative; z-index: 2; outline: 0; box-shadow: 0 0 0 3px var(--pg-accent-ring); }
.pg-proto-btn:disabled, .pg-proto-btn.disabled { opacity: .5; pointer-events: none; }
.pg-proto-btn .badge { font-size: .75rem; }
.pg-proto-icon { width: 30px; padding: 0; }
.pg-proto-sizes { display: inline-flex; }
.pg-proto-sizes > .pg-proto-btn { border-radius: 0; }
.pg-proto-sizes > .pg-proto-btn + .pg-proto-btn { margin-inline-start: -1px; }
.pg-proto-sizes > .pg-proto-btn:first-child { border-start-start-radius: 8px; border-end-start-radius: 8px; }
.pg-proto-sizes > .pg-proto-btn:last-child { border-start-end-radius: 8px; border-end-end-radius: 8px; }
/* Under 1,100 px the switch is its icons, named by their tips. */
@media (max-width: 1099.98px) {
  .pg-proto-sizes > .pg-proto-btn { width: 32px; padding: 0; }
  .pg-proto-size-label { position: absolute; width: 1px; height: 1px; margin: -1px; padding: 0; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0; }
}
/* Under 768 px a window is a phone\'s already: no switch, the page fills it. */
@media (max-width: 767.98px) {
  .pg-proto-sizes { display: none; }
}
@media (min-width: 768px) {
  body[data-size="tablet"] .pg-proto-frame, body[data-size="phone"] .pg-proto-frame { align-self: center; max-width: calc(100% - 2rem); margin: 1rem 0; border: 1px solid var(--pg-border-color); }
  body[data-size="tablet"] .pg-proto-frame { width: 768px; }
  body[data-size="phone"] .pg-proto-frame { width: 390px; }
}
.pg-proto-empty { flex: 1 1 auto; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 2rem 1rem; text-align: center; }
/* The page follows the system\'s scheme with no data-bs-theme, and
   Bootstrap gives the chooser its light arrow only under that attribute. */
@media (prefers-color-scheme: dark) {
  select.form-control { background-image: var(--bs-control-select-bg-dark); }
}
' . (($comments !== null) ? pg_proto_shell_comment_css() : '') . '
@media (max-width: 575.98px) {
  .pg-proto-bar { padding: .375rem .75rem; }
  .pg-proto-tools .pg-proto-label { display: none; }
  .pg-proto-nav { flex: 1 1 100%; }
  .pg-proto-nav select.form-control { flex: 1 1 auto; max-width: none; }
  /* A played flow: previous, the chooser and next stay on one row (a long
     flow name would push next down), the flow\'s words go under them. */
  .pg-proto-nav-flow select.form-control { flex-basis: 0; min-width: 0; }
  .pg-proto-nav-flow > .pg-proto-where { flex: 1 1 100%; }
}
</style>
</head>
<body class="pg-proto">
<nav class="pg-proto-bar" aria-label="' . h(lang('Prototype')) . '">
<div class="pg-proto-title"><span class="badge theme-primary">' . h(lang('Prototype')) . '</span><span class="pg-proto-name" title="' . h($design) . '">' . h($design) . '</span></div>
' . $nav . '
<div class="pg-proto-tools">
' . (($comments !== null) && !empty($comments['review']) ? '<span class="pg-proto-review-state small" id="pg-proto-review-state" role="status"></span><button type="button" class="' . $tool . '" id="pg-proto-review" title="' . h(lang('Review this page')) . '"><span class="bi bi-patch-check" aria-hidden="true"></span> <span class="pg-proto-label">' . h(lang('Review this page')) . '</span></button>' : '') . '
' . (($comments !== null) ? '<button type="button" class="' . $tool . '" id="pg-proto-comment" aria-pressed="false" title="' . h(lang('Click a spot on the page to leave a comment')) . '"><span class="bi bi-chat-left-text" aria-hidden="true"></span> <span class="pg-proto-label">' . h(lang('Comment')) . '</span> <span class="badge theme-primary d-none" data-pc-count></span></button>' : '') . '
<button type="button" class="' . $tool . '" id="pg-proto-hotspots" aria-pressed="false" title="' . h(lang('Outline the links you can click')) . '"' . (($frame_url === '' || $error !== '') ? ' disabled' : '') . '><span class="bi bi-hand-index" aria-hidden="true"></span> <span class="pg-proto-label">' . h(lang('Hotspots')) . '</span></button>
' . $sizes . '
' . (($close_url !== '') ? '<a class="pg-proto-btn pg-proto-icon" id="pg-proto-close" href="' . h($close_url) . '" title="' . h(lang('Close')) . '"><span class="bi bi-x-lg" aria-hidden="true"></span><span class="visually-hidden">' . h(lang('Close')) . '</span></a>' : '') . '
</div>
</nav>
' . (($comments !== null) ? '<div class="pg-proto-cbar d-none" id="pg-proto-cbar" role="region" aria-label="' . h(lang('Comments')) . '"></div>' : '') . '
' . $note . '
' . $notice . '
' . $main . '
' . (($comments !== null) ? '<script type="application/json" id="pg-proto-comment-data">' . json_encode($comments, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script><script>' . pg_site_dates_js() . '</script>' . pg_js_bundle_tags('assets/js/pg_proto_comments.min.js') : '') . '
<script>
(function () {
    var frame = document.getElementById("pg-proto-frame");
    var button = document.getElementById("pg-proto-hotspots");
    var pages = document.getElementById("pg-proto-pages");
    var close = document.getElementById("pg-proto-close");
    var sizes = document.getElementById("pg-proto-sizes");
    var SIZE_KEY = "pg_proto_size";
    var size = "desktop";
    try {
        var kept = window.localStorage.getItem(SIZE_KEY);
        if (kept === "tablet" || kept === "phone") size = kept;
    } catch (e) {}
    function paintSize() {
        if (!sizes) return;
        document.body.setAttribute("data-size", size);
        Array.prototype.forEach.call(sizes.querySelectorAll("[data-size]"), function (b) {
            b.setAttribute("aria-pressed", b.getAttribute("data-size") === size ? "true" : "false");
        });
    }
    if (sizes) sizes.addEventListener("click", function (e) {
        var b = e.target.closest ? e.target.closest("[data-size]") : null;
        if (!b) return;
        size = b.getAttribute("data-size");
        try { window.localStorage.setItem(SIZE_KEY, size); } catch (err) {}
        paintSize();
    });
    paintSize();
    var viewer = ' . json_encode($frame_viewer, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) . ';
    var KEY = "pg-proto-hotspots";
    var on = false;
    try { on = window.sessionStorage.getItem(KEY) === "1"; } catch (e) {}
    function send() {
        // The frame has an opaque origin, so no narrower target fits; the
        // message carries nothing but the switch.
        if (frame && frame.contentWindow) frame.contentWindow.postMessage({ pgPrototype: "hotspots", on: on }, "*");
    }
    function paint() {
        if (!button) return;
        // A disabled button (no page to outline) never reads as pressed.
        var shown = on && !button.disabled;
        button.setAttribute("aria-pressed", shown ? "true" : "false");
        button.classList.toggle("active", shown);
    }
    if (button) button.addEventListener("click", function () {
        on = !on;
        try { window.sessionStorage.setItem(KEY, on ? "1" : "0"); } catch (e) {}
        paint();
        send();
    });
    // A click on a link to another view, handed over by the frame
    // (pg_proto_frame_inject()): a page number and the item of the view,
    // never an address. The way on is built on the address of this viewer,
    // which for a share link holds its token.
    function go(d) {
        var page = String(d.page || "");
        if (!/^[0-9]+$/.test(page)) return;
        var url = viewer + (viewer.indexOf("?") === -1 ? "?" : "&") + "page=" + page;
        ["sub", "r", "anchor"].forEach(function (k) {
            if (typeof d[k] === "string" && d[k] !== "") url += "&" + k + "=" + encodeURIComponent(d[k]);
        });
        window.location.href = url;
    }
    window.addEventListener("message", function (e) {
        if (!frame || e.source !== frame.contentWindow || !e.data) return;
        if (e.data.pgPrototype === "ready") send();
        else if (e.data.pgPrototype === "go") go(e.data);
    });
    if (frame) frame.addEventListener("load", send);
    if (pages) pages.addEventListener("change", function () { if (pages.value) window.location.href = pages.value; });
    if (close) close.addEventListener("click", function (e) {
        // A window the editor opened closes; one opened any other way goes
        // back to the editor.
        e.preventDefault();
        var back = close.getAttribute("href");
        try { window.close(); } catch (err) {}
        setTimeout(function () { if (!window.closed && back) window.location.href = back; }, 150);
    });
    paint();
})();
</script>
</body>
</html>';
}

/**
 * The comment mode's styles in the viewer: the bar under the toolbar (the
 * hint and "Not on the page any more"), the box beside the spot, a sheet at
 * the bottom on a phone.
 *
 * @return string
 */
function pg_proto_shell_comment_css()
{
    return '.pg-proto-cbar { display: flex; align-items: center; flex-wrap: wrap; gap: .375rem 1rem; padding: .375rem 1rem; background: var(--pg-bg-body); border-bottom: 1px solid var(--pg-border-color); font-size: .875rem; }
.pg-proto-cbar.d-none { display: none; }
.pg-proto-cbar-hint { color: var(--pg-fg-2); }
.pg-proto-gone { display: flex; align-items: center; gap: .375rem .5rem; flex: 1 1 20rem; min-width: 0; }
.pg-proto-gone-title { flex: 0 0 auto; white-space: nowrap; }
.pg-proto-gone-row { display: flex; gap: .375rem; flex: 1 1 auto; min-width: 0; overflow-x: auto; scrollbar-width: thin; padding-bottom: 2px; }
.pg-proto-gone-item { flex: 0 0 auto; }
.pg-proto-gone-text { display: inline-block; max-width: 14rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; vertical-align: bottom; }
.pg-proto-box { position: fixed; z-index: 1050; width: 20rem; max-width: calc(100vw - 16px); max-height: calc(100vh - 16px); display: flex; flex-direction: column; background: var(--pg-bg-body); border: 1px solid var(--pg-border-color); border-radius: .5rem; box-shadow: 0 .5rem 1.5rem color-mix(in srgb, var(--pg-fg-body) 20%, transparent); font-size: .875rem; }
.pg-proto-box-head { display: flex; align-items: center; justify-content: space-between; gap: .5rem; padding: .5rem .75rem; border-bottom: 1px solid var(--pg-border-color); }
.pg-proto-box-body { flex: 1 1 auto; display: flex; flex-direction: column; min-height: 0; padding: .75rem; overflow-y: auto; }
.pg-proto-box-note { margin-bottom: .5rem; }
.pg-proto-items { flex: 1 1 auto; min-height: 4rem; overflow-y: auto; list-style: none; margin: 0 0 .75rem; padding: 0; }
.pg-proto-box-foot { flex: 0 0 auto; }
.pg-proto-resolved { padding: .5rem .75rem; border-radius: .375rem; background: var(--pg-bg-1); color: var(--pg-fg-2); }
.pg-proto-item + .pg-proto-item { margin-top: .5rem; padding-top: .5rem; border-top: 1px solid var(--pg-border-color); }
.pg-proto-item-head { display: flex; align-items: baseline; gap: .25rem .5rem; min-width: 0; }
.pg-proto-item-name { flex: 0 1 auto; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.pg-proto-item-head .badge, .pg-proto-item-time { flex: 0 0 auto; }
.pg-proto-item-time { font-size: .75rem; white-space: nowrap; }
.pg-proto-item-text { white-space: pre-wrap; overflow-wrap: anywhere; }
.pg-proto-review-state { min-width: 0; max-width: 18rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--pg-fg-2); }
.pg-proto-review-state:empty { display: none; }
.pg-proto-cbar-changes::before { content: ""; display: inline-block; width: .75rem; height: .75rem; margin-inline-end: .375rem; vertical-align: -.1em; border: 2px solid #fd7e14; border-radius: 2px; }
.pg-proto-choices { display: flex; flex-wrap: wrap; gap: .375rem; margin-bottom: .5rem; }
@media (max-width: 575.98px) {
  .pg-proto-cbar { padding: .375rem .75rem; }
  .pg-proto-gone { flex-basis: 100%; }
  .pg-proto-review-state { max-width: 9rem; }
  .pg-proto-box { left: 0 !important; right: 0; top: auto !important; bottom: 0; width: auto; max-width: none; max-height: 70vh; border-radius: .75rem .75rem 0 0; }
  /* Under 16px iOS zooms the page in when a field is tapped. */
  .pg-proto-box .form-control { font-size: 16px; }
}';
}

/**
 * The comment mode's settings for a share link's viewer: where to send, the
 * link, the page drawn and the form token, the page's comments of this link
 * (pg_proto_comments_of_link_page(), never the link's whole list), the
 * limits and the words. Null when the link takes no comments.
 *
 * @param array  $link    prototype_links row
 * @param int    $page_id the page drawn
 * @param string $door    prototype_comment.php's address
 * @param string $token   the session's form token
 * @param string $lang    the page's language
 * @return array|null
 */
function pg_proto_viewer_comments($link, $page_id, $door, $token, $lang)
{
    if (!pg_proto_link_comments_allowed($link) || ((int) $page_id <= 0)) {
        return null;
    }

    $rows = array();

    foreach (pg_proto_comments_of_link_page((int) $link['id'], (int) $page_id) as $row) {
        $item = pg_proto_comment_public($row);
        // The viewer needs neither the link nor the page again.
        unset($item['link_id'], $item['page_id']);
        $rows[] = $item;
    }

    $limits = pg_proto_comment_limits();

    return array(
        'door' => (string) $door,
        'link' => (int) $link['id'],
        'page' => (int) $page_id,
        'token' => (string) $token,
        'lang' => (string) $lang,
        'nameMax' => (int) $limits['name'],
        'textMax' => (int) $limits['text'],
        'ping' => pg_proto_comment_ping_seconds(),
        'comments' => $rows,
        'strings' => array(
            'hint' => lang('Click a spot on the page to leave a comment.'),
            'gone' => lang('Not on the page any more'),
            'goneNote' => lang('The part of the page this comment was left on is not on the page any more.'),
            'newComment' => lang('New comment'),
            'thread' => lang('Comment {n}'),
            'name' => lang('Your name'),
            'comment' => lang('Comment'),
            'answer' => lang('Answer'),
            'send' => lang('Send'),
            'answerSend' => lang('Send answer'),
            'team' => lang('Team'),
            'resolved' => lang('This comment was resolved.'),
            'nameNeeded' => lang('Write your name.'),
            'textNeeded' => lang('Write a comment.'),
            'failed' => lang('Sorry, we could not accept your request.'),
            'network' => lang('Network error.'),
            'close' => lang('Close'),
            'held' => lang('Send or close this comment first.'),
        ),
    );
}

/**
 * The prototype of a design: its draft pages (pg_proto_page_set()) read from
 * the database, with the editor's tab order.
 *
 * @param int $style_id
 * @return array[]
 */
function pg_proto_design_pages($style_id)
{
    $style_id = (int) $style_id;
    $draft_folder = pg_page_draft_folder_id(false);

    if (($style_id <= 0) || ($draft_folder <= 0)) {
        return array();
    }

    $schedule = function_exists('pg_page_schedule_ready') && pg_page_schedule_ready();

    $rows = db_items(
        "SELECT page_id, page_name, page_title, page_folder" . ($schedule ? ", publish_at" : "") . "
        FROM page
        WHERE page_style = '" . $style_id . "'
            AND " . pg_page_visual_design_sql() . "
            AND page_folder = '" . (int) $draft_folder . "'" . pg_designer_not_binned_sql('page_folder') . "
        ORDER BY page_id");

    $layout = pg_style_tab_layout_ready() ? (string) db_value("SELECT style_tab_layout FROM style WHERE style_id = '" . $style_id . "'") : '';

    return pg_proto_page_set($rows, $draft_folder, pg_recycle_bin_folder_ids(), $layout);
}

/**
 * A design's flows as its prototype plays them (pg_proto_flow_list()), read
 * from its tab layout; none without the column or without pages.
 *
 * @param int     $style_id
 * @param array[] $pages    pg_proto_design_pages()
 * @return array[]
 */
function pg_proto_design_flows($style_id, $pages)
{
    $style_id = (int) $style_id;

    if (($style_id <= 0) || !$pages || !pg_style_tab_layout_ready()) {
        return array();
    }

    return pg_proto_flow_list((string) db_value("SELECT style_tab_layout FROM style WHERE style_id = '" . $style_id . "'"), $pages);
}

/**
 * A release bundle's preview (pg_proto_page_set() with the bundle): the
 * drafts still waiting in a bundle that holds them (open, scheduled, partly
 * published). A published, taken back or deleted bundle has none.
 *
 * @param int $bundle_id
 * @return array[]
 */
function pg_proto_bundle_pages($bundle_id)
{
    $bundle_id = (int) $bundle_id;
    $draft_folder = pg_page_draft_folder_id(false);

    if (($bundle_id <= 0) || ($draft_folder <= 0) || !function_exists('pg_page_bundle_get')) {
        return array();
    }

    $bundle = pg_page_bundle_get($bundle_id);

    if (($bundle === null) || !pg_page_bundle_holds($bundle['status'])) {
        return array();
    }

    $items = pg_page_bundle_items($bundle_id);
    $ids = array();

    foreach ($items as $item) {
        if ((string) $item['status'] === 'waiting') {
            $ids[(int) $item['draft_page_id']] = (int) $item['draft_page_id'];
        }
    }

    if (!$ids) {
        return array();
    }

    $schedule = function_exists('pg_page_schedule_ready') && pg_page_schedule_ready();

    $rows = db_items(
        "SELECT page_id, page_name, page_title, page_folder, page_style" . ($schedule ? ", publish_at" : "") . "
        FROM page
        WHERE page_id IN ('" . implode("', '", $ids) . "')
            AND " . pg_page_visual_design_sql() . "
            AND page_folder = '" . (int) $draft_folder . "'" . pg_designer_not_binned_sql('page_folder') . "
        ORDER BY page_id");

    return pg_proto_page_set($rows, $draft_folder, pg_recycle_bin_folder_ids(), '', $items);
}

/**
 * A frame address that does not carry this site's signature was not made by
 * the viewer: the refusal is written to the firewall log (the event and the
 * fail2ban line) and counted toward a ban like a wrong guest token, so a
 * source guessing addresses ends up banned by the normal path. Monitor mode
 * counts it without blocking.
 *
 * @return void
 */
function pg_proto_frame_offence()
{
    if (!function_exists('waf_client_ip') || !isset(db::$con) || !db::$con) {
        return;
    }

    $blocking = (!function_exists('waf_mode') || (waf_mode() === 'block'));

    if (function_exists('waf_log_event')) {
        waf_log_event($blocking ? 'block' : 'would-block', 'prototype-frame', 'protocol', 5, 'prototype.php', 'frame address not signed by this site');
    }

    if (function_exists('waf_text_log')) {
        waf_text_log('DENY', waf_client_ip(), array('status' => 403, 'rule' => 'prototype-frame'));
    }

    if (function_exists('waf_register_offence')) {
        waf_register_offence(waf_client_ip(), 5, $blocking);
    }
}

/**
 * The page of a short note: inside the frame, and on its own for a share
 * link that opens nothing, which is mostly read on a phone (a link sent on
 * in a messenger): it says its language and fits the screen, as the viewer
 * and the password page do.
 *
 * @param string $message
 * @param string $lang the page's language ('' for en)
 * @return string
 */
function pg_proto_note_html($message, $lang)
{
    return '<!DOCTYPE html><html' . pg_guest_page_html_attrs((string) $lang) . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><meta name="referrer" content="no-referrer"><title>' . h(lang('Prototype')) . '</title></head>'
        . '<body style="margin:0;box-sizing:border-box;display:flex;min-height:100vh;align-items:center;justify-content:center;font:15px/1.5 system-ui,-apple-system,\'Segoe UI\',sans-serif;color:#495057;background:#f8f9fa;text-align:center;padding:1rem">'
        . '<p>' . h($message) . '</p></body></html>';
}

/**
 * Whether a frame whose page could not be drawn names the reason. A
 * person's frame does: only a signed-in administrator, designer or manager
 * opens it. A share link's frame does not: anyone holding the link opens it
 * signed out, and a PHP error's message can name a server file and line
 * ("... called in /home/site/... on line 812"); the reason then goes to the
 * error log only. A page that came out empty has no reason to hide.
 *
 * @param bool   $link_mode whether the frame was made for a share link
 * @param string $error     the error's message, '' for an empty page
 * @return bool
 */
function pg_proto_frame_names_failure($link_mode, $error)
{
    return !$link_mode || ((string) $error === '');
}

/**
 * The answer when no page is drawn: a short note (pg_proto_note_html()),
 * with the status it carries.
 *
 * @param string $message
 * @param int    $status
 * @return void
 */
function pg_proto_frame_refuse($message, $status)
{
    http_response_code((int) $status);
    header('Content-Type: text/html; charset=utf-8');
    header_remove('Set-Cookie');

    echo pg_proto_note_html($message, lang(array('info' => '')));
    exit;
}
