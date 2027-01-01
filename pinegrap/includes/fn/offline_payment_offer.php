<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whether a checkout offers an order offline payment: the store's "Only on
 * specific orders" box, the checkout page's own flag and the order staff
 * allowed it for. The classic pages, the designed checkout and
 * submit_order.php ask the same function, so a method that is not drawn is
 * refused when it is posted.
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
 * The rule of pg_offline_payment_offered(). Pure.
 *
 * @param bool  $on            the store takes offline payments
 * @param bool  $only_specific the box "Only on specific orders" is on
 * @param mixed $page_always   the checkout page offers it on every order
 * @param mixed $order_allowed orders.offline_payment_allowed
 * @return bool
 */
function pg_offline_payment_offered_decide($on, $only_specific, $page_always, $order_allowed)
{
    return $on && (!$only_specific || ((int) $page_always === 1) || ((int) $order_allowed === 1));
}

/**
 * Whether the store's box "Only on specific orders" is on.
 *
 * @return bool
 */
function pg_offline_payment_only_specific()
{
    return defined('ECOMMERCE_OFFLINE_PAYMENT_ONLY_SPECIFIC_ORDERS') && (bool) ECOMMERCE_OFFLINE_PAYMENT_ONLY_SPECIFIC_ORDERS;
}

/**
 * Whether an order is offered offline payment on a checkout page.
 *
 * @param mixed $page_always   the page's offline_payment_always_allowed
 * @param mixed $order_allowed orders.offline_payment_allowed
 * @return bool
 */
function pg_offline_payment_offered($page_always, $order_allowed)
{
    return pg_offline_payment_offered_decide(
        defined('ECOMMERCE_OFFLINE_PAYMENT') && ECOMMERCE_OFFLINE_PAYMENT,
        pg_offline_payment_only_specific(),
        $page_always,
        $order_allowed
    );
}

/**
 * The flag a designed checkout page starts with, written once with its
 * settings row: every order while the box is off, else only an order that
 * allows it.
 *
 * @return int 1 or 0
 */
function pg_offline_payment_first_flag()
{
    return pg_offline_payment_only_specific() ? 0 : 1;
}

/**
 * What a checkout widget's own setting says. The widget has the key only once
 * its switch was used in the designer, so no key is "never touched" and leaves
 * the page's stored flag alone. Pure.
 *
 * @param array|null $cfg the widget's settings
 * @return int|null 1, 0 or null for never touched
 */
function pg_offline_payment_widget_choice($cfg)
{
    if (!is_array($cfg) || !isset($cfg['offline_payment_always_allowed'])) {
        return null;
    }

    return empty($cfg['offline_payment_always_allowed']) ? 0 : 1;
}

/**
 * Whether a checkout page offers offline payment on every order: the switch
 * of the widget the page carries, read as it is now, else the flag of the
 * page's settings row. The row follows the switch at the page's next view; a
 * form posted before that is weighed by the switch. A page that is no
 * checkout any more says nothing (pg_checkout_page_now()): its row stays for
 * the day it is one again.
 *
 * @param string $type_value express_order or order_preview
 * @param int    $page_id
 * @param mixed  $stored     the row's offline_payment_always_allowed
 * @return int 1 or 0
 */
function pg_checkout_page_offline_always($type_value, $page_id, $stored)
{
    $now = pg_checkout_page_now($type_value, $page_id);

    if ($now === null) {
        return 0;
    }

    $choice = pg_offline_payment_widget_choice($now['widget']);

    return ($choice !== null) ? $choice : (((int) $stored === 1) ? 1 : 0);
}

/**
 * A page's flag as its checkout draws it: a draft opened by staff offers what
 * its submit is given, the site's rule. A background render (the designer's
 * Preview) shows the page as it will be on the site.
 *
 * @param int   $page_id
 * @param mixed $always the page's flag
 * @return mixed
 */
function pg_checkout_page_drawn_always($page_id, $always)
{
    return (pg_preview_as_may_write() && pg_checkout_page_off_site($page_id)) ? 0 : $always;
}

/**
 * Whether the designed checkout offers the visit's order offline payment. The
 * settings are the drawn ones, which the designer's Preview has not saved.
 *
 * @param int   $page_id  the checkout page
 * @param array $cfg      the express order widget's settings
 * @param int   $order_id
 * @return bool
 */
function pg_express_order_offline_offered($page_id, $cfg, $order_id)
{
    $always = pg_offline_payment_widget_choice($cfg);

    if ($always === null) {
        $always = db_value("SELECT offline_payment_always_allowed FROM express_order_pages WHERE page_id = '" . (int) $page_id . "'");
        // A page nobody has viewed yet has no row.
        $always = is_scalar($always) ? (int) $always : pg_offline_payment_first_flag();
    }

    $allowed = ((int) $order_id > 0) ? db_value("SELECT offline_payment_allowed FROM orders WHERE id = '" . (int) $order_id . "'") : 0;

    return pg_offline_payment_offered(pg_checkout_page_drawn_always($page_id, $always), $allowed);
}

/**
 * Writes the switch of the express order widget into its page's row. A switch
 * never used writes nothing: the row says what the page has been doing.
 *
 * @param int   $page_id
 * @param array $cfg the widget's settings
 * @return void
 */
function pg_express_order_offline_store($page_id, $cfg)
{
    $choice = pg_offline_payment_widget_choice($cfg);

    if ($choice !== null) {
        db("UPDATE express_order_pages SET offline_payment_always_allowed = '" . $choice . "'
             WHERE page_id = '" . (int) $page_id . "' AND offline_payment_always_allowed <> '" . $choice . "'");
    }
}

/**
 * The checkout pages on the site that offer offline payment on every order,
 * by name: the pages pg_checkout_page_offline_always() accepts, classic and
 * designed.
 *
 * @return array rows of page_id, page_name, page_folder
 */
function pg_offline_payment_always_pages()
{
    $pages = array();

    foreach (array('express_order', 'order_preview') as $type_value) {
        $rows = (array) db_items(
            "SELECT page.page_id, page.page_name, page.page_folder, settings.offline_payment_always_allowed AS page_always
             FROM " . $type_value . "_pages AS settings
             INNER JOIN page ON page.page_id = settings.page_id
             WHERE page.page_name <> ''");

        foreach ($rows as $row) {
            $page_id = (int) $row['page_id'];

            if (pg_checkout_page_offline_always($type_value, $page_id, $row['page_always']) === 1) {
                $pages[$page_id] = array('page_id' => $page_id, 'page_name' => (string) $row['page_name'], 'page_folder' => (int) $row['page_folder']);
            }
        }
    }

    uasort($pages, function ($a, $b) {
        return strcasecmp($a['page_name'], $b['page_name']);
    });

    return array_values($pages);
}

/**
 * The note under "Only on specific orders" that names the checkout pages
 * offering offline payment on every order all the same, each a link to where
 * the page is edited. '' when there is none. Pure but for lang().
 *
 * @param array $pages rows of page_name and url
 * @param bool  $on    the box is on: the note shows
 * @return string HTML
 */
function pg_offline_payment_always_note_html($pages, $on)
{
    $links = array();

    foreach ((array) $pages as $page) {
        $links[] = '<a href="' . h($page['url']) . '">' . h($page['page_name']) . '</a>';
    }

    if (!$links) {
        return '';
    }

    return '
                        <div class="alert theme-warning mt-3 mb-0 py-3 small text-break" id="ecommerce_offline_payment_always_note"' . ($on ? '' : ' hidden') . '>'
        . h(lang('These checkout pages offer offline payment on every order, whatever this box says:')) . ' ' . implode(', ', $links) . '. '
        . h(lang('To change that, open the page and turn off its own offline payment setting.')) . '</div>';
}
