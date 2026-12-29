<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A page of the site as text, as a visitor who is not signed in meets it:
 *
 * - the ask: the site signs which page is drawn and sends it to its own
 *   page_as_visitor.php (pg_visitor_page_ask()), which draws it in a request
 *   that nobody is signed in to (pg_visitor_page_draw());
 * - the text: headings, lists, tables, links, pictures and form fields as
 *   plain words in reading order, each widget named where it stands
 *   (pg_visitor_text()).
 *
 * Loaded by page_as_visitor.php and by the reader that asks.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The seconds a page may take to draw; past them the read ends. */
define('PG_VISITOR_PAGE_SECONDS', 20);

/** The seconds a signed ask opens for. */
define('PG_VISITOR_PAGE_OPENS', 60);

/** A page's text is cut here, whatever its parts. */
define('PG_VISITOR_PAGE_TEXT_MAX', 300000);

/** The header's and the footer's text, each cut to this many characters. */
define('PG_VISITOR_PAGE_FRAME_MAX', 500);

/* ---------------------------------------------------------------------------
   The ask
   ------------------------------------------------------------------------ */

/**
 * An ask as it is sent: its fields as JSON and the mark over them. Pure.
 *
 * @param array  $ask page_id, sub (what follows the page's name), get (query)
 * @param string $key pg_encryption_key_own()
 * @param int    $now
 * @return array ask, mark
 */
function pg_visitor_page_signed($ask, $key, $now)
{
    $text = (string) json_encode(array(
        'page_id' => (int) ($ask['page_id'] ?? 0),
        'sub'     => (string) ($ask['sub'] ?? ''),
        'get'     => (object) array_map('strval', (array) ($ask['get'] ?? array())),
        'at'      => (int) $now,
    ));

    return array('ask' => $text, 'mark' => hash_hmac('sha256', 'page-as-visitor:' . $text, (string) $key));
}

/**
 * The fields of an ask this site signed within the last minute, else null.
 * A site without a key of its own opens none. Pure.
 *
 * @param mixed  $text
 * @param mixed  $mark
 * @param string $key
 * @param int    $now
 * @return array|null page_id, sub, get
 */
function pg_visitor_page_opened($text, $mark, $key, $now)
{
    if (!is_string($text) || !is_string($mark) || ((string) $key === '')
        || !hash_equals(hash_hmac('sha256', 'page-as-visitor:' . $text, (string) $key), $mark)) {
        return null;
    }

    $ask = json_decode($text, true);

    if (!is_array($ask) || (abs((int) $now - (int) ($ask['at'] ?? 0)) > PG_VISITOR_PAGE_OPENS) || ((int) ($ask['page_id'] ?? 0) <= 0)) {
        return null;
    }

    return array('page_id' => (int) $ask['page_id'], 'sub' => (string) $ask['sub'], 'get' => array_map('strval', (array) $ask['get']));
}

/**
 * Asks this site for a page as a visitor meets it. The address is the site's
 * own setting, never the host name the running request came with.
 *
 * @param array $ask page_id, sub, get
 * @return array state: drawn (with what pg_visitor_page_draw() gives), moved,
 *               not_drawn, slow, unreachable
 */
function pg_visitor_page_ask($ask)
{
    $key = pg_encryption_key_own();

    if ($key === '') {
        return array('state' => 'unreachable');
    }

    $answer = pg_curl_run('POST', URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/page_as_visitor.php', array(
        'body'            => http_build_query(pg_visitor_page_signed($ask, $key, time()), '', '&'),
        'timeout'         => PG_VISITOR_PAGE_SECONDS + 2,
        'connect_timeout' => 5,
        'allow_http'      => true,
        'cap'             => 8 * 1024 * 1024,
    ));

    return pg_visitor_page_answer($answer, URL_SCHEME . HOSTNAME_SETTING);
}

/**
 * pg_curl_run()'s answer to an ask, read. A page that sends its visitor
 * elsewhere while it is drawn ends the request with that address. Pure.
 *
 * @param array  $answer
 * @param string $site the site's own origin
 * @return array
 */
function pg_visitor_page_answer($answer, $site)
{
    // 28: the transfer ran out of time.
    if ((int) $answer['errno'] === 28) {
        return array('state' => 'slow');
    }

    $read = json_decode((string) $answer['body'], true);

    if (is_array($read) && in_array($read['state'] ?? '', array('drawn', 'moved', 'not_drawn'), true)) {
        return $read;
    }

    if (((int) $answer['status'] >= 301) && ((int) $answer['status'] <= 303)) {
        $to = pg_visitor_address((string) ($answer['redirect'] ?? ''), $site);

        return ($to !== '') ? array('state' => 'moved', 'to' => $to) : array('state' => 'not_drawn');
    }

    // An answer cut short by a fatal error, the time limit among them.
    return array('state' => (((int) $answer['errno'] === 0) && ((int) $answer['status'] === 500)) ? 'not_drawn' : 'unreachable');
}

/* ---------------------------------------------------------------------------
   The drawing
   ------------------------------------------------------------------------ */

/**
 * The names the lists of a designed page give their own parts of its address:
 * the page number's and the filters that read their value there.
 *
 * @param array $widgets pg_sw_page_widgets()
 * @return string[]
 */
function pg_visitor_page_list_names($widgets)
{
    $names = array();

    foreach ($widgets as $widget) {
        $cfg = is_array($widget['cfg'] ?? null) ? $widget['cfg'] : array();
        $names[] = pg_sw_url_param_name($cfg['page_param'] ?? '');

        foreach (is_array($cfg['filters'] ?? null) ? $cfg['filters'] : array() as $filter) {
            $names[] = (is_array($filter) && (($filter['dynamic_value'] ?? '') === 'url parameter'))
                ? pg_sw_url_param_name($filter['dynamic_value_attribute'] ?? '') : '';
        }
    }

    return array_values(array_unique(array_filter($names, 'strlen')));
}

/**
 * The part of an address's query a page is read with: the record, and what
 * its lists and calendar read to search, filter, sort and turn a page. The
 * rest (a token, a signature, another person's order) never goes with a
 * read. Pure.
 *
 * @param array    $query name => text
 * @param string[] $own   pg_visitor_page_list_names()
 * @return array get; left: the names left out, '' for one that is no name (a
 *               campaign's mark is not counted)
 */
function pg_visitor_page_query($query, $own)
{
    $known = array('r', 'id', 'recurrence_number', 'page_number', 'query', 'cat', 'pmin', 'pmax', 'stock', 'sort', 'date', 'view', 'calendar_id', 'comments_page');
    $get = array();
    $left = array();

    foreach ($query as $name => $value) {
        $name = (string) $name;

        if (in_array($name, $known, true) || in_array($name, $own, true) || preg_match('/^(sw)?\d{1,10}_(query|page_number|browse_field_id|browse_filter)$/D', $name)) {
            $get[$name] = $value;
        } elseif (($name !== 'page') && (strpos($name, 'utm_') !== 0)) {
            $left[] = preg_match('/^[A-Za-z0-9_-]{1,40}$/D', $name) ? $name : '';
        }
    }

    return array('get' => $get, 'left' => $left);
}

/**
 * Whether a classic page of this type draws without its visitor's own steps
 * (an order, an account, a link from an e-mail). Pure but for the two lists.
 *
 * @param string $type page_type
 * @return bool
 */
function pg_visitor_page_type_draws($type)
{
    require_once(PG_FUNCTIONS_DIR . '/seo.php');
    require_once(PG_FUNCTIONS_DIR . '/seo_structure.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/background_render.php');

    // The change of an account's password or address is its owner's.
    $own = array('logout', 'change password', 'my account', 'my account profile', 'update address book', 'affiliate sign up form');

    return !in_array((string) $type, $own, true)
        && (in_array((string) $type, pg_seo_renderable_page_types(), true)
            || in_array((string) $type, pg_render_pass_scope('index', array('calendars' => true, 'ecommerce' => true))['types'], true));
}

/**
 * Draws the page of an opened ask and reads its text. Runs in the request of
 * page_as_visitor.php alone, which nobody is signed in to.
 *
 * @param array $ask page_id, sub, get
 * @return array state; drawn: title, description, header, footer, text,
 *               empty (names of widgets that drew nothing), sample (the
 *               record a page of one record was drawn with); moved: to
 */
function pg_visitor_page_draw($ask)
{
    require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');
    require_once(PG_FUNCTIONS_DIR . '/seo.php');
    require_once(PG_FUNCTIONS_DIR . '/seo_structure.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/background_render.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_moved_address.php');

    $page_id = (int) $ask['page_id'];
    $page = db_item("SELECT page_id, page_name, page_type FROM page WHERE page_id = '" . $page_id . "'");

    if (!$page) {
        return array('state' => 'not_drawn');
    }

    $name = (string) $page['page_name'];
    $sub = trim((string) $ask['sub'], '/');
    // What pg_visitor_page_query() let through, signed by this site.
    $get = $ask['get'];
    $sample = '';
    $properties = array();

    // The address as a visitor's request carries it: the widgets read it, and
    // their links to the page itself are built from it.
    $_GET = $get + array('page' => $name . (($sub !== '') ? '/' . $sub : ''));
    $_POST = array();
    $_REQUEST = $_GET;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = pg_proto_public_uri(PATH, $name, $sub, (string) ($get['r'] ?? ''));
    $_SERVER['QUERY_STRING'] = '';
    unset($_SERVER['HTTP_X_REWRITE_URL']);

    if (pg_sw_page_is_visual($page_id)) {
        $to = ($sub !== '') ? pg_sw_route_record_address($page_id, pg_sw_request_segment()) : '';
        $to = ($to !== '') ? $to : pg_visitor_page_record_moved($page_id, (string) ($_GET['r'] ?? ''));

        if ($to !== '') {
            return array('state' => 'moved', 'to' => $to);
        }
    } elseif (($sub === '') && !isset($get['r']) && !isset($get['id'])) {
        // A classic page of one record, asked for by its own name: an event
        // or a product on sale stands in; a submission never does.
        $context = in_array($page['page_type'], array('calendar event view', 'catalog detail'), true)
            ? pg_seo_render_context($page['page_type'], $page_id, $name) : null;

        if ($context) {
            $_GET['page'] = $context['page'];
            $properties = $context['properties'];
            $sample = ($context['page'] !== $name) ? $context['page'] : (string) reset($properties);
        }
    }

    pg_rendered_page($page_id);

    if (function_exists('pg_consent_enabled') && pg_consent_enabled()) {
        $_COOKIE['pg_consent'] = pg_proto_consent_refused(pg_consent_category_letters());
    }

    pg_sw_drawn_marks(true);

    $drawn = pg_background_render(function () use ($page_id, $properties) {
        return get_page_content($page_id, '', '', 'preview', false, $properties, false, 'desktop');
    });

    pg_sw_drawn_marks(false);

    if (($drawn['error'] !== '') || (trim($drawn['html']) === '')) {
        // A fault of the code names its file and line: that is the log's.
        $fault = preg_match('/ \([^()]*\.php:\d+\)$/', $drawn['error']);

        return array('state' => 'not_drawn', 'why' => $fault ? '' : pg_visitor_line(strip_tags($drawn['error']), 300));
    }

    $html = function_exists('pg_tr_finalize') ? pg_tr_finalize($drawn['html']) : $drawn['html'];

    return array('state' => 'drawn', 'sample' => $sample)
        + pg_visitor_text($html, pg_sw_marker_nonce(), URL_SCHEME . HOSTNAME_SETTING);
}

/**
 * The address a designed page sends the visitor of a record to, when another
 * live page shows that record now (pg_record_moved_redirect()); '' for none.
 *
 * @param int    $page_id
 * @param string $code the record's reference code
 * @return string
 */
function pg_visitor_page_record_moved($page_id, $code)
{
    $view = ($code !== '') ? pg_sw_page_widget($page_id, 'form_item_view') : null;
    $form_page_id = $view ? (int) pg_sw_form_widget_form_page_id($view['cfg']) : 0;
    $form_id = ($form_page_id > 0) ? (int) db_value("SELECT id FROM forms WHERE page_id = '" . $form_page_id . "' AND reference_code = '" . e($code) . "' LIMIT 1") : 0;
    $target = ($form_id > 0) ? pg_record_moved_target($page_id, $form_page_id, $form_id) : null;

    return $target ? (string) $target['address'] : '';
}

/* ---------------------------------------------------------------------------
   The text
   ------------------------------------------------------------------------ */

/**
 * One line of a text, cut. Pure.
 *
 * @param string $text
 * @param int    $most
 * @return string
 */
function pg_visitor_line($text, $most)
{
    $text = trim((string) preg_replace('/\s+/u', ' ', (string) $text));

    return (mb_strlen($text, 'UTF-8') > $most) ? rtrim(mb_substr($text, 0, $most, 'UTF-8')) . '…' : $text;
}

/**
 * A drawn page as text. Pure.
 *
 * The header (with the menus that stand before the content) and the footer,
 * which every page of a design repeats, come apart from the text and short.
 * A header that holds the page's first heading is content.
 *
 * @param string $html
 * @param string $nonce pg_sw_marker_nonce() of the drawing
 * @param string $site  the site's own origin, left out of its addresses
 * @return array title, description, header, footer, text, empty
 */
function pg_visitor_text($html, $nonce, $site = '')
{
    $out = array('title' => '', 'description' => '', 'header' => '', 'footer' => '', 'text' => '', 'empty' => array());

    if (!class_exists('DOMDocument') || (trim((string) $html) === '')) {
        return $out;
    }

    $previous = libxml_use_internal_errors(true);
    $document = new DOMDocument();
    $loaded = $document->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $body = $loaded ? $document->getElementsByTagName('body')->item(0) : null;

    if (!$body) {
        return $out;
    }

    $title = $document->getElementsByTagName('title')->item(0);
    $out['title'] = $title ? pg_visitor_line($title->textContent, 300) : '';

    foreach ($document->getElementsByTagName('meta') as $meta) {
        if (strtolower($meta->getAttribute('name')) === 'description') {
            $out['description'] = pg_visitor_line($meta->getAttribute('content'), 500);
        }
    }

    $walk = array('nonce' => (string) $nonce, 'site' => rtrim((string) $site, '/'), 'open' => array(), 'empty' => array(), 'header' => '', 'footer' => '', 'top' => '', 'deep' => 0, 'content' => false, 'list' => array());
    $text = '';
    $main = null;

    foreach ($body->childNodes as $child) {
        if (($child->nodeType === XML_ELEMENT_NODE) && (($child->nodeName === 'main') || (strtolower($child->getAttribute('role')) === 'main'))) {
            $main = $child;
            break;
        }
    }

    // What stands before the page's <main> is every page's: a bar with the
    // sign-in and the cart, the menu.
    foreach (iterator_to_array($body->childNodes) as $child) {
        $main = ($child === $main) ? null : $main;
        $top = $main && !(($child->nodeType === XML_ELEMENT_NODE) && $child->getElementsByTagName('h1')->length);

        if ($top) {
            pg_visitor_walk_node($child, $walk['top'], $walk);
        } else {
            pg_visitor_walk_node($child, $text, $walk);
        }
    }

    $walk['header'] .= "\n" . $walk['top'];

    $out['text'] = mb_substr(pg_visitor_tidy($text), 0, PG_VISITOR_PAGE_TEXT_MAX, 'UTF-8');
    $out['header'] = pg_visitor_frame($walk['header']);
    $out['footer'] = pg_visitor_frame($walk['footer']);
    $out['empty'] = array_values(array_unique($walk['empty']));

    return $out;
}

/**
 * The header or the footer in one short line: without the marks of its lists,
 * forms and widgets, but for a widget that drew nothing. Pure.
 *
 * @param string $text
 * @return string
 */
function pg_visitor_frame($text)
{
    $text = (string) preg_replace('/\[(?:Form|End of form|End of widget: [^\]\n]*|Widget: (?![^\]\n]* - it drew nothing\])[^\]\n]*)\]/', '', $text);
    $text = (string) preg_replace('/^[\x01 ]*(?:-|\d+\.|#{1,6}) /m', '', $text);

    return pg_visitor_line(str_replace("\n", ' · ', pg_visitor_tidy($text, true)), PG_VISITOR_PAGE_FRAME_MAX);
}

/**
 * The walked text with its spaces and empty lines settled; the indent of an
 * inner list is written as \x01 while the page is walked. Pure.
 *
 * @param string $text
 * @param bool   $dense no empty line at all
 * @return string
 */
function pg_visitor_tidy($text, $dense = false)
{
    $text = (string) preg_replace('/[ \t\r\x{00A0}\x{200B}\x{FEFF}]+/u', ' ', (string) $text);
    $text = (string) preg_replace('/ ?\n ?/', "\n", $text);
    // A list mark whose item drew nothing.
    $text = (string) preg_replace('/^\x01*(?:-|\d+\.) ?$/m', '', $text);
    $text = (string) preg_replace($dense ? '/\n{2,}/' : '/\n{3,}/', $dense ? "\n" : "\n\n", $text);

    return trim(str_replace("\x01", '  ', $text));
}

/**
 * Whether a visitor's browser shows nothing of an element at first, whatever
 * the page's scripts do. Pure.
 *
 * @param DOMElement $node
 * @return bool
 */
function pg_visitor_hidden($node)
{
    if ($node->hasAttribute('hidden') || preg_match('/(?:^|;)\s*(?:display\s*:\s*none|visibility\s*:\s*hidden)/i', $node->getAttribute('style'))) {
        return true;
    }

    $class = ' ' . $node->getAttribute('class') . ' ';

    // Hidden on a phone and shown from a width on is shown.
    return (strpos($class, ' d-none ') !== false) && !preg_match('/ (?:d-(?:sm|md|lg|xl|2xl|xxl)-|(?:sm|md|lg|xl|2xl|xxl):d-)(?!none)/', $class);
}

/**
 * An address as it is told: the site's own without its origin; '' for one
 * that leads nowhere. Pure.
 *
 * @param string $address
 * @param string $site
 * @return string
 */
function pg_visitor_address($address, $site)
{
    $address = trim((string) $address);

    if (($address === '') || ($address[0] === '#') || preg_match('/^(?:javascript|data|vbscript):/i', $address)) {
        return '';
    }

    if (($site !== '') && (strncasecmp($address, $site, strlen($site)) === 0) && (($address === $site) || in_array($address[strlen($site)], array('/', '?', '#'), true))) {
        $address = (string) substr($address, strlen($site));
        $address = ($address === '') ? '/' : $address;
    }

    // The way back a link carries is the drawing's, not the page's.
    $address = rtrim((string) preg_replace('/([?&])send_to=[^&#]*&?/', '$1', $address), '?&');

    return pg_visitor_line($address, 300);
}

/**
 * Writes a node and what is in it. Pure.
 *
 * @param DOMNode $node
 * @param string  $text by reference
 * @param array   $walk by reference: the walk's state (pg_visitor_text())
 */
function pg_visitor_walk($node, &$text, &$walk)
{
    foreach ($node->childNodes as $child) {
        pg_visitor_walk_node($child, $text, $walk);
    }
}

/**
 * One node: a text, a widget's mark or an element. Pure.
 *
 * @param DOMNode $node
 * @param string  $text by reference
 * @param array   $walk by reference
 */
function pg_visitor_walk_node($node, &$text, &$walk)
{
    if ($node->nodeType === XML_TEXT_NODE || $node->nodeType === XML_CDATA_SECTION_NODE) {
        // What the page wrote cannot carry the walk's own indent mark.
        $text .= preg_replace('/[\s\x01]+/u', ' ', $node->nodeValue);
    } elseif ($node->nodeType === XML_COMMENT_NODE) {
        pg_visitor_walk_mark($node->nodeValue, $text, $walk);
    } elseif ($node->nodeType === XML_ELEMENT_NODE) {
        pg_visitor_walk_element($node, $text, $walk);
    }
}

/**
 * A widget's mark (pg_sw_drawn_mark()): its name where it opens, and where it
 * closes that it ended, or that it drew nothing. Pure.
 *
 * @param string $mark
 * @param string $text by reference
 * @param array  $walk by reference
 */
function pg_visitor_walk_mark($mark, &$text, &$walk)
{
    $open = 'pg-drawn:' . $walk['nonce'] . ':';

    if (strncmp($mark, $open, strlen($open)) === 0) {
        $name = pg_visitor_line((string) base64_decode(strtr(substr($mark, strlen($open)), '-_', '+/')), 160);
        $walk['open'][] = array($name, strlen($text), strlen($walk['header'] . $walk['footer']));

        return;
    }

    if (($mark !== '/pg-drawn:' . $walk['nonce']) || !$walk['open']) {
        return;
    }

    list($name, $at, $frame) = array_pop($walk['open']);
    $inside = (string) substr($text, $at);

    // A menu that is the page's header or footer stands there.
    if ((strlen($walk['header'] . $walk['footer']) > $frame) && (pg_visitor_tidy($inside) === '')) {
        return;
    }

    if (pg_visitor_tidy($inside) === '') {
        $text = substr($text, 0, $at) . "\n[Widget: " . $name . " - it drew nothing]\n";
        $walk['empty'][] = $name;
    } else {
        $text = substr($text, 0, $at) . "\n[Widget: " . $name . "]\n" . $inside . "\n[End of widget: " . $name . "]\n";
    }
}

/**
 * One element. Pure.
 *
 * @param DOMElement $node
 * @param string     $text by reference
 * @param array      $walk by reference
 */
function pg_visitor_walk_element($node, &$text, &$walk)
{
    $tag = strtolower($node->nodeName);

    if (in_array($tag, array('script', 'style', 'template', 'noscript', 'svg', 'head', 'link', 'meta', 'object', 'canvas', 'datalist'), true) || pg_visitor_hidden($node)) {
        return;
    }

    $inside = function ($node) use (&$walk) {
        $part = '';
        pg_visitor_walk($node, $part, $walk);

        return $part;
    };
    $line = function ($part) {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\x01", '', $part)));
    };

    switch ($tag) {
        case 'br':
            $text .= "\n";
            return;

        case 'h1': case 'h2': case 'h3': case 'h4': case 'h5': case 'h6':
            $words = $line($inside($node));
            $text .= ($words !== '') ? "\n\n" . str_repeat('#', (int) $tag[1]) . ' ' . $words . "\n\n" : '';
            return;

        case 'ul': case 'ol':
            $walk['list'][] = array($tag, 0);
            $gap = (count($walk['list']) > 1) ? '' : "\n";
            $text .= $gap . $inside($node) . $gap;
            array_pop($walk['list']);
            return;

        case 'li':
            $depth = count($walk['list']);
            $mark = '-';

            if ($depth && ($walk['list'][$depth - 1][0] === 'ol')) {
                $mark = (++$walk['list'][$depth - 1][1]) . '.';
            }

            $text .= "\n" . str_repeat("\x01", max(0, $depth - 1)) . $mark . ' ' . ltrim($inside($node));
            return;

        case 'tr':
            $cells = array();

            foreach ($node->childNodes as $cell) {
                if (($cell->nodeType === XML_ELEMENT_NODE) && !pg_visitor_hidden($cell)) {
                    $cells[] = $line($inside($cell));
                }
            }

            $text .= (implode('', $cells) !== '') ? "\n" . implode(' | ', $cells) : '';
            return;

        case 'a':
            $part = $inside($node);
            $words = $line($part);
            $words = ($words !== '') ? $words : pg_visitor_line($node->getAttribute('aria-label') ?: $node->getAttribute('title'), 200);
            $to = pg_visitor_address($node->getAttribute('href'), $walk['site']);

            // A card that is a link as a whole keeps its lines.
            if (strpos(trim($part), "\n") !== false) {
                $text .= $part . (($to !== '') ? "\n(link: " . $to . ")\n" : '');
            } elseif (($words !== '') || ($to !== '')) {
                $text .= ((substr($part, 0, 1) === ' ') ? ' ' : '') . $words . (($to !== '') ? ' (' . $to . ')' : '') . ' ';
            }

            return;

        case 'img':
            $alt = pg_visitor_line($node->getAttribute('alt'), 300);

            if ($alt !== '') {
                $text .= ' [Picture: ' . $alt . '] ';
            } elseif (!$node->hasAttribute('alt')) {
                $text .= ' [Picture without an alternative text: ' . pg_visitor_line(basename((string) parse_url($node->getAttribute('src'), PHP_URL_PATH)), 100) . '] ';
            }

            return;

        case 'iframe': case 'video': case 'audio':
            $source = $node->getElementsByTagName('source')->item(0);
            $from = pg_visitor_address($node->getAttribute('src') ?: ($source ? $source->getAttribute('src') : ''), $walk['site']);
            $about = pg_visitor_line($node->getAttribute('title'), 100);
            $text .= "\n[" . (($tag === 'iframe') ? 'Embedded page' : ucfirst($tag)) . (($about !== '') ? ' "' . $about . '"' : '') . (($from !== '') ? ': ' . $from : '') . "]\n";
            return;

        case 'form':
            $text .= "\n[Form]\n" . $inside($node) . "\n[End of form]\n";
            return;

        case 'input': case 'select': case 'textarea':
            $text .= pg_visitor_field($node, $tag);
            return;

        case 'button':
            $words = $line($inside($node));
            $words = ($words !== '') ? $words : pg_visitor_line($node->getAttribute('aria-label') ?: $node->getAttribute('title'), 100);
            $text .= ($words !== '') ? ' [Button: ' . $words . '] ' : '';
            return;
    }

    // The header, the menus before the content and the footer of the page.
    $role = strtolower($node->getAttribute('role'));
    $frame = in_array($tag, array('header', 'nav'), true) || in_array($role, array('banner', 'navigation'), true) ? 'header'
        : ((($tag === 'footer') || ($role === 'contentinfo')) ? 'footer' : '');

    if (($frame !== '') && ($walk['deep'] === 0) && !(($frame === 'header') && ($walk['content'] || $node->getElementsByTagName('h1')->length))) {
        $walk[$frame] .= "\n" . $inside($node);

        return;
    }

    $section = in_array($tag, array('main', 'article', 'section'), true) || ($role === 'main');
    $walk['deep'] += $section ? 1 : 0;
    $walk['content'] = $walk['content'] || $section;

    if (($tag === 'dialog' && !$node->hasAttribute('open')) || preg_match('/(?:^| )(?:modal|offcanvas)(?: |$)/', $node->getAttribute('class'))) {
        $part = $inside($node);
        $text .= (trim($part) !== '') ? "\n[A window that opens on a press]\n" . $part . "\n[End of the window]\n" : '';
    } elseif (in_array($tag, array('span', 'b', 'strong', 'i', 'em', 'u', 's', 'small', 'sub', 'sup', 'mark', 'label', 'abbr', 'code', 'time', 'font', 'q', 'cite', 'del', 'ins', 'bdi', 'picture', 'data', 'output'), true)) {
        pg_visitor_walk($node, $text, $walk);
    } else {
        $gap = in_array($tag, array('p', 'blockquote', 'table', 'dl', 'section', 'article', 'fieldset', 'figure'), true) ? "\n\n" : "\n";
        $text .= $gap;
        pg_visitor_walk($node, $text, $walk);
        $text .= $gap;
    }

    $walk['deep'] -= $section ? 1 : 0;
}

/**
 * The names of a field whose value is never told: the watched screen's own
 * rule (SECRET_NAME in assets/js/pg_assistant_watch.js), word for word.
 */
define('PG_VISITOR_FIELD_SECRET', '/(secret|token|(api|private|access|subscription|licen[cs]e|signing)[_-]?key|passw|passcode|pwd|otp|one-time-code|recovery[_-]?code|verification[_-]?number|cvv|cvc|csc|iban|(card|cc)[_-]?number)/i');

/**
 * Whether a field's value is kept from a reader, by the watched screen's
 * rule (secretField() in assets/js/pg_assistant_watch.js): a password, a
 * field or part marked data-pg-secret, a field named for a secret. Pure.
 *
 * @param DOMElement $node
 * @return bool
 */
function pg_visitor_field_secret($node)
{
    for ($part = $node; $part instanceof DOMElement; $part = $part->parentNode) {
        if ($part->hasAttribute('data-pg-secret')) {
            return true;
        }
    }

    $named = $node->getAttribute('name') . ' ' . $node->getAttribute('id') . ' ' . $node->getAttribute('autocomplete');

    return (strtolower($node->getAttribute('type')) === 'password') || (bool) preg_match(PG_VISITOR_FIELD_SECRET, $named);
}

/**
 * What a field already holds: the words of a text or search field and of a
 * long text and the option chosen, each only where it is no secret; of any
 * other kind that it holds something. Pure.
 *
 * @param DOMElement $node
 * @param string     $type as pg_visitor_field() names it
 * @return string '' for an empty one, and for a box to tick
 */
function pg_visitor_field_holds($node, $type)
{
    if (in_array($type, array('checkbox', 'radio'), true)) {
        return '';
    }

    $value = $node->getAttribute('value');

    if ($type === 'long text') {
        $value = $node->textContent;
    } elseif ($type === 'choice') {
        $chosen = array();

        foreach ($node->getElementsByTagName('option') as $option) {
            if ($option->hasAttribute('selected') && (trim($option->textContent) !== '')) {
                $chosen[] = pg_visitor_line($option->textContent, 60);
            }
        }

        $value = implode('; ', array_slice($chosen, 0, 12));
    }

    if (trim($value) === '') {
        return '';
    }

    if (!in_array($type, array('text', 'search', 'long text', 'choice'), true) || pg_visitor_field_secret($node)) {
        return 'holds a value, not read';
    }

    return (($type === 'choice') ? 'chosen: ' : 'holds: ') . '"' . pg_visitor_line($value, 300) . '"';
}

/**
 * A form's control: its kind, what is asked of it, what it offers and what
 * it holds. The words beside it are the page's own. Pure.
 *
 * @param DOMElement $node
 * @param string     $tag input, select or textarea
 * @return string
 */
function pg_visitor_field($node, $tag)
{
    $type = ($tag === 'input') ? (strtolower($node->getAttribute('type')) ?: 'text') : (($tag === 'select') ? 'choice' : 'long text');

    if ($type === 'hidden') {
        return '';
    }

    $label = pg_visitor_line($node->getAttribute('aria-label') ?: $node->getAttribute('placeholder'), 100);

    if (in_array($type, array('submit', 'button', 'image', 'reset'), true)) {
        $words = pg_visitor_line($node->getAttribute('value') ?: ($node->getAttribute('alt') ?: $label), 100);

        return ' [Button: ' . (($words !== '') ? $words : $type) . '] ';
    }

    $told = array($type);

    if ($label !== '') {
        $told[] = '"' . $label . '"';
    }

    if ($node->hasAttribute('required')) {
        $told[] = 'required';
    }

    if ($node->hasAttribute('checked')) {
        $told[] = 'chosen';
    }

    if ($tag === 'select') {
        $options = array();

        foreach ($node->getElementsByTagName('option') as $option) {
            $options[] = pg_visitor_line($option->textContent, 60);
        }

        $options = array_values(array_filter($options, 'strlen'));
        $told[] = count($options) . ' to choose from' . ($options ? ': ' . implode('; ', array_slice($options, 0, 12)) . ((count($options) > 12) ? '…' : '') : '');
    }

    $holds = pg_visitor_field_holds($node, $type);

    if ($holds !== '') {
        $told[] = $holds;
    }

    return ' [Field: ' . implode(', ', $told) . '] ';
}
