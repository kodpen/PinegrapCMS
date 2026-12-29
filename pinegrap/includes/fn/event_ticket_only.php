<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Products that are sold only through a date of a calendar event: a ticket
 * put into a cart without its date would be paid for and hold no place. A set
 * with such a product in it is held to the same rule. One
 * function answers which products those are (pg_event_ticket_only()), and
 * every door that writes a cart line asks it; add_order_item() refuses the
 * line itself.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * SQL condition, true for a product that is nothing but a ticket once an
 * event sells it: it ships nothing, keeps no stock of its own, and is no set,
 * gift card, donation or subscription, nor gives membership days or folder
 * access. "Gives tickets" does not count: such a ticket has no place on a
 * date either. Pure but for the schema question.
 *
 * @return string over products
 */
function pg_event_ticket_nothing_else_sql()
{
    return "(products.shippable = 0) AND (products.inventory = 0) AND (products.gift_card = 0)
        AND (products.selection_type <> 'donation') AND (COALESCE(products.recurring, 0) = 0)
        AND (COALESCE(products.membership_renewal, 0) = 0) AND (COALESCE(products.grant_private_access, 0) = 0)"
        . (pg_schema_has('products', 'bundle') ? " AND (products.bundle = 0)" : '');
}

/**
 * The first occurrence of an event whose end has not passed: 0 for the
 * event's own date, a repeat's number for a repeating one, null when nothing
 * is left. Pure.
 *
 * @param array $event      calendar_events row
 * @param array $exceptions the event's removed occurrence numbers
 * @param int   $now        timestamp
 * @return int|null
 */
function pg_event_ticket_open_occurrence(array $event, array $exceptions, $now)
{
    $first = substr((string) $event['start_time'], 0, 10);
    $repeats = ((string) ($event['recurrence'] ?? '') === '1');

    if ((!$repeats || !in_array(0, array_map('intval', $exceptions), true))
        && !pg_calendar_occurrence_ended($first, $event['start_time'], $event['end_time'], $now)) {
        return 0;
    }

    $number = pg_calendar_event_next_repeat($event, $exceptions, $now);

    return ($number > 0) ? $number : null;
}

/**
 * Whether any event of the site takes reservations at all: a shop without one
 * is asked this once a request and nothing else.
 *
 * @param bool $forget true asks again
 * @return bool
 */
function pg_event_ticket_any($forget = false)
{
    static $any = null;

    if ($forget || ($any === null)) {
        $any = defined('CALENDARS') && (CALENDARS == true)
            && (bool) db_values("SELECT id FROM calendar_events WHERE (published = 1) AND (reservations = 1) LIMIT 1");
    }

    return $any;
}

/**
 * The parts of the sets among some products, in the sets' order. Read for all
 * at once and kept for the request.
 *
 * @param int[] $product_ids
 * @param bool  $forget true empties what was read
 * @return array set id => part id => the part's name; no key for a product
 *               that is no set
 */
function pg_event_ticket_set_parts(array $product_ids, $forget = false)
{
    static $read = array();

    if ($forget) {
        $read = array();
    }

    $wanted = array_diff($product_ids, array_keys($read));

    if ($wanted) {
        $read += array_fill_keys($wanted, array());

        foreach (pg_bundles_ready() ? (array) db_items(
            "SELECT product_bundle_items.bundle_id, product_bundle_items.product_id, products.name, products.short_description
            FROM product_bundle_items
            INNER JOIN products ON products.id = product_bundle_items.product_id
            INNER JOIN products AS sets ON (sets.id = product_bundle_items.bundle_id) AND (sets.bundle = 1)
            WHERE product_bundle_items.bundle_id IN (" . implode(',', $wanted) . ")
            ORDER BY product_bundle_items.sort_order, product_bundle_items.id") : array() as $row) {
            $read[(int) $row['bundle_id']][(int) $row['product_id']] = (string) pg_tr_data_text(pg_product_store_name($row['short_description'], $row['name']));
        }
    }

    return array_filter(array_intersect_key($read, array_flip($product_ids)));
}

/**
 * The event that sells each product now: published, with "Accept
 * Reservations" on and a date that has not ended, whether or not that date is
 * full or closed. Any kind of the event counts (event_ticket_kinds.php). An
 * event that is over, unpublished or takes no reservations sells nothing, so
 * it makes no product unsellable. Read for all products at once and kept for
 * the request.
 *
 * @param array    $product_ids
 * @param int|null $now    timestamp, null for the clock
 * @param bool     $forget true empties what was read
 * @return array product id => event_id, name, occurrence, only (true for a
 *               product that is nothing but a ticket)
 */
function pg_event_ticket_sold_by(array $product_ids, $now = null, $forget = false)
{
    static $read = array();

    if ($forget) {
        $read = array();
        pg_event_ticket_any(true);
        pg_event_ticket_set_parts(array(), true);
    }

    $product_ids = array_values(array_unique(array_filter(array_map('intval', $product_ids))));

    if (!$product_ids || !pg_event_ticket_any()) {
        return array();
    }

    $wanted = array_values(array_diff($product_ids, array_keys($read)));

    if ($wanted) {
        $read += array_fill_keys($wanted, null);
        $in = implode(',', $wanted);
        $now = ($now === null) ? time() : (int) $now;
        $kinds = pg_schema_has('calendar_event_products', 'product_id')
            ? " UNION SELECT calendar_event_id, product_id FROM calendar_event_products WHERE product_id IN (" . $in . ")" : '';
        $from = "FROM (SELECT id AS event_id, product_id FROM calendar_events WHERE product_id IN (" . $in . ")" . $kinds . ") AS sells
            INNER JOIN calendar_events ON calendar_events.id = sells.event_id
            WHERE (calendar_events.published = 1) AND (calendar_events.reservations = 1)";
        // An event may have thousands of dates kept as events of their own:
        // those that do not repeat come as one row a product, the soonest.
        $soonest = array();

        foreach ((array) db_items(
            "SELECT sells.product_id, MIN(CONCAT(calendar_events.start_time, ' ', calendar_events.id)) AS soonest " . $from . "
                AND (calendar_events.recurrence = 0)
                AND ((calendar_events.end_time >= '" . e(date('Y-m-d H:i:s', $now)) . "') OR (calendar_events.start_time >= '" . e(date('Y-m-d H:i:s', $now)) . "'))
            GROUP BY sells.product_id") as $row) {
            $soonest[(int) $row['product_id']] = array('event_id' => (int) substr((string) strrchr($row['soonest'], ' '), 1), 'occurrence' => 0);
        }

        $repeating = (array) db_items(
            "SELECT sells.product_id, calendar_events.id, calendar_events.start_time, calendar_events.end_time, calendar_events.recurrence,
                calendar_events.recurrence_number, calendar_events.recurrence_type, calendar_events.recurrence_month_type,
                calendar_events.recurrence_day_sun, calendar_events.recurrence_day_mon, calendar_events.recurrence_day_tue,
                calendar_events.recurrence_day_wed, calendar_events.recurrence_day_thu, calendar_events.recurrence_day_fri,
                calendar_events.recurrence_day_sat " . $from . " AND (calendar_events.recurrence = 1)
            ORDER BY calendar_events.id");
        $repeating = array_filter($repeating, function ($row) use ($soonest) {
            return !isset($soonest[(int) $row['product_id']]);
        });
        $exceptions = array();

        foreach ($repeating ? (array) db_items(
            "SELECT calendar_event_id, recurrence_number FROM calendar_event_exceptions
            WHERE calendar_event_id IN (" . implode(',', array_unique(array_map('intval', array_column($repeating, 'id')))) . ")") : array() as $row) {
            $exceptions[(int) $row['calendar_event_id']][] = $row['recurrence_number'];
        }

        foreach ($repeating as $row) {
            if (isset($soonest[(int) $row['product_id']])) {
                continue;
            }

            $occurrence = pg_event_ticket_open_occurrence($row, $exceptions[(int) $row['id']] ?? array(), $now);

            if ($occurrence !== null) {
                $soonest[(int) $row['product_id']] = array('event_id' => (int) $row['id'], 'occurrence' => $occurrence);
            }
        }

        if ($soonest) {
            $names = array_column((array) db_items("SELECT id, name FROM calendar_events WHERE id IN (" . implode(',', array_unique(array_column($soonest, 'event_id'))) . ")"), 'name', 'id');
            $only = array_flip(array_map('intval', (array) db_values(
                "SELECT products.id FROM products WHERE (products.id IN (" . implode(',', array_keys($soonest)) . ")) AND " . pg_event_ticket_nothing_else_sql())));

            foreach ($soonest as $product_id => $event) {
                $read[$product_id] = $event + array('name' => (string) pg_tr_data_text(trim((string) ($names[$event['event_id']] ?? ''))), 'only' => isset($only[$product_id]));
            }
        }
    }

    return array_filter(array_intersect_key($read, array_flip($product_ids)));
}

/**
 * Which of these products are sold only through a date of an event: nothing
 * but a ticket (pg_event_ticket_nothing_else_sql()) and sold by an event now
 * (pg_event_ticket_sold_by()), or a set with such a product among its parts.
 * The one answer to that question.
 *
 * @param array $product_ids
 * @return array product id => event_id, name, occurrence, only and, for a
 *               set, part_id and part, the name of its first such part
 */
function pg_event_ticket_only(array $product_ids)
{
    $product_ids = array_values(array_unique(array_filter(array_map('intval', $product_ids))));

    if (!$product_ids || !pg_event_ticket_any()) {
        return array();
    }

    $parts = pg_event_ticket_set_parts($product_ids);
    $ask = $product_ids;

    foreach ($parts as $of_set) {
        $ask = array_merge($ask, array_keys($of_set));
    }

    $sold = pg_event_ticket_sold_by($ask);
    $only = array();

    foreach ($product_ids as $product_id) {
        if (!empty($sold[$product_id]['only'])) {
            $only[$product_id] = $sold[$product_id];
        }

        foreach ($parts[$product_id] ?? array() as $part_id => $part) {
            if (!empty($sold[$part_id]['only'])) {
                $only[$product_id] = $sold[$part_id] + array('part_id' => $part_id, 'part' => $part);
                break;
            }
        }
    }

    return $only;
}

/**
 * Why a product cannot be sold without a date, '' when it can; a set's names
 * the part. Plain text.
 *
 * @param int    $product_id
 * @param string $name the product as the reader knows it, '' reads it
 * @return string
 */
function pg_event_ticket_only_refusal($product_id, $name = '')
{
    $only = pg_event_ticket_only(array($product_id));

    if (!$only) {
        return '';
    }

    $event = $only[(int) $product_id];
    $name = trim((string) $name);

    if ($name === '') {
        $product = db_item("SELECT name, short_description FROM products WHERE id = '" . (int) $product_id . "'");
        $name = (string) pg_product_store_name($product['short_description'] ?? '', $product['name'] ?? '');
    }

    $name = (string) pg_tr_data_text($name);

    $text = isset($event['part'])
        ? lang(array('string' => '{var:1} holds {var:2}, a ticket of the event {var:3}: choose the date of {var:2} on the event\'s page.', 'vars' => array($name, $event['part'], $event['name'])))
        : lang(array('string' => '{var:1} is a ticket of the event {var:2}: choose its date on the event\'s page.', 'vars' => array($name, $event['name'])));
    pg_event_ticket_only_told($text, $event);

    return $text;
}

/**
 * pg_event_ticket_only_refusal() without the product's name, for a list or a
 * message that names it already. Plain text.
 *
 * @param int $product_id
 * @return string
 */
function pg_event_ticket_only_reason($product_id)
{
    foreach (pg_event_ticket_only(array($product_id)) as $event) {
        return pg_event_ticket_only_reason_of($event);
    }

    return '';
}

/**
 * The reason of one of pg_event_ticket_only(). Plain text.
 *
 * @param array $event
 * @return string
 */
function pg_event_ticket_only_reason_of(array $event)
{
    return isset($event['part'])
        ? lang(array('string' => 'It holds {var:1}, a ticket of the event {var:2}: choose the date of {var:1} on the event\'s page.', 'vars' => array($event['part'], $event['name'])))
        : lang(array('string' => 'It is a ticket of the event {var:1}: choose its date on the event\'s page.', 'vars' => array($event['name'])));
}

/**
 * The event a refusal of this request spoke of, so the page that prints the
 * sentence can put the event's link beside it.
 *
 * @param string     $text  pg_event_ticket_only_refusal()
 * @param array|null $event remembers it; null only reads
 * @return array|null
 */
function pg_event_ticket_only_told($text, $event = null)
{
    static $told = array();

    if ($event !== null) {
        $told[(string) $text] = $event;
    }

    return $told[(string) $text] ?? null;
}

/**
 * The address of the event's page on its first open date, in the language of
 * the page asked for, '' when no page that a visitor may open shows it.
 *
 * @param array $event event_id, occurrence
 * @return string
 */
function pg_event_ticket_only_url(array $event)
{
    static $pages = array();
    $event_id = (int) $event['event_id'];

    if (!isset($pages[$event_id])) {
        $pages[$event_id] = pg_stock_notify_event_page_name($event_id);
    }

    $url = pg_stock_notify_event_url(PATH, $pages[$event_id], $event_id, $event['occurrence']);

    if ($url === '') {
        return '';
    }

    // A script that draws its own page (the quote's) has no pass that puts
    // its links into the language.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/confirm_address.php');

    return pg_confirm_address_path($url);
}

/**
 * The link to choose a date, '' without a page to lead to.
 *
 * @param array  $event event_id, occurrence
 * @param string $class the link's classes
 * @return string HTML
 */
function pg_event_ticket_only_link(array $event, $class = '')
{
    $url = pg_event_ticket_only_url($event);

    return ($url === '') ? '' : '<a href="' . h($url) . '"' . (($class !== '') ? ' class="' . h($class) . '"' : '') . '>' . h(lang('Choose a date')) . '</a>';
}

/**
 * A refusal of add_order_item() as the site's pages print it: escaped, with
 * the link to the event's page behind a ticket's.
 *
 * @param string $text plain text
 * @return string HTML
 */
function pg_event_ticket_only_html($text)
{
    $event = pg_event_ticket_only_told($text);
    $link = $event ? pg_event_ticket_only_link($event) : '';

    return h($text) . (($link !== '') ? ' ' . $link : '');
}

/**
 * Product rows of an order form or a classic product page, those sold only
 * through a date turned into rows that cannot be ordered there: the page
 * draws no box for them and prints the link to the event's page in the place
 * of the out of stock message.
 *
 * @param array $rows products rows with id, inventory, inventory_quantity,
 *                    backorder and out_of_stock_message
 * @param bool  $linked false for a drop-down, whose options hold words alone
 * @return array
 */
function pg_event_ticket_only_rows(array $rows, $linked = true)
{
    $only = pg_event_ticket_only(array_column($rows, 'id'));

    foreach ($only ? $rows : array() as $key => $row) {
        if (isset($only[(int) $row['id']])) {
            $event = $only[(int) $row['id']];
            $link = $linked ? pg_event_ticket_only_link($event) : '';
            // A set's page says which part needs the date, since the set is
            // not what the event's page sells.
            $words = !isset($event['part']) ? lang('Choose its date on the event\'s page.')
                : ($linked ? pg_event_ticket_only_reason_of($event) : lang('It holds a ticket that needs its date.'));
            $words = (($link === '') || isset($event['part'])) ? h($words) : '';
            $rows[$key] = array(
                'inventory'            => 1,
                'inventory_quantity'   => 0,
                'backorder'            => 0,
                'out_of_stock_message' => '<p>' . trim($words . ' ' . $link) . '</p>') + $row;
        }
    }

    return $rows;
}

/**
 * A product page's add buttons turned into the link to the event's page, or
 * taken off when no page shows the event; a set's says why before it. The
 * quantity box goes with them, and its label.
 *
 * @param string $html
 * @param array  $event  one of pg_event_ticket_only()
 * @param string $marker the attribute that marks the button
 * @return string HTML
 */
function pg_event_ticket_only_buttons($html, array $event, $marker)
{
    $out = preg_replace_callback('/<button\b[^>]*\b' . preg_quote($marker, '/') . '[^>]*>.*?<\/button>/is', function ($button) use ($event) {
        $class = preg_match('/\sclass="([^"]*)"/i', substr($button[0], 0, (int) strpos($button[0], '>') + 1), $found) ? html_entity_decode($found[1], ENT_QUOTES, 'UTF-8') : '';

        return isset($event['part'])
            ? '<span>' . h(pg_event_ticket_only_reason_of($event)) . '</span> ' . pg_event_ticket_only_link($event, trim($class . ' text-nowrap'))
            : pg_event_ticket_only_link($event, $class);
    }, (string) $html);
    $out = ($out === null) ? (string) $html : $out;

    if (preg_match('/<input\b[^>]*\sname="quantity"[^>]*>/i', $out, $box)) {
        $out = str_replace($box[0], '', $out);

        if (preg_match('/\sid="([^"]+)"/i', $box[0], $id)) {
            $label = preg_replace('/<label\b[^>]*\sfor="' . preg_quote($id[1], '/') . '"[^>]*>.*?<\/label>/is', '', $out);
            $out = ($label === null) ? $out : $label;
        }
    }

    return $out;
}

/**
 * Takes the lines a cart holds without a date off it when their product is
 * sold only through one, each with a notice that says so and leads to the
 * event's page. Called by check_reservations(), which leaves a cart alone
 * while its order is being paid.
 *
 * @param liveform $liveform
 * @param int      $order_id the visitor's cart
 * @return void
 */
function pg_event_ticket_only_cart_check($liveform, $order_id)
{
    if (((int) $order_id <= 0) || !pg_event_ticket_any()) {
        return;
    }

    // Most carts hold no such product and stop at this one question.
    $lines = (array) db_items(
        "SELECT order_items.id, order_items.product_id, products.name, products.short_description
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . (int) $order_id . "') AND (order_items.calendar_event_id = 0)" . pg_order_item_active_sql() . "
            AND ((" . pg_event_ticket_nothing_else_sql() . ")" . (pg_schema_has('products', 'bundle') ? " OR (products.bundle = 1)" : '') . ")
        ORDER BY order_items.id");
    $only = $lines ? pg_event_ticket_only(array_column($lines, 'product_id')) : array();

    foreach ($lines as $line) {
        if (isset($only[(int) $line['product_id']])) {
            $event = $only[(int) $line['product_id']];
            $name = pg_tr_data_text(pg_product_store_name($line['short_description'], $line['name']));
            remove_order_item($line['id']);
            $text = isset($event['part'])
                ? lang(array('string' => 'We\'re sorry, {var:1} has been removed from your order: it holds {var:2}, a ticket of the event {var:3}, so choose the date of {var:2} on the event\'s page.', 'vars' => array($name, $event['part'], $event['name'])))
                : lang(array('string' => 'We\'re sorry, {var:1} has been removed from your order: it is a ticket of the event {var:2}, so choose its date on the event\'s page.', 'vars' => array($name, $event['name'])));
            $liveform->add_notice(trim(h($text) . ' ' . pg_event_ticket_only_link($event)));
        }
    }
}

/**
 * Condition for a query that reads the gifts of offers: true for a gift that
 * can be given without a date, so an offer never gives a ticket that holds no
 * place.
 *
 * @param string $alias the name the query reads the product under
 * @return string SQL, '' when no gift is such a ticket
 */
function pg_event_ticket_only_gift_sql($alias)
{
    static $gifts = null;

    if ($gifts === null) {
        $gifts = (array) db_values("SELECT DISTINCT add_product_product_id FROM offer_actions WHERE (type = 'add product') AND (add_product_product_id > 0)");
    }

    $only = pg_event_ticket_only($gifts);

    return $only ? " AND (" . $alias . ".id NOT IN (" . implode(',', array_keys($only)) . "))" : '';
}

/**
 * The event whose last date is over that names one of some products, the
 * latest, among those that are nothing but a ticket: such a product is sold
 * without a date again.
 *
 * @param int[] $product_ids none of them sold by an event now
 * @return array|null product_id, name (the event's)
 */
function pg_event_ticket_over(array $product_ids)
{
    if (!$product_ids || !pg_event_ticket_any()) {
        return null;
    }

    $in = implode(',', array_map('intval', $product_ids));
    $row = db_item(
        "SELECT products.id AS product_id, calendar_events.name
        FROM (SELECT id AS event_id, product_id FROM calendar_events WHERE product_id IN (" . $in . ")"
            . (pg_schema_has('calendar_event_products', 'product_id') ? " UNION SELECT calendar_event_id, product_id FROM calendar_event_products WHERE product_id IN (" . $in . ")" : '') . ") AS sells
        INNER JOIN calendar_events ON calendar_events.id = sells.event_id
        INNER JOIN products ON products.id = sells.product_id
        WHERE (calendar_events.published = 1) AND (calendar_events.reservations = 1) AND " . pg_event_ticket_nothing_else_sql() . "
        ORDER BY calendar_events.start_time DESC, calendar_events.id DESC
        LIMIT 1");

    return $row ? array('product_id' => (int) $row['product_id'], 'name' => (string) $row['name']) : null;
}

/**
 * What the product screen says of a product an event sells or a set with such
 * a product in it, '' for any other: that it is sold only with a date, also
 * without one because it is a thing of its own, or without one again because
 * its event's last date is over. A ticket names the sets it holds back too.
 * Plain text.
 *
 * @param int $product_id
 * @return string
 */
function pg_event_ticket_product_note($product_id)
{
    $product_id = (int) $product_id;
    $event = pg_event_ticket_only(array($product_id))[$product_id] ?? null;

    if (isset($event['part'])) {
        return lang(array('string' => 'It cannot be put into a cart now: it holds {var:1}, which is sold only with a date of the event {var:2}.', 'vars' => array($event['part'], $event['name'])));
    }

    if ($event) {
        $sets = array();

        foreach (pg_bundles_ready() ? (array) db_items(
            "SELECT products.name, products.short_description
            FROM product_bundle_items
            INNER JOIN products ON products.id = product_bundle_items.bundle_id
            WHERE (product_bundle_items.product_id = '" . $product_id . "') AND (products.bundle = 1)
            ORDER BY products.short_description, products.name, products.id") : array() as $set) {
            $sets[] = pg_product_store_name($set['short_description'], $set['name']);
        }

        return lang(array('string' => 'Sold only with a date of the event {var:1}: it cannot be put into a cart anywhere else.', 'vars' => array($event['name'])))
            . ($sets ? ' ' . lang(array('string' => 'The bundles that hold it cannot be sold either: {var:1}.', 'vars' => array(pg_bundle_names_cut($sets)))) : '');
    }

    $sold = pg_event_ticket_sold_by(array($product_id));

    if ($sold) {
        return lang(array('string' => 'Also sold without a date: the event {var:1} sells it, and it is a product of its own too.', 'vars' => array($sold[$product_id]['name'])));
    }

    // An event that still takes reservations has no date left here, or it
    // would sell the product. A thing of its own was never held back.
    $parts = pg_event_ticket_any() ? (pg_event_ticket_set_parts(array($product_id))[$product_id] ?? array()) : array();
    $over = pg_event_ticket_over(array_merge(array($product_id), array_keys($parts)));

    if (!$over) {
        return '';
    }

    return isset($parts[$over['product_id']])
        ? lang(array('string' => 'The last date of the event {var:1} is over, so it is sold again with {var:2} in it, without a date.', 'vars' => array($over['name'], $parts[$over['product_id']])))
        : lang(array('string' => 'The last date of the event {var:1} is over, so it is sold without a date again.', 'vars' => array($over['name'])));
}

/**
 * What staff read of a ticket where they put it into a set, '' for a product
 * that holds no set back. Plain text.
 *
 * @param int $product_id the part
 * @return string
 */
function pg_event_ticket_part_note($product_id)
{
    foreach (pg_event_ticket_only(array($product_id)) as $event) {
        // No set goes into a set, so its own reason is not a part's.
        return isset($event['part']) ? '' : lang(array('string' => 'This is a ticket of the event {var:1}: a bundle that holds it cannot be sold until the event\'s last date is over.', 'vars' => array($event['name'])));
    }

    return '';
}
