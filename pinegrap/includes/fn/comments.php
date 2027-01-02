<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Comment rules shared by the comment handlers: which thread a comment posted
 * to a page may join, which form record a stored comment is about, the
 * record's comment counters moderation keeps up to date, the name a
 * signed-in member's comment is stored under, which comment a reply may
 * answer, and the rules a page shows a thread by (its settings, whether it
 * takes new comments, who reads it, which comments they read, the order they
 * are drawn in), shared by the classic comments block and the comments
 * widget.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: comments.
//
// A thread is (page_id, item_type, item_id): the page the comment was posted
// to, and the item on it the comment is about - '' and 0 for the page itself,
// 'product', 'product_group', 'calendar_event' or 'submitted_form' with that
// item's id. The comment form carries all three as hidden fields, so a post
// can name any thread; the page's comment settings are read by the posted
// page_id, and the item is what the post claims. pg_comment_thread_verify()
// works out again which thread the post may join before add_comment.php
// stores anything.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The item types the comment block of a classic page type names, as
 * get_page_content.php picks the item for it. Pure.
 *
 * - 'catalog': a product group: the one the address names, else the page's
 *   own product group, else the top-level one.
 * - 'catalog detail': the product or product group the address names. The
 *   page opened without one comments on itself.
 * - 'calendar event view': the event in ?id=. The page opened without one
 *   comments on itself.
 *
 * Every other page type comments on the page itself only ('' and 0). A legacy
 * form item view page and a page with a record view widget take a submitted
 * form instead (pg_comment_thread_decision()).
 *
 * @param mixed $page_type the page row's page_type
 * @return array
 */
function pg_comment_classic_item_types($page_type)
{
    switch (is_scalar($page_type) ? (string) $page_type : '') {
        case 'catalog':
            return array('product_group');

        case 'catalog detail':
            return array('product', 'product_group');

        case 'calendar event view':
            return array('calendar_event');
    }

    return array();
}

/**
 * The page type a page's comments follow, from its own type and the widgets
 * its top level places. Pure: pg_comment_thread_page_type() reads them.
 *
 * A designed page ('standard') that places a catalog_item_view widget and no
 * form_item_view widget shows one product or select group, the one its
 * address names, as a catalog detail page does: its comments are that item's
 * thread (product reviews), picked and checked as on a catalog detail page,
 * so it answers 'catalog detail'. A record view decides first, as it does for
 * every page (pg_sw_record_comment_context()). Any other page keeps its type.
 *
 * @param mixed $page_type          the page row's page_type
 * @param bool  $has_record_widget  a form_item_view widget at the top level
 * @param bool  $has_product_widget a catalog_item_view widget at the top level
 * @return string
 */
function pg_comment_product_view_page_type($page_type, $has_record_widget, $has_product_widget)
{
    $page_type = is_scalar($page_type) ? (string) $page_type : '';

    if (($page_type === 'standard') && !$has_record_widget && $has_product_widget) {
        return 'catalog detail';
    }

    return $page_type;
}

/**
 * The page type the comments of page $page_id follow
 * (pg_comment_product_view_page_type()): 'catalog detail' for a designed
 * product page, else the page's own type. Only a 'standard' page is asked
 * for its widgets (read once per request, pg_sw_page_widgets()).
 *
 * @param mixed $page_id
 * @param mixed $page_type the page row's page_type
 * @return string
 */
function pg_comment_thread_page_type($page_id, $page_type)
{
    $page_type = is_scalar($page_type) ? (string) $page_type : '';
    $page_id = (is_scalar($page_id) && !is_bool($page_id)) ? (int) $page_id : 0;

    if (($page_type !== 'standard') || ($page_id <= 0) || !function_exists('pg_sw_page_widget')) {
        return $page_type;
    }

    return pg_comment_product_view_page_type(
        $page_type,
        pg_sw_page_widget($page_id, 'form_item_view') !== null,
        pg_sw_page_widget($page_id, 'catalog_item_view') !== null
    );
}

/**
 * Whether a page's Product markup may carry the product's aggregateRating:
 * the page's comments widget draws that product's reviews with their stars,
 * since markup may describe only reviews a visitor can read on the page
 * (includes/fn/reviews.php). Pure: pg_comment_product_view_rating_shown()
 * reads the facts.
 *
 * True when comments and stars are on ($page: comments, comments_rating),
 * the page reads as catalog detail ($thread_type,
 * pg_comment_thread_page_type()), places a comments widget, and the thread
 * of its address ($item, pg_comment_address_item()) is this product's: a
 * select group's thread counts in no product's rating.
 *
 * @param mixed $page
 * @param mixed $thread_type
 * @param bool  $has_widget
 * @param mixed $item
 * @param mixed $product_id
 * @return bool
 */
function pg_comment_rating_markup_decision($page, $thread_type, $has_widget, $item, $product_id)
{
    $on = function ($key) use ($page) {
        return is_array($page) && isset($page[$key]) && is_scalar($page[$key]) && ((string) $page[$key] === '1');
    };
    $product_id = (is_scalar($product_id) && !is_bool($product_id)) ? (int) $product_id : 0;

    return $on('comments') && $on('comments_rating') && ($thread_type === 'catalog detail') && $has_widget
        && ($product_id > 0) && is_array($item) && isset($item['item_type'], $item['item_id'])
        && ($item['item_type'] === 'product') && ((int) $item['item_id'] === $product_id);
}

/**
 * pg_comment_rating_markup_decision() for page $page_id drawn for this
 * request's address and the product its catalog_item_view widget shows.
 *
 * @param mixed $page_id
 * @param mixed $product_id
 * @return bool
 */
function pg_comment_product_view_rating_shown($page_id, $product_id)
{
    $page_id = (is_scalar($page_id) && !is_bool($page_id)) ? (int) $page_id : 0;

    if ($page_id <= 0) {
        return false;
    }

    pg_widget_load('comments');

    $page = db_item("SELECT page_type, comments, comments_rating FROM page WHERE page_id = '" . $page_id . "'");

    if (!is_array($page)) {
        return false;
    }

    $thread_type = pg_comment_thread_page_type($page_id, $page['page_type']);
    $has_widget = ($thread_type === 'catalog detail') && pg_comments_page_has_widget($page_id);
    $item = $has_widget
        ? pg_comment_address_item($thread_type, pg_comment_address_item_facts($page_id, $thread_type, array(), $thread_type !== (string) $page['page_type']))
        : null;

    return pg_comment_rating_markup_decision($page, $thread_type, $has_widget, $item, $product_id);
}

/**
 * Which thread a comment posted to a page may join. Pure: the caller reads
 * the page, its record view widget and the item (pg_comment_thread_verify()).
 *
 * - A legacy form item view page (page type 'form item view') takes only a
 *   submitted form; its form_item_view_pages row decides who may see which.
 *   A record view widget on such a page is not asked, as get_page_content.php
 *   does not ask it either.
 * - Any other page that carries a form_item_view widget shows the comments of
 *   the record that widget shows, so a post joins that record or nothing:
 *   item type 'submitted_form', and an id the widget resolves from its own
 *   custom form and lets this visitor see (access setting and record
 *   filters). The page's own thread ('' and 0), a product or another form's
 *   record is refused; it would be stored where the page never shows it.
 * - Any other page takes its own thread ('') as posted, or an item of a type
 *   its comment block names (pg_comment_classic_item_types()) that the page
 *   shows ($item_shown). A submitted form, a product on a calendar event
 *   view page, a product on a catalog page (which names product groups) or
 *   an item type no page names is refused for its type; an id the page does
 *   not show is refused as an item.
 *
 * $record_id is the id of the record the widget resolved for the posted id
 * (0 when it found none), $record_visible whether the visitor may see it.
 * $item_shown is whether the page shows the posted product, product group or
 * calendar event (pg_comment_classic_item_shown()).
 *
 * Returns array('accept' => bool, 'refusal' => string, 'item_type',
 * 'item_id'). 'refusal' is '' when accepted, 'item_type' for a type the
 * record view page does not take, 'record' for a record it does not show to
 * this visitor, 'page_type' for an item type a page without a record view
 * widget does not take, 'item' for an item of the right type that page does
 * not show. An accepted record or item carries its id as an integer, the id
 * the database compares; the page's own thread and a legacy form item view
 * page's record carry the posted values unchanged.
 *
 * @param mixed      $page_type
 * @param bool       $has_record_widget
 * @param mixed      $item_type
 * @param mixed      $item_id
 * @param int|string $record_id
 * @param bool       $record_visible
 * @param bool       $item_shown
 * @return array
 */
function pg_comment_thread_decision($page_type, $has_record_widget, $item_type, $item_id, $record_id = 0, $record_visible = false, $item_shown = false)
{
    $page_type = is_scalar($page_type) ? (string) $page_type : '';
    $type = is_scalar($item_type) ? (string) $item_type : '';

    $out = array(
        'accept'    => false,
        'refusal'   => '',
        'item_type' => $item_type,
        'item_id'   => $item_id,
    );

    if ($page_type === 'form item view') {
        if ($type !== 'submitted_form') {
            $out['refusal'] = 'page_type';
            return $out;
        }

        $out['accept'] = true;
        return $out;
    }

    if ($has_record_widget) {
        if ($type !== 'submitted_form') {
            $out['refusal'] = 'item_type';
            return $out;
        }

        $id = is_scalar($item_id) ? (int) $item_id : 0;
        $record_id = is_scalar($record_id) ? (int) $record_id : 0;

        if (($id <= 0) || ($record_id !== $id) || !$record_visible) {
            $out['refusal'] = 'record';
            return $out;
        }

        $out['accept'] = true;
        $out['item_type'] = 'submitted_form';
        $out['item_id'] = $record_id;
        return $out;
    }

    // A type that is no value (item_type[]=) names no thread. A missing field
    // (null) is the page itself, as before.
    $type_is_value = is_scalar($item_type) || ($item_type === null);

    if ($type_is_value && ($type === '')) {
        $out['accept'] = true;
        return $out;
    }

    if (!$type_is_value || !in_array($type, pg_comment_classic_item_types($page_type), true)) {
        $out['refusal'] = 'page_type';
        return $out;
    }

    $id = is_scalar($item_id) ? (int) $item_id : 0;

    if (($id <= 0) || !$item_shown) {
        $out['refusal'] = 'item';
        return $out;
    }

    $out['accept'] = true;
    $out['item_type'] = $type;
    $out['item_id'] = $id;
    return $out;
}

/**
 * Whether the classic page $page_id shows this product, product group or
 * calendar event, by the rule get_page_content.php uses to pick the item of
 * its comment block. The caller asks only for an item type the page type
 * names (pg_comment_classic_item_types()).
 *
 * - A product or product group: any that exists. A catalog or catalog detail
 *   page finds its item by the address name in the URL, with no tie to the
 *   page's own product group. Under a disabled item ("not on sale") the
 *   block keeps the comments and leaves the form out
 *   (pg_comment_catalog_item_state()).
 * - A calendar event: one that exists, is published and sits in a calendar
 *   this calendar event view page takes (calendar_event_views_calendars_xref).
 *   For any other event get_calendar_event_view_screen_content() ends the
 *   request with an error page before the comments are drawn.
 *
 * No page, no id or another item type answers false without a query. A
 * failed query ends the request with an error page (db_value()), as
 * add_comment.php's own queries do.
 *
 * @param mixed $page_id
 * @param mixed $item_type
 * @param mixed $item_id
 * @return bool
 */
function pg_comment_classic_item_shown($page_id, $item_type, $item_id)
{
    $pid = is_scalar($page_id) ? (int) $page_id : 0;
    $type = is_scalar($item_type) ? (string) $item_type : '';
    $id = is_scalar($item_id) ? (int) $item_id : 0;

    if (($pid <= 0) || ($id <= 0)) {
        return false;
    }

    switch ($type) {
        case 'product':
            $sql = "SELECT COUNT(*) FROM products WHERE id = '" . $id . "'";
            break;

        case 'product_group':
            $sql = "SELECT COUNT(*) FROM product_groups WHERE id = '" . $id . "'";
            break;

        case 'calendar_event':
            $sql =
                "SELECT COUNT(*)
                FROM calendar_events
                INNER JOIN calendar_events_calendars_xref ON calendar_events_calendars_xref.calendar_event_id = calendar_events.id
                INNER JOIN calendar_event_views_calendars_xref ON calendar_event_views_calendars_xref.calendar_id = calendar_events_calendars_xref.calendar_id
                WHERE
                    (calendar_events.id = '" . $id . "')
                    AND (calendar_events.published != '0')
                    AND (calendar_event_views_calendars_xref.page_id = '" . $pid . "')";
            break;

        default:
            return false;
    }

    return ((int) db_page_value($sql) > 0);
}

/**
 * Whether the product or product group a catalog or catalog detail page is
 * drawn for can be commented on: '' when it can, 'missing' when the address
 * names nothing in the shop, 'off' when the item is switched off. The page
 * answers 404 or 410 for the last two, so its comment block offers no form.
 *
 * An item id of 0 is the page opened without an item: its own thread, ''.
 *
 * @param mixed    $item_type 'product' or 'product_group'
 * @param mixed    $item_id   '' when the address found nothing
 * @param callable $fetch     runs a SELECT and returns its rows (db_items)
 * @return string
 */
function pg_comment_catalog_item_state($item_type, $item_id, $fetch = 'db_items')
{
    $tables = array('product' => 'products', 'product_group' => 'product_groups');

    if (!is_scalar($item_id) || ((string) $item_id === '')) {
        return 'missing';
    }

    $id = (int) $item_id;

    if (($id <= 0) || !is_string($item_type) || !isset($tables[$item_type])) {
        return '';
    }

    $rows = call_user_func($fetch, "SELECT enabled FROM " . $tables[$item_type] . " WHERE id = '" . $id . "'");

    if (!is_array($rows) || !isset($rows[0]['enabled'])) {
        return 'missing';
    }

    return ((int) $rows[0]['enabled'] === 1) ? '' : 'off';
}

/**
 * The thread a comment posted to $page_id may join: pg_comment_thread_decision()
 * over the page's record view widget and the posted item.
 *
 * A page other than a legacy form item view is asked for its form_item_view
 * widget (pg_sw_record_comment_context()), with the posted id: the widget
 * looks the record up in its own custom form only and applies its access
 * setting and record filters, with no e-mail exception. A page without one
 * that was posted an item of a type its comment block names is asked whether
 * it shows that item (pg_comment_classic_item_shown()).
 *
 * Returns the decision plus 'record': the widget's context (null when the
 * page carries no such widget). add_comment.php treats a page with an
 * accepted record as a form item view page. A record a legacy form item view
 * page keeps from this visitor (pg_classic_record_hidden()) is refused as
 * 'missing': the callers answer it as a record that is not there.
 *
 * @param int|string $page_id
 * @param mixed      $page_type the page row's page_type
 * @param mixed      $item_type posted
 * @param mixed      $item_id   posted
 * @return array
 */
function pg_comment_thread_verify($page_id, $page_type, $item_type, $item_id)
{
    $record = null;

    if (!is_scalar($page_type) || ((string) $page_type !== 'form item view')) {
        $record = pg_sw_record_comment_context((int) $page_id, is_scalar($item_id) ? (int) $item_id : 0);
    }

    // A designed page that shows one product takes that product's thread,
    // as a catalog detail page does.
    if ($record === null) {
        $page_type = pg_comment_thread_page_type($page_id, $page_type);
    }

    $record_id = 0;

    if (($record !== null) && is_array($record['form']) && !empty($record['form']['id'])) {
        $record_id = (int) $record['form']['id'];
    }

    $item_shown = false;

    if (
        ($record === null)
        && is_scalar($item_type)
        && in_array((string) $item_type, pg_comment_classic_item_types($page_type), true)
    ) {
        $item_shown = pg_comment_classic_item_shown($page_id, $item_type, $item_id);
    }

    $decision = pg_comment_thread_decision(
        $page_type,
        $record !== null,
        $item_type,
        $item_id,
        $record_id,
        ($record !== null) && !empty($record['visible']),
        $item_shown
    );

    $decision['record'] = $record;

    if ($decision['accept'] && is_scalar($page_type) && ((string) $page_type === 'form item view')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_record_shown.php');

        if (pg_classic_record_hidden($page_id, $item_id)) {
            $decision['accept'] = false;
            $decision['refusal'] = 'missing';
        }
    }

    return $decision;
}

/**
 * The item thread a catalog, catalog detail or calendar event view page shows
 * for the address it is drawn for, by the rule the classic comments block of
 * get_page_content.php picks its item. Pure: pg_comment_address_item_facts()
 * reads the facts.
 *
 * Facts:
 * - 'address_item': null when the address has no '/' after the page name,
 *   else array('id' => ..., 'type' => 'product'|'product group'|'') as
 *   get_catalog_item_from_url() gives it ('' and an empty id: nothing found).
 * - 'catalog_group_id': a catalog page's own product group (0 for none).
 * - 'top_group_id': the top-level product group, read only when a catalog
 *   page has neither.
 * - 'event_id': the event the sender of the render names (the search index's
 *   'calendar_event_id'), null when none.
 * - 'get_id': ?id= of the address.
 * - 'product_view': the page is a designed page showing one product
 *   (pg_comment_thread_page_type()), read as 'catalog detail'.
 * - 'pid': ?pid= of the address, read for such a page only.
 *
 * - 'catalog': the product group the address names, else the page's own,
 *   else the top-level one. An address naming a product or nothing names no
 *   thread: the classic block posts such an id as a product group there.
 * - 'catalog detail': the product or product group the address names; with
 *   no '/' the page's own thread ('' and 0); an address naming nothing (the
 *   not-found screen) no thread. A designed product page ('product_view')
 *   with no '/' shows the product ?pid= names, as its catalog_item_view
 *   widget does, else nothing: no thread.
 * - 'calendar event view': the event the sender names, else ?id=; without
 *   one the page's own thread. A recurrence (?recurrence_number=) shows the
 *   same event, so it shares the thread, as on the classic block. An id
 *   that is not a whole number above 0 names no thread.
 *
 * Returns array('item_type' => string, 'item_id' => int), or null when the
 * address names no thread (the widget then prints nothing). Any other page
 * type returns null too: it has no item in its address.
 *
 * @param mixed $page_type the page row's page_type
 * @param mixed $facts     see above
 * @return array|null
 */
function pg_comment_address_item($page_type, $facts)
{
    $facts = is_array($facts) ? $facts : array();
    $int = function ($key) use ($facts) {
        $value = isset($facts[$key]) ? $facts[$key] : null;
        return (is_scalar($value) && !is_bool($value) && preg_match('/^\s*[0-9]+\s*$/', (string) $value)) ? (int) $value : 0;
    };
    $page_itself = array('item_type' => '', 'item_id' => 0);
    $address = (isset($facts['address_item']) && is_array($facts['address_item'])) ? $facts['address_item'] : null;
    $address_id = 0;
    $address_type = '';

    if ($address !== null) {
        $address_id = (isset($address['id']) && is_scalar($address['id']) && preg_match('/^[0-9]+$/', (string) $address['id'])) ? (int) $address['id'] : 0;
        $address_type = (isset($address['type']) && is_string($address['type'])) ? $address['type'] : '';
    }

    switch (is_string($page_type) ? $page_type : '') {
        case 'catalog':
            if ($address !== null) {
                return (($address_type === 'product group') && ($address_id > 0))
                    ? array('item_type' => 'product_group', 'item_id' => $address_id)
                    : null;
            }

            $group_id = ($int('catalog_group_id') > 0) ? $int('catalog_group_id') : $int('top_group_id');

            return ($group_id > 0) ? array('item_type' => 'product_group', 'item_id' => $group_id) : null;

        case 'catalog detail':
            if (($address === null) && !empty($facts['product_view'])) {
                return ($int('pid') > 0) ? array('item_type' => 'product', 'item_id' => $int('pid')) : null;
            }

            if ($address === null) {
                return $page_itself;
            }

            if ($address_id <= 0) {
                return null;
            }

            if ($address_type === 'product group') {
                return array('item_type' => 'product_group', 'item_id' => $address_id);
            }

            return ($address_type === 'product') ? array('item_type' => 'product', 'item_id' => $address_id) : null;

        case 'calendar event view':
            $named = array_key_exists('event_id', $facts) && ($facts['event_id'] !== null);
            $raw = $named ? $facts['event_id'] : (isset($facts['get_id']) ? $facts['get_id'] : null);

            if (!$named && (!is_scalar($raw) || empty($raw))) {
                return $page_itself;
            }

            $id = $int($named ? 'event_id' : 'get_id');

            return ($id > 0) ? array('item_type' => 'calendar_event', 'item_id' => $id) : null;
    }

    return null;
}

/**
 * The facts pg_comment_address_item() decides from, read for the page
 * $page_id drawn for this request's address: the catalog item of the
 * address (get_catalog_item_from_url(), cached per request), a catalog
 * page's own product group and, only when it has none, the top-level group,
 * the event the render's sender names ($ctx 'calendar_event_id', as
 * pg_sw_render_context() carries the search index's dynamic properties) and
 * ?id=. A page type with no item in its address reads nothing. A designed
 * product page ($product_view, read as 'catalog detail') adds ?pid=.
 *
 * @param int   $page_id
 * @param mixed $page_type
 * @param mixed $ctx pg_sw_render_context()
 * @param bool  $product_view
 * @return array
 */
function pg_comment_address_item_facts($page_id, $page_type, $ctx, $product_view = false)
{
    $page_type = is_string($page_type) ? $page_type : '';
    $ctx = is_array($ctx) ? $ctx : array();
    $facts = array('address_item' => null, 'catalog_group_id' => 0, 'top_group_id' => 0, 'event_id' => null, 'get_id' => null,
        'product_view' => (bool) $product_view, 'pid' => null);

    if ($product_view && isset($_GET['pid'])) {
        $facts['pid'] = $_GET['pid'];
    }

    if (($page_type === 'catalog') || ($page_type === 'catalog detail')) {
        $page_param = isset($_GET['page']) ? $_GET['page'] : null;

        if (is_string($page_param) && (mb_strpos($page_param, '/') !== false)) {
            $item = get_catalog_item_from_url();
            $facts['address_item'] = array(
                'id' => (is_array($item) && isset($item['id'])) ? $item['id'] : '',
                'type' => (is_array($item) && isset($item['type'])) ? $item['type'] : '',
            );
        } elseif ($page_type === 'catalog') {
            $properties = get_page_type_properties((int) $page_id, 'catalog');
            $facts['catalog_group_id'] = (is_array($properties) && isset($properties['product_group_id'])) ? $properties['product_group_id'] : 0;

            if ((int) $facts['catalog_group_id'] <= 0) {
                $facts['top_group_id'] = db_value("SELECT id FROM product_groups WHERE parent_id = '0'");
            }
        }
    } elseif ($page_type === 'calendar event view') {
        $facts['event_id'] = isset($ctx['calendar_event_id']) ? $ctx['calendar_event_id'] : null;
        $facts['get_id'] = isset($_GET['id']) ? $_GET['id'] : null;
    }

    return $facts;
}

/**
 * The name a product, product group or calendar event goes by on the site,
 * from its row, as raw text. Pure.
 *
 * A product or group: the title a visitor reads (its short description as
 * text, the catalog's "Name"), else its name (for a product the SKU). An
 * event: its name. Any other thread, or no row: ''.
 *
 * @param mixed $item_type comments.item_type
 * @param mixed $row       the item's row: short_description and name
 * @return string
 */
function pg_comment_item_label($item_type, $row)
{
    if (!is_array($row) || !in_array($item_type, array('product', 'product_group', 'calendar_event'), true)) {
        return '';
    }

    $text = function ($key) use ($row) {
        return (isset($row[$key]) && is_scalar($row[$key])) ? (string) $row[$key] : '';
    };

    if ($item_type !== 'calendar_event') {
        $title = pg_sw_item_text($text('short_description'));

        if ($title !== '') {
            return $title;
        }
    }

    return trim(preg_replace('~[\s\x{00A0}]+~u', ' ', $text('name')));
}

/**
 * The name of the product, product group or calendar event a thread is
 * about (pg_comment_item_label()), '' for a page or record thread or an item
 * that is gone. Read once per item and request.
 *
 * @param mixed $item_type comments.item_type
 * @param mixed $item_id   comments.item_id
 * @return string
 */
function pg_comment_item_name($item_type, $item_id)
{
    static $names = array();

    $tables = array('product' => 'products', 'product_group' => 'product_groups', 'calendar_event' => 'calendar_events');
    $item_type = is_string($item_type) ? $item_type : '';
    $item_id = (is_scalar($item_id) && !is_bool($item_id)) ? (int) $item_id : 0;

    if (!isset($tables[$item_type]) || ($item_id <= 0)) {
        return '';
    }

    $key = $item_type . ':' . $item_id;

    if (!isset($names[$key])) {
        $columns = ($item_type === 'calendar_event') ? 'name' : 'name, short_description';
        $row = db_item("SELECT " . $columns . " FROM " . $tables[$item_type] . " WHERE id = '" . $item_id . "' LIMIT 1");
        $names[$key] = pg_comment_item_label($item_type, $row);
    }

    return $names[$key];
}

// Moderation of a stored comment: which form record it belongs to, and that
// record's counters.
//
// The stored row is enough to tell. add_comment.php stores item type
// 'submitted_form' only on a page that shows records: a legacy form item view
// page, or a page whose form_item_view widget shows the record
// (pg_comment_thread_verify() above). Such a designed page has page type
// 'standard', so moderation must not decide from the page type, or a designed
// record page keeps a stale comment count and its record's submitter is never
// mailed when a held comment is approved.

/**
 * The id of the form record a stored comment is about, or 0 when it is about
 * a page, product, product group or calendar event. Pure.
 *
 * @param mixed $item_type comments.item_type
 * @param mixed $item_id   comments.item_id
 * @return int
 */
function pg_comment_record_id($item_type, $item_id)
{
    if (!is_scalar($item_type) || ((string) $item_type !== 'submitted_form') || !is_scalar($item_id)) {
        return 0;
    }

    $id = (int) $item_id;

    return ($id > 0) ? $id : 0;
}

/**
 * Whether a comment's first publish mails the submitter of the form record it
 * is about (send_comment_email_to_custom_form_submitter()). Pure.
 *
 * True when the comment is about a form record, the page has a submitter
 * e-mail page, and someone other than the submitter wrote the comment: nobody
 * is mailed about their own comment. 0 is anonymous on both sides, and two
 * anonymous people are not the same person. add_comment.php applies the same
 * writer rule to the visitor who posts. A form staff filled in for a customer
 * carries the staff member's id, so their answer is due to the customer
 * ($filled_for_other, pg_comment_form_filled_for_other()).
 *
 * @param mixed $item_type               comments.item_type
 * @param mixed $item_id                 comments.item_id
 * @param mixed $submitter_email_page_id page.comments_submitter_email_page_id
 * @param mixed $writer_user_id          comments.created_user_id
 * @param mixed $submitter_user_id       forms.user_id of the record
 * @param bool  $filled_for_other        the writer filled the form in for somebody else
 * @return bool
 */
function pg_comment_submitter_mail_due($item_type, $item_id, $submitter_email_page_id, $writer_user_id, $submitter_user_id, $filled_for_other = false)
{
    if (pg_comment_record_id($item_type, $item_id) <= 0) {
        return false;
    }

    if ((is_scalar($submitter_email_page_id) ? (int) $submitter_email_page_id : 0) <= 0) {
        return false;
    }

    $writer = is_scalar($writer_user_id) ? (int) $writer_user_id : 0;
    $submitter = is_scalar($submitter_user_id) ? (int) $submitter_user_id : 0;

    return $filled_for_other || !(($writer > 0) && ($writer === $submitter));
}

/**
 * Whether a page mails its comments to somebody who may not open it: its
 * folder is not public and it has a submitter e-mail page. The help beside
 * the setting and the line in the comment box are drawn from it. Pure.
 *
 * @param mixed $access                  get_access_control_type() of the page's folder
 * @param mixed $submitter_email_page_id page.comments_submitter_email_page_id
 * @return bool
 */
function pg_comment_mails_past_access($access, $submitter_email_page_id)
{
    return !in_array((string) $access, array('', 'public'), true)
        && ((is_scalar($submitter_email_page_id) ? (int) $submitter_email_page_id : 0) > 0);
}

/**
 * Logs a failed query of the counter rebuild. error_log() is disabled on some
 * hosts, so it is asked for first.
 */
function _pg_comment_db_failed()
{
    if (function_exists('error_log')) {
        error_log('Pinegrap: query failed: ' . mysqli_error(db::$con));
    }
}

/**
 * The first column of the first row of $sql as an integer (0 for no row or
 * NULL), or null when the query failed.
 *
 * @param string $sql
 * @param array  $params db_q() values of the ? in $sql
 * @return int|null
 */
function _pg_comment_db_int($sql, array $params = array())
{
    $result = db_q($sql, $params);

    if (!($result instanceof mysqli_result)) {
        _pg_comment_db_failed();
        return null;
    }

    $row = mysqli_fetch_row($result);
    mysqli_free_result($result);

    return (is_array($row) && ($row[0] !== null)) ? (int) $row[0] : 0;
}

/**
 * Rebuilds the submitted_form_info row of a form record on the page its
 * comment was written on, after a comment was published, held, scheduled,
 * edited or deleted. Does nothing for a comment that is not about a form
 * record.
 *
 * The form lists read number_of_comments and newest_comment_id from this row
 * (sorting by comment count, the ^^newest_comment^^ tokens, the newest
 * activity date), and so do the subjects of the comment e-mails, so the
 * callers rebuild it before they mail.
 *
 * The row is changed in place and number_of_views is never written, so
 * neither a request cut off between two statements nor a visitor counted
 * meanwhile (pg_sfv_count_view()) loses views. Only a record without a row,
 * or with more than one (the table has no unique key), takes the view
 * counter's named lock: two requests at once then add one row, and
 * duplicates go one at a time, the lowest views first, by a statement that
 * itself asks that another row is left.
 *
 * A failed query is logged and answers false: a failed read writes nothing,
 * so the old counters stay. It uses db_q() rather than db(), whose failure
 * prints an HTML error screen, also inside the API and MCP (the same choice
 * as pg_sfv_count_view()).
 *
 * @param mixed $page_id   comments.page_id
 * @param mixed $item_type comments.item_type
 * @param mixed $item_id   comments.item_id
 * @return bool true when the row was rebuilt
 */
function pg_comment_refresh_record_info($page_id, $item_type, $item_id)
{
    $pid = is_scalar($page_id) ? (int) $page_id : 0;
    $rid = pg_comment_record_id($item_type, $item_id);

    // class_exists() first: isset() on a static property of a class that is
    // not declared yet throws. db_connect() declares the class.
    if (($pid <= 0) || ($rid <= 0) || !class_exists('db') || !isset(db::$con) || !db::$con) {
        return false;
    }

    $pair = "(submitted_form_id = ?) AND (page_id = ?)";
    $pair_values = array((string) $rid, (string) $pid);
    $published = "(page_id = ?) AND (item_id = ?) AND (item_type = 'submitted_form') AND (published = '1')";
    $published_values = array((string) $pid, (string) $rid);

    $count = _pg_comment_db_int("SELECT COUNT(*) FROM comments WHERE " . $published, $published_values);

    if ($count === null) {
        return false;
    }

    $newest = 0;

    if ($count > 0) {
        $newest = _pg_comment_db_int("SELECT id FROM comments WHERE " . $published . " ORDER BY created_timestamp DESC, id DESC LIMIT 1", $published_values);

        if ($newest === null) {
            return false;
        }
    }

    $update = "UPDATE submitted_form_info SET number_of_comments = ?, newest_comment_id = ? WHERE " . $pair;
    $update_values = array_merge(array((string) $count, (string) $newest), $pair_values);
    $rows_sql = "SELECT COUNT(*) FROM submitted_form_info WHERE " . $pair;

    if (!db_q($update, $update_values)) {
        _pg_comment_db_failed();
        return false;
    }

    // Counted, not read from the affected rows: MySQL answers 0 there for a
    // row that already held these values.
    $rows = _pg_comment_db_int($rows_sql, $pair_values);

    if (($rows === null) || ($rows === 1)) {
        return ($rows === 1);
    }

    // 1 taken, 0 timed out, -1 no lock service on this server.
    $lock = array('pg_sfi_' . $rid . '_' . $pid);
    $locked = _pg_comment_db_int("SELECT COALESCE(GET_LOCK(?, 1), -1)", $lock);

    // Again: another request may have added or removed rows meanwhile.
    $done = (bool) db_q($update, $update_values);
    $rows = $done ? _pg_comment_db_int($rows_sql, $pair_values) : null;

    if ($rows === null) {
        $done = false;
    } elseif ($rows === 0) {
        // Without the lock's answer the row may be on its way from the
        // request that holds it, so none is added beside it.
        $done = ($locked !== 0) && db_q("INSERT INTO submitted_form_info (submitted_form_id, page_id, number_of_comments, newest_comment_id)
            VALUES (?, ?, ?, ?)", array_merge($pair_values, array((string) $count, (string) $newest)));
    } elseif ($locked === 1) {
        // The derived table is read before the row is deleted.
        $delete = "DELETE FROM submitted_form_info WHERE " . $pair . "
            AND ((SELECT pair_rows.total FROM (SELECT COUNT(*) AS total FROM submitted_form_info WHERE " . $pair . ") AS pair_rows) > 1)
            ORDER BY number_of_views LIMIT 1";

        for (; $done && ($rows > 1); $rows--) {
            $done = (bool) db_q($delete, array_merge($pair_values, $pair_values));
        }
    }

    if (!$done) {
        _pg_comment_db_failed();
    }

    if ($locked === 1) {
        db_q("SELECT RELEASE_LOCK(?)", $lock);
    }

    return $done;
}

/**
 * Deletes the panel notifications of every comment written on a page, with
 * every person's read marks of them (pg_notification_delete_for_record()), run by
 * each path that deletes a page (Edit Page, the Pages list, the Recycle Bin)
 * just before the page's comments go. Without it a notification outlived its
 * comment: no page folder stood behind it, so Manager and above still saw
 * "There is a new  exist." in the bell, its label empty, and its link opened
 * edit_comment.php with no id.
 *
 * A failed query is logged and answers false; the page delete goes on.
 *
 * @param mixed $page_id page.page_id
 * @return bool
 */
function pg_comment_delete_page_notifications($page_id)
{
    $pid = is_scalar($page_id) ? (int) $page_id : 0;

    if ($pid <= 0) {
        return false;
    }

    $result = db_q("SELECT id FROM comments WHERE page_id = ?", array((string) $pid));

    if (!($result instanceof mysqli_result)) {
        _pg_comment_db_failed();
        return false;
    }

    $ids = array();

    while ($row = mysqli_fetch_row($result)) {
        $ids[] = (int) $row[0];
    }

    mysqli_free_result($result);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');

    // The rows and every person's read marks of them: the comments' rows and
    // the page's own "content change waiting" rows.
    if ($ids) {
        pg_notification_delete_for_record('comment_id', $ids);
    }

    pg_notification_delete_for_record('page', $pid);

    return true;
}

/**
 * Removes what hangs off a form record that is being deleted: its comments
 * (on every page they were written on) with their notifications and the
 * attachment files no other comment shares, its watchers, its "allow new
 * comments" setting and its submitted_form_info counters. Called by every
 * path that deletes a submitted form, beside pg_signature_delete() and
 * pg_sfv_delete_views(): no foreign key ties these rows to forms, so without
 * it the comments stayed in the panel's comment list with no page or record
 * behind them.
 *
 * A failed query is logged and the remaining statements still run, so one
 * failure does not leave more behind than needed.
 *
 * @param mixed $form_id forms.id
 * @return string[] names of the attachment files that were deleted
 */
function pg_comment_delete_record_thread($form_id)
{
    $rid = pg_comment_record_id('submitted_form', $form_id);

    if (($rid <= 0) || !class_exists('db') || !isset(db::$con) || !db::$con) {
        return array();
    }

    $thread = "(item_type = 'submitted_form') AND (item_id = ?)";
    $id = array((string) $rid);
    $deleted = array();

    $result = db_q(
        "SELECT DISTINCT files.id, files.name
        FROM comments
        INNER JOIN files ON files.id = comments.file_id
        WHERE (comments.item_type = 'submitted_form') AND (comments.item_id = ?)",
        $id);

    if ($result instanceof mysqli_result) {
        $files = array();

        while ($row = mysqli_fetch_assoc($result)) {
            $files[] = $row;
        }

        mysqli_free_result($result);

        foreach ($files as $file) {
            // A duplicated page copies its comments with the same file_id,
            // so the file stays while a comment outside this thread uses it.
            $shared = _pg_comment_db_int(
                "SELECT COUNT(*) FROM comments
                WHERE (file_id = ?) AND NOT ((item_type = 'submitted_form') AND (item_id = ?))",
                array((string) $file['id'], (string) $rid));

            if ($shared !== 0) {
                continue;
            }

            if (db_q("DELETE FROM files WHERE id = ?", array((string) $file['id']))) {
                if (defined('FILE_DIRECTORY_PATH') && ((string) $file['name'] !== '')) {
                    @unlink(FILE_DIRECTORY_PATH . '/' . basename((string) $file['name']));
                }

                pg_image_derivative_forget(array($file['id']));

                $deleted[] = (string) $file['name'];
            } else {
                _pg_comment_db_failed();
            }
        }
    } else {
        _pg_comment_db_failed();
    }

    if (!pg_comment_likes_forget_comments($thread, $id)) {
        _pg_comment_db_failed();
    }

    // The thread's bell rows and their read marks, read while its comments
    // are there.
    $result = db_q("SELECT id FROM comments WHERE " . $thread, $id);

    if ($result instanceof mysqli_result) {
        $comment_ids = array();

        while ($row = mysqli_fetch_row($result)) {
            $comment_ids[] = (int) $row[0];
        }

        mysqli_free_result($result);

        if ($comment_ids) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
            pg_notification_delete_for_record('comment_id', $comment_ids);
        }
    } else {
        _pg_comment_db_failed();
    }

    $statements = array(
        "DELETE FROM comments WHERE " . $thread,
        "DELETE FROM watchers WHERE " . $thread,
        "DELETE FROM allow_new_comments_for_items WHERE " . $thread,
    );

    foreach ($statements as $sql) {
        if (!db_q($sql, $id)) {
            _pg_comment_db_failed();
        }
    }

    if (!db_q("DELETE FROM submitted_form_info WHERE submitted_form_id = ?", $id)) {
        _pg_comment_db_failed();
    }

    return $deleted;
}

// The name a comment is stored under. Who may type one is decided by the
// comment form (get_page_content.php) and add_comment.php alike: a visitor
// who is not signed in, staff (role < 3), a member with edit rights on the
// page's folder and the record's form editor. Every other signed-in member
// gets the name below; the form shows it and add_comment.php stores it, both
// asking about the comment's own page.

/**
 * Whether the comment form is drawn for a signed-in member: a session user
 * name and that user's row as validate_user() gives it. A session whose user
 * row was not read is drawn as a visitor's. Pure.
 *
 * @param bool  $session_user whether the session carries a user name
 * @param mixed $user         the row of validate_user(), or null
 * @return bool
 */
function pg_comment_form_signed_in($session_user, $user)
{
    return $session_user && is_array($user) && isset($user['id']) && (string)$user['id'] !== '';
}

// Whether the comments of a page name their members as a page of a visual
// design does. A shop page converted from its classic layout names them as the
// classic page did.
function pg_comment_page_designed($page_id)
{
    if (!pg_sw_page_is_visual($page_id)) {
        return false;
    }

    foreach (pg_sw_page_widgets($page_id) as $widget) {
        if (!empty($widget['cfg']['classic_page'])) {
            return false;
        }
    }

    return true;
}

/**
 * The name a signed-in member who may not type one comments under. Pure.
 *
 * On a page of a visual design ($designed, pg_comment_page_designed()) it is the
 * account contact's display name (pg_contact_display_name()), else
 * lang('Member'); on any other page the login username. With the page's name
 * select on ($select), the posted name_type picks one of
 * pg_comment_name_choices(); a value the select does not offer this member
 * (empty, unknown, not a string, or an option whose names are missing)
 * counts as no choice and gives the name above.
 *
 * The result is cut to 100 characters, the size of comments.name.
 *
 * @param mixed $username  the login username
 * @param mixed $contact   the account's contact: first_name, last_name and
 *                         nickname (pg_comment_member_contact())
 * @param bool  $designed  whether the comment's page is a page of a visual design
 * @param bool  $select    whether the page lets the member choose the name
 * @param mixed $name_type the posted choice
 * @return string
 */
function pg_comment_member_name($username, $contact, $designed, $select = false, $name_type = '')
{
    if ($select) {
        $choices = pg_comment_name_choices($username, $contact, $designed);
        $type = is_scalar($name_type) ? (string) $name_type : '';

        if (($type !== '') && array_key_exists($type, $choices)) {
            return $choices[$type];
        }
    }

    if ($designed) {
        $contact = is_array($contact) ? $contact : array();
        $name = pg_contact_display_name($contact['first_name'] ?? '', $contact['last_name'] ?? '', $contact['nickname'] ?? '');

        if ($name === '') {
            $name = lang('Member');
        }
    } else {
        $name = is_scalar($username) ? (string) $username : '';
    }

    return mb_substr($name, 0, 100, 'UTF-8');
}

/**
 * Whether a thread is a customer's conversation: the comments of a form
 * record on a page only its sender may open. A blog post or a topic is a form
 * record too, but its page is open to others. Pure.
 *
 * @param mixed $item_type          comments.item_type
 * @param mixed $record             the designed page's record
 *                                  (pg_sw_record_comment_context()), null on
 *                                  a classic Form Item View page
 * @param mixed $submitter_security form_item_view_pages.submitter_security,
 *                                  read for a classic page only
 * @return bool
 */
function pg_comment_is_conversation($item_type, $record, $submitter_security)
{
    if ($item_type !== 'submitted_form') {
        return false;
    }

    if (is_array($record)) {
        return (($record['access_control'] ?? '') === 'submitter_only');
    }

    return ((int) $submitter_security === 1);
}

/**
 * Whether a comment left without a name is signed with the site's name:
 * staff's answer in a customer's conversation. Whoever may type a name and is
 * signed in answers for the site, unless the record is their own. Pure.
 *
 * @param bool   $conversation      pg_comment_is_conversation()
 * @param string $name_mode         pg_comments_widget_name_mode()
 * @param mixed  $writer_user_id    0 or null for a guest
 * @param mixed  $submitter_user_id forms.user_id, 0 or null for a guest
 * @return bool
 */
function pg_comment_signed_by_site($conversation, $name_mode, $writer_user_id, $submitter_user_id)
{
    return $conversation
        && ($name_mode === 'typed')
        && ((int) $writer_user_id > 0)
        && ((int) $writer_user_id !== (int) $submitter_user_id);
}

/**
 * The account a record's conversation is with, as pg_comment_signed_by_site()
 * asks it: forms.user_id, and 0 when that account is the writer's own and
 * filled the form in for somebody else (pg_comment_form_filled_for_other()),
 * as staff do who take a request at the counter.
 *
 * @param mixed $form_id           forms.id
 * @param mixed $submitter_user_id forms.user_id
 * @param mixed $writer_user_id    0 or null for a guest
 * @return int
 */
function pg_comment_conversation_sender($form_id, $submitter_user_id, $writer_user_id)
{
    $own = ((int) $writer_user_id > 0) && ((int) $writer_user_id === (int) $submitter_user_id);

    return ($own && pg_comment_form_filled_for_other((int) $form_id, (int) $writer_user_id)) ? 0 : (int) $submitter_user_id;
}

/**
 * The site's name as a comment carries it: the organization name (Site
 * Settings), else the host, cut to the size of comments.name. Pure.
 *
 * @param mixed $organization ORGANIZATION_NAME
 * @param mixed $host         HOSTNAME_SETTING
 * @return string
 */
function pg_comment_site_name($organization, $host)
{
    $name = trim((string) $organization);

    return mb_substr(($name !== '') ? $name : trim((string) $host), 0, 100, 'UTF-8');
}

/**
 * The name given to a comment, or the site's name for staff's answer left
 * without one (pg_comment_signed_by_site()). Pure.
 *
 * @param mixed  $name
 * @param bool   $by_site
 * @param string $site_name pg_comment_site_name()
 * @return string
 */
function pg_comment_answer_name($name, $by_site, $site_name)
{
    $name = (string) $name;

    return ($by_site && (trim($name) === '')) ? $site_name : $name;
}

/**
 * What the empty name field of staff's answer says.
 *
 * @return string Plain text.
 */
function pg_comment_name_hint()
{
    return lang(array('string' => 'If left empty: {var:1}', 'vars' => pg_comment_site_name(ORGANIZATION_NAME, HOSTNAME_SETTING)));
}

/**
 * A comment's name as the panel and the site show it: the literal 'Anonymous' the name
 * choice stores, or no name at all, reads in the panel language.
 *
 * @param mixed $name comments.name
 * @return string Plain text.
 */
function pg_comment_display_name($name)
{
    $name = (string) $name;

    return (($name === '') || ($name === 'Anonymous')) ? lang('Anonymous') : $name;
}

/**
 * A comment's name as the Comments list prints it: cut to 40 characters with
 * the whole name in the title, so one long name (a visitor's field of up to
 * 100 characters, in a cell that does not wrap) cannot widen the column for
 * every row. HTML, escaped.
 *
 * @param mixed $name comments.name
 * @return string
 */
function pg_comment_list_name($name)
{
    $name = pg_comment_display_name($name);

    if (mb_strlen($name, 'UTF-8') <= 40) {
        return h($name);
    }

    return '<span title="' . h($name) . '">' . h(rtrim(mb_substr($name, 0, 40, 'UTF-8')) . '…') . '</span>';
}

/**
 * A posted star rating as comments.rating stores it: one to five, or 0 for
 * none. Anything else (out of range, not a number, an array) is none, so a
 * forged value never lands in the column, where pg_review_rating_sql() would
 * silently leave the review out of the product's rating. Pure.
 *
 * @param mixed $value the posted rating
 * @return int 0-5
 */
function pg_comment_rating_value($value)
{
    if (!is_scalar($value) || !preg_match('/^\s*[0-9]+\s*$/', (string) $value)) {
        return 0;
    }

    $rating = (int) $value;

    return (($rating >= 1) && ($rating <= 5)) ? $rating : 0;
}

/**
 * The query that works out star ratings: one row an item, with the average
 * of its stars and how many ratings it is of. Every average the product shows
 * or sorts by is read from it. The comments counted are the caller's
 * condition; a comment without one to five stars is never one of them.
 *
 * With $one_each a person's newest rating of an item stands alone for them.
 * A comment written without an account names nobody, so each is one of its
 * own. The newest is found in the grouping (its time, its id, then the stars
 * as the last character), so a thread of thousands is read once.
 *
 * @param string $where    condition on `comments`
 * @param bool   $one_each count only a member's newest rating of an item
 * @return string columns item_id, average, number
 */
function pg_comment_ratings_sql($where, $one_each)
{
    $where = '(' . $where . ') AND (comments.rating BETWEEN 1 AND 5)';

    if (!$one_each) {
        return "SELECT comments.item_id, AVG(comments.rating) AS average, COUNT(*) AS number
            FROM comments
            WHERE " . $where . "
            GROUP BY comments.item_id";
    }

    return "SELECT newest.item_id, AVG(RIGHT(newest.rated, 1)) AS average, COUNT(*) AS number
        FROM (
            SELECT comments.item_id,
                MAX(CONCAT(LPAD(comments.created_timestamp, 10, '0'), LPAD(comments.id, 10, '0'), comments.rating)) AS rated
            FROM comments
            WHERE " . $where . "
            GROUP BY comments.item_id, comments.created_user_id, IF(comments.created_user_id > 0, 0, comments.id)
        ) AS newest
        GROUP BY newest.item_id";
}

/**
 * The star rating of a form's records on the page that shows one of them:
 * published comments, a member's newest rating of a record counting alone.
 *
 * @param int $page_id the record page
 * @return string pg_comment_ratings_sql()
 */
function pg_comment_record_ratings_sql($page_id)
{
    return pg_comment_ratings_sql("(comments.page_id = '" . (int) $page_id . "')
                AND (comments.item_type = 'submitted_form')
                AND (comments.published = '1')", true);
}

/**
 * The names the comment form's name select offers a signed-in member, as
 * value => stored name, in the order of the select. Pure; free of HTML (the
 * caller escapes the labels).
 *
 * - username: the name the member gets without a choice
 *   (pg_comment_member_name()): on a page of a visual design the contact's
 *   display name, else lang('Member'); elsewhere the login username.
 * - first_name: only when the contact has a first name.
 * - first_name_last_initial, first_initial_last_name,
 *   first_initial_last_initial and full_name: only when it has both names.
 * - anonymous: the literal 'Anonymous', stored untranslated.
 *
 * Each name is cut to 100 characters, the size of comments.name.
 *
 * @param mixed $username the login username
 * @param mixed $contact  the account's contact (pg_comment_member_contact())
 * @param bool  $designed whether the comment's page is a page of a visual design
 * @return array
 */
function pg_comment_name_choices($username, $contact, $designed)
{
    $contact = is_array($contact) ? $contact : array();
    $first = (isset($contact['first_name']) && is_scalar($contact['first_name'])) ? (string) $contact['first_name'] : '';
    $last = (isset($contact['last_name']) && is_scalar($contact['last_name'])) ? (string) $contact['last_name'] : '';

    $choices = array('username' => pg_comment_member_name($username, $contact, $designed, false));

    if ($first !== '') {
        $choices['first_name'] = $first;
    }

    if (($first !== '') && ($last !== '')) {
        $first_initial = mb_substr($first, 0, 1, 'UTF-8');
        $last_initial = mb_substr($last, 0, 1, 'UTF-8');

        $choices['first_name_last_initial'] = $first . ' ' . $last_initial . '.';
        $choices['first_initial_last_name'] = $first_initial . '. ' . $last;
        $choices['first_initial_last_initial'] = $first_initial . '. ' . $last_initial . '.';
        $choices['full_name'] = $first . ' ' . $last;
    }

    $choices['anonymous'] = 'Anonymous';

    foreach ($choices as $value => $name) {
        $choices[$value] = mb_substr($name, 0, 100, 'UTF-8');
    }

    return $choices;
}

/**
 * The first name, last name and nickname of a user account's contact, as
 * strings: '' for each when there is no such user or the account has no
 * contact. A failed query ends the request with an error page (db_item()),
 * as the queries of the comment form and add_comment.php did.
 *
 * @param mixed $user_id
 * @return array
 */
function pg_comment_member_contact($user_id)
{
    $contact = array('first_name' => '', 'last_name' => '', 'nickname' => '');
    $id = is_scalar($user_id) ? (int) $user_id : 0;

    if ($id <= 0) {
        return $contact;
    }

    $row = db_item(
        "SELECT
            contacts.first_name,
            contacts.last_name,
            contacts.nickname
        FROM user
        LEFT JOIN contacts ON user.user_contact = contacts.id
        WHERE user.user_id = '" . $id . "'
        LIMIT 1");

    if (is_array($row)) {
        foreach ($contact as $key => $value) {
            $contact[$key] = isset($row[$key]) ? (string) $row[$key] : '';
        }
    }

    return $contact;
}

// Replies. comments.parent_id (2026.11.0, step 11.0.31) is the comment a
// comment answers, 0 for one that answers none. A post may name only a
// comment of its own thread (page_id, item_type, item_id) that the writer can
// see: a published one, one of their own still waiting in this browser
// session, or any for staff and the record's form editor. Anything else is
// refused, never stored as 0, so a reply cannot quietly become a comment of
// its own. Deleting a comment leaves its replies; they then read as comments
// of their own. Copying a page gives each copied reply the copy of the
// comment it answers (pg_comment_copy_parent_id()). The classic comments
// block does not read the column, so a reply shows there as a later comment.

/**
 * Whether comments.parent_id is there (2026.11.0, 11.0.31). False before the
 * step has run, since files land before the upgrade, and without a
 * connection.
 *
 * @return bool
 */
function pg_comment_replies_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('pg_schema_has') && pg_schema_has('comments', 'parent_id');
    }

    return $ready;
}

/**
 * The comment id a post names as the one it answers. Pure.
 *
 * 0 when it names none (nothing posted, an empty value, 0); the id for a
 * whole positive number of up to 10 digits, spaces around it allowed; -1 for
 * anything else (an array, a bool, a sign, a fraction, letters), which the
 * caller refuses rather than reading as none.
 *
 * @param mixed $value the posted parent_id
 * @return int
 */
function pg_comment_parent_posted_id($value)
{
    if ($value === null) {
        return 0;
    }

    if (!is_scalar($value) || is_bool($value)) {
        return -1;
    }

    $text = trim((string) $value);

    if ($text === '') {
        return 0;
    }

    if (preg_match('/^[0-9]{1,10}$/', $text) !== 1) {
        return -1;
    }

    return (int) $text;
}

/**
 * Whether a post to the thread ($page_id, $item_type, $item_id) may name
 * $posted as the comment it answers. Pure: the caller reads the parent
 * (pg_comment_parent_row()) and works out the viewer.
 *
 * Decided in this order:
 * - none posted (pg_comment_parent_posted_id() is 0): accepted as a comment
 *   that answers none;
 * - a malformed value: refusal 'value';
 * - no such comment ($parent is not that comment's row): refusal 'missing';
 * - a comment of another thread (a posted item type that is not a value
 *   reads as '', an item id as 0): refusal 'thread'. The threads of the
 *   pages a record left that the writer reads here ($viewer['left_pages'],
 *   pg_comments_viewer_left()) are this one;
 * - a comment the writer cannot see: refusal 'hidden'. Visible are a
 *   published comment, one of the writer's own of this browser session
 *   ($viewer['own_ids']), and any comment for staff ($viewer['staff']) and
 *   for the record's form editor ($viewer['form_editor']). A scheduled
 *   comment is not published yet. A $viewer that is not an array is nobody.
 * The thread is checked before visibility.
 *
 * add_comment.php answers every refusal with the same sentence, so a comment
 * the writer cannot see reads as one that does not exist.
 *
 * @param mixed $posted    the posted parent_id
 * @param mixed $parent    that comment's row (id, page_id, item_type, item_id,
 *                         published), null when there is none
 * @param mixed $page_id   the thread the post joins
 * @param mixed $item_type
 * @param mixed $item_id
 * @param mixed $viewer    array('staff' => bool, 'form_editor' => bool, 'own_ids' => int[])
 * @return array 'accept' (bool), 'refusal' ('', 'value', 'missing', 'thread'
 *               or 'hidden') and 'parent_id' (the accepted parent, else 0)
 */
function pg_comment_parent_ok($posted, $parent, $page_id, $item_type, $item_id, $viewer)
{
    $out = array('accept' => false, 'refusal' => '', 'parent_id' => 0);

    $id = pg_comment_parent_posted_id($posted);

    if ($id === 0) {
        $out['accept'] = true;
        return $out;
    }

    if ($id < 0) {
        $out['refusal'] = 'value';
        return $out;
    }

    if (!is_array($parent) || !isset($parent['id']) || !is_scalar($parent['id']) || ((int) $parent['id'] !== $id)) {
        $out['refusal'] = 'missing';
        return $out;
    }

    $parent_page = (isset($parent['page_id']) && is_scalar($parent['page_id'])) ? (int) $parent['page_id'] : 0;
    $parent_type = (isset($parent['item_type']) && is_scalar($parent['item_type'])) ? (string) $parent['item_type'] : '';
    $parent_item = (isset($parent['item_id']) && is_scalar($parent['item_id'])) ? (int) $parent['item_id'] : 0;

    $viewer = is_array($viewer) ? $viewer : array();

    if (
        (($parent_page !== (is_scalar($page_id) ? (int) $page_id : 0)) && !isset($viewer['left_pages'][$parent_page]))
        || ($parent_type !== (is_scalar($item_type) ? (string) $item_type : ''))
        || ($parent_item !== (is_scalar($item_id) ? (int) $item_id : 0))
    ) {
        $out['refusal'] = 'thread';
        return $out;
    }

    $viewer = pg_comments_viewer_on($viewer, $parent_page);
    $own_ids = array();

    if (isset($viewer['own_ids']) && is_array($viewer['own_ids'])) {
        foreach ($viewer['own_ids'] as $own_id) {
            if (is_scalar($own_id) && ((int) $own_id > 0)) {
                $own_ids[] = (int) $own_id;
            }
        }
    }

    $published = isset($parent['published']) && is_scalar($parent['published']) && ((int) $parent['published'] === 1);

    if (!$published && !in_array($id, $own_ids, true) && empty($viewer['staff']) && empty($viewer['form_editor'])) {
        $out['refusal'] = 'hidden';
        return $out;
    }

    $out['accept'] = true;
    $out['parent_id'] = $id;

    return $out;
}

/**
 * The comment a post names as the one it answers: its id, page_id,
 * item_type, item_id, published and name, or null when the value is not an
 * id, there is no such comment, or comments.parent_id is not there yet.
 * Before 11.0.31 a reply is therefore refused as 'missing' rather than
 * stored as a comment of its own. A failed query ends the request with an
 * error page (db_item()), as add_comment.php's own queries do.
 *
 * @param mixed $parent_id the posted parent_id
 * @return array|null
 */
function pg_comment_parent_row($parent_id)
{
    $id = pg_comment_parent_posted_id($parent_id);

    if (($id <= 0) || !pg_comment_replies_ready()) {
        return null;
    }

    $row = db_item(
        "SELECT
            id,
            page_id,
            item_type,
            item_id,
            published,
            name
        FROM comments
        WHERE id = '" . $id . "'
        LIMIT 1");

    return (is_array($row) && !empty($row['id'])) ? $row : null;
}

/**
 * The comment a ?reply_to= address asks to answer, when the visitor may
 * answer it in this thread: its row (pg_comment_parent_row()), else null (no
 * value, not an id, no such comment, another thread, or one the visitor
 * cannot see: pg_comment_parent_ok()). A comment form asks it before it
 * prefills anything from ?reply_to=, and again for a parent_id kept in the
 * form state after a refused post, so the name or text of a comment the
 * visitor cannot see never reaches the form.
 *
 * @param mixed $value     ?reply_to=, or the parent_id kept in the form state
 * @param mixed $page_id   the thread the form posts to
 * @param mixed $item_type
 * @param mixed $item_id
 * @param mixed $viewer    as pg_comment_parent_ok() takes it
 * @return array|null
 */
function pg_comment_reply_to($value, $page_id, $item_type, $item_id, $viewer)
{
    if (pg_comment_parent_posted_id($value) <= 0) {
        return null;
    }

    $row = pg_comment_parent_row($value);
    $check = pg_comment_parent_ok($value, $row, $page_id, $item_type, $item_id, $viewer);

    return ($check['accept'] && ($check['parent_id'] > 0)) ? $row : null;
}

/**
 * The line of the staff e-mail about a new comment that names the comment it
 * answers, "In reply to: <name> (#<id>)" and a blank line, or '' for a
 * comment that answers none. The name reads as pg_comment_display_name()
 * shows it: no name, or the literal 'Anonymous' the name choice stores, is
 * the translated "Anonymous". Plain text: the name has its line breaks turned
 * into spaces, so it cannot add lines of its own to the e-mail.
 *
 * @param mixed $parent the parent's row (pg_comment_parent_row()), or null
 * @return string
 */
function pg_comment_parent_mail_line($parent)
{
    if (!is_array($parent) || !isset($parent['id']) || !is_scalar($parent['id']) || ((int) $parent['id'] <= 0)) {
        return '';
    }

    $name = (isset($parent['name']) && is_scalar($parent['name'])) ? (string) $parent['name'] : '';
    $name = str_replace(array("\r", "\n"), ' ', pg_comment_display_name($name));

    return lang('In reply to') . ': ' . $name . ' (#' . (int) $parent['id'] . ')' . "\n\n";
}

/**
 * The addresses the watcher e-mail about a new comment goes to, each once
 * (compared without case): for each watcher the e-mail of the user it is
 * connected to, else its own address. The comment's writer gets none,
 * neither through their user's watcher row ($writer_user_id) nor through a
 * row that carries their address ($writer_email). Pure.
 *
 * @param mixed $watchers       rows with user_id, user_email_address and watcher_email_address
 * @param mixed $writer_user_id the comment's created_user_id (0 for a guest)
 * @param mixed $writer_email   the writer's user e-mail ('' for a guest)
 * @return array
 */
function pg_comment_watcher_addresses($watchers, $writer_user_id, $writer_email)
{
    $value = function ($row, $key) {
        return (isset($row[$key]) && is_scalar($row[$key]) && !is_bool($row[$key])) ? trim((string) $row[$key]) : '';
    };

    $writer = (is_scalar($writer_user_id) && !is_bool($writer_user_id)) ? (int) $writer_user_id : 0;
    $own = is_string($writer_email) ? mb_strtolower(trim($writer_email)) : '';
    $addresses = array();
    $seen = array();

    foreach (is_array($watchers) ? $watchers : array() as $watcher) {
        if (!is_array($watcher) || (($writer > 0) && ((int) $value($watcher, 'user_id') === $writer))) {
            continue;
        }

        $address = $value($watcher, 'user_email_address');

        if ($address === '') {
            $address = $value($watcher, 'watcher_email_address');
        }

        $key = mb_strtolower($address);

        if (($address === '') || ($key === $own) || isset($seen[$key])) {
            continue;
        }

        $seen[$key] = true;
        $addresses[] = $address;
    }

    return $addresses;
}

/**
 * The addresses the moderators' e-mail about a new comment goes to, in this
 * order: the page's own address, the conditional administrators the record's
 * chosen options name (an option may hold several, separated by commas) and
 * the record's form editor. Each address once, whatever its case. An empty
 * one, as a stray comma in an option leaves, is no address: the mailer
 * refuses a message with an empty recipient as a whole. The writer of a
 * published comment is not told of it. Pure.
 *
 * @param mixed $page_address     page.comments_administrator_email_to_email_address
 * @param mixed $option_addresses form_field_options.email_address values
 * @param mixed $editor_address   the form editor's address, '' for none
 * @param mixed $writer_address   the address left out, '' for none
 * @return string[]
 */
function pg_comment_admin_addresses($page_address, $option_addresses, $editor_address, $writer_address = '')
{
    $candidates = array($page_address);

    foreach (is_array($option_addresses) ? $option_addresses : array() as $value) {
        if (is_scalar($value) && !is_bool($value)) {
            foreach (explode(',', (string) $value) as $address) {
                $candidates[] = $address;
            }
        }
    }

    $candidates[] = $editor_address;
    $addresses = array();
    $writer = mb_strtolower(trim((string) $writer_address), 'UTF-8');
    $seen = ($writer !== '') ? array($writer => true) : array();

    foreach ($candidates as $address) {
        $address = (is_scalar($address) && !is_bool($address)) ? trim((string) $address) : '';
        $key = mb_strtolower($address, 'UTF-8');

        if (($address === '') || isset($seen[$key])) {
            continue;
        }

        $seen[$key] = true;
        $addresses[] = $address;
    }

    return $addresses;
}

/**
 * Who gets which e-mail about one comment, so that an address gets one,
 * whatever roles it has. The e-mail that carries the most to do wins: the
 * administrators' (it has the moderation links), the one that answers a
 * product question for its asker, the record's submitter's, the watchers'.
 * Addresses are compared without case and outer spaces; an empty one is
 * none. The comment's writer gets none of them but the administrators' list,
 * which is taken as given: pg_comment_admin_addresses() has left the writer
 * out, or kept them for the link that publishes a waiting comment. Pure.
 *
 * @param array $lists          addresses by role: administrator, asker, submitter, watcher
 * @param mixed $writer_address the writer's address, '' for a guest
 * @return array the four roles, each with the addresses its e-mail goes to
 */
function pg_comment_mail_recipients(array $lists, $writer_address = '')
{
    $key = function ($address) {
        return (is_scalar($address) && !is_bool($address)) ? mb_strtolower(trim((string) $address), 'UTF-8') : '';
    };
    $seen = array();
    $recipients = array();

    foreach (array('administrator', 'asker', 'submitter', 'watcher') as $role) {
        $recipients[$role] = array();

        foreach ((array) ($lists[$role] ?? array()) as $address) {
            $own = $key($address);

            if (($own === '') || isset($seen[$own])) {
                continue;
            }

            $seen[$own] = true;
            $recipients[$role][] = trim((string) $address);
        }

        if (($role === 'administrator') && ($key($writer_address) !== '')) {
            $seen[$key($writer_address)] = true;
        }
    }

    return $recipients;
}

/**
 * The addresses the administrators' e-mail about a comment goes to by its
 * page's settings and its record as they are now, the writer's included. A
 * comment from the Fediverse is told to the page's own address only
 * (pg_ap_reply_stored()).
 *
 * @param int $comment_id
 * @return string[]
 */
function pg_comment_admin_list($comment_id)
{
    $comment = db_item(
        "SELECT
            comments.item_type,
            comments.item_id,
            " . (pg_schema_has('comments', 'remote_id') ? 'comments.remote_id' : "'' AS remote_id") . ",
            page.comments_administrator_email_to_email_address AS page_address,
            page.comments_administrator_email_conditional_administrators AS conditional
        FROM comments
        LEFT JOIN page ON page.page_id = comments.page_id
        WHERE comments.id = '" . (int) $comment_id . "'");

    if (!is_array($comment) || !$comment) {
        return array();
    }

    $form_id = ((string) $comment['remote_id'] === '') ? pg_comment_record_id($comment['item_type'], $comment['item_id']) : 0;
    $options = array();
    $editor = '';

    if ($form_id > 0) {
        if ((int) $comment['conditional'] === 1) {
            $options = db_values(
                "SELECT form_field_options.email_address
                FROM forms
                INNER JOIN form_data ON form_data.form_id = forms.id
                INNER JOIN form_field_options ON
                    (form_field_options.page_id = forms.page_id)
                    AND (form_field_options.form_field_id = form_data.form_field_id)
                    AND (form_field_options.value = form_data.data)
                WHERE
                    (forms.id = '" . $form_id . "')
                    AND (form_field_options.email_address != '')");
        }

        $editor = db_value(
            "SELECT user.user_email
            FROM forms
            LEFT JOIN user ON forms.form_editor_user_id = user.user_id" . pg_user_enabled_sql('user') . "
            WHERE forms.id = '" . $form_id . "'");
    }

    return pg_comment_admin_addresses($comment['page_address'], $options, $editor);
}

/**
 * The administrators who were told of a comment when it was written, for
 * whoever publishes it later. An imported comment (import_items) told
 * nobody.
 *
 * @param int $comment_id
 * @return string[]
 */
function pg_comment_admin_told($comment_id)
{
    if (pg_schema_has('import_items', 'item_id')
        && db_value("SELECT id FROM import_items WHERE (kind = 'comment') AND (item_id = '" . (int) $comment_id . "') LIMIT 1")) {
        return array();
    }

    return pg_comment_admin_list($comment_id);
}

/**
 * Whether a thread's watchers may get the e-mail about a new comment by the
 * state of its record: a form record (item type submitted_form) only while
 * the record view on the thread's page shows it ('pass',
 * pg_sw_record_filter_state()). A record that page would answer with 404 (a
 * draft its filters hide, a view closed by its filters, a failed query)
 * sends none: the e-mail page draws the record by id past the filters. A
 * page without a record view ($record_state null) and every other thread
 * send it. Pure.
 *
 * @param string      $item_type    the thread's item type
 * @param string|null $record_state pg_comment_record_view_state()
 * @return bool
 */
function pg_comment_watcher_record_live($item_type, $record_state)
{
    if ((string) $item_type !== 'submitted_form' || $record_state === null) {
        return true;
    }

    return $record_state === 'pass';
}

/**
 * The state of a form record under the record view on a page, as the page
 * answers a visitor's address for it (pg_sw_record_filter_state(), no e-mail
 * bypass), or null when the page carries no record view. A classic form item
 * view page without submitter security shows everybody its Complete records:
 * another one is 'rows' there, as on a record view.
 *
 * @param int $page_id the page the thread belongs to
 * @param int $form_id the record (submitted form) id
 * @return string|null
 */
function pg_comment_record_view_state($page_id, $form_id)
{
    $widget = pg_sw_page_widget($page_id, 'form_item_view');
    if (!$widget) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_record_shown.php');

        return (pg_classic_record_live($page_id, $form_id) === false) ? 'rows' : null;
    }

    return pg_sw_record_filter_state(pg_sw_record_view_form_page_id($widget['cfg']), pg_sw_record_view_filters($widget['cfg']), $form_id, $page_id, pg_sw_record_view_complete_only($widget['cfg']));
}

/**
 * Whether the watcher e-mail may go to every watcher of a thread, as on a
 * public page: the page's folder is public and, for a form record, its
 * record view does not need a signed-in visitor. A `logged_in` record view
 * counts as a page that needs a login, so only a watcher tied to an active
 * user gets the mail. A `submitter_only` view keeps its folder's rule: its
 * own rule (pg_sw_submitted_form_visible()) lets the record's watcher in,
 * and a bare address there is the guest who sent the form. Pure.
 *
 * @param string      $folder_type   get_access_control_type() of the page's folder
 * @param string|null $record_access the record view's access_control, null without one
 * @return bool
 */
function pg_comment_watcher_page_public($folder_type, $record_access)
{
    return ((string) $folder_type === 'public') && ($record_access !== 'logged_in');
}

/**
 * The access_control of the record view on a page ('public', 'logged_in',
 * 'submitter_only'), or null when the page carries no record view.
 *
 * @param int $page_id the page the thread belongs to
 * @return string|null
 */
function pg_comment_record_view_access($page_id)
{
    $widget = pg_sw_page_widget($page_id, 'form_item_view');
    if (!$widget) {
        return null;
    }

    $access = isset($widget['cfg']['access_control']) ? (string) $widget['cfg']['access_control'] : 'public';

    return in_array($access, array('public', 'submitter_only', 'logged_in'), true) ? $access : 'public';
}

/**
 * Whether the threads of a page are public ones, whose comments others than
 * the record's sender and the staff write and read. Pure.
 *
 * A page in a private folder, one in the recycle bin and one that shows no
 * record have none, and neither has a customer's conversation (a record view
 * or a classic Form Item View only the sender may open). A folder that asks
 * for registration, a guest choice or a membership is public here: its
 * visitors share the page.
 *
 * @param mixed       $folder_type        get_access_control_type() of the folder
 * @param bool        $binned             pg_folder_binned() of the folder
 * @param string|null $record_access      pg_comment_record_view_access(), null
 *                                        for a page without a record view
 * @param int|null    $submitter_security form_item_view_pages.submitter_security
 *                                        of a classic Form Item View page, null
 *                                        for any other page
 * @return bool
 */
function pg_comment_thread_public_decision($folder_type, $binned, $record_access, $submitter_security)
{
    if ($binned || ((string) $folder_type === '') || ((string) $folder_type === 'private')) {
        return false;
    }

    if ($record_access !== null) {
        return ($record_access !== 'submitter_only');
    }

    return ($submitter_security !== null) && ((int) $submitter_security !== 1);
}

/**
 * A page whose records carry comment threads: its form, whether the threads
 * are public (pg_comment_thread_public_decision()) and whether it mails both
 * the record's sender and the followers. Read once per request.
 *
 * @param int $page_id
 * @return array|null form_page_id, public, mails_both; null when the page is
 *                    gone or shows no form's records
 */
function pg_comment_thread_page($page_id)
{
    static $pages = array();

    $page_id = (int) $page_id;

    if (($page_id <= 0) || array_key_exists($page_id, $pages)) {
        return $pages[$page_id] ?? null;
    }

    $page = db_item(
        "SELECT page.page_type, page.page_folder, page.comments_submitter_email_page_id, email_page.page_id AS watcher_page_id
        FROM page
        LEFT JOIN page AS email_page ON email_page.page_id = page.comments_watcher_email_page_id
        WHERE page.page_id = '" . $page_id . "'");

    if (!is_array($page) || !$page) {
        return $pages[$page_id] = null;
    }

    $access = pg_comment_record_view_access($page_id);
    $security = null;

    if ($access !== null) {
        $form_page_id = pg_sw_record_view_form_page_id(pg_sw_page_widget($page_id, 'form_item_view')['cfg']);
    } else {
        $view = ((string) $page['page_type'] === 'form item view')
            ? db_item("SELECT custom_form_page_id, submitter_security FROM form_item_view_pages WHERE (page_id = '" . $page_id . "') AND (collection = 'a')")
            : null;
        $form_page_id = $view ? (int) $view['custom_form_page_id'] : 0;
        $security = $view ? (int) $view['submitter_security'] : null;
    }

    if ($form_page_id <= 0) {
        return $pages[$page_id] = null;
    }

    return $pages[$page_id] = array(
        'form_page_id' => $form_page_id,
        'public'       => pg_comment_thread_public_decision(pg_page_is_draft($page['page_folder']) ? 'private' : get_access_control_type($page['page_folder']), pg_folder_binned($page['page_folder']), $access, $security),
        'mails_both'   => ((int) $page['comments_submitter_email_page_id'] > 0) && ((int) $page['watcher_page_id'] > 0),
    );
}

// The author of a public thread is a follower of it like everybody else, so
// they can stop its e-mails. Their watchers row is written when the record is
// sent (custom_form.php) or, for a record sent any other way or before the
// page had public threads, the first time the thread is drawn for a signed-in
// visitor or mailed about. The config_text row comment_author_follow holds,
// for each page, the id up to which that was done: a row missing below it was
// taken away by its author and is never written again. A record above it still
// mails its sender by the submitter e-mail, so no answer goes untold.

/**
 * The condition on forms (f) and the sender's user row (u) that names a
 * record's author: an account that sent it for itself. A record filled in for
 * somebody else names that person's contact and one entered in the panel has
 * no visitor address; both keep the submitter e-mail. Pure.
 *
 * @return string
 */
function pg_comment_author_sql()
{
    return "(f.user_id > 0) AND (((f.contact_id > 0) AND (f.contact_id = u.user_contact)) OR ((f.contact_id = 0) AND (f.ip_address <> 0)))";
}

/**
 * Finds the row that says the sender (u) turned e-mails off: their contact
 * takes none and the consent log holds their refusal. The contact's 0 alone
 * may also mean that nobody ever asked. Pure.
 *
 * @return string
 */
function pg_comment_author_refused_sql()
{
    return "SELECT 1 FROM contacts c INNER JOIN consent_log l ON (l.contact_id = c.id) OR (l.user_id = u.user_id)
                WHERE (c.id = u.user_contact) AND (c.opt_in = 0) AND (l.channel = 'email') AND (l.purpose = 'marketing') AND (l.status = 'refused')";
}

/**
 * The statement that makes the authors of a page's records followers of
 * their threads, for the records after $from up to $to. Somebody who follows
 * already, by account or by address, gets no second row. A person who turned
 * e-mails off and a disabled account are passed over: they hear nothing
 * until they choose to follow. Pure.
 *
 * @param int $page_id      the page of the threads
 * @param int $form_page_id the records' form
 * @param int $from
 * @param int $to
 * @param string $enabled pg_user_enabled_sql('u')
 * @param bool   $log     whether the consent log is there (pg_consent_log_ready())
 * @return string
 */
function pg_comment_author_follow_sql($page_id, $form_page_id, $from, $to, $enabled = '', $log = false)
{
    $page_id = (int) $page_id;

    return
        "INSERT INTO watchers (user_id, page_id, item_id, item_type)
        SELECT f.user_id, '" . $page_id . "', f.id, 'submitted_form'
        FROM forms f
        INNER JOIN user u ON u.user_id = f.user_id
        WHERE
            (f.page_id = '" . (int) $form_page_id . "')
            AND (f.id > '" . (int) $from . "')
            AND (f.id <= '" . (int) $to . "')
            AND " . pg_comment_author_sql() . $enabled . ($log ? "
            AND NOT EXISTS (" . pg_comment_author_refused_sql() . ")" : '') . "
            AND NOT EXISTS (
                SELECT 1 FROM watchers w
                WHERE (w.page_id = '" . $page_id . "') AND (w.item_type = 'submitted_form') AND (w.item_id = f.id)
                    AND ((w.user_id = f.user_id) OR ((w.email_address != '') AND " . pg_email_address_columns_sql('w.email_address', 'u.user_email') . ")))";
}

/**
 * The record id up to which each page's authors were made followers.
 *
 * @return array page id => form id
 */
function pg_comment_author_follow_marks()
{
    if (!function_exists('pg_schema_has') || !pg_schema_has('config_text')) {
        return array();
    }

    $marks = json_decode((string) db_value("SELECT value FROM config_text WHERE name = 'comment_author_follow'"), true);

    return is_array($marks) ? array_map('intval', $marks) : array();
}

/**
 * Makes the authors of a page's records up to now followers of their
 * threads, once a record.
 *
 * @param int $page_id
 * @param int $form_id the record asked about
 * @return bool whether the record's author was seen to, now or before
 */
function pg_comment_author_follow_sync($page_id, $form_id)
{
    $page_id = (int) $page_id;
    $form_id = (int) $form_id;
    $marks = pg_comment_author_follow_marks();

    if (($form_id > 0) && (($marks[$page_id] ?? 0) >= $form_id)) {
        return true;
    }

    $page = pg_comment_thread_page($page_id);

    if (($form_id <= 0) || ($page === null) || !$page['public'] || !$page['mails_both']) {
        return false;
    }

    if ((int) db_value("SELECT GET_LOCK(CONCAT('pg_comment_author_follow_', MD5(DATABASE())), 5)") !== 1) {
        return false;
    }

    // Another request may have done it while this one waited.
    $marks = pg_comment_author_follow_marks();
    $from = $marks[$page_id] ?? 0;
    $done = ($from >= $form_id);

    if (!$done) {
        $to = (int) db_value("SELECT MAX(id) FROM forms WHERE page_id = '" . $page['form_page_id'] . "'");

        if (($to >= $form_id) && db_q(pg_comment_author_follow_sql($page_id, $page['form_page_id'], $from, $to, pg_user_enabled_sql('u'), pg_consent_log_ready()))) {
            $marks[$page_id] = $to;
            $done = pg_config_text_save('comment_author_follow', json_encode($marks));
        }
    }

    db_value("SELECT RELEASE_LOCK(CONCAT('pg_comment_author_follow_', MD5(DATABASE())))");

    return $done;
}

/**
 * Makes the author of a record just sent a follower of its thread on every
 * page of the form with public threads.
 *
 * @param int $form_page_id the form's page
 * @param int $form_id
 */
function pg_comment_author_follow_sent($form_page_id, $form_id)
{
    $form_page_id = (int) $form_page_id;

    foreach ((array) db_values("SELECT page_id FROM page WHERE (comments = '1') AND (comments_submitter_email_page_id > 0) AND (comments_watcher_email_page_id > 0)") as $page_id) {
        $page = pg_comment_thread_page($page_id);

        if (($page !== null) && ($page['form_page_id'] === $form_page_id)) {
            pg_comment_author_follow_sync($page_id, $form_id);
        }
    }
}

/**
 * Whether a record's author is an ordinary follower of its thread, told by
 * the follower e-mail while they follow, and so gets no submitter e-mail.
 *
 * @param int  $page_id the page of the thread
 * @param int  $form_id the record
 * @param bool $sync    whether an author not seen to yet is made a follower now
 * @return bool
 */
function pg_comment_author_follows($page_id, $form_id, $sync = true)
{
    $form_id = (int) $form_id;
    $page = ($form_id > 0) ? pg_comment_thread_page($page_id) : null;

    if (($page === null) || !$page['public'] || !$page['mails_both']) {
        return false;
    }

    if (!db_value("SELECT 1 FROM forms f INNER JOIN user u ON u.user_id = f.user_id WHERE (f.id = '" . $form_id . "') AND " . pg_comment_author_sql())) {
        return false;
    }

    return $sync
        ? pg_comment_author_follow_sync($page_id, $form_id)
        : ((pg_comment_author_follow_marks()[(int) $page_id] ?? 0) >= $form_id);
}

/**
 * The watchers without those at the address the submitter e-mail goes to, so
 * one comment is not mailed to them twice. Pure.
 *
 * @param mixed  $watchers rows with user_email_address, watcher_email_address
 * @param string $address  '' leaves every row
 * @return array
 */
function pg_comment_watchers_without($watchers, $address)
{
    $address = mb_strtolower(trim((string) $address));

    return array_values(array_filter((array) $watchers, function ($watcher) use ($address) {
        $own = trim((string) ($watcher['user_email_address'] ?? ''));
        $own = ($own !== '') ? $own : trim((string) ($watcher['watcher_email_address'] ?? ''));

        return ($address === '') || (mb_strtolower($own) !== $address);
    }));
}

/**
 * Whether a form belongs to somebody other than the account that sent it: it
 * is not the account's own (pg_comment_author_sql()) and its address is
 * another one. The address alone does not say so: a member may type a second
 * address of their own. Pure.
 *
 * @param bool  $own            the account sent the form for itself
 * @param mixed $address        the address of the record's sender
 * @param mixed $writer_address the account's address
 * @return bool
 */
function pg_comment_filled_for_other($own, $address, $writer_address)
{
    $address = mb_strtolower(trim((string) $address));
    $writer_address = mb_strtolower(trim((string) $writer_address));

    return !$own && ($address !== '') && ($writer_address !== '') && ($address !== $writer_address);
}

/**
 * Whether the writer sent this record in for somebody else, as staff do for a
 * customer on the phone. False for a record another account sent.
 *
 * @param int   $form_id
 * @param mixed $writer_user_id
 * @return bool
 */
function pg_comment_form_filled_for_other($form_id, $writer_user_id)
{
    $form_id = (int) $form_id;
    $writer_user_id = is_scalar($writer_user_id) ? (int) $writer_user_id : 0;

    if (($form_id <= 0) || ($writer_user_id <= 0)) {
        return false;
    }

    $sender = db_item(
        "SELECT u.user_email, IF(" . pg_comment_author_sql() . ", 1, 0) AS own
        FROM forms f
        INNER JOIN user u ON u.user_id = f.user_id
        WHERE (f.id = '" . $form_id . "') AND (f.user_id = '" . $writer_user_id . "')");

    return is_array($sender) && $sender
        && pg_comment_filled_for_other((int) $sender['own'] === 1, pg_comment_submitter_address($form_id), $sender['user_email']);
}

/**
 * Whether the comment box says that the comment is e-mailed to the record's
 * sender: the page mails past its access, a mail is due, and there is an
 * address that is not the writer's own. Pure.
 *
 * @param mixed $access                  see pg_comment_mails_past_access()
 * @param mixed $submitter_email_page_id
 * @param bool  $due                     pg_comment_submitter_mail_due()
 * @param mixed $address                 pg_comment_submitter_address()
 * @param mixed $writer_address          '' for a guest
 * @return bool
 */
function pg_comment_box_mail_told($access, $submitter_email_page_id, $due, $address, $writer_address)
{
    $address = mb_strtolower(trim((string) $address));

    return $due && pg_comment_mails_past_access($access, $submitter_email_page_id)
        && ($address !== '') && ($address !== mb_strtolower(trim((string) $writer_address)));
}

/**
 * The line the comment box shows to the person about to write, or ''. A
 * comment that waits for approval is mailed once it is published, so the
 * line is true for it too. The author of a public thread is an ordinary
 * follower and a guest who sent the form in this session is its sender: no
 * line for either.
 *
 * @param array  $page           page_id, page_folder, comments_submitter_email_page_id
 * @param string $item_type
 * @param int    $item_id
 * @param int    $writer_user_id 0 for a guest
 * @param string $writer_address '' for a guest
 * @return string
 */
function pg_comment_box_mail_note($page, $item_type, $item_id, $writer_user_id, $writer_address)
{
    $form_id = pg_comment_record_id($item_type, $item_id);
    $email_page_id = (int) ($page['comments_submitter_email_page_id'] ?? 0);

    if (($form_id <= 0) || ($email_page_id <= 0)) {
        return '';
    }

    $access = get_access_control_type($page['page_folder']);

    if (!pg_comment_mails_past_access($access, $email_page_id)) {
        return '';
    }

    $form = db_item("SELECT user_id, reference_code FROM forms WHERE id = '" . $form_id . "'");

    if (!is_array($form) || !$form) {
        return '';
    }

    $guest_sender = ((int) $writer_user_id <= 0)
        && in_array((string) $form['reference_code'], (array) ($_SESSION['software']['submitted_form_reference_codes'] ?? array()), true);

    $due = !$guest_sender
        && pg_comment_submitter_mail_due($item_type, $form_id, $email_page_id, $writer_user_id, $form['user_id'],
            ((int) $form['user_id'] === (int) $writer_user_id) && pg_comment_form_filled_for_other($form_id, $writer_user_id))
        && !pg_comment_author_follows($page['page_id'], $form_id, false);

    if (!$due || !pg_comment_box_mail_told($access, $email_page_id, $due, pg_comment_submitter_address($form_id), $writer_address)) {
        return '';
    }

    return lang('Your comment is e-mailed to the person who sent this form.');
}

/**
 * The address a comment's submitter e-mail goes to, or '' when it sends none.
 *
 * @param int    $page_id
 * @param string $item_type
 * @param int    $item_id
 * @param mixed  $writer_user_id comments.created_user_id
 * @return string
 */
function pg_comment_submitter_mail_address($page_id, $item_type, $item_id, $writer_user_id)
{
    $form_id = pg_comment_record_id($item_type, $item_id);

    if ($form_id <= 0) {
        return '';
    }

    $email_page_id = (int) db_value("SELECT comments_submitter_email_page_id FROM page WHERE page_id = '" . (int) $page_id . "'");
    $submitter_user_id = (int) db_value("SELECT user_id FROM forms WHERE id = '" . $form_id . "'");

    $filled_for_other = ($submitter_user_id === (int) $writer_user_id) && pg_comment_form_filled_for_other($form_id, $writer_user_id);

    if (!pg_comment_submitter_mail_due($item_type, $item_id, $email_page_id, $writer_user_id, $submitter_user_id, $filled_for_other) || pg_comment_author_follows($page_id, $form_id)) {
        return '';
    }

    return (string) get_submitter_email_address($form_id);
}

/**
 * The watchers of a thread who may get the e-mail about a new comment: on a
 * public page every one but a watcher whose account is disabled; on a page
 * that needs a login or folder access only a watcher tied to a user for whom
 * $can_view says yes right now, so a watcher whose access was taken away is
 * skipped and a bare address (no user) gets nothing. The watch rows are not
 * touched: when access comes back or the account is enabled again, the
 * e-mails do too. Pure but for the two callables.
 *
 * @param mixed    $watchers    rows with user_id (0 or '' for a bare address), user_email_address and watcher_email_address
 * @param bool     $page_public the page's folder is public
 * @param callable $can_view    function (int $user_id): bool
 * @param callable $accounts    function (int[] $user_ids, string[] $addresses): array of account rows, see pg_comment_mail_accounts()
 * @return array the rows kept, in their order
 */
function pg_comment_watchers_with_access($watchers, $page_public, $can_view, $accounts = 'pg_comment_mail_accounts')
{
    $kept = array();

    foreach (is_array($watchers) ? $watchers : array() as $watcher) {
        if (!is_array($watcher)) {
            continue;
        }

        if ($page_public) {
            $kept[] = $watcher;
            continue;
        }

        $user_id = _pg_comment_watcher_user_id($watcher);

        if (($user_id > 0) && $can_view($user_id)) {
            $kept[] = $watcher;
        }
    }

    // $can_view() has refused the disabled accounts of any other page.
    return ($page_public && $kept) ? _pg_comment_watchers_enabled($kept, $accounts) : $kept;
}

/**
 * The user a watcher row is tied to, 0 for a bare address. Pure.
 *
 * @param array $watcher
 * @return int
 */
function _pg_comment_watcher_user_id(array $watcher)
{
    return (isset($watcher['user_id']) && is_scalar($watcher['user_id']) && !is_bool($watcher['user_id'])) ? (int) $watcher['user_id'] : 0;
}

/**
 * The watcher rows without those of a disabled account: a row tied to a user
 * by that user, a bare address by the accounts that carry it
 * (pg_comment_address_disabled()). The accounts are asked for once, for all
 * rows. Pure but for $accounts.
 *
 * @param array[]  $watchers
 * @param callable $accounts pg_comment_mail_accounts()
 * @return array the rows kept, in their order
 */
function _pg_comment_watchers_enabled(array $watchers, $accounts)
{
    $user_ids = array();
    $addresses = array();

    foreach ($watchers as $watcher) {
        $user_id = _pg_comment_watcher_user_id($watcher);
        $address = $watcher['watcher_email_address'] ?? '';

        if ($user_id > 0) {
            $user_ids[$user_id] = $user_id;
        } elseif (is_string($address) && (trim($address) !== '')) {
            $addresses[] = trim($address);
        }
    }

    $rows = $accounts(array_values($user_ids), $addresses);
    $disabled = array();

    foreach ($rows as $row) {
        if (pg_user_is_disabled($row)) {
            $disabled[(int) $row['user_id']] = true;
        }
    }

    $kept = array();

    foreach ($watchers as $watcher) {
        $user_id = _pg_comment_watcher_user_id($watcher);

        if (($user_id > 0) ? !isset($disabled[$user_id]) : !pg_comment_address_disabled($watcher['watcher_email_address'] ?? '', $rows)) {
            $kept[] = $watcher;
        }
    }

    return $kept;
}

/**
 * Whether an address belongs to disabled accounts only: at least one account
 * carries it (compared without case) and none of them is enabled. An address
 * without an account does not. Pure.
 *
 * @param mixed   $address
 * @param array[] $accounts rows with user_email and user_disabled_at
 * @return bool
 */
function pg_comment_address_disabled($address, array $accounts)
{
    $key = is_string($address) ? mb_strtolower(trim($address), 'UTF-8') : '';
    $disabled = false;

    if ($key === '') {
        return false;
    }

    foreach ($accounts as $account) {
        if (mb_strtolower(trim((string) $account['user_email']), 'UTF-8') !== $key) {
            continue;
        }

        if (!pg_user_is_disabled($account)) {
            return false;
        }

        $disabled = true;
    }

    return $disabled;
}

/**
 * The accounts with one of the user ids or addresses, for the e-mails about a
 * new comment. None before the upgrade adds user.user_disabled_at.
 *
 * @param int[]    $user_ids
 * @param string[] $addresses
 * @return array[] rows with user_id, user_email and user_disabled_at
 */
function pg_comment_mail_accounts(array $user_ids, array $addresses)
{
    $where = array();

    if ($user_ids) {
        $where[] = "(user_id IN (" . implode(', ', array_map('intval', $user_ids)) . "))";
    }

    if ($addresses) {
        $where[] = pg_email_addresses_sql('user_email', $addresses);
    }

    if (!$where || !pg_user_has_disabled_at()) {
        return array();
    }

    return db_items("SELECT user_id, user_email, user_disabled_at FROM user WHERE " . implode(' OR ', $where));
}

/**
 * The address the e-mail about a new comment on a form record goes to: the
 * record's submitter (get_submitter_email_address()), or '' while that
 * address belongs to a disabled account. The address decides, not
 * forms.user_id: a form staff typed in for a customer carries the staff
 * member's id.
 *
 * @param int $form_id the record (submitted form) id
 * @return string
 */
function pg_comment_submitter_address($form_id)
{
    $address = trim(get_submitter_email_address($form_id));

    if (($address === '') || pg_comment_address_disabled($address, pg_comment_mail_accounts(array(), array($address)))) {
        return '';
    }

    return $address;
}

/**
 * Whether a user may open a page of a folder as a visitor right now: the
 * rule the page's own view applies (pg_page_view_access()), asked for this
 * user rather than the request's visitor. A disabled or missing account
 * opens nothing; membership counts while it has not expired by the site's
 * date, as for a signed-in visitor (init.php).
 *
 * @param int $folder_id the folder the page sits in
 * @param int $user_id
 * @param int $page_id   needed where the page may be a draft
 * @return bool
 */
function pg_comment_watcher_can_view($folder_id, $user_id, $page_id = 0)
{
    if (((int) $user_id <= 0) || pg_user_id_is_disabled((int) $user_id)) {
        return false;
    }

    $user = pg_load_user_row((int) $user_id);

    if (!is_array($user)) {
        return false;
    }

    $member_id = (string) $user['member_id'];
    $expiration_date = (string) $user['expiration_date'];

    return pg_page_person_view_access($page_id, $folder_id, array(
        'signed_in' => true,
        'id' => (int) $user['id'],
        'role' => (int) $user['role'],
        'member' => ($member_id !== '') && (($expiration_date === '') || ($expiration_date === '0000-00-00') || ($expiration_date >= date('Y-m-d'))),
        'guest' => false,
    ));
}

/**
 * The parent_id a reply gets when its page is copied: the new id of the copy
 * of the comment it answers, or 0 when it answers none or that comment was
 * not copied (deleted, so the reply already reads as a comment of its own).
 * Pure. duplicate_page_f.php copies a page's comments oldest first and keeps
 * old id => new id in $copied; a reply always has a higher id than the
 * comment it answers, which existed when the reply was stored.
 *
 * @param mixed $parent_id the original reply's parent_id
 * @param mixed $copied    array(original comment id => id of its copy)
 * @return int
 */
function pg_comment_copy_parent_id($parent_id, $copied)
{
    $id = (is_scalar($parent_id) && !is_bool($parent_id)) ? (int) $parent_id : 0;

    if (($id <= 0) || !is_array($copied) || !isset($copied[$id]) || !is_scalar($copied[$id])) {
        return 0;
    }

    return max(0, (int) $copied[$id]);
}

// Links to one comment. They name it with comment=<id>: a comments widget
// opens the page of the thread that holds it and leaves the featured filter,
// and so does the classic comments block for a thread it draws in pages (more
// than PG_COMMENTS_BLOCK_PAGE comments; a shorter one is shown whole, with
// comments=all). The caller appends the comment's anchor, '#c-<id>'.

/**
 * The query a link to one comment ends with: $query_string (what the page
 * needs to show the comment's item: '', '?r=<code>', '?id=<n>' or
 * '/<address name>', get_query_string_for_page_url()) followed by
 * comments=all and comment=<id>. Pure. A query string that is not a value
 * reads as ''.
 *
 * @param mixed $query_string
 * @param mixed $comment_id
 * @return string
 */
function pg_comment_view_query($query_string, $comment_id)
{
    $query_string = (is_scalar($query_string) && !is_bool($query_string)) ? (string) $query_string : '';
    $id = (is_scalar($comment_id) && !is_bool($comment_id)) ? (int) $comment_id : 0;

    return $query_string . ((mb_strpos($query_string, '?') === false) ? '?' : '&') . 'comments=all&comment=' . $id;
}

/**
 * Where the panel's "Go To Comment" link of one comment leads, below
 * OUTPUT_PATH and without the '#c-<id>' anchor: $page_name followed by
 * what the page needs to show the comment's item (as
 * get_query_string_for_page_url() gives it to the comment mails) and
 * pg_comment_view_query(). $comment is a comments row with item_type,
 * item_id, id and the joined reference_code, product_group_address_name
 * and product_address_name. '' when the thread names nothing the page
 * could show (a record without a reference code, an item without an
 * address name, an unknown item type). Pure.
 *
 * @param mixed $page_name
 * @param array $comment
 * @return string
 */
function pg_comment_site_path($page_name, array $comment)
{
    $page_name = is_scalar($page_name) ? (string) $page_name : '';

    if ($page_name === '') {
        return '';
    }

    $id = (int) ($comment['id'] ?? 0);
    $item_type = (string) ($comment['item_type'] ?? '');
    $item_id = (int) ($comment['item_id'] ?? 0);

    switch ($item_type) {
        case '':
            return $page_name . pg_comment_view_query('', $id);

        case 'submitted_form':
            $code = (string) ($comment['reference_code'] ?? '');
            return ($code === '') ? '' : $page_name . pg_comment_view_query('?r=' . $code, $id);

        case 'product_group':
            $address_name = (string) ($comment['product_group_address_name'] ?? '');
            return ($address_name === '') ? '' : $page_name . '/' . $address_name . pg_comment_view_query('', $id);

        case 'product':
            $address_name = (string) ($comment['product_address_name'] ?? '');
            return ($address_name === '') ? '' : $page_name . '/' . $address_name . pg_comment_view_query('', $id);

        case 'calendar_event':
            return ($item_id < 1) ? '' : $page_name . pg_comment_view_query('?id=' . $item_id, $id);
    }

    return '';
}

/**
 * The address add_comment.php sends the writer back to after a post: the
 * page they posted from ($path, pg_safe_redirect_path()'s answer), without
 * the comment they answered (reply_to), the page of the thread they were on
 * (comments_page) and an earlier comment=, then comment=<the new id>, so a
 * comments widget opens the page that holds the new comment. While the
 * thread has featured comments ($featured) the view shows every comment
 * (comments=all), as before. Pure.
 *
 * The query is read with parse_str() and written again with
 * http_build_query(): a value keeps its meaning, an array parameter is
 * written with numbered keys. A path parse_url() cannot read, or one
 * without a path, gets comment=<id> appended as it is. No fragment: the
 * caller adds '#c-<id>'.
 *
 * @param mixed $path
 * @param mixed $comment_id
 * @param bool  $featured
 * @return string
 */
function pg_comment_return_url($path, $comment_id, $featured)
{
    $path = (is_scalar($path) && !is_bool($path)) ? (string) $path : '';
    $id = (is_scalar($comment_id) && !is_bool($comment_id)) ? (int) $comment_id : 0;
    $parts = parse_url($path);

    if (!is_array($parts) || !isset($parts['path'])) {
        return $path . ((strpos($path, '?') === false) ? '?' : '&') . 'comment=' . $id;
    }

    $query = array();
    parse_str(isset($parts['query']) ? $parts['query'] : '', $query);
    unset($query['reply_to'], $query['comments_page'], $query['questions_page'], $query['comment']);

    if ($featured) {
        unset($query['comments']);
        $query['comments'] = 'all';
    }

    $query['comment'] = $id;

    return $parts['path'] . '?' . http_build_query($query, '', '&');
}

/**
 * The classic comments block's view switch link, without the fragment:
 * the request's path and query with comments=all set last ($view 'all',
 * "Show All") or the comments parameter removed (any other $view, "Show
 * Featured"). The query is read with parse_str() and written again with
 * http_build_query(), so an array parameter (x[]=1) keeps working and an
 * absent query gives no '?'. The URI is split at its first '?' rather than
 * read with parse_url(), which takes '//name' for a host; a leading run
 * of slashes is written as one, so the link never leaves the site. Not escaped:
 * the caller wraps it in h(). Pure.
 *
 * @param mixed  $request_uri
 * @param string $view
 * @param bool   $in_parts the thread is drawn in pages: the page number and
 *                         the comment the address names belong to the view
 *                         that is left, so the link drops them
 * @return string
 */
function pg_comment_view_switch_url($request_uri, $view, $in_parts = false)
{
    $uri = (is_scalar($request_uri) && !is_bool($request_uri)) ? (string) $request_uri : '';
    $hash = strpos($uri, '#');

    if ($hash !== false) {
        $uri = substr($uri, 0, $hash);
    }

    $mark = strpos($uri, '?');
    $path = ($mark === false) ? $uri : substr($uri, 0, $mark);
    // A leading run of slashes or backslashes becomes one slash: '//name'
    // in an href is a link to the host "name", not to this site.
    $path = (string) preg_replace('#^[/\\\\]{2,}#', '/', $path);
    $query = array();
    parse_str(($mark === false) ? '' : substr($uri, $mark + 1), $query);
    unset($query['comments']);

    if ($in_parts) {
        unset($query['comments_page'], $query['comment']);
    }

    if ($view === 'all') {
        $query['comments'] = 'all';
    }

    $query_string = http_build_query($query, '', '&');

    return $path . (($query_string === '') ? '' : '?' . $query_string);
}

/**
 * The WHERE fragment that leaves out comments on pages in the Recycle Bin:
 * the moderation queue, its count and the greeting show only work someone
 * can act on, and a binned page is not shown on the site. $bin_folder_ids is
 * pg_recycle_bin_folder_ids()'s answer: the bin folder and its descendants.
 * The query must LEFT JOIN page ON comments.page_id = page.page_id; the
 * IS NULL arm keeps a comment whose page is gone (the join gives NULL).
 * Ids are cast to integers, ids not above 0 dropped, the rest de-duplicated
 * and sorted. No id (or a value that is not an array) gives ''. Pure.
 *
 * @param mixed $bin_folder_ids
 * @return string
 */
function pg_comment_live_page_sql($bin_folder_ids)
{
    $ids = array();

    foreach ((is_array($bin_folder_ids) ? $bin_folder_ids : array()) as $id) {
        $id = (is_scalar($id) && !is_bool($id)) ? (int) $id : 0;

        if ($id > 0) {
            $ids[$id] = $id;
        }
    }

    if (!$ids) {
        return '';
    }

    sort($ids);

    return ' AND (page.page_folder IS NULL OR page.page_folder NOT IN (' . implode(',', $ids) . '))';
}

/**
 * The name a panel screen shows for a comment's page. A page sent to the
 * Recycle Bin is renamed pgbin_<page_id>_<name> so its address is free
 * (includes/explorer/recycle_names.php); the label takes that prefix off
 * when it carries this page's own id and a name follows it. Any other name
 * is returned as it is; a name that is not a value gives ''. Pure.
 *
 * @param mixed $page_name
 * @param mixed $page_id
 * @return string
 */
function pg_comment_page_label($page_name, $page_id)
{
    if (!is_scalar($page_name) || is_bool($page_name)) {
        return '';
    }

    $page_name = (string) $page_name;
    $id = (is_scalar($page_id) && !is_bool($page_id)) ? (int) $page_id : 0;

    if ($id <= 0) {
        return $page_name;
    }

    $prefix = (defined('PG_RECYCLE_PARK_PREFIX') ? PG_RECYCLE_PARK_PREFIX : 'pgbin_') . $id . '_';

    if ((strlen($page_name) > strlen($prefix)) && (strpos($page_name, $prefix) === 0)) {
        return substr($page_name, strlen($prefix));
    }

    return $page_name;
}

// The thread as a page shows it. The plural pg_comments_* helpers decide what
// a page's comment thread is: the page's comment settings, whether the thread
// takes new comments, who reads it, which comments they read and the order
// they are drawn in. The classic comments block (get_page_content.php) asks
// them only for these decisions and keeps building its own HTML;
// add_comment.php asks the same allow-new rule. pg_comments_rows() sends the
// statements the block always sent, character for character apart from
// whitespace: rows are sorted by created_timestamp alone, so comments posted
// in the same second come in whatever order the server's plan returns for
// that statement, and a different statement (a tie-break, an extra column, a
// reshaped WHERE) could reorder them. Each helper keeps the block's loose
// comparisons on the raw values, so every PHP version answers as it did.

/**
 * Whether a page row's column holds a value equal (==) to $value. A missing
 * column, or one that is not a value (an array: the rows a first blank
 * <system> region left in the page's comments switch), is false.
 *
 * @param array  $row
 * @param string $key
 * @param mixed  $value the operand the block compares with ('1' or 1)
 * @return bool
 */
function _pg_comments_setting_is($row, $key, $value)
{
    return isset($row[$key]) && is_scalar($row[$key]) && ($row[$key] == $value);
}

/**
 * A page row's text column as a string, '' when it is missing or not a value.
 *
 * @param array  $row
 * @param string $key
 * @return string
 */
function _pg_comments_setting_text($row, $key)
{
    return (isset($row[$key]) && is_scalar($row[$key])) ? (string) $row[$key] : '';
}

/**
 * A page row's id column as a whole number, 0 when it is missing, not a
 * value, a bool or below 0.
 *
 * @param array  $row
 * @param string $key
 * @return int
 */
function _pg_comments_setting_id($row, $key)
{
    $id = (isset($row[$key]) && is_scalar($row[$key]) && !is_bool($row[$key])) ? (int) $row[$key] : 0;

    return max(0, $id);
}

/**
 * A page's comment settings, read from its page row (the page table's
 * comments_* columns, or the region's $system_region_properties). Pure.
 *
 * Each switch keeps the operator the classic block and the handlers test the
 * column with: 'enabled' (comments) and 'auto_publish'
 * (comments_automatic_publish) are == '1', 'rating' (comments_rating) is not
 * empty, every other switch is == 1. A column that is missing or not a value
 * is off, '' or 0. The classic block takes only 'enabled' and 'allow_new'
 * from here; its stars and rating field read the drawn page's
 * $comments_rating, which a named <system> region does not change.
 *
 * @param mixed $page_row the page row, an array of comments_* columns
 * @return array 'enabled', 'label', 'message', 'rating', 'allow_new',
 *               'closed_message', 'auto_publish', 'select_name',
 *               'require_login', 'attachments', 'show_date', 'admin_email',
 *               'conditional_admins', 'submitter_email_page_id',
 *               'watcher_email_page_id', 'watchers_by_submitter'
 */
function pg_comments_settings($page_row)
{
    $row = is_array($page_row) ? $page_row : array();

    return array(
        'enabled' => _pg_comments_setting_is($row, 'comments', '1'),
        'label' => _pg_comments_setting_text($row, 'comments_label'),
        'message' => _pg_comments_setting_text($row, 'comments_message'),
        'rating' => isset($row['comments_rating']) && is_scalar($row['comments_rating']) && !empty($row['comments_rating']),
        'allow_new' => _pg_comments_setting_is($row, 'comments_allow_new_comments', 1),
        'closed_message' => _pg_comments_setting_text($row, 'comments_disallow_new_comment_message'),
        'auto_publish' => _pg_comments_setting_is($row, 'comments_automatic_publish', '1'),
        'select_name' => _pg_comments_setting_is($row, 'comments_allow_user_to_select_name', 1),
        'require_login' => _pg_comments_setting_is($row, 'comments_require_login_to_comment', 1),
        'attachments' => _pg_comments_setting_is($row, 'comments_allow_file_attachments', 1),
        'show_date' => _pg_comments_setting_is($row, 'comments_show_submitted_date_and_time', 1),
        'admin_email' => _pg_comments_setting_text($row, 'comments_administrator_email_to_email_address'),
        'conditional_admins' => _pg_comments_setting_is($row, 'comments_administrator_email_conditional_administrators', 1),
        'submitter_email_page_id' => _pg_comments_setting_id($row, 'comments_submitter_email_page_id'),
        'watcher_email_page_id' => _pg_comments_setting_id($row, 'comments_watcher_email_page_id'),
        'watchers_by_submitter' => _pg_comments_setting_is($row, 'comments_watchers_managed_by_submitter', 1),
    );
}

/**
 * The page comment settings the visual designer edits, by the key the editor
 * sends them under (the hidden pg_comments* inputs, a page tab's fields).
 * Pure.
 *
 * Each key is array('kind', 'columns', 'max'):
 * - 'flag': a switch, written 1 or 0;
 * - 'page': a page id, one page for both comment e-mails (to the record's
 *   sender and to the watchers);
 * - 'text': trimmed and cut to 'max' characters; the e-mail subject fills
 *   the subject of both e-mails.
 *
 * The save (pg_designer_save_page()), the Preview's page override
 * (pg_comments_page_override()), the editor's field list (_PG_CMT_FIELDS in
 * style_designer.js, the same keys in the same order) and the editor screen
 * follow this map.
 *
 * @return array
 */
function pg_comment_editor_keys()
{
    $flag = function ($column) {
        return array('kind' => 'flag', 'columns' => array($column), 'max' => 0);
    };
    $text = function ($columns, $max) {
        return array('kind' => 'text', 'columns' => $columns, 'max' => $max);
    };

    return array(
        'pg_comments' => $flag('comments'),
        'pg_comments_label' => $text(array('comments_label'), 100),
        'pg_comments_allow_new' => $flag('comments_allow_new_comments'),
        'pg_comments_rating' => $flag('comments_rating'),
        'pg_comments_auto_publish' => $flag('comments_automatic_publish'),
        'pg_comments_show_date' => $flag('comments_show_submitted_date_and_time'),
        'pg_comments_login' => $flag('comments_require_login_to_comment'),
        'pg_comments_email_page' => array('kind' => 'page', 'columns' => array('comments_submitter_email_page_id', 'comments_watcher_email_page_id'), 'max' => 0),
        'pg_comments_email_subject' => $text(array('comments_submitter_email_subject', 'comments_watcher_email_subject'), 255),
        'pg_comments_notify_email' => $text(array('comments_administrator_email_to_email_address'), 100),
        'pg_comments_attachments' => $flag('comments_allow_file_attachments'),
        'pg_comments_select_name' => $flag('comments_allow_user_to_select_name'),
        'pg_comments_message' => $text(array('comments_message'), 255),
        'pg_comments_closed_message' => $text(array('comments_disallow_new_comment_message'), 255),
        'pg_comments_watchers_managed' => $flag('comments_watchers_managed_by_submitter'),
    );
}

/**
 * The page columns, and their values, for the comment settings the editor
 * sent (pg_comment_editor_keys()). Pure; the values are not escaped for SQL.
 *
 * Only the keys present in $fields are written; any other key is left out.
 * A switch is 1 for 1, '1' or true, else 0. A page is a whole number above 0,
 * else 0: an unsaved tab (`tab:<key>`, written once the save knows its id),
 * a negative number or anything that is not a value. A text is trimmed and
 * cut to its length in characters; anything that is not a value is ''.
 *
 * @param mixed $fields editor key => value
 * @return array column => value
 */
function pg_comment_editor_columns($fields)
{
    $out = array();

    if (!is_array($fields)) {
        return $out;
    }

    foreach (pg_comment_editor_keys() as $key => $def) {
        if (!array_key_exists($key, $fields)) {
            continue;
        }

        $raw = $fields[$key];

        if ($def['kind'] === 'flag') {
            $value = ($raw === 1 || $raw === '1' || $raw === true) ? 1 : 0;
        } elseif ($def['kind'] === 'page') {
            $value = (is_scalar($raw) && !is_bool($raw) && preg_match('/^\s*\d+\s*$/', (string) $raw)) ? (int) $raw : 0;
            $value = max(0, $value);
        } else {
            $value = (is_scalar($raw) && !is_bool($raw)) ? mb_substr(trim((string) $raw), 0, $def['max']) : '';
        }

        foreach ($def['columns'] as $column) {
            $out[$column] = $value;
        }
    }

    return $out;
}

/**
 * Whether a thread takes new comments. Pure: pg_comments_allow_new() reads
 * the item's row.
 *
 * An item's thread (an item id that is a value and != 0, the block's loose
 * test on the raw id) whose allow_new_comments_for_items row was found takes
 * them when that row's value == 1. Any other thread follows the page's
 * switch. An item id that is not a value (a forged address or post) reads as
 * no item.
 *
 * @param mixed $item_id      the thread's item id, as the caller holds it
 * @param mixed $item_setting the row's allow_new_comments, '' when the row
 *                            lacks it, null when there is no row
 * @param mixed $page_allows  the page's switch (pg_comments_settings()'s
 *                            'allow_new')
 * @return bool
 */
function pg_comments_allow_new_decision($item_id, $item_setting, $page_allows)
{
    if (is_scalar($item_id) && ($item_id != 0) && ($item_setting !== null)) {
        return is_scalar($item_setting) && ($item_setting == 1);
    }

    return (bool) $page_allows;
}

/**
 * The thread the Allow / Disallow New Comments button
 * (allow_or_disallow_new_comments.php) changes, from its posted item type and
 * item id. Pure.
 *
 * No id, an empty one or 0 is the page's own switch: a page that shows no
 * item, and a catalog or form item view page whose item was not found, whose
 * comment form follows the page's switch (pg_comments_allow_new()). A whole
 * number from 1 up with a type allow_new_comments_for_items.item_type holds
 * is that item's thread. Anything else is refused with null: an id with text
 * in it, or an item with no or an unknown type, which the table would keep
 * as a row no thread reads.
 *
 * @param mixed $item_type
 * @param mixed $item_id
 * @return array|null array('item_type' => string, 'item_id' => int)
 */
function pg_comments_allow_switch_thread($item_type, $item_id)
{
    if (is_bool($item_id) || (!is_scalar($item_id) && ($item_id !== null))) {
        return null;
    }

    $id = trim((string) $item_id);

    if (($id === '') || ($id === '0')) {
        return array('item_type' => '', 'item_id' => 0);
    }

    if (!ctype_digit($id) || (ltrim($id, '0') === '') || (strlen(ltrim($id, '0')) > 10) || ((float) $id > 4294967295)) {
        return null;
    }

    $type = is_string($item_type) ? $item_type : '';

    if (!in_array($type, array('submitted_form', 'calendar_event', 'product_group', 'product'), true)) {
        return null;
    }

    return array('item_type' => $type, 'item_id' => (int) $id);
}

/**
 * A value for a quoted SQL literal: escape() of the value as a string, '' for
 * null and for anything that is not a value. The same text the block's
 * escape($raw) gave for every value and null.
 *
 * @param mixed $value
 * @return string
 */
function _pg_comments_sql_value($value)
{
    return escape((is_scalar($value) || ($value === null)) ? (string) $value : '');
}

/**
 * Whether the thread (page, item type, item id) takes new comments: an
 * item's own switch in allow_new_comments_for_items when it has one, else
 * the page's. The classic comment form and add_comment.php ask the same.
 *
 * Only an item's thread (pg_comments_allow_new_decision()) is looked up, with
 * the statement both callers always sent; the first row decides. A failed
 * query ends on the db helpers' error page.
 *
 * @param mixed    $page_id
 * @param mixed    $item_type
 * @param mixed    $item_id
 * @param mixed    $page_allows the page's switch, as pg_comments_settings()
 *                              reads it ('allow_new')
 * @param callable $fetch       runs a SELECT and returns its rows (db_items)
 * @return bool
 */
function pg_comments_allow_new($page_id, $item_type, $item_id, $page_allows, $fetch = 'db_items')
{
    $setting = null;

    if (is_scalar($item_id) && ($item_id != 0)) {
        $rows = call_user_func($fetch,
            "SELECT allow_new_comments
            FROM allow_new_comments_for_items
            WHERE
                (page_id = '" . _pg_comments_sql_value($page_id) . "')
                AND (item_id = '" . _pg_comments_sql_value($item_id) . "')
                AND (item_type = '" . _pg_comments_sql_value($item_type) . "')");

        if (is_array($rows) && isset($rows[0]) && is_array($rows[0])) {
            $setting = isset($rows[0]['allow_new_comments']) ? $rows[0]['allow_new_comments'] : '';
        }
    }

    return pg_comments_allow_new_decision($item_id, $setting, $page_allows);
}

/**
 * Who reads a thread. Pure: pg_comments_viewer() takes the user and the
 * session from the request.
 *
 * - 'staff': edit access to the page; reads every comment.
 * - 'form_editor': the signed-in user ($user_id > 0) is the shown record's
 *   form editor: the record names a username that is not '' and its editor
 *   id is that user. Reads every comment, as staff. Never on a thread that
 *   is not a record's ($record_form null).
 * - 'own_ids': this browser session's comments, perhaps still awaiting
 *   approval, as positive whole numbers in the session's order (duplicates
 *   kept); none for the search index.
 * - 'search_index': the search index stores what an anonymous visitor reads,
 *   so it reads the published comments only, whoever runs it.
 *
 * The array is the viewer pg_comment_parent_ok() and pg_comment_reply_to()
 * take.
 *
 * @param mixed $staff        edit access to the page
 * @param mixed $record_form  the shown record's form (form_editor_user_id,
 *                            form_editor_username), null for a thread that is
 *                            not a record's
 * @param mixed $search_index the page is drawn for the search index
 * @param mixed $user_id      the signed-in user's id, 0 when signed out
 * @param mixed $session_ids  $_SESSION['software']['added_comments']
 * @return array 'staff' (bool), 'form_editor' (bool), 'own_ids' (int[]),
 *               'search_index' (bool)
 */
function pg_comments_viewer_decision($staff, $record_form, $search_index, $user_id, $session_ids)
{
    $uid = (is_scalar($user_id) && !is_bool($user_id)) ? (int) $user_id : 0;
    $form_editor = false;

    if (is_array($record_form) && ($uid > 0)) {
        $name = isset($record_form['form_editor_username']) ? $record_form['form_editor_username'] : null;
        $editor = isset($record_form['form_editor_user_id']) ? $record_form['form_editor_user_id'] : null;
        $form_editor = is_scalar($name) && ((string) $name !== '')
            && is_scalar($editor) && !is_bool($editor) && ((int) $editor === $uid);
    }

    $own_ids = array();

    if (!$search_index && is_array($session_ids)) {
        foreach ($session_ids as $id) {
            if (is_scalar($id) && !is_bool($id) && ((int) $id > 0)) {
                $own_ids[] = (int) $id;
            }
        }
    }

    return array(
        'staff' => (bool) $staff,
        'form_editor' => $form_editor,
        'own_ids' => $own_ids,
        'search_index' => (bool) $search_index,
    );
}

/**
 * Who reads a thread on this request (pg_comments_viewer_decision()): the
 * signed-in user and this browser session's comments.
 *
 * @param mixed $staff        edit access to the page
 * @param mixed $record_form  the shown record's form (form_editor_user_id,
 *                            form_editor_username), or null for a thread that
 *                            is not a record's
 * @param mixed $search_index the page is drawn for the search index
 * @return array as pg_comments_viewer_decision() returns it
 */
function pg_comments_viewer($staff, $record_form, $search_index = false)
{
    $user_id = (defined('USER_LOGGED_IN') && USER_LOGGED_IN && defined('USER_ID')) ? USER_ID : 0;
    $session_ids = (isset($_SESSION['software']['added_comments']) && is_array($_SESSION['software']['added_comments']))
        ? $_SESSION['software']['added_comments']
        : array();

    return pg_comments_viewer_decision($staff, $record_form, $search_index, $user_id, $session_ids);
}

/**
 * The SQL of the other pages a record has comments on, as a list of ids, NULL
 * for none: read with the record itself, so a record whose comments stand on
 * one page costs no query of its own. The counter rows name the pages, a few
 * a record, and the thread's index says whether one has a comment. Pure.
 *
 * @param mixed  $page_id the page the record is read for
 * @param string $record  the column that names the record
 * @return string
 */
function pg_comment_elsewhere_sql($page_id, $record = 'forms.id')
{
    return "(SELECT GROUP_CONCAT(DISTINCT pg_other.page_id) FROM submitted_form_info AS pg_other
        WHERE pg_other.submitted_form_id = " . $record . " AND pg_other.page_id != '" . (int) $page_id . "'
            AND EXISTS (SELECT 1 FROM comments WHERE comments.page_id = pg_other.page_id
                AND comments.item_type = 'submitted_form' AND comments.item_id = pg_other.submitted_form_id))";
}

/**
 * The comment a reply answers as an e-mail may name it: one on a page the
 * record left only while everybody reads that page, since the e-mail goes to
 * people who may not open it.
 *
 * @param mixed $parent  the answered comment's row (page_id), null for none
 * @param mixed $page_id the reply's page
 * @return array|null
 */
function pg_comment_parent_told($parent, $page_id)
{
    if (!is_array($parent) || ((int) $parent['page_id'] === (int) $page_id)) {
        return is_array($parent) ? $parent : null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_record_threads.php');
    $page = pg_comment_record_page_facts(array($parent['page_id']))[(int) $parent['page_id']] ?? null;

    return (($page !== null) && pg_comment_record_open_to_all($page)) ? $parent : null;
}

/**
 * The pages a comment on a record is read on by this visitor when the page it
 * was written on no longer shows the record, none when there is none
 * (pg_comment_record_read_pages()). For the doors that name one comment: its
 * like, its writer's edit, the panel's link to it.
 *
 * @param array $comment page_id, item_type, item_id
 * @return int[]
 */
function pg_comment_read_elsewhere(array $comment)
{
    if (pg_comment_record_id($comment['item_type'], $comment['item_id']) <= 0) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_record_threads.php');

    return pg_comment_record_read_pages($comment);
}

/**
 * Of pg_comment_read_elsewhere(), the first page whose comments widget has a
 * switch on (likes, the writer's own edit), else the first page.
 *
 * @param array  $comment page_id, item_type, item_id
 * @param string $switch  as pg_comment_likes_page_decision() takes it
 * @return int 0 when the comment is read nowhere
 */
function pg_comment_read_elsewhere_with(array $comment, $switch = 'pg_comment_likes_switch')
{
    $pages = pg_comment_read_elsewhere($comment);
    pg_widget_load('comments');

    foreach ($pages as $id) {
        if (pg_comment_likes_page_decision(pg_comment_likes_page_widgets($id), pg_comments_page_facts($id)['blocks'], 'standard', $switch)) {
            return $id;
        }
    }

    return $pages[0] ?? 0;
}

/**
 * Whether the request draws for its own visitor: not for the search index and
 * not for the editor's Preview or the SEO pass, which draw what everybody
 * reads.
 *
 * @return bool
 */
function pg_comment_own_session()
{
    return !(defined('UPDATE_SEARCH_INDEX') && (UPDATE_SEARCH_INDEX === true))
        && !(function_exists('pg_seo_rendering') && pg_seo_rendering());
}

/**
 * The viewer with the threads of the pages the shown record left
 * ('left_pages', includes/fn/comment_record_threads.php). Unchanged for a
 * record whose comments stand on one page.
 *
 * @param mixed $viewer  as pg_comments_viewer() returns it
 * @param mixed $page_id the page the record is shown on
 * @param mixed $record  pg_sw_record_comment_context(), null for no record
 * @param bool  $session false for a render that is not the visitor's own
 * @return array
 */
function pg_comments_viewer_left($viewer, $page_id, $record, $session = true)
{
    $viewer = is_array($viewer) ? $viewer : array();
    $form = (is_array($record) && is_array($record['form'] ?? null)) ? $record['form'] : array();

    if ((string) ($form['elsewhere'] ?? '') === '') {
        return $viewer;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_record_threads.php');
    $viewer['left_pages'] = pg_comment_record_left_pages($page_id, $form, explode(',', $form['elsewhere']), $session);

    return $viewer;
}

/**
 * The viewer as the comments of one page know them: on a page the record left
 * they are staff only when they may edit that page. Pure.
 *
 * @param mixed $viewer      pg_comments_viewer_left()
 * @param mixed $row_page_id the page a comment was written on, 0 or none for
 *                           the drawn page
 * @return array
 */
function pg_comments_viewer_on($viewer, $row_page_id)
{
    $viewer = is_array($viewer) ? $viewer : array();
    $left = $viewer['left_pages'][(int) $row_page_id] ?? null;

    if ($left !== null) {
        $viewer['staff'] = !empty($left['staff']);
    }

    return $viewer;
}

/**
 * The SQL filter of an item's thread, as the classic block wrote it: an AND
 * clause on item_id and item_type, each value escaped (anything that is not
 * a value reads ''). Null, or anything that is not an array, gives '': every
 * comment on the page, as the block reads a page that shows no item,
 * whatever item a comment was posted for. The block's watcher queries take
 * the same text.
 *
 * @param mixed $thread array('item_type' => ..., 'item_id' => ...), or null
 * @return string
 */
function pg_comments_thread_sql($thread)
{
    if (!is_array($thread)) {
        return '';
    }

    return " AND (item_id = '" . _pg_comments_sql_value(isset($thread['item_id']) ? $thread['item_id'] : null) . "')"
        . " AND (item_type = '" . _pg_comments_sql_value(isset($thread['item_type']) ? $thread['item_type'] : null) . "')";
}

/**
 * The SQL filter of the comments a viewer reads, as the classic block wrote
 * it: none for staff and the form editor; otherwise the published comments
 * and the viewer's own of this session, one (comments.id = 'N') each; the
 * published only for the search index. A viewer that is not an array is
 * nobody.
 *
 * @param mixed $viewer as pg_comments_viewer() returns it
 * @return string
 */
function pg_comments_visible_sql($viewer)
{
    $viewer = is_array($viewer) ? $viewer : array();
    $search_index = !empty($viewer['search_index']);

    if ((!empty($viewer['staff']) || !empty($viewer['form_editor'])) && !$search_index) {
        return '';
    }

    $own = '';

    if (!$search_index && isset($viewer['own_ids']) && is_array($viewer['own_ids'])) {
        foreach ($viewer['own_ids'] as $id) {
            if (!is_scalar($id) || is_bool($id) || ((int) $id <= 0)) {
                continue;
            }

            if ($own !== '') {
                $own .= " OR ";
            }

            $own .= "(comments.id = '" . (int) $id . "')";
        }

        if ($own !== '') {
            $own = " OR (" . $own . ")";
        }
    }

    return " AND ((comments.published = '1')" . $own . ")";
}

/**
 * Whether only the featured comments are read. Pure.
 *
 * Only in the 'filter' mode (the classic block's), while featured comments
 * exist, and when ?comments is unset or exactly 'featured': the same answer
 * as the block's isset($_GET['comments']) == false ||
 * $_GET['comments'] == 'featured' for every value ?comments can carry. The
 * widget's 'first' and 'none' modes never filter.
 *
 * @param mixed $has_featured whether the thread has featured comments
 * @param mixed $mode         'filter', 'first' or 'none'
 * @param mixed $view         the ?comments value, null when unset
 * @return bool
 */
function pg_comments_featured_filter($has_featured, $mode, $view)
{
    return ($mode === 'filter') && $has_featured && (($view === null) || (is_string($view) && ($view === 'featured')));
}

/**
 * The first value of the first row as a whole number, 0 for no row or a
 * value that is not one.
 *
 * @param mixed $rows
 * @return int
 */
function _pg_comments_first_int($rows)
{
    if (!is_array($rows) || !isset($rows[0]) || !is_array($rows[0]) || !$rows[0]) {
        return 0;
    }

    $value = reset($rows[0]);

    return (is_scalar($value) && !is_bool($value)) ? (int) $value : 0;
}

/**
 * How many comments the classic comments block draws at once. A thread with
 * more is drawn in pages of this many; one with as many or fewer is drawn
 * whole, as it always was.
 */
if (!defined('PG_COMMENTS_BLOCK_PAGE')) {
    define('PG_COMMENTS_BLOCK_PAGE', 200);
}

/**
 * Which part of a long thread a page of it holds. Page 1 is the newest
 * comments, the last page the oldest ones, which may be fewer. Pure.
 *
 * @param int  $total     the thread's comments, more than $size
 * @param int  $size      comments a page
 * @param int  $requested the page asked for by number, 0 for none; a number
 *                        past the end reads as the last page
 * @param int  $newer     without a number: how many comments are newer than
 *                        the one the address names, 0 for none named
 * @param bool $newest_first the thread is drawn newest first (reviews)
 * @return array 'page', 'pages', 'total', 'skip' (the comments newer than
 *               this page's), 'before' (the comments drawn before this
 *               page's first one when the thread is drawn whole)
 */
function pg_comments_part($total, $size, $requested, $newer, $newest_first)
{
    $size = max(1, (int) $size);
    $total = max(0, (int) $total);
    $pages = max(1, (int) ceil($total / $size));
    $page = ((int) $requested > 0) ? (int) $requested : intdiv(max(0, (int) $newer), $size) + 1;
    $page = min($page, $pages);
    $skip = ($page - 1) * $size;

    return array(
        'page' => $page,
        'pages' => $pages,
        'total' => $total,
        'skip' => $skip,
        'before' => $newest_first ? $skip : max(0, $total - $skip - $size),
    );
}

/**
 * The page links under a part of a thread, '' for a thread drawn whole. A
 * Bootstrap page gets the comments widget's own links; a classic theme gets
 * the classic catalog's, whose classes every site's stylesheet covers. Both
 * end at the comments' anchor.
 *
 * @param array|null $part      pg_comments_part()
 * @param bool       $bootstrap the page draws Bootstrap's markup
 * @param string     $address   the request address, in the view shown
 *                              (pg_comment_view_switch_url())
 * @return string HTML
 */
function pg_comments_part_links_html($part, $bootstrap, $address)
{
    if (!is_array($part) || ($part['pages'] <= 1)) {
        return '';
    }

    if ($bootstrap) {
        return pg_sw_pagination_html('comments_page', $part['page'], $part['pages'], 'software_comments');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog_pages.php');

    return pg_catalog_browse_links_html($part['page'], $part['pages'], $address, 'comments_page', 'software_comments');
}

/**
 * The comments a viewer reads on a thread, oldest first (a product's reviews
 * newest first), with the counts the classic block shows.
 *
 * Sends, in this order, the block's three statements: the count of what the
 * viewer reads, the count of the featured ones among them, then the rows; a
 * review thread sends no featured count.
 * When only the featured comments are read (pg_comments_featured_filter()),
 * the rows statement alone filters them, so the count is of all.
 *
 * The default statements must not change: no tie-break and no extra column.
 * Rows are sorted by created_timestamp alone, and the order of comments
 * posted in the same second is whatever the server's plan returns for the
 * statement.
 *
 * Options:
 * - 'featured': 'filter' (default, the block's) reads only the featured
 *   comments while some exist and the view is null (?comments unset) or
 *   exactly 'featured' (pg_comments_featured_filter()); '', 'all' or any
 *   other string reads every comment. Any other mode applies no filter, and
 *   the caller pins or ignores featured comments.
 * - 'view': the ?comments value; pass null, not '', when ?comments is unset,
 *   or the filter mode reads every comment.
 * - 'parent_id': true adds comments.parent_id after created_timestamp
 *   (0 AS parent_id before 11.0.31). The block never asks.
 * - 'thread_key': true adds comments.item_type and comments.item_id after
 *   those, so a caller that reads every comment on a page (a null thread)
 *   knows which thread each row belongs to. The block never asks.
 * - 'review': whether the thread is a product's reviews; unset, it is asked
 *   of pg_review_gate_applies() (false for a null thread). A review thread
 *   reads only verified purchases (pg_review_verified_filter_sql('yes')) in
 *   the count and the rows, newest first, and never counts or filters the
 *   featured ones: Turkish advertising rules let a store show only verified
 *   purchasers' reviews and forbid ordering them to its liking. A comment
 *   from before the 11.0.14 columns and a staff comment under a product are
 *   not shown there.
 * - 'kind': 'questions' reads only a product's questions and their answers
 *   (includes/fn/product_questions.php) and is never a review read;
 *   'comments' leaves those out. Unset, or before 11.0.148, no kind filter.
 *   Either adds comments.kind and comments.answer_of to the rows ('comment'
 *   and 0 before the step).
 *
 * - 'likes': true adds comments.like_count after those (0 AS like_count
 *   before 11.0.330, pg_comment_likes_ready()). The block never asks.
 * - 'edited': true adds comments.last_modified_user_id and
 *   comments.last_modified_timestamp after those, for the "Edited" mark
 *   (pg_comment_own_edited()). The block never asks.
 * - 'part': array('size', 'page', 'comment') reads one page of a thread that
 *   has more than 'size' comments (pg_comments_part()): the page asked for by
 *   number, else the one that holds the comment 'comment' names, else the
 *   newest. The rows keep the order of the whole thread; comments of one
 *   second are ordered by id there, so that no page repeats or loses one. A
 *   named comment leaves the featured filter, as it does in the comments
 *   widget. A thread of 'size' comments or fewer sends the statements above,
 *   unchanged. The answer's 'part' is null for a thread read whole.
 *
 * A record that left other pages ($viewer['left_pages'],
 * pg_comments_viewer_left()) is read with their threads: one statement, each
 * row with its page_id, and the counts taken from the rows.
 *
 * A failed query ends on the db helpers' error page.
 *
 * @param mixed    $page_id
 * @param mixed    $thread  pg_comments_thread_sql()'s thread, null for every
 *                          comment on the page
 * @param mixed    $viewer  as pg_comments_viewer() returns it
 * @param mixed    $options see above
 * @param callable $fetch   runs a SELECT and returns its rows (db_items)
 * @return array 'count' (int), 'has_featured' (bool), 'featured_view'
 *               (bool), 'rows' (the rows as read, a list), 'review'
 *               (bool, rows newest first); with the 'part' option also
 *               'part' (pg_comments_part(), null) and 'in_parts' (whether the
 *               thread has more comments than a page holds, whatever the view)
 */
function pg_comments_rows($page_id, $thread, $viewer, $options = array(), $fetch = 'db_items')
{
    $options = is_array($options) ? $options : array();
    $mode = (isset($options['featured']) && is_string($options['featured'])) ? $options['featured'] : 'filter';
    $view = array_key_exists('view', $options) ? $options['view'] : null;
    $page = _pg_comments_sql_value($page_id);
    $where = pg_comments_thread_sql($thread) . pg_comments_visible_sql($viewer);

    $kind = (isset($options['kind']) && in_array($options['kind'], array('questions', 'comments'), true)) ? $options['kind'] : '';
    $where .= pg_product_question_kind_sql($kind, ($kind !== '') && pg_product_questions_ready());

    if ($kind === 'questions') {
        $review = false;
    } elseif (array_key_exists('review', $options)) {
        $review = ($options['review'] === true);
    } else {
        $review = is_array($thread) && function_exists('pg_review_gate_applies')
            && pg_review_gate_applies(isset($thread['item_type']) ? $thread['item_type'] : '', isset($thread['item_id']) ? $thread['item_id'] : 0);
    }

    if ($review) {
        $where .= " AND (" . pg_review_verified_filter_sql('yes') . ")";
    }

    $size = isset($options['part']['size']) ? max(0, (int) $options['part']['size']) : 0;
    $asked_page = $size ? max(0, (int) ($options['part']['page'] ?? 0)) : 0;
    $asked_comment = $size ? max(0, (int) ($options['part']['comment'] ?? 0)) : 0;

    // A record that left other pages: their threads are read with this one in
    // one statement, and the counts are taken from its rows.
    $left = (is_array($thread) && is_array($viewer)) ? (array) ($viewer['left_pages'] ?? array()) : array();
    $scope = "comments.page_id = '" . $page . "'";

    if ($left) {
        $page_ids = array_merge(array((int) $page_id), array_map('intval', array_keys($left)));
        $seen = array();

        foreach ($page_ids as $id) {
            $seen[] = "((comments.page_id = '" . $id . "')" . pg_comments_visible_sql(pg_comments_viewer_on($viewer, $id)) . ")";
        }

        $scope = "comments.page_id IN (" . implode(',', $page_ids) . ")";
        $where = pg_comments_thread_sql($thread) . " AND (" . implode(' OR ', $seen) . ")"
            . pg_product_question_kind_sql($kind, ($kind !== '') && pg_product_questions_ready());
    }

    $count = $left ? 0 : _pg_comments_first_int(call_user_func($fetch,
        "SELECT COUNT(*) FROM comments WHERE comments.page_id = '" . $page . "'" . $where));

    $in_parts = ($size > 0) && ($count > $size);

    if ($in_parts && ($asked_comment > 0)) {
        $view = 'all';
    }

    $has_featured = false;
    $featured_view = false;
    $total = $count;

    if (!$review && !$left) {
        $featured_count = _pg_comments_first_int(call_user_func($fetch,
            "SELECT COUNT(*)
            FROM comments
            WHERE
                (comments.page_id = '" . $page . "')
                " . $where . "
                AND comments.featured = '1'"));

        $has_featured = ($featured_count > 0);
        $featured_view = pg_comments_featured_filter($has_featured, $mode, $view);
    }

    if ($featured_view) {
        $where .= " AND (comments.featured = '1')";
        $total = $featured_count;
    }

    // One page of a long thread: its ids first, so that the joins and the long
    // texts are read for the comments shown only.
    $order = "comments.created_timestamp " . ($review ? 'DESC' : 'ASC');
    $part = null;

    if ($in_parts && ($total > $size)) {
        $from = "FROM comments WHERE comments.page_id = '" . $page . "'" . $where;
        $newer = 0;

        if (($asked_page === 0) && ($asked_comment > 0)) {
            $named = call_user_func($fetch, "SELECT comments.created_timestamp " . $from . " AND comments.id = '" . $asked_comment . "'");

            if (is_array($named) && $named) {
                $at = _pg_comments_first_int($named);
                $newer = _pg_comments_first_int(call_user_func($fetch,
                    "SELECT COUNT(*) " . $from . " AND ((comments.created_timestamp > '" . $at . "')"
                    . " OR ((comments.created_timestamp = '" . $at . "') AND (comments.id > '" . $asked_comment . "')))"));
            }
        }

        $part = pg_comments_part($total, $size, $asked_page, $newer, $review);
        $ids = array(0);

        foreach ((array) call_user_func($fetch, "SELECT comments.id " . $from
            . " ORDER BY comments.created_timestamp DESC, comments.id DESC LIMIT " . $size . " OFFSET " . $part['skip']) as $row) {
            $ids[] = (int) $row['id'];
        }

        $where .= " AND comments.id IN (" . implode(',', $ids) . ")";
        $order .= ", comments.id " . ($review ? 'DESC' : 'ASC');
    }

    $parent = '';

    if (!empty($options['parent_id'])) {
        $parent = pg_comment_replies_ready()
            ? ",
            comments.parent_id"
            : ",
            0 AS parent_id";
    }

    if ($kind !== '') {
        $parent .= pg_product_questions_ready()
            ? ",
            comments.kind,
            comments.answer_of"
            : ",
            'comment' AS kind,
            0 AS answer_of";
    }

    if (!empty($options['thread_key'])) {
        $parent .= ",
            comments.item_type,
            comments.item_id";
    }

    if (!empty($options['likes'])) {
        $parent .= pg_comment_likes_ready()
            ? ",
            comments.like_count"
            : ",
            0 AS like_count";
    }

    if (!empty($options['edited'])) {
        $parent .= ",
            comments.last_modified_user_id,
            comments.last_modified_timestamp";
    }

    if ($left) {
        $parent .= ",
            comments.page_id";
    }

    $rows = call_user_func($fetch,
        "SELECT
            comments.id,
            comments.name,
            comments.message,
            files.name as file_name,
            files.size as file_size,
            comments.published,
            comments.publish_date_and_time,
            comments.publish_cancel,
            comments.featured,
            comments.rating,
            " . (pg_reviews_ready() ? "comments.verified_order_id," : "0 AS verified_order_id,") . "
            " . (pg_review_replies_ready() ? "comments.seller_reply, comments.seller_reply_at," : "'' AS seller_reply, 0 AS seller_reply_at,") . "
            user.user_username as username,
            user.user_role,
            user.user_id,
            user.user_badge,
            user.user_badge_label,
            comments.created_timestamp" . $parent . "
        FROM comments
        LEFT JOIN files ON comments.file_id = files.id
        LEFT JOIN user ON comments.created_user_id = user.user_id
        WHERE " . $scope . $where . "
        ORDER BY " . $order . ($left ? ', comments.id ASC' : ''));

    if ($left) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_record_threads.php');
        $rows = pg_comment_record_rows_once((array) $rows, (int) $page_id);
        $featured = array_values(array_filter($rows, function ($row) {
            return (string) $row['featured'] === '1';
        }));
        $count = count($rows);
        $in_parts = ($size > 0) && ($count > $size);
        $view = ($in_parts && ($asked_comment > 0)) ? 'all' : $view;
        $has_featured = (count($featured) > 0);
        $featured_view = pg_comments_featured_filter($has_featured, $mode, $view);
        $rows = $featured_view ? $featured : $rows;

        // A long thread's page is cut from the rows, which stand oldest first.
        if ($in_parts && (count($rows) > $size)) {
            $at = array_search($asked_comment, array_map('intval', array_column($rows, 'id')), true);
            $part = pg_comments_part(count($rows), $size, $asked_page, ($at === false) ? 0 : count($rows) - 1 - $at, false);
            $rows = array_slice($rows, $part['before'], count($rows) - $part['skip'] - $part['before']);
        }
    }

    return array(
        'count' => $count,
        'has_featured' => $has_featured,
        'featured_view' => $featured_view,
        'rows' => is_array($rows) ? array_values($rows) : array(),
        'review' => $review,
    ) + ($size ? array('part' => $part, 'in_parts' => $in_parts) : array());
}

/**
 * A row's id column as a whole number, 0 when it is missing, not a value, a
 * bool or below 0.
 *
 * @param mixed  $row
 * @param string $key
 * @return int
 */
function _pg_comments_row_int($row, $key)
{
    return (is_array($row) && isset($row[$key]) && is_scalar($row[$key]) && !is_bool($row[$key])) ? max(0, (int) $row[$key]) : 0;
}

/**
 * The order a thread's comments are drawn in. Pure.
 *
 * - 'threaded': depth-first under each top-level comment, replies in the
 *   order read; the depth is capped at $max_depth (1-3; anything else
 *   clamps, default 1): a reply deeper than that is drawn at the cap and
 *   keeps its real parent for its quote.
 * - any other layout ('flat'): the order read, every depth 0.
 *
 * A reply's parent counts only when it is among the rows (the first row with
 * that id). A parent that is not (deleted, someone else's pending comment,
 * cut by the featured filter) or the comment itself makes a top-level
 * comment, as do rows without parent_id (the classic block's). A loop is cut
 * at the first of its rows met walking up from each row in the order read;
 * that row becomes top-level. Entries that are not rows are skipped. The walk keeps its own stack, so a
 * long thread needs no recursion.
 *
 * The comments widget is the first caller; the classic block ignores
 * parent_id and draws the order read.
 *
 * @param mixed $rows      comment rows (id, parent_id, ...), oldest first
 * @param mixed $layout    'threaded' or 'flat'
 * @param mixed $max_depth 1-3
 * @return array one entry per row: 'row' (the row as given), 'id',
 *               'parent_id' (the parent among the rows, else 0), 'depth',
 *               'root_id' (its top-level comment), 'replies' (direct replies
 *               among the rows)
 */
function pg_comments_thread_order($rows, $layout, $max_depth)
{
    $threaded = ($layout === 'threaded');
    $cap = (is_scalar($max_depth) && !is_bool($max_depth)) ? (int) $max_depth : 1;
    $cap = min(3, max(1, $cap));

    $list = array();

    foreach ((is_array($rows) ? $rows : array()) as $row) {
        if (is_array($row)) {
            $list[] = $row;
        }
    }

    $count = count($list);

    if ($count === 0) {
        return array();
    }

    $ids = array();
    $first = array();

    foreach ($list as $i => $row) {
        $ids[$i] = _pg_comments_row_int($row, 'id');

        if (($ids[$i] > 0) && !isset($first[$ids[$i]])) {
            $first[$ids[$i]] = $i;
        }
    }

    // Each row's link to the row it answers, -1 for none.
    $link = array();

    foreach ($list as $i => $row) {
        $parent = _pg_comments_row_int($row, 'parent_id');
        $link[$i] = (($parent > 0) && isset($first[$parent]) && ($first[$parent] !== $i)) ? $first[$parent] : -1;
    }

    // Break loops. Walking up from each row in the order read (0 not seen,
    // 1 on this walk, 2 done), a row met twice on the same walk closes a
    // loop and is cut from its parent.
    $state = array_fill(0, $count, 0);

    for ($i = 0; $i < $count; $i++) {
        $path = array();
        $p = $i;

        while (($p !== -1) && ($state[$p] === 0)) {
            $state[$p] = 1;
            $path[] = $p;
            $p = $link[$p];
        }

        if (($p !== -1) && ($state[$p] === 1)) {
            $link[$p] = -1;
        }

        foreach ($path as $q) {
            $state[$q] = 2;
        }
    }

    $children = array_fill(0, $count, array());
    $roots = array();

    for ($i = 0; $i < $count; $i++) {
        if ($link[$i] === -1) {
            $roots[] = $i;
        } else {
            $children[$link[$i]][] = $i;
        }
    }

    // Depth-first from each top-level row, replies in the order read.
    $order = array();
    $depth = array();
    $root = array();

    foreach ($roots as $r) {
        $stack = array(array($r, 0));

        while ($stack) {
            list($n, $d) = array_pop($stack);
            $order[] = $n;
            $depth[$n] = $d;
            $root[$n] = $r;

            for ($c = count($children[$n]) - 1; $c >= 0; $c--) {
                $stack[] = array($children[$n][$c], $d + 1);
            }
        }
    }

    $out = array();

    foreach (($threaded ? $order : array_keys($list)) as $i) {
        $out[] = array(
            'row' => $list[$i],
            'id' => $ids[$i],
            'parent_id' => ($link[$i] === -1) ? 0 : $ids[$link[$i]],
            'depth' => $threaded ? min($depth[$i], $cap) : 0,
            'root_id' => $ids[$root[$i]],
            'replies' => count($children[$i]),
        );
    }

    return $out;
}

/**
 * A page's comment label as stored, with the English default the Edit Page
 * screen used to fill in ('Comment') read as no label: that word was saved on
 * the first save of any page and kept the site's language word (lang('Comment'),
 * "Yorum") from being shown.
 *
 * @param string $label page.comments_label
 * @return string the label, or '' for none
 */
function pg_comment_label_stored($label)
{
    $label = (string) $label;

    return (trim($label) === 'Comment') ? '' : $label;
}

/**
 * The comment label as the start of a line ("Yanıt: ..."): its first letter
 * in upper case, multibyte-safe, with Turkish dotted i as İ. A template's
 * reply label is lower case on purpose, to read as a noun inside sentences.
 *
 * @param string $label    the label as shown
 * @param string $language the language code the text is written in
 * @return string
 */
function pg_comment_label_line_start($label, $language)
{
    $label = (string) $label;

    if ($label === '') {
        return '';
    }

    $first = mb_substr($label, 0, 1, 'UTF-8');
    $first = (($first === 'i') && (strpos((string) $language, 'tr') === 0)) ? 'İ' : mb_strtoupper($first, 'UTF-8');

    return $first . mb_substr($label, 1, null, 'UTF-8');
}

/**
 * The UPDATE with which the general job publishes a scheduled comment whose
 * time has come. It changes the row only while the comment is still
 * unpublished and still carries the time the job read, so of two job runs
 * that overlap (a slow tick and the next one, or a manager starting the job
 * by hand) exactly one claims it, and a comment whose time was changed or
 * cleared in between is left alone. The caller sends the comment e-mails
 * only when one row changed. Pure.
 *
 * @param int    $comment_id
 * @param string $due publish_date_and_time as the job read it
 * @return string
 */
function pg_comment_schedule_claim_sql($comment_id, $due)
{
    // The created time moves to now so the comment sits in logical order.
    return
        "UPDATE comments
        SET
            published = '1',
            publish_date_and_time = '',
            publish_cancel = '0',
            created_timestamp = UNIX_TIMESTAMP()
        WHERE
            (id = '" . (int) $comment_id . "')
            AND (published = '0')
            AND (publish_date_and_time = '" . e((string) $due) . "')";
}
