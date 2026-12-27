<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the store and content records Pinegrap AI reads beside its
 * tags, as the tool read_site of ws_ai_step() (ai.php): a list or one
 * record of the Site API's own GET routes (products, orders, customers,
 * gift cards, the store's settings, menus, short links, comments and the
 * rest), run in this request through the route's handler, so Pinegrap AI
 * reads what Claude reads through the same route.
 *
 * Each read checks the application's scope first: a scope Pinegrap AI's
 * application lacks is answered with the permission to grant and where,
 * the insufficient_scope hint Claude gets (pg_agent_guide_hint()). Then
 * the route runs with that scope narrowed to what the person who asked may
 * delegate (api_effective_scopes()) and with that person as its owner
 * (ws_report_ai_route_for()), as read_report runs (report_ai.php).
 * A request asked in a channel closed to Pinegrap AI reads none. A gift
 * card's code is the money, so only its last four digits are shown.
 * Nothing is written.
 *
 * A route whose handler reads the calling application (api_current_app():
 * customers, subscriptions, feedback, content review) and has no row
 * function that takes the person who asked is not a kind: a
 * panel request has no application, and setting one would make the rest
 * of the request an API call. Customers are read through the contact tag.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The most rows one read lists, and the rows read when none is asked.
define('WS_AI_READS_LIMIT_MAX', 50);
define('WS_AI_READS_LIMIT', 20);

// What the tool says of the order of its lists; a side read has it from the
// list it opens.
define('WS_AI_READS_ORDER', ' Lists come newest first, the store settings by name or in their own order, and the answer says it in order. Products, product groups, pages and offers go by their last change, or by when they were added with sort added.');

/**
 * The kinds read_site reads: key => area (store or content), list (the
 * list route's id), get (the one-record route's id, '' when there is
 * none), scope (both routes' scope), search / status / of (the list
 * route's query parameter the tool's search, status and of_id fill, ''
 * when it has none), about (for the model) and, where the kind is a part of
 * its list, view (what the list route is sent to keep that part). Pure.
 *
 * @return array[]
 */
function ws_ai_reads_catalogue()
{
    $kind = function ($area, $list, $get, $scope, $search, $status, $of, $about) {
        return array('area' => $area, 'list' => $list, 'get' => $get, 'scope' => $scope, 'search' => $search, 'status' => $status, 'of' => $of, 'about' => $about);
    };

    return array(
        // ── Store ──
        'products'              => $kind('store', 'products.list', 'products.get', 'products:read', 'search', '', '', 'products'),
        'products_picture_no_text' => $kind('store', 'products.list', 'products.get', 'products:read', 'search', '', '', 'the products with a picture that has no alternative text, total says how many: image_details tells which pictures, alt empty')
            + array('view' => array('without_alt' => 'true', 'include_count' => 'true', 'sort' => 'newest')),
        'product_groups'        => $kind('store', 'product_groups.list', 'product_groups.get', 'products:read', 'search', '', 'parent_id', 'product groups (of_id: the parent group)'),
        'product_attributes'    => $kind('store', 'product_attributes.list', 'product_attributes.get', 'products:read', 'q', '', '', 'product attributes and their options'),
        'inventory'             => $kind('store', 'inventory.list', '', 'products:read', 'location', '', 'product_id', 'stock by location (of_id: a product; search: a location code)'),
        'inventory_moves'       => $kind('store', 'inventory.moves', '', 'products:read', 'location', '', 'product_id', 'stock moves (of_id: a product)'),
        'inventory_locations'   => $kind('store', 'inventory.locations', '', 'products:read', '', '', '', 'stock locations'),
        'supplier_feeds'        => $kind('store', 'supplier_feeds.list', '', 'products:read', '', '', '', 'supplier feeds that bring products and stock'),
        'orders'                => $kind('store', 'orders.list', 'orders.get', 'orders:read', 'email', 'status', '', 'orders, newest first; without a status as the Orders list opens, Complete or Exported (search: the customer\'s e-mail; status: incomplete, complete, exported or cancelled, comma separated)'),
        'returns'               => $kind('store', 'returns.list', 'returns.get', 'orders:read', '', 'status', 'order_id', 'returns (of_id: an order)'),
        'withdrawals'           => $kind('store', 'withdrawals.list', 'withdrawals.get', 'orders:read', '', 'status', 'order_id', 'buyers\' statements of withdrawal (of_id: an order)'),
        'order_proofs'          => $kind('store', 'orders.proofs.waiting', '', 'orders:read', '', 'state', '', 'order lines that wait for the buyer to approve a proof (status: to_send, sent or changes)'),
        'pick_waves'            => $kind('store', 'pick_waves.list', 'pick_waves.get', 'orders:read', '', 'status', '', 'pick waves of the warehouse'),
        'shipment_problems'     => $kind('store', 'shipments.problems', '', 'orders:read', 'carrier', 'status', 'order_id', 'parcels with a delivery problem (of_id: an order)'),
        'cart_quotes'           => $kind('store', 'cart_quotes.list', 'cart_quotes.get', 'orders:read', '', 'state', 'order_id', 'cart quotes sent as links (of_id: the order it became)'),
        'commissions'           => $kind('store', 'commissions.list', 'commissions.get', 'commissions:read', 'affiliate_code', 'status', 'order_id', 'affiliate commissions (search: an affiliate code; of_id: an order)'),
        'recurring_commissions' => $kind('store', 'commissions.recurring_profiles.list', 'commissions.recurring_profiles.get', 'commissions:read', 'affiliate_code', '', 'order_id', 'recurring commission profiles'),
        'offers'                => $kind('store', 'offers.list', 'offers.get', 'offers:read', 'code', 'status', '', 'offers and coupon codes (search: a code)'),
        'gift_cards'            => $kind('store', 'gift_cards.list', 'gift_cards.get', 'gift_cards:read', 'q', 'status', 'order_id', 'gift cards (of_id: the order that bought it)'),
        'shipping_methods'      => $kind('store', 'store.shipping_methods', 'store.shipping_method_get', 'orders:read', '', '', '', 'store settings: shipping methods'),
        'zones'                 => $kind('store', 'store.zones', 'store.zones.get', 'orders:read', '', '', '', 'store settings: shipping zones'),
        'tax_zones'             => $kind('store', 'store.tax_zones', 'store.tax_zones.get', 'orders:read', '', '', '', 'store settings: tax zones'),
        'countries'             => $kind('store', 'store.countries', 'store.countries.get', 'orders:read', 'code', '', '', 'store settings: countries and their states (search: a country code)'),
        'currencies'            => $kind('store', 'store.currencies', 'store.currencies.get', 'orders:read', '', '', '', 'store settings: currencies and rates'),
        'markets'               => $kind('store', 'store.markets', '', 'orders:read', '', '', '', 'store settings: markets, their currency and countries (the ids a product\'s market prices take)'),
        'arrival_dates'         => $kind('store', 'store.arrival_dates.list', 'store.arrival_dates.get', 'orders:read', '', '', '', 'store settings: arrival dates offered at checkout'),
        'ship_date_adjustments' => $kind('store', 'store.ship_date_adjustments.list', 'store.ship_date_adjustments.get', 'orders:read', '', '', '', 'store settings: shipping day adjustments'),
        'referral_sources'      => $kind('store', 'store.referral_sources.list', 'store.referral_sources.get', 'orders:read', '', '', '', 'store settings: "how did you hear of us" answers'),
        'verified_addresses'    => $kind('store', 'store.verified_addresses.list', 'store.verified_addresses.get', 'orders:read', '', '', 'state_id', 'store settings: verified addresses'),

        // ── Content ──
        'pages'                 => $kind('content', 'pages.list', 'pages.get', 'pages:read', 'q', '', 'folder_id', 'pages (of_id: a folder; status recycled: those in the Recycle Bin, else left out)'),
        'site_content'          => $kind('content', 'pages.content', '', 'pages:read', 'about', '', '', 'what the site already says: its published pages and posts with summary and key words (search: a subject or a text, the nearest first; look so before you write a new article)'),
        'folders'               => $kind('content', 'folders.list', 'folders.get', 'pages:read', 'q', '', 'parent_id', 'folders (of_id: the parent folder)'),
        'menus'                 => $kind('content', 'menus.list', 'menus.get', 'pages:read', 'q', '', '', 'menus and their items'),
        'short_links'           => $kind('content', 'short_links.list', 'short_links.get', 'pages:read', 'q', '', 'page_id', 'short links (of_id: the page they lead to)'),
        'comments'              => $kind('content', 'comments.list', 'comments.get', 'comments:read', 'q', 'status', 'page_id', 'comments and reviews (of_id: a page; status: pending or published)'),
        'files'                 => $kind('content', 'files.list', 'files.get', 'files:read', 'q', '', 'folder_id', 'files (of_id: a folder)'),
        'artifacts'             => $kind('content', 'files.list', 'files.get', 'files:read', 'q', 'artifact_kind', 'folder_id', 'the posters, animations, videos and presentations people made in the Artifact Canvas, newest first (status: picture, animation, video or presentation): give the file\'s name with canvas_url, the link that opens it there')
            + array('view' => array('artifact' => 'true', 'sort' => 'newest')),
    );
}

/**
 * The kinds offered to a request: none to an MCP server's alias, a flow's
 * assistant job or a Studio request (their own tools), the store's only
 * to a person who runs the store (ws_viewer()'s ecommerce). Pure.
 *
 * @param array      $row   ws_ai_requests row
 * @param array|null $asker ws_ai_viewer()
 * @param bool       $studio the request is the Studio's own
 * @return string[] keys of ws_ai_reads_catalogue()
 */
function ws_ai_reads_offered_for($row, $asker, $studio)
{
    if (!$asker || $studio || ((int) ($row['mcp_server_id'] ?? 0) > 0) || ((int) ($row['assist_job_id'] ?? 0) > 0)) {
        return array();
    }

    $out = array();

    foreach (ws_ai_reads_catalogue() as $key => $kind) {
        if (($kind['area'] === 'store') && empty($asker['ecommerce'])) {
            continue;
        }

        $out[] = $key;
    }

    return $out;
}

/**
 * ws_ai_reads_offered_for() for a request as it is stored.
 *
 * @param array      $row
 * @param array|null $asker
 * @return string[]
 */
function ws_ai_reads_offered($row, $asker)
{
    $studio = ((int) ($row['page_id'] ?? 0) > 0) && ws_design_ai() && pg_design_ai_is_design_request($row);

    return ws_ai_reads_offered_for($row, $asker, $studio);
}

/**
 * The tool, in the chat API's function format, with flat arguments.
 *
 * @param callable $tool ws_ai_tools()'s maker
 * @param string[] $keys the kinds offered
 * @return array[]
 */
function ws_ai_reads_tools($tool, $keys)
{
    if (empty($keys)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_money.php');
    $catalogue = ws_ai_reads_catalogue();
    $about = array();

    foreach ($keys as $key) {
        $about[] = $key . ' (' . $catalogue[$key]['about'] . ')';
    }

    return array(
        $tool('read_site', 'List the site\'s store and content records, or read one by id, as the Site API answers, within Pinegrap AI\'s permissions and what the person who asked may open: ' . implode('; ', $about) . '. ' . WS_AI_MONEY_TOLD . '.' . WS_AI_READS_ORDER . ' Nothing is changed.', array(
            'kind'   => array('type' => 'string', 'enum' => array_values($keys)),
            'id'     => array('type' => 'integer', 'description' => 'Optional: one record\'s id; the list is read when left out.'),
            'search' => array('type' => 'string', 'description' => 'Optional, for a list: a word, a name or a code, where the kind says so.'),
            'status' => array('type' => 'string', 'description' => 'Optional, for a list of a kind that has states (orders, returns, offers, gift cards, comments...).'),
            'of_id'  => array('type' => 'integer', 'description' => 'Optional, for a list: the record it belongs to, as the kind names it.'),
            'sort'   => array('type' => 'string', 'enum' => array('added', 'changed'), 'description' => 'Products, product_groups, pages, offers: added ("the last added") or changed, the default.'),
            'limit'  => array('type' => 'integer', 'description' => 'Optional: rows to list, 1 to ' . WS_AI_READS_LIMIT_MAX . ', ' . WS_AI_READS_LIMIT . ' when left out.'),
            'cursor' => array('type' => 'string', 'description' => 'Optional: next_cursor of the last answer, for the next rows.'),
        ), array('kind')),
    );
}

/**
 * The query a list route is sent for the tool's arguments, only with the
 * parameters the kind declares. Pure.
 *
 * @param array $kind a kind of ws_ai_reads_catalogue()
 * @param array $args the tool's arguments
 * @return array
 */
function ws_ai_reads_query($kind, $args)
{
    $query = array();
    $text = function ($value, $max) {
        return is_scalar($value) ? trim(mb_substr((string) $value, 0, $max)) : '';
    };

    foreach (array('search' => 'search', 'status' => 'status') as $arg => $field) {
        // A whole text may be what the nearest content is looked for by.
        $value = $text($args[$arg] ?? '', ($kind[$field] === 'about') ? 4000 : 100);

        if (($kind[$field] !== '') && ($value !== '')) {
            $query[$kind[$field]] = $value;
        }
    }

    $of = is_scalar($args['of_id'] ?? null) ? (int) $args['of_id'] : 0;

    if (($kind['of'] !== '') && ($of > 0)) {
        $query[$kind['of']] = (string) $of;
    }

    foreach (($kind['view'] ?? ws_ai_reads_list_view($kind['list'])) as $name => $value) {
        if (!isset($query[$name])) {
            $query[$name] = $value;
        }
    }

    // The Orders list shows no cart without a line, so a read of the carts
    // gives the ones ws_ai_reads_left_out_note() counts.
    if (($kind['list'] === 'orders.list') && (stripos((string) ($query['status'] ?? ''), 'incomplete') !== false)) {
        $query['empty_carts'] = 'exclude';
    }

    if (ws_ai_reads_by_added($kind['list'], $args)) {
        $query['sort'] = 'added';
    }

    // A page in the Recycle Bin is no page of the site.
    if ($kind['list'] === 'pages.list') {
        $query['recycled'] = (stripos($text($args['status'] ?? '', 100), 'recycle') !== false) ? 'true' : 'false';
    }

    // inventory.locations, store.zones and their like list everything at
    // once, without a limit or a cursor.
    if (!in_array($kind['list'], ws_ai_reads_unpaged(), true)) {
        $limit = is_scalar($args['limit'] ?? null) ? (int) $args['limit'] : 0;
        $query['limit'] = (string) (($limit > 0) ? min($limit, WS_AI_READS_LIMIT_MAX) : WS_AI_READS_LIMIT);

        $cursor = $text($args['cursor'] ?? '', 200);

        if ($cursor !== '') {
            $query['cursor'] = $cursor;
        }
    }

    return $query;
}

/**
 * What a list route is sent beside the tool's arguments, so the read gives
 * the rows the panel's own list opens on. The Orders list (view_orders.php)
 * opens on Complete or Exported, newest placed first: an order not
 * completed (a cart, a counter sale left open) and a cancelled one are not
 * on it, and "the last orders" are the newest. A status the model names
 * takes the status's place. The lists that go the oldest first by themselves
 * are read the newest first, as "the last two products" are asked for. Pure.
 *
 * @param string $list a list route's id
 * @return array query parameter => value
 */
function ws_ai_reads_list_view($list)
{
    if ($list === 'orders.list') {
        return array('status' => 'complete,exported', 'sort' => 'placed_desc');
    }

    $oldest_first = array('products.list', 'product_groups.list', 'product_attributes.list', 'inventory.list', 'commissions.list', 'commissions.recurring_profiles.list',
        'offers.list', 'pages.list', 'folders.list', 'menus.list', 'files.list');

    return in_array($list, $oldest_first, true) ? array('sort' => 'newest') : array();
}

/**
 * Whether a list is read by when its rows were added: asked for, and one that
 * goes by the last change else. Pure.
 *
 * @param string $list a list route's id
 * @param array  $args the tool's arguments
 * @return bool
 */
function ws_ai_reads_by_added($list, $args)
{
    return (($args['sort'] ?? '') === 'added') && in_array($list, array('products.list', 'product_groups.list', 'pages.list', 'offers.list'), true);
}

/**
 * The order a list comes in, for its answer. Pure.
 *
 * @param string $key  a key of ws_ai_reads_catalogue()
 * @param array  $args the tool's arguments
 * @return string
 */
function ws_ai_reads_order($key, $args = array())
{
    $changed = 'last changed first, not last added (sort added)';
    $set = 'in the order set on its screen';
    $orders = array(
        'products' => $changed, 'products_picture_no_text' => $changed, 'product_groups' => $changed, 'pages' => $changed, 'offers' => $changed,
        'commissions' => 'last changed first', 'recurring_commissions' => 'last changed first',
        'product_attributes' => 'last added first', 'inventory' => 'the product added last first', 'folders' => 'last added first', 'menus' => 'last added first',
        'files' => 'last uploaded or changed first', 'artifacts' => 'last uploaded or changed first', 'orders' => 'last placed first',
        'inventory_locations' => 'the default first, then in their own order', 'supplier_feeds' => 'by name', 'shipping_methods' => 'by name', 'zones' => 'by name',
        'tax_zones' => 'by name', 'countries' => 'by name', 'currencies' => 'the base currency first, then by name', 'markets' => $set, 'arrival_dates' => $set,
        'referral_sources' => $set, 'ship_date_adjustments' => 'by postal code',
    );

    if (ws_ai_reads_by_added(ws_ai_reads_catalogue()[$key]['list'] ?? '', $args)) {
        return 'last added first';
    }

    if (($key === 'site_content') && is_scalar($args['search'] ?? null) && (trim((string) $args['search']) !== '')) {
        return 'the nearest to the text first';
    }

    return $orders[$key] ?? 'newest first';
}

/**
 * The reads that count the orders the first one left out by the Orders
 * list's status, placed since the oldest row listed (any date when the list
 * is whole), the newest first, of the customer the read was narrowed to:
 * the cancelled ones, and apart from them the open carts, since a cart is
 * nearly always newer than the last order placed and would be named in its
 * place. Empty when nothing was left out unasked: another kind, a status the
 * model named, or a page after the first. Pure.
 *
 * @param array $kind   a kind of ws_ai_reads_catalogue()
 * @param array $args   the tool's arguments
 * @param array $listed the list route's answer
 * @return array cancelled, carts => query parameters
 */
function ws_ai_reads_left_out_queries($kind, $args, $listed)
{
    $view = ws_ai_reads_list_view($kind['list']);

    if (!isset($view['status']) || ($kind['list'] !== 'orders.list')) {
        return array();
    }

    foreach (array('status', 'cursor') as $arg) {
        if (is_scalar($args[$arg] ?? null) && (trim((string) $args[$arg]) !== '')) {
            return array();
        }
    }

    $narrow = array('sort' => 'placed_desc', 'limit' => '1', 'include_count' => '1');

    // A read narrowed to one customer counts only that customer's.
    $search = is_scalar($args['search'] ?? null) ? trim(mb_substr((string) $args['search'], 0, 100)) : '';

    if (($kind['search'] !== '') && ($search !== '')) {
        $narrow[$kind['search']] = $search;
    }

    $rows = (isset($listed['data']) && is_array($listed['data'])) ? array_values($listed['data']) : array();
    $last = empty($rows) ? array() : (array) $rows[count($rows) - 1];

    if (!empty($listed['page']['has_more']) && !empty($last['placed_at'])) {
        $narrow['updated_since'] = (string) $last['placed_at'];
    }

    // An incomplete order without a line is no cart: the Orders list never
    // shows it, so it is not told as one left out.
    return array(
        'cancelled' => array('status' => 'cancelled') + $narrow,
        'carts'     => array('status' => 'incomplete', 'empty_carts' => 'exclude') + $narrow,
    );
}

/**
 * The line that tells the model which orders the list left out, so the
 * answer says it: how many were cancelled, the newest of them with its
 * number and state, and whether it is the newest order placed; how many open
 * carts there are, which are no orders. Pure.
 *
 * @param array $left   cancelled, carts => the answer of each read of
 *                      ws_ai_reads_left_out_queries()
 * @param array $listed the list route's answer
 * @param bool  $aside  told to the reader of a side read, who writes a
 *                      summary and speaks to nobody
 * @return string '' when none was left out
 */
function ws_ai_reads_left_out_note($left, $listed, $aside = false)
{
    $cancelled = (int) ($left['cancelled']['page']['total'] ?? 0);
    $carts = (int) ($left['carts']['page']['total'] ?? 0);
    $lines = array();

    if ($cancelled > 0) {
        $newest = (array) ($left['cancelled']['data'][0] ?? array());
        $line = $cancelled . ' cancelled order' . (($cancelled === 1) ? ' is' : 's are') . ' not listed';

        if ($newest) {
            $first = (array) (array_values((array) ($listed['data'] ?? array()))[0] ?? array());
            $latest = strtotime((string) ($newest['placed_at'] ?? '')) >= (int) strtotime((string) ($first['placed_at'] ?? ''));
            $line .= '; the newest is order ' . (string) ($newest['order_number'] ?? '') . ' (' . (string) ($newest['status'] ?? '') . ', placed ' . (string) ($newest['placed_at'] ?? '') . ')'
                . ($latest ? ', placed after every order listed: it is the newest order placed, so name it when the last order is asked for' : '');
        }

        $lines[] = $line . '.';
    }

    if ($carts > 0) {
        $lines[] = $carts . ' open cart' . (($carts === 1) ? ' is' : 's are') . ' not listed (incomplete): nobody has placed ' . (($carts === 1) ? 'it' : 'them') . ', so a cart is never the last order and has no order number.';
    }

    return $lines
        ? 'The panel\'s Orders list opens on Complete or Exported. ' . implode(' ', $lines) . ($aside ? ' Say so in the summary; status cancelled or incomplete lists them.' : ' Tell the person in one line, and read them with status cancelled or incomplete when asked.')
        : '';
}

/**
 * An order nobody placed carries no order number, and a model tells its id
 * in the number's place: such a row is marked open_cart, and the answer says
 * once what that is, before the rows. Pure.
 *
 * @param array $body the answer of the orders list or of one order
 * @return array
 */
function ws_ai_reads_carts_told($body)
{
    $cart = function ($order) {
        return is_array($order) && (($order['status'] ?? '') === 'incomplete') && in_array((string) ($order['order_number'] ?? ''), array('', '0'), true);
    };
    $found = false;

    if (isset($body['data']) && is_array($body['data'])) {
        foreach ($body['data'] as $at => $order) {
            if ($cart($order)) {
                $body['data'][$at] = array('open_cart' => true) + $order;
                $found = true;
            }
        }
    } elseif ($cart($body)) {
        $body = array('open_cart' => true) + $body;
        $found = true;
    }

    return $found
        ? array('carts' => 'open_cart: a cart nobody has placed. It has no order number: name it by its tag <#order:id>, which the person reads as on its page ("Incomplete" and the id), and never tell its id as an order number.') + $body
        : $body;
}

/**
 * The list routes that take no limit or cursor. Pure.
 *
 * @return string[]
 */
function ws_ai_reads_unpaged()
{
    return array('inventory.locations', 'supplier_feeds.list', 'store.shipping_methods', 'store.zones', 'store.tax_zones', 'store.countries', 'store.currencies', 'store.markets', 'store.arrival_dates.list', 'store.ship_date_adjustments.list', 'store.referral_sources.list');
}

/**
 * The refusal for a scope Pinegrap AI's application lacks: the permission
 * to grant and where, with the hint Claude gets on insufficient_scope.
 * Pure but for the hint's text.
 *
 * @param string $scope
 * @return string
 */
function ws_ai_reads_scope_refusal($scope)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide_hints.php');
    $hint = pg_agent_guide_hint('insufficient_scope');

    return 'Pinegrap AI\'s application lacks the permission ' . $scope . ', so this is not read. '
        . (is_array($hint) ? $hint['hint'] . ' ' : '')
        . 'Tell the person: an administrator grants ' . $scope . ' on the application\'s row under Site Settings > Assistants and agents > Pinegrap AI. Do not guess what it holds.';
}

/**
 * Which check refuses a read, before its route runs: the application's
 * scope first, then what the person who asked may delegate. Pure.
 *
 * @param string   $scope     the kind's scope
 * @param string[] $app       the application's scopes, expanded (api_scopes_expand())
 * @param string[] $effective api_effective_scopes() for the person who asked
 * @return string '' when it may run, app or person
 */
function ws_ai_reads_refused_by($scope, $app, $effective)
{
    if (!in_array($scope, (array) $app, true)) {
        return 'app';
    }

    return in_array($scope, (array) $effective, true) ? '' : 'person';
}

/**
 * How many rows of a list, from its first, one tool answer holds beside
 * the rest of the read. At least one. Pure.
 *
 * @param array $body the list: data and what stands beside it
 * @return int
 */
function ws_ai_reads_rows_held($body)
{
    // Room for the kind, the order, the cursor and the line on what was left out.
    $length = ws_ai_answer_length(array('data' => array()) + $body) + 780;
    $held = 0;

    foreach ($body['data'] as $row) {
        $length += ws_ai_answer_length($row) + 1;

        if (($length > WS_AI_ANSWER_MAX) && ($held > 0)) {
            break;
        }

        $held++;
    }

    return $held;
}

/**
 * A list that comes in no pages, cut to the rows one tool answer holds and
 * saying how many it leaves out. Pure.
 *
 * @param array $body the list: data and what stands beside it
 * @return array
 */
function ws_ai_reads_rows_fit($body)
{
    // Written before the rows are measured.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_times.php');
    $body = ws_ai_times_tell($body);
    $count = count($body['data']);
    $held = ws_ai_reads_rows_held($body);

    if ($held >= $count) {
        return $body;
    }

    $left = $count - $held;

    return array('not_shown' => $left . ' more row' . (($left === 1) ? ' is' : 's are') . ' not shown, as one answer does not hold them: say so, and narrow the read where the kind can be narrowed.', 'data' => array_slice($body['data'], 0, $held)) + $body;
}

/**
 * Runs a list route so that its answer reaches the model whole: a page too
 * long for one tool answer (ws_ai_tool_message() cuts it, and the cursor
 * behind the rows with it) is read again with the rows that fit, so the
 * cursor goes on after the last row told; a list without pages says what it
 * leaves out. One record is left as it is. Pure but for $run.
 *
 * @param callable $run   function (array $query): array status, body
 * @param array    $query
 * @return array status, body
 */
function ws_ai_reads_run_fit($run, $query)
{
    $done = call_user_func($run, $query);
    $list = function ($done) {
        return ((int) $done['status'] === 200) && is_array($done['body']) && isset($done['body']['data']) && is_array($done['body']['data'])
            && (array_values($done['body']['data']) === $done['body']['data']);
    };

    if (!$list($done)) {
        return $done;
    }

    if (isset($query['limit'])) {
        $held = ws_ai_reads_rows_held($done['body']);

        if ($held < count($done['body']['data'])) {
            $done = call_user_func($run, array('limit' => (string) $held) + $query);
        }

        return $done;
    }

    $done['body'] = ws_ai_reads_rows_fit($done['body']);

    return $done;
}

/**
 * A route's answer as the model reads it: a gift card's code cut to its
 * last four digits, the page cursor as has_more and next_cursor, before the
 * rows, where a long answer's cut does not reach them. Pure.
 *
 * The line on what the read left out (ws_ai_reads_left_out_note()) comes
 * as left_out.
 *
 * @param string $key      a key of ws_ai_reads_catalogue()
 * @param array  $body     the route's answer
 * @param string $left_out the line on rows left out, '' when none
 * @param string $order    ws_ai_reads_order() of a list's first page, else ''
 * @return array
 */
function ws_ai_reads_answer($key, $body, $left_out = '', $order = '')
{
    $body = (array) $body;

    if ($key === 'gift_cards') {
        $mask = function ($card) {
            if (is_array($card) && isset($card['code'])) {
                $card['code'] = '…' . substr(preg_replace('/[^0-9A-Za-z]/', '', (string) $card['code']), -4);
                unset($card['code_display']);
            }

            return $card;
        };

        if (isset($body['data']) && is_array($body['data'])) {
            $body['data'] = array_map($mask, $body['data']);
        } else {
            $body = $mask($body);
        }
    }

    $first = array();

    if (isset($body['page']) && is_array($body['page'])) {
        $first['has_more'] = !empty($body['page']['has_more']);

        if (!empty($body['page']['next_cursor'])) {
            $first['next_cursor'] = (string) $body['page']['next_cursor'];
        }

        unset($body['page']);
    }

    if ($left_out !== '') {
        $first['left_out'] = $left_out;
    }

    return (($order !== '') ? array('order' => $order) : array()) + $first + $body;
}

/**
 * The long texts a read of the kind does not carry, said so that a text that
 * is not there is not told as an empty one. The list of a side read brings
 * them when they are named, which its sheet says (ws_side_read_list_open()):
 * that they are read elsewhere is not true there. Pure.
 *
 * @param string $key   a key of ws_ai_reads_catalogue()
 * @param bool   $one   one record, not the list
 * @param bool   $aside told to the reader of a side read
 * @return string '' when none
 */
function ws_ai_reads_texts_left_out($key, $one, $aside = false)
{
    if ($aside && !$one) {
        return '';
    }

    $texts = array(
        'products'       => 'full_description, details, meta_description, meta_keywords and keywords',
        'product_groups' => $one ? '' : 'description, meta_description, meta_keywords and keywords',
    );
    $left = (string) ($texts[$key] ?? '');

    return ($left === '') ? '' : 'Not in this answer, which does not mean empty: ' . $left . '. Read them with ' . (($key === 'products') ? 'read_record (type product)' : 'this tool and the id') . '.';
}

/**
 * read_site: a list or one record for the person who asked.
 *
 * @param array $row   ws_ai_requests row
 * @param array $asker ws_ai_viewer()
 * @param array $args  kind, id, search, status, of_id, limit, cursor, drafts
 * @return array
 */
function ws_ai_reads_read($row, $asker, $args)
{
    $key = is_scalar($args['kind'] ?? null) ? (string) $args['kind'] : '';

    if (!in_array($key, ws_ai_reads_offered($row, $asker), true)) {
        return array('error' => 'That kind of record cannot be read here.');
    }

    if (!ws_report_ai_channel_passes(ws_report_ai_request_channel($row))) {
        return array('error' => 'Site records are not read for a channel closed to the assistant.');
    }

    $kind = ws_ai_reads_catalogue()[$key];
    $id = is_scalar($args['id'] ?? null) ? (int) $args['id'] : 0;

    if (($id > 0) && ($kind['get'] === '')) {
        return array('error' => 'A ' . $key . ' row is not read by id: list them, with of_id where the kind has one.');
    }

    ws_report_ai_api_load();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_actor.php');
    $owner = ws_ai_asker_owner($asker);

    if ($owner === null) {
        return array('error' => 'The person who asked is no longer an active user.');
    }

    $app = ws_ai_app();
    $granted = (array) ($app['scopes'] ?? array());
    $refused = ws_ai_reads_refused_by($kind['scope'], api_scopes_expand($granted), api_effective_scopes($granted, $owner));

    if ($refused === 'app') {
        return array('error' => ws_ai_reads_scope_refusal($kind['scope']));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_draft_reads.php');
    $drafts = ws_ai_draft_reads_asked($row, $args);

    if ($refused === 'person') {
        // An editor without the page list still reads their own change.
        $waiting = ($drafts && ($key === 'pages')) ? ws_ai_draft_reads_fit(ws_ai_draft_reads_changes($asker, $id)) : array();

        if ($waiting) {
            return array('kind' => $key, 'read' => array('waiting_changes' => $waiting), 'note' => 'These are the person\'s own changes. They may not open the pages themselves here; do not guess what else is on them.');
        }

        return array('error' => 'The person who asked may not open ' . $key . ' in the panel, so it is not read for them. Say so; do not guess.');
    }

    // Finding the route loads its module's handlers too (api_schema()).
    $route = ws_report_ai_route(($id > 0) ? $kind['get'] : $kind['list']);

    if (!$route) {
        return array('error' => 'The ' . $key . ' records cannot be read on this site.');
    }

    if ($id > 0) {
        $route['path_values'] = array('id' => (string) $id);
        $route['path'] = str_replace('{id}', (string) $id, (string) $route['path']);
    }

    $route = ws_report_ai_route_for($route, $owner, $asker);

    // The amounts and the tags are written before the answer is measured and
    // fitted.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_money.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_record_tags.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_record_numbers.php');
    $readable = ws_ai_readable_types($asker);
    $sums = !empty($row['whole_rows']);
    $run = function ($query) use ($route, $granted, $owner, $key, $readable, $sums) {
        $done = ws_ai_money_run(ws_report_ai_route_run($route, $query, api_effective_scopes($granted, $owner)), $key, $sums);
        $done['body'] = ws_ai_record_numbered($done['body'], $readable);

        if (($key === 'orders') && ((int) $done['status'] === 200)) {
            $done['body'] = ws_ai_reads_carts_told((array) $done['body']);
        }

        return $done;
    };
    $run = ws_ai_rt_run($run, $key);
    $run = $drafts ? ws_ai_draft_reads_run($run, $key, (array) $args, $asker) : $run;
    if (!empty($row['whole_rows'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_side_read_list.php');
    }

    $done = ($id > 0) ? call_user_func($run, array()) : (empty($row['whole_rows']) ? ws_ai_reads_run_fit($run, ws_ai_reads_query($kind, (array) $args)) : ws_side_read_whole($run, ws_ai_reads_query($kind, (array) $args), (array) ($route['params'] ?? array()), $args['fields'] ?? null));

    if ($done['status'] === 404) {
        return array('error' => 'There is no ' . $key . ' record ' . $id . '.');
    }

    if ($done['status'] !== 200) {
        $message = is_array($done['body']) ? (string) ($done['body']['error']['message'] ?? '') : '';

        return array('error' => in_array($done['status'], array(401, 403), true)
            ? 'The person who asked may not open ' . $key . ' in the panel, so it is not read for them. Say so; do not guess.'
            : 'The ' . $key . ' records could not be read' . (($message !== '') ? ': ' . $message : '.'));
    }

    $left = array();

    foreach (($id > 0) ? array() : ws_ai_reads_left_out_queries($kind, (array) $args, (array) $done['body']) as $which => $query) {
        $read = ws_report_ai_route_run($route, $query, api_effective_scopes($granted, $owner));

        if ($read['status'] === 200) {
            $left[$which] = (array) $read['body'];
        }
    }

    // A menu no page draws is told as such.
    if ($key === 'menus') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_menu_use.php');
        $done['body'] = ws_ai_menu_use_site($asker, (array) $done['body'], is_scalar($args['search'] ?? null) ? (string) $args['search'] : '');
    }

    $left_out = trim(ws_ai_reads_left_out_note($left, (array) $done['body'], !empty($row['whole_rows'])) . ' ' . ws_ai_reads_texts_left_out($key, $id > 0, !empty($row['whole_rows'])));

    $order = (($id > 0) || !empty($args['cursor'])) ? '' : ws_ai_reads_order($key, (array) $args);

    return array('kind' => $key, 'read' => ws_ai_reads_answer($key, (array) $done['body'], $left_out, $order))
        + (isset($done['total']) ? array('total' => $done['total']) : array())
        + (($drafts || empty($args['drafts'])) ? array() : array('drafts_note' => WS_AI_DRAFT_READS_ELSEWHERE));
}

/**
 * The tool group read_site is loaded with (ws_ai_tool_groups()). Pure.
 *
 * @return array tools, about, words
 */
function ws_ai_reads_group()
{
    return array(
        'tools' => array('read_site'),
        'about' => 'list and read the store\'s and the content\'s records: products, stock, orders, returns, offers, gift cards, commissions, store settings, pages, menus, short links, comments, folders, files, what was made in the Artifact Canvas',
        'words' => array('ürün', 'urun', 'product', 'stok', 'stock', 'envanter', 'inventory', 'sipariş', 'siparis', 'order', 'iade', 'return', 'kupon', 'coupon', 'indirim', 'offer', 'hediye', 'gift', 'komisyon', 'commission', 'kargo', 'shipping', 'vergi', 'tax', 'ülke', 'ulke', 'country', 'para birim', 'currency', 'sayfa', 'page', 'menü', 'menu', 'kısa link', 'kisa link', 'short link', 'yorum', 'comment', 'review', 'klasör', 'klasor', 'folder', 'dosya', 'file', 'artifact', 'artefakt', 'poster', 'afiş', 'afis', 'animasyon', 'animation', 'video', 'sunum', 'presentation', 'listele', 'list', 'mağaza', 'magaza', 'store', 'shop'),
    );
}
